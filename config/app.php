<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Application Bootstrap & Configuration
 * Compatible with XAMPP local development, cPanel, and InfinityFree shared hosting.
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.1.0');

/**
 * Load environment variables from .env file.
 */
function load_env(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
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
            if (function_exists('putenv')) {
                @putenv($key . '=' . $val);
            }
        }
    }
}

load_env(APP_ROOT . '/.env');

// Optional fallback for hosts where creating dotfiles (.env) is difficult in File Manager
if (!is_file(APP_ROOT . '/.env') && is_file(APP_ROOT . '/config/env.php')) {
    $envArray = include APP_ROOT . '/config/env.php';
    if (is_array($envArray)) {
        foreach ($envArray as $k => $v) {
            $k = (string) $k;
            $v = (string) $v;
            if ($k !== '' && !array_key_exists($k, $_ENV)) {
                $_ENV[$k] = $v;
                if (function_exists('putenv')) {
                    @putenv($k . '=' . $v);
                }
            }
        }
    }
}

/**
 * Get environment variable with fallback.
 */
function env(string $key, mixed $default = null): mixed
{
    if (array_key_exists($key, $_ENV)) {
        return $_ENV[$key];
    }
    if (function_exists('getenv')) {
        $val = getenv($key);
        if ($val !== false) {
            return $val;
        }
    }
    return $default;
}

define('APP_ENV', (string) env('APP_ENV', 'production'));
define('APP_DEBUG', filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN));
define('APP_TIMEZONE', (string) env('APP_TIMEZONE', 'Asia/Dhaka'));
define('DEFAULT_APP_NAME', (string) env('APP_NAME', 'Raju IPTV Manager'));
define('STORAGE_LOGS_DIR', APP_ROOT . '/storage/logs');
define('STORAGE_BACKUPS_DIR', APP_ROOT . '/storage/backups');

@date_default_timezone_set(APP_TIMEZONE);

// Ensure storage directories exist
if (!is_dir(STORAGE_LOGS_DIR)) {
    @mkdir(STORAGE_LOGS_DIR, 0755, true);
}
if (!is_dir(STORAGE_BACKUPS_DIR)) {
    @mkdir(STORAGE_BACKUPS_DIR, 0755, true);
}

// Configure PHP error handling (never leak errors in production)
error_reporting(E_ALL);
@ini_set('log_errors', '1');
@ini_set('error_log', STORAGE_LOGS_DIR . '/php_errors.log');
@ini_set('display_errors', APP_DEBUG ? '1' : '0');

/**
 * Detect whether the current request is over HTTPS (supports reverse proxies & Cloudflare/InfinityFree).
 */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
        return true;
    }
    if (!empty($_SERVER['HTTP_CF_VISITOR']) && str_contains(strtolower((string) $_SERVER['HTTP_CF_VISITOR']), '"scheme":"https"')) {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    return false;
}

/**
 * Detect the actual web installation path (e.g. '' for root or '/raju-iptv-manager' for subfolder).
 * Works reliably on XAMPP, cPanel, and InfinityFree even when DOCUMENT_ROOT uses symlinks.
 */
function detect_install_base_path(): string
{
    // Method 1: Derive from SCRIPT_NAME and SCRIPT_FILENAME relative to APP_ROOT (symlink-safe)
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptFile = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');

    if ($scriptName !== '' && $scriptFile !== '') {
        $realScript = @realpath($scriptFile) ?: $scriptFile;
        $realAppRoot = @realpath(APP_ROOT) ?: APP_ROOT;

        $scriptNorm = str_replace('\\', '/', $realScript);
        $rootNorm = rtrim(str_replace('\\', '/', $realAppRoot), '/');

        if (stripos($scriptNorm, $rootNorm . '/') === 0) {
            $relScript = substr($scriptNorm, strlen($rootNorm)); // e.g. /admin/playlists.php
            if (strlen($scriptName) >= strlen($relScript) && strcasecmp(substr($scriptName, -strlen($relScript)), $relScript) === 0) {
                $prefix = substr($scriptName, 0, strlen($scriptName) - strlen($relScript));
                $prefix = '/' . trim($prefix, '/');
                return $prefix === '/' ? '' : $prefix;
            }
        }
    }

    // Method 2: Fallback to DOCUMENT_ROOT comparison
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? (@realpath((string) $_SERVER['DOCUMENT_ROOT']) ?: (string) $_SERVER['DOCUMENT_ROOT']) : '';
    $appRoot = @realpath(APP_ROOT) ?: APP_ROOT;

    if ($docRoot !== '' && $appRoot !== '') {
        $docRootNorm = rtrim(str_replace('\\', '/', $docRoot), '/');
        $appRootNorm = rtrim(str_replace('\\', '/', $appRoot), '/');
        if (stripos($appRootNorm, $docRootNorm) === 0) {
            $rel = substr($appRootNorm, strlen($docRootNorm));
            $rel = '/' . trim($rel, '/');
            return $rel === '/' ? '' : $rel;
        }
    }

    return '';
}

/**
 * Compute the relative base path of the application for internal navigation & assets.
 */
function app_base_path(): string
{
    $detected = detect_install_base_path();
    if ($detected !== '' || !empty($_SERVER['SCRIPT_NAME'])) {
        return $detected;
    }

    $configured = trim((string) env('APP_URL', ''));
    if ($configured !== '') {
        $parsed = parse_url($configured, PHP_URL_PATH);
        $path = '/' . trim((string) ($parsed ?? ''), '/');
        return $path === '/' ? '' : $path;
    }

    return '';
}

/**
 * Compute the full absolute base URL (scheme + host + installation path).
 * Honors APP_URL when configured, supports root & subfolder installs, and auto-detects host when blank.
 */
function app_base_url(): string
{
    $configured = trim((string) env('APP_URL', ''));
    $detectedPath = detect_install_base_path();

    if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL)) {
        $parts = parse_url($configured);
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $cfgPath = '/' . trim((string) ($parts['path'] ?? ''), '/');
        $cfgPath = $cfgPath === '/' ? '' : $cfgPath;

        if ($host !== '') {
            // If APP_URL has no path (root domain) and app is installed in a subfolder on the same host, preserve subfolder
            $reqHost = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
            $finalPath = $cfgPath;
            if ($cfgPath === '' && $detectedPath !== '' && $reqHost !== '' && $reqHost === strtolower($host)) {
                $finalPath = $detectedPath;
            }
            return $scheme . '://' . $host . $port . $finalPath;
        }
    }

    $scheme = is_https() ? 'https' : 'http';
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        $host = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
    }

    return $scheme . '://' . $host . $detectedPath;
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
 * Build an absolute URL (for M3U / JSON playlist endpoints).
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
