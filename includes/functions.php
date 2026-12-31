<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Shared Helper Functions
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/security.php';

/**
 * Flash message helpers.
 */
function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    start_secure_session();
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * Redirect helper.
 */
function redirect(string $path): never
{
    $target = str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')
        ? $path
        : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Load all settings from DB into a cached associative array.
 */
function get_all_settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $defaults = [
        'app_name' => DEFAULT_APP_NAME,
        'default_playlist_format' => 'm3u',
        'playlist_token_enabled' => '0',
        'playlist_token' => '',
        'default_language' => 'Bangla',
        'default_country' => 'Bangladesh',
        'stream_timeout' => '8',
        'pagination_size' => '20',
    ];

    try {
        $rows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
    } catch (Throwable $e) {
        // Fallback to defaults if DB not yet initialized
    }

    $cache = $defaults;
    return $cache;
}

function get_setting(string $key, string $default = ''): string
{
    $all = get_all_settings();
    return array_key_exists($key, $all) ? (string) $all[$key] : $default;
}

function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW())
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()'
    );
    $stmt->execute([$key, $value]);
    get_all_settings(true);
}

/**
 * Record an administrative activity log entry.
 */
function log_activity(?int $adminId, string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO activity_logs (admin_id, action, entity_type, entity_id, details, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$adminId, $action, $entityType, $entityId, $details, client_ip()]);
    } catch (Throwable $e) {
        app_log('warning', 'Failed to write activity log', ['error' => $e->getMessage()]);
    }
}

/**
 * Create a URL-safe slug from a string.
 */
function slugify(string $text): string
{
    $text = trim($text);
    $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($text, 'UTF-8'));
    $slug = trim((string) $slug, '-');
    return $slug !== '' ? $slug : 'category-' . time();
}

/**
 * Escape attribute values for M3U #EXTINF lines.
 */
function m3u_escape_attr(string $value): string
{
    $value = str_replace(["\r", "\n", '"'], [' ', ' ', "'"], $value);
    return trim($value);
}

/**
 * Escape channel title for M3U #EXTINF lines.
 */
function m3u_escape_title(string $value): string
{
    $value = str_replace(["\r", "\n"], ' ', $value);
    return trim($value);
}

/**
 * Format datetime nicely or return fallback.
 */
function format_datetime(?string $dt, string $fallback = 'Never'): string
{
    if (!$dt) {
        return $fallback;
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return $fallback;
    }
    return date('M j, Y g:i A', $ts);
}

/**
 * Format relative time ago string.
 */
function time_ago(?string $dt): string
{
    if (!$dt) {
        return 'Never';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return 'Unknown';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        $m = (int) floor($diff / 60);
        return $m . ' min' . ($m === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 86400) {
        $h = (int) floor($diff / 3600);
        return $h . ' hr' . ($h === 1 ? '' : 's') . ' ago';
    }
    $d = (int) floor($diff / 86400);
    if ($d < 30) {
        return $d . ' day' . ($d === 1 ? '' : 's') . ' ago';
    }
    return date('M j, Y', $ts);
}

/**
 * Split a SQL script into individual executable statements (safe with PDO native prepares).
 */
function split_sql_statements(string $sql): array
{
    $sql = ltrim($sql, "\xEF\xBB\xBF");
    $statements = [];
    $buffer = '';
    $inSingle = false;
    $inDouble = false;
    $len = strlen($sql);

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        if (!$inSingle && !$inDouble && $ch === '-' && $next === '-') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            continue;
        }

        if ($ch === "'" && !$inDouble) {
            $bs = 0;
            for ($j = $i - 1; $j >= 0 && $sql[$j] === '\\'; $j--) {
                $bs++;
            }
            if ($bs % 2 === 0) {
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle) {
            $bs = 0;
            for ($j = $i - 1; $j >= 0 && $sql[$j] === '\\'; $j--) {
                $bs++;
            }
            if ($bs % 2 === 0) {
                $inDouble = !$inDouble;
            }
        }

        if ($ch === ';' && !$inSingle && !$inDouble) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
        } else {
            $buffer .= $ch;
        }
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

/**
 * Format byte sizes into human-readable units.
 */
function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB'];
    $value = $bytes / 1024;
    foreach ($units as $unit) {
        if ($value < 1024 || $unit === 'GB') {
            return number_format($value, 2) . ' ' . $unit;
        }
        $value /= 1024;
    }
    return number_format($value, 2) . ' GB';
}

