<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

$channelId = (int) ($_GET['id'] ?? 0);

$allChannels = $pdo->query(
    'SELECT c.id, c.name, c.is_active, c.stream_status, cat.name AS category_name
     FROM channels c
     LEFT JOIN categories cat ON cat.id = c.category_id
     ORDER BY c.sort_order ASC, c.name ASC'
)->fetchAll();

if ($channelId <= 0 && !empty($allChannels)) {
    $channelId = (int) $allChannels[0]['id'];
}

$channel = null;
if ($channelId > 0) {
    $stmt = $pdo->prepare(
        'SELECT c.*, cat.name AS category_name
         FROM channels c
         LEFT JOIN categories cat ON cat.id = c.category_id
         WHERE c.id = ? LIMIT 1'
    );
    $stmt->execute([$channelId]);
    $channel = $stmt->fetch() ?: null;
}

$pageTitle = $channel ? ('Preview: ' . $channel['name']) : 'Live Channel Preview';
$activeNav = 'preview';
include __DIR__ . '/../includes/header.php';
?>

<?php if (!$channel): ?>
    <div class="panel-card card">
        <div class="card-body p-5 text-center text-secondary">
            <i class="bi bi-play-btn fs-1 d-block mb-2 opacity-50"></i>
            <p class="mb-3">No channels available to preview yet.</p>
            <a href="<?= e(url('admin/add-channel.php')) ?>" class="btn btn-primary btn-sm">Add Your First Channel</a>
        </div>
    </div>
