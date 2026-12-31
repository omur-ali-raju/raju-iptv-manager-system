<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

// Handle token management POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'toggle_token') {
        $enabled = !empty($_POST['playlist_token_enabled']) ? '1' : '0';
        if ($enabled === '1' && get_setting('playlist_token', '') === '') {
            set_setting('playlist_token', bin2hex(random_bytes(16)));
        }
        set_setting('playlist_token_enabled', $enabled);
        log_activity((int) $admin['id'], 'playlist_token_toggle', 'settings', null, 'Playlist token protection ' . ($enabled === '1' ? 'enabled' : 'disabled'));
        set_flash('success', 'Playlist token protection ' . ($enabled === '1' ? 'enabled.' : 'disabled.'));
        redirect('admin/playlists.php');
    }

    if ($action === 'regenerate_token') {
        $newToken = bin2hex(random_bytes(16));
        set_setting('playlist_token', $newToken);
        log_activity((int) $admin['id'], 'playlist_token_regenerate', 'settings', null, 'Regenerated playlist access token');
        set_flash('success', 'A new playlist access token has been generated. Update your IPTV player URLs.');
        redirect('admin/playlists.php');
    }
}

$tokenEnabled = get_setting('playlist_token_enabled', '0') === '1';
$token = get_setting('playlist_token', '');
if ($token === '') {
    $token = bin2hex(random_bytes(16));
    set_setting('playlist_token', $token);
}

