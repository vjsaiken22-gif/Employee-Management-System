const $ = (id) => document.getElementById(id);

let currentUser = null;
let csrfToken = '';

function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    })[c]);
}

function normalizeRole(role) {
    return String(role ?? '').trim().toUpperCase();
}

function basePath() {
    const path = location.pathname;
    const marker = '/pages/';
    const i = path.indexOf(marker);

    return i >= 0
        ? path.slice(0, i + 1)
        : path.slice(0, path.lastIndexOf('/') + 1);
}

async function api(endpoint, options = {}) {
    const headers = {
        'Accept': 'application/json',
        ...(options.headers || {})
    };

    if (options.method && options.method.toUpperCase() !== 'GET') {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-Token'] = csrfToken;
    }

    const response = await fetch(basePath() + 'backend/' + endpoint, {
        credentials: 'same-origin',
        ...options,
        headers
    });

    const data = await response.json().catch(() => ({
        success: false,
        message: 'Server returned an invalid response.'
    }));

    if (!response.ok || data.success === false) {
        throw new Error(
            data.message || `Request failed (${response.status}).`
        );
    }

    return data;
}

function showMessage(id, message, error = false) {
    const node = $(id);

    if (!node) return;

    node.textContent = message;
    node.style.color = error ? '#b91c1c' : '#166534';
}

async function logout() {
    try {
        await api('logout.php', {
            method: 'POST',
            body: JSON.stringify({})
        });
    } catch (error) {
        // Redirect even if the logout request fails.
    }

    location.href = basePath() + 'index.php';
}

/*
|--------------------------------------------------------------------------
| Initialize page
|--------------------------------------------------------------------------
*/

document.addEventListener('DOMContentLoaded', async () => {
    const loginForm = $('loginForm');

    if (loginForm) {
        loginForm.addEventListener('submit', async event => {
            event.preventDefault();

            const button = loginForm.querySelector(
                'button[type="submit"]'
            );

            if (button) {
                button.disabled = true;
                button.textContent = 'Signing in...';
            }

            showMessage('loginError', '');

            try {
                const response = await fetch(
                    basePath() + 'backend/auth.php',
                    {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            email: $('email').value.trim(),
                            password: $('password').value
                        })
                    }
                );

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Login failed.');
                }

                location.href = basePath() + 'dashboard.php';

            } catch (error) {
                showMessage('loginError', error.message, true);

            } finally {
                if (button) {
                    button.disabled = false;
                    button.textContent = 'Log In';
                }
            }
        });

        return;
    }

    const logoutButton = $('logoutBtn');

    if (logoutButton) {
        logoutButton.addEventListener('click', logout);
    }

    try {
        const auth = await api('auth.php');

        if (!auth.authenticated) {
            location.href = basePath() + 'index.php';
            return;
        }

        currentUser = auth.user;
        currentUser.role = normalizeRole(currentUser.role);
        csrfToken = auth.csrf_token;

        await initializePage();

    } catch (error) {
        const messageNode =
            $('globalMessage') ||
            $('employeeMessage') ||
            $('attendancePageMessage') ||
            $('correctionMessage') ||
            $('workplaceQrMessage');

        if (messageNode) {
            messageNode.textContent = error.message;
        }

        if (error.message.toLowerCase().includes('log in')) {
            location.href = basePath() + 'index.php';
        }
    }
});

async function initializePage() {
    if ($('workplaceQrGeneratorPage')) {
        await initWorkplaceQrGenerator();
    }

    if ($('hrDashboard') || $('employeeDashboard')) {
        await loadDashboard();
    }

    // Attendance verification reviews.
    if ($('verificationRequestsBody')) {
        initAttendanceVerificationReviews();
    }

    if ($('employeeTableBody')) {
        await initEmployees();
    }

    if ($('attendanceTableBody')) {
        await loadAttendance();
    }

    if ($('correctionTableBody')) {
        await initCorrections();
    }

    if ($('auditLogTableBody')) {
        await initAuditLogs();
    }

    if ($('securityAlertTableBody')) {
        await initSecurityAlerts();
    }
}

/*
|--------------------------------------------------------------------------
| Dashboard
|--------------------------------------------------------------------------
*/

async function loadDashboard() {
    const data = await api('dashboard.php');

    if (normalizeRole(data.role) === 'HR') {
        if ($('totalEmployees')) {
            $('totalEmployees').textContent =
                data.stats.active_employees;
        }

        if ($('recordCount')) {
            $('recordCount').textContent =
                data.stats.today_records;
        }

        if ($('pendingCorrections')) {
            $('pendingCorrections').textContent =
                data.stats.pending_corrections;
        }

    } else {
        addEmployeeScannerButton();

        try {
            await loadMyAttendance();
        } catch (error) {
            showMessage(
                'globalMessage',
                'Unable to load attendance history: ' + error.message,
                true
            );
        }
    }
}

