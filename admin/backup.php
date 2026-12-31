<?php
declare(strict_types=1);

/**
 * Raju IPTV Manager - Database Backup & Restore
 * Pure-PHP PDO SQL dump & restore (portable across XAMPP and shared PHP hosting).
 * Access strictly restricted to authenticated administrators.
 */

require_once __DIR__ . '/../includes/auth.php';

$admin = require_auth();
$pdo = db();

const BACKUP_FILENAME_REGEX = '/^backup_[0-9]{8}_[0-9]{6}\.sql$/';

/**
 * Generate a complete SQL dump of the application's tables via PDO.
 */
function generate_sql_backup(PDO $pdo): string
{
    $tables = ['admins', 'categories', 'channels', 'settings', 'activity_logs', 'stream_check_logs', 'login_attempts'];
    $out = "-- Raju IPTV Manager SQL Backup\n";
    $out .= '-- Generated: ' . date('Y-m-d H:i:s T') . "\n";
    $out .= '-- PHP: ' . PHP_VERSION . "\n\n";
    $out .= "SET NAMES utf8mb4;\n";
    $out .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

    foreach ($tables as $table) {
        $exists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetch();
        if (!$exists) {
            continue;
        }

        $createRow = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
        $createSql = $createRow[1] ?? '';

        $out .= "-- --------------------------------------------------------\n";
        $out .= "-- Table structure for `{$table}`\n";
        $out .= "-- --------------------------------------------------------\n";
        $out .= "DROP TABLE IF EXISTS `{$table}`;\n";
        $out .= $createSql . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            $cols = array_map(fn($c) => '`' . $c . '`', array_keys($rows[0]));
            $colList = implode(', ', $cols);

            foreach ($rows as $row) {
                $vals = [];
                foreach ($row as $val) {
                    if ($val === null) {
                        $vals[] = 'NULL';
                    } else {
                        $vals[] = $pdo->quote((string) $val);
                    }
                }
                $out .= "INSERT INTO `{$table}` ({$colList}) VALUES (" . implode(', ', $vals) . ");\n";
            }
            $out .= "\n";
        }
    }

    $out .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    return $out;
}

/**
 * Split and execute SQL dump safely.
 */
