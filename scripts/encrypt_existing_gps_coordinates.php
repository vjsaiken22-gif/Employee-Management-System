<?php
declare(strict_types=1);

// Run from the project root using CLI:
// php scripts/encrypt_existing_gps_coordinates.php
// Ensure APP_ENCRYPTION_KEY and database environment variables are set.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../backend/bootstrap.php';

try {
    // Validate the key before modifying any rows.
    app_encryption_key();

    $select = $pdo->query("
        SELECT request_id, latitude, longitude
        FROM attendance_verification_requests
        WHERE latitude IS NOT NULL OR longitude IS NOT NULL
        ORDER BY request_id
    ");

    $update = $pdo->prepare("
        UPDATE attendance_verification_requests
        SET latitude = ?, longitude = ?
        WHERE request_id = ?
    ");

    $processed = 0;
    $pdo->beginTransaction();

    while ($row = $select->fetch(PDO::FETCH_ASSOC)) {
        $latitude = $row['latitude'];
        $longitude = $row['longitude'];

        if ($latitude !== null && !str_starts_with((string)$latitude, 'enc:v1:')) {
            $latitude = encrypt_sensitive_value((string)$latitude);
        }

        if ($longitude !== null && !str_starts_with((string)$longitude, 'enc:v1:')) {
            $longitude = encrypt_sensitive_value((string)$longitude);
        }

        $update->execute([$latitude, $longitude, (int)$row['request_id']]);
        $processed++;
    }

    $pdo->commit();
    echo "GPS coordinate migration complete. Rows checked: {$processed}.\n";

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'GPS coordinate migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
