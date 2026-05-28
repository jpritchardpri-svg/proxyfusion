# ProxyFusion

ProxyFusion is an internal ProxySQL administration GUI for AlmaLinux 9. It connects to one selected ProxySQL Admin Interface at a time and supports storing multiple ProxySQL instances in a local SQLite application database.

## Requirements

- AlmaLinux 9 or compatible RHEL 9 host
- Nginx, PHP-FPM, PHP 8.3
- PHP extensions: `pdo`, `pdo_mysql`, `pdo_sqlite`, `json`, `mbstring`, `openssl`, `ldap`
- firewalld and SELinux enabled for the supported hardened install path
- ProxySQL Admin Interface reachable from the ProxyFusion host, usually `127.0.0.1:6032`

## Quick Install

```bash
sudo dnf install -y git
git clone <repository-url> /tmp/proxyfusion
cd /tmp/proxyfusion/ProxyFusion
sudo bash install/install.sh --domain proxyfusion.internal
```

By default the installer restricts Nginx and firewalld access to RFC1918 management networks:

- `10.0.0.0/8`
- `172.16.0.0/12`
- `192.168.0.0/16`

Use repeatable `--allow-cidr` flags for a stricter management range:

```bash
sudo bash install/install.sh \
  --domain proxyfusion.internal \
  --allow-cidr 10.20.30.0/24
```

## First Setup

Open `http://proxyfusion.internal/` from an allowed management network and complete the setup wizard. The wizard creates:

- `config/config.php` for app settings, auth, and the encryption key
- `storage/proxyfusion.sqlite` for ProxySQL instance definitions
- the first/default ProxySQL instance

The initial install is HTTP-capable for internal first-run setup. If you place ProxyFusion behind internal TLS later, set `session.secure` to `true`, update `app.url`, and add trusted reverse proxy IPs under `security.trusted_proxies`.

## Proxy Instances

Use **Instances** to add unlimited ProxySQL Admin Interface connections. The dashboard, user management, config actions, and health checks always target the selected active instance. The active instance is shown in the top bar and can be switched there.

ProxySQL instance passwords are encrypted in SQLite using the key in `config/config.php`. Protect both files and back them up together.

## Production Operations

Read `docs/OPERATIONS.md` before production rollout. Minimum production checks:

- Confirm `/health` returns `ok` from an allowed management network.
- Confirm firewalld only permits configured management CIDRs.
- Confirm SELinux labels allow `config/` and `storage/` writes.
- Back up `config/config.php` and `storage/proxyfusion.sqlite`.
- Review `/var/log/proxyfusion/change.log` and `/var/log/proxyfusion/error.log` after changes.

## RPM Build

```bash
cd ProxyFusion
bash rpm/build-rpm.sh
sudo dnf install ~/rpmbuild/RPMS/noarch/proxyfusion-1.0.0-1.el9.noarch.rpm
```

After RPM install, review `/etc/nginx/conf.d/proxyfusion.conf` and restrict `server_name`/CIDRs for your environment.

## Logs

All ProxyFusion logs are written under `/var/log/proxyfusion/`:

| File | Contents |
|------|----------|
| `error.log` | Application errors, warnings, and operational diagnostics |
| `access.log` | Login, logout, and failed authentication attempts |
| `change.log` | Production-changing operator actions |
| `install.log` | Package install script and setup wizard events |

Nginx continues to use its own access/error logs. Log rotation: `/etc/logrotate.d/proxyfusion`

## License

MIT
# ProxyFusion

Lightweight ProxySQL administration GUI for AlmaLinux 9.

ProxyFusion connects to the ProxySQL Admin Interface (MySQL protocol, port **6032**) and provides a focused web UI for monitoring and managing common ProxySQL tasks. It is **not** a replacement for the full ProxySQL Admin interface or a general database management tool.

## Features (v1)

### Dashboard
- ProxySQL version and uptime
- Backend server status (`runtime_mysql_servers`)
- Hostgroup summary
- Connection pool statistics
- Top queries from `stats_mysql_query_digest`
- Active users from `stats_mysql_users`
- Runtime vs disk configuration status

### User Management
- List, add, edit, and delete `mysql_users`
- Enable/disable users
- Change default hostgroup and password

