<?php
/**
 * Database Configuration & PDO Connection
 * RK PhoneCare Service Status
 */

declare(strict_types=1);

define('DB_HOST', getenv('RK_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('RK_DB_PORT') ?: '3306');
define('DB_NAME', getenv('RK_DB_NAME') ?: 'rk_phonecare');
define('DB_USER', getenv('RK_DB_USER') ?: 'root');
define('DB_PASS', getenv('RK_DB_PASS') !== false ? getenv('RK_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Return shared PDO instance.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        error_log('[RK PhoneCare DB Error] ' . $e->getMessage());
        http_response_code(503);
        exit('Sistem sedang dalam pemeliharaan. Silakan coba beberapa saat lagi.');
    }

    return $pdo;
}
