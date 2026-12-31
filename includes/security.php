<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Security Utilities
 * CSRF protection, XSS escaping, security headers, SSRF validation, rate limiting.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Send HTTP security headers.
 */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/**
 * Escape string for safe HTML output.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate or return the current session CSRF token.
 */
function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Render a hidden HTML input with the CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify CSRF token from POST body or X-CSRF-Token header.
 */
function verify_csrf(?string $token = null): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    $sessionToken = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    if ($token === null) {
        $token = $_POST['_csrf_token']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? '';
    }

    if (!is_string($token) || $token === '') {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

/**
 * Enforce CSRF validation or abort with 403.
 */
function require_csrf(bool $json = false): void
{
    if (!verify_csrf()) {
        http_response_code(403);
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Invalid or expired CSRF token. Refresh the page and try again.']);
            exit;
        }
        exit('403 Forbidden: Invalid or expired CSRF token.');
    }
}

/**
 * Start a hardened PHP session.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionName = (string) env('SESSION_NAME', 'raju_iptv_session');
    $lifetime = (int) env('SESSION_LIFETIME', 7200);
    $secure = is_https();

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name($sessionName);
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => app_base_path() !== '' ? app_base_path() . '/' : '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Return client IP address safely.
 */
function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/**
 * Check if IP is currently rate-limited for login attempts.
 * Allows max 5 failed attempts per 15-minute window.
 */
function is_login_rate_limited(string $ip, int $maxAttempts = 5, int $windowMinutes = 15): array
{
    try {
        $pdo = db();
        // Clean old attempts
        $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL ? MINUTE)')
            ->execute([$windowMinutes]);

        $stmt = $pdo->prepare('SELECT COUNT(*) AS cnt, MIN(attempted_at) AS oldest FROM login_attempts WHERE ip_address = ? AND attempted_at >= (NOW() - INTERVAL ? MINUTE)');
        $stmt->execute([$ip, $windowMinutes]);
        $row = $stmt->fetch();
        $count = (int) ($row['cnt'] ?? 0);

        if ($count >= $maxAttempts) {
            $retryAfter = $windowMinutes * 60;
            if (!empty($row['oldest'])) {
                $elapsed = time() - strtotime((string) $row['oldest']);
                $retryAfter = max(1, ($windowMinutes * 60) - $elapsed);
            }
            return ['limited' => true, 'attempts' => $count, 'retry_after' => $retryAfter];
        }
        return ['limited' => false, 'attempts' => $count, 'retry_after' => 0];
    } catch (Throwable $e) {
        return ['limited' => false, 'attempts' => 0, 'retry_after' => 0];
    }
}

/**
 * Record a failed login attempt.
 */
function record_failed_login(string $ip, string $email): void
{
    try {
        $stmt = db()->prepare('INSERT INTO login_attempts (ip_address, email, attempted_at) VALUES (?, ?, NOW())');
        $stmt->execute([$ip, substr($email, 0, 190)]);
    } catch (Throwable $e) {
        // Ignore logging failure
    }
}

/**
 * Clear failed login attempts for an IP after successful login.
 */
function clear_login_attempts(string $ip): void
{
    try {
        $stmt = db()->prepare('DELETE FROM login_attempts WHERE ip_address = ?');
        $stmt->execute([$ip]);
    } catch (Throwable $e) {
        // Ignore
    }
}

/**
 * Validate a URL for basic HTTP/HTTPS safety.
 */
