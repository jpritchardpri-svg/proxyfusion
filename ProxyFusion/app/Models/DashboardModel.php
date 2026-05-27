<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;

/**
 * ProxySQL dashboard and statistics queries.
 *
 * All SQL is predefined — no dynamic query construction.
 */
final class DashboardModel
{
    /**
     * @return array<string, mixed>
     */
    public function getOverview(): array
    {
        return [
            'version' => $this->getVersion(),
            'uptime' => $this->getUptime(),
            'servers' => $this->getBackendServers(),
            'hostgroups' => $this->getHostgroups(),
            'connection_pool' => $this->getConnectionPoolStats(),
            'top_queries' => $this->getTopQueries(),
            'active_users' => $this->getActiveUsers(),
            'runtime_status' => $this->getRuntimeConfigStatus(),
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
            'SELECT \'version\' AS variable_name, version() AS variable_value'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getUptime(): ?array
    {
        return Database::fetchOne(
            'SELECT variable_name, variable_value
             FROM stats_memory_metrics
             WHERE variable_name = \'ProxySQL_Uptime\''
        ) ?? Database::fetchOne(
            'SELECT \'ProxySQL_Uptime\' AS variable_name, variable_value
             FROM global_variables
             WHERE variable_name = \'ProxySQL_Uptime\''
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getBackendServers(): array
    {
        return Database::fetchAll(
            'SELECT hostgroup_id, hostname, port, status, weight, compression,
                    max_connections, max_replication_lag, use_ssl, max_latency_ms,
                    comment
             FROM runtime_mysql_servers
             ORDER BY hostgroup_id ASC, hostname ASC, port ASC'
        );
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
    public function getActiveUsers(): array
    {
        return Database::fetchAll(
            'SELECT username, frontend_connections, frontend_max_connections,
                    default_hostgroup, default_schema, active
             FROM stats_mysql_users
             ORDER BY frontend_connections DESC, username ASC'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getRuntimeConfigStatus(): array
    {
        $users = $this->compareTables(
            'SELECT * FROM mysql_users ORDER BY username ASC',
            'SELECT * FROM runtime_mysql_users ORDER BY username ASC'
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
