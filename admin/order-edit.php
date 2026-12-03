<?php
/**
 * Admin Edit Service Order
 * Automatically appends to service_timeline when status changes.
 */

declare(strict_types=1);

$adminPageTitle = 'Edit Nota Service';
$adminActiveMenu = 'orders';

require_once __DIR__ . '/../includes/auth.php';
$currentAdmin = require_admin();

$id = validate_id($_GET['id'] ?? $_POST['id'] ?? null);
if ($id === null) {
    flash_set('error', 'ID nota tidak valid.');
    redirect('admin/orders.php');
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone
     FROM service_orders o
     INNER JOIN customers c ON c.id = o.customer_id
     WHERE o.id = :id LIMIT 1'
);
$stmt->execute(['id' => $id]);
$order = $stmt->fetch();

if (!$order) {
    flash_set('error', 'Nota service tidak ditemukan.');
    redirect('admin/orders.php');
}

$customers = $pdo->query('SELECT id, name, phone FROM customers ORDER BY name ASC')->fetchAll();
$technicians = $pdo->query('SELECT id, name, skills, status FROM technicians ORDER BY name ASC')->fetchAll();

$errors = [];
$form = [
    'customer_id'            => (string)$order['customer_id'],
    'technician_id'          => (string)($order['technician_id'] ?? ''),
    'device_brand'           => (string)$order['device_brand'],
    'device_model'           => (string)$order['device_model'],
    'imei'                   => (string)($order['imei'] ?? ''),
    'device_color'           => (string)($order['device_color'] ?? ''),
    'device_accessories'     => (string)($order['device_accessories'] ?? ''),
    'device_condition'       => (string)($order['device_condition'] ?? ''),
    'service_category'       => (string)$order['service_category'],
    'complaint'              => (string)$order['complaint'],
    'diagnosis'              => (string)($order['diagnosis'] ?? ''),
    'estimated_cost'         => $order['estimated_cost'] !== null ? (string)(int)$order['estimated_cost'] : '',
    'final_cost'             => $order['final_cost'] !== null ? (string)(int)$order['final_cost'] : '',
    'cost_confirmed'         => (string)(int)$order['cost_confirmed'],
    'service_status'         => (string)$order['service_status'],
    'payment_status'         => (string)$order['payment_status'],
    'payment_method'         => (string)($order['payment_method'] ?? 'Tunai'),
    'paid_amount'            => (string)(int)($order['paid_amount'] ?? 0),
    'estimated_completed_at' => (string)($order['estimated_completed_at'] ?? ''),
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

    $customerId = validate_id($form['customer_id']);
    if ($customerId === null) {
        $errors[] = 'Pelanggan wajib dipilih.';
    }
    if ($form['device_brand'] === '') {
        $errors[] = 'Merk HP wajib diisi.';
    }
    if ($form['device_model'] === '') {
        $errors[] = 'Model HP wajib diisi.';
    }
    if ($form['complaint'] === '') {
        $errors[] = 'Keluhan wajib diisi.';
    }
    if (!in_array($form['service_category'], service_categories(), true)) {
        $form['service_category'] = 'Hardware';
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
        if (!is_numeric($form['estimated_cost']) || (float)$form['estimated_cost'] < 0) {
            $errors[] = 'Estimasi biaya harus berupa angka non-negatif.';
        } else {
            $estCost = (float)$form['estimated_cost'];
        }
    }

    $finalCost = null;
    if ($form['final_cost'] !== '') {
        if (!is_numeric($form['final_cost']) || (float)$form['final_cost'] < 0) {
            $errors[] = 'Biaya akhir harus berupa angka non-negatif.';
        } else {
            $finalCost = (float)$form['final_cost'];
        }
    }

    $paidAmount = 0.0;
    if ($form['paid_amount'] !== '') {
        if (!is_numeric($form['paid_amount']) || (float)$form['paid_amount'] < 0) {
            $errors[] = 'Nominal DP / dibayar harus berupa angka non-negatif.';
        } else {
            $paidAmount = (float)$form['paid_amount'];
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $now = date('Y-m-d H:i:s');
            $completedAt = $order['completed_at'];
            $pickedUpAt = $order['picked_up_at'];

            if (in_array($form['service_status'], ['Selesai', 'Siap Diambil', 'Sudah Diambil'], true) && empty($completedAt)) {
                $completedAt = $now;
            }
            if ($form['service_status'] === 'Sudah Diambil' && empty($pickedUpAt)) {
                $pickedUpAt = $now;
            }

            $upd = $pdo->prepare(
                'UPDATE service_orders SET
                    customer_id = :customer_id,
                    technician_id = :technician_id,
                    device_brand = :device_brand,
                    device_model = :device_model,
                    imei = :imei,
                    device_color = :device_color,
                    device_accessories = :device_accessories,
                    device_condition = :device_condition,
                    service_category = :service_category,
                    complaint = :complaint,
                    diagnosis = :diagnosis,
                    estimated_cost = :estimated_cost,
                    final_cost = :final_cost,
                    cost_confirmed = :cost_confirmed,
                    service_status = :service_status,
                    payment_status = :payment_status,
                    payment_method = :payment_method,
                    paid_amount = :paid_amount,
                    estimated_completed_at = :estimated_completed_at,
                    completed_at = :completed_at,
                    picked_up_at = :picked_up_at
                 WHERE id = :id'
            );

            $upd->execute([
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
                'final_cost'             => $finalCost,
                'cost_confirmed'         => $form['cost_confirmed'] === '1' ? 1 : 0,
                'service_status'         => $form['service_status'],
                'payment_status'         => $form['payment_status'],
                'payment_method'         => $form['payment_method'],
                'paid_amount'            => $paidAmount,
                'estimated_completed_at' => $form['estimated_completed_at'] !== '' ? $form['estimated_completed_at'] : null,
                'completed_at'           => $completedAt,
                'picked_up_at'           => $pickedUpAt,
                'id'                     => $id,
            ]);

            if ($form['service_status'] !== $order['service_status']) {
                $tlStmt = $pdo->prepare(
                    'INSERT INTO service_timeline (service_order_id, status, description, created_at)
                     VALUES (:order_id, :status, :description, :created_at)'
                );
                $tlStmt->execute([
                    'order_id'    => $id,
                    'status'      => $form['service_status'],
                    'description' => 'Status service diperbarui menjadi ' . $form['service_status'] . '.',
                    'created_at'  => $now,
                ]);
            }

            $pdo->commit();
            flash_set('success', "Nota {$order['invoice_number']} berhasil diperbarui.");
            redirect('admin/order-detail.php?id=' . $id);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[RK PhoneCare Order Edit Error] ' . $e->getMessage());
            $errors[] = 'Gagal memperbarui nota. Silakan coba lagi.';
        }
    }
}

