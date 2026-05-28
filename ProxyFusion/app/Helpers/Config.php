<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Runtime configuration accessor.
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $config = [];

    /**
     * @param array<string, mixed> $config
     */
    public static function load(array $config): void
    {
        self::$config = $config;

        $timezone = self::get('app.timezone', 'UTC');
        if (is_string($timezone)) {
            date_default_timezone_set($timezone);
        }
    }

    public static function isInstalled(): bool
    {
        $hash = self::get('auth.password_hash');
        if (is_string($hash) && $hash !== '') {
            return true;
        }

        try {
            return \App\Models\AppUserModel::hasEnabledUsers();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = self::$config;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        return self::$config;
    }

    /**
     * Persist configuration to disk (setup wizard).
     *
     * @param array<string, mixed> $config
     */
    public static function save(array $config): bool
    {
        $path = PROXYFUSION_ROOT . '/config/config.php';
        $export = var_export($config, true);
        $content = "<?php\n\ndeclare(strict_types=1);\n\nreturn {$export};\n";
        $tempPath = $path . '.tmp';

        $written = file_put_contents($tempPath, $content, LOCK_EX);

        if ($written === false) {
            return false;
        }

        chmod($tempPath, 0640);
        if (!rename($tempPath, $path)) {
            unlink($tempPath);
            return false;
        }

        self::load($config);

        return true;
    }
}
