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
    <title>Audit Logs</title>
    <link rel="stylesheet" href="../css/style.css">
</head>

<body class="dashboard-page">

<header class="topbar">
    <div>
        <h2>Employee Management System</h2>
        <p>Audit Logs</p>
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
        <h1>System Audit Logs</h1>
        <p>
            Review recorded user activities and changes made within the system.
        </p>
    </section>

    <section class="stats-grid audit-stats">
        <div class="stat-card">
            <p>Displayed Records</p>
            <h3 id="auditLogCount">0</h3>
        </div>

        <div class="stat-card">
            <p>Latest Activity</p>
            <h3 id="auditLatestActivity">—</h3>
        </div>

        <div class="stat-card">
            <p>Access Level</p>
            <h3>HR Only</h3>
        </div>
    </section>

    <div class="page-heading">
        <div>
            <h2>Activity History</h2>
            <p class="page-description">
                Showing the latest 100 recorded activities.
            </p>
        </div>

        <button
            type="button"
            class="secondary-btn"
            id="refreshAuditLogs"
        >
            Refresh Logs
        </button>
    </div>

    <div class="audit-filters">
        <input
            type="search"
            id="auditSearch"
            class="search-input"
            placeholder="Search user, action, record, or description..."
            autocomplete="off"
        >

        <select id="auditActionFilter" class="audit-action-filter">
            <option value="">All Actions</option>
            <option value="LOGIN">Login</option>
            <option value="LOGOUT">Logout</option>
            <option value="CREATE">Create</option>
            <option value="UPDATE">Update</option>
            <option value="DELETE">Delete</option>
            <option value="APPROVE">Approve</option>
            <option value="REJECT">Reject</option>
            <option value="SECURITY">Security Event</option>
        </select>
    </div>

    <p
        id="auditLogMessage"
        class="feedback-message"
        aria-live="polite"
    ></p>

    <div class="table-wrapper">
        <table class="audit-table">
            <thead>
                <tr>
                    <th>Log ID</th>
                    <th>Date &amp; Time</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Record Type</th>
                    <th>Record ID</th>
                    <th>Description</th>
                    <th>IP Address</th>
                </tr>
            </thead>

            <tbody id="auditLogTableBody">
                <tr>
                    <td colspan="8" class="empty-row">
                        Loading audit logs...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

</main>

<script src="../js/app.js"></script>

</body>
</html>
