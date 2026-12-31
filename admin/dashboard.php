<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

// Fetch live statistics from database
$stats = [
    'total_channels' => (int) $pdo->query('SELECT COUNT(*) FROM channels')->fetchColumn(),
    'active_channels' => (int) $pdo->query('SELECT COUNT(*) FROM channels WHERE is_active = 1')->fetchColumn(),
    'inactive_channels' => (int) $pdo->query('SELECT COUNT(*) FROM channels WHERE is_active = 0')->fetchColumn(),
    'online_streams' => (int) $pdo->query("SELECT COUNT(*) FROM channels WHERE stream_status = 'online'")->fetchColumn(),
    'offline_streams' => (int) $pdo->query("SELECT COUNT(*) FROM channels WHERE stream_status = 'offline'")->fetchColumn(),
    'total_categories' => (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
];

// Recently added channels
$recentChannels = $pdo->query(
    'SELECT c.id, c.name, c.logo_url, c.is_active, c.stream_status, c.created_at, cat.name AS category_name
     FROM channels c
     LEFT JOIN categories cat ON cat.id = c.category_id
     ORDER BY c.created_at DESC, c.id DESC
     LIMIT 8'
)->fetchAll();

// Recent administrative activities
$recentActivities = $pdo->query(
    'SELECT a.action, a.entity_type, a.details, a.ip_address, a.created_at, adm.name AS admin_name
     FROM activity_logs a
     LEFT JOIN admins adm ON adm.id = a.admin_id
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT 10'
)->fetchAll();

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>

<!-- KPI Stats Grid -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon bg-primary bg-opacity-10 text-primary">
                <i class="bi bi-tv"></i>
            </div>
            <div class="min-w-0">
                <div class="stat-value"><?= $stats['total_channels'] ?></div>
                <div class="stat-label text-truncate">Total Channels</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon bg-success bg-opacity-10 text-success">
                <i class="bi bi-check-circle"></i>
            </div>
            <div class="min-w-0">
                <div class="stat-value"><?= $stats['active_channels'] ?></div>
                <div class="stat-label text-truncate">Active Channels</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon bg-secondary bg-opacity-10 text-secondary">
                <i class="bi bi-pause-circle"></i>
            </div>
            <div class="min-w-0">
                <div class="stat-value"><?= $stats['inactive_channels'] ?></div>
                <div class="stat-label text-truncate">Inactive</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon bg-info bg-opacity-10 text-info">
                <i class="bi bi-broadcast"></i>
            </div>
            <div class="min-w-0">
                <div class="stat-value"><?= $stats['online_streams'] ?></div>
                <div class="stat-label text-truncate">Online Streams</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon bg-danger bg-opacity-10 text-danger">
                <i class="bi bi-wifi-off"></i>
            </div>
            <div class="min-w-0">
                <div class="stat-value"><?= $stats['offline_streams'] ?></div>
                <div class="stat-label text-truncate">Offline Streams</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card d-flex align-items-center gap-3">
            <div class="stat-icon bg-warning bg-opacity-10 text-warning">
                <i class="bi bi-folder2-open"></i>
            </div>
            <div class="min-w-0">
                <div class="stat-value"><?= $stats['total_categories'] ?></div>
                <div class="stat-label text-truncate">Categories</div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="<?= e(url('admin/add-channel.php')) ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Add Channel
    </a>
    <a href="<?= e(url('admin/categories.php')) ?>" class="btn btn-outline-light btn-sm">
        <i class="bi bi-folder-plus me-1"></i>Manage Categories
    </a>
    <a href="<?= e(url('admin/stream-checker.php')) ?>" class="btn btn-outline-info btn-sm">
        <i class="bi bi-activity me-1"></i>Run Stream Checker
    </a>
    <a href="<?= e(url('admin/playlists.php')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-file-earmark-code me-1"></i>M3U &amp; JSON Playlists
    </a>
</div>

<div class="row g-4">
    <!-- Recently Added Channels -->
    <div class="col-12 col-xl-7">
        <div class="panel-card card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-clock-history me-2 text-primary"></i>Recently Added Channels</h2>
                <a href="<?= e(url('admin/channels.php')) ?>" class="btn btn-sm btn-outline-secondary">View All</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentChannels)): ?>
                    <div class="p-4 text-center text-secondary small">
                        <i class="bi bi-tv fs-2 d-block mb-2 opacity-50"></i>
                        No channels added yet. <a href="<?= e(url('admin/add-channel.php')) ?>">Add your first channel</a>.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-iptv table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Channel</th>
                                    <th>Category</th>
                                    <th>Stream</th>
                                    <th>State</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentChannels as $ch): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <img src="<?= e($ch['logo_url'] ?: url('assets/images/default-logo.svg')) ?>"
                                                     onerror="this.src='<?= e(url('assets/images/default-logo.svg')) ?>'"
                                                     alt="" class="channel-logo">
                                                <div class="min-w-0">
                                                    <div class="fw-medium text-light text-truncate" style="max-width: 180px;"><?= e($ch['name']) ?></div>
                                                    <div class="small text-secondary"><?= e(time_ago($ch['created_at'])) ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td><span class="badge badge-soft-secondary"><?= e($ch['category_name'] ?: 'Uncategorized') ?></span></td>
                                        <td><?= stream_status_badge((string) $ch['stream_status']) ?></td>
                                        <td>
                                            <?php if ((int) $ch['is_active'] === 1): ?>
                                                <span class="badge badge-soft-success">Active</span>
                                            <?php else: ?>
                                                <span class="badge badge-soft-secondary">Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= e(url('admin/preview.php?id=' . (int) $ch['id'])) ?>" class="btn btn-sm btn-outline-info" title="Preview">
                                                <i class="bi bi-play-fill"></i>
                                            </a>
                                            <a href="<?= e(url('admin/edit-channel.php?id=' . (int) $ch['id'])) ?>" class="btn btn-sm btn-outline-secondary" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Administrative Activities -->
    <div class="col-12 col-xl-5">
        <div class="panel-card card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-journal-text me-2 text-info"></i>Recent Administrative Activities</h2>
                <span class="badge badge-soft-secondary"><?= count($recentActivities) ?> latest</span>
            </div>
            <div class="card-body">
                <?php if (empty($recentActivities)): ?>
                    <div class="text-center text-secondary small py-4">No administrative activity logged yet.</div>
                <?php else: ?>
                    <?php foreach ($recentActivities as $act): ?>
                        <div class="activity-item">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="small">
                                    <span class="fw-semibold text-light"><?= e($act['admin_name'] ?: 'System') ?></span>
                                    <span class="badge badge-soft-primary ms-1"><?= e(str_replace('_', ' ', (string) $act['action'])) ?></span>
                                    <?php if (!empty($act['details'])): ?>
                                        <div class="text-secondary mt-1"><?= e($act['details']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <span class="small text-secondary text-nowrap"><?= e(time_ago($act['created_at'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
