<?php
/**
 * Admin Report A4 Print View
 * Fixed A4 Portrait Layout (@page size: A4; margin: 12mm)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/report_helper.php';

require_admin();

$report = get_report_data($_GET);
$settings = get_settings();

$exportQuery = http_build_query(array_filter([
    'start_date' => $report['start_date'],
    'end_date'   => $report['end_date'],
    'status'     => $report['status'] !== '' ? $report['status'] : null,
    'tech'       => $report['tech_id'] !== null ? (string)$report['tech_id'] : null,
], static fn($v) => $v !== null));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan A4 Service | <?= e($settings['shop_name']) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 20px;
            background: #111111;
            color: #0A0A0A;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            font-size: 11px;
            line-height: 1.4;
        }
        .toolbar {
            width: 210mm;
            max-width: 100%;
            margin: 0 auto 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .toolbar-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 14px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #3A3A3A;
            background: #1C1C1C;
            color: #F5F5F5;
        }
        .btn-yellow {
            background: #F5C400;
            border-color: #F5C400;
            color: #0A0A0A;
        }
        .a4-sheet {
            width: 210mm;
            min-height: 297mm;
            max-width: 100%;
            margin: 0 auto;
            background: #FFFFFF;
            color: #0A0A0A;
            padding: 12mm;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.5);
        }
        .mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }
        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            border-bottom: 2px solid #0A0A0A;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .brand-title {
            font-size: 17px;
            font-weight: 900;
            letter-spacing: 0.05em;
        }
        .brand-meta {
            font-size: 10px;
            color: #3A3A3A;
            margin-top: 2px;
        }
        .report-doc-meta {
            text-align: right;
            font-size: 10px;
        }
        .report-doc-title {
            font-size: 13px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .filter-summary {
            background: #F5F5F5;
            border: 1px solid #CCCCCC;
            border-left: 4px solid #F5C400;
            padding: 7px 10px;
            margin-bottom: 12px;
            font-size: 10px;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
            margin-bottom: 14px;
        }
        .kpi-box {
            border: 1px solid #BDBDBD;
            border-top: 3px solid #0A0A0A;
            padding: 8px 10px;
            background: #FAFAFA;
        }
        .kpi-box.is-yellow {
            border-top-color: #F5C400;
        }
        .kpi-label {
            font-size: 9px;
            font-weight: 800;
            text-transform: uppercase;
            color: #4A4A4A;
        }
        .kpi-value {
            font-size: 14px;
            font-weight: 800;
            margin-top: 3px;
            color: #0A0A0A;
        }
        table.a4-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 9.5px;
        }
        table.a4-table thead {
            display: table-header-group;
        }
        table.a4-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        table.a4-table th {
            background: #111111;
            color: #F5C400;
            font-weight: 800;
            text-transform: uppercase;
            font-size: 8.5px;
            letter-spacing: 0.04em;
            padding: 6px 5px;
            border: 1px solid #111111;
            text-align: left;
        }
        table.a4-table td {
            padding: 5px;
            border: 1px solid #CCCCCC;
            vertical-align: top;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        table.a4-table tbody tr:nth-child(even) {
            background: #F7F7F7;
        }
        table.a4-table tfoot td {
            background: #F5C400;
            color: #0A0A0A;
            font-weight: 800;
            padding: 7px 6px;
            border: 1px solid #0A0A0A;
            font-size: 10px;
        }
        .text-center { text-align: center !important; }
        .text-right { text-align: right !important; }
        .sign-footer {
            margin-top: 24px;
            display: flex;
            justify-content: flex-end;
            page-break-inside: avoid;
        }
        .sign-box {
            width: 180px;
            text-align: center;
            font-size: 10px;
        }
        .sign-line {
            margin-top: 44px;
            border-top: 1px solid #0A0A0A;
            padding-top: 4px;
            font-weight: 700;
        }
        @media print {
            body {
                background: #FFFFFF;
                padding: 0;
            }
            .toolbar {
                display: none !important;
            }
            .a4-sheet {
                width: 100%;
                min-height: auto;
                padding: 0;
                box-shadow: none;
            }
            table.a4-table th {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            table.a4-table tfoot td,
            .kpi-box.is-yellow,
            .filter-summary {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <div class="toolbar-group">
        <a href="<?= e(url('admin/reports.php?' . $exportQuery)) ?>" class="btn">← Kembali ke Laporan</a>
        <a href="<?= e(url('admin/report-export.php?type=pdf&' . $exportQuery)) ?>" class="btn">Download PDF</a>
        <a href="<?= e(url('admin/report-export.php?type=excel&' . $exportQuery)) ?>" class="btn">Download Excel (.xls)</a>
    </div>
    <button type="button" class="btn btn-yellow" onclick="window.print()">Cetak Kertas A4 / Simpan PDF</button>
</div>

<div class="a4-sheet">
    <header class="report-header">
        <div>
            <div class="brand-title"><?= e($settings['shop_name']) ?></div>
            <div class="brand-meta"><?= e($settings['shop_address']) ?></div>
            <div class="brand-meta">WhatsApp: +<?= e(whatsapp_intl_phone($settings['whatsapp_number'])) ?></div>
        </div>
        <div class="report-doc-meta">
            <div class="report-doc-title">Laporan Service HP</div>
            <div>Format: Kertas A4 (210 &times; 297 mm)</div>
            <div>Dicetak: <?= e(date('d/m/Y H:i')) ?></div>
        </div>
    </header>

    <div class="filter-summary">
        <span><strong>Periode:</strong> <?= e(format_date_id($report['start_date'], false, true)) ?> – <?= e(format_date_id($report['end_date'], false, true)) ?></span>
        <span><strong>Status:</strong> <?= e($report['status'] !== '' ? $report['status'] : 'Semua Status') ?></span>
        <span><strong>Teknisi:</strong> <?= e($report['tech_name']) ?></span>
    </div>

    <div class="kpi-grid">
        <div class="kpi-box is-yellow">
            <div class="kpi-label">Total Service</div>
            <div class="kpi-value mono"><?= $report['summary']['total'] ?></div>
        </div>
        <div class="kpi-box">
            <div class="kpi-label">Service Selesai</div>
            <div class="kpi-value mono"><?= $report['summary']['completed'] ?></div>
        </div>
        <div class="kpi-box">
            <div class="kpi-label">Dibatalkan</div>
            <div class="kpi-value mono"><?= $report['summary']['cancelled'] ?></div>
        </div>
        <div class="kpi-box is-yellow">
            <div class="kpi-label">Pendapatan (Lunas)</div>
            <div class="kpi-value mono"><?= e(format_rupiah($report['summary']['revenue'])) ?></div>
        </div>
    </div>

    <table class="a4-table">
        <thead>
            <tr>
                <th style="width:5%;" class="text-center">No</th>
                <th style="width:15%;">No. Nota</th>
                <th style="width:10%;" class="text-center">Tanggal</th>
                <th style="width:15%;">Pelanggan</th>
                <th style="width:17%;">Perangkat</th>
                <th style="width:11%;">Teknisi</th>
                <th style="width:14%;">Status</th>
                <th style="width:13%;" class="text-right">Biaya</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($report['rows'])): ?>
                <tr>
                    <td colspan="8" class="text-center" style="padding:14px;">Tidak ada data service pada filter ini.</td>
                </tr>
            <?php else: ?>
                <?php $no = 1; foreach ($report['rows'] as $row):
                    $rowCost = ($row['final_cost'] !== null && (float)$row['final_cost'] > 0)
                        ? (float)$row['final_cost']
                        : (float)($row['estimated_cost'] ?? 0);
                ?>
                    <tr>
                        <td class="text-center mono"><?= $no++ ?></td>
                        <td class="mono" style="font-weight:700;"><?= e($row['invoice_number']) ?></td>
                        <td class="text-center mono"><?= e(date('d/m/Y', strtotime((string)$row['received_at']))) ?></td>
                        <td>
                            <div><?= e($row['customer_name']) ?></div>
                            <div class="mono" style="font-size:8.5px;color:#555;"><?= e($row['customer_phone']) ?></div>
                        </td>
                        <td><?= e($row['device_brand'] . ' ' . $row['device_model']) ?></td>
                        <td><?= e($row['technician_name'] ?: '-') ?></td>
                        <td>
                            <div><?= e($row['service_status']) ?></div>
                            <div style="font-size:8px;color:#444;">(<?= e($row['payment_status']) ?>)</div>
                        </td>
                        <td class="text-right mono"><?= $rowCost > 0 ? e(format_rupiah($rowCost)) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="7" class="text-right">TOTAL PENDAPATAN (STATUS PEMBAYARAN LUNAS)</td>
                <td class="text-right mono"><?= e(format_rupiah($report['summary']['revenue'])) ?></td>
            </tr>
        </tfoot>
    </table>

    <div class="sign-footer">
        <div class="sign-box">
            <div>Penanggung Jawab,</div>
            <div class="sign-line"><?= e($settings['shop_name']) ?></div>
        </div>
    </div>
</div>
</body>
</html>
