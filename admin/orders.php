<?php
/**
 * Admin Service Orders List (Nota Service)
 * Search by: Nomor Nota, Nama Pelanggan, No. WhatsApp, IMEI, Merk HP, Model HP
 * Supports single delete & select-all bulk delete with CSRF + RKSwal confirmation.
 */

declare(strict_types=1);

$adminPageTitle = 'Nota Service';
$adminActiveMenu = 'orders';

require_once __DIR__ . '/../includes/auth.php';
$currentAdmin = require_admin();

$pdo = db();

// Handle Single & Bulk Delete POST before rendering HTML
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    $returnQuery = trim((string)($_POST['return_query'] ?? ''));
    $redirectTarget = 'admin/orders.php' . ($returnQuery !== '' ? '?' . ltrim($returnQuery, '?') : '');

    if ($action === 'delete_single') {
        $delId = validate_id($_POST['order_id'] ?? null);
        if ($delId === null) {
            flash_set('error', 'ID nota tidak valid.');
            redirect($redirectTarget);
        }

        try {
            $invStmt = $pdo->prepare('SELECT invoice_number FROM service_orders WHERE id = :id LIMIT 1');
            $invStmt->execute(['id' => $delId]);
            $inv = $invStmt->fetchColumn();

            if (!$inv) {
                flash_set('error', 'Nota service tidak ditemukan.');
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM service_notes WHERE service_order_id = :id')->execute(['id' => $delId]);
                $pdo->prepare('DELETE FROM service_timeline WHERE service_order_id = :id')->execute(['id' => $delId]);
                $delStmt = $pdo->prepare('DELETE FROM service_orders WHERE id = :id');
                $delStmt->execute(['id' => $delId]);
                $pdo->commit();
                flash_set('success', "Nota service {$inv} berhasil dihapus.");
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[RK PhoneCare Order Single Delete Error] ' . $e->getMessage());
            flash_set('error', 'Gagal menghapus nota service.');
        }
        redirect($redirectTarget);
    } elseif ($action === 'delete_bulk') {
        $rawIds = $_POST['selected_ids'] ?? [];
        $validIds = [];
        if (is_array($rawIds)) {
            foreach ($rawIds as $rid) {
                $vid = validate_id($rid);
                if ($vid !== null) {
                    $validIds[$vid] = $vid;
                }
            }
        }

        $ids = array_values($validIds);
        if (empty($ids)) {
            flash_set('error', 'Pilih minimal satu nota service untuk dihapus.');
            redirect($redirectTarget);
        }

        try {
            $pdo->beginTransaction();
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("DELETE FROM service_notes WHERE service_order_id IN ({$placeholders})")->execute($ids);
            $pdo->prepare("DELETE FROM service_timeline WHERE service_order_id IN ({$placeholders})")->execute($ids);
            $delStmt = $pdo->prepare("DELETE FROM service_orders WHERE id IN ({$placeholders})");
            $delStmt->execute($ids);
            $deletedCount = $delStmt->rowCount();
            $pdo->commit();

            flash_set('success', "{$deletedCount} nota service berhasil dihapus.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[RK PhoneCare Order Bulk Delete Error] ' . $e->getMessage());
            flash_set('error', 'Gagal menghapus nota service terpilih.');
        }
        redirect($redirectTarget);
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$filterStatus = trim((string)($_GET['status'] ?? ''));
$filterPayment = trim((string)($_GET['payment'] ?? ''));
$filterTech = validate_id($_GET['tech'] ?? null);

$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

$orders = [];
$totalRows = 0;
$technicians = [];

try {
    $technicians = $pdo->query('SELECT id, name FROM technicians ORDER BY name ASC')->fetchAll();

    $where = [];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(o.invoice_number LIKE :q1 OR c.name LIKE :q2 OR c.phone LIKE :q3 OR o.imei LIKE :q4 OR o.device_brand LIKE :q5 OR o.device_model LIKE :q6)';
        $params['q1'] = $like;
        $params['q2'] = $like;
        $params['q3'] = $like;
        $params['q4'] = $like;
        $params['q5'] = $like;
        $params['q6'] = $like;
    }

    if ($filterStatus !== '' && in_array($filterStatus, service_statuses(), true)) {
        $where[] = 'o.service_status = :status';
        $params['status'] = $filterStatus;
    }

    if ($filterPayment !== '' && in_array($filterPayment, payment_statuses(), true)) {
        $where[] = 'o.payment_status = :payment';
        $params['payment'] = $filterPayment;
    }

    if ($filterTech !== null) {
        $where[] = 'o.technician_id = :tech_id';
        $params['tech_id'] = $filterTech;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $countSql = "SELECT COUNT(*)
                 FROM service_orders o
                 INNER JOIN customers c ON c.id = o.customer_id
                 {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRows = (int)$countStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $listSql = "SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, t.name AS technician_name
                FROM service_orders o
                INNER JOIN customers c ON c.id = o.customer_id
                LEFT JOIN technicians t ON t.id = o.technician_id
                {$whereSql}
                ORDER BY o.id DESC
                LIMIT {$perPage} OFFSET {$offset}";
    $listStmt = $pdo->prepare($listSql);
    $listStmt->execute($params);
    $orders = $listStmt->fetchAll();
} catch (Throwable $e) {
    error_log('[RK PhoneCare Orders List Error] ' . $e->getMessage());
    $totalPages = 1;
}

function orders_page_url(int $targetPage, string $q, string $status, string $payment, ?int $tech): string
{
    $query = array_filter([
        'q'       => $q !== '' ? $q : null,
        'status'  => $status !== '' ? $status : null,
        'payment' => $payment !== '' ? $payment : null,
        'tech'    => $tech !== null ? (string)$tech : null,
        'page'    => $targetPage > 1 ? (string)$targetPage : null,
    ], static fn($v) => $v !== null);

    return url('admin/orders.php' . ($query ? '?' . http_build_query($query) : ''));
}

$currentFilterQs = http_build_query(array_filter([
    'q'       => $q !== '' ? $q : null,
    'status'  => $filterStatus !== '' ? $filterStatus : null,
    'payment' => $filterPayment !== '' ? $filterPayment : null,
    'tech'    => $filterTech !== null ? (string)$filterTech : null,
    'page'    => $page > 1 ? (string)$page : null,
], static fn($v) => $v !== null));

require_once __DIR__ . '/../includes/admin-header.php';
?>

<form method="get" action="<?= e(url('admin/orders.php')) ?>" class="filter-bar">
    <div class="filter-group is-wide">
        <label for="searchInput" class="form-label">Pencarian</label>
        <input
            type="text"
            id="searchInput"
            name="q"
            class="form-control"
            value="<?= e($q) ?>"
            placeholder="Nomor Nota, Nama, No. WA, IMEI, Merk, Model..."
        >
    </div>

    <div class="filter-group">
        <label for="statusSelect" class="form-label">Status Service</label>
        <select id="statusSelect" name="status" class="form-control">
            <option value="">Semua Status</option>
            <?php foreach (service_statuses() as $st): ?>
                <option value="<?= e($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="filter-group">
        <label for="paymentSelect" class="form-label">Pembayaran</label>
        <select id="paymentSelect" name="payment" class="form-control">
            <option value="">Semua Pembayaran</option>
            <?php foreach (payment_statuses() as $ps): ?>
                <option value="<?= e($ps) ?>" <?= $filterPayment === $ps ? 'selected' : '' ?>><?= e($ps) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="filter-group">
        <label for="techSelect" class="form-label">Teknisi</label>
        <select id="techSelect" name="tech" class="form-control">
            <option value="">Semua Teknisi</option>
            <?php foreach ($technicians as $tech): ?>
                <option value="<?= (int)$tech['id'] ?>" <?= $filterTech === (int)$tech['id'] ? 'selected' : '' ?>>
                    <?= e($tech['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-yellow">Filter</button>
        <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline">Reset</a>
    </div>
</form>

<section class="panel-card">
    <div class="panel-card-header">
        <h2 class="panel-title">Daftar Nota Service (<?= $totalRows ?>)</h2>
        <a href="<?= e(url('admin/order-create.php')) ?>" class="btn btn-yellow btn-sm">+ Buat Nota Baru</a>
    </div>

    <?php if (empty($orders)): ?>
        <div class="empty-inline">Tidak ada nota service yang sesuai dengan pencarian/filter.</div>
    <?php else: ?>
        <!-- Bulk Delete Toolbar & Standalone Form (row checkboxes bind via HTML5 form="bulkDeleteForm") -->
        <form id="bulkDeleteForm" method="post" action="<?= e(url('admin/orders.php')) ?>" class="bulk-bar">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_bulk">
            <input type="hidden" name="return_query" value="<?= e($currentFilterQs) ?>">

            <div class="bulk-bar-left">
                <label class="bulk-check">
                    <input type="checkbox" id="selectAllOrders">
                    <span>Pilih Semua (Halaman Ini)</span>
                </label>
                <span class="badge badge-gray mono">
                    <span id="bulkSelectedCount">0</span>&nbsp;dipilih
                </span>
            </div>

            <button type="submit"
                    id="bulkDeleteBtn"
                    class="btn btn-danger-outline btn-xs"
                    disabled
                    data-confirm="Hapus nota service yang dipilih secara permanen?"
                    data-confirm-title="Hapus Nota Terpilih"
                    data-confirm-btn="Ya, Hapus Terpilih"
                    data-confirm-variant="danger">
                Hapus Terpilih
            </button>
        </form>

        <div class="table-wrap">
            <table class="data-table responsive-table">
                <thead>
                    <tr>
                        <th style="width:38px;text-align:center;">
                            <input type="checkbox" id="selectAllOrdersHead" class="order-check-input" aria-label="Pilih semua nota">
                        </th>
                        <th>Nomor Nota</th>
                        <th>Pelanggan</th>
                        <th>Perangkat</th>
                        <th>Keluhan</th>
                        <th>Teknisi</th>
                        <th>Estimasi Biaya</th>
                        <th>Status</th>
                        <th>Pembayaran</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $ord): ?>
                        <?php
                        $ordId = (int)$ord['id'];
                        $costVal = ($ord['final_cost'] !== null && (float)$ord['final_cost'] > 0)
                            ? (float)$ord['final_cost']
                            : (float)($ord['estimated_cost'] ?? 0);
                        ?>
                        <tr>
                            <td data-label="Pilih" style="text-align:center;">
                                <input type="checkbox"
                                       form="bulkDeleteForm"
                                       name="selected_ids[]"
                                       value="<?= $ordId ?>"
                                       class="order-check-input order-row-check"
                                       aria-label="Pilih nota <?= e($ord['invoice_number']) ?>">
                            </td>
                            <td data-label="Nomor Nota">
                                <a href="<?= e(url('admin/order-detail.php?id=' . $ordId)) ?>" class="mono text-yellow" style="font-weight:800;">
                                    <?= e($ord['invoice_number']) ?>
                                </a>
                                <div class="text-muted" style="font-size:0.75rem;">
                                    <?= e(format_date_id((string)$ord['received_at'], false, true)) ?>
                                </div>
                            </td>
                            <td data-label="Pelanggan">
                                <div style="font-weight:600;"><?= e($ord['customer_name']) ?></div>
                                <div class="text-muted mono" style="font-size:0.78rem;"><?= e($ord['customer_phone']) ?></div>
                            </td>
                            <td data-label="Perangkat">
                                <div><?= e($ord['device_brand'] . ' ' . $ord['device_model']) ?></div>
                                <?php if (!empty($ord['imei'])): ?>
                                    <div class="text-muted mono" style="font-size:0.74rem;">IMEI: <?= e($ord['imei']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Keluhan" style="max-width:220px;"><?= e($ord['complaint']) ?></td>
                            <td data-label="Teknisi"><?= e($ord['technician_name'] ?: '-') ?></td>
                            <td data-label="Biaya" class="mono">
                                <?= $costVal > 0 ? e(format_rupiah($costVal)) : '<span class="text-muted">Belum ditentukan</span>' ?>
                            </td>
                            <td data-label="Status">
                                <span class="badge <?= e(status_badge_class((string)$ord['service_status'])) ?>">
                                    <?= e($ord['service_status']) ?>
                                </span>
                            </td>
                            <td data-label="Pembayaran">
                                <span class="badge <?= e(payment_badge_class((string)$ord['payment_status'])) ?>">
                                    <?= e($ord['payment_status']) ?>
                                </span>
                                <?php
                                $paidVal = (float)($ord['paid_amount'] ?? 0);
                                if ($paidVal > 0 && $ord['payment_status'] !== 'Lunas'):
                                    $remVal = $costVal > 0 ? max(0.0, $costVal - $paidVal) : null;
                                ?>
                                    <div class="text-muted mono" style="font-size:0.73rem;margin-top:3px;">
                                        DP: <?= e(format_rupiah($paidVal)) ?>
                                        <?= $remVal !== null ? ' • Sisa: ' . e(format_rupiah($remVal)) : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Aksi">
                                <div class="table-actions">
                                    <a href="<?= e(url('admin/order-detail.php?id=' . $ordId)) ?>" class="btn btn-outline btn-xs">Detail</a>
                                    <a href="<?= e(url('admin/order-edit.php?id=' . $ordId)) ?>" class="btn btn-outline btn-xs">Edit</a>
                                    <a href="<?= e(url('admin/order-print.php?id=' . $ordId)) ?>" class="btn btn-outline btn-xs" target="_blank">Cetak</a>
                                    <form method="post" action="<?= e(url('admin/orders.php')) ?>" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_single">
                                        <input type="hidden" name="order_id" value="<?= $ordId ?>">
                                        <input type="hidden" name="return_query" value="<?= e($currentFilterQs) ?>">
                                        <button type="submit"
                                                class="btn btn-danger-outline btn-xs"
                                                data-confirm="Hapus nota <?= e($ord['invoice_number']) ?> (<?= e($ord['customer_name']) ?>) secara permanen?"
                                                data-confirm-title="Hapus Nota Service"
                                                data-confirm-btn="Ya, Hapus"
                                                data-confirm-variant="danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <span>Halaman <?= $page ?> dari <?= $totalPages ?> (Total <?= $totalRows ?> nota)</span>
                <div class="pagination-links">
                    <?php if ($page > 1): ?>
                        <a href="<?= e(orders_page_url($page - 1, $q, $filterStatus, $filterPayment, $filterTech)) ?>" class="page-link">&laquo;</a>
                    <?php endif; ?>
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <a href="<?= e(orders_page_url($p, $q, $filterStatus, $filterPayment, $filterTech)) ?>" class="page-link <?= $p === $page ? 'is-active' : '' ?>">
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="<?= e(orders_page_url($page + 1, $q, $filterStatus, $filterPayment, $filterTech)) ?>" class="page-link">&raquo;</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
