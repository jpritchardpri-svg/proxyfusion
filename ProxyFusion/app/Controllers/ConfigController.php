<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Logger;
use App\Helpers\Session;
use App\Models\ConfigActionModel;
use App\Models\DashboardModel;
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
        $error = null;

        try {
            $runtimeStatus = $this->dashboard->getRuntimeConfigStatus();
        } catch (Throwable $e) {
            Logger::error('Config status load failed', ['message' => $e->getMessage()]);
            $error = 'Unable to load runtime configuration status.';
        }

        $this->render('config/actions', [
            'actions' => $this->configActions->availableActions(),
            'runtimeStatus' => $runtimeStatus,
            'connectionError' => $error,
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
            Session::flash('error', 'Configuration action failed.');
        }

        redirect('/config');
    }
}
