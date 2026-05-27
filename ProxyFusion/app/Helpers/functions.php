<?php

declare(strict_types=1);

/**
 * Global helper functions.
 */

use App\Helpers\Config;

/**
 * Escape output for HTML contexts.
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Redirect to a path.
 */
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Build a URL path with optional application base path prefix.
 */
function url(string $path): string
{
    $base = Config::get('app.base_path', '');
    if (!is_string($base)) {
        $base = '';
    }

    if ($path === '' || $path === '/') {
        return $base === '' ? '/' : $base . '/';
    }

    return $base . (str_starts_with($path, '/') ? $path : '/' . $path);
}

/**
 * Detect whether the current request is served over HTTPS.
 */
function is_request_secure(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }

    $trustedProxies = Config::get('security.trusted_proxies', []);
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';

    if (is_array($trustedProxies) && is_string($remoteAddress) && in_array($remoteAddress, $trustedProxies, true)) {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';

        return is_string($forwarded) && strtolower($forwarded) === 'https';
    }

    return false;
}

/**
 * Render a view with layout.
 *
 * @param array<string, mixed> $data
 */
function view(string $template, array $data = []): void
{
    extract($data, EXTR_SKIP);

    $viewPath = PROXYFUSION_ROOT . '/app/Views/' . $template . '.php';
    if (!is_file($viewPath)) {
        throw new RuntimeException("View not found: {$template}");
    }

    ob_start();
    require $viewPath;
    $content = ob_get_clean();

    require PROXYFUSION_ROOT . '/app/Views/layout.php';
}

/**
 * Return JSON response.
 *
 * @param array<string, mixed> $data
 */
function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Format ProxySQL uptime seconds into human-readable string.
 */
function format_uptime(int $seconds): string
{
    if ($seconds < 60) {
        return "{$seconds}s";
    }

    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);

    $parts = [];
    if ($days > 0) {
        $parts[] = "{$days}d";
    }
    if ($hours > 0) {
        $parts[] = "{$hours}h";
    }
    if ($minutes > 0) {
        $parts[] = "{$minutes}m";
    }

    return implode(' ', $parts) ?: '0m';
}

/**
 * Render a status badge HTML snippet.
 */
function status_badge(string $label, string $type = 'neutral'): string
{
    return '<span class="badge badge--' . e($type) . '">' . e($label) . '</span>';
}

/**
 * Map ProxySQL server status to badge class.
 */
function server_status_class(string $status): string
{
    return match (strtoupper(trim($status))) {
        'ONLINE' => 'online',
        'SHUNNED', 'OFFLINE_SOFT', 'OFFLINE_HARD', 'OFFLINE' => 'offline',
        'UNKNOWN', 'NO DATA' => 'neutral',
        default => 'warning',
    };
}

/**
 * Plain-text label for a mysql_users active flag (configuration, not live connectivity).
 */
function user_connection_setting_label(bool $active): string
{
    return $active ? 'Enabled' : 'Disabled';
}

/**
 * Live frontend user connectivity based on stats_mysql_users connection counts.
 *
 * @return array{label: string, type: string}
 */
function user_live_status(bool $active, int $connections): array
{
    if (!$active) {
        return ['label' => 'Disabled', 'type' => 'offline'];
    }

    if ($connections > 0) {
        return ['label' => 'Connected', 'type' => 'online'];
    }

    return ['label' => 'Idle', 'type' => 'neutral'];
}

/**
 * Badge for disk vs runtime configuration sync state.
 */
function config_sync_badge(bool $synced): string
{
    return status_badge($synced ? 'Synced' : 'Out of sync', $synced ? 'neutral' : 'warning');
}

/**
 * Truncate a string for display.
 */
function truncate(string $value, int $length = 100): string
{
    if (mb_strlen($value) <= $length) {
        return $value;
    }

    return mb_substr($value, 0, $length - 1) . '…';
}

/**
 * @param array<string, mixed>|null $instance
 */
function instance_label(?array $instance): string
{
    if ($instance === null) {
        return 'Unknown instance';
    }

    return sprintf(
        '%s (%s:%d)',
        (string) ($instance['name'] ?? 'Instance'),
        (string) ($instance['host'] ?? 'unknown'),
        (int) ($instance['port'] ?? 0)
    );
}

/**
 * Current app-relative request path for post-action redirects.
 */
function current_request_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return '/dashboard';
    }

    $base = Config::get('app.base_path', '');
    if (is_string($base) && $base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base)) ?: '/';
    }

    if ($path === '/instances/switch') {
        return '/dashboard';
    }

    return $path;
}

/**
 * Restrict return paths to same-application relative URLs.
 */
function safe_return_path(?string $path): string
{
    if (!is_string($path) || $path === '' || !str_starts_with($path, '/')) {
        return '/dashboard';
    }

    if (str_starts_with($path, '//') || str_contains($path, '://') || str_contains($path, '..')) {
        return '/dashboard';
    }

    $base = Config::get('app.base_path', '');
    if (is_string($base) && $base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base)) ?: '/';
    }

    if ($path === '/instances/switch') {
        return '/dashboard';
    }

    return $path;
}
