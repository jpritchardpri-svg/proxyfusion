<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\AppDatabase;
use App\Database\Database;
use App\Helpers\Config;
use App\Helpers\Crypto;
use App\Helpers\Logger;
use App\Helpers\Session;
use App\Helpers\Validator;
use App\Models\AuthModel;
use App\Models\ProxyInstanceModel;
use DateTimeZone;
use Exception;
use Throwable;

/**
 * First-run configuration wizard.
 */
final class SetupController extends BaseController
{
    private AuthModel $auth;

    public function __construct()
    {
        $this->auth = new AuthModel();
    }

    public function index(): void
    {
        if (Config::isInstalled()) {
            redirect('/login');
        }

        $old = Session::oldInput();
        $scheme = is_request_secure() ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        $this->render('setup/wizard', [
            'defaults' => [
                'app_url' => $old['app_url'] ?? ($scheme . '://' . $host),
                'app_timezone' => $old['app_timezone'] ?? 'UTC',
                'instance_name' => $old['instance_name'] ?? 'Default',
                'proxysql_host' => $old['proxysql_host'] ?? '127.0.0.1',
                'proxysql_port' => $old['proxysql_port'] ?? 6032,
                'proxysql_username' => $old['proxysql_username'] ?? 'admin',
                'admin_username' => $old['admin_username'] ?? 'admin',
            ],
            'preflight' => $this->preflightChecks(),
            'timezones' => $this->timezoneGroups(),
        ], 'Setup Wizard');
    }

    /**
     * Return all IANA timezone identifiers grouped by their region prefix
     * (Africa, America, Antarctica, Arctic, Asia, Atlantic, Australia,
     * Europe, Indian, Pacific). UTC is exposed as its own top-level group.
     *
     * @return array<string, list<string>>
     */
    private function timezoneGroups(): array
    {
        $identifiers = DateTimeZone::listIdentifiers();
        $groups = ['UTC' => ['UTC']];

        foreach ($identifiers as $identifier) {
            if ($identifier === 'UTC') {
                continue;
            }

            $slashPosition = strpos($identifier, '/');
            $region = $slashPosition === false ? 'Other' : substr($identifier, 0, $slashPosition);
            $groups[$region][] = $identifier;
        }

        foreach ($groups as &$entries) {
            sort($entries, SORT_NATURAL);
        }
        unset($entries);

        return $groups;
    }

    public function save(): void
    {
        if (Config::isInstalled()) {
            redirect('/login');
        }

        $this->verifyCsrf();

        $validator = new Validator();
        $data = $validator->validate($_POST, [
            'app_url' => 'required|string|max:255',
            'app_timezone' => 'required|string|max:64',
            'instance_name' => 'required|string|max:80',
            'proxysql_host' => 'required|host',
            'proxysql_port' => 'required|port',
            'proxysql_username' => 'required|string|max:64',
            'proxysql_password' => 'required|string|max:128',
            'admin_username' => 'required|string|max:64|username',
            'admin_password' => 'required|string|min:12|max:128',
            'admin_password_confirm' => 'required|string|min:12|max:128',
        ]);

        if ($validator->fails()) {
            Session::flashInput($_POST);
            Session::flash('error', implode(' ', $validator->errors()));
            redirect('/setup');
        }

        if (filter_var($data['app_url'], FILTER_VALIDATE_URL) === false) {
            Session::flashInput($_POST);
            Session::flash('error', 'Application URL is not valid.');
            redirect('/setup');
        }

        try {
            new DateTimeZone($data['app_timezone']);
        } catch (Exception) {
            Session::flashInput($_POST);
            Session::flash('error', 'Invalid timezone identifier.');
            redirect('/setup');
        }

        if ($data['admin_password'] !== $data['admin_password_confirm']) {
            Session::flashInput($_POST);
            Session::flash('error', 'Administrator passwords do not match.');
            redirect('/setup');
        }

        $connectionTest = Database::testConnectionResult(
            $data['proxysql_host'],
            (int) $data['proxysql_port'],
            $data['proxysql_username'],
            $data['proxysql_password'],
            includeDebug: true
        );

        if (!$connectionTest['ok']) {
            Session::flashInput($_POST);
            $errorMessage = 'Unable to connect to ProxySQL Admin Interface. ' . $connectionTest['message'];
            if (isset($connectionTest['detail']) && $connectionTest['detail'] !== '') {
                $errorMessage .= ' [' . $connectionTest['detail'] . ']';
            }
            if (isset($connectionTest['debug']) && is_array($connectionTest['debug'])) {
                $errorMessage .= ' [debug: ' . self::formatDebug($connectionTest['debug']) . ']';
            }
            Session::flash('error', $errorMessage);
            redirect('/setup');
        }

        $appUrl = rtrim($data['app_url'], '/');

        $config = [
            'app' => [
                'name' => 'ProxyFusion',
                'url' => $appUrl,
                'base_path' => '',
                'timezone' => $data['app_timezone'],
                'debug' => false,
            ],
            'session' => [
                'name' => 'PROXYFUSIONSESSID',
                'lifetime' => 3600,
                'secure' => is_request_secure() || str_starts_with($appUrl, 'https'),
                'httponly' => true,
                'samesite' => 'Strict',
            ],
            'app_database' => [
                'path' => PROXYFUSION_ROOT . '/storage/proxyfusion.sqlite',
            ],
            'security' => [
                'encryption_key' => Crypto::generateKey(),
            ],
            'auth' => [
                'driver' => 'local',
                'username' => $data['admin_username'],
                'password_hash' => $this->auth->hashPassword($data['admin_password']),
            ],
            'ldap' => [
                'host' => '',
                'port' => 636,
                'use_ssl' => true,
                'use_starttls' => false,
                'base_dn' => '',
                'user_dn_template' => '',
                'bind_dn' => '',
                'bind_password' => '',
                'user_filter' => '(&(uid=%s)(objectClass=person))',
                'allowed_groups' => [],
                'group_attribute' => 'memberOf',
                'require_valid_cert' => true,
                'ca_cert' => '/etc/ipa/ca.crt',
                'timeout' => 5,
            ],
            'logging' => [
                'enabled' => true,
                'dir' => '/var/log/proxyfusion',
                'level' => 'info',
            ],
            'backup' => [
                'dir' => '/var/backups/proxyfusion/config',
            ],
        ];

        if (!Config::save($config)) {
            Logger::install('Setup wizard failed to write configuration file');
            Session::flashInput($_POST);
            Session::flash('error', 'Failed to write configuration file. Check permissions on config/.');
            redirect('/setup');
        }

        try {
            AppDatabase::migrate();
            (new ProxyInstanceModel())->create([
                'name' => $data['instance_name'],
                'host' => $data['proxysql_host'],
                'port' => (int) $data['proxysql_port'],
                'username' => $data['proxysql_username'],
                'password' => $data['proxysql_password'],
                'charset' => 'utf8mb4',
                'is_default' => 1,
                'enabled' => 1,
            ]);
        } catch (Throwable $e) {
            Logger::install('Setup wizard failed to initialize application database', [
                'message' => $e->getMessage(),
            ]);
            $config['auth']['password_hash'] = '';
            Config::save($config);
            Session::flashInput($_POST);
            Session::flash('error', 'Failed to initialize ProxyFusion application database: ' . $e->getMessage());
            redirect('/setup');
        }

        Logger::install('Setup wizard completed', [
            'app_url' => $appUrl,
            'admin_username' => $data['admin_username'],
            'instance_name' => $data['instance_name'],
            'proxysql_host' => $data['proxysql_host'],
            'proxysql_port' => (int) $data['proxysql_port'],
        ]);

        Session::flash('success', 'ProxyFusion has been configured. Please sign in.');
        redirect('/login');
    }

