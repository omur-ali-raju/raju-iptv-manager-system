<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Dual-Environment Application Bootstrap
 * Seamlessly supports Localhost (XAMPP) and Production (InfinityFree / shared PHP hosting)
 * from one shared codebase without manual URL or environment edits.
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.2.0');

/**
 * Detect whether the current HTTP request is running on localhost / local development.
 */
function is_local_environment(): bool
{
    if (PHP_SAPI === 'cli') {
        $cliHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($cliHost !== '') {
            $hostOnly = explode(':', $cliHost)[0];
            return in_array($hostOnly, ['localhost', '127.0.0.1', '::1'], true)
                || str_ends_with($hostOnly, '.local')
                || str_ends_with($hostOnly, '.test');
        }
        return true;
    }

    $rawHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
    $host = explode(':', $rawHost)[0];

    if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        return true;
    }
    if (str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
        return true;
    }

    return false;
}

/**
 * Parse a .env file into an associative array without mutating global state yet.
 */
function parse_env_file(string $path): array
{
    if (!@is_file($path) || !@is_readable($path)) {
        return [];
    }

    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }

    $vars = [];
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
            $val = str_replace('\\"', '"', $val);
        }

        if ($key !== '') {
            $vars[$key] = $val;
        }
    }
    return $vars;
}

/**
 * Apply parsed key/value pairs into $_ENV (first loaded file wins).
 */
function apply_env_vars(array $vars): void
{
    foreach ($vars as $key => $val) {
        $key = (string) $key;
        $val = (string) $val;
        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $val;
            if (function_exists('putenv')) {
                @putenv($key . '=' . $val);
            }
        }
    }
}

/**
 * Load environment configuration strictly separated by environment:
 * - Localhost: .env.local -> .env
 * - Production: outside-webroot ../.raju-iptv-env -> .env.production -> config/production.php -> .env (only if non-local DB)
 */
function load_environment_config(): string
{
    $isLocal = is_local_environment();

    if ($isLocal) {
        $candidates = [
            APP_ROOT . '/.env.local',
            APP_ROOT . '/.env',
        ];
        foreach ($candidates as $file) {
            $vars = parse_env_file($file);
            if (!empty($vars)) {
                apply_env_vars($vars);
                return basename($file);
            }
        }
        return 'none';
    }

    // Production: check outside webroot first (if permitted by hosting open_basedir)
    $parentEnv = dirname(APP_ROOT) . '/.raju-iptv-env';
    $vars = parse_env_file($parentEnv);
    if (!empty($vars)) {
        apply_env_vars($vars);
        return 'outside-webroot';
    }

    // Production: .env.production
    $prodEnv = APP_ROOT . '/.env.production';
    $vars = parse_env_file($prodEnv);
    if (!empty($vars)) {
        apply_env_vars($vars);
        return '.env.production';
    }

    // Production: config/production.php (fallback for hosts where dotfiles are restricted)
    $prodPhp = APP_ROOT . '/config/production.php';
    if (@is_file($prodPhp) && @is_readable($prodPhp)) {
        $phpVars = include $prodPhp;
        if (is_array($phpVars) && !empty($phpVars)) {
            apply_env_vars($phpVars);
            return 'config/production.php';
        }
    }

    // Production: .env (ONLY accept if it is NOT pointing at localhost DB credentials)
    $dotEnv = APP_ROOT . '/.env';
    $vars = parse_env_file($dotEnv);
    if (!empty($vars)) {
        $dbHost = strtolower(trim((string) ($vars['DB_HOST'] ?? '')));
        if ($dbHost !== '' && !in_array($dbHost, ['127.0.0.1', 'localhost'], true)) {
            apply_env_vars($vars);
            return '.env';
        }
    }

    return 'none';
}

define('ACTIVE_CONFIG_SOURCE', load_environment_config());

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

define('APP_IS_LOCAL', is_local_environment());
define('APP_ENV', APP_IS_LOCAL ? 'development' : 'production');
define('APP_DEBUG', APP_IS_LOCAL ? filter_var(env('APP_DEBUG', true), FILTER_VALIDATE_BOOLEAN) : false);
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

// Configure PHP error handling (never display errors in production)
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
 * Symlink-safe for XAMPP, cPanel, and InfinityFree.
 */
function detect_install_base_path(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptFile = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');

    if ($scriptName !== '' && $scriptFile !== '') {
        $realScript = @realpath($scriptFile) ?: $scriptFile;
        $realAppRoot = @realpath(APP_ROOT) ?: APP_ROOT;

        $scriptNorm = str_replace('\\', '/', $realScript);
        $rootNorm = rtrim(str_replace('\\', '/', $realAppRoot), '/');

        if (stripos($scriptNorm, $rootNorm . '/') === 0) {
            $relScript = substr($scriptNorm, strlen($rootNorm));
            if (strlen($scriptName) >= strlen($relScript) && strcasecmp(substr($scriptName, -strlen($relScript)), $relScript) === 0) {
                $prefix = substr($scriptName, 0, strlen($scriptName) - strlen($relScript));
                $prefix = '/' . trim($prefix, '/');
                return $prefix === '/' ? '' : $prefix;
            }
        }
    }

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
 * Relative base path for internal links and assets.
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
 * Environment-aware absolute base URL:
 * - On Localhost: ALWAYS uses the active localhost host + subfolder (e.g. http://localhost/raju-iptv-manager)
 * - On Production: ALWAYS uses the live production domain (never localhost), honoring APP_URL or live HTTP_HOST.
 */
function app_base_url(): string
{
    $isLocal = is_local_environment();
    $detectedPath = detect_install_base_path();
    $reqHost = trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));

    // On localhost, always reflect the active local URL automatically
    if ($isLocal) {
        $scheme = is_https() ? 'https' : 'http';
        $host = $reqHost !== '' ? $reqHost : 'localhost';
        return $scheme . '://' . $host . $detectedPath;
    }

    // On production, honor a valid non-localhost APP_URL if configured
    $configured = trim((string) env('APP_URL', ''));
    if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL)) {
        $parts = parse_url($configured);
        $cfgHost = strtolower((string) ($parts['host'] ?? ''));
        if ($cfgHost !== '' && !in_array($cfgHost, ['localhost', '127.0.0.1', '::1'], true)) {
            $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
            $port = isset($parts['port']) ? ':' . $parts['port'] : '';
            $cfgPath = '/' . trim((string) ($parts['path'] ?? ''), '/');
            $cfgPath = $cfgPath === '/' ? '' : $cfgPath;

            $reqHostOnly = strtolower(explode(':', $reqHost)[0]);
            $finalPath = $cfgPath;
            if ($cfgPath === '' && $detectedPath !== '' && ($reqHostOnly === '' || $reqHostOnly === $cfgHost)) {
                $finalPath = $detectedPath;
            }
            return $scheme . '://' . $cfgHost . $port . $finalPath;
        }
    }

    // Production automatic fallback: use the live request domain (defaults to HTTPS if behind SSL/proxy)
    $scheme = is_https() ? 'https' : 'http';
    return $scheme . '://' . $reqHost . $detectedPath;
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
