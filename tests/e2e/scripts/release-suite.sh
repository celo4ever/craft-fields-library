#!/usr/bin/env bash
# The browser suite at a release candidate (docs/internal/records/UPGRADES.md §7, step 5): the E2E fixture site rebuilt
# from clean at the candidate, then the read-only specs per engine (a Playwright run per engine, one engine at a time,
# since the engines at once saturate the fixture site and take as long: FL_E2E_WORKERS workers, 4 by default, each
# signed in on its own (test.ts); then the files tests/e2e/alone.json lists, which wait a set time for what a page does
# in real time, on one worker with nothing else running) and the write specs one engine at a time on one worker between
# db.sh snapshot and restore, each run reported by Playwright's JSON reporter.
#
# The release gate, the default: Chromium runs every spec, WebKit the spec files tests/e2e/engines.json lists, what a
# visitor's browser runs on the site and the CP opened and saving in it. The other specs (the editor's
# whole matrix, the axe audits of every page and preset) behave the same in every engine: in ten release suites
# (2026-12-04 to 12-11) Firefox and WebKit failed none of them for the plugin's code, only for Playwright's Firefox
# build crashing under axe on the CP, a console message or a step written for one engine. Firefox left the suite on
# 2026-12-18 (the owner's ruling, #478), which took about 16 minutes off the gate. --full runs every spec in both
# engines, the weekly run, which no release waits on.
#
# A spec file that fails is run again once, alone, on its engine: the load of the whole suite can make a spec miss a
# timeout, and a failure that holds alone is a real one. A time on this machine, loaded by the other DDEV projects,
# says nothing about the release, so none fails it: the performance budgets (P-performance, Chromium) are measured last
# and reported apart, and the times the specs hold the editor to (timing.ts) are recorded (FL_E2E_TIMINGS=report) and
# reported with them. The result is browser-<sha>.json beside the test sites, with its mode, which bin/release reads;
# the exit code is 1 when a spec still fails.
#
# A Mac on battery or in Low Power Mode slows the suite enough to miss its timeouts (1.9.4's first gate: WebKit's
# videos and the editor's budget failed on battery and passed on mains), so the suite refuses one (exit 75); host.log in
# the run's folder holds the host's power and load at its start and end, however it ends, and host-samples.log the load
# and the fixture's PHP-FPM workers every 5 s between them.
#
# Each Playwright step writes its output to a folder of the run's (FL_E2E_OUTPUT, the config's outputDir), outside the
# site's synced tree: a step records a trace of every test until its worker stops (gigabytes, thousands of frames),
# which the site's file watcher would otherwise scan, and a step's failed tests' traces stay for reading after the next
# step starts.
#
# Usage: FL_E2E_SITE_ROOT=/path/to/fields-library-e2e tests/e2e/scripts/release-suite.sh [--full]   (on the host, at the candidate)
set -uo pipefail
mode=gate
case "${1:-}" in
  '') ;;
  --full) mode=full ;;
  *) echo "usage: release-suite.sh [--full]" >&2; exit 64 ;;
esac
if command -v pmset >/dev/null; then
  batt="$(pmset -g batt)"
  case "${batt%%$'\n'*}" in
    *"'AC Power'"*) ;;
    *)
      if [ "${FL_E2E_ALLOW_BATTERY:-0}" != "1" ]; then
        echo "The Mac is on battery: plug it in (or set FL_E2E_ALLOW_BATTERY=1 to override). On battery the suite runs slow enough to miss its timeouts (pmset -g batt)." >&2; exit 75
      fi
      echo "Warning: running on battery (FL_E2E_ALLOW_BATTERY=1); timeouts may be slower." >&2
      ;;
  esac
  if [[ "$(pmset -g)" =~ lowpowermode[[:space:]]+1 ]]; then
    echo "Low Power Mode is on: turn it off (System Settings › Battery, or sudo pmset -a lowpowermode 0). It slows the suite the same way." >&2; exit 75
  fi
