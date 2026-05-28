<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLogger;
use App\Helpers\BackupModule;
use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use App\Helpers\PreChangeBackup;
use App\Helpers\Session;
use App\Helpers\Validator;
use App\Models\ServerModel;
use InvalidArgumentException;
use Throwable;

/**
 * ProxySQL backend server management.
 */
final class ServerController extends BaseController
{
    private ServerModel $servers;

    public function __construct()
    {
        $this->servers = new ServerModel();
    }

    public function index(): void
    {
        $this->requireAuth();

        try {
            $serverList = $this->servers->all();
        } catch (Throwable $e) {
            Logger::error('Server list failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Unable to load backend servers.');
            $serverList = [];
        }

        $this->render('servers/index', [
            'servers' => $serverList,
        ], 'Backend Servers');
    }

    public function create(): void
    {
        $this->requireAuth();

        $this->render('servers/form', [
            'server' => null,
            'mode' => 'create',
            'statuses' => ServerModel::allowedStatuses(),
            'hostgroups' => $this->safeHostgroups(),
        ], 'Add Backend Server');
    }

    public function store(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $data = $this->validateServerForm(isCreate: true);

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('servers'),
                'Before ProxySQL server create'
            );
            $this->servers->create($data);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_server.created', (int) $instance['id'], [
                'hostgroup_id' => (int) $data['hostgroup_id'],
                'hostname' => $data['hostname'],
                'port' => (int) $data['port'],
            ]);
            Session::flash('success', 'Backend server added. Remember to LOAD MYSQL SERVERS TO RUNTIME.');
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            redirect('/servers/create');
        } catch (Throwable $e) {
            Logger::error('Server create failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to add backend server.');
            redirect('/servers/create');
        }

        redirect('/servers');
    }

    public function edit(): void
    {
        $this->requireAuth();
        $key = $this->serverKeyFromRequest();

        try {
            $server = $this->servers->find($key['hostgroup_id'], $key['hostname'], $key['port']);
        } catch (Throwable $e) {
            Logger::error('Server lookup failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Unable to load backend server.');
            redirect('/servers');
        }

        if ($server === null) {
            Session::flash('error', 'Backend server not found.');
            redirect('/servers');
        }

        $this->render('servers/form', [
            'server' => $server,
            'mode' => 'edit',
            'statuses' => ServerModel::allowedStatuses(),
            'hostgroups' => $this->safeHostgroups(),
        ], 'Edit Backend Server');
    }

    public function update(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $original = $this->serverKeyFromRequest(useOriginalFields: true);
        $data = $this->validateServerForm(isCreate: false);

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('servers'),
                'Before ProxySQL server update'
            );
            $this->servers->update(
                $original['hostgroup_id'],
                $original['hostname'],
                $original['port'],
                $data
            );
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_server.updated', (int) $instance['id'], [
                'hostgroup_id' => (int) $data['hostgroup_id'],
                'hostname' => $data['hostname'],
                'port' => (int) $data['port'],
            ]);
            Session::flash('success', 'Backend server updated. Remember to LOAD MYSQL SERVERS TO RUNTIME.');
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            redirect($this->editUrl($original));
        } catch (Throwable $e) {
            Logger::error('Server update failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to update backend server.');
            redirect($this->editUrl($original));
        }

        redirect('/servers');
    }

    public function delete(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $key = $this->serverKeyFromRequest();

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('servers'),
                sprintf(
                    'Before ProxySQL server delete: %s:%d (hostgroup %d)',
                    $key['hostname'],
                    $key['port'],
                    $key['hostgroup_id']
                )
            );
            $this->servers->delete($key['hostgroup_id'], $key['hostname'], $key['port']);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_server.deleted', (int) $instance['id'], $key);
            Session::flash('success', 'Backend server deleted. Remember to LOAD MYSQL SERVERS TO RUNTIME.');
        } catch (Throwable $e) {
            Logger::error('Server delete failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to delete backend server.');
        }

        redirect('/servers');
    }

    /**
     * @return array{hostgroup_id: int, hostname: string, port: int}
     */
    private function serverKeyFromRequest(bool $useOriginalFields = false): array
    {
        $prefix = $useOriginalFields ? 'original_' : '';
        $hostgroupId = $_POST[$prefix . 'hostgroup_id'] ?? $_GET[$prefix . 'hostgroup_id'] ?? null;
        $hostname = $_POST[$prefix . 'hostname'] ?? $_GET[$prefix . 'hostname'] ?? null;
        $port = $_POST[$prefix . 'port'] ?? $_GET[$prefix . 'port'] ?? null;

        if (!is_scalar($hostgroupId) || !ctype_digit((string) $hostgroupId)) {
            Session::flash('error', 'Invalid backend server hostgroup.');
            redirect('/servers');
        }
        if (!is_string($hostname) || trim($hostname) === '') {
            Session::flash('error', 'Invalid backend server hostname.');
            redirect('/servers');
        }
        if (!is_scalar($port) || !ctype_digit((string) $port)) {
            Session::flash('error', 'Invalid backend server port.');
            redirect('/servers');
        }

        return [
            'hostgroup_id' => (int) $hostgroupId,
            'hostname' => trim($hostname),
            'port' => (int) $port,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateServerForm(bool $isCreate): array
    {
        $validator = new Validator();
        $data = $validator->validate($_POST, [
            'hostgroup_id' => 'required|integer',
            'hostname' => 'required|host',
            'port' => 'required|port',
            'gtid_port' => 'integer',
            'status' => 'required|string|max:32',
            'weight' => 'required|integer',
            'max_connections' => 'required|integer',
            'max_replication_lag' => 'integer',
            'max_latency_ms' => 'integer',
            'comment' => 'string|max:255',
        ]);

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            redirect($isCreate ? '/servers/create' : $this->editUrl($this->serverKeyFromRequest(useOriginalFields: true)));
        }

        $data['compression'] = isset($_POST['compression']) ? 1 : 0;
        $data['use_ssl'] = isset($_POST['use_ssl']) ? 1 : 0;

        return $data;
    }

    /**
     * @param array{hostgroup_id: int, hostname: string, port: int} $key
     */
    private function editUrl(array $key): string
    {
        return '/servers/edit?' . http_build_query([
            'hostgroup_id' => $key['hostgroup_id'],
            'hostname' => $key['hostname'],
            'port' => $key['port'],
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function safeHostgroups(): array
    {
        try {
            return (new \App\Models\HostgroupModel())->hostgroupOptions();
        } catch (Throwable) {
            return [0, 1, 2];
        }
    }
}
