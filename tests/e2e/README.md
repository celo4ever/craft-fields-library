# Playwright E2E: the site it runs against

**Never point this suite at fields-library-web, or any other product/marketing site, as its content fixture.** Playwright
never runs in CI (`.github/workflows/ci.yml` only runs Pest and Vitest) — it is a host-only, local-dev suite —
which made it easy, in practice, for specs to quietly start depending on whatever Ilumnia/Area demo content
happened to live on fields-library-web at the time. When fields-library-web shed that content to become the plugin's promotional
site (2026-11-06), 27 of the suite's specs broke at once, because they hardcoded Figma file keys, node ids and
preset uuids from content that only ever existed there.

Pest never had this problem: its fixtures (`tests/fixtures/figma/<handle>/`) are frozen inputs the plugin owns
and versions, fed to the real import pipeline in-process, independent of any running site. The fix here extends
that same discipline to Playwright.

## The dedicated, rebuildable fixture site

A second git worktree of fields-library-web (`git worktree add ../fields-library-e2e main`, and of this plugin's own repo at
the matching commit, since `composer.json`'s path repository is relative), with its own DDEV project
(`fields-library-e2e`) and database. It starts from `main` — the same clean, import-free site everyone else works
on — then `scripts/seed-fixture-site.sh` layers back in, from frozen Figma fixtures, exactly the imports some
specs need. Those imports come from bought design kits (Ilumnia, Area), whose licences forbid redistributing them, so
their fixtures live in the makers' private repository, which the plugin's checkout clones at `docs/internal/`
(`docs/internal/fixtures/figma/`, `docs/internal/fixtures/e2e/`); the seed stops without it. No `FIGMA_TOKEN`, no network: `figma/plan`/`figma/build`/`figma/demo` never call
Figma's API (only `figma/pull`/`figma/import` do), so copying a frozen `snapshot.json` + `images/`/`fills/`/
`icons/` into `storage/fields-library/figma/<handle>/` reproduces exactly what a live `figma/pull` would have
left there.

Run it (after `ddev start` in the `fields-library-e2e` worktree, with its `.env`/`composer install`/`craft install`
done once per machine — see below):

```
FL_E2E_SITE_ROOT=/path/to/fields-library-e2e scripts/seed-fixture-site.sh
```

The seed runs its content script and reads its fixtures inside the site's container, from the site's own plugin
worktree (`/var/www/html/plugins/fields-library`), so that worktree must be at the commit of the seed you run:
an uncommitted change to the seed runs the worktree's older copy, silently. Commit it, then
`git -C /path/to/fields-library-e2e/plugins/fields-library checkout --detach <your branch>`.

Then point Playwright at it:

```
FL_E2E_BASE_URL=https://fields-library-e2e.ddev.site FL_E2E_SITE_ROOT=/path/to/fields-library-e2e npx playwright test ...
```

Both are required, and nothing else is accepted (`site.ts`, the one module that reads them): the run refuses to start
when either is unset, when the checkout's DDEV project is not named `<site>-e2e`, or when the URL is not that project's
`https://<name>.ddev.site`. `scripts/db.sh` and `scripts/template-apply-check.sh` take the site from `FL_E2E_SITE_ROOT`
with the same name check, as the reset and the seed do. A write spec or a restore can therefore never reach the site
whose `plugins/fields-library` holds this checkout.

Rebuilding from the fixtures is repeatable (verified: `figma/build`'s uids are content-derived — the same
fixture produces the same preset uid every time — so a spec resolving a preset by handle still doesn't need one,
but never assume that's permanent for a new handle without checking). It never drifts from the plugin's current
schema, unlike a frozen database dump or a long-lived branch would.

## Type-checking the specs

Playwright compiles a spec without checking its types, so a type error shows only when the spec runs. From the
plugin's root, `npm run typecheck:e2e` checks every spec and helper strictly (`tsconfig.json` here); `fidelity.js`,
which a spec imports, is read for its types but not checked. CI's Editor job runs it. It needs the root's packages
(TypeScript) and this folder's (`npm ci` in each). The DDEV container never sees this folder, so run it on the host,
where the specs run.

## Rebuilding from clean

A seed proves itself only from nothing: a file or row an earlier run left can make a spec pass for the wrong
reason. `FL_E2E_SITE_ROOT=/path/to/fields-library-e2e scripts/reset-fixture-site.sh` takes the site back to a fresh
install of its checkout (the seed's files, tracked and untracked, its uploads and its database gone; it refuses
a DDEV project not named `<site>-e2e`), then seed it again. Run the read-only suite twice from clean before trusting
a change to the seed.

**The fixture's three checkouts.** A run reads three commits, and each is declared:
- the plugin is the candidate (`release-suite.sh` refuses its worktree at another commit);
- the site is the fields-library-web commit `fixture.json`'s `site` pins;
- the notes, at `plugins/fields-library/docs/internal`, hold the `fixtures/` tree `fixture.json`'s `notes` pins (its
  `commit` and that commit's `fixtures` tree, `git rev-parse <commit>:fixtures`).

`release-suite.sh` refuses a site at another commit, or notes whose `fixtures/` tree is not the pinned one or has
uncommitted changes. `bin/figma-bench` refuses those notes too. Each prints the checkout that fixes it and moves none
itself. The site's tree always holds the seed's changes, so only its commit is compared; the notes' records move every
day, so only their `fixtures/` tree is. Every report records the three (its config's metadata), and `specs-for
--proof` holds them to the head's pins. A change that needs another site commit (a new shipped preset, which the fresh
install takes from the site's `config/project`, 2026-11-26) or private fixtures on a notes branch moves the pin in its
own pull request, beside its code: a harness change, proved by a full run. A migration that raises the plugin's schema
is one (2026-12-22, schema 2.28.0): Craft's install refuses a Project Config of another schema, so the pin moves to a
site commit whose `config/project` that migration upgraded: a fresh install at the current pin with the last version,
then the candidate and `craft up`, and a commit of only `config/project` on a new fields-library-web branch from that
pin, `fixture-schema-<schema>` (2.28.0's is `fixture-schema-2.28.0-2`). The pin stays on that branch, never on the
site's `main`: the site has had no Formie or SEOmatic since 2026-12-08, and the fixture is where the plugin is checked
against both (the seed imports the two Formie forms, and five specs read them). The commit holds no licence key, which
the install's licence check can write into Project Config: `git log -p <old pin>..<new pin> | grep -ci licenseKey`
reads 0. `release-suite.sh` refuses a pin whose schema is not the candidate's. A change's notes branch lands on the
notes' `main` once it merges, rebased onto it when the records moved meanwhile: the `fixtures/` tree, which is what is
compared, stays the pinned one. Take the checkouts to the pins with `git -C /path/to/fields-library-e2e checkout --
config fields-library src && git -C /path/to/fields-library-e2e checkout --detach <site>` and `git -C
/path/to/fields-library-e2e/plugins/fields-library/docs/internal fetch && … checkout --detach <notes commit>`.

## Setting up `fields-library-e2e` once

1. `git worktree add --detach ../fields-library-e2e <fixture.json's site>` (from fields-library-web), then `git worktree
   add --detach ../fields-library-e2e/plugins/fields-library main` (from this plugin's own repo — its `main` is already
   checked out in fields-library-web, so this one must be detached), then `git worktree add --detach
   ../fields-library-e2e/plugins/fields-library/docs/internal <fixture.json's notes commit>` (from the makers' notes
   clone): the seed, the specs and the bench read the private fixtures there.
2. A `.ddev/config.yaml` with a different `name:` (`fields-library-e2e`); `ddev start`. With Mutagen (DDEV's default on
   macOS), take `.ddev/mutagen/mutagen.yml` over (delete its `#ddev-generated` line) and add to its ignored paths
   `/storage/runtime`, `/storage/logs`, `/storage/config-deltas`, `/storage/backups`, `/web/cpresources`,
   `/plugins/fields-library/tests/e2e/test-results` and `/plugins/fields-library/tests/e2e/playwright-report`, then
   `ddev mutagen reset && ddev restart`: the suite's burst of writes jams Mutagen's staging otherwise, and Twig fails to
   write its compiled templates (2026-12-04, the first full run with the engines one after another).
   `release-suite.sh` refuses a site that still syncs `storage/runtime`. And `ddev hostname fields-library-e2e.ddev.site
   127.0.0.1` (it asks for your password) puts the site in `/etc/hosts`: `*.ddev.site` otherwise resolves through the
   internet's DNS, so a dropped connection fails a spec with `ERR_INTERNET_DISCONNECTED`.
3. A `.env` (copy fields-library-web's, drop `FIGMA_TOKEN`, change `PRIMARY_SITE_URL`/`CRAFT_APP_ID`); `ddev craft
   setup/security-key`.
4. `FL_E2E_SITE_ROOT=/path/to/fields-library-e2e scripts/fixture-composer.sh`: the fixture site's own Composer file,
   `composer.e2e.json`, which takes this plugin from the site's plugin worktree whatever the checkout's
   `composer.json` asks for (fields-library-web installs the published plugin from Packagist since 2026-12-02), with its lock
   and `.ddev/config.e2e.yaml` (`COMPOSER=composer.e2e.json`), all three local to the fixture site; it restarts DDEV,
   updates the plugin's package and checks that `vendor/celo4ever/craft-fields-library` is the worktree.
   `scripts/release-suite.sh` and `bin/upgrade-replay` refuse a site that does not load it. Then
   `ddev craft install --username=… --password=… --email=… --site-url='$DEFAULT_SITE_URL'`
   (project config already describes the whole content model; installing fresh does not need `FIGMA_TOKEN`
   either). Give `.env`'s `PRIMARY_SITE_URL` and `DEFAULT_SITE_URL` the **same scheme Playwright visits the site
   at** (`https://`, matching `FL_E2E_BASE_URL`) — not `http://`, fields-library-web's own default. A mismatch is
   invisible on an ordinary page load, but Formie's completion redirect
   (`SubmissionsController::_currentUrlWithoutParams()`, `UrlHelper::siteUrl()`) takes the SITE's configured
   scheme over the request's, so an HTTPS visit silently downgrades to HTTP on that one redirect, dropping the
   session with it: `H-write-forms`'s page-reload success test fails with no success message found, and no
   error either, even though the submission really saved (`docs/specs/A11Y.md` §6).
5. `ddev craft migrate/mark m261106_000004_fl_link_root_relative` (or whatever the newest content migration
   is) — a fresh install already has every migration's end state via Project Config; replaying the site's full
   migration history on an empty database does not work (several early migrations assume the incrementally-
   evolved database they were really written against, not a from-scratch install).
6. `ddev npm install && ddev npm run build`.
7. `cd plugins/fields-library/tests/e2e && npm install` (its own `@playwright/test`/`@axe-core/playwright`, a
   separate, host-level Node install from the site's own `ddev npm install`).

## The engines

Chromium runs every spec, daily. WebKit runs the spec files `engines.json` lists, each with why: what a visitor's
browser runs on the site (its pages, popups, tabs, motions, forms by keyboard, image densities) and the CP opened and
saving in that browser. The other specs, the editor's whole matrix and the axe audits of every page and preset, behave
the same in every engine, so they run in Chromium only. Firefox left the suite on 2026-12-18 (the owner's ruling,
#478): in 1.12.0's and 1.13.0's five gates, every test it failed Chromium failed too.

`scripts/release-suite.sh` is the release gate (89 minutes at 051efa3, 2026-12-18, every read step on one worker): the
fixture site rebuilt from clean, then that split, its read-only specs on `FL_E2E_WORKERS` workers (4 by default), each
signed in on a session of its own (`test.ts`, since PHP locks a session's file while a request holds it), and then on
one worker the files `alone.json` lists, which wait a set time for what a page does in real time; the write specs on
one worker between `scripts/db.sh snapshot` and `restore`, and `browser-<sha>.json` beside the test sites. `release-suite.sh --full` runs every spec in both engines: the weekly run, whose failures
go to the roadmap, and which no release waits on. A failure Playwright's own build causes, not the plugin, is listed
with its cause in `known-failures.json` (empty since Firefox left). The suite refuses a Mac on battery or in Low Power Mode (exit 75), which slow
it enough to miss its timeouts, and writes the host's power and load at a run's start and end to `host.log` in its run
folder; on macOS, `route -n monitor` logs the host's network messages to `network.log` there while the run lasts. Each Playwright step of the suite writes its output there too, in a folder of its own (`read-chromium/`,
`performance/`…): its failed tests' traces, the audits' reports and the performance report, outside the site's
synced tree, whose watcher would otherwise take every frame of the traces a step records until its worker stops. The
folder is the config's `outputDir`, `FL_E2E_OUTPUT` (a relative one from this folder), else `test-results` as in a
daily run. A step that is killed leaves Playwright's recordings (`.playwright-artifacts-*`, gigabytes) in its folder:
move them to the Trash.

## A change's browser proof: the specs it can break

For fast day-to-day local checks (`<10 min` for typical diffs), `scripts/fast-suite.sh` runs only the Chromium specs
`specs-for.mjs` selects against `origin/main` (or core smoke specs with `--smoke`), reusing the seeded fixture site via
`.fl-e2e-seeded` whenever pins and seed scripts match and `reseed` is false:

```bash
FL_E2E_SITE_ROOT=/path/to/fields-library-e2e tests/e2e/scripts/fast-suite.sh            # diff vs origin/main
FL_E2E_SITE_ROOT=/path/to/fields-library-e2e tests/e2e/scripts/fast-suite.sh --smoke    # core smoke specs
FL_E2E_SITE_ROOT=/path/to/fields-library-e2e tests/e2e/scripts/fast-suite.sh --reseed   # force clean reset + seed
```

A pull request's browser proof is the run, at its head, of the specs `scripts/specs-for.mjs` selects from its diff, in
the engines `engines.json` names for them (the maintain workflow's rule, the notes' `records/MAINTENANCE.md` §2):

```bash
node tests/e2e/scripts/specs-for.mjs origin/main HEAD          # the selection, why each spec is in it, and the commands
node tests/e2e/scripts/specs-for.mjs origin/main HEAD --proof <run folder>   # the block the PR body carries; exit 1 when it falls short
```

It reads `surfaces.json`, the map of what each spec reads:

- **Surfaces** are named groups of the plugin's paths: a component (`component:tabs`), a runtime module
  (`runtime:popup`), the editor, a CP page, the importer. A spec declares the surfaces it reads, and `component:*` and
  `runtime:*` declare a whole family. A changed path selects every spec that declares a surface claiming it.
- **A full surface**, the preview frame, the renderer, the fragments, the control registry, the Brand, the harness or the
  seed, reaches every spec. So does a path no surface claims, unless an **inert** glob covers it (docs, Pest and Vitest
  tests, the makers' tools). A change that selects every spec takes `release-suite.sh` from a clean fixture as its proof.
- **A reseed path**, the importer, a shipped preset, a package, reaches the specs through what the seed builds. Its proof
  resets and seeds the fixture at the head before the run, as the printed commands do.
- **A tier** says where a spec can run: `public` on any site with the plugin, `site` on fields-library-web (its Home,
  `/docs`, its `home-*` packages), `licensed` only with the design kits' imports. A file whose tests differ takes the
  strictest.

`--proof` reads the run's Playwright JSON reports, whose `metadata` records the commit of the specs' checkout and of the
plugin the site loads (`playwright.config.ts`). It refuses a run that is not at the head, unless what differs between
the two trees, either way, selects nothing; a checkout with uncommitted changes; a spec or an engine that did not run; a failed, flaky or rerun
test; write specs outside `db.sh snapshot` and `restore` (the `db.log` the printed commands write); a full selection
proved by anything but a release-suite.sh run; and a reseeded selection without its `seed.sha`, `reset.log` and
`seed.log` from before the run.

`tests/E2eSpecsTest.php` holds the map whole through `specs-for.mjs --lint`. It checks four things:
- every spec is declared, and every glob matches a file;
- a spec declares the surfaces of the pages it visits (the URL prefixes in the map), of the files it names, and its tier
  (the licensed handles and file keys come from `seed-fixture-site.sh`);
- no spec, seed or fixture names an inert path;
- a spec that reads a whole shell names it (`shell`).

A new spec adds its line to `specs`; the lint says what it is missing. A new plugin folder that no surface claims selects
every spec until one does. `tests/SpecsForTest.php` pins the selection and every refusal.

## Remote files from a copy on the disk

The fixture site's Brand loads its fonts from Google, as a customer's site does, and a page's load event waits for
them; and Craft's CKEditor field loads its import-map shim from jspm, which an entry editor's load event waits for. So
the suite never asks them during a run: every spec takes Playwright's `test` from `test.ts`, whose `context` answers
`fonts.googleapis.com` and `fonts.gstatic.com` from `.cache/google-fonts/`, and a package file from `ga.jspm.io` at the
version its address names from `.cache/jspm/` (both gitignored). The copy fills itself the first time a file is
fetched, a font stylesheet per engine and a font file or a script once; a file that is neither there nor reachable
within 10 seconds is aborted, so the page loads without it and a spec watching failed resources reports it. A context
a spec opens itself (`browser.newContext()`, `browser.newPage()`) calls `serveRemoteCopies(context)`.
`tests/E2eSpecsTest.php` holds both. The CP preview's Tailwind browser build ships in the editor bundle
(`PreviewController::TAILWIND_BROWSER`), so it needs no copy: `V-parity` checks the frame loads it from the control
panel and draws a draft's classes with jsdelivr unreachable. `P-performance` alone sets
`remoteCopies` to false and asks the internet: it measures what a phone downloads, and a copy arrives uncompressed,
since no engine decodes a fulfilled body's `content-encoding`. To fetch the files again, move the folder to the
Trash; the next run with a connection fills it.

## A navigation the host's network change aborts

Chromium aborts every request in flight when the host's network changes, as when the Wi-Fi roams, one to this machine
included, and a navigation it aborts fails with `net::ERR_NETWORK_CHANGED`. `network-change.ts` retries a page's
`goto` and `reload` once on that error alone, and records it: every page of `test.ts`'s context does, a context a spec
opens itself through `retryNetworkChanges(context)` beside `serveRemoteCopies(context)`, and the global setup's
sign-in. A click or a submit is never retried, since it may post twice, unless the spec clicks through
`clickToNavigate(page, click, annotate)`: when the navigation the click started fails so, and Playwright's request says
it was a GET (S-write-structure's «Reload», which ends in `navigation.reload()`), it goes once to the request's URL; a
POST, another failure or a second change fails the spec. A single-use URL goes through `gotoFresh(page, fresh, label,
record)`, which takes a new one for its retry: Craft deletes an impersonation token once used, so the global setup's
sign-in and S-write-structure's `elevate()` mint another. The release suite runs a failed spec file again once. A spec's retry is an `environment` annotation of its test, the global setup's a line of its run's log, and
`scripts/release-suite.sh` lists both in `browser-<sha>.json` › `environment` and in its output, as no gate. Each record
carries the host's clock time, and the suite prints beside it the changes `network.log` holds within 10 s of it: an
address added or removed, an interface's change, a default route's (`browser-<sha>.json` › `network`; every other
message is only counted).

A navigation that fails leaves the browser's own error page, which commits up to a few tens of milliseconds after the
`goto` rejects and interrupts a navigation sent before then: Chromium's at `chrome-error://chromewebdata/`. The
retry waits for that commit, and a spec that makes a navigation fail calls
`settleFailedNavigation(page)` before its next one. WebKit commits no such page and goes on at once.

## Extending the seed

Add a `handle fileKey` line to `seed-fixture-site.sh`'s `HANDLES`, and a `fileKey export-file` line to
`FOUNDATIONS` if that file isn't already bound. Four real gotchas found building the first 11 handles
(Ilumnia's 8, Area's `area-comparison`/`-nav`/`-hero`), each with a mechanism already in the script:

- **A button/link instance `figma/plan` flags (`contract.button`) with no frozen style-set fixture for it.**
  Map it by hand in `fields-library/figma/map.json` instead of inventing network access —
  `figma/plan`'s own error says exactly this ("map it to one") — only when the specs seeding that handle
  don't exercise that node (`STYLE_SETS`'s own comment explains why building the real preset is usually the
  wrong call anyway).
- **A design system's real button/link style preset, once built, hard-fails `css/export`
  ("Does not compile") the moment the active Brand switches to a different design system.** Unlike colours
  (which just render as "Brand not active"), a custom textSize/textColor token only resolves against the
  CURRENTLY active Brand's foundations — there is no tolerant fallback. Prefer the hand-mapped default
  above; only build a real one (`STYLE_SETS`) while that same system stays the one left active afterward.
- **Two design systems' (or the library's own) global component share a Figma root name** ("Header",
  "Footer") — Craft refuses two GlobalSets with the same `name`. Add the handle to `RENAME_GLOBALS`.
- **A component's declared name is its raw Figma root name** ("01", "Services"), never carrying whatever
  identity the real historical import's did ("Ilumnia · Hero") — only rename it (`RENAME_COMPONENTS`) when
  a spec's own assertion names it; don't invent names nothing checks.

A fifth, non-obvious fact: **`craft up` must run once per `FOUNDATIONS` line, immediately after that
fileKey's own `HANDLES`, not once at the very end.** `PresetManager::install()` silently leaves a package's
presets out of Project Config entirely ("inactive", not just unstyled) when its migration runs under a
*different* Brand than the one it was built under — exactly what deferring `craft up` to after the whole
loop does the moment there is more than one `FOUNDATIONS` line.

The import line's own station tracking (`fieldslibrary_import_items`, Ready-for-dev status, a fingerprint)
needs a live Figma sync to move past "To check" — genuinely out of scope here. But `figma/check <handle>`
itself needs none of that: it reads only this plugin's own plan/structure artifacts, already on disk from
`figma/plan`, and creates the item (at "To check") with a real "checked" history event if none exists yet.
Add the handle to `CHECK_HANDLES` when a spec's review page needs that history to be non-empty.

## A component Structure mode made

`S-structure` and `H-a11y-cp` open Structure mode without writing, so they need a component it made: the seed copies
the writers' frozen golden package (`tests/fixtures/structure/list/expected/`, handle `pricing-cards`, a title and a
list of plans) into `fields-library/components/pricing-cards/`, writes its migration with `components/migration` and
runs `craft up`, as a hand-made package is installed, then checks it with `components/validate`.

`S-write-structure` makes one of its own, `e2e-structure-<stamp>`, from the presets index. Run it only between
`scripts/db.sh snapshot` and `restore`. Its teardown removes the package folder and migration files it wrote, so
the restored database is never handed an orphan migration.

## A template change on a deploy

`S-write-template-changes` saves the fixture template from the Control Panel. A deploy reaches linked pages another
way, by `craft up` applying Project Config path by path, which no spec can drive. `scripts/template-apply-check.sh`
does: it copies the site's `config/` into the web container's `/tmp`, changes the fixture template there and runs
`craft up` against the copy with admin changes off, as production would. It checks that a removed Section holding
content stops the apply, that a removed empty slot leaves the linked page, and that removing a template pages follow
stops the apply, printing PASS or FAIL per case. Run it only between `scripts/db.sh snapshot` and `restore`.

## The guide's screenshots

`FL_E2E_SITE_ROOT=/path/to/fields-library-e2e node scripts/guide-shots.mjs` takes the guide's screenshots of the type
settings, `docs/guide/images/brand-typography.png` and `editor-typography.png`, under the default Brand at twice their
size; their pages show them as `<img>` at half their pixel width, which `tests/Docs/GuideTest.php` holds. It runs its
own `db.sh snapshot` and `restore` around loading that Brand, and the restore writes the Brand's stylesheet back. Take
them again when the Brand page or the editor's Typography section changes, with the fixture site's plugin at the
commit they show.

## Front-end page content and forms

A handful of specs (`S-site`, `H-a11y-site`, `S-tabs`, `H-a11y-forms`, `H-write-forms`, `P-performance`) read
real rendered front-end content and Formie forms, not just imported components — `seed-fixture-site.sh`
imports those two Formie forms (`tests/e2e/fixtures/formie-{contact,newsletter}.json`, exported once from
fields-library-web with `ddev craft formie/forms/export contact,newsletter`) and then runs
`scripts/seed-fixture-content.php`, which builds the fixture site's own menu/carousel/Tabs/forms kit on its
fixture pages (idempotent: it saves its post again with the same content, and does nothing else once the kit page
already holds a Tabs module). The gotchas found building it:

- **Two different Formie forms on one page break the native (no-JS) page-reload flow.** Formie keys a
  completion's flash state partly to the submitted form's render position on the page
  (`Form::getSubmitStateKey()`); a page holding two different forms can answer the redirect with neither
  showing anything. Keep a form `postNatively()` tests (`H-write-forms`) the only Formie form on its page — the
  seed keeps Contact on its own page (`/fixture-contact`) and the newsletter alone in the footer.
- **The Figma imports' own sample photos are multi-megabyte originals**, never meant to be reused as a
  carousel's actual slide content: heavy enough on P-performance's slow-4G/CPU-throttled phone emulation to
  push its weight and CLS budgets over. The seed generates small flat-coloured SVG placeholders instead
  (`seed-fixture-content.php`) rather than querying `Asset::find()` for whatever images happen to exist.
- **The kit lives on fixture pages, never on the reference site's home.** The reference site's home is its
  product page, whose nav and footer are its own imports (the site's Fields Library › Settings choose them for every
  page), so the menu/carousel/tabs kit and the library footer's newsletter are on `/fixture-kit`, the moving blocks
  (Brands › Scroll, Testimonials › Scroll and Vertical, `S-marquee`) on `/fixture-motion` and Contact on
  `/fixture-contact`, all with the library's nav and footer (their template, `fixtures/templates/library.twig`), and
  Area's imported nav and footer on `/area` (`fixtures/templates/area.twig`), each copied into the site's
  `templates/_fixture/`; the specs read those paths. `/fixture-post` is a post whose body holds every element the
  rich text styles, drawn by the site's own `_post.twig`.
- **The reference site's own Brand is set aside first** (`brand/save` into `fields-library/brands/site.json`):
  once the fixtures' foundations replace it, its own imports and their button and link styles wait for it
  («Brand not active») instead of failing `css/export` (`docs/specs/P4-BRAND.md` §9). Then the seed loads the
  plugin's default Brand (`brand/save --defaults`, `brand/load`) before the first foundations: a load keeps the
  tokens a Brand has, so without it the fixture kept fields-library-web's own (its neutral stops) under Ilumnia's and Area's,
  and a change to fields-library-web's Brand changed what the specs measured here.
  The two detached packages (`home-nav`, `home-pricing`: the site's own components, with no lock) use five tokens
  of `site.json` that the default Brand lacks, so their presets would wait for it too. The seed carries those tokens
  into the default Brand (`SITE_TOKENS`, `scripts/carry-brand-tokens.php`), so the packages draw their looks.
- **The seed installs the version's shipped presets** (`presets/install`, which must exit 0) before the content
  seed and before `css/export` and the build, as a site that updates does: the specs read the presets of the plugin
  under test, not those the fixture's Project Config was last written with, and the fixture's own presets, copies
  of shipped ones (`seed-fixture-content.php`), copy the version's. The content seed installs none itself
  (`tests/E2eSpecsTest.php` holds both).
- **An import's form field is its own instance of `fl_form`**, named after its prop's source (`form` for
  area-footer), not `fl_form`: set it by that handle. `FORM_PLACES` marks the form's place after the import, as
  `figma/form` does for a site builder.
- **What a spec needs to know of the seeded site** that its fixtures cannot say (the sample image's element id)
  the seed writes to the site's `storage/e2e-fixture-site.json`, which a spec reads through `FL_E2E_SITE_ROOT`.
- **A nav or company global with no preset still renders** (a missing preset never hides content, P5-INSTALL),
  but an image node with no preset-driven `imageWidth`/`imageHeight` style renders at its asset's own intrinsic
  size — an SVG logo wide enough for a desktop nav overflows a 375 px one (`S-site`'s sideways-scroll check).
  The seed gives `fl_global_nav` a real shipped preset (`links-left`) for this reason, not just `fl_company` a
  logo.
- **The phone menu needs items:** `S-site` tabs past its last one to check that leaving it closes it, and an empty
  menu gives the focus nowhere to go in it. The seed fills `fl_global_nav.fl_nav` with the Nav's placeholder shape
  (two links and a dropdown) only while it is empty.
