# Template values: plugin schema 2.6.0

Written 2026-10-22, after review batch 4 (`CODE-REVIEW-2026-10.md` B4, B17, B18). The owner's decisions on that batch: the footer newsletter goes (it is a form with neither Craft fields nor a backend); the copyright keeps the company-name line; the featured entries lose the link row that showed the same link as their section CTA; and every visual value a shipped template still drew moves into the presets, with no stored preset changing look, modified ones included. Branch `figma-import-b4-followup`.

**Rollback:** the DDEV snapshot `pre-template-values`, taken before `craft up`, with the plugin and site code it was taken from. The migration's `safeDown()` refuses.

## 1. What changed

| Component | Before 2.6.0 | 2.6.0 |
|---|---|---|
| footer | the newsletter column (`newsletterCol`, `newsletterTitle`, `newsletterDescription`, `newsletterForm`, `newsletterInput`, `newsletterButton`) and its four props, hidden by every preset | gone |
| entries · featured | a link row (`loadMoreRow` › `loadMore`) beside the section CTA, both the block's link, the row hidden by every preset | gone: the section CTA is the block's link |
| brands · scroll | two layers fading the logos to white: `absolute … w-20 … from-white` on the left, `… w-20 md:w-40 … from-white` on the right | the wrapper's edge fades, a mask: `fadeLeft` 20, `fadeRight` 20 and from md 40 |
| nav (3 variants) | `<ul class="md:flex hidden items-center gap-10">` | the `linkList` node (`ul`, the div controls): display `md: flex`, alignment `center`, gap `10`; the template keeps only `hidden`, the list's absence below md, where the mobile menu lists the links |
| entries · cards, portfolio | the link row's `mt-10 text-center` | the `loadMoreRow` node's margin top `10`, text align `center` |
| footer | `<div class="flex items-center gap-3 mt-4">` and, in the bottom bar, `flex items-center gap-3` around the social icons | the `socialRow` and `socialRowBottom` nodes: display `flex`, alignment `center`, gap `3`, and margin top `4` for the first |
| footer | the description's `text-sm/6 text-neutral-600 max-w-96` (before 2.3.0, which made the description a node) | the `description` node: text size `text-sm`, line height `1.7143`, max width `384px`, and text colour `neutral-600`, the Brand's. The template drew Tailwind's neutral-600 (#525252), which no registry colour is; the owner chose the Brand's (2026-10-22), so this is the one value whose look changes, to the Brand's neutral |
| faqs (2 variants) | the icon's `size-3.5` | the `questionIcon` node (`svg`: width, height, text colour, opacity): width and height `3.5`; the template keeps `fill-current ml-auto shrink-0` |
| entries · featured | the section CTA's `inline-block px-8 py-3 bg-[var(--fl-primary-500)] text-white rounded-full text-sm font-semibold` (before 2.3.0, which made it the `sectionCtaButton` node with the default button style) | the `sectionCtaButton` node, with no default style: padding `8` × `3`, background `primary-500`, text `white`, radius `full`, text size `text-sm`, weight `semibold`; a style preset it references replaces them |

## 2. The pieces

| Piece | Change |
|---|---|
| Registry | `fadeLeft` and `fadeRight` (`groups/effects.php`, section Effects): Tailwind's `mask-l-from-` / `mask-r-from-[calc(100%-…)]`, steps of the spacing scale (`calc(var(--spacing)*20)`, the width of `w-20`) or an exact length, responsive, the two edges composing; the widths and heights `3`, `3.5` and `4` for icons |
| Manifest | a node's `initial` (`{style, extra}`; the button fragment's `initial` parameter): what a new preset starts with on the node, and a render with no preset at all (`ComponentDefinition::initialSettings()`), validated against the node's groups; the brands scroll wrapper allows `+fadeLeft +fadeRight` |
| Templates | the literals of §1 removed; the newsletter column and the featured link row removed |
| Shipped presets | each carries the values the template drew (§1), so it renders the same |
| Upgrade | `presets\TemplateValuesUpgrade`, last in `SettingsUpgrades` (§3) |
| Migration | `m261022_000700_fl_template_values` (plugin schema 2.6.0): `ConfigRewrite` runs the upgrade over every stored preset; `safeDown()` refuses |
| Import, validate | `SettingsUpgrades` applies it to every payload, with the warning `template_values_upgraded` |

## 3. The upgrade

`TemplateValuesUpgrade` holds two frozen tables, since the manifests may change later:
- **DROPPED:** the footer newsletter nodes and the featured entries' `loadMoreRow` and `loadMore`. A preset loses their settings.
- **VALUES:** node => group => the value its template drew (§1). A node takes the value of each group it does not set, and the template's value at every breakpoint of a group it sets only elsewhere, since the template's class applied there; a group it sets keeps its value. A node that references a style preset takes nothing: its look is that preset's.

It is idempotent and returns null when nothing changes. The manifests' `initial` values equal its tables today, so a new preset and an upgraded one start alike (a test pins it).

## 4. Evidence

- **Classes** (`tests/Presets/TemplateValuesUpgradeTest.php`): for each node of §1, the classes its upgraded values compile to, with the classes the template still adds, are the template's old classes, token for token, but four that no registry value writes: `size-3.5` is `w-3.5 h-3.5`, `text-sm/6` is `text-sm leading-[1.7143]`, `max-w-96` is `max-w-[384px]`, and the CTA's `inline-block` is the template's `inline-flex items-center`.
- **Computed styles** (the site's Tailwind 4.3.0 compiling both class sets, Chromium computing an element of each, at 375 and 1024 px): identical for the link row, the nav list, both social rows and the FAQ icon; the description differs only in its line height, 24px against 24.0002px, and the CTA only in `display` (inline-block against inline-flex). Screenshots of the CTA and of a wrapping description, old against new, are byte-identical.
- **The fades:** over white, the layers and the mask differ by at most 1/255 per channel and no pixel by more than 2, at 375 and 1024 px; over a dark background the layers painted white bands (224/255) where the mask fades to the background.
- **Real payloads** (`tests/fixtures/presets-2.5.0`): the shipped presets of schema 2.5.0 upgrade to the current shipped presets (but the footer description's 2.3.0 values in the Brand's neutral-600, which the upgrade keeps since the preset sets a colour, and which no site stored); the 18 presets the reference site stores for these components, every one unmodified, upgrade to the current shipped presets exactly, so after the migration `presets/install` finds them unmodified and up to date, and their compiled classes on the moved nodes are the template's.
- **Render goldens:** the removals move none (every preset hid both parts). Moved: the brands scroll wrapper (the mask instead of the two layers, without the `relative` they needed), the order of classes where a node now emits what the template wrote (link row, nav list, social rows), the FAQ icon (`w-3.5 h-3.5` for `size-3.5`, and its preview hooks), the footer description (Tailwind's `text-neutral-600` again) and the featured section CTA (the pill again, instead of the default button style 2.3.0 had given it).

## 5. On the site

`craft up` runs the migration (snapshot `pre-template-values` first), then `fields-library/css/export`, `npm run build` and `fields-library/css/verify`. `presets/install` then finds the shipped presets of these components unchanged.
