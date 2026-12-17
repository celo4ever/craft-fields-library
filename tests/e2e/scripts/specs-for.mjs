// A change's browser proof, chosen from its diff (the maintain workflow's rule, the notes' records/MAINTENANCE.md §2): the
// spec files that read what the change touched, from the map tests/e2e/surfaces.json declares, in the engines
// tests/e2e/engines.json names for them; and the check that a run folder proves it. The map, engines.json and the spec
// files are read at <head> with git, so the selection is the head's whatever the checkout holds.
//
// Usage (host, from anywhere in the plugin's checkout; Node, no packages):
//   node tests/e2e/scripts/specs-for.mjs <base> [<head>] [--json]        the selection and the commands that run it
//   node tests/e2e/scripts/specs-for.mjs <base> <head> --proof <folder>  whether <folder> proves it; exit 1 when not
//   node tests/e2e/scripts/specs-for.mjs --lint [--json]                 the map's problems in the working tree; exit 1
// <head> defaults to HEAD; the diff runs from <base>'s merge base with <head> to <head>. Exit 2 on a usage or git error.
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { basename, dirname, join, posix } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = dirname(dirname(dirname(dirname(fileURLToPath(import.meta.url)))));
const MAP = 'tests/e2e/surfaces.json';
const ENGINES = 'tests/e2e/engines.json';
const SPECS = 'tests/e2e/specs';
const SEED = 'tests/e2e/scripts/seed-fixture-site.sh';
const FIXTURE = 'tests/e2e/fixture.json';
const TIERS = ['public', 'site', 'licensed'];
// The performance budgets are measured on a machine the other DDEV projects load: release-suite.sh reports them apart
// and none fails it, so a proof counts them apart too.
const MEASURED_APART = new Set(['P-performance.spec.ts']);
// A read of a whole shell: a count, order or equality over markup the spec does not own (#403). Narrow on purpose: a
// walk of manifest data (`node.children`) and an outerHTML that only builds a failure message read no shell.
const SHELL_READS = [/\.\.\.\s*(?:document\.)?body\.children\b/, /['"`]main > \*['"`]/, /['"`]body \*['"`]/, /\.innerHTML\(\)/];
// The files a seed or a fixture names, held to «no inert path»: what they read reaches every spec.
const SEED_SOURCES = /^tests\/e2e\/(?:scripts\/(?:seed-|reset-|db\.sh|carry-|fixture-animation-)|fixtures\/.*\.(?:twig|json|php)$)/;

// Pre:  args are git's arguments
// Post: returns git's trimmed stdout, run in the plugin's root; throws on a git error
function git(...args) {
  return execFileSync('git', args, { cwd: ROOT, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 64 << 20 }).trim();
}

// Pre:  ref names a commit
// Post: returns its full sha
function commit(ref) {
  return git('rev-parse', '--verify', `${ref}^{commit}`);
}

// Pre:  glob uses `**` for any run of folders, `*` and `?` within a name
// Post: returns a RegExp that matches, whole, a repository path the glob names
function globRe(glob) {
  let re = '';
  for (let i = 0; i < glob.length; i++) {
    const c = glob[i];
    if (c === '*' && glob[i + 1] === '*') {
      const slash = glob[i + 2] === '/';
      re += slash ? '(?:.*/)?' : '.*';
      i += slash ? 2 : 1;
    } else if (c === '*') re += '[^/]*';
    else if (c === '?') re += '[^/]';
    else re += c.replace(/[.+^${}()|[\]\\]/g, '\\$&');
  }
  return new RegExp(`^${re}$`);
}

// Pre:  source is a spec's or script's text
// Post: returns it without its comments, so a path a comment cites names nothing (the `//` of a URL stays)
function code(source) {
  return source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:'"`\\])\/\/.*$/gm, '$1').replace(/^\s*#.*$/gm, '');
}

