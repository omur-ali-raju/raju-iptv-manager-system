<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_category') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $iconUrl = trim((string) ($_POST['icon_url'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);

        if ($name === '' || mb_strlen($name) > 100) {
            set_flash('danger', 'Category name is required (max 100 characters).');
        } elseif ($iconUrl !== '' && !is_valid_http_url($iconUrl)) {
            set_flash('danger', 'Category icon URL must be a valid HTTP/HTTPS URL.');
        } else {
            try {
                $slug = slugify($name);
                $stmt = $pdo->prepare('INSERT INTO categories (name, slug, icon_url, sort_order, created_at) VALUES (?, ?, ?, ?, NOW())');
                $stmt->execute([$name, $slug, $iconUrl !== '' ? $iconUrl : null, $sortOrder]);
                $newId = (int) $pdo->lastInsertId();
                log_activity((int) $admin['id'], 'category_create', 'category', $newId, 'Created category: ' . $name);
                set_flash('success', 'Category "' . $name . '" created.');
            } catch (PDOException $e) {
                set_flash('danger', 'A category with that name already exists.');
            }
        }
        redirect('admin/categories.php');
    }

    if ($action === 'edit_category') {
        $id = (int) ($_POST['category_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $iconUrl = trim((string) ($_POST['icon_url'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);

        if ($id <= 0 || $name === '' || mb_strlen($name) > 100) {
            set_flash('danger', 'Valid category name is required.');
        } elseif ($iconUrl !== '' && !is_valid_http_url($iconUrl)) {
            set_flash('danger', 'Category icon URL must be a valid HTTP/HTTPS URL.');
        } else {
            try {
                $slug = slugify($name);
                $stmt = $pdo->prepare('UPDATE categories SET name = ?, slug = ?, icon_url = ?, sort_order = ? WHERE id = ?');
                $stmt->execute([$name, $slug, $iconUrl !== '' ? $iconUrl : null, $sortOrder, $id]);
                log_activity((int) $admin['id'], 'category_update', 'category', $id, 'Updated category: ' . $name);
                set_flash('success', 'Category updated successfully.');
            } catch (PDOException $e) {
                set_flash('danger', 'Could not update category (duplicate name).');
            }
        }
        redirect('admin/categories.php');
    }

    if ($action === 'delete_category') {
        $id = (int) ($_POST['category_id'] ?? 0);
        $mode = (string) ($_POST['delete_mode'] ?? '');
        $reassignTo = (int) ($_POST['reassign_to'] ?? 0);

        $stmt = $pdo->prepare('SELECT id, name FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        $cat = $stmt->fetch();

        if (!$cat) {
            set_flash('danger', 'Category not found.');
            redirect('admin/categories.php');
        }

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM channels WHERE category_id = ?');
        $cntStmt->execute([$id]);
        $channelCount = (int) $cntStmt->fetchColumn();

        if ($channelCount > 0 && !in_array($mode, ['reassign', 'uncategorize', 'delete_channels'], true)) {
            set_flash('danger', 'Category contains channels. Please choose a safe reassignment or removal method.');
            redirect('admin/categories.php');
        }

        try {
            $pdo->beginTransaction();

            if ($channelCount > 0) {
                if ($mode === 'reassign') {
                    if ($reassignTo <= 0 || $reassignTo === $id) {
                        throw new RuntimeException('Please choose a valid target category for reassignment.');
                    }
                    $chk = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
                    $chk->execute([$reassignTo]);
                    if (!$chk->fetch()) {
                        throw new RuntimeException('Target category does not exist.');
                    }
                    $pdo->prepare('UPDATE channels SET category_id = ? WHERE category_id = ?')->execute([$reassignTo, $id]);
                } elseif ($mode === 'uncategorize') {
                    $pdo->prepare('UPDATE channels SET category_id = NULL WHERE category_id = ?')->execute([$id]);
                } elseif ($mode === 'delete_channels') {
                    $pdo->prepare('DELETE FROM channels WHERE category_id = ?')->execute([$id]);
                }
            }

            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            $pdo->commit();

            log_activity((int) $admin['id'], 'category_delete', 'category', $id, 'Deleted category: ' . $cat['name'] . ($channelCount > 0 ? " (mode: {$mode}, {$channelCount} channels)" : ''));
            set_flash('success', 'Category "' . $cat['name'] . '" deleted successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Delete failed: ' . $e->getMessage());
        }
        redirect('admin/categories.php');
    }
}

$categories = $pdo->query(
    'SELECT cat.*, COUNT(c.id) AS channel_count
     FROM categories cat
     LEFT JOIN channels c ON c.category_id = cat.id
     GROUP BY cat.id
     ORDER BY cat.sort_order ASC, cat.name ASC'
)->fetchAll();

$pageTitle = 'Categories';
$activeNav = 'categories';
include __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <!-- Add Category Form -->
    <div class="col-12 col-lg-4">
        <div class="panel-card card">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-folder-plus me-2 text-primary"></i>Add Category</h2>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_category">

                    <div class="mb-3">
                        <label for="cat_name" class="form-label small fw-medium">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="cat_name" name="name" required maxlength="100" placeholder="e.g. News, Sports, Movies">
                    </div>

                    <div class="mb-3">
                        <label for="cat_icon" class="form-label small fw-medium">Logo / Icon URL (optional)</label>
                        <input type="url" class="form-control" id="cat_icon" name="icon_url" maxlength="500" placeholder="https://example.com/icon.png">
                    </div>

                    <div class="mb-3">
                        <label for="cat_sort" class="form-label small fw-medium">Sort Order</label>
                        <input type="number" class="form-control" id="cat_sort" name="sort_order" value="0">
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-lg me-1"></i>Create Category
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Categories List -->
    <div class="col-12 col-lg-8">
        <div class="panel-card card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-folder2-open me-2 text-info"></i>All Categories</h2>
                <span class="badge badge-soft-secondary"><?= count($categories) ?> total</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($categories)): ?>
                    <div class="p-5 text-center text-secondary small">
                        <i class="bi bi-folder2 fs-1 d-block mb-2 opacity-50"></i>
                        No categories yet. Create your first category on the left.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-iptv table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th>Channels</th>
                                    <th>Order</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $cat): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if (!empty($cat['icon_url'])): ?>
                                                    <img src="<?= e($cat['icon_url']) ?>" alt="" class="channel-logo" style="width:32px;height:32px;"
                                                         onerror="this.style.display='none'">
                                                <?php else: ?>
                                                    <span class="channel-logo d-inline-flex align-items-center justify-content-center text-primary" style="width:32px;height:32px;">
                                                        <i class="bi bi-folder"></i>
                                                    </span>
                                                <?php endif; ?>
                                                <div>
                                                    <div class="fw-semibold text-light"><?= e($cat['name']) ?></div>
                                                    <div class="small text-secondary font-monospace"><?= e($cat['slug']) ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <a href="<?= e(url('admin/channels.php?category=' . (int) $cat['id'])) ?>" class="badge badge-soft-primary text-decoration-none">
                                                <?= (int) $cat['channel_count'] ?> channel<?= (int) $cat['channel_count'] === 1 ? '' : 's' ?>
                                            </a>
                                        </td>
                                        <td class="small text-secondary"><?= (int) $cat['sort_order'] ?></td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                    onclick='openEditCategory(<?= json_encode($cat, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger"
                                                    onclick='openDeleteCategory(<?= (int) $cat["id"] ?>, <?= json_encode($cat["name"], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (int) $cat["channel_count"] ?>)'>
                                                <i class="bi bi-trash"></i>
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
    </div>
