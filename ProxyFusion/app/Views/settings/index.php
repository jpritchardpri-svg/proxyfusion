<?php
/** @var string $tab */
/** @var array<int, array<string, mixed>> $operators */
/** @var array{driver: string, ldap: array<string, mixed>, bind_password_configured: bool} $authSettings */
/** @var list<string> $drivers */

$ldap = $authSettings['ldap'] ?? [];
$old = \App\Helpers\Session::oldInput();
$allowedGroups = $old['allowed_groups'] ?? implode("\n", is_array($ldap['allowed_groups'] ?? null) ? $ldap['allowed_groups'] : []);
?>

<div class="page-header page-header--actions">
    <div>
        <h1>Settings</h1>
        <p class="text-muted">Manage ProxyFusion operator accounts and authentication.</p>
    </div>
    <?php if ($tab === 'operators'): ?>
        <a href="<?= url('/settings/operators/create') ?>" class="btn btn--primary">Add Operator</a>
    <?php endif; ?>
</div>

<nav class="settings-tabs" aria-label="Settings sections">
    <a href="<?= url('/settings?tab=operators') ?>" class="settings-tabs__link<?= $tab === 'operators' ? ' settings-tabs__link--active' : '' ?>">Operators</a>
    <a href="<?= url('/settings?tab=authentication') ?>" class="settings-tabs__link<?= $tab === 'authentication' ? ' settings-tabs__link--active' : '' ?>">Authentication</a>
</nav>