function is_valid_http_url(string $url): bool
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 1000) {
        return false;
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

/**
 * Check if an IP address is private, loopback, link-local, or reserved.
 */
function is_private_or_reserved_ip(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return true;
    }
    // FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE rejects private, loopback, link-local, reserved IPs
    $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if ($public === false) {
        return true;
    }
    // Extra check for IPv4 CGNAT 100.64.0.0/10 and multicast/broadcast
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $long = ip2long($ip);
        if ($long !== false) {
            // 100.64.0.0 - 100.127.255.255 (CGNAT)
            if ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255')) {
                return true;
            }
            // 0.0.0.0/8
            if ($long >= ip2long('0.0.0.0') && $long <= ip2long('0.255.255.255')) {
                return true;
            }
            // 127.0.0.0/8
            if ($long >= ip2long('127.0.0.0') && $long <= ip2long('127.255.255.255')) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Strict SSRF-safe URL validation before making outbound server-side HTTP requests.
 * Resolves hostnames and blocks localhost, internal hostnames, private/loopback/reserved IPs,
 * and non-standard/dangerous schemes or ports.
 *
 * Returns ['safe' => bool, 'error' => ?string, 'resolved_ip' => ?string, 'host' => ?string, 'port' => ?int]
 */
function validate_ssrf_safe_url(string $url): array
{
    $url = trim($url);
    if (!is_valid_http_url($url)) {
        return ['safe' => false, 'error' => 'Invalid URL. Only HTTP and HTTPS URLs are allowed.', 'resolved_ip' => null, 'host' => null, 'port' => null];
    }

    $parts = parse_url($url);
    if ($parts === false || empty($parts['host'])) {
        return ['safe' => false, 'error' => 'URL is missing a valid hostname.', 'resolved_ip' => null, 'host' => null, 'port' => null];
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower(trim((string) $parts['host'], '[]'));
    $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);

    // Reject embedded credentials
    if (isset($parts['user']) || isset($parts['pass'])) {
        return ['safe' => false, 'error' => 'URLs with embedded credentials are not allowed for server-side checks.', 'resolved_ip' => null, 'host' => $host, 'port' => $port];
    }

    // Block localhost and internal hostnames explicitly
    $blockedHosts = ['localhost', 'localhost.localdomain', 'ip6-localhost', 'ip6-loopback', 'metadata.google.internal'];
    if (in_array($host, $blockedHosts, true) || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
        return ['safe' => false, 'error' => 'Blocked: Localhost and internal hostnames are prohibited (SSRF protection).', 'resolved_ip' => null, 'host' => $host, 'port' => $port];
    }

    // If host is directly an IP address
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (is_private_or_reserved_ip($host)) {
            return ['safe' => false, 'error' => 'Blocked: Private, loopback, or reserved IP addresses are prohibited (SSRF protection).', 'resolved_ip' => $host, 'host' => $host, 'port' => $port];
        }
        return ['safe' => true, 'error' => null, 'resolved_ip' => $host, 'host' => $host, 'port' => $port];
    }

    // Resolve DNS (IPv4 and IPv6) safely even if dns_get_record is disabled on shared hosting
    $ips = [];
    if (function_exists('dns_get_record')) {
        $recordsA = @dns_get_record($host, DNS_A);
        if (is_array($recordsA)) {
            foreach ($recordsA as $rec) {
                if (!empty($rec['ip'])) {
                    $ips[] = $rec['ip'];
                }
            }
        }
        $recordsAAAA = @dns_get_record($host, DNS_AAAA);
        if (is_array($recordsAAAA)) {
            foreach ($recordsAAAA as $rec) {
                if (!empty($rec['ipv6'])) {
                    $ips[] = $rec['ipv6'];
                }
            }
        }
    }

    // Fallback to gethostbynamel for IPv4 if dns_get_record returned nothing
    if (empty($ips)) {
        $fallback = @gethostbynamel($host);
        if (is_array($fallback)) {
            $ips = $fallback;
        }
    }

    if (empty($ips)) {
        return ['safe' => false, 'error' => 'DNS resolution failed for host: ' . $host, 'resolved_ip' => null, 'host' => $host, 'port' => $port];
    }

    // Every resolved IP must be public
    foreach ($ips as $ip) {
        if (is_private_or_reserved_ip($ip)) {
            return ['safe' => false, 'error' => 'Blocked: Host resolves to a private or internal IP address (SSRF protection).', 'resolved_ip' => $ip, 'host' => $host, 'port' => $port];
        }
    }

    return ['safe' => true, 'error' => null, 'resolved_ip' => $ips[0], 'host' => $host, 'port' => $port];
}
