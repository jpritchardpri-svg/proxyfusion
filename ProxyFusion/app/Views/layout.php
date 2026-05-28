<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($documentTitle ?? $pageTitle ?? 'ProxyFusion') ?> — <?= e($appName ?? 'ProxyFusion') ?></title>
    <link rel="icon" href="<?= url('/favicon.svg') ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= url('/assets/css/app.css') ?>">
</head>
<body>
<?php if (!empty($currentUser)): ?>
<header class="topbar">
    <div class="topbar__brand">
        <span class="topbar__logo">⚡</span>
        <span class="topbar__title"><?= e($appName ?? 'ProxyFusion') ?></span>
    </div>
    <nav class="topbar__nav">
        <?php $uri = $_SERVER['REQUEST_URI'] ?? '/'; ?>
        <a href="<?= url('/dashboard') ?>" class="nav-link<?= str_contains($uri, 'dashboard') || $uri === url('/') ? ' nav-link--active' : '' ?>">Dashboard</a>
        <a href="<?= url('/instances') ?>" class="nav-link<?= str_contains($uri, '/instances') ? ' nav-link--active' : '' ?>">Instances</a>
        <a href="<?= url('/users') ?>" class="nav-link<?= str_contains($uri, '/users') && !str_contains($uri, '/settings') ? ' nav-link--active' : '' ?>">Users</a>
        <a href="<?= url('/servers') ?>" class="nav-link<?= str_contains($uri, '/servers') ? ' nav-link--active' : '' ?>">Servers</a>
        <a href="<?= url('/hostgroups') ?>" class="nav-link<?= str_contains($uri, '/hostgroups') ? ' nav-link--active' : '' ?>">Hostgroups</a>
        <a href="<?= url('/config') ?>" class="nav-link<?= str_contains($uri, '/config') ? ' nav-link--active' : '' ?>">Config</a>
        <a href="<?= url('/backups') ?>" class="nav-link<?= str_contains($uri, '/backups') ? ' nav-link--active' : '' ?>">Backups</a>
        <a href="<?= url('/settings') ?>" class="nav-link<?= str_contains($uri, '/settings') ? ' nav-link--active' : '' ?>">Settings</a>
    </nav>
    <div class="topbar__user">
        <?php if (!empty($currentInstance) && is_array($currentInstance)): ?>
            <form method="post" action="<?= url('/instances/switch') ?>" class="inline-form instance-switcher" id="instance-switcher-form">
                <?= $csrfField ?? '' ?>
                <input type="hidden" name="return_to" value="<?= e($requestReturnPath ?? '/dashboard') ?>">
                <label class="sr-only" for="active-instance">Active ProxySQL instance</label>
                <span class="instance-switcher__label">Instance</span>
                <select id="active-instance" name="id" data-instance-switcher>
                    <?php foreach (($availableInstances ?? []) as $instance): ?>
                        <option value="<?= (int) $instance['id'] ?>" <?= (int) $instance['id'] === (int) $currentInstance['id'] ? 'selected' : '' ?>>
                            <?= e((string) $instance['name']) ?> (<?= e((string) $instance['host']) ?>:<?= (int) $instance['port'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
        <span class="user-badge"><?= e((string) $currentUser) ?></span>
        <form method="post" action="<?= url('/logout') ?>" class="inline-form">
            <?= $csrfField ?? '' ?>
            <button type="submit" class="btn btn--ghost btn--sm">Logout</button>
        </form>
    </div>
</header>
<?php endif; ?>

<main class="main<?= empty($currentUser) ? ' main--centered' : '' ?>">
    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert--success" role="alert"><?= e((string) $flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="alert alert--error" role="alert"><?= e((string) $flashError) ?></div>
    <?php endif; ?>

    <?= $content ?? '' ?>
</main>

<footer class="footer">
    <span>ProxyFusion — ProxySQL Administration</span>
    <?php if (!empty($currentInstanceLabel)): ?>
        <span class="footer__instance"><?= e((string) $currentInstanceLabel) ?></span>
    <?php endif; ?>
</footer>

<script src="<?= url('/assets/js/app.js') ?>" defer></script>
</body>
</html>
