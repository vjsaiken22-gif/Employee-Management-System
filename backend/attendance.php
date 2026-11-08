<?php
require_once __DIR__ . '/bootstrap.php';

$user = require_login();
$method = $_SERVER['REQUEST_METHOD'];

function get_employee_id(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare("
        SELECT employee_id
        FROM employees
        WHERE user_id = ?
          AND employment_status = 'ACTIVE'
    ");

    $stmt->execute([$userId]);

    $id = $stmt->fetchColumn();

    if (!$id) {
        json_response([
            'success' => false,
            'message' => 'No active employee profile is linked to this account.'
        ], 404);
    }

    return (int)$id;
}

if ($method === 'GET') {

    if (strtoupper($user['role']) === 'HR') {

        $date = trim((string)($_GET['date'] ?? ''));

        $sql = "
            SELECT
                a.record_id,
                a.attendance_date,
                a.time_in,
                a.time_out,
                a.status,
                e.employee_id,
                u.name,
                u.email,
                e.department,
                e.position
            FROM attendance_records a
            JOIN employees e
                ON e.employee_id = a.employee_id
            JOIN users u
                ON u.user_id = e.user_id
        ";

        $params = [];

        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $sql .= " WHERE a.attendance_date = ?";
            $params[] = $date;
        }

        $sql .= "
            ORDER BY a.attendance_date DESC, a.time_in DESC
            LIMIT 500
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        json_response([
            'success' => true,
            'records' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
    }

    $employeeId = get_employee_id($pdo, (int)$user['user_id']);

    $stmt = $pdo->prepare("
        SELECT
            record_id,
            attendance_date,
            time_in,
            time_out,
            status
        FROM attendance_records
        WHERE employee_id = ?
        ORDER BY attendance_date DESC
        LIMIT 90
    ");

    $stmt->execute([$employeeId]);

    json_response([
        'success' => true,
        'records' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ]);
}

json_response([
    'success' => false,
    'message' => 'Attendance must be recorded by HR through the QR scanner.'
], 403);
