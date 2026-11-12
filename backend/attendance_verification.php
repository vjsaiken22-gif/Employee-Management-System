<?php
require_once __DIR__ . '/../backend/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

if (strtoupper($_SESSION['role']) !== 'HR') {
    http_response_code(403);
    exit('Access denied. HR access only.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Attendance Verification</title>

    <link rel="stylesheet" href="../css/style.css">
</head>

<body class="dashboard-page">

<header class="topbar">
    <div>
        <h2>Employee Management System</h2>
        <p>Attendance Verification</p>
    </div>

    <button id="logoutBtn" class="logout-btn" type="button">
        Log Out
    </button>
</header>

<main class="dashboard-container">

    <a class="back-link" href="../dashboard.php">
        ← Back to Dashboard
    </a>

    <section class="welcome-section">
        <h1>Attendance Verification Requests</h1>
        <p>
            Review employee attendance submissions and their
            recorded workplace locations.
        </p>
    </section>

    <div class="page-heading">
        <div>
            <h2>Employee Submissions</h2>
            <p>Review pending TIME IN and TIME OUT requests.</p>
        </div>

        <button
            class="action-btn"
            id="refreshVerification"
            type="button"
        >
            Refresh Requests
        </button>
    </div>

    <p
        id="verificationMessage"
        class="feedback-message"
        aria-live="polite"
    ></p>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Request ID</th>
                    <th>Employee</th>
                    <th>Workplace</th>
                    <th>Request Type</th>
                    <th>Request Time</th>
                    <th>Distance</th>
                    <th>Geofence</th>
                    <th>Status</th>
                    <th>HR Review</th>
                </tr>
            </thead>

            <tbody id="verificationTableBody">
                <tr>
                    <td colspan="9" class="empty-row">
                        Loading attendance verification requests...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

</main>

<script src="../js/app.js"></script>

</body>
</html>
