<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Dual-Environment First-Time Setup Wizard
 * - Automatically detects Localhost (XAMPP) vs Production Hosting (InfinityFree).
 * - Saves production DB credentials securely outside webroot (when supported) or to
 *   .env.production / config/production.php (never overwritten by future code uploads).
 * - Automatically imports schema.sql only if tables do not exist (never overwrites data).
 * - Locks permanently once the first administrator account is created.
 */

require_once __DIR__ . '/../includes/auth.php';

send_security_headers();
start_secure_session();

// Lock setup permanently once an administrator exists
if (is_database_installed() && has_any_admin()) {
    set_flash('info', 'Initial setup is already complete. Please sign in.');
    redirect('admin/login.php');
}

/**
 * Persist environment credentials safely for the active environment.
 * Returns the storage location description on success, or throws on failure.
 */
function save_environment_credentials(bool $isLocal, array $values): string
{
    $lines = [
        '# Raju IPTV Manager - ' . ($isLocal ? 'Local Development' : 'Production') . ' Configuration',
        '# Generated securely by setup wizard. NEVER commit this file to Git.',
        'APP_NAME="Raju IPTV Manager"',
        'APP_ENV=' . ($isLocal ? 'development' : 'production'),
        'APP_DEBUG=' . ($isLocal ? 'true' : 'false'),
        'APP_TIMEZONE=Asia/Dhaka',
        'APP_URL=' . ($isLocal ? '' : $values['app_url']),
        '',
        'DB_HOST=' . $values['db_host'],
        'DB_PORT=' . $values['db_port'],
        'DB_NAME=' . $values['db_name'],
        'DB_USER=' . $values['db_user'],
        'DB_PASS="' . str_replace('"', '\\"', $values['db_pass']) . '"',
        'DB_CHARSET=utf8mb4',
        '',
        'APP_KEY=' . $values['app_key'],
        'SESSION_NAME=raju_iptv_session',
        'SESSION_LIFETIME=7200',
        '',
    ];
    $envText = implode("\n", $lines);

    if ($isLocal) {
        if (@file_put_contents(APP_ROOT . '/.env.local', $envText, LOCK_EX) !== false) {
            return '.env.local';
        }
        if (@file_put_contents(APP_ROOT . '/.env', $envText, LOCK_EX) !== false) {
            return '.env';
        }
        throw new RuntimeException('Could not write local .env file. Check folder permissions.');
    }

    // Production 1: Try saving outside webroot (most secure when hosting allows it)
    $parentDir = dirname(APP_ROOT);
    $outsidePath = $parentDir . '/.raju-iptv-env';
    if (@is_writable($parentDir) && @file_put_contents($outsidePath, $envText, LOCK_EX) !== false) {
        return 'outside webroot (../.raju-iptv-env)';
    }

    // Production 2: Save to .env.production (protected by .htaccess & ignored by Git/ZIP)
    if (@file_put_contents(APP_ROOT . '/.env.production', $envText, LOCK_EX) !== false) {
        return '.env.production';
    }

    // Production 3: Fallback to config/production.php (for hosts blocking dotfiles)
    $phpData = [
        'APP_NAME' => 'Raju IPTV Manager',
        'APP_ENV' => 'production',
        'APP_DEBUG' => 'false',
        'APP_TIMEZONE' => 'Asia/Dhaka',
        'APP_URL' => $values['app_url'],
        'DB_HOST' => $values['db_host'],
        'DB_PORT' => $values['db_port'],
        'DB_NAME' => $values['db_name'],
        'DB_USER' => $values['db_user'],
        'DB_PASS' => $values['db_pass'],
        'DB_CHARSET' => 'utf8mb4',
        'APP_KEY' => $values['app_key'],
        'SESSION_NAME' => 'raju_iptv_session',
        'SESSION_LIFETIME' => '7200',
    ];
    $phpCode = "<?php\n// Auto-generated production configuration. Never commit to Git.\nreturn " . var_export($phpData, true) . ";\n";
    if (@file_put_contents(APP_ROOT . '/config/production.php', $phpCode, LOCK_EX) !== false) {
        return 'config/production.php';
    }

    throw new RuntimeException('Connection succeeded, but PHP could not write a config file. Please create .env.production manually.');
}

