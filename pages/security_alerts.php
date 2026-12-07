<?php
require_once __DIR__ . '/../backend/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

if (strtoupper((string)($_SESSION['role'] ?? '')) !== 'HR') {
    http_response_code(403);
    exit('Access denied.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Security Alerts</title>
    <link rel="stylesheet" href="../css/style.css">
</head>

<body class="dashboard-page">

<header class="topbar">
    <div>
        <h2>Employee Management System</h2>
        <p>Security Alerts</p>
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
        <h1>Security Alerts</h1>
        <p>
            Review suspicious login activity, account lockouts, and other
            security events detected by the system.
        </p>
    </section>

    <section class="stats-grid security-stats">

        <div class="stat-card">
            <p>Total Alerts</p>
            <h3 id="securityTotalAlerts">0</h3>
        </div>

        <div class="stat-card">
            <p>Open Alerts</p>
            <h3 id="securityOpenAlerts">0</h3>
        </div>

        <div class="stat-card">
            <p>Acknowledged</p>
            <h3 id="securityAcknowledgedAlerts">0</h3>
        </div>

        <div class="stat-card">
            <p>Resolved</p>
            <h3 id="securityResolvedAlerts">0</h3>
        </div>

        <div class="stat-card">
            <p>High-Priority Open</p>
            <h3 id="securityHighPriorityAlerts">0</h3>
        </div>

    </section>

    <div class="page-heading">
        <div>
            <h2>Detected Security Events</h2>
            <p class="page-description">
                Showing up to 200 alerts, ordered by severity and date.
            </p>
        </div>

        <button
            type="button"
            class="secondary-btn"
            id="refreshSecurityAlerts"
        >
            Refresh Alerts
        </button>
    </div>

    <div class="security-filters">

        <input
            type="search"
            id="securityAlertSearch"
            class="search-input"
            placeholder="Search account, alert, description, or IP..."
            autocomplete="off"
        >

        <select id="securitySeverityFilter">
            <option value="">All Severities</option>
            <option value="CRITICAL">Critical</option>
            <option value="HIGH">High</option>
            <option value="MEDIUM">Medium</option>
            <option value="LOW">Low</option>
        </select>

        <select id="securityStatusFilter">
            <option value="">All Statuses</option>
            <option value="OPEN">Open</option>
            <option value="ACKNOWLEDGED">Acknowledged</option>
            <option value="RESOLVED">Resolved</option>
        </select>

    </div>

    <p
        id="securityAlertMessage"
        class="feedback-message"
        aria-live="polite"
    ></p>

    <div class="table-wrapper">
        <table class="security-alert-table">
            <thead>
                <tr>
                    <th>Alert ID</th>
                    <th>Date &amp; Time</th>
                    <th>Account</th>
                    <th>Alert</th>
                    <th>Severity</th>
                    <th>IP Address</th>
                    <th>Status</th>
                    <th>Review Action</th>
                </tr>
            </thead>

            <tbody id="securityAlertTableBody">
                <tr>
                    <td colspan="8" class="empty-row">
                        Loading security alerts...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

</main>

<script src="../js/app.js"></script>

</body>
</html>
