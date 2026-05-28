<?php
/** @var array<string, mixed>|null $overview */
/** @var string|null $connectionError */
/** @var list<string> $sectionErrors */
?>

<div class="page-header page-header--actions">
    <div>
        <h1>Dashboard</h1>
        <p class="text-muted">
            ProxySQL cluster overview and statistics
            <?php if (!empty($currentInstance) && is_array($currentInstance)): ?>
                for <strong><?= e((string) $currentInstance['name']) ?></strong>
                (<?= e((string) $currentInstance['host']) ?>:<?= (int) $currentInstance['port'] ?>)
            <?php endif; ?>
        </p>
    </div>
    <?php if (!empty($currentInstance) && is_array($currentInstance)): ?>
        <form method="post" action="<?= url('/instances/test') ?>"
              data-busy-on-submit data-busy-label="Testing connection…">
            <?= $csrfField ?? '' ?>
            <?= $currentInstanceField ?? '' ?>
            <button type="submit" class="btn btn--secondary">Test Connection</button>
        </form>
    <?php endif; ?>
</div>

<?php if ($connectionError !== null): ?>
    <?php
    require PROXYFUSION_ROOT . '/app/Views/partials/proxysql_connection_error.php';
    ?>
<?php endif; ?>

<?php if ($overview !== null): ?>
    <?php
    $version = $overview['version']['variable_value'] ?? 'Unknown';
    $uptimeRaw = $overview['uptime']['variable_value'] ?? null;
    $uptime = $uptimeRaw !== null ? format_uptime((int) $uptimeRaw) : 'Unknown';
    $runtimeStatus = $overview['runtime_status'] ?? [];
    $unsaved = array_filter($runtimeStatus, static fn (array $status): bool => empty($status['synced']));
    ?>

    <?php if ($unsaved !== []): ?>
        <div class="alert alert--danger">
            <strong>UNSAVED CHANGES PRESENT.</strong>
            Disk and runtime ProxySQL configuration differ for:
            <?= e(implode(', ', array_map(static fn (string $key): string => match ($key) {
                'users' => 'MySQL Users',
                'servers' => 'MySQL Servers',
                'query_rules' => 'Query Rules',
                default => $key,
            }, array_keys($unsaved)))) ?>.
            Review Config Actions before assuming changes are applied or persisted.
        </div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card">
            <span class="stat-card__label">ProxySQL Version</span>
            <span class="stat-card__value"><?= e((string) $version) ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-card__label">Uptime</span>
            <span class="stat-card__value"><?= e($uptime) ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-card__label">Backend Servers</span>
            <span class="stat-card__value"><?= count($overview['servers'] ?? []) ?></span>
        </div>
        <div class="stat-card">
            <span class="stat-card__label">Hostgroups</span>
            <span class="stat-card__value"><?= count($overview['hostgroups'] ?? []) ?></span>
        </div>
    </div>

    <section class="section">
        <h2>Runtime Configuration Status</h2>
        <p class="text-muted">Compares disk vs runtime table contents for the selected ProxySQL instance. User rows are matched by username, frontend, and backend flags.</p>
        <div class="sync-grid">
            <?php foreach (['users' => 'MySQL Users', 'servers' => 'MySQL Servers', 'query_rules' => 'Query Rules'] as $key => $label): ?>
                <?php $status = $runtimeStatus[$key] ?? ['disk' => 0, 'runtime' => 0, 'synced' => false]; ?>
                <div class="sync-card">
                    <h3><?= e($label) ?></h3>
                    <div class="sync-card__counts">
                        <span>Disk: <strong><?= (int) $status['disk'] ?></strong></span>
                        <span>Runtime: <strong><?= (int) $status['runtime'] ?></strong></span>
                    </div>
                    <?= config_sync_badge((bool) $status['synced']) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section">
        <h2>Backend Servers</h2>
        <p class="text-muted">Status reflects live monitor and pool statistics. Config status is the configured mysql_servers setting.</p>
        <div class="table-wrap">
            <table class="data-table sortable">
                <thead>
                <tr>
                    <th data-sort="number">Hostgroup</th>
                    <th data-sort="string">Hostname</th>
                    <th data-sort="number">Port</th>
                    <th data-sort="string">Status</th>
                    <th data-sort="string">Config Status</th>
                    <th data-sort="number">Pool Used</th>
                    <th data-sort="number">Weight</th>
                    <th data-sort="number">Max Conn</th>
                    <th>Comment</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($overview['servers'] ?? [] as $server): ?>
                    <tr>
                        <td><?= (int) $server['hostgroup_id'] ?></td>
                        <td><?= e((string) $server['hostname']) ?></td>
                        <td><?= (int) $server['port'] ?></td>
                        <td><?= status_badge((string) ($server['live_status'] ?? 'NO DATA'), server_status_class((string) ($server['live_status'] ?? 'NO DATA'))) ?></td>
                        <td><?= e((string) ($server['configured_status'] ?? '')) ?></td>
                        <td><?= (int) ($server['conn_used'] ?? 0) ?></td>
                        <td><?= (int) $server['weight'] ?></td>
                        <td><?= (int) $server['max_connections'] ?></td>
                        <td><?= e((string) ($server['comment'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="section">
        <h2>Hostgroups</h2>
        <div class="table-wrap">
            <table class="data-table sortable">
                <thead>
                <tr>
                    <th data-sort="number">Hostgroup ID</th>
                    <th data-sort="number">Servers</th>
                    <th data-sort="number">Online</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($overview['hostgroups'] ?? [] as $hg): ?>
                    <tr>
                        <td><?= (int) $hg['hostgroup_id'] ?></td>
                        <td><?= (int) $hg['server_count'] ?></td>
                        <td><?= (int) $hg['online_count'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="section">
        <h2>Connection Pool Statistics</h2>
        <p class="text-muted">Live connection pool and monitor status per backend server.</p>
        <div class="table-wrap table-wrap--scroll">
            <table class="data-table sortable">
                <thead>
                <tr>
                    <th data-sort="number">HG</th>
                    <th data-sort="string">Host</th>
                    <th data-sort="number">Port</th>
                    <th data-sort="string">Status</th>
                    <th data-sort="number">Used</th>
                    <th data-sort="number">Free</th>
                    <th data-sort="number">Queries</th>
                    <th data-sort="number">Latency (µs)</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($overview['connection_pool'] ?? [] as $pool): ?>
                    <tr>
                        <td><?= (int) $pool['hostgroup'] ?></td>
                        <td><?= e((string) $pool['srv_host']) ?></td>
                        <td><?= (int) $pool['srv_port'] ?></td>
                        <td><?= status_badge((string) $pool['status'], server_status_class((string) $pool['status'])) ?></td>
                        <td><?= (int) $pool['ConnUsed'] ?></td>
                        <td><?= (int) $pool['ConnFree'] ?></td>
                        <td><?= (int) $pool['Queries'] ?></td>
                        <td><?= number_format((int) $pool['Latency_us']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="section">
        <h2>Top Queries (stats_mysql_query_digest)</h2>
        <div class="table-wrap table-wrap--scroll">
            <table class="data-table sortable">
                <thead>
                <tr>
                    <th data-sort="number">HG</th>
                    <th data-sort="string">User</th>
                    <th data-sort="string">Schema</th>
                    <th data-sort="string">Query</th>
                    <th data-sort="number">Count</th>
                    <th data-sort="number">Total Time (µs)</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($overview['top_queries'] ?? [] as $query): ?>
                    <tr>
                        <td><?= (int) $query['hostgroup'] ?></td>
                        <td><?= e((string) $query['username']) ?></td>
                        <td><?= e((string) ($query['schemaname'] ?? '')) ?></td>
                        <td class="query-cell"><code><?= e(truncate((string) ($query['digest_text'] ?? ''), 120)) ?></code></td>
                        <td><?= number_format((int) $query['count_star']) ?></td>
                        <td><?= number_format((int) $query['sum_time']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="section">
        <h2>Frontend Users</h2>
        <p class="text-muted">Client-facing users (<code>frontend=1</code>). Status is live from connection stats; connection setting is the configured active flag.</p>
        <div class="table-wrap">
            <table class="data-table sortable">
                <thead>
                <tr>
                    <th data-sort="string">Username</th>
                    <th data-sort="string">Status</th>
                    <th data-sort="number">Connections</th>
                    <th data-sort="number">Max Conn</th>
                    <th data-sort="number">Default HG</th>
                    <th data-sort="string">Connection Setting</th>
                    <th data-sort="string">Also Backend</th>
                </tr>
                </thead>
                <tbody>
                <?php if (($overview['frontend_users'] ?? []) === []): ?>
                    <tr><td colspan="7" class="text-center text-muted">No frontend users configured.</td></tr>
                <?php endif; ?>
                <?php foreach ($overview['frontend_users'] ?? [] as $user): ?>
                    <?php $liveStatus = user_live_status((bool) $user['active'], (int) $user['frontend_connections']); ?>
                    <tr>
                        <td><?= e((string) $user['username']) ?></td>
                        <td><?= status_badge($liveStatus['label'], $liveStatus['type']) ?></td>
                        <td><?= (int) $user['frontend_connections'] ?></td>
                        <td><?= (int) $user['frontend_max_connections'] ?></td>
                        <td><?= (int) $user['default_hostgroup'] ?></td>
                        <td><?= e(user_connection_setting_label((bool) $user['active'])) ?></td>
                        <td><?= $user['backend'] ? 'Yes' : 'No' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="section">
        <h2>Backend Users</h2>
        <p class="text-muted">Credentials ProxySQL uses to connect to MySQL backends (<code>backend=1</code>). Connection setting is the configured active flag.</p>
        <div class="table-wrap">
            <table class="data-table sortable">
                <thead>
                <tr>
                    <th data-sort="string">Username</th>
                    <th data-sort="number">Default HG</th>
                    <th data-sort="string">Schema</th>
                    <th data-sort="number">Max Conn</th>
                    <th data-sort="string">Connection Setting</th>
                    <th data-sort="string">Also Frontend</th>
                </tr>
                </thead>
                <tbody>
                <?php if (($overview['backend_users'] ?? []) === []): ?>
                    <tr><td colspan="6" class="text-center text-muted">No backend users configured.</td></tr>
                <?php endif; ?>
                <?php foreach ($overview['backend_users'] ?? [] as $user): ?>
                    <tr>
                        <td><?= e((string) $user['username']) ?></td>
                        <td><?= (int) $user['default_hostgroup'] ?></td>
                        <td><?= e((string) ($user['default_schema'] ?? '')) ?></td>
                        <td><?= (int) $user['max_connections'] ?></td>
                        <td><?= e(user_connection_setting_label((bool) $user['active'])) ?></td>
                        <td><?= $user['frontend'] ? 'Yes' : 'No' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
