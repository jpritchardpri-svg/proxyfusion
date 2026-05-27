#!/usr/bin/env bash
#
# ProxyFusion installation script for AlmaLinux 9
#
set -euo pipefail

DOMAIN="proxyfusion.local"
INSTALL_ROOT="/opt/proxyfusion"
NGINX_CONF="/etc/nginx/conf.d/proxyfusion.conf"
PHP_FPM_SOCK="/run/php-fpm/proxyfusion.sock"
WEB_USER="nginx"
APP_USER="proxyfusion"
LISTEN_ADDRESS="0.0.0.0"
LISTEN_PORT="80"
ALLOW_CIDRS=("10.0.0.0/8" "172.16.0.0/12" "192.168.0.0/16")

log() {
    echo "[ProxyFusion] $*"
}

usage() {
    cat <<EOF
Usage: sudo bash install/install.sh [options]

Options:
  --domain NAME           Nginx server_name (default: proxyfusion.local)
  --listen-address ADDR   Address Nginx listens on (default: 0.0.0.0)
  --listen-port PORT      Port Nginx listens on (default: 80)
  --allow-cidr CIDR       Management CIDR allowed through Nginx/firewalld.
                          Repeat to allow multiple CIDRs. Defaults to RFC1918.
  -h, --help              Show this help.
EOF
}

require_root() {
    if [[ "${EUID}" -ne 0 ]]; then
        echo "This script must be run as root." >&2
        exit 1
    fi
}

