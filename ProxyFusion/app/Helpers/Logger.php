<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * File logger. All ProxyFusion logs are written under /var/log/proxyfusion/.
 */
final class Logger
{
    private const DEFAULT_LOG_DIR = '/var/log/proxyfusion';

    /** @var list<string> */
    private const ALLOWED_LOGS = ['error', 'access', 'change', 'install'];

    private const LEVELS = [
        'debug' => 0,
        'info' => 1,
        'warning' => 2,
        'error' => 3,
    ];

    public static function debug(string $message, array $context = []): void
    {
        self::log('debug', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    /**
     * Authentication and session events.
     *
     * @param array<string, mixed> $context
     */
    public static function access(string $message, array $context = []): void
    {
        self::write('access', 'INFO', $message, $context, false);
    }

    /**
     * Production-changing operator actions.
     *
     * @param array<string, mixed> $context
     */
    public static function change(string $message, array $context = []): void
    {
        self::write('change', 'INFO', $message, $context, false);
    }

    /**
     * Setup, install, and migration events.
     *
     * @param array<string, mixed> $context
     */
    public static function install(string $message, array $context = []): void
    {
        self::write('install', 'INFO', $message, $context, false);
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function log(string $level, string $message, array $context): void
    {
        self::write('error', strtoupper($level), $message, $context, true, $level);
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function write(
        string $logName,
        string $levelLabel,
        string $message,
        array $context,
        bool $respectLevel,
        ?string $levelKey = null
    ): void {
        if (!(bool) Config::get('logging.enabled', true)) {
            return;
        }

        if ($respectLevel) {
            $configuredLevel = Config::get('logging.level', 'info');
            if (!is_string($configuredLevel)) {
                $configuredLevel = 'info';
            }
            $configuredLevel = strtolower($configuredLevel);
            if (!array_key_exists($configuredLevel, self::LEVELS)) {
                $configuredLevel = 'info';
            }

            $levelKey ??= strtolower($levelLabel);
            if (!array_key_exists($levelKey, self::LEVELS)) {
                $levelKey = 'info';
            }

            if (self::LEVELS[$levelKey] < self::LEVELS[$configuredLevel]) {
                return;
            }
        }

        if (!in_array($logName, self::ALLOWED_LOGS, true)) {
            return;
        }

        $message = Redactor::text($message);
        $context = Redactor::context($context);
        $contextJson = $context !== [] ? ' ' . (json_encode($context, JSON_UNESCAPED_SLASHES) ?: '{}') : '';
        $line = sprintf(
            "[%s] %s: %s%s\n",
            date('Y-m-d H:i:s'),
            $levelLabel,
            $message,
            $contextJson
        );

        self::writeLine(self::logPath($logName), $line);
    }

    private static function logDir(): string
    {
        $dir = Config::get('logging.dir', self::DEFAULT_LOG_DIR);
        if (!is_string($dir) || $dir === '') {
            $dir = self::DEFAULT_LOG_DIR;
        }

        return rtrim($dir, '/');
    }

    private static function logPath(string $logName): string
    {
        return self::logDir() . '/' . $logName . '.log';
    }

    private static function writeLine(string $path, string $line): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return;
        }

        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    }
}
