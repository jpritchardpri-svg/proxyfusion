<?php

declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

/**
 * Simple HTTP router.
 */
final class Router
{
    /** @var array<string, array<string, array{0: class-string, 1: string}>> */
    private array $routes = [
        'GET' => [],
        'POST' => [],
    ];

    /**
     * @param class-string $controller
     */
    public function get(string $path, string $controller, string $method): void
    {
        $this->routes['GET'][$this->normalize($path)] = [$controller, $method];
    }

    /**
     * @param class-string $controller
     */
    public function post(string $path, string $controller, string $method): void
    {
        $this->routes['POST'][$this->normalize($path)] = [$controller, $method];
    }

    public function dispatch(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';

        $basePath = Config::get('app.base_path');
        if (is_string($basePath) && $basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        $path = $this->normalize($path);

        $routes = $this->routes[$method] ?? [];

        if (!isset($routes[$path])) {
            http_response_code(404);
            view('errors/notfound', [
                'pageTitle' => 'Not Found',
                'appName' => Config::get('app.name', 'ProxyFusion'),
            ]);
            return;
        }

        [$controllerClass, $action] = $routes[$path];
        $controller = new $controllerClass();

        if (!method_exists($controller, $action)) {
            throw new RuntimeException("Action {$action} not found on {$controllerClass}.");
        }

        $controller->$action();
    }

    private function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
