#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
INSTALL_ROOT="${INSTALL_ROOT:-/opt/proxyfusion}"

if [[ "${EUID}" -ne 0 ]]; then
    echo "This script must be run as root." >&2
    exit 1
fi

if [[ -x "${INSTALL_ROOT}/scripts/backup-config.sh" ]]; then
    "${INSTALL_ROOT}/scripts/backup-config.sh"
fi

bash "${SCRIPT_DIR}/install.sh" "$@"
