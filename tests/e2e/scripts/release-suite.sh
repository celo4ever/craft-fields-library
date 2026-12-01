#!/usr/bin/env bash
# The browser suite at a release candidate (docs/internal/records/UPGRADES.md §7, step 5): the E2E fixture site rebuilt
# from clean at the candidate, then the read-only specs and the write specs (between db.sh snapshot and restore) in
# Chromium, Firefox and WebKit, each run reported by Playwright's JSON reporter. A spec file that fails is run again
# once, alone: a timing spec can miss its budget under the load of the whole suite, and a failure
# that holds alone is a real one. The result is browser-<sha>.json beside the test sites, which bin/release reads;
# the exit code is 1 when a spec still fails.
#
# Usage: FL_E2E_SITE_ROOT=/path/to/craft-base-e2e tests/e2e/scripts/release-suite.sh      (on the host, at the candidate)
set -uo pipefail
e2e="$(cd "$(dirname "$0")/.." && pwd)"
plugin="$(cd "$e2e/../.." && pwd)"
site_root="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"
fixture="$site_root/plugins/fields-library"
sites="${FL_TEST_SITES_ROOT:-$(cd "$plugin/../../.." && pwd)/test-sites}"
sha="$(git -C "$plugin" rev-parse HEAD)"

# The specs run from this checkout against the fixture site, so both must be the candidate, committed.
if [ -n "$(git -C "$plugin" status --porcelain --untracked-files=no)" ]; then
  echo "This checkout has uncommitted changes: the suite runs the candidate as committed." >&2; exit 65
fi
if [ "$(git -C "$fixture" rev-parse HEAD 2>/dev/null)" != "$sha" ]; then
  echo "The fixture site's plugin is not at the candidate: git -C $fixture checkout --detach $sha" >&2; exit 65
fi
if [ -n "$(git -C "$fixture/docs/internal" status --porcelain 2>/dev/null)" ]; then
  echo "The fixture site's notes have uncommitted changes: the seed reads their fixtures." >&2; exit 65
fi
name="$(awk '/^name:/ { print $2; exit }' "$site_root/.ddev/config.yaml")"
base="https://$name.ddev.site"
out="$sites/browser-$sha"
mkdir -p "$out"
[ -s "$HOME/.nvm/nvm.sh" ] && . "$HOME/.nvm/nvm.sh" >/dev/null && nvm use 26 >/dev/null 2>&1

echo "== the fixture site from clean at ${sha:0:7} =="
FL_E2E_SITE_ROOT="$site_root" "$fixture/tests/e2e/scripts/reset-fixture-site.sh" >"$out/reset.log" 2>&1 || { echo "The reset failed: $out/reset.log" >&2; exit 70; }
FL_E2E_SITE_ROOT="$site_root" "$fixture/tests/e2e/scripts/seed-fixture-site.sh" >"$out/seed.log" 2>&1 || { echo "The seed failed: $out/seed.log" >&2; exit 70; }

read_only="$(ls "$e2e/specs" | grep -v -- -write- | sed 's|^|specs/|' | tr '\n' ' ')"
writing="$(ls "$e2e/specs" | grep -- -write- | sed 's|^|specs/|' | tr '\n' ' ')"

# One run: the spec files on one engine, with the config's workers, its JSON in $out/<label>.json.
suite() {
  local label="$1" engine="$2"; shift 2
  (cd "$e2e" && PLAYWRIGHT_JSON_OUTPUT_NAME="$out/$label.json" FL_E2E_BASE_URL="$base" FL_E2E_SITE_ROOT="$site_root" \
    npx playwright test "$@" --project="$engine" --reporter=json >"$out/$label.log" 2>&1)
}
failed_files() {
  python3 - "$1" <<'PY'
import json, sys
def walk(suite):
    for spec in suite.get('specs', []):
        if any(test.get('status') == 'unexpected' for test in spec.get('tests', [])):
            yield 'specs/' + spec['file'].split('specs/')[-1]
    for child in suite.get('suites', []):
        yield from walk(child)
try:
    data = json.load(open(sys.argv[1]))
except (OSError, ValueError):
    sys.exit(0)
print(' '.join(sorted({f for s in data.get('suites', []) for f in walk(s)})))
PY
}
# Runs a set of specs, then once more, alone, the files that failed; the write specs restore the database around each.
run_set() {
  local kind="$1" engine="$2" specs="$3" again
  [ "$kind" = write ] && "$fixture/tests/e2e/scripts/db.sh" snapshot >/dev/null 2>&1
  # shellcheck disable=SC2086
  suite "$engine-$kind" "$engine" $specs
  [ "$kind" = write ] && "$fixture/tests/e2e/scripts/db.sh" restore >/dev/null 2>&1
  again="$(failed_files "$out/$engine-$kind.json")"
  if [ -n "$again" ]; then
    [ "$kind" = write ] && "$fixture/tests/e2e/scripts/db.sh" snapshot >/dev/null 2>&1
    # shellcheck disable=SC2086
    suite "$engine-$kind-again" "$engine" $again
    [ "$kind" = write ] && "$fixture/tests/e2e/scripts/db.sh" restore >/dev/null 2>&1
  fi
  echo "  $engine $kind: done${again:+, run again: $again}"
}
for engine in chromium firefox webkit; do
  echo "== $engine =="
  run_set read "$engine" "$read_only"
  run_set write "$engine" "$writing"
done

python3 - "$out" "$sites/browser-$sha.json" "$sha" <<'PY'
import datetime, json, os, sys
out, target, sha = sys.argv[1:]
def load(name):
    try:
        return json.load(open(os.path.join(out, name + '.json')))
    except (OSError, ValueError):
        return None
engines = {}
for engine in ('chromium', 'firefox', 'webkit'):
    row = {'expected': 0, 'unexpected': 0, 'flaky': 0, 'skipped': 0, 'passedAgain': 0, 'missing': []}
    for kind in ('read', 'write'):
        first, again = load(f'{engine}-{kind}'), load(f'{engine}-{kind}-again')
        if first is None:
            row['missing'].append(kind)
            continue
        stats = first['stats']
        for field in ('expected', 'flaky', 'skipped'):
            row[field] += stats.get(field, 0)
        failed = stats.get('unexpected', 0)
        if again is not None:
            still = again['stats'].get('unexpected', 0)
            row['passedAgain'] += failed - still
            row['expected'] += failed - still
            failed = still
        row['unexpected'] += failed
    engines[engine] = row
ok = all(r['unexpected'] == 0 and not r['missing'] for r in engines.values())
json.dump({'sha': sha, 'date': datetime.datetime.now().isoformat(timespec='seconds'), 'ok': ok, 'engines': engines}, open(target, 'w'), indent=1)
for engine, r in engines.items():
    print(f"{engine}: {r['expected']} passed ({r['passedAgain']} on their second run), {r['unexpected']} failed, {r['flaky']} flaky, {r['skipped']} skipped"
          + (f", no report for {', '.join(r['missing'])}" if r['missing'] else ''))
print(target)
sys.exit(0 if ok else 1)
PY
