<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Application Bootstrap & Configuration
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.0.0');

/**
 * Load environment variables from .env file.
 */
function load_env(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));

        if ($val !== '' && (($val[0] === '"' && str_ends_with($val, '"')) || ($val[0] === "'" && str_ends_with($val, "'")))) {
            $val = substr($val, 1, -1);
        }

        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $val;
            putenv($key . '=' . $val);
        }
    }
}

load_env(APP_ROOT . '/.env');

/**
 * Get environment variable with fallback.
 */
function env(string $key, mixed $default = null): mixed
{
    if (array_key_exists($key, $_ENV)) {
        return $_ENV[$key];
    }
    $val = getenv($key);
    return $val !== false ? $val : $default;
}

define('APP_ENV', (string) env('APP_ENV', 'production'));
define('APP_DEBUG', filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN));
define('APP_TIMEZONE', (string) env('APP_TIMEZONE', 'Asia/Dhaka'));
define('DEFAULT_APP_NAME', (string) env('APP_NAME', 'Raju IPTV Manager'));
define('STORAGE_LOGS_DIR', APP_ROOT . '/storage/logs');
define('STORAGE_BACKUPS_DIR', APP_ROOT . '/storage/backups');

date_default_timezone_set(APP_TIMEZONE);

// Ensure storage directories exist
if (!is_dir(STORAGE_LOGS_DIR)) {
    @mkdir(STORAGE_LOGS_DIR, 0750, true);
}
if (!is_dir(STORAGE_BACKUPS_DIR)) {
    @mkdir(STORAGE_BACKUPS_DIR, 0750, true);
}

// Configure PHP error handling
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', STORAGE_LOGS_DIR . '/php_errors.log');
ini_set('display_errors', APP_DEBUG ? '1' : '0');

/**
 * Detect whether the current request is over HTTPS.
 */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    return false;
}

/**
 * Compute the relative base path of the application (e.g. '/raju-iptv-manager' or '').
 */
function app_base_path(): string
{
    static $basePath = null;
    if ($basePath !== null) {
        return $basePath;
    }

    $configured = trim((string) env('APP_URL', ''));
    if ($configured !== '') {
        $parsed = parse_url($configured, PHP_URL_PATH);
        $basePath = rtrim((string) ($parsed ?? ''), '/');
        return $basePath;
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
    $appRoot = realpath(APP_ROOT);

    if ($docRoot !== false && $appRoot !== false) {
        $docRootNorm = str_replace('\\', '/', rtrim($docRoot, '/\\'));
        $appRootNorm = str_replace('\\', '/', rtrim($appRoot, '/\\'));
        if (stripos($appRootNorm, $docRootNorm) === 0) {
            $rel = substr($appRootNorm, strlen($docRootNorm));
            $basePath = rtrim($rel, '/');
            return $basePath;
        }
    }

    $basePath = '';
    return $basePath;
}

/**
 * Compute the full absolute base URL (scheme + host + base path).
 */
function app_base_url(): string
{
    $configured = trim((string) env('APP_URL', ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }
    $scheme = is_https() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . app_base_path();
}

/**
 * Build a relative application URL for navigation and assets.
 */
function url(string $path = ''): string
{
    $base = app_base_path();
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return $base === '' ? '/' : $base . '/';
    }
    return $base . '/' . $clean;
}

/**
 * Build an absolute URL (for sharing M3U / JSON endpoints).
 */
function full_url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return app_base_url() . '/';
    }
    return app_base_url() . '/' . $clean;
}

/**
 * Write an application log entry to storage/logs/app.log.
 */
function app_log(string $level, string $message, array $context = []): void
{
    $line = sprintf(
        "[%s] [%s] %s %s\n",
        date('Y-m-d H:i:s'),
        strtoupper($level),
        $message,
        $context ? json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : ''
    );
    @file_put_contents(STORAGE_LOGS_DIR . '/app.log', $line, FILE_APPEND | LOCK_EX);
}
