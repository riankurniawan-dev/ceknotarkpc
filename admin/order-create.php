<?php
/**
 * Admin Create Service Order (Buat Nota Baru)
 * Generates unique RKPC-YYYY-XXXX using database AUTO_INCREMENT ID.
 */

declare(strict_types=1);

$adminPageTitle = 'Buat Nota Baru';
$adminActiveMenu = 'orders';

require_once __DIR__ . '/../includes/auth.php';
$currentAdmin = require_admin();

$pdo = db();
$customers = $pdo->query('SELECT id, name, phone FROM customers ORDER BY name ASC')->fetchAll();
$technicians = $pdo->query("SELECT id, name, skills FROM technicians WHERE status = 'Aktif' ORDER BY name ASC")->fetchAll();

$errors = [];
$preselectCustomer = $_GET['customer_id'] ?? 'new';
$form = [
    'customer_mode'          => validate_id($preselectCustomer) ? (string)$preselectCustomer : 'new',
    'customer_name'          => '',
    'customer_phone'         => '',
    'customer_address'       => '',
    'device_brand'           => '',
    'device_model'           => '',
    'imei'                   => '',
    'device_color'           => '',
    'device_accessories'     => '',
    'device_condition'       => '',
    'service_category'       => 'Hardware',
    'complaint'              => '',
    'diagnosis'              => '',
    'technician_id'          => '',
    'estimated_completed_at' => '',
    'estimated_cost'         => '',
    'cost_confirmed'         => '0',
    'service_status'         => 'Menunggu Diagnosa',
    'payment_status'         => 'Belum Dibayar',
    'payment_method'         => 'Tunai',
    'paid_amount'            => '0',
    'technician_note'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    foreach ($form as $key => $val) {
        if ($key === 'cost_confirmed') {
            $form[$key] = isset($_POST['cost_confirmed']) ? '1' : '0';
        } else {
            $form[$key] = trim((string)($_POST[$key] ?? ''));
        }
    }

    // Validate customer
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

    // Validate device & service
    if ($form['device_brand'] === '') {
        $errors[] = 'Merk perangkat wajib diisi.';
    }
    if ($form['device_model'] === '') {
        $errors[] = 'Model / tipe perangkat wajib diisi.';
    }
    if (!in_array($form['service_category'], service_categories(), true)) {
        $form['service_category'] = 'Hardware';
    }
    if ($form['complaint'] === '') {
        $errors[] = 'Keluhan wajib diisi.';
    }
    if (!in_array($form['service_status'], service_statuses(), true)) {
        $errors[] = 'Status service tidak valid.';
    }
    if (!in_array($form['payment_status'], payment_statuses(), true)) {
        $errors[] = 'Status pembayaran tidak valid.';
    }
    if (!in_array($form['payment_method'], payment_methods(), true)) {
        $form['payment_method'] = 'Tunai';
    }
    if ($form['estimated_completed_at'] !== '' && !is_valid_date($form['estimated_completed_at'])) {
        $errors[] = 'Format tanggal estimasi selesai tidak valid.';
    }

    $techId = $form['technician_id'] !== '' ? validate_id($form['technician_id']) : null;
    $estCost = null;
    if ($form['estimated_cost'] !== '') {
        $cleanCost = str_replace(['.', ',', ' '], ['', '.', ''], $form['estimated_cost']);
        if (!is_numeric($cleanCost) || (float)$cleanCost < 0) {
            $errors[] = 'Estimasi biaya harus berupa angka positif.';
        } else {
            $estCost = (float)$cleanCost;
        }
    }

    $paidAmount = 0.0;
    if ($form['paid_amount'] !== '') {
        $cleanPaid = str_replace(['.', ',', ' '], ['', '.', ''], $form['paid_amount']);
        if (!is_numeric($cleanPaid) || (float)$cleanPaid < 0) {
            $errors[] = 'Nominal DP / dibayar harus berupa angka non-negatif.';
        } else {
            $paidAmount = (float)$cleanPaid;
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Create or reuse customer
            if ($form['customer_mode'] === 'new') {
                $normPhone = normalize_phone($form['customer_phone']);
                $custStmt = $pdo->prepare('INSERT INTO customers (name, phone, address) VALUES (:name, :phone, :address)');
                $custStmt->execute([
                    'name'    => $form['customer_name'],
                    'phone'   => $normPhone,
                    'address' => $form['customer_address'] !== '' ? $form['customer_address'] : null,
                ]);
                $customerId = (int)$pdo->lastInsertId();
            }

            $tempInvoice = 'TEMP-' . bin2hex(random_bytes(6));
            $now = date('Y-m-d H:i:s');
            $completedAt = in_array($form['service_status'], ['Selesai', 'Siap Diambil', 'Sudah Diambil'], true) ? $now : null;
            $pickedUpAt = $form['service_status'] === 'Sudah Diambil' ? $now : null;

            $orderStmt = $pdo->prepare(
                'INSERT INTO service_orders (
                    invoice_number, customer_id, technician_id,
                    device_brand, device_model, imei, device_color, device_accessories, device_condition,
                    service_category, complaint, diagnosis,
                    estimated_cost, final_cost, cost_confirmed,
                    service_status, payment_status, payment_method, paid_amount,
                    received_at, estimated_completed_at, completed_at, picked_up_at
                 ) VALUES (
                    :invoice_number, :customer_id, :technician_id,
                    :device_brand, :device_model, :imei, :device_color, :device_accessories, :device_condition,
                    :service_category, :complaint, :diagnosis,
                    :estimated_cost, :final_cost, :cost_confirmed,
                    :service_status, :payment_status, :payment_method, :paid_amount,
                    :received_at, :estimated_completed_at, :completed_at, :picked_up_at
                 )'
            );

            $orderStmt->execute([
                'invoice_number'         => $tempInvoice,
                'customer_id'            => $customerId,
                'technician_id'          => $techId,
                'device_brand'           => $form['device_brand'],
                'device_model'           => $form['device_model'],
                'imei'                   => $form['imei'] !== '' ? $form['imei'] : null,
                'device_color'           => $form['device_color'] !== '' ? $form['device_color'] : null,
                'device_accessories'     => $form['device_accessories'] !== '' ? $form['device_accessories'] : null,
                'device_condition'       => $form['device_condition'] !== '' ? $form['device_condition'] : null,
                'service_category'       => $form['service_category'],
                'complaint'              => $form['complaint'],
                'diagnosis'              => $form['diagnosis'] !== '' ? $form['diagnosis'] : null,
                'estimated_cost'         => $estCost,
                'final_cost'             => null,
                'cost_confirmed'         => $form['cost_confirmed'] === '1' ? 1 : 0,
                'service_status'         => $form['service_status'],
                'payment_status'         => $form['payment_status'],
                'payment_method'         => $form['payment_method'],
                'paid_amount'            => $paidAmount,
                'received_at'            => $now,
                'estimated_completed_at' => $form['estimated_completed_at'] !== '' ? $form['estimated_completed_at'] : null,
                'completed_at'           => $completedAt,
                'picked_up_at'           => $pickedUpAt,
            ]);

            $newOrderId = (int)$pdo->lastInsertId();
            $prefix = get_setting('invoice_prefix', 'RKPC');
            $invoiceNumber = generate_next_invoice_number($pdo, $form['device_brand'], $prefix);

            $updStmt = $pdo->prepare('UPDATE service_orders SET invoice_number = :inv WHERE id = :id');
            $updStmt->execute([
                'inv' => $invoiceNumber,
                'id'  => $newOrderId,
            ]);

            // Initial timeline entry
            $tlStmt = $pdo->prepare(
                'INSERT INTO service_timeline (service_order_id, status, description, created_at)
                 VALUES (:order_id, :status, :description, :created_at)'
            );
            $tlStmt->execute([
                'order_id'    => $newOrderId,
                'status'      => 'Unit Diterima',
                'description' => 'Unit ' . $form['device_brand'] . ' ' . $form['device_model'] . ' diterima dengan status awal: ' . $form['service_status'] . '.',
                'created_at'  => $now,
            ]);

            if ($form['service_status'] !== 'Menunggu Diagnosa') {
                $tlStmt->execute([
                    'order_id'    => $newOrderId,
                    'status'      => $form['service_status'],
                    'description' => 'Status awal ditetapkan ke ' . $form['service_status'] . '.',
                    'created_at'  => $now,
                ]);
            }

            // Optional technician note
            if ($form['technician_note'] !== '') {
                $noteStmt = $pdo->prepare(
                    'INSERT INTO service_notes (service_order_id, note) VALUES (:order_id, :note)'
                );
                $noteStmt->execute([
                    'order_id' => $newOrderId,
                    'note'     => $form['technician_note'],
                ]);
            }

            $pdo->commit();
            flash_set('success', "Nota service {$invoiceNumber} berhasil dibuat.");
            redirect('admin/order-detail.php?id=' . $newOrderId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[RK PhoneCare Order Create Error] ' . $e->getMessage());
            $errors[] = 'Gagal menyimpan nota service. Silakan periksa input dan coba lagi.';
        }
    }
}

