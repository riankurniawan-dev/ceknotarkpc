<?php
/**
 * Report Data, Excel (SpreadsheetML .xls) & Pure-PHP A4 PDF Exporter
 * RK PhoneCare Service Management
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Fetch filtered report dataset and summary metrics.
 */
function get_report_data(array $input): array
{
    $pdo = db();

    $startDate = trim((string)($input['start_date'] ?? date('Y-m-01')));
    $endDate = trim((string)($input['end_date'] ?? date('Y-m-d')));
    $filterStatus = trim((string)($input['status'] ?? ''));
    $filterTech = validate_id($input['tech'] ?? null);

    if (!is_valid_date($startDate)) {
        $startDate = date('Y-m-01');
    }
    if (!is_valid_date($endDate)) {
        $endDate = date('Y-m-d');
    }
    if ($startDate > $endDate) {
        [$startDate, $endDate] = [$endDate, $startDate];
    }
    if ($filterStatus !== '' && !in_array($filterStatus, service_statuses(), true)) {
        $filterStatus = '';
    }

    $summary = [
        'total'     => 0,
        'completed' => 0,
        'cancelled' => 0,
        'revenue'   => 0.0,
    ];
    $rows = [];
    $techName = 'Semua Teknisi';

    try {
        if ($filterTech !== null) {
            $tStmt = $pdo->prepare('SELECT name FROM technicians WHERE id = :id LIMIT 1');
            $tStmt->execute(['id' => $filterTech]);
            $foundTech = $tStmt->fetchColumn();
            if ($foundTech) {
                $techName = (string)$foundTech;
            } else {
                $filterTech = null;
            }
        }

        $where = ['DATE(o.received_at) >= :start_date', 'DATE(o.received_at) <= :end_date'];
        $params = [
            'start_date' => $startDate,
            'end_date'   => $endDate,
        ];

        if ($filterStatus !== '') {
            $where[] = 'o.service_status = :status';
            $params['status'] = $filterStatus;
        }
        if ($filterTech !== null) {
            $where[] = 'o.technician_id = :tech_id';
            $params['tech_id'] = $filterTech;
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);

        $sql = "SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, t.name AS technician_name
                FROM service_orders o
                INNER JOIN customers c ON c.id = o.customer_id
                LEFT JOIN technicians t ON t.id = o.technician_id
                {$whereSql}
                ORDER BY o.received_at DESC, o.id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as $r) {
            $summary['total']++;
            if (in_array($r['service_status'], ['Selesai', 'Siap Diambil', 'Sudah Diambil'], true)) {
                $summary['completed']++;
            }
            if ($r['service_status'] === 'Dibatalkan') {
                $summary['cancelled']++;
            }
            if ($r['service_status'] !== 'Dibatalkan' && $r['payment_status'] === 'Lunas') {
                $cost = ($r['final_cost'] !== null && (float)$r['final_cost'] > 0)
                    ? (float)$r['final_cost']
                    : (float)($r['estimated_cost'] ?? 0);
                $summary['revenue'] += $cost;
            }
        }
    } catch (Throwable $e) {
        error_log('[RK PhoneCare Report Helper Error] ' . $e->getMessage());
    }

    return [
        'start_date' => $startDate,
        'end_date'   => $endDate,
        'status'     => $filterStatus,
        'tech_id'    => $filterTech,
        'tech_name'  => $techName,
        'summary'    => $summary,
        'rows'       => $rows,
    ];
}

/**
 * Prevent spreadsheet formula injection and escape XML entities.
 */
