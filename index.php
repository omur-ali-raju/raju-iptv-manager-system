<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

send_security_headers();

if (!is_database_installed() || !has_any_admin()) {
    redirect('admin/setup.php');
}

if (current_admin() !== null) {
    redirect('admin/dashboard.php');
}

redirect('admin/login.php');
