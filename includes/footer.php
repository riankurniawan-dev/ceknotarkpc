<?php
/**
 * Customer Portal Shared Footer
 * RK PhoneCare Service Status
 */

declare(strict_types=1);

$settings = get_settings();
?>
</main>
<footer class="site-footer" id="kontak">
    <div class="container footer-grid">
        <div class="footer-brand">
            <div class="footer-title"><?= e($settings['shop_name']) ?></div>
            <p class="footer-tagline"><?= e($settings['shop_tagline']) ?></p>
            <p class="footer-meta"><?= e($settings['shop_address']) ?></p>
            <p class="footer-meta">Jam Operasional: <?= e($settings['operating_hours']) ?></p>
        </div>

        <div class="footer-links-col">
            <div class="footer-heading">Portal Pelanggan</div>
            <ul class="footer-list">
                <li><a href="<?= e(url('status.php')) ?>#cek-status">Cek Status Nota</a></li>
                <li><a href="<?= e(url('status.php')) ?>#layanan">Layanan Perbaikan</a></li>
                <li><a href="<?= e(build_whatsapp_url()) ?>" target="_blank" rel="noopener noreferrer">Hubungi WhatsApp (+<?= e(whatsapp_intl_phone($settings['whatsapp_number'])) ?>)</a></li>
            </ul>
        </div>

        <div class="footer-links-col">
            <div class="footer-heading">Sistem Internal</div>
            <ul class="footer-list">
                <li><a href="<?= e(url('kasir/login.php')) ?>">Login Kasir</a></li>
                <li><a href="<?= e(url('admin/login.php')) ?>">Login Admin / Teknisi</a></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container footer-bottom-inner">
            <span>&copy; <?= date('Y') ?> <?= e($settings['shop_name']) ?>. Service Center Management System.</span>
            <span>Black • Gray • White • Yellow</span>
        </div>
    </div>
</footer>
<script src="<?= e(asset_url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
