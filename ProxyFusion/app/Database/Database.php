<?php

declare(strict_types=1);

namespace App\Database;

use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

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

        $host = self::normalizeHost($instance['host'] ?? '127.0.0.1');
        $port = (int) ($instance['port'] ?? 6032);
        $username = $instance['username'] ?? 'admin';
        $password = $instance['password'] ?? null;

        if ($password === null) {
            $instanceWithSecret = (new \App\Models\ProxyInstanceModel())->find($instanceId, includeSecret: true);
            $password = $instanceWithSecret['password'] ?? null;
        }

        if (!is_string($host) || $port < 1 || $port > 65535 || !is_string($username) || !is_string($password)) {
            throw new RuntimeException('Invalid ProxySQL database configuration.');
        }

        // The ProxySQL admin module does not implement COM_STMT_PREPARE and
        // rejects a handshake-time charset init command, so we use emulated
        // prepares (COM_QUERY with client-side binding) and no DSN charset.
        $dsn = sprintf('mysql:host=%s;port=%d', $host, $port);

        try {
            self::$connections[$instanceId] = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => true,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (PDOException $e) {
            Logger::error('ProxySQL connection failed', [
                'instance_id' => $instanceId,
                'instance' => $instance['name'] ?? null,
                'host' => $host,
                'port' => $port,
                'message' => $e->getMessage(),
            ]);
            throw new RuntimeException(self::connectionDiagnostic($e));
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
     * Execute a whitelisted ProxySQL admin command (LOAD/SAVE) via COM_QUERY.
     *
     * Admin commands are sent as direct queries rather than prepared statements.
     */
    public static function executeAdminCommand(string $command): void
    {
        $normalized = strtoupper(trim($command));
        if (
            !str_starts_with($normalized, 'LOAD ')
            && !str_starts_with($normalized, 'SAVE ')
        ) {
            throw new RuntimeException('Invalid ProxySQL admin command.');
        }

        self::runAdminCommand($command);
    }

    private static function runAdminCommand(string $command): void
    {
        try {
            self::connection()->exec($command);
        } catch (PDOException $e) {
            $instanceId = (int) (InstanceContext::current()['id'] ?? 0);
            self::disconnect($instanceId);
            Logger::warning('ProxySQL admin command failed; retrying once', [
                'instance_id' => $instanceId,
                'command' => $command,
                'message' => $e->getMessage(),
            ]);

            try {
                self::connection()->exec($command);
            } catch (PDOException $retryException) {
                throw new RuntimeException(self::connectionDiagnostic($retryException), 0, $retryException);
            }
        }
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
     * @return array{ok: bool, message: string, detail?: string, debug?: array<string, mixed>}
     */
    public static function testConnectionResult(
        string $host,
        int $port,
        string $username,
        string $password,
        bool $includeDebug = false
    ): array {
        $host = self::normalizeHost($host);
        // Admin-safe DSN: no charset (avoids the post-handshake SET NAMES
        // that the ProxySQL admin module rejects as "Command not supported"),
        // no native prepares (admin module does not implement COM_STMT_PREPARE),
        // direct exec via query() which uses COM_QUERY.
        $dsn = sprintf('mysql:host=%s;port=%d', $host, $port);
        $debug = $includeDebug
            ? self::buildDebugPayload($dsn, $host, $port, $username, $password)
            : null;

        try {
            $startedAt = microtime(true);
            Logger::info('ProxySQL connection test started', [
                'host' => $host,
                'port' => $port,
                'username' => $username,
            ]);
            $pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => true,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $pdo->query('SELECT 1');
            Logger::info('ProxySQL connection test succeeded', [
                'host' => $host,
                'port' => $port,
                'username' => $username,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);

            $result = ['ok' => true, 'message' => 'Connected successfully.'];
            if ($debug !== null) {
                $result['debug'] = $debug;
            }

            return $result;
        } catch (PDOException $e) {
            $message = self::connectionDiagnostic($e);
            $detail = self::safeConnectionDetail($e);
            Logger::warning('ProxySQL setup connection test failed', [
                'host' => $host,
                'port' => $port,
                'username' => $username,
                'sqlstate' => (string) $e->getCode(),
                'native' => self::sanitizePdoMessage($e->getMessage()),
                'message' => $message,
                'detail' => $detail,
            ]);

            $result = ['ok' => false, 'message' => $message, 'detail' => $detail];
            if ($debug !== null) {
                $result['debug'] = $debug;
            }

            return $result;
        }
    }

    /**
     * Build a non-secret diagnostic payload describing the connection attempt.
     * The password is never returned in the clear; only its length and a
     * partial mask (first + last character) are exposed to assist the operator
     * in confirming that the wizard transmitted what they expect.
     *
     * @return array<string, mixed>
     */
    private static function buildDebugPayload(string $dsn, string $host, int $port, string $username, string $password): array
    {
        $passwordLength = strlen($password);
        if ($passwordLength === 0) {
            $passwordMask = '(empty)';
        } elseif ($passwordLength === 1) {
            $passwordMask = '*';
        } elseif ($passwordLength <= 4) {
            $passwordMask = $password[0] . str_repeat('*', $passwordLength - 1);
        } else {
            $passwordMask = $password[0] . str_repeat('*', $passwordLength - 2) . $password[$passwordLength - 1];
        }

        $clientUser = '(unknown)';
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $pw = @posix_getpwuid(posix_geteuid());
            if (is_array($pw) && isset($pw['name'])) {
                $clientUser = (string) $pw['name'];
            }
        }

        return [
            'dsn' => $dsn,
            'host' => $host,
            'port' => $port,
            'username' => $username,
            'password_length' => $passwordLength,
            'password_mask' => $passwordMask,
            'pdo_drivers' => PDO::getAvailableDrivers(),
            'mysqlnd_loaded' => extension_loaded('mysqlnd'),
            'php_version' => PHP_VERSION,
            'php_sapi' => PHP_SAPI,
            'effective_os_user' => $clientUser,
            'driver_options' => [
                'PDO::ATTR_ERRMODE' => 'EXCEPTION',
                'PDO::ATTR_EMULATE_PREPARES' => true,
                'PDO::ATTR_TIMEOUT' => 5,
            ],
        ];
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
            try {
                $stmt = $prepare(self::connection());
                $stmt->execute($params);
                return $stmt;
            } catch (PDOException $retryException) {
                throw new RuntimeException(self::connectionDiagnostic($retryException), 0, $retryException);
            }
        }
    }

    public static function userFacingError(Throwable $e): string
    {
        $current = $e;
        while ($current !== null) {
            if ($current instanceof RuntimeException && $current->getMessage() !== '') {
                return $current->getMessage();
            }
            if ($current instanceof PDOException) {
                return self::connectionDiagnostic($current);
            }
            $current = $current->getPrevious();
        }

        return 'An unexpected ProxySQL error occurred.';
    }

    public static function normalizeHost(string $host): string
    {
        $normalized = strtolower(trim($host));

        return $normalized === 'localhost' ? '127.0.0.1' : trim($host);
    }

    private static function connectionDiagnostic(PDOException $e): string
    {
        $message = $e->getMessage();
        $lower = strtolower($message);
        $sqlstate = (string) $e->getCode();

        if (str_contains($lower, 'no such file or directory')) {
            return 'PDO tried a local MySQL socket instead of TCP. Use 127.0.0.1 (not localhost) so PHP opens a TCP connection to the ProxySQL admin listener.';
        }

        if (str_contains($lower, 'connection refused')) {
            return 'Connection refused. ProxySQL is not listening on the configured host:port. Verify the admin listener (admin-mysql_ifaces) and that the service is running.';
        }

        if (str_contains($lower, 'no route to host') || str_contains($lower, 'network is unreachable')) {
            return 'Network unreachable. Confirm host routing and firewall rules between ProxyFusion and ProxySQL.';
        }

        if (str_contains($lower, 'cannot assign requested address')) {
            return 'Cannot assign requested address. The configured host is not bound on this machine or the source interface is misconfigured.';
        }

        if (str_contains($lower, 'timed out') || str_contains($lower, 'timeout')) {
            return 'Connection timed out. Confirm firewalls/security groups and that the ProxySQL admin listener is reachable from this host.';
        }

        if (str_contains($lower, 'access denied')) {
            return 'Access denied. The ProxySQL admin username/password was rejected. Verify admin-admin_credentials and that this client host is permitted by the admin listener.';
        }

        if (str_contains($lower, "is not allowed to connect") || str_contains($lower, 'host is blocked')) {
            return 'This client host is not permitted by ProxySQL. Add the username with this host to admin-admin_credentials, or bind admin-mysql_ifaces to the expected interface.';
        }

        if (str_contains($lower, 'command not supported')) {
            return 'ProxySQL admin rejected a client capability sent during handshake (returned "Command not supported"). PHP-PDO/mysqlnd is likely sending COM_STMT_PREPARE, a charset init command, or COM_CHANGE_USER that the admin module does not implement. Retry with the DSN charset removed and PDO::ATTR_EMULATE_PREPARES set to true.';
        }

        if (str_contains($lower, 'invalid authorization specification')) {
            return 'Invalid authorization specification (SQLSTATE 28000). Credentials were rejected or the client sent an auth method/capability the ProxySQL admin module does not accept.';
        }

        if (str_contains($lower, 'permission denied')) {
            return 'Permission denied by the host policy. On SELinux systems, label TCP 6032 as mysqld_port_t and enable httpd_can_network_connect_db.';
        }

        if (str_contains($lower, 'could not find driver')) {
            return 'PDO MySQL driver is unavailable to PHP-FPM. Install php-mysqlnd / php-pdo_mysql and restart php-fpm.';
        }

        if (str_contains($lower, 'lost connection') || str_contains($lower, 'reading initial communication packet') || str_contains($lower, 'packets out of order')) {
            return 'ProxySQL closed the connection during the handshake. Common causes: wrong port (3306 vs 6032), client offering SSL/TLS to a non-TLS admin listener, or the admin listener not actually serving the MySQL protocol on this socket.';
        }

        if (str_contains($lower, 'ssl') && (str_contains($lower, 'handshake') || str_contains($lower, 'connection error') || str_contains($lower, 'unknown error'))) {
            return 'TLS handshake failed against the ProxySQL admin listener. The admin interface does not speak TLS by default. Confirm php.ini does not force pdo_mysql.default_socket SSL and that the listener actually serves TLS.';
        }

        if (str_contains($lower, 'authentication plugin') || str_contains($lower, 'auth_plugin')) {
            return 'MySQL authentication plugin negotiation failed. ProxySQL admin speaks mysql_native_password; ensure mysqlnd is being used and no client-side caching_sha2_password override is forced.';
        }

        if (str_contains($lower, 'unknown to the client') || str_contains($lower, 'server sent charset')) {
            return 'Character set negotiation failed. Use utf8mb4 against ProxySQL admin and ensure the PHP mysqlnd driver is loaded.';
        }

        if (str_contains($lower, 'open_basedir')) {
            return 'PHP-FPM open_basedir blocked an internal write while preparing the connection. Add the affected path to open_basedir.';
        }

        $sanitized = self::sanitizePdoMessage($message);

        return sprintf(
            'Unable to connect (SQLSTATE %s). Confirm ProxySQL admin host, port, credentials, and listener binding. Underlying error: %s',
            $sqlstate !== '' ? $sqlstate : 'unknown',
            $sanitized
        );
    }

    private static function safeConnectionDetail(PDOException $e): string
    {
        $sanitized = self::sanitizePdoMessage($e->getMessage());
        $sqlstate = (string) $e->getCode();

        return sprintf('SQLSTATE %s: %s', $sqlstate !== '' ? $sqlstate : 'unknown', $sanitized);
    }

    private static function sanitizePdoMessage(string $message): string
    {
        $sanitized = preg_replace('/password=[^;\s]*/i', 'password=[REDACTED]', $message) ?? $message;
        $sanitized = preg_replace('/(pass(word)?\s*[=:]\s*)\S+/i', '$1[REDACTED]', $sanitized) ?? $sanitized;

        if (mb_strlen($sanitized) > 400) {
            $sanitized = mb_substr($sanitized, 0, 397) . '...';
        }

        return $sanitized;
    }
}
