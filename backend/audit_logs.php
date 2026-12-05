<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = require_role('HR');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$search = trim((string)($_GET['search'] ?? ''));
$action = trim((string)($_GET['action'] ?? ''));

try {
    $sql = "
        SELECT
            log_id,
            user_id,
            actor_name,
            actor_email,
            action,
            entity_type,
            entity_id,
            description,
            ip_address,
            created_at
        FROM audit_logs
        WHERE 1 = 1
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            AND (
                actor_name LIKE ?
                OR actor_email LIKE ?
                OR action LIKE ?
                OR entity_type LIKE ?
                OR entity_id LIKE ?
                OR description LIKE ?
            )
        ";

        $term = '%' . $search . '%';

        array_push(
            $params,
            $term,
            $term,
            $term,
            $term,
            $term,
            $term
        );
    }

    if ($action !== '') {
        $sql .= " AND action = ?";
        $params[] = $action;
    }

    $sql .= "
        ORDER BY created_at DESC, log_id DESC
        LIMIT 100
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    json_response([
        'success' => true,
        'logs' => $logs,
        'count' => count($logs)
    ]);

} catch (Throwable $e) {
    error_log('Audit log retrieval failed: ' . $e->getMessage());

    json_response([
        'success' => false,
        'message' => 'Unable to retrieve audit logs.'
    ], 500);
}
