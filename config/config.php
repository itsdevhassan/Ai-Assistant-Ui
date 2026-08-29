<?php
/**
 * Core configuration loader.
 * Reads /.env (if present) and exposes settings through env()/config().
 */

if (session_status() === PHP_SESSION_NONE) {
    // Secure session settings must be set BEFORE session_start()
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

// ---------------------------------------------------------------
// .env loader (no external dependency needed)
// ---------------------------------------------------------------
function loadEnv(string $path): void
{
    if (!file_exists($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        // Strip surrounding quotes
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }
        if (!array_key_exists($name, $_ENV)) {
            $_ENV[$name] = $value;
            putenv("$name=$value");
        }
    }
}

loadEnv(__DIR__ . '/../.env');

function env(string $key, $default = null)
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === null) {
        return $default;
    }
    if (is_string($value)) {
        $lower = strtolower($value);
        if ($lower === 'true') return true;
        if ($lower === 'false') return false;
    }
    return $value;
}

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', env('APP_NAME', 'AI Assistant'));
define('APP_URL', rtrim(env('APP_URL', 'http://localhost/AI-Assistant'), '/'));
define('APP_DEBUG', env('APP_DEBUG', false) === true);
define('APP_KEY', env('APP_KEY', 'insecure-default-key-please-change'));

define('AI_API_URL', env('AI_API_URL', ''));
define('AI_API_KEY', env('AI_API_KEY', ''));
define('AI_MODEL', env('AI_MODEL', 'gpt-4o-mini'));
define('AI_MAX_TOKENS', (int) env('AI_MAX_TOKENS', 2048));
define('AI_TEMPERATURE', (float) env('AI_TEMPERATURE', 0.7));
define('AI_VISION_ENABLED', env('AI_VISION_ENABLED', false) === true);

define('IMAGE_API_URL', env('IMAGE_API_URL', ''));
define('IMAGE_API_KEY', env('IMAGE_API_KEY', ''));
define('IMAGE_MODEL', env('IMAGE_MODEL', 'dall-e-3'));
define('IMAGE_SIZE', env('IMAGE_SIZE', '1024x1024'));

define('GOOGLE_CLIENT_ID', env('GOOGLE_CLIENT_ID', ''));
define('GOOGLE_CLIENT_SECRET', env('GOOGLE_CLIENT_SECRET', ''));
define('GOOGLE_REDIRECT_URI', env('GOOGLE_REDIRECT_URI', APP_URL . '/auth/google-callback.php'));

define('MAX_UPLOAD_SIZE_MB', (int) env('MAX_UPLOAD_SIZE_MB', 10));

define('RATE_LIMIT_CHAT_PER_MINUTE', (int) env('RATE_LIMIT_CHAT_PER_MINUTE', 15));
define('RATE_LIMIT_IMAGE_PER_MINUTE', (int) env('RATE_LIMIT_IMAGE_PER_MINUTE', 5));
define('RATE_LIMIT_LOGIN_PER_MINUTE', (int) env('RATE_LIMIT_LOGIN_PER_MINUTE', 8));

// Error handling: never leak internals to the browser
if (APP_DEBUG) {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(E_ALL);
}
ini_set('log_errors', 1);
ini_set('error_log', APP_ROOT . '/storage_error.log');

set_exception_handler(function ($e) {
    error_log('Uncaught exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    if (str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/') || str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Something went wrong. Please try again.']);
    } else {
        echo 'Something went wrong. Please try again.';
    }
});
