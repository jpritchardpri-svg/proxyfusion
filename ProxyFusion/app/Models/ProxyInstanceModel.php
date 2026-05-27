<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\AppDatabase;
use App\Database\Database;
use App\Helpers\Crypto;
use InvalidArgumentException;
use RuntimeException;

/**
 * Stored ProxySQL Admin Interface connections.
 */
final class ProxyInstanceModel
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(bool $enabledOnly = false): array
    {
        $sql = 'SELECT id, name, host, port, username, charset, is_default, enabled, created_at, updated_at
                FROM proxy_instances';

        if ($enabledOnly) {
            $sql .= ' WHERE enabled = 1';
        }

        $sql .= ' ORDER BY is_default DESC, name ASC';

        return AppDatabase::connection()->query($sql)->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id, bool $includeSecret = false): ?array
    {
        $stmt = AppDatabase::connection()->prepare(
            'SELECT id, name, host, port, username, password_ciphertext, charset, is_default, enabled, created_at, updated_at
             FROM proxy_instances
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        if ($includeSecret) {
            $row['password'] = Crypto::decrypt((string) $row['password_ciphertext']);
        }

        unset($row['password_ciphertext']);

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function default(): ?array
    {
        $stmt = AppDatabase::connection()->query(
            'SELECT id, name, host, port, username, charset, is_default, enabled, created_at, updated_at
             FROM proxy_instances
             WHERE enabled = 1
             ORDER BY is_default DESC, id ASC
             LIMIT 1'
        );
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $normalized = $this->normalize($data, requirePassword: true);
        $now = gmdate('c');
        $db = AppDatabase::connection();

        $db->beginTransaction();
        try {
            if ((int) $normalized['is_default'] === 1 || $this->countInstances() === 0) {
                $db->exec('UPDATE proxy_instances SET is_default = 0');
                $normalized['is_default'] = 1;
            }

            $stmt = $db->prepare(
                'INSERT INTO proxy_instances
                    (name, host, port, username, password_ciphertext, charset, is_default, enabled, created_at, updated_at)
                 VALUES
                    (:name, :host, :port, :username, :password_ciphertext, :charset, :is_default, :enabled, :created_at, :updated_at)'
            );
            $stmt->execute([
                'name' => $normalized['name'],
                'host' => $normalized['host'],
                'port' => $normalized['port'],
                'username' => $normalized['username'],
                'password_ciphertext' => Crypto::encrypt((string) $normalized['password']),
                'charset' => $normalized['charset'],
                'is_default' => $normalized['is_default'],
                'enabled' => $normalized['enabled'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $id = (int) $db->lastInsertId();
            $db->commit();

            return $id;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        if ($this->find($id) === null) {
            throw new RuntimeException('ProxySQL instance not found.');
        }

        $normalized = $this->normalize($data, requirePassword: false);
        $db = AppDatabase::connection();

        $db->beginTransaction();
        try {
            if ((int) $normalized['is_default'] === 1) {
                $db->exec('UPDATE proxy_instances SET is_default = 0');
            }

            $params = [
                'id' => $id,
                'name' => $normalized['name'],
                'host' => $normalized['host'],
                'port' => $normalized['port'],
                'username' => $normalized['username'],
                'charset' => $normalized['charset'],
                'is_default' => $normalized['is_default'],
                'enabled' => $normalized['enabled'],
                'updated_at' => gmdate('c'),
            ];

            $passwordSql = '';
            if (isset($normalized['password']) && $normalized['password'] !== '') {
                $passwordSql = ', password_ciphertext = :password_ciphertext';
                $params['password_ciphertext'] = Crypto::encrypt((string) $normalized['password']);
            }

            $stmt = $db->prepare(
                'UPDATE proxy_instances
                 SET name = :name,
                     host = :host,
                     port = :port,
                     username = :username,
                     charset = :charset,
                     is_default = :is_default,
                     enabled = :enabled,
                     updated_at = :updated_at' . $passwordSql . '
                 WHERE id = :id'
            );
            $stmt->execute($params);

            if ($this->default() === null) {
                $fallback = $db->query('SELECT id FROM proxy_instances WHERE enabled = 1 ORDER BY id ASC LIMIT 1')->fetch();
                if ($fallback !== false) {
                    $setDefault = $db->prepare('UPDATE proxy_instances SET is_default = 1 WHERE id = :id');
                    $setDefault->execute(['id' => (int) $fallback['id']]);
                }
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function delete(int $id): void
    {
        if ($this->countInstances() <= 1) {
            throw new RuntimeException('At least one ProxySQL instance is required.');
        }

        $instance = $this->find($id);
        if ($instance === null) {
            throw new RuntimeException('ProxySQL instance not found.');
        }

        $db = AppDatabase::connection();
        $stmt = $db->prepare('DELETE FROM proxy_instances WHERE id = :id');
        $stmt->execute(['id' => $id]);

        if ((int) $instance['is_default'] === 1) {
            $fallback = $db->query('SELECT id FROM proxy_instances WHERE enabled = 1 ORDER BY id ASC LIMIT 1')->fetch();
            if ($fallback !== false) {
                $setDefault = $db->prepare('UPDATE proxy_instances SET is_default = 1 WHERE id = :id');
                $setDefault->execute(['id' => (int) $fallback['id']]);
            }
        }
    }

    public function countInstances(): int
    {
        return (int) AppDatabase::connection()->query('SELECT COUNT(*) FROM proxy_instances')->fetchColumn();
    }

    /**
     * @return array<string, mixed>
     */
    private function normalize(array $data, bool $requirePassword): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $host = Database::normalizeHost(trim((string) ($data['host'] ?? '')));
        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $charset = trim((string) ($data['charset'] ?? 'utf8mb4')) ?: 'utf8mb4';
        $port = (int) ($data['port'] ?? 0);

        if ($name === '' || mb_strlen($name) > 80) {
            throw new InvalidArgumentException('Instance name must be 1-80 characters.');
        }
        if ($host === '' || mb_strlen($host) > 255) {
            throw new InvalidArgumentException('Instance host is required.');
        }
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Instance port must be between 1 and 65535.');
        }
        if ($username === '' || mb_strlen($username) > 128) {
            throw new InvalidArgumentException('Instance username is required.');
        }
        if ($requirePassword && $password === '') {
            throw new InvalidArgumentException('Instance password is required.');
        }

        $enabled = !empty($data['enabled']) ? 1 : 0;

        return [
            'name' => $name,
            'host' => $host,
            'port' => $port,
            'username' => $username,
            'password' => $password,
            'charset' => $charset,
            'is_default' => $enabled === 1 && !empty($data['is_default']) ? 1 : 0,
            'enabled' => $enabled,
        ];
    }
}