require_once __DIR__ . '/../includes/admin-header.php';
?>

<div class="panel-card">
    <div class="panel-card-header">
        <div>
            <h2 class="panel-title">Edit Nota <span class="mono text-yellow"><?= e($order['invoice_number']) ?></span></h2>
        </div>
        <a href="<?= e(url('admin/order-detail.php?id=' . $id)) ?>" class="btn btn-outline btn-xs">← Kembali ke Detail</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error"
             style="flex-direction:column;align-items:flex-start;gap:4px;"
             data-swal-alert
             data-swal-type="error"
             data-swal-title="Periksa Perubahan Nota"
             data-swal-text="<?= e(implode("\n", $errors)) ?>">
            <?php foreach ($errors as $err): ?>
                <div>• <?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('admin/order-edit.php?id=' . $id)) ?>" data-dp-calc>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">

        <div class="form-grid">
            <div class="section-divider">Pelanggan &amp; Teknisi</div>

            <div class="form-group">
                <label for="customerId" class="form-label">Pelanggan <span class="req">*</span></label>
                <select id="customerId" name="customer_id" class="form-control" required>
                    <?php foreach ($customers as $cust): ?>
                        <option value="<?= (int)$cust['id'] ?>" <?= $form['customer_id'] === (string)$cust['id'] ? 'selected' : '' ?>>
                            <?= e($cust['name']) ?> (<?= e($cust['phone']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="technicianId" class="form-label">Teknisi</label>
                <select id="technicianId" name="technician_id" class="form-control">
                    <option value="">-- Belum Ditentukan --</option>
                    <?php foreach ($technicians as $tech): ?>
                        <option value="<?= (int)$tech['id'] ?>" <?= $form['technician_id'] === (string)$tech['id'] ? 'selected' : '' ?>>
                            <?= e($tech['name']) ?> (<?= e($tech['status']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="section-divider">Data Perangkat</div>

            <div class="form-group">
                <label for="deviceBrand" class="form-label">Merk HP <span class="req">*</span></label>
                <input type="text" id="deviceBrand" name="device_brand" class="form-control" data-brand-combo value="<?= e($form['device_brand']) ?>" placeholder="Pilih atau ketik merk HP" required>
            </div>
            <div class="form-group">
                <label for="deviceModel" class="form-label">Model / Tipe <span class="req">*</span></label>
                <input type="text" id="deviceModel" name="device_model" class="form-control" data-model-combo value="<?= e($form['device_model']) ?>" placeholder="Pilih atau ketik tipe HP" required>
            </div>
            <div class="form-group">
                <label for="imei" class="form-label">IMEI</label>
                <input type="text" id="imei" name="imei" class="form-control mono" value="<?= e($form['imei']) ?>">
            </div>
            <div class="form-group">
                <label for="deviceColor" class="form-label">Warna</label>
                <input type="text" id="deviceColor" name="device_color" class="form-control" value="<?= e($form['device_color']) ?>">
            </div>
            <div class="form-group">
                <label for="deviceAccessories" class="form-label">Kelengkapan</label>
                <input type="text" id="deviceAccessories" name="device_accessories" class="form-control" value="<?= e($form['device_accessories']) ?>">
            </div>
            <div class="form-group">
                <label for="deviceCondition" class="form-label">Kondisi Unit</label>
                <input type="text" id="deviceCondition" name="device_condition" class="form-control" value="<?= e($form['device_condition']) ?>">
            </div>

            <div class="section-divider">Detail Service &amp; Biaya</div>

            <div class="form-group">
                <label for="serviceCategory" class="form-label">Kategori</label>
                <select id="serviceCategory" name="service_category" class="form-control">
                    <?php foreach (service_categories() as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $form['service_category'] === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="estimatedCompletedAt" class="form-label">Estimasi Selesai</label>
                <input type="date" id="estimatedCompletedAt" name="estimated_completed_at" class="form-control" value="<?= e($form['estimated_completed_at']) ?>">
            </div>

            <div class="form-group is-full">
                <label for="complaint" class="form-label">Keluhan <span class="req">*</span></label>
                <textarea id="complaint" name="complaint" class="form-control" required><?= e($form['complaint']) ?></textarea>
            </div>

            <div class="form-group is-full">
                <label for="diagnosis" class="form-label">Diagnosa / Kerusakan</label>
                <textarea id="diagnosis" name="diagnosis" class="form-control"><?= e($form['diagnosis']) ?></textarea>
            </div>

            <div class="form-group">
                <label for="estimatedCost" class="form-label">Estimasi Biaya (Rp)</label>
                <input type="number" id="estimatedCost" name="estimated_cost" class="form-control mono" data-dp-est min="0" step="1000" value="<?= e($form['estimated_cost']) ?>">
            </div>
            <div class="form-group">
                <label for="finalCost" class="form-label">Biaya Akhir (Rp)</label>
                <input type="number" id="finalCost" name="final_cost" class="form-control mono" data-dp-fin min="0" step="1000" value="<?= e($form['final_cost']) ?>">
            </div>

            <div class="form-group is-full">
                <label class="form-check">
                    <input type="checkbox" name="cost_confirmed" value="1" <?= $form['cost_confirmed'] === '1' ? 'checked' : '' ?>>
                    <span>Konfirmasi &amp; tampilkan biaya ke pelanggan di portal cek status</span>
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
                <label for="paidAmountEdit" class="form-label">Nominal DP / Sudah Dibayar (Rp)</label>
                <div style="display:flex;gap:8px;">
                    <select name="payment_method" class="form-control" style="max-width:145px;">
                        <?php foreach (payment_methods() as $pm): ?>
                            <option value="<?= e($pm) ?>" <?= $form['payment_method'] === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" id="paidAmountEdit" name="paid_amount" class="form-control mono" data-dp-paid min="0" step="1000" value="<?= e($form['paid_amount']) ?>">
                </div>
            </div>

            <div class="form-group">
                <div class="finance-box" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;height:100%;">
                    <div>
                        <div class="info-label">Total Biaya</div>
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
                            data-confirm="Simpan seluruh perubahan pada nota <?= e($order['invoice_number']) ?>?"
                            data-confirm-title="Simpan Perubahan Nota"
                            data-confirm-btn="Ya, Simpan">Simpan Perubahan</button>
                    <a href="<?= e(url('admin/order-detail.php?id=' . $id)) ?>" class="btn btn-outline btn-lg">Batal</a>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
window.RK_DB_DEVICE_MODELS = <?= json_encode(get_existing_device_catalog(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
