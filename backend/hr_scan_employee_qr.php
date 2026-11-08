<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$hr = require_role('HR');
require_csrf();

$data = request_json_or_post();

$token = trim((string)($data['token'] ?? ''));
$action = strtoupper(trim((string)($data['action'] ?? 'PREVIEW')));

if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    json_response([
        'success' => false,
        'message' => 'Invalid QR code. Ask the employee to refresh their QR code.'
    ], 422);
}

if (!in_array($action, ['PREVIEW', 'TIME_IN', 'TIME_OUT'], true)) {
    json_response([
        'success' => false,
        'message' => 'Invalid attendance action.'
    ], 422);
}

try {
    $pdo->beginTransaction();

    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare("
        SELECT
            t.token_id,
            t.employee_id,
            t.expires_at,
            t.is_used,
            e.department,
            e.position,
            e.employment_status,
            u.name
        FROM employee_qr_tokens t
        INNER JOIN employees e
            ON e.employee_id = t.employee_id
        INNER JOIN users u
            ON u.user_id = e.user_id
        WHERE t.token_hash = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$tokenHash]);
    $employee = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$employee) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'QR code not recognized. Ask the employee to refresh it.'
        ], 404);
    }

    if ($employee['employment_status'] !== 'ACTIVE') {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'This employee account is inactive.'
        ], 403);
    }

    if ((int)$employee['is_used'] === 1) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'This QR code has already been used.'
        ], 409);
    }

    if (strtotime((string)$employee['expires_at']) <= time()) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'This QR code has expired. Ask the employee to refresh it.'
        ], 410);
    }

    $attendanceStmt = $pdo->prepare("
        SELECT record_id, time_in, time_out
        FROM attendance_records
        WHERE employee_id = ?
          AND attendance_date = CURDATE()
        LIMIT 1
        FOR UPDATE
    ");

    $attendanceStmt->execute([
        (int)$employee['employee_id']
    ]);

    $attendance = $attendanceStmt->fetch(PDO::FETCH_ASSOC);

    $nextAction = 'TIME_IN';
    $attendanceState = 'No attendance recorded today';

    if ($attendance && !empty($attendance['time_in']) && empty($attendance['time_out'])) {
        $nextAction = 'TIME_OUT';
        $attendanceState = 'Time In recorded; Time Out is pending';

    } elseif ($attendance && !empty($attendance['time_in']) && !empty($attendance['time_out'])) {
        $nextAction = 'COMPLETED';
        $attendanceState = 'Time In and Time Out already recorded';
    }

    if ($action === 'PREVIEW') {
        $pdo->commit();

        json_response([
            'success' => true,
            'employee' => [
                'employee_id' => (int)$employee['employee_id'],
                'name' => (string)$employee['name'],
                'department' => (string)($employee['department'] ?? ''),
                'position' => (string)($employee['position'] ?? '')
            ],
            'attendance_state' => $attendanceState,
            'next_action' => $nextAction
        ]);
    }

    if ($nextAction === 'COMPLETED') {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'Attendance is already complete for today.'
        ], 409);
    }

    if ($action !== $nextAction) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'Attendance state has changed. Scan the employee QR code again.'
        ], 409);
    }

    $employeeId = (int)$employee['employee_id'];

    if ($action === 'TIME_IN') {

        if ($attendance) {

            $update = $pdo->prepare("
                UPDATE attendance_records
                SET time_in = NOW(), status = 'PRESENT'
                WHERE record_id = ?
                  AND time_in IS NULL
            ");

            $update->execute([
                (int)$attendance['record_id']
            ]);

            if ($update->rowCount() !== 1) {
                $pdo->rollBack();

                json_response([
                    'success' => false,
                    'message' => 'Time In has already been recorded.'
                ], 409);
            }

        } else {

            $insert = $pdo->prepare("
                INSERT INTO attendance_records
                    (employee_id, attendance_date, time_in, status)
                VALUES
                    (?, CURDATE(), NOW(), 'PRESENT')
            ");

            $insert->execute([$employeeId]);
        }

        $successMessage = 'Time In recorded successfully.';

    } else {

        if (!$attendance || empty($attendance['time_in']) || !empty($attendance['time_out'])) {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'Time Out cannot be recorded. Scan the employee QR code again.'
            ], 409);
        }

        $update = $pdo->prepare("
            UPDATE attendance_records
            SET time_out = NOW()
            WHERE record_id = ?
              AND time_out IS NULL
        ");

        $update->execute([
            (int)$attendance['record_id']
        ]);

        if ($update->rowCount() !== 1) {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'Time Out has already been recorded.'
            ], 409);
        }

        $successMessage = 'Time Out recorded successfully.';
    }

    $markUsed = $pdo->prepare("
        UPDATE employee_qr_tokens
        SET is_used = 1
        WHERE token_id = ?
          AND is_used = 0
    ");

    $markUsed->execute([
        (int)$employee['token_id']
    ]);

    if ($markUsed->rowCount() !== 1) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'This QR code has already been used. Scan a fresh QR code.'
        ], 409);
    }

    $pdo->commit();

    json_response([
        'success' => true,
        'message' => $successMessage,
        'employee_name' => (string)$employee['name'],
        'action' => $action
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('HR QR attendance scan error: ' . $e->getMessage());

    json_response([
        'success' => false,
        'message' => 'Unable to process attendance. Check the server error log.'
    ], 500);
}