/*
|--------------------------------------------------------------------------
| HR Workplace QR Generator
|--------------------------------------------------------------------------
*/

let workplaceQrCountdownTimer = null;
let workplaceQrRequestInProgress = false;

async function initWorkplaceQrGenerator() {
    if (!currentUser || normalizeRole(currentUser.role) !== 'HR') {
        location.href = basePath() + 'dashboard.php';
        return;
    }

    const workplaceSelect = $('workplaceSelect');
    const generateButton = $('generateWorkplaceQr');

    if (!workplaceSelect || !generateButton) {
        console.error('Workplace QR generator controls are missing.');
        return;
    }

    generateButton.disabled = true;

    try {
        const data = await api('generate_workplace_qr.php');
        const workplaces = data.workplaces || [];

        workplaceSelect.innerHTML = '';

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = workplaces.length
            ? 'Select a workplace'
            : 'No workplaces available';

        workplaceSelect.appendChild(placeholder);

        workplaces.forEach(workplace => {
            const option = document.createElement('option');

            option.value = workplace.workplace_id;
            option.textContent = workplace.name;

            workplaceSelect.appendChild(option);
        });

        generateButton.disabled = workplaces.length === 0;

        showMessage(
            'workplaceQrMessage',
            workplaces.length
                ? 'Select a workplace and generate a QR code.'
                : 'No workplaces have been registered yet.',
            workplaces.length === 0
        );

    } catch (error) {
        workplaceSelect.innerHTML =
            '<option value="">Unable to load workplaces</option>';

        showMessage('workplaceQrMessage', error.message, true);
        return;
    }

    generateButton.addEventListener('click', generateWorkplaceQr);
}

async function generateWorkplaceQr() {
    if (workplaceQrRequestInProgress) return;

    const workplaceSelect = $('workplaceSelect');
    const generateButton = $('generateWorkplaceQr');
    const workplaceId = workplaceSelect?.value;

    if (!workplaceId) {
        showMessage(
            'workplaceQrMessage',
            'Please select a workplace first.',
            true
        );
        return;
    }

    if (typeof QRCode === 'undefined') {
        showMessage(
            'workplaceQrMessage',
            'QR Code library failed to load. Check your internet connection.',
            true
        );
        return;
    }

    workplaceQrRequestInProgress = true;
    generateButton.disabled = true;
    generateButton.textContent = 'Generating...';

    try {
        const result = await api('generate_workplace_qr.php', {
            method: 'POST',
            body: JSON.stringify({
                workplace_id: Number(workplaceId)
            })
        });

        if (!result.token) {
            throw new Error('The server did not return a QR token.');
        }

        if (workplaceQrCountdownTimer) {
            clearInterval(workplaceQrCountdownTimer);
            workplaceQrCountdownTimer = null;
        }

        const qrContainer = $('workplaceQrCode');
        qrContainer.innerHTML = '';

        const qrPayload = JSON.stringify({
            type: 'WORKPLACE_ATTENDANCE',
            token: result.token
        });

        new QRCode(qrContainer, {
            text: qrPayload,
            width: 220,
            height: 220,
            colorDark: '#000000',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.H
        });

        $('qrWorkplaceName').textContent = result.workplace_name;

        let secondsRemaining = Number(result.expires_in) || 60;

        const countdownPanel = $('workplaceQrCountdown');
        const secondsLabel = $('workplaceQrSeconds');

        countdownPanel.hidden = false;
        secondsLabel.textContent = String(secondsRemaining);

        showMessage(
            'workplaceQrMessage',
            'QR code generated successfully. Employees can now scan it.'
        );

        workplaceQrCountdownTimer = setInterval(() => {
            secondsRemaining = Math.max(0, secondsRemaining - 1);
            secondsLabel.textContent = String(secondsRemaining);

            if (secondsRemaining <= 0) {
                clearInterval(workplaceQrCountdownTimer);
                workplaceQrCountdownTimer = null;

                qrContainer.innerHTML = `
                    <p style="color: #b91c1c; padding: 30px;">
                        This QR code has expired.
                    </p>
                `;

                countdownPanel.hidden = true;

                showMessage(
                    'workplaceQrMessage',
                    'QR code expired. Generate a new one.',
                    true
                );
            }
        }, 1000);

    } catch (error) {
        showMessage('workplaceQrMessage', error.message, true);

    } finally {
        workplaceQrRequestInProgress = false;
        generateButton.disabled = false;
        generateButton.textContent = 'Generate QR Code';
    }
}

