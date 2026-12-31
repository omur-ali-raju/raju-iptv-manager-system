<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - PDO MySQL Database Connection
 */

require_once __DIR__ . '/app.php';

/**
 * Returns a shared PDO instance connected to the configured MySQL database.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = (string) env('DB_HOST', '127.0.0.1');
    $port = (string) env('DB_PORT', '3306');
    $name = (string) env('DB_NAME', 'raju_iptv_manager');
    $user = (string) env('DB_USER', 'root');
    $pass = (string) env('DB_PASS', '');
    $charset = (string) env('DB_CHARSET', 'utf8mb4');

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $name, $charset);

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
        $pdo->exec("SET NAMES {$charset} COLLATE {$charset}_unicode_ci");
    } catch (PDOException $e) {
        app_log('error', 'Database connection failed', ['error' => $e->getMessage()]);
        throw $e;
    }

    return $pdo;
}

/**
 * Connects to the MySQL server without selecting a database (used by setup wizard).
 */
function db_server_connection(): PDO
{
    $host = (string) env('DB_HOST', '127.0.0.1');
    $port = (string) env('DB_PORT', '3306');
    $user = (string) env('DB_USER', 'root');
    $pass = (string) env('DB_PASS', '');
    $charset = (string) env('DB_CHARSET', 'utf8mb4');

    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $host, $port, $charset);

    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
