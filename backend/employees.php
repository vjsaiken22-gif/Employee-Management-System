<?php
require_once __DIR__ . '/bootstrap.php';
$hr = require_role('HR');
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $like = '%' . $q . '%';
    $stmt = $pdo->prepare(
        "SELECT e.employee_id, e.user_id, u.name, u.email, e.department, e.position,
                e.employment_status, u.account_status
         FROM employees e JOIN users u ON u.user_id=e.user_id
         WHERE u.name LIKE ? OR u.email LIKE ? OR e.department LIKE ? OR CAST(e.employee_id AS CHAR) LIKE ?
         ORDER BY e.employee_id DESC"
    );
    $stmt->execute([$like,$like,$like,$like]);
    json_response(['success'=>true,'employees'=>$stmt->fetchAll()]);
}
if ($method !== 'POST') json_response(['success'=>false,'message'=>'Method not allowed.'],405);
require_csrf();
$data = request_json_or_post();
$action = $data['action'] ?? 'create';

if ($action === 'create') {
    $name = trim((string)($data['name'] ?? ''));
    $email = strtolower(trim((string)($data['email'] ?? '')));
    $password = (string)($data['password'] ?? '');
    $department = trim((string)($data['department'] ?? ''));
    $position = trim((string)($data['position'] ?? ''));
    if ($name === '' || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<12) {
        json_response(['success'=>false,'message'=>'Name, valid email, and password of at least 12 characters are required.'],400);
    }
    try {
        $pdo->beginTransaction();
        $stmt=$pdo->prepare("INSERT INTO users(name,email,password_hash,role,account_status) VALUES(?,?,?,'EMPLOYEE','ACTIVE')");
        $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
        $userId=(int)$pdo->lastInsertId();
        $stmt=$pdo->prepare("INSERT INTO employees(user_id,department,position,employment_status) VALUES(?,?,?,'ACTIVE')");
        $stmt->execute([$userId,$department ?: null,$position ?: null]);
        $employeeId=(int)$pdo->lastInsertId();
        $pdo->commit();
        json_response(['success'=>true,'message'=>'Employee account created.','employee_id'=>$employeeId],201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode()==='23000') json_response(['success'=>false,'message'=>'That email is already registered.'],409);
        error_log($e->getMessage());
        json_response(['success'=>false,'message'=>'Could not create employee.'],500);
    }
}

if ($action === 'update') {
    $employeeId=(int)($data['employee_id'] ?? 0);
    $name=trim((string)($data['name'] ?? ''));
    $email=strtolower(trim((string)($data['email'] ?? '')));
    $department=trim((string)($data['department'] ?? ''));
    $position=trim((string)($data['position'] ?? ''));
    $status=strtoupper((string)($data['employment_status'] ?? 'ACTIVE'));
    if ($employeeId<1 || $name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL) || !in_array($status,['ACTIVE','INACTIVE'],true)) {
        json_response(['success'=>false,'message'=>'Check the employee details.'],400);
    }
    try {
        $pdo->beginTransaction();
        $stmt=$pdo->prepare("SELECT user_id FROM employees WHERE employee_id=? FOR UPDATE");
        $stmt->execute([$employeeId]); $userId=$stmt->fetchColumn();
        if (!$userId) { $pdo->rollBack(); json_response(['success'=>false,'message'=>'Employee not found.'],404); }
        $stmt=$pdo->prepare("UPDATE users SET name=?,email=?,account_status=? WHERE user_id=?");
        $stmt->execute([$name,$email,$status,$userId]);
        $stmt=$pdo->prepare("UPDATE employees SET department=?,position=?,employment_status=? WHERE employee_id=?");
        $stmt->execute([$department ?: null,$position ?: null,$status,$employeeId]);
        $pdo->commit();
        json_response(['success'=>true,'message'=>'Employee updated.']);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode()==='23000') json_response(['success'=>false,'message'=>'That email is already in use.'],409);
        error_log($e->getMessage()); json_response(['success'=>false,'message'=>'Could not update employee.'],500);
    }
}
json_response(['success'=>false,'message'=>'Unknown action.'],400);
