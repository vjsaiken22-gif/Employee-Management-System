<?php
require_once __DIR__ . '/backend/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$user = [
    'name' => $_SESSION['name'],
    'role' => strtoupper($_SESSION['role'])
];

$isHR = $user['role'] === 'HR';
$isEmployee = $user['role'] === 'EMPLOYEE';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard — Employee Management System</title>

    <link rel="stylesheet" href="css/style.css">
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

    <!-- Welcome Section -->
    <section class="welcome-section">

        <h1 id="welcomeMessage">
            Welcome, <?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>
        </h1>

        <p id="roleMessage">
            <?= $isHR
                ? 'Manage employee records and attendance.'
                : 'View your QR code and review your attendance.'
            ?>
        </p>

    </section>


    <!-- ==========================================
         HR DASHBOARD
    =========================================== -->

    <section id="hrDashboard" <?= !$isHR ? 'hidden' : '' ?>>

        <div class="stats-grid">

            <div class="stat-card">
                <p>Active employees</p>
                <h3 id="totalEmployees">—</h3>
            </div>

            <div class="stat-card">
                <p>Today's attendance records</p>
                <h3 id="recordCount">—</h3>
            </div>

            <div class="stat-card">
                <p>Pending corrections</p>
                <h3 id="pendingCorrections">—</h3>
            </div>

        </div>

        <nav class="dashboard-nav">

            <a href="pages/employees.php">
                Employee Management
            </a>

            <a href="pages/qr_scanner.php">
                Scan Employee QR
            </a>

            <a href="pages/attendance.php">
                Attendance Records
            </a>

            <a href="pages/corrections.php">
                Correction Requests
            </a>

        </nav>

    </section>


    <!-- ==========================================
         EMPLOYEE DASHBOARD
    =========================================== -->

    <section id="employeeDashboard" <?= !$isEmployee ? 'hidden' : '' ?>>

        <!-- Employee QR Code Panel -->
        <div class="attendance-panel">

            <h2>My QR Code</h2>

            <p>
                Present this QR code to HR when recording your attendance.
                Your QR code refreshes every 60 seconds.
            </p>

            <div id="employeeQrContainer"
                 style="text-align: center; padding: 20px;">

                <!-- QR Code Display -->
                <div id="employeeQrCode"
                     style="
                        display: inline-block;
                        background: white;
                        padding: 12px;
                        border-radius: 8px;
                        min-width: 220px;
                        min-height: 220px;
                     ">

                    <p style="color: #555;">
                        Preparing your QR code...
                    </p>

                </div>

                <!-- QR Status -->
                <p id="qrStatus"
                   class="feedback-message"
                   aria-live="polite">

                    Waiting for QR generation...

                </p>

                <!-- Countdown -->
                <p>
                    Expires in:
                    <strong id="qrCountdown">60</strong>
                    seconds
                </p>

            </div>

        </div>


        <!-- Employee Attendance History -->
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


        <!-- Employee Navigation -->
        <nav class="dashboard-nav">

            <a href="pages/corrections.php">
                Submit / View Correction Requests
            </a>

        </nav>

    </section>


    <!-- General Feedback -->
    <p id="globalMessage"
       class="feedback-message"
       aria-live="polite">
    </p>

</main>


<!-- QR Code Library -->
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>

<!-- Application JavaScript -->
<script src="js/app.js?v=20261109"></script>


</body>
</html>
