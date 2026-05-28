<?php
/** @var array<string, mixed>|null $operator */
/** @var string $mode */
$isEdit = $mode === 'edit';
$old = \App\Helpers\Session::oldInput();
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Edit Operator' : 'Add Operator' ?></h1>
    <p class="text-muted"><?= $isEdit ? 'Update a local ProxyFusion GUI operator account.' : 'Create a local ProxyFusion GUI operator account.' ?></p>
</div>

<div class="card card--wide">
    <form method="post" action="<?= $isEdit ? url('/settings/operators/edit') : url('/settings/operators/create') ?>" class="form form--grid">
        <?= $csrfField ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?= (int) $operator['id'] ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required maxlength="64" pattern="[a-zA-Z0-9_.-]{1,64}" value="<?= e((string) ($old['username'] ?? $operator['username'] ?? '')) ?>">
        </div>

        <div class="form-group">
            <label for="password">Password<?= $isEdit ? ' (leave blank to keep current)' : '' ?></label>
            <input type="password" id="password" name="password" <?= $isEdit ? '' : 'required' ?> minlength="12" maxlength="128" autocomplete="new-password">
        </div>

        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="enabled" value="1" <?= (int) ($old['enabled'] ?? $operator['enabled'] ?? 1) === 1 ? 'checked' : '' ?>> Enabled</label>
        </div>

        <div class="form-actions form-actions--full">
            <a href="<?= url('/settings?tab=operators') ?>" class="btn btn--ghost">Cancel</a>
            <button type="submit" class="btn btn--primary"><?= $isEdit ? 'Save Changes' : 'Create Operator' ?></button>
        </div>
    </form>
</div>
