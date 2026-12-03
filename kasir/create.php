<?php
/**
 * Kasir Fast Order Intake (/kasir/create.php)
 * Quickly register incoming unit at cashier desk and print receipt.
 */

declare(strict_types=1);

$kasirPageTitle = 'Terima Unit Baru';
$kasirActiveMenu = 'create';

require_once __DIR__ . '/../includes/auth.php';
$currentKasir = require_kasir();

$pdo = db();
$customers = $pdo->query('SELECT id, name, phone FROM customers ORDER BY name ASC')->fetchAll();
$technicians = $pdo->query("SELECT id, name, skills FROM technicians WHERE status = 'Aktif' ORDER BY name ASC")->fetchAll();

$errors = [];
$form = [
    'customer_mode'          => 'new',
    'customer_name'          => '',
    'customer_phone'         => '',
    'device_brand'           => '',
    'device_model'           => '',
    'device_color'           => '',
    'device_accessories'     => '',
    'service_category'       => 'Hardware',
    'complaint'              => '',
    'technician_id'          => '',
    'estimated_completed_at' => '',
    'estimated_cost'         => '',
    'cost_confirmed'         => '0',
    'payment_status'         => 'Belum Dibayar',
    'payment_method'         => 'Tunai',
    'paid_amount'            => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    foreach ($form as $k => $v) {
        if ($k === 'cost_confirmed') {
            $form[$k] = isset($_POST['cost_confirmed']) ? '1' : '0';
        } else {
            $form[$k] = trim((string)($_POST[$k] ?? ''));
        }
    }

    $customerId = null;
    if ($form['customer_mode'] === 'new') {
        if ($form['customer_name'] === '') {
            $errors[] = 'Nama pelanggan wajib diisi.';
        }
        if (!is_valid_phone($form['customer_phone'])) {
            $errors[] = 'Nomor WhatsApp pelanggan tidak valid (9-15 digit).';
        }
    } else {
        $customerId = validate_id($form['customer_mode']);
        if ($customerId === null) {
            $errors[] = 'Pilihan pelanggan tidak valid.';
        }
    }

    if ($form['device_brand'] === '' || $form['device_model'] === '' || $form['complaint'] === '') {
        $errors[] = 'Merk HP, Model HP, dan Keluhan wajib diisi.';
    }
    if (!in_array($form['service_category'], service_categories(), true)) {
        $form['service_category'] = 'Hardware';
    }
    if (!in_array($form['payment_status'], payment_statuses(), true)) {
        $form['payment_status'] = 'Belum Dibayar';
    }
    if (!in_array($form['payment_method'], payment_methods(), true)) {
        $form['payment_method'] = 'Tunai';
    }
    if ($form['estimated_completed_at'] !== '' && !is_valid_date($form['estimated_completed_at'])) {
        $errors[] = 'Format tanggal estimasi selesai tidak valid.';
    }

    $estCost = ($form['estimated_cost'] !== '' && is_numeric($form['estimated_cost']) && (float)$form['estimated_cost'] >= 0)
        ? (float)$form['estimated_cost']
        : null;
    $paidAmount = ($form['paid_amount'] !== '' && is_numeric($form['paid_amount']) && (float)$form['paid_amount'] >= 0)
        ? (float)$form['paid_amount']
        : 0.0;
    $techId = $form['technician_id'] !== '' ? validate_id($form['technician_id']) : null;

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            if ($form['customer_mode'] === 'new') {
                $normPhone = normalize_phone($form['customer_phone']);
                $cStmt = $pdo->prepare('INSERT INTO customers (name, phone) VALUES (:name, :phone)');
                $cStmt->execute(['name' => $form['customer_name'], 'phone' => $normPhone]);
                $customerId = (int)$pdo->lastInsertId();
            }

            $now = date('Y-m-d H:i:s');
            $tempInv = 'TEMP-' . bin2hex(random_bytes(6));

            $oStmt = $pdo->prepare(
                'INSERT INTO service_orders (
                    invoice_number, customer_id, technician_id,
                    device_brand, device_model, device_color, device_accessories,
                    service_category, complaint,
                    estimated_cost, cost_confirmed,
                    service_status, payment_status, payment_method, paid_amount,
                    received_at, estimated_completed_at
                 ) VALUES (
                    :inv, :cid, :tid,
                    :brand, :model, :color, :acc,
                    :cat, :complaint,
                    :est, :conf,
                    :sstatus, :pstatus, :pmethod, :paid,
                    :rec, :est_done
                 )'
            );
            $oStmt->execute([
                'inv'       => $tempInv,
                'cid'       => $customerId,
                'tid'       => $techId,
                'brand'     => $form['device_brand'],
                'model'     => $form['device_model'],
                'color'     => $form['device_color'] !== '' ? $form['device_color'] : null,
                'acc'       => $form['device_accessories'] !== '' ? $form['device_accessories'] : null,
                'cat'       => $form['service_category'],
                'complaint' => $form['complaint'],
                'est'       => $estCost,
                'conf'      => $form['cost_confirmed'] === '1' ? 1 : 0,
                'sstatus'   => 'Menunggu Diagnosa',
                'pstatus'   => $form['payment_status'],
                'pmethod'   => $form['payment_method'],
                'paid'      => $paidAmount,
                'rec'       => $now,
                'est_done'  => $form['estimated_completed_at'] !== '' ? $form['estimated_completed_at'] : null,
            ]);

            $newId = (int)$pdo->lastInsertId();
            $invoiceNumber = generate_next_invoice_number($pdo, $form['device_brand'], get_setting('invoice_prefix', 'RKPC'));

            $upd = $pdo->prepare('UPDATE service_orders SET invoice_number = :inv WHERE id = :id');
            $upd->execute(['inv' => $invoiceNumber, 'id' => $newId]);

            $tl = $pdo->prepare(
                'INSERT INTO service_timeline (service_order_id, status, description, created_at) VALUES (:oid, :st, :desc, :dt)'
            );
            $tl->execute([
                'oid'  => $newId,
                'st'   => 'Unit Diterima',
                'desc' => "Unit {$form['device_brand']} {$form['device_model']} diterima oleh kasir.",
                'dt'   => $now,
            ]);

            $pdo->commit();
            flash_set('success', "Nota {$invoiceNumber} berhasil dibuat di kasir.");
            redirect('kasir/receipt.php?id=' . $newId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[RK PhoneCare Kasir Create Error] ' . $e->getMessage());
            $errors[] = 'Gagal membuat nota service.';
        }
    }
}

