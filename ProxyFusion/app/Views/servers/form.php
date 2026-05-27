<?php
/** @var array<string, mixed>|null $server */
/** @var string $mode */
/** @var list<string> $statuses */
/** @var array<int, int> $hostgroups */
$isEdit = $mode === 'edit';
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Edit Backend Server' : 'Add Backend Server' ?></h1>
    <p class="text-muted"><?= $isEdit ? 'Update mysql_servers entry' : 'Add a backend MySQL server to ProxySQL' ?></p>
</div>

<div class="card card--wide">
    <form method="post" action="<?= $isEdit ? url('/servers/edit') : url('/servers/create') ?>" class="form form--grid">
        <?= $csrfField ?>
        <?= $currentInstanceField ?? '' ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="original_hostgroup_id" value="<?= (int) $server['hostgroup_id'] ?>">
            <input type="hidden" name="original_hostname" value="<?= e((string) $server['hostname']) ?>">
            <input type="hidden" name="original_port" value="<?= (int) $server['port'] ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="hostgroup_id">Hostgroup ID</label>
            <input type="number" id="hostgroup_id" name="hostgroup_id" required min="0" max="999999"
                   list="hostgroup-options"
                   value="<?= (int) ($server['hostgroup_id'] ?? ($hostgroups[0] ?? 0)) ?>">
            <datalist id="hostgroup-options">
                <?php foreach ($hostgroups as $hg): ?>
                    <option value="<?= (int) $hg ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </div>

        <div class="form-group">
            <label for="hostname">Hostname</label>
            <input type="text" id="hostname" name="hostname" required maxlength="255"
                   value="<?= e((string) ($server['hostname'] ?? '')) ?>">
        </div>

        <div class="form-group">
            <label for="port">Port</label>
            <input type="number" id="port" name="port" required min="1" max="65535"
                   value="<?= (int) ($server['port'] ?? 3306) ?>">
        </div>

        <div class="form-group">
            <label for="status">Status</label>
            <select id="status" name="status" required>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= (($server['status'] ?? 'ONLINE') === $status) ? 'selected' : '' ?>><?= e($status) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="weight">Weight</label>
            <input type="number" id="weight" name="weight" required min="0" max="1000000"
                   value="<?= (int) ($server['weight'] ?? 1) ?>">
        </div>

        <div class="form-group">
            <label for="max_connections">Max Connections</label>
            <input type="number" id="max_connections" name="max_connections" required min="0" max="1000000"
                   value="<?= (int) ($server['max_connections'] ?? 1000) ?>">
        </div>

        <div class="form-group">
            <label for="gtid_port">GTID Port</label>
            <input type="number" id="gtid_port" name="gtid_port" min="0" max="65535"
                   value="<?= (int) ($server['gtid_port'] ?? 0) ?>">
        </div>

        <div class="form-group">
            <label for="max_replication_lag">Max Replication Lag (seconds)</label>
            <input type="number" id="max_replication_lag" name="max_replication_lag" min="0" max="864000"
                   value="<?= (int) ($server['max_replication_lag'] ?? 0) ?>">
        </div>

        <div class="form-group">
            <label for="max_latency_ms">Max Latency (ms)</label>
            <input type="number" id="max_latency_ms" name="max_latency_ms" min="0" max="86400000"
                   value="<?= (int) ($server['max_latency_ms'] ?? 0) ?>">
        </div>

        <div class="form-group">
            <label for="comment">Comment</label>
            <input type="text" id="comment" name="comment" maxlength="255"
                   value="<?= e((string) ($server['comment'] ?? '')) ?>">
        </div>

        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="use_ssl" value="1" <?= ($server['use_ssl'] ?? 0) ? 'checked' : '' ?>> Use SSL</label>
        </div>
        <div class="form-group form-group--checkbox">
            <label><input type="checkbox" name="compression" value="1" <?= ($server['compression'] ?? 0) ? 'checked' : '' ?>> Compression</label>
        </div>

        <div class="form-actions form-actions--full">
            <a href="<?= url('/servers') ?>" class="btn btn--ghost">Cancel</a>
            <button type="submit" class="btn btn--primary"><?= $isEdit ? 'Save Changes' : 'Add Server' ?></button>
        </div>
    </form>
</div>
