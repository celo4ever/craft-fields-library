# Formie with Fields Library

A form's fields, rows, labels, validation, messages, submissions, spam protection, notifications and integrations belong to the forms plugin. Fields Library places the form on a page and gives it its look. The first plugin it adapts to is Formie 4. Each forms plugin gets its own adapter, built on that plugin's own mechanism (owner, 2026-10-30).

This guide is for whoever sets up the site. The study of Formie and Freeform, with its sources and the hands-on check, is `FORMS-PLUGINS.md` beside it (§18).

## 1. What Fields Library gives a form

- **The Form module.** A page block (`fl_form_module`, in a section's modules) with an optional title and description, and the form.
- **The footer's newsletter.** A library footer of the variant with form («With form»: Newsletter column, top or band) shows a form in its form box, under the Footer global's «Form title» and «Form text», picked in its «Form» field (Globals → Footer → Form; FORMS-PRESET-LOOK.md §12). A footer without form never shows it; with none picked, the box shows its texts only.
- **The «Form» field** (`fl_form`, type `fields\FormField`). The editor picks one of Formie's forms in a select. The block stores the form's handle, which Formie's import and export keep between environments, where the database id changes.
- **Two presets.** Stacked puts the title above the form; Split puts it beside the form from `lg`, like Ilumnia's Contact page. Both give the form's parts the Brand's type, spacing and controls and the library's primary button, and leave the label, border and message colours to Formie's theme, so its error look stays (FORMS-PRESET-LOOK.md §11). Both are edited in the preset editor like any other component.
- **The form's parts are elements.** The labels, fields, options, errors, buttons and messages are elements of the preset, which Formie's markup takes through its theme config (FORMS-PRESET-LOOK.md). A part a preset leaves unstyled keeps Formie's look. Each takes the states it has: a field its focus, error and disabled looks, a label its field's.
- **A submit on the row of its last field** (the Area footer's newsletter) lines up with the field from Formie's 40rem breakpoint when its preset says so: «Buttons» aligned to the top from `sm`, with a top padding of the label's line plus the field's gap, and the field as tall as the button. Formie aligns it to the row's bottom, so without that the button drops when the field's error shows.
- **The preview shows a real form.** The preset editor and the preset picker's thumbnails show the form the preset's «Preview content» names, else Formie's first form by title, with the Brand on it. Formie's stylesheets travel inside the preview's markup, since its document prints no page head. Its script stays out, because the preview shows the look and sends nothing, so a Phone Number field shows as a plain box there. Without Formie, or with no form yet, the preview shows a neutral form drawing.
- **The Brand on Formie's theme.** Formie draws its theme from `--formie-*` custom properties, and our adapter sets them on every form the module renders, as Formie's theme config `cssVars` on the form (`forms\FormieTheme`). Each value points at a Brand variable, so a Brand change reaches the form with nothing to do in Formie:
  - **the font:** the principal one;
  - **the body size:** the Brand's body text size;
  - **colours:** the primary and neutral scales (Formie's 950 takes the Brand's 900);
  - **the primary colour:** the library's primary buttons' (500, hover 600);
  - **the controls' edge:** neutral 500, where Formie's own neutral 400 is 2.58:1 on white;
  - **the focus rings:** two rings, 2 px of neutral 50 then 2 px of primary 500 (of Formie's danger colour on an invalid field), so one of them stands out on a light or a dark background (WCAG 1.4.11, technique C40; Formie's own ring, primary 300 at 45 %, is 1.37:1);
  - **the texts:** the headings, the texts and the muted texts take the library's ink tokens (`--fl-ink-strong`, `-body`, `-soft`), the Brand's neutral 900, 700 and 600 on the page, which turn light in a dark or Brand band (`resources/css/grounds.css`); the default and secondary buttons keep the page's heading, since they paint Formie's light surface;
  - **the radii.**

  Formie reads the same text variables on the band and on its own white surfaces, so the adapter also puts a short stylesheet beside each form it renders (`FormieTheme::styles()`):
  - **its white surfaces** (the fields, the current page tab, the enhanced select, the error alert) set the page's texts, errors and links again, and a field's text follows them in Formie's layer, so a preset's colour still wins;
  - **a link** takes the ink accent (`.formie-form a` reads Formie's primary, which also fills the checked boxes);
  - **the errors and required marks** take Formie's own reds by the band's tone, each AA on it: 600 on the page, 700 on a light or grey band, 300 on a dark one and 100 on a Brand one, the error labels 900, 200 and 50;
  - **in a dark or Brand band** the survey's rows, its ranked items and a ghost button's hover take the band's translucent surface, since the survey's layout changes with the width.

  On the page each value is the one Formie draws with the Brand.

  The error and success colours stay Formie's, since the Brand has none. A form a site renders by itself, outside the module, keeps Formie's own theme. A site's own `config/formie.php` theme config is merged with ours, and only the variables above change.
- **The site works without Formie.** The block then renders its title and no form. The field says that no forms plugin is enabled and keeps the stored handle, so saving the entry loses nothing.
- **A handle Formie has no form for** (a deleted form) renders nothing either. The field keeps it, marked «Form not found».
- **Nothing to turn off.** Formie's own markup and script render as Formie makes them, and its theme with the Brand's values. Our CSS changes nothing around them: the rest of the page stays identical, pixel for pixel.

## 2. Setting a form up

1. **Install Formie.** Run `composer require verbb/formie`, then `php craft plugin/install formie`.
   - Tested with Formie 4.0.5, Craft 5.11.5.1 and PHP 8.5.
   - Craft stores a plugin's license key in Project Config; an environment variable keeps it out of git.
2. **Order the cascade layers.**
   - **Formie 4.0.6 made its own cascade layers opt-in** (`useCssLayers`, default `false`): without it, its stylesheets load outside any `@layer` at all, and unlayered CSS always wins over layered CSS regardless of order — step 2 below has nothing to rank against. A site's `config/formie.php` must force it on:
     ```php
     return ['useCssLayers' => true];
     ```
     fields-library-web's own `config/formie.php` does this; `tests/Forms/FormiePartsTest.php`'s cascade-layer test reads Formie's `layered/` build when present (4.0.6+) and its plain one otherwise (4.0.5, always layered), so it stays correct either way.
   - `ddev craft fields-library/css/export` writes `src/css/_fl-layers.css`.
   - The site's `src/css/app.css` imports it first, before Tailwind: `@import "./_fl-layers.css";`.
   - Formie's stylesheets then rank below the utilities, so a preset's classes on a form's parts win over Formie's theme (FORMS-PRESET-LOOK.md §4).
   - `ddev craft fields-library/css/verify` fails, naming the layer, when the built CSS orders them otherwise.
3. **Make the form in Formie's builder** (Formie → Forms → New form):
   - **Rows.** Fields are added with the «Select a field type» menu or dragged from the right; drop a field beside another to share its row. The builder owns the rows: Fields Library never stores which fields share one.
   - **The submit button** («Edit page buttons»): its label, its position, and «Submit Button Placement» (the end of the last row, for a newsletter on one line).
   - **Behaviour** (AJAX or a page reload), the success and error messages, and the notifications are set in the builder's tabs. A new form sends no email until a notification is added: Formie's Contact Form stencil has an «Admin Notification» to the system email, with the visitor's email as Reply-To.
   - **AJAX for a form below the first screen,** a footer's newsletter or a contact form down the page. After a page reload Formie opens the page at its top and brings an error into view, but not the success, so the visitor never sees it; by AJAX the success is announced where the form is (docs/specs/A11Y.md §6). The reference site's forms submit by AJAX.
4. **Add a Form block to a page.** In a section's Modules tab, choose New entry → Form Module, give it a title and a description if it needs them, pick the form and pick a preset.
5. **Or put it in the footer.** In Globals → Footer, pick the form in «Form»: a newsletter made with «Submit Button Placement» at the end of the last row shows on one line, its button level with its field.

### A form inside an imported component

A component imported from Figma can hold a form too: a newsletter in a footer, a contact form in a section. Whoever sets the site up marks its place once per component, after the import, with Figma left as it is.

1. **Mark the place:** `ddev craft fields-library/figma/form <handle> <element> [--place=start|end]`.
   - `<element>` is an element of the component that holds others, outside its lists: `content` in the Area footer. Run without it, or with one that does not qualify, the command lists the ones that do.
   - `--place` puts the form first or last in it; last by default.
   - The command writes the place in the package's `overrides.json` (`model.form`, `docs/figma/CONTRACTS.md` §7), then plans and builds the component again. Its template gains the element «Form», its content model the «Form» field, and the package a new migration. From then on `figma/plan` shows the form in its tree, where it goes, marked «placed after the import».
   - **Or from the preset editor,** with no console: select the element in the component's preset editor and, in its «Form» section, choose «At the start» or «At the end»; on the form itself, or on the element that holds it, «Remove the form». It does what the command does (`figma\Rebuild::placeForm()`, `POST api/imports/<component>/form`), for an admin where admin changes are allowed, since it writes the package and its migration, which are committed. It waits while the preset has unsaved changes, and when a plan or build fails it changes nothing.
2. **Apply it:** `ddev snapshot`, then `ddev craft up`, or «Apply new migrations» in Utilities → Migrations, where Craft lists the pending migration; then reload the editor. The component's blocks, or its global set, gain the «Form» field.
3. **Pick the form** in that field: on the block, or in Globals for a global (Area · Footer → Form → Newsletter). The field sits among the others where the form shows: Area · Footer's comes right after its style, since the form opens the footer. With none picked, the component renders exactly as before.
4. **Its look:** the element «Form» and its parts (labels, fields, options, errors, buttons, messages) in the preset editor, like any other element. Its preview shows the form its «Preview content» names, Formie's first form until one is chosen.

A re-import keeps the place, since a build never removes `overrides.json`. The import's review is left alone: the form is no part of what Figma drew, so Verify and «Check automatically» leave it out while they measure, and an import at Ok stays Ok. `--remove` takes the place out: the template and content model go back to the import's, and a new migration takes the field off the component's layout.

## 3. What it costs

Measured on this site on 2026-10-30 with `P-performance`, the costs are Formie's and depend on the form's fields:

- **Pages without a form:** one database statement more with Formie installed; their weight is unchanged.
- **A page with a form:** about 20 statements per form.
- **Formie's script and theme:** about 78 KB gzipped: `formie.js` 34 KB and the modules it loads 32 KB, `formie-theme.css` 10 KB, `formie-base.css` 1 KB.
- **A form inside an imported component** costs the same: `/area`'s footer with the Newsletter form, 26 statements, 79 KB and about 46 ms of server time more than without it.
- **Formie's two stylesheets go in the page's `<head>`,** so they hold the first paint of a page with a form a little; its script is a module, deferred, at the end.
- **The Phone Number field** adds about 207 KB: its country list and its number validation, loaded only where a form has that field. Use a plain text field when the form does not need them.

## 4. Submitting a form in DDEV

**The site URL.** A form that reloads the page after a submit (Formie's default) redirects to the site URL. DDEV sets that URL from its primary URL, `http` while its local certificate is not trusted. Opened over `https`, the page then loses its success message on the way.

- **The usual fix:** trust DDEV's certificate once with `mkcert -install` (after `brew install mkcert nss` on macOS) and `ddev restart`. DDEV then serves `https` as its primary URL, and Craft follows it.
- **Otherwise:** open the site over `http`, or set the form to AJAX.

**«Submission saved.» is not proof of a save.** Formie's spam guards are on by default, its minimum submit time among them (3 s, Formie → Spam Protection). A submission sent sooner is turned down, nothing is saved, and the visitor still sees the success (`spamBehaviour` «showSuccess»). A person never sends that fast; a test script does. Wait the minimum, then look for the submission in Formie → Submissions.

**Notifications go through the queue.** Formie queues them, and Craft runs its queue on a CP page load or with `ddev craft queue/run`; a form's answer (a redirect, or AJAX's JSON) does not run it.

**The mail lands in Mailpit.** Craft sends with Sendmail, which DDEV points at Mailpit, so no mail leaves the machine. `ddev launch -m` opens it (`http://<project>.ddev.site:8025`); its API (`/api/v1/search?query=…`) is what `H-write-forms` reads.

## 5. Still to come

The error and success colours become the Brand's once the Brand has status colours (FORMS-PRESET-LOOK.md, D2). What Formie does that the library does not fix, a focused submit that drops the focus while it sends among it, is listed in docs/specs/A11Y.md §6.

## 6. Verified on the reference site (2026-10-30)

| Check | Result |
|---|---|
| Formie 4.0.5 installs on Craft 5.11.5.1 and PHP 8.5 | no package changed but its own |
| Ilumnia's Contact form in Formie's builder | rows First name \| Last name, Email \| Phone, Message, consent with a link, Send on the right |
| `/fl-showcase`, a Stacked and a Split block, at 375, 800 and 1280 px | the form renders, Split side by side from `lg`; no horizontal scroll, no console error |
| Submitting it empty | `aria-invalid` on the email, focus moved to it, Formie's messages |
| Submitting it filled in (over the site URL) | saved, «Submission saved.» |
| The entry's Form field | lists Formie's forms; the block saves the handle |
| Formie disabled | the page renders with its titles and no form; the field says so and keeps `contact` |
| The preset editor's tree | the «Form» element, selectable and styled like any other |
| `project-config/diff`, `install/plan`, `build-content-model.php --check`, `css/verify` | clean |
| The Brand on the form (Area's Brand) | DM Sans, square fields (radius 0), Send and the link in Area's primary green; errors still Formie's red |
| Another Brand loaded (`brand/load` of Ilumnia's, then Area's back) | the form follows it: Manrope, Ilumnia's violet, warm grey borders; nothing changed in Formie |
| Rendering with the Brand writes nothing | `formie_instance_configs` stays empty after page loads |
| The preset editor | Formie's Contact form with the Brand in the preview, its stylesheets inside it, before and after a re-render |
| `H-write-a11y-presets` (axe on every shipped preset's preview, the Form presets with a real form) | pass |
| Pest, phpstan, Vitest, `P-performance` | pass |
| The read-only browser suite in Chromium | 164 passed, 5 skipped. In one run of three, `/fl-showcase`'s LCP at 375 px went over 2.5 s (4.1 s) under the suite's parallel load; alone it measures about 1.6 s, as `/engine` without a form |
| `figma/form area-footer content --place=start`, then `craft up` | the global set Area · Footer gains «Form»; `project-config/diff` clean |
| «Newsletter» in Formie's builder (Email, Subscribe at the end of the last row), picked in Area · Footer | `/area`: the form first in the footer, on one line at 1280 px and stacked at 375; below it the footer is pixel-identical at 375, 800 and 1280 px, moved down by the form's height |
| Submitting the newsletter empty, then with an email | Formie's error on the field; saved, «Submission saved.» |
| Area · Footer with no form picked | the footer pixel-identical to the one before the place was marked; none of Formie's files loaded |
| The preset editor of `area-footer` | «Form» first in «Content», with Formie's first form in the preview |
| `figma-verify area-footer`, «Check automatically» | 36 of 36 nodes within tolerance, as before; no problem; the review stays Ok |
| `figma/form area-footer --remove`, then `craft up` (on a snapshot, restored) | the package back to the import's, byte for byte; no form on `/area`; `project-config/diff` clean |
| Pest, phpstan, Vitest and the importer's bench, with the form's place | pass; every bench fixture +0 nodes |
| `P-performance` with `/area`'s new limits (§3) | statements, weights, LCP and CLS within their limits; server and editor times over on every page that day, those without a form included, on a slow host (`docs/specs/PERFORMANCE.md`) |
| The read-only browser suite in Chromium, with the form's place | 160 passed, 5 skipped; only `P-performance`'s server times failed, as above |
| The «Form» field where the form shows (2026-11-02: `figma/plan` and `figma/build area-footer`, then `craft up`) | Area · Footer reads Style, Form, Links, Logo, Copyright, Year, Rights; its values kept (Newsletter, the three links); `/area`'s footer pixel-identical at 375, 800 and 1280 px; Verify 36/36, the review still Ok |
| The library footer's newsletter (2026-11-02: `m261102_000001_fl_footer_form`, the Footer global on Newsletter) | `/`, `/engine` and `/fl-showcase` show it under the social icons; the rest of the footer unchanged; submitted over the site URL, «Submission saved.» shown but nothing saved, since it was sent within Formie's 3 s minimum (corrected the same day, row below); the measures and checks in FORMS-PRESET-LOOK.md §12 |
| Moving Area · Footer's form from the preset editor (2026-11-02, on a snapshot, restored): «Links» at the end, applied in Utilities → Migrations, then «Content» at the start | `/area` shows it at the end of the links, then back; the package and the global's layout identical to before, its migration the same but for its class name; `project-config/diff` clean; the console's output of `figma/plan`, `figma/build --dry-run` and `figma/form`'s refusals byte-identical to before the move to `figma\Rebuild` |
| The forms' accessibility (2026-11-02, `forms-a11y`; the reference site's forms by AJAX, Contact with Formie's «Admin Notification»; docs/specs/A11Y.md §6) | `H-a11y-forms` in Chromium, Firefox and WebKit: labels, required marks, the Tab order, focus rings and field edges of 3:1, the focus on the first error, each error naming its field in a live region, axe idle and in error; the field edge and focus rings were below 3:1 until `FormieTheme` set them |
| Contact and the newsletter sent end to end (`H-write-forms`, between `db.sh snapshot` and `restore`, in the three engines) | the success in `role="status"`, in view; each submission saved, past the spam guards; after `queue/run`, Contact's notification in Mailpit: «A new submission was made on "Contact"», To the system email, Reply-To the visitor; the page-reload path's errors and success in `role="alert"` |
