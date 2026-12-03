<?php
require_once __DIR__ . '/../backend/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Correction Requests</title>
    <link rel="stylesheet" href="../css/style.css">
</head>

<body class="dashboard-page">

<header class="topbar">
    <div>
        <h2>Employee Management System</h2>
        <p>Attendance Correction Requests</p>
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
        <h1>Correction Requests</h1>
        <p id="correctionPageDescription">
            Submit and track attendance corrections.
        </p>
    </section>

    <!-- EMPLOYEE-ONLY REQUEST FORM -->
    <section id="correctionFormPanel" class="form-panel">
        <h2>Submit a Request</h2>

        <form id="correctionForm" novalidate>

            <label for="correctionDate">
                Attendance Date *
            </label>
            <input
                type="date"
                id="correctionDate"
                required
            >

            <label for="requestedTimeIn">
                Requested Time In *
            </label>
            <input
                type="time"
                id="requestedTimeIn"
                required
            >

            <label for="requestedTimeOut">
                Requested Time Out *
            </label>
            <input
                type="time"
                id="requestedTimeOut"
                required
            >

            <label for="correctionReason">
                Reason *
            </label>
            <textarea
                id="correctionReason"
                rows="3"
                required
            ></textarea>

            <button class="action-btn" type="submit">
                Submit Request
            </button>

            <p
                id="correctionMessage"
                class="feedback-message"
                aria-live="polite"
            ></p>

        </form>
    </section>

    <h2 class="section-title" id="submittedRequestsTitle">
        My Submitted Requests
    </h2>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Request Date</th>
                    <th>Attendance</th>
                    <th>Reason</th>
                    <th>Status</th>
                    <th id="correctionActionsHeading">Review</th>
                </tr>
            </thead>

            <tbody id="correctionTableBody">
                <tr>
                    <td colspan="6" class="empty-row">
                        Loading correction requests...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

</main>

<script src="../js/app.js"></script>
</body>
</html>
