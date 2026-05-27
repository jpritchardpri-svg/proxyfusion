<?php

declare(strict_types=1);

namespace App\Helpers;

use LDAP\Connection;
use RuntimeException;
use Throwable;

/**
 * LDAP authentication against FreeIPA and compatible directories.
 */
final class LdapAuth
{
    /**
     * @return array{ok: bool, username?: string, groups?: list<string>, error?: string}
     */
    public function authenticate(string $username, string $password): array
    {
        if (!extension_loaded('ldap')) {
            Logger::error('LDAP extension is not loaded');

            return ['ok' => false, 'error' => 'LDAP authentication is unavailable.'];
        }

        if ($password === '') {
            return ['ok' => false, 'error' => 'Invalid credentials.'];
        }

        $host = Config::get('ldap.host');
        $baseDn = Config::get('ldap.base_dn');

        if (!is_string($host) || trim($host) === '' || !is_string($baseDn) || trim($baseDn) === '') {
            Logger::error('LDAP configuration is incomplete', ['host' => $host, 'base_dn' => $baseDn]);

            return ['ok' => false, 'error' => 'LDAP is not configured.'];
        }

        $connection = null;

        try {
            $connection = $this->connect($host);
            $this->applyOptions($connection);

            $bindDn = Config::get('ldap.bind_dn');
            $bindPassword = $this->resolveBindPassword();

            if (!is_string($bindDn) || trim($bindDn) === '' || $bindPassword === '') {
                Logger::error('LDAP bind credentials are not configured');

                return ['ok' => false, 'error' => 'LDAP bind credentials are not configured.'];
            }

            if (!@ldap_bind($connection, $bindDn, $bindPassword)) {
                Logger::error('LDAP service bind failed', ['ldap_error' => ldap_error($connection)]);

                return ['ok' => false, 'error' => 'Unable to connect to the directory.'];
            }

            $userEntry = $this->resolveUserEntry($connection, $username, $baseDn);
            if ($userEntry === null) {
                return ['ok' => false, 'error' => 'Invalid credentials.'];
            }

            if (!@ldap_bind($connection, $userEntry['dn'], $password)) {
                return ['ok' => false, 'error' => 'Invalid credentials.'];
            }

            $groups = $this->extractGroups($userEntry['attributes']);
            if (!$this->isGroupAllowed($groups)) {
                Logger::warning('LDAP user authenticated but is not in an allowed group', [
                    'username' => $username,
                    'groups' => $groups,
                ]);

                return ['ok' => false, 'error' => 'You are not authorized to access ProxyFusion.'];
            }

            return [
                'ok' => true,
                'username' => $userEntry['username'],
                'groups' => $groups,
            ];
        } catch (Throwable $e) {
            Logger::error('LDAP authentication failed', ['message' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'Directory authentication failed.'];
        } finally {
            if ($connection instanceof Connection) {
                @ldap_unbind($connection);
            }
        }
    }

    private function connect(string $host): Connection
    {
        $port = (int) Config::get('ldap.port', 636);
        $useSsl = (bool) Config::get('ldap.use_ssl', true);
        $uri = ($useSsl ? 'ldaps://' : 'ldap://') . $host . ':' . $port;

        $connection = @ldap_connect($uri);
        if (!$connection instanceof Connection) {
            throw new RuntimeException('Unable to initialize LDAP connection.');
        }

        return $connection;
    }

    private function applyOptions(Connection $connection): void
    {
        $timeout = (int) Config::get('ldap.timeout', 5);
        $networkTimeout = max(1, $timeout);
        $requireValidCert = (bool) Config::get('ldap.require_valid_cert', true);
        $useStartTls = !(bool) Config::get('ldap.use_ssl', true) && (bool) Config::get('ldap.use_starttls', false);

        ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, $networkTimeout);

        if ($requireValidCert) {
            ldap_set_option($connection, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_HARD);
        } else {
            ldap_set_option($connection, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_ALLOW);
        }

        $caCert = Config::get('ldap.ca_cert');
        if (is_string($caCert) && $caCert !== '' && is_file($caCert)) {
            ldap_set_option($connection, LDAP_OPT_X_TLS_CACERTFILE, $caCert);
        }

        if ($useStartTls && !@ldap_start_tls($connection)) {
            throw new RuntimeException('LDAP StartTLS negotiation failed: ' . ldap_error($connection));
        }
    }

