# Pricing (record, 2026-11-19)

The library's Pricing module: plans with their prices and features, drawn as cards or as a comparison table, one of
them featured, with a monthly and yearly switch where the preset shows it.

## Why

The owner (2026-11-19): «falta: pricing presets», after HyperUI's pricing page, asking that its terms not be
infringed. The module takes layouts only, and every line of it is the plugin's own (`UI-KITS-AUDIT.md`, «Pricing»).

The owner chose the first version's scope:
- plan cards with a featured plan;
- features a plan lacks;
- the monthly and yearly switch;
- the comparison table.

The featured plan is picked by a switch on each plan.

## The content model

One model for both layouts, so an editor writes the plans once and the preset decides how they draw. Every field is
an instance of a kit field, as an import's are (`m261119_000001_fl_pricing_module`, the install bundle).

| Entry type | Fields |
|---|---|
| `fl_pricing_module` «Pricing» | Preset (`fl_pricing_dropdown`), Title tag, Plans (`fl_pricing_plans`); in «Switch» its Monthly label, Yearly label and Yearly note; in «Heading» the section heading |
| `fl_pricing_plan` «Plan» | Name (required), Badge, Featured (a switch), Description, Price, Period, Yearly price, Yearly period, Features (`fl_pricing_features`), Button |
| `fl_pricing_feature` «Feature» | Feature (required), Value, Not included (a switch), Group |

These choices follow from it:
- **A feature is included unless marked.** A switch's default is off, and most features a plan lists are ones it has.
- **The comparison table pivots the features.** It is `render\views\PricingTable`, through `fl.pricingTable()`.
  - A row is a feature's label, so plans that share a feature name it with the same words.
  - Rows are grouped by the features' groups, groups and rows in the order the plans first name them. A feature stays
    on one row, in the group the plans first give it, even where another plan gives it another group or none.
  - A plan that does not list a row's feature has it not included.
- **Prices are texts.** The editor writes the currency and the format (`$29`, `29 €`, `Custom`), so the module never
  formats a number.

## The featured plan

A plan with «Featured» on draws through nodes of its own: each shared node's id after `featured` (`card` →
`featuredCard`, `cellValue` → `featuredCellValue`; `PricingTest` holds the rule). The content picks the plan and the
preset styles it, as the footer's header switch picks a column's markup. No field holds a style. Any plan may show a
badge.

## The billing switch

The cards variant's `switch` node is hidden in a new preset; «Monthly and yearly» shows it. Its runtime is
`resources/runtime/pricing.js` (`HOOKS.md` §13):
- **Without the runtime** the switch stays hidden, so a page shows the monthly prices and no control that does
  nothing.
- **A plan with a yearly price** has a monthly and a yearly price row; the one not pressed is hidden. A plan without
  one keeps its price on both sides.
- **The buttons** are two `<button>`s in a group named «Billing period», the pressed one `aria-pressed="true"`.
- **The active look.** Their pressed look is the `active` state (`data-active:`). That state was a tabs component's
  only; a manifest's `editor.active` now names the nodes its runtime marks active (`['switchButton']`), which may take
  `active`, while `activeTab` stays a tabs component's (`ComponentDefinition::takesActiveState()`, mirrored in the
  editor). The panel offers the Active tab on those nodes only, and words it «while … is pressed».
- **The editor** previews the yearly side while a yearly price row is selected (the preview state `yearly`, which
  reveals `yearlyPricing` and `featuredYearlyPricing`), and shows those rows then even in a preset that hides the
  switch, so their look can be set before the switch is shown. Only a switch that renders gives them its hooks.

The table shows the monthly prices only.

## Accessibility

- **A feature a plan lacks** draws a dash and says «Not included» to a screen reader. In the table a check says
  «Included».
- **The table is a real `<table>`.**
  - A plan's column header holds only its badge and name, so a cell is read with a short header; its price and button
    are in the row under the headers.
  - Each group is a `<tbody>` headed by its label (`scope="rowgroup"`), and each feature heads its row.
  - A caption a screen reader reads names it: the block's title, else «Plan comparison». It names the scroll area
    too, so two tables on a page are two regions with different names.
  - Its scroll area is a region that takes the focus, so a keyboard can scroll it on a phone.
- **The table's width.** The scroll area's size containment keeps the table from widening the block and the page,
  and the scroll area is positioned, so the screen-reader texts scroll with the table. The block's root therefore
  needs a width of its own: Comparison's takes the full width, as Tabs' does. A preset made without it draws the
  table as wide as the heading (or not at all without a heading), which its preview shows at once.
- **Both layouts read in a Section band.** Every text uses the ink tokens, and a card or the switch is a light
  surface that takes `page`.

## Presets

| Preset | Variant | Look |
|---|---|---|
| Featured (default) | cards | the featured card with an accent border and a shadow; the buttons at the bottom |
| Detailed | cards | the buttons under the price, a divider above the features, and the featured card dark (`ground: dark`) |
| Monthly and yearly | cards | Featured with the switch, a pill whose pressed button takes the accent |
| Comparison | table | the featured column on the accent surface, the groups as caption rows |

All four meet the layout contract on their root (`LAYOUT.md`).

## Not built

- A third period: there are only monthly and yearly prices.
- Formatting a currency.
- A Pricing block on fields-library-web's Home: the Home's Pricing is its detached Figma import.
- A Figma import mapping to this module.

## Evidence

- **Pest:**
  - `tests/Manifest/Components/PricingTest.php`;
  - `tests/Render/Components/PricingTest.php` (both layouts, the site and the preview, the yearly state);
  - `tests/Render/PricingTableTest.php`;
  - the render goldens `tests/golden/v2/pricing/`.
- **Vitest:** `tests/runtime/pricing.test.js`.
- **Playwright:** `tests/e2e/specs/S-pricing.spec.ts` on the fixture site's `/fixture-kit` (the switch by pointer and
  keyboard, the table's headers, its scroll at 375 px), and the accessibility specs over the kit page and every
  shipped preset.
