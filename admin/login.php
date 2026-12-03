<?php
/**
 * Admin Login
 * RK PhoneCare Service Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

init_session();

if (is_admin_logged_in()) {
    redirect('admin/index.php');
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } elseif (attempt_login($username, $password)) {
        flash_set('success', 'Berhasil masuk ke RK PhoneCare Admin.');
        redirect('admin/index.php');
    } else {
        $error = 'Username atau password tidak sesuai.';
    }
}

$settings = get_settings();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin | <?= e($settings['shop_name']) ?></title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/images/logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/admin.css')) ?>">
</head>
<body>
<div class="login-shell">
    <div class="login-card">
        <div class="login-brand">
            <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo RK PhoneCare" width="40" height="40">
            <div>
                <div class="brand-name"><?= e($settings['shop_name']) ?></div>
                <div class="sidebar-brand-sub">Service Center System</div>
            </div>
        </div>

        <h1 class="login-title">Login Admin</h1>
        <p class="login-sub">Masuk untuk mengelola nota service, teknisi, dan pelanggan.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"
                 role="alert"
                 data-swal-alert
                 data-swal-type="error"
                 data-swal-title="Login Gagal"
                 data-swal-text="<?= e($error) ?>">
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('admin/login.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form-group" style="margin-bottom:14px;">
                <label for="username" class="form-label">Username</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    class="form-control"
                    value="<?= e($username) ?>"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>

            <div class="form-group" style="margin-bottom:20px;">
                <label for="password" class="form-label">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="form-control"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button type="submit" class="btn btn-yellow btn-lg" style="width:100%;">MASUK KE DASHBOARD</button>
        </form>

        <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--gray);display:flex;justify-content:space-between;align-items:center;font-size:0.83rem;">
            <a href="<?= e(url('status.php')) ?>" class="text-muted" style="text-decoration:underline;">← Kembali ke Cek Status</a>
            <span class="text-muted">Protected Session</span>
        </div>
    </div>
</div>
<script src="<?= e(asset_url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
