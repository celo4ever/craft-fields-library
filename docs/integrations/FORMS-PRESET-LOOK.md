# The parts of a form as preset elements (`forms-preset-look`)

A form of the site's forms plugin shows in the Form module and in an import's «Form». Its parts become elements a preset styles like any other: the label, the fields, the options, the errors, the buttons and the messages. The forms plugin keeps owning the form: its fields, rows, validation, messages and submissions (FORMIE-WITH-FIELDS-LIBRARY.md).

The owner's decisions (2026-11-02):

- **No coupled code.** The core knows neutral parts and states only. One adapter per forms plugin translates them to that plugin's own mechanism; for Formie, that is its theme config.
- **D1, the choice box.** Formie keeps drawing the box of a checkbox, radio or agree field, in the Brand's colours. The option's label and the space between options are elements.
- **D2, the status colours.** The error and success colours stay Formie's until the Brand has status colours.
- **D3, the cascade layers.** The layer order is a generated file the site's CSS imports first.
- **D4, focus and disabled.** These states may be used on the button and link styles too. No shipped preset sets them yet.

The work is in five phases, each verified and committed on its own:

| Phase | What it delivers | Status |
|---|---|---|
| 4a | The cascade layer order, the form fragment, the neutral contract and Formie's mapping | Done 2026-11-02 |
| 4b | The states focus, invalid and disabled, and how the preview shows them | Done 2026-11-02 |
| 4c | The new groups: placeholder colour, caret colour, resize | Done 2026-11-02 |
| 4d | The preview's form, chosen per preset in «Preview content» | Done 2026-11-02 |
| 4e | The Form module's and Area footer's presets, the inline row's alignment, the guides | Done 2026-11-02 |

## 1. The neutral contract

`forms\FormProvider` is the only way the core reaches a forms plugin.

- `FormProvider::PARTS`: `rows`, `row`, `field`, `label`, `required`, `instructions`, `input`, `textarea`, `select`, `options`, `option`, `error`, `rowButtons`, `buttons`, `submit`, `success`, `failure`.
- `plugin()` and `name()`: the Craft plugin it adapts and that plugin's name. `services\Forms` takes the adapter of the first enabled plugin in `forms\Adapters::PROVIDERS`. The Form field's notice names the supported plugins from the same list.
- `forms()`: the plugin's forms, handle => title.
- `cssLayers()`: the cascade layers of the plugin's stylesheets, in their order.
- `CHOICE_MARK` (`data-fl-choice`): the attribute an adapter puts on a choice's own control, the checkbox or radio it renders just before the option's label, so the option can show that control's focus (Option focus, §5).
- `render(handle, inline, parts, sample)`: the form, with each part's classes and attributes added to the plugin's own on that part's markup. In the preview only, `sample` (`SAMPLE_INVALID` or `SAMPLE_SENT`) shows it with its errors or its success message, saving nothing (§6).

**Supporting another forms plugin** takes its adapter's files and one line in `Adapters::PROVIDERS`, with no core change.

## 2. The parts (`manifest\fragments\FormFragment`)

The fragment `form` turns a form node into the wrapper `<id>` plus one element per part, `<id>.<part>`.

