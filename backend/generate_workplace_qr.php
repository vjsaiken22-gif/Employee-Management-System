<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

// Only HR can access this endpoint.
$hr = require_role('HR');

// GET: Retrieve available workplaces.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->query("
            SELECT workplace_id, name
            FROM workplaces
            ORDER BY name ASC
        ");

        $workplaces = $stmt->fetchAll(PDO::FETCH_ASSOC);

        json_response([
            'success' => true,
            'workplaces' => $workplaces
        ]);

    } catch (Throwable $e) {
        error_log('Workplace retrieval error: ' . $e->getMessage());

        json_response([
            'success' => false,
            'message' => 'Unable to retrieve workplaces.'
        ], 500);
    }
}

// POST: Generate a new workplace QR code.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response([
        'success' => false,
        'message' => 'Invalid request method.'
    ], 405);
}

require_csrf();

$data = request_json_or_post();

$workplaceId = filter_var(
    $data['workplace_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$workplaceId || $workplaceId < 1) {
    json_response([
        'success' => false,
        'message' => 'Please select a valid workplace.'
    ], 422);
}

try {
    $pdo->beginTransaction();

    // Lock the workplace row to prevent simultaneous generation
    // for the same workplace.
    $workplaceStmt = $pdo->prepare("
        SELECT workplace_id, name
        FROM workplaces
        WHERE workplace_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $workplaceStmt->execute([$workplaceId]);

    $workplace = $workplaceStmt->fetch(PDO::FETCH_ASSOC);

    if (!$workplace) {
        $pdo->rollBack();

        json_response([
            'success' => false,
            'message' => 'The selected workplace does not exist.'
        ], 404);
    }

    // Generate a cryptographically secure random token.
    $rawToken = bin2hex(random_bytes(32));

    // Store only its SHA-256 hash in the database.
    $tokenHash = hash('sha256', $rawToken);

    // Deactivate previous QR codes for this workplace.
    $invalidateStmt = $pdo->prepare("
        UPDATE qr_codes
        SET is_active = 0
        WHERE workplace_id = ?
          AND is_active = 1
    ");

    $invalidateStmt->execute([$workplaceId]);

    // Save the new QR code with a 60-second lifetime.
    $insertStmt = $pdo->prepare("
        INSERT INTO qr_codes (
            workplace_id,
            token_hash,
            generated_at,
            expires_at,
            is_active,
            is_used
        )
        VALUES (
            ?,
            ?,
            NOW(),
            DATE_ADD(NOW(), INTERVAL 60 SECOND),
            1,
            0
        )
    ");

    $insertStmt->execute([
        $workplaceId,
        $tokenHash
    ]);

    $qrId = (int)$pdo->lastInsertId();

    $pdo->commit();

    json_response([
        'success' => true,
        'qr_id' => $qrId,
        'token' => $rawToken,
        'workplace_id' => (int)$workplace['workplace_id'],
        'workplace_name' => (string)$workplace['name'],
        'expires_in' => 60,
        'message' => 'Workplace QR code generated successfully.'
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Workplace QR generation error: ' . $e->getMessage());

    json_response([
        'success' => false,
        'message' => 'Unable to generate workplace QR code.'
    ], 500);
}
