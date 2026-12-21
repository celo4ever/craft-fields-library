# Fields Library documentation: outline

The structure of the plugin's user documentation, and the rules every page of it follows. The pages live in this folder as Markdown, `docs/guide/<section>/<page>.md`, and the plugin's website renders them in this order. They ship with the code they describe, so a release's documentation matches that release.

`guide.json` declares the navigation: the sections and, in order, the pages written so far. A page enters it once it is written, so the website never shows an empty page. `tests/Docs/GuideTest.php` checks that every declared page exists and opens with its title, that every page is declared, and that every link and image resolves.

The specs in `docs/specs/`, `docs/figma/` and `docs/integrations/`, and the makers' records in `docs/internal/`, are the plugin's history and contracts. A guide page is written from them, but never links to them.

## Readers

- **Developers** install the plugin, wire the site, style presets, import designs and extend the library in code. Most pages are for them.
- **Content editors** build pages from blocks and choose a preset for each one. They have one page of their own (Presets › For content editors) and the home page tutorial.

## Sections and pages

Each page answers one question. Its sources are where the facts come from; check every value there before writing it.

### Getting started

| Page | Answers | Sources |
|---|---|---|
| `getting-started/introduction` | What is Fields Library, and what does each person do with it? | `README.md` |
| `getting-started/installation` | How do I add it to a Craft site and see my first page? | `README.md`, `docs/specs/P5-INSTALL.md`, a fresh install run |
| `getting-started/concepts` | What are components, presets, blocks, globals, the Brand and imports, and how do they fit? | `docs/specs/P2-CONTRACTS.md`, `docs/specs/P3-CONTRACTS.md` |
| `getting-started/deploying` | How do presets and the Brand reach production, and why is production read-only? | `README.md`, `docs/internal/records/UPGRADES.md` |

### Presets

| Page | Answers | Sources |
|---|---|---|
| `presets/grid` | How do I create, duplicate, rename, delete and set the default preset? | `docs/specs/P4-CONTRACTS.md`, `src/presets/PresetManager.php` |
| `presets/editor` | How do I style a preset: the element tree, the panel, breakpoints, visibility, a text's HTML tag? | `docs/specs/P7-EDITOR-UX.md`, `P8-VISIBILITY.md`, `P11-FLEX-CHILD.md`, `P12-HEADING-TAGS.md`, `P14-STROKE.md` |
| `presets/hover` | How do I make an element react to the pointer: on itself, on its card, on the whole component? | `docs/specs/P7-EDITOR-UX.md`, `P9-COMPONENT-HOVER.md`, `P10-ITEM-HOVER.md` |
| `presets/motion` | How do I make an element move on its own: as the page loads, as it scrolls into view, with the scroll (a parallax), staggered along a list or on hover? How does a Section take over from the colours of the one before, and how does a label follow the mouse over a carousel? | `docs/specs/MOTION.md` |
| `presets/style-presets` | How do buttons, links and cards share one look across components? | `docs/specs/P13-STYLE-ICON.md`, `docs/specs/P2-CONTRACTS.md` |
| `presets/templates` | How do I put presets together into a page and see the whole page, or edit a preset on its page? | `docs/specs/PAGE-TEMPLATES.md` §4.1–4.5 |
| `presets/linked-pages` | How do I keep pages on a template so editors only write content, and what does a change to the template do to them? | `docs/specs/PAGE-TEMPLATES.md` §4.6 |
| `presets/content-editors` | As an editor, how do I build a page and choose a preset for each block? | `docs/internal/records/P5-CONTENT.md`, `docs/specs/P12-HEADING-TAGS.md` |

### Components

One page per component, `components/<handle>`, plus an `overview` index: what it shows, each preset live, and its fields. These pages are generated from `schemas/manifests.json`, the shipped presets and `ContentModel::editorFields()`, never written by hand — `scripts/build-guide-components.php [--check]` writes them. A page marks a preset's live preview with `<!-- fl:preview <component>/<preset> -->`, which `Guide::render()` turns into a Desktop | Phone iframe pointed at the public `docs/preview/<component>/<preset>` route; the overview marks its grouped list with `<!-- fl:cards -->`, turned into a thumbnail-card grid. Both markers are HTML comments, invisible on GitHub.

