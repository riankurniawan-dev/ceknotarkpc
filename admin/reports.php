<?php
/**
 * Admin Service Reports (Laporan)
 * Filters: tanggal mulai, tanggal akhir, status, teknisi
 * Exports: Cetak A4, Export PDF, Export Excel (.xls)
 */

declare(strict_types=1);

$adminPageTitle = 'Laporan Service';
$adminActiveMenu = 'reports';

require_once __DIR__ . '/../includes/admin-header.php';
require_once __DIR__ . '/../includes/report_helper.php';

$pdo = db();
$technicians = $pdo->query('SELECT id, name FROM technicians ORDER BY name ASC')->fetchAll();

$report = get_report_data($_GET);
$startDate = $report['start_date'];
$endDate = $report['end_date'];
$filterStatus = $report['status'];
$filterTech = $report['tech_id'];
$summary = $report['summary'];
$rows = $report['rows'];

$exportQuery = http_build_query(array_filter([
    'start_date' => $startDate,
    'end_date'   => $endDate,
    'status'     => $filterStatus !== '' ? $filterStatus : null,
    'tech'       => $filterTech !== null ? (string)$filterTech : null,
], static fn($v) => $v !== null));
?>

<form method="get" action="<?= e(url('admin/reports.php')) ?>" class="filter-bar">
    <div class="filter-group">
        <label for="startDate" class="form-label">Tanggal Mulai</label>
        <input type="date" id="startDate" name="start_date" class="form-control" value="<?= e($startDate) ?>">
    </div>
    <div class="filter-group">
        <label for="endDate" class="form-label">Tanggal Akhir</label>
        <input type="date" id="endDate" name="end_date" class="form-control" value="<?= e($endDate) ?>">
    </div>
    <div class="filter-group">
        <label for="repStatus" class="form-label">Status</label>
        <select id="repStatus" name="status" class="form-control">
            <option value="">Semua Status</option>
            <?php foreach (service_statuses() as $st): ?>
                <option value="<?= e($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group">
        <label for="repTech" class="form-label">Teknisi</label>
        <select id="repTech" name="tech" class="form-control">
            <option value="">Semua Teknisi</option>
            <?php foreach ($technicians as $tech): ?>
                <option value="<?= (int)$tech['id'] ?>" <?= $filterTech === (int)$tech['id'] ? 'selected' : '' ?>>
                    <?= e($tech['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-yellow">Terapkan</button>
        <a href="<?= e(url('admin/reports.php')) ?>" class="btn btn-outline">Reset</a>
    </div>
</form>

<section class="stats-grid stats-grid-4" aria-label="Ringkasan Laporan">
    <div class="stat-card is-highlight">
        <div class="stat-label">Total Service</div>
        <div class="stat-value mono"><?= $summary['total'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Service Selesai</div>
        <div class="stat-value mono"><?= $summary['completed'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Service Dibatalkan</div>
        <div class="stat-value mono"><?= $summary['cancelled'] ?></div>
    </div>
    <div class="stat-card is-highlight">
        <div class="stat-label">Pendapatan (Lunas)</div>
        <div class="stat-value mono" style="font-size:1.35rem;"><?= e(format_rupiah($summary['revenue'])) ?></div>
    </div>
</section>

<section class="panel-card">
    <div class="panel-card-header">
        <h2 class="panel-title">Tabel Laporan Service (<?= e(format_date_id($startDate, false, true)) ?> – <?= e(format_date_id($endDate, false, true)) ?>)</h2>
        <div class="table-actions">
            <a href="<?= e(url('admin/report-print.php?' . $exportQuery)) ?>" target="_blank" class="btn btn-outline btn-xs">Cetak A4</a>
            <a href="<?= e(url('admin/report-export.php?type=pdf&' . $exportQuery)) ?>" class="btn btn-yellow btn-xs">Export PDF (A4)</a>
            <a href="<?= e(url('admin/report-export.php?type=excel&' . $exportQuery)) ?>" class="btn btn-outline btn-xs">Export Excel (.xls)</a>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="empty-inline">Tidak ada data service pada rentang filter ini.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table responsive-table">
                <thead>
                    <tr>
                        <th>Nota</th>
                        <th>Tanggal Masuk</th>
                        <th>Pelanggan</th>
                        <th>Perangkat</th>
                        <th>Teknisi</th>
                        <th>Status</th>
                        <th>Pembayaran</th>
                        <th>Metode</th>
                        <th>Biaya</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $rowCost = ($row['final_cost'] !== null && (float)$row['final_cost'] > 0)
                            ? (float)$row['final_cost']
                            : (float)($row['estimated_cost'] ?? 0);
                        ?>
                        <tr>
                            <td data-label="Nota">
                                <a href="<?= e(url('admin/order-detail.php?id=' . (int)$row['id'])) ?>" class="mono text-yellow" style="font-weight:700;">
                                    <?= e($row['invoice_number']) ?>
                                </a>
                            </td>
                            <td data-label="Tanggal Masuk"><?= e(format_date_id((string)$row['received_at'], false, true)) ?></td>
                            <td data-label="Pelanggan"><?= e($row['customer_name']) ?></td>
                            <td data-label="Perangkat"><?= e($row['device_brand'] . ' ' . $row['device_model']) ?></td>
                            <td data-label="Teknisi"><?= e($row['technician_name'] ?: '-') ?></td>
                            <td data-label="Status">
                                <span class="badge <?= e(status_badge_class((string)$row['service_status'])) ?>">
                                    <?= e($row['service_status']) ?>
                                </span>
                            </td>
                            <td data-label="Pembayaran">
                                <span class="badge <?= e(payment_badge_class((string)$row['payment_status'])) ?>">
                                    <?= e($row['payment_status']) ?>
                                </span>
                            </td>
                            <td data-label="Metode"><?= e($row['payment_method'] ?? 'Tunai') ?></td>
                            <td data-label="Biaya" class="mono">
                                <?= $rowCost > 0 ? e(format_rupiah($rowCost)) : '<span class="text-muted">-</span>' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
