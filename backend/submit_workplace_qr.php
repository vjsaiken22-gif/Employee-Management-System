<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = require_role('EMPLOYEE');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response([
        'success' => false,
        'message' => 'Invalid request method.'
    ], 405);
}

require_csrf();

$data = request_json_or_post();

$token = trim((string)($data['token'] ?? ''));
$latitude = filter_var($data['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
$longitude = filter_var($data['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
$accuracy = filter_var($data['accuracy'] ?? null, FILTER_VALIDATE_FLOAT);

if (
    strlen($token) !== 64 ||
    !ctype_xdigit($token) ||
    $latitude === false ||
    $longitude === false ||
    $accuracy === false ||
    $latitude < -90 ||
    $latitude > 90 ||
    $longitude < -180 ||
    $longitude > 180 ||
    $accuracy < 0
) {
    json_response([
        'success' => false,
        'message' => 'Invalid QR or location information.'
    ], 422);
}

$tokenHash = hash('sha256', $token);
$employeeId = 0;

try {
    $pdo->beginTransaction();

    // Find the employee and their assigned workplace.
    $employeeStmt = $pdo->prepare("
        SELECT
            e.employee_id,
            e.workplace_id,
            e.employment_status,
            w.name AS workplace_name,
            w.latitude AS workplace_latitude,
            w.longitude AS workplace_longitude,
            w.allowed_radius
        FROM employees e
        LEFT JOIN workplaces w
            ON w.workplace_id = e.workplace_id
        WHERE e.user_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $employeeStmt->execute([$user['user_id']]);
    $employee = $employeeStmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$employee ||
        $employee['employment_status'] !== 'ACTIVE' ||
        empty($employee['workplace_id'])
    ) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'Your account has no active assigned workplace.'
        ], 403);
    }

    $employeeId = (int)$employee['employee_id'];
    $workplaceId = (int)$employee['workplace_id'];

    // Lock and validate the QR code.
    $qrStmt = $pdo->prepare("
        SELECT
            qr_id,
            workplace_id,
            expires_at,
            is_active,
            is_used
        FROM qr_codes
        WHERE token_hash = ?
        LIMIT 1
        FOR UPDATE
    ");

    $qrStmt->execute([$tokenHash]);
    $qr = $qrStmt->fetch(PDO::FETCH_ASSOC);

    if (!$qr) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'QR code not found or invalid.'
        ], 404);
    }

    if (
        (int)$qr['is_active'] !== 1 ||
        (int)$qr['is_used'] !== 0 ||
        strtotime($qr['expires_at']) <= time()
    ) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'This QR code has expired or has already been used.'
        ], 410);
    }

    // Employees can only scan their assigned workplace's QR.
    if ((int)$qr['workplace_id'] !== $workplaceId) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'This QR code does not belong to your assigned workplace.'
        ], 403);
    }

    // Determine whether this request is for TIME_IN or TIME_OUT.
    $attendanceStmt = $pdo->prepare("
        SELECT record_id, time_in, time_out
        FROM attendance_records
        WHERE employee_id = ?
          AND attendance_date = CURDATE()
        LIMIT 1
        FOR UPDATE
    ");

    $attendanceStmt->execute([$employeeId]);
    $attendance = $attendanceStmt->fetch(PDO::FETCH_ASSOC);

    if (!$attendance || empty($attendance['time_in'])) {
        $requestType = 'TIME_IN';
    } elseif (empty($attendance['time_out'])) {
        $requestType = 'TIME_OUT';
    } else {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'You have already completed attendance for today.'
        ], 409);
    }

    // Calculate distance from the assigned workplace.
    $earthRadius = 6371000;

    $lat1 = deg2rad((float)$employee['workplace_latitude']);
    $lat2 = deg2rad((float)$latitude);
    $latDifference = deg2rad(
        (float)$latitude - (float)$employee['workplace_latitude']
    );
    $lonDifference = deg2rad(
        (float)$longitude - (float)$employee['workplace_longitude']
    );

    $a = sin($latDifference / 2) ** 2
        + cos($lat1) * cos($lat2)
        * sin($lonDifference / 2) ** 2;

    $distance = $earthRadius * 2 * atan2(
        sqrt($a),
        sqrt(1 - $a)
    );

    $allowedRadius = (float)$employee['allowed_radius'];
    $withinRadius = $distance <= $allowedRadius ? 1 : 0;

    // Create a pending request for HR review.
    $insertStmt = $pdo->prepare("
        INSERT INTO attendance_verification_requests (
            employee_id,
            workplace_id,
            qr_id,
            request_type,
            request_status,
            requested_at,
            latitude,
            longitude,
            distance_meters,
            within_radius,
            gps_accuracy_meters
        )
        VALUES (
            ?, ?, ?, ?, 'PENDING', NOW(),
            ?, ?, ?, ?, ?
        )
    ");

    $insertStmt->execute([
        $employeeId,
        $workplaceId,
        (int)$qr['qr_id'],
        $requestType,
        encrypt_sensitive_value((string)$latitude),
        encrypt_sensitive_value((string)$longitude),
        round($distance, 2),
        $withinRadius,
        round((float)$accuracy, 2)
    ]);

    $requestId = (int)$pdo->lastInsertId();

    // Consume the QR code so it cannot be reused.
    $consumeStmt = $pdo->prepare("
        UPDATE qr_codes
        SET
            is_used = 1,
            is_active = 0,
            request_id = ?
        WHERE qr_id = ?
          AND is_used = 0
          AND is_active = 1
    ");

    $consumeStmt->execute([
        $requestId,
        (int)$qr['qr_id']
    ]);

    if ($consumeStmt->rowCount() !== 1) {
        throw new RuntimeException('QR code could not be consumed.');
    }

    $pdo->commit();

    write_audit_log(
        $pdo,
        'CREATE',
        'ATTENDANCE_VERIFICATION',
        (string)$requestId,
        'Employee submitted ' . $requestType .
            ' verification for workplace: ' . $employee['workplace_name'] . '.'
    );

    json_response([
        'success' => true,
        'message' => 'Attendance verification submitted. Waiting for HR review.',
        'request_id' => $requestId,
        'request_type' => $requestType,
        'workplace_name' => $employee['workplace_name'],
        'distance_meters' => round($distance, 2),
        'allowed_radius' => $allowedRadius,
        'within_radius' => (bool)$withinRadius,
        'status' => 'PENDING'
    ]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Workplace QR submission error: ' . $e->getMessage());

    json_response([
        'success' => false,
        'message' => 'Unable to submit attendance verification. Please try again.'
    ], 500);
}
