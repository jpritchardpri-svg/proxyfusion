<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\Database;
use App\Helpers\AuditLogger;
use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use App\Helpers\ProxySqlError;
use App\Helpers\Session;
use App\Helpers\Validator;
use App\Models\DashboardModel;
use App\Models\ProxyInstanceModel;
use RuntimeException;
use Throwable;

/**
 * ProxySQL instance management.
 */
final class InstanceController extends BaseController
{
    private ProxyInstanceModel $instances;

    public function __construct()
    {
        $this->instances = new ProxyInstanceModel();
    }

    public function index(): void
    {
        $this->requireAuth();

        $this->render('instances/index', [
            'instances' => $this->instances->all(),
        ], 'Proxy Instances');
    }

    public function create(): void
    {
        $this->requireAuth();

        $this->render('instances/form', [
            'instance' => null,
            'mode' => 'create',
        ], 'Add Proxy Instance');
    }

    public function store(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        $data = $this->validateInstance(isCreate: true);

        $connectionTest = Database::testConnectionResult($data['host'], (int) $data['port'], $data['username'], $data['password']);
        if (!$connectionTest['ok']) {
            Session::flashInput($_POST);
            $errorMessage = 'Unable to connect to the ProxySQL Admin Interface. ' . $connectionTest['message'];
            if (isset($connectionTest['detail']) && $connectionTest['detail'] !== '') {
                $errorMessage .= ' [' . $connectionTest['detail'] . ']';
            }
            Session::flash('error', $errorMessage);
            redirect('/instances/create');
        }

        try {
            $id = $this->instances->create($data);
            AuditLogger::record('proxy_instance.created', $id, [
                'name' => $data['name'],
                'host' => $data['host'],
                'port' => (int) $data['port'],
            ]);
            Session::flash('success', 'ProxySQL instance added.');
        } catch (Throwable $e) {
            Logger::error('Instance create failed', ['message' => $e->getMessage()]);
            Session::flashInput($_POST);
            Session::flash('error', 'Failed to add ProxySQL instance.');
            redirect('/instances/create');
        }

        redirect('/instances');
    }

    public function edit(): void
    {
        $this->requireAuth();
        $instance = $this->instanceFromRequest();

        $this->render('instances/form', [
            'instance' => $instance,
            'mode' => 'edit',
        ], 'Edit Proxy Instance');
    }

    public function update(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        $id = $this->idFromRequest();
        $data = $this->validateInstance(isCreate: false);
        $existing = $this->instances->find($id, includeSecret: true);
        $testPassword = (string) ($data['password'] !== '' ? $data['password'] : ($existing['password'] ?? ''));

        $connectionTest = Database::testConnectionResult($data['host'], (int) $data['port'], $data['username'], $testPassword);
        if (!$connectionTest['ok']) {
            Session::flashInput($_POST);
            $errorMessage = 'Unable to connect to the ProxySQL Admin Interface with the updated credentials. ' . $connectionTest['message'];
            if (isset($connectionTest['detail']) && $connectionTest['detail'] !== '') {
                $errorMessage .= ' [' . $connectionTest['detail'] . ']';
            }
            Session::flash('error', $errorMessage);
            redirect('/instances/edit?id=' . $id);
        }

        try {
            $this->instances->update($id, $data);
            Database::disconnect($id);
            AuditLogger::record('proxy_instance.updated', $id, [
                'name' => $data['name'],
                'host' => $data['host'],
                'port' => (int) $data['port'],
            ]);
            Session::flash('success', 'ProxySQL instance updated.');
        } catch (Throwable $e) {
            Logger::error('Instance update failed', ['id' => $id, 'message' => $e->getMessage()]);
            Session::flashInput($_POST);
            Session::flash('error', 'Failed to update ProxySQL instance.');
            redirect('/instances/edit?id=' . $id);
        }

        redirect('/instances');
    }

