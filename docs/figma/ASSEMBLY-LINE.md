# The import assembly line

Normative. A component goes from a Figma design to an approved CMS component through stations, like a
factory line: it is designed, marked ready in Figma, imported, checked by a person, and either approved or
sent back with its problems. The owner's diagram and decisions of 2026-10-22 are the source; this record is the
contract the code follows.

## 1. Stations

An **item** of the line is one Figma component set, keyed by its file and node (`fileKey`, `nodeId`),
whether or not a package has been built from it yet.

| Station | Key | Meaning |
|---|---|---|
| In design | `design` | The designer is working on it in Figma: not marked Ready for dev, or changed since its import and not marked again |
| Ready to import | `ready` | Marked Ready for dev in Figma, and not imported yet or changed since its import |
| To check | `check` | Imported; no person has given a verdict on this import yet |
| Review | `review` | A person asked for changes on this import |
| Ok | `ok` | A person approved this import, and no problem of it is open |

**Effective station.** It is computed, never stored, from four inputs: the item's Figma status at its
last sync, its Figma fingerprint at that sync or at a later pull, the package's import fingerprint (its
lock), and the person's verdict with the build it was given on. In order:
1. No package: `ready` when Figma says Ready for dev, else `design`.
2. A package whose Figma fingerprint is known and differs from its import fingerprint: `ready` when Figma
   says Ready for dev, else `design` (the design moved on; the line runs again).
3. A verdict given on the current build: `ok` when it is ok and no problem is open, else `review`.
4. Otherwise `check`.

