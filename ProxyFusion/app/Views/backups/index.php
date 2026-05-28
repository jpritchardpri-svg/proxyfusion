<?php
/** @var array<int, array<string, mixed>> $backups */
/** @var list<string> $modules */
/** @var array<string, string> $restoreModes */
?>

<div class="page-header page-header--actions">
    <div>
        <h1>Configuration Backups</h1>
        <p class="text-muted">
            Module-aware ProxySQL config snapshots for the active instance.
            Restore always writes to config tables first, then optionally loads runtime and saves disk.
        </p>
    </div>
</div>

<section class="section">
    <h2>Create Backup</h2>
    <form method="post" action="<?= url('/backups/create') ?>" class="form-card"
          data-busy-on-submit data-busy-label="Creating backup…">
        <?= $csrfField ?>
        <?= $currentInstanceField ?? '' ?>
        <div class="module-grid">
            <?php foreach ($modules as $module): ?>
                <label class="checkbox-card">
                    <input type="checkbox" name="modules[]" value="<?= e($module) ?>" checked>
                    <span><?= e(\App\Helpers\BackupModule::label($module)) ?></span>
                    <code><?= e($module) ?></code>
                </label>
            <?php endforeach; ?>
        </div>
        <label class="form-field">
            <span>Notes (optional)</span>
            <input type="text" name="notes" maxlength="255" placeholder="Manual backup before maintenance">
        </label>
        <button type="submit" class="btn btn--primary">Create Backup</button>
    </form>
</section>

<section class="section">
    <h2>Upload Backup File</h2>
    <form method="post" action="<?= url('/backups/upload') ?>" enctype="multipart/form-data" class="form-card"
          data-busy-on-submit data-busy-label="Importing backup…">
        <?= $csrfField ?>
        <?= $currentInstanceField ?? '' ?>
        <label class="form-field">
            <span>Backup JSON file</span>
            <input type="file" name="backup_file" accept="application/json,.json" required>
        </label>
        <label class="form-field">
            <span>Notes (optional)</span>
            <input type="text" name="notes" maxlength="255" placeholder="Imported from external backup">
        </label>
        <button type="submit" class="btn btn--secondary">Import Uploaded Backup</button>
    </form>
</section>

<section class="section">
    <h2>Stored Backups</h2>
    <?php if ($backups === []): ?>
        <p class="text-muted">No backups stored for this ProxySQL instance yet.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Backup ID</th>
                    <th>Type</th>
                    <th>Modules</th>
                    <th>Created</th>
                    <th>By</th>
                    <th>ProxySQL</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($backups as $backup): ?>
                    <tr>
                        <td><code><?= e((string) $backup['backup_id']) ?></code></td>
                        <td><?= e(str_replace('_', ' ', (string) $backup['backup_type'])) ?></td>
                        <td><?= e(implode(', ', $backup['modules'] ?? [])) ?></td>
                        <td><?= e((string) $backup['created_at']) ?></td>
                        <td><?= e((string) ($backup['created_by'] ?? 'system')) ?></td>
                        <td><?= e((string) ($backup['proxysql_version'] ?? 'unknown')) ?></td>
                        <td class="actions-cell actions-cell--wrap">
                            <a class="btn btn--sm btn--ghost" href="<?= url('/backups/view?backup_id=' . rawurlencode((string) $backup['backup_id'])) ?>">View</a>
                            <a class="btn btn--sm btn--ghost" href="<?= url('/backups/compare?backup_id=' . rawurlencode((string) $backup['backup_id'])) ?>">Compare</a>
                            <a class="btn btn--sm btn--ghost" href="<?= url('/backups/download?backup_id=' . rawurlencode((string) $backup['backup_id'])) ?>">Download</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="alert alert--info">
    Pre-change backups are created automatically as <code>pre-change-YYYYMMDD-HHMMSS</code>
    before config actions and destructive CRUD operations.
</div>
