<?php
/**
 * Kasir POS Dashboard (/kasir/index.php)
 * RK PhoneCare Cashier Portal
 */

declare(strict_types=1);

$kasirPageTitle = 'Antrean & Kasir';
$kasirActiveMenu = 'pos';

require_once __DIR__ . '/../includes/kasir-header.php';

$pdo = db();
$q = trim((string)($_GET['q'] ?? ''));
$tab = trim((string)($_GET['tab'] ?? 'active'));
if (!in_array($tab, ['active', 'unpaid', 'ready', 'done'], true)) {
    $tab = 'active';
}

$kpi = [
    'ready'       => 0,
    'unpaid'      => 0,
    'paid_today'  => 0,
    'cash_today'  => 0.0,
];
$orders = [];

try {
    $kpiRow = $pdo->query(
        "SELECT
            SUM(CASE WHEN service_status IN ('Selesai','Siap Diambil') THEN 1 ELSE 0 END) AS ready_cnt,
            SUM(CASE WHEN service_status != 'Dibatalkan' AND payment_status != 'Lunas' THEN 1 ELSE 0 END) AS unpaid_cnt,
            SUM(CASE WHEN payment_status = 'Lunas' AND DATE(updated_at) = CURDATE() THEN 1 ELSE 0 END) AS paid_today,
            COALESCE(SUM(CASE WHEN payment_status = 'Lunas' AND service_status != 'Dibatalkan' AND DATE(updated_at) = CURDATE()
                THEN COALESCE(NULLIF(final_cost, 0), estimated_cost, 0) ELSE 0 END), 0) AS cash_today
         FROM service_orders"
    )->fetch();

    if ($kpiRow) {
        $kpi = [
            'ready'      => (int)$kpiRow['ready_cnt'],
            'unpaid'     => (int)$kpiRow['unpaid_cnt'],
            'paid_today' => (int)$kpiRow['paid_today'],
            'cash_today' => (float)$kpiRow['cash_today'],
        ];
    }

    $where = [];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(o.invoice_number LIKE :q1 OR c.name LIKE :q2 OR c.phone LIKE :q3 OR o.device_brand LIKE :q4 OR o.device_model LIKE :q5)';
        $params = [
            'q1' => $like,
            'q2' => $like,
            'q3' => $like,
            'q4' => $like,
            'q5' => $like,
        ];
    }

    if ($tab === 'unpaid') {
        $where[] = "o.service_status != 'Dibatalkan' AND o.payment_status != 'Lunas'";
    } elseif ($tab === 'ready') {
        $where[] = "o.service_status IN ('Selesai','Siap Diambil')";
    } elseif ($tab === 'done') {
        $where[] = "(o.payment_status = 'Lunas' OR o.service_status = 'Sudah Diambil')";
    } else {
        $where[] = "o.service_status != 'Dibatalkan'";
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = $pdo->prepare(
        "SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, t.name AS technician_name
         FROM service_orders o
         INNER JOIN customers c ON c.id = o.customer_id
         LEFT JOIN technicians t ON t.id = o.technician_id
         {$whereSql}
         ORDER BY FIELD(o.service_status, 'Siap Diambil', 'Selesai', 'Testing', 'Sedang Dikerjakan', 'Menunggu Konfirmasi', 'Menunggu Sparepart', 'Sedang Diagnosa', 'Menunggu Diagnosa', 'Sudah Diambil', 'Dibatalkan'), o.id DESC
         LIMIT 50"
    );
    $stmt->execute($params);
    $orders = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('[RK PhoneCare Kasir Index Error] ' . $e->getMessage());
}
?>