Hero, Hero carousel, CTA, Columns, Content, Entries, Features, Carousel, FAQs, Brands, Testimonials, Form, Tabs, Pricing, Timeline, Countdown, Table of contents, Section, Nav, Footer, Button style, Link style, Testimonials card, Rich text.

### Brand

| Page | Answers | Sources |
|---|---|---|
| `brand/colours` | How do I set the site's colours and their scales? | `docs/specs/P4-BRAND.md` |
| `brand/typography` | How do I choose fonts and the type scale, and why does nothing shift when a font loads? | `docs/specs/P4-BRAND.md` §6 |
| `brand/spacing` | How do I set spacing and corner radius? | `docs/specs/P4-BRAND.md` |
| `brand/motion` | How do I tune the motions presets use, add my own, paste one from a design tool, or crossfade my pages? | `docs/specs/MOTION.md` |
| `brand/contrast` | How do I check the Brand keeps text readable? | `docs/specs/A11Y.md` §4 |
| `brand/files` | How do I save a Brand to a file and load it back? | `docs/specs/P4-BRAND.md` §9 |

### Import from Figma

| Page | Answers | Sources |
|---|---|---|
| `figma/overview` | How does importing work: what I do, what Claude Code does, what the plugin does, and what an import leaves behind? | `docs/internal/figma/PLAN.md`, `docs/figma/CONTRACTS.md` §1–§8, the `figma-prepare` and `figma-import` skills |
| `figma/setup` | What do I set up once per project, and what do I ask once per Figma file? | the `figma-import` skill, `docs/figma/ASSEMBLY-LINE.md` §12, Figma's guide to its MCP server |
| `figma/importing` | How do I import a component with Claude Code: what I ask, what it does, where it stops for me, what I do at the end? | the `figma-import` skill, a recorded Claude Code session |
| `figma/reviewing` | How do I review an import and give the verdict, and how does a team follow its imports? | `docs/figma/ASSEMBLY-LINE.md` |
| `figma/claude-code` | What can Claude Code's skills and the CMS connector do, what can't they, and how is the connector kept safe? | the skills, `src/mcp/`, `docs/figma/CONNECTOR-SECURITY.md` |
| `figma/preparing` | How is a Figma file prepared so it imports without guessing, by Claude Code or by a designer? | `docs/figma/DESIGN-CONTRACT.md`, the `figma-prepare` skill |
| `figma/translation` | What does each thing in a Figma design become on the site, and why? | `docs/figma/DESIGN-CONTRACT.md` §2–§3, §7, a real import's package |
| `figma/by-hand` | Which commands does an import run, in order, and what does each print? | `docs/figma/J3-FOUNDATIONS.md`, `docs/figma/J8-STYLES.md`, the `figma-import` skill, a real run |
| `figma/updating` | How do I import a changed design, correct one import, add a form, or remove it? | the `figma-import` skill, `src/services/Presets.php`, a real run |
| `figma/messages` | What does each message of the importer mean, and where is it fixed? | `docs/figma/CONTRACTS.md` §11, `docs/figma/DESIGN-CONTRACT.md` §6, the code that emits each one |

`tests/Docs/GuideTest.php` holds `figma/messages` to every code the importer and the import line emit, so a new code fails the suite until the page explains it.

### Extending

| Page | Answers | Sources |
|---|---|---|
| `extending/own-component` | How do I make a component of my own, with presets? | `docs/specs/P2-CONTRACTS.md` §1.5, the `fields-library-component` skill |
| `extending/customising` | How do I change a library component or an import in code, and keep up with updates? | `docs/specs/P2-CONTRACTS.md` §1.6, `docs/specs/P3-CONTRACTS.md` §1 |
| `extending/craft-block` | How do I add a plain Craft block next to the library's? | `docs/internal/records/DEVELOPMENT-CHANGELOG.md` 2.3.0 |

