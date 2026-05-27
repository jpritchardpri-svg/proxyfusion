<div class="page-header page-header--actions">
    <div>
        <h1>User Management</h1>
        <p class="text-muted">
            Manage ProxySQL mysql_users
            <?php if (!empty($currentInstance) && is_array($currentInstance)): ?>
                on <strong><?= e((string) $currentInstance['name']) ?></strong>
                (<?= e((string) $currentInstance['host']) ?>:<?= (int) $currentInstance['port'] ?>)
            <?php endif; ?>
        </p>
    </div>
    <a href="<?= url('/users/create') ?>" class="btn btn--primary">Add User</a>
</div>

<div class="alert alert--info">
    Changes to mysql_users require <strong>LOAD MYSQL USERS TO RUNTIME</strong> to take effect.
    Use <a href="<?= url('/config') ?>">Config Actions</a> to load, save, or reload runtime from disk.
</div>

<?php if (is_array($userDiagnostics ?? null) && (
    ($userDiagnostics['duplicate_usernames'] ?? []) !== []
    || (int) ($userDiagnostics['runtime_count'] ?? 0) > (int) ($userDiagnostics['disk_count'] ?? 0)
)): ?>
    <div class="alert alert--danger">
        <strong>Duplicate or extra runtime users detected.</strong>
        Disk: <?= (int) ($userDiagnostics['disk_count'] ?? 0) ?>,
        runtime rows: <?= (int) ($userDiagnostics['runtime_count'] ?? 0) ?>.
        <?php if (($userDiagnostics['duplicate_usernames'] ?? []) !== []): ?>
            Duplicates: <?= e(implode(', ', $userDiagnostics['duplicate_usernames'])) ?>.
        <?php endif; ?>
        Run <strong>RELOAD MYSQL USERS RUNTIME FROM DISK</strong> on the Config Actions page.
    </div>
<?php endif; ?>

<div class="table-wrap">
    <table class="data-table sortable">
        <thead>
        <tr>
            <th data-sort="string">Username</th>
            <th data-sort="string">Active</th>
            <th data-sort="number">Default HG</th>
            <th data-sort="string">Schema</th>
            <th data-sort="number">Max Conn</th>
            <th data-sort="string">Frontend</th>
            <th data-sort="string">Backend</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php if ($users === []): ?>
            <tr><td colspan="8" class="text-center text-muted">No users found.</td></tr>
        <?php endif; ?>
        <?php foreach ($users as $user): ?>
            <tr>
                <td><strong><?= e((string) $user['username']) ?></strong></td>
                <td><?= status_badge($user['active'] ? 'Active' : 'Disabled', $user['active'] ? 'online' : 'offline') ?></td>
                <td><?= (int) $user['default_hostgroup'] ?></td>
                <td><?= e((string) ($user['default_schema'] ?? '')) ?></td>
                <td><?= (int) $user['max_connections'] ?></td>
                <td><?= $user['frontend'] ? 'Yes' : 'No' ?></td>
                <td><?= $user['backend'] ? 'Yes' : 'No' ?></td>
                <td class="actions-cell">
                    <a href="<?= url('/users/edit?username=' . rawurlencode((string) $user['username'])) ?>" class="btn btn--sm btn--ghost">Edit</a>
                    <form method="post" action="<?= url('/users/toggle') ?>" class="inline-form">
                        <?= $csrfField ?>
                        <?= $currentInstanceField ?? '' ?>
                        <input type="hidden" name="username" value="<?= e((string) $user['username']) ?>">
                        <input type="hidden" name="active" value="<?= $user['active'] ? 'false' : 'true' ?>">
                        <button type="submit" class="btn btn--sm btn--ghost"><?= $user['active'] ? 'Disable' : 'Enable' ?></button>
                    </form>
                    <form method="post" action="<?= url('/users/delete') ?>" class="inline-form" data-confirm="Delete user '<?= e((string) $user['username']) ?>'?">
                        <?= $csrfField ?>
                        <?= $currentInstanceField ?? '' ?>
                        <input type="hidden" name="username" value="<?= e((string) $user['username']) ?>">
                        <button type="submit" class="btn btn--sm btn--danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
