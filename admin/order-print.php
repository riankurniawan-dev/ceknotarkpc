<?php
/**
 * Print Nota Service (Thermal 80mm & Standard A4/A5 compatible)
 * RK PhoneCare Service Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

require_admin();

$id = validate_id($_GET['id'] ?? null);
if ($id === null) {
    exit('ID nota tidak valid.');
}

$format = ($_GET['format'] ?? 'a4') === 'thermal' ? 'thermal' : 'a4';
$settings = get_settings();

try {
    $stmt = db()->prepare(
        'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, c.address AS customer_address,
                t.name AS technician_name
         FROM service_orders o
         INNER JOIN customers c ON c.id = o.customer_id
         LEFT JOIN technicians t ON t.id = o.technician_id
         WHERE o.id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $id]);
    $order = $stmt->fetch();
} catch (Throwable $e) {
    error_log('[RK PhoneCare Print Error] ' . $e->getMessage());
    $order = false;
}

if (!$order) {
    exit('Nota service tidak ditemukan.');
}

$displayCost = null;
if ((int)$order['cost_confirmed'] === 1) {
    $rawCost = ($order['final_cost'] !== null && (float)$order['final_cost'] > 0)
        ? (float)$order['final_cost']
        : (float)($order['estimated_cost'] ?? 0);
    if ($rawCost > 0) {
        $displayCost = $rawCost;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Nota <?= e($order['invoice_number']) ?> | <?= e($settings['shop_name']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 20px;
            background: #111111;
            color: #0A0A0A;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        }
        .toolbar {
            max-width: 780px;
            margin: 0 auto 16px;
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
            padding: 9px 16px;
            border-radius: 5px;
            font-size: 13px;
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
        .btn.is-active {
            border-color: #F5C400;
            color: #F5C400;
        }
        .sheet {
            background: #FFFFFF;
            color: #0A0A0A;
            margin: 0 auto;
            padding: 24px;
            border-radius: 4px;
        }
        .sheet.is-a4 {
            max-width: 780px;
        }
        .sheet.is-thermal {
            width: 80mm;
            max-width: 100%;
            padding: 12px 10px;
            font-size: 12px;
        }
        .mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }
        .receipt-head {
            border-bottom: 2px solid #0A0A0A;
            padding-bottom: 12px;
            margin-bottom: 14px;
            display: flex;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .is-thermal .receipt-head {
            display: block;
            text-align: center;
            border-bottom-style: dashed;
        }
        .shop-name {
            font-size: 20px;
            font-weight: 900;
            letter-spacing: 0.05em;
        }
        .is-thermal .shop-name { font-size: 16px; }
        .shop-sub { font-size: 11px; color: #3A3A3A; margin-top: 2px; }
        .inv-box { text-align: right; }
        .is-thermal .inv-box { text-align: center; margin-top: 8px; }
        .inv-num { font-size: 18px; font-weight: 800; }
        .is-thermal .inv-num { font-size: 14px; }
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-bottom: 14px;
        }
        .is-thermal .grid-2 {
            grid-template-columns: 1fr;
            gap: 8px;
        }
        .box {
            border: 1px solid #CCCCCC;
            padding: 10px 12px;
        }
        .is-thermal .box {
            border: none;
            border-bottom: 1px dashed #999999;
            padding: 6px 0;
        }
        .box-title {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            color: #3A3A3A;
            margin-bottom: 6px;
        }
        .kv { margin-bottom: 4px; font-size: 13px; }
        .is-thermal .kv { font-size: 11.5px; }
        .kv strong { display: inline-block; min-width: 115px; }
        .is-thermal .kv strong { min-width: 92px; }
        .summary-strip {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 2px solid #0A0A0A;
            padding: 10px 14px;
            margin-top: 10px;
            font-weight: 800;
            flex-wrap: wrap;
            gap: 8px;
        }
        .is-thermal .summary-strip {
            display: block;
            border: 1px dashed #0A0A0A;
            padding: 8px;
        }
        .sign-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-top: 28px;
            text-align: center;
            font-size: 12px;
        }
        .is-thermal .sign-row {
            grid-template-columns: 1fr;
            gap: 12px;
            margin-top: 14px;
        }
        .sign-space { height: 48px; }
        .is-thermal .sign-space { height: 24px; }
        .footer-note {
            margin-top: 14px;
            font-size: 11px;
            color: #3A3A3A;
            border-top: 1px dashed #999999;
            padding-top: 8px;
            text-align: center;
        }
        @media print {
            body {
                background: #FFFFFF;
                padding: 0;
            }
            .toolbar {
                display: none !important;
            }
            .sheet {
                box-shadow: none;
                border-radius: 0;
                margin: 0;
            }
            .sheet.is-a4 {
                max-width: 100%;
                padding: 10mm;
            }
            .sheet.is-thermal {
                width: 78mm;
                padding: 2mm;
            }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <div class="toolbar-group">
        <a href="<?= e(url('admin/order-detail.php?id=' . $id)) ?>" class="btn">← Kembali</a>
        <a href="<?= e(url('admin/order-print.php?id=' . $id . '&format=a4')) ?>" class="btn <?= $format === 'a4' ? 'is-active' : '' ?>">Format A4 / Standar</a>
        <a href="<?= e(url('admin/order-print.php?id=' . $id . '&format=thermal')) ?>" class="btn <?= $format === 'thermal' ? 'is-active' : '' ?>">Format Thermal 80mm</a>
    </div>
    <button type="button" class="btn btn-yellow" onclick="window.print()">Cetak Nota</button>
</div>

<div class="sheet <?= $format === 'thermal' ? 'is-thermal' : 'is-a4' ?>">
    <div class="receipt-head">
        <div>
            <div class="shop-name"><?= e($settings['shop_name']) ?></div>
            <div class="shop-sub"><?= e($settings['shop_tagline']) ?></div>
            <div class="shop-sub"><?= e($settings['shop_address']) ?> • WA: +<?= e(whatsapp_intl_phone($settings['whatsapp_number'])) ?></div>
        </div>
        <div class="inv-box">
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;">NOTA TANDA TERIMA SERVICE</div>
            <div class="inv-num mono"><?= e($order['invoice_number']) ?></div>
            <div style="font-size:11px;">Masuk: <?= e(format_date_id((string)$order['received_at'], true, true)) ?></div>
        </div>
    </div>

    <div class="grid-2">
        <div class="box">
            <div class="box-title">Data Pelanggan</div>
            <div class="kv"><strong>Nama</strong>: <?= e($order['customer_name']) ?></div>
            <div class="kv"><strong>WhatsApp</strong>: <span class="mono"><?= e($order['customer_phone']) ?></span></div>
            <?php if (!empty($order['customer_address'])): ?>
                <div class="kv"><strong>Alamat</strong>: <?= e($order['customer_address']) ?></div>
            <?php endif; ?>
        </div>

        <div class="box">
            <div class="box-title">Data Perangkat</div>
            <div class="kv"><strong>Perangkat</strong>: <?= e($order['device_brand'] . ' ' . $order['device_model']) ?></div>
            <div class="kv"><strong>IMEI</strong>: <span class="mono"><?= e($order['imei'] ?: '-') ?></span></div>
            <div class="kv"><strong>Warna</strong>: <?= e($order['device_color'] ?: '-') ?></div>
            <div class="kv"><strong>Kelengkapan</strong>: <?= e($order['device_accessories'] ?: '-') ?></div>
        </div>
    </div>

    <div class="box">
        <div class="box-title">Detail Service</div>
        <div class="kv"><strong>Kategori</strong>: <?= e($order['service_category']) ?></div>
        <div class="kv"><strong>Keluhan</strong>: <?= e($order['complaint']) ?></div>
        <?php if (!empty($order['device_condition'])): ?>
            <div class="kv"><strong>Kondisi Unit</strong>: <?= e($order['device_condition']) ?></div>
        <?php endif; ?>
        <?php if (!empty($order['diagnosis'])): ?>
            <div class="kv"><strong>Diagnosa</strong>: <?= e($order['diagnosis']) ?></div>
        <?php endif; ?>
        <div class="kv"><strong>Teknisi</strong>: <?= e($order['technician_name'] ?: 'Menunggu penugasan') ?></div>
        <div class="kv"><strong>Estimasi Selesai</strong>: <?= !empty($order['estimated_completed_at']) ? e(format_date_id((string)$order['estimated_completed_at'])) : 'Menunggu diagnosa' ?></div>
    </div>

    <?php
    $paidAmt = (float)($order['paid_amount'] ?? 0);
    $remAmt = ($displayCost !== null) ? max(0.0, $displayCost - $paidAmt) : null;
    ?>
    <div class="summary-strip">
        <div>STATUS: <?= e(strtoupper((string)$order['service_status'])) ?></div>
        <div>BIAYA: <span class="mono"><?= $displayCost !== null ? e(format_rupiah($displayCost)) : 'Belum ditentukan' ?></span></div>
        <?php if ($paidAmt > 0): ?>
            <div>DP / DIBAYAR: <span class="mono"><?= e(format_rupiah($paidAmt)) ?></span></div>
            <?php if ($remAmt !== null): ?>
                <div>SISA: <span class="mono"><?= e(format_rupiah($remAmt)) ?></span></div>
            <?php endif; ?>
        <?php endif; ?>
        <div>PEMBAYARAN: <?= e(strtoupper((string)$order['payment_status'])) ?></div>
    </div>

    <div class="sign-row">
        <div>
            <div>Pelanggan</div>
            <div class="sign-space"></div>
            <div>( <?= e($order['customer_name']) ?> )</div>
        </div>
        <div>
            <div>Petugas / Teknisi</div>
            <div class="sign-space"></div>
            <div>( <?= e($order['technician_name'] ?: $settings['shop_name']) ?> )</div>
        </div>
    </div>

    <div class="footer-note">
        Cek status service online dengan memasukkan nomor nota <strong class="mono"><?= e($order['invoice_number']) ?></strong>.<br>
        Terima kasih telah mempercayakan perangkat Anda kepada <?= e($settings['shop_name']) ?>.
    </div>
</div>
</body>
</html>
