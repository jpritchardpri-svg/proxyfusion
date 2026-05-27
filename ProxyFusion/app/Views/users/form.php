<?php
/** @var array<string, mixed>|null $user */
/** @var string $mode */
$isEdit = $mode === 'edit';
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Edit User' : 'Add User' ?></h1>
    <p class="text-muted"><?= $isEdit ? 'Update ProxySQL mysql_users entry' : 'Create a new ProxySQL user' ?></p>
</div>

<div class="card card--wide">
    <form method="post" action="<?= $isEdit ? url('/users/edit') : url('/users/create') ?>" class="form form--grid">
        <?= $csrfField ?>
        <?= $currentInstanceField ?? '' ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="username" value="<?= e((string) $user['username']) ?>">
        <?php endif; ?>

        <?php if (!$isEdit): ?>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required maxlength="64" pattern="[a-zA-Z0-9_.-]{1,64}">
            </div>
        <?php else: ?>
            <div class="form-group">
                <label>Username</label>
                <input type="text" value="<?= e((string) $user['username']) ?>" disabled>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="password">Password<?= $isEdit ? ' (leave blank to keep current)' : '' ?></label>
            <input type="password" id="password" name="password" <?= $isEdit ? '' : 'required' ?> maxlength="128">
        </div>

        <div class="form-group">
            <label for="default_hostgroup">Default Hostgroup</label>
            <select id="default_hostgroup" name="default_hostgroup" required>
                <?php foreach ($hostgroups as $hg): ?>
                    <option value="<?= (int) $hg ?>" <?= ($isEdit && (int) $user['default_hostgroup'] === (int) $hg) ? 'selected' : '' ?>><?= (int) $hg ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="default_schema">Default Schema</label>
            <input type="text" id="default_schema" name="default_schema" maxlength="64" value="<?= e((string) ($user['default_schema'] ?? '')) ?>">
        </div>

        <div class="form-group">
            <label for="max_connections">Max Connections</label>
            <input type="number" id="max_connections" name="max_connections" required min="1" max="1000000" value="<?= (int) ($user['max_connections'] ?? 10000) ?>">
        </div>

        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="active" value="1" <?= ($user['active'] ?? 1) ? 'checked' : '' ?>> Active</label>
        </div>
        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="use_ssl" value="1" <?= ($user['use_ssl'] ?? 0) ? 'checked' : '' ?>> Use SSL</label>
        </div>
        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="frontend" value="1" <?= ($user['frontend'] ?? 1) ? 'checked' : '' ?>> Frontend</label>
        </div>
        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="backend" value="1" <?= ($user['backend'] ?? 0) ? 'checked' : '' ?>> Backend</label>
        </div>
        <p class="text-muted form-actions--full">New users default to frontend-only. Enable backend only when ProxySQL needs separate credentials to reach MySQL servers.</p>
        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="transaction_persistent" value="1" <?= ($user['transaction_persistent'] ?? 1) ? 'checked' : '' ?>> Transaction Persistent</label>
        </div>
        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="schema_locked" value="1" <?= ($user['schema_locked'] ?? 0) ? 'checked' : '' ?>> Schema Locked</label>
        </div>
        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="fast_forward" value="1" <?= ($user['fast_forward'] ?? 0) ? 'checked' : '' ?>> Fast Forward</label>
        </div>

        <div class="form-actions form-actions--full">
            <a href="<?= url('/users') ?>" class="btn btn--ghost">Cancel</a>
            <button type="submit" class="btn btn--primary"><?= $isEdit ? 'Save Changes' : 'Create User' ?></button>
        </div>
    </form>
</div>