/*
|--------------------------------------------------------------------------
| Attendance
|--------------------------------------------------------------------------
*/

async function attendanceAction(action) {
    try {
        const result = await api('attendance.php', {
            method: 'POST',
            body: JSON.stringify({ action })
        });

        showMessage('attendanceMessage', result.message);
        await loadMyAttendance();

    } catch (error) {
        showMessage('attendanceMessage', error.message, true);
    }
}

async function loadMyAttendance() {
    const data = await api('attendance.php');
    const body = $('myAttendanceBody');

    if (!body) return;

    body.innerHTML = data.records.length
        ? data.records.map(record => `
            <tr>
                <td>${esc(record.attendance_date)}</td>
                <td>${esc(record.time_in || '—')}</td>
                <td>${esc(record.time_out || '—')}</td>
                <td>${esc(record.status)}</td>
            </tr>
        `).join('')
        : `
            <tr>
                <td colspan="4" class="empty-row">
                    No attendance records yet.
                </td>
            </tr>
        `;
}

/*
|--------------------------------------------------------------------------
| Employee management - HR only
|--------------------------------------------------------------------------
*/

let employeesCache = [];
let workplacesCache = [];

async function initEmployees() {
    if (currentUser.role !== 'HR') {
        location.href = basePath() + 'dashboard.php';
        return;
    }

    $('showEmployeeForm')?.addEventListener(
        'click',
        () => openEmployeeForm()
    );

    $('cancelEmployeeForm')?.addEventListener(
        'click',
        () => openEmployeeForm(false)
    );

    $('employeeSearch')?.addEventListener(
        'input',
        renderEmployees
    );

    $('employeeForm')?.addEventListener(
        'submit',
        saveEmployee
    );

    await fetchEmployees();
}

async function fetchEmployees() {
    try {
        const data = await api('employees.php');

        employeesCache = data.employees || [];
        workplacesCache = data.workplaces || [];

        ensureWorkplaceAssignmentField();
        populateWorkplaceOptions();
        renderEmployees();

    } catch (error) {
        showMessage('employeeMessage', error.message, true);
    }
}

function renderEmployees() {
    const query = ($('employeeSearch')?.value || '').toLowerCase();

    const list = employeesCache.filter(employee => [
        employee.employee_id,
        employee.name,
        employee.email,
        employee.department,
        employee.position,
        employee.workplace_name
    ].some(value =>
        String(value ?? '').toLowerCase().includes(query)
    ));

    const body = $('employeeTableBody');

    if (!body) return;

    body.innerHTML = list.length
        ? list.map(employee => `
            <tr>
                <td>${esc(employee.employee_id)}</td>
                <td>${esc(employee.name)}</td>
                <td>${esc(employee.email)}</td>
                <td>${esc(employee.department || '—')}</td>
                <td>${esc(employee.position || '—')}</td>
                <td>${esc(employee.workplace_name || 'Unassigned')}</td>
                <td>
                    <span class="status ${
                        employee.employment_status === 'ACTIVE'
                            ? 'active'
                            : 'inactive'
                    }">
                        ${esc(employee.employment_status)}
                    </span>
                </td>
                <td>
                    <button
                        class="small-btn"
                        data-edit="${esc(employee.employee_id)}"
                        type="button"
                    >
                        Edit
                    </button>
                </td>
            </tr>
        `).join('')
        : `
            <tr>
                <td colspan="8" class="empty-row">
                    No employees found.
                </td>
            </tr>
        `;

    body.querySelectorAll('[data-edit]').forEach(button => {
        button.addEventListener('click', () => {
            editEmployee(Number(button.dataset.edit));
        });
    });
}

function ensureWorkplaceAssignmentField() {
    const form = $('employeeForm');

    if (!form || $('employeeWorkplace')) return;

    const positionField = $('employeePosition');
    const anchor =
        positionField?.closest('.form-group, .form-field, label') ||
        positionField?.parentElement;

    const wrapper = document.createElement('div');
    wrapper.className = anchor?.className || 'form-group';

    wrapper.innerHTML = `
        <label for="employeeWorkplace">Assigned Workplace</label>
        <select id="employeeWorkplace" name="workplace_id">
            <option value="">Unassigned</option>
        </select>
    `;

    if (anchor?.parentElement) {
        anchor.insertAdjacentElement('afterend', wrapper);
    } else {
        form.appendChild(wrapper);
    }
}

