<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Removes secret material from log and audit contexts.
 */
final class Redactor
{
    private const SECRET_KEY_PATTERN = '/(password|passwd|pwd|secret|token|csrf|ciphertext|encryption[_-]?key|credential|authorization)/i';
    private const SECRET_TEXT_PATTERN = '/((password|passwd|pwd|secret|token|csrf|encryption[_-]?key|authorization)\s*[=:]\s*)([^,\s&}]+)/i';

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function context(array $context): array
    {
        return self::redactArray($context);
    }

    public static function text(string $value): string
    {
        return preg_replace(self::SECRET_TEXT_PATTERN, '$1[REDACTED]', $value) ?? $value;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function redactArray(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key)) {
                $values[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                /** @var array<string, mixed> $value */
                $values[$key] = self::redactArray($value);
            }
        }

        return $values;
    }
}