$activeCount = (int) $pdo->query('SELECT COUNT(*) FROM channels WHERE is_active = 1')->fetchColumn();
$lastUpdated = $pdo->query('SELECT MAX(updated_at) FROM channels')->fetchColumn() ?: null;
$categories = $pdo->query('SELECT id, name, slug FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();

$tokenQuery = $tokenEnabled ? ('?token=' . urlencode($token)) : '';
$m3uUrl = full_url('api/playlist.php') . $tokenQuery;
$jsonUrl = full_url('api/channels.json.php') . $tokenQuery;

$m3uDownloadUrl = url('api/playlist.php') . ($tokenEnabled ? ('?token=' . urlencode($token) . '&download=1') : '?download=1');
$jsonDownloadUrl = url('api/channels.json.php') . ($tokenEnabled ? ('?token=' . urlencode($token) . '&download=1') : '?download=1');

$pageTitle = 'Playlists & API';
$activeNav = 'playlists';
include __DIR__ . '/../includes/header.php';
?>

<!-- Summary Row -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon bg-success bg-opacity-10 text-success"><i class="bi bi-broadcast"></i></div>
            <div>
                <div class="stat-value"><?= $activeCount ?></div>
                <div class="stat-label">Active Channels in Playlist</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon bg-info bg-opacity-10 text-info"><i class="bi bi-clock-history"></i></div>
            <div>
                <div class="fw-semibold text-light"><?= e(format_datetime($lastUpdated ? (string) $lastUpdated : null, 'No updates yet')) ?></div>
                <div class="stat-label">Last Channel Update (Live Sync)</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon <?= $tokenEnabled ? 'bg-primary bg-opacity-10 text-primary' : 'bg-warning bg-opacity-10 text-warning' ?>">
                <i class="bi <?= $tokenEnabled ? 'bi-shield-lock' : 'bi-shield-exclamation' ?>"></i>
            </div>
            <div>
                <div class="fw-semibold text-light"><?= $tokenEnabled ? 'Token Protected' : 'Public (No Token)' ?></div>
                <div class="stat-label">Playlist Access Mode</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- M3U & JSON Endpoints -->
    <div class="col-12 col-xl-8">
        <!-- M3U Card -->
        <div class="panel-card card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-file-earmark-play me-2 text-primary"></i>M3U Playlist Endpoint</h2>
                <span class="badge badge-soft-primary">Dynamic Live M3U</span>
            </div>
            <div class="card-body">
                <p class="small text-secondary mb-2">
                    Automatically generated from your MySQL database. Any channel edit, activation, or deletion reflects immediately.
                </p>
                <div class="input-group mb-3">
                    <input type="text" id="m3uUrlInput" class="form-control font-monospace small" value="<?= e($m3uUrl) ?>" readonly>
                    <button type="button" class="btn btn-outline-primary" data-copy-target="#m3uUrlInput">
                        <i class="bi bi-clipboard me-1"></i>Copy URL
                    </button>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e($m3uDownloadUrl) ?>" class="btn btn-sm btn-primary">
                        <i class="bi bi-download me-1"></i>Download M3U
                    </a>
                    <a href="<?= e($m3uUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Open Raw M3U
                    </a>
                </div>

                <?php if (!empty($categories)): ?>
                    <hr class="border-secondary-subtle my-3">
                    <div class="small text-secondary mb-2">Filter M3U by Category (append <code>category=slug</code>):</div>
                    <div class="d-flex flex-wrap gap-1">
                        <?php foreach ($categories as $cat): ?>
                            <?php $sep = $tokenEnabled ? '&' : '?'; ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 small"
                                    data-copy-text="<?= e($m3uUrl . $sep . 'category=' . urlencode((string) $cat['slug'])) ?>"
                                    title="Copy M3U URL for <?= e($cat['name']) ?>">
                                <i class="bi bi-clipboard me-1"></i><?= e($cat['name']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- JSON API Card -->
        <div class="panel-card card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-braces me-2 text-info"></i>JSON Channels API Endpoint</h2>
                <span class="badge badge-soft-info">UTF-8 JSON</span>
            </div>
            <div class="card-body">
                <p class="small text-secondary mb-2">
                    Clean JSON feed for web players, smart TVs, or personal scripts. Supports optional <code>?category=&lt;slug&gt;</code> filtering.
                </p>
                <div class="input-group mb-3">
                    <input type="text" id="jsonUrlInput" class="form-control font-monospace small" value="<?= e($jsonUrl) ?>" readonly>
                    <button type="button" class="btn btn-outline-info" data-copy-target="#jsonUrlInput">
                        <i class="bi bi-clipboard me-1"></i>Copy URL
                    </button>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e($jsonDownloadUrl) ?>" class="btn btn-sm btn-info text-dark fw-medium">
                        <i class="bi bi-download me-1"></i>Download JSON
                    </a>
                    <a href="<?= e($jsonUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Open JSON Feed
                    </a>
                </div>

                <?php if (!empty($categories)): ?>
                    <hr class="border-secondary-subtle my-3">
                    <div class="small text-secondary mb-2">Filter by Category (append <code>category=slug</code>):</div>
                    <div class="d-flex flex-wrap gap-1">
                        <?php foreach ($categories as $cat): ?>
                            <?php $sep = $tokenEnabled ? '&' : '?'; ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 small"
                                    data-copy-text="<?= e($jsonUrl . $sep . 'category=' . urlencode((string) $cat['slug'])) ?>"
                                    title="Copy JSON URL for <?= e($cat['name']) ?>">
                                <i class="bi bi-clipboard me-1"></i><?= e($cat['name']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- VLC & IPTV Player Instructions -->
        <div class="panel-card card">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-book me-2 text-warning"></i>Player Setup Instructions (VLC &amp; IPTV Apps)</h2>
            </div>
            <div class="card-body small text-secondary">
                <h3 class="h6 text-light">VLC Media Player (Desktop &amp; Mobile)</h3>
                <ol class="ps-3 mb-3">
                    <li>Open <strong>VLC Media Player</strong>.</li>
                    <li>Go to <strong>Media &rarr; Open Network Stream</strong> (shortcut <code>Ctrl + N</code>).</li>
                    <li>Paste your <strong>M3U Playlist URL</strong> from above and click <strong>Play</strong>.</li>
                    <li>Press <code>Ctrl + L</code> (View &rarr; Playlist) to browse channels grouped by category.</li>
                </ol>

                <h3 class="h6 text-light">IPTV Players (TiviMate, Kodi IPTV Simple, OTT Navigator, Televizo)</h3>
                <ol class="ps-3 mb-0">
                    <li>Choose <strong>Add Playlist &rarr; M3U Playlist / Remote URL</strong>.</li>
                    <li>Paste the <strong>M3U Playlist URL</strong> (do not upload a static file if you want automatic updates).</li>
                    <li>Enable automatic playlist refresh in your player settings to pick up changes from this dashboard.</li>
                </ol>
            </div>
        </div>
    </div>

    <!-- Token Security Column -->
    <div class="col-12 col-xl-4">
        <div class="panel-card card">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-key me-2 text-primary"></i>Playlist Access Token</h2>
            </div>
            <div class="card-body small">
                <p class="text-secondary">
                    Enable token protection to require a secret <code>?token=...</code> parameter on both <code>/api/playlist.php</code> and <code>/api/channels.json.php</code>.
                </p>

                <form method="post" class="mb-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_token">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="playlist_token_enabled" name="playlist_token_enabled" value="1" <?= $tokenEnabled ? 'checked' : '' ?>>
                        <label class="form-check-label text-light fw-medium" for="playlist_token_enabled">Require Access Token</label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100">Save Access Mode</button>
                </form>

                <hr class="border-secondary-subtle my-3">

                <label class="form-label text-secondary">Current Secret Token</label>
                <div class="input-group input-group-sm mb-3">
                    <input type="text" id="playlistTokenInput" class="form-control font-monospace" value="<?= e($token) ?>" readonly>
                    <button type="button" class="btn btn-outline-secondary" data-copy-target="#playlistTokenInput" title="Copy token">
                        <i class="bi bi-clipboard"></i>
                    </button>
                </div>

                <form method="post" onsubmit="return confirm('Regenerating the token will invalidate existing playlist URLs. Continue?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="regenerate_token">
                    <button type="submit" class="btn btn-outline-warning btn-sm w-100">
                        <i class="bi bi-arrow-repeat me-1"></i>Regenerate Token
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
