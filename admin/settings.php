<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $appName = trim((string) ($_POST['app_name'] ?? ''));
        $defaultFormat = in_array($_POST['default_playlist_format'] ?? 'm3u', ['m3u', 'json'], true)
            ? (string) $_POST['default_playlist_format'] : 'm3u';
        $tokenEnabled = !empty($_POST['playlist_token_enabled']) ? '1' : '0';
        $playlistToken = trim((string) ($_POST['playlist_token'] ?? ''));
        $defaultLang = trim((string) ($_POST['default_language'] ?? 'Bangla'));
        $defaultCountry = trim((string) ($_POST['default_country'] ?? 'Bangladesh'));
        $streamTimeout = max(2, min(15, (int) ($_POST['stream_timeout'] ?? 8)));
        $paginationSize = max(5, min(100, (int) ($_POST['pagination_size'] ?? 20)));

        if ($appName === '' || mb_strlen($appName) > 100) {
            set_flash('danger', 'Application name is required (max 100 characters).');
            redirect('admin/settings.php');
        }

        if ($tokenEnabled === '1' && strlen($playlistToken) < 8) {
            set_flash('danger', 'When token protection is enabled, the playlist token must be at least 8 characters.');
            redirect('admin/settings.php');
        }

        set_setting('app_name', $appName);
        set_setting('default_playlist_format', $defaultFormat);
        set_setting('playlist_token_enabled', $tokenEnabled);
        if ($playlistToken !== '') {
            set_setting('playlist_token', $playlistToken);
        }
        set_setting('default_language', $defaultLang !== '' ? $defaultLang : 'Bangla');
        set_setting('default_country', $defaultCountry !== '' ? $defaultCountry : 'Bangladesh');
        set_setting('stream_timeout', (string) $streamTimeout);
        set_setting('pagination_size', (string) $paginationSize);

        log_activity((int) $admin['id'], 'settings_update', 'settings', null, 'Updated application settings');
        set_flash('success', 'Settings saved successfully.');
        redirect('admin/settings.php');
    }

    if ($action === 'change_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $admin['id']]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($current, (string) $row['password_hash'])) {
            set_flash('danger', 'Current password is incorrect.');
            redirect('admin/settings.php');
        }
        if (strlen($newPass) < 8) {
            set_flash('danger', 'New password must be at least 8 characters long.');
            redirect('admin/settings.php');
        }
        if ($newPass !== $confirm) {
            set_flash('danger', 'New password and confirmation do not match.');
            redirect('admin/settings.php');
        }

        $newHash = password_hash($newPass, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([$newHash, (int) $admin['id']]);
        session_regenerate_id(true);
        log_activity((int) $admin['id'], 'password_change', 'admin', (int) $admin['id'], 'Administrator password updated');
        set_flash('success', 'Your password has been updated securely.');
        redirect('admin/settings.php');
    }
}

$settings = get_all_settings(true);

