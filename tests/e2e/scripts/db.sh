#!/usr/bin/env bash
# Snapshot and restore the DDEV database around e2e runs that write (docs/specs/P4-CONTRACTS.md §9).
# Usage: scripts/db.sh snapshot | restore  (snapshot replaces an existing e2e-pre)
# A write spec also rewrites Project Config's files (a Brand loaded and loaded back, a preset saved) and, loading a
# Brand, the site's Brand stylesheet, which a database restore leaves behind; restore then writes both back from the
# restored database, the authority, so they match it as they did at snapshot time.
set -euo pipefail
cd "$(dirname "$0")/../../../../.."
case "${1:-}" in
  snapshot) ddev snapshot --cleanup --name e2e-pre -y >/dev/null 2>&1 || true; ddev snapshot --name e2e-pre ;;
  restore) ddev snapshot restore e2e-pre && ddev craft project-config/write && ddev craft fields-library/brand/export ;;
  *) echo "usage: $0 snapshot|restore" >&2; exit 64 ;;
esac