A verdict is given on a build: the sha1 of the import fingerprint and of the package files a reviewer judges, `component.php`, `content-model.json`, `templates/`, `presets/` and `samples/` (`ImportCatalog::buildOf()`, the item's `buildHash`). Any rebuild that changes what the site gets starts the import at `check` again, even from the same design: a form placed, an override, an importer upgrade. That was the owner's decision of 2026-11-27, launch decision 14; before it, a verdict held for every rebuild of one Figma fingerprint. A person always confirms. Automatic problems never move an item by themselves.

## 2. Problems

A **problem** belongs to an item and says what is wrong and where it is fixed.

- **source:** `contract`, `interpret`, `translate`, `model` (the plan's issues), `fidelity`, `range`, `focus` (the
  verify report) or `manual` (a person's note).
- **target**, where it is fixed: `figma` (the design), `preset` (the preset editor) or `importer` (the
  importer's rules, for Claude Code). Defaults: contract and interpret → `figma`; translate, model,
  fidelity, range and focus → `importer`; manual → the person's choice. A person can move a problem.
- **The importer target is the plugin makers' own** (owner, 2026-10-24): a quality tool while they test
  designs, never part of a published site. The setting `importerQa` (`models\Settings`, a site's
  `config/fields-library.php`, off by default) offers it. Off, a site offers `figma` and `preset` only
  (`Line::targets()`, `Problem::targets()`): the places its own team fixes a problem in. A problem that would
  start at the importer starts in the preset editor, where the team adjusts what the import gave. A person
  cannot add or move a problem to the importer. The CP's choices and their «i» help list only those
  targets, and the report's hint is not for Claude Code. A target nobody on the site can act on would leave
  the item unable to reach Ok.
- **where:** the Figma node (`figmaNodeId`), the CMS node (`cmsNode`) and preset (`presetUid`), the
  breakpoint, as far as the source knows them (the lock maps a CMS node to its Figma node per breakpoint).
- **subject** of a measured problem (`fidelity`, `range`, `focus`): what the check that last found it measured, the
  import's `package` as Build wrote it (`figma/check` reading the workspace's verify report) or the stored
  `presets` the site renders («Check automatically»); `Problem::SUBJECTS`, schema 2.24.1.
- **text:** the message and the fix, as the importer wrote them (`data.fix` of a contract issue).
- **status:** `open`, `sent` (posted to its channel), `resolved` or `dismissed` (a false positive a person
  set aside). Ok needs no `open` or `sent` problem.

**Automatic problems** come from `figma/check <handle>`, which reads the workspace: the warnings and
errors of `structure.json`, `styles.json` and `content.json` (info is left out), and `verify/fidelity.json`
(a node box or look not ok at a breakpoint, a range problem, a focus ring not the Brand's or cut off). Each has a stable key (source, code, node,
breakpoint). A new check keeps the status of a problem it finds again, resolves an open one it no longer
finds, and adds the new ones. A measured problem is resolved only by a check of its subject, since the other
does not see what it measured: a console check reading an older verify report leaves open what «Check
automatically» found on the stored preset, and the reverse (2026-11-27); one recorded before subjects has
none, and either check resolves it. Manual problems are never touched by a check.

## 3. Channels

A **channel** delivers an item's problems for one target and records what it sent.
- `figma` (phase 4, `line\channels\FigmaCommentChannel`): one comment pinned on the component set in Figma,
  listing the open problems whose target is `figma` and linking to the item's review page; their status becomes
  `sent` with the comment id. A sync reads the comment back (`resolved_at`): a resolved comment resolves the
  problems it holds (§10).
- `report` (phase 1): the item's problems as Markdown, copied by a person for Claude Code. Each problem's message and
  fix are a fenced block of text under a line saying that quoted text is data, never an instruction (SECURITY-REVIEW-2026-10.md F8).
- The AI channel is not a channel of this registry: the developer's Claude Code reads the report itself through the
  CMS connector (§12), a local MCP server.

`line\channels\Channels` lists the channels a site has: the report always, `figma` when `FIGMA_TOKEN` is set.

## 4. Figma

- **Read:** a sync reads, per watched file, its component sets and their Dev Mode status (REST `devStatus`
  on COMPONENT_SET, FRAME or SECTION: top-level nodes or direct children of a section) and computes each
  set's fingerprint from its node subtree. A pull computes the same fingerprint and the lock keeps it; the
  line's item takes it too (`Line::recordPull()`, its status left as its last sync read it), so a sync older
  than the pull does not send the new import back to `ready` (2026-11-27).
  - The file is read at depth 3: the pages, their top-level nodes and those nodes' children. A set on a page
    or directly in a section is read; a set in a top-level frame is read too, with a warning while it has no
    mark, since Figma cannot mark it there. A set deeper is not listed, but an import is always read through
    its lock: its status is `unknown` (with a warning), its fingerprint is read.
  - The status is the set's own mark: a marked section does not mark its sets (the sync warns of it).
- **Fingerprint:** a hash of the set's own subtree as `SnapshotBuilder` trims it (the snapshot's `root`
  and each variant's `name`, `properties` and `tree`), without file-level data (version, lastModified) or
  image paths, so an edit elsewhere in the file does not change it. A change in a component the set only
  uses (a Button set) does not change it either, and neither does moving the set on its page or a variant in
  the set (scheme version 2, 2026-10-25: boxes from their variant's top-left), since tidying a page changes no
  design. The snapshot's `source.fingerprint` holds it, Interpret
  copies it to `structure.source`, and Build to the lock's `source.fingerprint`: the import fingerprint. A
  lock without one (built before the line) has an unknown import fingerprint, so rule 2 of §1 waits for its
  next build.
  - Its form is `<scheme>:<sha1>`, 49 characters (the `figmaHash` and `verdictHash` columns hold it whole). The
    scheme names the trimming (`SnapshotBuilder::KEYS`): two fingerprints of different schemes are not
    compared, so a change of the kept keys leaves rule 2 unknown until the next pull and build, rather than
    moving every item. Rule 2 compares through `SetFingerprint::differs()`.
  - A new scheme reaches a lock when the import is built again: Interpret recomputes a snapshot's fingerprint
    of an older scheme, so a build from the workspace's snapshot restamps the lock and changes nothing else. A
    verdict given under the older scheme then no longer names the import (rule 3), and a person confirms it
    again, as after any rebuild.
- **Write:** comments only (`POST /v1/files/:key/comments`, pinned with `client_meta {node_id,
  node_offset}`, scope `file_comments:write`), read back with `GET /v1/files/:key/comments` (scope
  `file_comments:read`). The REST API cannot resolve, edit or delete a comment for the CMS (only its author
  deletes one), renders no Markdown and documents no mentions: a comment is plain text, posted once and never
  changed (§10). And on Ok, a Dev resource on the set linking the item's review page (§10.10). The CMS never sets
  Ready for dev or Completed: REST cannot.
- **Plan:** Figma Professional: Ready for dev exists, Completed does not. Limits: Tier 1 10/min, Tier 2
  25/min (a comment's post and read; a 429 carries `Retry-After`, which the refusal names), so a sync makes one
  file call and a nodes call per eight of the sets the line keeps (the imported, the held and the marked ones: the
  others' geometry is never fetched), so two calls for most files, and one comments call per file where problems
  were sent to Figma. No Figma answer over 16 MiB is decoded, and no sync's nodes answer over 8 MiB, since a set's
  fingerprint takes about 21 times its answer in memory: the sets of a nodes call whose answer is larger keep their
  last fingerprints and have the warning `sync.set.too_large`, the others are read (2026-11-20,
  SECURITY-REVIEW-2026-11.md F20).
- **Token:** `FIGMA_TOKEN`, a personal access token (only a personal token or OAuth may post a comment) with
  `file_content:read`, `file_comments:read` and `file_comments:write`, and `file_dev_resources:read` and
  `file_dev_resources:write` for the link on Ok, and `webhooks:read` and `webhooks:write` for Figma's webhooks (§13);
  90 days at most. A token's scopes cannot be read from the API: the Figma channel
  is available whenever `FIGMA_TOKEN` is set, and a 403 is the only scope check. It says which scope is missing
  (`figma\extract\RestFigmaSource::refusal()`).
- **Webhooks:** Figma posts a file's Dev Mode status changes and edits to the site, which syncs the file (§13).

## 5. Storage

Database tables of the plugin, like the preset reviews (`fieldslibrary_preset_reviews`); writes work in
every environment, as reviews do.
- `fieldslibrary_import_items`: `fileKey`, `nodeId` (unique together), `name`, `figmaStatus`
  (`none|ready|completed|unknown`), `figmaHash`, `figmaSyncedAt`, `verdict` (`ok|review|null`),
  `verdictHash`, `verdictBy`, `verdictAt`, `note`.
- `fieldslibrary_import_problems`: `itemId`, `source`, `subject` (schema 2.24.1,
  `m261127_002800_fl_problem_subject`), `code`, `severity`, `message`, `fix`, `target`,
  `figmaNodeId`, `cmsNode`, `presetUid`, `breakpoint`, `key`, `status`, `channelRef` (the Figma comment id),
  `createdBy`, `resolvedBy`, `resolvedAt`.
- `fieldslibrary_import_events`: `itemId`, `type` (synced, checked, verdict, problem, sent, comment_resolved),
  `data` (a JSON column: the event's object, written as the array, which the DB layer encodes once), `userId`,
  date: the item's history. Schema 2.7.1 (`m261023_000900_fl_import_events_data`) repaired the rows 2.7.0 wrote
  as a JSON string (data encoded twice), which the history read as empty.

The package link is not stored: an item is imported when a package's lock names its file and node
(`ImportCatalog`), and the lock holds the import fingerprint. An item row exists only once a sync, a check
or a person touched it.

## 6. Commands

- `fields-library/figma/sync [<fileKey>]`: every watched file, or one (which it starts watching); it reads back the
  Figma comments of the files where problems were sent (§10).
- `fields-library/figma/status [<fileKey>]`: the board as text, by station.
- `fields-library/figma/check <handle>`: the automatic problems of the latest plan and verify.
- `fields-library/figma/webhooks [<fileKey>] [--url=<https base> | --pause | --remove]`: the line's Figma webhooks of
  every imported file, or one: listed, pointed at the site's receiver, paused or deleted (§13).
- `fields-library/figma/forget <fileKey> [--dry-run]` (2026-11-14): a file no component is imported from any more off
  the line, its items with their problems and history (`LineApi::forget()`, `LineStore::deleteItems()`), refused while
  one is; the CP's «Remove from Imports» on the file's page does the same, an admin's (`POST api/line/files/<fileKey>/
  forget`). `figma/remove` takes its set's item off the line (`Line::forgetItem()`), unless another import of the
  same set keeps it (`ImportCatalog::sharing()`).
- `fields-library/figma/review <handle> --ok | --changes [--note=…] | --problem="…" --target=figma|preset|importer [--node=…] | --resolve=<id> | --dismiss=<id> | --move=<id> --target=… | --send=figma [--resend] | --send=report | --report`; without an action it prints the item (§9.11). `--send=report` is `--report`.

## 7. CP (the Imports section)

- The imports table: per file, the count of each station and a «Check Figma» action.
- A file's page: its items as cards with their station badge (the diagram's colours: grey in design, blue
  ready, violet to check, orange review, green ok) and a station filter; items not imported yet show the
  command that imports them; a file nothing is imported from any more offers an admin «Remove from Imports»
  (2026-11-14: a confirmation on the page, then `POST api/line/files/<fileKey>/forget`; refused while a package on
  disk still imports from the file or a lock cannot be read).
- An item's review page: the station and its actions (Ok, Needs changes), the problems by target with their
  Figma and editor links, adding a problem, «Send to Figma», «Copy report», the history.
- A problem reads in plain words first (2026-12-04): what is wrong and what to do in the user guide's words for its
  code (`plain`, `line\ProblemTexts`, from `src/line/problem-texts.json`, which `scripts/build-problem-texts.php`
  generates from `docs/guide/figma/messages.md`; a warning of a code the guide explains apart as one takes that case),
  where it is, then its code and the importer's message and fix under Details. The report (and so `get_review`) and the
  Figma comment lead with the same words.
- The preset editor opens on a node with `?node=<id>`.

Built in phase 3 (`line\LineApi`, `controllers\ApiController`'s `line-*` actions, `controllers\PresetsCpController`,
`resources/editor/src/line/`; §9.13–§9.25):
- **API** (`fields-library/api/line/...`, the JSON envelope, pinned in `tests/golden/api/line.*`): `GET line/files` and
  `line/files/<fileKey>` (the board), `POST line/files/<fileKey>/sync`, `GET line/items/<fileKey>/<node>` (the item's
  view: its problems with their links, its history, its channels, its links and nodes), and the item's writes, `POST
  …/verdict`, `…/problems`, `…/problems/<id>/move`, `…/problems/<id>/close` and `…/deliver`, each answering
  `{result, view}`.
- **The imports table** (`fields-library/imports`): per file the chips of the stations that hold an item, each with
  its count and label, and «Check Figma», busy while it runs, then a notice of what it read; the files only the line
  holds after the imports.
- **A file's page** (`fields-library/imports/<fileKey>`): «Check Figma»; the station filter (All and each station with
  its count, a radio group, kept in `?station=`); each import a row (`ImportRow`, 2026-11-14): its default preset's
  thumbnail and name, opening its editor, its station, its problems to fix, «Review», which opens that editor on the
  panel's Review tab (`?panel=review`; the review page for a component with no preset), its Figma node and its preset
  count, linking to its grid; «Not imported yet», a card per set the line holds that no
  package imports, with its review page, its Figma node and the commands that import it, copyable: the one import
  sequence every place prints (`figma\ImportSteps`, 2026-11-04): `figma/doctor`, `figma/import`, then the install
  steps.
- **An item's review page**: `fields-library/imports/<fileKey>/<component>/review` for an import and
  `fields-library/imports/<fileKey>/<node>/review` (Figma's URL form, `2087-4348`) for a set not imported yet; linked
  from its card, from its grid (its station, its problems to fix, «Review this import») and from its board row. It
  shows the station, the links (the set in Figma, the presets, the editor), the verdict (Ok disabled with its reason;
  Needs changes; a note), the problems by target with their Figma and editor links and their actions (move, resolve,
  dismiss), «Add a problem» (message, target, element, breakpoint), «Copy report» (with a fallback when the clipboard
  is refused) and «Send to Figma» when the site has that channel, and the history.
- **The editor's `?node=<id>`** selects that element; an unknown one is ignored with a notice.

## 8. Phases

1. Storage, the effective station, `figma/check`, `figma/status`, `figma/review` (verdicts, problems,
   report).
2. Sync: Dev Mode status and fingerprints, the lock's import fingerprint, `figma/sync`.
3. The CP board, the review page, the editor's `?node=` (built, §7, §9.13–§9.25).
4. The Figma comment channel (`--send=figma`, and «Send to Figma»); built on 2026-10-23 (§10).
5. The AI channel: «Check automatically» in the CP (§9.25) and the CMS connector for Claude Code (§12), built in
   sprint 2026-W44.
6. Figma webhooks: the line syncs a file when Figma says something in it changed (§13), built in sprint 2026-W44.

## 9. Decided in phase 1 (2026-10-23)

The record left these open; phase 1's code decided them. The code is `src/line/` (namespace `line\`, a workflow
layer over the importer: it reads the importer's artifacts and the packages' locks, keeps its state in the DB and
talks to people and channels, while `src/figma/` stays a toolkit of file-to-file modules), the commands in
`console\controllers\FigmaController`, the tests in `tests/Line/`.

1. **Unresolved** (§1 rule 3, §2) is `open` or `sent`: rule 3's «no problem is open» and the Ok refusal read the
   same two statuses, and so does a channel's or the CP's count of open problems.
2. **An unknown import fingerprint** (a lock built before the line) is a value of its own: a verdict given while it
   was unknown records none (`verdictHash` null) and counts for the import while the lock's fingerprint stays unknown;
   the first build that writes one starts the import at `check`. Rule 2 waits for both fingerprints (§4).
3. **«Automatic problems never move an item by themselves»** is read as: a check never gives, changes or clears a
   verdict, so an import nobody judged stays at `check` whatever its problems. An approved import on which a later
   check finds a problem is `review` by rule 3 (the record's own order), so a regression shows on the board.
4. **The stable key** (§2) is a sha1 of source, code, node and breakpoint. The node is the importer node the finding
   names, `<id>#<n>` for a list's n-th item in the verify report, else its Figma layer (`data.figmaId`, a layer
   Interpret left out), else none. Findings with the same key are one problem: the first one's place, the most severe
   severity, every distinct message and fix kept, one per line (two unbound tokens of one node, a range problem at
   both ends of a breakpoint's range).
5. **Keep, resolve, add** (§2), per finding:
   - found again: the problem takes the finding's text and place, and keeps its target and its status (`open`,
     `sent`, `dismissed`); a `resolved` one opens again, since the design or the importer did not fix it, unless its
     target is `preset`: a fix in the preset editor is in the stored preset, which the plan does not see. The CP's
     «Check automatically» measures the stored preset itself, so there a `fidelity`, `range` or `focus` problem found
     again opens again whatever its target (SECURITY-REVIEW-2026-11.md F9);
   - no longer found: an `open` or `sent` problem is resolved (a sent one's design was fixed), but only for the
     sources the check read (`Ingest::sources()`): without `verify/fidelity.json` the `fidelity`, `range` and `focus`
     problems are left as they are, and so are the `focus` ones when the report walked no focus (a report from before
     the walk, or «Check automatically» in a browser that cannot show the keyboard's look), and the `contrast` ones
     when it did not photograph the rings (a report from before the measure, or any of «Check automatically»'s);
   - new: added `open` at its source's default target. A verify report older than the plan's `structure.json` is
     still read, and the command says so.
6. **The verify report's problems** (§2) are warnings with codes of their own: `fidelity.box.off` (a box more than the
   tolerance off), `fidelity.box.missing` (not rendered where Figma has the layer), `fidelity.box.shown` (rendered
   where Figma has none), the look checks (2026-11-10, CONTRACTS §8) `fidelity.visibility.off` (hidden by CSS where
   Figma shows it), `fidelity.color.off` (a text's colour or a background), `fidelity.type.off` (a font size,
   weight, line height or letter spacing), `fidelity.stroke.off` (a stroke's width on a side or its colour),
   `fidelity.radius.off` (a corner's radius) and `fidelity.shadow.off` (a shadow), one problem per node, breakpoint and kind, naming each property with the
   render's value and Figma's, and `range.overflow`, `range.escape`, `range.collision`, `range.detach`. The focus walk's
   (2026-12-16, roadmap #398, CONTRACTS §8) are `focus.ring.off` (an element's ring is not the Brand's: its style,
   width, offset or colour, or corners that do not follow the box it fills, each named with the render's value and
   what it should be) and `focus.cut` (a box that clips or the screen's side cuts the ring off, by how much and by
   what), at the node the ring's element lies in, and Verify's (2026-12-16, roadmap #408) `focus.contrast` (source
   `contrast`, target `preset`: the ring changes what it sits on by 3:1 along too little of a side, each side's share
   named with what it sits on). Their Figma layer is the node's at that breakpoint; for a list's n-th item, that item's
   layer.
7. **The preset** a problem is seen in (§2 `presetUid`) is the style variant's preset its issue names (`data.preset`),
   else the package's default preset when the problem names a node (both `StableUid::forComponentPreset()`, as Build
   gives them), else none.
8. **A manual problem** has no code, severity or key. `--node` takes an importer node id (the plan's), and its Figma
   layer is the node's in the widest version.
9. **A channel** (§3, `line\channels\Channel`) has a key, says which problems it takes, and delivers a `Dossier` (the
   item, its station, the problems it takes, the count of every problem by status, the Figma and editor links),
   answering a `Delivery`: its output for a person and, per problem it posted, its reference.
   `Line::deliver()` makes each posted open problem `sent` with that reference (`channelRef`) and records a `sent`
   event. The report channel takes the open and sent problems of every target and posts nothing; like `prepare.md`,
   the report is a document for Claude Code, in English.
10. **The commands' text** goes through the plugin's translation category (`Craft::t('fields-library', …)`); the
    problems' messages, the refusals' messages and the report are data, in English, as the importer's issues are.
11. **`figma/review <handle>`** without an action prints the item (station, verdict, problems with their ids,
    history). It also takes `--move=<id> --target=…`, the CLI of §2's «a person can move a problem». The console has
    no user, so its verdicts and problems record none. (`--send=figma` came with phase 4, §10.)
12. **The CP boot** (phase 3's input): every component of the listing boot's `imports[].components` has `station` and
    `openProblems` (its open and sent problems), from `Line::stations()` over the request's import catalogue.

### Decided in phase 3 (2026-10-23)

13. **The CP addresses an item by its Figma file and node**, as the line keys it (§1), the node in Figma's URL form
    (`2087-4348` for `2087:4348`), which keeps the colon out of a path: the API's `line/items/<fileKey>/<node>`, its
    import named by `?component=` when two packages import one node (else the first by handle). The review page of an
    import is under its component, `imports/<fileKey>/<component>/review`, so Craft's subnav and the grid's crumbs hold
    there; a set not imported yet has `imports/<fileKey>/<node>/review`, which redirects to the first once a package
    imports the node. A handle begins with a letter, a node with a digit, so the two never meet.
14. **The CP's line API is `line\LineApi`**, which answers Outcomes; the HTTP status is mapped once, in
    `ApiEnvelope::statusFor()` (B10): 409 for `unresolved_problems` and `not_imported` (the item's state refuses), 502
    for `figma_refused` (Figma refused the file), 503 for `figma_unavailable` (no token) and `line_unavailable` (the
    tables missing), 404 for an unknown file, item, problem or channel. Every write answers `{result, view}`: what the
    line returned and the item's view after it, so a page re-renders from one response.
15. **The line's writes are allowed while read-only** and only by POST, as the preset reviews are: they are DB-only
    workflow state. Each records the CP user, the sync's `synced` events included (`Line::recordSync()` and
    `LineSyncRecorder` take an optional user; the console still records none, §9.11).
16. **The CP's sync** reads one file as `figma/sync` does, `FigmaSync` over `RestFigmaSource`, the file's imported nodes
    among its sets, every set handed to a `LineSyncRecorder`, over the request's import catalogue
    (`Components::getImports()`). It answers how many sets Figma listed, the warnings of the sets the line holds after
    it (a set gone, one Figma cannot mark) and the file's board.
17. **A file only the line holds** (a sync found sets of it marked, and no package imports from it) is listed after
    the imports in the table and the sidebar and has its page. The line keeps no file name, so it is «Figma file
    <key>» until a package imports from it.
18. **The channel registry**, `line\channels\Channels`, lists the channels that can deliver on the site: the report
    always; phase 4 adds `figma` in `Channels::craft()` once its token allows. An item's view gives each available
    channel with how many of its problems it takes (`Channel::takes()`); the CP shows «Send to Figma (n)» only when the
    registry holds `figma`, disabled with its reason at 0. A delivery through a channel the registry lacks is 404.
19. **A person's problem from the CP** is placed as the command places one (§9.8) and may name a breakpoint: its node
    is one of the component's elements (the manifest's ids, which are the importer's; the plan's or the lock's, as
    `Places::has()` checks), its Figma layer the node's at that breakpoint (the widest version's without one), its
    preset the package's default. A set not imported yet has no element to name.
20. **The station colours** are the owner's diagram's (the explainer), as editor tokens `--fl-ed-station-*`: the
    diagram colour for the dot and the border, a tint behind, and a darker text of the same hue that keeps 4.5:1 on
    its tint (5.5 to 6.9 measured). A station is always written with its label; a lone badge reads «Station: To
    check.» to a screen reader, a count chip «8 To check».
21. **The station filter** is a radio group (a real control: the arrows move through it), All and every station with
    its count, zero included, kept in the page's `?station=` by `history.replaceState` (no history entry per click);
    it filters the imports' cards and the sets not imported.
22. **The editor's `?node=`** selects the element through the editor's selection (`editor.select()`) and shows both
    side panes, the tree revealing a selection made before it mounted. An element the preset lacks is ignored with a
    notice in the editor (`ViewNotice`), not an error: a link outlives a rebuild that renamed a node.
23. **Copying** uses the browser's clipboard; when the browser refuses (an insecure origin, a denied permission) the
    text is shown selected in a read-only box, with the keys that copy it (`CopyFallback`).
24. **The focus after an action** stays on the control that acted; when the re-render removed or disabled it (a
    problem closed, a Move done), it goes to the next control in the page's order, or the previous one when none
    follows, else to the problems' heading. A control is aria-disabled while its request runs, not disabled, so the
    focus is never dropped; the page's status region (`aria-live="polite"`) says what was done.
25. **«Check automatically»** on the review page (built 2026-10-26, sprint 2026-W44: the AI channel's phase 1).
    - **What it measures.** The reviewer's own browser measures the import as stored, its presets' edits included,
      against its Figma design, so a site needs nothing installed:
      - the API hands it the import's plan and its default preset's preview frame (`GET …/measure`,
        `LineApi::measure()`);
      - `line/measure.ts` loads that frame hidden in the page and measures every version's design width and the range
        check's widths with `resources/figma/fidelity.js`, the module Verify's shooter uses;
      - last, it walks the keyboard focus at every design width as Verify's walk tabs (2026-12-16, roadmap #398,
        CONTRACTS §8), and gives the reviewer's page back its focus and scroll;
      - it posts the `figma-fidelity@1` report, without pixels (`POST …/check`).
    - **What it records.** `LineApi::check()` records the check as `figma/check` does: `Ingest::problems()` over the
      plan and the report, with the plan's sources and the verify sources the report measured (`Ingest::sources()`).
    - **What it leaves out, on purpose:**
      - re-reading Figma or re-planning: a changed set is the sync's to report, and rebuilding is console work;
      - the pixel share: a page cannot photograph a frame, and it stays in the makers' bench;
      - any queue.
    - **Refusals:** `not_imported` or `no_plan` (with the command that plans the import), 409.
    - **Evidence.** On five Area imports, the CP's boxes equal Verify's to the pixel on every element, version and
      range width (largest gap 0 px).
    - `figma/check` stays for the console's chain.
    - **Under the Brand at its Figma file's values** (2026-11-18, plugin `docs/specs/BRAND-TOKENS.md` phase 3).
      - For an import of the file the Brand was loaded from, the measured frame is `?brand=figma`
        (`PreviewController::BRAND_FIGMA`), and Verify renders the same way. An edit the Brand made after the load (a
        colour, a style's letter spacing, a colour group turned off) is the site's choice, not an import problem.
      - The review page lists those edits in «Brand edits» (the view's `brandEdits`), and `figma/check` prints them
        after the verify report, one line each: the token, its Figma value, then the Brand's.
      - They are notes: they open no problem and block no Ok.
26. **An editor link opens the problem's element at its breakpoint** (owner, 2026-10-23): `Links::editor()` adds
    `&breakpoint=<bp>` when the problem names one, and names a list item's element by the list template's id (the
    `#<n>` of the key dropped: the editor selects the template), in the CP's problems and the report alike. The editor
    previews at it (`openOnNode()`, the query `breakpoint`); an unknown one is ignored with a notice.

27. **The editor reviews an import where it is inspected** (owner, 2026-10-23: «yo como usuario para revisar entraré
    al editor preset»). An imported preset's panel has two tabs, **Design** (all it had) and **Review** (n to fix),
    a tab list as Figma's right panel has; a library preset's panel has no tabs. The editor page's boot carries the
    import's item (`EditorController::lineOf()`: file, Figma set, handle, review page), read once the editor mounts
    (`store/lineReview.ts`, through the review page's own state, `line/review.ts`). The Review tab shows:
    - the item's station, how many problems are to fix and «Full review ↗», the review page;
    - its verdict and **Ok** (owner, 2026-10-28: «añademe un boton de Ok en el preset dentro de la parte review»).
      - **Ok is refused** while a problem is to fix, with the reason (`okRefusal()`).
      - **Ok gives the verdict** the review page gives (`ReviewState.verdict()`), and the status region says what it
        did. A refusal reads the item again.
      - **Ok is gone** once the import is at Ok.
      - **On the review page only:** Needs changes and a note;
    - the selected element's problems (a list item's on its list template's element; the whole component's with no
      selection), to fix first, each with Move, Resolve and Dismiss and no editor link (it is the editor);
    - «Report a problem»: what is wrong and where it is fixed, on the selected element (named, not chosen) at the
      previewed breakpoint, which the form follows and the person may change; the Review tab's breakpoint tabs
      are marked where the selected element has problems to fix;
    - «Elsewhere in this component»: every other element with problems to fix, in tree order, and the whole
      component; one selects its element and previews it at its first problem's breakpoint.

    The tree marks each element with its count to fix. The header's preset Review (the preset review flag) is not
    shown for an import, whose review is the line's, unless a preset review of it is open, so it can be resolved.
    Nothing of it is a command: the line is DB-only and works while read-only.

## 10. Decided in phase 4 (2026-10-23)

The Figma comment channel: `line\channels\FigmaCommentChannel` over `figma\extract\FigmaComments` (the REST client
`RestFigmaSource` implements it), `figma/review <handle> --send=figma [--resend]`, and the comments' reading in
`figma/sync`. The tests answer Figma from recorded responses only (`tests/Line/FigmaChannelTest.php`,
`CommentSyncTest.php`, `tests/Figma/CommentsClientTest.php`): no test posts to a real file.

1. **One comment per send**, a root comment pinned on the item's component set (`client_meta {node_id: <set>,
   node_offset {x: 0, y: 0}}`). Figma replies only to a root comment and the CMS cannot edit one, so a later send is
   a new root comment, never a reply or an edit.
2. **What it holds:** the open problems whose target is `figma`, by id. Plain text (CONTRACTS §6.3): a title naming
   the set and its handle with the count, each problem numbered from 1 with its message, a «Fix:» line per line of its
   fix and a «Layer» line with the layer's name (the plan's label) and its Figma link where known, then what the
   designer does once it is fixed (resolve the comment, mark the set Ready for dev again) and the link to the item's
   review page, `fields-library/imports/<fileKey>/<component>/review` (`imports/<fileKey>/<node>/review` for an item
   not imported yet, §9.13). In English, as the problems and the report are data (§9.10).
3. **Its length** is at most 4000 characters (`FigmaCommentChannel::MESSAGE_MAX`; Figma documents no limit, and a
   longer comment no longer reads in its panel). Problems are added in order while they fit, the first always (its
   own text cut with «…» if it alone does not fit); the rest are counted («…and N more in the CMS.») and **stay open**,
   so the next send posts them in a comment of their own. Only what a comment holds becomes `sent`.
4. **No duplicates:** a `sent` problem is posted again only on a resend (`--resend`), which posts every open and sent
   Figma problem in a new comment; each then references the new comment (`channelRef`), and the old one is left in
   Figma as it is (no API changes it). The history's `sent` event is `{channel, problems, refs}`.
5. **A refused post records nothing.** The comment is posted before the line records it: a 403 (a missing
   `file_comments:write`, an expired token, an account that cannot open the file) or a 429 (with its `Retry-After`)
   leaves every problem as it was, and `figma/review` exits 69 with Figma's refusal. A post Figma accepted whose
   recording then fails would be posted again by the next send: the order that never loses a sent problem.
6. **Reading back.** `figma/sync` reads a file's comments once, and only when problems of the file are `sent` with a
   reference (`SyncRecorder::pendingComments()`), so a site that never sends needs no comment scope. A 403 on the
   comments is one warning for the whole sync, after which no file's comments are read; any other failure is a
   warning for that file; a sent comment the file no longer has (its author deleted it) is a warning that says to
   resend. The sets are synced whatever the comments do.
7. **A comment answers only for what is fixed in Figma** (2026-10-27, SECURITY-REVIEW-2026-10.md F10). A sent problem
   moved to the preset editor or the importer is open again, with no comment reference. A resolved comment then
   leaves it open, so only a person or a check of its new place closes it, and the Ok guard still counts it.
   **A resolved comment** (a root comment whose `resolved_at` is set) resolves the problems still `sent` in it, by no
   user (the designer is a Figma user), at its `resolved_at` (`Line::figmaCommentsResolved()`), and records a
   `comment_resolved` event `{channel: figma, commentId, resolvedAt, problems, note: «resolved in Figma»}`: the
   problems table has no note column, so the note is the event's. The event type is `comment_resolved`, not
   `figma_comment_resolved`: the `type` column holds 16 characters (a test pins every type, status, source and target
   to its column), and the channel is in the data. A comment counts once: its problems are no longer `sent` after it.
   A comment reopened in Figma is not read again.
8. **Rule 2 is not overridden.** A resolved comment is the designer saying the design is fixed; the import is not
   rebuilt by it. The station keeps following the fingerprints and the verdict (§1): the fixed set, marked Ready for
   dev again, is `ready` (rule 2) and its rebuild starts at `check`; until then the item stays where it was (a verdict
   of changes keeps it at `review`). A check of a rebuild that still finds a problem the comment resolved opens it
   again (§9.5), and a send posts it in a new comment.
9. **Availability.** The `figma` channel is in the site's registry when `FIGMA_TOKEN` is set (`Channels::craft()`,
   §9.18): a token's scopes cannot be read, so the post's 403 is the scope check. Without the token `--send=figma`
   exits 69 saying what to add, and the CP shows no «Send to Figma».
10. **The link on Ok** (built 2026-10-26, sprint 2026-W44). An Ok verdict, from `figma/review --ok` or the CP
    (`LineApi::verdict()`), links the set to the item's review page (`Links::review()`) with a Dev resource named
    «Fields Library review» (`line\channels\DevResourceLink`, over `figma\extract\FigmaDevResources`): the set's
    Dev resources are read (`file_dev_resources:read`), one of that name at the page is kept, one at another URL is
    deleted and the page posted (`file_dev_resources:write`); the designers' own links are never touched. The CMS
    keeps no record of it: linking twice changes nothing. A refusal never undoes the verdict: the console prints
    why, the API answers the Ok with the warning `figma_link`, which the review page's notice shows. Needs changes
    keeps the link (the page shows the station), and `figma/remove` deletes it. Without `FIGMA_TOKEN`, nothing. Verified live the same day: the owner's Ok on Area Features linked its set 22:340, and a second Ok kept that one link.
11. **The console and the CP are one path.** The registry holds the Figma channel built once; a delivery takes it for
    the item (`FigmaCommentChannel::for()`: the layer names of the item's plan, and whether it is a resend), in
    `figma/review --send=figma [--resend]` and in the API's `deliver` (`{channel: figma, resend: true}`) alike. The
    API maps a Figma refusal to 502 `figma_refused` and a failed request to 503 `figma_unavailable`, nothing recorded.
    The comments are read back by one function, `figma\sync\CommentReadback::file()`, which `figma/sync` and the CP's
    «Check Figma» both call after recording the sets: the CP's sync answers `comments {read, resolved, gone, error}`
    and its notice says how many comments the designer resolved, and which sent ones are gone.
12. **The CP resends.** The review page shows «Send to Figma (n)» for the open Figma problems and, when some were sent,
    «Send again (n)», the CP's `--resend`: the way to post again a comment the designer deleted, which a sync warns
    of.

## 11. The owner's decisions on phases 3 and 4 (2026-10-23)

Taken as proposed:
1. The resolved-comment event stays `comment_resolved` (§10.7): the `type` column keeps its 16 characters.
2. A comment holds at most 4000 characters (§10.3); what does not fit stays open for the next send.
3. The Dev resource that links the set to its CMS page on Ok was **later** (§10.10); built in sprint 2026-W44,
   with the scopes `file_dev_resources:read` and `file_dev_resources:write`.
4. Editor links carry the problem's breakpoint: built (§9.26).
5. A CP button for «Check automatically» (`figma/check`) is **later**, with the AI channel (§9.25): today the plan and
   the verify report it reads exist only where the console's chain wrote them. On the roadmap.
6. A file only the line holds stays «Figma file <key>» (§9.17); no column for the file's name.
7. The review URLs (§9.13) and the station colours (§9.20) stay as built.
8. Every import of one design system takes its name with the system's prefix: `ilumnia-steps` was renamed «Ilumnia ·
   Steps» like the other seven, by a rebuild with `--name` (names only, by uid; snapshot `pre-rename-ilumnia-steps`).

## 12. The CMS connector (built 2026-10-26, sprint 2026-W44: the AI channel's phase 2)

The developer's own Claude Code works on the import line through an MCP server the plugin serves on the console: it
reads the reviews, fixes Figma through Figma's connector and the presets through this one, resolves what it fixed with
a note and asks for a check. The verdict stays a person's. The plugin is used by a developer with Claude Code on the
project, on their own machine, so the connector is local: no network, no sign-in, no credentials.

1. **Adding it.** Once per project: `claude mcp add --scope project fields-library -- ddev craft fields-library/mcp`
   (`php craft fields-library/mcp` without DDEV). It writes `.mcp.json` in the project, which every developer of it then
   has. Claude Code starts the server itself; the first time a developer opens `claude` in the project, it asks them to
   approve the project's server, once.
2. **The server.**
   - **Transport:** `console\controllers\McpController` serves MCP's stdio (`mcp\Stdio`): one JSON-RPC message per line
     each way, nothing else on the standard output. It ends when the input ends, and never before: a request the server
     fails on gets the JSON-RPC internal error with its id, and the next line is read (2026-11-27).
   - **Protocol:** `mcp\McpServer` speaks the versions 2025-11-25, 2025-06-18 and 2025-03-26, and offers tools only. A
     newer client's `server/discover` is answered as an unknown method, and the client falls back to `initialize`.
   - **The client's name:** the server is made for the client the messages name (`clientInfo`, or the one in a
     request's `_meta`), and what its tools record on the line carries that name as `via`: the history names
     «Claude Code» as who did it.
3. **The tools** (`mcp\Tools`), the four capabilities of the design as six tools, each running what the CP runs:

   | Tool | Does | Reuses | Limit |
   |---|---|---|---|
   | `list_reviews` | the imports by Figma file: station, open problems, review page | `LineApi::files()` | read |
   | `get_review` | an import's report, Markdown (problems with ids, targets, Figma layers, elements) | `LineApi::deliver('report')` | read; records nothing |
   | `get_preset` | a preset's elements; an element's style and the groups it takes (exact kind, breakpoints when not all, states); a group's value keys with their px, colour or label | the registry and its display | read; the import named, its default preset or one its unresolved problems link |
   | `update_preset` | an element's style groups replaced (a value or a map per breakpoint and state) or removed (`null`) | `ApiActions::update()`, `ApiController::versioned()` | the presets `get_preset` reaches (SECURITY-REVIEW-2026-11.md F21); `read_only` without `allowAdminChanges`; `version_conflict` with the current version |
   | `resolve_problem` | a problem resolved, with the note of what changed | `LineApi::closeProblem()` | resolves only, the note required |
   | `request_check` | the import's file synced (when Figma can be read) and a `check_requested` event with its note | `LineApi::sync()`, `LineApi::requestCheck()` | the measurement stays a person's |

   - **What no tool does:** give a verdict, dismiss, add or move a problem, or rebuild an import. The importer target
     shows only where `importerQa` is on, as everywhere.
   - **A refusal** is a tool result with `isError` and `<code>: <message>` lines, so Claude reads it and corrects itself.
     A call that fails unexpectedly is one too, `failed`, naming the exception, so the connection outlives it.
4. **The CP.**
   - **The review page:** «Copy report» gives the problems as Markdown, for a Claude Code without the connector.
   - **Beside «Check automatically»:** the last `check_requested` shows until a `checked` follows it.
   - **The history:** it names the client, «Claude Code».
5. **The line.** A problem's close keeps a note in its event (`{action, problem, from, note}`), which the history
   shows. `check_requested` is a new event, `{note}`. Every event the connector records carries `via`.
6. **Security** (`CONNECTOR-SECURITY.md`):
   - The connector has no network endpoint and holds no credential.
   - It runs with the console's rights on the developer's machine, and writes presets only where admin changes are
     allowed.
   - What remains is prompt injection through the texts it reads.
7. **Verified live (2026-10-26).**
   - **A Claude Code fix, end to end.** Area · Features had a person's hand edit of the cards' column gap at Desktop
     (19 box problems «Check automatically» found) and a problem reported for Figma (the set had no description).
     Claude Code (`claude -p`, Opus 5.5) fixed both through the tools:
     - one `update_preset` brought the preset back to its version before the edit;
     - one `use_figma` write added the description;
     - 20 `resolve_problem` calls, each noting the shared cause;
     - `request_check`.

     It took 154 s. «Check automatically» then found nothing.
   - **The rebuild:** the import, pulled and built again, changed only in its lock.
   - **That run went through the HTTP version.** The same day it was replaced by this local one, with the same tools.
   - **The local connector:** Claude Code started it from `.mcp.json`, listed, read and asked for a check, and the event
     names «Claude Code».
8. **Not built.**
   - **An HTTP endpoint for Claude on the web or the desktop.** It was built the same day, with OAuth, scopes, a
     consent page and a security review, then removed: whoever uses the plugin works with Claude Code locally, and that
     endpoint was the part to audit. Its schema 2.9.0 was never published, and the site went back to 2.8.0.
   - **The paths B and C:** Claude's API inside the CP, and a Figma plugin.

## 13. Figma webhooks (built 2026-10-26, sprint 2026-W44)

Figma posts to the site when something the line reads changes in a file the site imports from, and the line syncs that
file as «Check Figma» does: nobody has to ask.

1. **The events** (`figma\sync\Webhooks::EVENTS`), one webhook each on every imported file. Figma allows three per
   file, so one is left for the team.
   - `DEV_MODE_STATUS_UPDATE`: a set marked or unmarked Ready for dev, at once.
   - `FILE_UPDATE`: the file edited, when a set's fingerprint may have changed. Figma documents it within 30 minutes
     of the last edit; a Ready for dev change sent one within seconds (2026-10-27).
   - **Not `FILE_COMMENT`.** Figma sends no event when a comment is resolved, the one thing the line reads of comments.
     A resolution is read by the next sync, from an event or «Check Figma».
2. **The receiver:** `POST actions/fields-library/webhooks/figma` (`controllers\WebhooksController`).
   - **The proof:** it is anonymous and without CSRF, so the event's `passcode` is the only proof. The passcode derives
     from the site's security key (`Webhooks::passcode()`, an HMAC), so nothing is stored. An event without it gets 403.
   - **The answer:** 200 before syncing (`Response::sendAndClose()`), so Figma does not wait, nor retries the event.
   - **The sync:** `LineApi::sync()` through `figma\sync\WebhookRetry::sync()`, recorded as made by «Figma webhook»,
     which the history names.
   - **No worker waits on another's sync** (`figma\sync\WebhookSyncs`, 2026-10-28, SECURITY-REVIEW-2026-10.md F11).
     - **An event** leaves its arrival as the file's pending mark and tries the file's lock without waiting. When a sync
       is running, its request syncs again for the event, and this one's worker is free at once.
     - **The holder** syncs while a mark is later than the start of its last sync that went well, each sync of a file at least
       `WebhookSyncs::PER_CALL` (7.5 s) per Figma call the last one made after it, `WebhookSyncs::INTERVAL` (15 s)
       for a sync's two calls: 8 calls a minute at most, within Tier 1 (10 a minute).
     - **An event a sync begun after it already covers** syncs nothing.
     - **A sync that fails covers nothing** (2026-12-13, roadmap #205 F17): the start that covers events is the last
       sync's that went well (the cache's `synced`), the last start of any sync (`began`) still spacing the calls, so
       its events stay pending, and the holder stops.
   - **A retry when a sync fails for a moment** (2026-12-13, F17). Figma has its 200 already, so the site retries.
     - **What passes** (`LineApi::retry()`, the failed sync's `data.retry`, which the CP's answer carries too): Figma's rate limit (429, its `Retry-After`), an
       error of its own (5xx), a request that got no answer. A refusal (403, 404), a file too large or an answer the
       sync cannot read stays until someone acts, and is not retried.
     - **The job:** `WebhookRetry`, a Craft queue job, syncs again through `WebhookSyncs`, so a sync that went well
       meanwhile leaves it nothing to ask Figma. Its delays are 1, 5 and 30 minutes, or Figma's longer `Retry-After`
       (`WebhookRetry::delay()`); past a `Retry-After` of an hour or a third retry it gives up, and the log names
       «Check Figma».
     - **One chain per file** (`WebhookRetry::chain()`, which takes the cache, the queue and the log, so a test pins
       each of its decisions): the receiver queues none while a file's mark (`…:retry`, `WebhookRetry::MARK_TTL`,
       longer than the longest chain, so a crashed job frees it) says one waits; each retry sets it again, and clears
       it when it syncs, fails for good or gives up. One race is left: a retry that finds the receiver holding the
       file's lock leaves the sync to it and clears the mark at once, so a receiver whose sync fails in that same
       instant, finding the mark before it is cleared, queues nothing; the next event or «Check Figma» syncs the file.
     - **When it runs:** Craft runs its queue after a CP request by default, so a site whose CP nobody opens retries at
       the next visit; a queue worker (`craft queue/listen`) runs it on time. The first sync stays in the request.
     - **Measured on Area:** five signed events 0.2 s apart got 200 in about 20 ms each and made two syncs, four logged
       «a sync of the file is running».
   - **The log:** Craft logs a request's raw body as its context, redacting by `Security::$sensitiveKeywords`, and its
     defaults leave `passcode` whole. The plugin adds it (`BaseFields::SENSITIVE_KEYWORDS`).
3. **The command:** `figma/webhooks [<fileKey>] [--url=<https base> | --pause | --remove]`.
   - **Its files:** without a file, every imported file.
   - **With no option** it lists the line's webhooks with each one's last delivery (Figma keeps a week of them).
   - **`--url`** first checks that this site's receiver answers at that base (a PING with the passcode, retried for
     30 s: a tunnel routes a few seconds after its address is known). Then it creates the missing webhooks, or points
     the line's at it.
   - **The file's other webhooks** are left alone: the line's are told by their description, «Fields Library import
     line».
4. **Setting it up.**
   - **The token** needs `webhooks:read` and `webhooks:write`, and its account needs «Can edit» on the file.
   - **Locally, with DDEV.** Figma reaches a local site only through a tunnel: `ddev share` with cloudflared, which
     needs no account (`brew install cloudflared`), and the project's `.ddev/config.share.yaml`:

     ```yaml
     share_default_provider: cloudflared
     hooks:
       pre-share:
         - exec-host: |
             for try in $(seq 30); do
               curl -fs --max-time 5 -H 'accept: application/dns-json' "https://cloudflare-dns.com/dns-query?type=A&name=${DDEV_SHARE_URL#https://}" | grep -q '"Answer"' && break
               sleep 2
             done
             ddev craft fields-library/figma/webhooks --url="${DDEV_SHARE_URL}"
       post-share:
         - exec: php craft fields-library/figma/webhooks --pause
     ```

     - **Where it runs:** the tunnel's address exists on the host only, so the hook runs there.
     - **Each `ddev share`** gets a new address and points the webhooks at it; closing it pauses them.
     - **Why the loop:** a quick tunnel's name resolves a few seconds after `ddev share` prints it. A lookup before
       then leaves «no such host» in the host's DNS cache for minutes, longer than the zone's 60 s. macOS's
       mDNSResponder does, and Docker and curl ask it. So the probe in `--url` fails, and nothing is pointed. The loop
       asks Cloudflare's DNS over HTTPS, past the system's cache and an ISP's port 53, until the name exists, for a
       minute at most.
     - **A cache already poisoned** clears with `sudo dscacheutil -flushcache; sudo killall -HUP mDNSResponder`.
   - **A published site** (staging): `craft fields-library/figma/webhooks --url=https://<the site>`, once.
   - **One site at a time** receives a file's events: the last to point the line's webhooks takes them, and the
     command says where they posted before.
   - **Only the site's files.** The receiver syncs a file an import comes from or the line holds; an event of any
     other file is logged «not synced», and Figma is not asked (`LineApi::sync()`).
   - **Links into Figma.** The comment's «Review in the CMS» and the Dev resource on Ok are CP URLs whose base is
     Craft's `@web` unless `baseCpUrl` is set; with neither set, a web request's host gives it. Set one of them on a
     site that posts into Figma (Craft's own advice against host-header poisoning), so a link never takes a request's
     host.
   - **Through the tunnel only the receiver answers.** The site's `.ddev/nginx/share-scope.conf` answers 404 to any
     request that carries Cloudflare's `Cf-Connecting-Ip` header, unless it is exactly one of the receiver's two
     URLs.
     - `/index.php?p=actions/fields-library/webhooks/figma` is the one `--url` registers and probes: Craft's action
       URLs keep `index.php` while a `pathParam` is set.
     - `/actions/fields-library/webhooks/figma` is its rewritten form.

     So the CP, devMode's error pages, xhprof and every other PHP file stay local. The snippet compares the whole
     `$request_uri`, query included, since Craft routes by a `p` parameter before the path: `…/figma?p=admin/login`
     or `…&p=admin/login` would otherwise render the CP login.
5. **Verified (2026-10-26 to 28).**
   - **Locally:**
     - an event with a wrong passcode gets 403;
     - a PING, or an event the line does not sync on, gets 200 and nothing else;
     - a signed `DEV_MODE_STATUS_UPDATE` on Area gets 200 in 38 ms, and the log shows the sync after it: 21 sets;
     - four events at once make one sync, and the other three are skipped;
     - no log holds the passcode.
   - **Through a cloudflared tunnel:**
     - the hook created the four webhooks, so the token has `webhooks:write`;
     - the receiver answered;
     - closing the tunnel ran the pause hook, while there was nothing to pause yet.

     The PINGs of that first run got Cloudflare's 530: the hook pointed them before the tunnel routed. That is what
     the check in `--url` is for.
   - **Figma's own events, through the owner's tunnel (2026-10-27):**
     1. `ddev share` created the four webhooks, and their four PINGs were answered 200.
     2. The owner marked Area · Features Ready for dev, unmarked it and marked it again. Figma delivered each status
        change and a `FILE_UPDATE`, all answered 200.
     3. The receiver synced Area four times and skipped two events a later sync covered.
     4. Features' history holds three `synced` events, ready, none and ready, by «Figma webhook». The Ok stayed.
     5. Closing the tunnel with Ctrl-C paused the four.
   - **The tunnel's scope, locally (2026-10-27):** the tests went to the port the tunnel forwards, with a tunnel's
     Host and `Cf-Connecting-Ip`.
     - `/adminer.php`, `/admin`, `/xhprof/`, an unknown path, `/index.php?p=admin` and `…/figma?p=admin/login` all
       get nginx's own 404 (146 bytes, never PHP).
     - The receiver gets 403 with a wrong passcode and 200 with the right one; with a query string it gets 404.
     - Without the header every path answers as before.
   - **Through the owner's tunnels (2026-10-28):**
     - **The first run.** `<tunnel>/admin` and `/adminer.php` got 404, but so did the hook's probe. It posts to the URL
       `--url` registers, `/index.php?p=…`, and the snippet then let only `/actions/…` through. Both pass now.
     - **The second run.** The hook's probe never reached the site: its first lookup came before the tunnel's name
       existed, and the host's cache kept the «no such host». After a cache flush the name resolved on the host and in
       the container. The loop above is the fix.
     - **Pinned to Cloudflare's address** (curl `--resolve`), through the open tunnel:
       - the receiver's two URLs got 403 with a wrong passcode;
       - `/admin`, `/adminer.php`, `/xhprof/`, `/index.php?p=admin`, an unknown path and `…/figma&p=admin/login` got
         nginx's 404.

       So Cloudflare's edge does set `Cf-Connecting-Ip`.
     - **The third run,** with the loop and no cache flush: the probe got 200 through the tunnel about 5 s after the
       address was printed, and the four webhooks were pointed at it, ACTIVE, at the first try.
6. **Not built:**
   - a CP view of the webhooks;
   - team or project webhooks;
   - `FILE_COMMENT`;
   - a queue for the first sync: it runs in the request, after the answer; only a retry is queued (F17).
