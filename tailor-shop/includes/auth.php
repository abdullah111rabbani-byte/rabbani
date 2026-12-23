<?php
declare(strict_types=1);

/**
 * Configure and start hardened PHP session.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('GOLDENSTITCHSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Idle timeout: 2 hours
    $timeout = 7200;
    if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > $timeout) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_flashes'] = [['type' => 'warning', 'message' => 'Your session expired due to inactivity. Please sign in again.']];
    }
    $_SESSION['last_activity'] = time();
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

function current_user(): ?array
{
    static $user = null;
    static $loadedForId = null;

    $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    if ($uid <= 0) {
        return null;
    }
    if ($user !== null && $loadedForId === $uid) {
        return $user;
    }

    try {
        $stmt = db()->prepare('SELECT id, full_name, username, email, phone, role, is_active, last_login_at FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$uid]);
        $row = $stmt->fetch();
        if (!$row || !(int)$row['is_active']) {
            logout_user(false);
            return null;
        }
        $user = $row;
        $loadedForId = $uid;
        $_SESSION['user_role'] = $row['role'];
        $_SESSION['user_name'] = $row['full_name'];
        return $user;
    } catch (Throwable $e) {
        error_log('[CurrentUser] ' . $e->getMessage());
        return null;
    }
}

function has_role(array $allowedRoles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    return in_array($user['role'], $allowedRoles, true);
}

function require_auth(): array
{
    $user = current_user();
    if (!$user) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Authentication required.']);
            exit;
        }
        flash('warning', 'Please sign in to access Golden Stitch & Fabric.');
        redirect('auth/login.php');
    }
    return $user;
}

function require_role(array $allowedRoles): array
{
    $user = require_auth();
    if (!in_array($user['role'], $allowedRoles, true)) {
        log_activity('access_denied', 'Unauthorized access attempt to ' . ($_SERVER['REQUEST_URI'] ?? 'unknown'), 'auth', (int)$user['id']);
        http_response_code(403);
        redirect('auth/unauthorized.php');
    }
    return $user;
}

function attempt_login(string $identifier, string $password): array
{
    $identifier = trim($identifier);
    if ($identifier === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both username/email and password.'];
    }

    // Simple session-based brute-force throttle
    $attempts = (int)($_SESSION['_login_attempts'] ?? 0);
    $lockUntil = (int)($_SESSION['_login_lock_until'] ?? 0);
    if ($lockUntil > time()) {
        $wait = $lockUntil - time();
        return ['ok' => false, 'error' => "Too many failed attempts. Please wait {$wait} seconds and try again."];
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE (username = ? OR email = ?) LIMIT 1');
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string)$user['password_hash'])) {
        $attempts++;
        $_SESSION['_login_attempts'] = $attempts;
        if ($attempts >= 5) {
            $_SESSION['_login_lock_until'] = time() + 60;
            $_SESSION['_login_attempts'] = 0;
        }
        log_activity('login_failed', "Failed login attempt for identifier: {$identifier}", 'auth', null, null);
        return ['ok' => false, 'error' => 'Invalid username/email or password.'];
    }

    if (!(int)$user['is_active']) {
        log_activity('login_blocked', "Inactive account attempted login: {$user['username']}", 'user', (int)$user['id'], (int)$user['id']);
        return ['ok' => false, 'error' => 'This account has been deactivated. Contact a Super Admin.'];
    }

    // Regenerate session ID upon authentication
    session_regenerate_id(true);
    unset($_SESSION['_login_attempts'], $_SESSION['_login_lock_until'], $_SESSION['_csrf_token']);

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['last_activity'] = time();

    $upd = db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $upd->execute([(int)$user['id']]);

    log_activity('login', "User {$user['username']} signed in.", 'user', (int)$user['id'], (int)$user['id']);
    return ['ok' => true, 'user' => $user];
}

function logout_user(bool $log = true): void
{
    if ($log && !empty($_SESSION['user_id'])) {
        $uid = (int)$_SESSION['user_id'];
        $uname = $_SESSION['user_name'] ?? 'User';
        log_activity('logout', "{$uname} signed out.", 'user', $uid, $uid);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool)$params['secure'], (bool)$params['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
