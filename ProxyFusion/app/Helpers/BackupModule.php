<?php

declare(strict_types=1);

namespace App\Helpers;

use InvalidArgumentException;

/**
 * Module-aware ProxySQL configuration backup definitions.
 *
 * All exports target config (memory) tables only — never runtime_* tables.
 */
final class BackupModule
{
    public const FORMAT_VERSION = 1;

    /** @var list<string> */
    public const ALL = [
        'mysql_users',
        'mysql_servers',
        'mysql_query_rules',
        'global_variables',
        'mysql_variables',
        'scheduler',
        'proxysql_servers',
    ];

    /** @var array<string, string> */
    private const LABELS = [
        'mysql_users' => 'MySQL Users',
        'mysql_servers' => 'MySQL Servers',
        'mysql_query_rules' => 'MySQL Query Rules',
        'global_variables' => 'Global Variables',
        'mysql_variables' => 'MySQL Variables',
        'scheduler' => 'Scheduler',
        'proxysql_servers' => 'ProxySQL Cluster Nodes',
    ];

    /**
     * @return list<string>
     */
    public static function normalizeList(array $modules): array
    {
        $normalized = [];
        foreach ($modules as $module) {
            if (!is_string($module)) {
                continue;
            }

            $module = trim($module);
            if (!self::isValid($module) || in_array($module, $normalized, true)) {
                continue;
            }

            $normalized[] = $module;
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('Select at least one backup module.');
        }

        return $normalized;
    }

    public static function isValid(string $module): bool
    {
        return in_array($module, self::ALL, true);
    }

    public static function label(string $module): string
    {
        return self::LABELS[$module] ?? $module;
    }

    /**
     * @return list<string>
     */
    public static function loadRuntimeCommands(string $module): array
    {
        return match ($module) {
            'mysql_users' => ['LOAD MYSQL USERS TO RUNTIME'],
            'mysql_servers' => ['LOAD MYSQL SERVERS TO RUNTIME'],
            'mysql_query_rules' => ['LOAD MYSQL QUERY RULES TO RUNTIME'],
            'global_variables' => ['LOAD ADMIN VARIABLES TO RUNTIME'],
            'mysql_variables' => ['LOAD MYSQL VARIABLES TO RUNTIME'],
            'scheduler' => ['LOAD SCHEDULER TO RUNTIME'],
            'proxysql_servers' => ['LOAD PROXYSQL SERVERS TO RUNTIME'],
            default => throw new InvalidArgumentException('Unknown backup module.'),
        };
    }

    /**
     * @return list<string>
     */
    public static function saveDiskCommands(string $module): array
    {
        return match ($module) {
            'mysql_users' => ['SAVE MYSQL USERS TO DISK'],
            'mysql_servers' => ['SAVE MYSQL SERVERS TO DISK'],
            'mysql_query_rules' => ['SAVE MYSQL QUERY RULES TO DISK'],
            'global_variables' => ['SAVE ADMIN VARIABLES TO DISK'],
            'mysql_variables' => ['SAVE MYSQL VARIABLES TO DISK'],
            'scheduler' => ['SAVE SCHEDULER TO DISK'],
            'proxysql_servers' => ['SAVE PROXYSQL SERVERS TO DISK'],
            default => throw new InvalidArgumentException('Unknown backup module.'),
        };
    }

    /**
     * @return list<string>
     */
    public static function modulesForConfigAction(string $actionKey): array
    {
        if (str_contains($actionKey, 'query_rules')) {
            return ['mysql_query_rules'];
        }

        if (str_contains($actionKey, 'servers')) {
            return ['mysql_servers'];
        }

        if (str_contains($actionKey, 'users')) {
            return ['mysql_users'];
        }

        if ($actionKey === 'reload_all_runtime_from_disk') {
            return ['mysql_users', 'mysql_servers', 'mysql_query_rules'];
        }

        return self::ALL;
    }

    /**
     * @return list<string>
     */
    public static function modulesForMutation(string $domain): array
    {
        return match ($domain) {
            'users' => ['mysql_users'],
            'servers', 'hostgroups' => ['mysql_servers'],
            default => self::ALL,
        };
    }

