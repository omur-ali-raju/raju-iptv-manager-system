<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Authentication & Session Middleware
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/functions.php';

/**
 * Check whether the database schema is installed and at least one admin exists.
 */
function has_any_admin(): bool
{
    try {
        $count = (int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        return $count > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Check if required tables exist in the database.
 */
function is_database_installed(): bool
{
    try {
        $stmt = db()->query("SHOW TABLES LIKE 'admins'");
        return $stmt->fetch() !== false;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Return the currently authenticated admin record, or null.
 */
function current_admin(): ?array
{
    static $admin = false;
    if ($admin !== false) {
        return $admin;
    }

    start_secure_session();
    $adminId = $_SESSION['admin_id'] ?? null;
    if (!is_int($adminId) && !ctype_digit((string) $adminId)) {
        $admin = null;
        return null;
    }

    // Session inactivity timeout
    $lifetime = (int) env('SESSION_LIFETIME', 7200);
    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) > $lifetime) {
        logout_admin(false);
        $admin = null;
        return null;
    }
    $_SESSION['last_activity'] = time();

    try {
        $stmt = db()->prepare('SELECT id, name, email, role, last_login_at, created_at FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $adminId]);
        $row = $stmt->fetch();
        if (!$row) {
            logout_admin(false);
            $admin = null;
            return null;
        }
        $admin = $row;
        return $admin;
    } catch (Throwable $e) {
        $admin = null;
        return null;
    }
}

/**
 * Require an authenticated administrator for admin pages or API endpoints.
 */
function require_auth(bool $json = false): array
{
    send_security_headers();
    $admin = current_admin();
    if ($admin !== null) {
        return $admin;
    }

    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Authentication required.']);
        exit;
    }

    if (!has_any_admin()) {
        redirect('admin/setup.php');
    }

    set_flash('warning', 'Please sign in to access the admin panel.');
    redirect('admin/login.php');
}

/**
 * Attempt admin login with rate limiting and secure password verification.
 * Returns ['ok' => bool, 'error' => ?string]
 */
function attempt_login(string $email, string $password): array
{
    start_secure_session();
    $ip = client_ip();
    $email = strtolower(trim($email));

    $rate = is_login_rate_limited($ip);
    if ($rate['limited']) {
        $mins = (int) ceil($rate['retry_after'] / 60);
        return ['ok' => false, 'error' => "Too many failed login attempts. Please try again in {$mins} minute(s)."];
    }

    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Email and password are required.'];
    }

    $stmt = db()->prepare('SELECT id, name, email, password_hash, role FROM admins WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
        record_failed_login($ip, $email);
        app_log('warning', 'Failed admin login attempt', ['email' => $email, 'ip' => $ip]);
        return ['ok' => false, 'error' => 'Invalid email address or password.'];
    }

    // Rehash password if algorithm parameters were upgraded
    if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([$newHash, $admin['id']]);
    }

    clear_login_attempts($ip);

    // Regenerate session ID to prevent session fixation
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_email'] = (string) $admin['email'];
    $_SESSION['last_activity'] = time();
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

    db()->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = ?')->execute([(int) $admin['id']]);
    log_activity((int) $admin['id'], 'admin_login', 'admin', (int) $admin['id'], 'Administrator signed in');

    return ['ok' => true, 'error' => null];
}

/**
 * Destroy the current admin session.
 */
function logout_admin(bool $log = true): void
{
    start_secure_session();
    $adminId = isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null;

    if ($log && $adminId) {
        log_activity($adminId, 'admin_logout', 'admin', $adminId, 'Administrator signed out');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();
}
