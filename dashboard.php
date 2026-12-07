<?php
require_once __DIR__ . '/backend/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$user = [
    'user_id' => (int)$_SESSION['user_id'],
    'name' => (string)($_SESSION['name'] ?? 'User'),
    'role' => strtoupper((string)($_SESSION['role'] ?? ''))
];

$isHR = $user['role'] === 'HR';
$isEmployee = $user['role'] === 'EMPLOYEE';

$dashboardMessage = '';
$dashboardMessageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isHR) {
    $sentToken = (string)($_POST['csrf_token'] ?? '');
    $storedToken = (string)($_SESSION['csrf_token'] ?? '');

    $requestId = filter_var(
        $_POST['request_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $decision = strtoupper(trim((string)($_POST['decision'] ?? '')));
    $reviewNotes = trim((string)($_POST['review_notes'] ?? ''));

    if (!$storedToken || !$sentToken || !hash_equals($storedToken, $sentToken)) {
        $dashboardMessage = 'Your security token expired. Refresh the page and try again.';
        $dashboardMessageType = 'error';

    } elseif (
        !$requestId ||
        !in_array($decision, ['APPROVED', 'REJECTED'], true)
    ) {
        $dashboardMessage = 'Invalid attendance verification review request.';
        $dashboardMessageType = 'error';

    } else {
        try {
            $pdo->beginTransaction();

            $requestStmt = $pdo->prepare("
                SELECT
                    request_id,
                    employee_id,
                    workplace_id,
                    request_type,
                    request_status
                FROM attendance_verification_requests
                WHERE request_id = ?
                FOR UPDATE
            ");

            $requestStmt->execute([$requestId]);
            $verification = $requestStmt->fetch(PDO::FETCH_ASSOC);

            if (!$verification) {
                throw new RuntimeException(
                    'Attendance verification request not found.'
                );
            }

            if ($verification['request_status'] !== 'PENDING') {
                throw new RuntimeException(
                    'This request has already been reviewed.'
                );
            }

            if ($decision === 'APPROVED') {
                $employeeId = (int)$verification['employee_id'];
                $requestType = strtoupper(
                    (string)$verification['request_type']
                );

                if (!in_array($requestType, ['TIME_IN', 'TIME_OUT'], true)) {
                    throw new RuntimeException(
                        'This request has an invalid attendance type.'
                    );
                }

                $attendanceStmt = $pdo->prepare("
                    SELECT record_id, time_in, time_out
                    FROM attendance_records
                    WHERE employee_id = ?
                      AND attendance_date = CURDATE()
                    LIMIT 1
                    FOR UPDATE
                ");

                $attendanceStmt->execute([$employeeId]);
                $attendance = $attendanceStmt->fetch(PDO::FETCH_ASSOC);

                if ($requestType === 'TIME_IN') {
                    if ($attendance && !empty($attendance['time_in'])) {
                        throw new RuntimeException(
                            'This employee already has a time-in record for today.'
                        );
                    }

                    if ($attendance) {
                        $updateAttendance = $pdo->prepare("
                            UPDATE attendance_records
                            SET time_in = NOW(), status = 'PRESENT'
                            WHERE record_id = ?
                        ");

                        $updateAttendance->execute([
                            (int)$attendance['record_id']
                        ]);

                    } else {
                        $insertAttendance = $pdo->prepare("
                            INSERT INTO attendance_records (
                                employee_id,
                                workplace_id,
                                attendance_date,
                                time_in,
                                status
                            )
                            VALUES (?, ?, CURDATE(), NOW(), 'PRESENT')
                        ");

                        $insertAttendance->execute([
                            $employeeId,
                            (int)$verification['workplace_id']
                        ]);
                    }

                } else {
                    if (!$attendance || empty($attendance['time_in'])) {
                        throw new RuntimeException(
                            'The employee must have an approved time-in before time-out.'
                        );
                    }

                    if (!empty($attendance['time_out'])) {
                        throw new RuntimeException(
                            'This employee already has a time-out record for today.'
                        );
                    }

                    $updateAttendance = $pdo->prepare("
                        UPDATE attendance_records
                        SET time_out = NOW()
                        WHERE record_id = ?
                    ");

                    $updateAttendance->execute([
                        (int)$attendance['record_id']
                    ]);
                }
            }

            $reviewStmt = $pdo->prepare("
                UPDATE attendance_verification_requests
                SET
                    request_status = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW(),
                    review_notes = ?
                WHERE request_id = ?
                  AND request_status = 'PENDING'
            ");

            $reviewStmt->execute([
                $decision,
                $user['user_id'],
                $reviewNotes !== '' ? $reviewNotes : null,
                $requestId
            ]);

            if ($reviewStmt->rowCount() !== 1) {
                throw new RuntimeException(
                    'The request could not be updated. Refresh and try again.'
                );
            }

            $pdo->commit();

            write_audit_log(
                $pdo,
                $decision === 'APPROVED' ? 'APPROVE' : 'REJECT',
                'ATTENDANCE_VERIFICATION',
                (string)$requestId,
                'HR ' . strtolower($decision) .
                    ' attendance verification request for employee ID ' .
                    (string)$verification['employee_id'] . '.'
            );

            $dashboardMessage = $decision === 'APPROVED'
                ? 'Attendance request approved. The attendance record has been updated.'
                : 'Attendance request rejected.';

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $dashboardMessage = $e->getMessage();
            $dashboardMessageType = 'error';

            error_log(
                'Attendance verification review error: ' . $e->getMessage()
            );
        }
    }
}

$verificationRequests = [];

$dashboardStats = [
    'active_employees' => 0,
    'today_records' => 0,
    'pending_corrections' => 0,
    'pending_verifications' => 0
];

if ($isHR) {
    $dashboardStats['active_employees'] = (int)$pdo->query("
        SELECT COUNT(*)
        FROM employees
        WHERE employment_status = 'ACTIVE'
    ")->fetchColumn();

    $dashboardStats['today_records'] = (int)$pdo->query("
        SELECT COUNT(*)
        FROM attendance_records
        WHERE attendance_date = CURDATE()
    ")->fetchColumn();

    $dashboardStats['pending_corrections'] = (int)$pdo->query("
        SELECT COUNT(*)
        FROM correction_requests
        WHERE request_status = 'PENDING'
    ")->fetchColumn();

    $dashboardStats['pending_verifications'] = (int)$pdo->query("
        SELECT COUNT(*)
        FROM attendance_verification_requests
        WHERE request_status = 'PENDING'
    ")->fetchColumn();

    $verificationStmt = $pdo->query("
        SELECT
            avr.request_id,
            avr.employee_id,
            avr.workplace_id,
            avr.request_type,
            avr.request_status,
            avr.requested_at,
            avr.latitude,
            avr.longitude,
            avr.distance_meters,
            avr.within_radius,
            avr.gps_accuracy_meters,
            avr.review_notes,
            u.name AS employee_name,
            w.name AS workplace_name,
            w.allowed_radius
        FROM attendance_verification_requests avr
        INNER JOIN employees e
            ON e.employee_id = avr.employee_id
        INNER JOIN users u
            ON u.user_id = e.user_id
        LEFT JOIN workplaces w
            ON w.workplace_id = avr.workplace_id
        ORDER BY
            CASE
                WHEN avr.request_status = 'PENDING' THEN 0
                ELSE 1
            END,
            avr.requested_at DESC
        LIMIT 100
    ");

    $verificationRequests = $verificationStmt->fetchAll(PDO::FETCH_ASSOC);

    // Coordinates are encrypted at rest. Decrypt only for the HR dashboard.
    foreach ($verificationRequests as &$verificationRequest) {
        $verificationRequest['latitude'] = decrypt_sensitive_value(
            $verificationRequest['latitude'] !== null
                ? (string)$verificationRequest['latitude']
                : null
        );
        $verificationRequest['longitude'] = decrypt_sensitive_value(
            $verificationRequest['longitude'] !== null
                ? (string)$verificationRequest['longitude']
                : null
        );
    }
    unset($verificationRequest);
}

$csrfToken = csrf_token();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta
        name="csrf-token"
        content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
    >

    <title>Dashboard — Employee Management System</title>

    <link rel="stylesheet" href="css/style.css">

    <style>
        [hidden] {
            display: none !important;
        }

        .verification-section {
            margin-top: 30px;
        }

        .verification-section h2 {
            margin-bottom: 8px;
        }

        .verification-table-wrap {
            overflow-x: auto;
            background: #fff;
            border-radius: 10px;
        }

        .verification-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
        }

        .verification-table th,
        .verification-table td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            vertical-align: top;
        }

        .verification-table th {
            background: #f8fafc;
            white-space: nowrap;
        }

        .verification-actions {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 150px;
        }

        .verification-actions textarea {
            width: 100%;
            min-height: 55px;
            padding: 7px;
            resize: vertical;
        }

        .verification-actions button {
            padding: 7px 10px;
            border: 0;
            border-radius: 5px;
            cursor: pointer;
            color: #fff;
        }

        .verification-actions button[data-decision="APPROVED"] {
            background: #15803d;
        }

        .verification-actions button[data-decision="REJECTED"] {
            background: #b91c1c;
        }

        .verification-actions button:disabled {
            opacity: .55;
            cursor: wait;
        }

        .verification-status {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 20px;
            background: #fef3c7;
            color: #92400e;
            font-size: 12px;
            font-weight: 700;
        }

        .verification-status.approved {
            background: #dcfce7;
            color: #166534;
        }

        .verification-status.rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .dashboard-alert {
            margin: 15px 0;
            padding: 11px 14px;
            border-radius: 7px;
            background: #dcfce7;
            color: #166534;
        }

        .dashboard-alert.error {
            background: #fee2e2;
            color: #991b1b;
        }

        .verification-muted {
            color: #64748b;
            font-size: 13px;
        }
    </style>
</head>

<body class="dashboard-page">

<header class="topbar">
    <div>
        <h2>Employee Management System</h2>
        <p>Dashboard</p>
    </div>

    <button id="logoutBtn" class="logout-btn" type="button">
        Log Out
    </button>
</header>

<main class="dashboard-container">

    <section class="welcome-section">
        <h1 id="welcomeMessage">
            Welcome, <?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>
        </h1>

        <p id="roleMessage">
            <?= $isHR
                ? 'Manage employee records, attendance, and verification requests.'
                : 'Scan your workplace QR code and review your attendance.'
            ?>
        </p>
    </section>

    <?php if ($dashboardMessage !== ''): ?>
        <p class="dashboard-alert <?= $dashboardMessageType === 'error' ? 'error' : '' ?>" role="status">
            <?= htmlspecialchars($dashboardMessage, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <!-- HR DASHBOARD -->

    <section id="hrDashboard" <?= !$isHR ? 'hidden' : '' ?>>

        <div class="stats-grid">

            <div class="stat-card">
                <p>Active employees</p>
                <h3 id="totalEmployees">
                    <?= $dashboardStats['active_employees'] ?>
                </h3>
            </div>

            <div class="stat-card">
                <p>Today's attendance records</p>
                <h3 id="recordCount">
                    <?= $dashboardStats['today_records'] ?>
                </h3>
            </div>

            <div class="stat-card">
                <p>Pending corrections</p>
                <h3 id="pendingCorrections">
                    <?= $dashboardStats['pending_corrections'] ?>
                </h3>
            </div>

            <div class="stat-card">
                <p>Pending attendance verifications</p>
                <h3 id="pendingVerifications">
                    <?= $dashboardStats['pending_verifications'] ?>
                </h3>
            </div>

        </div>

        <nav class="dashboard-nav">

            <a href="pages/employees.php">
                Employee Management
            </a>

            <a href="pages/qr_scanner.php">
                Generate Workplace QR
            </a>

            <a href="pages/attendance.php">
                Attendance Records
            </a>

            <a href="pages/corrections.php">
                Correction Requests
            </a>

            <a href="pages/audit_logs.php">
                Audit Logs
            </a>

            <a href="pages/security_alerts.php">
                Security Alerts
            </a>

            <a href="#attendanceVerificationSection">
                Attendance Verifications (<?= $dashboardStats['pending_verifications'] ?>)
            </a>

        </nav>

        <!-- ATTENDANCE VERIFICATION REQUESTS -->

        <section
            id="attendanceVerificationSection"
            class="verification-section"
        >

            <h2>Attendance Verification Requests</h2>

            <p class="verification-muted">
                Review the employee's GPS location and distance from their
                assigned workplace. Approval is required before attendance
                is recorded.
            </p>

            <p
                id="verificationReviewMessage"
                class="feedback-message"
                aria-live="polite"
            ></p>

            <div class="verification-table-wrap">

                <table class="verification-table">

                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Workplace</th>
                            <th>Type</th>
                            <th>Submitted</th>
                            <th>Distance</th>
                            <th>Allowed radius</th>
                            <th>GPS accuracy</th>
                            <th>Coordinates</th>
                            <th>Status</th>
                            <th>HR Review</th>
                        </tr>
                    </thead>

                    <tbody id="verificationRequestsBody">

                        <?php if (!$verificationRequests): ?>

                            <tr>
                                <td colspan="10" class="empty-row">
                                    No attendance verification requests yet.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($verificationRequests as $request): ?>

                                <?php
                                    $status = strtoupper(
                                        (string)$request['request_status']
                                    );

                                    $within = $request['within_radius'] !== null
                                        && (int)$request['within_radius'] === 1;

                                    $coords = $request['latitude'] !== null
                                        && $request['longitude'] !== null
                                        ? $request['latitude'] . ', ' . $request['longitude']
                                        : '—';
                                ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars(
                                            $request['employee_name'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>

                                        <br>

                                        <span class="verification-muted">
                                            ID: <?= (int)$request['employee_id'] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $request['workplace_name'] ?? 'Unknown workplace',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $request['request_type'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $request['requested_at'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= $request['distance_meters'] !== null
                                            ? number_format((float)$request['distance_meters'], 2) . ' m'
                                            : '—'
                                        ?>

                                        <br>

                                        <span class="verification-muted">
                                            <?= $request['within_radius'] === null
                                                ? 'Unknown'
                                                : ($within ? 'Within radius' : 'Outside radius')
                                            ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= $request['allowed_radius'] ?? '—' ?>
                                    </td>

                                    <td>
                                        <?= $request['gps_accuracy_meters'] !== null
                                            ? number_format((float)$request['gps_accuracy_meters'], 2) . ' m'
                                            : '—'
                                        ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            (string)$coords,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <span class="verification-status <?= strtolower($status) ?>">
                                            <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>

                                    <td>

                                        <?php if ($status === 'PENDING'): ?>

                                            <form
                                                class="verification-actions"
                                                data-verification-review
                                            >

                                                <input
                                                    type="hidden"
                                                    name="request_id"
                                                    value="<?= (int)$request['request_id'] ?>"
                                                >

                                                <textarea
                                                    name="review_notes"
                                                    placeholder="Optional review notes"
                                                ></textarea>

                                                <button
                                                    type="submit"
                                                    data-decision="APPROVED"
                                                >
                                                    Approve
                                                </button>

                                                <button
                                                    type="submit"
                                                    data-decision="REJECTED"
                                                >
                                                    Reject
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span>
                                                <?= htmlspecialchars(
                                                    $request['review_notes'] ?: 'Reviewed',
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </section>


    <!-- EMPLOYEE DASHBOARD -->

    <section id="employeeDashboard" <?= !$isEmployee ? 'hidden' : '' ?>>

        <h2 class="section-title">
            My Recent Attendance
        </h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Time In</th>
                        <th>Time Out</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody id="myAttendanceBody">

                    <tr>
                        <td colspan="4" class="empty-row">
                            Loading...
                        </td>
                    </tr>

                </tbody>

            </table>

        </div>

        <nav class="dashboard-nav">

            <a href="pages/corrections.php">
                Submit / View Correction Requests
            </a>

        </nav>

    </section>

    <p
        id="globalMessage"
        class="feedback-message"
        aria-live="polite"
    ></p>

</main>

<script src="js/app.js?v=20261111-verification-review"></script>

</body>
</html>