/**
 * Safely import database/schema.sql without overwriting existing tables or rows.
 */
function import_schema_safely(PDO $pdo): int
{
    $schemaFile = APP_ROOT . '/database/schema.sql';
    if (!is_file($schemaFile)) {
        throw new RuntimeException('database/schema.sql file not found.');
    }
    $sql = file_get_contents($schemaFile);
    if ($sql === false) {
        throw new RuntimeException('Could not read database/schema.sql.');
    }
    $statements = split_sql_statements($sql);
    $executed = 0;
    foreach ($statements as $stmtSql) {
        $pdo->exec($stmtSql);
        $executed++;
    }
    return $executed;
}

$isLocal = APP_IS_LOCAL;
$errors = [];
$dbReady = false;
$schemaReady = false;
$dbError = null;
$cfg = db_config();
$dbName = $cfg['name'] !== '' ? $cfg['name'] : 'Not configured';

// Check database and schema status
if ($cfg['configured']) {
    try {
        $pdo = db();
        $dbReady = true;
        $actualDb = $pdo->query('SELECT DATABASE()')->fetchColumn();
        if (is_string($actualDb) && $actualDb !== '') {
            $dbName = $actualDb;
        }
        $schemaReady = is_database_installed();
    } catch (Throwable $e) {
        $dbError = $e->getMessage();
    }
}

$name = trim((string) ($_POST['name'] ?? 'Administrator'));
$email = trim((string) ($_POST['email'] ?? ''));

