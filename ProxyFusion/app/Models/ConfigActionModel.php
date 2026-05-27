<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;
use App\Helpers\AuditLogger;
use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * ProxySQL LOAD/SAVE admin commands and controlled runtime reloads.
 *
 * Only whitelisted commands and table operations are permitted.
 */
final class ConfigActionModel
{
    private const MAX_CLEAR_ITERATIONS = 10000;

    /** @var array<string, string> */
    private const ALLOWED_ACTIONS = [
        'load_mysql_users' => 'LOAD MYSQL USERS TO RUNTIME',
        'save_mysql_users' => 'SAVE MYSQL USERS TO DISK',
        'load_mysql_servers' => 'LOAD MYSQL SERVERS TO RUNTIME',
        'save_mysql_servers' => 'SAVE MYSQL SERVERS TO DISK',
        'load_mysql_query_rules' => 'LOAD MYSQL QUERY RULES TO RUNTIME',
        'save_mysql_query_rules' => 'SAVE MYSQL QUERY RULES TO DISK',
    ];

    /** @var array<string, list<string>> */
    private const RELOAD_ACTIONS = [
        'reload_mysql_users_runtime' => ['users'],
        'reload_mysql_servers_runtime' => ['servers'],
        'reload_mysql_query_rules_runtime' => ['query_rules'],
        'reload_all_runtime_from_disk' => ['users', 'servers', 'query_rules'],
    ];

    /**
     * @return array<string, array{label: string, description: string, type: string, confirm: string}>
     */
    public function availableActions(): array
    {
        return [
            'load_mysql_users' => [
                'label' => 'LOAD MYSQL USERS TO RUNTIME',
                'description' => 'Merge mysql_users from disk into runtime. Does not remove duplicate or stale runtime rows.',
                'type' => 'load',
                'confirm' => 'Execute: LOAD MYSQL USERS TO RUNTIME?',
            ],
            'save_mysql_users' => [
                'label' => 'SAVE MYSQL USERS TO DISK',
                'description' => 'Persist current runtime mysql_users to disk.',
                'type' => 'save',
                'confirm' => 'Execute: SAVE MYSQL USERS TO DISK?',
            ],
            'reload_mysql_users_runtime' => [
                'label' => 'RELOAD MYSQL USERS RUNTIME FROM DISK',
                'description' => 'Clear runtime_mysql_users, then load mysql_users from disk. Use this to remove duplicate or stale runtime users.',
                'type' => 'reload',
                'confirm' => 'This clears ALL runtime mysql_users and reloads from disk. Active sessions may be affected. Continue?',
            ],
            'load_mysql_servers' => [
                'label' => 'LOAD MYSQL SERVERS TO RUNTIME',
                'description' => 'Merge mysql_servers from disk into runtime. Does not remove stale runtime servers.',
                'type' => 'load',
                'confirm' => 'Execute: LOAD MYSQL SERVERS TO RUNTIME?',
            ],
            'save_mysql_servers' => [
                'label' => 'SAVE MYSQL SERVERS TO DISK',
                'description' => 'Persist current runtime mysql_servers to disk.',
                'type' => 'save',
                'confirm' => 'Execute: SAVE MYSQL SERVERS TO DISK?',
            ],
            'reload_mysql_servers_runtime' => [
                'label' => 'RELOAD MYSQL SERVERS RUNTIME FROM DISK',
                'description' => 'Clear runtime_mysql_servers, then load mysql_servers from disk.',
                'type' => 'reload',
                'confirm' => 'This clears ALL runtime mysql_servers and reloads from disk. Routing may briefly change. Continue?',
            ],
            'load_mysql_query_rules' => [
                'label' => 'LOAD MYSQL QUERY RULES TO RUNTIME',
                'description' => 'Apply mysql_query_rules from disk to runtime.',
                'type' => 'load',
                'confirm' => 'Execute: LOAD MYSQL QUERY RULES TO RUNTIME?',
            ],
            'save_mysql_query_rules' => [
                'label' => 'SAVE MYSQL QUERY RULES TO DISK',
                'description' => 'Persist current runtime query rules to disk.',
                'type' => 'save',
                'confirm' => 'Execute: SAVE MYSQL QUERY RULES TO DISK?',
            ],
            'reload_mysql_query_rules_runtime' => [
                'label' => 'RELOAD QUERY RULES RUNTIME FROM DISK',
                'description' => 'Clear runtime_mysql_query_rules, then load mysql_query_rules from disk.',
                'type' => 'reload',
                'confirm' => 'This clears ALL runtime query rules and reloads from disk. Continue?',
            ],
            'reload_all_runtime_from_disk' => [
                'label' => 'RELOAD ALL RUNTIME FROM DISK',
                'description' => 'Clear runtime users, servers, and query rules, then load all three from disk.',
                'type' => 'reload',
                'confirm' => 'This clears ALL runtime users, servers, and query rules, then reloads from disk. Continue?',
            ],
        ];
    }