parse_args() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            --help|-h)
                usage
                exit 0
                ;;
            --domain)
                [[ $# -ge 2 ]] || { echo "--domain requires a value." >&2; exit 1; }
                DOMAIN="$2"
                shift 2
                ;;
            --listen-address)
                [[ $# -ge 2 ]] || { echo "--listen-address requires a value." >&2; exit 1; }
                LISTEN_ADDRESS="$2"
                shift 2
                ;;
            --listen-port)
                [[ $# -ge 2 ]] || { echo "--listen-port requires a value." >&2; exit 1; }
                LISTEN_PORT="$2"
                shift 2
                ;;
            --allow-cidr)
                [[ $# -ge 2 ]] || { echo "--allow-cidr requires a value." >&2; exit 1; }
                if [[ "${ALLOW_CIDRS[*]}" == "10.0.0.0/8 172.16.0.0/12 192.168.0.0/16" ]]; then
                    ALLOW_CIDRS=()
                fi
                ALLOW_CIDRS+=("$2")
                shift 2
                ;;
            *)
                echo "Unknown option: $1" >&2
                usage
                exit 1
                ;;
        esac
    done

    validate_args
}

validate_args() {
    if [[ ! "${DOMAIN}" =~ ^[A-Za-z0-9._-]+$ ]]; then
        echo "Invalid --domain value." >&2
        exit 1
    fi

    if ! [[ "${LISTEN_PORT}" =~ ^[0-9]+$ ]] || (( LISTEN_PORT < 1 || LISTEN_PORT > 65535 )); then
        echo "Invalid --listen-port value." >&2
        exit 1
    fi

    for cidr in "${ALLOW_CIDRS[@]}"; do
        if [[ ! "${cidr}" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}/[0-9]{1,2}$ ]]; then
            echo "Invalid --allow-cidr value: ${cidr}" >&2
            exit 1
        fi
    done
}

install_packages() {
    log "Installing required packages..."
    if dnf -q module list php:8.3 &>/dev/null; then
        dnf module enable -y php:8.3
    fi
    dnf install -y nginx php php-fpm php-pdo php-mysqlnd php-json php-mbstring php-xml php-sqlite3 rsync policycoreutils-python-utils logrotate
    systemctl enable nginx php-fpm
}

create_user() {
    if ! getent group "${APP_USER}" >/dev/null; then
        groupadd --system "${APP_USER}"
    fi
    if ! id "${APP_USER}" &>/dev/null; then
        log "Creating system user ${APP_USER}..."
        useradd --system --gid "${APP_USER}" --home-dir "${INSTALL_ROOT}" --shell /sbin/nologin "${APP_USER}"
    fi
}

deploy_application() {
    log "Deploying application to ${INSTALL_ROOT}..."
    SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

    mkdir -p "${INSTALL_ROOT}"
    rsync -a --delete \
        --exclude='.git' \
        --exclude='config/config.php' \
        --exclude='storage/*.sqlite' \
        --exclude='storage/*.sqlite-*' \
        --exclude='storage/logs/*.log' \
        --exclude='storage/sessions/*' \
        "${SCRIPT_DIR}/" "${INSTALL_ROOT}/"

    mkdir -p "${INSTALL_ROOT}/storage/logs" "${INSTALL_ROOT}/storage/sessions" "${INSTALL_ROOT}/config"
    touch "${INSTALL_ROOT}/storage/logs/.gitkeep" "${INSTALL_ROOT}/storage/sessions/.gitkeep"

    if [[ ! -f "${INSTALL_ROOT}/config/config.php" ]]; then
        cp "${INSTALL_ROOT}/config/config.php.example" "${INSTALL_ROOT}/config/config.php"
    else
        cp -a "${INSTALL_ROOT}/config/config.php" "${INSTALL_ROOT}/config/config.php.bak.$(date +%Y%m%d%H%M%S)"
    fi

    chown -R "${APP_USER}:${WEB_USER}" "${INSTALL_ROOT}/storage"
    chown -R "${APP_USER}:${APP_USER}" "${INSTALL_ROOT}/config"
    chmod 0750 "${INSTALL_ROOT}/storage" "${INSTALL_ROOT}/storage/logs" "${INSTALL_ROOT}/storage/sessions"
    chmod 0640 "${INSTALL_ROOT}/config/config.php" 2>/dev/null || true
    chmod 0640 "${INSTALL_ROOT}"/storage/*.sqlite 2>/dev/null || true
    chown root:"${WEB_USER}" "${INSTALL_ROOT}"
    chmod 0750 "${INSTALL_ROOT}"
    chmod -R o-rwx "${INSTALL_ROOT}/app" "${INSTALL_ROOT}/assets" "${INSTALL_ROOT}/public" "${INSTALL_ROOT}/config" "${INSTALL_ROOT}/storage"
    chown -R root:"${WEB_USER}" "${INSTALL_ROOT}/app" "${INSTALL_ROOT}/assets" "${INSTALL_ROOT}/public"
    chmod -R g+rX "${INSTALL_ROOT}/app" "${INSTALL_ROOT}/assets" "${INSTALL_ROOT}/public"
    chmod 0750 "${INSTALL_ROOT}/install/"*.sh "${INSTALL_ROOT}/scripts/"*.sh 2>/dev/null || true
}

configure_php_fpm() {
    log "Configuring PHP-FPM pool..."
    POOL_FILE="/etc/php-fpm.d/proxyfusion.conf"
    cat > "${POOL_FILE}" <<EOF
[proxyfusion]
user = ${APP_USER}
group = ${WEB_USER}
listen = ${PHP_FPM_SOCK}
listen.owner = nginx
listen.group = nginx
listen.mode = 0660
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
php_admin_value[open_basedir] = ${INSTALL_ROOT}/app:${INSTALL_ROOT}/config:${INSTALL_ROOT}/public:${INSTALL_ROOT}/assets:${INSTALL_ROOT}/storage:/tmp
php_admin_flag[expose_php] = off
php_admin_flag[display_errors] = off
php_admin_value[session.use_strict_mode] = 1
php_admin_value[session.save_path] = ${INSTALL_ROOT}/storage/sessions
php_admin_value[session.gc_maxlifetime] = 3600
EOF
}

configure_nginx() {
    log "Configuring Nginx virtual host for ${DOMAIN}..."
    local allow_rules=""
    for cidr in "${ALLOW_CIDRS[@]}"; do
        allow_rules+="        allow ${cidr};"$'\n'
    done

    cat > "${NGINX_CONF}" <<EOF
limit_req_zone \$binary_remote_addr zone=proxyfusion_login:10m rate=5r/m;

server {
    listen ${LISTEN_ADDRESS}:${LISTEN_PORT};
    server_name ${DOMAIN};

    root ${INSTALL_ROOT}/public;
    index index.php;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:;" always;

${allow_rules}        deny all;

    location /assets/ {
        alias ${INSTALL_ROOT}/assets/;
        expires 7d;
        access_log off;
    }

    location = /health {
${allow_rules}        deny all;
        try_files \$uri /index.php?\$query_string;
    }

    location ~ ^/(login|setup)$ {
        limit_req zone=proxyfusion_login burst=5 nodelay;
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \\.php\$ {
        include fastcgi_params;
        fastcgi_pass unix:${PHP_FPM_SOCK};
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param HTTPS \$https if_not_empty;
        fastcgi_param HTTP_X_FORWARDED_PROTO \$scheme;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\\. {
        deny all;
    }

    location ~ ^/(app|config|storage|install|rpm|systemd|docs|scripts)/ {
        deny all;
    }
}
EOF
}

configure_logrotate() {
    log "Configuring log rotation..."
    cp "${INSTALL_ROOT}/rpm/proxyfusion.logrotate" /etc/logrotate.d/proxyfusion
}

configure_selinux() {
    if command -v getenforce &>/dev/null && [[ "$(getenforce)" != "Disabled" ]]; then
        log "Applying SELinux contexts..."
        semanage fcontext -a -t httpd_sys_content_t "${INSTALL_ROOT}(/.*)?" 2>/dev/null || true
        semanage fcontext -a -t httpd_sys_rw_content_t "${INSTALL_ROOT}/storage(/.*)?" 2>/dev/null || true
        semanage fcontext -a -t httpd_sys_rw_content_t "${INSTALL_ROOT}/config(/.*)?" 2>/dev/null || true
        restorecon -Rv "${INSTALL_ROOT}" || true
        setsebool -P httpd_can_network_connect_db 1
    fi
}

configure_firewall() {
    if systemctl is-active firewalld &>/dev/null; then
        log "Restricting firewalld access to management CIDRs..."
        for cidr in "${ALLOW_CIDRS[@]}"; do
            firewall-cmd --permanent --add-rich-rule="rule family=ipv4 source address=${cidr} port protocol=tcp port=${LISTEN_PORT} accept"
        done
        firewall-cmd --reload
    fi
}

install_systemd() {
    log "Installing systemd units..."
    cp "${INSTALL_ROOT}/systemd/proxyfusion-perms.service" /etc/systemd/system/
    cp "${INSTALL_ROOT}/rpm/proxyfusion.service" /etc/systemd/system/
    systemctl daemon-reload
    systemctl enable proxyfusion-perms.service
    systemctl enable proxyfusion.service
}

start_services() {
    log "Starting services..."
    systemctl restart php-fpm
    nginx -t
    systemctl restart nginx
    systemctl start proxyfusion-perms.service
    systemctl start proxyfusion.service
}

print_summary() {
    cat <<EOF

ProxyFusion installation complete.

  URL:      http://${DOMAIN}:${LISTEN_PORT}/
  App root: ${INSTALL_ROOT}
  Logs:     ${INSTALL_ROOT}/storage/logs/app.log
  SQLite:   ${INSTALL_ROOT}/storage/proxyfusion.sqlite
  PHP-FPM:  unix:${PHP_FPM_SOCK}
  Allowed:  ${ALLOW_CIDRS[*]}

Next steps:
  1. Open http://${DOMAIN}:${LISTEN_PORT}/ from an allowed management network
  2. Complete the setup wizard and create the first ProxySQL instance
  3. Add internal TLS at your reverse proxy if required

EOF
}

main() {
    parse_args "$@"
    require_root
    install_packages
    create_user
    deploy_application
    configure_php_fpm
    configure_nginx
    configure_logrotate
    configure_selinux
    configure_firewall
    install_systemd
    start_services
    print_summary
}

main "$@"
#!/usr/bin/env bash
#
# ProxyFusion installation script for AlmaLinux 9
#
# Usage: sudo ./install/install.sh --domain proxyfusion.example.com
#
set -euo pipefail

DOMAIN="proxyfusion.local"
INSTALL_ROOT="/opt/proxyfusion"
NGINX_CONF="/etc/nginx/conf.d/proxyfusion.conf"
PHP_FPM_SOCK="/run/php-fpm/proxyfusion.sock"
WEB_USER="nginx"
APP_USER="proxyfusion"
LISTEN_ADDRESS="0.0.0.0"
LISTEN_PORT="80"
ALLOW_CIDRS=("10.0.0.0/8" "172.16.0.0/12" "192.168.0.0/16")

log() {
    echo "[ProxyFusion] $*"
}

require_root() {
    if [[ "${EUID}" -ne 0 ]]; then
        echo "This script must be run as root." >&2
        exit 1
    fi
}

parse_args() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            --help|-h)
                usage
                exit 0
                ;;
            --domain)
                [[ $# -ge 2 ]] || { echo "--domain requires a value." >&2; exit 1; }
                DOMAIN="$2"
                shift 2
                ;;
            --listen-address)
                [[ $# -ge 2 ]] || { echo "--listen-address requires a value." >&2; exit 1; }
                LISTEN_ADDRESS="$2"
                shift 2
                ;;
            --listen-port)
                [[ $# -ge 2 ]] || { echo "--listen-port requires a value." >&2; exit 1; }
                LISTEN_PORT="$2"
                shift 2
                ;;
            --allow-cidr)
                [[ $# -ge 2 ]] || { echo "--allow-cidr requires a value." >&2; exit 1; }
                if [[ "${ALLOW_CIDRS[*]}" == "10.0.0.0/8 172.16.0.0/12 192.168.0.0/16" ]]; then
                    ALLOW_CIDRS=()
                fi
                ALLOW_CIDRS+=("$2")
                shift 2
                ;;
            *)
                echo "Unknown option: $1" >&2
                usage
                exit 1
                ;;
        esac
    done

    validate_args
}

usage() {
    cat <<EOF
Usage: sudo bash install/install.sh [options]

Options:
  --domain NAME           Nginx server_name (default: proxyfusion.local)
  --listen-address ADDR   Address Nginx listens on (default: 0.0.0.0)
  --listen-port PORT      Port Nginx listens on (default: 80)
  --allow-cidr CIDR       Management CIDR allowed through Nginx/firewalld.
                          Repeat to allow multiple CIDRs. Defaults to RFC1918.
  -h, --help              Show this help.
EOF
}

validate_args() {
    if [[ ! "${DOMAIN}" =~ ^[A-Za-z0-9._-]+$ ]]; then
        echo "Invalid --domain value." >&2
        exit 1
    fi

    if ! [[ "${LISTEN_PORT}" =~ ^[0-9]+$ ]] || (( LISTEN_PORT < 1 || LISTEN_PORT > 65535 )); then
        echo "Invalid --listen-port value." >&2
        exit 1
    fi

    for cidr in "${ALLOW_CIDRS[@]}"; do
        if [[ ! "${cidr}" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}/[0-9]{1,2}$ ]]; then
            echo "Invalid --allow-cidr value: ${cidr}" >&2
            exit 1
        fi
    done
}

install_packages() {
    log "Installing required packages..."
    if dnf -q module list php:8.3 &>/dev/null; then
        dnf module enable -y php:8.3
    fi
    dnf install -y nginx php php-fpm php-pdo php-mysqlnd php-json php-mbstring php-xml php-sqlite3 rsync policycoreutils-python-utils
    systemctl enable nginx php-fpm
}

create_user() {
    if ! getent group "${APP_USER}" >/dev/null; then
        groupadd --system "${APP_USER}"
    fi
    if ! id "${APP_USER}" &>/dev/null; then
        log "Creating system user ${APP_USER}..."
        useradd --system --gid "${APP_USER}" --home-dir "${INSTALL_ROOT}" --shell /sbin/nologin "${APP_USER}"
    fi
}

deploy_application() {
    log "Deploying application to ${INSTALL_ROOT}..."
    SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

    mkdir -p "${INSTALL_ROOT}"
    rsync -a --delete \
        --exclude='.git' \
        --exclude='config/config.php' \
        --exclude='storage/*.sqlite' \
        --exclude='storage/*.sqlite-*' \
        --exclude='storage/logs/*.log' \
        --exclude='storage/sessions/*' \
        "${SCRIPT_DIR}/" "${INSTALL_ROOT}/"

    mkdir -p "${INSTALL_ROOT}/storage/logs"
    mkdir -p "${INSTALL_ROOT}/storage/sessions"
    mkdir -p "${INSTALL_ROOT}/config"
    touch "${INSTALL_ROOT}/storage/logs/.gitkeep"
    touch "${INSTALL_ROOT}/storage/sessions/.gitkeep"

    if [[ ! -f "${INSTALL_ROOT}/config/config.php" ]]; then
        cp "${INSTALL_ROOT}/config/config.php.example" "${INSTALL_ROOT}/config/config.php"
    else
        cp -a "${INSTALL_ROOT}/config/config.php" "${INSTALL_ROOT}/config/config.php.bak.$(date +%Y%m%d%H%M%S)"
    fi

    chown -R "${APP_USER}:${WEB_USER}" "${INSTALL_ROOT}/storage"
    chown -R "${APP_USER}:${APP_USER}" "${INSTALL_ROOT}/config"
    chmod 0750 "${INSTALL_ROOT}/storage"
    chmod 0750 "${INSTALL_ROOT}/storage/logs"
    chmod 0750 "${INSTALL_ROOT}/storage/sessions"
    chmod 0640 "${INSTALL_ROOT}/config/config.php" 2>/dev/null || true
    chmod 0640 "${INSTALL_ROOT}"/storage/*.sqlite 2>/dev/null || true
    chmod -R o-rwx "${INSTALL_ROOT}/app" "${INSTALL_ROOT}/config" "${INSTALL_ROOT}/storage"
    chown -R root:"${APP_USER}" "${INSTALL_ROOT}/app"
    chmod -R g+rX "${INSTALL_ROOT}/app"
    chmod 0750 "${INSTALL_ROOT}/install/"*.sh "${INSTALL_ROOT}/scripts/"*.sh 2>/dev/null || true
}

configure_php_fpm() {
    log "Configuring PHP-FPM pool..."
    POOL_FILE="/etc/php-fpm.d/proxyfusion.conf"
    cat > "${POOL_FILE}" <<EOF
[proxyfusion]
user = ${APP_USER}
group = ${WEB_USER}
listen = ${PHP_FPM_SOCK}
listen.owner = nginx
listen.group = nginx
listen.mode = 0660
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
php_admin_value[open_basedir] = ${INSTALL_ROOT}/app:${INSTALL_ROOT}/config:${INSTALL_ROOT}/public:${INSTALL_ROOT}/assets:${INSTALL_ROOT}/storage:/tmp
php_admin_flag[expose_php] = off
php_admin_flag[display_errors] = off
php_admin_value[session.use_strict_mode] = 1
php_admin_value[session.save_path] = ${INSTALL_ROOT}/storage/sessions
php_admin_value[session.gc_maxlifetime] = 3600
EOF
}

configure_nginx() {
    log "Configuring Nginx virtual host for ${DOMAIN}..."
    local allow_rules=""
    for cidr in "${ALLOW_CIDRS[@]}"; do
        allow_rules+="        allow ${cidr};"$'\n'
    done

    cat > "${NGINX_CONF}" <<EOF
limit_req_zone \$binary_remote_addr zone=proxyfusion_login:10m rate=5r/m;

server {
    listen ${LISTEN_ADDRESS}:${LISTEN_PORT};
    server_name ${DOMAIN};

    root ${INSTALL_ROOT}/public;
    index index.php;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:;" always;

${allow_rules}        deny all;

    location /assets/ {
        alias ${INSTALL_ROOT}/assets/;
        expires 7d;
        access_log off;
    }

    location = /health {
${allow_rules}        deny all;
        try_files \$uri /index.php?\$query_string;
    }

    location ~ ^/(login|setup)$ {
        limit_req zone=proxyfusion_login burst=5 nodelay;
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \\.php\$ {
        include fastcgi_params;
        fastcgi_pass unix:${PHP_FPM_SOCK};
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param HTTPS \$https if_not_empty;
        fastcgi_param HTTP_X_FORWARDED_PROTO \$scheme;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\\. {
        deny all;
    }

    location ~ ^/(app|config|storage|install|rpm|systemd|docs)/ {
        deny all;
    }
}
EOF
}

configure_selinux() {
    if command -v getenforce &>/dev/null && [[ "$(getenforce)" != "Disabled" ]]; then
        log "Applying SELinux contexts..."
        semanage fcontext -a -t httpd_sys_content_t "${INSTALL_ROOT}(/.*)?" 2>/dev/null || true
        semanage fcontext -a -t httpd_sys_rw_content_t "${INSTALL_ROOT}/storage(/.*)?" 2>/dev/null || true
        semanage fcontext -a -t httpd_sys_rw_content_t "${INSTALL_ROOT}/config(/.*)?" 2>/dev/null || true
        restorecon -Rv "${INSTALL_ROOT}" || true
        setsebool -P httpd_can_network_connect_db 1
    fi
}

configure_firewall() {
    if systemctl is-active firewalld &>/dev/null; then
        log "Restricting firewalld access to management CIDRs..."
        for cidr in "${ALLOW_CIDRS[@]}"; do
            firewall-cmd --permanent --add-rich-rule="rule family=ipv4 source address=${cidr} port protocol=tcp port=${LISTEN_PORT} accept"
        done
        firewall-cmd --reload
    fi
}

install_systemd() {
    log "Installing systemd units..."
    cp "${INSTALL_ROOT}/systemd/proxyfusion-perms.service" /etc/systemd/system/
    cp "${INSTALL_ROOT}/rpm/proxyfusion.service" /etc/systemd/system/
    systemctl daemon-reload
    systemctl enable proxyfusion-perms.service
    systemctl enable proxyfusion.service
}

start_services() {
    log "Starting services..."
    systemctl restart php-fpm
    nginx -t
    systemctl restart nginx
    systemctl start proxyfusion-perms.service
    systemctl start proxyfusion.service
}

print_summary() {
    cat <<EOF

ProxyFusion installation complete.

  URL:      http://${DOMAIN}:${LISTEN_PORT}/
  App root: ${INSTALL_ROOT}
  Logs:     ${INSTALL_ROOT}/storage/logs/app.log
  SQLite:   ${INSTALL_ROOT}/storage/proxyfusion.sqlite
  PHP-FPM:  unix:${PHP_FPM_SOCK}
  Allowed:  ${ALLOW_CIDRS[*]}

Next steps:
  1. Open http://${DOMAIN}:${LISTEN_PORT}/ from an allowed management network
  2. Complete the setup wizard and create the first ProxySQL instance
  3. Add internal TLS at your reverse proxy if required

EOF
}

main() {
    require_root
    parse_args "$@"
    install_packages
    create_user
    deploy_application
    configure_php_fpm
    configure_nginx
    configure_selinux
    configure_firewall
    install_systemd
    start_services
    print_summary
}

main "$@"
