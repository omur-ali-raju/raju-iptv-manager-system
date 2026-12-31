<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

send_security_headers();
start_secure_session();

if (current_admin() !== null) {
    redirect('admin/dashboard.php');
}

$error = null;
$configError = null;
$email = '';

// Verify database connectivity and administrator presence without exposing a public setup wizard
try {
    db();
    if (!is_database_installed()) {
        $configError = 'Administrator Configuration Error: Database tables are not installed. Import database/schema.sql via phpMyAdmin.';
    } elseif (!has_any_admin()) {
        $configError = 'Administrator Configuration Error: No administrator account exists in this database. Please insert your admin account in the admins table via phpMyAdmin or SQL.';
    }
} catch (Throwable $e) {
    $configError = 'Administrator Configuration Error: Database is not configured or unreachable. Please verify your environment configuration (.env / .env.production) and database credentials.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($configError !== null) {
        $error = $configError;
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $result = attempt_login($email, $password);
        if ($result['ok']) {
            set_flash('success', 'Welcome back!');
            redirect('admin/dashboard.php');
        } else {
            $error = $result['error'];
        }
    }
}

$appName = get_setting('app_name', DEFAULT_APP_NAME);
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Sign In - <?= e($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-page d-flex align-items-center justify-content-center min-vh-100 p-3">
    <div class="auth-card card shadow-lg border-0" style="max-width: 430px; width: 100%;">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="brand-badge mx-auto mb-3">
                    <i class="bi bi-broadcast-pin fs-3"></i>
                </div>
                <h1 class="h4 fw-semibold mb-1"><?= e($appName) ?></h1>
                <p class="text-secondary small mb-0">Sign in to manage your IPTV channels &amp; playlists</p>
            </div>

            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?> py-2 small"><?= e($f['message']) ?></div>
            <?php endforeach; ?>

            <?php if ($configError !== null): ?>
                <div class="alert alert-warning py-2 small d-flex align-items-start gap-2">
                    <i class="bi bi-shield-exclamation fs-6 mt-1"></i>
                    <div><?= e($configError) ?></div>
                </div>
            <?php elseif ($error !== null): ?>
                <div class="alert alert-danger py-2 small d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>

                <div class="mb-3">
                    <label for="email" class="form-label small fw-medium">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                        <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required autofocus placeholder="you@example.com" <?= $configError !== null ? 'disabled' : '' ?>>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label small fw-medium">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" required placeholder="Enter your password" <?= $configError !== null ? 'disabled' : '' ?>>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-medium" <?= $configError !== null ? 'disabled' : '' ?>>
                    <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
                </button>
            </form>
        </div>
    </div>
</body>
</html>
