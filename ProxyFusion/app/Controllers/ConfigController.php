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
            InstanceContext::current();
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
        $wantsJson = $this->wantsJsonResponse();

        if (!is_string($action)) {
            if ($wantsJson) {
                json_response(['ok' => false, 'message' => 'Invalid action.'], 422);
            }
            Session::flash('error', 'Invalid action.');
            redirect('/config');
        }

        try {
            $result = $this->configActions->execute($action);

            if ($wantsJson) {
                json_response($result);
            }

            Session::flash('success', $result['message']);
        } catch (InvalidArgumentException $e) {
            if ($wantsJson) {
                json_response(['ok' => false, 'message' => $e->getMessage(), 'action' => $action], 422);
            }
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('Config action failed', [
                'action' => $action,
                'message' => $e->getMessage(),
            ]);

            $message = ProxySqlError::message($e, 'Configuration action failed.');

            if ($wantsJson) {
                json_response(['ok' => false, 'message' => $message, 'action' => $action], 422);
            }

            Session::flash('error', $message);
        }

        redirect('/config');
    }

    private function wantsJsonResponse(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        if (is_string($accept) && str_contains($accept, 'application/json')) {
            return true;
        }

        return ($_POST['ajax'] ?? '') === '1';
    }
}
