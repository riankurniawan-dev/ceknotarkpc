<?php
/**
 * Session Authentication & CSRF Protection
 * RK PhoneCare Service Status
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Start secure PHP session.
 */
function init_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

    session_name('rkpc_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Generate or return current CSRF token.
 */
function csrf_token(): string
{
    init_session();
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Hidden CSRF input field for forms.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify CSRF token from POST request.
 */
function verify_csrf(): bool
{
    init_session();
    $submitted = $_POST['csrf_token'] ?? '';
    $stored    = $_SESSION['_csrf_token'] ?? '';

    if (!is_string($submitted) || !is_string($stored) || $submitted === '' || $stored === '') {
        return false;
    }

    return hash_equals($stored, $submitted);
}

/**
 * Enforce CSRF validation or abort with 403.
 */
function require_csrf(): void
{
    if (!verify_csrf()) {
        http_response_code(403);
        exit('Permintaan tidak valid atau sesi kedaluwarsa (CSRF). Silakan muat ulang halaman dan coba lagi.');
    }
}

/**
 * Check if admin user is logged in.
 */
function is_admin_logged_in(): bool
{
    init_session();
    return !empty($_SESSION['admin_user_id'])
        && !empty($_SESSION['admin_username'])
        && in_array((string)($_SESSION['admin_role'] ?? ''), ['admin', 'staff'], true);
}

/**
 * Check if kasir (or admin) user is logged in.
 */
function is_kasir_logged_in(): bool
{
    init_session();
    return !empty($_SESSION['admin_user_id'])
        && !empty($_SESSION['admin_username'])
        && in_array((string)($_SESSION['admin_role'] ?? ''), ['kasir', 'admin'], true);
}

/**
 * Require admin authentication for protected pages.
 */
function require_admin(): array
{
    init_session();
    if (!is_admin_logged_in()) {
        if (!empty($_SESSION['admin_user_id']) && ($_SESSION['admin_role'] ?? '') === 'kasir') {
            flash_set('error', 'Akun kasir tidak memiliki akses ke halaman Admin.');
            redirect('kasir/index.php');
        }
        redirect('admin/login.php');
    }

    return [
        'id'       => (int)$_SESSION['admin_user_id'],
        'username' => (string)$_SESSION['admin_username'],
        'name'     => (string)($_SESSION['admin_name'] ?? 'Admin'),
        'role'     => (string)($_SESSION['admin_role'] ?? 'admin'),
    ];
}

/**
 * Require kasir (or admin) authentication for kasir portal pages.
 */
function require_kasir(): array
{
    init_session();
    if (!is_kasir_logged_in()) {
        redirect('kasir/login.php');
    }

    return [
        'id'       => (int)$_SESSION['admin_user_id'],
        'username' => (string)$_SESSION['admin_username'],
        'name'     => (string)($_SESSION['admin_name'] ?? 'Kasir'),
        'role'     => (string)($_SESSION['admin_role'] ?? 'kasir'),
    ];
}

/**
 * Attempt login with allowed roles.
 */
function attempt_role_login(string $username, string $password, array $allowedRoles): bool
{
    init_session();

    $username = trim($username);
    if ($username === '' || $password === '') {
        return false;
    }

    try {
        $stmt = db()->prepare('SELECT id, username, password, name, role FROM users WHERE username = :username LIMIT 1');
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string)$user['password'])) {
            return false;
        }

        if (!in_array((string)$user['role'], $allowedRoles, true)) {
            return false;
        }

        // Regenerate session ID to prevent session fixation
        session_regenerate_id(true);

        $_SESSION['admin_user_id']  = (int)$user['id'];
        $_SESSION['admin_username'] = (string)$user['username'];
        $_SESSION['admin_name']     = (string)$user['name'];
        $_SESSION['admin_role']     = (string)$user['role'];
        $_SESSION['login_time']     = time();

        // Refresh CSRF token after login
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

        return true;
    } catch (Throwable $e) {
        error_log('[RK PhoneCare Auth Error] ' . $e->getMessage());
        return false;
    }
}

/**
 * Attempt admin login with username and password.
 */
function attempt_login(string $username, string $password): bool
{
    return attempt_role_login($username, $password, ['admin', 'staff']);
}

/**
 * Attempt kasir login (kasir or admin role).
 */
function attempt_kasir_login(string $username, string $password): bool
{
    return attempt_role_login($username, $password, ['kasir', 'admin']);
}

/**
 * Log out current admin session safely.
 */
function logout_admin(): void
{
    init_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
