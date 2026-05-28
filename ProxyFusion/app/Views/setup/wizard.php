<div class="page-header">
    <h1>Setup Wizard</h1>
    <p class="text-muted">Configure ProxyFusion and connect to your ProxySQL Admin Interface.</p>
</div>

<div class="card card--wide">
    <?php if (!empty($preflight) && is_array($preflight)): ?>
        <div class="alert alert--info">
            <strong>Preflight checks</strong>
            <ul>
                <?php foreach ($preflight as $check): ?>
                    <li>
                        <?= !empty($check['ok']) ? 'OK' : 'BLOCKED' ?>:
                        <?= e((string) $check['label']) ?>
                        <span class="text-muted">(<?= e((string) $check['detail']) ?>)</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= url('/setup') ?>" class="form form--grid"
          data-busy-on-submit data-busy-label="Completing setup…">
        <?= $csrfField ?>

        <fieldset class="form-section">
            <legend>Application</legend>
            <div class="form-group">
                <label for="app_url">Application URL</label>
                <input type="url" id="app_url" name="app_url" required value="<?= e((string) ($defaults['app_url'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label for="app_timezone">Timezone</label>
                <?php $selectedTimezone = (string) ($defaults['app_timezone'] ?? 'UTC'); ?>
                <select id="app_timezone" name="app_timezone" required>
                    <?php foreach (($timezones ?? []) as $region => $identifiers): ?>
                        <optgroup label="<?= e((string) $region) ?>">
                            <?php foreach ($identifiers as $identifier): ?>
                                <option value="<?= e((string) $identifier) ?>"<?= $identifier === $selectedTimezone ? ' selected' : '' ?>>
                                    <?= e((string) $identifier) ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">Select the IANA timezone the server should use for timestamps.</small>
            </div>
        </fieldset>

        <fieldset class="form-section">
            <legend>ProxySQL Admin (port 6032)</legend>
            <div class="form-group">
                <label for="instance_name">Instance Name</label>
                <input type="text" id="instance_name" name="instance_name" required maxlength="80" value="<?= e((string) ($defaults['instance_name'] ?? 'Default')) ?>">
                <small class="text-muted">This is the display name operators will use when switching ProxySQL instances.</small>
            </div>
            <div class="form-group">
                <label for="proxysql_host">Host</label>
                <input type="text" id="proxysql_host" name="proxysql_host" required value="<?= e((string) ($defaults['proxysql_host'] ?? '127.0.0.1')) ?>">
            </div>
            <div class="form-group">
                <label for="proxysql_port">Port</label>
                <input type="number" id="proxysql_port" name="proxysql_port" required min="1" max="65535" value="<?= e((string) ($defaults['proxysql_port'] ?? 6032)) ?>">
            </div>
            <div class="form-group">
                <label for="proxysql_username">Admin Username</label>
                <input type="text" id="proxysql_username" name="proxysql_username" required maxlength="64" value="<?= e((string) ($defaults['proxysql_username'] ?? 'admin')) ?>">
            </div>
            <div class="form-group">
                <label for="proxysql_password">Admin Password</label>
                <input type="password" id="proxysql_password" name="proxysql_password" required maxlength="128">
            </div>
            <div class="form-actions form-actions--full form-actions--split">
                <button type="button" class="btn btn--secondary" id="setup-test-connection" data-url="<?= url('/setup/test-connection') ?>">Test Connection</button>
                <span class="text-muted">Tests only the ProxySQL Admin fields above.</span>
            </div>
            <div id="setup-test-result" class="setup-test-result form-actions--full" role="status" aria-live="polite"></div>
        </fieldset>

        <fieldset class="form-section">
            <legend>ProxyFusion Administrator</legend>
            <div class="form-group">
                <label for="admin_username">Username</label>
                <input type="text" id="admin_username" name="admin_username" required maxlength="64" value="<?= e((string) ($defaults['admin_username'] ?? 'admin')) ?>">
            </div>
            <div class="form-group">
                <label for="admin_password">Password</label>
                <input type="password" id="admin_password" name="admin_password" required minlength="12" maxlength="128">
                <small class="text-muted">Minimum 12 characters</small>
            </div>
            <div class="form-group">
                <label for="admin_password_confirm">Confirm Password</label>
                <input type="password" id="admin_password_confirm" name="admin_password_confirm" required minlength="12" maxlength="128">
            </div>
        </fieldset>

        <div class="form-actions form-actions--full">
            <button type="submit" class="btn btn--primary">Complete Setup</button>
        </div>
    </form>
</div>
