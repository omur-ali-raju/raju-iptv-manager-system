<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Authenticated Admin AJAX Endpoint for Channels
 */

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
$admin = require_auth(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

require_csrf(true);

$raw = file_get_contents('php://input');
$input = json_decode((string) $raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string) ($input['action'] ?? '');
$pdo = db();

if ($action === 'toggle_active') {
    $channelId = (int) ($input['channel_id'] ?? 0);
    $isActive = !empty($input['is_active']) ? 1 : 0;

    if ($channelId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid channel ID.']);
        exit;
    }

    $stmt = $pdo->prepare('SELECT name FROM channels WHERE id = ? LIMIT 1');
    $stmt->execute([$channelId]);
    $ch = $stmt->fetch();
    if (!$ch) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Channel not found.']);
        exit;
    }

    $pdo->prepare('UPDATE channels SET is_active = ? WHERE id = ?')->execute([$isActive, $channelId]);
    log_activity((int) $admin['id'], $isActive ? 'channel_activate' : 'channel_deactivate', 'channel', $channelId, ($isActive ? 'Activated' : 'Deactivated') . ' channel: ' . $ch['name']);

    echo json_encode([
        'status' => 'success',
        'channel_id' => $channelId,
        'is_active' => (bool) $isActive,
        'message' => '"' . $ch['name'] . '" is now ' . ($isActive ? 'Active' : 'Inactive') . '.',
    ]);
    exit;
}

if ($action === 'mark_playback_verified') {
    $channelId = (int) ($input['channel_id'] ?? 0);
    $verified = !empty($input['verified']) ? 1 : 0;

    if ($channelId > 0) {
        $pdo->prepare('UPDATE channels SET playback_verified = ?, stream_status = IF(? = 1, "online", stream_status) WHERE id = ?')
            ->execute([$verified, $verified, $channelId]);
        echo json_encode(['status' => 'success', 'channel_id' => $channelId, 'playback_verified' => (bool) $verified]);
        exit;
    }
}

http_response_code(400);
echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