// Pre:  read(path) returns a repository file's content at one commit; specFiles are its spec files' names
// Post: returns the map with its globs compiled, engines.json's cross-engine files and the spec files
function load(read, specFiles) {
  const map = JSON.parse(read(MAP));
  const surfaces = Object.entries(map.surfaces).map(([name, s]) => ({ name, ...s, res: s.paths.map(globRe) }));
  const inert = map.inert.map((i) => ({ ...i, re: globRe(i.path) }));
  const reseed = map.reseed.map((r) => ({ ...r, re: globRe(r.path) }));
  const cross = new Set(JSON.parse(read(ENGINES)).crossEngine.map((e) => e.file));
  return { map, surfaces, inert, reseed, cross, specFiles };
}

// Pre:  sha is a commit
// Post: returns load() at that commit
function loadAt(sha) {
  const specFiles = git('ls-tree', '--name-only', `${sha}:${SPECS}`).split('\n').filter((f) => f.endsWith('.spec.ts'));
  return load((path) => git('show', `${sha}:${path}`), specFiles);
}

// Pre:  declared is a surface a spec declares, surface one the map defines
// Post: whether the declaration covers it: the same name, or a family (`component:*`) it belongs to
function covers(declared, surface) {
  return declared === surface || (declared.endsWith(':*') && surface.startsWith(declared.slice(0, -1)));
}

// Pre:  m is load()'s, path a repository path
// Post: returns the surfaces whose globs claim it
function claims(m, path) {
  return m.surfaces.filter((s) => s.res.some((re) => re.test(path)));
}

// Pre:  m is load()'s; paths are the repository paths a change touched
// Post: returns {specs: Map(file => its reasons), full, reseed, why: what made it full or reseeded}
function select(m, paths) {
  const specs = new Map();
  const add = (file, reason) => specs.set(file, [...(specs.get(file) ?? []), reason]);
  let full = false;
  let reseed = false;
  const why = [];
  for (const path of paths) {
    const spec = path.startsWith(`${SPECS}/`) ? path.slice(SPECS.length + 1) : null;
    if (spec !== null && m.specFiles.includes(spec)) {
      add(spec, `itself (${path})`);
      continue;
    }
    const claimed = claims(m, path);
    if (claimed.length === 0) {
      if (m.inert.some((i) => i.re.test(path))) continue;
      full = true;
      why.push(`${path}: no surface claims it`);
      continue;
    }
    const again = m.reseed.find((r) => r.re.test(path));
    if (again) {
      reseed = true;
      why.push(`${path}: reseed, ${again.why}`);
    }
    for (const s of claimed) {
      if (s.full) {
        full = true;
        why.push(`${path}: ${s.name} reaches every spec`);
      }
      for (const [file, d] of Object.entries(m.map.specs)) {
        if (d.surfaces.some((x) => covers(x, s.name))) add(file, `${s.name} (${path})`);
      }
    }
  }
  if (full) {
    for (const file of m.specFiles) if (!specs.has(file)) specs.set(file, ['every spec']);
  }
  return { specs, full, reseed: reseed && !full, why };
}

// Pre:  base and head are commits
// Post: returns the paths changed from their merge base to head, a rename as both of its paths
function changed(base, head) {
  return git('diff', '--name-only', '--no-renames', git('merge-base', base, head), head).split('\n').filter(Boolean);
}

// Pre:  a and b are commits
// Post: returns the paths whose content differs between their two trees, either way: what a run at one did not test
//       of the other, whichever came first
function differs(a, b) {
  return git('diff', '--name-only', '--no-renames', a, b).split('\n').filter(Boolean);
}

// Pre:  sel is select()'s, m load()'s
// Post: returns each selected file and its engines: Chromium every one, Firefox and WebKit the files engines.json lists
function engines(sel, m) {
  return [...sel.specs.keys()].sort().map((file) => ({ file, engines: ['chromium', ...(m.cross.has(file) ? ['firefox', 'webkit'] : [])] }));
}