$dbForm = [
    'db_host' => trim((string) ($_POST['db_host'] ?? ($isLocal ? '127.0.0.1' : $cfg['host']))),
    'db_port' => trim((string) ($_POST['db_port'] ?? ($cfg['port'] ?: '3306'))),
    'db_name' => trim((string) ($_POST['db_name'] ?? ($isLocal ? 'raju_iptv_manager' : $cfg['name']))),
    'db_user' => trim((string) ($_POST['db_user'] ?? ($isLocal ? 'root' : $cfg['user']))),
    'app_url' => trim((string) ($_POST['app_url'] ?? app_base_url())),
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
            $errors[] = 'MySQL Hostname, Database Name, and Username are required.';
        } elseif (!$isLocal && in_array(strtolower($dbHost), ['127.0.0.1', 'localhost'], true)) {
            $errors[] = 'Localhost database host cannot be used on production hosting. Enter your hosting MySQL hostname (e.g. sql303.infinityfree.com).';
        } else {
            try {
                // Validate connection live
                $testDsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbNameInput);
                $testPdo = new PDO($testDsn, $dbUser, $dbPass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 8,
                ]);
                $testPdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

                // Save credentials securely
                $savedTo = save_environment_credentials($isLocal, [
                    'app_url' => $appUrl,
                    'db_host' => $dbHost,
                    'db_port' => $dbPort,
                    'db_name' => $dbNameInput,
                    'db_user' => $dbUser,
                    'db_pass' => $dbPass,
                    'app_key' => bin2hex(random_bytes(32)),
                ]);

                // Automatically install schema if database is empty (never overwrites existing data)
                $hasAdminsTable = $testPdo->query("SHOW TABLES LIKE 'admins'")->fetch() !== false;
                if (!$hasAdminsTable) {
                    import_schema_safely($testPdo);
                    set_flash('success', "Database connected, config saved ({$savedTo}), and tables installed automatically! Now create your administrator account.");
                } else {
                    set_flash('success', "Database connected and config saved ({$savedTo})! Existing tables preserved.");
                }

                redirect('admin/setup.php');
            } catch (Throwable $e) {
                $errors[] = 'Database connection failed: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'install_schema' && $dbReady && !$schemaReady) {
        try {
            import_schema_safely(db());
            set_flash('success', 'Database schema installed successfully! Existing records were preserved.');
            redirect('admin/setup.php');
        } catch (Throwable $e) {
            $errors[] = 'Schema installation failed: ' . $e->getMessage();
        }
    } elseif ($action === 'create_admin') {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if (!$schemaReady) {
            $errors[] = 'Please complete database setup first.';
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

                $initialToken = bin2hex(random_bytes(16));
                $pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = "playlist_token" AND (setting_value IS NULL OR setting_value = "")')
                    ->execute([$initialToken]);

                $pdo->commit();

                log_activity($adminId, 'initial_setup', 'admin', $adminId, 'First administrator account created');
                set_flash('success', 'Administrator account created! Setup wizard is now permanently locked. Please sign in.');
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
    <div class="auth-card card shadow-lg border-0" style="max-width: 530px; width: 100%;">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="brand-badge mx-auto mb-3">
                    <i class="bi bi-broadcast-pin fs-3"></i>
                </div>
                <h1 class="h4 fw-semibold mb-1"><?= e(DEFAULT_APP_NAME) ?></h1>
                <p class="text-secondary small mb-2">Initial Setup &amp; Administrator Registration</p>
                <span class="badge <?= $isLocal ? 'badge-soft-info' : 'badge-soft-primary' ?>">
                    <i class="bi <?= $isLocal ? 'bi-laptop' : 'bi-globe2' ?> me-1"></i>
                    <?= $isLocal ? 'Localhost (XAMPP)' : 'Production Hosting' ?> · <?= e(app_base_url()) ?>
                </span>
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
                    <span><i class="bi bi-file-earmark-lock me-2"></i>Config Source</span>
                    <span class="badge <?= ACTIVE_CONFIG_SOURCE !== 'none' ? 'badge-soft-success' : 'badge-soft-warning' ?>">
                        <?= e(ACTIVE_CONFIG_SOURCE !== 'none' ? ACTIVE_CONFIG_SOURCE : 'Not Configured Yet') ?>
                    </span>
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
                        <?php if ($isLocal): ?>
                            Enter your local XAMPP MySQL settings below.
                        <?php else: ?>
                            Enter your hosting MySQL credentials (from InfinityFree <strong>MySQL Databases</strong>). They will be verified, saved securely, and preserved across future code updates.
                        <?php endif; ?>
                    </p>

                    <div class="mb-3">
                        <label for="app_url" class="form-label small fw-medium">Detected Site URL</label>
                        <input type="url" class="form-control form-control-sm" id="app_url" name="app_url" value="<?= e($dbForm['app_url']) ?>" readonly>
                        <div class="form-text text-secondary">Automatically detected from your server domain.</div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label for="db_host" class="form-label small fw-medium">MySQL Hostname <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="db_host" name="db_host" value="<?= e($dbForm['db_host']) ?>" required placeholder="<?= $isLocal ? '127.0.0.1' : 'sql303.infinityfree.com' ?>">
                        </div>
                        <div class="col-4">
                            <label for="db_port" class="form-label small fw-medium">Port</label>
                            <input type="text" class="form-control form-control-sm" id="db_port" name="db_port" value="<?= e($dbForm['db_port']) ?>" placeholder="3306">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="db_name" class="form-label small fw-medium">MySQL Database Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="db_name" name="db_name" value="<?= e($dbForm['db_name']) ?>" required placeholder="<?= $isLocal ? 'raju_iptv_manager' : 'if0_XXXXXXXX_iptv' ?>">
                    </div>

                    <div class="mb-3">
                        <label for="db_user" class="form-label small fw-medium">MySQL Username <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="db_user" name="db_user" value="<?= e($dbForm['db_user']) ?>" required placeholder="<?= $isLocal ? 'root' : 'if0_XXXXXXXX' ?>">
                    </div>

                    <div class="mb-4">
                        <label for="db_pass" class="form-label small fw-medium">MySQL Password</label>
                        <input type="password" class="form-control form-control-sm" id="db_pass" name="db_pass" placeholder="Enter MySQL password">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
                        <i class="bi bi-plug me-2"></i>Verify Connection &amp; Install Schema
                    </button>
                </form>
            <?php elseif (!$schemaReady): ?>
                <form method="post" class="mb-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="setup_action" value="install_schema">
                    <p class="small text-secondary">
                        Database <code><?= e($dbName) ?></code> is connected, but the required tables are not installed yet. Click below to install them safely (existing data will never be overwritten).
                    </p>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-cloud-download me-2"></i>Install Database Schema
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
                    <i class="bi bi-lock me-1"></i>This setup wizard locks permanently once created.
                </p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