    /**
     * @return array<string, list<string>>
     */
    public static function exportQueries(string $module): array
    {
        return match ($module) {
            'mysql_users' => [
                'mysql_users' => 'SELECT username, password, active, use_ssl, default_hostgroup, default_schema,
                    schema_locked, transaction_persistent, fast_forward, backend, frontend, max_connections
                    FROM mysql_users
                    ORDER BY username ASC, frontend ASC, backend ASC',
            ],
            'mysql_servers' => [
                'mysql_servers' => 'SELECT hostgroup_id, hostname, port, gtid_port, status, weight, compression,
                    max_connections, max_replication_lag, use_ssl, max_latency_ms, comment
                    FROM mysql_servers
                    ORDER BY hostgroup_id ASC, hostname ASC, port ASC',
                'mysql_replication_hostgroups' => 'SELECT writer_hostgroup, reader_hostgroup, comment
                    FROM mysql_replication_hostgroups
                    ORDER BY writer_hostgroup ASC',
            ],
            'mysql_query_rules' => [
                'mysql_query_rules' => 'SELECT rule_id, active, username, schemaname, flagIN, flagOUT, replace_pattern,
                    destination_hostgroup, cache_ttl, reconnect, timeout, retries, delay, next_query_flagIN,
                    mirror_flagOUT, mirror_hostgroup, error_msg, OK_msg, sticky_conn, multiplex,
                    gtid_from_hostgroup, log, apply, client_addr, proxy_addr, digest, negate_match_pattern,
                    comment, attributes
                    FROM mysql_query_rules
                    ORDER BY rule_id ASC',
            ],
            'global_variables' => [
                'global_variables' => "SELECT variable_name, variable_value
                    FROM global_variables
                    WHERE variable_name NOT LIKE 'mysql-%'
                    ORDER BY variable_name ASC",
            ],
            'mysql_variables' => [
                'mysql_variables' => "SELECT variable_name, variable_value
                    FROM global_variables
                    WHERE variable_name LIKE 'mysql-%'
                    ORDER BY variable_name ASC",
            ],
            'scheduler' => [
                'scheduler' => 'SELECT id, active, interval_ms, filename, arg1, arg2, arg3, arg4, arg5, comment
                    FROM scheduler
                    ORDER BY id ASC',
            ],
            'proxysql_servers' => [
                'proxysql_servers' => 'SELECT hostname, port, weight, comment
                    FROM proxysql_servers
                    ORDER BY hostname ASC, port ASC',
            ],
            default => throw new InvalidArgumentException('Unknown backup module.'),
        };
    }

