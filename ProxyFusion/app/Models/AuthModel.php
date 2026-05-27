<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Config;
use App\Helpers\Logger;
use App\Helpers\Session;

/**
 * Local application authentication (not ProxySQL users).
 */
final class AuthModel
{
    public function attempt(string $username, string $password): bool
    {
        if ($this->isRateLimited()) {
            Logger::warning('Rate-limited login attempt', ['username' => $username]);
            return false;
        }

        $configUser = Config::get('auth.username');
        $hash = Config::get('auth.password_hash');

        if (!is_string($configUser) || !is_string($hash) || $hash === '') {
            return false;
        }

        if (!hash_equals($configUser, $username)) {
            Logger::warning('Failed login attempt', ['username' => $username]);
            $this->recordFailedAttempt();
            return false;
        }

        if (!password_verify($password, $hash)) {
            Logger::warning('Failed login attempt', ['username' => $username]);
            $this->recordFailedAttempt();
            return false;
        }

        Session::regenerate();
        Session::remove('login_failures');
        Session::remove('login_block_until');
        Session::set('auth_user', $username);
        Logger::info('User logged in', ['username' => $username]);

        return true;
    }

    public function logout(): void
    {
        $user = Session::get('auth_user');
        Session::destroy();
        Session::start();

        if (is_string($user)) {
            Logger::info('User logged out', ['username' => $user]);
        }
    }

    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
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
