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

        $path = Config::get('logging.path');
        if (!is_string($path) || $path === '') {
            $path = PROXYFUSION_ROOT . '/storage/logs/app.log';
        }

        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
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

        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    }
}
