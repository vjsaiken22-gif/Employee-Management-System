<?php
require_once __DIR__ . '/../backend/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

if (strtoupper($_SESSION['role']) !== 'HR') {
    http_response_code(403);
    exit('Access denied.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Management</title>
    <link rel="stylesheet" href="../css/style.css">
</head>

<body class="dashboard-page">

<header class="topbar">
    <div>
        <h2>Employee Management System</h2>
        <p>Employee Management</p>
    </div>
    <button id="logoutBtn" class="logout-btn" type="button">Log Out</button>
</header>

<main class="dashboard-container">

    <a class="back-link" href="../dashboard.php">← Back to Dashboard</a>

    <div class="page-heading">
        <div>
            <h1>Employee Records</h1>
            <p>Create accounts and manage employee information.</p>
        </div>

        <button class="action-btn" id="showEmployeeForm" type="button">
            + Add Employee
        </button>
    </div>

    <input
        class="search-input"
        id="employeeSearch"
        placeholder="Search by name, email, department, or workplace..."
    >

    <section class="form-panel" id="employeeFormPanel" hidden>

        <h2 id="employeeFormTitle">Add Employee Account</h2>

        <form id="employeeForm">

            <input type="hidden" id="editEmployeeId">

            <label for="employeeName">Full Name</label>
            <input id="employeeName" required>

            <label for="employeeEmail">Email</label>
            <input type="email" id="employeeEmail" required>

            <label for="employeePassword">
                Initial Password
                <small>(12+ characters for new accounts)</small>
            </label>
            <input type="password" id="employeePassword" minlength="12">

            <label for="employeeDepartment">Department</label>
            <input id="employeeDepartment">

            <label for="employeePosition">Position</label>
            <input id="employeePosition">

            <label for="employeeWorkplace">Assigned Workplace</label>
            <select id="employeeWorkplace" required>
                <option value="">Loading workplaces...</option>
            </select>

            <label for="employeeStatus">Status</label>
            <select id="employeeStatus">
                <option value="ACTIVE">Active</option>
                <option value="INACTIVE">Inactive</option>
            </select>

            <div class="form-actions">
                <button class="action-btn" type="submit">
                    Save Employee
                </button>

                <button
                    class="cancel-btn"
                    type="button"
                    id="cancelEmployeeForm"
                >
                    Cancel
                </button>
            </div>

            <p
                id="employeeMessage"
                class="feedback-message"
                aria-live="polite"
            ></p>

        </form>
    </section>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Department</th>
                    <th>Position</th>
                    <th>Assigned Workplace</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody id="employeeTableBody">
                <tr>
                    <td colspan="8" class="empty-row">
                        Loading employees...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

</main>

<script src="../js/app.js"></script>

</body>
</html>
