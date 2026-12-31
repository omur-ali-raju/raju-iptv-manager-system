<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

send_security_headers();

if (current_admin() !== null) {
    redirect('admin/dashboard.php');
}

redirect('admin/login.php');