fi
e2e="$(cd "$(dirname "$0")/.." && pwd)"
plugin="$(cd "$e2e/../.." && pwd)"
site_root="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"
fixture="$site_root/plugins/fields-library"
sites="${FL_TEST_SITES_ROOT:-$(cd "$plugin/../../.." && pwd)/test-sites}"
workers="${FL_E2E_WORKERS:-4}"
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
# The fixture's other two checkouts are the ones tests/e2e/fixture.json declares: the site's commit, whose config the
# site-tier specs need (its tree always holds the seed's changes), and the notes' fixtures/ tree, which the seed and the
# specs read (their records move every day). A plugin change that moves private fixtures moves the notes pin with it.
pins="$(python3 -c 'import json, sys; p = json.load(open(sys.argv[1])); v = [p["site"], p["notes"]["commit"], p["notes"]["fixtures"]]; assert all(v); print(*v)' "$e2e/fixture.json" 2>/dev/null)" \
  || { echo "tests/e2e/fixture.json declares no site commit or notes pin." >&2; exit 65; }
read -r site_pin notes_pin fixtures_pin <<<"$pins"
if [ "$(git -C "$site_root" rev-parse HEAD 2>/dev/null)" != "$site_pin" ]; then
  echo "The fixture site is not at the commit tests/e2e/fixture.json pins: git -C $site_root checkout --detach $site_pin" >&2; exit 65
fi
# The reset installs from the pinned commit's Project Config, which Craft refuses for a plugin of another schema: a
# migration that raises it moves the site pin to a commit whose config/project that migration upgraded (README, «The
# fixture's three checkouts»). Read from the pin, not the tree, which holds the seed's changes.
plugin_schema="$(sed -n "s/.*public string \$schemaVersion = '\([^']*\)';.*/\1/p" "$plugin/src/BaseFields.php" 2>/dev/null)"
site_schema="$(git -C "$site_root" show "$site_pin:config/project/project.yaml" 2>/dev/null \
  | awk '/^plugins:/ { p = 1; next } p && /^[^ ]/ { p = 0 } p && /^  fields-library:/ { f = 1; next } f && /^  [^ ]/ { f = 0 } f && /^    schemaVersion:/ { gsub(/["\047]/, "", $2); print $2; exit }')"
if [ -z "$plugin_schema" ] || [ "$plugin_schema" != "$site_schema" ]; then
  echo "The fixture site's pinned Project Config expects Fields Library schema ${site_schema:-none}, the candidate's is ${plugin_schema:-none}: a fresh install refuses it. Pin a site commit whose config/project the candidate's migrations upgraded (tests/e2e/README.md, «The fixture's three checkouts»)." >&2; exit 65
fi
notes="$fixture/docs/internal"
if git -C "$notes" cat-file -e "$notes_pin^{commit}" 2>/dev/null && [ "$(git -C "$notes" rev-parse "$notes_pin:fixtures" 2>/dev/null)" != "$fixtures_pin" ]; then
  echo "tests/e2e/fixture.json's notes commit $notes_pin does not hold the fixtures tree it declares." >&2; exit 65
fi
if [ "$(git -C "$notes" rev-parse HEAD:fixtures 2>/dev/null)" != "$fixtures_pin" ]; then
  echo "The fixture site's notes do not hold the fixtures tests/e2e/fixture.json pins: git -C $notes fetch && git -C $notes checkout --detach $notes_pin" >&2; exit 65
fi
# Through Mutagen, the burst of writes the suite causes (Craft's caches, compiled templates and logs) jams its staging,
# and Twig then fails to write a compiled template: those paths stay out of the sync (README, «Setting up
# fields-library-e2e once»).
mutagen="$site_root/.ddev/mutagen/mutagen.yml"
if [ -f "$mutagen" ] && ! grep -q '"/storage/runtime"' "$mutagen"; then
  echo "The fixture site syncs storage/runtime through Mutagen: add the ignores $e2e/README.md lists («Setting up fields-library-e2e once»), then ddev mutagen reset && ddev restart." >&2; exit 65
fi
# The spec files engines.json lists, each of which must exist: a renamed spec would otherwise leave WebKit.
cross="$(python3 - "$e2e/engines.json" "$e2e/specs" <<'PY'
import json, os, sys
files = [entry['file'] for entry in json.load(open(sys.argv[1]))['crossEngine']]
missing = [f for f in files if not os.path.isfile(os.path.join(sys.argv[2], f))]
if missing:
    sys.exit('engines.json lists spec files that do not exist: ' + ', '.join(missing))
