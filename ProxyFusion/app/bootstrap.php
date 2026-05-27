<?php

declare(strict_types=1);

/**
 * Application bootstrap.
 *
 * @package ProxyFusion
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = PROXYFUSION_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

require PROXYFUSION_ROOT . '/app/Helpers/functions.php';

$configPath = PROXYFUSION_ROOT . '/config/config.php';
if (is_file($configPath)) {
    /** @var array<string, mixed> $config */
    $config = require $configPath;
    App\Helpers\Config::load($config);
}

try {
    App\Database\AppDatabase::migrate();

    if (App\Helpers\Config::isInstalled()) {
        $currentConfig = App\Helpers\Config::all();
        $hasKey = is_string(App\Helpers\Config::get('security.encryption_key')) && App\Helpers\Config::get('security.encryption_key') !== '';

        if (!$hasKey) {
            $currentConfig['security']['encryption_key'] = App\Helpers\Crypto::generateKey();
            App\Helpers\Config::save($currentConfig);
        }

        $legacyHost = App\Helpers\Config::get('proxysql.host');
        $legacyUser = App\Helpers\Config::get('proxysql.username');
        $legacyPassword = App\Helpers\Config::get('proxysql.password');

        if (
            (new App\Models\ProxyInstanceModel())->countInstances() === 0
            && is_string($legacyHost)
            && is_string($legacyUser)
            && is_string($legacyPassword)
            && $legacyPassword !== ''
        ) {
            (new App\Models\ProxyInstanceModel())->create([
                'name' => 'Default',
                'host' => $legacyHost,
                'port' => (int) App\Helpers\Config::get('proxysql.port', 6032),
                'username' => $legacyUser,
                'password' => $legacyPassword,
                'charset' => App\Helpers\Config::get('proxysql.charset', 'utf8mb4'),
                'is_default' => 1,
                'enabled' => 1,
            ]);
        }
    }
} catch (Throwable $e) {
    App\Helpers\Logger::error('Application database migration failed', [
        'message' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
    ]);
}

App\Helpers\Session::start();

set_exception_handler(static function (Throwable $e): void {
    App\Helpers\Logger::error('Uncaught exception: ' . $e->getMessage(), [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString(),
    ]);

    if ($e instanceof App\Helpers\CsrfException) {
        http_response_code(403);
        view('errors/forbidden', [
            'pageTitle' => 'Forbidden',
            'appName' => App\Helpers\Config::get('app.name', 'ProxyFusion'),
            'message' => 'Invalid or expired security token. Please go back and try again.',
        ]);
        return;
    }

    http_response_code(500);

    if (App\Helpers\Config::get('app.debug', false)) {
        echo '<h1>Application Error</h1><pre>' . e($e->getMessage()) . '</pre>';
        return;
    }

    view('errors/server', [
        'pageTitle' => 'Error',
        'appName' => App\Helpers\Config::get('app.name', 'ProxyFusion'),
    ]);
});

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

register_shutdown_function(static function (): void {
    $error = error_get_last();
    if ($error === null) {
        return;
    }

    if (!in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }

    App\Helpers\Logger::error('Fatal PHP error', [
        'message' => $error['message'],
        'file' => $error['file'],
        'line' => $error['line'],
    ]);
});
