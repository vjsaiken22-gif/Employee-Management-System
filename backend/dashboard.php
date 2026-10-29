<?php
require_once __DIR__ . '/bootstrap.php';
$user = require_login();

if ($user['role'] === 'HR') {
    $employees = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE employment_status='ACTIVE'")->fetchColumn();
    $records = (int)$pdo->query("SELECT COUNT(*) FROM attendance_records WHERE attendance_date = CURDATE()")->fetchColumn();
    $pending = (int)$pdo->query("SELECT COUNT(*) FROM correction_requests WHERE request_status='PENDING'")->fetchColumn();
    json_response(['success'=>true, 'role'=>'hr', 'stats'=>[
        'active_employees'=>$employees, 'today_records'=>$records, 'pending_corrections'=>$pending
    ]]);
}

$stmt = $pdo->prepare('SELECT employee_id FROM employees WHERE user_id=? AND employment_status="ACTIVE"');
$stmt->execute([$user['user_id']]);
$employeeId = $stmt->fetchColumn();
if (!$employeeId) json_response(['success'=>false,'message'=>'No active employee profile is linked to this account. Ask HR to check your profile.'], 404);
$stmt = $pdo->prepare('SELECT record_id, attendance_date, time_in, time_out, status FROM attendance_records WHERE employee_id=? ORDER BY attendance_date DESC, record_id DESC LIMIT 30');
$stmt->execute([$employeeId]);
json_response(['success'=>true,'role'=>'employee','employee_id'=>(int)$employeeId,'records'=>$stmt->fetchAll()]);