// Pre:  sel is select()'s, m load()'s, head a full sha
// Post: returns the shell lines that run the selection at head into one run folder outside the synced tree
function commands(sel, m, head) {
  if (sel.full) return ['tests/e2e/scripts/release-suite.sh    # both checkouts at the head: the gate, from a clean fixture'];
  const files = [...sel.specs.keys()].sort();
  const run = (label, list, projects) =>
    `(cd tests/e2e && PLAYWRIGHT_JSON_OUTPUT_NAME="$OUT/${label}.json" FL_E2E_OUTPUT="$OUT/${label}" npx playwright test ${list.map((f) => `specs/${f}`).join(' ')} ${projects.map((p) => `--project=${p}`).join(' ')} --workers=1 --reporter=list,json)`;
  const lines = [`OUT="$(cd ../../.. && pwd)/test-sites/proof-${head.slice(0, 12)}/$(date +%Y%m%d-%H%M%S)" && mkdir -p "$OUT"    # FL_E2E_BASE_URL and FL_E2E_SITE_ROOT exported`];
  if (sel.reseed) {
    lines.push('git -C "$FL_E2E_SITE_ROOT/plugins/fields-library" rev-parse HEAD >"$OUT/seed.sha"');
    lines.push('tests/e2e/scripts/reset-fixture-site.sh >"$OUT/reset.log" 2>&1 && tests/e2e/scripts/seed-fixture-site.sh >"$OUT/seed.log" 2>&1');
  }
  for (const [label, list] of [['read', files.filter((f) => !f.includes('-write-'))], ['write', files.filter((f) => f.includes('-write-'))]]) {
    if (list.length === 0) continue;
    const cross = list.filter((f) => m.cross.has(f));
    const steps = [run(`${label}-chromium`, list, ['chromium']), ...(cross.length ? [run(`${label}-cross`, cross, ['firefox', 'webkit'])] : [])];
    lines.push(label === 'write'
      ? `tests/e2e/scripts/db.sh snapshot && echo snapshot >>"$OUT/db.log" && { ${steps.join('; ')}; tests/e2e/scripts/db.sh restore && echo restore >>"$OUT/db.log"; }`
      : steps.join('; '));
  }
  return lines;
}

// Pre:  report is a Playwright JSON report
// Post: returns each of its tests as {file, project, status}, through nested describes
function tests(report) {
  const out = [];
  const walk = (suite, file) => {
    for (const spec of suite.specs ?? []) {
      for (const t of spec.tests ?? []) out.push({ file: basename(spec.file ?? file), project: t.projectName, status: t.status });
    }
    for (const child of suite.suites ?? []) walk(child, child.file ?? file);
  };
  for (const suite of report.suites ?? []) walk(suite, suite.file);
  return out;
}

