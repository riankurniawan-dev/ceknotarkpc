<?php
/**
 * Admin Service Order Detail
 * Actions: Update Status (auto timeline), Update Payment/Cost, Add Timeline, Add/Edit Notes, Edit, Print
 */

declare(strict_types=1);

$adminPageTitle = 'Detail Nota Service';
$adminActiveMenu = 'orders';

require_once __DIR__ . '/../includes/auth.php';
$currentAdmin = require_admin();

$id = validate_id($_GET['id'] ?? $_POST['order_id'] ?? null);
if ($id === null) {
    flash_set('error', 'ID nota tidak valid.');
    redirect('admin/orders.php');
}

$pdo = db();

// Handle POST quick actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        $checkStmt = $pdo->prepare('SELECT id, invoice_number, service_status, completed_at, picked_up_at FROM service_orders WHERE id = :id LIMIT 1');
        $checkStmt->execute(['id' => $id]);
        $existingOrder = $checkStmt->fetch();

        if (!$existingOrder) {
            flash_set('error', 'Nota service tidak ditemukan.');
            redirect('admin/orders.php');
        }

        if ($action === 'update_status') {
            $newStatus = trim((string)($_POST['service_status'] ?? ''));
            $desc = trim((string)($_POST['timeline_description'] ?? ''));

            if (!in_array($newStatus, service_statuses(), true)) {
                flash_set('error', 'Status service tidak valid.');
                redirect('admin/order-detail.php?id=' . $id);
            }

            $now = date('Y-m-d H:i:s');
            $completedAt = $existingOrder['completed_at'];
            $pickedUpAt = $existingOrder['picked_up_at'];

            if (in_array($newStatus, ['Selesai', 'Siap Diambil', 'Sudah Diambil'], true) && empty($completedAt)) {
                $completedAt = $now;
            }
            if ($newStatus === 'Sudah Diambil' && empty($pickedUpAt)) {
                $pickedUpAt = $now;
            }

            $pdo->beginTransaction();
            $upd = $pdo->prepare(
                'UPDATE service_orders SET service_status = :status, completed_at = :completed_at, picked_up_at = :picked_up_at WHERE id = :id'
            );
            $upd->execute([
                'status'       => $newStatus,
                'completed_at' => $completedAt,
                'picked_up_at' => $pickedUpAt,
                'id'           => $id,
            ]);

            $tlDesc = $desc !== '' ? $desc : ('Status service diperbarui menjadi ' . $newStatus . '.');
            $tl = $pdo->prepare(
                'INSERT INTO service_timeline (service_order_id, status, description, created_at) VALUES (:oid, :st, :desc, :dt)'
            );
            $tl->execute([
                'oid'  => $id,
                'st'   => $newStatus,
                'desc' => $tlDesc,
                'dt'   => $now,
            ]);
            $pdo->commit();

            flash_set('success', "Status nota {$existingOrder['invoice_number']} diubah ke {$newStatus}.");
            redirect('admin/order-detail.php?id=' . $id);
        } elseif ($action === 'update_payment') {
            $payStatus = trim((string)($_POST['payment_status'] ?? ''));
            $payMethod = trim((string)($_POST['payment_method'] ?? 'Tunai'));
            $estRaw = trim((string)($_POST['estimated_cost'] ?? ''));
            $finalRaw = trim((string)($_POST['final_cost'] ?? ''));
            $paidRaw = trim((string)($_POST['paid_amount'] ?? '0'));
            $confirmed = isset($_POST['cost_confirmed']) ? 1 : 0;

            if (!in_array($payStatus, payment_statuses(), true)) {
                flash_set('error', 'Status pembayaran tidak valid.');
                redirect('admin/order-detail.php?id=' . $id);
            }
            if (!in_array($payMethod, payment_methods(), true)) {
                $payMethod = 'Tunai';
            }

            $estCost = ($estRaw !== '' && is_numeric($estRaw) && (float)$estRaw >= 0) ? (float)$estRaw : null;
            $finalCost = ($finalRaw !== '' && is_numeric($finalRaw) && (float)$finalRaw >= 0) ? (float)$finalRaw : null;
            $paidAmt = ($paidRaw !== '' && is_numeric($paidRaw) && (float)$paidRaw >= 0) ? (float)$paidRaw : 0.0;

            $upd = $pdo->prepare(
                'UPDATE service_orders SET payment_status = :ps, payment_method = :pm, estimated_cost = :est, final_cost = :fin, paid_amount = :paid, cost_confirmed = :conf WHERE id = :id'
            );
            $upd->execute([
                'ps'   => $payStatus,
                'pm'   => $payMethod,
                'est'  => $estCost,
                'fin'  => $finalCost,
                'paid' => $paidAmt,
                'conf' => $confirmed,
                'id'   => $id,
            ]);

            flash_set('success', 'Informasi biaya dan pembayaran berhasil diperbarui.');
            redirect('admin/order-detail.php?id=' . $id);
        } elseif ($action === 'add_timeline') {
            $tlStatus = trim((string)($_POST['tl_status'] ?? ''));
            $tlDesc = trim((string)($_POST['tl_description'] ?? ''));

            if ($tlStatus === '' || $tlDesc === '') {
                flash_set('error', 'Judul tahap dan deskripsi timeline wajib diisi.');
                redirect('admin/order-detail.php?id=' . $id);
            }

            $ins = $pdo->prepare(
                'INSERT INTO service_timeline (service_order_id, status, description, created_at) VALUES (:oid, :st, :desc, :dt)'
            );
            $ins->execute([
                'oid'  => $id,
                'st'   => $tlStatus,
                'desc' => $tlDesc,
                'dt'   => date('Y-m-d H:i:s'),
            ]);

            flash_set('success', 'Timeline berhasil ditambahkan.');
            redirect('admin/order-detail.php?id=' . $id);
        } elseif ($action === 'save_note') {
            $noteId = validate_id($_POST['note_id'] ?? null);
            $noteText = trim((string)($_POST['note_text'] ?? ''));

            if ($noteText === '') {
                flash_set('error', 'Catatan teknisi tidak boleh kosong.');
                redirect('admin/order-detail.php?id=' . $id);
            }

            if ($noteId !== null) {
                $upd = $pdo->prepare('UPDATE service_notes SET note = :note WHERE id = :nid AND service_order_id = :oid');
                $upd->execute(['note' => $noteText, 'nid' => $noteId, 'oid' => $id]);
                flash_set('success', 'Catatan teknisi berhasil diperbarui.');
            } else {
                $ins = $pdo->prepare('INSERT INTO service_notes (service_order_id, note) VALUES (:oid, :note)');
                $ins->execute(['oid' => $id, 'note' => $noteText]);
                flash_set('success', 'Catatan teknisi berhasil ditambahkan.');
            }
            redirect('admin/order-detail.php?id=' . $id);
        } elseif ($action === 'delete_note') {
            $noteId = validate_id($_POST['note_id'] ?? null);
            if ($noteId !== null) {
                $del = $pdo->prepare('DELETE FROM service_notes WHERE id = :nid AND service_order_id = :oid');
                $del->execute(['nid' => $noteId, 'oid' => $id]);
                flash_set('success', 'Catatan dihapus.');
            }
            redirect('admin/order-detail.php?id=' . $id);
        } elseif ($action === 'delete_order') {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM service_notes WHERE service_order_id = :id')->execute(['id' => $id]);
            $pdo->prepare('DELETE FROM service_timeline WHERE service_order_id = :id')->execute(['id' => $id]);
            $delOrder = $pdo->prepare('DELETE FROM service_orders WHERE id = :id');
            $delOrder->execute(['id' => $id]);
            $pdo->commit();
            flash_set('success', "Nota service {$existingOrder['invoice_number']} berhasil dihapus.");
            redirect('admin/orders.php');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[RK PhoneCare Order Detail Action Error] ' . $e->getMessage());
        flash_set('error', 'Terjadi kesalahan saat memproses permintaan.');
        redirect('admin/order-detail.php?id=' . $id);
    }
}

