<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use App\Helpers\ProxySqlError;
use App\Models\DashboardModel;
use Throwable;

/**
 * Dashboard controller.
 */
final class DashboardController extends BaseController
{
    private DashboardModel $dashboard;

    public function __construct()
    {
        $this->dashboard = new DashboardModel();
    }

    public function index(): void
    {
        $this->requireAuth();

        $overview = null;
        $connectionError = null;
        $sectionErrors = [];

        try {
            $instance = InstanceContext::current();
            $result = $this->dashboard->getOverview();
            $overview = $result['data'];
            $sectionErrors = $result['errors'];

            if ($sectionErrors !== []) {
                $connectionError = 'Some dashboard data could not be loaded from ProxySQL.';
            }
        } catch (Throwable $e) {
            Logger::error('Dashboard load failed', ['message' => $e->getMessage()]);
            try {
                $instance = InstanceContext::current();
            } catch (Throwable) {
                $instance = null;
            }

            $connectionError = ProxySqlError::message(
                $e,
                'Unable to load dashboard data from ProxySQL.',
                is_array($instance) ? $instance : null
            );
        }

        $this->render('dashboard/index', [
            'overview' => $overview,
            'connectionError' => $connectionError,
            'sectionErrors' => $sectionErrors,
        ], 'Dashboard');
    }
}
