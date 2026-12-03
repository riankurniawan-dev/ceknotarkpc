<?php
/**
 * Admin Report Export Handler (PDF & Excel)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/report_helper.php';

require_admin();

$type = ($_GET['type'] ?? 'pdf') === 'excel' ? 'excel' : 'pdf';
$report = get_report_data($_GET);
$settings = get_settings();

if ($type === 'excel') {
    export_report_excel($report, $settings);
} else {
    export_report_pdf($report, $settings);
}