    /**
     * @return array<string, list<string>>
     */
    public static function restorePlans(string $module): array
    {
        return match ($module) {
            'mysql_users' => [
                'mysql_users' => [
                    'delete' => 'DELETE FROM mysql_users',
                    'insert' => 'INSERT INTO mysql_users (
                        username, password, active, use_ssl, default_hostgroup, default_schema,
                        schema_locked, transaction_persistent, fast_forward, backend, frontend, max_connections
                    ) VALUES (
                        :username, :password, :active, :use_ssl, :default_hostgroup, :default_schema,
                        :schema_locked, :transaction_persistent, :fast_forward, :backend, :frontend, :max_connections
                    )',
                    'columns' => [
                        'username', 'password', 'active', 'use_ssl', 'default_hostgroup', 'default_schema',
                        'schema_locked', 'transaction_persistent', 'fast_forward', 'backend', 'frontend', 'max_connections',
                    ],
                ],
            ],
            'mysql_servers' => [
                'mysql_servers' => [
                    'delete' => 'DELETE FROM mysql_servers',
                    'insert' => 'INSERT INTO mysql_servers (
                        hostgroup_id, hostname, port, gtid_port, status, weight, compression,
                        max_connections, max_replication_lag, use_ssl, max_latency_ms, comment
                    ) VALUES (
                        :hostgroup_id, :hostname, :port, :gtid_port, :status, :weight, :compression,
                        :max_connections, :max_replication_lag, :use_ssl, :max_latency_ms, :comment
                    )',
                    'columns' => [
                        'hostgroup_id', 'hostname', 'port', 'gtid_port', 'status', 'weight', 'compression',
                        'max_connections', 'max_replication_lag', 'use_ssl', 'max_latency_ms', 'comment',
                    ],
                ],
                'mysql_replication_hostgroups' => [
                    'delete' => 'DELETE FROM mysql_replication_hostgroups',
                    'insert' => 'INSERT INTO mysql_replication_hostgroups (writer_hostgroup, reader_hostgroup, comment)
                        VALUES (:writer_hostgroup, :reader_hostgroup, :comment)',
                    'columns' => ['writer_hostgroup', 'reader_hostgroup', 'comment'],
                ],
            ],
            'mysql_query_rules' => [
                'mysql_query_rules' => [
                    'delete' => 'DELETE FROM mysql_query_rules',
                    'insert' => 'INSERT INTO mysql_query_rules (
                        rule_id, active, username, schemaname, flagIN, flagOUT, replace_pattern,
                        destination_hostgroup, cache_ttl, reconnect, timeout, retries, delay, next_query_flagIN,
                        mirror_flagOUT, mirror_hostgroup, error_msg, OK_msg, sticky_conn, multiplex,
                        gtid_from_hostgroup, log, apply, client_addr, proxy_addr, digest, negate_match_pattern,
                        comment, attributes
                    ) VALUES (
                        :rule_id, :active, :username, :schemaname, :flagIN, :flagOUT, :replace_pattern,
                        :destination_hostgroup, :cache_ttl, :reconnect, :timeout, :retries, :delay, :next_query_flagIN,
                        :mirror_flagOUT, :mirror_hostgroup, :error_msg, :OK_msg, :sticky_conn, :multiplex,
                        :gtid_from_hostgroup, :log, :apply, :client_addr, :proxy_addr, :digest, :negate_match_pattern,
                        :comment, :attributes
                    )',
                    'columns' => [
                        'rule_id', 'active', 'username', 'schemaname', 'flagIN', 'flagOUT', 'replace_pattern',
                        'destination_hostgroup', 'cache_ttl', 'reconnect', 'timeout', 'retries', 'delay', 'next_query_flagIN',
                        'mirror_flagOUT', 'mirror_hostgroup', 'error_msg', 'OK_msg', 'sticky_conn', 'multiplex',
                        'gtid_from_hostgroup', 'log', 'apply', 'client_addr', 'proxy_addr', 'digest', 'negate_match_pattern',
                        'comment', 'attributes',
                    ],
                ],
            ],
            'global_variables' => [
                'global_variables' => [
                    'delete' => "DELETE FROM global_variables WHERE variable_name NOT LIKE 'mysql-%'",
                    'insert' => 'INSERT INTO global_variables (variable_name, variable_value)
                        VALUES (:variable_name, :variable_value)',
                    'columns' => ['variable_name', 'variable_value'],
                ],
            ],
            'mysql_variables' => [
                'mysql_variables' => [
                    'delete' => "DELETE FROM global_variables WHERE variable_name LIKE 'mysql-%'",
                    'insert' => 'INSERT INTO global_variables (variable_name, variable_value)
                        VALUES (:variable_name, :variable_value)',
                    'columns' => ['variable_name', 'variable_value'],
                ],
            ],
            'scheduler' => [
                'scheduler' => [
                    'delete' => 'DELETE FROM scheduler',
                    'insert' => 'INSERT INTO scheduler (
                        id, active, interval_ms, filename, arg1, arg2, arg3, arg4, arg5, comment
                    ) VALUES (
                        :id, :active, :interval_ms, :filename, :arg1, :arg2, :arg3, :arg4, :arg5, :comment
                    )',
                    'columns' => [
                        'id', 'active', 'interval_ms', 'filename', 'arg1', 'arg2', 'arg3', 'arg4', 'arg5', 'comment',
                    ],
                ],
            ],
            'proxysql_servers' => [
                'proxysql_servers' => [
                    'delete' => 'DELETE FROM proxysql_servers',
                    'insert' => 'INSERT INTO proxysql_servers (hostname, port, weight, comment)
                        VALUES (:hostname, :port, :weight, :comment)',
                    'columns' => ['hostname', 'port', 'weight', 'comment'],
                ],
            ],
            default => throw new InvalidArgumentException('Unknown backup module.'),
        };
    }
}
