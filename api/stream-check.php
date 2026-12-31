<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - SSRF-Safe Stream Availability Checker API
 * Distinguishes:
 *   1. url_reachable (HTTP 2xx/3xx reachable)
 *   2. manifest_accessible (response starts with #EXTM3U)
 *   3. playback_verified (only verified in actual video player, preserved from DB)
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

/**
 * Perform a safe, bounded HTTP check on a stream URL with SSRF protection on every hop.
 */
function perform_safe_stream_check(string $url, int $timeoutSeconds): array
{
    $maxRedirects = 3;
    $maxBytes = 65536; // 64 KB cap — never download full video streams
    $currentUrl = trim($url);
    $startTime = microtime(true);

    $result = [
        'status' => 'offline',
        'url_reachable' => 0,
        'manifest_accessible' => 0,
        'http_status' => null,
        'response_time_ms' => 0,
        'content_type' => null,
        'error_message' => null,
    ];

    if (!function_exists('curl_init')) {
        $result['status'] = 'unknown';
        $result['error_message'] = 'PHP cURL extension is not enabled on this server.';
        return $result;
    }

    for ($hop = 0; $hop <= $maxRedirects; $hop++) {
        $ssrf = validate_ssrf_safe_url($currentUrl);
        if (!$ssrf['safe']) {
            $result['status'] = 'offline';
            $result['response_time_ms'] = (int) round((microtime(true) - $startTime) * 1000);
            $result['error_message'] = $ssrf['error'];
            return $result;
        }

        $body = '';
        $redirectLocation = null;

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $currentUrl,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false, // Manual redirect check for SSRF safety
            CURLOPT_CONNECTTIMEOUT => min(5, $timeoutSeconds),
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'RajuIPTVManager/1.0 StreamChecker',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.apple.mpegurl, application/x-mpegURL, */*'],
            CURLOPT_HEADERFUNCTION => function ($ch, string $headerLine) use (&$redirectLocation): int {
                if (stripos($headerLine, 'Location:') === 0) {
                    $redirectLocation = trim(substr($headerLine, 9));
                }
                return strlen($headerLine);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body, $maxBytes): int {
                $remaining = $maxBytes - strlen($body);
                if ($remaining <= 0) {
                    return 0; // Stop reading once size cap reached
                }
                $body .= substr($chunk, 0, $remaining);
                if (strlen($body) >= $maxBytes) {
                    return 0;
                }
                return strlen($chunk);
            },
        ]);

        // Pin DNS resolution to the validated public IP to prevent DNS rebinding
        if (!empty($ssrf['host']) && !empty($ssrf['resolved_ip']) && !filter_var($ssrf['host'], FILTER_VALIDATE_IP)) {
            $pinIp = str_contains($ssrf['resolved_ip'], ':') ? '[' . $ssrf['resolved_ip'] . ']' : $ssrf['resolved_ip'];
            curl_setopt($ch, CURLOPT_RESOLVE, [$ssrf['host'] . ':' . $ssrf['port'] . ':' . $pinIp]);
        }

        curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) (curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '');
        curl_close($ch);

        // CURLE_WRITE_ERROR (23) is expected when we intentionally stop reading at 64 KB
        if ($curlErrno !== 0 && $curlErrno !== CURLE_WRITE_ERROR) {
            $result['status'] = 'offline';
            $result['http_status'] = $httpCode > 0 ? $httpCode : null;
            $result['response_time_ms'] = (int) round((microtime(true) - $startTime) * 1000);
            $result['error_message'] = 'Connection error: ' . $curlError;
            return $result;
        }

        // Handle safe redirects manually
        if (in_array($httpCode, [301, 302, 303, 307, 308], true) && $redirectLocation !== null) {
            if ($hop === $maxRedirects) {
                $result['status'] = 'offline';
                $result['http_status'] = $httpCode;
                $result['response_time_ms'] = (int) round((microtime(true) - $startTime) * 1000);
                $result['error_message'] = 'Too many redirects.';
                return $result;
            }
            if (!str_starts_with($redirectLocation, 'http://') && !str_starts_with($redirectLocation, 'https://')) {
                $base = parse_url($currentUrl);
                $scheme = $base['scheme'] ?? 'https';
                $host = $base['host'] ?? '';
                $port = isset($base['port']) ? ':' . $base['port'] : '';
                if (str_starts_with($redirectLocation, '/')) {
                    $redirectLocation = $scheme . '://' . $host . $port . $redirectLocation;
                } else {
                    $dir = rtrim(dirname((string) ($base['path'] ?? '/')), '/');
                    $redirectLocation = $scheme . '://' . $host . $port . $dir . '/' . $redirectLocation;
                }
            }
            $currentUrl = $redirectLocation;
            continue;
        }

        $result['http_status'] = $httpCode > 0 ? $httpCode : null;
        $result['content_type'] = $contentType !== '' ? substr($contentType, 0, 150) : null;
        $result['response_time_ms'] = (int) round((microtime(true) - $startTime) * 1000);

        if ($httpCode >= 200 && $httpCode < 300) {
            $result['url_reachable'] = 1;
            $trimmedBody = ltrim($body, "\xEF\xBB\xBF \t\r\n");
            $isM3uManifest = str_starts_with($trimmedBody, '#EXTM3U');
            $isMediaContentType = (bool) preg_match('/(mpegurl|video\/|audio\/|octet-stream|mp2t)/i', $contentType);

            if ($isM3uManifest) {
                $result['manifest_accessible'] = 1;
                $result['status'] = 'online';
            } elseif ($isMediaContentType) {
                $result['manifest_accessible'] = 0;
                $result['status'] = 'online';
            } else {
                // URL returned 200 OK but doesn't look like a manifest or media stream
                $result['manifest_accessible'] = 0;
                $result['status'] = 'unknown';
                $result['error_message'] = 'URL reachable (HTTP ' . $httpCode . '), but response is not a valid #EXTM3U manifest or media stream.';
            }
        } else {
            $result['status'] = 'offline';
            $result['error_message'] = 'HTTP status ' . $httpCode;
        }

        return $result;
    }

    return $result;
}

/**
 * Save check result to channels & stream_check_logs.
 */
function save_stream_check_result(PDO $pdo, array $channel, array $res, int $adminId): array
{
    $channelId = (int) $channel['id'];
    $playbackVerified = (int) $channel['playback_verified'];

    $pdo->prepare(
        'UPDATE channels
         SET stream_status = ?, url_reachable = ?, manifest_accessible = ?,
             last_http_status = ?, last_response_ms = ?, last_check_error = ?, last_checked_at = NOW()
         WHERE id = ?'
    )->execute([
        $res['status'],
        $res['url_reachable'],
        $res['manifest_accessible'],
        $res['http_status'],
        $res['response_time_ms'],
        $res['error_message'],
        $channelId,
    ]);

    $pdo->prepare(
        'INSERT INTO stream_check_logs
            (channel_id, status, url_reachable, manifest_accessible, playback_verified, http_status, response_time_ms, content_type, error_message, checked_by, checked_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    )->execute([
        $channelId,
        $res['status'],
        $res['url_reachable'],
        $res['manifest_accessible'],
        $playbackVerified,
        $res['http_status'],
        $res['response_time_ms'],
        $res['content_type'],
        $res['error_message'],
        $adminId,
    ]);

    $res['channel_id'] = $channelId;
    $res['channel_name'] = $channel['name'];
    $res['playback_verified'] = $playbackVerified;
    $res['checked_at'] = date('Y-m-d H:i:s');
    return $res;
}

$action = (string) ($input['action'] ?? 'check_one');
$timeout = max(2, min(15, (int) get_setting('stream_timeout', '8')));
$pdo = db();

if ($action === 'check_one') {
    $channelId = (int) ($input['channel_id'] ?? 0);
    if ($channelId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid channel ID.']);
        exit;
    }

    $stmt = $pdo->prepare('SELECT id, name, stream_url, playback_verified FROM channels WHERE id = ? LIMIT 1');
    $stmt->execute([$channelId]);
    $channel = $stmt->fetch();
    if (!$channel) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Channel not found.']);
        exit;
    }

    $check = perform_safe_stream_check((string) $channel['stream_url'], $timeout);
    $saved = save_stream_check_result($pdo, $channel, $check, (int) $admin['id']);

    echo json_encode(['status' => 'success', 'result' => $saved]);
    exit;
}

if ($action === 'check_all_active') {
    $channels = $pdo->query('SELECT id, name, stream_url, playback_verified FROM channels WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    $results = [];
    $batchStart = microtime(true);
    $truncated = false;
    foreach ($channels as $channel) {
        // Guard against shared hosting (e.g. InfinityFree) PHP execution timeout
        if ((microtime(true) - $batchStart) > 20.0) {
            $truncated = true;
            break;
        }
        $check = perform_safe_stream_check((string) $channel['stream_url'], $timeout);
        $results[] = save_stream_check_result($pdo, $channel, $check, (int) $admin['id']);
    }
    log_activity((int) $admin['id'], 'stream_check_all', 'channel', null, 'Checked ' . count($results) . ' active channel(s)');

    echo json_encode(['status' => 'success', 'count' => count($results), 'truncated' => $truncated, 'results' => $results]);
    exit;
}

http_response_code(400);
echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
