<?php
/**
 * Shared Helper Functions
 * RK PhoneCare Service Status
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * HTML-escape helper for XSS protection.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Detect application base URL path dynamically (works on root vhost or /ceknota subfolder).
 */
function app_base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string)$_SERVER['DOCUMENT_ROOT']) : false;
    $appRoot = realpath(__DIR__ . '/..');

    if ($docRoot && $appRoot) {
        $docNorm = rtrim(str_replace('\\', '/', $docRoot), '/');
        $appNorm = rtrim(str_replace('\\', '/', $appRoot), '/');
        if (str_starts_with(strtolower($appNorm), strtolower($docNorm))) {
            $rel = substr($appNorm, strlen($docNorm));
            $base = $rel === '' ? '' : '/' . ltrim($rel, '/');
            return $base;
        }
    }

    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (str_contains($scriptName, '/admin/')) {
        $base = substr($scriptName, 0, strpos($scriptName, '/admin/'));
    } elseif (str_contains($scriptName, '/kasir/')) {
        $base = substr($scriptName, 0, strpos($scriptName, '/kasir/'));
    } else {
        $dir = rtrim(dirname($scriptName), '/');
        $base = ($dir === '.' || $dir === '') ? '' : $dir;
    }

    return $base;
}

/**
 * Build full app-relative URL.
 */
function url(string $path = ''): string
{
    $base = app_base_url();
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return $base === '' ? '/' : $base . '/';
    }
    return ($base === '' ? '' : $base) . '/' . $clean;
}

/**
 * Build cache-busted asset URL using filemtime (prevents Cloudflare/browser stale JS/CSS).
 */
function asset_url(string $path): string
{
    $clean = ltrim($path, '/');
    $fullPath = __DIR__ . '/../' . $clean;
    $ver = is_file($fullPath) ? (string)filemtime($fullPath) : '1';
    return url($clean) . '?v=' . $ver;
}

/**
 * Safe redirect helper.
 */
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Official Service Statuses (ordered).
 */
function service_statuses(): array
{
    return [
        'Menunggu Diagnosa',
        'Sedang Diagnosa',
        'Menunggu Konfirmasi',
        'Menunggu Sparepart',
        'Sedang Dikerjakan',
        'Testing',
        'Selesai',
        'Siap Diambil',
        'Sudah Diambil',
        'Dibatalkan',
    ];
}

/**
 * Official Payment Statuses.
 */
function payment_statuses(): array
{
    return [
        'Belum Dibayar',
        'DP',
        'Sebagian',
        'Lunas',
    ];
}

/**
 * Payment Methods for Cashier.
 */
function payment_methods(): array
{
    return [
        'Tunai',
        'Transfer Bank',
        'QRIS',
        'E-Wallet',
    ];
}

/**
 * Service Categories.
 */
function service_categories(): array
{
    return [
        'Hardware',
        'Software',
        'Microsoldering',
        'Ganti Sparepart',
        'Diagnosa / Cek Unit',
        'Lainnya',
    ];
}

/**
 * CSS badge class for service status (Black / Gray / White / Yellow only).
 */
function status_badge_class(string $status): string
{
    return match ($status) {
        'Sedang Dikerjakan', 'Testing', 'Sedang Diagnosa' => 'badge-yellow',
        'Menunggu Konfirmasi', 'Menunggu Sparepart', 'Menunggu Diagnosa' => 'badge-outline-yellow',
        'Selesai', 'Siap Diambil' => 'badge-white',
        'Sudah Diambil' => 'badge-gray',
        'Dibatalkan' => 'badge-muted',
        default => 'badge-gray',
    };
}

/**
 * CSS badge class for payment status.
 */
function payment_badge_class(string $paymentStatus): string
{
    return match ($paymentStatus) {
        'Lunas' => 'badge-yellow',
        'DP', 'Sebagian' => 'badge-outline-yellow',
        default => 'badge-gray',
    };
}

/**
 * Format Indonesian Rupiah.
 */
