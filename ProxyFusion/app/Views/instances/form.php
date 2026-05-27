<?php
/** @var array<string, mixed>|null $instance */
/** @var string $mode */
$isEdit = $mode === 'edit';
$old = \App\Helpers\Session::oldInput();
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Edit Proxy Instance' : 'Add Proxy Instance' ?></h1>
    <p class="text-muted"><?= $isEdit ? 'Update a stored ProxySQL connection.' : 'Store a new ProxySQL Admin Interface connection.' ?></p>
</div>

<div class="card card--wide">
    <form method="post" action="<?= $isEdit ? url('/instances/edit') : url('/instances/create') ?>" class="form form--grid">
        <?= $csrfField ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?= (int) $instance['id'] ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="name">Instance Name</label>
            <input type="text" id="name" name="name" required maxlength="80" value="<?= e((string) ($old['name'] ?? $instance['name'] ?? '')) ?>">
        </div>

        <div class="form-group">
            <label for="host">Host</label>
            <input type="text" id="host" name="host" required maxlength="255" value="<?= e((string) ($old['host'] ?? $instance['host'] ?? '127.0.0.1')) ?>">
        </div>

        <div class="form-group">
            <label for="port">Port</label>
            <input type="number" id="port" name="port" required min="1" max="65535" value="<?= e((string) ($old['port'] ?? $instance['port'] ?? 6032)) ?>">
        </div>

        <div class="form-group">
            <label for="username">Admin Username</label>
            <input type="text" id="username" name="username" required maxlength="128" value="<?= e((string) ($old['username'] ?? $instance['username'] ?? 'admin')) ?>">
        </div>

        <div class="form-group">
            <label for="password">Admin Password<?= $isEdit ? ' (leave blank to keep current)' : '' ?></label>
            <input type="password" id="password" name="password" <?= $isEdit ? '' : 'required' ?> maxlength="128">
        </div>

        <div class="form-group">
            <label for="charset">Charset</label>
            <input type="text" id="charset" name="charset" required maxlength="32" value="<?= e((string) ($old['charset'] ?? $instance['charset'] ?? 'utf8mb4')) ?>">
        </div>

        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="enabled" value="1" <?= (int) ($old['enabled'] ?? $instance['enabled'] ?? 1) === 1 ? 'checked' : '' ?>> Enabled</label>
        </div>

        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="is_default" value="1" <?= (int) ($old['is_default'] ?? $instance['is_default'] ?? 0) === 1 ? 'checked' : '' ?>> Default instance</label>
        </div>

        <div class="form-actions form-actions--full">
            <a href="<?= url('/instances') ?>" class="btn btn--ghost">Cancel</a>
            <button type="submit" class="btn btn--primary"><?= $isEdit ? 'Save Changes' : 'Add Instance' ?></button>
        </div>
    </form>
</div>