</div>

<!-- Edit Category Modal -->
<div class="modal fade" id="editCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content bg-dark border border-secondary-subtle">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_category">
            <input type="hidden" name="category_id" id="editCatId">
            <div class="modal-header border-secondary-subtle">
                <h5 class="modal-title h6">Edit Category</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small">Category Name</label>
                    <input type="text" class="form-control" name="name" id="editCatName" required maxlength="100">
                </div>
                <div class="mb-3">
                    <label class="form-label small">Logo / Icon URL (optional)</label>
                    <input type="url" class="form-control" name="icon_url" id="editCatIcon" maxlength="500">
                </div>
                <div class="mb-0">
                    <label class="form-label small">Sort Order</label>
                    <input type="number" class="form-control" name="sort_order" id="editCatSort" value="0">
                </div>
            </div>
            <div class="modal-footer border-secondary-subtle">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Safe Delete Category Modal -->
<div class="modal fade" id="deleteCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content bg-dark border border-secondary-subtle">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_category">
            <input type="hidden" name="category_id" id="delCatId">
            <div class="modal-header border-secondary-subtle">
                <h5 class="modal-title h6 text-danger"><i class="bi bi-exclamation-triangle me-2"></i>Delete Category</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <p>You are about to delete category <strong id="delCatName" class="text-light"></strong>.</p>
                <div id="delCatNonEmpty" class="d-none">
                    <div class="alert alert-warning py-2">
                        This category currently has <strong id="delCatCount">0</strong> channel(s). Choose how to handle them:
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="delete_mode" id="modeReassign" value="reassign" checked>
                        <label class="form-check-label" for="modeReassign">Reassign channels to another category:</label>
                        <select class="form-select form-select-sm mt-1" name="reassign_to" id="delReassignSelect">
                            <option value="">— Select target category —</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="delete_mode" id="modeUncat" value="uncategorize">
                        <label class="form-check-label" for="modeUncat">Keep channels as Uncategorized</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="delete_mode" id="modeDeleteAll" value="delete_channels">
                        <label class="form-check-label text-danger" for="modeDeleteAll">Permanently delete this category AND all its channels</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-secondary-subtle">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-danger">Confirm Delete</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
function openEditCategory(cat) {
    document.getElementById('editCatId').value = cat.id;
    document.getElementById('editCatName').value = cat.name || '';
    document.getElementById('editCatIcon').value = cat.icon_url || '';
    document.getElementById('editCatSort').value = cat.sort_order || 0;
    new bootstrap.Modal(document.getElementById('editCategoryModal')).show();
}
function openDeleteCategory(id, name, count) {
    document.getElementById('delCatId').value = id;
    document.getElementById('delCatName').textContent = name;
    document.getElementById('delCatCount').textContent = count;
    const nonEmpty = document.getElementById('delCatNonEmpty');
    const select = document.getElementById('delReassignSelect');

    Array.from(select.options).forEach(opt => {
        opt.disabled = (parseInt(opt.value, 10) === id);
        if (opt.disabled && opt.selected) select.value = '';
    });

    if (count > 0) {
        nonEmpty.classList.remove('d-none');
        document.getElementById('modeUncat').checked = true;
    } else {
        nonEmpty.classList.add('d-none');
    }
    new bootstrap.Modal(document.getElementById('deleteCategoryModal')).show();
}
</script>
HTML;
include __DIR__ . '/../includes/footer.php';
?>
