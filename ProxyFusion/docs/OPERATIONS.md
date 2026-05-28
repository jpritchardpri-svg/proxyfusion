# ProxyFusion Operations

## Clean Install Verification

After running `install/install.sh`, verify:

```bash
sudo systemctl status nginx php-fpm proxyfusion-perms.service proxyfusion.service
sudo nginx -t
sudo ls -ld /opt/proxyfusion/config /opt/proxyfusion/storage /opt/proxyfusion/storage/sessions
sudo firewall-cmd --list-rich-rules
curl -fsS http://proxyfusion.internal/health
```

The setup wizard must create `/opt/proxyfusion/config/config.php` and `/opt/proxyfusion/storage/proxyfusion.sqlite`.

## Backups

Back up app config and SQLite together. The SQLite database contains encrypted ProxySQL instance credentials; the config contains the encryption key.

```bash
sudo /opt/proxyfusion/scripts/backup-config.sh
```

Keep backups on encrypted storage with restricted access.

## Restore

1. Stop PHP-FPM and Nginx.
2. Restore `config/config.php` and `storage/proxyfusion.sqlite` from the same backup set.
3. Run `sudo systemctl start proxyfusion-perms.service`.
4. Restart PHP-FPM and Nginx.
5. Check `/health`.

## Upgrades

Run a backup before every upgrade. The script installer preserves `config/config.php`, `storage/proxyfusion.sqlite`, `/var/log/proxyfusion/`, and PHP session files.

```bash
sudo /opt/proxyfusion/install/upgrade.sh --domain proxyfusion.internal --allow-cidr 10.20.30.0/24
```

For RPM upgrades, verify local `.rpmnew` or `.rpmsave` config files and re-run the clean install checks.

## Rollback

1. Restore the previous application package or install the previous RPM.
2. Restore the matching config and SQLite backup.
3. Restart `php-fpm` and `nginx`.
4. Confirm the active ProxySQL instance and `/health` status.

## Uninstall

The uninstall script preserves config and SQLite by default:

```bash
sudo /opt/proxyfusion/install/uninstall.sh
```

To remove all data:

```bash
sudo PRESERVE_DATA=0 /opt/proxyfusion/install/uninstall.sh
```

## Internal TLS

ProxyFusion does not request public certificates. If internal TLS is required, terminate TLS at an internal reverse proxy or Nginx configuration managed by your PKI. Then update:

- `app.url` to `https://...`
- `session.secure` to `true`
- `security.trusted_proxies` with explicit reverse proxy IPs if using `X-Forwarded-Proto`

## Nginx routing

The installer blocks direct HTTP access to source directories (`app/`, `storage/`, etc.). The pattern must **not** include `config` as a path prefix — that would block the application route `POST /config/action` with HTTP 403 while `GET /config` still works.

After changing `proxyfusion.nginx.conf`, reload Nginx:

```bash
sudo nginx -t && sudo systemctl reload nginx
```

## ProxySQL Configuration Backups

Module-aware ProxySQL config snapshots are stored in SQLite and mirrored to `/var/backups/proxyfusion/config/`.

Supported modules:

- `mysql_users`
- `mysql_servers` (includes `mysql_replication_hostgroups`)
- `mysql_query_rules`
- `global_variables` (non-`mysql-` variables)
- `mysql_variables` (`mysql-` prefixed variables)
- `scheduler`
- `proxysql_servers`

Pre-change backups are created automatically as `pre-change-YYYYMMDD-HHMMSS` before:

- LOAD / SAVE / reload config actions
- ProxySQL user, server, and hostgroup CRUD

Restore flow is strict:

1. Select backup
2. Compare against current config tables
3. Confirm restore
4. Write backup data to config tables only
5. Optional LOAD TO RUNTIME
6. Health check
7. Optional SAVE TO DISK

Runtime tables are never written directly.

Manage backups from the **Backups** page in the GUI or download/import JSON files for off-host retention.

Download files are stored flat under `/var/backups/proxyfusion/config/` (for example `instance-1-pre-change-20260528-140534.json`). PHP-FPM `open_basedir` must include `/var/backups/proxyfusion` (not only the `config/` subdirectory).

