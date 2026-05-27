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

Run a backup before every upgrade. The script installer preserves `config/config.php`, `storage/proxyfusion.sqlite`, logs, and PHP session files.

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

## ProxySQL Safety

- Keep ProxySQL Admin bound to localhost unless a dedicated management network is required.
- Use strong non-default ProxySQL Admin credentials.
- Confirm which instance is active before user or config changes.
- Review audit events and `storage/logs/app.log` after destructive actions.

## Troubleshooting

- `502 Bad Gateway`: check `php-fpm`, socket `/run/php-fpm/proxyfusion.sock`, and `/etc/php-fpm.d/proxyfusion.conf`.
- Setup write failure: check ownership/mode on `/opt/proxyfusion/config` and SELinux denials.
- Session/CSRF failure: check `session.save_path` and permissions on `/opt/proxyfusion/storage/sessions`.
- Instance connection failure: verify host, port 6032, credentials, and `httpd_can_network_connect_db`.
