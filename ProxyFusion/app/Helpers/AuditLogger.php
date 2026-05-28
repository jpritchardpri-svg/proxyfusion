<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Persistent operator audit trail for production-changing actions.
 */
final class AuditLogger
{
    /**
     * @param array<string, mixed> $details
     */
    public static function record(string $action, ?int $instanceId = null, array $details = []): void
    {
        $actor = Session::get('auth_user');
        $context = [
            'actor' => is_string($actor) ? $actor : null,
            'instance_id' => $instanceId,
        ];

        if ($details !== []) {
            $context['details'] = $details;
        }

        Logger::change(Redactor::text($action), $context);
    }
}