function execute_sql_restore(PDO $pdo, string $sql): int
{
    $sql = ltrim($sql, "\xEF\xBB\xBF");
    $statements = [];
    $buffer = '';
    $inSingle = false;
    $inDouble = false;
    $len = strlen($sql);

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        // Skip -- comments when outside quotes
        if (!$inSingle && !$inDouble && $ch === '-' && $next === '-') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            continue;
        }

        if ($ch === "'" && !$inDouble) {
            // Check escaped quote
            $bs = 0;
            for ($j = $i - 1; $j >= 0 && $sql[$j] === '\\'; $j--) {
                $bs++;
            }
            if ($bs % 2 === 0) {
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle) {
            $bs = 0;
            for ($j = $i - 1; $j >= 0 && $sql[$j] === '\\'; $j--) {
                $bs++;
            }
            if ($bs % 2 === 0) {
                $inDouble = !$inDouble;
            }
        }

        if ($ch === ';' && !$inSingle && !$inDouble) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
        } else {
            $buffer .= $ch;
        }
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $executed = 0;
    try {
        foreach ($statements as $stmt) {
            $pdo->exec($stmt);
            $executed++;
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    return $executed;
}

// Handle authenticated download
if (isset($_GET['download'])) {
    $file = basename((string) $_GET['download']);
    if (!preg_match(BACKUP_FILENAME_REGEX, $file)) {
        http_response_code(400);
        exit('Invalid backup filename.');
    }
    $path = STORAGE_BACKUPS_DIR . '/' . $file;
    if (!is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit('Backup file not found.');
    }
    log_activity((int) $admin['id'], 'backup_download', 'backup', null, 'Downloaded backup: ' . $file);
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

// Handle POST actions: create, delete, restore
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_backup') {
        try {
            $sql = generate_sql_backup($pdo);
            $filename = 'backup_' . date('Ymd_His') . '.sql';
            $path = STORAGE_BACKUPS_DIR . '/' . $filename;
            if (file_put_contents($path, $sql, LOCK_EX) === false) {
                throw new RuntimeException('Unable to write backup file to storage/backups/.');
            }
            log_activity((int) $admin['id'], 'backup_create', 'backup', null, 'Created SQL backup: ' . $filename);
            set_flash('success', 'Backup created successfully: ' . $filename);
        } catch (Throwable $e) {
            set_flash('danger', 'Backup failed: ' . $e->getMessage());
        }
        redirect('admin/backup.php');
    }

    if ($action === 'delete_backup') {
        $file = basename((string) ($_POST['filename'] ?? ''));
        if (preg_match(BACKUP_FILENAME_REGEX, $file)) {
            $path = STORAGE_BACKUPS_DIR . '/' . $file;
            if (is_file($path)) {
                @unlink($path);
                log_activity((int) $admin['id'], 'backup_delete', 'backup', null, 'Deleted backup: ' . $file);
                set_flash('success', 'Backup deleted: ' . $file);
            }
        }
        redirect('admin/backup.php');
    }

    if ($action === 'restore_backup') {
        $confirmPhrase = trim((string) ($_POST['confirm_phrase'] ?? ''));
        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        $serverFile = basename((string) ($_POST['server_file'] ?? ''));

        if ($confirmPhrase !== 'RESTORE') {
            set_flash('danger', 'Restore cancelled: You must type RESTORE in uppercase to confirm.');
            redirect('admin/backup.php');
        }

        $stmt = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $admin['id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($adminPassword, (string) $row['password_hash'])) {
            set_flash('danger', 'Restore cancelled: Incorrect administrator password.');
            redirect('admin/backup.php');
        }

        $sqlContent = null;
        $sourceLabel = '';

        if ($serverFile !== '' && preg_match(BACKUP_FILENAME_REGEX, $serverFile)) {
            $path = STORAGE_BACKUPS_DIR . '/' . $serverFile;
            if (!is_file($path)) {
                set_flash('danger', 'Selected server backup file does not exist.');
                redirect('admin/backup.php');
            }
            $sqlContent = file_get_contents($path);
            $sourceLabel = $serverFile;
        } elseif (!empty($_FILES['sql_file']['tmp_name']) && is_uploaded_file($_FILES['sql_file']['tmp_name'])) {
            $origName = (string) ($_FILES['sql_file']['name'] ?? '');
            if (!str_ends_with(strtolower($origName), '.sql')) {
                set_flash('danger', 'Only .sql backup files are accepted.');
                redirect('admin/backup.php');
            }
            if ((int) $_FILES['sql_file']['size'] > 20 * 1024 * 1024) {
                set_flash('danger', 'SQL file exceeds 20 MB limit.');
                redirect('admin/backup.php');
            }
            $sqlContent = file_get_contents($_FILES['sql_file']['tmp_name']);
            $sourceLabel = 'uploaded file (' . basename($origName) . ')';
        } else {
            set_flash('danger', 'Please select a server backup or upload a .sql file.');
            redirect('admin/backup.php');
        }

        if (!is_string($sqlContent) || trim($sqlContent) === '') {
            set_flash('danger', 'Backup file is empty.');
            redirect('admin/backup.php');
        }

        try {
            $count = execute_sql_restore($pdo, $sqlContent);
            log_activity((int) $admin['id'], 'backup_restore', 'backup', null, "Restored database from {$sourceLabel} ({$count} statements)");
            set_flash('success', "Database restored successfully from {$sourceLabel} ({$count} SQL statements executed).");
        } catch (Throwable $e) {
            app_log('error', 'Database restore failed', ['error' => $e->getMessage()]);
            set_flash('danger', 'Restore failed: ' . $e->getMessage());
        }
        redirect('admin/backup.php');
    }
}