print(' '.join(files))
PY
)" || exit 65
# The read-only spec files alone.json lists, each of which must exist and be read-only.
alone="$(python3 - "$e2e/alone.json" "$e2e/specs" <<'PY'
import json, os, sys
files = [entry['file'] for entry in json.load(open(sys.argv[1]))['alone']]
wrong = [f for f in files if not os.path.isfile(os.path.join(sys.argv[2], f)) or '-write-' in f or f == 'P-performance.spec.ts']
if wrong:
    sys.exit('alone.json lists spec files that are not read-only specs: ' + ', '.join(wrong))
print(' '.join('specs/' + f for f in files))
PY
)" || exit 65
name="$(awk '/^name:/ { print $2; exit }' "$site_root/.ddev/config.yaml")"
base="https://$name.ddev.site"
# Each run its own folder, so a run again at the same commit never reads an earlier run's reports.
out="$sites/browser-$sha/$(date +%Y%m%d-%H%M%S)-$mode"
mkdir -p "$out"
# One line of the host's power and load: where pmset is missing (not macOS), its power is unknown.
host() {
  local power=unknown lpm=unknown batt
  if command -v pmset >/dev/null; then
    batt="$(pmset -g batt)"
    batt="${batt%%$'\n'*}"
    power="${batt#*\'}"
    power="${power%%\'*}"
    [[ "$(pmset -g)" =~ lowpowermode[[:space:]]+([01]) ]] && lpm="${BASH_REMATCH[1]}"
  fi
  echo "$1 $(date +%Y-%m-%dT%H:%M:%S) power: $power, lowpowermode $lpm, load $(uptime | sed 's/.*load averages*: //')" >>"$out/host.log"
}
# Every 5 s the load and the fixture's PHP-FPM workers, each with its wait channel: a CP page that stalls in a step is
# read against a busy or locked worker, or an idle server.
sampler() {
  while :; do
    {
      echo "== $(date +%H:%M:%S) $(uptime | sed 's/.*load averages*: //')"
      docker exec "ddev-$name-web" ps -C php-fpm -o pid,stat,etime,time,wchan:24,args 2>&1 | sed 1d
    } >>"$out/host-samples.log"
    sleep 5
  done
}
host start
sampler </dev/null &
sampler_pid=$!
# The host's address, interface and default-route changes while the run lasts, each message dated by route itself: a
# navigation Chromium aborts with ERR_NETWORK_CHANGED is read beside them in the summary. macOS's route; a host
# without it runs unlogged.
monitor_pid=''
if command -v route >/dev/null; then
  route -n monitor >"$out/network.log" 2>&1 </dev/null &
  monitor_pid=$!
fi
trap 'kill "$sampler_pid" ${monitor_pid:+"$monitor_pid"} 2>/dev/null; host end' EXIT
[ -s "$HOME/.nvm/nvm.sh" ] && . "$HOME/.nvm/nvm.sh" >/dev/null && nvm use 26 >/dev/null 2>&1

echo "== the fixture site from clean at ${sha:0:7}, the $mode run =="
FL_E2E_SITE_ROOT="$site_root" "$fixture/tests/e2e/scripts/reset-fixture-site.sh" >"$out/reset.log" 2>&1 || { echo "The reset failed: $out/reset.log" >&2; exit 70; }
FL_E2E_SITE_ROOT="$site_root" "$fixture/tests/e2e/scripts/seed-fixture-site.sh" >"$out/seed.log" 2>&1 || { echo "The seed failed: $out/seed.log" >&2; exit 70; }

specs() { ls "$e2e/specs" | grep "$@" | sed 's|^|specs/|' | tr '\n' ' '; }
read_only=""
for file in $(specs -v -e -write- -e P-performance); do
  case " $alone " in *" $file "*) ;; *) read_only="$read_only $file" ;; esac
done
writing="$(specs -e -write-)"
# An engine's share of a list of spec files: all of it in Chromium and in the full run, else the files engines.json lists.
share() {
  local engine="$1"; shift
  if [ "$engine" = chromium ] || [ "$mode" = full ]; then echo "$*"; return; fi
  local file kept=""
  for file in "$@"; do
    case " $cross " in *" ${file#specs/} "*) kept="$kept $file" ;; esac
  done
  echo "$kept"
}
db() { "$fixture/tests/e2e/scripts/db.sh" "$1" >/dev/null 2>&1; }

