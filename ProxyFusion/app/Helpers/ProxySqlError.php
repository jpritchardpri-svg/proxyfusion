<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Database\Database;
use App\Models\ProxyInstanceModel;
use Throwable;

/**
 * Builds operator-facing ProxySQL connection error messages.
 */
final class ProxySqlError
{
    /**
     * @param array<string, mixed>|null $instance
     */
    public static function message(Throwable $e, ?string $context = null, ?array $instance = null): string
    {
        $message = Database::userFacingError($e);
        $parts = [];

        if ($context !== null && $context !== '') {
            $parts[] = $context;
        }

        if ($instance !== null) {
            $parts[] = sprintf(
                'Instance: %s (%s:%d, user %s).',
                (string) ($instance['name'] ?? 'unknown'),
                (string) ($instance['host'] ?? 'unknown'),
                (int) ($instance['port'] ?? 0),
                (string) ($instance['username'] ?? 'unknown')
            );
        }

        $parts[] = $message;

        return implode(' ', $parts);
    }

    /**
     * @return array{ok: bool, message: string, detail?: string}
     */
    public static function testActiveInstance(): array
    {
        try {
            $instance = InstanceContext::current();
            $withSecret = (new ProxyInstanceModel())->find((int) $instance['id'], includeSecret: true);
            if ($withSecret === null) {
                return [
                    'ok' => false,
                    'message' => 'Selected ProxySQL instance was not found.',
                ];
            }

            return Database::testConnectionResult(
                (string) $withSecret['host'],
                (int) $withSecret['port'],
                (string) $withSecret['username'],
                (string) ($withSecret['password'] ?? ''),
            );
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => self::message($e, 'Unable to test the selected ProxySQL instance.'),
            ];
        }
    }
}