    public function delete(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        $id = $this->idFromRequest();

        try {
            $this->instances->delete($id);
            Database::disconnect($id);
            InstanceContext::clear();
            AuditLogger::record('proxy_instance.deleted', $id);
            Session::flash('success', 'ProxySQL instance deleted.');
        } catch (Throwable $e) {
            Logger::error('Instance delete failed', ['id' => $id, 'message' => $e->getMessage()]);
            Session::flash('error', $e->getMessage());
        }

        redirect('/instances');
    }

    public function switchActive(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        $id = $this->idFromRequest();
        $returnTo = safe_return_path(
            is_string($_POST['return_to'] ?? null) ? $_POST['return_to'] : null
        );

        try {
            InstanceContext::setCurrent($id);
            Database::disconnect();
            $instance = InstanceContext::current();
            AuditLogger::record('proxy_instance.switched', $id);
            Session::flash('success', 'Active instance switched to ' . instance_label($instance) . '.');
        } catch (Throwable $e) {
            Logger::error('Instance switch failed', ['id' => $id, 'message' => $e->getMessage()]);
            Session::flash('error', 'Unable to switch ProxySQL instance.');
        }

        redirect($returnTo);
    }

    public function testActive(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        try {
            $instance = InstanceContext::current();
            $withSecret = (new ProxyInstanceModel())->find((int) $instance['id'], includeSecret: true);
            if ($withSecret === null) {
                throw new RuntimeException('Selected ProxySQL instance was not found.');
            }

            $connectionTest = Database::testConnectionResult(
                (string) $withSecret['host'],
                (int) $withSecret['port'],
                (string) $withSecret['username'],
                (string) ($withSecret['password'] ?? ''),
            );
            if (!$connectionTest['ok']) {
                $message = $connectionTest['message'];
                if (isset($connectionTest['detail']) && $connectionTest['detail'] !== '') {
                    $message .= ' [' . $connectionTest['detail'] . ']';
                }
                throw new RuntimeException($message);
            }

            $dashboard = new DashboardModel();
            $version = $dashboard->getVersion()['variable_value'] ?? 'unknown';
            $uptimeRaw = $dashboard->getUptime()['variable_value'] ?? null;
            $uptime = $uptimeRaw !== null ? format_uptime((int) $uptimeRaw) : 'unknown';

            AuditLogger::record('proxy_instance.connection_tested', (int) $instance['id']);
            Session::flash('success', 'Connected to selected ProxySQL instance. Version: ' . (string) $version . '. Uptime: ' . $uptime . '.');
        } catch (Throwable $e) {
            Logger::error('Instance connection test failed', ['message' => $e->getMessage()]);
            Session::flash('error', ProxySqlError::message($e, 'Connection test failed for the selected ProxySQL instance.'));
        }

        redirect('/dashboard');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateInstance(bool $isCreate): array
    {
        $rules = [
            'name' => 'required|string|max:80',
            'host' => 'required|host',
            'port' => 'required|port',
            'username' => 'required|string|max:128',
            'charset' => 'required|string|max:32',
        ];

        $rules['password'] = $isCreate ? 'required|string|max:128' : 'string|max:128';

        $validator = new Validator();
        $data = $validator->validate($_POST, $rules);

        if ($validator->fails()) {
            Session::flashInput($_POST);
            Session::flash('error', implode(' ', $validator->errors()));
            redirect($isCreate ? '/instances/create' : '/instances/edit?id=' . $this->idFromRequest());
        }

        $data['is_default'] = isset($_POST['is_default']) ? 1 : 0;
        $data['enabled'] = isset($_POST['enabled']) ? 1 : 0;

        if (!$isCreate && !isset($_POST['enabled'])) {
            $data['enabled'] = 0;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function instanceFromRequest(): array
    {
        $id = $this->idFromRequest();
        $instance = $this->instances->find($id);

        if ($instance === null) {
            Session::flash('error', 'ProxySQL instance not found.');
            redirect('/instances');
        }

        return $instance;
    }

    private function idFromRequest(): int
    {
        $id = $_POST['id'] ?? $_GET['id'] ?? null;
        if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) {
            Session::flash('error', 'Invalid ProxySQL instance id.');
            redirect('/instances');
        }

        return (int) $id;
    }
}
