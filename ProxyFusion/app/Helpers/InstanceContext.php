<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\ProxyInstanceModel;
use RuntimeException;

/**
 * Resolves the ProxySQL instance selected by the signed-in operator.
 */
final class InstanceContext
{
    private const SESSION_KEY = 'active_proxy_instance_id';

    /**
     * @return array<string, mixed>
     */
    public static function current(): array
    {
        $model = new ProxyInstanceModel();
        $id = Session::get(self::SESSION_KEY);

        if (is_int($id) || (is_string($id) && ctype_digit($id))) {
            $instance = $model->find((int) $id);
            if ($instance !== null && (int) $instance['enabled'] === 1) {
                return $instance;
            }
        }

        $default = $model->default();
        if ($default === null) {
            throw new RuntimeException('No enabled ProxySQL instance is configured.');
        }

        self::setCurrent((int) $default['id']);

        return $default;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function available(): array
    {
        return (new ProxyInstanceModel())->all(enabledOnly: true);
    }

    public static function setCurrent(int $id): void
    {
        $instance = (new ProxyInstanceModel())->find($id);
        if ($instance === null || (int) $instance['enabled'] !== 1) {
            throw new RuntimeException('Selected ProxySQL instance is not available.');
        }

        Session::set(self::SESSION_KEY, $id);
    }

    public static function clear(): void
    {
        Session::remove(self::SESSION_KEY);
    }
}
