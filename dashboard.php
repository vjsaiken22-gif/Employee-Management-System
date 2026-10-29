<?php
require_once __DIR__ . '/backend/bootstrap.php';
if (empty($_SESSION['user_id'])) { header('Location: index.php'); exit; }
$user=['name'=>$_SESSION['name'],'role'=>$_SESSION['role']];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — Employee Management System</title><link rel="stylesheet" href="css/style.css"></head>
<body class="dashboard-page">
<header class="topbar"><div><h2>Employee Management System</h2><p>Dashboard</p></div><button id="logoutBtn" class="logout-btn">Log Out</button></header>
<main class="dashboard-container">
<section class="welcome-section"><h1 id="welcomeMessage">Welcome, <?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?></h1><p id="roleMessage"><?= $user['role']==='HR'?'Manage employee records and attendance.':'Record and review your attendance.' ?></p></section>
<section id="hrDashboard" <?= $user['role']!=='HR'?'hidden':'' ?>>
<div class="stats-grid">
<div class="stat-card"><p>Active employees</p><h3 id="totalEmployees">—</h3></div>
<div class="stat-card"><p>Today's attendance records</p><h3 id="recordCount">—</h3></div>
<div class="stat-card"><p>Pending corrections</p><h3 id="pendingCorrections">—</h3></div>
</div>
<nav class="dashboard-nav"><a href="pages/employees.php">Employee Management</a><a href="pages/attendance.php">Attendance Records</a><a href="pages/corrections.php">Correction Requests</a></nav>
</section>
<section id="employeeDashboard" <?= $user['role']!=='EMPLOYEE'?'hidden':'' ?>>
<div class="attendance-panel"><h2>Today's Attendance</h2><p>Record your time-in when you arrive and time-out when your shift ends.</p>
<div class="attendance-actions"><button id="timeInBtn" class="action-btn">Time In</button><button id="timeOutBtn" class="action-btn secondary-btn">Time Out</button></div><p id="attendanceMessage" class="feedback-message" aria-live="polite"></p></div>
<h2 class="section-title">My Recent Attendance</h2><div class="table-wrapper"><table><thead><tr><th>Date</th><th>Time In</th><th>Time Out</th><th>Status</th></tr></thead><tbody id="myAttendanceBody"><tr><td colspan="4" class="empty-row">Loading...</td></tr></tbody></table></div>
<nav class="dashboard-nav"><a href="pages/corrections.php">Submit / View Correction Requests</a></nav>
</section>
<p id="globalMessage" class="feedback-message" aria-live="polite"></p>
</main><script src="js/app.js"></script></body></html>
