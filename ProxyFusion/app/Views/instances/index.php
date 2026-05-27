<div class="page-header page-header--actions">
    <div>
        <h1>Proxy Instances</h1>
        <p class="text-muted">Manage stored ProxySQL Admin Interface connections.</p>
    </div>
    <a href="<?= url('/instances/create') ?>" class="btn btn--primary">Add Instance</a>
</div>

<div class="alert alert--info">
    Dashboard, user management, and config actions always use the currently selected instance.
</div>

<div class="table-wrap">
    <table class="data-table sortable">
        <thead>
        <tr>
            <th data-sort="string">Name</th>
            <th data-sort="string">Host</th>
            <th data-sort="number">Port</th>
            <th data-sort="string">Username</th>
            <th data-sort="string">Status</th>
            <th data-sort="string">Default</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php if ($instances === []): ?>
            <tr><td colspan="7" class="text-center text-muted">No ProxySQL instances configured.</td></tr>
        <?php endif; ?>
        <?php foreach ($instances as $instance): ?>
            <tr>
                <td><strong><?= e((string) $instance['name']) ?></strong></td>
                <td><?= e((string) $instance['host']) ?></td>
                <td><?= (int) $instance['port'] ?></td>
                <td><?= e((string) $instance['username']) ?></td>
                <td><?= status_badge($instance['enabled'] ? 'Enabled' : 'Disabled', $instance['enabled'] ? 'online' : 'offline') ?></td>
                <td><?= $instance['is_default'] ? 'Yes' : 'No' ?></td>
                <td class="actions-cell">
                    <?php if ($instance['enabled']): ?>
                        <form method="post" action="<?= url('/instances/switch') ?>" class="inline-form">
                            <?= $csrfField ?>
                            <input type="hidden" name="id" value="<?= (int) $instance['id'] ?>">
                            <button type="submit" class="btn btn--sm btn--ghost">Use</button>
                        </form>
                    <?php endif; ?>
                    <a href="<?= url('/instances/edit?id=' . (int) $instance['id']) ?>" class="btn btn--sm btn--ghost">Edit</a>
                    <form method="post" action="<?= url('/instances/delete') ?>" class="inline-form" data-confirm="Delete instance '<?= e((string) $instance['name']) ?>'?">
                        <?= $csrfField ?>
                        <input type="hidden" name="id" value="<?= (int) $instance['id'] ?>">
                        <button type="submit" class="btn btn--sm btn--danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
