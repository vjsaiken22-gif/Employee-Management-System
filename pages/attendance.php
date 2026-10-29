<?php
require_once __DIR__ . '/../backend/bootstrap.php';
if (empty($_SESSION['user_id'])) { header('Location: ../index.php'); exit; }
if ($_SESSION['role']!=='HR') { http_response_code(403); exit('Access denied.'); }
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Attendance Records</title><link rel="stylesheet" href="../css/style.css"></head>
<body class="dashboard-page"><header class="topbar"><div><h2>Employee Management System</h2><p>Attendance Records</p></div><button id="logoutBtn" class="logout-btn">Log Out</button></header>
<main class="dashboard-container"><a class="back-link" href="../dashboard.php">← Back to Dashboard</a><section class="welcome-section"><h1>Attendance Records</h1><p>Search attendance records by date.</p></section>
<label for="attendanceDate">Date</label><input type="date" id="attendanceDate" class="search-input"><button id="refreshAttendance" class="action-btn">Load Records</button>
<div class="table-wrapper"><table><thead><tr><th>Employee ID</th><th>Name</th><th>Department</th><th>Date</th><th>Time In</th><th>Time Out</th><th>Status</th><th>Total Hours</th></tr></thead><tbody id="attendanceTableBody"><tr><td colspan="8" class="empty-row">Loading...</td></tr></tbody></table></div><p id="attendancePageMessage" class="feedback-message"></p></main><script src="../js/app.js"></script></body></html>
