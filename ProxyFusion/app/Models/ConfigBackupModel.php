<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\AppDatabase;
use App\Database\Database;
use App\Helpers\AuditLogger;
use App\Helpers\BackupModule;
use App\Helpers\Config;
use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use App\Helpers\Redactor;
use App\Helpers\Session;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Module-aware ProxySQL configuration backup, compare, restore, and rollback.
 */
final class ConfigBackupModel
{
    public const TYPE_MANUAL = 'manual';
    public const TYPE_PRE_CHANGE = 'pre_change';
    public const TYPE_UPLOADED = 'uploaded';

    public const MODE_CONFIG_ONLY = 'config_only';
    public const MODE_CONFIG_LOAD_RUNTIME = 'config_load_runtime';
    public const MODE_CONFIG_LOAD_SAVE = 'config_load_save';

    /**
     * @param list<string> $modules
     * @return array<string, mixed>
     */
    public function createManual(array $modules, ?string $notes = null): array
    {
        $modules = BackupModule::normalizeList($modules);
        $instance = InstanceContext::current();

        return $this->persistBackup(
            instanceId: (int) $instance['id'],
            modules: $modules,
            backupType: self::TYPE_MANUAL,
            notes: $notes,
            backupId: $this->generateBackupId('backup')
        );
    }

