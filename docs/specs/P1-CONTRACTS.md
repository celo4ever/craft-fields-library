# P1 · Contracts: control registry, compiler, fixture

This document is normative. Agents A, B, C and D implement against it. A change to it goes through the orchestrator.

**Input data:** `docs/internal/records/P1-CONTROLS-INVENTORY.md`, the v1 groups, regexes, bundles, sections and profiles.

## 0. Ownership

| Owner | Paths |
|---|---|
| Orchestrator | this doc, `package.json`, `package-lock.json`, `tsconfig.json`, `vitest.config.ts`, `.gitignore`, `composer.json` |
| A · registry data | `src/controls/groups/*.php`, `src/controls/{sections,profiles,breakpoints,states,system}.php`, `src/controls/TokenSets.php`, `src/controls/CraftTokenSets.php`, `tests/Controls/RegistryDataTest.php`, `tests/fixtures/v1-control-map.json` |
| B · PHP engine | `src/controls/{Registry,RegistryBuilder,Compiler,Normalizer,InvalidValueException,FixtureGenerator}.php`, `scripts/build-controls.php`, `schemas/controls.json` (generated), `tests/fixtures/compile-vocabulary.json` (generated), `tests/Controls/{RegistryBuilder,Compiler,Normalizer}Test.php` |
| C · TS engine | `resources/editor/src/core/{types,compile,normalize}.ts`, `resources/editor/tests/**` |
| D · parser (after A) | `src/controls/Parser.php`, `tests/Controls/ParserTest.php`, `scripts/parse-dry-run.php`, `docs/internal/records/P1-RESIDUE-REPORT.md` (generated) |

**Rules for every agent:**
- Never edit another owner's files.
- No DB writes, migrations, git commits or package installs.
- `src/controls/**` is pure PHP. It has no Craft calls, no DB access and no `Craft::` references. The only exception is `CraftTokenSets.php`. Pest runs it on the host, DB-free: `./vendor/bin/pest`.
- TS runs in DDEV (Node 22): `ddev exec --dir /var/www/html/plugins/fields-library npx vitest run`.
- Comments follow the project rules:
  - Pre/Post contract comments above every PHP method and TS function. In TS, use TSDoc `@pre` and `@post`.
  - No narrative or debugging-story comments.
- Namespace `celo4ever\fieldslibrary\controls` is psr-4 autoloaded from `src/controls/`.

## 1. Source format (A writes, B reads)

Each `src/controls/groups/<domain>.php` returns `array<string, GroupDef>`. The domains are typography, spacing, layout, flex, color, border, image, effects, button, link and interaction.

The **file order** across domains, followed by the **key order** inside each file, defines the compile order. B loads the files in this fixed list order: typography, color, spacing, layout, flex, border, image, effects, button, link, interaction.

```php
'textSize' => [
    'label'      => 'Text size',
    'section'    => 'typography',              // id from sections.php
    'widget'     => 'textSizeList',            // colorDots|alignButtons|textSizeList|focalGrid|toggle|sized|segmented|pills|boxModel
    'responsive' => true,                      // allows sm|md|lg|xl keys
    'ranges'     => false,                     // P8: true = the whole value compiles per run of breakpoints (visibility)
    'states'     => [],                        // subset of states.php keys, e.g. ['hover']
    'appearance' => true,                      // replaced by a style ref (v1 STYLE_OVERRIDDEN_GROUPS)
    'universal'  => false,                     // P8: true = offered on every node, whatever its profile or controls list
    'boxModel'   => null,                      // or ['domain' => 'padding'|'margin', 'slot' => 'top'|'right'|'bottom'|'left'|'x'|'y'|'all']
    'match'      => '^text-(?:xs|sm|base|lg|[2-9]?xl)$|^\[font-size:[^\]]+\]$', // see §1.3
    'visibleWhen'=> null,                      // see §1.4
    'aliases'    => [],                        // ['oldValueKey' => 'newValueKey']
    'animates'   => null,                      // see amendment 15: the CSS properties its state values change
    'animatesIn' => null,                      // see amendment 15: the states it animates in, null for every one
    'values'     => [                          // ordered; expanded by B
        ['@tokens' => 'text', 'class' => '[font-size:var(--fl-text-{token})]'],
        ['value' => 'sm', 'class' => 'text-sm'],
    ],
],
```

