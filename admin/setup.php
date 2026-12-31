<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Secure First-Admin & Database Setup Wizard
 * Automatically locks itself once at least one administrator account exists.
 */

require_once __DIR__ . '/../includes/auth.php';

send_security_headers();
start_secure_session();

// Lock setup once an admin exists
if (is_database_installed() && has_any_admin()) {
    set_flash('info', 'Initial setup is already complete. Please sign in.');
    redirect('admin/login.php');
}

$errors = [];
$dbReady = false;
$schemaReady = false;
$dbError = null;
$envFileExists = is_file(APP_ROOT . '/.env') || is_file(APP_ROOT . '/config/env.php');
$dbName = (string) env('DB_NAME', 'raju_iptv_manager');

// Check database and schema status
try {
    $pdo = db();
    $dbReady = true;
    $schemaReady = is_database_installed();
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$name = trim((string) ($_POST['name'] ?? 'Administrator'));
$email = trim((string) ($_POST['email'] ?? ''));

$dbForm = [
    'db_host' => trim((string) ($_POST['db_host'] ?? env('DB_HOST', '127.0.0.1'))),
    'db_port' => trim((string) ($_POST['db_port'] ?? env('DB_PORT', '3306'))),
    'db_name' => trim((string) ($_POST['db_name'] ?? env('DB_NAME', ''))),
    'db_user' => trim((string) ($_POST['db_user'] ?? env('DB_USER', ''))),
    'app_url' => trim((string) ($_POST['app_url'] ?? (env('APP_URL', '') ?: app_base_url()))),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = (string) ($_POST['setup_action'] ?? 'create_admin');

    if ($action === 'save_db_config' && !$dbReady) {
        $dbHost = $dbForm['db_host'];
        $dbPort = preg_replace('/[^0-9]/', '', $dbForm['db_port']) ?: '3306';
        $dbNameInput = $dbForm['db_name'];
        $dbUser = $dbForm['db_user'];
        $dbPass = (string) ($_POST['db_pass'] ?? '');
        $appUrl = rtrim($dbForm['app_url'], '/');

        if ($dbHost === '' || $dbNameInput === '' || $dbUser === '') {
            $errors[] = 'Database Host, Database Name, and Database Username are required.';
        } else {
            try {
                // Test connection before writing .env
                $testDsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbNameInput);
                new PDO($testDsn, $dbUser, $dbPass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 8,
                ]);

                $appKey = bin2hex(random_bytes(32));
                $isLocal = in_array(strtolower($dbHost), ['localhost', '127.0.0.1'], true);
                $envContent = "# Raju IPTV Manager Configuration\n"
                    . "APP_NAME=\"Raju IPTV Manager\"\n"
                    . "APP_ENV=" . ($isLocal ? 'development' : 'production') . "\n"
                    . "APP_DEBUG=" . ($isLocal ? 'true' : 'false') . "\n"
                    . "APP_TIMEZONE=Asia/Dhaka\n"
                    . "APP_URL=" . ($isLocal ? '' : $appUrl) . "\n\n"
                    . "DB_HOST={$dbHost}\n"
                    . "DB_PORT={$dbPort}\n"
                    . "DB_NAME={$dbNameInput}\n"
                    . "DB_USER={$dbUser}\n"
                    . "DB_PASS=\"" . str_replace('"', '\\"', $dbPass) . "\"\n"
                    . "DB_CHARSET=utf8mb4\n\n"
                    . "APP_KEY={$appKey}\n"
                    . "SESSION_NAME=raju_iptv_session\n"
                    . "SESSION_LIFETIME=7200\n";

                if (@file_put_contents(APP_ROOT . '/.env', $envContent, LOCK_EX) === false) {
                    throw new RuntimeException('Connection succeeded, but could not write .env file. Please create htdocs/.env manually.');
                }

                set_flash('success', 'Database connection verified and .env saved successfully!');
                redirect('admin/setup.php');
            } catch (Throwable $e) {
                $errors[] = 'Database connection failed: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'install_schema') {
        try {
            $schemaFile = APP_ROOT . '/database/schema.sql';
            if (!is_file($schemaFile)) {
                throw new RuntimeException('database/schema.sql file not found.');
            }
            $sql = file_get_contents($schemaFile);
            if ($sql === false) {
                throw new RuntimeException('Could not read database/schema.sql.');
            }

            // Connect directly to the configured database first (required on InfinityFree & shared hosting)
            try {
                $targetPdo = db();
            } catch (PDOException $e) {
                // Only attempt CREATE DATABASE locally when error 1049 (Unknown database) occurs
                if (!str_contains($e->getMessage(), '1049')) {
                    throw $e;
                }
                $serverPdo = db_server_connection();
                $safeDbName = preg_replace('/[^a-zA-Z0-9_]/', '', $dbName);
                if ($safeDbName === '') {
                    throw new RuntimeException('Invalid DB_NAME in .env.');
                }
                $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $serverPdo->exec("USE `{$safeDbName}`");
                $targetPdo = $serverPdo;
            }

            $statements = split_sql_statements($sql);
            foreach ($statements as $stmtSql) {
                $targetPdo->exec($stmtSql);
            }

            set_flash('success', 'Database schema imported successfully. Now create your administrator account.');
            redirect('admin/setup.php');
        } catch (Throwable $e) {
            $errors[] = 'Schema installation failed: ' . $e->getMessage();
        }
    } elseif ($action === 'create_admin') {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if (!$schemaReady) {
            $errors[] = 'Please install the database schema first.';
        }
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Name is required (max 100 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Password confirmation does not match.';
        }

        if (empty($errors)) {
            try {
                // Double-check race condition: ensure still zero admins
                if (has_any_admin()) {
                    set_flash('info', 'An administrator account already exists.');
                    redirect('admin/login.php');
                }

                $pdo = db();
                $pdo->beginTransaction();

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('INSERT INTO admins (name, email, password_hash, role, created_at) VALUES (?, ?, ?, "admin", NOW())');
                $stmt->execute([$name, strtolower($email), $hash]);
                $adminId = (int) $pdo->lastInsertId();

                // Generate an initial random playlist token (disabled by default until admin enables it)
                $initialToken = bin2hex(random_bytes(16));
                $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = "playlist_token" AND (setting_value IS NULL OR setting_value = "")')
                    ->execute([$initialToken]);

                $pdo->commit();

                log_activity($adminId, 'initial_setup', 'admin', $adminId, 'First administrator account created');
                set_flash('success', 'Administrator account created successfully! Setup is now locked. Please sign in.');
                redirect('admin/login.php');
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Failed to create administrator: ' . $e->getMessage();
            }
        }
    }
}

$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Initial Setup - <?= e(DEFAULT_APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-page d-flex align-items-center justify-content-center min-vh-100 p-3">
    <div class="auth-card card shadow-lg border-0" style="max-width: 520px; width: 100%;">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="brand-badge mx-auto mb-3">
                    <i class="bi bi-broadcast-pin fs-3"></i>
                </div>
                <h1 class="h4 fw-semibold mb-1"><?= e(DEFAULT_APP_NAME) ?></h1>
                <p class="text-secondary small mb-0">Initial Setup &amp; Administrator Registration</p>
            </div>

            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?> py-2 small"><?= e($f['message']) ?></div>
            <?php endforeach; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger py-2 small">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="mb-4 p-3 rounded-3 bg-dark-subtle border border-secondary-subtle small">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span><i class="bi bi-file-earmark-lock me-2"></i>Config File (<code>.env</code>)</span>
                    <?php if ($envFileExists): ?>
                        <span class="badge badge-soft-success">Found</span>
                    <?php else: ?>
                        <span class="badge badge-soft-warning">Missing</span>
                    <?php endif; ?>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span><i class="bi bi-database me-2"></i>Database (<code><?= e($dbName) ?></code>)</span>
                    <?php if ($dbReady): ?>
                        <span class="badge badge-soft-success">Connected</span>
                    <?php else: ?>
                        <span class="badge badge-soft-danger">Not Connected</span>
                    <?php endif; ?>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-table me-2"></i>Schema Tables</span>
                    <?php if ($schemaReady): ?>
                        <span class="badge badge-soft-success">Installed</span>
                    <?php else: ?>
                        <span class="badge badge-soft-warning">Pending</span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$dbReady): ?>
                <form method="post" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="setup_action" value="save_db_config">
                    <p class="small text-secondary mb-3">
                        Enter your hosting MySQL credentials (from InfinityFree <strong>MySQL Databases</strong>) to test the connection and save <code>.env</code> automatically.
                    </p>

                    <div class="mb-3">
                        <label for="app_url" class="form-label small fw-medium">Site URL (<code>APP_URL</code>)</label>
                        <input type="url" class="form-control form-control-sm" id="app_url" name="app_url" value="<?= e($dbForm['app_url']) ?>" placeholder="https://rajudemo.free.je">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label for="db_host" class="form-label small fw-medium">MySQL Hostname <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="db_host" name="db_host" value="<?= e($dbForm['db_host']) ?>" required placeholder="sql303.infinityfree.com">
                        </div>
                        <div class="col-4">
                            <label for="db_port" class="form-label small fw-medium">Port</label>
                            <input type="text" class="form-control form-control-sm" id="db_port" name="db_port" value="<?= e($dbForm['db_port']) ?>" placeholder="3306">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="db_name" class="form-label small fw-medium">MySQL Database Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="db_name" name="db_name" value="<?= e($dbForm['db_name']) ?>" required placeholder="if0_XXXXXXXX_iptv">
                    </div>

                    <div class="mb-3">
                        <label for="db_user" class="form-label small fw-medium">MySQL Username <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="db_user" name="db_user" value="<?= e($dbForm['db_user']) ?>" required placeholder="if0_XXXXXXXX">
                    </div>

                    <div class="mb-4">
                        <label for="db_pass" class="form-label small fw-medium">MySQL Password</label>
                        <input type="password" class="form-control form-control-sm" id="db_pass" name="db_pass" placeholder="Enter your MySQL password">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
                        <i class="bi bi-plug me-2"></i>Test Connection &amp; Save .env
                    </button>
                </form>
            <?php elseif (!$schemaReady): ?>
                <form method="post" class="mb-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="setup_action" value="install_schema">
                    <p class="small text-secondary">
                        Database connected! Click below to import <code>database/schema.sql</code> into <code><?= e($dbName) ?></code>.
                    </p>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-cloud-download me-2"></i>Initialize Database Schema
                    </button>
                </form>
            <?php else: ?>
                <form method="post" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="setup_action" value="create_admin">

                    <div class="mb-3">
                        <label for="name" class="form-label small fw-medium">Admin Name</label>
                        <input type="text" class="form-control" id="name" name="name" value="<?= e($name) ?>" required maxlength="100">
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label small fw-medium">Admin Email</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required maxlength="190" placeholder="admin@example.com">
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label small fw-medium">Password</label>
                        <input type="password" class="form-control" id="password" name="password" required minlength="8" placeholder="Minimum 8 characters">
                    </div>

                    <div class="mb-4">
                        <label for="password_confirm" class="form-label small fw-medium">Confirm Password</label>
                        <input type="password" class="form-control" id="password_confirm" name="password_confirm" required minlength="8">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
                        <i class="bi bi-shield-check me-2"></i>Create Administrator Account
                    </button>
                </form>
                <p class="text-secondary text-center small mt-3 mb-0">
                    <i class="bi bi-lock me-1"></i>This setup page locks permanently once created.
                </p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
