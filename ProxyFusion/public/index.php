<?php

declare(strict_types=1);

/**
 * ProxyFusion front controller.
 *
 * @package ProxyFusion
 */

use App\Controllers\BackupController;
use App\Controllers\AuthController;
use App\Controllers\ConfigController;
use App\Controllers\DashboardController;
use App\Controllers\HealthController;
use App\Controllers\HostgroupController;
use App\Controllers\InstanceController;
use App\Controllers\ServerController;
use App\Controllers\SettingsController;
use App\Controllers\SetupController;
use App\Controllers\UserController;
use App\Helpers\Router;

define('PROXYFUSION_ROOT', dirname(__DIR__));
define('PROXYFUSION_START', microtime(true));

require PROXYFUSION_ROOT . '/app/bootstrap.php';

$router = new Router();

$router->get('/login', AuthController::class, 'loginForm');
$router->post('/login', AuthController::class, 'login');
$router->post('/logout', AuthController::class, 'logout');

$router->get('/health', HealthController::class, 'show');

$router->get('/setup', SetupController::class, 'index');
$router->post('/setup', SetupController::class, 'save');
$router->post('/setup/test-connection', SetupController::class, 'testConnection');

$router->get('/', DashboardController::class, 'index');
$router->get('/dashboard', DashboardController::class, 'index');

$router->get('/instances', InstanceController::class, 'index');
$router->get('/instances/create', InstanceController::class, 'create');
$router->post('/instances/create', InstanceController::class, 'store');
$router->get('/instances/edit', InstanceController::class, 'edit');
$router->post('/instances/edit', InstanceController::class, 'update');
$router->post('/instances/delete', InstanceController::class, 'delete');
$router->post('/instances/switch', InstanceController::class, 'switchActive');
$router->post('/instances/test', InstanceController::class, 'testActive');

$router->get('/users', UserController::class, 'index');
$router->get('/users/create', UserController::class, 'create');
$router->post('/users/create', UserController::class, 'store');
$router->get('/users/edit', UserController::class, 'edit');
$router->post('/users/edit', UserController::class, 'update');
$router->post('/users/delete', UserController::class, 'delete');
$router->post('/users/toggle', UserController::class, 'toggle');

$router->get('/servers', ServerController::class, 'index');
$router->get('/servers/create', ServerController::class, 'create');
$router->post('/servers/create', ServerController::class, 'store');
$router->get('/servers/edit', ServerController::class, 'edit');
$router->post('/servers/edit', ServerController::class, 'update');
$router->post('/servers/delete', ServerController::class, 'delete');

$router->get('/hostgroups', HostgroupController::class, 'index');
$router->get('/hostgroups/create', HostgroupController::class, 'create');
$router->post('/hostgroups/create', HostgroupController::class, 'store');
$router->get('/hostgroups/edit', HostgroupController::class, 'edit');
$router->post('/hostgroups/edit', HostgroupController::class, 'update');
$router->post('/hostgroups/delete', HostgroupController::class, 'delete');

$router->get('/config', ConfigController::class, 'index');
$router->post('/config/action', ConfigController::class, 'action');

$router->get('/backups', BackupController::class, 'index');
$router->post('/backups/create', BackupController::class, 'create');
$router->get('/backups/view', BackupController::class, 'view');
$router->get('/backups/compare', BackupController::class, 'compare');
$router->get('/backups/download', BackupController::class, 'download');
$router->post('/backups/upload', BackupController::class, 'upload');
$router->post('/backups/restore', BackupController::class, 'restore');

$router->get('/settings', SettingsController::class, 'index');
$router->get('/settings/operators/create', SettingsController::class, 'createOperator');
$router->post('/settings/operators/create', SettingsController::class, 'storeOperator');
$router->get('/settings/operators/edit', SettingsController::class, 'editOperator');
$router->post('/settings/operators/edit', SettingsController::class, 'updateOperator');
$router->post('/settings/operators/delete', SettingsController::class, 'deleteOperator');
$router->post('/settings/operators/toggle', SettingsController::class, 'toggleOperator');
$router->post('/settings/authentication', SettingsController::class, 'saveAuthentication');
$router->post('/settings/authentication/test', SettingsController::class, 'testLdap');

$router->dispatch();
