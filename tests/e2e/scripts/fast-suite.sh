#!/usr/bin/env bash
# Fast diff-aware local browser runner for day-to-day checks (not the release gate, which remains release-suite.sh).
# Uses specs-for.mjs to select only the Chromium specs affected by <base>..HEAD (or core smoke specs with --smoke),
# caches the fixture seed stamp so reset+seed (~3-5 min) is skipped when pins and seed scripts match and specs-for
# reports reseed=false, runs read-only specs across FL_E2E_WORKERS workers (6 by default), alone.json specs on 1 worker,
# and write specs on 1 worker between db.sh snapshot and db.sh restore.
#
# Usage:
#   FL_E2E_SITE_ROOT=/path/to/fields-library-e2e tests/e2e/scripts/fast-suite.sh [--base <ref>] [--smoke] [--reseed]
set -euo pipefail

base_ref="origin/main"
smoke_only=0
force_reseed=0
while [ "$#" -gt 0 ]; do
  case "$1" in
    --base) base_ref="${2:?--base requires a git ref}"; shift 2 ;;
    --smoke) smoke_only=1; shift ;;
    --reseed) force_reseed=1; shift ;;
    *) echo "usage: fast-suite.sh [--base <ref>] [--smoke] [--reseed]" >&2; exit 64 ;;
  esac
done

e2e="$(cd "$(dirname "$0")/.." && pwd)"
plugin="$(cd "$e2e/../.." && pwd)"
site_root="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"
fixture="$site_root/plugins/fields-library"
workers="${FL_E2E_WORKERS:-6}"
stamp_file="$site_root/.fl-e2e-seeded"
started_at="$(date +%s)"

[ -s "$HOME/.nvm/nvm.sh" ] && . "$HOME/.nvm/nvm.sh" >/dev/null && nvm use 26 >/dev/null 2>&1 || true

name="$(awk '/^name:/ { print $2; exit }' "$site_root/.ddev/config.yaml")"
base_url="https://$name.ddev.site"
plugin_schema="$(sed -n "s/.*public string \$schemaVersion = '\([^']*\)';.*/\1/p" "$plugin/src/BaseFields.php" 2>/dev/null)"

seed_stamp="$(python3 - "$e2e/fixture.json" "$e2e/scripts/seed-fixture-site.sh" "$e2e/scripts/seed-fixture-content.php" "$plugin_schema" <<'PY'
import hashlib, json, sys
fx = json.load(open(sys.argv[1]))
h = hashlib.sha256()
for path in sys.argv[2:4]:
    h.update(open(path, 'rb').read())
print(json.dumps({
    'site': fx['site'],
    'notes': fx['notes']['commit'],
    'fixtures': fx['notes']['fixtures'],
    'schema': sys.argv[4],
    'seedSha': h.hexdigest()[:16],
}, sort_keys=True))
PY
)"

selection_json="$(node "$e2e/scripts/specs-for.mjs" "$base_ref" HEAD --json)"
read -r needs_reseed is_full selected_files <<<"$(python3 -c '
import json, sys
d = json.loads(sys.stdin.read())
print("1" if d.get("reseed") else "0", "1" if d.get("full") else "0", " ".join(s["file"] for s in d.get("specs", [])))
' <<<"$selection_json")"

if [ "$smoke_only" -eq 1 ] || [ -z "$selected_files" ]; then
  if [ "$smoke_only" -eq 1 ]; then
    selected_files="smoke.spec.ts S-site.spec.ts E-brand.spec.ts D-presets.spec.ts"
    echo "== fast-suite: --smoke selection =="
  else
    echo "== fast-suite: no specs affected by $base_ref..HEAD; running smoke.spec.ts =="
    selected_files="smoke.spec.ts"
  fi
elif [ "$is_full" -eq 1 ]; then
  echo "== fast-suite: diff touches a full surface; running Chromium specs only (use release-suite.sh for release gate) =="
fi

current_stamp=""
[ -f "$stamp_file" ] && current_stamp="$(cat "$stamp_file")"
if [ "$force_reseed" -eq 1 ] || [ "$needs_reseed" -eq 1 ] || [ "$current_stamp" != "$seed_stamp" ]; then
  echo "== fast-suite: resetting and seeding fixture site =="
  FL_E2E_SITE_ROOT="$site_root" "$fixture/tests/e2e/scripts/reset-fixture-site.sh"
  FL_E2E_SITE_ROOT="$site_root" "$fixture/tests/e2e/scripts/seed-fixture-site.sh"
  printf '%s\n' "$seed_stamp" >"$stamp_file"
else
  echo "== fast-suite: reusing seeded fixture site (pins & seed scripts match) =="
fi

alone_list="$(python3 -c 'import json, sys; print(" ".join(e["file"] for e in json.load(open(sys.argv[1]))["alone"]))' "$e2e/alone.json")"
read_specs=""
alone_specs=""
write_specs=""
for f in $selected_files; do
  [ "$f" = "P-performance.spec.ts" ] && continue
  if [[ "$f" == *-write-* ]]; then
    write_specs="$write_specs specs/$f"
  elif [[ " $alone_list " == *" $f "* ]]; then
    alone_specs="$alone_specs specs/$f"
  else
    read_specs="$read_specs specs/$f"
  fi
done

run_pw() {
  local label="$1"; shift
  echo "== fast-suite: $label =="
  (cd "$e2e" && FL_E2E_BASE_URL="$base_url" FL_E2E_SITE_ROOT="$site_root" FL_E2E_OUTPUT="$e2e/test-results/fast-$label" \
    npx playwright test "$@" --project=chromium)
}

db() { "$fixture/tests/e2e/scripts/db.sh" "$1" >/dev/null; }

# shellcheck disable=SC2086
[ -n "${read_specs// /}" ] && run_pw "read" --workers="$workers" $read_specs
# shellcheck disable=SC2086
[ -n "${alone_specs// /}" ] && run_pw "alone" --workers=1 $alone_specs
if [ -n "${write_specs// /}" ]; then
  db snapshot
  trap 'db restore' EXIT
  # shellcheck disable=SC2086
  run_pw "write" --workers=1 $write_specs
  db restore
  trap - EXIT
fi

elapsed="$(( $(date +%s) - started_at ))"
echo "== fast-suite: passed in $((elapsed / 60))m$((elapsed % 60))s =="
