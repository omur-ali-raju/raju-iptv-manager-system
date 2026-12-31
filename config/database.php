<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Dual-Environment PDO MySQL Database Connection
 * - Localhost (XAMPP): Uses local .env.local / .env (with safe XAMPP fallback)
 * - Production (InfinityFree): Strictly requires configured production credentials
 *   (never falls back to localhost / root credentials).
 */

require_once __DIR__ . '/app.php';

/**
 * Return resolved database credentials for the active environment.
 */
function db_config(): array
{
    $isLocal = is_local_environment();

    if ($isLocal) {
        return [
            'host' => (string) env('DB_HOST', '127.0.0.1'),
            'port' => (string) env('DB_PORT', '3306'),
            'name' => (string) env('DB_NAME', 'raju_iptv_manager'),
            'user' => (string) env('DB_USER', 'root'),
            'pass' => (string) env('DB_PASS', ''),
            'charset' => (string) env('DB_CHARSET', 'utf8mb4'),
            'configured' => true,
        ];
    }

    // Production: NEVER use local XAMPP defaults
    $host = trim((string) env('DB_HOST', ''));
    $port = trim((string) env('DB_PORT', '3306')) ?: '3306';
    $name = trim((string) env('DB_NAME', ''));
    $user = trim((string) env('DB_USER', ''));
    $pass = (string) env('DB_PASS', '');
    $charset = trim((string) env('DB_CHARSET', 'utf8mb4')) ?: 'utf8mb4';

    $isValidProdHost = ($host !== '' && !in_array(strtolower($host), ['127.0.0.1', 'localhost'], true));
    $configured = ($isValidProdHost && $name !== '' && $user !== '');

    return [
        'host' => $host,
        'port' => $port,
        'name' => $name,
        'user' => $user,
        'pass' => $pass,
        'charset' => $charset,
        'configured' => $configured,
    ];
}

/**
 * Returns a shared PDO instance connected to the configured MySQL database.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = db_config();
    if (!$cfg['configured']) {
        throw new RuntimeException('Production database is not configured. Please configure .env.production or config/production.php.');
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $cfg['host'], $cfg['port'], $cfg['name'], $cfg['charset']);

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
        $pdo->exec("SET NAMES {$cfg['charset']} COLLATE {$cfg['charset']}_unicode_ci");
    } catch (PDOException $e) {
        app_log('error', 'Database connection failed', ['host' => $cfg['host'], 'db' => $cfg['name']]);
        throw $e;
    }

    return $pdo;
}

/**
 * Connects to the MySQL server without selecting a database (used by local XAMPP setup only).
 */
function db_server_connection(): PDO
{
    $cfg = db_config();
    if (!$cfg['configured']) {
        throw new RuntimeException('Database is not configured.');
    }

    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']);

    return new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
