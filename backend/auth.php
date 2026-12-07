<?php
require_once __DIR__ . '/bootstrap.php';

const MAX_LOGIN_ATTEMPTS = 5;
const LOGIN_LOCKOUT_MINUTES = 15;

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

$stmt = $pdo->prepare(
    'SELECT user_id, name, email, password_hash, role, account_status,
            failed_login_attempts, locked_until
     FROM users
     WHERE email = ?
     LIMIT 1'
);

$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user) {
    write_audit_log(
        $pdo,
        'LOGIN_FAILED',
        'USER',
        null,
        'Failed login attempt for email: ' . $email,
        ['user_id' => null, 'name' => 'Unknown User', 'email' => $email]
    );

    // Detect repeated attempts using unknown email addresses from one IP.
    $unknownAttempts = $pdo->prepare("
        SELECT COUNT(*)
        FROM audit_logs
        WHERE action = 'LOGIN_FAILED'
          AND user_id IS NULL
          AND ip_address = ?
          AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
    ");

    $unknownAttempts->execute([
        substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)
    ]);

    $unknownCount = (int)$unknownAttempts->fetchColumn();

    if ($unknownCount >= 5) {
        create_security_alert(
            $pdo,
            'UNKNOWN_ACCOUNT_LOGIN_BURST',
            'MEDIUM',
            'Repeated login attempts against unknown accounts',
            'At least ' . $unknownCount .
                ' failed login attempts using unknown email addresses were recorded from this IP within 15 minutes.',
            null,
            'Unknown User',
            null
        );
    }

    json_response([
        'success' => false,
        'message' => 'Invalid email or password.'
    ], 401);
}

if ($user['account_status'] !== 'ACTIVE') {
    write_audit_log(
        $pdo,
        'LOGIN_FAILED',
        'USER',
        (string)$user['user_id'],
        'Login attempted on an inactive account.',
        $user
    );

    json_response([
        'success' => false,
        'message' => 'Invalid email or password.'
    ], 401);
}

// Clear an expired lockout before processing this login.
if (!empty($user['locked_until']) && strtotime($user['locked_until']) <= time()) {
    $resetExpired = $pdo->prepare(
        'UPDATE users
         SET failed_login_attempts = 0, locked_until = NULL
         WHERE user_id = ? AND locked_until IS NOT NULL AND locked_until <= NOW()'
    );

    $resetExpired->execute([(int)$user['user_id']]);

    $user['failed_login_attempts'] = 0;
    $user['locked_until'] = null;
}

// Reject attempts while the account is still locked.
if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
    write_audit_log(
        $pdo,
        'LOGIN_BLOCKED',
        'USER',
        (string)$user['user_id'],
        'Login blocked because the account is temporarily locked until ' . $user['locked_until'] . '.',
        $user
    );

    // Alert HR after repeated attempts against an already locked account.
    $blockedAttempts = $pdo->prepare("
        SELECT COUNT(*)
        FROM audit_logs
        WHERE action = 'LOGIN_BLOCKED'
          AND entity_type = 'USER'
          AND entity_id = ?
          AND ip_address = ?
          AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
    ");

    $blockedAttempts->execute([
        (string)$user['user_id'],
        substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)
    ]);

    $blockedCount = (int)$blockedAttempts->fetchColumn();

    if ($blockedCount >= 3) {
        create_security_alert(
            $pdo,
            'REPEATED_LOCKED_ACCOUNT_ACCESS',
            'HIGH',
            'Repeated login attempts against a locked account',
            'At least ' . $blockedCount .
                ' additional login attempts were made against this locked account from the same IP within 15 minutes.',
            (int)$user['user_id'],
            (string)$user['name'],
            (string)$user['email']
        );
    }

    json_response([
        'success' => false,
        'message' => 'Too many failed login attempts. Please try again after the temporary lockout expires.'
    ], 423);
}

if (!password_verify($password, $user['password_hash'])) {

    // Increment the counter and apply a 15-minute lockout on the fifth failure.
    $failed = $pdo->prepare(
        'UPDATE users
         SET failed_login_attempts = failed_login_attempts + 1,
             locked_until = CASE
                 WHEN failed_login_attempts + 1 >= ? THEN DATE_ADD(NOW(), INTERVAL ' . LOGIN_LOCKOUT_MINUTES . ' MINUTE)
                 ELSE NULL
             END
         WHERE user_id = ?'
    );

    $failed->execute([
        MAX_LOGIN_ATTEMPTS,
        (int)$user['user_id']
    ]);

    $countStmt = $pdo->prepare(
        'SELECT failed_login_attempts, locked_until
         FROM users
         WHERE user_id = ?'
    );

    $countStmt->execute([(int)$user['user_id']]);
    $lockState = $countStmt->fetch() ?: [];

    $attempts = (int)($lockState['failed_login_attempts'] ?? 0);
    $lockedUntil = $lockState['locked_until'] ?? null;

    write_audit_log(
        $pdo,
        'LOGIN_FAILED',
        'USER',
        (string)$user['user_id'],
        'Incorrect password. Failed attempt ' . $attempts . ' of ' . MAX_LOGIN_ATTEMPTS . '.',
        $user
    );

    if (!empty($lockedUntil)) {
        write_audit_log(
            $pdo,
            'ACCOUNT_LOCKED',
            'USER',
            (string)$user['user_id'],
            'Account temporarily locked for ' . LOGIN_LOCKOUT_MINUTES . ' minutes after repeated failed login attempts.',
            $user
        );

        create_security_alert(
            $pdo,
            'ACCOUNT_LOCKED_AFTER_FAILED_LOGINS',
            'HIGH',
            'Employee account temporarily locked',
            'This account reached the maximum of ' . MAX_LOGIN_ATTEMPTS .
                ' consecutive failed login attempts and was locked for ' .
                LOGIN_LOCKOUT_MINUTES . ' minutes.',
            (int)$user['user_id'],
            (string)$user['name'],
            (string)$user['email']
        );

        json_response([
            'success' => false,
            'message' => 'Too many failed login attempts. Your account is temporarily locked for 15 minutes.'
        ], 423);
    }

    json_response([
        'success' => false,
        'message' => 'Invalid email or password. ' .
            max(0, MAX_LOGIN_ATTEMPTS - $attempts) .
            ' attempt(s) remaining before temporary lockout.'
    ], 401);
}

// Successful login: clear the consecutive failure counter and lockout.
$clearFailures = $pdo->prepare(
    'UPDATE users
     SET failed_login_attempts = 0, locked_until = NULL
     WHERE user_id = ?'
);

$clearFailures->execute([(int)$user['user_id']]);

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
