<?php
/**
 * Admin Layout Header (Sidebar + Topbar)
 * RK PhoneCare Service Management
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$currentAdmin = require_admin();
$settings = get_settings();
$adminPageTitle = $adminPageTitle ?? 'Dashboard';
$adminActiveMenu = $adminActiveMenu ?? 'dashboard';
$flash = flash_get();

$navItems = [
    ['key' => 'dashboard',   'label' => 'Dashboard',    'href' => 'admin/index.php',       'icon' => '■'],
    ['key' => 'orders',      'label' => 'Nota Service', 'href' => 'admin/orders.php',      'icon' => '▤'],
    ['key' => 'kasir',       'label' => 'Kasir',        'href' => 'kasir/index.php',       'icon' => '▣'],
    ['key' => 'customers',   'label' => 'Pelanggan',    'href' => 'admin/customers.php',   'icon' => '◈'],
    ['key' => 'inventory',   'label' => 'Inventori Stok', 'href' => 'admin/inventory.php', 'icon' => '▦'],
    ['key' => 'technicians', 'label' => 'Teknisi',      'href' => 'admin/technicians.php', 'icon' => '⚙'],
    ['key' => 'reports',     'label' => 'Laporan',      'href' => 'admin/reports.php',     'icon' => '▥'],
    ['key' => 'settings',    'label' => 'Pengaturan',   'href' => 'admin/settings.php',    'icon' => '☰'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($adminPageTitle) ?> | RK PhoneCare Admin</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/images/logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/admin.css')) ?>">
</head>
<body class="admin-body">
<div class="admin-layout">
    <div class="admin-drawer-backdrop" id="adminDrawerBackdrop"></div>

    <aside class="admin-sidebar" id="adminSidebar" aria-label="Menu Admin">
        <div class="sidebar-brand">
            <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo RK PhoneCare" width="34" height="34" loading="lazy">
            <div>
                <div class="sidebar-brand-title"><?= e($settings['shop_name']) ?></div>
                <div class="sidebar-brand-sub">Admin Panel</div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e(url($item['href'])) ?>" class="sidebar-link <?= $adminActiveMenu === $item['key'] ? 'is-active' : '' ?>">
                    <span class="sidebar-icon" aria-hidden="true"><?= $item['icon'] ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <form method="post" action="<?= e(url('admin/logout.php')) ?>">
                <?= csrf_field() ?>
                <button type="submit"
                        class="sidebar-link sidebar-logout-btn"
                        data-confirm="Apakah Anda yakin ingin keluar dari sesi Admin?"
                        data-confirm-title="Konfirmasi Logout"
                        data-confirm-btn="Ya, Logout"
                        data-confirm-variant="danger">
                    <span class="sidebar-icon" aria-hidden="true">⎋</span>
                    <span>Logout</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="admin-main-wrap">
        <header class="admin-topbar">
            <div class="topbar-left">
                <button type="button" class="drawer-toggle-btn" id="adminSidebarToggle" aria-label="Buka menu sidebar">
                    <span>☰</span>
                    <span>RK PHONECARE</span>
                </button>
                <h1 class="topbar-title"><?= e($adminPageTitle) ?></h1>
            </div>

            <div class="topbar-right">
                <span class="topbar-greeting">Selamat datang, <strong><?= e($currentAdmin['name']) ?></strong></span>
                <a href="<?= e(url('status.php')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">Portal Pelanggan</a>
                <a href="<?= e(url('admin/order-create.php')) ?>" class="btn btn-yellow btn-sm">+ Nota Baru</a>
            </div>
        </header>

        <main class="admin-content">
            <?php if ($flash): ?>
                <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>"
                     role="status"
                     data-swal-alert
                     data-swal-type="<?= e($flash['type']) ?>"
                     data-swal-title="<?= $flash['type'] === 'error' ? 'Gagal / Perhatian' : 'Berhasil' ?>"
                     data-swal-text="<?= e($flash['message']) ?>">
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>