### Configuration Actions
- `LOAD MYSQL USERS TO RUNTIME`
- `SAVE MYSQL USERS TO DISK`
- `LOAD MYSQL SERVERS TO RUNTIME`
- `SAVE MYSQL SERVERS TO DISK`
- `LOAD MYSQL QUERY RULES TO RUNTIME`
- `SAVE MYSQL QUERY RULES TO DISK`

## Requirements

| Component | Version |
|-----------|---------|
| OS | AlmaLinux 9 |
| PHP | 8.3+ with PDO, pdo_mysql, json, mbstring |
| Web server | Nginx |
| ProxySQL | Admin interface on port 6032 |

## Security

- PDO prepared statements for all parameterized queries
- Whitelisted SQL only — no arbitrary query execution
- CSRF tokens on all POST requests
- Session-based authentication (local admin and optional FreeIPA/LDAP)
- HTML output escaping via `e()` helper
- Form input validation
- No `shell_exec()`, no `eval()`
- Security headers via Nginx
- Restricted filesystem permissions and `open_basedir`

## Project Structure

```
ProxyFusion/
├── app/
│   ├── Controllers/     # Request handlers
│   ├── Models/          # ProxySQL data access (whitelisted SQL)
│   ├── Views/           # PHP templates
│   ├── Helpers/         # Router, CSRF, session, validation
│   └── Database/        # PDO connection layer
├── config/              # Application configuration
├── public/              # Web root (index.php)
├── storage/             # SQLite database and PHP sessions
├── assets/              # CSS and JavaScript
├── install/             # install.sh
├── systemd/             # systemd unit files
├── rpm/                 # RPM packaging
└── docs/                # Documentation
```

## Quick Install (AlmaLinux 9)

```bash
sudo dnf install -y git rsync
git clone <repository-url> /tmp/proxyfusion
cd /tmp/proxyfusion
sudo bash install/install.sh --domain proxyfusion.example.com
```

Open `http://proxyfusion.example.com/` and complete the setup wizard.

## RPM Install

```bash
rpmbuild -ba rpm/proxyfusion.spec
sudo dnf install ~/rpmbuild/RPMS/noarch/proxyfusion-1.0.0-1.el9.noarch.rpm
sudo systemctl enable --now nginx php-fpm proxyfusion.service
```

## Configuration

After installation, configuration is stored in `/opt/proxyfusion/config/config.php` (created by the setup wizard).

The wizard configures:
1. **Application settings** — URL, timezone
2. **ProxySQL admin connection** — host, port 6032, credentials
3. **ProxyFusion login** — local GUI administrator (bcrypt hashed)

## ProxySQL Prerequisites

Ensure the ProxySQL admin interface is accessible:

```sql
-- Default admin credentials (change in production!)
-- Connect: mysql -h 127.0.0.1 -P 6032 -u admin -padmin
```

Grant network access if ProxyFusion runs on a different host:

```
admin-admin_credentials=admin:admin
mysql-ifaces=0.0.0.0:6032
```

## Post-Change Workflow

After modifying `mysql_users` via ProxyFusion:

1. **LOAD MYSQL USERS TO RUNTIME** — apply changes
2. **SAVE MYSQL USERS TO DISK** — persist across ProxySQL restarts

Use the **Config Actions** page for these operations.

## TLS

The install script configures HTTP only. For production, add TLS:

```bash
sudo dnf install certbot python3-certbot-nginx
sudo certbot --nginx -d proxyfusion.example.com
```

Update `app.url` in config and ensure `session.secure` is `true`.

## Logging

All ProxyFusion logs are written under `/var/log/proxyfusion/` (`error.log`, `access.log`, `change.log`, `install.log`).

## Troubleshooting

| Issue | Check |
|-------|-------|
| 502 Bad Gateway | `systemctl status php-fpm nginx`; confirm socket `/run/php-fpm/proxyfusion.sock` |
| open_basedir errors | Ensure `app/` and `config/` are included in PHP-FPM pool config |
| ProxySQL connection failed | Port 6032, credentials, SELinux (`httpd_can_network_connect_db`) |
| Permission denied on config | `chown proxyfusion:proxyfusion /opt/proxyfusion/config/config.php` |
| Setup wizard loops | Ensure `auth.password_hash` is set in config.php |

## License

MIT