    private function resolveBindPassword(): string
    {
        $encrypted = Config::get('ldap.bind_password_encrypted');
        if (is_string($encrypted) && $encrypted !== '') {
            return Crypto::decrypt($encrypted);
        }

        $plain = Config::get('ldap.bind_password');

        return is_string($plain) ? $plain : '';
    }

    /**
     * @return array{dn: string, username: string, attributes: array<string, mixed>}|null
     */
    private function resolveUserEntry(Connection $connection, string $username, string $baseDn): ?array
    {
        $template = Config::get('ldap.user_dn_template');
        if (is_string($template) && str_contains($template, '%s')) {
            $dn = sprintf($template, $this->escapeDnValue($username));
            $attributes = $this->readEntryAttributes($connection, $dn);

            return [
                'dn' => $dn,
                'username' => $username,
                'attributes' => $attributes,
            ];
        }

        $filterTemplate = Config::get(
            'ldap.user_filter',
            '(&(uid=%s)(objectClass=person))'
        );
        $filter = sprintf(
            is_string($filterTemplate) ? $filterTemplate : '(&(uid=%s)(objectClass=person))',
            $this->escapeFilterValue($username)
        );

        $search = @ldap_search(
            $connection,
            $baseDn,
            $filter,
            ['uid', 'cn', 'memberOf']
        );

        if ($search === false) {
            Logger::warning('LDAP user search failed', ['ldap_error' => ldap_error($connection)]);

            return null;
        }

        $entries = ldap_get_entries($connection, $search);
        if ($entries === false || ($entries['count'] ?? 0) < 1) {
            return null;
        }

        $entry = $entries[0];
        $dn = $entry['dn'] ?? null;
        if (!is_string($dn) || $dn === '') {
            return null;
        }

        $resolvedUsername = $username;
        if (isset($entry['uid'][0]) && is_string($entry['uid'][0]) && $entry['uid'][0] !== '') {
            $resolvedUsername = $entry['uid'][0];
        }

        return [
            'dn' => $dn,
            'username' => $resolvedUsername,
            'attributes' => $entry,
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     * @return list<string>
     */
    private function extractGroups(array $attributes): array
    {
        $groupAttribute = Config::get('ldap.group_attribute', 'memberOf');
        if (!is_string($groupAttribute) || $groupAttribute === '') {
            $groupAttribute = 'memberOf';
        }

        $rawGroups = $attributes[$groupAttribute] ?? [];
        if (!is_array($rawGroups)) {
            return [];
        }

        $groups = [];
        $count = (int) ($rawGroups['count'] ?? 0);

        for ($index = 0; $index < $count; $index++) {
            $value = $rawGroups[$index] ?? null;
            if (!is_string($value) || $value === '') {
                continue;
            }

            $groups[] = $this->normalizeGroupName($value);
        }

        return array_values(array_unique($groups));
    }

    /**
     * @param list<string> $groups
     */
    private function isGroupAllowed(array $groups): bool
    {
        $allowedGroups = Config::get('ldap.allowed_groups', []);
        if (!is_array($allowedGroups) || $allowedGroups === []) {
            return true;
        }

        $normalizedAllowed = [];
        foreach ($allowedGroups as $allowedGroup) {
            if (!is_string($allowedGroup) || $allowedGroup === '') {
                continue;
            }

            $normalizedAllowed[] = strtolower($allowedGroup);
        }

        if ($normalizedAllowed === []) {
            return true;
        }

        foreach ($groups as $group) {
            if (in_array(strtolower($group), $normalizedAllowed, true)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeGroupName(string $groupDn): string
    {
        if (preg_match('/^cn=([^,]+)/i', $groupDn, $matches) === 1) {
            return $matches[1];
        }

        return $groupDn;
    }

    private function escapeFilterValue(string $value): string
    {
        return ldap_escape($value, '', LDAP_ESCAPE_FILTER);
    }

    private function escapeDnValue(string $value): string
    {
        return ldap_escape($value, '', LDAP_ESCAPE_DN);
    }

    /**
     * @return array<string, mixed>
     */
    private function readEntryAttributes(Connection $connection, string $dn): array
    {
        $groupAttribute = Config::get('ldap.group_attribute', 'memberOf');
        $attributes = ['uid', 'cn'];
        if (is_string($groupAttribute) && $groupAttribute !== '') {
            $attributes[] = $groupAttribute;
        }

        $read = @ldap_read($connection, $dn, '(objectClass=*)', $attributes);
        if ($read === false) {
            return [];
        }

        $entries = ldap_get_entries($connection, $read);
        if ($entries === false || ($entries['count'] ?? 0) < 1) {
            return [];
        }

        return $entries[0];
    }
}
