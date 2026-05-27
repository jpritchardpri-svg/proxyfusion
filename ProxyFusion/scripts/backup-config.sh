#!/usr/bin/env bash
set -euo pipefail

INSTALL_ROOT="${INSTALL_ROOT:-/opt/proxyfusion}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/proxyfusion}"
STAMP="$(date +%Y%m%d%H%M%S)"
DEST="${BACKUP_DIR}/proxyfusion-${STAMP}.tar.gz"

mkdir -p "${BACKUP_DIR}"
chmod 0750 "${BACKUP_DIR}"

FILES=()
[[ -f "${INSTALL_ROOT}/config/config.php" ]] && FILES+=("config/config.php")
[[ -f "${INSTALL_ROOT}/storage/proxyfusion.sqlite" ]] && FILES+=("storage/proxyfusion.sqlite")

if [[ ${#FILES[@]} -eq 0 ]]; then
    echo "No ProxyFusion config or SQLite database found to back up." >&2
    exit 1
fi

tar -czf "${DEST}" -C "${INSTALL_ROOT}" "${FILES[@]}"

chmod 0640 "${DEST}"
echo "Created ${DEST}"
