<?php
/**
 * Kasir Receipt Print (/kasir/receipt.php)
 * Thermal 80mm & A4 Receipt for Cashier
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

require_kasir();

$id = validate_id($_GET['id'] ?? null);
if ($id === null) {
    exit('ID nota tidak valid.');
}

$format = ($_GET['format'] ?? 'thermal') === 'a4' ? 'a4' : 'thermal';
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
    error_log('[RK PhoneCare Kasir Receipt Error] ' . $e->getMessage());
    $order = false;
}

if (!$order) {
    exit('Nota service tidak ditemukan.');
}

$displayCost = null;
if ((int)$order['cost_confirmed'] === 1 || (float)($order['final_cost'] ?? 0) > 0) {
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
    <title>Struk Kasir <?= e($order['invoice_number']) ?> | <?= e($settings['shop_name']) ?></title>
    <style>
        @page {
            size: <?= $format === 'a4' ? 'A4 portrait' : '80mm auto' ?>;
            margin: <?= $format === 'a4' ? '12mm' : '3mm' ?>;
        }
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
            margin: 0 auto 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .toolbar-group { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn {
            display: inline-flex;
            align-items: center;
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
        .btn-yellow { background: #F5C400; border-color: #F5C400; color: #0A0A0A; }
        .btn.is-active { border-color: #F5C400; color: #F5C400; }
        .sheet {
            background: #FFFFFF;
            color: #0A0A0A;
            margin: 0 auto;
            padding: 20px;
        }
        .sheet.is-a4 { width: 210mm; max-width: 100%; }
        .sheet.is-thermal { width: 80mm; max-width: 100%; padding: 10px; font-size: 11.5px; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; }
        .head { border-bottom: 2px dashed #0A0A0A; padding-bottom: 8px; margin-bottom: 10px; text-align: center; }
        .shop { font-size: 16px; font-weight: 900; letter-spacing: 0.05em; }
        .sub { font-size: 10px; color: #3A3A3A; margin-top: 2px; }
        .inv { font-size: 14px; font-weight: 800; margin-top: 6px; }
        .sec { border-bottom: 1px dashed #888; padding: 7px 0; }
        .row { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 3px; }
        .row strong { font-weight: 700; }
        .total-box { border: 1.5px solid #0A0A0A; padding: 8px; margin-top: 8px; font-weight: 800; }
        .foot { text-align: center; margin-top: 10px; font-size: 10px; color: #3A3A3A; }
        @media print {
            body { background: #FFF; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { margin: 0; }
            .sheet.is-thermal { width: 74mm; padding: 0; }
            .sheet.is-a4 { width: 100%; padding: 0; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <div class="toolbar-group">
        <a href="<?= e(url('kasir/index.php')) ?>" class="btn">← Antrean Kasir</a>
        <a href="<?= e(url('kasir/pay.php?id=' . $id)) ?>" class="btn">Proses Bayar</a>
        <a href="<?= e(url('kasir/receipt.php?id=' . $id . '&format=thermal')) ?>" class="btn <?= $format === 'thermal' ? 'is-active' : '' ?>">Struk Thermal 80mm</a>
        <a href="<?= e(url('kasir/receipt.php?id=' . $id . '&format=a4')) ?>" class="btn <?= $format === 'a4' ? 'is-active' : '' ?>">Format A4</a>
    </div>
    <button type="button" class="btn btn-yellow" onclick="window.print()">Cetak Struk</button>
</div>

<div class="sheet <?= $format === 'a4' ? 'is-a4' : 'is-thermal' ?>">
    <div class="head">
        <div class="shop"><?= e($settings['shop_name']) ?></div>
        <div class="sub"><?= e($settings['shop_address']) ?></div>
        <div class="sub">WA: +<?= e(whatsapp_intl_phone($settings['whatsapp_number'])) ?></div>
        <div class="inv mono"><?= e($order['invoice_number']) ?></div>
        <div class="sub"><?= e(format_date_id((string)$order['received_at'], true, true)) ?></div>
    </div>

    <div class="sec">
        <div class="row"><span>Pelanggan</span><strong><?= e($order['customer_name']) ?></strong></div>
        <div class="row"><span>WhatsApp</span><span class="mono"><?= e($order['customer_phone']) ?></span></div>
        <div class="row"><span>Perangkat</span><strong><?= e($order['device_brand'] . ' ' . $order['device_model']) ?></strong></div>
        <div class="row"><span>Keluhan</span><span><?= e($order['complaint']) ?></span></div>
        <div class="row"><span>Status</span><strong><?= e($order['service_status']) ?></strong></div>
    </div>

    <?php
    $paidAmt = (float)($order['paid_amount'] ?? 0);
    $remAmt = ($displayCost !== null) ? max(0.0, $displayCost - $paidAmt) : null;
    ?>
    <div class="total-box">
        <div class="row">
            <span>TOTAL BIAYA</span>
            <span class="mono"><?= $displayCost !== null ? e(format_rupiah($displayCost)) : 'Belum ditentukan' ?></span>
        </div>
        <div class="row">
            <span>DP / DIBAYAR (<?= e($order['payment_method'] ?? 'Tunai') ?>)</span>
            <span class="mono"><?= e(format_rupiah($paidAmt)) ?></span>
        </div>
        <?php if ($remAmt !== null && $paidAmt > 0): ?>
        <div class="row">
            <span>SISA TAGIHAN</span>
            <span class="mono"><?= e(format_rupiah($remAmt)) ?></span>
        </div>
        <?php endif; ?>
        <div class="row" style="margin-bottom:0;">
            <span>STATUS BAYAR</span>
            <span><?= e(strtoupper((string)$order['payment_status'])) ?></span>
        </div>
    </div>

    <div class="foot">
        Cek status service online:<br>
        Masukkan nota <strong class="mono"><?= e($order['invoice_number']) ?></strong><br>
        Terima kasih atas kepercayaan Anda.
    </div>
</div>
</body>
</html>