# One Playwright run, its JSON in $out/<label>.json and its output (failed tests' traces, the audits' reports) in
# $out/<label>/: the label, the projects and workers as options, then spec files.
suite() {
  local label="$1"; shift
  (cd "$e2e" && PLAYWRIGHT_JSON_OUTPUT_NAME="$out/$label.json" FL_E2E_OUTPUT="$out/$label" FL_E2E_BASE_URL="$base" \
    FL_E2E_SITE_ROOT="$site_root" FL_E2E_TIMINGS=report npx playwright test "$@" --reporter=json >"$out/$label.log" 2>&1)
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
# Playwright given no spec file runs them all, the write specs too: an engine with no share of a list skips that run.
skipped=""
for engine in chromium webkit; do
  # shellcheck disable=SC2086
  files="$(share "$engine" $read_only)"
  [ -n "${files// /}" ] || { echo "== read-only, $engine: no spec file in this run =="; skipped="$skipped read-$engine"; continue; }
  echo "== read-only, $engine, $workers workers =="
  # shellcheck disable=SC2086
  suite "read-$engine" --project="$engine" --workers="$workers" $files
  again="$(failed "read-$engine" "$engine")"
  # shellcheck disable=SC2086
  [ -z "$again" ] || { suite "read-again-$engine" --project="$engine" --workers=1 $again; echo "  $engine run again: $again"; }
  # shellcheck disable=SC2086
  files="$(share "$engine" $alone)"
  [ -n "${files// /}" ] || { echo "== alone, $engine: no spec file in this run =="; skipped="$skipped alone-$engine"; continue; }
  echo "== alone, $engine, 1 worker =="
  # shellcheck disable=SC2086
  suite "alone-$engine" --project="$engine" --workers=1 $files
  again="$(failed "alone-$engine" "$engine")"
  # shellcheck disable=SC2086
  [ -z "$again" ] || { suite "alone-again-$engine" --project="$engine" --workers=1 $again; echo "  $engine run again: $again"; }
done

for engine in chromium webkit; do
  # shellcheck disable=SC2086
  files="$(share "$engine" $writing)"
  [ -n "${files// /}" ] || { echo "== write, $engine: no spec file in this run =="; skipped="$skipped write-$engine"; continue; }
  echo "== write, $engine =="
  db snapshot
  # shellcheck disable=SC2086
  suite "write-$engine" --project="$engine" --workers=1 $files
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

python3 - "$out" "$sites/browser-$sha.json" "$sha" "$e2e/known-failures.json" "$mode" "$cross" "$skipped" <<'PY'
import datetime, json, os, re, sys
out, target, sha, known_file, mode, cross, skipped = sys.argv[1:]
skipped = skipped.split()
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
for engine in ('chromium', 'webkit'):
    row = {'expected': 0, 'unexpected': 0, 'flaky': 0, 'skipped': 0, 'passedAgain': 0, 'missing': [], 'known': [], 'knownPassed': []}
    causes = {(k['file'], k['title']): k['cause'] for k in known if k.get('engine') == engine}
    passed = set()
    for first_name, again_name in ((f'read-{engine}', f'read-again-{engine}'), (f'alone-{engine}', f'alone-again-{engine}'), (f'write-{engine}', f'write-again-{engine}')):
        first, again = load(first_name), load(again_name)
        if first is None:
            if first_name not in skipped:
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
for engine in ('chromium', 'webkit'):
    for name in (f'read-{engine}', f'read-again-{engine}', f'alone-{engine}', f'alone-again-{engine}', f'write-{engine}', f'write-again-{engine}'):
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
# Every navigation a run retried once because the host's network changed under Chromium (network-change.ts): a spec's
# from its test's annotations, which the report holds on the test and on its result alike, and the global setup's from
# its run's log, which names the engine it signed in. Each is the environment's, and listed so a pass says what it needed.
environment = []
for name in [f'{kind}-{engine}' for kind in ('read', 'read-again', 'alone', 'alone-again', 'write', 'write-again') for engine in ('chromium', 'webkit')] + ['performance']:
    engine = name.rsplit('-', 1)[-1] if name != 'performance' else 'chromium'
    for spec, test in tests(load(name), engine):
        notes = list(test.get('annotations', [])) + [a for r in test.get('results', []) for a in r.get('annotations', [])]
        for description in dict.fromkeys(n.get('description', '') for n in notes if n.get('type') == 'environment'):
            environment.append({'run': name, 'engine': engine, 'file': os.path.basename(spec['file']), 'test': spec['title'], 'description': description})
    try:
        log = open(os.path.join(out, name + '.log'), errors='replace').read().splitlines()
    except OSError:
        log = []
    for line in log:
        match = re.match(r"environment, (global setup|a worker's sign-in) in (\w+): (.*)$", line)
        if match:
            environment.append({'run': name, 'engine': match[2], 'file': 'global-setup.ts' if match[1] == 'global setup' else 'test.ts', 'test': match[1], 'description': match[3]})
# The host's network changes route logged (network.log): each address added or removed, each interface's change and
# each default route's, with its interface; every other message (a host route aging out, a lookup) only counted.
network = None
try:
    text = open(os.path.join(out, 'network.log'), errors='replace').read()
except OSError:
    text = None
if text is not None:
    network = {'changes': [], 'other': 0}
    for block in re.split(r'^got message of size \d+ on ', text, flags=re.M)[1:]:
        head, _, body = block.partition('\n')
        kind = re.match(r'(RTM_\w+):', body)
        try:
            when = datetime.datetime.strptime(' '.join(head.split()), '%a %b %d %H:%M:%S %Y')
        except ValueError:
            when = None
        kind = kind[1] if kind else ''
        default = re.search(r'^\s*default\s', body, re.M) is not None
        if when is None or not (kind in ('RTM_NEWADDR', 'RTM_DELADDR', 'RTM_IFINFO') or (kind in ('RTM_ADD', 'RTM_DELETE', 'RTM_CHANGE') and default)):
            network['other'] += 1
            continue
        iface = re.search(r'index: \d+ ([a-z]+\d+)', body)
        network['changes'].append({'time': when.isoformat(), 'kind': kind + (' default' if default else ''), 'iface': iface[1] if iface else ''})
# Next to each retry, the network changes route logged within 10 s of its clock time.
def near(description):
    at = re.search(r' at (\d\d):(\d\d):(\d\d): ', description)
    if network is None or at is None:
        return None
    second = int(at[1]) * 3600 + int(at[2]) * 60 + int(at[3])
    def apart(change):
        t = datetime.datetime.fromisoformat(change['time'])
        d = abs(t.hour * 3600 + t.minute * 60 + t.second - second)
        return min(d, 86400 - d)
    return [c for c in network['changes'] if apart(c) <= 10]
for event in environment:
    event['networkNear'] = near(event['description'])
ok = all(r['unexpected'] == 0 and not r['missing'] for r in engines.values())
specs = {'chromium': 'every spec', 'webkit': 'every spec' if mode == 'full' else cross.split()}
json.dump({'sha': sha, 'date': datetime.datetime.now().isoformat(timespec='seconds'), 'ok': ok, 'mode': mode, 'specs': specs, 'engines': engines,
           'performance': budgets, 'timings': timings, 'environment': environment, 'network': network}, open(target, 'w'), indent=1)
print(f"the {mode} run: Chromium every spec, WebKit " + ('every spec' if mode == 'full' else f"the {len(specs['webkit'])} spec files of engines.json"))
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
def changes(items):
    return ', '.join(f"{c['time'][11:]} {c['kind']}" + (f" {c['iface']}" if c['iface'] else '') for c in items) or 'none'
print(f"environment, not a gate: {len(environment)} events" + ''.join(
    f"\n  {e['run']}: {e['file']} › {e['test']}" + (f" in {e['engine']}" if e['file'] == 'global-setup.ts' else '') + f": {e['description']}"
    + (f" (network within 10 s: {changes(e['networkNear'])})" if e['networkNear'] is not None else '')
    for e in environment))
print('network, not a gate: ' + ('not logged' if network is None else f"{len(network['changes'])} changes, {network['other']} other messages"
      + ''.join(f"\n  {changes([c])}" for c in network['changes'])))
print(target)
sys.exit(0 if ok else 1)
PY
