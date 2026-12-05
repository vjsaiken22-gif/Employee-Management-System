<?php
require_once __DIR__ . '/bootstrap.php';

require_role('HR');

$method = $_SERVER['REQUEST_METHOD'];

/*
|--------------------------------------------------------------------------
| GET: Retrieve employees and their assigned workplaces
|--------------------------------------------------------------------------
*/


if ($method === 'GET') {

    $q = trim((string)($_GET['q'] ?? ''));
    $like = '%' . $q . '%';

    try {
        // Retrieve employees and their assigned workplaces.
        $stmt = $pdo->prepare("
            SELECT
                e.employee_id,
                e.user_id,
                u.name,
                u.email,
                e.department,
                e.position,
                e.workplace_id,
                w.name AS workplace_name,
                e.employment_status,
                u.account_status
            FROM employees e
            JOIN users u
                ON u.user_id = e.user_id
            LEFT JOIN workplaces w
                ON w.workplace_id = e.workplace_id
            WHERE
                u.name LIKE ?
                OR u.email LIKE ?
                OR e.department LIKE ?
                OR e.position LIKE ?
                OR w.name LIKE ?
                OR CAST(e.employee_id AS CHAR) LIKE ?
            ORDER BY e.employee_id DESC
        ");

        $stmt->execute([
            $like,
            $like,
            $like,
            $like,
            $like,
            $like
        ]);

        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Retrieve all registered workplaces for the dropdown.
        $workplaceStmt = $pdo->query("
            SELECT
                workplace_id,
                name
            FROM workplaces
            ORDER BY name ASC
        ");

        $workplaces = $workplaceStmt->fetchAll(PDO::FETCH_ASSOC);

        json_response([
            'success' => true,
            'employees' => $employees,
            'workplaces' => $workplaces
        ]);

    } catch (Throwable $e) {
        error_log($e->getMessage());

        json_response([
            'success' => false,
            'message' => 'Unable to retrieve employees and workplaces.'
        ], 500);
    }
}

/*
|--------------------------------------------------------------------------
| POST: Create or update employee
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
$action = $data['action'] ?? 'create';

$name = trim((string)($data['name'] ?? ''));
$email = strtolower(trim((string)($data['email'] ?? '')));
$department = trim((string)($data['department'] ?? ''));
$position = trim((string)($data['position'] ?? ''));

$workplaceId = filter_var(
    $data['workplace_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (
    $name === '' ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !$workplaceId ||
    $workplaceId < 1
) {
    json_response([
        'success' => false,
        'message' => 'Enter a valid name, email, and assigned workplace.'
    ], 400);
}

// Confirm that the selected workplace actually exists.
$workplaceStmt = $pdo->prepare("
    SELECT workplace_id
    FROM workplaces
    WHERE workplace_id = ?
");

$workplaceStmt->execute([$workplaceId]);

if (!$workplaceStmt->fetchColumn()) {
    json_response([
        'success' => false,
        'message' => 'The selected workplace does not exist.'
    ], 404);
}

/*
|--------------------------------------------------------------------------
| CREATE EMPLOYEE
|--------------------------------------------------------------------------
*/

if ($action === 'create') {

    $password = (string)($data['password'] ?? '');

    if (strlen($password) < 12) {
        json_response([
            'success' => false,
            'message' => 'Password must contain at least 12 characters.'
        ], 400);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO users (
                name,
                email,
                password_hash,
                role,
                account_status
            )
            VALUES (?, ?, ?, 'EMPLOYEE', 'ACTIVE')
        ");

        $stmt->execute([
            $name,
            $email,
            password_hash($password, PASSWORD_DEFAULT)
        ]);

        $userId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare("
            INSERT INTO employees (
                user_id,
                workplace_id,
                department,
                position,
                employment_status
            )
            VALUES (?, ?, ?, ?, 'ACTIVE')
        ");

        $stmt->execute([
            $userId,
            $workplaceId,
            $department ?: null,
            $position ?: null
        ]);

        $employeeId = (int)$pdo->lastInsertId();

        $pdo->commit();

        write_audit_log(
            $pdo,
            'CREATE',
            'EMPLOYEE',
            (string)$employeeId,
            'Created employee account: ' . $name . ' (' . $email . ').'
        );

        json_response([
            'success' => true,
            'message' => 'Employee account created successfully.',
            'employee_id' => $employeeId
        ], 201);

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e->getCode() === '23000') {
            json_response([
                'success' => false,
                'message' => 'That email is already registered.'
            ], 409);
        }

        error_log($e->getMessage());

        json_response([
            'success' => false,
            'message' => 'Could not create employee.'
        ], 500);
    }
}

/*
|--------------------------------------------------------------------------
| UPDATE EMPLOYEE
|--------------------------------------------------------------------------
*/

if ($action === 'update') {

    $employeeId = (int)($data['employee_id'] ?? 0);

    $status = strtoupper(
        (string)($data['employment_status'] ?? 'ACTIVE')
    );

    if (
        $employeeId < 1 ||
        !in_array($status, ['ACTIVE', 'INACTIVE'], true)
    ) {
        json_response([
            'success' => false,
            'message' => 'Check the employee details.'
        ], 400);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT user_id
            FROM employees
            WHERE employee_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$employeeId]);

        $userId = $stmt->fetchColumn();

        if (!$userId) {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'Employee not found.'
            ], 404);
        }

        $stmt = $pdo->prepare("
            UPDATE users
            SET
                name = ?,
                email = ?,
                account_status = ?
            WHERE user_id = ?
        ");

        $stmt->execute([
            $name,
            $email,
            $status,
            $userId
        ]);

        $stmt = $pdo->prepare("
            UPDATE employees
            SET
                workplace_id = ?,
                department = ?,
                position = ?,
                employment_status = ?
            WHERE employee_id = ?
        ");

        $stmt->execute([
            $workplaceId,
            $department ?: null,
            $position ?: null,
            $status,
            $employeeId
        ]);

        $pdo->commit();

        write_audit_log(
            $pdo,
            'UPDATE',
            'EMPLOYEE',
            (string)$employeeId,
            'Updated employee account: ' . $name . ' (' . $email .
                '). Employment/account status: ' . $status . '.'
        );

        json_response([
            'success' => true,
            'message' => 'Employee updated successfully.'
        ]);

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e->getCode() === '23000') {
            json_response([
                'success' => false,
                'message' => 'That email is already in use.'
            ], 409);
        }

        error_log($e->getMessage());

        json_response([
            'success' => false,
            'message' => 'Could not update employee.'
        ], 500);
    }
}

json_response([
    'success' => false,
    'message' => 'Unknown action.'
], 400);