### Integrations

| Page | Answers | Sources |
|---|---|---|
| `integrations/seomatic` | How do SEOmatic and Fields Library work together? | `docs/integrations/SEOMATIC-WITH-FIELDS-LIBRARY.md` |
| `integrations/formie` | How do I show a Formie form and style it with presets? | `docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md`, `FORMS-PRESET-LOOK.md` |

### Tutorials

Each tutorial is one run from start to finish, written while doing it, with a screenshot of every screen that changes.

| Page | Answers |
|---|---|
| `tutorials/home-page` | Build a home page from presets on a fresh install: sections, a hero, features, a CTA, the nav and the footer. |
| `tutorials/figma-import` | Import a real component with Claude Code into a new site: set it up, connect the file, ask for the import, answer what it asks, review, put it on a page. |

### Reference

| Page | Answers | Sources |
|---|---|---|
| `reference/commands` | What does each console command do? | the console controllers' `--help` |
| `reference/twig` | What does each `fl.*` function do? | `src/twig/FlHelper.php` |
| `reference/configuration` | What can a site set, on the settings page and in `config/fields-library.php`? | `src/models/Settings.php`, `src/templates/_settings.twig` |
| `reference/compatibility` | What may an update change, and what will it never break? | `tests/golden/public-api.json`, `tests/Compatibility/Support/public-surface.php`, `docs/internal/records/UPGRADES.md` |
| `reference/runtime` | Which `data-fl-*` hooks does the front-end runtime drive? | `resources/runtime/HOOKS.md` |
| `reference/videos` | How do I give a video renditions, so each screen plays the size and codec it needs? | `resources/runtime/HOOKS.md` §10, `src/media/`, the `media/check` command |
| `reference/changelog` | What changed in each version? | `CHANGELOG.md` |

## Voice

The guide teaches. A reader should finish a page knowing what to do and why it works that way, so that the next case they meet, one the page doesn't cover, still makes sense to them. A page that only lists commands and rules is a reference card, and the reader is left to work out the rest.

- **Open with the point.** Two or three sentences of prose say what the page lets you do and why you'd want to, before any list or table.
- **Explain in prose, enumerate in lists.** A list holds things of one kind: fields, options, steps. When an item needs a "because", it's a paragraph.
- **Give the reason with the rule.** A rule the reader must follow comes with what breaks without it.
- **Show an example** for every rule the reader applies: a layer name, a command with its real output, a before and after.
- **Write sentences, not labels.** Use verbs and the words that connect ideas: because, so, then, for example, instead. Avoid chains of colons ("the X: its Y, its Z"), stacked possessives ("the import's preset's element") and noun phrases standing in for a sentence.
- **Talk to the reader.** Use "you" and the present tense, and the active voice for what the reader does. When Craft or the plugin acts and the actor doesn't matter, the passive is clearer than making an object act: "each value is marked with a badge", not "each value wears a badge". Contractions are fine.
- **Start from the reader's situation.** After saying what the page lets you do, a page's opening gives the reason or the problem it solves. Don't list the page's sections in a sentence, because "On this page" already does. A section that explains a mechanism opens with the need it answers.
- **Ground a rule in a case.** After an abstract rule, a sentence that starts "For example," gives a real case from the plugin, not just "such as" and a noun.
- **Carry one example through a page.** A how-to page builds one named example, such as the store list, Northwind Studio or Home · Hero, and each step's snippet is the next piece of it, complete enough to use. "First", "Next" and "Now" join the steps.
- **Leave the history out.** Dates, decisions and who made them belong to the makers' records.
- **Agentic first, in Import from Figma.** Claude Code does an import's work, so each page there that tells you how to do something opens with what you ask it and what you decide, and command blocks appear only where you run something once yourself (Set up once). The commands it runs live in Importing by hand, Changing an import later and When an import stops, for whoever works without it or wants to see what it did.
- **Hand a task to Claude Code in a prompt block.** A request to Claude Code is a fenced block with the info string `prompt`, never a quote or a sentence. GitHub shows it as code with its copy button, and the website as a block with **Copy prompt**. It holds one request in plain words, and each value the reader fills in is written `<…>`, which the website highlights. It's introduced like any example. On a page whose task Claude Code can do, the main request comes right after the opening, so a reader can copy it and skip the page, and each later step keeps its own request where that step is described. A prompt asks only for what the plugin's skills or the CMS connector define, or what the page already says Claude Code can run. A quote that isn't a callout is Claude Code's answer, in a tutorial; `tests/Docs/GuideTest.php` holds both rules.

