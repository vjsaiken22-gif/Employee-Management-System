<?php
require_once __DIR__ . '/../backend/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

if (strtoupper((string)$_SESSION['role']) !== 'HR') {
    http_response_code(403);
    exit('Access denied.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>QR Attendance Scanner</title>

    <link rel="stylesheet" href="../css/style.css">

    <style>
        .scanner-card {
            background: #fff;
            padding: 24px;
            border-radius: 12px;
            max-width: 720px;
            box-shadow: 0 3px 12px rgba(15,23,42,.06);
        }

        #qrReader {
            width: 100%;
            max-width: 520px;
            margin: 18px auto;
        }

        .scanner-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 18px;
        }

        .scanner-actions button,
        .scanner-primary {
            padding: 12px 18px;
            border: 0;
            border-radius: 7px;
            background: #1e40af;
            color: white;
            font-weight: bold;
            cursor: pointer;
        }

        .scanner-actions button:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        .scanner-actions .secondary {
            background: #475569;
        }

        .employee-preview {
            margin-top: 20px;
            padding: 18px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
        }

        .scanner-note {
            color: #64748b;
            font-size: 14px;
            line-height: 1.5;
        }

        #scannerMessage {
            min-height: 1.5em;
            margin-top: 14px;
        }
    </style>
</head>

<body class="dashboard-page">

<header class="topbar">
    <div>
        <h2>Employee Management System</h2>
        <p>HR QR Attendance Scanner</p>
    </div>

    <button id="logoutBtn" class="logout-btn" type="button">
        Log Out
    </button>
</header>

<main class="dashboard-container">

    <a href="../dashboard.php">← Back to Dashboard</a>

    <section class="welcome-section">
        <h1>Scan Employee QR Code</h1>
        <p>
            Point your phone or tablet camera at the employee's
            current QR code. Detection happens automatically.
        </p>
    </section>

    <section class="scanner-card" id="hrQrScannerPage">

        <button
            id="startQrScanner"
            class="scanner-primary"
            type="button">
            Start Camera
        </button>

        <div id="qrReader"></div>

        <p class="scanner-note">
            Allow camera access when prompted.
            Use the rear camera when available.
            Employee QR tokens expire after 60 seconds.
        </p>

        <p
            id="scannerMessage"
            class="feedback-message"
            aria-live="polite">
            Camera is not running.
        </p>

        <div id="employeePreview" class="employee-preview" hidden>

            <h2 id="scannedEmployeeName">Employee</h2>

            <p>
                Employee ID:
                <strong id="scannedEmployeeId">—</strong>
            </p>

            <p>
                Department:
                <strong id="scannedEmployeeDepartment">—</strong>
            </p>

            <p>
                Today's attendance:
                <strong id="scannedAttendanceState">—</strong>
            </p>

            <div class="scanner-actions">

                <button id="recordTimeIn" type="button" hidden>
                    Record Time In
                </button>

                <button id="recordTimeOut" type="button" hidden>
                    Record Time Out
                </button>

                <button
                    id="scanAnotherQr"
                    class="secondary"
                    type="button">
                    Scan Another Employee
                </button>

            </div>
        </div>

    </section>

</main>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="../js/app.js?v=20261109-hrqr1"></script>

</body>
</html>
