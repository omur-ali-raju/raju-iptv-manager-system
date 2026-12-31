<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();

$errors = [];
$form = [
    'name' => '',
    'logo_url' => '',
    'stream_url' => '',
    'category_id' => '',
    'language' => get_setting('default_language', 'Bangla'),
    'country' => get_setting('default_country', 'Bangladesh'),
    'epg_id' => '',
    'description' => '',
    'sort_order' => '0',
    'is_active' => '1',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $validated = validate_channel_input($_POST);
    $errors = $validated['errors'];
    $data = $validated['data'];

    $form = array_merge($form, [
        'name' => (string) ($_POST['name'] ?? ''),
        'logo_url' => (string) ($_POST['logo_url'] ?? ''),
        'stream_url' => (string) ($_POST['stream_url'] ?? ''),
        'category_id' => (string) ($_POST['category_id'] ?? ''),
        'language' => (string) ($_POST['language'] ?? ''),
        'country' => (string) ($_POST['country'] ?? ''),
        'epg_id' => (string) ($_POST['epg_id'] ?? ''),
        'description' => (string) ($_POST['description'] ?? ''),
        'sort_order' => (string) ($_POST['sort_order'] ?? '0'),
        'is_active' => isset($_POST['is_active']) ? '1' : '0',
    ]);

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'INSERT INTO channels (category_id, name, logo_url, stream_url, language, country, epg_id, description, sort_order, is_active, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['category_id'],
            $data['name'],
            $data['logo_url'],
            $data['stream_url'],
            $data['language'],
            $data['country'],
            $data['epg_id'],
            $data['description'],
            $data['sort_order'],
            $data['is_active'],
        ]);
        $newId = (int) $pdo->lastInsertId();

        log_activity((int) $admin['id'], 'channel_create', 'channel', $newId, 'Added channel: ' . $data['name']);
        set_flash('success', 'Channel "' . $data['name'] . '" added successfully.');
        redirect('admin/channels.php');
    }
}

$pageTitle = 'Add Channel';
$activeNav = 'add-channel';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-xl-9">
        <div class="panel-card card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-plus-circle me-2 text-primary"></i>New IPTV Channel</h2>
                <a href="<?= e(url('admin/channels.php')) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Back to Channels
                </a>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" novalidate>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-12 col-md-7">
                            <label for="name" class="form-label small fw-medium">Channel Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" value="<?= e($form['name']) ?>" required maxlength="150" placeholder="e.g. Channel 24 HD">
                        </div>

                        <div class="col-12 col-md-5">
                            <label for="category_id" class="form-label small fw-medium">Category</label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">— Uncategorized —</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>" <?= (string) $cat['id'] === $form['category_id'] ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label for="stream_url" class="form-label small fw-medium">Stream URL (M3U8 / HLS / HTTP) <span class="text-danger">*</span></label>
                            <input type="url" class="form-control font-monospace" id="stream_url" name="stream_url" value="<?= e($form['stream_url']) ?>" required maxlength="1000" placeholder="https://example.com/live/stream.m3u8">
                            <div class="form-text text-secondary">Only use authorized stream URLs. Supports HTTP/HTTPS HLS (.m3u8) streams.</div>
                        </div>

                        <div class="col-12 col-md-9">
                            <label for="logo_url" class="form-label small fw-medium">Channel Logo URL</label>
                            <input type="url" class="form-control" id="logo_url" name="logo_url" value="<?= e($form['logo_url']) ?>" maxlength="500" placeholder="https://example.com/logos/channel.png">
                        </div>
                        <div class="col-12 col-md-3 d-flex align-items-end">
                            <div class="d-flex align-items-center gap-2">
                                <img id="logoPreview" src="<?= e($form['logo_url'] ?: url('assets/images/default-logo.svg')) ?>"
                                     onerror="this.src='<?= e(url('assets/images/default-logo.svg')) ?>'"
                                     alt="Logo preview" class="channel-logo-lg">
                                <span class="small text-secondary">Logo preview</span>
                            </div>
                        </div>

                        <div class="col-6 col-md-4">
                            <label for="language" class="form-label small fw-medium">Language</label>
                            <input type="text" class="form-control" id="language" name="language" value="<?= e($form['language']) ?>" maxlength="80">
                        </div>

                        <div class="col-6 col-md-4">
                            <label for="country" class="form-label small fw-medium">Country</label>
                            <input type="text" class="form-control" id="country" name="country" value="<?= e($form['country']) ?>" maxlength="80">
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="epg_id" class="form-label small fw-medium">Channel ID / EPG ID</label>
                            <input type="text" class="form-control font-monospace" id="epg_id" name="epg_id" value="<?= e($form['epg_id']) ?>" maxlength="150" placeholder="e.g. channel24.bd">
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label small fw-medium">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="2" placeholder="Optional notes about stream quality, source, or schedule..."><?= e($form['description']) ?></textarea>
                        </div>

                        <div class="col-6 col-md-4">
                            <label for="sort_order" class="form-label small fw-medium">Sort Order</label>
                            <input type="number" class="form-control" id="sort_order" name="sort_order" value="<?= e($form['sort_order']) ?>">
                            <div class="form-text text-secondary">Lower numbers appear first.</div>
                        </div>

                        <div class="col-6 col-md-8 d-flex align-items-center pt-md-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $form['is_active'] === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-medium" for="is_active">Active (include in M3U &amp; JSON playlists)</label>
                            </div>
                        </div>
                    </div>

                    <hr class="border-secondary-subtle my-4">

                    <div class="d-flex justify-content-end gap-2">
                        <a href="<?= e(url('admin/channels.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i>Save Channel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$defaultLogo = url('assets/images/default-logo.svg');
$extraScripts = '<script>
document.getElementById("logo_url").addEventListener("input", function () {
    const img = document.getElementById("logoPreview");
    img.src = this.value.trim() || ' . json_encode($defaultLogo) . ';
});
</script>';
include __DIR__ . '/../includes/footer.php';
?>
