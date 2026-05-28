<?php
/** @var array<string, mixed> $backup */
/** @var array<string, mixed> $comparison */
/** @var array<string, string> $restoreModes */
$selectedMode = is_string($_GET['restore_mode'] ?? null) ? (string) $_GET['restore_mode'] : \App\Models\ConfigBackupModel::MODE_CONFIG_LOAD_RUNTIME;
if (!array_key_exists($selectedMode, $restoreModes)) {
    $selectedMode = \App\Models\ConfigBackupModel::MODE_CONFIG_LOAD_RUNTIME;
}
?>

<div class="page-header page-header--actions">
    <div>
        <h1>Compare Backup</h1>
        <p class="text-muted">
            Diff for <code><?= e((string) $backup['backup_id']) ?></code>
            against the current config tables on the active instance.
        </p>
    </div>
    <div class="page-header__actions">
        <a href="<?= url('/backups/view?backup_id=' . rawurlencode((string) $backup['backup_id'])) ?>" class="btn btn--ghost">View Backup</a>
        <a href="<?= url('/backups') ?>" class="btn btn--ghost">Back</a>
    </div>
</div>

<?php if (empty($comparison['has_changes'])): ?>
    <div class="alert alert--success">
        Current configuration matches this backup for all included modules.
    </div>
<?php else: ?>
    <div class="alert alert--warning">
        Differences detected. Review the changes below before restoring.
    </div>
<?php endif; ?>

<?php foreach (($comparison['diff'] ?? []) as $module => $moduleDiff): ?>
    <section class="section">
        <h2><?= e(\App\Helpers\BackupModule::label($module)) ?></h2>
        <?php foreach (($moduleDiff['tables'] ?? []) as $tableName => $tableDiff): ?>
            <div class="backup-module-card">
                <h3><?= e($tableName) ?></h3>
                <p class="text-muted">
                    Backup rows: <strong><?= (int) ($tableDiff['backup_count'] ?? 0) ?></strong>,
                    current rows: <strong><?= (int) ($tableDiff['current_count'] ?? 0) ?></strong>
                </p>

                <?php if (($tableDiff['added'] ?? []) === [] && ($tableDiff['removed'] ?? []) === [] && ($tableDiff['changed'] ?? []) === []): ?>
                    <p class="text-muted">No differences.</p>
                <?php else: ?>
                    <?php if (($tableDiff['added'] ?? []) !== []): ?>
                        <h4>Only in current config</h4>
                        <pre class="code-block"><?= e(json_encode($tableDiff['added'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '[]') ?></pre>
                    <?php endif; ?>
                    <?php if (($tableDiff['removed'] ?? []) !== []): ?>
                        <h4>Only in backup</h4>
                        <pre class="code-block"><?= e(json_encode($tableDiff['removed'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '[]') ?></pre>
                    <?php endif; ?>
                    <?php if (($tableDiff['changed'] ?? []) !== []): ?>
                        <h4>Changed rows</h4>
                        <pre class="code-block"><?= e(json_encode($tableDiff['changed'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '[]') ?></pre>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
<?php endforeach; ?>

<section class="section">
    <h2>Confirm Restore</h2>
    <form method="post" action="<?= url('/backups/restore') ?>" class="form-card"
          data-confirm="Restore backup <?= e((string) $backup['backup_id']) ?> using the selected mode?"
          data-confirm-text="RESTORE"
          data-confirm-input="confirm_restore"
          data-restore-allowed="<?= !empty($comparison['has_changes']) ? '1' : '0' ?>"
          data-busy-on-submit
          data-busy-label="Restoring backup…">
        <?= $csrfField ?>
        <?= $currentInstanceField ?? '' ?>
        <input type="hidden" name="backup_id" value="<?= e((string) $backup['backup_id']) ?>">

        <label class="form-field">
            <span>Restore mode</span>
            <select name="restore_mode" required>
                <?php foreach ($restoreModes as $mode => $label): ?>
                    <option value="<?= e($mode) ?>" <?= $selectedMode === $mode ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="form-field">
            <span>Type <code>RESTORE</code> to confirm</span>
            <input type="text" name="confirm_restore" autocomplete="off" required placeholder="RESTORE"
                   <?= empty($comparison['has_changes']) ? 'disabled' : '' ?>>
            <p class="form-hint" data-confirm-hint aria-live="polite"></p>
        </label>

        <button type="submit" class="btn btn--danger" disabled>
            Restore Selected Backup
        </button>
    </form>
</section>

<div class="alert alert--warning">
    Restore flow: config tables only → optional LOAD TO RUNTIME → health check → optional SAVE TO DISK.
    Runtime tables are never modified directly.
</div>
