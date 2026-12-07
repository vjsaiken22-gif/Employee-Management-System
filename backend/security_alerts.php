<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = require_role('HR');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $search = trim((string)($_GET['search'] ?? ''));
    $severity = strtoupper(trim((string)($_GET['severity'] ?? '')));
    $status = strtoupper(trim((string)($_GET['status'] ?? '')));

    $allowedSeverities = ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'];
    $allowedStatuses = ['OPEN', 'ACKNOWLEDGED', 'RESOLVED'];

    if ($severity !== '' && !in_array($severity, $allowedSeverities, true)) {
        json_response([
            'success' => false,
            'message' => 'Invalid severity filter.'
        ], 400);
    }

    if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
        json_response([
            'success' => false,
            'message' => 'Invalid status filter.'
        ], 400);
    }

    try {
        $where = [];
        $params = [];

        if ($search !== '') {
            $where[] = "(
                actor_name LIKE ?
                OR actor_email LIKE ?
                OR alert_type LIKE ?
                OR title LIKE ?
                OR description LIKE ?
                OR ip_address LIKE ?
            )";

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

        if ($severity !== '') {
            $where[] = 'severity = ?';
            $params[] = $severity;
        }

        if ($status !== '') {
            $where[] = 'status = ?';
            $params[] = $status;
        }

        $sql = "
            SELECT
                alert_id,
                user_id,
                actor_name,
                actor_email,
                alert_type,
                severity,
                title,
                description,
                ip_address,
                status,
                reviewed_by,
                reviewed_at,
                created_at
            FROM security_alerts
        ";

        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= "
            ORDER BY
                CASE severity
                    WHEN 'CRITICAL' THEN 1
                    WHEN 'HIGH' THEN 2
                    WHEN 'MEDIUM' THEN 3
                    WHEN 'LOW' THEN 4
                    ELSE 5
                END,
                created_at DESC,
                alert_id DESC
            LIMIT 200
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $alerts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $summaryStmt = $pdo->query("
            SELECT
                COUNT(*) AS total_alerts,
                SUM(status = 'OPEN') AS open_alerts,
                SUM(status = 'ACKNOWLEDGED') AS acknowledged_alerts,
                SUM(status = 'RESOLVED') AS resolved_alerts,
                SUM(
                    severity IN ('HIGH', 'CRITICAL')
                    AND status = 'OPEN'
                ) AS high_priority_open
            FROM security_alerts
        ");

        $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        json_response([
            'success' => true,
            'alerts' => $alerts,
            'count' => count($alerts),
            'summary' => [
                'total' => (int)($summary['total_alerts'] ?? 0),
                'open' => (int)($summary['open_alerts'] ?? 0),
                'acknowledged' => (int)($summary['acknowledged_alerts'] ?? 0),
                'resolved' => (int)($summary['resolved_alerts'] ?? 0),
                'high_priority_open' => (int)($summary['high_priority_open'] ?? 0)
            ]
        ]);

    } catch (Throwable $e) {
        error_log('Security alert retrieval failed: ' . $e->getMessage());

        json_response([
            'success' => false,
            'message' => 'Unable to retrieve security alerts.'
        ], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $data = request_json_or_post();

    $alertId = filter_var(
        $data['alert_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $newStatus = strtoupper(trim((string)($data['status'] ?? '')));

    if (!$alertId || $alertId < 1) {
        json_response([
            'success' => false,
            'message' => 'A valid alert ID is required.'
        ], 400);
    }

    if (!in_array($newStatus, ['ACKNOWLEDGED', 'RESOLVED'], true)) {
        json_response([
            'success' => false,
            'message' => 'Invalid alert status.'
        ], 400);
    }

    try {
        $pdo->beginTransaction();

        $find = $pdo->prepare("
            SELECT alert_id, status, title
            FROM security_alerts
            WHERE alert_id = ?
            FOR UPDATE
        ");

        $find->execute([$alertId]);
        $alert = $find->fetch(PDO::FETCH_ASSOC);

        if (!$alert) {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'Security alert not found.'
            ], 404);
        }

        $currentStatus = strtoupper((string)$alert['status']);

        if ($currentStatus === $newStatus) {
            $pdo->commit();

            json_response([
                'success' => true,
                'message' => 'This alert already has that status.',
                'status' => $currentStatus
            ]);
        }

        if ($currentStatus === 'RESOLVED') {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'A resolved alert cannot be changed.'
            ], 409);
        }

        if (
            $newStatus === 'ACKNOWLEDGED' &&
            $currentStatus !== 'OPEN'
        ) {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'Only open alerts can be acknowledged.'
            ], 409);
        }

        if (!in_array($currentStatus, ['OPEN', 'ACKNOWLEDGED'], true)) {
            $pdo->rollBack();

            json_response([
                'success' => false,
                'message' => 'This alert cannot be updated.'
            ], 409);
        }

        $update = $pdo->prepare("
            UPDATE security_alerts
            SET
                status = ?,
                reviewed_by = ?,
                reviewed_at = NOW()
            WHERE alert_id = ?
        ");

        $update->execute([
            $newStatus,
            $user['user_id'],
            $alertId
        ]);

        $pdo->commit();

        $auditAction = $newStatus === 'ACKNOWLEDGED'
            ? 'SECURITY_ALERT_ACKNOWLEDGED'
            : 'SECURITY_ALERT_RESOLVED';

        write_audit_log(
            $pdo,
            $auditAction,
            'SECURITY_ALERT',
            (string)$alertId,
            'HR ' . strtolower($newStatus) .
                ' security alert: ' . (string)$alert['title']
        );

        json_response([
            'success' => true,
            'message' => $newStatus === 'ACKNOWLEDGED'
                ? 'Security alert acknowledged.'
                : 'Security alert marked as resolved.',
            'status' => $newStatus
        ]);

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Security alert update failed: ' . $e->getMessage());

        json_response([
            'success' => false,
            'message' => 'Unable to update the security alert.'
        ], 500);
    }
}

json_response([
    'success' => false,
    'message' => 'Method not allowed.'
], 405);
