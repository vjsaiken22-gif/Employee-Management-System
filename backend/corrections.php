<?php
require_once __DIR__ . '/bootstrap.php';

$user = require_login();
$method = $_SERVER['REQUEST_METHOD'];

$role = strtoupper((string)($user['role'] ?? ''));

/*
|--------------------------------------------------------------------------
| GET: Retrieve correction requests
|--------------------------------------------------------------------------
*/
if ($method === 'GET') {

    if ($role === 'HR') {
        $stmt = $pdo->query("
            SELECT
                c.request_id,
                c.employee_id,
                c.record_id,
                c.request_date,
                c.reason,
                c.requested_time_in,
                c.requested_time_out,
                c.request_status,
                c.review_notes,
                u.name
            FROM correction_requests c
            INNER JOIN employees e
                ON e.employee_id = c.employee_id
            INNER JOIN users u
                ON u.user_id = e.user_id
            ORDER BY c.request_date DESC
            LIMIT 500
        ");

        json_response([
            'success' => true,
            'requests' => $stmt->fetchAll()
        ]);
    }

    if ($role !== 'EMPLOYEE') {
        json_response([
            'success' => false,
            'message' => 'You are not authorized to view correction requests.'
        ], 403);
    }

    $stmt = $pdo->prepare("
        SELECT employee_id
        FROM employees
        WHERE user_id = ?
          AND employment_status = 'ACTIVE'
    ");

    $stmt->execute([$user['user_id']]);
    $employeeId = $stmt->fetchColumn();

    if (!$employeeId) {
        json_response([
            'success' => false,
            'message' => 'No active employee profile is linked to this account.'
        ], 404);
    }

    $stmt = $pdo->prepare("
        SELECT
            request_id,
            employee_id,
            record_id,
            request_date,
            reason,
            requested_time_in,
            requested_time_out,
            request_status,
            review_notes
        FROM correction_requests
        WHERE employee_id = ?
        ORDER BY request_date DESC
    ");

    $stmt->execute([(int)$employeeId]);

    json_response([
        'success' => true,
        'requests' => $stmt->fetchAll()
    ]);
}

/*
|--------------------------------------------------------------------------
| Only POST requests are allowed below this point
|--------------------------------------------------------------------------
*/
if ($method !== 'POST') {
    json_response([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

require_csrf();

$data = request_json_or_post();
$action = $data['action'] ?? '';

/*
|--------------------------------------------------------------------------
| EMPLOYEE: Submit a correction request
|--------------------------------------------------------------------------
*/
if ($action === 'submit') {

    if ($role !== 'EMPLOYEE') {
        json_response([
            'success' => false,
            'message' => 'Only employees can submit correction requests.'
        ], 403);
    }

    $stmt = $pdo->prepare("
        SELECT employee_id
        FROM employees
        WHERE user_id = ?
          AND employment_status = 'ACTIVE'
    ");

    $stmt->execute([$user['user_id']]);
    $employeeId = $stmt->fetchColumn();

    if (!$employeeId) {
        json_response([
            'success' => false,
            'message' => 'No active employee profile is linked to this account.'
        ], 404);
    }

    $date = trim((string)($data['attendance_date'] ?? ''));
    $reason = trim((string)($data['reason'] ?? ''));
    $timeIn = trim((string)($data['requested_time_in'] ?? ''));
    $timeOut = trim((string)($data['requested_time_out'] ?? ''));

    $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);

    /*
    |--------------------------------------------------------------------------
    | VALIDATE ALL REQUIRED FIELDS
    |--------------------------------------------------------------------------
    */

    if (
        !$parsedDate ||
        $parsedDate->format('Y-m-d') !== $date ||
        $reason === '' ||
        $timeIn === '' ||
        $timeOut === ''
    ) {
        json_response([
            'success' => false,
            'message' => 'All fields are required. Please complete the correction request.'
        ], 400);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE TIME FORMATS
    |--------------------------------------------------------------------------
    */

    if (!preg_match('/^\d{2}:\d{2}$/', $timeIn)) {
        json_response([
            'success' => false,
            'message' => 'Invalid requested time-in.'
        ], 400);
    }

    if (!preg_match('/^\d{2}:\d{2}$/', $timeOut)) {
        json_response([
            'success' => false,
            'message' => 'Invalid requested time-out.'
        ], 400);
    }

    /*
    |--------------------------------------------------------------------------
    | FIND EXISTING ATTENDANCE RECORD
    |--------------------------------------------------------------------------
    */

    $recordStmt = $pdo->prepare("
        SELECT record_id
        FROM attendance_records
        WHERE employee_id = ?
          AND attendance_date = ?
    ");

    $recordStmt->execute([(int)$employeeId, $date]);
    $recordId = $recordStmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | PREPARE REQUESTED DATE AND TIME VALUES
    |--------------------------------------------------------------------------
    */

    $dateTimeIn = $date . ' ' . $timeIn . ':00';
    $dateTimeOut = $date . ' ' . $timeOut . ':00';

    /*
    |--------------------------------------------------------------------------
    | INSERT CORRECTION REQUEST
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        INSERT INTO correction_requests (
            employee_id,
            record_id,
            reason,
            requested_time_in,
            requested_time_out
        )
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        (int)$employeeId,
        $recordId ?: null,
        $reason,
        $dateTimeIn,
        $dateTimeOut
    ]);

    $requestId = (int)$pdo->lastInsertId();

    write_audit_log(
        $pdo,
        'CREATE',
        'CORRECTION_REQUEST',
        (string)$requestId,
        'Employee submitted an attendance correction request for ' . $date . '.'
    );

    json_response([
        'success' => true,
        'message' => 'Correction request submitted successfully.'
    ], 201);
}

/*
|--------------------------------------------------------------------------
| HR: Approve or reject a correction request
|--------------------------------------------------------------------------
*/
if ($action === 'review') {

    if ($role !== 'HR') {
        json_response([
            'success' => false,
            'message' => 'HR permission is required.'
        ], 403);
    }

    $requestId = (int)($data['request_id'] ?? 0);
    $decision = strtoupper(trim((string)($data['decision'] ?? '')));
    $notes = trim((string)($data['review_notes'] ?? ''));

    if (
        $requestId < 1 ||
        !in_array($decision, ['APPROVED', 'REJECTED'], true)
    ) {
        json_response([
            'success' => false,
            'message' => 'Invalid review decision.'
        ], 400);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT *
            FROM correction_requests
            WHERE request_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$requestId]);
        $request = $stmt->fetch();

        if (!$request) {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'Correction request not found.'
            ], 404);
        }

        if ($request['request_status'] !== 'PENDING') {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'This request has already been reviewed.'
            ], 409);
        }

        /*
         * When HR approves a request, update the existing attendance
         * record or create one if no record exists.
         */
        if ($decision === 'APPROVED') {

            if ($request['record_id']) {

                $stmt = $pdo->prepare("
                    UPDATE attendance_records
                    SET
                        time_in = COALESCE(?, time_in),
                        time_out = COALESCE(?, time_out),
                        status = CASE
                            WHEN COALESCE(?, time_in) IS NOT NULL
                            THEN 'PRESENT'
                            ELSE status
                        END
                    WHERE record_id = ?
                ");

                $stmt->execute([
                    $request['requested_time_in'],
                    $request['requested_time_out'],
                    $request['requested_time_in'],
                    $request['record_id']
                ]);

            } else {

                $requestedDate = null;

                if ($request['requested_time_in']) {
                    $requestedDate = substr(
                        $request['requested_time_in'],
                        0,
                        10
                    );
                } elseif ($request['requested_time_out']) {
                    $requestedDate = substr(
                        $request['requested_time_out'],
                        0,
                        10
                    );
                }

                if (!$requestedDate) {
                    $pdo->rollBack();

                    json_response([
                        'success' => false,
                        'message' =>
                            'This request has no attendance record or requested time. ' .
                            'Ask the employee to resubmit it with a requested time.'
                    ], 400);
                }

                $stmt = $pdo->prepare("
                    INSERT INTO attendance_records (
                        employee_id,
                        attendance_date,
                        time_in,
                        time_out,
                        status
                    )
                    VALUES (?, ?, ?, ?, 'PRESENT')
                ");

                $stmt->execute([
                    $request['employee_id'],
                    $requestedDate,
                    $request['requested_time_in'],
                    $request['requested_time_out']
                ]);

                $newRecordId = (int)$pdo->lastInsertId();

                $stmt = $pdo->prepare("
                    UPDATE correction_requests
                    SET record_id = ?
                    WHERE request_id = ?
                ");

                $stmt->execute([$newRecordId, $requestId]);
            }
        }

        /*
         * Save HR's decision and review information.
         */
        $stmt = $pdo->prepare("
            UPDATE correction_requests
            SET
                request_status = ?,
                reviewed_by = ?,
                reviewed_at = NOW(),
                review_notes = ?
            WHERE request_id = ?
        ");

        $stmt->execute([
            $decision,
            $user['user_id'],
            $notes !== '' ? $notes : null,
            $requestId
        ]);

        $pdo->commit();

        write_audit_log(
            $pdo,
            $decision === 'APPROVED' ? 'APPROVE' : 'REJECT',
            'CORRECTION_REQUEST',
            (string)$requestId,
            'HR ' . strtolower($decision) . ' correction request.'
        );

        json_response([
            'success' => true,
            'message' => 'Correction request ' .
                strtolower($decision) . ' successfully.'
        ]);

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Correction review error: ' . $e->getMessage());

        json_response([
            'success' => false,
            'message' => 'The request could not be reviewed. Check the server error log.'
        ], 500);
    }
}

json_response([
    'success' => false,
    'message' => 'Unknown correction request action.'
], 400);
