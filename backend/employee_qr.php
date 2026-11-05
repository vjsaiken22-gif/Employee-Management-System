
<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

// Only allow POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response([
        'success' => false,
        'message' => 'Invalid request method.'
    ], 405);
}

// Verify login and employee role.
$user = require_login();

if (strtolower($user['role']) !== 'employee') {
    json_response([
        'success' => false,
        'message' => 'Only employees can generate QR codes.'
    ], 403);
}

// Validate CSRF token.
require_csrf();

try {
    $userId = (int) $user['user_id'];

    // Retrieve the employee linked to this account.
    $stmt = $pdo->prepare("
        SELECT employee_id
        FROM employees
        WHERE user_id = ?
          AND employment_status = 'ACTIVE'
        LIMIT 1
    ");

    $stmt->execute([$userId]);
    $employee = $stmt->fetch();

    if (!$employee) {
        json_response([
            'success' => false,
            'message' => 'No active employee record found.'
        ], 404);
    }

    $employeeId = (int) $employee['employee_id'];

    // Generate a cryptographically secure token.
    $rawToken = bin2hex(random_bytes(32));

    // Store only the token hash.
    $tokenHash = hash('sha256', $rawToken);

    // Invalidate previous unused tokens.
    $invalidate = $pdo->prepare("
        UPDATE employee_qr_tokens
        SET is_used = 1
        WHERE employee_id = ?
          AND is_used = 0
    ");

    $invalidate->execute([$employeeId]);

    // Save the new token with a 60-second lifetime.
    $insert = $pdo->prepare("
        INSERT INTO employee_qr_tokens
            (employee_id, token_hash, expires_at)
        VALUES (
            ?,
            ?,
            DATE_ADD(NOW(), INTERVAL 60 SECOND)
        )
    ");

    $insert->execute([
        $employeeId,
        $tokenHash
    ]);

    // Return the raw token for QR display.
    json_response([
        'success' => true,
        'token' => $rawToken,
        'expires_in' => 60,
        'message' => 'QR token generated successfully.'
    ]);

} catch (Throwable $e) {

    error_log(
        'Employee QR generation error: ' . $e->getMessage()
    );

    json_response([
        'success' => false,
        'message' => 'Unable to generate QR token.'
    ], 500);
}