require_once __DIR__ . '/../includes/kasir-header.php';
?>

<div class="panel-card">
    <div class="panel-card-header">
        <h2 class="panel-title">Terima Unit Service Baru (Meja Kasir)</h2>
        <a href="<?= e(url('kasir/index.php')) ?>" class="btn btn-outline btn-xs">← Kembali ke Antrean</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error"
             style="flex-direction:column;align-items:flex-start;gap:4px;"
             data-swal-alert
             data-swal-type="error"
             data-swal-title="Periksa Input Kasir"
             data-swal-text="<?= e(implode("\n", $errors)) ?>">
            <?php foreach ($errors as $err): ?>
                <div>• <?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('kasir/create.php')) ?>" data-dp-calc>
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="section-divider">Data Pelanggan</div>
            <div class="form-group is-full">
                <label for="existingCustomerSelect" class="form-label">Pelanggan</label>
                <select id="existingCustomerSelect" name="customer_mode" class="form-control">
                    <option value="new" <?= $form['customer_mode'] === 'new' ? 'selected' : '' ?>>+ Pelanggan Baru</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $form['customer_mode'] === (string)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?> (<?= e($c['phone']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div id="newCustomerFields" class="form-grid" style="margin-top:12px;">
            <div class="form-group">
                <label for="customerNameInput" class="form-label">Nama Pelanggan <span class="req">*</span></label>
                <input type="text" id="customerNameInput" name="customer_name" class="form-control" value="<?= e($form['customer_name']) ?>" placeholder="Nama pelanggan">
            </div>
            <div class="form-group">
                <label for="customerPhoneInput" class="form-label">No. WhatsApp <span class="req">*</span></label>
                <input type="tel" id="customerPhoneInput" name="customer_phone" class="form-control mono" value="<?= e($form['customer_phone']) ?>" placeholder="082396024774">
            </div>
        </div>

        <div class="form-grid">
            <div class="section-divider">Perangkat &amp; Pembayaran Awal</div>

            <div class="form-group">
                <label for="kBrand" class="form-label">Merk HP <span class="req">*</span></label>
                <input type="text" id="kBrand" name="device_brand" class="form-control" data-brand-combo value="<?= e($form['device_brand']) ?>" required placeholder="Pilih atau ketik merk HP (misal: Samsung)">
            </div>
            <div class="form-group">
                <label for="kModel" class="form-label">Model HP <span class="req">*</span></label>
                <input type="text" id="kModel" name="device_model" class="form-control" data-model-combo value="<?= e($form['device_model']) ?>" required placeholder="Pilih atau ketik tipe HP (misal: A52)">
            </div>
            <div class="form-group">
                <label for="kColor" class="form-label">Warna</label>
                <input type="text" id="kColor" name="device_color" class="form-control" value="<?= e($form['device_color']) ?>">
            </div>
            <div class="form-group">
                <label for="kAcc" class="form-label">Kelengkapan</label>
                <input type="text" id="kAcc" name="device_accessories" class="form-control" value="<?= e($form['device_accessories']) ?>" placeholder="Unit HP + Softcase">
            </div>
            <div class="form-group">
                <label for="kCat" class="form-label">Kategori</label>
                <select id="kCat" name="service_category" class="form-control">
                    <?php foreach (service_categories() as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $form['service_category'] === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="kTech" class="form-label">Teknisi</label>
                <select id="kTech" name="technician_id" class="form-control">
                    <option value="">-- Belum Ditentukan --</option>
                    <?php foreach ($technicians as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= $form['technician_id'] === (string)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group is-full">
                <label for="kComp" class="form-label">Keluhan <span class="req">*</span></label>
                <textarea id="kComp" name="complaint" class="form-control" required placeholder="Keluhan utama perangkat"><?= e($form['complaint']) ?></textarea>
            </div>
            <div class="form-group">
                <label for="kEstDate" class="form-label">Estimasi Selesai</label>
                <input type="date" id="kEstDate" name="estimated_completed_at" class="form-control" value="<?= e($form['estimated_completed_at']) ?>">
            </div>
            <div class="form-group">
                <label for="kEstCost" class="form-label">Estimasi Biaya Utama (Rp)</label>
                <input type="number" id="kEstCost" name="estimated_cost" class="form-control mono" data-dp-est min="0" step="1000" value="<?= e($form['estimated_cost']) ?>">
                <label class="form-check" style="margin-top:4px;">
                    <input type="checkbox" name="cost_confirmed" value="1" <?= $form['cost_confirmed'] === '1' ? 'checked' : '' ?>>
                    <span>Tampilkan biaya ke pelanggan</span>
                </label>
            </div>
            <div class="form-group">
                <label for="kPayStatus" class="form-label">Pembayaran Awal</label>
                <select id="kPayStatus" name="payment_status" class="form-control" data-dp-status>
                    <?php foreach (payment_statuses() as $ps): ?>
                        <option value="<?= e($ps) ?>" <?= $form['payment_status'] === $ps ? 'selected' : '' ?>><?= e($ps) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="kPayMethod" class="form-label">Metode &amp; Nominal DP/Bayar (Rp)</label>
                <div style="display:flex;gap:8px;">
                    <select id="kPayMethod" name="payment_method" class="form-control" style="max-width:150px;">
                        <?php foreach (payment_methods() as $pm): ?>
                            <option value="<?= e($pm) ?>" <?= $form['payment_method'] === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="paid_amount" class="form-control mono" data-dp-paid min="0" step="1000" value="<?= e($form['paid_amount']) ?>" placeholder="0">
                </div>
            </div>
            <div class="form-group is-full">
                <div class="finance-box" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
                    <div>
                        <div class="info-label">Total Estimasi</div>
                        <div class="mono" style="font-weight:700;" data-dp-total>Belum ditentukan</div>
                    </div>
                    <div>
                        <div class="info-label">DP / Dibayar</div>
                        <div class="mono" style="font-weight:700;" data-dp-paid-display>Rp 0</div>
                    </div>
                    <div>
                        <div class="info-label">Sisa Pembayaran</div>
                        <div class="finance-amount mono" style="font-size:1.15rem;margin-top:2px;" data-dp-remaining>Rp 0</div>
                    </div>
                </div>
            </div>
            <div class="form-group is-full">
                <div class="form-actions">
                    <button type="submit"
                            class="btn btn-yellow btn-lg"
                            data-confirm="Simpan nota baru dan buka halaman cetak struk?"
                            data-confirm-title="Terima Unit Baru"
                            data-confirm-btn="Ya, Simpan &amp; Cetak">Simpan Nota &amp; Cetak Struk</button>
                    <a href="<?= e(url('kasir/index.php')) ?>" class="btn btn-outline btn-lg">Batal</a>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
window.RK_DB_DEVICE_MODELS = <?= json_encode(get_existing_device_catalog(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<?php require_once __DIR__ . '/../includes/kasir-footer.php'; ?>
