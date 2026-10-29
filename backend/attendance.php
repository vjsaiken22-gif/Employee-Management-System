<?php
require_once __DIR__ . '/bootstrap.php';
$user = require_login();
$method = $_SERVER['REQUEST_METHOD'];

function get_employee_id(PDO $pdo, int $userId): int {
    $stmt=$pdo->prepare("SELECT employee_id FROM employees WHERE user_id=? AND employment_status='ACTIVE'");
    $stmt->execute([$userId]);
    $id=$stmt->fetchColumn();
    if (!$id) json_response(['success'=>false,'message'=>'No active employee profile is linked to this account.'],404);
    return (int)$id;
}

if ($method === 'GET') {
    if ($user['role']==='HR') {
        $date=trim((string)($_GET['date'] ?? ''));
        $sql="SELECT a.record_id,a.attendance_date,a.time_in,a.time_out,a.status,
                     e.employee_id,u.name,u.email,e.department,e.position
              FROM attendance_records a
              JOIN employees e ON e.employee_id=a.employee_id
              JOIN users u ON u.user_id=e.user_id";
        $params=[];
        if ($date!=='' && preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)) { $sql.=" WHERE a.attendance_date=?"; $params[]=$date; }
        $sql.=" ORDER BY a.attendance_date DESC,a.time_in DESC LIMIT 500";
        $stmt=$pdo->prepare($sql); $stmt->execute($params);
        json_response(['success'=>true,'records'=>$stmt->fetchAll()]);
    }
    $employeeId=get_employee_id($pdo,$user['user_id']);
    $stmt=$pdo->prepare("SELECT record_id,attendance_date,time_in,time_out,status FROM attendance_records WHERE employee_id=? ORDER BY attendance_date DESC LIMIT 90");
    $stmt->execute([$employeeId]);
    json_response(['success'=>true,'records'=>$stmt->fetchAll()]);
}

if ($method!=='POST') json_response(['success'=>false,'message'=>'Method not allowed.'],405);
require_csrf();
$data=request_json_or_post();
$action=$data['action'] ?? '';

if ($action==='time_in') {
    if ($user['role']!=='EMPLOYEE') json_response(['success'=>false,'message'=>'Only employees can record time-in.'],403);
    $employeeId=get_employee_id($pdo,$user['user_id']);
    $today=date('Y-m-d');
    $stmt=$pdo->prepare("SELECT record_id,time_in,time_out FROM attendance_records WHERE employee_id=? AND attendance_date=?");
    $stmt->execute([$employeeId,$today]); $row=$stmt->fetch();
    if ($row && $row['time_in']) json_response(['success'=>false,'message'=>'You have already recorded time-in today.'],409);
    if ($row) {
        $stmt=$pdo->prepare("UPDATE attendance_records SET time_in=NOW(),status='PRESENT' WHERE record_id=?");
        $stmt->execute([$row['record_id']]);
    } else {
        $stmt=$pdo->prepare("INSERT INTO attendance_records(employee_id,attendance_date,time_in,status) VALUES(?,?,NOW(),'PRESENT')");
        $stmt->execute([$employeeId,$today]);
    }
    json_response(['success'=>true,'message'=>'Time-in recorded.']);
}

if ($action==='time_out') {
    if ($user['role']!=='EMPLOYEE') json_response(['success'=>false,'message'=>'Only employees can record time-out.'],403);
    $employeeId=get_employee_id($pdo,$user['user_id']);
    $stmt=$pdo->prepare("SELECT record_id,time_in,time_out FROM attendance_records WHERE employee_id=? AND attendance_date=? FOR UPDATE");
    $pdo->beginTransaction();
    $stmt->execute([$employeeId,date('Y-m-d')]); $row=$stmt->fetch();
    if (!$row || !$row['time_in']) { $pdo->rollBack(); json_response(['success'=>false,'message'=>'Record time-in before time-out.'],409); }
    if ($row['time_out']) { $pdo->rollBack(); json_response(['success'=>false,'message'=>'You have already recorded time-out today.'],409); }
    $stmt=$pdo->prepare("UPDATE attendance_records SET time_out=NOW() WHERE record_id=?");
    $stmt->execute([$row['record_id']]); $pdo->commit();
    json_response(['success'=>true,'message'=>'Time-out recorded.']);
}

json_response(['success'=>false,'message'=>'Unknown action.'],400);
