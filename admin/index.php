<?php
/**
 * Admin Dashboard
 * RK PhoneCare Service Management
 */

declare(strict_types=1);

$adminPageTitle = 'Dashboard';
$adminActiveMenu = 'dashboard';

require_once __DIR__ . '/../includes/admin-header.php';

$stats = [
    'total'     => 0,
    'menunggu'  => 0,
    'dikerjakan'=> 0,
    'testing'   => 0,
    'selesai'   => 0,
    'diambil'   => 0,
];
$statusCounts = [];
$recentOrders = [];

try {
    $pdo = db();

    $agg = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN service_status IN ('Menunggu Diagnosa','Sedang Diagnosa','Menunggu Konfirmasi','Menunggu Sparepart') THEN 1 ELSE 0 END) AS menunggu,
            SUM(CASE WHEN service_status = 'Sedang Dikerjakan' THEN 1 ELSE 0 END) AS dikerjakan,
            SUM(CASE WHEN service_status = 'Testing' THEN 1 ELSE 0 END) AS testing,
            SUM(CASE WHEN service_status IN ('Selesai','Siap Diambil') THEN 1 ELSE 0 END) AS selesai,
            SUM(CASE WHEN service_status = 'Sudah Diambil' THEN 1 ELSE 0 END) AS diambil
         FROM service_orders"
    )->fetch();

    if ($agg) {
        $stats = [
            'total'      => (int)$agg['total'],
            'menunggu'   => (int)$agg['menunggu'],
            'dikerjakan' => (int)$agg['dikerjakan'],
            'testing'    => (int)$agg['testing'],
            'selesai'    => (int)$agg['selesai'],
            'diambil'    => (int)$agg['diambil'],
        ];
    }

    $distRows = $pdo->query(
        'SELECT service_status, COUNT(*) AS cnt FROM service_orders GROUP BY service_status ORDER BY cnt DESC'
    )->fetchAll();
    foreach ($distRows as $row) {
        $statusCounts[$row['service_status']] = (int)$row['cnt'];
    }

    $recentOrders = $pdo->query(
        'SELECT o.id, o.invoice_number, o.device_brand, o.device_model, o.service_status, o.payment_status, o.received_at,
                c.name AS customer_name, c.phone AS customer_phone, t.name AS technician_name
         FROM service_orders o
         INNER JOIN customers c ON c.id = o.customer_id
         LEFT JOIN technicians t ON t.id = o.technician_id
         ORDER BY o.id DESC
         LIMIT 8'
    )->fetchAll();
} catch (Throwable $e) {
    error_log('[RK PhoneCare Dashboard Error] ' . $e->getMessage());
}
?>

<!-- Quick Search Bar -->
<form method="get" action="<?= e(url('admin/orders.php')) ?>" class="filter-bar">
    <div class="filter-group is-wide">
        <label for="quickSearch" class="form-label">Pencarian Cepat Nota</label>
        <input
            type="text"
            id="quickSearch"
            name="q"
            class="form-control"
            placeholder="Cari Nomor Nota, Nama Pelanggan, No. WhatsApp, IMEI, Merk/Model HP..."
        >
    </div>
    <button type="submit" class="btn btn-yellow">Cari Nota</button>
    <a href="<?= e(url('admin/order-create.php')) ?>" class="btn btn-outline">+ Buat Nota Baru</a>
</form>

<!-- 6 Summary Cards -->
<section class="stats-grid" aria-label="Statistik Service">
    <div class="stat-card is-highlight">
        <div class="stat-label">TOTAL NOTA</div>
        <div class="stat-value mono"><?= $stats['total'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">MENUNGGU</div>
        <div class="stat-value mono"><?= $stats['menunggu'] ?></div>
    </div>
    <div class="stat-card is-highlight">
        <div class="stat-label">DIKERJAKAN</div>
        <div class="stat-value mono"><?= $stats['dikerjakan'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">TESTING</div>
        <div class="stat-value mono"><?= $stats['testing'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">SELESAI</div>
        <div class="stat-value mono"><?= $stats['selesai'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">SUDAH DIAMBIL</div>
        <div class="stat-value mono"><?= $stats['diambil'] ?></div>
    </div>
</section>

<div class="admin-grid-2">
    <!-- Recent Orders -->
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Nota Service Terbaru</h2>
            <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline btn-xs">Lihat Semua</a>
        </div>

        <?php if (empty($recentOrders)): ?>
            <div class="empty-inline">Belum ada data nota service.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table responsive-table">
                    <thead>
                        <tr>
                            <th>Nota</th>
                            <th>Pelanggan</th>
                            <th>Perangkat</th>
                            <th>Teknisi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $ord): ?>
                            <tr>
                                <td data-label="Nota">
                                    <a href="<?= e(url('admin/order-detail.php?id=' . (int)$ord['id'])) ?>" class="mono text-yellow" style="font-weight:700;">
                                        <?= e($ord['invoice_number']) ?>
                                    </a>
                                </td>
                                <td data-label="Pelanggan">
                                    <div style="font-weight:600;"><?= e($ord['customer_name']) ?></div>
                                    <div class="text-muted mono" style="font-size:0.78rem;"><?= e($ord['customer_phone']) ?></div>
                                </td>
                                <td data-label="Perangkat"><?= e($ord['device_brand'] . ' ' . $ord['device_model']) ?></td>
                                <td data-label="Teknisi"><?= e($ord['technician_name'] ?: '-') ?></td>
                                <td data-label="Status">
                                    <span class="badge <?= e(status_badge_class((string)$ord['service_status'])) ?>">
                                        <?= e($ord['service_status']) ?>
                                    </span>
                                </td>
                                <td data-label="Aksi">
                                    <div class="table-actions">
                                        <a href="<?= e(url('admin/order-detail.php?id=' . (int)$ord['id'])) ?>" class="btn btn-outline btn-xs">Detail</a>
                                        <a href="<?= e(url('admin/order-print.php?id=' . (int)$ord['id'])) ?>" class="btn btn-outline btn-xs" target="_blank">Cetak</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pure CSS Status Distribution -->
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Distribusi Status</h2>
            <span class="text-muted" style="font-size:0.78rem;">Live Data</span>
        </div>

        <?php if ($stats['total'] === 0): ?>
            <div class="empty-inline">Belum ada statistik untuk ditampilkan.</div>
        <?php else: ?>
            <div class="css-bars">
                <?php foreach (service_statuses() as $st):
                    $cnt = $statusCounts[$st] ?? 0;
                    if ($cnt === 0) continue;
                    $pct = $stats['total'] > 0 ? round(($cnt / $stats['total']) * 100, 1) : 0;
                    $isActiveBar = in_array($st, ['Sedang Dikerjakan', 'Testing', 'Sedang Diagnosa'], true);
                ?>
                    <div class="css-bar-row">
                        <div class="css-bar-label" title="<?= e($st) ?>"><?= e($st) ?></div>
                        <div class="css-bar-track">
                            <div class="css-bar-fill <?= $isActiveBar ? '' : 'is-secondary' ?>" style="width: <?= $pct ?>%;"></div>
                        </div>
                        <div class="css-bar-count mono"><?= $cnt ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
