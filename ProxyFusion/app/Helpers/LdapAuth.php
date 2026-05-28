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
            $bindPassword = $this->resolveBindPassword(null);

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
                Logger::access('LDAP user authenticated but is not in an allowed group', [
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

    /**
     * @return array{ok: bool, message: string, hint?: string}
     */
    public function testServiceBind(?array $ldapOverrides = null): array
    {
        if (!extension_loaded('ldap')) {
            return [
                'ok' => false,
                'message' => 'PHP LDAP extension is not loaded.',
                'hint' => 'Install php-ldap on the ProxyFusion host and restart PHP-FPM.',
            ];
        }

        $host = $this->configValue('host', $ldapOverrides);
        $baseDn = $this->configValue('base_dn', $ldapOverrides);
        $bindDn = $this->configValue('bind_dn', $ldapOverrides);
        $port = $this->configInt('port', $ldapOverrides, 636);
        $useSsl = $this->configBool('use_ssl', $ldapOverrides, true);
        $useStartTls = !$useSsl && $this->configBool('use_starttls', $ldapOverrides, false);

        if ($host === '' || $baseDn === '' || $bindDn === '') {
            return [
                'ok' => false,
                'message' => 'Host, base DN, and bind DN are required.',
                'hint' => 'For FreeIPA: host is the IPA server FQDN, base DN is typically cn=accounts,dc=example,dc=com, bind DN is the service account DN (uid=...,cn=users,cn=accounts,...).',
            ];
        }

        $bindPassword = $this->resolveBindPassword($ldapOverrides);
        if ($bindPassword === '') {
            return [
                'ok' => false,
                'message' => 'LDAP bind password is not configured.',
                'hint' => 'Enter the service account password in Bind Password. Leave blank on save only when keeping an existing stored password.',
            ];
        }

        $preflight = $this->validateConnectionSettings($host, $port, $useSsl, $useStartTls, $ldapOverrides);
        if ($preflight !== null) {
            return $preflight;
        }

        $connection = null;

        try {
            $connection = $this->connect($host, $ldapOverrides);
            $timeout = $this->applyOptions($connection, $ldapOverrides);

            if (!@ldap_bind($connection, $bindDn, $bindPassword)) {
                return $this->formatBindFailure($connection, $host, $port, $useSsl);
            }

            return [
                'ok' => true,
                'message' => sprintf(
                    'LDAP service bind succeeded against %s:%d within %d seconds.',
                    $host,
                    $port,
                    $timeout
                ),
            ];
        } catch (Throwable $e) {
            return $this->formatConnectionFailure($e, $host, $port, $useSsl);
        } finally {
            if ($connection instanceof Connection) {
                @ldap_unbind($connection);
            }
        }
    }

    /**
     * @param array<string, mixed>|null $overrides
     */
    private function configValue(string $key, ?array $overrides): string
    {
        if (is_array($overrides) && array_key_exists($key, $overrides)) {
            return trim((string) $overrides[$key]);
        }

        $value = Config::get('ldap.' . $key);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @param array<string, mixed>|null $overrides
     */
    private function resolveBindPassword(?array $overrides): string
    {
        if (is_array($overrides)) {
            $overridePassword = trim((string) ($overrides['bind_password'] ?? ''));
            if ($overridePassword !== '') {
                return $overridePassword;
            }
        }

        return $this->resolveBindPasswordFromConfig();
    }

    private function resolveBindPasswordFromConfig(): string
    {
        $encrypted = Config::get('ldap.bind_password_encrypted');
        if (is_string($encrypted) && $encrypted !== '') {
            return Crypto::decrypt($encrypted);
        }

        $plain = Config::get('ldap.bind_password');

        return is_string($plain) ? $plain : '';
    }

    /**
     * @param array<string, mixed>|null $overrides
     */
    private function configInt(string $key, ?array $overrides, int $default): int
    {
        if (is_array($overrides) && array_key_exists($key, $overrides)) {
            return (int) $overrides[$key];
        }

        $value = Config::get('ldap.' . $key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @param array<string, mixed>|null $overrides
     */
    private function configBool(string $key, ?array $overrides, bool $default): bool
    {
        if (is_array($overrides) && array_key_exists($key, $overrides)) {
            return (bool) $overrides[$key];
        }

        return (bool) Config::get('ldap.' . $key, $default);
    }

    /**
     * @param array<string, mixed>|null $overrides
     * @return array{ok: false, message: string, hint: string}|null
     */
    private function validateConnectionSettings(
        string $host,
        int $port,
        bool $useSsl,
        bool $useStartTls,
        ?array $overrides
    ): ?array {
        if ($useSsl && $useStartTls) {
            return [
                'ok' => false,
                'message' => 'Use SSL (LDAPS) and StartTLS cannot both be enabled.',
                'hint' => 'Choose LDAPS on port 636, or plain LDAP on port 389 with StartTLS.',
            ];
        }

        if ($useSsl && $port === 389) {
            return [
                'ok' => false,
                'message' => 'LDAPS is enabled but port 389 is configured.',
                'hint' => 'Use port 636 for LDAPS, or disable Use SSL and use StartTLS on port 389.',
            ];
        }

        if (!$useSsl && !$useStartTls && $port === 636) {
            return [
                'ok' => false,
                'message' => 'Port 636 is configured without LDAPS.',
                'hint' => 'Enable Use SSL (LDAPS) for port 636.',
            ];
        }

        $requireValidCert = $this->configBool('require_valid_cert', $overrides, true);
        $caCert = $this->configValue('ca_cert', $overrides);
        if (($useSsl || $useStartTls) && $requireValidCert && $caCert === '') {
            return [
                'ok' => false,
                'message' => 'TLS certificate validation is enabled but no CA certificate path is set.',
                'hint' => 'For FreeIPA set CA Certificate Path to /etc/ipa/ca.crt and ensure PHP-FPM can read it.',
            ];
        }

        if ($caCert !== '' && !is_file($caCert)) {
            return [
                'ok' => false,
                'message' => 'CA certificate file was not found.',
                'hint' => sprintf('Expected a readable PEM file at %s (FreeIPA default: /etc/ipa/ca.crt).', $caCert),
            ];
        }

        if ($caCert !== '' && !is_readable($caCert)) {
            return [
                'ok' => false,
                'message' => 'CA certificate file is not readable by PHP-FPM.',
                'hint' => sprintf('Check permissions and SELinux labels on %s.', $caCert),
            ];
        }

        return null;
    }

    /**
     * @return array{ok: false, message: string, hint: string}
     */
    private function formatBindFailure(Connection $connection, string $host, int $port, bool $useSsl): array
    {
        $error = ldap_error($connection);
        $scheme = $useSsl ? 'ldaps' : 'ldap';

        return [
            'ok' => false,
            'message' => 'Service bind failed: ' . $error,
            'hint' => sprintf(
                'Verify bind DN and password, and confirm the service account can bind to %s://%s:%d. Invalid credentials often appear as "Invalid credentials" or error code 49.',
                $scheme,
                $host,
                $port
            ),
        ];
    }

    /**
     * @return array{ok: false, message: string, hint: string}
     */
    private function formatConnectionFailure(Throwable $e, string $host, int $port, bool $useSsl): array
    {
        $message = $e->getMessage();
        $lower = strtolower($message);
        $scheme = $useSsl ? 'ldaps' : 'ldap';
        $hint = sprintf(
            'Confirm %s://%s:%d is reachable from this host (firewall, DNS, TLS trust). Timeout is enforced; increase Timeout only after connectivity is verified.',
            $scheme,
            $host,
            $port
        );

        if (str_contains($lower, 'certificate') || str_contains($lower, 'tls') || str_contains($lower, 'ssl')) {
            $hint = 'TLS verification failed. For FreeIPA use /etc/ipa/ca.crt, ensure Require valid TLS certificate matches your policy, and verify the LDAP host name matches the certificate SAN.';
        } elseif (str_contains($lower, 'timed out') || str_contains($lower, 'timeout') || str_contains($lower, "can't contact")) {
            $hint = sprintf(
                'No response from %s://%s:%d within the configured timeout. Check DNS, routing, firewalld, and that the directory listener is running.',
                $scheme,
                $host,
                $port
            );
        }

        return [
            'ok' => false,
            'message' => $message,
            'hint' => $hint,
        ];
    }

    /**
     * @param array<string, mixed>|null $overrides
     */
    private function connect(string $host, ?array $overrides = null): Connection
    {
        $port = is_array($overrides)
            ? (int) ($overrides['port'] ?? Config::get('ldap.port', 636))
            : (int) Config::get('ldap.port', 636);
        $useSsl = is_array($overrides)
            ? (bool) ($overrides['use_ssl'] ?? Config::get('ldap.use_ssl', true))
            : (bool) Config::get('ldap.use_ssl', true);
        $uri = ($useSsl ? 'ldaps://' : 'ldap://') . $host . ':' . $port;

        $connection = @ldap_connect($uri);
        if (!$connection instanceof Connection) {
            throw new RuntimeException('Unable to initialize LDAP connection.');
        }

        return $connection;
    }

    /**
     * @param array<string, mixed>|null $overrides
     */
    private function applyOptions(Connection $connection, ?array $overrides = null): int
    {
        $timeout = is_array($overrides)
            ? (int) ($overrides['timeout'] ?? Config::get('ldap.timeout', 5))
            : (int) Config::get('ldap.timeout', 5);
        $timeout = max(1, min(15, $timeout));

        $requireValidCert = is_array($overrides)
            ? (bool) ($overrides['require_valid_cert'] ?? Config::get('ldap.require_valid_cert', true))
            : (bool) Config::get('ldap.require_valid_cert', true);
        $useSsl = is_array($overrides)
            ? (bool) ($overrides['use_ssl'] ?? Config::get('ldap.use_ssl', true))
            : (bool) Config::get('ldap.use_ssl', true);
        $useStartTls = !$useSsl && (is_array($overrides)
            ? (bool) ($overrides['use_starttls'] ?? Config::get('ldap.use_starttls', false))
            : (bool) Config::get('ldap.use_starttls', false));

        $this->applyTlsOptions($requireValidCert, is_array($overrides) ? ($overrides['ca_cert'] ?? Config::get('ldap.ca_cert')) : Config::get('ldap.ca_cert'));

        ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, $timeout);

        if (defined('LDAP_OPT_TIMEOUT')) {
            ldap_set_option($connection, LDAP_OPT_TIMEOUT, $timeout);
        }

        if ($useStartTls && !@ldap_start_tls($connection)) {
            throw new RuntimeException('LDAP StartTLS negotiation failed: ' . ldap_error($connection));
        }

        return $timeout;
    }

    /**
     * @param mixed $caCert
     */
    private function applyTlsOptions(bool $requireValidCert, mixed $caCert): void
    {
        if ($requireValidCert) {
            ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_HARD);
        } else {
            ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_ALLOW);
        }

        if (is_string($caCert) && $caCert !== '' && is_file($caCert) && is_readable($caCert)) {
            ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, $caCert);
        }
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
