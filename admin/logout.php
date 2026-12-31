<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

send_security_headers();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    logout_admin(true);
    set_flash('success', 'You have been signed out safely.');
    redirect('admin/login.php');
}

// Reject GET logout to prevent CSRF logout attacks; redirect safely
redirect('admin/dashboard.php');
