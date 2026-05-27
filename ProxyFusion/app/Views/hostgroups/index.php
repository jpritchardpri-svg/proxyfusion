<div class="page-header page-header--actions">
    <div>
        <h1>Replication Hostgroups</h1>
        <p class="text-muted">
            Manage mysql_replication_hostgroups writer/reader mappings
            <?php if (!empty($currentInstance) && is_array($currentInstance)): ?>
                on <strong><?= e((string) $currentInstance['name']) ?></strong>
            <?php endif; ?>
        </p>
    </div>
    <a href="<?= url('/hostgroups/create') ?>" class="btn btn--primary">Add Mapping</a>
</div>

<div class="alert alert--info">
    ProxySQL hostgroups are numeric IDs assigned to backend servers. Replication mappings tell ProxySQL which reader hostgroup serves a writer hostgroup.
    Apply changes with <strong>LOAD MYSQL SERVERS TO RUNTIME</strong> on
    <a href="<?= url('/config') ?>">Config Actions</a>.
</div>

<div class="table-wrap">
    <table class="data-table sortable">
        <thead>
        <tr>
            <th data-sort="number">Writer HG</th>
            <th data-sort="number">Reader HG</th>
            <th data-sort="string">Comment</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php if ($hostgroups === []): ?>
            <tr><td colspan="4" class="text-center text-muted">No replication hostgroup mappings configured.</td></tr>
        <?php endif; ?>
        <?php foreach ($hostgroups as $mapping): ?>
            <tr>
                <td><?= (int) $mapping['writer_hostgroup'] ?></td>
                <td><?= (int) $mapping['reader_hostgroup'] ?></td>
                <td><?= e((string) ($mapping['comment'] ?? '')) ?></td>
                <td class="actions-cell">
                    <a href="<?= url('/hostgroups/edit?writer_hostgroup=' . (int) $mapping['writer_hostgroup']) ?>" class="btn btn--sm btn--ghost">Edit</a>
                    <form method="post" action="<?= url('/hostgroups/delete') ?>" class="inline-form"
                          data-confirm="Delete replication mapping for writer hostgroup <?= (int) $mapping['writer_hostgroup'] ?>?">
                        <?= $csrfField ?>
                        <?= $currentInstanceField ?? '' ?>
                        <input type="hidden" name="writer_hostgroup" value="<?= (int) $mapping['writer_hostgroup'] ?>">
                        <button type="submit" class="btn btn--sm btn--danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<p class="text-muted text-small">
    Backend servers themselves are managed under <a href="<?= url('/servers') ?>">Backend Servers</a>.
</p>