function format_rupiah(mixed $amount): string
{
    if ($amount === null || $amount === '') {
        return 'Rp 0';
    }
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

/**
 * Format datetime / date in Indonesian.
 */
function format_date_id(?string $dateStr, bool $withTime = false, bool $shortMonth = false): string
{
    if (empty($dateStr)) {
        return '-';
    }

    $ts = strtotime($dateStr);
    if ($ts === false) {
        return '-';
    }

    $monthsFull = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $monthsShort = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    $day = date('d', $ts);
    $monthNum = (int)date('n', $ts);
    $year = date('Y', $ts);
    $monthName = $shortMonth ? $monthsShort[$monthNum] : $monthsFull[$monthNum];

    $formatted = "{$day} {$monthName} {$year}";
    if ($withTime) {
        $formatted .= ' • ' . date('H:i', $ts);
    }

    return $formatted;
}

/**
 * Strip non-digits from phone number.
 */
function clean_phone_digits(string $phone): string
{
    return preg_replace('/\D+/', '', trim($phone)) ?? '';
}

/**
 * Normalize phone number to standard 08xxx local display format when Indonesian, or clean digits.
 */
function normalize_phone(string $phone): string
{
    $digits = clean_phone_digits($phone);
    if (str_starts_with($digits, '62') && strlen($digits) >= 10) {
        return '0' . substr($digits, 2);
    }
    return $digits;
}

/**
 * Convert phone number to international 628xxx format for WhatsApp wa.me links.
 */
function whatsapp_intl_phone(string $phone): string
{
    $digits = clean_phone_digits($phone);
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    if (str_starts_with($digits, '8')) {
        return '62' . $digits;
    }
    return $digits;
}

/**
 * Validate Indonesian / standard WhatsApp phone number.
 */
function is_valid_phone(string $phone): bool
{
    $digits = clean_phone_digits($phone);
    return strlen($digits) >= 9 && strlen($digits) <= 15;
}

/**
 * Validate positive integer ID.
 */
function validate_id(mixed $value): ?int
{
    if (is_int($value)) {
        return $value > 0 ? $value : null;
    }
    if (!is_string($value) && !is_numeric($value)) {
        return null;
    }
    $str = trim((string)$value);
    if ($str === '' || !ctype_digit($str)) {
        return null;
    }
    $int = (int)$str;
    return $int > 0 ? $int : null;
}

/**
 * Validate YYYY-MM-DD date string.
 */
function is_valid_date(?string $date): bool
{
    if ($date === null || $date === '') {
        return false;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

/**
 * Load application settings with safe defaults.
 */
function get_settings(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $defaults = [
        'shop_name'       => 'RK PHONECARE',
        'shop_tagline'    => 'SERVICE HP • SOLUSI TEPAT, CEPAT & PROFESIONAL',
        'whatsapp_number' => '6282396024774',
        'shop_address'    => 'Jl. Ahmad Yani No. 45, Makassar',
        'operating_hours' => 'Senin - Sabtu • 09:00 - 21:00 WITA',
        'invoice_prefix'  => 'RKPC',
    ];

    try {
        $stmt = db()->query('SELECT setting_key, setting_value FROM settings');
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            if (isset($row['setting_key'])) {
                $defaults[$row['setting_key']] = (string)($row['setting_value'] ?? '');
            }
        }
    } catch (Throwable $e) {
        error_log('[RK PhoneCare Settings Error] ' . $e->getMessage());
    }

    $cache = $defaults;
    return $cache;
}

function get_setting(string $key, string $default = ''): string
{
    $settings = get_settings();
    return $settings[$key] ?? $default;
}

/**
 * Build WhatsApp CTA URL with auto-filled invoice number message.
 */
function build_whatsapp_url(string $invoiceNumber = '', ?string $customPhone = null): string
{
    $phone = whatsapp_intl_phone($customPhone ?: get_setting('whatsapp_number', '6282396024774'));
    if ($invoiceNumber !== '') {
        $message = "Halo RK PhoneCare, saya ingin menanyakan status service nota {$invoiceNumber}.";
    } else {
        $message = 'Halo RK PhoneCare, saya ingin berkonsultasi mengenai service HP.';
    }
    return 'https://wa.me/' . rawurlencode($phone) . '?text=' . rawurlencode($message);
}

/**
 * Map smartphone brand name to 2-letter invoice code.
 */
function brand_invoice_code(string $brand): string
{
    $normalized = strtolower(trim($brand));
    $map = [
        'samsung'  => 'SM',
        'oppo'     => 'OP',
        'xiaomi'   => 'MI',
        'redmi'    => 'MI',
        'poco'     => 'MI',
        'vivo'     => 'VI',
        'infinix'  => 'IF',
        'realme'   => 'RL',
        'tecno'    => 'TC',
        'asus'     => 'AS',
        'rog'      => 'AS',
        'apple'    => 'AP',
        'iphone'   => 'AP',
        'ipad'     => 'AP',
        'itel'     => 'IT',
        'huawei'   => 'HW',
        'honor'    => 'HN',
        'nokia'    => 'NK',
        'sony'     => 'SN',
        'google'   => 'GP',
        'pixel'    => 'GP',
        'lenovo'   => 'LN',
        'motorola' => 'MT',
        'zte'      => 'ZT',
        'oneplus'  => 'ON',
    ];

    foreach ($map as $keyword => $code) {
        if ($normalized === $keyword || str_contains($normalized, $keyword)) {
            return $code;
        }
    }

    $alpha = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $normalized) ?? '');
    if (strlen($alpha) >= 2) {
        return substr($alpha, 0, 2);
    }
    if (strlen($alpha) === 1) {
        return $alpha . 'X';
    }
    return 'OT';
}