// List existing backups in storage/backups/
$backups = [];
if (is_dir(STORAGE_BACKUPS_DIR)) {
    foreach (scandir(STORAGE_BACKUPS_DIR) ?: [] as $entry) {
        if (preg_match(BACKUP_FILENAME_REGEX, $entry)) {
            $full = STORAGE_BACKUPS_DIR . '/' . $entry;
            $backups[] = [
                'name' => $entry,
                'size' => (int) filesize($full),
                'mtime' => (int) filemtime($full),
            ];
        }
    }
    usort($backups, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
}

$pageTitle = 'Backup & Restore';
$activeNav = 'backup';
include __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <!-- Create & History -->
    <div class="col-12 col-xl-7">
        <div class="panel-card card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-database-down me-2 text-primary"></i>Create Database Backup</h2>
                <span class="badge badge-soft-success">Private Storage</span>
            </div>
            <div class="card-body">
                <p class="small text-secondary mb-3">
                    Exports all channels, categories, settings, logs, and administrator accounts into a portable UTF-8 <code>.sql</code> file stored privately in <code>storage/backups/</code> (blocked from public web access).
                </p>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_backup">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-cloud-arrow-down me-1"></i>Generate SQL Backup Now
                    </button>
                </form>
            </div>
        </div>

        <div class="panel-card card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-clock-history me-2 text-info"></i>Backup History</h2>
                <span class="badge badge-soft-secondary"><?= count($backups) ?> file(s)</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($backups)): ?>
                    <div class="p-4 text-center text-secondary small">No backups created yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-iptv table-hover align-middle small">
                            <thead>
                                <tr>
                                    <th>Backup File</th>
                                    <th>Size</th>
                                    <th>Created</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($backups as $b): ?>
                                    <tr>
                                        <td class="font-monospace text-light"><?= e($b['name']) ?></td>
                                        <td class="text-secondary"><?= e(format_bytes($b['size'])) ?></td>
                                        <td class="text-secondary text-nowrap"><?= e(date('M j, Y g:i A', $b['mtime'])) ?></td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= e(url('admin/backup.php?download=' . urlencode($b['name']))) ?>" class="btn btn-sm btn-outline-info" title="Download SQL">
                                                <i class="bi bi-download"></i>
                                            </a>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Delete backup <?= e($b['name']) ?>?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_backup">
                                                <input type="hidden" name="filename" value="<?= e($b['name']) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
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

    <!-- Restore Panel -->
    <div class="col-12 col-xl-5">
        <div class="panel-card card border-danger-subtle">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold text-warning"><i class="bi bi-exclamation-triangle me-2"></i>Restore Database</h2>
            </div>
            <div class="card-body">
                <div class="alert alert-warning small py-2 mb-3">
                    <strong>Warning:</strong> Restoring a backup replaces all current tables and data. Create a fresh backup first!
                </div>

                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="restore_backup">

                    <div class="mb-3">
                        <label for="server_file" class="form-label small fw-medium">Option A: Restore from Server Backup</label>
                        <select class="form-select form-select-sm" id="server_file" name="server_file">
                            <option value="">— Select existing backup —</option>
                            <?php foreach ($backups as $b): ?>
                                <option value="<?= e($b['name']) ?>"><?= e($b['name']) ?> (<?= e(format_bytes($b['size'])) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="sql_file" class="form-label small fw-medium">Option B: Or Upload a <code>.sql</code> File</label>
                        <input type="file" class="form-control form-control-sm" id="sql_file" name="sql_file" accept=".sql">
                    </div>

                    <div class="mb-3">
                        <label for="confirm_phrase" class="form-label small fw-medium">Type <code>RESTORE</code> to confirm <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm font-monospace" id="confirm_phrase" name="confirm_phrase" required placeholder="RESTORE" autocomplete="off">
                    </div>

                    <div class="mb-4">
                        <label for="admin_password" class="form-label small fw-medium">Your Admin Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control form-control-sm" id="admin_password" name="admin_password" required autocomplete="current-password">
                    </div>

                    <button type="submit" class="btn btn-danger btn-sm w-100 fw-medium">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Restore Database Now
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
