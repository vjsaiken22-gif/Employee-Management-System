<?php
require_once __DIR__ . '/backend/bootstrap.php';
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Employee Management System — Login</title><link rel="stylesheet" href="css/style.css">
</head>
<body class="login-page">
<main class="login-container">
  <header class="login-header"><h1>Employee Management System</h1><p>Sign in to manage attendance</p></header>
  <form id="loginForm">
    <label for="email">Email</label><input type="email" id="email" autocomplete="username" required>
    <label for="password">Password</label><input type="password" id="password" autocomplete="current-password" required>
    <p id="loginError" class="error-message" aria-live="polite"></p>
    <button type="submit">Log In</button>
  </form>
  <p class="demo-disclaimer">Use the account provided by HR.</p>
</main>
<script src="js/app.js"></script>
</body></html>
