<?php
/**
 * Admin Settings & Password Management (Pengaturan)
 */

declare(strict_types=1);

$adminPageTitle = 'Pengaturan';
$adminActiveMenu = 'settings';

require_once __DIR__ . '/../includes/auth.php';
$currentAdmin = require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_shop') {
        $shopName = trim((string)($_POST['shop_name'] ?? ''));
        $shopTagline = trim((string)($_POST['shop_tagline'] ?? ''));
        $waNumber = trim((string)($_POST['whatsapp_number'] ?? ''));
        $shopAddress = trim((string)($_POST['shop_address'] ?? ''));
        $opHours = trim((string)($_POST['operating_hours'] ?? ''));
        $invPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string)($_POST['invoice_prefix'] ?? 'RKPC'))) ?: 'RKPC');

        if ($shopName === '' || !is_valid_phone($waNumber)) {
            flash_set('error', 'Nama toko wajib diisi dan nomor WhatsApp harus valid.');
            redirect('admin/settings.php');
        }

        $items = [
            'shop_name'       => $shopName,
            'shop_tagline'    => $shopTagline,
            'whatsapp_number' => whatsapp_intl_phone($waNumber),
            'shop_address'    => $shopAddress,
            'operating_hours' => $opHours,
            'invoice_prefix'  => $invPrefix,
        ];

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            foreach ($items as $k => $v) {
                $stmt->execute(['k' => $k, 'v' => $v]);
            }
            flash_set('success', 'Pengaturan toko berhasil disimpan.');
        } catch (Throwable $e) {
            error_log('[RK PhoneCare Settings Save Error] ' . $e->getMessage());
            flash_set('error', 'Gagal menyimpan pengaturan.');
        }
        redirect('admin/settings.php');
    } elseif ($action === 'change_password') {
        $currentPass = (string)($_POST['current_password'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');

        if ($currentPass === '' || strlen($newPass) < 6) {
            flash_set('error', 'Password lama wajib diisi dan password baru minimal 6 karakter.');
            redirect('admin/settings.php');
        }
        if ($newPass !== $confirmPass) {
            flash_set('error', 'Konfirmasi password baru tidak cocok.');
            redirect('admin/settings.php');
        }

        try {
            $uStmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
            $uStmt->execute(['id' => $currentAdmin['id']]);
            $userRow = $uStmt->fetch();

            if (!$userRow || !password_verify($currentPass, (string)$userRow['password'])) {
                flash_set('error', 'Password lama tidak sesuai.');
                redirect('admin/settings.php');
            }

            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE users SET password = :hash WHERE id = :id');
            $upd->execute(['hash' => $newHash, 'id' => $currentAdmin['id']]);

            flash_set('success', 'Password akun admin berhasil diperbarui.');
        } catch (Throwable $e) {
            error_log('[RK PhoneCare Password Change Error] ' . $e->getMessage());
            flash_set('error', 'Gagal mengubah password.');
        }
        redirect('admin/settings.php');
    }
}

$settings = get_settings();

require_once __DIR__ . '/../includes/admin-header.php';
?>

<div class="admin-grid-equal">
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Pengaturan Service Center</h2>
        </div>

        <form method="post" action="<?= e(url('admin/settings.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_shop">

            <div class="form-group" style="margin-bottom:14px;">
                <label for="shopName" class="form-label">Nama Brand / Counter</label>
                <input type="text" id="shopName" name="shop_name" class="form-control" value="<?= e($settings['shop_name']) ?>" required>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="shopTagline" class="form-label">Tagline Header</label>
                <input type="text" id="shopTagline" name="shop_tagline" class="form-control" value="<?= e($settings['shop_tagline']) ?>">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="waNumber" class="form-label">Nomor WhatsApp CTA (Format 628...)</label>
                <input type="text" id="waNumber" name="whatsapp_number" class="form-control mono" value="<?= e($settings['whatsapp_number']) ?>" required>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="shopAddress" class="form-label">Alamat Counter</label>
                <input type="text" id="shopAddress" name="shop_address" class="form-control" value="<?= e($settings['shop_address']) ?>">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="opHours" class="form-label">Jam Operasional</label>
                <input type="text" id="opHours" name="operating_hours" class="form-control" value="<?= e($settings['operating_hours']) ?>">
            </div>

            <div class="form-group" style="margin-bottom:18px;">
                <label for="invPrefix" class="form-label">Prefix Nomor Nota</label>
                <input type="text" id="invPrefix" name="invoice_prefix" class="form-control mono" maxlength="10" value="<?= e($settings['invoice_prefix']) ?>" required>
            </div>

            <button type="submit"
                    class="btn btn-yellow"
                    style="width:100%;"
                    data-confirm="Simpan perubahan pengaturan toko dan WhatsApp?"
                    data-confirm-title="Simpan Pengaturan"
                    data-confirm-btn="Ya, Simpan">Simpan Pengaturan</button>
        </form>
    </section>

    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Keamanan Akun Admin</h2>
            <span class="badge badge-gray"><?= e($currentAdmin['username']) ?></span>
        </div>

        <form method="post" action="<?= e(url('admin/settings.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-group" style="margin-bottom:14px;">
                <label for="currPass" class="form-label">Password Lama</label>
                <input type="password" id="currPass" name="current_password" class="form-control" autocomplete="current-password" required>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="newPass" class="form-label">Password Baru (Min. 6 karakter)</label>
                <input type="password" id="newPass" name="new_password" class="form-control" autocomplete="new-password" minlength="6" required>
            </div>

            <div class="form-group" style="margin-bottom:18px;">
                <label for="confPass" class="form-label">Konfirmasi Password Baru</label>
                <input type="password" id="confPass" name="confirm_password" class="form-control" autocomplete="new-password" minlength="6" required>
            </div>

            <button type="submit"
                    class="btn btn-outline"
                    style="width:100%;"
                    data-confirm="Yakin ingin mengubah password akun admin sekarang?"
                    data-confirm-title="Ubah Password Admin"
                    data-confirm-btn="Ya, Ubah Password"
                    data-confirm-variant="warning">Ubah Password Admin</button>
        </form>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
