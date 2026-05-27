<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;

/**
 * Detects disk vs runtime configuration drift and duplicate runtime rows.
 */
final class RuntimeDiagnosticsModel
{
    /**
     * @return array{
     *     disk_count: int,
     *     runtime_count: int,
     *     duplicate_usernames: list<string>,
     *     extra_runtime_usernames: list<string>
     * }
     */
    public function userDiagnostics(): array
    {
        $diskRows = Database::fetchAll('SELECT username FROM mysql_users ORDER BY username ASC');
        $runtimeRows = Database::fetchAll('SELECT username FROM runtime_mysql_users ORDER BY username ASC');

        $diskUsernames = [];
        foreach ($diskRows as $row) {
            $diskUsernames[(string) $row['username']] = true;
        }

        $runtimeCounts = [];
        foreach ($runtimeRows as $row) {
            $username = (string) $row['username'];
            $runtimeCounts[$username] = ($runtimeCounts[$username] ?? 0) + 1;
        }

        $duplicateUsernames = [];
        $extraRuntimeUsernames = [];
        foreach ($runtimeCounts as $username => $count) {
            if ($count > 1) {
                $duplicateUsernames[] = $username;
            }
            if (!isset($diskUsernames[$username])) {
                $extraRuntimeUsernames[] = $username;
            }
        }

        sort($duplicateUsernames, SORT_NATURAL);
        sort($extraRuntimeUsernames, SORT_NATURAL);

        return [
            'disk_count' => count($diskRows),
            'runtime_count' => count($runtimeRows),
            'duplicate_usernames' => $duplicateUsernames,
            'extra_runtime_usernames' => $extraRuntimeUsernames,
        ];
    }
}
