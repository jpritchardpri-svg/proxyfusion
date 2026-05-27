<?php
/** @var array<string, array{label: string, description: string, type: string, confirm: string}> $actions */
/** @var array<string, mixed>|null $runtimeStatus */
/** @var string|null $connectionError */
/** @var array<string, mixed>|null $userDiagnostics */

$groupedActions = [
    'Load / Save' => ['load_mysql_users', 'save_mysql_users', 'load_mysql_servers', 'save_mysql_servers', 'load_mysql_query_rules', 'save_mysql_query_rules'],
    'Reload Runtime From Disk' => ['reload_mysql_users_runtime', 'reload_mysql_servers_runtime', 'reload_mysql_query_rules_runtime', 'reload_all_runtime_from_disk'],
];
?>

<div class="page-header">
    <h1>Configuration Actions</h1>
    <p class="text-muted">
        Load configuration to runtime or persist runtime changes to disk
        <?php if (!empty($currentInstance) && is_array($currentInstance)): ?>
            for <strong><?= e((string) $currentInstance['name']) ?></strong>
            (<?= e((string) $currentInstance['host']) ?>:<?= (int) $currentInstance['port'] ?>)
        <?php endif; ?>
    </p>
</div>

<?php if ($connectionError !== null): ?>
    <?php
    $sectionErrors = [];
    require PROXYFUSION_ROOT . '/app/Views/partials/proxysql_connection_error.php';
    ?>
<?php endif; ?>

<?php if (is_array($userDiagnostics) && !empty($userDiagnostics['drift_detected'])): ?>
    <div class="alert alert--danger">
        <strong>Runtime user drift detected.</strong>
        Disk rows: <strong><?= (int) ($userDiagnostics['disk_count'] ?? 0) ?></strong>,
        runtime rows: <strong><?= (int) ($userDiagnostics['runtime_count'] ?? 0) ?></strong>.
        <?php if (($userDiagnostics['duplicate_usernames'] ?? []) !== []): ?>
            Duplicate entries:
            <strong><?= e(implode(', ', $userDiagnostics['duplicate_usernames'])) ?></strong>.
        <?php endif; ?>
        <?php if (($userDiagnostics['extra_runtime_usernames'] ?? []) !== []): ?>
            Runtime-only entries:
            <strong><?= e(implode(', ', $userDiagnostics['extra_runtime_usernames'])) ?></strong>.
        <?php endif; ?>
        <?php if (($userDiagnostics['missing_runtime_usernames'] ?? []) !== []): ?>
            Not loaded to runtime:
            <strong><?= e(implode(', ', $userDiagnostics['missing_runtime_usernames'])) ?></strong>.
        <?php endif; ?>
        Use <strong>LOAD MYSQL USERS TO RUNTIME</strong> or <strong>RELOAD MYSQL USERS RUNTIME FROM DISK</strong> on this page.
    </div>
<?php endif; ?>

<?php if ($runtimeStatus !== null): ?>
    <?php $unsaved = array_filter($runtimeStatus, static fn (array $status): bool => empty($status['synced'])); ?>
    <?php if ($unsaved !== []): ?>
        <div class="alert alert--danger">
            <strong>UNSAVED CHANGES PRESENT.</strong>
            Disk and runtime ProxySQL configuration differ for:
            <?= e(implode(', ', array_map(static fn (string $key): string => match ($key) {
                'users' => 'MySQL Users',
                'servers' => 'MySQL Servers',
                'query_rules' => 'Query Rules',
                default => $key,
            }, array_keys($unsaved)))) ?>.
        </div>
    <?php endif; ?>

    <section class="section">
        <h2>Current Status</h2>
        <p class="text-muted">Compares disk vs runtime table contents for the selected ProxySQL instance. User rows are matched by username, frontend, and backend flags.</p>
        <div class="sync-grid">
            <?php foreach (['users' => 'MySQL Users', 'servers' => 'MySQL Servers', 'query_rules' => 'Query Rules'] as $key => $label): ?>
                <?php $status = $runtimeStatus[$key] ?? ['disk' => 0, 'runtime' => 0, 'synced' => false]; ?>
                <div class="sync-card">
                    <h3><?= e($label) ?></h3>
                    <div class="sync-card__counts">
                        <span>Disk: <strong><?= (int) $status['disk'] ?></strong></span>
                        <span>Runtime: <strong><?= (int) $status['runtime'] ?></strong></span>
                    </div>
                    <?= status_badge($status['synced'] ? 'Synced' : 'Out of sync', $status['synced'] ? 'online' : 'warning') ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php foreach ($groupedActions as $groupLabel => $actionKeys): ?>
    <section class="section">
        <h2><?= e($groupLabel) ?></h2>
        <?php if ($groupLabel === 'Reload Runtime From Disk'): ?>
            <p class="text-muted">
                These actions run the matching <code>LOAD … FROM DISK</code> command, then <code>LOAD … TO RUNTIME</code>.
                Save in-memory changes to disk first if you want them included in the reload.
            </p>
        <?php endif; ?>
        <div class="action-grid">
            <?php foreach ($actionKeys as $key): ?>
                <?php $action = $actions[$key] ?? null; ?>
                <?php if ($action === null) { continue; } ?>
                <div class="action-card">
                    <div class="action-card__header">
                        <span class="badge badge--<?= e($action['type']) ?>"><?= e(strtoupper($action['type'])) ?></span>
                        <h3><?= e($action['label']) ?></h3>
                    </div>
                    <p class="text-muted"><?= e($action['description']) ?></p>
                    <form method="post" action="<?= url('/config/action') ?>" data-confirm="<?= e($action['confirm']) ?>" data-config-action>
                        <?= $csrfField ?>
                        <?= $currentInstanceField ?? '' ?>
                        <input type="hidden" name="action" value="<?= e($key) ?>">
                        <button type="submit" class="btn btn--<?= $action['type'] === 'reload' ? 'danger' : ($action['type'] === 'save' ? 'primary' : 'secondary') ?> btn--block">Execute</button>
                        <div class="config-action-result" hidden aria-live="polite"></div>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

<div class="alert alert--warning">
    <strong>Important:</strong> LOAD merges memory into runtime. SAVE persists memory to disk.
    Reload-from-disk runs FROM DISK then TO RUNTIME and may overwrite unsaved in-memory changes.
    Application logs are written to the configured path (default <code>/opt/proxyfusion/storage/logs/app.log</code>).
</div>
