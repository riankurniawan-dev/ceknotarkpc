<?php
/**
 * Admin Service Orders List (Nota Service)
 * Search by: Nomor Nota, Nama Pelanggan, No. WhatsApp, IMEI, Merk HP, Model HP
 */

declare(strict_types=1);

$adminPageTitle = 'Nota Service';
$adminActiveMenu = 'orders';

require_once __DIR__ . '/../includes/admin-header.php';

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
    $pdo = db();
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
        <div class="table-wrap">
            <table class="data-table responsive-table">
                <thead>
                    <tr>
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
                        $costVal = ($ord['final_cost'] !== null && (float)$ord['final_cost'] > 0)
                            ? (float)$ord['final_cost']
                            : (float)($ord['estimated_cost'] ?? 0);
                        ?>
                        <tr>
                            <td data-label="Nomor Nota">
                                <a href="<?= e(url('admin/order-detail.php?id=' . (int)$ord['id'])) ?>" class="mono text-yellow" style="font-weight:800;">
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
                                    <a href="<?= e(url('admin/order-detail.php?id=' . (int)$ord['id'])) ?>" class="btn btn-outline btn-xs">Detail</a>
                                    <a href="<?= e(url('admin/order-edit.php?id=' . (int)$ord['id'])) ?>" class="btn btn-outline btn-xs">Edit</a>
                                    <a href="<?= e(url('admin/order-print.php?id=' . (int)$ord['id'])) ?>" class="btn btn-outline btn-xs" target="_blank">Cetak</a>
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