function populateWorkplaceOptions(selectedId = '') {
    const select = $('employeeWorkplace');

    if (!select) return;

    const currentValue = selectedId || select.value;

    select.innerHTML = '<option value="">Unassigned</option>';

    workplacesCache.forEach(workplace => {
        const option = document.createElement('option');

        option.value = workplace.workplace_id;
        option.textContent = workplace.name;

        select.appendChild(option);
    });

    select.value = currentValue || '';
}

function addEmployeeWorkplaceTableHeader() {
    const table = $('employeeTableBody')?.closest('table');
    const headerRow = table?.querySelector('thead tr');

    if (!headerRow || headerRow.querySelector('[data-workplace-heading]')) {
        return;
    }

    const heading = document.createElement('th');
    heading.textContent = 'Assigned Workplace';
    heading.dataset.workplaceHeading = 'true';

    const statusHeading = [...headerRow.children].find(cell =>
        cell.textContent.trim().toLowerCase() === 'status'
    );

    if (statusHeading) {
        headerRow.insertBefore(heading, statusHeading);
    } else {
        headerRow.appendChild(heading);
    }
}

function addEmployeeScannerButton() {
    const dashboard = $('employeeDashboard');

    if (!dashboard || $('openEmployeeScanner')) return;

    const button = document.createElement('a');

    button.id = 'openEmployeeScanner';
    button.href = basePath() + 'pages/employee_qr_scanner.php';
    button.className = 'primary-btn';
    button.textContent = 'Scan Workplace QR Code';
    button.style.display = 'inline-block';
    button.style.margin = '12px 0 20px';
    button.style.textDecoration = 'none';

    const intro = dashboard.querySelector('h1, h2, p');

    if (intro) {
        intro.insertAdjacentElement('afterend', button);
    } else {
        dashboard.prepend(button);
    }
}

function openEmployeeForm(show = true) {
    const panel = $('employeeFormPanel');

    if (!panel) return;

    panel.hidden = !show;

    if (!show) {
        $('employeeForm')?.reset();
        populateWorkplaceOptions('');

        if ($('editEmployeeId')) {
            $('editEmployeeId').value = '';
        }

        if ($('employeeFormTitle')) {
            $('employeeFormTitle').textContent =
                'Add Employee Account';
        }

        if ($('employeePassword')) {
            $('employeePassword').required = true;
        }
    }
}

function editEmployee(id) {
    const employee = employeesCache.find(
        item => Number(item.employee_id) === id
    );

    if (!employee) return;

    $('editEmployeeId').value = employee.employee_id;
    $('employeeName').value = employee.name;
    $('employeeEmail').value = employee.email;
    $('employeeDepartment').value = employee.department || '';
    $('employeePosition').value = employee.position || '';

    populateWorkplaceOptions(employee.workplace_id || '');

    $('employeeStatus').value = employee.employment_status;

    $('employeePassword').value = '';
    $('employeePassword').required = false;

    $('employeeFormTitle').textContent = 'Edit Employee';

    openEmployeeForm(true);
}

async function saveEmployee(event) {
    event.preventDefault();

    const id = $('editEmployeeId').value;

    const data = {
        action: id ? 'update' : 'create',
        employee_id: id ? Number(id) : undefined,
        name: $('employeeName').value.trim(),
        email: $('employeeEmail').value.trim(),
        department: $('employeeDepartment').value.trim(),
        position: $('employeePosition').value.trim(),
        workplace_id: $('employeeWorkplace')?.value
            ? Number($('employeeWorkplace').value)
            : null,
        employment_status: $('employeeStatus').value,
        password: $('employeePassword').value
    };

    try {
        const result = await api('employees.php', {
            method: 'POST',
            body: JSON.stringify(data)
        });

        showMessage('employeeMessage', result.message);

        openEmployeeForm(false);

        await fetchEmployees();

    } catch (error) {
        showMessage('employeeMessage', error.message, true);
    }
}

/*
|--------------------------------------------------------------------------
| Attendance records - HR only
|--------------------------------------------------------------------------
*/