/**
 * Render stream status badge HTML.
 */
function stream_status_badge(string $status): string
{
    return match ($status) {
        'online' => '<span class="badge badge-soft-success"><span class="status-dot bg-success"></span>Online</span>',
        'offline' => '<span class="badge badge-soft-danger"><span class="status-dot bg-danger"></span>Offline</span>',
        default => '<span class="badge badge-soft-secondary"><span class="status-dot bg-secondary"></span>Unknown</span>',
    };
}

/**
 * Validate channel input fields and return ['data' => array, 'errors' => array].
 */
function validate_channel_input(array $input): array
{
    $errors = [];

    $name = trim((string) ($input['name'] ?? ''));
    $logoUrl = trim((string) ($input['logo_url'] ?? ''));
    $streamUrl = trim((string) ($input['stream_url'] ?? ''));
    $categoryId = isset($input['category_id']) && $input['category_id'] !== '' ? (int) $input['category_id'] : null;
    $language = trim((string) ($input['language'] ?? ''));
    $country = trim((string) ($input['country'] ?? ''));
    $epgId = trim((string) ($input['epg_id'] ?? ''));
    $description = trim((string) ($input['description'] ?? ''));
    $sortOrder = isset($input['sort_order']) && $input['sort_order'] !== '' ? (int) $input['sort_order'] : 0;
    $isActive = isset($input['is_active']) && ((string) $input['is_active'] === '1' || $input['is_active'] === 'on') ? 1 : 0;

    if ($name === '') {
        $errors['name'] = 'Channel name is required.';
    } elseif (mb_strlen($name) > 150) {
        $errors['name'] = 'Channel name cannot exceed 150 characters.';
    }

    if ($streamUrl === '') {
        $errors['stream_url'] = 'Stream URL is required.';
    } elseif (!is_valid_http_url($streamUrl)) {
        $errors['stream_url'] = 'Stream URL must be a valid HTTP or HTTPS URL.';
    }

    if ($logoUrl !== '' && !is_valid_http_url($logoUrl)) {
        $errors['logo_url'] = 'Logo URL must be a valid HTTP or HTTPS URL (or leave blank).';
    }

    if ($categoryId !== null) {
        $stmt = db()->prepare('SELECT id FROM categories WHERE id = ?');
        $stmt->execute([$categoryId]);
        if (!$stmt->fetch()) {
            $errors['category_id'] = 'Selected category does not exist.';
        }
    }

    if (mb_strlen($language) > 80) {
        $errors['language'] = 'Language cannot exceed 80 characters.';
    }
    if (mb_strlen($country) > 80) {
        $errors['country'] = 'Country cannot exceed 80 characters.';
    }
    if (mb_strlen($epgId) > 150) {
        $errors['epg_id'] = 'Channel / EPG ID cannot exceed 150 characters.';
    }

    return [
        'data' => [
            'name' => $name,
            'logo_url' => $logoUrl !== '' ? $logoUrl : null,
            'stream_url' => $streamUrl,
            'category_id' => $categoryId,
            'language' => $language !== '' ? $language : get_setting('default_language', 'Bangla'),
            'country' => $country !== '' ? $country : get_setting('default_country', 'Bangladesh'),
            'epg_id' => $epgId !== '' ? $epgId : null,
            'description' => $description !== '' ? $description : null,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
        ],
        'errors' => $errors,
    ];
}
