<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\AppDatabase;
use App\Helpers\Config;
use PDO;
use RuntimeException;

/**
 * Local ProxyFusion GUI operator accounts.
 */
final class AppUserModel
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return AppDatabase::connection()->query(
            'SELECT id, username, enabled, created_at, updated_at
             FROM app_users
             ORDER BY username ASC'
        )->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = AppDatabase::connection()->prepare(
            'SELECT id, username, enabled, created_at, updated_at
             FROM app_users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);

        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUsername(string $username): ?array
    {
        $stmt = AppDatabase::connection()->prepare(
            'SELECT id, username, password_hash, enabled, created_at, updated_at
             FROM app_users
             WHERE username = :username
             LIMIT 1'
        );
        $stmt->execute(['username' => $username]);

        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public static function hasEnabledUsers(): bool
    {
        $count = AppDatabase::connection()->query(
            'SELECT COUNT(*) FROM app_users WHERE enabled = 1'
        )->fetchColumn();

        return (int) $count > 0;
    }

    /**
     * @return array{id: int, username: string, password_hash: string, enabled: int}
     */
    public function create(string $username, string $passwordHash): array
    {
        if ($this->findByUsername($username) !== null) {
            throw new RuntimeException('Username already exists.');
        }

        $now = gmdate('c');
        $db = AppDatabase::connection();
        $stmt = $db->prepare(
            'INSERT INTO app_users (username, password_hash, enabled, created_at, updated_at)
             VALUES (:username, :password_hash, 1, :created_at, :updated_at)'
        );
        $stmt->execute([
            'username' => $username,
            'password_hash' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $id = (int) $db->lastInsertId();
        $this->syncLegacyConfigUser();

        $user = $this->find($id);
        if ($user === null) {
            throw new RuntimeException('Failed to create operator.');
        }

        return $user;
    }

    public function update(int $id, string $username, ?string $passwordHash, bool $enabled): void
    {
        $existing = $this->find($id);
        if ($existing === null) {
            throw new RuntimeException('Operator not found.');
        }

        if (!$enabled && $this->enabledCount() <= 1) {
            throw new RuntimeException('At least one enabled operator is required.');
        }

        $duplicate = $this->findByUsername($username);
        if ($duplicate !== null && (int) $duplicate['id'] !== $id) {
            throw new RuntimeException('Username already exists.');
        }

        if ($passwordHash !== null) {
            $stmt = AppDatabase::connection()->prepare(
                'UPDATE app_users
                 SET username = :username,
                     password_hash = :password_hash,
                     enabled = :enabled,
                     updated_at = :updated_at
                 WHERE id = :id'
            );
            $stmt->execute([
                'username' => $username,
                'password_hash' => $passwordHash,
                'enabled' => $enabled ? 1 : 0,
                'updated_at' => gmdate('c'),
                'id' => $id,
            ]);
        } else {
            $stmt = AppDatabase::connection()->prepare(
                'UPDATE app_users
                 SET username = :username,
                     enabled = :enabled,
                     updated_at = :updated_at
                 WHERE id = :id'
            );
            $stmt->execute([
                'username' => $username,
                'enabled' => $enabled ? 1 : 0,
                'updated_at' => gmdate('c'),
                'id' => $id,
            ]);
        }

        $this->syncLegacyConfigUser();
    }

    public function delete(int $id, string $currentUsername): void
    {
        $existing = $this->find($id);
        if ($existing === null) {
            throw new RuntimeException('Operator not found.');
        }

        if ($this->countUsers() <= 1) {
            throw new RuntimeException('At least one operator must remain.');
        }

        if ((string) $existing['username'] === $currentUsername && $this->enabledCount() <= 1) {
            throw new RuntimeException('You cannot delete the only enabled operator while logged in as that user.');
        }

        if ((int) $existing['enabled'] === 1 && $this->enabledCount() <= 1) {
            throw new RuntimeException('At least one enabled operator is required.');
        }

        $stmt = AppDatabase::connection()->prepare('DELETE FROM app_users WHERE id = :id');
        $stmt->execute(['id' => $id]);

        $this->syncLegacyConfigUser();
    }

    public function setEnabled(int $id, bool $enabled, string $currentUsername): void
    {
        $existing = $this->find($id);
        if ($existing === null) {
            throw new RuntimeException('Operator not found.');
        }

        if (!$enabled) {
            if ($this->enabledCount() <= 1) {
                throw new RuntimeException('At least one enabled operator is required.');
            }

            if ((string) $existing['username'] === $currentUsername) {
                throw new RuntimeException('You cannot disable your own account while it is the only enabled operator.');
            }
        }

        $stmt = AppDatabase::connection()->prepare(
            'UPDATE app_users SET enabled = :enabled, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            'enabled' => $enabled ? 1 : 0,
            'updated_at' => gmdate('c'),
            'id' => $id,
        ]);

        $this->syncLegacyConfigUser();
    }

    public function countUsers(): int
    {
        return (int) AppDatabase::connection()->query('SELECT COUNT(*) FROM app_users')->fetchColumn();
    }

    public function enabledCount(): int
    {
        return (int) AppDatabase::connection()->query(
            'SELECT COUNT(*) FROM app_users WHERE enabled = 1'
        )->fetchColumn();
    }

    /**
     * Keep legacy config auth keys aligned with the first enabled operator for break-glass tooling.
     */
    public function syncLegacyConfigUser(): void
    {
        $stmt = AppDatabase::connection()->query(
            'SELECT username, password_hash
             FROM app_users
             WHERE enabled = 1
             ORDER BY id ASC
             LIMIT 1'
        );
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return;
        }

        $config = Config::all();
        $config['auth']['username'] = (string) $row['username'];
        $config['auth']['password_hash'] = (string) $row['password_hash'];
        Config::save($config);
    }
}