<section class="stats-grid stats-grid-4" aria-label="Ringkasan Kasir">
    <div class="stat-card is-highlight">
        <div class="stat-label">Siap Diambil</div>
        <div class="stat-value mono"><?= $kpi['ready'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Belum Lunas</div>
        <div class="stat-value mono"><?= $kpi['unpaid'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Lunas Hari Ini</div>
        <div class="stat-value mono"><?= $kpi['paid_today'] ?></div>
    </div>
    <div class="stat-card is-highlight">
        <div class="stat-label">Pemasukan Hari Ini</div>
        <div class="stat-value mono" style="font-size:1.3rem;"><?= e(format_rupiah($kpi['cash_today'])) ?></div>
    </div>
</section>

<form method="get" action="<?= e(url('kasir/index.php')) ?>" class="filter-bar">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="filter-group is-wide">
        <label for="kasirSearch" class="form-label">Cari Nota / Pelanggan / HP</label>
        <input
            type="text"
            id="kasirSearch"
            name="q"
            class="form-control"
            value="<?= e($q) ?>"
            placeholder="Ketik nomor nota (RKPC-...), nama pelanggan, no. WA, atau model HP..."
        >
    </div>
    <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-yellow">Cari</button>
        <a href="<?= e(url('kasir/index.php')) ?>" class="btn btn-outline">Reset</a>
    </div>
</form>

<div class="search-tabs" style="margin-bottom:16px;">
    <?php
    $tabs = [
        'active' => 'Semua Aktif',
        'unpaid' => 'Perlu Pembayaran',
        'ready'  => 'Siap Diambil',
        'done'   => 'Lunas / Sudah Diambil',
    ];
    foreach ($tabs as $tKey => $tLabel):
        $tUrl = url('kasir/index.php?' . http_build_query(array_filter(['tab' => $tKey, 'q' => $q ?: null])));
    ?>
        <a href="<?= e($tUrl) ?>" class="search-tab <?= $tab === $tKey ? 'is-active' : '' ?>"><?= e($tLabel) ?></a>
    <?php endforeach; ?>
</div>

<section class="panel-card">
    <div class="panel-card-header">
        <h2 class="panel-title">Antrean Transaksi Kasir (<?= count($orders) ?>)</h2>
        <a href="<?= e(url('kasir/create.php')) ?>" class="btn btn-yellow btn-sm">+ Terima Unit Baru</a>
    </div>

    <?php if (empty($orders)): ?>
        <div class="empty-inline">Tidak ada nota service pada antrean ini.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table responsive-table">
                <thead>
                    <tr>
                        <th>Nomor Nota</th>
                        <th>Pelanggan</th>
                        <th>Perangkat</th>
                        <th>Status Service</th>
                        <th>Tagihan</th>
                        <th>Pembayaran</th>
                        <th>Aksi Kasir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $ord): ?>
                        <?php
                        $bill = ($ord['final_cost'] !== null && (float)$ord['final_cost'] > 0)
                            ? (float)$ord['final_cost']
                            : (float)($ord['estimated_cost'] ?? 0);
                        ?>
                        <tr>
                            <td data-label="Nomor Nota">
                                <span class="mono text-yellow" style="font-weight:800;"><?= e($ord['invoice_number']) ?></span>
                                <div class="text-muted" style="font-size:0.75rem;"><?= e(format_date_id((string)$ord['received_at'], false, true)) ?></div>
                            </td>
                            <td data-label="Pelanggan">
                                <div style="font-weight:600;"><?= e($ord['customer_name']) ?></div>
                                <div class="text-muted mono" style="font-size:0.78rem;"><?= e($ord['customer_phone']) ?></div>
                            </td>
                            <td data-label="Perangkat"><?= e($ord['device_brand'] . ' ' . $ord['device_model']) ?></td>
                            <td data-label="Status Service">
                                <span class="badge <?= e(status_badge_class((string)$ord['service_status'])) ?>">
                                    <?= e($ord['service_status']) ?>
                                </span>
                            </td>
                            <td data-label="Tagihan" class="mono">
                                <?= $bill > 0 ? e(format_rupiah($bill)) : '<span class="text-muted">Belum ditentukan</span>' ?>
                            </td>
                            <td data-label="Pembayaran">
                                <span class="badge <?= e(payment_badge_class((string)$ord['payment_status'])) ?>">
                                    <?= e($ord['payment_status']) ?>
                                </span>
                                <?php if (!empty($ord['payment_method']) && $ord['payment_status'] !== 'Belum Dibayar'): ?>
                                    <div class="text-muted" style="font-size:0.74rem;margin-top:2px;"><?= e($ord['payment_method']) ?></div>
                                <?php endif; ?>
                                <?php
                                $paidVal = (float)($ord['paid_amount'] ?? 0);
                                if ($paidVal > 0 && $ord['payment_status'] !== 'Lunas'):
                                    $remVal = $bill > 0 ? max(0.0, $bill - $paidVal) : null;
                                ?>
                                    <div class="text-muted mono" style="font-size:0.73rem;margin-top:2px;">
                                        DP: <?= e(format_rupiah($paidVal)) ?>
                                        <?= $remVal !== null ? ' • Sisa: ' . e(format_rupiah($remVal)) : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Aksi Kasir">
                                <div class="table-actions">
                                    <a href="<?= e(url('kasir/pay.php?id=' . (int)$ord['id'])) ?>" class="btn btn-yellow btn-xs">Proses Bayar</a>
                                    <a href="<?= e(url('kasir/receipt.php?id=' . (int)$ord['id'])) ?>" target="_blank" class="btn btn-outline btn-xs">Struk</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/kasir-footer.php'; ?>
