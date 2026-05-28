<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Secure session management.
 */
final class Session
{
    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }

        $name = Config::get('session.name', 'PROXYFUSIONSESSID');
        if (is_string($name) && $name !== '') {
            session_name($name);
        }

        $configuredSecure = Config::get('session.secure');
        $secure = is_bool($configuredSecure) ? $configuredSecure : is_request_secure();
        $lifetime = (int) Config::get('session.lifetime', 3600);
        $sameSite = Config::get('session.samesite', 'Strict');

        if (!is_string($sameSite)) {
            $sameSite = 'Strict';
        }

        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        session_start();
        self::$started = true;

        if (!isset($_SESSION['_created'])) {
            $_SESSION['_created'] = time();
        } elseif (time() - (int) $_SESSION['_created'] > $lifetime) {
            self::destroy();
            self::start();
            $_SESSION['_created'] = time();
        }

        if (!isset($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'] ?? '',
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();
        self::$started = false;
    }

    /**
     * Release the session lock before slow operations (LDAP tests, etc.).
     */
    public static function writeClose(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
            self::$started = false;
        }
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash'][$key] = $value;
    }

    /**
     * @return mixed
     */
    public static function getFlash(string $key, mixed $default = null): mixed
    {
        if (!isset($_SESSION['_flash'][$key])) {
            return $default;
        }

        $value = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);

        return $value;
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function flashInput(array $input): void
    {
        unset(
            $input['_csrf_token'],
            $input['admin_password'],
            $input['admin_password_confirm'],
            $input['password'],
            $input['proxysql_password']
        );
        Session::flash('old_input', $input);
    }

    /**
     * @return array<string, mixed>
     */
    public static function oldInput(): array
    {
        $old = Session::getFlash('old_input', []);

        return is_array($old) ? $old : [];
    }
}
