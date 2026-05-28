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
use App\Models\RuntimeDiagnosticsModel;
use App\Models\UserModel;
use Throwable;

/**
 * ProxySQL user management controller.
 */
final class UserController extends BaseController
{
    private UserModel $users;

    public function __construct()
    {
        $this->users = new UserModel();
    }

    public function index(): void
    {
        $this->requireAuth();

        try {
            $userList = $this->users->all();
            $hostgroups = $this->users->hostgroupOptions();
            $userDiagnostics = (new RuntimeDiagnosticsModel())->userDiagnostics();
        } catch (Throwable $e) {
            Logger::error('User list failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Unable to load ProxySQL users.');
            $userList = [];
            $hostgroups = [0];
            $userDiagnostics = null;
        }

        $this->render('users/index', [
            'users' => $userList,
            'hostgroups' => $hostgroups,
            'userDiagnostics' => $userDiagnostics,
        ], 'User Management');
    }

    public function create(): void
    {
        $this->requireAuth();

        $this->render('users/form', [
            'user' => null,
            'hostgroups' => $this->safeHostgroups(),
            'mode' => 'create',
        ], 'Add User');
    }

    public function store(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $data = $this->validateUserForm(isCreate: true);

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('users'),
                'Before ProxySQL user create'
            );
            $this->users->create($data);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_user.created', (int) $instance['id'], ['username' => $data['username'] ?? null]);
            Session::flash('success', 'User created. Remember to LOAD MYSQL USERS TO RUNTIME.');
        } catch (Throwable $e) {
            Logger::error('User create failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to create user. The username may already exist.');
            redirect('/users/create');
        }

        redirect('/users');
    }

    public function edit(): void
    {
        $this->requireAuth();

        $username = $this->getUsernameParam();

        try {
            $user = $this->users->find($username);
        } catch (Throwable $e) {
            Logger::error('User lookup failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Unable to load user.');
            redirect('/users');
        }

        if ($user === null) {
            Session::flash('error', 'User not found.');
            redirect('/users');
        }

        $this->render('users/form', [
            'user' => $user,
            'hostgroups' => $this->safeHostgroups(),
            'mode' => 'edit',
        ], 'Edit User');
    }

    public function update(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $username = $this->getUsernameParam();
        $data = $this->validateUserForm(isCreate: false, fixedUsername: $username);

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('users'),
                'Before ProxySQL user update: ' . $username
            );
            $this->users->update($username, $data);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_user.updated', (int) $instance['id'], ['username' => $username]);
            Session::flash('success', 'User updated. Remember to LOAD MYSQL USERS TO RUNTIME.');
        } catch (Throwable $e) {
            Logger::error('User update failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to update user.');
            redirect('/users/edit?username=' . rawurlencode($username));
        }

        redirect('/users');
    }

    public function delete(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $username = $this->getUsernameParam();

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('users'),
                'Before ProxySQL user delete: ' . $username
            );
            $this->users->delete($username);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_user.deleted', (int) $instance['id'], ['username' => $username]);
            Session::flash('success', 'User deleted. Remember to LOAD MYSQL USERS TO RUNTIME.');
        } catch (Throwable $e) {
            Logger::error('User delete failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to delete user.');
        }

        redirect('/users');
    }

    public function toggle(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $username = $this->getUsernameParam();
        $active = filter_var($_POST['active'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($active === null) {
            Session::flash('error', 'Invalid active state.');
            redirect('/users');
        }

        try {
            PreChangeBackup::create(
                BackupModule::modulesForMutation('users'),
                'Before ProxySQL user toggle: ' . $username
            );
            $this->users->setActive($username, $active);
            $instance = InstanceContext::current();
            AuditLogger::record('proxysql_user.toggled', (int) $instance['id'], [
                'username' => $username,
                'active' => $active,
            ]);
            Session::flash('success', 'User status updated. Remember to LOAD MYSQL USERS TO RUNTIME.');
        } catch (Throwable $e) {
            Logger::error('User toggle failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Failed to update user status.');
        }

        redirect('/users');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateUserForm(bool $isCreate, ?string $fixedUsername = null): array
    {
        $rules = [
            'default_hostgroup' => 'required|integer',
            'default_schema' => 'string|max:64',
            'max_connections' => 'required|integer',
        ];

        if ($isCreate) {
            $rules['username'] = 'required|string|max:64|username';
            $rules['password'] = 'required|string|min:1|max:128';
        } else {
            $rules['password'] = 'string|max:128';
        }

        $validator = new Validator();
        $data = $validator->validate($_POST, $rules);

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            redirect($isCreate ? '/users/create' : '/users/edit?username=' . rawurlencode((string) $fixedUsername));
        }

        if ($fixedUsername !== null) {
            $data['username'] = $fixedUsername;
        }

        if ((int) $data['max_connections'] < 1) {
            Session::flash('error', 'Max connections must be at least 1.');
            redirect($isCreate ? '/users/create' : '/users/edit?username=' . rawurlencode((string) $fixedUsername));
        }

        if ((int) $data['default_hostgroup'] < 0) {
            Session::flash('error', 'Default hostgroup must be zero or greater.');
            redirect($isCreate ? '/users/create' : '/users/edit?username=' . rawurlencode((string) $fixedUsername));
        }

        $data['active'] = $this->checkboxValue('active');
        $data['use_ssl'] = $this->checkboxValue('use_ssl');
        $data['schema_locked'] = $this->checkboxValue('schema_locked');
        $data['transaction_persistent'] = $this->checkboxValue('transaction_persistent');
        $data['fast_forward'] = $this->checkboxValue('fast_forward');
        $data['backend'] = $this->checkboxValue('backend');
        $data['frontend'] = $this->checkboxValue('frontend');

        if ($data['frontend'] === 0 && $data['backend'] === 0) {
            Session::flash('error', 'User must be enabled for frontend connections, backend connections, or both.');
            redirect($isCreate ? '/users/create' : '/users/edit?username=' . rawurlencode((string) $fixedUsername));
        }

        if (!$isCreate && (!isset($data['password']) || $data['password'] === '')) {
            unset($data['password']);
        }

        return $data;
    }

    private function checkboxValue(string $name): int
    {
        return isset($_POST[$name]) ? 1 : 0;
    }

    private function getUsernameParam(): string
    {
        $username = $_POST['username'] ?? $_GET['username'] ?? '';

        if (!is_string($username) || !preg_match('/^[a-zA-Z0-9_.-]{1,64}$/', $username)) {
            Session::flash('error', 'Invalid username.');
            redirect('/users');
        }

        return $username;
    }

    /**
     * @return array<int, int>
     */
    private function safeHostgroups(): array
    {
        try {
            return $this->users->hostgroupOptions();
        } catch (Throwable) {
            return [0];
        }
    }
}
