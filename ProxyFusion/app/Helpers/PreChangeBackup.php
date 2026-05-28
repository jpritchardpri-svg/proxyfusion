<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\ConfigBackupModel;
use RuntimeException;
use Throwable;

/**
 * Creates mandatory pre-change configuration backups before destructive actions.
 */
final class PreChangeBackup
{
    /**
     * @param list<string> $modules
     */
    public static function create(array $modules, string $context): void
    {
        try {
            (new ConfigBackupModel())->createPreChange($modules, $context);
        } catch (Throwable $e) {
            Logger::error('Pre-change backup failed', [
                'modules' => $modules,
                'context' => $context,
                'message' => $e->getMessage(),
            ]);

            throw new RuntimeException(
                'Pre-change backup failed. The action was not executed.',
                0,
                $e
            );
        }
    }
}
