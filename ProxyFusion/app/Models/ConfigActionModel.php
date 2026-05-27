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
 * ProxySQL LOAD/SAVE admin commands.
 *
 * Only whitelisted commands are permitted.
 */
final class ConfigActionModel
{
    /** @var array<string, string> */
    private const ALLOWED_ACTIONS = [
        'load_mysql_users' => 'LOAD MYSQL USERS TO RUNTIME',
        'save_mysql_users' => 'SAVE MYSQL USERS TO DISK',
        'load_mysql_servers' => 'LOAD MYSQL SERVERS TO RUNTIME',
        'save_mysql_servers' => 'SAVE MYSQL SERVERS TO DISK',
        'load_mysql_query_rules' => 'LOAD MYSQL QUERY RULES TO RUNTIME',
        'save_mysql_query_rules' => 'SAVE MYSQL QUERY RULES TO DISK',
    ];

    /**
     * @return array<string, array{label: string, description: string, type: string}>
     */
    public function availableActions(): array
    {
        return [
            'load_mysql_users' => [
                'label' => 'LOAD MYSQL USERS TO RUNTIME',
                'description' => 'Apply mysql_users configuration from disk to runtime.',
                'type' => 'load',
            ],
            'save_mysql_users' => [
                'label' => 'SAVE MYSQL USERS TO DISK',
                'description' => 'Persist current runtime mysql_users to disk.',
                'type' => 'save',
            ],
            'load_mysql_servers' => [
                'label' => 'LOAD MYSQL SERVERS TO RUNTIME',
                'description' => 'Apply mysql_servers configuration from disk to runtime.',
                'type' => 'load',
            ],
            'save_mysql_servers' => [
                'label' => 'SAVE MYSQL SERVERS TO DISK',
                'description' => 'Persist current runtime mysql_servers to disk.',
                'type' => 'save',
            ],
            'load_mysql_query_rules' => [
                'label' => 'LOAD MYSQL QUERY RULES TO RUNTIME',
                'description' => 'Apply mysql_query_rules from disk to runtime.',
                'type' => 'load',
            ],
            'save_mysql_query_rules' => [
                'label' => 'SAVE MYSQL QUERY RULES TO DISK',
                'description' => 'Persist current runtime query rules to disk.',
                'type' => 'save',
            ],
        ];
    }

    public function execute(string $actionKey): void
    {
        if (!isset(self::ALLOWED_ACTIONS[$actionKey])) {
            throw new InvalidArgumentException('Invalid configuration action.');
        }

        $command = self::ALLOWED_ACTIONS[$actionKey];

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
}
