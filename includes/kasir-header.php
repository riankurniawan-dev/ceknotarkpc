<?php
/**
 * Kasir Layout Header
 * RK PhoneCare Cashier Portal (/kasir)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$currentKasir = require_kasir();
$settings = get_settings();
$kasirPageTitle = $kasirPageTitle ?? 'Kasir';
$kasirActiveMenu = $kasirActiveMenu ?? 'pos';
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($kasirPageTitle) ?> | RK PhoneCare Kasir</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/images/logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/admin.css')) ?>">
</head>
<body class="admin-body">
<div class="admin-layout">
    <div class="admin-drawer-backdrop" id="adminDrawerBackdrop"></div>

    <aside class="admin-sidebar" id="adminSidebar" aria-label="Menu Kasir">
        <div class="sidebar-brand">
            <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo RK PhoneCare" width="34" height="34" loading="lazy">
            <div>
                <div class="sidebar-brand-title"><?= e($settings['shop_name']) ?></div>
                <div class="sidebar-brand-sub">Portal Kasir</div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a href="<?= e(url('kasir/index.php')) ?>" class="sidebar-link <?= $kasirActiveMenu === 'pos' ? 'is-active' : '' ?>">
                <span class="sidebar-icon" aria-hidden="true">■</span>
                <span>Antrean &amp; Kasir</span>
            </a>
            <a href="<?= e(url('kasir/create.php')) ?>" class="sidebar-link <?= $kasirActiveMenu === 'create' ? 'is-active' : '' ?>">
                <span class="sidebar-icon" aria-hidden="true">+</span>
                <span>Terima Unit Baru</span>
            </a>
            <a href="<?= e(url('status.php')) ?>" target="_blank" rel="noopener noreferrer" class="sidebar-link">
                <span class="sidebar-icon" aria-hidden="true">◈</span>
                <span>Portal Pelanggan</span>
            </a>
            <?php if ($currentKasir['role'] === 'admin'): ?>
                <a href="<?= e(url('admin/index.php')) ?>" class="sidebar-link">
                    <span class="sidebar-icon" aria-hidden="true">⚙</span>
                    <span>Panel Admin</span>
                </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <form method="post" action="<?= e(url('kasir/logout.php')) ?>">
                <?= csrf_field() ?>
                <button type="submit"
                        class="sidebar-link sidebar-logout-btn"
                        data-confirm="Apakah Anda yakin ingin keluar dari sesi Kasir?"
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
                <button type="button" class="drawer-toggle-btn" id="adminSidebarToggle" aria-label="Buka menu kasir">
                    <span>☰</span>
                    <span>KASIR</span>
                </button>
                <h1 class="topbar-title"><?= e($kasirPageTitle) ?></h1>
            </div>

            <div class="topbar-right">
                <span class="topbar-greeting">Kasir: <strong><?= e($currentKasir['name']) ?></strong></span>
                <a href="<?= e(url('kasir/create.php')) ?>" class="btn btn-yellow btn-sm">+ Terima Unit</a>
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
