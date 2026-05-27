<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;
use RuntimeException;

/**
 * ProxySQL mysql_users management.
 *
 * All mutations use prepared statements with whitelisted columns.
 */
final class UserModel
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return Database::fetchAll(
            'SELECT username, active, use_ssl, default_hostgroup, default_schema,
                    schema_locked, transaction_persistent, fast_forward,
                    backend, frontend, max_connections
             FROM mysql_users
             ORDER BY username ASC, frontend ASC, backend ASC'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $username): ?array
    {
        return Database::fetchOne(
            'SELECT username, active, use_ssl, default_hostgroup, default_schema,
                    schema_locked, transaction_persistent, fast_forward,
                    backend, frontend, max_connections
             FROM mysql_users
             WHERE username = :username
             LIMIT 1',
            ['username' => $username]
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): void
    {
        Database::execute(
            'INSERT INTO mysql_users (
                username, password, active, use_ssl, default_hostgroup,
                default_schema, schema_locked, transaction_persistent,
                fast_forward, backend, frontend, max_connections
             ) VALUES (
                :username, :password, :active, :use_ssl, :default_hostgroup,
                :default_schema, :schema_locked, :transaction_persistent,
                :fast_forward, :backend, :frontend, :max_connections
             )',
            $this->bindUserParams($data, includePassword: true)
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(string $username, array $data): void
    {
        if ($this->find($username) === null) {
            throw new RuntimeException('User not found.');
        }

        $setPassword = isset($data['password']) && is_string($data['password']) && $data['password'] !== '';

        if ($setPassword) {
            Database::execute(
                'UPDATE mysql_users SET
                    password = :password,
                    active = :active,
                    use_ssl = :use_ssl,
                    default_hostgroup = :default_hostgroup,
                    default_schema = :default_schema,
                    schema_locked = :schema_locked,
                    transaction_persistent = :transaction_persistent,
                    fast_forward = :fast_forward,
                    backend = :backend,
                    frontend = :frontend,
                    max_connections = :max_connections
                 WHERE username = :username',
                $this->bindUserParams(array_merge($data, ['username' => $username]), includePassword: true)
            );
            return;
        }

        Database::execute(
            'UPDATE mysql_users SET
                active = :active,
                use_ssl = :use_ssl,
                default_hostgroup = :default_hostgroup,
                default_schema = :default_schema,
                schema_locked = :schema_locked,
                transaction_persistent = :transaction_persistent,
                fast_forward = :fast_forward,
                backend = :backend,
                frontend = :frontend,
                max_connections = :max_connections
             WHERE username = :username',
            [
                'active' => (int) ($data['active'] ?? 1),
                'use_ssl' => (int) ($data['use_ssl'] ?? 0),
                'default_hostgroup' => (int) ($data['default_hostgroup'] ?? 0),
                'default_schema' => $data['default_schema'] ?? null,
                'schema_locked' => (int) ($data['schema_locked'] ?? 0),
                'transaction_persistent' => (int) ($data['transaction_persistent'] ?? 1),
                'fast_forward' => (int) ($data['fast_forward'] ?? 0),
                'backend' => (int) ($data['backend'] ?? 1),
                'frontend' => (int) ($data['frontend'] ?? 1),
                'max_connections' => (int) ($data['max_connections'] ?? 10000),
                'username' => $username,
            ]
        );
    }

    public function delete(string $username): void
    {
        if ($this->find($username) === null) {
            throw new RuntimeException('User not found.');
        }

        Database::execute(
            'DELETE FROM mysql_users WHERE username = :username',
            ['username' => $username]
        );
    }

    public function setActive(string $username, bool $active): void
    {
        $affected = Database::execute(
            'UPDATE mysql_users SET active = :active WHERE username = :username',
            ['active' => $active ? 1 : 0, 'username' => $username]
        );

        if ($affected === 0) {
            throw new RuntimeException('User not found.');
        }
    }

    /**
     * @return array<int, int>
     */
    public function hostgroupOptions(): array
    {
        $rows = Database::fetchAll(
            'SELECT DISTINCT hostgroup_id FROM mysql_servers ORDER BY hostgroup_id ASC'
        );

        if ($rows === []) {
            $rows = Database::fetchAll(
                'SELECT DISTINCT hostgroup_id FROM runtime_mysql_servers ORDER BY hostgroup_id ASC'
            );
        }

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['hostgroup_id'];
        }

        if ($ids === []) {
            return [0, 1, 2];
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function bindUserParams(array $data, bool $includePassword): array
    {
        $params = [
            'username' => (string) ($data['username'] ?? ''),
            'active' => (int) ($data['active'] ?? 1),
            'use_ssl' => (int) ($data['use_ssl'] ?? 0),
            'default_hostgroup' => (int) ($data['default_hostgroup'] ?? 0),
            'default_schema' => $data['default_schema'] ?? null,
            'schema_locked' => (int) ($data['schema_locked'] ?? 0),
            'transaction_persistent' => (int) ($data['transaction_persistent'] ?? 1),
            'fast_forward' => (int) ($data['fast_forward'] ?? 0),
            'backend' => (int) ($data['backend'] ?? 0),
            'frontend' => (int) ($data['frontend'] ?? 1),
            'max_connections' => (int) ($data['max_connections'] ?? 10000),
        ];

        if ($includePassword) {
            $params['password'] = (string) ($data['password'] ?? '');
        }

        return $params;
    }
}