Two rewrites from this guide show the difference:

> **Before:** The importer reads only what the design declares with Figma's own features: component properties, variants, variables, text styles, instances and auto layout. It translates each one as it is. It never guesses what a layer is from its name, shape or position, and never rounds a colour or a spacing to the nearest value it knows.
>
> **After:** The importer doesn't guess what a design means. If a heading should be editable, the designer connects its text to a text property, and the importer turns that property into a field. If a padding should follow the Brand, it's bound to a spacing variable, and the import uses the Brand value with the same name. When something isn't declared, such as a colour typed in by hand, the importer stops and tells you which layer needs it, instead of picking the nearest colour it knows.

> **Before:** **Every version has the same layers.** The site draws a component as one HTML tree, and CSS can restyle it per breakpoint but cannot move an element into another parent.
>
> **After:** On the site, a component is a single piece of HTML. CSS can restyle that HTML for each screen size: it can turn a row into a column, hide an element or shrink a text. What it can't do is move an element into a different parent. So if the Mobile version puts the button inside the card and Desktop puts it below, no single HTML tree can draw both. Keep the same layers in the same parents in every version, and change only how they're laid out.

## Writing rules

- **Plain English.** Short sentences and "you". Explain a term the first time a page uses it. Use literal verbs: a template *renders*, a person *sees* or the page *shows*, a field *contains*. Only a designer *draws*, in Figma.
- **Introduce every example.** A sentence ending in a colon says what the block shows or does: "To list one component's presets, pass its handle:". A command's output has a block of its own, introduced by "It prints:" or the like. After a longer example, one sentence says what to notice.
- **Show what an example produces.** A Twig, JSON or PHP example shows its result: the HTML it prints, the classes it adds, the line a command ends with. An output is copied from a real run, never written by hand.
- **A colon introduces; it doesn't connect.** Use a colon only before a code block, a list or a table, or after a bold label in a list. Elsewhere, write two sentences, or join them with "so", "because", "which" or "such as". Keep semicolons for list items that contain commas. Fewer than one sentence in twenty has a colon inside it.
- **Goal first, then the means.** Write "If you want X, use the `--y` option:" followed by the example. State the default before the way to change it, and give each option its own sentence.
- **Name what a code term is** the first time a paragraph uses it: "the `css/verify` command", "the `--dry-run` option", "the `fl.attrs` function", "the `content-model.json` file", "the `allowAdminChanges` setting".
- **Callouts by kind.** `> [!WARNING]` is for what deletes content, overwrites work or exposes data, and its first sentence says the consequence. `> [!NOTE]` is for a side fact or a pointer, and `> [!TIP]` for a shortcut. A callout is one or two sentences and never holds the step itself.
- **Links say what's there.** "[Configuration](…) lists every setting.", not ": see [Configuration]".
- **Bold is for labels.** Bold only what the screen shows. A term being defined is in italics, once, in the sentence that defines it. Quoted text is in straight double quotes. Never use « ».
- **Headings name a task or a thing.** A task's heading is an imperative ("Hide an element"), a thing's heading a noun phrase ("Screen sizes"), and a heading is never a sentence. One exception: a page that maps one thing onto another, as Translation does, may title every section "X becomes Y", the same form throughout the page. Numbered procedures keep their number ("1. Install the plugins"). Renaming a heading breaks its `#anchor` links, which `tests/Docs/GuideTest.php` reports.
- **Reference entries are sentences.** Each entry starts with its subject: "The `fl.attrs` function prints…", "The `install` command sets…".
- **One purpose per page.** Its first sentence says what the page lets you do.
- **Tasks are numbered steps,** one action each. A step that changes the screen is followed by a screenshot of the result.
- **One name per thing,** from the glossary below. Control Panel labels are written in bold, exactly as the screen shows them: **New preset**.
- **Commands are ready to paste:** `php craft …`. A DDEV project runs them as `ddev craft …`; say so once per page, not per command.
- **Nothing internal.** No phase or iteration names (P7, J4b, D11), no class names, and no plugin file paths unless the reader opens that file.
- **Every fact is checked** against its source or a live run before it is written, and every procedure is run as written.

