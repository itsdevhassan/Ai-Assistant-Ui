<?php
/**
 * Security helpers: CSRF protection, input sanitization, rate limiting.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

// ---------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Verify CSRF token from a JSON API request or form request, and stop with
 * a 403 JSON response if invalid. Reads token from header X-CSRF-Token,
 * JSON body field "csrf_token", or POST field "csrf_token".
 */
function require_csrf_or_fail(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? null;

    if ($token === null) {
        $raw = file_get_contents('php://input');
        if ($raw) {
            $json = json_decode($raw, true);
            if (is_array($json) && isset($json['csrf_token'])) {
                $token = $json['csrf_token'];
            }
        }
    }

    if (!verify_csrf($token)) {
        json_response(['success' => false, 'error' => 'Invalid or missing security token. Please refresh the page.'], 403);
    }
}

// ---------------------------------------------------------------
// Sanitization
// ---------------------------------------------------------------
function clean_str(?string $value): string
{
    return trim(strip_tags($value ?? ''));
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// ---------------------------------------------------------------
// JSON response helper
// ---------------------------------------------------------------
function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// ---------------------------------------------------------------
// Rate limiting (DB backed, per user/IP + action)
// ---------------------------------------------------------------
function rate_limit_check(string $action, int $maxPerMinute, ?int $userId = null): bool
{
    $db = Database::getConnection();
    $identifier = $userId ? "user:$userId" : 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

    $stmt = $db->prepare(
        "SELECT COUNT(*) as cnt FROM rate_limits
         WHERE identifier = :id AND action = :action AND created_at > (NOW() - INTERVAL 1 MINUTE)"
    );
    $stmt->execute(['id' => $identifier, 'action' => $action]);
    $count = (int) $stmt->fetchColumn();

    if ($count >= $maxPerMinute) {
        return false;
    }

    $insert = $db->prepare("INSERT INTO rate_limits (identifier, action, created_at) VALUES (:id, :action, NOW())");
    $insert->execute(['id' => $identifier, 'action' => $action]);

    // Occasionally clean old rows so the table doesn't grow forever
    if (random_int(1, 50) === 1) {
        $db->exec("DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 HOUR)");
    }

    return true;
}

function require_rate_limit(string $action, int $maxPerMinute, ?int $userId = null): void
{
    if (!rate_limit_check($action, $maxPerMinute, $userId)) {
        json_response(['success' => false, 'error' => 'Too many requests. Please slow down and try again shortly.'], 429);
    }
}

// ---------------------------------------------------------------
// File upload validation
// ---------------------------------------------------------------
function validate_uploaded_file(array $file, array $allowedExt, int $maxSizeMb): array
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return [false, 'File upload failed.'];
    }
    if ($file['size'] > $maxSizeMb * 1024 * 1024) {
        return [false, "File exceeds the {$maxSizeMb}MB size limit."];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return [false, 'File type not allowed.'];
    }

    // Verify actual MIME type server-side, never trust the client
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowedMimes = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'docx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    ];

    if (isset($allowedMimes[$ext]) && !in_array($mime, $allowedMimes[$ext], true)) {
        return [false, 'File content does not match its extension.'];
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return [false, 'Invalid upload.'];
    }

    return [true, $ext];
}

function safe_filename(string $originalName): string
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $random = bin2hex(random_bytes(16));
    return $random . '.' . preg_replace('/[^a-z0-9]/', '', $ext);
}