require_once __DIR__ . '/../includes/admin-header.php';
?>

<div class="panel-card">
    <div class="panel-card-header">
        <h2 class="panel-title">Buat Nota Service Baru</h2>
        <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline btn-xs">← Kembali ke Daftar</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error"
             style="flex-direction:column;align-items:flex-start;gap:4px;"
             data-swal-alert
             data-swal-type="error"
             data-swal-title="Periksa Input Nota"
             data-swal-text="<?= e(implode("\n", $errors)) ?>">
            <?php foreach ($errors as $err): ?>
                <div>• <?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('admin/order-create.php')) ?>" data-dp-calc>
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="section-divider">Data Pelanggan</div>

            <div class="form-group is-full">
                <label for="existingCustomerSelect" class="form-label">Pilih Pelanggan</label>
                <select id="existingCustomerSelect" name="customer_mode" class="form-control">
                    <option value="new" <?= $form['customer_mode'] === 'new' ? 'selected' : '' ?>>+ Tambah Pelanggan Baru</option>
                    <?php foreach ($customers as $cust): ?>
                        <option value="<?= (int)$cust['id'] ?>" <?= $form['customer_mode'] === (string)$cust['id'] ? 'selected' : '' ?>>
                            <?= e($cust['name']) ?> (<?= e($cust['phone']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div id="newCustomerFields" class="form-grid" style="margin-top:14px;">
            <div class="form-group">
                <label for="customerNameInput" class="form-label">Nama Pelanggan <span class="req">*</span></label>
                <input type="text" id="customerNameInput" name="customer_name" class="form-control" value="<?= e($form['customer_name']) ?>" placeholder="Contoh: Rian Kurniawan">
            </div>
            <div class="form-group">
                <label for="customerPhoneInput" class="form-label">Nomor WhatsApp <span class="req">*</span></label>
                <input type="tel" id="customerPhoneInput" name="customer_phone" class="form-control" value="<?= e($form['customer_phone']) ?>" placeholder="Contoh: 082396024774">
            </div>
            <div class="form-group is-full">
                <label for="customerAddressInput" class="form-label">Alamat (Opsional)</label>
                <input type="text" id="customerAddressInput" name="customer_address" class="form-control" value="<?= e($form['customer_address']) ?>" placeholder="Alamat pelanggan">
            </div>
        </div>

        <div class="form-grid">
            <div class="section-divider">Data Perangkat</div>

            <div class="form-group">
                <label for="deviceBrand" class="form-label">Merk HP <span class="req">*</span></label>
                <input type="text" id="deviceBrand" name="device_brand" class="form-control" data-brand-combo value="<?= e($form['device_brand']) ?>" placeholder="Pilih atau ketik merk HP (misal: Samsung)" required>
            </div>
            <div class="form-group">
                <label for="deviceModel" class="form-label">Model / Tipe <span class="req">*</span></label>
                <input type="text" id="deviceModel" name="device_model" class="form-control" data-model-combo value="<?= e($form['device_model']) ?>" placeholder="Pilih atau ketik tipe HP (misal: A52)" required>
            </div>
            <div class="form-group">
                <label for="imeiInput" class="form-label">IMEI (Opsional)</label>
                <input type="text" id="imeiInput" name="imei" class="form-control mono" value="<?= e($form['imei']) ?>" placeholder="15 digit IMEI">
            </div>
            <div class="form-group">
                <label for="deviceColor" class="form-label">Warna</label>
                <input type="text" id="deviceColor" name="device_color" class="form-control" value="<?= e($form['device_color']) ?>" placeholder="Hitam / Biru / Silver">
            </div>
            <div class="form-group">
                <label for="deviceAccessories" class="form-label">Kelengkapan</label>
                <input type="text" id="deviceAccessories" name="device_accessories" class="form-control" value="<?= e($form['device_accessories']) ?>" placeholder="Unit HP + Case / SIM Tray">
            </div>
            <div class="form-group">
                <label for="deviceCondition" class="form-label">Kondisi Unit</label>
                <input type="text" id="deviceCondition" name="device_condition" class="form-control" value="<?= e($form['device_condition']) ?>" placeholder="Layar retak, unit hidup normal">
            </div>

            <div class="section-divider">Data Service</div>

            <div class="form-group">
                <label for="serviceCategory" class="form-label">Kategori Service</label>
                <select id="serviceCategory" name="service_category" class="form-control">
                    <?php foreach (service_categories() as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $form['service_category'] === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="technicianId" class="form-label">Teknisi</label>
                <select id="technicianId" name="technician_id" class="form-control">
                    <option value="">-- Belum Ditentukan --</option>
                    <?php foreach ($technicians as $tech): ?>
                        <option value="<?= (int)$tech['id'] ?>" <?= $form['technician_id'] === (string)$tech['id'] ? 'selected' : '' ?>>
                            <?= e($tech['name']) ?> (<?= e($tech['skills']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group is-full">
                <label for="complaintInput" class="form-label">Keluhan Pelanggan <span class="req">*</span></label>
                <textarea id="complaintInput" name="complaint" class="form-control" required placeholder="Contoh: LCD rusak / layar pecah"><?= e($form['complaint']) ?></textarea>
            </div>

            <div class="form-group is-full">
                <label for="diagnosisInput" class="form-label">Kerusakan / Diagnosa Awal</label>
                <textarea id="diagnosisInput" name="diagnosis" class="form-control" placeholder="Hasil pengecekan teknisi"><?= e($form['diagnosis']) ?></textarea>
            </div>

            <div class="form-group">
                <label for="estimatedCompleted" class="form-label">Estimasi Selesai</label>
                <input type="date" id="estimatedCompleted" name="estimated_completed_at" class="form-control" value="<?= e($form['estimated_completed_at']) ?>">
            </div>

            <div class="form-group">
                <label for="estimatedCost" class="form-label">Estimasi Biaya Utama (Rp)</label>
                <input type="number" id="estimatedCost" name="estimated_cost" class="form-control mono" data-dp-est min="0" step="1000" value="<?= e($form['estimated_cost']) ?>" placeholder="Kosongkan jika belum ditentukan">
                <label class="form-check" style="margin-top:4px;">
                    <input type="checkbox" name="cost_confirmed" value="1" <?= $form['cost_confirmed'] === '1' ? 'checked' : '' ?>>
                    <span>Konfirmasi &amp; tampilkan biaya ke pelanggan</span>
                </label>
            </div>

            <div class="form-group">
                <label for="serviceStatus" class="form-label">Status Service</label>
                <select id="serviceStatus" name="service_status" class="form-control">
                    <?php foreach (service_statuses() as $st): ?>
                        <option value="<?= e($st) ?>" <?= $form['service_status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="paymentStatus" class="form-label">Status Pembayaran</label>
                <select id="paymentStatus" name="payment_status" class="form-control" data-dp-status>
                    <?php foreach (payment_statuses() as $ps): ?>
                        <option value="<?= e($ps) ?>" <?= $form['payment_status'] === $ps ? 'selected' : '' ?>><?= e($ps) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="paidAmount" class="form-label">Nominal DP / Sudah Dibayar (Rp)</label>
                <div style="display:flex;gap:8px;">
                    <select name="payment_method" class="form-control" style="max-width:145px;">
                        <?php foreach (payment_methods() as $pm): ?>
                            <option value="<?= e($pm) ?>" <?= $form['payment_method'] === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" id="paidAmount" name="paid_amount" class="form-control mono" data-dp-paid min="0" step="1000" value="<?= e($form['paid_amount']) ?>" placeholder="0">
                </div>
            </div>

            <div class="form-group">
                <div class="finance-box" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;height:100%;">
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
                <label for="technicianNote" class="form-label">Catatan Teknisi (Tampil di Portal Pelanggan)</label>
                <textarea id="technicianNote" name="technician_note" class="form-control" placeholder="Contoh: LCD mengalami kerusakan. Unit sedang dalam proses penggantian LCD."><?= e($form['technician_note']) ?></textarea>
            </div>

            <div class="form-group is-full">
                <div class="form-actions">
                    <button type="submit"
                            class="btn btn-yellow btn-lg"
                            data-confirm="Simpan dan buat nomor nota service baru?"
                            data-confirm-title="Buat Nota Baru"
                            data-confirm-btn="Ya, Buat Nota">Simpan &amp; Buat Nomor Nota</button>
                    <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline btn-lg">Batal</a>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
window.RK_DB_DEVICE_MODELS = <?= json_encode(get_existing_device_catalog(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