### 1.1 Value entries
- **Literal:** `['value' => '<key>', 'class' => '<one or more tokens>', 'label' => '<optional display label>']`. A literal may add `'yields' => '<set>'` (2026-11-21, BRAND-TOKENS.md phase 6): it stands down when that token set holds a token of its key, which then takes its place (the radius group's `xl`, `2xl` and `3xl` yield to a Brand radius of that name, `BrandNames::YIELDING_RADIUS`).
- **Token set:** `['@tokens' => '<set>', 'class' => '...{token}...']` expands to one literal per token, where `value` = the token and `{token}` is substituted.
- **Tailwind spacing scale:** `['@scale' => 'tailwind-spacing', 'class' => 'pt-{n}']` expands to the keys `0 px 0.5 1 1.5 2 2.5 3 3.5 4 5 6 7 8 9 10 11 12 14 16 20 24 28 32 36 40 44 48 52 56 60 64 72 80 96`.
- **Uniqueness:** value keys are unique within a group, and the first occurrence wins. Expansion is a B error if a key repeats; a yielding literal that stands down is no repeat.

**Token sets** (`TokenSets::defaults()` is pure; `CraftTokenSets` appends brand extras at runtime):

| set | values |
|---|---|
| `text` | `DesignTokens::TEXT_SLOTS` |
| `spacing` | `DesignTokens::SPACING_SCALE` (xs sm md lg xl 2xl) |
| `radius` | sm md lg |
| `textColors` | primary-50 primary-500 neutral-50 neutral-200 neutral-400 neutral-500 neutral-600 neutral-800, plus `{slug}-50 {slug}-500` per brand extra |
| `bgColors` | primary-500 neutral-50 neutral-100 neutral-800, plus `{slug}-500` per brand extra |

Since plugin schema 2.15.0 the sets come from `TokenSets::fromBrand($model)` (BRAND-TOKENS.md §3), and since phase 6 `spacing` and `radius` also hold the Brand's own tokens (a Figma file's `space-24`, `radius-10`), except the base unit, the pill `full` and the names the controls use for values of their own (`BrandNames::reservedSpacing()`, `RESERVED_RADIUS`).

### 1.2 v1 parity rules (A)
- **Superset.** Every v1 `(group, value key, class)` triple must exist in v2, except for the documented foldings below. Never drop a v1 value. Spacing groups use the `spacing` tokens, plus `section` where v1 had it, plus the Tailwind scale, plus v1 extras like `auto`.
- **Hover twins fold into states.** `textColorHover`, `bgColorHover` and `borderColorHover` disappear. `textColor`, `bgColor` and `borderColor` get `'states' => ['hover']`.
- **Derived palettes become explicit values.** `borderColor`, `textDecorationColor` and `underlineColor` are written as explicit values or token sets, not with `str_replace`.
- **Shared hover-effect literals.** `linkHoverEffect` and `imageHoverEffect` declare their own literal lists. Shared bundles live in one PHP constant inside the domain file.
- **zIndex** stays a control.
- **Breakpoints.** `sm` and `xl` are new.

### 1.3 `match`
A conflict and parse pattern for classes that belong to this group but are outside the vocabulary.
- **Syntax.** The subset valid in both PCRE (B wraps it in `/…/`) and JS `RegExp`: no lookbehind, no possessive quantifiers, no named groups, no inline flags. Lookahead is allowed.
- **Scope.** It matches a single token without any `bp:` or `state:` prefix.
- **Arbitrary values.** It must also match the group's `--fl` arbitrary forms. Unlike v1, it does not stop at the Tailwind palette.
- **Null** means the group has no pattern.

### 1.4 `visibleWhen` (editor only; the compiler ignores it)
```php
null
| ['self'   => ['<group>' => ['<value>', null /* null = group unset */]]]   // all listed groups must match
| ['parent' => ['<group>' => [...]]]
| ['any' => [<cond>, <cond>, ...]] | ['all' => [...]]
```
It encodes the 7 rules of inventory §10.

