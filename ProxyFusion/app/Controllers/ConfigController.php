<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use App\Helpers\ProxySqlError;
use App\Helpers\Session;
use App\Models\ConfigActionModel;
use App\Models\DashboardModel;
use App\Models\RuntimeDiagnosticsModel;
use InvalidArgumentException;
use Throwable;

/**
 * Runtime/Disk configuration actions controller.
 */
final class ConfigController extends BaseController
{
    private ConfigActionModel $configActions;
    private DashboardModel $dashboard;

    public function __construct()
    {
        $this->configActions = new ConfigActionModel();
        $this->dashboard = new DashboardModel();
    }

    public function index(): void
    {
        $this->requireAuth();

        $runtimeStatus = null;
        $connectionError = null;
        $userDiagnostics = null;

        try {
            $instance = InstanceContext::current();
            $runtimeStatus = $this->dashboard->getRuntimeConfigStatus();
            $userDiagnostics = (new RuntimeDiagnosticsModel())->userDiagnostics();
        } catch (Throwable $e) {
            Logger::error('Config status load failed', ['message' => $e->getMessage()]);
            try {
                $instance = InstanceContext::current();
            } catch (Throwable) {
                $instance = null;
            }

            $connectionError = ProxySqlError::message(
                $e,
                'Unable to load runtime configuration status.',
                is_array($instance) ? $instance : null
            );
        }

        $this->render('config/actions', [
            'actions' => $this->configActions->availableActions(),
            'runtimeStatus' => $runtimeStatus,
            'connectionError' => $connectionError,
            'userDiagnostics' => $userDiagnostics,
        ], 'Configuration Actions');
    }

    public function action(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $action = $_POST['action'] ?? '';

        if (!is_string($action)) {
            Session::flash('error', 'Invalid action.');
            redirect('/config');
        }

        try {
            $this->configActions->execute($action);
            Session::flash('success', 'Configuration action completed successfully.');
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('Config action failed', ['action' => $action, 'message' => $e->getMessage()]);
            Session::flash('error', ProxySqlError::message($e, 'Configuration action failed.'));
        }

        redirect('/config');
    }
}
