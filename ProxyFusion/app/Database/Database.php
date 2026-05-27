<?php

declare(strict_types=1);

namespace App\Database;

use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use PDO;
use PDOException;
use RuntimeException;

/**
 * PDO connection manager for ProxySQL Admin Interface.
 */
final class Database
{
    /** @var array<int, PDO> */
    private static array $connections = [];

    public static function connection(): PDO
    {
        $instance = InstanceContext::current();
        $instanceId = (int) $instance['id'];

        if (isset(self::$connections[$instanceId])) {
            return self::$connections[$instanceId];
        }

        $host = $instance['host'] ?? '127.0.0.1';
        $port = (int) ($instance['port'] ?? 6032);
        $username = $instance['username'] ?? 'admin';
        $password = $instance['password'] ?? null;
        $charset = $instance['charset'] ?? 'utf8mb4';

        if ($password === null) {
            $instanceWithSecret = (new \App\Models\ProxyInstanceModel())->find($instanceId, includeSecret: true);
            $password = $instanceWithSecret['password'] ?? null;
        }

        if (!is_string($host) || $port < 1 || $port > 65535 || !is_string($username) || !is_string($password) || !is_string($charset)) {
            throw new RuntimeException('Invalid ProxySQL database configuration.');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;charset=%s', $host, $port, $charset);

        try {
            self::$connections[$instanceId] = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (PDOException $e) {
            Logger::error('ProxySQL connection failed', [
                'instance_id' => $instanceId,
                'instance' => $instance['name'] ?? null,
                'message' => $e->getMessage(),
            ]);
            throw new RuntimeException('Unable to connect to ProxySQL Admin Interface.');
        }

        return self::$connections[$instanceId];
    }

    /**
     * Execute a read query with optional bound parameters.
     *
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::executeWithReconnect(static fn (PDO $pdo) => $pdo->prepare($sql), $params);

        /** @var array<int, array<string, mixed>> */
        return $stmt->fetchAll();
    }

    /**
     * Execute a read query returning a single row.
     *
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::executeWithReconnect(static fn (PDO $pdo) => $pdo->prepare($sql), $params);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Execute a write/admin command with bound parameters.
     *
     * @param array<int|string, mixed> $params
     */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::executeWithReconnect(static fn (PDO $pdo) => $pdo->prepare($sql), $params);

        return $stmt->rowCount();
    }

    /**
     * Test connectivity without retaining connection state.
     */
    public static function testConnection(
        string $host,
        int $port,
        string $username,
        string $password
    ): bool {
        return self::testConnectionResult($host, $port, $username, $password)['ok'] === true;
    }

    /**
     * Test connectivity and return a safe operator-facing diagnostic.
     *
     * @return array{ok: bool, message: string}
     */
    public static function testConnectionResult(
        string $host,
        int $port,
        string $username,
        string $password
    ): array {
        try {
            $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port);
            $pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $pdo->query('SELECT 1');

            return ['ok' => true, 'message' => 'Connected successfully.'];
        } catch (PDOException $e) {
            $message = self::connectionDiagnostic($e);
            Logger::warning('ProxySQL setup connection test failed', [
                'host' => $host,
                'port' => $port,
                'username' => $username,
                'sqlstate' => $e->getCode(),
                'message' => $message,
            ]);

            return ['ok' => false, 'message' => $message];
        }
    }

    public static function disconnect(?int $instanceId = null): void
    {
        if ($instanceId !== null) {
            unset(self::$connections[$instanceId]);
            return;
        }

        self::$connections = [];
    }

    /**
     * @param callable(PDO): \PDOStatement $prepare
     * @param array<int|string, mixed> $params
     */
    private static function executeWithReconnect(callable $prepare, array $params): \PDOStatement
    {
        try {
            $stmt = $prepare(self::connection());
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            $instanceId = (int) (InstanceContext::current()['id'] ?? 0);
            self::disconnect($instanceId);
            Logger::warning('ProxySQL query failed; retrying once', [
                'instance_id' => $instanceId,
                'message' => $e->getMessage(),
            ]);
            $stmt = $prepare(self::connection());
            $stmt->execute($params);
            return $stmt;
        }
    }

    private static function connectionDiagnostic(PDOException $e): string
    {
        $message = $e->getMessage();

        if (str_contains($message, 'Connection refused')) {
            return 'Connection refused. Confirm ProxySQL is running and listening on the configured host and port.';
        }

        if (str_contains($message, 'No route to host') || str_contains($message, 'Network is unreachable')) {
            return 'Network unreachable. Confirm host routing and firewall rules between ProxyFusion and ProxySQL.';
        }

        if (str_contains($message, 'timed out') || str_contains($message, 'Connection timed out')) {
            return 'Connection timed out. Confirm firewalls and that ProxySQL admin is bound to the expected interface.';
        }

        if (str_contains($message, 'Access denied')) {
            return 'Access denied. Confirm the ProxySQL admin username/password and whether the admin account is allowed from this host.';
        }

        if (str_contains($message, 'Permission denied')) {
            return 'Permission denied by the host policy. On SELinux systems, label TCP 6032 as mysqld_port_t and keep httpd_can_network_connect_db enabled.';
        }

        if (str_contains($message, 'could not find driver')) {
            return 'PDO MySQL driver is unavailable to PHP-FPM.';
        }

        return 'Unable to connect. Confirm ProxySQL admin host, port, credentials, and listener binding.';
    }
}
