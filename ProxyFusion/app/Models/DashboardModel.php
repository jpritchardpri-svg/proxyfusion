<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;
use App\Helpers\Logger;
use App\Helpers\ProxySqlUserSync;
use PDOException;
use Throwable;

/**
 * ProxySQL dashboard and statistics queries.
 *
 * All SQL is predefined — no dynamic query construction.
 */
final class DashboardModel
{
    /**
     * @return array{data: array<string, mixed>, errors: list<string>}
     */
    public function getOverview(): array
    {
        Database::fetchOne('SELECT 1 AS ok');

        $data = [
            'version' => null,
            'uptime' => null,
            'servers' => [],
            'hostgroups' => [],
            'connection_pool' => [],
            'top_queries' => [],
            'frontend_users' => [],
            'backend_users' => [],
            'runtime_status' => [
                'users' => ['disk' => 0, 'runtime' => 0, 'synced' => true],
                'servers' => ['disk' => 0, 'runtime' => 0, 'synced' => true],
                'query_rules' => ['disk' => 0, 'runtime' => 0, 'synced' => true],
            ],
        ];
        $errors = [];

        $sections = [
            'ProxySQL version' => static fn (self $model): mixed => $model->getVersion(),
            'ProxySQL uptime' => static fn (self $model): mixed => $model->getUptime(),
            'backend servers' => static fn (self $model): mixed => $model->getBackendServers(),
            'hostgroups' => static fn (self $model): mixed => $model->getHostgroups(),
            'connection pool statistics' => static fn (self $model): mixed => $model->getConnectionPoolStats(),
            'top queries' => static fn (self $model): mixed => $model->getTopQueries(),
            'frontend users' => static fn (self $model): mixed => $model->getFrontendUsers(),
            'backend users' => static fn (self $model): mixed => $model->getBackendUsers(),
            'runtime configuration status' => static fn (self $model): mixed => $model->getRuntimeConfigStatus(),
        ];

        $keys = [
            'ProxySQL version' => 'version',
            'ProxySQL uptime' => 'uptime',
            'backend servers' => 'servers',
            'hostgroups' => 'hostgroups',
            'connection pool statistics' => 'connection_pool',
            'top queries' => 'top_queries',
            'frontend users' => 'frontend_users',
            'backend users' => 'backend_users',
            'runtime configuration status' => 'runtime_status',
        ];

        foreach ($sections as $label => $callback) {
            try {
                $data[$keys[$label]] = $callback($this);
            } catch (Throwable $e) {
                Logger::warning('Dashboard section failed', [
                    'section' => $label,
                    'message' => $e->getMessage(),
                ]);
                $errors[] = sprintf('%s: %s', $label, Database::userFacingError($e));
            }
        }

        return [
            'data' => $data,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getVersion(): ?array
    {
        return Database::fetchOne(
            'SELECT variable_name, variable_value
             FROM global_variables
             WHERE variable_name = \'admin-version\''
        ) ?? Database::fetchOne(
            'SELECT variable_name, variable_value
             FROM global_variables
             WHERE variable_name = \'version\''
        ) ?? Database::fetchOne(
            'SELECT variable_name, variable_value
             FROM global_variables
             WHERE variable_name LIKE \'%version%\'
             ORDER BY variable_name ASC
             LIMIT 1'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getUptime(): ?array
    {
        try {
            return Database::fetchOne(
                'SELECT variable_name, variable_value
                 FROM stats_memory_metrics
                 WHERE variable_name = \'ProxySQL_Uptime\''
            ) ?? Database::fetchOne(
                'SELECT \'ProxySQL_Uptime\' AS variable_name, variable_value
                 FROM global_variables
                 WHERE variable_name = \'ProxySQL_Uptime\''
            );
        } catch (PDOException) {
            return Database::fetchOne(
                'SELECT \'ProxySQL_Uptime\' AS variable_name, variable_value
                 FROM global_variables
                 WHERE variable_name = \'ProxySQL_Uptime\''
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getBackendServers(): array
    {
        try {
            return Database::fetchAll(
                'SELECT hostgroup_id, hostname, port, status, weight, compression,
                        max_connections, max_replication_lag, use_ssl, max_latency_ms,
                        comment
                 FROM runtime_mysql_servers
                 ORDER BY hostgroup_id ASC, hostname ASC, port ASC'
            );
        } catch (PDOException) {
            return Database::fetchAll(
                'SELECT hostgroup_id, hostname, port, status, weight, max_connections, comment
                 FROM runtime_mysql_servers
                 ORDER BY hostgroup_id ASC, hostname ASC, port ASC'
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getHostgroups(): array
    {
        $servers = Database::fetchAll(
            'SELECT DISTINCT hostgroup_id,
                    COUNT(*) AS server_count,
                    SUM(CASE WHEN status = \'ONLINE\' THEN 1 ELSE 0 END) AS online_count
             FROM runtime_mysql_servers
             GROUP BY hostgroup_id
             ORDER BY hostgroup_id ASC'
        );

        if ($servers !== []) {
            return $servers;
        }

        return Database::fetchAll(
            'SELECT DISTINCT hostgroup_id,
                    COUNT(*) AS server_count,
                    SUM(CASE WHEN status = \'ONLINE\' THEN 1 ELSE 0 END) AS online_count
             FROM mysql_servers
             GROUP BY hostgroup_id
             ORDER BY hostgroup_id ASC'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getConnectionPoolStats(): array
    {
        return Database::fetchAll(
            'SELECT hostgroup, srv_host, srv_port, status, ConnUsed, ConnFree,
                    ConnOK, ConnERR, MaxConnUsed, Queries, Bytes_data_sent,
                    Bytes_data_recv, Latency_us
             FROM stats_mysql_connection_pool
             ORDER BY hostgroup ASC, srv_host ASC, srv_port ASC'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTopQueries(int $limit = 20): array
    {
        $limit = max(1, min($limit, 100));

        return Database::fetchAll(
            'SELECT hostgroup, schemaname, username, digest_text, count_star,
                    sum_time, min_time, max_time, sum_rows_affected, sum_rows_sent
             FROM stats_mysql_query_digest
             ORDER BY sum_time DESC
             LIMIT ' . $limit
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getFrontendUsers(): array
    {
        return Database::fetchAll(
            'SELECT u.username,
                    COALESCE(s.frontend_connections, 0) AS frontend_connections,
                    COALESCE(s.frontend_max_connections, u.max_connections) AS frontend_max_connections,
                    u.default_hostgroup,
                    COALESCE(u.default_schema, \'\') AS default_schema,
                    u.active,
                    u.backend
             FROM runtime_mysql_users u
             LEFT JOIN stats_mysql_users s ON s.username = u.username
             WHERE u.frontend = 1
             ORDER BY COALESCE(s.frontend_connections, 0) DESC, u.username ASC, u.backend ASC'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getBackendUsers(): array
    {
        return Database::fetchAll(
            'SELECT username,
                    default_hostgroup,
                    COALESCE(default_schema, \'\') AS default_schema,
                    active,
                    frontend,
                    max_connections
             FROM runtime_mysql_users
             WHERE backend = 1
             ORDER BY username ASC, frontend ASC'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getRuntimeConfigStatus(): array
    {
        $users = ProxySqlUserSync::compareDiskRuntime(
            Database::fetchAll(ProxySqlUserSync::selectSql('mysql_users')),
            Database::fetchAll(ProxySqlUserSync::selectSql('runtime_mysql_users'))
        );
        $servers = $this->compareTables(
            'SELECT * FROM mysql_servers ORDER BY hostgroup_id ASC, hostname ASC, port ASC',
            'SELECT * FROM runtime_mysql_servers ORDER BY hostgroup_id ASC, hostname ASC, port ASC'
        );
        $rules = $this->compareTables(
            'SELECT * FROM mysql_query_rules ORDER BY rule_id ASC',
            'SELECT * FROM runtime_mysql_query_rules ORDER BY rule_id ASC'
        );

        return [
            'users' => [
                'disk' => $users['disk_count'],
                'runtime' => $users['runtime_count'],
                'synced' => $users['synced'],
            ],
            'servers' => [
                'disk' => $servers['disk_count'],
                'runtime' => $servers['runtime_count'],
                'synced' => $servers['synced'],
            ],
            'query_rules' => [
                'disk' => $rules['disk_count'],
                'runtime' => $rules['runtime_count'],
                'synced' => $rules['synced'],
            ],
        ];
    }

    /**
     * @return array{disk_count: int, runtime_count: int, synced: bool}
     */
    private function compareTables(string $diskSql, string $runtimeSql): array
    {
        $diskRows = $this->normalizeRows(Database::fetchAll($diskSql));
        $runtimeRows = $this->normalizeRows(Database::fetchAll($runtimeSql));

        return [
            'disk_count' => count($diskRows),
            'runtime_count' => count($runtimeRows),
            'synced' => hash('sha256', json_encode($diskRows, JSON_UNESCAPED_SLASHES) ?: '') ===
                hash('sha256', json_encode($runtimeRows, JSON_UNESCAPED_SLASHES) ?: ''),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRows(array $rows): array
    {
        foreach ($rows as &$row) {
            ksort($row);
        }
        unset($row);

        return $rows;
    }
}