### 1.5 Other source files
- **`sections.php`:** an ordered list of `['id', 'label', 'icon' => '<svg…>']`, taken from v1 SECTION_DEFS. Ids are kebab-case (`typography`, `spacing`, `flex-grid`, `layout`, `background`, `image`, `border`, `heading`, `visibility`, `button`, `icon`, `interactions`, `carousel`, `hover`, `card-style`, `default`).
- **`profiles.php`:** `['tag:h1' => [groups…], …, 'button' => [...], 'link' => [...]]`.
  - It comes from v1 `$tagControls`, `BUTTON_CONTROLS` and `LINK_CONTROLS`, with hover twins replaced by their base group.
  - Add a `tag:hr` profile.
  - Module-curated lists belong to P2 manifests, not here.
- **`breakpoints.php`:** `[['key' => 'base', 'prefix' => '', 'label' => 'Mobile'], ['key' => 'sm', 'prefix' => 'sm:', ...], md, lg, xl]`.
- **`states.php`:** `[['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover']]`. Since P9 it also holds `['key' => 'groupHover', 'prefix' => 'group-hover/fl:', 'label' => 'Component hover']`, the component hover, and every group with `hover` also takes `groupHover` (docs/specs/P9-COMPONENT-HOVER.md). The form states follow the tabs' (docs/integrations/FORMS-PRESET-LOOK.md §5): `focus` (`focus-visible:`), `fieldFocus` (`group-focus-within/field:`), `invalid` (`aria-[invalid=true]:`), `fieldInvalid` (`group-has-[[aria-invalid=true]]/field:`) and `disabled` (`disabled:`). They are on the colour, outline, shadow and opacity groups, and `system.fieldGroup` is `group/field`.
- **`system.php`:**
  ```php
  ['bgImage' => 'bg-[image:var(--fl-bg)] bg-cover bg-center bg-no-repeat',
   'bgHoverImage' => 'hover:bg-[image:var(--fl-bg-hover)]',
   'componentGroup' => 'group/fl']   // P9: a component's root, when a node uses the component hover
  ```

## 2. Exported registry: `controls.json` (B produces, C and the editor consume)

`RegistryBuilder::build()` gives a `Registry`, and `Registry::toArray()` gives exactly this shape:

```json
{
  "version": 1,
  "hash": "<sha1 of the canonical JSON of this object without 'hash'>",
  "breakpoints": [{"key":"base","prefix":"","label":"Mobile"}, ...],
  "states": [{"key":"hover","prefix":"hover:","label":"Hover"}],
  "sections": [{"id":"typography","label":"Typography","icon":"<svg…>"}, ...],
  "profiles": {"tag:h1": ["textSize", ...], "button": [...], "link": [...]},
  "order": ["textSize", "fontWeight", ...],
  "groups": {
    "textSize": {"label":"Text size","section":"typography","widget":"textSizeList","responsive":true,
                 "states":[],"appearance":true,"boxModel":null,
                 "match":"…","visibleWhen":null,"aliases":{},
                 "values":[{"value":"display","class":"[font-size:var(--fl-text-display)]"}, ...]}
  },
  "system": {"bgImage":"…","bgHoverImage":"…"}
}
```

**Canonical JSON:**
- object keys are sorted recursively;
- lists keep their order;
- `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`;
- no whitespace when hashing, pretty-printed when written.

**Written to:** `schemas/controls.json`, built with `TokenSets::defaults()` so the output is deterministic.

## 3. Style values inside a node (shared by PHP and TS)

```json
{"style": {"<group>": <value>}, "extra": "<tokens>", "ref": "<preset uid>|null", "bg": {"image": "<asset uid>|null", "hover": "<asset uid>|null"}}
```

**`<value>`** is either a scalar value key (base only) or a map. The allowed map keys are:
- `base`;
- `sm`, `md`, `lg`, `xl` (only if the group is responsive);
- each allowed state key (`hover`, and since P9 `groupHover`);
- `<bp>:<state>` such as `md:hover` (only if the group is responsive and has that state). A combination holds at most one bp and one state.

**Canonical form** (`Normalizer`, identical in PHP and TS):
- Drop entries whose value is `null` or `''`. Drop a group whose map becomes empty.
- Resolve `aliases`.
- A map holding only `base` becomes a scalar.
- Map keys are ordered: `base`, then breakpoints in registry order, then states in registry order, then `bp:state` (bp-major, then state).
- Groups are ordered by `registry.order`.

