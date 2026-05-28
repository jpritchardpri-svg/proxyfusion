<?php

declare(strict_types=1);

namespace App\Database;

use App\Helpers\Config;
use App\Helpers\Logger;
use PDO;
use PDOException;
use RuntimeException;

/**
 * SQLite storage for ProxyFusion application metadata.
 */
final class AppDatabase
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $path = Config::get('app_database.path', PROXYFUSION_ROOT . '/storage/proxyfusion.sqlite');
        if (!is_string($path) || $path === '') {
            throw new RuntimeException('Invalid application database path.');
        }

        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            throw new RuntimeException('Unable to create application database directory.');
        }

        try {
            self::$connection = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            self::$connection->exec('PRAGMA foreign_keys = ON');
            self::$connection->exec('PRAGMA busy_timeout = 5000');
            self::$connection->exec('PRAGMA journal_mode = WAL');
            self::$connection->exec('PRAGMA synchronous = NORMAL');
        } catch (PDOException $e) {
            Logger::error('Application database connection failed', ['message' => $e->getMessage()]);
            throw new RuntimeException('Unable to open ProxyFusion application database.');
        }

        return self::$connection;
    }

    public static function migrate(): void
    {
        $db = self::connection();
        $db->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version INTEGER PRIMARY KEY,
                applied_at TEXT NOT NULL
            )'
        );

        self::applyMigration(1, static function (PDO $db): void {
            $db->exec(
                'CREATE TABLE IF NOT EXISTS proxy_instances (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL UNIQUE,
                    host TEXT NOT NULL,
                    port INTEGER NOT NULL,
                    username TEXT NOT NULL,
                    password_ciphertext TEXT NOT NULL,
                    charset TEXT NOT NULL DEFAULT "utf8mb4",
                    is_default INTEGER NOT NULL DEFAULT 0,
                    enabled INTEGER NOT NULL DEFAULT 1,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )'
            );
            $db->exec('CREATE INDEX IF NOT EXISTS idx_proxy_instances_default ON proxy_instances (is_default, enabled)');
        });

        self::applyMigration(2, static function (PDO $db): void {
            $db->exec(
                'CREATE TABLE IF NOT EXISTS audit_events (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    occurred_at TEXT NOT NULL,
                    actor TEXT,
                    instance_id INTEGER,
                    action TEXT NOT NULL,
                    details TEXT,
                    FOREIGN KEY(instance_id) REFERENCES proxy_instances(id) ON DELETE SET NULL
                )'
            );
            $db->exec('CREATE INDEX IF NOT EXISTS idx_audit_events_occurred_at ON audit_events (occurred_at)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_audit_events_instance_id ON audit_events (instance_id)');
        });

        self::applyMigration(3, static function (PDO $db): void {
            $db->exec(
                'CREATE TABLE IF NOT EXISTS app_users (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    username TEXT NOT NULL UNIQUE,
                    password_hash TEXT NOT NULL,
                    enabled INTEGER NOT NULL DEFAULT 1 CHECK (enabled IN (0, 1)),
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )'
            );
            $db->exec('CREATE INDEX IF NOT EXISTS idx_app_users_enabled ON app_users (enabled, username)');

            $count = (int) $db->query('SELECT COUNT(*) FROM app_users')->fetchColumn();
            if ($count > 0) {
                return;
            }

            $username = Config::get('auth.username');
            $hash = Config::get('auth.password_hash');
            if (!is_string($username) || !is_string($hash) || $hash === '') {
                return;
            }

            $now = gmdate('c');
            $insert = $db->prepare(
                'INSERT INTO app_users (username, password_hash, enabled, created_at, updated_at)
                 VALUES (:username, :password_hash, 1, :created_at, :updated_at)'
            );
            $insert->execute([
                'username' => $username,
                'password_hash' => $hash,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        self::applyMigration(4, static function (PDO $db): void {
            $db->exec(
                'CREATE TABLE IF NOT EXISTS config_backups (
                    backup_id TEXT PRIMARY KEY,
                    instance_id INTEGER NOT NULL,
                    created_at TEXT NOT NULL,
                    created_by TEXT,
                    proxysql_version TEXT,
                    backup_type TEXT NOT NULL,
                    notes TEXT,
                    checksum TEXT NOT NULL,
                    modules TEXT NOT NULL,
                    json_payload TEXT NOT NULL,
                    FOREIGN KEY(instance_id) REFERENCES proxy_instances(id) ON DELETE CASCADE
                )'
            );
            $db->exec('CREATE INDEX IF NOT EXISTS idx_config_backups_instance ON config_backups (instance_id, created_at DESC)');
        });
    }

    private static function applyMigration(int $version, callable $migration): void
    {
        $db = self::connection();
        $stmt = $db->prepare('SELECT 1 FROM schema_migrations WHERE version = :version');
        $stmt->execute(['version' => $version]);

        if ($stmt->fetchColumn() !== false) {
            return;
        }

        $db->beginTransaction();
        try {
            $migration($db);
            $insert = $db->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (:version, :applied_at)');
            $insert->execute([
                'version' => $version,
                'applied_at' => gmdate('c'),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
