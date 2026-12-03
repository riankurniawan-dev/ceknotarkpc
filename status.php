<?php
/**
 * Customer Service Status Portal
 * RK PhoneCare Service Status (/status)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Cek Status Service | RK PhoneCare';
$pageDescription = 'Cek status perbaikan HP Anda dengan cepat melalui RK PhoneCare.';
$activeNav = 'status';

$mode = ($_GET['mode'] ?? 'nota') === 'wa' ? 'wa' : 'nota';
$rawQuery = '';
if (isset($_GET['nota']) && trim((string)$_GET['nota']) !== '') {
    $rawQuery = trim((string)$_GET['nota']);
    $mode = 'nota';
} elseif (isset($_GET['q'])) {
    $rawQuery = trim((string)$_GET['q']);
}

$searched = ($rawQuery !== '');
$order = null;
$waMatches = [];
$timeline = [];
$notes = [];
$notFound = false;
$validationError = '';

if ($searched) {
    try {
        $pdo = db();

        if ($mode === 'wa') {
            $digits = clean_phone_digits($rawQuery);
            if (strlen($digits) < 8 || strlen($digits) > 16) {
                $validationError = 'Masukkan nomor WhatsApp yang valid (minimal 8 digit).';
            } else {
                $localPhone = normalize_phone($digits);
                $intlPhone = whatsapp_intl_phone($digits);

                $stmt = $pdo->prepare(
                    'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, t.name AS technician_name
                     FROM service_orders o
                     INNER JOIN customers c ON c.id = o.customer_id
                     LEFT JOIN technicians t ON t.id = o.technician_id
                     WHERE REPLACE(REPLACE(REPLACE(c.phone, "-", ""), " ", ""), "+", "") IN (:p1, :p2, :p3)
                     ORDER BY o.received_at DESC, o.id DESC
                     LIMIT 20'
                );
                $stmt->execute([
                    'p1' => $digits,
                    'p2' => $localPhone,
                    'p3' => $intlPhone,
                ]);
                $waMatches = $stmt->fetchAll();

                if (count($waMatches) === 1) {
                    $order = $waMatches[0];
                } elseif (count($waMatches) === 0) {
                    $notFound = true;
                }
            }
        } else {
            $invoiceClean = strtoupper($rawQuery);
            if (strlen($invoiceClean) > 40 || !preg_match('/^[A-Z0-9\-]+$/', $invoiceClean)) {
                $notFound = true;
            } else {
                $stmt = $pdo->prepare(
                    'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, t.name AS technician_name
                     FROM service_orders o
                     INNER JOIN customers c ON c.id = o.customer_id
                     LEFT JOIN technicians t ON t.id = o.technician_id
                     WHERE UPPER(o.invoice_number) = :invoice
                     LIMIT 1'
                );
                $stmt->execute(['invoice' => $invoiceClean]);
                $found = $stmt->fetch();
                if ($found) {
                    $order = $found;
                } else {
                    $notFound = true;
                }
            }
        }

        if ($order !== null) {
            $tlStmt = $pdo->prepare(
                'SELECT id, status, description, created_at
                 FROM service_timeline
                 WHERE service_order_id = :order_id
                 ORDER BY created_at ASC, id ASC'
            );
            $tlStmt->execute(['order_id' => (int)$order['id']]);
            $timeline = $tlStmt->fetchAll();

            $noteStmt = $pdo->prepare(
                'SELECT id, note, created_at, updated_at
                 FROM service_notes
                 WHERE service_order_id = :order_id
                 ORDER BY updated_at DESC, id DESC'
            );
            $noteStmt->execute(['order_id' => (int)$order['id']]);
            $notes = $noteStmt->fetchAll();
        }
    } catch (Throwable $e) {
        error_log('[RK PhoneCare Status Lookup Error] ' . $e->getMessage());
        $notFound = true;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="portal-hero" id="cek-status">
    <div class="container">
        <div class="hero-panel">
            <span class="hero-kicker">Portal Pelanggan • RK PhoneCare</span>
            <h1 class="hero-title">CEK STATUS SERVICE</h1>
            <p class="hero-desc">Masukkan nomor nota untuk melihat status perbaikan HP Anda secara real-time.</p>

            <div class="search-tabs" role="tablist" aria-label="Metode pencarian nota">
                <button type="button"
                        class="search-tab <?= $mode === 'nota' ? 'is-active' : '' ?>"
                        data-search-mode="nota"
                        role="tab"
                        aria-selected="<?= $mode === 'nota' ? 'true' : 'false' ?>">
                    Nomor Nota
                </button>
                <button type="button"
                        class="search-tab <?= $mode === 'wa' ? 'is-active' : '' ?>"
                        data-search-mode="wa"
                        role="tab"
                        aria-selected="<?= $mode === 'wa' ? 'true' : 'false' ?>">
                    Cari Menggunakan Nomor WhatsApp
                </button>
            </div>

            <form method="get" action="<?= e(url('status.php')) ?>" class="search-form" novalidate>
                <input type="hidden" name="mode" id="searchModeInput" value="<?= e($mode) ?>">
                <div class="search-input-wrap">
                    <label for="statusQueryInput" class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">
                        Nomor Nota atau Nomor WhatsApp
                    </label>
                    <input
                        type="text"
                        id="statusQueryInput"
                        name="q"
                        class="search-input mono"
                        value="<?= e($rawQuery) ?>"
                        placeholder="<?= $mode === 'wa' ? 'Contoh: 082396024774' : 'Contoh: RKPC-SM1001' ?>"
                        autocomplete="off"
                        required
                    >
                </div>
                <button type="submit" class="btn btn-yellow btn-lg">CEK STATUS</button>
            </form>

            <div class="search-hint">
                <span>Contoh nota aktif:</span>
                <button type="button" class="sample-chip mono" data-fill-nota="RKPC-SM1001">RKPC-SM1001</button>
                <button type="button" class="sample-chip mono" data-fill-nota="RKPC-AP1001">RKPC-AP1001</button>
                <button type="button" class="sample-chip mono" data-fill-nota="RKPC-MI1001">RKPC-MI1001</button>
            </div>
        </div>
    </div>
</section>

<?php if ($searched): ?>
<section class="result-section" aria-live="polite">
    <div class="container">
        <?php if ($validationError !== ''): ?>
            <div class="state-box">
                <h2 class="state-title">Format Pencarian Tidak Valid</h2>
                <p class="state-desc"><?= e($validationError) ?></p>
                <button type="button" class="btn btn-yellow" id="retrySearchBtn">Coba Lagi</button>
            </div>

        <?php elseif ($notFound): ?>
            <div class="state-box">
                <h2 class="state-title">Nota tidak ditemukan.</h2>
                <p class="state-desc">Periksa kembali nomor nota Anda atau pastikan nomor WhatsApp yang dimasukkan sesuai dengan data saat registrasi service.</p>
                <button type="button" class="btn btn-yellow" id="retrySearchBtn">Coba Lagi</button>
            </div>

        <?php elseif ($order === null && count($waMatches) > 1): ?>
            <div class="panel-card">
                <div class="panel-card-header">
                    <h2 class="panel-title">Ditemukan <?= count($waMatches) ?> Nota Service</h2>
                    <span class="badge badge-outline-yellow">No. WhatsApp: <?= e($rawQuery) ?></span>
                </div>
                <div class="order-pick-list">
                    <?php foreach ($waMatches as $item): ?>
                        <a href="<?= e(url('status.php?nota=' . urlencode((string)$item['invoice_number']))) ?>" class="order-pick-item">
                            <div>
                                <div class="mono text-yellow" style="font-weight:800;font-size:1.05rem;">
                                    <?= e($item['invoice_number']) ?>
                                </div>
                                <div style="font-weight:700;margin-top:2px;">
                                    <?= e($item['device_brand'] . ' ' . $item['device_model']) ?>
                                </div>
                                <div class="text-muted" style="font-size:0.84rem;margin-top:2px;">
                                    Masuk: <?= e(format_date_id((string)$item['received_at'], false, true)) ?> • <?= e($item['complaint']) ?>
                                </div>
                            </div>
                            <span class="badge <?= e(status_badge_class((string)$item['service_status'])) ?>">
                                <span class="badge-dot"></span>
                                <?= e($item['service_status']) ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php elseif ($order !== null): ?>
            <?php
            $progressSteps = customer_progress_steps((string)$order['service_status']);
            $displayCost = null;
            if ((int)$order['cost_confirmed'] === 1) {
                $rawCost = ($order['final_cost'] !== null && (float)$order['final_cost'] > 0)
                    ? (float)$order['final_cost']
                    : (float)($order['estimated_cost'] ?? 0);
                if ($rawCost > 0) {
                    $displayCost = $rawCost;
                }
            }
            $waOrderUrl = build_whatsapp_url((string)$order['invoice_number']);
            ?>
            <div class="status-dashboard">
                <?php if ($order['service_status'] === 'Sudah Diambil'): ?>
                    <article class="pickup-thank-card" role="status">
                        <div class="pickup-thank-icon" aria-hidden="true">✓</div>
                        <div class="pickup-thank-body">
                            <div class="pickup-thank-kicker">UNIT TELAH SELESAI &amp; DIAMBIL</div>
                            <h2 class="pickup-thank-title">Hai Pelanggan yang Terhormat,</h2>
                            <p class="pickup-thank-text">
                                HP Anda (<strong><?= e($order['device_brand'] . ' ' . $order['device_model']) ?></strong>) telah selesai dikerjakan dan normal kembali.
                                Terima kasih telah mempercayakan perbaikan perangkat Anda kepada <strong><?= e(get_setting('shop_name', 'RK PhoneCare')) ?></strong>.
                            </p>
                            <?php if (!empty($order['picked_up_at'])): ?>
                                <div class="pickup-thank-meta mono">
                                    Diambil pada: <?= e(format_date_id((string)$order['picked_up_at'], true, true)) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endif; ?>

                <!-- Top Summary Card -->
                <article class="summary-card">
                    <div class="summary-top">
                        <div>
                            <div class="summary-invoice-label">Nota Service • <?= e(get_setting('shop_name', 'RK PHONECARE')) ?></div>
                            <div class="summary-invoice-number mono"><?= e($order['invoice_number']) ?></div>
                            <div class="summary-device"><?= e($order['device_brand'] . ' ' . $order['device_model']) ?></div>
                            <div class="summary-complaint-line">Keluhan: <?= e($order['complaint']) ?></div>
                        </div>

                        <div class="summary-status-box">
                            <div class="summary-status-label">Status Service</div>
                            <span class="badge <?= e(status_badge_class((string)$order['service_status'])) ?>">
                                <span class="badge-dot"></span>
                                <?= e($order['service_status']) ?>
                            </span>
                        </div>
                    </div>

                    <div class="progress-track" aria-label="Tahap pengerjaan service">
                        <?php foreach ($progressSteps as $step): ?>
                            <div class="progress-step is-<?= e($step['state']) ?>">
                                <div class="progress-bar-line"></div>
                                <div class="progress-step-label">
                                    <?php if ($step['state'] === 'done'): ?>
                                        <span>✓</span>
                                    <?php elseif ($step['state'] === 'current'): ?>
                                        <span>●</span>
                                    <?php else: ?>
                                        <span>○</span>
                                    <?php endif; ?>
                                    <span><?= e($step['label']) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>

                <div class="dashboard-grid">
                    <!-- Left Column: Service Details, Cost & Notes -->
                    <div class="dashboard-col">
                        <article class="panel-card">
                            <div class="panel-card-header">
                                <h2 class="panel-title">Data Service</h2>
                                <span class="badge badge-gray"><?= e($order['service_category']) ?></span>
                            </div>
                            <div class="info-grid">
                                <div class="info-item">
                                    <div class="info-label">Pelanggan</div>
                                    <div class="info-value"><?= e($order['customer_name']) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">No. WhatsApp</div>
                                    <div class="info-value mono"><?= e($order['customer_phone']) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Merk</div>
                                    <div class="info-value"><?= e($order['device_brand']) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Model</div>
                                    <div class="info-value"><?= e($order['device_model']) ?></div>
                                </div>
                                <?php if (!empty($order['device_color']) || !empty($order['device_accessories'])): ?>
                                <div class="info-item">
                                    <div class="info-label">Warna</div>
                                    <div class="info-value"><?= e($order['device_color'] ?: '-') ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Kelengkapan</div>
                                    <div class="info-value"><?= e($order['device_accessories'] ?: '-') ?></div>
                                </div>
                                <?php endif; ?>
                                <div class="info-item">
                                    <div class="info-label">Kategori</div>
                                    <div class="info-value"><?= e($order['service_category']) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Teknisi</div>
                                    <div class="info-value"><?= e($order['technician_name'] ?: 'Menunggu penugasan') ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Tanggal Masuk</div>
                                    <div class="info-value"><?= e(format_date_id((string)$order['received_at'])) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Estimasi Selesai</div>
                                    <div class="info-value">
                                        <?= !empty($order['estimated_completed_at']) ? e(format_date_id((string)$order['estimated_completed_at'])) : 'Menunggu diagnosa' ?>
                                    </div>
                                </div>
                                <div class="info-item is-full">
                                    <div class="info-label">Keluhan</div>
                                    <div class="info-value"><?= e($order['complaint']) ?></div>
                                </div>
                                <?php if (!empty($order['diagnosis'])): ?>
                                <div class="info-item is-full">
                                    <div class="info-label">Diagnosa Teknisi</div>
                                    <div class="info-value"><?= e($order['diagnosis']) ?></div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </article>

                        <article class="panel-card">
                            <div class="panel-card-header">
                                <h2 class="panel-title">Biaya &amp; Pembayaran</h2>
                            </div>
                            <?php
                            $paidAmount = (float)($order['paid_amount'] ?? 0);
                            $remainingAmount = ($displayCost !== null) ? max(0.0, $displayCost - $paidAmount) : null;
                            ?>
                            <div class="finance-grid">
                                <div class="finance-box">
                                    <div class="info-label">Estimasi Biaya</div>
                                    <?php if ($displayCost !== null): ?>
                                        <div class="finance-amount mono"><?= e(format_rupiah($displayCost)) ?></div>
                                    <?php else: ?>
                                        <div class="finance-amount is-unconfirmed">Belum ditentukan</div>
                                    <?php endif; ?>
                                </div>
                                <div class="finance-box">
                                    <div class="info-label">Status Pembayaran</div>
                                    <div style="margin-top:8px;">
                                        <span class="badge <?= e(payment_badge_class((string)$order['payment_status'])) ?>">
                                            <?= e($order['payment_status']) ?>
                                        </span>
                                    </div>
                                </div>
                                <?php if ($paidAmount > 0): ?>
                                <div class="finance-box">
                                    <div class="info-label">DP / Sudah Dibayar</div>
                                    <div class="finance-amount mono" style="font-size:1.12rem;color:var(--white);"><?= e(format_rupiah($paidAmount)) ?></div>
                                </div>
                                <div class="finance-box">
                                    <div class="info-label">Sisa Pembayaran</div>
                                    <?php if ($remainingAmount !== null): ?>
                                        <div class="finance-amount mono" style="font-size:1.12rem;color:<?= $remainingAmount > 0 ? 'var(--yellow)' : 'var(--white)' ?>;">
                                            <?= $remainingAmount > 0 ? e(format_rupiah($remainingAmount)) : 'Rp 0 (Lunas)' ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="finance-amount is-unconfirmed">Menunggu total biaya</div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </article>

                        <article class="panel-card">
                            <div class="panel-card-header">
                                <h2 class="panel-title">Catatan Teknisi</h2>
                            </div>
                            <?php if (!empty($notes)): ?>
                                <?php foreach ($notes as $idx => $noteItem): ?>
                                    <div class="note-box" style="<?= $idx > 0 ? 'margin-top:10px;' : '' ?>">
                                        <?= e($noteItem['note']) ?>
                                        <div class="note-meta">
                                            Diperbarui: <?= e(format_date_id((string)$noteItem['updated_at'], true, true)) ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-inline">Belum ada catatan tambahan dari teknisi.</div>
                            <?php endif; ?>
                        </article>
                    </div>

                    <!-- Right Column: Timeline & WhatsApp CTA -->
                    <div class="dashboard-col">
                        <article class="panel-card">
                            <div class="panel-card-header">
                                <h2 class="panel-title">Timeline Pengerjaan</h2>
                                <span class="text-muted" style="font-size:0.78rem;"><?= count($timeline) ?> pembaruan</span>
                            </div>

                            <?php if (empty($timeline)): ?>
                                <div class="empty-inline">
                                    Belum ada pembaruan status.<br>Silakan cek kembali beberapa saat lagi.
                                </div>
                            <?php else: ?>
                                <ul class="timeline-list">
                                    <?php
                                    $lastIdx = count($timeline) - 1;
                                    $isClosed = in_array($order['service_status'], ['Selesai', 'Siap Diambil', 'Sudah Diambil', 'Dibatalkan'], true);
                                    foreach ($timeline as $idx => $tl):
                                        $tlState = ($idx === $lastIdx && !$isClosed) ? 'is-current' : 'is-done';
                                        $marker = ($tlState === 'is-current') ? '●' : '✓';
                                    ?>
                                        <li class="timeline-item <?= e($tlState) ?>">
                                            <span class="timeline-marker" aria-hidden="true"><?= $marker ?></span>
                                            <div class="timeline-status"><?= e($tl['status']) ?></div>
                                            <div class="timeline-time mono"><?= e(format_date_id((string)$tl['created_at'], true, true)) ?></div>
                                            <?php if (!empty($tl['description'])): ?>
                                                <div class="timeline-desc"><?= e($tl['description']) ?></div>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>

                                    <?php
                                    // Show upcoming milestone previews when still in progress
                                    if (!$isClosed) {
                                        $existingStatuses = array_map(static fn($r) => strtolower((string)$r['status']), $timeline);
                                        $upcoming = [];
                                        if (!in_array('testing', $existingStatuses, true) && $order['service_status'] !== 'Testing') {
                                            $upcoming[] = 'Testing';
                                        }
                                        if (!in_array('selesai', $existingStatuses, true)) {
                                            $upcoming[] = 'Selesai';
                                        }
                                        foreach ($upcoming as $upLabel):
                                    ?>
                                        <li class="timeline-item is-pending">
                                            <span class="timeline-marker" aria-hidden="true">○</span>
                                            <div class="timeline-status"><?= e($upLabel) ?></div>
                                            <div class="timeline-time">Menunggu tahap berikutnya</div>
                                        </li>
                                    <?php
                                        endforeach;
                                    }
                                    ?>
                                </ul>
                            <?php endif; ?>
                        </article>

                        <article class="wa-cta-card">
                            <div>
                                <h3 class="wa-cta-title">Ada pertanyaan mengenai service ini?</h3>
                                <p class="wa-cta-sub">Hubungi teknisi/admin kami dengan nomor nota <strong class="mono text-yellow"><?= e($order['invoice_number']) ?></strong>.</p>
                            </div>
                            <a href="<?= e($waOrderUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-yellow">
                                CHAT VIA WHATSAPP
                            </a>
                        </article>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<section class="info-strip-section" id="layanan">
    <div class="container">
        <div class="section-heading-row">
            <h2 class="section-heading">Layanan Service RK PhoneCare</h2>
            <span class="text-muted" style="font-size:0.84rem;">Transparan • Terukur • Bergaransi</span>
        </div>
        <div class="services-grid">
            <div class="service-tile">
                <div class="service-tile-code mono">01 • HARDWARE</div>
                <h3 class="service-tile-title">Ganti LCD &amp; Baterai</h3>
                <p class="service-tile-desc">Penggantian layar OLED/IPS, baterai original, konektor charger, kamera, dan speaker.</p>
            </div>
            <div class="service-tile">
                <div class="service-tile-code mono">02 • BOARD REPAIR</div>
                <h3 class="service-tile-title">Microsoldering IC</h3>
                <p class="service-tile-desc">Penanganan mati total, short circuit, IC power, IC charging, dan perbaikan jalur mesin.</p>
            </div>
            <div class="service-tile">
                <div class="service-tile-code mono">03 • SOFTWARE</div>
                <h3 class="service-tile-title">Flashing &amp; Recovery</h3>
                <p class="service-tile-desc">Perbaikan bootloop, stuck logo, pembaruan sistem resmi, dan diagnosa kerusakan software.</p>
            </div>
            <div class="service-tile">
                <div class="service-tile-code mono">04 • TRACKING</div>
                <h3 class="service-tile-title">Monitoring Nota Live</h3>
                <p class="service-tile-desc">Pantau progres diagnosa, estimasi biaya, catatan teknisi, hingga unit siap diambil.</p>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