    public function execute(string $actionKey): void
    {
        if (isset(self::RELOAD_ACTIONS[$actionKey])) {
            $this->executeReload($actionKey, self::RELOAD_ACTIONS[$actionKey]);
            return;
        }

        if (!isset(self::ALLOWED_ACTIONS[$actionKey])) {
            throw new InvalidArgumentException('Invalid configuration action.');
        }

        $this->executeCommand($actionKey, self::ALLOWED_ACTIONS[$actionKey]);
    }

    /**
     * @param list<string> $targets
     */
    private function executeReload(string $actionKey, array $targets): void
    {
        $instance = InstanceContext::current();

        try {
            if (in_array('users', $targets, true)) {
                $this->clearRuntimeUsers();
                $this->executeCommand('load_mysql_users', 'LOAD MYSQL USERS TO RUNTIME');
            }

            if (in_array('servers', $targets, true)) {
                $this->clearRuntimeServers();
                $this->executeCommand('load_mysql_servers', 'LOAD MYSQL SERVERS TO RUNTIME');
            }

            if (in_array('query_rules', $targets, true)) {
                $this->clearRuntimeQueryRules();
                $this->executeCommand('load_mysql_query_rules', 'LOAD MYSQL QUERY RULES TO RUNTIME');
            }

            Logger::info('ProxySQL runtime reload completed', [
                'action' => $actionKey,
                'targets' => $targets,
                'instance_id' => (int) $instance['id'],
            ]);
            AuditLogger::record('proxysql_runtime_reloaded', (int) $instance['id'], [
                'action' => $actionKey,
                'targets' => $targets,
            ]);
        } catch (Throwable $e) {
            Logger::error('ProxySQL runtime reload failed', [
                'action' => $actionKey,
                'message' => $e->getMessage(),
            ]);
            throw new RuntimeException('Runtime reload failed.');
        }
    }

    private function executeCommand(string $actionKey, string $command): void
    {
        try {
            $instance = InstanceContext::current();
            Database::execute($command);
            Logger::info('ProxySQL config action executed', [
                'action' => $actionKey,
                'instance_id' => (int) $instance['id'],
                'instance' => $instance['name'] ?? null,
            ]);
            AuditLogger::record('proxysql_config_action.executed', (int) $instance['id'], ['action' => $actionKey]);
        } catch (Throwable $e) {
            Logger::error('ProxySQL config action failed', [
                'action' => $actionKey,
                'message' => $e->getMessage(),
            ]);
            throw new RuntimeException('Configuration action failed.');
        }
    }

    private function clearRuntimeUsers(): void
    {
        for ($iteration = 0; $iteration < self::MAX_CLEAR_ITERATIONS; $iteration++) {
            $row = Database::fetchOne('SELECT username FROM runtime_mysql_users LIMIT 1');
            if ($row === null) {
                return;
            }

            Database::execute(
                'DELETE FROM runtime_mysql_users WHERE username = :username',
                ['username' => (string) $row['username']]
            );
        }

        throw new RuntimeException('Unable to clear runtime_mysql_users.');
    }

    private function clearRuntimeServers(): void
    {
        for ($iteration = 0; $iteration < self::MAX_CLEAR_ITERATIONS; $iteration++) {
            $row = Database::fetchOne(
                'SELECT hostgroup_id, hostname, port FROM runtime_mysql_servers LIMIT 1'
            );
            if ($row === null) {
                return;
            }

            Database::execute(
                'DELETE FROM runtime_mysql_servers
                 WHERE hostgroup_id = :hostgroup_id
                   AND hostname = :hostname
                   AND port = :port',
                [
                    'hostgroup_id' => (int) $row['hostgroup_id'],
                    'hostname' => (string) $row['hostname'],
                    'port' => (int) $row['port'],
                ]
            );
        }

        throw new RuntimeException('Unable to clear runtime_mysql_servers.');
    }

    private function clearRuntimeQueryRules(): void
    {
        for ($iteration = 0; $iteration < self::MAX_CLEAR_ITERATIONS; $iteration++) {
            $row = Database::fetchOne('SELECT rule_id FROM runtime_mysql_query_rules LIMIT 1');
            if ($row === null) {
                return;
            }

            Database::execute(
                'DELETE FROM runtime_mysql_query_rules WHERE rule_id = :rule_id',
                ['rule_id' => (int) $row['rule_id']]
            );
        }

        throw new RuntimeException('Unable to clear runtime_mysql_query_rules.');
    }
}
