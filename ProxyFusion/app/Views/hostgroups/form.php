<?php
/** @var array<string, mixed>|null $mapping */
/** @var string $mode */
/** @var array<int, int> $hostgroupOptions */
$isEdit = $mode === 'edit';
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Edit Replication Mapping' : 'Add Replication Mapping' ?></h1>
    <p class="text-muted">Map a writer hostgroup to a reader hostgroup for read/write splitting</p>
</div>

<div class="card card--wide">
    <form method="post" action="<?= $isEdit ? url('/hostgroups/edit') : url('/hostgroups/create') ?>" class="form form--grid">
        <?= $csrfField ?>
        <?= $currentInstanceField ?? '' ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="writer_hostgroup" value="<?= (int) $mapping['writer_hostgroup'] ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="writer_hostgroup">Writer Hostgroup</label>
            <?php if ($isEdit): ?>
                <input type="number" id="writer_hostgroup" value="<?= (int) $mapping['writer_hostgroup'] ?>" disabled>
            <?php else: ?>
                <input type="number" id="writer_hostgroup" name="writer_hostgroup" required min="0" max="999999"
                       list="hostgroup-options" value="<?= (int) ($mapping['writer_hostgroup'] ?? ($hostgroupOptions[0] ?? 0)) ?>">
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="reader_hostgroup">Reader Hostgroup</label>
            <input type="number" id="reader_hostgroup" name="reader_hostgroup" required min="0" max="999999"
                   list="hostgroup-options" value="<?= (int) ($mapping['reader_hostgroup'] ?? ($hostgroupOptions[1] ?? 1)) ?>">
        </div>

        <datalist id="hostgroup-options">
            <?php foreach ($hostgroupOptions as $hg): ?>
                <option value="<?= (int) $hg ?>"></option>
            <?php endforeach; ?>
        </datalist>

        <div class="form-group form-group--full">
            <label for="comment">Comment</label>
            <input type="text" id="comment" name="comment" maxlength="255"
                   value="<?= e((string) ($mapping['comment'] ?? '')) ?>">
        </div>

        <div class="form-actions form-actions--full">
            <a href="<?= url('/hostgroups') ?>" class="btn btn--ghost">Cancel</a>
            <button type="submit" class="btn btn--primary"><?= $isEdit ? 'Save Changes' : 'Add Mapping' ?></button>
        </div>
    </form>
</div>