// Fetch complete order
$stmt = $pdo->prepare(
    'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, c.address AS customer_address,
            t.name AS technician_name, t.phone AS technician_phone, t.skills AS technician_skills
     FROM service_orders o
     INNER JOIN customers c ON c.id = o.customer_id
     LEFT JOIN technicians t ON t.id = o.technician_id
     WHERE o.id = :id LIMIT 1'
);
$stmt->execute(['id' => $id]);
$order = $stmt->fetch();

if (!$order) {
    flash_set('error', 'Nota service tidak ditemukan.');
    redirect('admin/orders.php');
}

$tlStmt = $pdo->prepare('SELECT * FROM service_timeline WHERE service_order_id = :id ORDER BY created_at ASC, id ASC');
$tlStmt->execute(['id' => $id]);
$timeline = $tlStmt->fetchAll();

$noteStmt = $pdo->prepare('SELECT * FROM service_notes WHERE service_order_id = :id ORDER BY updated_at DESC, id DESC');
$noteStmt->execute(['id' => $id]);
$notes = $noteStmt->fetchAll();

$customerWaUrl = 'https://wa.me/' . rawurlencode(whatsapp_intl_phone((string)$order['customer_phone']))
    . '?text=' . rawurlencode("Halo {$order['customer_name']}, informasi status service nota {$order['invoice_number']} ({$order['device_brand']} {$order['device_model']}): {$order['service_status']}.");