// Pre:  base and head are full shas, folder a run folder: specs-for's own, or a release-suite.sh run's
// Post: returns {ok, lines}: the block a PR body carries, and each reason the folder does not prove the change
function proof(base, head, folder) {
  const m = loadAt(head);
  const sel = select(m, changed(base, head));
  const found = readdirSync(folder).filter((f) => f.endsWith('.json'))
    .map((name) => ({ name, report: JSON.parse(readFileSync(join(folder, name), 'utf8')) }))
    .filter((r) => r.report.config && r.report.suites);
  if (found.length === 0) return { ok: false, lines: [`no Playwright JSON report in ${folder}`] };
  const suite = existsSync(join(folder, 'host.log')) && existsSync(join(folder, 'seed.log'));
  const refuse = [];
  const lines = [];

  for (const key of ['specsSha', 'siteSha']) {
    const values = [...new Set(found.map((r) => r.report.config.metadata?.[key]?.sha ?? 'none'))];
    if (values.length !== 1 || values[0] === 'none') {
      refuse.push(`the reports do not record one ${key}: ${values.join(', ')}`);
      continue;
    }
    const sha = values[0];
    lines.push(`${key}: ${sha}`);
    if (found.some((r) => r.report.config.metadata[key].dirty)) refuse.push(`${key}'s checkout had uncommitted changes`);
    if (sha === head) continue;
    let since;
    try {
      since = select(m, differs(sha, head));
    } catch {
      refuse.push(`${key} ${sha.slice(0, 7)} is not in this repository: fetch it`);
      continue;
    }
    if (since.full || since.specs.size > 0) {
      refuse.push(`it ran at ${sha.slice(0, 7)}, and what differs from the head selects ${since.full ? 'every spec' : [...since.specs.keys()].join(', ')}`);
    } else {
      lines.push(`  ran at ${sha.slice(0, 7)}; what differs from ${head.slice(0, 7)} selects nothing`);
    }
  }

  // The fixture's other two checkouts, held to the head's pins: the site's commit, and the notes' fixtures/ tree,
  // committed (release-suite.sh refuses either elsewhere; a run specs-for prints is held to them here).
  let pins = null;
  try {
    pins = JSON.parse(git('show', `${head}:${FIXTURE}`));
  } catch {
    refuse.push(`the head declares no fixture pins (${FIXTURE})`);
  }
  const recorded = (key) => [...new Set(found.map((r) => JSON.stringify(r.report.config.metadata?.[key] ?? null)))];
  const site = recorded('fixtureSite');
  const notes = recorded('fixtureNotes');
  if (site.length !== 1 || site[0] === 'null') {
    refuse.push(`the reports do not record one fixture site commit: ${site.join(', ')}`);
  } else {
    const sha = JSON.parse(site[0]);
    lines.push(`fixtureSite: ${sha}`);
    if (pins && sha !== pins.site) refuse.push(`the fixture site ran at ${sha.slice(0, 7)}, not at the ${pins.site.slice(0, 7)} ${FIXTURE} pins`);
  }
  if (notes.length !== 1 || notes[0] === 'null') {
    refuse.push(`the reports do not record one notes checkout: ${notes.join(', ')}`);
  } else {
    const n = JSON.parse(notes[0]);
    lines.push(`fixtureNotes: ${n.sha}, fixtures/ ${n.fixtures}`);
    if (n.dirty) refuse.push("the notes' fixtures/ had uncommitted changes");
    if (pins && n.fixtures !== pins.notes.fixtures) refuse.push(`the notes' fixtures/ tree ${n.fixtures.slice(0, 7)} is not the ${pins.notes.fixtures.slice(0, 7)} ${FIXTURE} pins`);
  }

  const ran = new Map();
  const counts = {};
  for (const { report } of found) {
    for (const t of tests(report)) {
      ran.set(t.file, new Set([...(ran.get(t.file) ?? []), t.project]));
      if (MEASURED_APART.has(t.file)) continue;
      counts[t.project] ??= { expected: 0, unexpected: 0, flaky: 0, skipped: 0 };
      counts[t.project][t.status] = (counts[t.project][t.status] ?? 0) + 1;
    }
  }
  for (const { file, engines: want } of engines(sel, m)) {
    const missing = want.filter((e) => !ran.get(file)?.has(e));
    if (missing.length) refuse.push(`${file} did not run in ${missing.join(', ')}`);
  }
  for (const [project, c] of Object.entries(counts).sort()) {
    lines.push(`${project}: ${c.expected} passed, ${c.unexpected} failed, ${c.flaky} flaky, ${c.skipped} skipped`);
    if (c.unexpected || c.flaky) refuse.push(`${project}: ${c.unexpected} failed and ${c.flaky} flaky`);
  }
  const again = found.filter((r) => r.name.includes('-again-')).map((r) => r.name);
  if (again.length) refuse.push(`a spec failed its first run and was run again (${again.join(', ')}): its cause comes first`);
  if (sel.full && !suite) refuse.push('the change reaches every spec: its proof is release-suite.sh from a clean fixture');
  if (sel.reseed && !suite) {
    const seeded = existsSync(join(folder, 'seed.sha')) ? readFileSync(join(folder, 'seed.sha'), 'utf8').trim() : '';
    const logged = ['reset.log', 'seed.log'].every((f) => existsSync(join(folder, f)));
    const first = Math.min(...found.map((r) => statSync(join(folder, r.name)).mtimeMs));
    if (seeded !== head || !logged || statSync(join(folder, 'seed.log')).mtimeMs > first) {
      refuse.push('the change is read through the seed: reset and seed the fixture at the head before the run (seed.sha, reset.log, seed.log)');
    }
  }
  if (!suite && [...sel.specs.keys()].some((f) => f.includes('-write-'))) {
    const log = existsSync(join(folder, 'db.log')) ? readFileSync(join(folder, 'db.log'), 'utf8') : '';
    if (!/snapshot\s+restore/.test(log)) refuse.push('the write specs did not run between db.sh snapshot and restore (db.log)');
  }
  return {
    ok: refuse.length === 0,
    lines: [
      `browser proof of ${base.slice(0, 7)}..${head.slice(0, 7)}: ${refuse.length ? 'REFUSED' : 'ok'}`,
      `selection: ${sel.full ? 'every spec' : `${sel.specs.size} spec files`}${sel.reseed ? ', on a fixture seeded at the head' : ''}`,
      ...lines,
      `folder: ${folder}`,
      ...refuse.map((r) => `refused: ${r}`),
    ],
  };
}

