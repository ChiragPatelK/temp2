<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Centralized session, CSRF token, and flash-message manager.
 */
final class Session
{
    private static bool $started = false;
    private static int $lifetimeSeconds = 3600;

    public static function start(array $sessionConfig): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }

        self::$lifetimeSeconds = max(300, (int)($sessionConfig['lifetime_seconds'] ?? 3600));
        $appEnv = strtolower(trim((string)($sessionConfig['app_env'] ?? 'local')));
        $name = (string)($sessionConfig['name'] ?? 'truereward_sid');
        $secure = (bool)($sessionConfig['cookie_secure'] ?? false);
        $sameSite = (string)($sessionConfig['cookie_samesite'] ?? 'Lax');
        if (!in_array($sameSite, ['Lax', 'Strict', 'None'], true)) {
            $sameSite = 'Lax';
        }

        if ($appEnv === 'production' && !$secure) {
            error_log('[TrueReward Security] Misconfiguration: SESSION_COOKIE_SECURE must be true when APP_ENV=production.');
            throw new \RuntimeException('Configuration error: Secure HTTPS session cookies (SESSION_COOKIE_SECURE=true) are required in production.');
        }

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.cookie_httponly', '1');
            session_name($name);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => $sameSite,
            ]);
        }

        session_start();
        self::$started = true;

        // Enforce idle session timeout
        $now = time();
        if (isset($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > self::$lifetimeSeconds) {
            self::invalidate();
            session_start();
            self::flash('error', 'Your session expired due to inactivity. Please sign in again.');
        }
        $_SESSION['last_activity'] = $now;

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['last_activity'] = time();
    }

    public static function setAuthenticatedUser(array $user): void
    {
        self::regenerate();
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'role' => (string)$user['role'],
            'full_name' => (string)$user['full_name'],
            'email' => (string)$user['email'],
            'phone' => $user['phone'] !== null ? (string)$user['phone'] : '',
        ];
    }

    public static function user(): ?array
    {
        return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
    }

    public static function isAuthenticated(): bool
    {
        $u = self::user();
        return $u !== null && !empty($u['id']) && !empty($u['role']);
    }

    public static function role(): ?string
    {
        $u = self::user();
        return $u !== null ? (string)$u['role'] : null;
    }

    public static function invalidate(): void
    {
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?? '/',
                    'domain' => $params['domain'] ?? '',
                    'secure' => (bool)($params['secure'] ?? false),
                    'httponly' => (bool)($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        self::$started = false;
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['csrf_token'];
    }

    public static function verifyCsrfToken(?string $submittedToken): bool
    {
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if (!is_string($submittedToken) || $submittedToken === '' || $sessionToken === '') {
            return false;
        }
        return hash_equals($sessionToken, $submittedToken);
    }

    public static function flash(string $key, string $message): void
    {
        $_SESSION['_flash'][$key] = $message;
    }

    public static function getFlash(string $key): ?string
    {
        if (!isset($_SESSION['_flash'][$key])) {
            return null;
        }
        $msg = (string)$_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $msg;
    }

    public static function setOldInput(array $input): void
    {
        unset($input['password'], $input['password_confirm'], $input['_csrf_token']);
        $_SESSION['_old'] = $input;
    }

    public static function old(string $key, string $default = ''): string
    {
        if (!isset($_SESSION['_old'][$key])) {
            return $default;
        }
        return (string)$_SESSION['_old'][$key];
    }

    public static function clearOldInput(): void
    {
        unset($_SESSION['_old']);
    }
}