**Errors** throw `InvalidValueException` (TS: `InvalidValueError`) with a `path`:
- unknown group: `style.<g>`;
- unknown value: `style.<g>` or `style.<g>.<key>`;
- disallowed key: `style.<g>.<key>`.

## 4. Compile algorithm (normative; PHP and TS must match token for token)

```
compileNode(node, resolveRef = null) -> string
  tokens = []
  skipAppearance = false
  if node.ref and resolveRef:
      refNode = resolveRef(node.ref)            // returns a node or null
      if refNode: tokens += splitTokens(compileNode(refNode, resolveRef)); skipAppearance = true
  style = normalize(node.style or {})
  for group in registry.order where group in style:
      if skipAppearance and registry.groups[group].appearance: continue
      for (key, valueKey) in entries(style[group])   // scalar => [('base', v)]; map in canonical key order
          cls = class of valueKey in group          // after alias resolution; missing => InvalidValueException
          prefix = key == 'base' ? '' : (bp prefix and/or state prefix: 'md' -> 'md:', 'hover' -> 'hover:', 'md:hover' -> 'md:hover:')
          for t in splitTokens(cls): tokens.push(prefix + t)
  if node.bg.image: tokens += splitTokens(registry.system.bgImage)
  if node.bg.hover: tokens += splitTokens(registry.system.bgHoverImage)
  tokens += splitTokens(node.extra or '')
  return join(' ', uniqueKeepFirst(tokens))
```

- `splitTokens` splits on any run of ASCII whitespace and drops empty strings.
- Every token of a multi-token class gets the prefix, unlike the v1 hover bug.
- **Range groups (P8, `ranges: true`, the `visibility` group).** The whole value compiles at once: each breakpoint takes the value set at it or below it (the neutral value, whose class is blank, below base); each run of consecutive breakpoints sharing a non-neutral value emits that value's tokens prefixed by the run's first breakpoint (none at base) and then by `max-<next>:` unless the run reaches the last breakpoint (`max-md:hidden!`, `md:max-lg:hidden!`). The normalizer keeps only the keys where the value changes. See `docs/specs/P8-VISIBILITY.md` §3.
- `extra` tokens are appended unchanged.

## 5. Conformance fixture: `tests/fixtures/compile-vocabulary.json` (B generates, Pest and Vitest both assert)

```json
{"registry": <full controls.json object>,
 "cases": [{"name": "textSize=h2@base", "node": {...}, "refs": {"<uid>": <node>}?, "expected": "<string>"}],
 "normalize": [{"name": "...", "input": {...style...}, "expected": {...canonical...} | null, "errorPath": "style.x"?}]}
```

**Cases cover:**
1. Every group × value at `base`.
2. Each value at `md` for responsive groups, and at `hover` for groups with that state.
3. One `md:hover` per group with states.
4. Composite cases:
   - several groups in one node, checking order and dedupe;
   - a ref skipping the appearance groups;
   - a ref with local placement groups;
   - `bg.image` and `bg.hover`;
   - `extra` with duplicates;
   - aliases;
   - a multi-token class under a bp prefix;
   - `stateRefs` (P10), when the registry has a container state: each container state's key alone and under the fixture breakpoint, the base preset's own state value taken by the other preset, two keys, an unresolved uid and an unresolved ref.
5. Normalize cases: canonical ordering, base collapse, null drop and every error path.

The rules above the compiler (the canonical form of preset settings and its refusals, the item and component groups, the size container, the tags) have the editor's parity fixtures in `resources/editor/tests/core/fixtures/`, written by `scripts/build-editor-fixtures-*.php`.

**Generation:** `php scripts/build-controls.php` writes both `schemas/controls.json` and this fixture. Running it twice must give identical files.

## 6. Signatures

