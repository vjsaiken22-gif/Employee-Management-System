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
            $('correctionMessage');

        if (messageNode) {
            messageNode.textContent = error.message;
        }

        if (error.message.toLowerCase().includes('log in')) {
            location.href = basePath() + 'index.php';
        }
    }
});

async function initializePage() {
    if ($('hrDashboard') || $('employeeDashboard')) {
        await loadDashboard();
    }

    if ($('hrQrScannerPage')) {
        await initHrQrScanner();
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
        // Start QR generation independently of attendance history.
        initializeEmployeeQr();

        // Attendance history should not prevent QR generation.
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
| Employee QR Code
|--------------------------------------------------------------------------
*/

let qrRefreshTimer = null;
let qrCountdownTimer = null;
let qrSecondsRemaining = 60;
let qrRequestInProgress = false;

function initializeEmployeeQr() {
    const qrContainer = $('employeeQrCode');

    // Do nothing if this page has no employee QR panel.
    if (!qrContainer) return;

    if (typeof QRCode === 'undefined') {
        showMessage(
            'qrStatus',
            'QR library could not be loaded. Check your internet connection.',
            true
        );
        return;
    }

    generateEmployeeQr();

    // Update the visible countdown once per second.
    if (qrCountdownTimer) {
        clearInterval(qrCountdownTimer);
    }

    qrCountdownTimer = setInterval(() => {
        if (qrSecondsRemaining > 0) {
            qrSecondsRemaining--;
        }

        const countdown = $('qrCountdown');

        if (countdown) {
            countdown.textContent = String(qrSecondsRemaining);
        }
    }, 1000);

    // Refresh the token before its 60-second expiration.
    if (qrRefreshTimer) {
        clearInterval(qrRefreshTimer);
    }

    qrRefreshTimer = setInterval(() => {
        generateEmployeeQr();
    }, 55000);
}

async function generateEmployeeQr() {
    if (qrRequestInProgress) return;

    const qrContainer = $('employeeQrCode');
    const status = $('qrStatus');

    if (!qrContainer) return;

    qrRequestInProgress = true;

    if (status) {
        status.textContent = 'Generating a new QR code...';
        status.style.color = '#475569';
    }

    try {
        const result = await api('employee_qr.php', {
            method: 'POST',
            body: JSON.stringify({})
        });

        if (!result.token) {
            throw new Error('The server did not return a QR token.');
        }

        // Remove the previous QR code.
        qrContainer.innerHTML = '';

        // Render the new QR code.
        new QRCode(qrContainer, {
            text: result.token,
            width: 220,
            height: 220,
            colorDark: '#111827',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.H
        });

        qrSecondsRemaining = Number(result.expires_in) || 60;

        const countdown = $('qrCountdown');

        if (countdown) {
            countdown.textContent = String(qrSecondsRemaining);
        }

        if (status) {
            status.textContent = 'QR code ready. Present it to HR.';
            status.style.color = '#166534';
        }

    } catch (error) {
        qrContainer.innerHTML = `
            <p style="color: #b91c1c; padding: 30px;">
                QR code unavailable.
            </p>
        `;

        if (status) {
            status.textContent = error.message;
            status.style.color = '#b91c1c';
        }

        qrSecondsRemaining = 0;

        const countdown = $('qrCountdown');

        if (countdown) {
            countdown.textContent = '0';
        }

    } finally {
        qrRequestInProgress = false;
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
        employee.position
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
                <td colspan="7" class="empty-row">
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

function openEmployeeForm(show = true) {
    const panel = $('employeeFormPanel');

    if (!panel) return;

    panel.hidden = !show;

    if (!show) {
        $('employeeForm')?.reset();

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
        // HR reviews requests; HR must not submit employee requests.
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
| HR QR Attendance Scanner
|--------------------------------------------------------------------------
*/

let hrQrScanner = null;
let hrQrScanLocked = false;
let hrScannedToken = '';
let hrNextAction = '';

async function initHrQrScanner() {
    if (!currentUser || normalizeRole(currentUser.role) !== 'HR') {
        location.href = basePath() + 'dashboard.php';
        return;
    }

    const startButton = $('startQrScanner');
    const scanAnotherButton = $('scanAnotherQr');
    const timeInButton = $('recordTimeIn');
    const timeOutButton = $('recordTimeOut');

    if (!startButton || !scanAnotherButton || !timeInButton || !timeOutButton) {
        console.error('HR QR scanner page is missing one or more required controls.');
        return;
    }

    startButton.addEventListener('click', startHrQrCamera);

    scanAnotherButton.addEventListener('click', async () => {
        hideHrEmployeePreview();
        await startHrQrCamera();
    });

    timeInButton.addEventListener('click', () => {
        submitHrAttendance('TIME_IN');
    });

    timeOutButton.addEventListener('click', () => {
        submitHrAttendance('TIME_OUT');
    });

    if (typeof Html5Qrcode === 'undefined') {
        showMessage(
            'scannerMessage',
            'QR scanner library failed to load. Check your internet connection.',
            true
        );
        startButton.disabled = true;
    }
}

async function startHrQrCamera() {
    if (typeof Html5Qrcode === 'undefined') {
        showMessage(
            'scannerMessage',
            'QR scanner library is unavailable.',
            true
        );
        return;
    }

    const startButton = $('startQrScanner');
    if (!startButton) return;

    hrQrScanLocked = false;
    hrScannedToken = '';
    hrNextAction = '';

    startButton.disabled = true;
    startButton.textContent = 'Starting camera...';

    try {
        if (!hrQrScanner) {
            hrQrScanner = new Html5Qrcode('qrReader');
        }

        await hrQrScanner.start(
            { facingMode: 'environment' },
            {
                fps: 10,
                qrbox: { width: 240, height: 240 },
                aspectRatio: 1.0
            },
            decodedText => handleHrQrDecoded(decodedText),
            () => {}
        );

        showMessage(
            'scannerMessage',
            'Camera active. Point it at an employee QR code.'
        );
    } catch (error) {
        showMessage(
            'scannerMessage',
            'Could not start camera: ' + error.message +
            '. Allow camera access and use localhost or HTTPS.',
            true
        );
    } finally {
        startButton.disabled = false;
        startButton.textContent = 'Start Camera';
    }
}

async function stopHrQrCamera() {
    if (hrQrScanner && hrQrScanner.isScanning) {
        try {
            await hrQrScanner.stop();
        } catch (error) {
            console.warn('Could not stop QR camera:', error);
        }
    }
}

async function handleHrQrDecoded(decodedText) {
    if (hrQrScanLocked) return;

    hrQrScanLocked = true;
    hrScannedToken = String(decodedText || '').trim();

    await stopHrQrCamera();

    showMessage(
        'scannerMessage',
        'QR detected. Verifying employee...'
    );

    try {
        const result = await api('hr_scan_employee_qr.php', {
            method: 'POST',
            body: JSON.stringify({
                token: hrScannedToken,
                action: 'PREVIEW'
            })
        });

        $('scannedEmployeeName').textContent =
            result.employee.name;

        $('scannedEmployeeId').textContent =
            result.employee.employee_id;

        $('scannedEmployeeDepartment').textContent =
            result.employee.department || 'Not specified';

        $('scannedAttendanceState').textContent =
            result.attendance_state;

        hrNextAction = result.next_action;

        $('recordTimeIn').hidden = hrNextAction !== 'TIME_IN';
        $('recordTimeOut').hidden = hrNextAction !== 'TIME_OUT';

        $('employeePreview').hidden = false;

        if (hrNextAction === 'COMPLETED') {
            showMessage(
                'scannerMessage',
                'Attendance is already complete for today. Scan another employee.',
                true
            );
        } else {
            showMessage(
                'scannerMessage',
                'Employee verified. Confirm the attendance action below.'
            );
        }
    } catch (error) {
        showMessage('scannerMessage', error.message, true);

        $('employeePreview').hidden = false;
        $('scannedEmployeeName').textContent = 'QR verification failed';
        $('scannedEmployeeId').textContent = '—';
        $('scannedEmployeeDepartment').textContent = '—';
        $('scannedAttendanceState').textContent = '—';

        $('recordTimeIn').hidden = true;
        $('recordTimeOut').hidden = true;

        hrNextAction = '';
    }
}

async function submitHrAttendance(action) {
    if (!hrScannedToken || action !== hrNextAction) return;

    $('recordTimeIn').disabled = true;
    $('recordTimeOut').disabled = true;

    showMessage('scannerMessage', 'Recording attendance...');

    try {
        const result = await api('hr_scan_employee_qr.php', {
            method: 'POST',
            body: JSON.stringify({
                token: hrScannedToken,
                action
            })
        });

        showMessage('scannerMessage', result.message);

        $('scannedAttendanceState').textContent =
            action === 'TIME_IN'
                ? 'Time In recorded'
                : 'Time In and Time Out recorded';

        $('recordTimeIn').hidden = true;
        $('recordTimeOut').hidden = true;

        hrNextAction = '';
        hrScannedToken = '';
    } catch (error) {
        showMessage('scannerMessage', error.message, true);

        $('recordTimeIn').hidden = true;
        $('recordTimeOut').hidden = true;

        hrNextAction = '';
        hrScannedToken = '';
    } finally {
        $('recordTimeIn').disabled = false;
        $('recordTimeOut').disabled = false;
    }
}

function hideHrEmployeePreview() {
    $('employeePreview').hidden = true;

    $('recordTimeIn').hidden = true;
    $('recordTimeOut').hidden = true;

    $('recordTimeIn').disabled = false;
    $('recordTimeOut').disabled = false;

    hrScannedToken = '';
    hrNextAction = '';
    hrQrScanLocked = false;
}
