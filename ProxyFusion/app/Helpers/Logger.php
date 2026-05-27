<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Simple file logger.
 */
final class Logger
{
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
     * @param array<string, mixed> $context
     */
    private static function log(string $level, string $message, array $context): void
    {
        if (!(bool) Config::get('logging.enabled', true)) {
            return;
        }

        $configuredLevel = Config::get('logging.level', 'info');
        if (!is_string($configuredLevel)) {
            $configuredLevel = 'info';
        }
        $configuredLevel = strtolower($configuredLevel);
        if (!array_key_exists($configuredLevel, self::LEVELS)) {
            $configuredLevel = 'info';
        }

        if (self::LEVELS[$level] < self::LEVELS[$configuredLevel]) {
            return;
        }

        $message = Redactor::text($message);
        $context = Redactor::context($context);
        $contextJson = $context !== [] ? ' ' . (json_encode($context, JSON_UNESCAPED_SLASHES) ?: '{}') : '';
        $line = sprintf(
            "[%s] %s: %s%s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $message,
            $contextJson
        );

        foreach (self::resolveTargets() as $target) {
            if (self::writeLine($target, $line)) {
                return;
            }
        }

        error_log(rtrim($line, "\n"));
    }

    /**
     * Resolve ordered list of candidate log paths. The configured path is
     * tried first, then the always-in-open_basedir storage path.
     *
     * @return list<string>
     */
    private static function resolveTargets(): array
    {
        $storagePath = PROXYFUSION_ROOT . '/storage/logs/app.log';
        $configured = Config::get('logging.path');
        $targets = [];

        if (is_string($configured) && $configured !== '') {
            $targets[] = $configured;
        }

        if (!in_array($storagePath, $targets, true)) {
            $targets[] = $storagePath;
        }

        $legacyPath = '/var/log/proxyfusion/error.log';
        if (!in_array($legacyPath, $targets, true)) {
            $targets[] = $legacyPath;
        }

        return $targets;
    }

    private static function writeLine(string $path, string $line): bool
    {
        $dir = dirname($path);
        if (!@is_dir($dir) && !@mkdir($dir, 0750, true) && !@is_dir($dir)) {
            return false;
        }

        return @file_put_contents($path, $line, FILE_APPEND | LOCK_EX) !== false;
    }
}
