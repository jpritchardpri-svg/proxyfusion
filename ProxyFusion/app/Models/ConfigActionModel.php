<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;
use App\Helpers\AuditLogger;
use App\Helpers\BackupModule;
use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use App\Helpers\PreChangeBackup;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * ProxySQL LOAD/SAVE admin commands and controlled runtime reloads.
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

    /** @var array<string, list<string>> */
    private const RELOAD_COMMANDS = [
        'reload_mysql_users_runtime' => [
            'LOAD MYSQL USERS FROM DISK',
            'LOAD MYSQL USERS TO RUNTIME',
        ],
        'reload_mysql_servers_runtime' => [
            'LOAD MYSQL SERVERS FROM DISK',
            'LOAD MYSQL SERVERS TO RUNTIME',
        ],
        'reload_mysql_query_rules_runtime' => [
            'LOAD MYSQL QUERY RULES FROM DISK',
            'LOAD MYSQL QUERY RULES TO RUNTIME',
        ],
        'reload_all_runtime_from_disk' => [
            'LOAD MYSQL USERS FROM DISK',
            'LOAD MYSQL USERS TO RUNTIME',
            'LOAD MYSQL SERVERS FROM DISK',
            'LOAD MYSQL SERVERS TO RUNTIME',
            'LOAD MYSQL QUERY RULES FROM DISK',
            'LOAD MYSQL QUERY RULES TO RUNTIME',
        ],
    ];

    /**
     * @return array<string, array{label: string, description: string, type: string, confirm: string}>
     */
    public function availableActions(): array
    {
        return [
            'load_mysql_users' => [
                'label' => 'LOAD MYSQL USERS TO RUNTIME',
                'description' => 'Apply mysql_users from memory to runtime.',
                'type' => 'load',
                'confirm' => 'Execute: LOAD MYSQL USERS TO RUNTIME?',
            ],
            'save_mysql_users' => [
                'label' => 'SAVE MYSQL USERS TO DISK',
                'description' => 'Persist mysql_users to the ProxySQL on-disk database.',
                'type' => 'save',
                'confirm' => 'Execute: SAVE MYSQL USERS TO DISK?',
            ],
            'reload_mysql_users_runtime' => [
                'label' => 'RELOAD MYSQL USERS RUNTIME FROM DISK',
                'description' => 'Run LOAD MYSQL USERS FROM DISK, then LOAD MYSQL USERS TO RUNTIME. Replaces runtime users from the on-disk configuration.',
                'type' => 'reload',
                'confirm' => 'Reload runtime mysql_users from the on-disk ProxySQL database? Unsaved in-memory changes that were not saved to disk will be lost.',
            ],
            'load_mysql_servers' => [
                'label' => 'LOAD MYSQL SERVERS TO RUNTIME',
                'description' => 'Apply mysql_servers from memory to runtime.',
                'type' => 'load',
                'confirm' => 'Execute: LOAD MYSQL SERVERS TO RUNTIME?',
            ],
            'save_mysql_servers' => [
                'label' => 'SAVE MYSQL SERVERS TO DISK',
                'description' => 'Persist mysql_servers to the ProxySQL on-disk database.',
                'type' => 'save',
                'confirm' => 'Execute: SAVE MYSQL SERVERS TO DISK?',
            ],
            'reload_mysql_servers_runtime' => [
                'label' => 'RELOAD MYSQL SERVERS RUNTIME FROM DISK',
                'description' => 'Run LOAD MYSQL SERVERS FROM DISK, then LOAD MYSQL SERVERS TO RUNTIME.',
                'type' => 'reload',
                'confirm' => 'Reload runtime mysql_servers from the on-disk ProxySQL database?',
            ],
            'load_mysql_query_rules' => [
                'label' => 'LOAD MYSQL QUERY RULES TO RUNTIME',
                'description' => 'Apply mysql_query_rules from memory to runtime.',
                'type' => 'load',
                'confirm' => 'Execute: LOAD MYSQL QUERY RULES TO RUNTIME?',
            ],
            'save_mysql_query_rules' => [
                'label' => 'SAVE MYSQL QUERY RULES TO DISK',
                'description' => 'Persist mysql_query_rules to the ProxySQL on-disk database.',
                'type' => 'save',
                'confirm' => 'Execute: SAVE MYSQL QUERY RULES TO DISK?',
            ],
            'reload_mysql_query_rules_runtime' => [
                'label' => 'RELOAD QUERY RULES RUNTIME FROM DISK',
                'description' => 'Run LOAD MYSQL QUERY RULES FROM DISK, then LOAD MYSQL QUERY RULES TO RUNTIME.',
                'type' => 'reload',
                'confirm' => 'Reload runtime query rules from the on-disk ProxySQL database?',
            ],
            'reload_all_runtime_from_disk' => [
                'label' => 'RELOAD ALL RUNTIME FROM DISK',
                'description' => 'Reload users, servers, and query rules from disk, then push each to runtime.',
                'type' => 'reload',
                'confirm' => 'Reload all runtime configuration from the on-disk ProxySQL database?',
            ],
        ];
    }

    /**
     * @return array{ok: bool, message: string, action: string, commands?: list<string>}
     */
    public function execute(string $actionKey): array
    {
        if (isset(self::RELOAD_COMMANDS[$actionKey])) {
            return $this->executeReload($actionKey, self::RELOAD_COMMANDS[$actionKey]);
        }

        if (!isset(self::ALLOWED_ACTIONS[$actionKey])) {
            throw new InvalidArgumentException('Invalid configuration action.');
        }

        $command = self::ALLOWED_ACTIONS[$actionKey];
        PreChangeBackup::create(
            BackupModule::modulesForConfigAction($actionKey),
            'Before config action: ' . $actionKey
        );
        $this->runCommand($actionKey, $command);

        return [
            'ok' => true,
            'message' => $this->successMessage($actionKey),
            'action' => $actionKey,
            'commands' => [$command],
        ];
    }

    /**
     * @param list<string> $commands
     * @return array{ok: bool, message: string, action: string, commands: list<string>}
     */
    private function executeReload(string $actionKey, array $commands): array
    {
        $instance = InstanceContext::current();

        try {
            PreChangeBackup::create(
                BackupModule::modulesForConfigAction($actionKey),
                'Before config reload: ' . $actionKey
            );

            foreach ($commands as $command) {
                $this->runCommand($actionKey, $command);
            }

            Logger::info('ProxySQL runtime reload completed', [
                'action' => $actionKey,
                'commands' => $commands,
                'instance_id' => (int) $instance['id'],
            ]);
            AuditLogger::record('proxysql_runtime_reloaded', (int) $instance['id'], [
                'action' => $actionKey,
                'commands' => $commands,
            ]);

            return [
                'ok' => true,
                'message' => $this->successMessage($actionKey),
                'action' => $actionKey,
                'commands' => $commands,
            ];
        } catch (Throwable $e) {
            Logger::error('ProxySQL runtime reload failed', [
                'action' => $actionKey,
                'commands' => $commands,
                'message' => $e->getMessage(),
            ]);

            throw new RuntimeException(
                'Runtime reload failed: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    private function runCommand(string $actionKey, string $command): void
    {
        try {
            $instance = InstanceContext::current();
            Database::executeAdminCommand($command);
            Logger::info('ProxySQL admin command executed', [
                'action' => $actionKey,
                'command' => $command,
                'instance_id' => (int) $instance['id'],
                'instance' => $instance['name'] ?? null,
            ]);
            AuditLogger::record('proxysql_config_action.executed', (int) $instance['id'], [
                'action' => $actionKey,
                'command' => $command,
            ]);
        } catch (Throwable $e) {
            Logger::error('ProxySQL admin command failed', [
                'action' => $actionKey,
                'command' => $command,
                'message' => $e->getMessage(),
            ]);

            throw new RuntimeException(
                sprintf('Command failed (%s): %s', $command, Database::userFacingError($e)),
                0,
                $e
            );
        }
    }

    private function successMessage(string $actionKey): string
    {
        $actions = $this->availableActions();

        return ($actions[$actionKey]['label'] ?? $actionKey) . ' completed successfully.';
    }
}
