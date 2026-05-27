<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\AppDatabase;
use App\Database\Database;
use App\Helpers\Config;
use Throwable;

/**
 * Internal liveness/readiness checks.
 */
final class HealthController
{
    public function show(): void
    {
        $status = 200;
        $healthy = Config::all() !== [];

        try {
            AppDatabase::connection()->query('SELECT 1');
        } catch (Throwable) {
            $healthy = false;
            $status = 503;
        }

        try {
            Database::fetchOne('SELECT 1 AS ok');
        } catch (Throwable) {
            $healthy = false;
            $status = 503;
        }

        json_response([
            'status' => $healthy ? 'ok' : 'unhealthy',
        ], $status);
    }
}
