<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

// Handle single delete or bulk actions via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete_single') {
        $id = (int) ($_POST['channel_id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT name FROM channels WHERE id = ?');
            $stmt->execute([$id]);
            $ch = $stmt->fetch();
            if ($ch) {
                $pdo->prepare('DELETE FROM channels WHERE id = ?')->execute([$id]);
                log_activity((int) $admin['id'], 'channel_delete', 'channel', $id, 'Deleted channel: ' . $ch['name']);
                set_flash('success', 'Channel "' . $ch['name'] . '" deleted successfully.');
            }
        }
        redirect('admin/channels.php');
    }

    if (in_array($action, ['bulk_activate', 'bulk_deactivate', 'bulk_delete'], true)) {
        $rawIds = $_POST['channel_ids'] ?? [];
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($rawIds) ? $rawIds : []), fn($v) => $v > 0)));

        if (empty($ids)) {
            set_flash('warning', 'No channels were selected.');
            redirect('admin/channels.php');
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $count = count($ids);

        if ($action === 'bulk_activate') {
            $pdo->prepare("UPDATE channels SET is_active = 1 WHERE id IN ({$placeholders})")->execute($ids);
            log_activity((int) $admin['id'], 'channel_bulk_activate', 'channel', null, "Activated {$count} channel(s)");
            set_flash('success', "Activated {$count} channel(s).");
        } elseif ($action === 'bulk_deactivate') {
            $pdo->prepare("UPDATE channels SET is_active = 0 WHERE id IN ({$placeholders})")->execute($ids);
            log_activity((int) $admin['id'], 'channel_bulk_deactivate', 'channel', null, "Deactivated {$count} channel(s)");
            set_flash('success', "Deactivated {$count} channel(s).");
        } elseif ($action === 'bulk_delete') {
            $pdo->prepare("DELETE FROM channels WHERE id IN ({$placeholders})")->execute($ids);
            log_activity((int) $admin['id'], 'channel_bulk_delete', 'channel', null, "Deleted {$count} channel(s)");
            set_flash('success', "Deleted {$count} channel(s).");
        }
        redirect('admin/channels.php');
    }
}

