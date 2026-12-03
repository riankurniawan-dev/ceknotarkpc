<?php
/**
 * Kasir Logout Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

init_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    logout_admin();
    redirect('kasir/login.php');
}

if (is_kasir_logged_in()) {
    redirect('kasir/index.php');
}

redirect('kasir/login.php');
