<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * CSRF token generation and validation.
 */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf_token');

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf_token', $token);
        }

        return $token;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . e(self::token()) . '">';
    }

    public static function validate(?string $token): bool
    {
        $sessionToken = Session::get('_csrf_token');

        if (!is_string($sessionToken) || !is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($sessionToken, $token);
    }

    public static function verifyRequest(): void
    {
        $token = $_POST['_csrf_token'] ?? null;

        if (!self::validate(is_string($token) ? $token : null)) {
            throw new CsrfException('Invalid CSRF token.');
        }
    }
}
