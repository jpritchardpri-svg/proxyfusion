<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLogger;
use App\Helpers\LdapAuth;
use App\Helpers\Logger;
use App\Helpers\Session;
use App\Helpers\Validator;
use App\Models\AppUserModel;
use App\Models\AuthModel;
use App\Models\AuthSettingsModel;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Application settings: local operators and LDAP authentication.
 */
final class SettingsController extends BaseController
{
    private AppUserModel $operators;
    private AuthSettingsModel $authSettings;
    private AuthModel $auth;

    public function __construct()
    {
        $this->operators = new AppUserModel();
        $this->authSettings = new AuthSettingsModel();
        $this->auth = new AuthModel();
    }

    public function index(): void
    {
        $this->requireAuth();

        $tab = $_GET['tab'] ?? 'operators';
        if (!in_array($tab, ['operators', 'authentication'], true)) {
            $tab = 'operators';
        }

        $this->render('settings/index', [
            'tab' => $tab,
            'operators' => $this->operators->all(),
            'authSettings' => $this->authSettings->current(),
            'drivers' => AuthSettingsModel::DRIVERS,
        ], 'Settings');
    }

    public function createOperator(): void
    {
        $this->requireAuth();

        $this->render('settings/operator_form', [
            'operator' => null,
            'mode' => 'create',
        ], 'Add Operator');
    }

    public function storeOperator(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        $data = $this->validateOperatorForm(isCreate: true);

        try {
            $operator = $this->operators->create(
                (string) $data['username'],
                $this->auth->hashPassword((string) $data['password'])
            );
            AuditLogger::record('app_operator.created', null, [
                'username' => $operator['username'],
                'operator_id' => (int) $operator['id'],
            ]);
            Session::flash('success', 'Operator account created.');
        } catch (Throwable $e) {
            Logger::error('Operator create failed', ['message' => $e->getMessage()]);
            Session::flashInput($_POST);
            Session::flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Failed to create operator.');
            redirect('/settings/operators/create');
        }

        redirect('/settings?tab=operators');
    }

    public function editOperator(): void
    {
        $this->requireAuth();

        $operator = $this->operators->find($this->operatorIdParam());
        if ($operator === null) {
            Session::flash('error', 'Operator not found.');
            redirect('/settings?tab=operators');
        }

        $this->render('settings/operator_form', [
            'operator' => $operator,
            'mode' => 'edit',
        ], 'Edit Operator');
    }

    public function updateOperator(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        $id = $this->operatorIdParam();
        $data = $this->validateOperatorForm(isCreate: false);

        try {
            $passwordHash = isset($data['password']) && $data['password'] !== ''
                ? $this->auth->hashPassword((string) $data['password'])
                : null;

            $this->operators->update(
                $id,
                (string) $data['username'],
                $passwordHash,
                !empty($data['enabled'])
            );
            AuditLogger::record('app_operator.updated', null, [
                'operator_id' => $id,
                'username' => $data['username'],
            ]);
            Session::flash('success', 'Operator account updated.');
        } catch (Throwable $e) {
            Logger::error('Operator update failed', ['message' => $e->getMessage()]);
            Session::flashInput($_POST);
            Session::flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Failed to update operator.');
            redirect('/settings/operators/edit?id=' . $id);
        }

        redirect('/settings?tab=operators');
    }

    public function deleteOperator(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        $id = $this->operatorIdParam();
        $currentUser = Session::get('auth_user');
        if (!is_string($currentUser)) {
            Session::flash('error', 'Invalid session.');
            redirect('/settings?tab=operators');
        }

        try {
            $this->operators->delete($id, $currentUser);
            AuditLogger::record('app_operator.deleted', null, ['operator_id' => $id]);
            Session::flash('success', 'Operator account deleted.');
        } catch (Throwable $e) {
            Logger::error('Operator delete failed', ['message' => $e->getMessage()]);
            Session::flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Failed to delete operator.');
        }

        redirect('/settings?tab=operators');
    }

    public function toggleOperator(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        $id = $this->operatorIdParam();
        $enabled = filter_var($_POST['enabled'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $currentUser = Session::get('auth_user');
        if ($enabled === null || !is_string($currentUser)) {
            Session::flash('error', 'Invalid request.');
            redirect('/settings?tab=operators');
        }

        try {
            $this->operators->setEnabled($id, $enabled, $currentUser);
            AuditLogger::record('app_operator.toggled', null, [
                'operator_id' => $id,
                'enabled' => $enabled,
            ]);
            Session::flash('success', 'Operator status updated.');
        } catch (Throwable $e) {
            Logger::error('Operator toggle failed', ['message' => $e->getMessage()]);
            Session::flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Failed to update operator status.');
        }

        redirect('/settings?tab=operators');
    }

    public function saveAuthentication(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();

        try {
            $this->authSettings->save($_POST);
            AuditLogger::record('auth_settings.updated', null, [
                'driver' => $_POST['driver'] ?? null,
            ]);
            Session::flash('success', 'Authentication settings saved.');
        } catch (InvalidArgumentException $e) {
            Session::flashInput($_POST);
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('Auth settings save failed', ['message' => $e->getMessage()]);
            Session::flashInput($_POST);
            Session::flash('error', 'Failed to save authentication settings.');
        }

        redirect('/settings?tab=authentication');
    }

    public function testLdap(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        Session::writeClose();

        $timeout = max(1, min(15, (int) ($_POST['timeout'] ?? 5)));
        set_time_limit($timeout + 5);

        $overrides = [
            'host' => $_POST['host'] ?? '',
            'port' => $_POST['port'] ?? 636,
            'use_ssl' => $_POST['use_ssl'] ?? null,
            'use_starttls' => $_POST['use_starttls'] ?? null,
            'base_dn' => $_POST['base_dn'] ?? '',
            'bind_dn' => $_POST['bind_dn'] ?? '',
            'bind_password' => $_POST['bind_password'] ?? '',
            'require_valid_cert' => $_POST['require_valid_cert'] ?? null,
            'ca_cert' => $_POST['ca_cert'] ?? '',
            'timeout' => $timeout,
        ];

        $result = (new LdapAuth())->testServiceBind($overrides);
        json_response($result, $result['ok'] ? 200 : 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateOperatorForm(bool $isCreate): array
    {
        $rules = [
            'username' => 'required|string|max:64|username',
            'enabled' => 'integer',
        ];

        if ($isCreate) {
            $rules['password'] = 'required|string|min:12|max:128';
        } else {
            $rules['password'] = 'string|max:128';
        }

        $validator = new Validator();
        $data = $validator->validate($_POST, $rules);

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            redirect($isCreate ? '/settings/operators/create' : '/settings/operators/edit?id=' . $this->operatorIdParam());
        }

        $data['enabled'] = isset($_POST['enabled']) ? 1 : 0;

        if (!$isCreate && (!isset($data['password']) || $data['password'] === '')) {
            unset($data['password']);
        }

        return $data;
    }

    private function operatorIdParam(): int
    {
        $id = $_POST['id'] ?? $_GET['id'] ?? 0;
        $id = filter_var($id, FILTER_VALIDATE_INT);

        if ($id === false || $id < 1) {
            Session::flash('error', 'Invalid operator.');
            redirect('/settings?tab=operators');
        }

        return (int) $id;
    }
}