async function loadAttendance() {
    if (currentUser.role !== 'HR') {
        location.href = basePath() + 'dashboard.php';
        return;
    }

    $('refreshAttendance')?.addEventListener(
        'click',
        loadAttendance
    );

    try {
        const date = $('attendanceDate')?.value || '';

        const data = await api(
            'attendance.php' +
            (date ? '?date=' + encodeURIComponent(date) : '')
        );

        const body = $('attendanceTableBody');

        if (!body) return;

        body.innerHTML = data.records.length
            ? data.records.map(record => {
                let hours = '—';

                if (record.time_in && record.time_out) {
                    const difference =
                        (new Date(record.time_out) -
                         new Date(record.time_in)) / 3600000;

                    if (Number.isFinite(difference) && difference >= 0) {
                        hours = difference.toFixed(2);
                    }
                }

                return `
                    <tr>
                        <td>${esc(record.employee_id)}</td>
                        <td>${esc(record.name)}</td>
                        <td>${esc(record.department || '—')}</td>
                        <td>${esc(record.attendance_date)}</td>
                        <td>${esc(record.time_in || '—')}</td>
                        <td>${esc(record.time_out || '—')}</td>
                        <td>${esc(record.status)}</td>
                        <td>${hours}</td>
                    </tr>
                `;
            }).join('')
            : `
                <tr>
                    <td colspan="8" class="empty-row">
                        No attendance records found.
                    </td>
                </tr>
            `;

    } catch (error) {
        showMessage('attendancePageMessage', error.message, true);
    }
}

/*
|--------------------------------------------------------------------------
| Correction requests
|--------------------------------------------------------------------------
*/

async function initCorrections() {
    const isHR = currentUser.role === 'HR';

    const formPanel = $('correctionFormPanel');
    const description = $('correctionPageDescription');
    const title = $('submittedRequestsTitle');
    const actionsHeading = $('correctionActionsHeading');

    if (isHR) {
        if (formPanel) {
            formPanel.hidden = true;
        }

        if (description) {
            description.textContent =
                'Review and decide on employee attendance correction requests.';
        }

        if (title) {
            title.textContent = 'All Correction Requests';
        }

        if (actionsHeading) {
            actionsHeading.textContent = 'HR Actions';
        }

    } else {
        if (formPanel) {
            formPanel.hidden = false;
        }

        if (title) {
            title.textContent = 'My Submitted Requests';
        }

        if (actionsHeading) {
            actionsHeading.textContent = 'Review';
        }
    }

    // Required correction request fields.
    const correctionFields = [
        $('correctionDate'),
        $('requestedTimeIn'),
        $('requestedTimeOut'),
        $('correctionReason')
    ].filter(Boolean);

    // Remove the red border when an employee fills in a field.
    correctionFields.forEach(field => {
        const clearFieldError = () => {
            if (field.value.trim() !== '') {
                field.classList.remove('field-invalid');
            }
        };

        field.addEventListener('input', clearFieldError);
        field.addEventListener('change', clearFieldError);
    });

    $('correctionForm')?.addEventListener(
        'submit',
        submitCorrection
    );

    await loadCorrections();
}

async function submitCorrection(event) {
    event.preventDefault();

    if (currentUser.role !== 'EMPLOYEE') {
        showMessage(
            'correctionMessage',
            'Only employees can submit correction requests.',
            true
        );
        return;
    }

    const fields = [
        $('correctionDate'),
        $('requestedTimeIn'),
        $('requestedTimeOut'),
        $('correctionReason')
    ];

    // Clear previous validation highlights.
    fields.forEach(field => {
        field.classList.remove('field-invalid');
    });

    // Find every empty field.
    const emptyFields = fields.filter(field => {
        return field.value.trim() === '';
    });

    // Prevent submission and highlight all empty fields.
    if (emptyFields.length > 0) {

        emptyFields.forEach(field => {
            field.classList.add('field-invalid');
        });

        showMessage(
            'correctionMessage',
            'Please complete all required fields before submitting.',
            true
        );

        // Move the cursor to the first missing field.
        emptyFields[0].focus();

        return;
    }

    const date = $('correctionDate').value;
    const timeIn = $('requestedTimeIn').value;
    const timeOut = $('requestedTimeOut').value;
    const reason = $('correctionReason').value.trim();

    try {
        const result = await api('corrections.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'submit',
                attendance_date: date,
                requested_time_in: timeIn,
                requested_time_out: timeOut,
                reason
            })
        });

        showMessage('correctionMessage', result.message);

        $('correctionForm').reset();

        // Remove validation borders after successful submission.
        fields.forEach(field => {
            field.classList.remove('field-invalid');
        });

        await loadCorrections();

    } catch (error) {
        showMessage('correctionMessage', error.message, true);
    }
}

