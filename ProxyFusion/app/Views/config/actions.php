<?php
/** @var array<string, array{label: string, description: string, type: string}> $actions */
/** @var array<string, mixed>|null $runtimeStatus */
/** @var string|null $connectionError */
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
        <p class="text-muted">Compares disk vs runtime table contents for the selected ProxySQL instance.</p>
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

<section class="section">
    <h2>Available Actions</h2>
    <div class="action-grid">
        <?php foreach ($actions as $key => $action): ?>
            <div class="action-card">
                <div class="action-card__header">
                    <span class="badge badge--<?= e($action['type']) ?>"><?= e(strtoupper($action['type'])) ?></span>
                    <h3><?= e($action['label']) ?></h3>
                </div>
                <p class="text-muted"><?= e($action['description']) ?></p>
                <form method="post" action="<?= url('/config/action') ?>" data-confirm="Execute: <?= e($action['label']) ?>?">
                    <?= $csrfField ?>
                    <?= $currentInstanceField ?? '' ?>
                    <input type="hidden" name="action" value="<?= e($key) ?>">
                    <button type="submit" class="btn btn--<?= $action['type'] === 'save' ? 'primary' : 'secondary' ?> btn--block">Execute</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="alert alert--warning">
    <strong>Important:</strong> LOAD actions apply disk configuration to runtime.
    SAVE actions persist runtime configuration to disk. Use with care in production environments.
</div>
