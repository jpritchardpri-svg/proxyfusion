<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Database\AppDatabase;
use Throwable;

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
        try {
            $actor = Session::get('auth_user');
            $stmt = AppDatabase::connection()->prepare(
                'INSERT INTO audit_events (occurred_at, actor, instance_id, action, details)
                 VALUES (:occurred_at, :actor, :instance_id, :action, :details)'
            );
            $stmt->execute([
                'occurred_at' => gmdate('c'),
                'actor' => is_string($actor) ? $actor : null,
                'instance_id' => $instanceId,
                'action' => Redactor::text($action),
                'details' => $details === [] ? null : json_encode(Redactor::context($details), JSON_UNESCAPED_SLASHES),
            ]);
        } catch (Throwable $e) {
            Logger::error('Audit event write failed', [
                'action' => $action,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
