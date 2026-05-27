#!/usr/bin/env bash
set -euo pipefail

INSTALL_ROOT="${INSTALL_ROOT:-/opt/proxyfusion}"
PRESERVE_DATA="${PRESERVE_DATA:-1}"

if [[ "${EUID}" -ne 0 ]]; then
    echo "This script must be run as root." >&2
    exit 1
fi

systemctl disable --now proxyfusion.service proxyfusion-perms.service 2>/dev/null || true
rm -f /etc/systemd/system/proxyfusion.service
rm -f /etc/systemd/system/proxyfusion-perms.service
rm -f /etc/nginx/conf.d/proxyfusion.conf
rm -f /etc/php-fpm.d/proxyfusion.conf
rm -f /etc/logrotate.d/proxyfusion
systemctl daemon-reload
systemctl reload nginx php-fpm 2>/dev/null || true

if [[ "${PRESERVE_DATA}" == "1" ]]; then
    echo "Preserving ${INSTALL_ROOT}/config and ${INSTALL_ROOT}/storage."
    find "${INSTALL_ROOT}" -mindepth 1 -maxdepth 1 \
        ! -name config \
        ! -name storage \
        -exec rm -rf {} +
else
    rm -rf "${INSTALL_ROOT}"
fi

echo "ProxyFusion uninstall complete."