$pageTitle = 'Settings';
$activeNav = 'settings';
include __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <!-- Application Settings -->
    <div class="col-12 col-xl-7">
        <div class="panel-card card">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-sliders me-2 text-primary"></i>Application &amp; Playlist Settings</h2>
            </div>
            <div class="card-body p-4">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_settings">

                    <div class="row g-3">
                        <div class="col-12 col-md-7">
                            <label for="app_name" class="form-label small fw-medium">Application Name</label>
                            <input type="text" class="form-control" id="app_name" name="app_name" value="<?= e($settings['app_name']) ?>" required maxlength="100">
                        </div>

                        <div class="col-12 col-md-5">
                            <label for="default_playlist_format" class="form-label small fw-medium">Default Playlist Format</label>
                            <select class="form-select" id="default_playlist_format" name="default_playlist_format">
                                <option value="m3u" <?= $settings['default_playlist_format'] === 'm3u' ? 'selected' : '' ?>>M3U Playlist (.m3u)</option>
                                <option value="json" <?= $settings['default_playlist_format'] === 'json' ? 'selected' : '' ?>>JSON API (.json)</option>
                            </select>
                        </div>

                        <div class="col-6">
                            <label for="default_language" class="form-label small fw-medium">Default Language</label>
                            <input type="text" class="form-control" id="default_language" name="default_language" value="<?= e($settings['default_language']) ?>" maxlength="80">
                        </div>

                        <div class="col-6">
                            <label for="default_country" class="form-label small fw-medium">Default Country</label>
                            <input type="text" class="form-control" id="default_country" name="default_country" value="<?= e($settings['default_country']) ?>" maxlength="80">
                        </div>

                        <div class="col-6">
                            <label for="stream_timeout" class="form-label small fw-medium">Stream Check Timeout (seconds)</label>
                            <input type="number" class="form-control" id="stream_timeout" name="stream_timeout" value="<?= e($settings['stream_timeout']) ?>" min="2" max="15">
                            <div class="form-text text-secondary">Allowed range: 2–15 seconds.</div>
                        </div>

                        <div class="col-6">
                            <label for="pagination_size" class="form-label small fw-medium">Pagination Size (rows/page)</label>
                            <input type="number" class="form-control" id="pagination_size" name="pagination_size" value="<?= e($settings['pagination_size']) ?>" min="5" max="100">
                        </div>

                        <div class="col-12">
                            <hr class="border-secondary-subtle my-2">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="playlist_token_enabled" name="playlist_token_enabled" value="1" <?= $settings['playlist_token_enabled'] === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-medium" for="playlist_token_enabled">Require Secret Token for M3U &amp; JSON Playlists</label>
                            </div>
                            <label for="playlist_token" class="form-label small fw-medium">Playlist Access Token</label>
                            <input type="text" class="form-control font-monospace" id="playlist_token" name="playlist_token" value="<?= e($settings['playlist_token']) ?>" maxlength="128">
                            <div class="form-text text-secondary">Never commit your private playlist token to GitHub.</div>
                        </div>
                    </div>

                    <div class="mt-4 d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i>Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Security / Change Password -->
    <div class="col-12 col-xl-5">
        <div class="panel-card card mb-4">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-shield-lock me-2 text-warning"></i>Change Admin Password</h2>
            </div>
            <div class="card-body p-4">
                <form method="post" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="mb-3">
                        <label for="current_password" class="form-label small fw-medium">Current Password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password" required>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label small fw-medium">New Password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8" placeholder="Minimum 8 characters">
                    </div>

                    <div class="mb-4">
                        <label for="confirm_password" class="form-label small fw-medium">Confirm New Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required minlength="8">
                    </div>

                    <button type="submit" class="btn btn-warning text-dark fw-medium w-100">
                        <i class="bi bi-key me-1"></i>Update Password
                    </button>
                </form>
            </div>
        </div>

        <!-- Environment Diagnostics -->
        <div class="panel-card card">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-cpu me-2 text-info"></i>Environment Info</h2>
            </div>
            <div class="card-body small">
                <dl class="row mb-0 g-2">
                    <dt class="col-6 text-secondary">PHP Version</dt>
                    <dd class="col-6 mb-0"><?= e(PHP_VERSION) ?></dd>
                    <dt class="col-6 text-secondary">Environment</dt>
                    <dd class="col-6 mb-0"><span class="badge badge-soft-secondary"><?= e(APP_ENV) ?></span></dd>
                    <dt class="col-6 text-secondary">HTTPS Active</dt>
                    <dd class="col-6 mb-0"><?= is_https() ? '<span class="badge badge-soft-success">Yes</span>' : '<span class="badge badge-soft-warning">Local HTTP</span>' ?></dd>
                    <dt class="col-6 text-secondary">cURL Extension</dt>
                    <dd class="col-6 mb-0"><?= function_exists('curl_init') ? '<span class="badge badge-soft-success">Loaded</span>' : '<span class="badge badge-soft-danger">Missing</span>' ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
