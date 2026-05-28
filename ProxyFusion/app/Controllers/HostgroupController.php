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
use App\Models\HostgroupModel;
use InvalidArgumentException;
use Throwable;

/**
 * ProxySQL replication hostgroup mapping management.
 */
final class HostgroupController extends BaseController
{
    private HostgroupModel $hostgroups;

    public function __construct()
    {
        $this->hostgroups = new HostgroupModel();
    }

    public function index(): void
    {
        $this->requireAuth();

        try {
            $mappings = $this->hostgroups->all();
        } catch (Throwable $e) {
            Logger::error('Hostgroup list failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Unable to load replication hostgroups.');
            $mappings = [];
        }

        $this->render('hostgroups/index', [
            'hostgroups' => $mappings,
        ], 'Replication Hostgroups');
    }

    public function create(): void
    {
        $this->requireAuth();

        $this->render('hostgroups/form', [
            'mapping' => null,
            'mode' => 'create',
            'hostgroupOptions' => $this->safeHostgroupOptions(),
        ], 'Add Replication Hostgroup');
    }

    public function store(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $data = $this->validateMappingForm(isCreate: true);

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('hostgroups'),
                'Before replication hostgroup create'
            );
            $this->hostgroups->create($data);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_hostgroup.created', (int) $instance['id'], [
                'writer_hostgroup' => (int) $data['writer_hostgroup'],
                'reader_hostgroup' => (int) $data['reader_hostgroup'],
            ]);
            Session::flash('success', 'Replication hostgroup mapping added. Remember to LOAD MYSQL SERVERS TO RUNTIME.');
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            redirect('/hostgroups/create');
        } catch (Throwable $e) {
            Logger::error('Hostgroup create failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to add replication hostgroup mapping.');
            redirect('/hostgroups/create');
        }

        redirect('/hostgroups');
    }

    public function edit(): void
    {
        $this->requireAuth();
        $writerHostgroup = $this->writerHostgroupFromRequest();

        try {
            $mapping = $this->hostgroups->find($writerHostgroup);
        } catch (Throwable $e) {
            Logger::error('Hostgroup lookup failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Unable to load replication hostgroup mapping.');
            redirect('/hostgroups');
        }

        if ($mapping === null) {
            Session::flash('error', 'Replication hostgroup mapping not found.');
            redirect('/hostgroups');
        }

        $this->render('hostgroups/form', [
            'mapping' => $mapping,
            'mode' => 'edit',
            'hostgroupOptions' => $this->safeHostgroupOptions(),
        ], 'Edit Replication Hostgroup');
    }

    public function update(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $writerHostgroup = $this->writerHostgroupFromRequest(usePostHidden: true);
        $data = $this->validateMappingForm(isCreate: false);

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('hostgroups'),
                'Before replication hostgroup update: ' . $writerHostgroup
            );
            $this->hostgroups->update($writerHostgroup, $data);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_hostgroup.updated', (int) $instance['id'], [
                'writer_hostgroup' => $writerHostgroup,
                'reader_hostgroup' => (int) $data['reader_hostgroup'],
            ]);
            Session::flash('success', 'Replication hostgroup mapping updated. Remember to LOAD MYSQL SERVERS TO RUNTIME.');
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            redirect('/hostgroups/edit?writer_hostgroup=' . $writerHostgroup);
        } catch (Throwable $e) {
            Logger::error('Hostgroup update failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to update replication hostgroup mapping.');
            redirect('/hostgroups/edit?writer_hostgroup=' . $writerHostgroup);
        }

        redirect('/hostgroups');
    }

    public function delete(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $writerHostgroup = $this->writerHostgroupFromRequest();

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('hostgroups'),
                'Before replication hostgroup delete: ' . $writerHostgroup
            );
            $this->hostgroups->delete($writerHostgroup);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_hostgroup.deleted', (int) $instance['id'], [
                'writer_hostgroup' => $writerHostgroup,
            ]);
            Session::flash('success', 'Replication hostgroup mapping deleted. Remember to LOAD MYSQL SERVERS TO RUNTIME.');
        } catch (Throwable $e) {
            Logger::error('Hostgroup delete failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to delete replication hostgroup mapping.');
        }

        redirect('/hostgroups');
    }

    private function writerHostgroupFromRequest(bool $usePostHidden = false): int
    {
        $value = $usePostHidden
            ? ($_POST['writer_hostgroup'] ?? null)
            : ($_POST['writer_hostgroup'] ?? $_GET['writer_hostgroup'] ?? null);

        if (!is_scalar($value) || !ctype_digit((string) $value)) {
            Session::flash('error', 'Invalid writer hostgroup.');
            redirect('/hostgroups');
        }

        return (int) $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateMappingForm(bool $isCreate): array
    {
        $rules = [
            'reader_hostgroup' => 'required|integer',
            'comment' => 'string|max:255',
        ];

        if ($isCreate) {
            $rules['writer_hostgroup'] = 'required|integer';
        }

        $validator = new Validator();
        $data = $validator->validate($_POST, $rules);

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            redirect($isCreate ? '/hostgroups/create' : '/hostgroups');
        }

        return $data;
    }

    /**
     * @return array<int, int>
     */
    private function safeHostgroupOptions(): array
    {
        try {
            return $this->hostgroups->hostgroupOptions();
        } catch (Throwable) {
            return [0, 1, 2];
        }
    }
}
