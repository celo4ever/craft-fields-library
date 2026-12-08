#!/usr/bin/env bash
# The browser suite at a release candidate (docs/internal/records/UPGRADES.md §7, step 5): the E2E fixture site rebuilt
# from clean at the candidate, then the read-only specs in Chromium, Firefox and WebKit (a Playwright run per engine,
# FL_E2E_WORKERS workers, 1 by default: the three engines at once saturate the fixture site and take as long) and the
# write specs one engine at a time between db.sh snapshot and restore, each run reported by Playwright's JSON reporter.
# A spec file that fails is run again once, alone, on its engine: the load of the whole suite can make a spec miss a
# timeout, and a failure that holds alone is a real one. A time on this machine, loaded by the other DDEV projects,
# says nothing about the release, so none fails it: the performance budgets (P-performance, Chromium) are measured last
# and reported apart, and the times the specs hold the editor to (timing.ts) are recorded (FL_E2E_TIMINGS=report) and
# reported with them. The whole run takes about four hours, so it waits for the owner's go. The result is
# browser-<sha>.json beside the test sites, which bin/release reads; the exit code is 1 when a spec still fails.
#
# Usage: FL_E2E_SITE_ROOT=/path/to/fields-library-e2e tests/e2e/scripts/release-suite.sh      (on the host, at the candidate)
set -uo pipefail
e2e="$(cd "$(dirname "$0")/.." && pwd)"
plugin="$(cd "$e2e/../.." && pwd)"
site_root="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"
fixture="$site_root/plugins/fields-library"
sites="${FL_TEST_SITES_ROOT:-$(cd "$plugin/../../.." && pwd)/test-sites}"
workers="${FL_E2E_WORKERS:-1}"
sha="$(git -C "$plugin" rev-parse HEAD)"

# The specs run from this checkout against the fixture site, so both must be the candidate, committed.
if [ -n "$(git -C "$plugin" status --porcelain --untracked-files=no)" ]; then
  echo "This checkout has uncommitted changes: the suite runs the candidate as committed." >&2; exit 65
fi
if [ "$(git -C "$fixture" rev-parse HEAD 2>/dev/null)" != "$sha" ]; then
  echo "The fixture site's plugin is not at the candidate: git -C $fixture checkout --detach $sha" >&2; exit 65
fi
# Its worktree at the candidate is not enough: the site must load it, which its checkout's composer.json no longer
# says once the site installs a published version.
if [ "$(cd "$site_root/vendor/celo4ever/craft-fields-library" 2>/dev/null && pwd -P)" != "$(cd "$fixture" && pwd -P)" ]; then
  echo "The fixture site does not run its plugin worktree (vendor/celo4ever/craft-fields-library): FL_E2E_SITE_ROOT=$site_root $fixture/tests/e2e/scripts/fixture-composer.sh" >&2; exit 65
fi
if [ -n "$(git -C "$fixture/docs/internal" status --porcelain 2>/dev/null)" ]; then
  echo "The fixture site's notes have uncommitted changes: the seed reads their fixtures." >&2; exit 65
fi
# Through Mutagen, the burst of writes the suite causes (Craft's caches, compiled templates and logs) jams its staging,
# and Twig then fails to write a compiled template: those paths stay out of the sync (README, «Setting up
# fields-library-e2e once»).
mutagen="$site_root/.ddev/mutagen/mutagen.yml"
if [ -f "$mutagen" ] && ! grep -q '"/storage/runtime"' "$mutagen"; then
  echo "The fixture site syncs storage/runtime through Mutagen: add the ignores $e2e/README.md lists («Setting up fields-library-e2e once»), then ddev mutagen reset && ddev restart." >&2; exit 65
fi
name="$(awk '/^name:/ { print $2; exit }' "$site_root/.ddev/config.yaml")"
base="https://$name.ddev.site"
out="$sites/browser-$sha"
mkdir -p "$out"
[ -s "$HOME/.nvm/nvm.sh" ] && . "$HOME/.nvm/nvm.sh" >/dev/null && nvm use 26 >/dev/null 2>&1

