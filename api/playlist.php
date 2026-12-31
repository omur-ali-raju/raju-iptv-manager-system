<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Dynamic M3U Playlist Generator
 * Endpoint: /api/playlist.php
 */

require_once __DIR__ . '/../includes/functions.php';

send_security_headers();

// Validate playlist access token if enabled
$tokenEnabled = get_setting('playlist_token_enabled', '0') === '1';
$expectedToken = get_setting('playlist_token', '');

if ($tokenEnabled && $expectedToken !== '') {
    $provided = (string) ($_GET['token'] ?? $_SERVER['HTTP_X_PLAYLIST_TOKEN'] ?? '');
    if ($provided === '' || !hash_equals($expectedToken, $provided)) {
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo "# Unauthorized: Valid playlist access token required.\n";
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

$sql = 'SELECT c.id, c.name, c.logo_url, c.stream_url, c.epg_id, c.language, c.country,
               cat.name AS category_name
        FROM channels c
        LEFT JOIN categories cat ON cat.id = c.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY COALESCE(cat.sort_order, 999999) ASC, c.sort_order ASC, c.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$channels = $stmt->fetchAll();

header('Content-Type: audio/x-mpegurl; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

if (!empty($_GET['download'])) {
    header('Content-Disposition: attachment; filename="raju-iptv-playlist.m3u"');
}

echo "#EXTM3U\n";

foreach ($channels as $ch) {
    $tvgId = m3u_escape_attr((string) ($ch['epg_id'] ?: ('ch-' . $ch['id'])));
    $tvgLogo = m3u_escape_attr((string) ($ch['logo_url'] ?? ''));
    $groupTitle = m3u_escape_attr((string) ($ch['category_name'] ?: 'General'));
    $title = m3u_escape_title((string) $ch['name']);
    $streamUrl = trim((string) $ch['stream_url']);

    echo "\n";
    echo sprintf(
        '#EXTINF:-1 tvg-id="%s" tvg-logo="%s" group-title="%s",%s',
        $tvgId,
        $tvgLogo,
        $groupTitle,
        $title
    ) . "\n";
    echo $streamUrl . "\n";
}