    /**
     * @param list<string> $modules
     */
    public function createPreChange(array $modules, string $context): array
    {
        $modules = BackupModule::normalizeList($modules);
        $instance = InstanceContext::current();

        return $this->persistBackup(
            instanceId: (int) $instance['id'],
            modules: $modules,
            backupType: self::TYPE_PRE_CHANGE,
            notes: $context,
            backupId: $this->generateBackupId('pre-change')
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function importUploaded(string $rawJson, ?string $notes = null): array
    {
        try {
            $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new InvalidArgumentException('Invalid backup JSON file.');
        }

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Invalid backup JSON structure.');
        }

        $payload = $decoded;
        $metadata = $decoded;
        if (isset($decoded['json_payload']) && is_array($decoded['json_payload'])) {
            $payload = $decoded['json_payload'];
            if (isset($decoded['checksum']) && is_string($decoded['checksum'])) {
                $this->verifyChecksum($payload, $decoded['checksum']);
            }
        }

        $this->assertPayloadStructure($payload);

        $instance = InstanceContext::current();
        $modules = array_keys($payload['modules']);
        $modules = BackupModule::normalizeList($modules);

        return $this->persistBackup(
            instanceId: (int) $instance['id'],
            modules: $modules,
            backupType: self::TYPE_UPLOADED,
            notes: $notes ?? 'Uploaded backup file',
            backupId: $this->generateBackupId('upload'),
            payload: $payload
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForInstance(?int $instanceId = null): array
    {
        $instanceId ??= (int) InstanceContext::current()['id'];

        $stmt = AppDatabase::connection()->prepare(
            'SELECT backup_id, instance_id, created_at, created_by, proxysql_version, backup_type, notes, checksum, modules
             FROM config_backups
             WHERE instance_id = :instance_id
             ORDER BY created_at DESC'
        );
        $stmt->execute(['instance_id' => $instanceId]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['modules'] = $this->decodeModulesColumn($row['modules'] ?? '[]');
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function find(string $backupId, ?int $instanceId = null): array
    {
        $instanceId ??= (int) InstanceContext::current()['id'];
        $stmt = AppDatabase::connection()->prepare(
            'SELECT backup_id, instance_id, created_at, created_by, proxysql_version, backup_type, notes, checksum, modules, json_payload
             FROM config_backups
             WHERE backup_id = :backup_id AND instance_id = :instance_id
             LIMIT 1'
        );
        $stmt->execute([
            'backup_id' => $backupId,
            'instance_id' => $instanceId,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('Backup not found.');
        }

        $row['modules'] = $this->decodeModulesColumn($row['modules'] ?? '[]');
        $row['json_payload'] = $this->decodePayload((string) $row['json_payload']);
        $this->verifyChecksum($row['json_payload'], (string) $row['checksum']);

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function exportDownload(string $backupId): array
    {
        $backup = $this->find($backupId);

        return [
            'filename' => sprintf('%s.json', $backup['backup_id']),
            'payload' => $this->buildDownloadEnvelope($backup),
        ];
    }

    /**
     * @param list<string>|null $modules
     * @return array<string, mixed>
     */
    public function compare(string $backupId, ?array $modules = null): array
    {
        $backup = $this->find($backupId);
        $payload = $backup['json_payload'];
        $modules ??= $backup['modules'];
        $modules = BackupModule::normalizeList($modules);

        $current = $this->exportModules($modules);
        $result = [];

        foreach ($modules as $module) {
            $result[$module] = $this->diffModuleTables(
                $payload['modules'][$module]['tables'] ?? [],
                $current['modules'][$module]['tables'] ?? []
            );
        }

        return [
            'backup_id' => $backupId,
            'modules' => $modules,
            'diff' => $this->redactDiffForDisplay($result),
            'has_changes' => $this->diffHasChanges($result),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function restore(string $backupId, string $mode): array
    {
        if (!in_array($mode, [self::MODE_CONFIG_ONLY, self::MODE_CONFIG_LOAD_RUNTIME, self::MODE_CONFIG_LOAD_SAVE], true)) {
            throw new InvalidArgumentException('Invalid restore mode.');
        }

        $backup = $this->find($backupId);
        $payload = $backup['json_payload'];
        $modules = BackupModule::normalizeList($backup['modules']);
        $instanceId = (int) $backup['instance_id'];

        $this->restoreModulesToConfig($modules, $payload);

        $loadedModules = [];
        if ($mode === self::MODE_CONFIG_LOAD_RUNTIME || $mode === self::MODE_CONFIG_LOAD_SAVE) {
            foreach ($modules as $module) {
                foreach (BackupModule::loadRuntimeCommands($module) as $command) {
                    Database::executeAdminCommand($command);
                }
                $loadedModules[] = $module;
            }
        }

        $health = $this->healthCheck();

        $savedModules = [];
        if ($mode === self::MODE_CONFIG_LOAD_SAVE) {
            foreach ($modules as $module) {
                foreach (BackupModule::saveDiskCommands($module) as $command) {
                    Database::executeAdminCommand($command);
                }
                $savedModules[] = $module;
            }
        }

        AuditLogger::record('proxysql_config_backup.restored', $instanceId, [
            'backup_id' => $backupId,
            'mode' => $mode,
            'modules' => $modules,
            'health' => $health,
        ]);

        Logger::change('ProxySQL configuration backup restored', [
            'backup_id' => $backupId,
            'mode' => $mode,
            'modules' => $modules,
            'health' => $health,
        ]);

        return [
            'ok' => true,
            'backup_id' => $backupId,
            'mode' => $mode,
            'modules' => $modules,
            'loaded_modules' => $loadedModules,
            'saved_modules' => $savedModules,
            'health' => $health,
        ];
    }

    /**
     * @param list<string> $modules
     * @return array<string, mixed>
     */
    public function exportModules(array $modules): array
    {
        $modules = BackupModule::normalizeList($modules);
        $moduleData = [];

        foreach ($modules as $module) {
            $moduleData[$module] = ['tables' => $this->exportModuleTables($module)];
        }

        return [
            'format_version' => BackupModule::FORMAT_VERSION,
            'modules' => $moduleData,
        ];
    }

    /**
     * @param list<string> $modules
     */
    private function restoreModulesToConfig(array $modules, array $payload): void
    {
        foreach ($modules as $module) {
            $tables = $payload['modules'][$module]['tables'] ?? null;
            if (!is_array($tables)) {
                throw new RuntimeException(sprintf('Backup is missing module data for %s.', $module));
            }

            $this->restoreModuleTables($module, $tables);
        }
    }

    /**
     * @param array<string, list<array<string, mixed>>> $tables
     */
    private function restoreModuleTables(string $module, array $tables): void
    {
        $plans = BackupModule::restorePlans($module);

        foreach ($plans as $tableName => $plan) {
            Database::execute($plan['delete']);
            $rows = $tables[$tableName] ?? [];
            if (!is_array($rows)) {
                continue;
            }

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                Database::execute($plan['insert'], $this->bindRestoreRow($plan['columns'], $row));
            }
        }
    }

    /**
     * @param list<string> $columns
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function bindRestoreRow(array $columns, array $row): array
    {
        $defaults = [
            'active' => 1,
            'use_ssl' => 0,
            'default_hostgroup' => 0,
            'schema_locked' => 0,
            'transaction_persistent' => 1,
            'fast_forward' => 0,
            'backend' => 1,
            'frontend' => 1,
            'max_connections' => 10000,
            'gtid_port' => 0,
            'weight' => 1,
            'compression' => 0,
            'max_replication_lag' => 0,
            'max_latency_ms' => 0,
            'status' => 'ONLINE',
            'comment' => '',
            'interval_ms' => 1000,
            'filename' => '',
            'arg1' => null,
            'arg2' => null,
            'arg3' => null,
            'arg4' => null,
            'arg5' => null,
            'digest' => '',
            'attributes' => '',
            'negate_match_pattern' => 0,
        ];

        $params = [];
        foreach ($columns as $column) {
            $params[$column] = array_key_exists($column, $row)
                ? $row[$column]
                : ($defaults[$column] ?? null);
        }

        return $params;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function exportModuleTables(string $module): array
    {
        $queries = BackupModule::exportQueries($module);
        $tables = [];

        foreach ($queries as $tableName => $query) {
            $tables[$tableName] = $this->fetchTableRows($tableName, $query, $module);
        }

        return $tables;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchTableRows(string $tableName, string $query, string $module): array
    {
        try {
            return Database::fetchAll($query);
        } catch (PDOException $e) {
            $fallback = $this->fallbackExportQuery($tableName, $module);
            if ($fallback === null) {
                throw new RuntimeException(sprintf('Unable to export %s: %s', $tableName, Database::userFacingError($e)), 0, $e);
            }

            return Database::fetchAll($fallback);
        }
    }

    private function fallbackExportQuery(string $tableName, string $module): ?string
    {
        if ($module === 'mysql_servers' && $tableName === 'mysql_servers') {
            return 'SELECT hostgroup_id, hostname, port, status, weight, max_connections, comment
                FROM mysql_servers
                ORDER BY hostgroup_id ASC, hostname ASC, port ASC';
        }

        if ($module === 'mysql_query_rules' && $tableName === 'mysql_query_rules') {
            return 'SELECT rule_id, active, username, schemaname, flagIN, flagOUT, replace_pattern,
                destination_hostgroup, cache_ttl, reconnect, timeout, retries, delay, next_query_flagIN,
                mirror_flagOUT, mirror_hostgroup, error_msg, OK_msg, sticky_conn, multiplex, comment
                FROM mysql_query_rules
                ORDER BY rule_id ASC';
        }

        if ($module === 'proxysql_servers' && $tableName === 'proxysql_servers') {
            return null;
        }

        return null;
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function persistBackup(
        int $instanceId,
        array $modules,
        string $backupType,
        ?string $notes,
        string $backupId,
        ?array $payload = null
    ): array {
        $payload ??= $this->exportModules($modules);
        $checksum = $this->checksum($payload);
        $actor = Session::get('auth_user');
        $version = $this->proxysqlVersion();

        $record = [
            'backup_id' => $backupId,
            'instance_id' => $instanceId,
            'created_at' => gmdate('c'),
            'created_by' => is_string($actor) ? $actor : null,
            'proxysql_version' => $version,
            'backup_type' => $backupType,
            'notes' => $notes,
            'checksum' => $checksum,
            'modules' => $modules,
            'json_payload' => $payload,
        ];

        $db = AppDatabase::connection();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare(
                'INSERT INTO config_backups (
                    backup_id, instance_id, created_at, created_by, proxysql_version, backup_type, notes, checksum, modules, json_payload
                 ) VALUES (
                    :backup_id, :instance_id, :created_at, :created_by, :proxysql_version, :backup_type, :notes, :checksum, :modules, :json_payload
                 )'
            );
            $stmt->execute([
                'backup_id' => $record['backup_id'],
                'instance_id' => $record['instance_id'],
                'created_at' => $record['created_at'],
                'created_by' => $record['created_by'],
                'proxysql_version' => $record['proxysql_version'],
                'backup_type' => $record['backup_type'],
                'notes' => $record['notes'],
                'checksum' => $record['checksum'],
                'modules' => json_encode($modules, JSON_UNESCAPED_SLASHES),
                'json_payload' => json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '{}',
            ]);

            $this->writeDownloadFile($instanceId, $backupId, $this->buildDownloadEnvelope($record));
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        AuditLogger::record('proxysql_config_backup.created', $instanceId, [
            'backup_id' => $backupId,
            'backup_type' => $backupType,
            'modules' => $modules,
            'notes' => Redactor::text((string) ($notes ?? '')),
        ]);

        Logger::change('ProxySQL configuration backup created', [
            'backup_id' => $backupId,
            'backup_type' => $backupType,
            'modules' => $modules,
        ]);

        return $record;
    }

    /**
     * @param array<string, mixed> $backup
     * @return array<string, mixed>
     */
    private function buildDownloadEnvelope(array $backup): array
    {
        return [
            'backup_id' => $backup['backup_id'],
            'instance_id' => $backup['instance_id'],
            'created_at' => $backup['created_at'],
            'created_by' => $backup['created_by'],
            'proxysql_version' => $backup['proxysql_version'],
            'backup_type' => $backup['backup_type'],
            'notes' => $backup['notes'],
            'checksum' => $backup['checksum'],
            'modules' => $backup['modules'],
            'json_payload' => $backup['json_payload'],
        ];
    }

    private function writeDownloadFile(int $instanceId, string $backupId, array $envelope): void
    {
        $root = $this->backupRoot();
        if (!is_dir($root)) {
            throw new RuntimeException(
                'Backup directory is not available at ' . $root . '. Create it and reload PHP-FPM (see install/proxyfusion-perms.service).'
            );
        }

        $path = $this->downloadPath($instanceId, $backupId);
        $encoded = json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || file_put_contents($path, $encoded . "\n", LOCK_EX) === false) {
            throw new RuntimeException('Unable to write backup download file.');
        }

        chmod($path, 0640);
    }

    private function downloadPath(int $instanceId, string $backupId): string
    {
        $safeBackupId = preg_replace('/[^A-Za-z0-9._-]/', '_', $backupId) ?? 'backup';

        return sprintf('%s/instance-%d-%s.json', $this->backupRoot(), $instanceId, $safeBackupId);
    }

    private function backupRoot(): string
    {
        $dir = Config::get('backup.dir', '/var/backups/proxyfusion/config');
        if (!is_string($dir) || $dir === '') {
            $dir = '/var/backups/proxyfusion/config';
        }

        return rtrim($dir, '/');
    }

    private function generateBackupId(string $prefix): string
    {
        return sprintf('%s-%s', $prefix, gmdate('Ymd-His'));
    }

    private function proxysqlVersion(): ?string
    {
        try {
            $row = Database::fetchOne('SELECT @@version AS version');

            return is_string($row['version'] ?? null) ? $row['version'] : null;
        } catch (Throwable) {
            try {
                $row = Database::fetchOne('SELECT version() AS version');

                return is_string($row['version'] ?? null) ? $row['version'] : null;
            } catch (Throwable) {
                return null;
            }
        }
    }

    /**
     * @return array{ok: bool, checks: list<array{label: string, ok: bool, detail: string}>}
     */
    private function healthCheck(): array
    {
        $checks = [];
        $ok = true;

        try {
            Database::fetchOne('SELECT 1 AS ok');
            $checks[] = ['label' => 'ProxySQL admin connectivity', 'ok' => true, 'detail' => 'SELECT 1 succeeded'];
        } catch (Throwable $e) {
            $ok = false;
            $checks[] = [
                'label' => 'ProxySQL admin connectivity',
                'ok' => false,
                'detail' => Database::userFacingError($e),
            ];
        }

        try {
            $users = Database::fetchOne('SELECT COUNT(*) AS total FROM runtime_mysql_users');
            $checks[] = [
                'label' => 'Runtime users readable',
                'ok' => true,
                'detail' => sprintf('%d runtime user rows', (int) ($users['total'] ?? 0)),
            ];
        } catch (Throwable $e) {
            $ok = false;
            $checks[] = [
                'label' => 'Runtime users readable',
                'ok' => false,
                'detail' => Database::userFacingError($e),
            ];
        }

        return ['ok' => $ok, 'checks' => $checks];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function checksum(array $payload): string
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES);

        return hash('sha256', $encoded === false ? '' : $encoded);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function verifyChecksum(array $payload, string $expected): void
    {
        if (!hash_equals($expected, $this->checksum($payload))) {
            throw new RuntimeException('Backup checksum verification failed.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePayload(string $rawJson): array
    {
        try {
            $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('Invalid backup JSON file.');
        }

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Invalid backup JSON structure.');
        }

        if (isset($decoded['json_payload']) && is_array($decoded['json_payload'])) {
            return $decoded['json_payload'];
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function assertPayloadStructure(array $payload): void
    {
        if (!isset($payload['modules']) || !is_array($payload['modules']) || $payload['modules'] === []) {
            throw new InvalidArgumentException('Backup file does not contain any modules.');
        }
    }

    /**
     * @return list<string>
     */
    private function decodeModulesColumn(string $raw): array
    {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }

        return is_array($decoded) ? BackupModule::normalizeList($decoded) : [];
    }

    /**
     * @param array<string, list<array<string, mixed>>> $backupTables
     * @param array<string, list<array<string, mixed>>> $currentTables
     * @return array<string, mixed>
     */
    private function diffModuleTables(array $backupTables, array $currentTables): array
    {
        $tableNames = array_values(array_unique(array_merge(array_keys($backupTables), array_keys($currentTables))));
        $tables = [];

        foreach ($tableNames as $tableName) {
            $backupRows = $backupTables[$tableName] ?? [];
            $currentRows = $currentTables[$tableName] ?? [];
            $backupIndex = $this->indexRows($backupRows);
            $currentIndex = $this->indexRows($currentRows);

            $added = [];
            $removed = [];
            $changed = [];

            foreach ($currentIndex as $key => $row) {
                if (!array_key_exists($key, $backupIndex)) {
                    $added[] = $row;
                    continue;
                }

                if ($backupIndex[$key] !== $row) {
                    $changed[] = [
                        'key' => $key,
                        'current' => $row,
                        'backup' => $backupIndex[$key],
                    ];
                }
            }

            foreach ($backupIndex as $key => $row) {
                if (!array_key_exists($key, $currentIndex)) {
                    $removed[] = $row;
                }
            }

            $tables[$tableName] = [
                'backup_count' => count($backupRows),
                'current_count' => count($currentRows),
                'added' => $added,
                'removed' => $removed,
                'changed' => $changed,
            ];
        }

        return ['tables' => $tables];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private function indexRows(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[$this->rowKey($row)] = $this->normalizeRow($row);
        }

        ksort($indexed);

        return $indexed;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function rowKey(array $row): string
    {
        if (isset($row['rule_id'])) {
            return 'rule:' . (string) $row['rule_id'];
        }

        if (isset($row['variable_name'])) {
            return 'var:' . (string) $row['variable_name'];
        }

        if (isset($row['username'], $row['frontend'], $row['backend'])) {
            return sprintf('user:%s:%s:%s', $row['username'], $row['frontend'], $row['backend']);
        }

        if (isset($row['hostgroup_id'], $row['hostname'], $row['port']) && !isset($row['writer_hostgroup'])) {
            return sprintf('server:%s:%s:%s', $row['hostgroup_id'], $row['hostname'], $row['port']);
        }

        if (isset($row['writer_hostgroup'])) {
            return 'replication:' . (string) $row['writer_hostgroup'];
        }

        if (isset($row['id'])) {
            return 'id:' . (string) $row['id'];
        }

        if (isset($row['hostname'], $row['port']) && count($row) <= 4) {
            return sprintf('proxysql:%s:%s', $row['hostname'], $row['port']);
        }

        $encoded = json_encode($row, JSON_UNESCAPED_SLASHES);

        return 'hash:' . hash('sha256', $encoded === false ? '' : $encoded);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        ksort($row);

        return $row;
    }

    /**
     * @param array<string, mixed> $diff
     * @return array<string, mixed>
     */
    private function redactDiffForDisplay(array $diff): array
    {
        foreach ($diff as $module => $moduleDiff) {
            if (!is_array($moduleDiff['tables'] ?? null)) {
                continue;
            }

            foreach ($moduleDiff['tables'] as $tableName => $tableDiff) {
                $added = [];
                foreach ($tableDiff['added'] ?? [] as $row) {
                    $added[] = is_array($row) ? Redactor::context($row) : $row;
                }
                $removed = [];
                foreach ($tableDiff['removed'] ?? [] as $row) {
                    $removed[] = is_array($row) ? Redactor::context($row) : $row;
                }
                $moduleDiff['tables'][$tableName]['added'] = $added;
                $moduleDiff['tables'][$tableName]['removed'] = $removed;
                $changed = [];
                foreach ($tableDiff['changed'] ?? [] as $change) {
                    if (!is_array($change)) {
                        continue;
                    }
                    $changed[] = [
                        'key' => $change['key'] ?? '',
                        'current' => Redactor::context(is_array($change['current'] ?? null) ? $change['current'] : []),
                        'backup' => Redactor::context(is_array($change['backup'] ?? null) ? $change['backup'] : []),
                    ];
                }
                $moduleDiff['tables'][$tableName]['changed'] = $changed;
            }

            $diff[$module] = $moduleDiff;
        }

        return $diff;
    }

    /**
     * @param array<string, mixed> $diff
     */
    private function diffHasChanges(array $diff): bool
    {
        foreach ($diff as $moduleDiff) {
            foreach (($moduleDiff['tables'] ?? []) as $tableDiff) {
                if (($tableDiff['added'] ?? []) !== []
                    || ($tableDiff['removed'] ?? []) !== []
                    || ($tableDiff['changed'] ?? []) !== []) {
                    return true;
                }
            }
        }

        return false;
    }
}