echo "== the fixture site from clean at ${sha:0:7} =="
FL_E2E_SITE_ROOT="$site_root" "$fixture/tests/e2e/scripts/reset-fixture-site.sh" >"$out/reset.log" 2>&1 || { echo "The reset failed: $out/reset.log" >&2; exit 70; }
FL_E2E_SITE_ROOT="$site_root" "$fixture/tests/e2e/scripts/seed-fixture-site.sh" >"$out/seed.log" 2>&1 || { echo "The seed failed: $out/seed.log" >&2; exit 70; }

specs() { ls "$e2e/specs" | grep "$@" | sed 's|^|specs/|' | tr '\n' ' '; }
read_only="$(specs -v -e -write- -e P-performance)"
writing="$(specs -e -write-)"
db() { "$fixture/tests/e2e/scripts/db.sh" "$1" >/dev/null 2>&1; }

# One Playwright run, its JSON in $out/<label>.json: the label, the projects and workers as options, then spec files.
suite() {
  local label="$1"; shift
  (cd "$e2e" && PLAYWRIGHT_JSON_OUTPUT_NAME="$out/$label.json" FL_E2E_BASE_URL="$base" FL_E2E_SITE_ROOT="$site_root" \
    FL_E2E_TIMINGS=report npx playwright test "$@" --reporter=json >"$out/$label.log" 2>&1)
}
# The spec files of one engine that failed in a run's JSON.
failed() {
  python3 - "$out/$1.json" "$2" <<'PY'
import json, sys
def walk(suite):
    for spec in suite.get('specs', []):
        if any(t.get('status') == 'unexpected' and t.get('projectName') == sys.argv[2] for t in spec.get('tests', [])):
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

# A run per engine, since global setup signs every engine of a run in at its start and Craft ends a session idle for
# its userSessionDuration (an hour): an engine waiting behind the others would start signed out.
for engine in chromium firefox webkit; do
  echo "== read-only, $engine, $workers workers =="
  # shellcheck disable=SC2086
  suite "read-$engine" --project="$engine" --workers="$workers" $read_only
  again="$(failed "read-$engine" "$engine")"
  # shellcheck disable=SC2086
  [ -z "$again" ] || { suite "read-again-$engine" --project="$engine" --workers=1 $again; echo "  $engine run again: $again"; }
done

for engine in chromium firefox webkit; do
  echo "== write, $engine =="
  db snapshot
  # shellcheck disable=SC2086
  suite "write-$engine" --project="$engine" --workers=1 $writing
  db restore
  again="$(failed "write-$engine" "$engine")"
  if [ -n "$again" ]; then
    db snapshot
    # shellcheck disable=SC2086
    suite "write-again-$engine" --project="$engine" --workers=1 $again
    db restore
    echo "  $engine run again: $again"
  fi
done

echo "== performance budgets, measured apart =="
suite performance --project=chromium --workers=1 specs/P-performance.spec.ts

python3 - "$out" "$sites/browser-$sha.json" "$sha" "$e2e/known-failures.json" <<'PY'
import datetime, json, os, sys
out, target, sha, known_file = sys.argv[1:]
def load(name):
    try:
        return json.load(open(os.path.join(out, name + '.json')))
    except (OSError, ValueError):
        return None
def tests(data, engine):
    def walk(suite):
        for spec in suite.get('specs', []):
            for test in spec.get('tests', []):
                if test.get('projectName') == engine:
                    yield spec, test
        for child in suite.get('suites', []):
            yield from walk(child)
    return [pair for s in (data or {}).get('suites', []) for pair in walk(s)]
def count(data, engine, status):
    return sum(1 for _, test in tests(data, engine) if test.get('status') == status)
def by_status(data, engine, status):
    return {(os.path.basename(spec['file']), spec['title']) for spec, test in tests(data, engine) if test.get('status') == status}
# A failure tests/e2e/known-failures.json names, its engine, spec file and title with its cause, is reported as known and
# fails nothing; one that passes again is reported so its entry is removed.
known = json.load(open(known_file)).get('known', []) if os.path.exists(known_file) else []
engines = {}
for engine in ('chromium', 'firefox', 'webkit'):
    row = {'expected': 0, 'unexpected': 0, 'flaky': 0, 'skipped': 0, 'passedAgain': 0, 'missing': [], 'known': [], 'knownPassed': []}
    causes = {(k['file'], k['title']): k['cause'] for k in known if k.get('engine') == engine}
    passed = set()
    for first_name, again_name in ((f'read-{engine}', f'read-again-{engine}'), (f'write-{engine}', f'write-again-{engine}')):
        first, again = load(first_name), load(again_name)
        if first is None:
            row['missing'].append(first_name)
            continue
        for status in ('expected', 'flaky', 'skipped'):
            row[status] += count(first, engine, status)
        failed = by_status(first, engine, 'unexpected')
        passed |= by_status(first, engine, 'expected')
        if again is not None:
            still = by_status(again, engine, 'unexpected')
            row['passedAgain'] += len(failed - still)
            row['expected'] += len(failed - still)
            passed |= failed - still
            failed = still
        row['known'] += [{'file': f, 'test': title, 'cause': causes[(f, title)]} for f, title in sorted(failed) if (f, title) in causes]
        row['unexpected'] += sum(1 for key in failed if key not in causes)
    row['knownPassed'] = [{'file': f, 'test': title} for f, title in sorted(causes) if (f, title) in passed]
    engines[engine] = row
performance = load('performance')
budgets = {'passed': count(performance, 'chromium', 'expected'), 'overBudget': [
    {'test': spec['title'], 'error': ((test['results'][-1].get('error') or {}).get('message') or '').splitlines()[0][:200]}
    for spec, test in tests(performance, 'chromium') if test.get('status') == 'unexpected']} if performance else None
# The times the specs recorded (timing.ts), from every run of every engine, each test's once.
measured = {}
for engine in ('chromium', 'firefox', 'webkit'):
    for name in (f'read-{engine}', f'read-again-{engine}', f'write-{engine}', f'write-again-{engine}'):
        for spec, test in tests(load(name), engine):
            notes = list(test.get('annotations', [])) + [a for r in test.get('results', []) for a in r.get('annotations', [])]
            for note in notes:
                if note.get('type') != 'timing':
                    continue
                try:
                    t = json.loads(note.get('description') or '')
                except ValueError:
                    continue
                measured[(engine, spec['file'], spec['title'], t.get('what'))] = {'engine': engine, 'test': spec['title'], **t}
over = sorted((t for t in measured.values() if t.get('ms', 0) >= t.get('limit', 0)), key=lambda t: -t.get('ms', 0))
timings = {'measured': len(measured), 'over': over}
ok = all(r['unexpected'] == 0 and not r['missing'] for r in engines.values())
json.dump({'sha': sha, 'date': datetime.datetime.now().isoformat(timespec='seconds'), 'ok': ok, 'engines': engines,
           'performance': budgets, 'timings': timings}, open(target, 'w'), indent=1)
for engine, r in engines.items():
    print(f"{engine}: {r['expected']} passed ({r['passedAgain']} on their second run), {r['unexpected']} failed, {len(r['known'])} known, {r['flaky']} flaky, {r['skipped']} skipped"
          + (f", no report for {', '.join(r['missing'])}" if r['missing'] else ''))
    for k in r['known']:
        print(f"  known: {k['file']} › {k['test']}: {k['cause']}")
    for k in r['knownPassed']:
        print(f"  known failure now passes, remove its entry: {k['file']} › {k['test']}")
print('performance budgets: ' + ('not measured' if budgets is None else f"{budgets['passed']} within, " + (
    '; '.join(o['error'] for o in budgets['overBudget']) or 'none over')))
print(f"timings, not a gate: {timings['measured']} measured, {len(over)} over" + (
    f" (the worst: {over[0]['what']}, {over[0]['ms']} ms against {over[0]['limit']} ms in {over[0]['engine']})" if over else ''))
print(target)
sys.exit(0 if ok else 1)
PY