async function loadCorrections() {
    try {
        const data = await api('corrections.php');
        const body = $('correctionTableBody');

        if (!body) return;

        const requests = data.requests || [];
        const isHR = currentUser.role === 'HR';

        body.innerHTML = requests.length
            ? requests.map(request => {
                const status = String(
                    request.request_status || ''
                ).toUpperCase();

                const requestedTimes = `
                    In: ${esc(request.requested_time_in || '—')}
                    <br>
                    Out: ${esc(request.requested_time_out || '—')}
                `;

                let reviewContent;

                if (isHR && status === 'PENDING') {
                    reviewContent = `
                        <button
                            class="small-btn approve-btn"
                            type="button"
                            data-review="${esc(request.request_id)}"
                            data-decision="APPROVED"
                        >
                            Approve
                        </button>

                        <button
                            class="small-btn reject-btn"
                            type="button"
                            data-review="${esc(request.request_id)}"
                            data-decision="REJECTED"
                        >
                            Reject
                        </button>
                    `;
                } else if (isHR) {
                    reviewContent = esc(request.review_notes || 'Reviewed');
                } else {
                    reviewContent = esc(request.review_notes || '—');
                }

                return `
                    <tr>
                        <td>${esc(request.name || request.employee_id)}</td>
                        <td>${esc(request.request_date)}</td>
                        <td>${requestedTimes}</td>
                        <td>${esc(request.reason)}</td>
                        <td>
                            <span class="status ${status.toLowerCase()}">
                                ${esc(status)}
                            </span>
                        </td>
                        <td>${reviewContent}</td>
                    </tr>
                `;
            }).join('')
            : `
                <tr>
                    <td colspan="6" class="empty-row">
                        No correction requests yet.
                    </td>
                </tr>
            `;

        body.querySelectorAll('[data-review]').forEach(button => {
            button.addEventListener('click', () => {
                reviewCorrection(
                    Number(button.dataset.review),
                    button.dataset.decision
                );
            });
        });

    } catch (error) {
        showMessage('correctionMessage', error.message, true);
    }
}

async function reviewCorrection(requestId, decision) {
    if (currentUser.role !== 'HR') {
        showMessage(
            'correctionMessage',
            'Only HR can review correction requests.',
            true
        );
        return;
    }

    const actionText = decision === 'APPROVED'
        ? 'approve'
        : 'reject';

    const confirmed = confirm(
        `Are you sure you want to ${actionText} this correction request?`
    );

    if (!confirmed) return;

    const notes = prompt('Optional review notes:') || '';

    try {
        const result = await api('corrections.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'review',
                request_id: requestId,
                decision,
                review_notes: notes
            })
        });

        showMessage('correctionMessage', result.message);

        await loadCorrections();

    } catch (error) {
        showMessage('correctionMessage', error.message, true);
    }
}

/*
|--------------------------------------------------------------------------
| HR attendance verification review
|--------------------------------------------------------------------------
*/

function initAttendanceVerificationReviews() {
    const forms = document.querySelectorAll(
        '[data-verification-review]'
    );

    forms.forEach(form => {
        form.addEventListener('submit', async event => {
            event.preventDefault();

            const submitter = event.submitter;

            const decision = submitter?.dataset.decision;

            const requestId = form.querySelector(
                '[name="request_id"]'
            )?.value;

            const notes = form.querySelector(
                '[name="review_notes"]'
            )?.value || '';

            if (
                !['APPROVED', 'REJECTED'].includes(decision) ||
                !requestId
            ) {
                showMessage(
                    'verificationReviewMessage',
                    'Invalid review action.',
                    true
                );

                return;
            }

            const actionWord = decision === 'APPROVED'
                ? 'approve'
                : 'reject';

            if (!confirm(
                `Are you sure you want to ${actionWord} this attendance request?`
            )) {
                return;
            }

            const buttons = form.querySelectorAll('button');

            buttons.forEach(button => {
                button.disabled = true;
            });

            try {
                const csrf = document.querySelector(
                    'meta[name="csrf-token"]'
                )?.content || '';

                const body = new URLSearchParams({
                    request_id: requestId,
                    decision: decision,
                    review_notes: notes,
                    csrf_token: csrf
                });

                const response = await fetch(
                    basePath() + 'dashboard.php',
                    {
                        method: 'POST',
                        credentials: 'same-origin',

                        headers: {
                            'Content-Type':
                                'application/x-www-form-urlencoded;charset=UTF-8',

                            'Accept': 'text/html'
                        },

                        body: body.toString()
                    }
                );

                if (!response.ok) {
                    throw new Error(
                        `Review failed (${response.status}).`
                    );
                }

                // Reload to display the updated status and counters.
                location.reload();

            } catch (error) {
                showMessage(
                    'verificationReviewMessage',
                    error.message,
                    true
                );

                buttons.forEach(button => {
                    button.disabled = false;
                });
            }
        });
    });
}