**PHP** (`celo4ever\fieldslibrary\controls`):
```php
final class TokenSets { public static function defaults(): array; public static function withBrandExtras(array $sets, array $slugs): array; }
final class CraftTokenSets { public static function current(): array; }        // Craft-dependent: reads BrandColorRecord slugs
final class RegistryBuilder { public static function loadSources(string $dir): array; public static function build(array $sources, array $tokenSets): Registry; }
final class Registry { public static function fromArray(array $data): self; public function toArray(): array; public function hash(): string;
                       public function order(): array; public function group(string $name): ?array; public function classFor(string $group, string $value): ?string;
                       public function breakpoints(): array; public function states(): array; public function system(): array; public function profile(string $name): ?array; }
final class Normalizer { public function __construct(Registry $r); public function normalizeStyle(array $style): array; }
final class Compiler { public function __construct(Registry $r); public function compileNode(array $node, ?callable $resolveRef = null): string; }
final class FixtureGenerator { public function __construct(Registry $r); public function generate(): array; }
final class InvalidValueException extends \InvalidArgumentException { public function __construct(public readonly string $path, string $message); }
// D:
final class Parser { public function __construct(Registry $r); public function parse(string $classes, array $allowedGroups): ParseResult; }
// ParseResult: ['style' => [...canonical...], 'extra' => '...', 'ambiguities' => [['token'=>..., 'groups'=>[...], 'chosen'=>...]]]
```

**TS** (`resources/editor/src/core/`):
```ts
export interface Registry { /* mirrors §2 */ }
export interface StyleNode { style?: Record<string, StyleValue>; extra?: string; ref?: string | null; bg?: { image?: string | null; hover?: string | null } }
export type StyleValue = string | Record<string, string>;
export class InvalidValueError extends Error { constructor(public path: string, message: string) }
export function normalizeStyle(style: Record<string, StyleValue>, registry: Registry): Record<string, StyleValue>;
export function compileNode(node: StyleNode, registry: Registry, resolveRef?: (uid: string) => StyleNode | null): string;
```

## 7. Parser (D, after A)

**Retired in 2.3.0.** The parser read v1 class strings into style values for the P2 converter; P6 deleted the converter, and 2.3.0 deleted `Parser` and `ParseResult` with the v1 snapshots its tests read. This section and the parser items of §8 are history. The R2 structural pattern lives on in the manifest tests (`tests/Manifest/support.php`).
- `parse()` assigns each token to at most one group from `$allowedGroups` (a profile), in this order:
  1. Peel a bp prefix.
  2. Match whole multi-token values, longest first, including values carrying their own `hover:` tokens.
  3. Match single tokens.
  4. If a token is still unmatched, peel a state prefix when the group allows it, then retry.
  5. If two groups match, take the first in profile order and log the ambiguity.
  6. A taken slot, or no match, sends the token to `extra`.
- **Invariant.** `multiset(tokens(compile({style, extra}))) == multiset(tokens(input))`, after dedupe.
- **Dry run.** Parse every class column of `storage/fields-library/v1-export.json`, scoped by the v1 node tag/controls. The residue report groups extras by category: structural, scale-candidate, arbitrary, unknown.

## 8. Clarifications accepted during P1 (normative; both engines implement them)

1. **Uniqueness (§1.1).** A value key that repeats after expansion is a build error, and no "first wins" rule applies.
2. **Shared bundles (§1.2).** The shared hover bundles live in one `$hoverBundles` map inside `groups/effects.php`, not in a PHP `const`. `linkHoverEffect` lives in `effects.php`.
3. **v1 facts over the §1 example.** textSize keeps its v1 facts: not `appearance`, and the value key is `text-sm` → `sm` as v1 had it.
4. **Validation before dropping (§3).** Normalize validates structure before dropping unset values. An unknown group or a disallowed key is an error even when its value is `null` or `''`. Errors are reported at the first offending entry in input order. Error fixtures carry exactly one error.
5. **Token splitting (§4).** `splitTokens` splits on WHATWG ASCII whitespace: TAB, LF, FF, CR and SPACE. VT and NBSP are not separators.
6. **Additional error paths.** Malformed node fields throw at `style`, `ref`, `bg`, `bg.image`, `bg.hover` or `extra`. A ref cycle, or a resolver that returns a non-node, throws at `ref`.
7. **When a field counts as set.**
   - `ref`, `bg.image` and `bg.hover` count as set when they are a non-empty string, so `'0'` is set.
   - A resolver that returns any node, even an empty one, counts as resolved.
   - A non-string style value is an unknown value.
