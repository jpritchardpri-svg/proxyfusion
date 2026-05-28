<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Config;
use App\Helpers\LdapAuth;
use App\Helpers\Logger;
use App\Helpers\Session;
use App\Models\AppUserModel;

/**
 * Application authentication (local and LDAP/FreeIPA).
 */
final class AuthModel
{
    public function attempt(string $username, string $password): bool
    {
        if ($this->isRateLimited()) {
            Logger::access('Rate-limited login attempt', ['username' => $username]);
            return false;
        }

        $driver = self::authDriver();

        if ($driver === 'ldap' || $driver === 'ldap_or_local') {
            if ($this->attemptLdap($username, $password)) {
                return true;
            }

            if ($driver === 'ldap') {
                Logger::access('Failed LDAP login attempt', ['username' => $username]);
                $this->recordFailedAttempt();
                return false;
            }
        }

        if ($driver === 'local' || $driver === 'ldap_or_local') {
            return $this->attemptLocal($username, $password);
        }

        Logger::warning('Unknown auth driver configured', ['driver' => $driver]);
        $this->recordFailedAttempt();

        return false;
    }

    public function logout(): void
    {
        $user = Session::get('auth_user');
        Session::destroy();
        Session::start();

        if (is_string($user)) {
            Logger::access('User logged out', ['username' => $user]);
        }
    }

    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function authDriver(): string
    {
        $driver = Config::get('auth.driver', 'local');

        return is_string($driver) ? $driver : 'local';
    }

    public static function usesLdap(): bool
    {
        $driver = self::authDriver();

        return $driver === 'ldap' || $driver === 'ldap_or_local';
    }

    /**
     * @return string
     */
    public static function passwordValidationRules(): string
    {
        if (self::usesLdap() && self::authDriver() === 'ldap') {
            return 'required|string|min:1|max:128';
        }

        return 'required|string|min:12|max:128';
    }

    private function attemptLocal(string $username, string $password): bool
    {
        $appUser = (new AppUserModel())->findByUsername($username);
        if ($appUser !== null) {
            if ((int) ($appUser['enabled'] ?? 0) !== 1) {
                Logger::access('Disabled local operator login attempt', ['username' => $username]);
                $this->recordFailedAttempt();

                return false;
            }

            $hash = $appUser['password_hash'] ?? '';
            if (!is_string($hash) || $hash === '' || !password_verify($password, $hash)) {
                Logger::access('Failed login attempt', ['username' => $username]);
                $this->recordFailedAttempt();

                return false;
            }

            $this->establishSession($username, 'local');

            return true;
        }

        $configUser = Config::get('auth.username');
        $hash = Config::get('auth.password_hash');

        if (!is_string($configUser) || !is_string($hash) || $hash === '') {
            return false;
        }

        if (!hash_equals($configUser, $username)) {
            Logger::access('Failed login attempt', ['username' => $username]);
            $this->recordFailedAttempt();
            return false;
        }

        if (!password_verify($password, $hash)) {
            Logger::access('Failed login attempt', ['username' => $username]);
            $this->recordFailedAttempt();
            return false;
        }

        $this->establishSession($username, 'local');

        return true;
    }

    private function attemptLdap(string $username, string $password): bool
    {
        $result = (new LdapAuth())->authenticate($username, $password);
        if (($result['ok'] ?? false) !== true) {
            return false;
        }

        $authenticatedUser = $result['username'] ?? $username;
        if (!is_string($authenticatedUser) || $authenticatedUser === '') {
            return false;
        }

        $groups = $result['groups'] ?? [];
        if (!is_array($groups)) {
            $groups = [];
        }

        $this->establishSession($authenticatedUser, 'ldap', $groups);

        return true;
    }

    /**
     * @param list<string> $groups
     */
    private function establishSession(string $username, string $method, array $groups = []): void
    {
        Session::regenerate();
        Session::remove('login_failures');
        Session::remove('login_block_until');
        Session::set('auth_user', $username);
        Session::set('auth_method', $method);
        Session::set('auth_groups', $groups);
        Logger::access('User logged in', [
            'username' => $username,
            'method' => $method,
            'groups' => $groups,
        ]);
    }

    private function isRateLimited(): bool
    {
        $blockedUntil = Session::get('login_block_until', 0);

        return is_int($blockedUntil) && $blockedUntil > time();
    }

    private function recordFailedAttempt(): void
    {
        $failures = (int) Session::get('login_failures', 0) + 1;
        Session::set('login_failures', $failures);

        if ($failures >= 5) {
            Session::set('login_block_until', time() + min(900, 30 * ($failures - 4)));
        }
    }
}