function excel_safe_str(string $val): string
{
    $clean = trim($val);
    if ($clean !== '' && in_array($clean[0], ['=', '+', '-', '@'], true)) {
        $clean = "'" . $clean;
    }
    return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Export clean formatted Excel (.xls SpreadsheetML XML) with fixed widths, borders & currency formatting.
 */
function export_report_excel(array $report, array $settings): never
{
    $filename = 'Laporan_Service_' . str_replace('-', '', $report['start_date']) . '_' . str_replace('-', '', $report['end_date']) . '.xls';

    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $shopName = excel_safe_str((string)($settings['shop_name'] ?? 'RK PHONECARE'));
    $shopAddr = excel_safe_str((string)($settings['shop_address'] ?? ''));
    $periodText = excel_safe_str(format_date_id($report['start_date'], false, true) . ' s/d ' . format_date_id($report['end_date'], false, true));
    $statusText = excel_safe_str($report['status'] !== '' ? $report['status'] : 'Semua Status');
    $techText = excel_safe_str($report['tech_name']);
    $printedAt = excel_safe_str(date('d/m/Y H:i'));

    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    echo "<?mso-application progid=\"Excel.Sheet\"?>\n";
    ?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:o="urn:schemas-microsoft-com:office:office"
 xmlns:x="urn:schemas-microsoft-com:office:excel"
 xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
 <Styles>
  <Style ss:ID="Default" ss:Name="Normal">
   <Alignment ss:Vertical="Center"/>
   <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#111111"/>
  </Style>
  <Style ss:ID="Title">
   <Font ss:FontName="Calibri" ss:Size="14" ss:Bold="1" ss:Color="#0A0A0A"/>
  </Style>
  <Style ss:ID="SubTitle">
   <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#555555"/>
  </Style>
  <Style ss:ID="MetaLabel">
   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#111111"/>
  </Style>
  <Style ss:ID="TableHeader">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center" ss:WrapText="1"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0A0A0A"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#3A3A3A"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#3A3A3A"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0A0A0A"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#F5C400"/>
   <Interior ss:Color="#111111" ss:Pattern="Solid"/>
  </Style>
  <Style ss:ID="CellText">
   <Alignment ss:Vertical="Center" ss:WrapText="1"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
   </Borders>
  </Style>
  <Style ss:ID="CellCenter">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
   </Borders>
  </Style>
  <Style ss:ID="CellMoney">
   <Alignment ss:Horizontal="Right" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>
   </Borders>
   <NumberFormat ss:Format="&quot;Rp &quot;#,##0"/>
  </Style>
  <Style ss:ID="TotalLabel">
   <Alignment ss:Horizontal="Right" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#0A0A0A"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0A0A0A"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0A0A0A"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0A0A0A"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#0A0A0A"/>
   <Interior ss:Color="#F5C400" ss:Pattern="Solid"/>
  </Style>
  <Style ss:ID="TotalMoney">
   <Alignment ss:Horizontal="Right" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#0A0A0A"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0A0A0A"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0A0A0A"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#0A0A0A"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#0A0A0A"/>
   <Interior ss:Color="#F5C400" ss:Pattern="Solid"/>
   <NumberFormat ss:Format="&quot;Rp &quot;#,##0"/>
  </Style>
 </Styles>
 <Worksheet ss:Name="Laporan Service">
  <WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">
   <PageSetup>
    <Layout x:Orientation="Landscape"/>
    <PageMargins x:Bottom="0.45" x:Left="0.45" x:Right="0.45" x:Top="0.45"/>
   </PageSetup>
   <FitToPage/>
   <Print>
    <ValidPrinterInfo/>
    <PaperSizeIndex>9</PaperSizeIndex>
    <FitWidth>1</FitWidth>
    <FitHeight>0</FitHeight>
   </Print>
  </WorksheetOptions>
  <Table>
   <Column ss:Width="34"/>
   <Column ss:Width="112"/>
   <Column ss:Width="88"/>
   <Column ss:Width="128"/>
   <Column ss:Width="98"/>
   <Column ss:Width="136"/>
   <Column ss:Width="96"/>
   <Column ss:Width="116"/>
   <Column ss:Width="92"/>
   <Column ss:Width="82"/>
   <Column ss:Width="96"/>
   <Row ss:Height="24">
    <Cell ss:MergeAcross="10" ss:StyleID="Title"><Data ss:Type="String"><?= $shopName ?> - LAPORAN SERVICE HP</Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:MergeAcross="10" ss:StyleID="SubTitle"><Data ss:Type="String"><?= $shopAddr ?> | Dicetak: <?= $printedAt ?></Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Periode:</Data></Cell>
    <Cell ss:MergeAcross="2"><Data ss:Type="String"><?= $periodText ?></Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Filter Status:</Data></Cell>
    <Cell ss:MergeAcross="1"><Data ss:Type="String"><?= $statusText ?></Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Teknisi:</Data></Cell>
    <Cell ss:MergeAcross="2"><Data ss:Type="String"><?= $techText ?></Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Ringkasan:</Data></Cell>
    <Cell ss:MergeAcross="1"><Data ss:Type="String">Total: <?= (int)$report['summary']['total'] ?> nota</Data></Cell>
    <Cell ss:MergeAcross="1"><Data ss:Type="String">Selesai: <?= (int)$report['summary']['completed'] ?> nota</Data></Cell>
    <Cell ss:MergeAcross="1"><Data ss:Type="String">Dibatalkan: <?= (int)$report['summary']['cancelled'] ?> nota</Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Pendapatan Lunas:</Data></Cell>
    <Cell ss:MergeAcross="2" ss:StyleID="TotalMoney"><Data ss:Type="Number"><?= (float)$report['summary']['revenue'] ?></Data></Cell>
   </Row>
   <Row ss:Height="10"/>
   <Row ss:Height="26">
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">No</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Nomor Nota</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Tanggal Masuk</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Pelanggan</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">No. WhatsApp</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Perangkat</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Teknisi</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Status Service</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Pembayaran</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Metode</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Biaya</Data></Cell>
   </Row>
<?php
    $no = 1;
    foreach ($report['rows'] as $row):
        $cost = ($row['final_cost'] !== null && (float)$row['final_cost'] > 0)
            ? (float)$row['final_cost']
            : (float)($row['estimated_cost'] ?? 0);
        $method = (string)($row['payment_method'] ?? 'Tunai');
?>
   <Row ss:Height="21">
    <Cell ss:StyleID="CellCenter"><Data ss:Type="Number"><?= $no++ ?></Data></Cell>
    <Cell ss:StyleID="CellText"><Data ss:Type="String"><?= excel_safe_str((string)$row['invoice_number']) ?></Data></Cell>
    <Cell ss:StyleID="CellCenter"><Data ss:Type="String"><?= excel_safe_str(date('d/m/Y', strtotime((string)$row['received_at']))) ?></Data></Cell>
    <Cell ss:StyleID="CellText"><Data ss:Type="String"><?= excel_safe_str((string)$row['customer_name']) ?></Data></Cell>
    <Cell ss:StyleID="CellText"><Data ss:Type="String"><?= excel_safe_str((string)$row['customer_phone']) ?></Data></Cell>
    <Cell ss:StyleID="CellText"><Data ss:Type="String"><?= excel_safe_str($row['device_brand'] . ' ' . $row['device_model']) ?></Data></Cell>
    <Cell ss:StyleID="CellText"><Data ss:Type="String"><?= excel_safe_str((string)($row['technician_name'] ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="CellCenter"><Data ss:Type="String"><?= excel_safe_str((string)$row['service_status']) ?></Data></Cell>
    <Cell ss:StyleID="CellCenter"><Data ss:Type="String"><?= excel_safe_str((string)$row['payment_status']) ?></Data></Cell>
    <Cell ss:StyleID="CellCenter"><Data ss:Type="String"><?= excel_safe_str($method) ?></Data></Cell>
    <Cell ss:StyleID="CellMoney"><Data ss:Type="Number"><?= $cost ?></Data></Cell>
   </Row>
<?php endforeach; ?>
   <Row ss:Height="24">
    <Cell ss:MergeAcross="9" ss:StyleID="TotalLabel"><Data ss:Type="String">TOTAL PENDAPATAN (STATUS LUNAS)</Data></Cell>
    <Cell ss:StyleID="TotalMoney"><Data ss:Type="Number"><?= (float)$report['summary']['revenue'] ?></Data></Cell>
   </Row>
  </Table>
 </Worksheet>
</Workbook>
<?php
    exit;
}

/**
 * Pure-PHP A4 PDF 1.4 Writer (595.28 x 841.89 pt) - Zero External Libraries.
 */
function pdf_escape_text(string $text): string
{
    // Transliterate UTF-8 characters cleanly to WinAnsi/ASCII-safe text for Helvetica base font
    $clean = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
    if ($clean === false) {
        $clean = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
    }
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $clean);
}

function pdf_clip_text(string $text, float $maxWidthPt, float $fontSize): string
{
    $approxCharW = $fontSize * 0.52;
    $maxChars = max(3, (int)floor(($maxWidthPt - 6) / $approxCharW));
    $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    if ($len <= $maxChars) {
        return $text;
    }
    $sub = function_exists('mb_substr')
        ? mb_substr($text, 0, max(1, $maxChars - 2), 'UTF-8')
        : substr($text, 0, max(1, $maxChars - 2));
    return rtrim($sub) . '..';
}

function export_report_pdf(array $report, array $settings): never
{
    $pageW = 595.28; // A4 portrait width in pt
    $pageH = 841.89; // A4 portrait height in pt
    $margin = 34.0;  // ~12mm margin
    $contentW = $pageW - ($margin * 2); // 527.28 pt

    // Columns summing strictly to 527 pt
    $cols = [
        ['title' => 'No',         'w' => 24.0, 'align' => 'C'],
        ['title' => 'Nomor Nota', 'w' => 82.0, 'align' => 'L'],
        ['title' => 'Tanggal',    'w' => 56.0, 'align' => 'C'],
        ['title' => 'Pelanggan',  'w' => 82.0, 'align' => 'L'],
        ['title' => 'Perangkat',  'w' => 86.0, 'align' => 'L'],
        ['title' => 'Teknisi',    'w' => 58.0, 'align' => 'L'],
        ['title' => 'Status',     'w' => 71.0, 'align' => 'C'],
        ['title' => 'Biaya',      'w' => 68.0, 'align' => 'R'],
    ];

    $pagesStreams = [];
    $s = '';
    $y = $pageH - $margin;

    $drawText = static function (float $x, float $yPos, string $txt, float $size = 9.0, bool $bold = false, string $rgb = '0.04 0.04 0.04') use (&$s): void {
        $font = $bold ? 'F2' : 'F1';
        $s .= "BT /{$font} {$size} Tf {$rgb} rg 1 0 0 1 " . number_format($x, 2, '.', '') . ' ' . number_format($yPos, 2, '.', '') . " Tm (" . pdf_escape_text($txt) . ") Tj ET\n";
    };

    $drawRect = static function (float $x, float $yBottom, float $w, float $h, ?string $fillRgb = null, ?string $strokeRgb = '0.75 0.75 0.75', float $lineW = 0.6) use (&$s): void {
        $s .= "q {$lineW} w ";
        if ($fillRgb !== null) {
            $s .= "{$fillRgb} rg ";
        }
        if ($strokeRgb !== null) {
            $s .= "{$strokeRgb} RG ";
        }
        $op = ($fillRgb !== null && $strokeRgb !== null) ? 'B' : ($fillRgb !== null ? 'f' : 'S');
        $s .= number_format($x, 2, '.', '') . ' ' . number_format($yBottom, 2, '.', '') . ' ' . number_format($w, 2, '.', '') . ' ' . number_format($h, 2, '.', '') . " re {$op} Q\n";
    };

    $drawTableHeader = static function (float $topY) use (&$s, $cols, $margin, $contentW, $drawRect, $drawText): float {
        $rowH = 22.0;
        $drawRect($margin, $topY - $rowH, $contentW, $rowH, '0.07 0.07 0.07', '0.07 0.07 0.07', 0.8);
        $cx = $margin;
        foreach ($cols as $col) {
            $drawText($cx + 4, $topY - 14.5, $col['title'], 8.0, true, '0.96 0.77 0.00');
            $cx += $col['w'];
            if ($cx < $margin + $contentW - 1) {
                $s .= "q 0.23 0.23 0.23 RG 0.5 w " . number_format($cx, 2, '.', '') . ' ' . number_format($topY, 2, '.', '') . ' m ' . number_format($cx, 2, '.', '') . ' ' . number_format($topY - $rowH, 2, '.', '') . " l S Q\n";
            }
        }
        return $topY - $rowH;
    };

    // Page 1 Header Banner
    $shopName = (string)($settings['shop_name'] ?? 'RK PHONECARE');
    $shopAddr = (string)($settings['shop_address'] ?? '');
    $shopWa = '+' . whatsapp_intl_phone((string)($settings['whatsapp_number'] ?? '6282396024774'));

    $drawRect($margin, $y - 48, $contentW, 48, '0.07 0.07 0.07', '0.07 0.07 0.07');
    $drawRect($margin, $y - 48, 5, 48, '0.96 0.77 0.00', null);
    $drawText($margin + 14, $y - 20, $shopName . ' - LAPORAN SERVICE', 13.5, true, '0.96 0.96 0.96');
    $drawText($margin + 14, $y - 36, $shopAddr . ' | WA: ' . $shopWa, 8.2, false, '0.78 0.78 0.78');
    $drawText($margin + $contentW - 125, $y - 20, 'UKURAN KERTAS: A4', 8.0, true, '0.96 0.77 0.00');
    $drawText($margin + $contentW - 125, $y - 36, 'Dicetak: ' . date('d/m/Y H:i'), 8.0, false, '0.78 0.78 0.78');
    $y -= 60;

    // Filter metadata strip
    $periodText = format_date_id($report['start_date'], false, true) . ' s/d ' . format_date_id($report['end_date'], false, true);
    $statusLabel = $report['status'] !== '' ? $report['status'] : 'Semua Status';
    $drawText($margin, $y, "Periode: {$periodText}   |   Status: {$statusLabel}   |   Teknisi: {$report['tech_name']}", 8.5, false, '0.22 0.22 0.22');
    $y -= 14;

    // 4 KPI Summary Boxes
    $kpiW = ($contentW - 18) / 4;
    $kpis = [
        ['TOTAL SERVICE', (string)$report['summary']['total'] . ' Nota', true],
        ['SELESAI', (string)$report['summary']['completed'] . ' Nota', false],
        ['DIBATALKAN', (string)$report['summary']['cancelled'] . ' Nota', false],
        ['PENDAPATAN LUNAS', format_rupiah($report['summary']['revenue']), true],
    ];
    foreach ($kpis as $idx => $kpi) {
        $kx = $margin + $idx * ($kpiW + 6);
        $drawRect($kx, $y - 38, $kpiW, 38, '0.97 0.97 0.97', '0.72 0.72 0.72', 0.6);
        if ($kpi[2]) {
            $drawRect($kx, $y - 3, $kpiW, 3, '0.96 0.77 0.00', null);
        }
        $drawText($kx + 8, $y - 14, $kpi[0], 7.0, true, '0.40 0.40 0.40');
        $drawText($kx + 8, $y - 29, $kpi[1], 10.5, true, '0.04 0.04 0.04');
    }
    $y -= 52;

    // Table Header
    $y = $drawTableHeader($y);

    $rowH = 19.0;
    $no = 1;

    if (empty($report['rows'])) {
        $drawRect($margin, $y - 28, $contentW, 28, '1 1 1', '0.78 0.78 0.78');
        $drawText($margin + 12, $y - 17, 'Tidak ada data service pada periode dan filter yang dipilih.', 8.5, false, '0.35 0.35 0.35');
        $y -= 28;
    } else {
        foreach ($report['rows'] as $idx => $row) {
            if ($y - $rowH < 58.0) {
                $pagesStreams[] = $s;
                $s = '';
                $y = $pageH - $margin;
                $drawText($margin, $y - 10, $shopName . ' - Lanjutan Laporan Service (' . $periodText . ')', 8.5, true, '0.20 0.20 0.20');
                $y -= 20;
                $y = $drawTableHeader($y);
            }

            $fill = ($idx % 2 === 1) ? '0.96 0.96 0.96' : '1 1 1';
            $drawRect($margin, $y - $rowH, $contentW, $rowH, $fill, '0.78 0.78 0.78', 0.5);

            $cost = ($row['final_cost'] !== null && (float)$row['final_cost'] > 0)
                ? (float)$row['final_cost']
                : (float)($row['estimated_cost'] ?? 0);

            $vals = [
                (string)$no++,
                (string)$row['invoice_number'],
                date('d/m/Y', strtotime((string)$row['received_at'])),
                (string)$row['customer_name'],
                $row['device_brand'] . ' ' . $row['device_model'],
                (string)($row['technician_name'] ?: '-'),
                (string)$row['service_status'],
                $cost > 0 ? format_rupiah($cost) : '-',
            ];

            $cx = $margin;
            foreach ($cols as $cIdx => $col) {
                $txt = pdf_clip_text($vals[$cIdx], $col['w'], 7.8);
                $tx = $cx + 4;
                if ($col['align'] === 'R') {
                    $approxW = strlen($txt) * (7.8 * 0.50);
                    $tx = max($cx + 3, $cx + $col['w'] - $approxW - 5);
                } elseif ($col['align'] === 'C' && strlen($txt) <= 10) {
                    $approxW = strlen($txt) * (7.8 * 0.50);
                    $tx = max($cx + 3, $cx + ($col['w'] - $approxW) / 2);
                }
                $drawText($tx, $y - 12.8, $txt, 7.8, $cIdx === 1);
                $cx += $col['w'];
                if ($cx < $margin + $contentW - 1) {
                    $s .= "q 0.82 0.82 0.82 RG 0.4 w " . number_format($cx, 2, '.', '') . ' ' . number_format($y, 2, '.', '') . ' m ' . number_format($cx, 2, '.', '') . ' ' . number_format($y - $rowH, 2, '.', '') . " l S Q\n";
                }
            }
            $y -= $rowH;
        }

        // Grand Total Bar
        if ($y - 24.0 < 55.0) {
            $pagesStreams[] = $s;
            $s = '';
            $y = $pageH - $margin;
        }
        $drawRect($margin, $y - 22, $contentW, 22, '0.96 0.77 0.00', '0.07 0.07 0.07', 0.8);
        $drawText($margin + 10, $y - 14.5, 'TOTAL PENDAPATAN (STATUS PEMBAYARAN LUNAS)', 8.2, true, '0.04 0.04 0.04');
        $totalStr = format_rupiah($report['summary']['revenue']);
        $drawText($margin + $contentW - (strlen($totalStr) * 4.7) - 8, $y - 14.5, $totalStr, 9.0, true, '0.04 0.04 0.04');
        $y -= 30;
    }

    $pagesStreams[] = $s;

    // Add page footers to each page stream
    $totalPages = count($pagesStreams);
    foreach ($pagesStreams as $pIdx => $stream) {
        $footerY = 20.0;
        $pageNumText = 'Halaman ' . ($pIdx + 1) . ' dari ' . $totalPages;
        $pagesStreams[$pIdx] .= "BT /F1 7.5 Tf 0.45 0.45 0.45 rg 1 0 0 1 " . number_format($margin, 2, '.', '') . " {$footerY} Tm (" . pdf_escape_text($shopName . ' - Service Center Management System') . ") Tj ET\n";
        $pagesStreams[$pIdx] .= "BT /F1 7.5 Tf 0.45 0.45 0.45 rg 1 0 0 1 " . number_format($margin + $contentW - 72, 2, '.', '') . " {$footerY} Tm (" . pdf_escape_text($pageNumText) . ") Tj ET\n";
    }

    // Build PDF object tree
    $objects = [];
    $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
    $kidsRefs = [];
    $objId = 5; // 3 = Helvetica, 4 = Helvetica-Bold

    $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
    $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

    foreach ($pagesStreams as $streamContent) {
        $pageObjId = $objId++;
        $contentObjId = $objId++;
        $kidsRefs[] = "{$pageObjId} 0 R";

        $objects[$pageObjId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentObjId} 0 R >>";
        $len = strlen($streamContent);
        $objects[$contentObjId] = "<< /Length {$len} >>\nstream\n{$streamContent}endstream";
    }

    $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $kidsRefs) . "] /Count " . count($kidsRefs) . " >>";
    ksort($objects);

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $count = count($objects) + 1;
    $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
    for ($i = 1; $i < $count; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

    $filename = 'Laporan_Service_' . str_replace('-', '', $report['start_date']) . '_' . str_replace('-', '', $report['end_date']) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Pragma: no-cache');
    echo $pdf;
    exit;
}