8. **Fixture coverage.** The real registry has no group that is both responsive and stateful, and no aliases. So `md:hover` and alias cases exist only in `resources/editor/tests/fixtures/mini.json` and the inline PHP test registries. That is accepted.
9. **Key order in `controls.json`.** Group keys are sorted. The compile order comes only from `order`. Fixture `cases` and `normalize` keep insertion order, and expected maps are compared order-sensitively.
10. **Integer-like names.** Group names, breakpoint keys and state keys are never all digits, and the registry rejects them, because JS enumerates integer-like object keys first. An all-digit key in a style map is therefore always an error. The §8.4 rule "first offending entry in input order" is only guaranteed identical between PHP and TS when the input holds no such key. Value keys may be numeric.
11. **`match` subset (enforced by `Registry::checkMatch`).** Only printable ASCII is allowed.
    - **Allowed escapes:** `\b \B \d \D \w \W \n \r \t \f`, plus escaped punctuation.
    - **Allowed constructs:** lookahead and lazy quantifiers.
    - **Rejected escapes:** `\s \S \v \x \p \G`, digit escapes, `\A \z \Z \K \Q…\E \h \R`. `\s` is rejected because in JS it also matches NBSP.
    - **Rejected constructs:** possessive quantifiers, atomic groups, inline flags, lookbehind, named groups, `(*` verbs, POSIX classes, `[]x]`, `[^]x]`.
    - **Braces:** an unescaped `{` must open a strict `{n}`, `{n,}` or `{n,m}`, and a lone `}` must be escaped. PCRE2 10.43+ reads `x{,3}` as a quantifier, while JS reads it as literal text.
12. **Parser rewrites (residue round R1).**
    - `Parser::REWRITES` maps deprecated Tailwind spellings to their canonical v4 form. They still compile in 4.3.0, but the Tailwind canonicalizer rewrites them, so the parser does too:
      - `flex-shrink*` → `shrink*`;
      - `bg-gradient-to-*` → `bg-linear-to-*`.
    - `ParseResult` gains `rewrites`.
    - The §7 invariant holds over `Parser::canonicalTokens(input)`, that is, after the rewrites.
    - `Parser::STRUCTURAL` and `isStructural()` hold the R2 structural pattern, for reuse by the P2 converter.
13. **Token sets.** The §1.1 table is superseded by `src/controls/TokenSets.php`, which grew in the residue round. The registry hash after that round is `d615cc24…`: 67 groups and 1101 values. P2 added `flexGrow` to profile `tag:span`, because chips render as `span` in production and the profile already had the other item groups; the hash is now `2f0c63a6…`.
14. **Exact values (I3b, `docs/figma/I3B-EXACT-VALUES.md`).** A group may hold the key `custom` after `aliases` (default `null`): `{kind, class}`, kind `length` (`^\d+(?:\.\d+)?px$`), `ratio` (`^\d+(?:\.\d+)?$`) or `em` (`^-?\d+(?:\.\d+)?em$`), class one token holding `{v}` once, which the group's `match` accepts; a range group takes none.
    - **§3.** A value that is neither a value key nor an alias, and matches the kind, normalizes to its canonical form: leading zeros of the whole part and trailing zeros of the fraction dropped, a fraction of zeros dropped with its point, a negative zero unsigned. If that form is a value key or alias, it resolves to that value. Any other value is an unknown value, at the usual paths.
    - **§4.** The class of a custom value is the template with `{v}` replaced by the canonical form, prefixed like any value.
    - **§5.** The fixture covers, per group taking custom values, every key kind it allows, a spelling, a value key spelled otherwise, and the malformed-value errors.
    - **§7.** A token the template gives back for a canonical custom value that is no value key is a single-token candidate of the group, ranked after its values; any other spelling stays in `extra`.
15. **What a group animates (B5a, the motion standard's §4).** A group holds the keys `animates` and `animatesIn` after `aliases` (default `null`). `animates` is null or a list of unique CSS property names (`^[a-z]+(?:-[a-z]+)*$`), the properties a state value of the group changes; `[]` for a stateful group whose change never animates (a cursor, a placeholder's colour), null for a group with no states. `animatesIn` is null (every state it takes) or the states it animates in, a subset of its `states`; `gridRows` animates only in `expanded`, `inExpanded` and `closed`, the one layout change the standard allows. `transition` value `auto` compiles `motion-safe:transition-[<properties>]` from them: the properties of every state value of the node outside `Registry::AT_ONCE_STATES`, its resolved style ref's and its `stateRefs` presets' included, in registry order (`Registry::ANIMATED`, `Compiler::animated()`, `compile.ts`).