/*
|--------------------------------------------------------------------------
| Audit Logs - HR only
|--------------------------------------------------------------------------
*/

async function initAuditLogs() {
    if (!currentUser || normalizeRole(currentUser.role) !== 'HR') {
        location.href = basePath() + 'dashboard.php';
        return;
    }

    $('refreshAuditLogs')?.addEventListener('click', loadAuditLogs);
    $('auditSearch')?.addEventListener('input', loadAuditLogs);
    $('auditActionFilter')?.addEventListener('change', loadAuditLogs);

    await loadAuditLogs();
}

async function loadAuditLogs() {
    const body = $('auditLogTableBody');

    if (!body) return;

    const search = $('auditSearch')?.value.trim() || '';
    const action = $('auditActionFilter')?.value || '';

    body.innerHTML = `
        <tr>
            <td colspan="8" class="empty-row">
                Loading audit logs...
            </td>
        </tr>
    `;

    try {
        const params = new URLSearchParams();

        if (search) {
            params.set('search', search);
        }

        if (action) {
            params.set('action', action);
        }

        const query = params.toString();
        const endpoint = 'audit_logs.php' + (query ? '?' + query : '');

        const data = await api(endpoint);

        const logs = data.logs || [];

        $('auditLogCount').textContent = String(logs.length);

        $('auditLatestActivity').textContent = logs.length
            ? formatAuditDate(logs[0].created_at)
            : '—';

        if (!logs.length) {
            body.innerHTML = `
                <tr>
                    <td colspan="8" class="empty-row">
                        No audit records found.
                    </td>
                </tr>
            `;
            return;
        }

        body.innerHTML = logs.map(log => `
            <tr>
                <td>${esc(log.log_id)}</td>
                <td>${esc(formatAuditDate(log.created_at))}</td>
                <td>
                    <strong>${esc(log.actor_name)}</strong>
                    <small class="audit-email">
                        ${esc(log.actor_email || '')}
                    </small>
                </td>
                <td>
                    <span class="audit-action ${auditActionClass(log.action)}">
                        ${esc(log.action)}
                    </span>
                </td>
                <td>${esc(log.entity_type || '—')}</td>
                <td>${esc(log.entity_id || '—')}</td>
                <td class="audit-description">
                    ${esc(log.description || '—')}
                </td>
                <td>${esc(log.ip_address || '—')}</td>
            </tr>
        `).join('');

    } catch (error) {
        body.innerHTML = `
            <tr>
                <td colspan="8" class="empty-row">
                    Unable to load audit logs.
                </td>
            </tr>
        `;

        showMessage('auditLogMessage', error.message, true);
    }
}

function formatAuditDate(value) {
    if (!value) return '—';

    const date = new Date(String(value).replace(' ', 'T'));

    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    return date.toLocaleString();
}

function auditActionClass(action) {
    const value = String(action || '').toUpperCase();

    if (value === 'LOGIN' || value === 'CREATE' || value === 'APPROVE') {
        return 'audit-positive';
    }

    if (value === 'DELETE' || value === 'REJECT' || value === 'SECURITY') {
        return 'audit-warning';
    }

    return 'audit-neutral';
}

/*
|--------------------------------------------------------------------------
| HR Security Alerts
|--------------------------------------------------------------------------
*/

async function initSecurityAlerts() {
    if (!currentUser || normalizeRole(currentUser.role) !== 'HR') {
        location.href = basePath() + 'dashboard.php';
        return;
    }

    $('refreshSecurityAlerts')?.addEventListener(
        'click',
        loadSecurityAlerts
    );

    $('securityAlertSearch')?.addEventListener(
        'input',
        loadSecurityAlerts
    );

    $('securitySeverityFilter')?.addEventListener(
        'change',
        loadSecurityAlerts
    );

    $('securityStatusFilter')?.addEventListener(
        'change',
        loadSecurityAlerts
    );

    $('securityAlertTableBody')?.addEventListener(
        'click',
        handleSecurityAlertAction
    );

    await loadSecurityAlerts();
}