    public function testConnection(): void
    {
        if (Config::isInstalled()) {
            json_response([
                'ok' => false,
                'message' => 'Setup is already complete.',
            ], 403);
        }

        $this->verifyCsrf();

        $validator = new Validator();
        $data = $validator->validate($_POST, [
            'proxysql_host' => 'required|host',
            'proxysql_port' => 'required|port',
            'proxysql_username' => 'required|string|max:64',
            'proxysql_password' => 'required|string|max:128',
        ]);

        if ($validator->fails()) {
            json_response([
                'ok' => false,
                'message' => implode(' ', $validator->errors()),
            ], 422);
        }

        $result = Database::testConnectionResult(
            $data['proxysql_host'],
            (int) $data['proxysql_port'],
            $data['proxysql_username'],
            $data['proxysql_password'],
            includeDebug: true
        );

        json_response($result, $result['ok'] ? 200 : 422);
    }

    /**
     * Render a debug payload as a single inline string for flash messages.
     *
     * @param array<string, mixed> $debug
     */
    private static function formatDebug(array $debug): string
    {
        $pairs = [];
        foreach ($debug as $key => $value) {
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_SLASHES) ?: '?';
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } else {
                $value = (string) $value;
            }
            $pairs[] = $key . '=' . $value;
        }

        return implode(', ', $pairs);
    }

    /**
     * @return array<int, array{label: string, ok: bool, detail: string}>
     */
    private function preflightChecks(): array
    {
        return [
            [
                'label' => 'Config directory writable',
                'ok' => is_writable(PROXYFUSION_ROOT . '/config'),
                'detail' => PROXYFUSION_ROOT . '/config',
            ],
            [
                'label' => 'Storage directory writable',
                'ok' => is_writable(PROXYFUSION_ROOT . '/storage'),
                'detail' => PROXYFUSION_ROOT . '/storage',
            ],
            [
                'label' => 'PDO MySQL extension loaded',
                'ok' => extension_loaded('pdo_mysql'),
                'detail' => 'pdo_mysql',
            ],
            [
                'label' => 'PDO SQLite extension loaded',
                'ok' => extension_loaded('pdo_sqlite'),
                'detail' => 'pdo_sqlite',
            ],
            [
                'label' => 'Log directory writable',
                'ok' => is_dir('/var/log/proxyfusion') && is_writable('/var/log/proxyfusion'),
                'detail' => '/var/log/proxyfusion',
            ],
            [
                'label' => 'Backup directory writable',
                'ok' => is_dir('/var/backups/proxyfusion/config') && is_writable('/var/backups/proxyfusion/config'),
                'detail' => '/var/backups/proxyfusion/config',
            ],
            [
                'label' => 'OpenSSL extension loaded',
                'ok' => extension_loaded('openssl'),
                'detail' => 'openssl',
            ],
            [
                'label' => 'LDAP extension loaded (required for FreeIPA auth)',
                'ok' => extension_loaded('ldap'),
                'detail' => 'ldap',
            ],
        ];
    }
}