require_once __DIR__ . '/../includes/admin-header.php';
?>

<div style="margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
    <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline btn-sm">← Kembali ke Semua Nota Service</a>
    <form method="post" action="<?= e(url('admin/order-detail.php?id=' . $id)) ?>" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="order_id" value="<?= $id ?>">
        <input type="hidden" name="action" value="delete_order">
        <button type="submit"
                class="btn btn-danger-outline btn-sm"
                data-confirm="Hapus nota <?= e($order['invoice_number']) ?> secara permanen? Semua timeline dan catatan teknisi juga akan terhapus."
                data-confirm-title="Hapus Nota Service"
                data-confirm-btn="Ya, Hapus Nota"
                data-confirm-variant="danger">Hapus Nota</button>
    </form>
</div>

<!-- Top Summary Header -->
<article class="summary-card" style="margin-bottom:20px;">
    <div class="summary-top">
        <div>
            <div class="summary-invoice-label">Nomor Nota Service</div>
            <div class="summary-invoice-number mono"><?= e($order['invoice_number']) ?></div>
            <div class="summary-device"><?= e($order['device_brand'] . ' ' . $order['device_model']) ?></div>
            <div class="summary-complaint-line">Pelanggan: <strong><?= e($order['customer_name']) ?></strong> • <?= e($order['customer_phone']) ?></div>
        </div>

        <div style="display:flex;flex-direction:column;align-items:flex-end;gap:10px;">
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <span class="badge <?= e(status_badge_class((string)$order['service_status'])) ?>">
                    <span class="badge-dot"></span>
                    <?= e($order['service_status']) ?>
                </span>
                <span class="badge <?= e(payment_badge_class((string)$order['payment_status'])) ?>">
                    <?= e($order['payment_status']) ?>
                </span>
            </div>

            <div class="table-actions">
                <a href="<?= e(url('admin/order-edit.php?id=' . $id)) ?>" class="btn btn-outline btn-xs">Edit Nota</a>
                <a href="<?= e(url('admin/order-print.php?id=' . $id)) ?>" target="_blank" class="btn btn-yellow btn-xs">Cetak Nota</a>
                <a href="<?= e(url('status.php?nota=' . urlencode((string)$order['invoice_number']))) ?>" target="_blank" class="btn btn-outline btn-xs">Lihat Portal</a>
                <a href="<?= e($customerWaUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-xs">WA Pelanggan</a>
            </div>
        </div>
    </div>
</article>

