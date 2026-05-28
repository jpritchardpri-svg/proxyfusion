<?php
/** @var array<string, mixed> $backup */
/** @var array<string, string> $restoreModes */
$payload = $backup['json_payload'];
?>

<div class="page-header page-header--actions">
    <div>
        <h1>View Backup</h1>
        <p class="text-muted"><code><?= e((string) $backup['backup_id']) ?></code></p>
    </div>
    <div class="page-header__actions">
        <a href="<?= url('/backups/compare?backup_id=' . rawurlencode((string) $backup['backup_id'])) ?>" class="btn btn--secondary">Compare</a>
        <a href="<?= url('/backups/download?backup_id=' . rawurlencode((string) $backup['backup_id'])) ?>" class="btn btn--ghost">Download</a>
        <a href="<?= url('/backups') ?>" class="btn btn--ghost">Back</a>
    </div>
</div>

<div class="detail-grid">
    <div class="detail-card">
        <h3>Metadata</h3>
        <dl class="detail-list">
            <dt>Type</dt><dd><?= e(str_replace('_', ' ', (string) $backup['backup_type'])) ?></dd>
            <dt>Created</dt><dd><?= e((string) $backup['created_at']) ?></dd>
            <dt>Created by</dt><dd><?= e((string) ($backup['created_by'] ?? 'system')) ?></dd>
            <dt>ProxySQL version</dt><dd><?= e((string) ($backup['proxysql_version'] ?? 'unknown')) ?></dd>
            <dt>Checksum</dt><dd><code><?= e((string) $backup['checksum']) ?></code></dd>
            <dt>Notes</dt><dd><?= e((string) ($backup['notes'] ?? '')) ?></dd>
        </dl>
    </div>
    <div class="detail-card">
        <h3>Modules</h3>
        <ul class="module-list">
            <?php foreach (($backup['modules'] ?? []) as $module): ?>
                <li>
                    <strong><?= e(\App\Helpers\BackupModule::label($module)) ?></strong>
                    <code><?= e($module) ?></code>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<section class="section">
    <h2>Module Contents</h2>
    <?php foreach (($payload['modules'] ?? []) as $module => $moduleData): ?>
        <div class="backup-module-card">
            <h3><?= e(\App\Helpers\BackupModule::label($module)) ?></h3>
            <?php foreach (($moduleData['tables'] ?? []) as $tableName => $rows): ?>
                <p class="text-muted"><?= e($tableName) ?>: <strong><?= is_array($rows) ? count($rows) : 0 ?></strong> rows</p>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</section>

<section class="section">
    <h2>Restore Options</h2>
    <p class="text-muted">
        Review differences first, then restore using one of the strict modes below.
        Runtime tables are never written directly.
    </p>
    <div class="action-grid">
        <?php foreach ($restoreModes as $mode => $label): ?>
            <div class="action-card">
                <h3><?= e($label) ?></h3>
                <p class="text-muted">
                    <?php if ($mode === \App\Models\ConfigBackupModel::MODE_CONFIG_ONLY): ?>
                        Writes backup data to config tables only.
                    <?php elseif ($mode === \App\Models\ConfigBackupModel::MODE_CONFIG_LOAD_RUNTIME): ?>
                        Restores config tables, then runs LOAD TO RUNTIME and a health check.
                    <?php else: ?>
                        Restores config tables, LOAD TO RUNTIME, health check, then SAVE TO DISK.
                    <?php endif; ?>
                </p>
                <a href="<?= url('/backups/compare?backup_id=' . rawurlencode((string) $backup['backup_id']) . '&restore_mode=' . rawurlencode($mode)) ?>"
                   class="btn btn--<?= $mode === \App\Models\ConfigBackupModel::MODE_CONFIG_LOAD_SAVE ? 'danger' : 'secondary' ?> btn--block">
                    Compare &amp; <?= e($label) ?>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</section>