If backups fail with an `open_basedir` error on an existing host:

```bash
sudo mkdir -p /var/backups/proxyfusion/config
sudo chown -R proxyfusion:nginx /var/backups/proxyfusion
sudo chmod 0750 /var/backups/proxyfusion /var/backups/proxyfusion/config
sudo sed -i 's|/var/backups/proxyfusion/config|/var/backups/proxyfusion|g' /etc/php-fpm.d/proxyfusion.conf
sudo systemctl restart php-fpm
```

## ProxySQL Safety

- Keep ProxySQL Admin bound to localhost unless a dedicated management network is required.
- Use strong non-default ProxySQL Admin credentials.
- Confirm which instance is active before user or config changes.
- Review `/var/log/proxyfusion/change.log` and `/var/log/proxyfusion/error.log` after destructive actions.

## FreeIPA / LDAP Authentication

ProxyFusion can authenticate GUI users against FreeIPA (or any LDAP directory with a compatible schema). Local authentication remains available as break-glass when `auth.driver` is `ldap_or_local`.

### Prerequisites

1. Install the PHP LDAP extension (`php-ldap`).
2. Create a dedicated FreeIPA service account with permission to read user entries.
3. Optionally create an IPA group (for example `proxyfusion-admins`) and restrict GUI access with `ldap.allowed_groups`.
4. Ensure PHP-FPM can reach the IPA server on LDAPS (`636`) or LDAP+StartTLS (`389`).

### Example configuration

After completing the setup wizard, edit `/opt/proxyfusion/config/config.php`:

```php
'auth' => [
    'driver' => 'ldap_or_local',
    'username' => 'admin',
    'password_hash' => '...',
],
'ldap' => [
    'host' => 'ipa.example.com',
    'port' => 636,
    'use_ssl' => true,
    'base_dn' => 'cn=accounts,dc=example,dc=com',
    'user_dn_template' => 'uid=%s,cn=users,cn=accounts,dc=example,dc=com',
    'bind_dn' => 'uid=proxyfusion,cn=users,cn=accounts,dc=example,dc=com',
    'bind_password_encrypted' => '...',
    'allowed_groups' => ['proxyfusion-admins'],
    'require_valid_cert' => true,
    'ca_cert' => '/etc/ipa/ca.crt',
],
```

Encrypt the service account password after setup:

```bash
sudo -u proxyfusion php -r '
define("PROXYFUSION_ROOT", "/opt/proxyfusion");
require "/opt/proxyfusion/app/bootstrap.php";
echo App\Helpers\Crypto::encrypt("service-account-password"), PHP_EOL;
'
```

Store the output in `ldap.bind_password_encrypted` and remove `ldap.bind_password`.

### Drivers

| Driver | Behavior |
|--------|----------|
| `local` | Config-file administrator only (default) |
| `ldap` | FreeIPA/LDAP users only |
| `ldap_or_local` | LDAP first, then local admin fallback |

### SELinux and networking

LDAP outbound connections require:

```bash
sudo setsebool -P httpd_can_network_connect 1
```

ProxySQL admin access still uses `httpd_can_network_connect_db`.

### Verification

```bash
sudo ldapsearch -H ldaps://ipa.example.com -b "cn=accounts,dc=example,dc=com" \
  -D "uid=proxyfusion,cn=users,cn=accounts,dc=example,dc=com" -W \
  "(uid=testuser)" uid memberOf
```

Then sign in at `/login` with a permitted IPA user.

## Troubleshooting

- `502 Bad Gateway`: check `php-fpm`, socket `/run/php-fpm/proxyfusion.sock`, and `/etc/php-fpm.d/proxyfusion.conf`.
- Setup write failure: check ownership/mode on `/opt/proxyfusion/config` and SELinux denials.
- Session/CSRF failure: check `session.save_path` and permissions on `/opt/proxyfusion/storage/sessions`.
- Instance connection failure: verify host, port 6032, credentials, and `httpd_can_network_connect_db`.
