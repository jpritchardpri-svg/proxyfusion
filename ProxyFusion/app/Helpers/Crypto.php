<?php

declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

/**
 * Authenticated encryption for local application secrets.
 */
final class Crypto
{
    public static function generateKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    public static function encrypt(string $plaintext): string
    {
        $key = self::key();
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($ciphertext === false || $tag === '') {
            throw new RuntimeException('Secret encryption failed.');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt(string $encoded): string
    {
        $payload = base64_decode($encoded, true);
        if ($payload === false || strlen($payload) < 29) {
            throw new RuntimeException('Secret payload is invalid.');
        }

        $iv = substr($payload, 0, 12);
        $tag = substr($payload, 12, 16);
        $ciphertext = substr($payload, 28);
        $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);

        if ($plaintext === false) {
            throw new RuntimeException('Secret decryption failed.');
        }

        return $plaintext;
    }

    private static function key(): string
    {
        $encoded = Config::get('security.encryption_key');
        if (!is_string($encoded) || $encoded === '') {
            throw new RuntimeException('Missing ProxyFusion encryption key.');
        }

        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('Invalid ProxyFusion encryption key.');
        }

        return $key;
    }
}