<?php else: ?>
    <!-- Channel Switcher Bar -->
    <div class="panel-card card mb-4">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <form method="get" class="d-flex align-items-center gap-2 flex-grow-1" style="max-width: 440px;">
                <label for="channelSelect" class="small text-secondary text-nowrap mb-0">Switch Channel:</label>
                <select id="channelSelect" name="id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($allChannels as $item): ?>
                        <option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === (int) $channel['id'] ? 'selected' : '' ?>>
                            <?= e($item['name']) ?><?= $item['category_name'] ? ' (' . e($item['category_name']) . ')' : '' ?><?= (int) $item['is_active'] === 0 ? ' [Inactive]' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary js-check-stream" data-channel-id="<?= (int) $channel['id'] ?>">
                    <i class="bi bi-activity me-1"></i>Check Stream
                </button>
                <a href="<?= e(url('admin/edit-channel.php?id=' . (int) $channel['id'])) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-pencil me-1"></i>Edit
                </a>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Video Player Column -->
        <div class="col-12 col-xl-8">
            <div class="panel-card card">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <img src="<?= e($channel['logo_url'] ?: url('assets/images/default-logo.svg')) ?>"
                             onerror="this.src='<?= e(url('assets/images/default-logo.svg')) ?>'"
                             alt="" class="channel-logo" style="width:32px;height:32px;">
                        <h2 class="h6 mb-0 fw-semibold text-truncate"><?= e($channel['name']) ?></h2>
                    </div>
                    <span id="playerLiveBadge" class="badge badge-soft-secondary">Initializing...</span>
                </div>
                <div class="card-body">
                    <div id="playerWrapper" class="player-wrapper mb-3">
                        <video id="iptvVideo"
                               controls
                               playsinline
                               data-channel-id="<?= (int) $channel['id'] ?>"
                               data-stream-url="<?= e($channel['stream_url']) ?>"></video>

                        <!-- Loading Overlay -->
                        <div id="playerLoading" class="player-overlay">
                            <div class="spinner-border text-primary mb-2" role="status"></div>
                            <div class="small text-light fw-medium">Loading stream...</div>
                            <div class="small text-secondary mt-1">Initializing HLS player and fetching manifest</div>
                        </div>

                        <!-- Error Overlay -->
                        <div id="playerError" class="player-overlay d-none">
                            <i class="bi bi-exclamation-octagon text-danger fs-1 mb-2"></i>
                            <div id="playerErrorTitle" class="fw-semibold text-light mb-1">Playback Error</div>
                            <p id="playerErrorDetail" class="small text-secondary mb-3" style="max-width: 480px;"></p>
                            <button type="button" id="btnRetry" class="btn btn-primary btn-sm">
                                <i class="bi bi-arrow-clockwise me-1"></i>Retry Stream
                            </button>
                        </div>
                    </div>

                    <!-- Custom Control Bar -->
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 rounded-3 bg-dark-subtle border border-secondary-subtle">
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" id="btnPlayPause" class="btn btn-sm btn-primary" title="Play / Pause">
                                <i class="bi bi-play-fill"></i>
                            </button>
                            <button type="button" id="btnMute" class="btn btn-sm btn-outline-secondary" title="Mute / Unmute">
                                <i class="bi bi-volume-up-fill"></i>
                            </button>
                            <input type="range" id="volumeRange" class="form-range" min="0" max="1" step="0.05" value="1" style="width: 90px;" aria-label="Volume">
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" id="btnRetryBar" class="btn btn-sm btn-outline-info">
                                <i class="bi bi-arrow-clockwise me-1"></i>Reload
                            </button>
                            <button type="button" id="btnFullscreen" class="btn btn-sm btn-outline-secondary" title="Fullscreen">
                                <i class="bi bi-arrows-fullscreen"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mt-3 small text-secondary">
                        <i class="bi bi-info-circle me-1"></i>
                        Browser preview supports standard HLS (<code>.m3u8</code>) streams with CORS enabled and browser-compatible codecs (H.264/AAC). Streams requiring custom headers, token auth, or unsupported codecs may play in VLC even if blocked in a browser.
                    </div>
                </div>
            </div>
        </div>

        <!-- Channel Information Panel -->
        <div class="col-12 col-xl-4">
            <div class="panel-card card mb-4">
                <div class="card-header">
                    <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-info-circle me-2 text-info"></i>Channel Metadata</h2>
                </div>
                <div class="card-body small">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <img src="<?= e($channel['logo_url'] ?: url('assets/images/default-logo.svg')) ?>"
                             onerror="this.src='<?= e(url('assets/images/default-logo.svg')) ?>'"
                             alt="" class="channel-logo-lg">
                        <div>
                            <div class="fw-semibold text-light fs-6"><?= e($channel['name']) ?></div>
                            <div class="mt-1 d-flex flex-wrap gap-1">
                                <span class="badge badge-soft-secondary"><?= e($channel['category_name'] ?: 'Uncategorized') ?></span>
                                <?php if ((int) $channel['is_active'] === 1): ?>
                                    <span class="badge badge-soft-success">Active</span>
                                <?php else: ?>
                                    <span class="badge badge-soft-secondary">Inactive</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <dl class="row mb-0 g-2">
                        <dt class="col-5 text-secondary">Language</dt>
                        <dd class="col-7 mb-0"><?= e($channel['language']) ?></dd>

                        <dt class="col-5 text-secondary">Country</dt>
                        <dd class="col-7 mb-0"><?= e($channel['country']) ?></dd>

                        <dt class="col-5 text-secondary">EPG / TVG ID</dt>
                        <dd class="col-7 mb-0 font-monospace"><?= e($channel['epg_id'] ?: '—') ?></dd>

                        <dt class="col-5 text-secondary">Sort Order</dt>
                        <dd class="col-7 mb-0"><?= (int) $channel['sort_order'] ?></dd>

                        <dt class="col-5 text-secondary">Last Checked</dt>
                        <dd class="col-7 mb-0"><?= e(format_datetime($channel['last_checked_at'])) ?></dd>
                    </dl>

                    <?php if (!empty($channel['description'])): ?>
                        <hr class="border-secondary-subtle my-3">
                        <div class="text-secondary"><?= nl2br(e($channel['description'])) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Verification Breakdown -->
            <div class="panel-card card mb-4">
                <div class="card-header">
                    <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-shield-check me-2 text-success"></i>Stream Verification Status</h2>
                </div>
                <div class="card-body small d-flex flex-column gap-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-secondary">1. URL Reachable (HTTP)</span>
                        <?= (int) $channel['url_reachable'] === 1 ? '<span class="badge badge-soft-success">Yes</span>' : '<span class="badge badge-soft-secondary">Not verified</span>' ?>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-secondary">2. HLS Manifest (#EXTM3U)</span>
                        <?= (int) $channel['manifest_accessible'] === 1 ? '<span class="badge badge-soft-success">Accessible</span>' : '<span class="badge badge-soft-secondary">Not verified</span>' ?>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-secondary">3. Video Playback</span>
                        <span id="playbackVerifiedBadge" class="badge <?= (int) $channel['playback_verified'] === 1 ? 'badge-soft-success' : 'badge-soft-secondary' ?>">
                            <?= (int) $channel['playback_verified'] === 1 ? '<i class="bi bi-check-circle-fill me-1"></i>Playback Verified' : 'Pending play' ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Authenticated Admin Stream URL -->
            <div class="panel-card card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-link-45deg me-1 text-primary"></i>Stream URL (Admin Only)</h2>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-copy-target="#adminStreamUrl">
                        <i class="bi bi-clipboard"></i>
                    </button>
                </div>
                <div class="card-body">
                    <div id="adminStreamUrl" class="code-box"><?= e($channel['stream_url']) ?></div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
$playerJs = url('assets/js/player.js');
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/hls.js@1.5.17/dist/hls.min.js"></script>'
    . '<script src="' . e($playerJs) . '"></script>';
include __DIR__ . '/../includes/footer.php';
?>
