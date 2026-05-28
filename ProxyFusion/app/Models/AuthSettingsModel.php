<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Config;
use App\Helpers\Crypto;
use InvalidArgumentException;

/**
 * Persist authentication driver and LDAP settings to config.php.
 */
final class AuthSettingsModel
{
    /** @var list<string> */
    public const DRIVERS = ['local', 'ldap', 'ldap_or_local'];

    /**
     * @return array{
     *     driver: string,
     *     ldap: array<string, mixed>,
     *     bind_password_configured: bool
     * }
     */
    public function current(): array
    {
        $ldap = Config::get('ldap', []);
        if (!is_array($ldap)) {
            $ldap = [];
        }

        $encrypted = $ldap['bind_password_encrypted'] ?? '';
        $plain = $ldap['bind_password'] ?? '';

        return [
            'driver' => is_string(Config::get('auth.driver')) ? (string) Config::get('auth.driver') : 'local',
            'ldap' => $ldap,
            'bind_password_configured' => (is_string($encrypted) && $encrypted !== '')
                || (is_string($plain) && $plain !== ''),
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    public function save(array $input): void
    {
        $driver = strtolower(trim((string) ($input['driver'] ?? 'local')));
        if (!in_array($driver, self::DRIVERS, true)) {
            throw new InvalidArgumentException('Invalid authentication driver.');
        }

        $allowedGroups = $this->parseAllowedGroups($input['allowed_groups'] ?? '');

        $ldap = [
            'host' => trim((string) ($input['host'] ?? '')),
            'port' => max(1, min(65535, (int) ($input['port'] ?? 636))),
            'use_ssl' => !empty($input['use_ssl']) ? 1 : 0,
            'use_starttls' => !empty($input['use_starttls']) ? 1 : 0,
            'base_dn' => trim((string) ($input['base_dn'] ?? '')),
            'user_dn_template' => trim((string) ($input['user_dn_template'] ?? '')),
            'bind_dn' => trim((string) ($input['bind_dn'] ?? '')),
            'user_filter' => trim((string) ($input['user_filter'] ?? '(&(uid=%s)(objectClass=person))')),
            'allowed_groups' => $allowedGroups,
            'group_attribute' => trim((string) ($input['group_attribute'] ?? 'memberOf')) ?: 'memberOf',
            'require_valid_cert' => !empty($input['require_valid_cert']) ? 1 : 0,
            'ca_cert' => trim((string) ($input['ca_cert'] ?? '')),
            'timeout' => max(1, min(60, (int) ($input['timeout'] ?? 5))),
        ];

        $config = Config::all();
        $config['auth']['driver'] = $driver;
        $config['ldap'] = array_merge(is_array($config['ldap'] ?? null) ? $config['ldap'] : [], $ldap);

        $newBindPassword = trim((string) ($input['bind_password'] ?? ''));
        if ($newBindPassword !== '') {
            $config['ldap']['bind_password_encrypted'] = Crypto::encrypt($newBindPassword);
            unset($config['ldap']['bind_password']);
        } elseif (!empty($input['clear_bind_password'])) {
            unset($config['ldap']['bind_password_encrypted'], $config['ldap']['bind_password']);
        } else {
            $existingEncrypted = Config::get('ldap.bind_password_encrypted');
            $existingPlain = Config::get('ldap.bind_password');
            if (is_string($existingEncrypted) && $existingEncrypted !== '') {
                $config['ldap']['bind_password_encrypted'] = $existingEncrypted;
                unset($config['ldap']['bind_password']);
            } elseif (is_string($existingPlain) && $existingPlain !== '') {
                $config['ldap']['bind_password'] = $existingPlain;
            }
        }

        if (!Config::save($config)) {
            throw new InvalidArgumentException('Unable to write configuration file.');
        }
    }

    /**
     * @return list<string>
     */
    private function parseAllowedGroups(mixed $raw): array
    {
        if (is_array($raw)) {
            $lines = $raw;
        } else {
            $lines = preg_split('/\R/', (string) $raw) ?: [];
        }

        $groups = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $groups[] = $line;
        }

        return array_values(array_unique($groups));
    }
}
