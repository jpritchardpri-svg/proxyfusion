<div class="page-header page-header--actions">
    <div>
        <h1>Backend Servers</h1>
        <p class="text-muted">
            Manage ProxySQL mysql_servers (disk configuration)
            <?php if (!empty($currentInstance) && is_array($currentInstance)): ?>
                on <strong><?= e((string) $currentInstance['name']) ?></strong>
            <?php endif; ?>
        </p>
    </div>
    <a href="<?= url('/servers/create') ?>" class="btn btn--primary">Add Server</a>
</div>

<div class="alert alert--info">
    Changes to mysql_servers require <strong>LOAD MYSQL SERVERS TO RUNTIME</strong>.
    If runtime has stale or duplicate servers, use
    <strong>RELOAD MYSQL SERVERS RUNTIME FROM DISK</strong> on
    <a href="<?= url('/config') ?>">Config Actions</a>.
</div>

<div class="table-wrap">
    <table class="data-table sortable">
        <thead>
        <tr>
            <th data-sort="number">Hostgroup</th>
            <th data-sort="string">Hostname</th>
            <th data-sort="number">Port</th>
            <th data-sort="string">Status</th>
            <th data-sort="number">Weight</th>
            <th data-sort="number">Max Conn</th>
            <th>Comment</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php if ($servers === []): ?>
            <tr><td colspan="8" class="text-center text-muted">No backend servers configured on disk.</td></tr>
        <?php endif; ?>
        <?php foreach ($servers as $server): ?>
            <?php
            $editQuery = http_build_query([
                'hostgroup_id' => (int) $server['hostgroup_id'],
                'hostname' => (string) $server['hostname'],
                'port' => (int) $server['port'],
            ]);
            ?>
            <tr>
                <td><?= (int) $server['hostgroup_id'] ?></td>
                <td><strong><?= e((string) $server['hostname']) ?></strong></td>
                <td><?= (int) $server['port'] ?></td>
                <td><?= status_badge((string) ($server['status'] ?? 'ONLINE'), server_status_class((string) ($server['status'] ?? 'ONLINE'))) ?></td>
                <td><?= (int) ($server['weight'] ?? 1) ?></td>
                <td><?= (int) ($server['max_connections'] ?? 0) ?></td>
                <td><?= e((string) ($server['comment'] ?? '')) ?></td>
                <td class="actions-cell">
                    <a href="<?= url('/servers/edit?' . $editQuery) ?>" class="btn btn--sm btn--ghost">Edit</a>
                    <form method="post" action="<?= url('/servers/delete') ?>" class="inline-form"
                          data-confirm="Delete server <?= e((string) $server['hostname']) ?>:<?= (int) $server['port'] ?> from hostgroup <?= (int) $server['hostgroup_id'] ?>?">
                        <?= $csrfField ?>
                        <?= $currentInstanceField ?? '' ?>
                        <input type="hidden" name="hostgroup_id" value="<?= (int) $server['hostgroup_id'] ?>">
                        <input type="hidden" name="hostname" value="<?= e((string) $server['hostname']) ?>">
                        <input type="hidden" name="port" value="<?= (int) $server['port'] ?>">
                        <button type="submit" class="btn btn--sm btn--danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<p class="text-muted text-small">
    Hostgroup IDs are numeric labels on servers. Use
    <a href="<?= url('/hostgroups') ?>">Replication Hostgroups</a> to map writer/reader hostgroups.
</p>
