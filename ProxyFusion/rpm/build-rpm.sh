#!/usr/bin/env bash
#
# Build ProxyFusion RPM on AlmaLinux 9
#
set -euo pipefail

VERSION="1.0.0"
NAME="proxyfusion"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PARENT_DIR="$(dirname "${SCRIPT_DIR}")"
BASE_NAME="$(basename "${SCRIPT_DIR}")"
BUILD_DIR="${HOME}/rpmbuild"

log() { echo "[build-rpm] $*"; }

mkdir -p "${BUILD_DIR}"/{BUILD,RPMS,SOURCES,SPECS,SRPMS}

TARBALL="${BUILD_DIR}/SOURCES/${NAME}-${VERSION}.tar.gz"
STAGING="${BUILD_DIR}/SOURCES/${NAME}-${VERSION}"

log "Creating source tarball..."
rm -rf "${STAGING}"
mkdir -p "${STAGING}"
rsync -a \
    --exclude='.git' \
    --exclude='config/config.php' \
    --exclude='storage/*.sqlite' \
    --exclude='storage/*.sqlite-*' \
    --exclude='storage/logs/*.log' \
    --exclude='storage/sessions/*' \
    "${SCRIPT_DIR}/" "${STAGING}/"
tar -czf "${TARBALL}" -C "${BUILD_DIR}/SOURCES" "${NAME}-${VERSION}"

log "Building RPM..."
rpmbuild -ba "${SCRIPT_DIR}/rpm/proxyfusion.spec"

log "Done. Install with:"
echo "  sudo dnf install ${BUILD_DIR}/RPMS/noarch/${NAME}-${VERSION}-1.el9.noarch.rpm"
