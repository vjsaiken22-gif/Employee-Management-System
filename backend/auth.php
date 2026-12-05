<?php
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (empty($_SESSION['user_id'])) {
        json_response(['success' => true, 'authenticated' => false]);
    }
    json_response([
        'success' => true,
        'authenticated' => true,
        'user' => [
            'user_id' => (int)$_SESSION['user_id'],
            'name' => $_SESSION['name'],
            'email' => $_SESSION['email'],
            'role' => strtolower($_SESSION['role']),
        ],
        'csrf_token' => csrf_token(),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$data = request_json_or_post();
$email = strtolower(trim((string)($data['email'] ?? '')));
$password = (string)($data['password'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    json_response(['success' => false, 'message' => 'Enter a valid email and password.'], 400);
}

$stmt = $pdo->prepare('SELECT user_id, name, email, password_hash, role, account_status FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash']) ||
    $user['account_status'] !== 'ACTIVE') {
    write_audit_log(
        $pdo,
        'LOGIN_FAILED',
        'USER',
        $user ? (string)$user['user_id'] : null,
        'Failed login attempt for email: ' . $email,
        $user ? $user : [
            'user_id' => null,
            'name' => 'Unknown User',
            'email' => $email
        ]
    );

    json_response(['success' => false, 'message' => 'Invalid email or password, or account inactive.'], 401);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int)$user['user_id'];
$_SESSION['name'] = $user['name'];
$_SESSION['email'] = $user['email'];
$_SESSION['role'] = $user['role'];
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

write_audit_log(
    $pdo,
    'LOGIN',
    'USER',
    (string)$user['user_id'],
    'User logged in successfully.'
);

json_response([
    'success' => true,
    'user' => [
        'user_id' => (int)$user['user_id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => strtolower($user['role']),
    ],
    'csrf_token' => $_SESSION['csrf_token'],
]);
