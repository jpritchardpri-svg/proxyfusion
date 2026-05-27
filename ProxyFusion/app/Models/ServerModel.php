<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

/**
 * ProxySQL mysql_servers management.
 */
final class ServerModel
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        try {
            return Database::fetchAll(
                'SELECT hostgroup_id, hostname, port, gtid_port, status, weight, compression,
                        max_connections, max_replication_lag, use_ssl, max_latency_ms, comment
                 FROM mysql_servers
                 ORDER BY hostgroup_id ASC, hostname ASC, port ASC'
            );
        } catch (PDOException) {
            return Database::fetchAll(
                'SELECT hostgroup_id, hostname, port, status, weight, max_connections, comment
                 FROM mysql_servers
                 ORDER BY hostgroup_id ASC, hostname ASC, port ASC'
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $hostgroupId, string $hostname, int $port): ?array
    {
        $row = Database::fetchOne(
            'SELECT hostgroup_id, hostname, port, gtid_port, status, weight, compression,
                    max_connections, max_replication_lag, use_ssl, max_latency_ms, comment
             FROM mysql_servers
             WHERE hostgroup_id = :hostgroup_id
               AND hostname = :hostname
               AND port = :port
             LIMIT 1',
            [
                'hostgroup_id' => $hostgroupId,
                'hostname' => $hostname,
                'port' => $port,
            ]
        );

        if ($row !== null) {
            return $row;
        }

        return Database::fetchOne(
            'SELECT hostgroup_id, hostname, port, status, weight, max_connections, comment
             FROM mysql_servers
             WHERE hostgroup_id = :hostgroup_id
               AND hostname = :hostname
               AND port = :port
             LIMIT 1',
            [
                'hostgroup_id' => $hostgroupId,
                'hostname' => $hostname,
                'port' => $port,
            ]
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): void
    {
        $normalized = $this->normalize($data);

        try {
            Database::execute(
                'INSERT INTO mysql_servers (
                    hostgroup_id, hostname, port, gtid_port, status, weight, compression,
                    max_connections, max_replication_lag, use_ssl, max_latency_ms, comment
                 ) VALUES (
                    :hostgroup_id, :hostname, :port, :gtid_port, :status, :weight, :compression,
                    :max_connections, :max_replication_lag, :use_ssl, :max_latency_ms, :comment
                 )',
                $normalized
            );
        } catch (PDOException) {
            Database::execute(
                'INSERT INTO mysql_servers (hostgroup_id, hostname, port, status, weight, max_connections, comment)
                 VALUES (:hostgroup_id, :hostname, :port, :status, :weight, :max_connections, :comment)',
                [
                    'hostgroup_id' => $normalized['hostgroup_id'],
                    'hostname' => $normalized['hostname'],
                    'port' => $normalized['port'],
                    'status' => $normalized['status'],
                    'weight' => $normalized['weight'],
                    'max_connections' => $normalized['max_connections'],
                    'comment' => $normalized['comment'],
                ]
            );
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $originalHostgroupId, string $originalHostname, int $originalPort, array $data): void
    {
        if ($this->find($originalHostgroupId, $originalHostname, $originalPort) === null) {
            throw new RuntimeException('Backend server not found.');
        }

        $normalized = $this->normalize($data);

        if (
            (int) $normalized['hostgroup_id'] !== $originalHostgroupId
            || $normalized['hostname'] !== $originalHostname
            || (int) $normalized['port'] !== $originalPort
        ) {
            Database::execute(
                'DELETE FROM mysql_servers
                 WHERE hostgroup_id = :hostgroup_id
                   AND hostname = :hostname
                   AND port = :port',
                [
                    'hostgroup_id' => $originalHostgroupId,
                    'hostname' => $originalHostname,
                    'port' => $originalPort,
                ]
            );
            Database::execute(
                'INSERT INTO mysql_servers (
                    hostgroup_id, hostname, port, gtid_port, status, weight, compression,
                    max_connections, max_replication_lag, use_ssl, max_latency_ms, comment
                 ) VALUES (
                    :hostgroup_id, :hostname, :port, :gtid_port, :status, :weight, :compression,
                    :max_connections, :max_replication_lag, :use_ssl, :max_latency_ms, :comment
                 )',
                $normalized
            );

            return;
        }

        Database::execute(
            'UPDATE mysql_servers SET
                gtid_port = :gtid_port,
                status = :status,
                weight = :weight,
                compression = :compression,
                max_connections = :max_connections,
                max_replication_lag = :max_replication_lag,
                use_ssl = :use_ssl,
                max_latency_ms = :max_latency_ms,
                comment = :comment
             WHERE hostgroup_id = :hostgroup_id
               AND hostname = :hostname
               AND port = :port',
            $normalized
        );
    }

    public function delete(int $hostgroupId, string $hostname, int $port): void
    {
        if ($this->find($hostgroupId, $hostname, $port) === null) {
            throw new RuntimeException('Backend server not found.');
        }

        Database::execute(
            'DELETE FROM mysql_servers
             WHERE hostgroup_id = :hostgroup_id
               AND hostname = :hostname
               AND port = :port',
            [
                'hostgroup_id' => $hostgroupId,
                'hostname' => $hostname,
                'port' => $port,
            ]
        );
    }

    /**
     * @return array<int, int>
     */
    public function hostgroupOptions(): array
    {
        $rows = Database::fetchAll(
            'SELECT DISTINCT hostgroup_id FROM mysql_servers ORDER BY hostgroup_id ASC'
        );

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['hostgroup_id'];
        }

        return $ids === [] ? [0, 1, 2] : $ids;
    }

    /**
     * @return list<string>
     */
    public static function allowedStatuses(): array
    {
        return ['ONLINE', 'OFFLINE', 'SHUNNED', 'OFFLINE_SOFT', 'OFFLINE_HARD'];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $hostgroupId = (int) ($data['hostgroup_id'] ?? -1);
        $hostname = trim((string) ($data['hostname'] ?? ''));
        $port = (int) ($data['port'] ?? 0);
        $status = strtoupper(trim((string) ($data['status'] ?? 'ONLINE')));

        if ($hostgroupId < 0) {
            throw new InvalidArgumentException('Hostgroup must be zero or greater.');
        }
        if ($hostname === '' || mb_strlen($hostname) > 255) {
            throw new InvalidArgumentException('Hostname is required.');
        }
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Port must be between 1 and 65535.');
        }
        if (!in_array($status, self::allowedStatuses(), true)) {
            throw new InvalidArgumentException('Invalid server status.');
        }

        return [
            'hostgroup_id' => $hostgroupId,
            'hostname' => $hostname,
            'port' => $port,
            'gtid_port' => max(0, (int) ($data['gtid_port'] ?? 0)),
            'status' => $status,
            'weight' => max(0, (int) ($data['weight'] ?? 1)),
            'compression' => !empty($data['compression']) ? 1 : 0,
            'max_connections' => max(0, (int) ($data['max_connections'] ?? 1000)),
            'max_replication_lag' => max(0, (int) ($data['max_replication_lag'] ?? 0)),
            'use_ssl' => !empty($data['use_ssl']) ? 1 : 0,
            'max_latency_ms' => max(0, (int) ($data['max_latency_ms'] ?? 0)),
            'comment' => trim((string) ($data['comment'] ?? '')),
        ];
    }
}
