<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Dynamic JSON Channels API
 * Endpoint: /api/channels.json.php
 */

require_once __DIR__ . '/../includes/functions.php';

send_security_headers();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Validate playlist access token if enabled
$tokenEnabled = get_setting('playlist_token_enabled', '0') === '1';
$expectedToken = get_setting('playlist_token', '');

if ($tokenEnabled && $expectedToken !== '') {
    $provided = (string) ($_GET['token'] ?? $_SERVER['HTTP_X_PLAYLIST_TOKEN'] ?? '');
    if ($provided === '' || !hash_equals($expectedToken, $provided)) {
        http_response_code(401);
        echo json_encode([
            'status' => 'error',
            'message' => 'Unauthorized: Valid playlist access token required.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

$pdo = db();
$categoryParam = trim((string) ($_GET['category'] ?? ''));

$where = ['c.is_active = 1'];
$params = [];

if ($categoryParam !== '') {
    if (ctype_digit($categoryParam)) {
        $where[] = 'c.category_id = ?';
        $params[] = (int) $categoryParam;
    } else {
        $where[] = '(cat.slug = ? OR LOWER(cat.name) = LOWER(?))';
        $params[] = $categoryParam;
        $params[] = $categoryParam;
    }
}

$sql = 'SELECT c.id, c.name, c.logo_url, c.stream_url, c.language, c.country, c.epg_id,
               c.is_active, c.updated_at, cat.name AS category_name
        FROM channels c
        LEFT JOIN categories cat ON cat.id = c.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY COALESCE(cat.sort_order, 999999) ASC, c.sort_order ASC, c.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$channels = [];
$lastUpdated = null;
foreach ($rows as $row) {
    if ($lastUpdated === null || ($row['updated_at'] && $row['updated_at'] > $lastUpdated)) {
        $lastUpdated = $row['updated_at'];
    }
    $channels[] = [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'logo' => (string) ($row['logo_url'] ?? ''),
        'category' => (string) ($row['category_name'] ?: 'General'),
        'language' => (string) $row['language'],
        'country' => (string) $row['country'],
        'epg_id' => (string) ($row['epg_id'] ?? ''),
        'stream_url' => (string) $row['stream_url'],
        'active' => (int) $row['is_active'] === 1,
    ];
}

if (!empty($_GET['download'])) {
    header('Content-Disposition: attachment; filename="raju-iptv-channels.json"');
}

echo json_encode([
    'status' => 'success',
    'count' => count($channels),
    'updated_at' => $lastUpdated,
    'channels' => $channels,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