<?php if ($tab === 'operators'): ?>
    <section class="section">
        <h2>Application Operators</h2>
        <p class="text-muted">Local accounts used for GUI login when local or ldap_or_local authentication is enabled.</p>

        <div class="table-wrap">
            <table class="data-table sortable">
                <thead>
                <tr>
                    <th data-sort="string">Username</th>
                    <th data-sort="string">Connection Setting</th>
                    <th data-sort="string">Created</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($operators === []): ?>
                    <tr><td colspan="4" class="text-center text-muted">No operator accounts found.</td></tr>
                <?php endif; ?>
                <?php foreach ($operators as $operator): ?>
                    <tr>
                        <td><strong><?= e((string) $operator['username']) ?></strong></td>
                        <td><?= e(user_connection_setting_label((bool) $operator['enabled'])) ?></td>
                        <td><?= e((string) ($operator['created_at'] ?? '')) ?></td>
                        <td class="actions-cell">
                            <a href="<?= url('/settings/operators/edit?id=' . (int) $operator['id']) ?>" class="btn btn--sm btn--ghost">Edit</a>
                            <form method="post" action="<?= url('/settings/operators/toggle') ?>" class="inline-form">
                                <?= $csrfField ?>
                                <input type="hidden" name="id" value="<?= (int) $operator['id'] ?>">
                                <input type="hidden" name="enabled" value="<?= $operator['enabled'] ? 'false' : 'true' ?>">
                                <button type="submit" class="btn btn--sm btn--ghost"><?= $operator['enabled'] ? 'Disable' : 'Enable' ?></button>
                            </form>
                            <form method="post" action="<?= url('/settings/operators/delete') ?>" class="inline-form" data-confirm="Delete operator '<?= e((string) $operator['username']) ?>'?">
                                <?= $csrfField ?>
                                <input type="hidden" name="id" value="<?= (int) $operator['id'] ?>">
                                <button type="submit" class="btn btn--sm btn--danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <section class="section">
        <h2>Authentication</h2>
        <p class="text-muted">Configure the GUI authentication driver and FreeIPA/LDAP directory settings.</p>

        <div class="card card--wide">
            <div class="alert alert--info">
                <strong>FreeIPA / LDAP quick reference</strong>
                <ul class="help-list">
                    <li><strong>LDAP Host</strong> — IPA server FQDN (for example <code>ipa.example.com</code>), not the ProxyFusion host.</li>
                    <li><strong>Port / SSL</strong> — FreeIPA LDAPS is usually port <code>636</code> with <strong>Use SSL</strong> enabled. Use port <code>389</code> + StartTLS only if your directory requires it.</li>
                    <li><strong>Base DN</strong> — User search base, typically <code>cn=accounts,dc=example,dc=com</code>.</li>
                    <li><strong>User DN Template</strong> — Optional direct bind path with <code>%s</code> for username, for example <code>uid=%s,cn=users,cn=accounts,dc=example,dc=com</code>. Leave blank to use User Filter search instead.</li>
                    <li><strong>Bind DN</strong> — Service account DN used to read users before login, for example <code>uid=proxyfusion,cn=users,cn=accounts,dc=example,dc=com</code>.</li>
                    <li><strong>Bind Password</strong> — Service account password. Required for <em>Test LDAP Bind</em> unless a password is already saved.</li>
                    <li><strong>User Filter</strong> — LDAP filter with <code>%s</code> replaced by the login name. Default: <code>(&(uid=%s)(objectClass=person))</code>.</li>
                    <li><strong>Allowed Groups</strong> — One IPA group CN per line (for example <code>proxyfusion-admins</code>). Empty allows any authenticated LDAP user.</li>
                    <li><strong>CA Certificate Path</strong> — PEM file for TLS verification. FreeIPA default: <code>/etc/ipa/ca.crt</code>.</li>
                    <li><strong>Timeout</strong> — LDAP network and bind timeout in seconds (1–15). Failures should return quickly instead of hanging the web UI.</li>
                </ul>
            </div>

            <form method="post" action="<?= url('/settings/authentication') ?>" class="form form--grid" id="auth-settings-form"
                  data-busy-on-submit data-busy-label="Saving settings…">
                <?= $csrfField ?>

                <div class="form-group form-actions--full">
                    <label for="driver">Authentication Driver</label>
                    <select id="driver" name="driver" required>
                        <?php foreach ($drivers as $driver): ?>
                            <option value="<?= e($driver) ?>" <?= ($old['driver'] ?? $authSettings['driver'] ?? 'local') === $driver ? 'selected' : '' ?>><?= e($driver) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="text-muted text-small">Use <code>ldap_or_local</code> for FreeIPA login with a local break-glass operator fallback.</p>
                </div>

                <div class="form-group">
                    <label for="host">LDAP Host</label>
                    <input type="text" id="host" name="host" maxlength="255" placeholder="ipa.example.com" value="<?= e((string) ($old['host'] ?? $ldap['host'] ?? '')) ?>">
                    <p class="text-muted text-small">Directory server FQDN reachable from this ProxyFusion host.</p>
                </div>

                <div class="form-group">
                    <label for="port">LDAP Port</label>
                    <input type="number" id="port" name="port" min="1" max="65535" value="<?= e((string) ($old['port'] ?? $ldap['port'] ?? 636)) ?>">
                    <p class="text-muted text-small">Use <code>636</code> for LDAPS, <code>389</code> for StartTLS/plain LDAP.</p>
                </div>

                <div class="form-group form-group--checkbox">
                    <label><input type="checkbox" name="use_ssl" value="1" <?= (int) ($old['use_ssl'] ?? $ldap['use_ssl'] ?? 1) === 1 ? 'checked' : '' ?>> Use SSL (LDAPS)</label>
                </div>

                <div class="form-group form-group--checkbox">
                    <label><input type="checkbox" name="use_starttls" value="1" <?= (int) ($old['use_starttls'] ?? $ldap['use_starttls'] ?? 0) === 1 ? 'checked' : '' ?>> Use StartTLS</label>
                </div>

                <div class="form-group form-actions--full">
                    <label for="base_dn">Base DN</label>
                    <input type="text" id="base_dn" name="base_dn" maxlength="255" placeholder="cn=accounts,dc=example,dc=com" value="<?= e((string) ($old['base_dn'] ?? $ldap['base_dn'] ?? '')) ?>">
                    <p class="text-muted text-small">Search base for user lookups when User DN Template is empty.</p>
                </div>

                <div class="form-group form-actions--full">
                    <label for="user_dn_template">User DN Template</label>
                    <input type="text" id="user_dn_template" name="user_dn_template" maxlength="255" placeholder="uid=%s,cn=users,cn=accounts,dc=example,dc=com" value="<?= e((string) ($old['user_dn_template'] ?? $ldap['user_dn_template'] ?? '')) ?>">
                    <p class="text-muted text-small">Optional. Use <code>%s</code> as the login name placeholder.</p>
                </div>

                <div class="form-group form-actions--full">
                    <label for="bind_dn">Bind DN</label>
                    <input type="text" id="bind_dn" name="bind_dn" maxlength="255" placeholder="uid=proxyfusion,cn=users,cn=accounts,dc=example,dc=com" value="<?= e((string) ($old['bind_dn'] ?? $ldap['bind_dn'] ?? '')) ?>">
                    <p class="text-muted text-small">Read-only service account DN used for directory searches and the bind test.</p>
                </div>

                <div class="form-group form-actions--full">
                    <label for="bind_password">Bind Password<?= ($authSettings['bind_password_configured'] ?? false) ? ' (leave blank to keep current)' : '' ?></label>
                    <input type="password" id="bind_password" name="bind_password" maxlength="128" autocomplete="new-password">
                </div>

                <div class="form-group form-actions--full">
                    <label for="user_filter">User Filter</label>
                    <input type="text" id="user_filter" name="user_filter" maxlength="255" value="<?= e((string) ($old['user_filter'] ?? $ldap['user_filter'] ?? '(&(uid=%s)(objectClass=person))')) ?>">
                    <p class="text-muted text-small">Used when User DN Template is empty. Must contain <code>%s</code> for the username.</p>
                </div>

                <div class="form-group form-actions--full">
                    <label for="allowed_groups">Allowed Groups</label>
                    <textarea id="allowed_groups" name="allowed_groups" rows="4" placeholder="One group name per line"><?= e((string) $allowedGroups) ?></textarea>
                    <p class="text-muted text-small">Leave empty to allow any authenticated LDAP user.</p>
                </div>

                <div class="form-group">
                    <label for="group_attribute">Group Attribute</label>
                    <input type="text" id="group_attribute" name="group_attribute" maxlength="64" value="<?= e((string) ($old['group_attribute'] ?? $ldap['group_attribute'] ?? 'memberOf')) ?>">
                </div>

                <div class="form-group">
                    <label for="timeout">Timeout (seconds)</label>
                    <input type="number" id="timeout" name="timeout" min="1" max="15" value="<?= e((string) ($old['timeout'] ?? $ldap['timeout'] ?? 5)) ?>">
                    <p class="text-muted text-small">Maximum wait for LDAP connect and bind (1–15).</p>
                </div>

                <div class="form-group form-actions--full">
                    <label for="ca_cert">CA Certificate Path</label>
                    <input type="text" id="ca_cert" name="ca_cert" maxlength="255" placeholder="/etc/ipa/ca.crt" value="<?= e((string) ($old['ca_cert'] ?? $ldap['ca_cert'] ?? '')) ?>">
                    <p class="text-muted text-small">Required when TLS validation is enabled. Must be readable by the PHP-FPM user.</p>
                </div>

                <div class="form-group form-group--checkbox">
                    <label><input type="checkbox" name="require_valid_cert" value="1" <?= (int) ($old['require_valid_cert'] ?? $ldap['require_valid_cert'] ?? 1) === 1 ? 'checked' : '' ?>> Require valid TLS certificate</label>
                </div>

                <div class="form-actions form-actions--full">
                    <button type="button" class="btn btn--secondary" id="ldap-test-button" data-url="<?= url('/settings/authentication/test') ?>">Test LDAP Bind</button>
                    <button type="submit" class="btn btn--primary">Save Authentication Settings</button>
                </div>

                <div id="ldap-test-result" class="form-actions--full" hidden aria-live="polite"></div>
            </form>
        </div>
    </section>
<?php endif; ?>