## Images

- PNG screenshots of the Control Panel or the site at 1440 × 900, light theme, cropped to what the step is about.
- Taken on a site with the default Brand, unless the page is about another one. A CP screen needs no new site: on the E2E fixture site, between `db.sh snapshot` and `db.sh restore`, save its Brand, load the default one (`brand/save --defaults`, then `brand/load`), take the screenshots, and load its Brand back. A screen of a fresh install, or a tutorial's recorded run, needs a new site.
- Alt text says what the image shows: "The preset editor with the Hero's title selected".
- Stored in `docs/guide/images/`, named after the page and what they show (`installation-first-page.png`). Under 500 KB each.

## Keeping the guide current

A change to the plugin updates the guide pages it touches in the same commit. Pages still drift: a recorded output changes with the code that prints it, a screenshot with the screen, a count with the presets. So the guide is also checked as a whole, against the code, before a release and whenever it has gone a while without a check. `docs/internal/records/DEVELOPMENT-CHANGELOG.md` opens with **Guide reviews**, one line per check: its date, the plugin commit it read up to, and what it changed.

1. Start from the commit of the newest line, the first one. `git log <commit>..HEAD` lists what changed since, and `CHANGELOG.md` says what each change means to a reader.
2. For each change, find the pages whose sources it touched, with the table above, and check every fact of theirs against the code: commands and their output, labels, counts, defaults. Run again the procedures whose output changed, on a new site, and take again the screenshots whose screen changed.
3. Bring `reference/changelog.md` up to `CHANGELOG.md`, in the guide's voice.
4. Run `php scripts/build-guide-components.php --check` and Pest's `tests/Docs/GuideTest.php`.
5. Add a line to **Guide reviews** with the date, the commit you read up to, and what you changed.

## Glossary

| Term | Meaning |
|---|---|
| Component | A kind of block, like Hero or FAQs: its fields, its templates and its presets. |
| Preset | A saved look of a component: its layout and style at every breakpoint. |
| Block | One use of a component on a page, with its own content and its chosen preset. |
| Section | The block that holds modules: a page is a stack of sections. |
| Module | A block inside a section: Hero, CTA, Tabs… |
| Global | A component every page shows: the nav and the footer. |
| Style preset | A look shared by many components: a button, a link, a testimonial card. |
| Brand | The site's colours, fonts, type scale, spacing, radius and motions. |
| Import | A component made from a Figma design by the importer. |
| Entry type | Craft's name for a kind of block in a Matrix field, listed in **Settings › Entry Types**. The guide never says "block type". |
| Breakpoint | A screen width from which a value applies: Base, sm, md, lg, xl. "Screen size" is the plain word for it in task steps. |
| `allowAdminChanges` | Craft's setting that allows changes to Project Config. It's off in production, so presets and the Brand are read-only there. |
| Back up | Back up the database with `php craft db/backup` (in DDEV, `ddev snapshot` also works). The guide never says "take a snapshot" without the command. |
| Render, show, draw | A template or the renderer *renders* HTML. A person *sees* it, or the page *shows* it. Only a designer *draws*, in Figma. |