// Filters & Sorting
$search = trim((string) ($_GET['q'] ?? ''));
$categoryFilter = (string) ($_GET['category'] ?? '');
$activeFilter = (string) ($_GET['active'] ?? '');
$streamFilter = (string) ($_GET['stream'] ?? '');
$sort = (string) ($_GET['sort'] ?? 'sort_asc');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = max(5, min(100, (int) get_setting('pagination_size', '20')));

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(c.name LIKE ? OR c.epg_id LIKE ? OR c.language LIKE ? OR c.country LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($categoryFilter === 'uncategorized') {
    $where[] = 'c.category_id IS NULL';
} elseif (ctype_digit($categoryFilter) && (int) $categoryFilter > 0) {
    $where[] = 'c.category_id = ?';
    $params[] = (int) $categoryFilter;
}
if ($activeFilter === '1' || $activeFilter === '0') {
    $where[] = 'c.is_active = ?';
    $params[] = (int) $activeFilter;
}
if (in_array($streamFilter, ['online', 'offline', 'unknown'], true)) {
    $where[] = 'c.stream_status = ?';
    $params[] = $streamFilter;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$orderMap = [
    'sort_asc' => 'c.sort_order ASC, c.name ASC',
    'name_asc' => 'c.name ASC',
    'name_desc' => 'c.name DESC',
    'newest' => 'c.created_at DESC, c.id DESC',
    'oldest' => 'c.created_at ASC, c.id ASC',
    'status' => 'c.stream_status ASC, c.name ASC',
];
$orderBy = $orderMap[$sort] ?? $orderMap['sort_asc'];

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM channels c {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT c.*, cat.name AS category_name
        FROM channels c
        LEFT JOIN categories cat ON cat.id = c.category_id
        {$whereSql}
        ORDER BY {$orderBy}
        LIMIT {$perPage} OFFSET {$offset}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$channels = $stmt->fetchAll();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();

$buildPageUrl = function (int $p): string {
    $q = $_GET;
    $q['page'] = $p;
    return url('admin/channels.php') . '?' . http_build_query($q);
};

$pageTitle = 'Channels';
$activeNav = 'channels';
include __DIR__ . '/../includes/header.php';
?>

<!-- Filter & Search Bar -->
<div class="panel-card card mb-4">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small text-secondary mb-1">Search</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Channel name, EPG, language...">
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label small text-secondary mb-1">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <option value="uncategorized" <?= $categoryFilter === 'uncategorized' ? 'selected' : '' ?>>Uncategorized</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= $categoryFilter === (string) $cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label small text-secondary mb-1">Active State</label>
                <select name="active" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="1" <?= $activeFilter === '1' ? 'selected' : '' ?>>Active Only</option>
                    <option value="0" <?= $activeFilter === '0' ? 'selected' : '' ?>>Inactive Only</option>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label small text-secondary mb-1">Stream Status</label>
                <select name="stream" class="form-select form-select-sm">
                    <option value="">Any</option>
                    <option value="online" <?= $streamFilter === 'online' ? 'selected' : '' ?>>Online</option>
                    <option value="offline" <?= $streamFilter === 'offline' ? 'selected' : '' ?>>Offline</option>
                    <option value="unknown" <?= $streamFilter === 'unknown' ? 'selected' : '' ?>>Unknown</option>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label small text-secondary mb-1">Sort By</label>
                <select name="sort" class="form-select form-select-sm">
                    <option value="sort_asc" <?= $sort === 'sort_asc' ? 'selected' : '' ?>>Sort Order</option>
                    <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Name (A-Z)</option>
                    <option value="name_desc" <?= $sort === 'name_desc' ? 'selected' : '' ?>>Name (Z-A)</option>
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
                    <option value="status" <?= $sort === 'status' ? 'selected' : '' ?>>Stream Status</option>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm w-100">Apply</button>
                <a href="<?= e(url('admin/channels.php')) ?>" class="btn btn-outline-secondary btn-sm" title="Reset filters"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Bulk Action Form + Table -->
<form method="post" id="bulkForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" id="bulkActionInput" value="">

    <div id="bulkActionBar" class="alert alert-secondary d-none d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 px-3 mb-3">
        <div class="small"><strong id="bulkSelectedCount">0</strong> channel(s) selected</div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-success" onclick="submitBulkAction('bulk_activate')">
                <i class="bi bi-check-lg me-1"></i>Activate
            </button>
            <button type="button" class="btn btn-sm btn-warning" onclick="submitBulkAction('bulk_deactivate')">
                <i class="bi bi-pause-fill me-1"></i>Deactivate
            </button>
            <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#bulkDeleteModal">
                <i class="bi bi-trash me-1"></i>Delete Selected
            </button>
        </div>
    </div>

    <div class="panel-card card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="small text-secondary">
                Showing <strong class="text-light"><?= count($channels) ?></strong> of <strong class="text-light"><?= $totalRows ?></strong> channel(s)
            </div>
            <div class="d-flex gap-2">
                <a href="<?= e(url('admin/add-channel.php')) ?>" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-lg me-1"></i>Add Channel
                </a>
            </div>
        </div>

        <div class="card-body p-0">
            <?php if (empty($channels)): ?>
                <div class="p-5 text-center text-secondary">
                    <i class="bi bi-tv fs-1 d-block mb-2 opacity-50"></i>
                    <p class="mb-2">No channels matched your criteria.</p>
                    <a href="<?= e(url('admin/add-channel.php')) ?>" class="btn btn-primary btn-sm">Add New Channel</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-iptv table-hover align-middle">
                        <thead>
                            <tr>
                                <th style="width: 36px;">
                                    <input class="form-check-input" type="checkbox" id="selectAllChannels" aria-label="Select all">
                                </th>
                                <th>Channel</th>
                                <th>Category</th>
                                <th class="d-none d-md-table-cell">Language / Country</th>
                                <th>Stream Health</th>
                                <th>Active</th>
                                <th class="d-none d-lg-table-cell">Order</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($channels as $ch): ?>
                                <tr>
                                    <td>
                                        <input class="form-check-input js-channel-checkbox" type="checkbox" name="channel_ids[]" value="<?= (int) $ch['id'] ?>" aria-label="Select <?= e($ch['name']) ?>">
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <img src="<?= e($ch['logo_url'] ?: url('assets/images/default-logo.svg')) ?>"
                                                 onerror="this.src='<?= e(url('assets/images/default-logo.svg')) ?>'"
                                                 alt="" class="channel-logo">
                                            <div class="min-w-0">
                                                <div class="fw-semibold text-light text-truncate" style="max-width: 210px;"><?= e($ch['name']) ?></div>
                                                <?php if (!empty($ch['epg_id'])): ?>
                                                    <div class="small text-secondary font-monospace"><?= e($ch['epg_id']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-soft-secondary"><?= e($ch['category_name'] ?: 'Uncategorized') ?></span>
                                    </td>
                                    <td class="d-none d-md-table-cell small text-secondary">
                                        <div><?= e($ch['language']) ?></div>
                                        <div><?= e($ch['country']) ?></div>
                                    </td>
                                    <td id="stream-status-<?= (int) $ch['id'] ?>">
                                        <?= stream_status_badge((string) $ch['stream_status']) ?>
                                        <?php if ($ch['last_response_ms'] !== null): ?>
                                            <div class="small text-secondary mt-1">
                                                <?= (int) $ch['last_response_ms'] ?>ms<?= $ch['last_http_status'] ? ' · HTTP ' . (int) $ch['last_http_status'] : '' ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input js-channel-toggle" type="checkbox" role="switch"
                                                   data-channel-id="<?= (int) $ch['id'] ?>"
                                                   <?= (int) $ch['is_active'] === 1 ? 'checked' : '' ?>
                                                   aria-label="Toggle active status">
                                        </div>
                                    </td>
                                    <td class="d-none d-lg-table-cell small text-secondary"><?= (int) $ch['sort_order'] ?></td>
                                    <td class="text-end text-nowrap">
                                        <div class="btn-group btn-group-sm">
                                            <a href="<?= e(url('admin/preview.php?id=' . (int) $ch['id'])) ?>" class="btn btn-outline-info" title="Live Preview">
                                                <i class="bi bi-play-fill"></i>
                                            </a>
                                            <button type="button" class="btn btn-outline-primary js-check-stream" data-channel-id="<?= (int) $ch['id'] ?>" title="Check Stream">
                                                <i class="bi bi-activity"></i>
                                            </button>
                                            <a href="<?= e(url('admin/edit-channel.php?id=' . (int) $ch['id'])) ?>" class="btn btn-outline-secondary" title="Edit Channel">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <button type="button" class="btn btn-outline-danger" title="Delete Channel"
                                                    onclick="confirmSingleDelete(<?= (int) $ch['id'] ?>, <?= e(json_encode($ch['name'])) ?>)">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="card-footer bg-transparent border-top border-secondary-subtle d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small text-secondary">Page <?= $page ?> of <?= $totalPages ?></div>
                <nav aria-label="Channel pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e($buildPageUrl(max(1, $page - 1))) ?>">Previous</a>
                        </li>
                        <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e($buildPageUrl($p)) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e($buildPageUrl(min($totalPages, $page + 1))) ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</form>

<!-- Single Delete Confirmation Modal -->
<div class="modal fade" id="singleDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content bg-dark border border-secondary-subtle">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_single">
            <input type="hidden" name="channel_id" id="deleteChannelId" value="">
            <div class="modal-header border-secondary-subtle">
                <h5 class="modal-title h6 text-danger"><i class="bi bi-exclamation-triangle me-2"></i>Delete Channel</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                Are you sure you want to permanently delete <strong id="deleteChannelName" class="text-light"></strong>?
                It will immediately be removed from your M3U and JSON playlists.
            </div>
            <div class="modal-footer border-secondary-subtle">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-danger">Yes, Delete Channel</button>
            </div>
        </form>
    </div>
</div>

<!-- Bulk Delete Confirmation Modal -->
<div class="modal fade" id="bulkDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark border border-secondary-subtle">
            <div class="modal-header border-secondary-subtle">
                <h5 class="modal-title h6 text-danger"><i class="bi bi-exclamation-triangle me-2"></i>Confirm Bulk Deletion</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                Are you sure you want to permanently delete all selected channels? This action cannot be undone.
            </div>
            <div class="modal-footer border-secondary-subtle">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-danger" onclick="submitBulkAction('bulk_delete')">Yes, Delete Selected</button>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
function confirmSingleDelete(id, name) {
    document.getElementById('deleteChannelId').value = id;
    document.getElementById('deleteChannelName').textContent = name;
    new bootstrap.Modal(document.getElementById('singleDeleteModal')).show();
}
function submitBulkAction(action) {
    document.getElementById('bulkActionInput').value = action;
    document.getElementById('bulkForm').submit();
}
</script>
HTML;
include __DIR__ . '/../includes/footer.php';
?>
