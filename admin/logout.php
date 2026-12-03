<?php
/**
 * Admin Logout Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

init_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    logout_admin();
    redirect('admin/login.php');
}

if (is_admin_logged_in()) {
    redirect('admin/index.php');
}

redirect('admin/login.php');
