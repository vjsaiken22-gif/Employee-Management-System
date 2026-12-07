<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

require_once __DIR__ . '/config.php';

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function require_login(): array {
    if (empty($_SESSION['user_id'])) {
        json_response(['success' => false, 'message' => 'Please log in again.'], 401);
    }
    return [
        'user_id' => (int)$_SESSION['user_id'],
        'name' => (string)$_SESSION['name'],
        'email' => (string)$_SESSION['email'],
        'role' => (string)$_SESSION['role'],
    ];
}

function require_role(string $role): array {
    $user = require_login();
    if ($user['role'] !== $role) {
        json_response(['success' => false, 'message' => 'You do not have permission to do that.'], 403);
    }
    return $user;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_csrf(): void {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    if (!$stored || !$sent || !hash_equals($stored, $sent)) {
        json_response(['success' => false, 'message' => 'Security token expired. Refresh the page and try again.'], 419);
    }
}

function request_json_or_post(): array {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '{}', true);
        return is_array($data) ? $data : [];
    }
    return $_POST;
}

function write_audit_log(
    PDO $pdo,
    string $action,
    ?string $entityType = null,
    ?string $entityId = null,
    ?string $description = null,
    ?array $actor = null
): void {
    try {
        $actor = $actor ?? (
            !empty($_SESSION['user_id'])
                ? [
                    'user_id' => (int)$_SESSION['user_id'],
                    'name' => (string)($_SESSION['name'] ?? 'Unknown'),
                    'email' => (string)($_SESSION['email'] ?? ''),
                ]
                : []
        );

        $userId = isset($actor['user_id'])
            ? (int)$actor['user_id']
            : null;

        $actorName = trim((string)($actor['name'] ?? ''))
            ?: 'Unknown User';

        $actorEmail = trim((string)($actor['email'] ?? ''))
            ?: null;

        $ipAddress = substr(
            (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            0,
            45
        );

        $userAgent = substr(
            (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            0,
            255
        );

        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (
                user_id,
                actor_name,
                actor_email,
                action,
                entity_type,
                entity_id,
                description,
                ip_address,
                user_agent
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $userId ?: null,
            $actorName,
            $actorEmail,
            strtoupper($action),
            $entityType,
            $entityId,
            $description,
            $ipAddress ?: null,
            $userAgent ?: null
        ]);

    } catch (Throwable $e) {
        error_log('Audit logging failed: ' . $e->getMessage());
    }
}

/**
 * Creates an HR-facing security alert.
 * Duplicate alerts of the same type, IP, and account
 * within 15 minutes are suppressed.
 *
 * Alert failures never interrupt authentication.
 */
function create_security_alert(
    PDO $pdo,
    string $alertType,
    string $severity,
    string $title,
    string $description,
    ?int $userId = null,
    string $actorName = 'Unknown User',
    ?string $actorEmail = null
): bool {
    try {
        $allowedSeverities = ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'];

        if (!in_array($severity, $allowedSeverities, true)) {
            $severity = 'MEDIUM';
        }

        $ipAddress = substr(
            (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            0,
            45
        );

        $userAgent = substr(
            (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            0,
            255
        );

        // Prevent duplicate alert generation.
        $duplicate = $pdo->prepare("
            SELECT alert_id
            FROM security_alerts
            WHERE alert_type = ?
              AND (ip_address <=> ?)
              AND (actor_email <=> ?)
              AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
            LIMIT 1
        ");

        $duplicate->execute([
            $alertType,
            $ipAddress ?: null,
            $actorEmail
        ]);

        if ($duplicate->fetchColumn()) {
            return false;
        }

        $insert = $pdo->prepare("
            INSERT INTO security_alerts (
                user_id,
                actor_name,
                actor_email,
                alert_type,
                severity,
                title,
                description,
                ip_address,
                user_agent
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $insert->execute([
            $userId ?: null,
            substr(
                trim($actorName) !== '' ? trim($actorName) : 'Unknown User',
                0,
                150
            ),
            $actorEmail,
            $alertType,
            $severity,
            substr($title, 0, 200),
            $description,
            $ipAddress ?: null,
            $userAgent ?: null
        ]);

        return true;

    } catch (Throwable $e) {
        error_log('Security alert creation failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Encrypts a string using AES-256-GCM.
 * Stored format: enc:v1:base64(nonce || tag || ciphertext)
 */
function encrypt_sensitive_value(string $plaintext): string {
    $key = app_encryption_key();
    $nonce = random_bytes(12);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $plaintext,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $nonce,
        $tag,
        'employee-attendance:gps:v1',
        16
    );

    if ($ciphertext === false || strlen($tag) !== 16) {
        throw new RuntimeException('Unable to encrypt sensitive location data.');
    }

    return 'enc:v1:' . base64_encode($nonce . $tag . $ciphertext);
}

/**
 * Decrypts AES-256-GCM values.
 * Values without our version prefix are returned unchanged
 * to support records created before encryption rollout.
 */
function decrypt_sensitive_value(?string $storedValue): ?string {
    if ($storedValue === null || $storedValue === '') {
        return $storedValue;
    }

    if (!str_starts_with($storedValue, 'enc:v1:')) {
        return $storedValue;
    }

    $key = app_encryption_key();
    $payload = base64_decode(substr($storedValue, 7), true);

    if ($payload === false || strlen($payload) < 29) {
        throw new RuntimeException('Stored encrypted location data is malformed.');
    }

    $nonce = substr($payload, 0, 12);
    $tag = substr($payload, 12, 16);
    $ciphertext = substr($payload, 28);

    $plaintext = openssl_decrypt(
        $ciphertext,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $nonce,
        $tag,
        'employee-attendance:gps:v1'
    );

    if ($plaintext === false) {
        throw new RuntimeException('Unable to decrypt stored location data. Check APP_ENCRYPTION_KEY.');
    }

    return $plaintext;
}
