<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Logger;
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

        $error = null;
        $overview = null;

        try {
            $overview = $this->dashboard->getOverview();
        } catch (Throwable $e) {
            Logger::error('Dashboard load failed', ['message' => $e->getMessage()]);
            $error = 'Unable to load dashboard data from ProxySQL.';
        }

        $this->render('dashboard/index', [
            'overview' => $overview,
            'connectionError' => $error,
        ], 'Dashboard');
    }
}
