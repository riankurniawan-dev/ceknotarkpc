<?php
/**
 * Customer Portal Shared Header
 * RK PhoneCare Service Status
 */

declare(strict_types=1);

$settings = get_settings();
$pageTitle = $pageTitle ?? 'Cek Status Service | RK PhoneCare';
$pageDescription = $pageDescription ?? 'Cek status perbaikan HP Anda dengan cepat melalui RK PhoneCare.';
$activeNav = $activeNav ?? 'status';
$waHeaderUrl = build_whatsapp_url();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="theme-color" content="#0A0A0A">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/images/logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a href="<?= e(url('status.php')) ?>" class="brand-link" aria-label="RK PhoneCare Beranda">
            <img src="<?= e(url('assets/images/logo.svg')) ?>" alt="Logo RK PhoneCare" class="brand-logo" width="38" height="38" loading="lazy">
            <div class="brand-text">
                <span class="brand-name"><?= e($settings['shop_name']) ?></span>
                <span class="brand-sub"><?= e($settings['shop_tagline']) ?></span>
            </div>
        </a>

        <button type="button" class="nav-toggle" id="publicNavToggle" aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="publicNav">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <nav class="site-nav" id="publicNav" aria-label="Navigasi Utama">
            <a href="<?= e(url('status.php')) ?>#cek-status" class="nav-link <?= $activeNav === 'status' ? 'is-active' : '' ?>">Cek Status</a>
            <a href="<?= e(url('status.php')) ?>#layanan" class="nav-link">Layanan</a>
            <a href="<?= e(url('status.php')) ?>#kontak" class="nav-link">Kontak</a>
            <a href="<?= e($waHeaderUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-yellow btn-sm nav-wa">
                WhatsApp
            </a>
        </nav>
    </div>
</header>
<main class="site-main">