// Pre:  source is a spec's or script's code, from its repository path; files are the repository's files
// Post: returns the repository files it names: its relative imports, and each string that ends a repository path
function named(source, from, files) {
  const out = new Set();
  const hit = (tok) => {
    for (const f of files) if (f === tok || f.startsWith(`${tok}/`) || (tok.split('/').length > 2 && f.endsWith(`/${tok}`))) out.add(f);
  };
  for (const [, rel] of source.matchAll(/(?:\bfrom\s+|\bimport\(\s*)['"](\.{1,2}\/[^'"]+)['"]/g)) {
    const path = posix.normalize(posix.join(dirname(from), rel));
    for (const ext of ['', '.ts', '.js', '.mjs']) if (files.includes(path + ext)) out.add(path + ext);
  }
  for (const [, raw] of source.matchAll(/['"`]([^'"`\s]*\/[^'"`\s]*)['"`]/g)) {
    // A relative string is read from the naming file's folder (`resolve(here, '../../perf/budgets.json')`), as an
    // import is; one that only climbs to a folder holding the file names no file of its own.
    const stem = raw.split('${')[0];
    if (/^\.{1,2}\//.test(stem)) {
      const path = posix.normalize(posix.join(dirname(from), stem)).replace(/\/+$/, '');
      if (path !== '.' && !path.startsWith('..') && !from.startsWith(`${path}/`)) hit(path);
    }
    const tok = raw.split('${')[0].replace(/^\$\w+\//, '').replace(/^(?:\.{1,2}\/)+/, '').replace(/^\/var\/www\/html\/plugins\/fields-library\//, '').replace(/\/+$/, '');
    if (tok.includes('/')) hit(tok);
  }
  return out;
}

// Pre:  the working tree holds the map, engines.json, the specs and the seed
// Post: returns the map's problems, each one sentence; [] when it holds
function lint() {
  const read = (path) => readFileSync(join(ROOT, path), 'utf8');
  const specFiles = readdirSync(join(ROOT, SPECS)).filter((f) => f.endsWith('.spec.ts')).sort();
  const m = load(read, specFiles);
  const problems = [];
  const files = git('ls-files', '--cached', '--others', '--exclude-standard').split('\n').filter(Boolean);
  const declared = Object.keys(m.map.specs);
  const names = m.surfaces.map((s) => s.name);
  const full = new Set(m.surfaces.filter((s) => s.full).map((s) => s.name));

  for (const f of specFiles) if (!declared.includes(f)) problems.push(`${f} is not declared`);
  for (const f of declared) if (!specFiles.includes(f)) problems.push(`${f} is declared and does not exist`);
  for (const f of m.cross) if (!declared.includes(f)) problems.push(`engines.json's ${f} is not declared`);
  for (const s of m.surfaces) {
    s.paths.forEach((p, i) => files.some((f) => s.res[i].test(f)) || problems.push(`surface ${s.name}: ${p} matches no file`));
    const read = Object.values(m.map.specs).some((d) => d.surfaces.some((x) => covers(x, s.name)));
    if (!s.full && !read && !s.none) problems.push(`surface ${s.name}: no spec declares it, and it says not why (none)`);
    if (s.none && read) problems.push(`surface ${s.name} says no spec reads it (none), and one declares it`);
  }
  for (const list of ['inert', 'reseed']) {
    for (const i of m[list]) if (!files.some((f) => i.re.test(f))) problems.push(`${list} ${i.path} matches no file`);
  }
  // Every spec runs on Playwright, so a manifest that installs it, and its lock, reaches every spec.
  for (const manifest of files.filter((f) => basename(f) === 'package.json')) {
    const { dependencies = {}, devDependencies = {} } = JSON.parse(read(manifest));
    if (!Object.keys({ ...dependencies, ...devDependencies }).some((name) => /(^|\/)playwright(-core)?$|^@playwright\//.test(name))) continue;
    for (const f of [manifest, posix.join(dirname(manifest), 'package-lock.json')].filter((x) => files.includes(x))) {
      if (!claims(m, f).some((s) => s.full)) problems.push(`${f} installs Playwright, and no full surface claims it`);
    }
  }

  // Inert is inert: no file a seed, a fixture or a spec names may be one an inert glob leaves to no surface.
  const inertOnly = (f) => claims(m, f).length === 0 && m.inert.some((i) => i.re.test(f));
  for (const src of [...files.filter((f) => SEED_SOURCES.test(f)), ...specFiles.map((f) => `${SPECS}/${f}`)]) {
    for (const f of named(code(read(src)), src, files)) if (inertOnly(f)) problems.push(`${src} names ${f}, which is inert`);
  }

  const seed = read(SEED);
  const block = (name) => (seed.match(new RegExp(`^${name}="\\n([\\s\\S]*?)^"`, 'm'))?.[1] ?? '').split('\n').map((l) => l.trim().split(/\s+/)[0]).filter(Boolean);
  const kits = [...block('HANDLES'), ...block('FOUNDATIONS')];
  if (kits.length === 0) problems.push(`${SEED}: no HANDLES or FOUNDATIONS read, so the licensed tier names nothing`);
  const literal = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const visits = (url, prefix) => (url === '/'
    ? /(?:\bgoto\(\s*|[[,]\s*)(['"`])\/\1/
    : new RegExp(`(?:['"\`]|\\})${literal(url)}${prefix ? '' : '(?=[/\'"`?#]|$)'}`, 'm'));
  const markers = {
    licensed: [...kits.map((h) => new RegExp(`\\b${literal(h)}\\b`)), ...m.map.tiers.licensed.urls.map((u) => visits(u, false)), ...m.map.tiers.licensed.names.map((n) => new RegExp(literal(n)))],
    site: m.map.tiers.site.names.map((n) => new RegExp(`(?<![\\w-])${literal(n)}`)),
  };

  for (const file of specFiles.filter((f) => declared.includes(f))) {
    const d = m.map.specs[file];
    const path = `${SPECS}/${file}`;
    const src = code(read(path));
    const has = (surface) => d.surfaces.some((x) => covers(x, surface));
    for (const s of d.surfaces) if (!names.some((n) => covers(s, n))) problems.push(`${file}: no surface ${s}`);
    if (!TIERS.includes(d.tier)) problems.push(`${file}: tier ${d.tier} is none of ${TIERS.join(', ')}`);

    // The tier is the licence boundary, read both ways: what a spec names needs at least that tier, and a tier above
    // public names something only that tier has, so no spec is kept off a public run by a tier it does not need.
    const need = new Set();
    for (const tier of ['site', 'licensed']) if (markers[tier].some((re) => re.test(src))) need.add(tier);
    for (const p of m.map.prefixes) {
      if (!visits(p.url, p.match === 'prefix').test(src)) continue;
      for (const s of p.surfaces) if (!has(s)) problems.push(`${file} visits ${p.url} and does not declare ${s}`);
      if (p.tier) need.add(p.tier);
    }
    const top = Math.max(0, ...[...need].map((t) => TIERS.indexOf(t)));
    if (TIERS.indexOf(d.tier) < top) problems.push(`${file} is ${d.tier} and names what only a ${TIERS[top]} fixture has`);
    if (TIERS.indexOf(d.tier) > top) problems.push(`${file} is ${d.tier} and names nothing only a ${d.tier} fixture has`);
    if (need.has('licensed')) for (const s of m.map.tiers.licensed.requires) if (!has(s)) problems.push(`${file} reads the kits' imports and does not declare ${s}`);

    for (const f of named(src, path, files)) {
      const owners = claims(m, f);
      if (owners.length && !owners.some((s) => full.has(s.name) || has(s.name))) {
        problems.push(`${file} names ${f} and declares none of ${owners.map((s) => s.name).join(', ')}`);
      }
    }
    if (SHELL_READS.some((re) => re.test(src))) {
      if (!d.shell) problems.push(`${file} reads a whole shell and declares none (shell)`);
      else if (!has(d.shell)) problems.push(`${file}: its shell ${d.shell} is not among its surfaces`);
    }
  }
  return problems;
}

// Pre:  argv is the command's arguments
// Post: prints the selection, the proof or the map's problems; returns the exit code: 0, 1 (refused, a problem) or 2
function main(argv) {
  const flags = new Set(argv.filter((a) => a.startsWith('--')));
  const at = argv.indexOf('--proof');
  const folder = at >= 0 ? argv[at + 1] : null;
  const refs = argv.filter((a, i) => !a.startsWith('--') && !(at >= 0 && i === at + 1));
  if (flags.has('--lint')) {
    const problems = lint();
    console.log(flags.has('--json') ? JSON.stringify(problems, null, 1) : problems.join('\n') || 'the map holds');
    return problems.length ? 1 : 0;
  }
  if (refs.length < 1 || refs.length > 2 || (at >= 0 && (!folder || refs.length !== 2))) {
    console.error('usage: specs-for.mjs <base> [<head>] [--json] | <base> <head> --proof <folder> | --lint [--json]');
    return 2;
  }
  const base = commit(refs[0]);
  const head = commit(refs[1] ?? 'HEAD');
  if (folder !== null) {
    const result = proof(base, head, folder);
    console.log(result.lines.join('\n'));
    return result.ok ? 0 : 1;
  }
  const m = loadAt(head);
  const sel = select(m, changed(base, head));
  const runs = engines(sel, m);
  if (flags.has('--json')) {
    console.log(JSON.stringify({ base, head, full: sel.full, reseed: sel.reseed, why: sel.why, specs: runs.map((r) => ({ ...r, why: sel.specs.get(r.file) })) }, null, 1));
    return 0;
  }
  const what = sel.full ? 'every spec, a full proof' : `${sel.specs.size} spec files${sel.reseed ? ', on a fixture seeded at the head' : ''}`;
  console.log(`specs-for ${base.slice(0, 7)}..${head.slice(0, 7)}: ${what}`);
  for (const w of sel.why) console.log(`  ${w}`);
  if (!sel.full) for (const r of runs) console.log(`  ${r.file} [${r.engines.join(', ')}]: ${sel.specs.get(r.file).join('; ')}`);
  if (sel.specs.size) console.log(['run:', ...commands(sel, m, head)].join('\n  '));
  return 0;
}

try {
  process.exitCode = main(process.argv.slice(2));
} catch (error) {
  console.error(error instanceof Error ? error.message : String(error));
  process.exitCode = 2;
}
