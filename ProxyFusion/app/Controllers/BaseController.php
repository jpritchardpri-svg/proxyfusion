<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Config;
use App\Helpers\Csrf;
use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use App\Helpers\Session;
use Throwable;

/**
 * Base controller with auth and view helpers.
 */
abstract class BaseController
{
    /**
     * @param array<string, mixed> $data
     */
    protected function render(string $view, array $data = [], string $title = ''): void
    {
        $currentInstance = null;
        $availableInstances = [];

        if (Session::get('auth_user')) {
            try {
                $currentInstance = InstanceContext::current();
                $availableInstances = InstanceContext::available();
            } catch (Throwable $e) {
                Logger::warning('Unable to resolve active ProxySQL instance', ['message' => $e->getMessage()]);
            }
        }

        $currentInstanceLabel = is_array($currentInstance) ? instance_label($currentInstance) : null;
        $resolvedTitle = $title;
        if ($title !== '' && $currentInstanceLabel !== null) {
            $resolvedTitle = $title . ' · ' . $currentInstanceLabel;
        }

        view($view, array_merge([
            'pageTitle' => $title,
            'documentTitle' => $resolvedTitle,
            'currentInstanceLabel' => $currentInstanceLabel,
            'requestReturnPath' => current_request_path(),
            'appName' => Config::get('app.name', 'ProxyFusion'),
            'csrfField' => Csrf::field(),
            'csrfToken' => Csrf::token(),
            'currentUser' => Session::get('auth_user'),
            'currentInstance' => $currentInstance,
            'availableInstances' => $availableInstances,
            'currentInstanceField' => $currentInstance !== null
                ? '<input type="hidden" name="expected_instance_id" value="' . (int) $currentInstance['id'] . '">'
                : '',
            'flashSuccess' => Session::getFlash('success'),
            'flashError' => Session::getFlash('error'),
        ], $data));
    }

    protected function requireAuth(): void
    {
        if (!Config::isInstalled()) {
            redirect('/setup');
        }

        if (!Session::get('auth_user')) {
            redirect('/login');
        }
    }

    protected function requireGuest(): void
    {
        if (!Config::isInstalled()) {
            redirect('/setup');
        }

        if (Session::get('auth_user')) {
            redirect('/dashboard');
        }
    }

    protected function verifyCsrf(): void
    {
        Csrf::verifyRequest();
    }

    protected function verifyActiveInstance(): void
    {
        $expected = $_POST['expected_instance_id'] ?? null;
        if (!is_scalar($expected) || !ctype_digit((string) $expected)) {
            Session::flash('error', 'Missing active ProxySQL instance confirmation. Please retry from the current page.');
            redirect('/dashboard');
        }

        $current = InstanceContext::current();
        if ((int) $expected !== (int) $current['id']) {
            Session::flash('error', 'Active ProxySQL instance changed before this action was submitted. No changes were made.');
            redirect('/dashboard');
        }
    }
}