- **Where it is used:** the Form module's `form` node, the library footer's newsletter (§12; since 2026-11-16 in the footer's variant with form), and the «Form» an import gains (`figma/form`, written by `PackageBuilder`).
- **Stored presets stay valid:** the wrapper keeps the id `form`.
- **Every part is a server node,** declared through a fragment's new `serverNodes` output (P2-CONTRACTS §1.3). The plugin draws the markup, so a style change takes a server render.

| Part | Element | Profile (`src/controls/profiles.php`) |
|---|---|---|
| `success`, `failure` | Success message, Error message | `form:box`: type, colours, padding, borders, radius, bottom margin |
| `rows` > `row` > `field` | Rows, Row, Field | `form:layout`: the gaps |
| `row` > `rowButtons` | Row buttons: the buttons ending the last row (a newsletter on one line) | `form:buttons` (§12) |
| `label` > `required` | Label, Required mark | `form:text`: type and colour; the mark only colour and weight |
| `instructions`, `error` | Instructions, Field error | `form:text` |
| `input`, `textarea`, `select` | Text field, Text area, Select | `form:control`: type, colours, padding, borders, radius, shadow, outline, minimum height, opacity, transition |
| `options` > `option` | Options, Option | the gaps; the option `form:option`: a text's type without line height, since the plugin draws the box at the label's top, and colours, with the focus ring's outline groups for Option focus (§5) |
| `buttons` > `submit` | Buttons (below the rows), Submit | the buttons' place (align, justify, top padding and margin); the submit takes a button style of the site's (`styleRef`), Formie's own button until a preset picks one |

**About the profiles:**
- They join after the general rules of `profiles.php`. Each lists exactly what its part takes, with no transform and no blur; `RegistryDataTest` pins them.
- `visibility` is every node's, as everywhere.

`FlHelper::formParts(c, id)` gives the adapter each part's compiled classes. In preview mode it adds the editor's hooks: `data-fl-node`, `data-fl-static` and `data-fl-server`. A part with neither is left out, so a preset that styles no part renders the form exactly as the plugin draws it.

## 3. Formie's mapping (`forms\FormieParts`)

| Part | Formie 4.0.5 theme config slot |
|---|---|
| `rows`, `row`, `label`, `required`, `instructions` | `rows`, `row`, `fieldLabel`, `fieldRequired`, `fieldInstructions` |
| `field` | `fieldLayout` (classes and hooks), `fieldContent` (classes only) |
| `input` | `<type>.fieldInput` for `TEXT_TYPES`: single-line text, email, phone, number, password, name and its parts, address lines, city, state, zip |
| `select` | `<type>.fieldInput` for `SELECT_TYPES`: dropdown, address country, name prefix |
| `textarea` | `multiLineText.fieldInput` |
| `options`, `option` | `<type>.fieldOptions`, `<type>.fieldOptionLabel` for checkboxes, radio buttons, agree; their `<type>.fieldInput` always takes `FormProvider::CHOICE_MARK`, no class (D1), and Formie renders it just before `fieldOptionLabel` inside `fieldOption` (`FormiePartsTest` reads its templates) |
| `error` | `fieldError` |
| `rowButtons` | `rowSubmitButton` (a submit at the end of the last row) |
| `buttons` | `buttonContainer` (below the rows) |
| `submit` | `submitButton`, Formie's own classes kept for its loading and disabled look |
| `success`, `failure` | `messageSuccess`, `messageError` |

**Rules:**
- **A field type's own key, never the generic `fieldInput`.** The generic key also reaches the checkboxes and radios, whose real input Formie keeps hidden while it draws the box on their label.
- **Widgets keep Formie's look,** the Brand on it: dates, uploads, signatures, calculations, element pickers, surveys and quizzes.
- **Formie's script dresses `fieldError`, `messageSuccess` and `messageError` in the browser,** taking the configured classes in place of its own. Those slots therefore carry Formie's classes too (`FormieParts::MIRRORED`).
- **A text part keeps Formie's line height under a Brand text style** (plugin schema 2.13.0). A Brand text size (`fl-text-<slot>`) applies its slot's line height too, which would beat the theme's: Formie sizes its fields and aligns a choice's box to its own. So a `label`, `instructions`, `input`, `textarea`, `select` or `option` part whose classes carry one also takes the neutral class `fl-plugin-leading` (`FormieParts::PLUGIN_LEADING`), and the plugin's `resources/css/type-scale.css` gives it `line-height: revert-layer` in the utilities layer unless the element has a `leading-*` class of its own: the line height falls back to Formie's own layer, whatever its version draws (a field's form base in 4.0.5, tight in 4.0.7's layered build), and a preset's line height still wins. The errors and messages Formie's script shows in the browser take classes only, so they take the style's line height in both places.
- **`FormiePartsTest` pins every list against the installed Formie:**
  - the type lists against a scan of its field classes;
  - the mirrored defaults against `config/browser-theme-state.json`;
  - the layers against its stylesheets.

## 4. The cascade (`css\LayerOrder`)

**The problem.** Formie's stylesheets declare their layers (`formie-base`, `formie-theme-base`, `formie-theme`) after the site's CSS. They therefore outranked Tailwind's utilities, and a class on Formie's markup changed nothing.

**The fix.** One statement puts the plugin's layers after Tailwind's `base` and before its `components` and `utilities`:

`@layer properties, theme, base, formie-base, formie-theme-base, formie-theme, components, utilities;`

- `fields-library/css/export` writes it to the site's `src/css/_fl-layers.css`, from the adapter's `cssLayers()`.
- The site's `app.css` imports that file before `tailwindcss`.
- The preview frame prints it first in its `<head>`.
- `fields-library/css/verify` fails, naming the layer, when the built CSS declares a plugin layer after `components`.

With this order, Formie's theme still wins over Tailwind's reset, and a preset's classes win over the theme.

## 5. The states (phase 4b)

Six states use the browser's own marks, which a forms plugin keeps on its markup, and the adapter's choice mark (`src/controls/states.php`):

| State | Prefix | The tab and its choice |
|---|---|---|
| `focus` | `focus-visible:` | Focus · This element |
| `fieldFocus` | `group-focus-within/field:` | Focus · Its field |
| `optionFocus` | `[[data-fl-choice]:focus-visible+&,&_:focus-visible]:` | Focus · Its control |
| `invalid` | `aria-[invalid=true]:` | Error · This element |
| `fieldInvalid` | `group-has-[[aria-invalid=true]]/field:` | Error · Its field |
| `disabled` | `disabled:` | Disabled · This element |

**Where they apply:**
- **The groups that take them:** the text, background, border and outline colours, the box shadow and the opacity, and the outline's width and inset. They also keep their other states.
- **A control's own states:** `Registry::CONTROL_STATES`. Focus and disabled are for a form control, a button and a link (D4); error is for a form control only; Option focus is for an option (`form:option`), while its own control, which the plugin hides and draws on the option, has the keyboard focus, or a link in its text does (the compiled rule rings the option in the first case and the link in the second). It is one of `Registry::FOCUS_STATES`, so its ring shows at once.
- **The field states:** `Registry::FIELD_STATES`, for the parts inside a form field, the fragment's `field` node (the node key `field`, `ComponentDefinition::fieldOf()`). The field takes `system.fieldGroup` (`group/field`) while a part inside it uses one (`NodeClasses`).
- **Enforcement:** `SettingsValidator` refuses any other use (`state_not_allowed`), and the editor mirrors it (`core/formStates.ts`, `commands/validate.ts`, `offersState()`).
- **The tabs:** the editor shows the Focus, Error and Disabled tabs only on an element that can take them. Their note says when the values apply: keyboard focus, an error, disabled.

**How the preview shows them** (all but Option focus, which needs its control's real keyboard focus: a forced `:focus-visible` on the control is none, so its tab forces nothing):
- **Focus, focus inside a field, and disabled:** the frame forces them (the protocol's `force` message, `{nodeId, kind}`, which replaced `forceHover`). Each kind is an attribute the bridge sets on the node's elements, read by a variant redefined in the frame's Tailwind runtime (`frame/bridge.ts` `FORCE_CSS`). The field focus forces the selection's field.
- **Errors:** they are never forced. The Error tab turns the form's preview state `<id>Invalid` on, through the preview state's new `states` key, and the form then shows its real errors (§6).

### The groups only a form control takes (phase 4c)

- **`placeholderColor`** (`placeholder-*`, Placeholder color) takes the form states.
- **`caretColor`** (`caret-*`, Caret color).
- **`resize`** (`resize-none`, `resize-y`, `resize-x`, `resize`) is in Layout, offered on the text area only (the fragment's `+resize`).

The `form:control` profile has both colours. There is no `appearance` or `accent` group: Formie draws the select's arrow and the choices' boxes (D1).

## 6. The form's states in the preview

The fragment declares two preview states:

- **`<id>Invalid` («Form errors»):** on while a field error or the error message is selected, or the Error tab is open.
- **`<id>Sent` («Form sent»):** on while the success message is selected.

While one is on, `FlHelper::formSample()` asks the adapter for that sample (`FormView::html()`). The site never shows a sample: `FormView` passes it only on the preview's form.

For Formie, `FormieSample` renders the form in that state:

- **Errors:** a submission that lives only in the render, carrying Formie's own message on every field under the field's error key (the phone's is `phone.number`).
- **The form's message:** its error or success message, as the session flash Formie's template reads. The flash is keyed by the render's id, so `FormieSample` sets the id first and the render keeps it.
- **Nothing is left behind:** nothing is saved, and the flash is taken back once the form is rendered.

## 7. Verified (phase 4a, 2026-11-02)

| Check | Result |
|---|---|
| The built CSS (Tailwind 4.3.3) | declares `properties, theme, base, formie-base, formie-theme-base, formie-theme, components, utilities` in that order; `css/verify`: layers in order, every token found |
| `/area` (Newsletter) and `/fl-showcase` (two Contact blocks) at 375, 800 and 1280 px, idle, submitted empty, and the newsletter sent | pixel-identical to before the change (20 screenshots compared) |
| The preview with a preset that styles the label (bold, uppercase) and the text field (a Brand background), Formie's stylesheets applied (its field's 12 px padding and 1 px border) | the classes win over Formie's own values: weight 700 over its 500, uppercase, the Brand's background over its white |
| The editor, Form · Stacked and Area · Footer | the tree lists the parts; selecting «Label» marks every label in the preview; its panel offers Typography; no console error |
| `figma/build area-footer` | only `component.php` changes (the form node becomes `use: form`); no migration; `craft up` installs nothing |
| `project-config/diff`, `install/plan`, `build-content-model.php --check` | clean |
| `figma-verify area-footer`, the review | 36/36 nodes within tolerance, still Ok |
| Pest, phpstan, Vitest, typecheck | 2,407 passed; no error; 9,666 passed; no error |
| `bin/figma-bench` | every fixture +0 nodes; pixels within ±0.03 % |

## 8. Verified (phase 4b, 2026-11-02)

| Check | Result |
|---|---|
| The preview with «Form errors», Contact and the imported footer | Formie's message on its 6 fields (the phone's included), 5 controls `aria-invalid`, «Couldn’t save submission due to errors.»; nothing saved, the next CP page carries no message |
| The preview with «Form sent» | «Submission saved.» |
| The editor, Form · Stacked | Title: Base, Hover; Label: Base, Hover, Focus, Error (its field's); Text field: Base, Hover, Focus, Error, Disabled; Submit: Base, Hover, Focus, Disabled. The Focus tab forces the focus on the 4 text fields; the Error tab shows the form's real errors; «Activates on» This element or Its field; no console error |
| `/area` and `/fl-showcase`, idle and submitted empty, at 375, 800 and 1280 px | pixel-identical to phase 4a (18 screenshots) |
| Pest, phpstan, Vitest, typecheck | 2,416 passed; no error; 10,556 passed (two full runs; one earlier run had one timing flake under load, which passes alone); no error |

## 9. Verified (phase 4c, 2026-11-02)

| Check | Result |
|---|---|
| The preview with a text field's placeholder and caret colours and a text area without its resize handle, Formie's stylesheets applied | the placeholder text #485c11 (the Brand's primary 500) where Formie draws grey; the caret rgb(52, 67, 12) (primary 700); resize none where Formie's is vertical |
| The Form manifest | the text field takes both colours and no resize; the text area takes all three |
| Pest, phpstan, Vitest, typecheck | 2,418 passed; no error; 10,849 passed; no error |

## 10. The preview's form (phase 4d, 2026-11-02)

A preset chooses the form its preview shows, as it chooses a sample image: the Newsletter for a footer, Contact for a contact block. It is a sample, so it never reaches the site.

- **A sample kind.** A manifest sample is an asset unless it says `'kind' => 'form'`. A form sample is what a form prop previews, and only a form prop may name one (the loader refuses either mix). The Form module declares `samples.form`, its prop and its form node name it, and an import's form slot gets the same from `PackageBuilder` (no migration: the content model is unchanged).
- **What a preset stores.** A form sample holds the form's handle, never a uid (`SettingsValidator`, `FormProvider::HANDLE_PATTERN`; the settings schema says the same).
- **The preview.** `PropResolver` resolves a form sample to `FormView::preview($provider, $handle)`: that form, or the plugin's first form when the handle names none of its forms (a form deleted since). Without a sample, the first form, as before. The thumbnails render the stored preset, so they show its form. The site reads the block's form only.
- **The editor.** The bootstrap carries the plugin's forms, `[{handle, name}]`, only for a component with a form sample. «Preview content» shows a form sample as a select: «First form», then the plugin's forms in its order; a stored handle the plugin no longer has shows as «Form not found (handle)», as the Form field does. The missing-sample notice is for images only, since a form sample left unset still previews a form.
- **Permissions.** The preview checks that the user may view every asset sample the posted settings name; a form sample names no asset.

| Check | Result |
|---|---|
| The editor, Form · Stacked and Area · Footer (nothing saved) | «Preview content» offers First form, Contact, Newsletter (the footer also its Logo); Newsletter previews the newsletter form, First form goes back to Contact; no console error |
| `figma/build area-footer` | only `component.php` changes (the form sample); no migration; `craft up` installs nothing; `project-config/diff` clean |
| `/area` and `/fl-showcase`, idle and submitted empty, at 375, 800 and 1280 px | pixel-identical to phase 4b (18 screenshots; a first capture of `/area` at 1280 px differed in 93 px of text antialiasing, and its recapture is identical) |
| Pest, phpstan, Vitest, typecheck | 2,428 passed; no error; 10,851 passed (two full runs; under a host load of 10, earlier runs had timing flakes that pass alone); no error |

## 11. The presets and the inline row (phase 4e, 2026-11-02)

**The library's presets.** Stacked and Split give the form's parts the Brand's values:

- **Spacing:** the rows 16 px apart (`md`), the fields of a row 16 px, a field's label and control 8 px (`sm`), the options 16 × 8 px. These are the spacings Formie draws, now declared, so the editor shows and edits them.
- **Type:** the label and an option in body small (medium weight for the label), the instructions in body small, neutral 600.
- **The controls** (text field, text area, select): body medium in neutral 800 on white, 8 × 12 px padding, the Brand's medium radius, and the placeholder in neutral 500 (AA on white, where Formie's grey is not).
- **The submit** takes the library's default button style (`button-style/primary`), so the form's button is the site's.
- **Within D2:** no preset sets a border colour, or the colour of a label, a required mark, an error or a message. Formie's theme draws them from the Brand and turns them red on an error (`tests/Render/Components/FormTest.php` pins it).
- **Texts that follow the background** (2026-11-13, `pe-section-backgrounds`, docs/specs/LAYOUT.md): the instructions take the ink token of the same stop (`ink-soft`), and so do the footer presets' form parts; the controls keep their own white with neutral 800 and 500 on it, as a card does. Formie's own heading, text and muted colours take `--fl-ink-strong`, `-body` and `-soft` (`forms\FormieTheme`), and its links, errors and white surfaces are set by the adapter's stylesheet beside each form (`FormieTheme::styles()`, FORMIE-WITH-FIELDS-LIBRARY.md §1). On the page each is the stop it was, so a form draws as before; in a dark or Brand band its labels, instructions, links and errors turn light and its fields stay white.

**The Area footer's stored preset** (this site, not the package, which stays as Figma drew it): the label in Area's «Link» style, the email field in its «Paragraph» style (black text, the paragraph grey for the placeholder, white, a pill 22 px across), «Area · Button · Primary» on the submit, and «Newsletter» as its preview's form.

**The inline row.** Formie puts a submit that shares the last row on the row's bottom, so the button drops when the field's error shows below the field. The preset lines it up with the field instead, from `sm`, Formie's 40rem breakpoint:
- «Buttons» aligned to the top (`alignSelf: {sm: left}`);
- a top padding of the label's line plus the field's gap (`paddingTop: {sm: 25.5px}`, 17.5 + 8);
- the field as tall as the button (`minHeight: 50px`).

`specs/S-form-row.spec.ts` (read-only) measures it: at 800 and 1280 px the button's top is its field's, before and after the form is submitted empty. With the values before, the button stood 9.5 px above the field and moved down with its error.

| Check | Result |
|---|---|
| `/fl-showcase`, idle and submitted empty, at 375, 800 and 1280 px | only the submit changed (the library's primary button); the rows, fields and Formie's error look (red label, border, ring and messages) pixel-identical to 4d |
| `/area`'s newsletter at 375, 800 and 1280 px | Area's type and button; one line from 800 px, stacked at 375; with the error, Subscribe stays level with the field |
| The thumbnails (the stored presets' preview documents) | Area · Footer previews Newsletter, Form · Stacked the first form (Contact) |
| `presets/install` | the two Form presets updated, nothing else |
| `css/export`, `css/verify`, `project-config/diff`, `install/plan`, `build-content-model.php --check` | clean; every class found, the layers in order |
| `figma/review area-footer` | still Ok, no problem |
| Pest, phpstan, Vitest | 2,430 passed; no error; 10,853 passed |
| The read-only browser suite in Chromium (`H-a11y-site` and `P-performance` among it, `S-form-row` new) | 166 passed, 5 skipped |
| `H-write-a11y-presets` (axe on every shipped preset, the Form presets with a real form; between `db.sh snapshot` and `restore`) | 2 passed; after the restore, the Project Config files written back from the database (`project-config/write`: the spec's Brand round trip had touched them), `project-config/diff` clean |

## 12. Row buttons and the library footer's newsletter (2026-11-02, `forms-newsletter`)

**Row buttons.** Formie puts a form's buttons in one of two places: at the end of its last row, for a newsletter on one line, or below the rows. `buttons` covered both, so a preset that lined up the first with its field (§11) would have pushed the second down. The two places are now two parts:
- `rowButtons` (`rowSubmitButton`), a child of `row` in the tree;
- `buttons` (`buttonContainer`).

The Area footer's stored preset moved its values to `rowButtons`; it renders as before (`S-form-row`).

**An inline submit lines up with its field under any Brand** (2026-11-18, owner decision 3 of the unified Brand's phase 2).
- **Until then:** Stacked, Split and the footer presets gave `rowButtons` a top alignment and a top padding from `sm` (`{alignSelf: {sm: left}, paddingTop: {sm: 26.5px}}`). That fitted only the default Brand: its label's line (17.5 px), the field's gap (8 px), and 1 px to centre the 40 px button on the 42 px field.
- **What broke it:** under Area's type, the label and gap measured 23 px and the field 38 px. Formie stretches its inline row, so at rest the field was stretched to the button column (0.75 px off). Once the error showed, the field no longer stretched and Subscribe moved 2.75 px (`S-form-row`).
- **Now the adapter and the runtime place it** (`resources/runtime/HOOKS.md` §12):
  - **The hook:** `FormieParts` always puts `data-fl-form-inline` on Formie's `rowSubmitButton`.
  - **The measure:** the runtime sets the padding that centres the button on the row's field control, again whenever the row changes size.
  - **The layout:** from Formie's 40rem, `FormieTheme::styles()` keeps that row from stretching its field and gives the submit its offset. The rule is in Formie's layer, so a preset that styles `rowButtons` still wins.
  - **What changed in the presets:** the shipped presets dropped the 26.5 px, and under the default Brand the measured offset is the same 26.5 px.
- **Without JS** the form keeps Formie's own layout, the submit at the bottom of the row.
- **A form whose buttons sit below the rows** has no inline submit.

**The library footer's newsletter:**
- **The node.** The footer manifest has a form fragment node, `form`, at the end of the logo column, under the social icons. Its prop reads the Footer global's «Form» field (`@global:fl_footer.fl_form`), and it has a form sample (§10).
- **Why that column.** The grid is a row that does not wrap: a third column would have changed every footer's layout.
- **No form picked:** nothing renders, wrapper included, so the footer is byte-identical (the site goldens did not move).
- **The presets.** The five footer presets place the newsletter the Brand's large spacing below the icons (32 px under Area's), at most 384 px wide like the description, and give its parts the Form presets' values (`FooterTest` pins that they are the same).
- **The content model.** The site migration `m261102_000001_fl_footer_form` puts the existing `fl_form` field right after the Footer global's description, where the footer shows it. The install bundle carries it.

| Check | Result |
|---|---|
| `/` at 375, 800 and 1280 px, the Footer global on Newsletter | the newsletter under the social icons, one line from 800 px, stacked at 375; with its error Subscribe stays centred on the field; Formie's error look (D2) |
| The footer with and without the newsletter | identical pixel for pixel above it (282 rows at 800 and 1280 px, 306 at 375); below it every element keeps its box, moved down by the newsletter's height (108.3 px at 800 and 1280, 171.5 at 375) |
| Submitting it with an email, over the site's URL (between `db.sh snapshot` and `restore`) | «Submission saved.» on `/` and on `/area`, but **not saved**: the check sent it 0.1 to 2.6 s after the page opened, and Formie's minimum-time guard (3 s) turns such a submission down while it shows the success all the same (corrected 2026-11-02 from Formie's log; `H-write-forms` now finds the newsletter's submission saved, docs/specs/A11Y.md §6). Over `https` the plugin's redirect goes to the site URL's `http` and the message is lost, as FORMIE-WITH-FIELDS-LIBRARY.md §4 says |
| `S-form-row` | `/` and `/area` at 800 and 1280 px: the button level with its field before and after the error |

**Since 2026-11-16 (plugin schema 2.14.0, owner):** the footer's presets are grouped by whether they show a form. The variant without form (`default`) lost its `form` node, and `RemovedNodesUpgrade` drops its settings from a stored or imported footer of that variant. The variant with form (`form`) holds it in a form box at the end of the grid, under the Footer global's «Form title» and «Form text» (`formTitle`, `formText`, instances of the kit's fields), and its three presets, Newsletter column, top and band, place the box beside the links or across the top, the Form presets' parts still theirs (`FooterTest`). The E2E fixture site's library footer takes Newsletter column (`seed-fixture-content.php`).
| The footer's preset editor | «Form» and its parts in the tree; Preview content offers First form, Contact and Newsletter, and the preview follows; no console error |
| `P-performance` | `/` 110 statements and 152 KB, `/engine` 205 and 281 or 381 KB (Formie's script and theme on every page with the library footer); their limits raised by the rule (`tests/perf/budgets.json` `footerForm`); server times, LCP and CLS within theirs |
| Pest, phpstan, Vitest, typecheck | 2,434 passed; no error; 10,950 passed; no error |
| The read-only browser suite in Chromium (`H-a11y-site` on the pages with the newsletter, `P-performance`, `S-form-row`) | 168 passed, 5 skipped |
| `H-write-a11y-presets` (the footer presets with a real form), between `db.sh snapshot` and `restore` | 2 passed; the restore now writes Project Config's files back, which left only this work's changes |
| `install/plan`, `build-content-model.php --check`, `project-config/diff`, the importer's goldens, `figma/review area-footer` | clean; unchanged; still Ok |
