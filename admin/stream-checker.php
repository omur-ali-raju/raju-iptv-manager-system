<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

$channels = $pdo->query(
    'SELECT c.id, c.name, c.is_active, c.stream_status, c.url_reachable, c.manifest_accessible,
            c.playback_verified, c.last_http_status, c.last_response_ms, c.last_check_error,
            c.last_checked_at, cat.name AS category_name
     FROM channels c
     LEFT JOIN categories cat ON cat.id = c.category_id
     ORDER BY c.is_active DESC, c.sort_order ASC, c.name ASC'
)->fetchAll();

$history = $pdo->query(
    'SELECT l.*, c.name AS channel_name
     FROM stream_check_logs l
     INNER JOIN channels c ON c.id = l.channel_id
     ORDER BY l.checked_at DESC, l.id DESC
     LIMIT 25'
)->fetchAll();

$activeIds = array_values(array_map(
    fn($c) => (int) $c['id'],
    array_filter($channels, fn($c) => (int) $c['is_active'] === 1)
));

$pageTitle = 'Stream Checker';
$activeNav = 'stream-checker';
include __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-dark border border-secondary-subtle small d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <i class="bi bi-shield-lock text-info me-2"></i>
        <strong>SSRF-Protected Checker:</strong> Blocks localhost &amp; private/internal IPs, limits response size to 64 KB, and enforces a <?= (int) get_setting('stream_timeout', '8') ?>s timeout.
        Distinguishes <em>URL Reachable</em>, <em>HLS Manifest (#EXTM3U)</em>, and <em>Playback Verified</em>.
    </div>
    <button type="button" id="btnCheckAllActive" class="btn btn-primary btn-sm text-nowrap" <?= empty($activeIds) ? 'disabled' : '' ?>>
        <i class="bi bi-activity me-1"></i>Check All Active (<?= count($activeIds) ?>)
    </button>
</div>

<!-- Progress Bar (hidden until batch check starts) -->
<div id="batchProgressBox" class="panel-card card mb-4 d-none">
    <div class="card-body py-3">
        <div class="d-flex justify-content-between small mb-1">
            <span id="batchProgressLabel" class="fw-medium">Checking streams...</span>
            <span id="batchProgressCount" class="text-secondary">0 / 0</span>
        </div>
        <div class="progress" style="height: 8px;">
            <div id="batchProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" style="width: 0%;"></div>
        </div>
    </div>
</div>

<!-- Channel Health Table -->
<div class="panel-card card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-broadcast me-2 text-primary"></i>Channel Stream Health</h2>
        <span class="badge badge-soft-secondary"><?= count($channels) ?> channel(s)</span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($channels)): ?>
            <div class="p-4 text-center text-secondary small">No channels to check yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-iptv table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Channel</th>
                            <th>Status</th>
                            <th>Verification Layers</th>
                            <th>HTTP / Latency</th>
                            <th>Last Checked</th>
                            <th>Error Info</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($channels as $ch): ?>
                            <tr id="checker-row-<?= (int) $ch['id'] ?>">
                                <td>
                                    <div class="fw-semibold text-light"><?= e($ch['name']) ?></div>
                                    <div class="small text-secondary">
                                        <?= e($ch['category_name'] ?: 'Uncategorized') ?>
                                        <?= (int) $ch['is_active'] === 0 ? ' · <span class="text-warning">Inactive</span>' : '' ?>
                                    </div>
                                </td>
                                <td class="js-col-status"><?= stream_status_badge((string) $ch['stream_status']) ?></td>
                                <td class="js-col-layers small text-nowrap">
                                    <span class="badge <?= (int) $ch['url_reachable'] ? 'badge-soft-success' : 'badge-soft-secondary' ?>" title="URL Reachable">URL</span>
                                    <span class="badge <?= (int) $ch['manifest_accessible'] ? 'badge-soft-info' : 'badge-soft-secondary' ?>" title="HLS Manifest (#EXTM3U)">M3U8</span>
                                    <span class="badge <?= (int) $ch['playback_verified'] ? 'badge-soft-primary' : 'badge-soft-secondary' ?>" title="Playback Verified in Preview">Play</span>
                                </td>
                                <td class="js-col-latency small text-secondary text-nowrap">
                                    <?= $ch['last_http_status'] ? 'HTTP ' . (int) $ch['last_http_status'] : '—' ?>
                                    <?= $ch['last_response_ms'] !== null ? ' · ' . (int) $ch['last_response_ms'] . 'ms' : '' ?>
                                </td>
                                <td class="js-col-checked small text-secondary text-nowrap">
                                    <?= e(time_ago($ch['last_checked_at'])) ?>
                                </td>
                                <td class="js-col-error small text-danger" style="max-width: 260px;">
                                    <?= e($ch['last_check_error'] ?: '') ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary js-checker-single" data-channel-id="<?= (int) $ch['id'] ?>">
                                        <i class="bi bi-arrow-repeat"></i> Check
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Check History -->
<div class="panel-card card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-clock-history me-2 text-info"></i>Recent Stream Check History</h2>
        <span class="badge badge-soft-secondary">Last <?= count($history) ?> checks</span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($history)): ?>
            <div class="p-4 text-center text-secondary small">No stream checks recorded yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-iptv align-middle small">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Channel</th>
                            <th>Status</th>
                            <th>HTTP</th>
                            <th>Response</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $log): ?>
                            <tr>
                                <td class="text-secondary text-nowrap"><?= e(format_datetime($log['checked_at'])) ?></td>
                                <td class="fw-medium text-light"><?= e($log['channel_name']) ?></td>
                                <td><?= stream_status_badge((string) $log['status']) ?></td>
                                <td class="text-secondary"><?= $log['http_status'] ? (int) $log['http_status'] : '—' ?></td>
                                <td class="text-secondary"><?= $log['response_time_ms'] !== null ? (int) $log['response_time_ms'] . 'ms' : '—' ?></td>
                                <td class="text-secondary"><?= e($log['error_message'] ?: ($log['manifest_accessible'] ? 'Manifest #EXTM3U verified' : 'OK')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
$activeIdsJson = json_encode($activeIds);
$extraScripts = <<<HTML
<script>
(function () {
    const activeIds = {$activeIdsJson};

    function updateRow(id, r) {
        const row = document.getElementById('checker-row-' + id);
        if (!row) return;
        const cls = r.status === 'online' ? 'badge-soft-success' : (r.status === 'offline' ? 'badge-soft-danger' : 'badge-soft-secondary');
        const dot = r.status === 'online' ? 'bg-success' : (r.status === 'offline' ? 'bg-danger' : 'bg-secondary');
        const label = r.status.charAt(0).toUpperCase() + r.status.slice(1);
        row.querySelector('.js-col-status').innerHTML = '<span class="badge ' + cls + '"><span class="status-dot ' + dot + '"></span>' + label + '</span>';
        row.querySelector('.js-col-layers').innerHTML =
            '<span class="badge ' + (r.url_reachable ? 'badge-soft-success' : 'badge-soft-secondary') + '">URL</span> ' +
            '<span class="badge ' + (r.manifest_accessible ? 'badge-soft-info' : 'badge-soft-secondary') + '">M3U8</span> ' +
            '<span class="badge ' + (r.playback_verified ? 'badge-soft-primary' : 'badge-soft-secondary') + '">Play</span>';
        row.querySelector('.js-col-latency').textContent = (r.http_status ? 'HTTP ' + r.http_status : '—') + (r.response_time_ms !== null ? ' · ' + r.response_time_ms + 'ms' : '');
        row.querySelector('.js-col-checked').textContent = 'Just now';
        row.querySelector('.js-col-error').textContent = r.error_message || '';
    }

    async function checkChannel(id) {
        const res = await window.RajuIPTV.postJSON('/api/stream-check.php', { action: 'check_one', channel_id: id });
        if (res.status === 'success' && res.result) {
            updateRow(id, res.result);
            return res.result;
        }
        throw new Error(res.message || 'Check failed');
    }

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.js-checker-single');
        if (!btn) return;
        const id = parseInt(btn.getAttribute('data-channel-id'), 10);
        const orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        try {
            const r = await checkChannel(id);
            window.RajuIPTV.showToast(r.channel_name + ': ' + r.status.toUpperCase(), r.status === 'online' ? 'success' : 'warning');
        } catch (err) {
            window.RajuIPTV.showToast(err.message, 'danger');
        } finally {
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    });

    const btnAll = document.getElementById('btnCheckAllActive');
    if (btnAll) {
        btnAll.addEventListener('click', async () => {
            if (!activeIds.length) return;
            btnAll.disabled = true;
            const box = document.getElementById('batchProgressBox');
            const bar = document.getElementById('batchProgressBar');
            const countEl = document.getElementById('batchProgressCount');
            const labelEl = document.getElementById('batchProgressLabel');
            box.classList.remove('d-none');

            let done = 0;
            for (const id of activeIds) {
                labelEl.textContent = 'Checking channel #' + id + '...';
                try { await checkChannel(id); } catch {}
                done++;
                const pct = Math.round((done / activeIds.length) * 100);
                bar.style.width = pct + '%';
                countEl.textContent = done + ' / ' + activeIds.length;
            }
            labelEl.textContent = 'Batch check completed!';
            btnAll.disabled = false;
            window.RajuIPTV.showToast('Checked ' + done + ' active channel(s).', 'success');
        });
    }
})();
</script>
HTML;
include __DIR__ . '/../includes/footer.php';
?>