<div class="admin-grid-2">
    <!-- Left Column: Order Info & Notes -->
    <div class="dashboard-col">
        <section class="panel-card">
            <div class="panel-card-header">
                <h2 class="panel-title">Informasi Lengkap Service</h2>
                <span class="badge badge-gray"><?= e($order['service_category']) ?></span>
            </div>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Nama Pelanggan</div>
                    <div class="info-value"><?= e($order['customer_name']) ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">No. WhatsApp</div>
                    <div class="info-value mono"><?= e($order['customer_phone']) ?></div>
                </div>
                <div class="info-item is-full">
                    <div class="info-label">Alamat Pelanggan</div>
                    <div class="info-value"><?= e($order['customer_address'] ?: '-') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Merk / Model HP</div>
                    <div class="info-value"><?= e($order['device_brand'] . ' ' . $order['device_model']) ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">IMEI</div>
                    <div class="info-value mono"><?= e($order['imei'] ?: '-') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Warna</div>
                    <div class="info-value"><?= e($order['device_color'] ?: '-') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Kelengkapan</div>
                    <div class="info-value"><?= e($order['device_accessories'] ?: '-') ?></div>
                </div>
                <div class="info-item is-full">
                    <div class="info-label">Kondisi Unit</div>
                    <div class="info-value"><?= e($order['device_condition'] ?: '-') ?></div>
                </div>
                <div class="info-item is-full">
                    <div class="info-label">Keluhan</div>
                    <div class="info-value"><?= e($order['complaint']) ?></div>
                </div>
                <div class="info-item is-full">
                    <div class="info-label">Diagnosa / Kerusakan</div>
                    <div class="info-value"><?= e($order['diagnosis'] ?: 'Belum ada diagnosa') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Teknisi</div>
                    <div class="info-value"><?= e($order['technician_name'] ?: 'Belum ditentukan') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Tanggal Masuk</div>
                    <div class="info-value"><?= e(format_date_id((string)$order['received_at'], true, true)) ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Estimasi Selesai</div>
                    <div class="info-value"><?= !empty($order['estimated_completed_at']) ? e(format_date_id((string)$order['estimated_completed_at'])) : '-' ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Tanggal Selesai / Diambil</div>
                    <div class="info-value">
                        <?= !empty($order['picked_up_at']) ? 'Diambil: ' . e(format_date_id((string)$order['picked_up_at'], true, true)) : (!empty($order['completed_at']) ? 'Selesai: ' . e(format_date_id((string)$order['completed_at'], true, true)) : '-') ?>
                    </div>
                </div>
            </div>
        </section>

        <!-- Catatan Teknisi -->
        <section class="panel-card">
            <div class="panel-card-header">
                <h2 class="panel-title">Catatan Teknisi</h2>
            </div>

            <?php if (!empty($notes)): ?>
                <?php foreach ($notes as $n): ?>
                    <div class="note-box" style="margin-bottom:12px;">
                        <form method="post" action="<?= e(url('admin/order-detail.php?id=' . $id)) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= $id ?>">
                            <input type="hidden" name="action" value="save_note">
                            <input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>">
                            <textarea name="note_text" class="form-control" style="margin-bottom:8px;"><?= e($n['note']) ?></textarea>
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                                <span class="text-muted" style="font-size:0.76rem;">Update: <?= e(format_date_id((string)$n['updated_at'], true, true)) ?></span>
                                <div class="table-actions">
                                    <button type="submit"
                                            class="btn btn-outline btn-xs"
                                            data-confirm="Simpan perubahan catatan teknisi ini?"
                                            data-confirm-title="Simpan Catatan"
                                            data-confirm-btn="Ya, Simpan">Simpan Catatan</button>
                                </div>
                            </div>
                        </form>
                        <form method="post" action="<?= e(url('admin/order-detail.php?id=' . $id)) ?>" style="margin-top:6px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= $id ?>">
                            <input type="hidden" name="action" value="delete_note">
                            <input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>">
                            <button type="submit"
                                    class="btn btn-danger-outline btn-xs"
                                    data-confirm="Hapus catatan teknisi ini secara permanen?"
                                    data-confirm-title="Hapus Catatan"
                                    data-confirm-btn="Ya, Hapus"
                                    data-confirm-variant="danger">Hapus</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-inline" style="margin-bottom:14px;">Belum ada catatan teknisi.</div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('admin/order-detail.php?id=' . $id)) ?>" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--gray);">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= $id ?>">
                <input type="hidden" name="action" value="save_note">
                <div class="form-group">
                    <label for="newNoteText" class="form-label">Tambah Catatan Teknisi Baru</label>
                    <textarea id="newNoteText" name="note_text" class="form-control" placeholder="Contoh: LCD mengalami kerusakan. Unit sedang dalam proses penggantian LCD." required></textarea>
                </div>
                <div class="form-actions">
                    <button type="submit"
                            class="btn btn-yellow btn-sm"
                            data-confirm="Tambahkan catatan teknisi baru pada nota ini?"
                            data-confirm-title="Tambah Catatan"
                            data-confirm-btn="Ya, Tambahkan">Tambah Catatan</button>
                </div>
            </form>
        </section>
    </div>

    <!-- Right Column: Quick Status, Payment & Timeline -->
    <div class="dashboard-col">
        <!-- Quick Update Status -->
        <section class="panel-card">
            <div class="panel-card-header">
                <h2 class="panel-title">Update Status Service</h2>
            </div>
            <form method="post" action="<?= e(url('admin/order-detail.php?id=' . $id)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= $id ?>">
                <input type="hidden" name="action" value="update_status">
                <div class="form-group" style="margin-bottom:12px;">
                    <label for="quickStatus" class="form-label">Status Baru</label>
                    <select id="quickStatus" name="service_status" class="form-control">
                        <?php foreach (service_statuses() as $st): ?>
                            <option value="<?= e($st) ?>" <?= $order['service_status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:12px;">
                    <label for="tlDesc" class="form-label">Keterangan Timeline (Opsional)</label>
                    <input type="text" id="tlDesc" name="timeline_description" class="form-control" placeholder="Kosongkan untuk keterangan otomatis">
                </div>
                <button type="submit"
                        class="btn btn-yellow"
                        style="width:100%;"
                        data-confirm="Perbarui status service nota ini dan catat otomatis ke timeline pelanggan?"
                        data-confirm-title="Update Status Service"
                        data-confirm-btn="Ya, Update Status">Update Status &amp; Catat Timeline</button>
            </form>
        </section>

        <!-- Quick Update Payment & Cost -->
        <section class="panel-card">
            <div class="panel-card-header">
                <h2 class="panel-title">Biaya &amp; Pembayaran</h2>
            </div>
            <form method="post" action="<?= e(url('admin/order-detail.php?id=' . $id)) ?>" data-dp-calc>
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= $id ?>">
                <input type="hidden" name="action" value="update_payment">
                <div class="form-grid" style="gap:12px;">
                    <div class="form-group">
                        <label for="estCostQuick" class="form-label">Estimasi Biaya (Rp)</label>
                        <input type="number" id="estCostQuick" name="estimated_cost" class="form-control mono" data-dp-est min="0" step="1000" value="<?= e($order['estimated_cost'] !== null ? (string)(int)$order['estimated_cost'] : '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="finCostQuick" class="form-label">Biaya Akhir (Rp)</label>
                        <input type="number" id="finCostQuick" name="final_cost" class="form-control mono" data-dp-fin min="0" step="1000" value="<?= e($order['final_cost'] !== null ? (string)(int)$order['final_cost'] : '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="payStatusQuick" class="form-label">Status Pembayaran</label>
                        <select id="payStatusQuick" name="payment_status" class="form-control" data-dp-status>
                            <?php foreach (payment_statuses() as $ps): ?>
                                <option value="<?= e($ps) ?>" <?= $order['payment_status'] === $ps ? 'selected' : '' ?>><?= e($ps) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="payMethodQuick" class="form-label">Metode Pembayaran</label>
                        <select id="payMethodQuick" name="payment_method" class="form-control">
                            <?php foreach (payment_methods() as $pm): ?>
                                <option value="<?= e($pm) ?>" <?= ($order['payment_method'] ?? 'Tunai') === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group is-full">
                        <label for="paidAmtQuick" class="form-label">Nominal DP / Sudah Dibayar (Rp)</label>
                        <input type="number" id="paidAmtQuick" name="paid_amount" class="form-control mono" data-dp-paid min="0" step="1000" value="<?= e((string)(int)($order['paid_amount'] ?? 0)) ?>">
                    </div>
                    <div class="form-group is-full">
                        <div class="finance-box" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
                            <div>
                                <div class="info-label">Total Biaya</div>
                                <div class="mono" style="font-weight:700;" data-dp-total>Belum ditentukan</div>
                            </div>
                            <div>
                                <div class="info-label">DP / Dibayar</div>
                                <div class="mono" style="font-weight:700;" data-dp-paid-display>Rp 0</div>
                            </div>
                            <div>
                                <div class="info-label">Sisa Tagihan</div>
                                <div class="finance-amount mono" style="font-size:1.1rem;margin-top:2px;" data-dp-remaining>Rp 0</div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group is-full">
                        <label class="form-check">
                            <input type="checkbox" name="cost_confirmed" value="1" <?= (int)$order['cost_confirmed'] === 1 ? 'checked' : '' ?>>
                            <span>Tampilkan biaya ke pelanggan</span>
                        </label>
                    </div>
                </div>
                <div class="form-actions" style="margin-top:12px;">
                    <button type="submit"
                            class="btn btn-outline"
                            style="width:100%;"
                            data-confirm="Simpan pembaruan biaya dan status pembayaran nota ini?"
                            data-confirm-title="Simpan Biaya &amp; Pembayaran"
                            data-confirm-btn="Ya, Simpan">Simpan Biaya &amp; Pembayaran</button>
                </div>
            </form>
        </section>

        <!-- Timeline & Manual Add -->
        <section class="panel-card">
            <div class="panel-card-header">
                <h2 class="panel-title">Timeline Pengerjaan</h2>
            </div>

            <?php if (empty($timeline)): ?>
                <div class="empty-inline" style="margin-bottom:14px;">Belum ada pembaruan status.</div>
            <?php else: ?>
                <ul class="timeline-list" style="margin-bottom:18px;">
                    <?php
                    $lastIdx = count($timeline) - 1;
                    foreach ($timeline as $idx => $tl):
                        $cls = ($idx === $lastIdx) ? 'is-current' : 'is-done';
                    ?>
                        <li class="timeline-item <?= $cls ?>">
                            <span class="timeline-marker" aria-hidden="true"><?= $cls === 'is-current' ? '●' : '✓' ?></span>
                            <div class="timeline-status"><?= e($tl['status']) ?></div>
                            <div class="timeline-time mono"><?= e(format_date_id((string)$tl['created_at'], true, true)) ?></div>
                            <div class="timeline-desc"><?= e($tl['description']) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <form method="post" action="<?= e(url('admin/order-detail.php?id=' . $id)) ?>" style="padding-top:14px;border-top:1px solid var(--gray);">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= $id ?>">
                <input type="hidden" name="action" value="add_timeline">
                <div class="form-group" style="margin-bottom:10px;">
                    <label for="manualTlStatus" class="form-label">Tambah Log Timeline</label>
                    <input type="text" id="manualTlStatus" name="tl_status" class="form-control" placeholder="Contoh: Penggantian Sparepart" required>
                </div>
                <div class="form-group" style="margin-bottom:10px;">
                    <input type="text" name="tl_description" class="form-control" placeholder="Deskripsi progres pengerjaan..." required>
                </div>
                <button type="submit"
                        class="btn btn-outline btn-sm"
                        style="width:100%;"
                        data-confirm="Tambahkan log timeline pengerjaan ini?"
                        data-confirm-title="Tambah Timeline"
                        data-confirm-btn="Ya, Tambahkan">+ Tambah Timeline</button>
            </form>
        </section>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