/**
 * Generate next unique invoice number per brand (e.g., RKPC-SM1001, RKPC-OP1001).
 * Must be called inside a DB transaction.
 */
function generate_next_invoice_number(PDO $pdo, string $brand, string $prefix = 'RKPC'): string
{
    $cleanPrefix = preg_replace('/[^A-Z0-9]/', '', strtoupper($prefix)) ?: 'RKPC';
    $brandCode = brand_invoice_code($brand);
    $head = $cleanPrefix . '-' . $brandCode;

    $stmt = $pdo->prepare(
        'SELECT invoice_number FROM service_orders WHERE invoice_number LIKE :like_head FOR UPDATE'
    );
    $stmt->execute(['like_head' => $head . '%']);
    $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $maxSeq = 1000;
    $headLen = strlen($head);
    foreach ($existing as $inv) {
        $suffix = substr((string)$inv, $headLen);
        if ($suffix !== '' && ctype_digit($suffix)) {
            $num = (int)$suffix;
            if ($num > $maxSeq) {
                $maxSeq = $num;
            }
        }
    }

    return $head . ($maxSeq + 1);
}

/**
 * Format fallback invoice number from brand + sequence/ID.
 */
function format_invoice_number(int $id, string $prefix = 'RKPC', string $brand = ''): string
{
    $cleanPrefix = preg_replace('/[^A-Z0-9]/', '', strtoupper($prefix)) ?: 'RKPC';
    $code = $brand !== '' ? brand_invoice_code($brand) : 'OT';
    $seq = 1000 + max(1, $id);
    return $cleanPrefix . '-' . $code . $seq;
}

/**
 * Flash message helpers (stored in PHP session).
 */
function flash_set(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION['_flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function flash_get(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

/**
 * Map detailed service status to 5-step customer progress indicator.
 * Returns array of ['label' => ..., 'state' => 'done'|'current'|'pending']
 */
function customer_progress_steps(string $status): array
{
    $steps = ['Diterima', 'Diagnosa', 'Dikerjakan', 'Testing', 'Selesai'];

    if ($status === 'Dibatalkan') {
        return [
            ['label' => 'Diterima', 'state' => 'done'],
            ['label' => 'Diagnosa', 'state' => 'done'],
            ['label' => 'Dibatalkan', 'state' => 'cancelled'],
        ];
    }

    $currentIdx = match ($status) {
        'Menunggu Diagnosa' => 0,
        'Sedang Diagnosa', 'Menunggu Konfirmasi', 'Menunggu Sparepart' => 1,
        'Sedang Dikerjakan' => 2,
        'Testing' => 3,
        'Selesai', 'Siap Diambil', 'Sudah Diambil' => 4,
        default => 0,
    };

    $result = [];
    foreach ($steps as $idx => $label) {
        if ($status === 'Sudah Diambil' || ($status === 'Siap Diambil' && $idx === 4) || ($status === 'Selesai' && $idx === 4)) {
            $state = ($idx < 4) ? 'done' : ($status === 'Sudah Diambil' ? 'done' : 'current');
        } elseif ($idx < $currentIdx) {
            $state = 'done';
        } elseif ($idx === $currentIdx) {
            $state = 'current';
        } else {
            $state = 'pending';
        }
        $result[] = ['label' => $label, 'state' => $state];
    }

    return $result;
}

/**
 * Fetch distinct previously entered device brand/model pairs for combobox suggestions.
 */
function get_existing_device_catalog(): array
{
    try {
        $rows = db()->query(
            'SELECT DISTINCT device_brand AS brand, device_model AS model
             FROM service_orders
             WHERE device_brand != "" AND device_model != ""
             ORDER BY device_brand ASC, device_model ASC
             LIMIT 300'
        )->fetchAll();
        return $rows ?: [];
    } catch (Throwable $e) {
        error_log('[RK PhoneCare Device Catalog Error] ' . $e->getMessage());
        return [];
    }
}

