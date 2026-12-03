<?php
/**
 * Kasir Checkout & Unit Pickup (/kasir/pay.php)
 * Process final cost, payment method, payment status, and customer pickup.
 */

declare(strict_types=1);

$kasirPageTitle = 'Pembayaran & Serah Terima';
$kasirActiveMenu = 'pos';

require_once __DIR__ . '/../includes/auth.php';
$currentKasir = require_kasir();

$id = validate_id($_GET['id'] ?? $_POST['id'] ?? null);
if ($id === null) {
    flash_set('error', 'ID nota tidak valid.');
    redirect('kasir/index.php');
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, c.address AS customer_address,
            t.name AS technician_name
     FROM service_orders o
     INNER JOIN customers c ON c.id = o.customer_id
     LEFT JOIN technicians t ON t.id = o.technician_id
     WHERE o.id = :id LIMIT 1'
);
$stmt->execute(['id' => $id]);
$order = $stmt->fetch();

if (!$order) {
    flash_set('error', 'Nota service tidak ditemukan.');
    redirect('kasir/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $finalCostRaw = trim((string)($_POST['final_cost'] ?? ''));
    $paidAmountRaw = trim((string)($_POST['paid_amount'] ?? '0'));
    $paymentStatus = trim((string)($_POST['payment_status'] ?? ''));
    $paymentMethod = trim((string)($_POST['payment_method'] ?? 'Tunai'));
    $costConfirmed = isset($_POST['cost_confirmed']) ? 1 : 0;
    $markPickedUp = isset($_POST['mark_picked_up']);
    $printAfter = isset($_POST['save_and_print']);

    if (!in_array($paymentStatus, payment_statuses(), true)) {
        $errors[] = 'Status pembayaran tidak valid.';
    }
    if (!in_array($paymentMethod, payment_methods(), true)) {
        $paymentMethod = 'Tunai';
    }

    $finalCost = null;
    if ($finalCostRaw !== '') {
        if (!is_numeric($finalCostRaw) || (float)$finalCostRaw < 0) {
            $errors[] = 'Total tagihan harus berupa angka non-negatif.';
        } else {
            $finalCost = (float)$finalCostRaw;
        }
    }

    $paidAmount = 0.0;
    if ($paidAmountRaw !== '') {
        if (!is_numeric($paidAmountRaw) || (float)$paidAmountRaw < 0) {
            $errors[] = 'Nominal dibayar harus berupa angka non-negatif.';
        } else {
            $paidAmount = (float)$paidAmountRaw;
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $now = date('Y-m-d H:i:s');
            $newServiceStatus = (string)$order['service_status'];
            $completedAt = $order['completed_at'];
            $pickedUpAt = $order['picked_up_at'];

            if ($markPickedUp) {
                $newServiceStatus = 'Sudah Diambil';
                if (empty($completedAt)) {
                    $completedAt = $now;
                }
                if (empty($pickedUpAt)) {
                    $pickedUpAt = $now;
                }
            }

            $upd = $pdo->prepare(
                'UPDATE service_orders SET
                    final_cost = :final_cost,
                    cost_confirmed = :cost_confirmed,
                    payment_status = :payment_status,
                    payment_method = :payment_method,
                    paid_amount = :paid_amount,
                    service_status = :service_status,
                    completed_at = :completed_at,
                    picked_up_at = :picked_up_at
                 WHERE id = :id'
            );
            $upd->execute([
                'final_cost'     => $finalCost,
                'cost_confirmed' => $costConfirmed,
                'payment_status' => $paymentStatus,
                'payment_method' => $paymentMethod,
                'paid_amount'    => $paidAmount,
                'service_status' => $newServiceStatus,
                'completed_at'   => $completedAt,
                'picked_up_at'   => $pickedUpAt,
                'id'             => $id,
            ]);

            $tlStmt = $pdo->prepare(
                'INSERT INTO service_timeline (service_order_id, status, description, created_at)
                 VALUES (:oid, :st, :desc, :dt)'
            );

            if ($paymentStatus !== $order['payment_status'] || $paidAmount != (float)$order['paid_amount']) {
                $tlStmt->execute([
                    'oid'  => $id,
                    'st'   => 'Pembayaran: ' . $paymentStatus,
                    'desc' => "Pembayaran ({$paymentMethod}) diperbarui menjadi {$paymentStatus}" . ($paidAmount > 0 ? ' (' . format_rupiah($paidAmount) . ')' : '') . '.',
                    'dt'   => $now,
                ]);
            }

            if ($markPickedUp && $order['service_status'] !== 'Sudah Diambil') {
                $tlStmt->execute([
                    'oid'  => $id,
                    'st'   => 'Sudah Diambil',
                    'desc' => 'Unit diserahkan dan telah diambil oleh pelanggan melalui kasir.',
                    'dt'   => $now,
                ]);
            }

            $pdo->commit();
            flash_set('success', "Transaksi nota {$order['invoice_number']} berhasil disimpan.");
            if ($printAfter) {
                redirect('kasir/receipt.php?id=' . $id);
            }
            redirect('kasir/pay.php?id=' . $id);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[RK PhoneCare Kasir Pay Error] ' . $e->getMessage());
            $errors[] = 'Gagal memproses transaksi. Silakan coba lagi.';
        }
    }
}

$defaultBill = ($order['final_cost'] !== null && (float)$order['final_cost'] > 0)
    ? (int)$order['final_cost']
    : (int)($order['estimated_cost'] ?? 0);
$defaultPaid = (int)($order['paid_amount'] ?? 0);

require_once __DIR__ . '/../includes/kasir-header.php';
?>

<article class="summary-card" style="margin-bottom:20px;">
    <div class="summary-top">
        <div>
            <div class="summary-invoice-label">Kasir Checkout • Nomor Nota</div>
            <div class="summary-invoice-number mono"><?= e($order['invoice_number']) ?></div>
            <div class="summary-device"><?= e($order['device_brand'] . ' ' . $order['device_model']) ?></div>
            <div class="summary-complaint-line">Pelanggan: <strong><?= e($order['customer_name']) ?></strong> • <?= e($order['customer_phone']) ?></div>
        </div>
        <div style="display:flex;flex-direction:column;align-items:flex-end;gap:10px;">
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <span class="badge <?= e(status_badge_class((string)$order['service_status'])) ?>"><?= e($order['service_status']) ?></span>
                <span class="badge <?= e(payment_badge_class((string)$order['payment_status'])) ?>"><?= e($order['payment_status']) ?></span>
            </div>
            <div class="table-actions">
                <a href="<?= e(url('kasir/index.php')) ?>" class="btn btn-outline btn-xs">← Kembali ke Antrean</a>
                <a href="<?= e(url('kasir/receipt.php?id=' . $id)) ?>" target="_blank" class="btn btn-outline btn-xs">Cetak Struk</a>
            </div>
        </div>
    </div>
</article>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error"
         style="flex-direction:column;align-items:flex-start;gap:4px;"
         data-swal-alert
         data-swal-type="error"
         data-swal-title="Validasi Pembayaran"
         data-swal-text="<?= e(implode("\n", $errors)) ?>">
        <?php foreach ($errors as $err): ?>
            <div>• <?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="admin-grid-equal">
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Ringkasan Unit &amp; Service</h2>
        </div>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Kategori</div>
                <div class="info-value"><?= e($order['service_category']) ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Teknisi</div>
                <div class="info-value"><?= e($order['technician_name'] ?: '-') ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Kelengkapan</div>
                <div class="info-value"><?= e($order['device_accessories'] ?: '-') ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Estimasi Awal</div>
                <div class="info-value mono"><?= $order['estimated_cost'] ? e(format_rupiah($order['estimated_cost'])) : 'Belum ditentukan' ?></div>
            </div>
            <div class="info-item is-full">
                <div class="info-label">Keluhan</div>
                <div class="info-value"><?= e($order['complaint']) ?></div>
            </div>
            <div class="info-item is-full">
                <div class="info-label">Diagnosa</div>
                <div class="info-value"><?= e($order['diagnosis'] ?: '-') ?></div>
            </div>
        </div>
    </section>

    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Proses Pembayaran</h2>
        </div>

        <form method="post" action="<?= e(url('kasir/pay.php?id=' . $id)) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="kasirFinalCost" class="form-label">Total Biaya Service (Rp)</label>
                    <input type="number" id="kasirFinalCost" name="final_cost" class="form-control mono" min="0" step="1000" value="<?= $defaultBill > 0 ? $defaultBill : '' ?>" placeholder="0">
                </div>

                <div class="form-group">
                    <label for="kasirPaidAmount" class="form-label">Nominal Dibayar (Rp)</label>
                    <input type="number" id="kasirPaidAmount" name="paid_amount" class="form-control mono" min="0" step="1000" value="<?= $defaultPaid ?>">
                </div>

                <div class="form-group">
                    <label for="kasirPayStatus" class="form-label">Status Pembayaran</label>
                    <select id="kasirPayStatus" name="payment_status" class="form-control">
                        <?php foreach (payment_statuses() as $ps): ?>
                            <option value="<?= e($ps) ?>" <?= $order['payment_status'] === $ps ? 'selected' : '' ?>><?= e($ps) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="kasirPayMethod" class="form-label">Metode Pembayaran</label>
                    <select id="kasirPayMethod" name="payment_method" class="form-control">
                        <?php foreach (payment_methods() as $pm): ?>
                            <option value="<?= e($pm) ?>" <?= ($order['payment_method'] ?? 'Tunai') === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group is-full">
                    <div class="finance-box" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                        <div>
                            <div class="info-label" id="calcLabel">Sisa / Kembalian</div>
                            <div class="finance-amount mono" id="calcValue">Rp 0</div>
                        </div>
                        <button type="button" class="btn btn-outline btn-xs" id="btnExactPay">Bayar Pas</button>
                    </div>
                </div>

                <div class="form-group is-full">
                    <label class="form-check">
                        <input type="checkbox" name="cost_confirmed" value="1" <?= (int)$order['cost_confirmed'] === 1 ? 'checked' : '' ?>>
                        <span>Konfirmasi tampilkan biaya ke pelanggan</span>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="mark_picked_up" value="1" <?= $order['service_status'] === 'Sudah Diambil' ? 'checked' : '' ?>>
                        <span>Tandai unit sudah diambil pelanggan (Status: Sudah Diambil)</span>
                    </label>
                </div>

                <div class="form-group is-full">
                    <div class="form-actions">
                        <button type="submit"
                                name="save_and_print"
                                value="1"
                                class="btn btn-yellow btn-lg"
                                data-confirm="Simpan transaksi pembayaran nota <?= e($order['invoice_number']) ?> dan cetak struk?"
                                data-confirm-title="Konfirmasi Pembayaran"
                                data-confirm-btn="Ya, Simpan &amp; Cetak">Simpan &amp; Cetak Struk</button>
                        <button type="submit"
                                class="btn btn-outline btn-lg"
                                data-confirm="Simpan transaksi pembayaran nota <?= e($order['invoice_number']) ?>?"
                                data-confirm-title="Konfirmasi Pembayaran"
                                data-confirm-btn="Ya, Simpan">Simpan Transaksi</button>
                    </div>
                </div>
            </div>
        </form>
    </section>
</div>

<script>
(function () {
    var billEl = document.getElementById('kasirFinalCost');
    var paidEl = document.getElementById('kasirPaidAmount');
    var statusEl = document.getElementById('kasirPayStatus');
    var calcLabel = document.getElementById('calcLabel');
    var calcValue = document.getElementById('calcValue');
    var exactBtn = document.getElementById('btnExactPay');

    function fmtRp(n) {
        return 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function updateCalc() {
        var bill = parseFloat(billEl.value || '0') || 0;
        var paid = parseFloat(paidEl.value || '0') || 0;
        var diff = paid - bill;
        if (bill <= 0) {
            calcLabel.textContent = 'Sisa / Kembalian';
            calcValue.textContent = fmtRp(0);
        } else if (diff >= 0) {
            calcLabel.textContent = 'Kembalian';
            calcValue.textContent = fmtRp(diff);
        } else {
            calcLabel.textContent = 'Sisa Tagihan';
            calcValue.textContent = fmtRp(Math.abs(diff));
        }
    }

    if (billEl && paidEl) {
        billEl.addEventListener('input', updateCalc);
        paidEl.addEventListener('input', updateCalc);
        if (exactBtn) {
            exactBtn.addEventListener('click', function () {
                var bill = parseFloat(billEl.value || '0') || 0;
                paidEl.value = bill;
                if (statusEl && bill > 0) statusEl.value = 'Lunas';
                updateCalc();
            });
        }
        updateCalc();
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/kasir-footer.php'; ?>
