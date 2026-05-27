<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;
use App\Helpers\ProxySqlUserSync;

/**
 * Detects disk vs runtime user configuration drift.
 *
 * Users are keyed by (username, frontend, backend). The same username with
 * separate frontend and backend rows is expected, not duplicate drift.
 */
final class RuntimeDiagnosticsModel
{
    /**
     * @return array{
     *     disk_count: int,
     *     runtime_count: int,
     *     disk_entries: int,
     *     runtime_entries: int,
     *     duplicate_usernames: list<string>,
     *     extra_runtime_usernames: list<string>,
     *     missing_runtime_usernames: list<string>,
     *     drift_detected: bool,
     *     content_synced: bool
     * }
     */
    public function userDiagnostics(): array
    {
        $diskRows = Database::fetchAll(ProxySqlUserSync::selectSql('mysql_users'));
        $runtimeRows = Database::fetchAll(ProxySqlUserSync::selectSql('runtime_mysql_users'));

        return ProxySqlUserSync::diagnostics($diskRows, $runtimeRows);
    }
}