async function loadSecurityAlerts() {
    const body = $('securityAlertTableBody');

    if (!body) return;

    const search = $('securityAlertSearch')?.value.trim() || '';
    const severity = $('securitySeverityFilter')?.value || '';
    const status = $('securityStatusFilter')?.value || '';

    body.innerHTML = `
        <tr>
            <td colspan="8" class="empty-row">
                Loading security alerts...
            </td>
        </tr>
    `;

    try {
        const params = new URLSearchParams();

        if (search) params.set('search', search);
        if (severity) params.set('severity', severity);
        if (status) params.set('status', status);

        const query = params.toString();

        const endpoint = 'security_alerts.php' +
            (query ? '?' + query : '');

        const data = await api(endpoint);

        const summary = data.summary || {};

        $('securityTotalAlerts').textContent =
            String(summary.total ?? 0);

        $('securityOpenAlerts').textContent =
            String(summary.open ?? 0);

        $('securityAcknowledgedAlerts').textContent =
            String(summary.acknowledged ?? 0);

        $('securityResolvedAlerts').textContent =
            String(summary.resolved ?? 0);

        $('securityHighPriorityAlerts').textContent =
            String(summary.high_priority_open ?? 0);

        const alerts = data.alerts || [];

        if (!alerts.length) {
            body.innerHTML = `
                <tr>
                    <td colspan="8" class="empty-row">
                        No security alerts found.
                    </td>
                </tr>
            `;

            showMessage(
                'securityAlertMessage',
                'Security alerts loaded successfully.'
            );

            return;
        }

        body.innerHTML = alerts.map(alert => {
            const currentStatus = String(alert.status || '').toUpperCase();

            let actions = '';

            if (currentStatus === 'OPEN') {
                actions = `
                    <button
                        type="button"
                        class="small-btn security-acknowledge-btn"
                        data-alert-id="${esc(alert.alert_id)}"
                        data-alert-status="ACKNOWLEDGED"
                    >
                        Acknowledge
                    </button>

                    <button
                        type="button"
                        class="small-btn approve-btn"
                        data-alert-id="${esc(alert.alert_id)}"
                        data-alert-status="RESOLVED"
                    >
                        Resolve
                    </button>
                `;
            } else if (currentStatus === 'ACKNOWLEDGED') {
                actions = `
                    <button
                        type="button"
                        class="small-btn approve-btn"
                        data-alert-id="${esc(alert.alert_id)}"
                        data-alert-status="RESOLVED"
                    >
                        Resolve
                    </button>
                `;
            } else {
                actions = '<span class="security-no-action">No action needed</span>';
            }

            return `
                <tr>
                    <td>${esc(alert.alert_id)}</td>

                    <td>
                        ${esc(formatAuditDate(alert.created_at))}
                    </td>

                    <td>
                        <strong>${esc(alert.actor_name)}</strong>
                        <small class="audit-email">
                            ${esc(alert.actor_email || 'No email recorded')}
                        </small>
                    </td>

                    <td class="security-description">
                        <strong>${esc(alert.title)}</strong>
                        <p>${esc(alert.description)}</p>
                        <small>${esc(alert.alert_type)}</small>
                    </td>

                    <td>
                        <span class="security-severity severity-${esc(
                            String(alert.severity || '').toLowerCase()
                        )}">
                            ${esc(alert.severity)}
                        </span>
                    </td>

                    <td>${esc(alert.ip_address || '—')}</td>

                    <td>
                        <span class="security-status status-${esc(
                            currentStatus.toLowerCase()
                        )}">
                            ${esc(currentStatus)}
                        </span>
                    </td>

                    <td class="security-actions">
                        ${actions}
                    </td>
                </tr>
            `;
        }).join('');

        showMessage(
            'securityAlertMessage',
            `${alerts.length} security alert(s) loaded.`
        );

    } catch (error) {
        body.innerHTML = `
            <tr>
                <td colspan="8" class="empty-row">
                    Unable to load security alerts.
                </td>
            </tr>
        `;

        showMessage(
            'securityAlertMessage',
            error.message,
            true
        );
    }
}

async function handleSecurityAlertAction(event) {
    const button = event.target.closest('[data-alert-id]');

    if (!button) return;

    const alertId = Number(button.dataset.alertId);
    const newStatus = button.dataset.alertStatus;

    if (!alertId || !newStatus) return;

    const actionText = newStatus === 'ACKNOWLEDGED'
        ? 'acknowledge'
        : 'resolve';

    const confirmed = window.confirm(
        `Are you sure you want to ${actionText} security alert #${alertId}?`
    );

    if (!confirmed) return;

    button.disabled = true;

    try {
        const result = await api('security_alerts.php', {
            method: 'POST',
            body: JSON.stringify({
                alert_id: alertId,
                status: newStatus
            })
        });

        showMessage(
            'securityAlertMessage',
            result.message
        );

        await loadSecurityAlerts();

    } catch (error) {
        showMessage(
            'securityAlertMessage',
            error.message,
            true
        );

        button.disabled = false;
    }
}
