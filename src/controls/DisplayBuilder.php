<?php

namespace celo4ever\fieldslibrary\controls;

use celo4ever\fieldslibrary\brand\BrandNames;

// Builds the registry's editor display metadata (P4-CONTRACTS §3.1) from the display/ source files and
// the expanded groups. The source files hold what only a person can say: breakpoint widths, group help,
// widget overrides and clear behaviour, value labels and icon names, section overrides and the sections
// of the background-image slots. Everything a value's class already states is derived here, so brand
// extra colours and new scale steps need no display edit:
// - provenance: where the expansion took the value from (REG3), on the values of groups whose values
//   come from more than one place (spacing, gaps, colours, text sizes); a group without it is literal;
// - swatch: the CSS colour of a colour value, var(--fl-…) left for the editor to resolve
//   through the bootstrap brand.vars;
// - px: the pixel size of a spacing, size or border step that has a fixed one;
// - var: the single --fl-* custom property a spacing, size, radius or text value reads, so the editor can
//   show its brand value;
// - preview: a CSS declaration map (camelCase, as Vue :style takes it) for the editor's mini previews:
//   button variants, font weights, text sizes and radii;
// - custom: on a group that takes custom values, how the editor's exact-value input offers its kind.
// Pure PHP: no Craft, no DB.
/** @internal */
final class DisplayBuilder
{
    // display.groups.<g>.widget (P4-CONTRACTS §3.1): the registry widgets plus 'select'.
    public const WIDGETS = ['colorDots', 'alignButtons', 'textSizeList', 'focalGrid', 'toggle', 'sized', 'segmented', 'pills', 'boxModel', 'select', 'visibility', 'stroke'];

    public const PROVENANCES = ['token', 'section', 'scale', 'literal', 'design'];

    public const GROUP_KEYS = ['widget', 'label', 'help', 'grid', 'clearsDependents', 'requiresBg', 'custom', 'fallback', 'buttons', 'tags', 'advanced', 'crossAxis'];

    // display.groups.<g>.custom of each custom kind (Registry::CUSTOM_KINDS): the unit the editor's input shows
    // and appends to the number, the step of its arrows and, when the kind has one, the lowest number (CAPPED gives
    // the highest a group takes). A gradient and a shadow have no number to
    // type: the editor shows each as a swatch of its CSS, and the import writes it. A stroke has its own widget,
    // which writes its sides and colour.
    public const CUSTOM_INPUTS = [
        'length' => ['unit' => 'px', 'step' => 1, 'min' => 0],
        'ratio' => ['unit' => '', 'step' => 0.05, 'min' => 0],
        'em' => ['unit' => 'em', 'step' => 0.01],
        'cqw' => ['unit' => 'cqw', 'step' => 0.01, 'min' => 0],
        'gradient' => [],
        'shadow' => [],
        'stroke' => [],
        'percent' => ['unit' => '%', 'step' => 1, 'min' => 0],
        'ms' => ['unit' => 'ms', 'step' => 1, 'min' => 0],
        's' => ['unit' => 's', 'step' => 1, 'min' => 0],
        'offset' => ['unit' => 'px', 'step' => 1],
        'place' => ['unit' => 'px', 'step' => 1],
    ];

    // The highest number a group's input takes, where CSS clamps its property: an opacity stops at 100 %, while a
    // scale or a saturation goes past it.
    public const CAPPED = ['opacity' => 100];

    // display.bgSlots keys: a node's 'bg' slots.
    public const BG_SLOTS = ['image', 'hover'];

    public const VALUE_KEYS = ['label', 'icon', 'swatch', 'px', 'provenance', 'var', 'preview', 'group', 'breakpoint'];

    // Source keys a person writes per value; the rest is derived. A swatch is written for a colour whose variable the CP
    // does not load (the ink tokens, resources/css/grounds.css), else derived from its class.
    private const AUTHORED_VALUE_KEYS = ['label', 'icon', 'swatch'];

    // Source keys a person writes per group; 'custom' is derived from the group's custom kind.
    // The panel review (2026-11-28): 'fallback', the value the plugin draws while a preset sets none (the form theme's
    // Brand colours); 'buttons', the values a long list keeps as buttons; 'tags', the HTML tags a universal group styles,
    // so the panel offers its row only there; 'advanced', a developer's property, which the panel folds under «More»;
    // 'crossAxis', whose cross axis an alignment follows, so its icons turn with it.
    private const AUTHORED_GROUP_KEYS = ['widget', 'label', 'help', 'grid', 'clearsDependents', 'requiresBg', 'fallback', 'buttons', 'tags', 'advanced', 'crossAxis'];

    // Groups whose values carry px when their class states a fixed size.
    private const PX_GROUPS = [
        'paddingAll', 'paddingY', 'paddingX', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
        'marginAll', 'marginY', 'marginX', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft',
        'spaceY', 'spaceX', 'gap', 'gapX', 'gapY', 'imageWidth', 'imageHeight', 'minHeight', 'maxWidth', 'minWidth', 'maxHeight',
        // The panel review (2026-11-28): a size, a flex basis and the insets read the same scale, so their long lists sort
        // and group by px.
        'size', 'flexBasis', 'insetAll', 'insetX', 'insetY', 'top', 'right', 'bottom', 'left',
        'borderWidth', 'textDecorationThickness', 'underlineThickness', 'textSize',
    ];

    // The groups whose Brand tokens are a text style's value at one breakpoint (TokenSets::override()): each takes its
    // style's name as its 'group' and its 'breakpoint', so the editor lists them under their style.
    private const TEXT_OVERRIDE_GROUPS = ['textSize', 'lineHeight', 'letterSpacing'];

    // The radius groups: every corner shares the borderRadius values and previews.
    private const RADIUS_GROUPS = ['borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft', 'formRadius'];

    // Groups that set a Brand text style into variables of their own (the form theme's text): read, previewed and sized
    // as that style.
    private const STYLE_SETTERS = ['formTextStyle'];

    // Tailwind 4 radius steps that are not brand tokens, in CSS.
    private const RADIUS_CSS = ['none' => '0', 'xl' => '0.75rem', '2xl' => '1rem', '3xl' => '1.5rem', 'full' => '9999px'];

    // Groups whose values carry var when their class reads one brand custom property.
    private const VAR_GROUPS = [...self::PX_GROUPS, ...self::RADIUS_GROUPS, 'textStyle', 'lineHeight', 'letterSpacing'];

    // Utility prefixes whose numeric suffix is the Tailwind spacing scale (n × 4px; 'px' = 1px).
    private const SPACING_UTILITY = '/^(-?)(?:p|px|py|pt|pr|pb|pl|m|mx|my|mt|mr|mb|ml|gap|gap-x|gap-y|space-y|space-x|w|h|min-h|max-w|min-w|max-h|size|basis|inset|inset-x|inset-y|top|right|bottom|left)-(\d+(?:\.\d+)?|px)$/D';

    // A Brand text style's utility (brand\TextStyles, in the Brand CSS), e.g. fl-text-h2.
    private const TEXT_STYLE = '/^fl-text-([a-z0-9-]+)$/D';

    // Arbitrary pixel values, e.g. my-[26px], h-[600px].
    private const ARBITRARY_PX = '/^-?[a-z][a-z-]*-\[(\d+(?:\.\d+)?)px\]$/D';

    // Tailwind 4 container sizes (max-w-*), in px.
    private const CONTAINER_PX = ['xs' => 320, 'sm' => 384, 'md' => 448, 'lg' => 512, 'xl' => 576, '2xl' => 672, '3xl' => 768, '4xl' => 896, '5xl' => 1024, '6xl' => 1152, '7xl' => 1280];

    // Single-token classes with a fixed px that the patterns above do not cover.
    private const FIXED_PX = [
        'border' => 1, 'border-0' => 0, 'border-2' => 2, 'border-4' => 4, 'border-8' => 8,
        'decoration-1' => 1, 'decoration-2' => 2, 'decoration-4' => 4,
        'after:border-b' => 1, 'after:border-b-2' => 2, 'after:border-b-4' => 4,
        'text-xs' => 12, 'text-sm' => 14, 'text-base' => 16, 'text-lg' => 18, 'text-xl' => 20,
    ];

    // The Tailwind 4 named colours the registry uses outside the brand palette.
    private const NAMED_COLORS = [
        'white' => '#ffffff',
        'black' => '#000000',
        'transparent' => 'transparent',
        'current' => 'currentColor',
        'amber-400' => 'oklch(82.8% 0.189 84.429)',
    ];

    // Colour utilities by property: the class prefix before the colour.
    private const COLOR_PREFIXES = ['text-', 'bg-', 'border-', 'outline-', 'decoration-', 'after:border-'];

    // Tailwind font-weight keywords.
    private const FONT_WEIGHTS = ['thin' => '100', 'extralight' => '200', 'light' => '300', 'normal' => '400', 'medium' => '500', 'semibold' => '600', 'bold' => '700', 'extrabold' => '800', 'black' => '900'];

    // Pre:  $sources maps every RegistryBuilder::DISPLAY_FILES name to the array its file returns;
    //       $groups are the expanded groups in compile order (§2 shape); $provenance maps group => value
    //       key => provenance, as RegistryBuilder::expandValues() records it; $tokenLabels maps a token to the
    //       name the Brand gives it
    // Post: returns ['breakpoints', 'groups', 'values', 'sectionOverrides', 'bgSlots', 'stateSections',
    //       'stateTriggers', 'sectionLayout'] as
    //       plain arrays:
    //       every group has a display group (widget: the source override, else the registry widget; label:
    //       the source label, else the registry label), every value an entry holding its derived keys and
    //       the authored label/icon, and a token the Brand names its name and the provenance 'design' unless
    //       authored; throws \UnexpectedValueException for an authored entry that names an unknown group or
    //       value, or uses an unknown key (Registry::fromArray() checks the rest)
    public static function build(array $sources, array $groups, array $provenance, array $tokenLabels = []): array
    {
        $authoredGroups = self::map($sources['groups'] ?? [], 'display.groups');
        $authoredValues = self::map($sources['values'] ?? [], 'display.values');
        foreach (array_keys($authoredGroups + $authoredValues) as $name) {
            if (!array_key_exists($name, $groups)) {
                throw new \UnexpectedValueException("display: unknown group '{$name}'.");
            }
        }

        $displayGroups = [];
        $displayValues = [];
        foreach ($groups as $name => $group) {
            $displayGroups[$name] = self::group($name, $group, $authoredGroups[$name] ?? []);
            $displayValues[$name] = self::values($name, $group, $provenance[$name] ?? [], $authoredValues[$name] ?? [], $tokenLabels);
        }
        foreach (self::TEXT_OVERRIDE_GROUPS as $name) {
            if (isset($displayValues[$name])) {
                $displayValues[$name] = self::styleParts($displayValues[$name], $provenance[$name] ?? [], $displayValues['textStyle'] ?? []);
            }
        }

        return [
            'breakpoints' => self::map($sources['breakpoints'] ?? [], 'display.breakpoints'),
            'groups' => $displayGroups,
            'values' => $displayValues,
            'sectionOverrides' => array_values(is_array($sources['sectionOverrides'] ?? null) ? $sources['sectionOverrides'] : []),
            'bgSlots' => self::map($sources['bgSlots'] ?? [], 'display.bgSlots'),
            'stateSections' => self::map($sources['stateSections'] ?? [], 'display.stateSections'),
            'stateTriggers' => self::map($sources['stateTriggers'] ?? [], 'display.stateTriggers'),
            'sectionLayout' => self::map($sources['sectionLayout'] ?? [], 'display.sectionLayout'),
        ];
    }

    // Pre:  $class is a registry value class string
    // Post: returns the CSS background of the colour it sets: var(--fl-…), a literal colour, or a color-mix() for an
    //       opacity modifier, a value that sets a Brand colour into a variable ([--fl-fx-fill:var(--fl-…)], P15)
    //       included; an ink token as the Brand's page tone draws it (BrandGrounds), whose variables the CP loads; null
    //       when the class sets no colour this parser knows
    public static function swatch(string $class): ?string
    {
        foreach (Compiler::splitTokens($class) as $token) {
            if (preg_match('/^\[--fl-[a-z0-9-]+:(var\(--fl-[a-z0-9-]+\))\]$/D', $token, $m) === 1) {
                return preg_replace('/^var\(--fl-(ink(?:-[a-z-]+)?)\)$/D', 'var(--fl-ground-page-$1)', $m[1]);
            }
            foreach (self::COLOR_PREFIXES as $prefix) {
                if (str_starts_with($token, $prefix)) {
                    $color = self::color(substr($token, strlen($prefix)));
                    if ($color !== null) {
                        return $color;
                    }
                }
            }
        }

        return null;
    }

    // Pre:  $class is a registry value class string
    // Post: returns the fixed pixel size a single-token class states (Tailwind spacing scale, an
    //       arbitrary [Npx], a container max-w-*, a border, decoration or text size step), or null
    public static function px(string $class): int|float|null
    {
        $tokens = Compiler::splitTokens($class);
        if (count($tokens) !== 1) {
            return null;
        }
        $token = $tokens[0];
        if (array_key_exists($token, self::FIXED_PX)) {
            return self::FIXED_PX[$token];
        }
        if (preg_match('/^max-w-(.+)$/D', $token, $m) === 1 && array_key_exists($m[1], self::CONTAINER_PX)) {
            return self::CONTAINER_PX[$m[1]];
        }
        if (preg_match(self::SPACING_UTILITY, $token, $m) === 1) {
            return $m[2] === 'px' ? 1 : self::number((float) $m[2] * 4);
        }
        if (preg_match(self::ARBITRARY_PX, $token, $m) === 1) {
            return self::number((float) $m[1]);
        }

        return null;
    }

    // Pre:  none
    // Post: returns the one --fl-* custom property $class reads (without var()), or null when it reads
    //       none or several; a Brand text style's utility (fl-text-<slot>) reads its slot's size, --fl-text-<slot>; Tailwind's
    //       variable shorthand (leading-(--fl-leading-<style>--<bp>)) reads its variable
    public static function cssVar(string $class): ?string
    {
        if (preg_match(self::TEXT_STYLE, $class, $m) === 1) {
            return "--fl-text-{$m[1]}";
        }
        preg_match_all('/(?:var\(|-\()(--fl-[a-z0-9-]+)\)/', $class, $m);
        $vars = array_values(array_unique($m[1]));

        return count($vars) === 1 ? $vars[0] : null;
    }

    // Pre:  $key is a STYLE_SETTERS group's value key, $class its class
    // Post: returns the size variable of the text style $class sets, --fl-text-<key>, or null when it sets no such style
    private static function styleVar(string $key, string $class): ?string
    {
        return str_contains($class, "var(--fl-text-{$key})") ? "--fl-text-{$key}" : null;
    }

    // Pre:  $kind is a Registry::CUSTOM_KINDS key, the custom kind of group $name
    // Post: returns display.groups.<g>.custom for a group taking custom values of that kind:
    //       {kind, unit, step, min?, max?} (CUSTOM_INPUTS, max from CAPPED), {kind} alone for a gradient
    public static function customInput(string $name, string $kind): array
    {
        return ['kind' => $kind] + self::CUSTOM_INPUTS[$kind] + (isset(self::CAPPED[$name]) ? ['max' => self::CAPPED[$name]] : []);
    }

    // Pre:  $group is the expanded group; $authored is its display/groups.php entry
    // Post: returns {widget, label, help?, grid?, clearsDependents?, requiresBg?, custom?}, custom derived from
    //       the group's custom kind
    private static function group(string $name, array $group, mixed $authored): array
    {
        if (!is_array($authored)) {
            throw new \UnexpectedValueException("display.groups.{$name}: must be a map.");
        }
        self::checkKeys($authored, self::AUTHORED_GROUP_KEYS, "display.groups.{$name}");
        $display = [
            'widget' => $authored['widget'] ?? $group['widget'],
            'label' => $authored['label'] ?? $group['label'],
        ];
        foreach (['help', 'grid', 'clearsDependents', 'requiresBg', 'fallback', 'buttons', 'tags', 'advanced', 'crossAxis'] as $key) {
            if (array_key_exists($key, $authored)) {
                $display[$key] = $authored[$key];
            }
        }
        if ($group['custom'] !== null) {
            $display['custom'] = self::customInput($name, $group['custom']['kind']);
        }

        return $display;
    }

    // Pre:  $class is the class of value $key, whose provenance is $provenance
    // Post: returns whether it is a Brand spacing or radius token beyond the library's names (a Figma file's space-24 or
    //       radius-10): the design's own detail, which the widgets list with the numbers rather than as a button beside
    //       the library's steps (BRAND-TOKENS.md phase 6). A Brand radius xl, 2xl or 3xl takes a fixed one's place, so it
    //       is the library's
    private static function ownLength(string $class, string $key, string $provenance): bool
    {
        if ($provenance !== RegistryBuilder::PROVENANCE_TOKEN || preg_match('/\[var\(--fl-(spacing|radius)-([a-z0-9-]+)\)\]$/D', $class, $m) !== 1 || $m[2] !== $key) {
            return false;
        }

        return !in_array($key, $m[1] === 'spacing' ? BrandNames::SPACING_TOKENS : [...BrandNames::RADIUS, ...BrandNames::YIELDING_RADIUS], true);
    }

    // Pre:  $group is the expanded group; $provenance maps its value keys to provenance; $authored is its
    //       display/values.php entry (value key => {label?, icon?}); $tokenLabels maps a token to the Brand's
    //       name for it
    // Post: returns value key => display entry for every value of the group, in value order (an entry
    //       may be empty); a token value the Brand names takes that name as its label (an authored one wins)
    //       and the provenance 'design', and so does a Brand spacing or radius beyond the library's names (ownLength())
    private static function values(string $name, array $group, array $provenance, mixed $authored, array $tokenLabels = []): array
    {
        if (!is_array($authored)) {
            throw new \UnexpectedValueException("display.values.{$name}: must be a map.");
        }
        $keys = array_column($group['values'], 'value');
        foreach ($authored as $value => $entry) {
            if (!in_array((string) $value, $keys, true)) {
                throw new \UnexpectedValueException("display.values.{$name}: unknown value '{$value}'.");
            }
            if (!is_array($entry)) {
                throw new \UnexpectedValueException("display.values.{$name}.{$value}: must be a map.");
            }
            self::checkKeys($entry, self::AUTHORED_VALUE_KEYS, "display.values.{$name}.{$value}");
        }

        $mixed = count(array_unique($provenance)) > 1;
        $values = [];
        foreach ($group['values'] as $entry) {
            $key = $entry['value'];
            $class = $entry['class'];
            $display = $authored[$key] ?? [];
            $named = ($provenance[$key] ?? null) === RegistryBuilder::PROVENANCE_TOKEN && isset($tokenLabels[$key]);
            if ($named) {
                $display['label'] ??= $tokenLabels[$key];
            }
            if ($mixed && isset($provenance[$key])) {
                $display['provenance'] = $named || self::ownLength($class, (string) $key, $provenance[$key]) ? RegistryBuilder::PROVENANCE_DESIGN : $provenance[$key];
            }
            if ($group['widget'] === 'colorDots' && !isset($display['swatch'])) {
                $swatch = self::swatch($class);
                if ($swatch !== null) {
                    $display['swatch'] = $swatch;
                }
            } elseif (in_array($name, self::VAR_GROUPS, true) || in_array($name, self::STYLE_SETTERS, true)) {
                $var = in_array($name, self::STYLE_SETTERS, true) ? self::styleVar((string) $key, $class) : self::cssVar($class);
                if ($var !== null) {
                    $display['var'] = $var;
                }
            }
            if (in_array($name, self::PX_GROUPS, true)) {
                $px = self::px($class);
                if ($px !== null) {
                    $display['px'] = $px;
                }
            }
            $preview = self::preview($name, $key, $class);
            if ($preview !== []) {
                $display['preview'] = $preview;
            }
            $values[$key] = $display;
        }

        return $values;
    }

    // Pre:  $values are a group's display values, $provenance its value keys' provenance; $styles the textStyle group's
    //       display values
    // Post: returns $values with each Brand token that is a known text style's value at one breakpoint given that style's
    //       name as its 'group', the breakpoint as its 'breakpoint' and, when it has none, '<style> · <bp>' as its label
    private static function styleParts(array $values, array $provenance, array $styles): array
    {
        foreach ($values as $key => $display) {
            $part = ($provenance[$key] ?? null) === RegistryBuilder::PROVENANCE_TOKEN ? TokenSets::override((string) $key) : null;
            if ($part === null || !isset($styles[$part['style']])) {
                continue;
            }
            $name = $styles[$part['style']]['label'] ?? $part['style'];
            $values[$key] = ['label' => $display['label'] ?? "{$name} · {$part['breakpoint']}"] + $display + ['group' => $name, 'breakpoint' => $part['breakpoint']];
        }

        return $values;
    }

    // Pre:  $class is the value $key of group $group
    // Post: returns the CSS declaration map of the value's mini preview (font weights, text sizes, radii, corner radii
    //       and shapes, a swatch of the shape in the text colour), or [] when the group has none
    private static function preview(string $group, string $key, string $class): array
    {
        $tokens = Compiler::splitTokens($class);
        switch ($group) {
            case 'fontWeight':
                $weight = preg_match('/^font-([a-z]+)$/D', $class, $m) === 1 ? (self::FONT_WEIGHTS[$m[1]] ?? null) : null;

                return $weight === null ? [] : ['fontWeight' => $weight];
            case 'textStyle':
            case 'formTextStyle':
                $var = $group === 'textStyle' ? self::cssVar($class) : self::styleVar($key, $class);

                return $var === null ? [] : ['fontSize' => "var({$var})", 'fontWeight' => "var({$var}-weight)", 'fontFamily' => "var({$var}-family)"];
            case 'textSize':
                $var = self::cssVar($class);
                if ($var !== null) {
                    return ['fontSize' => "var({$var})"];
                }
                $px = self::px($class);

                return $px === null ? [] : ['fontSize' => "{$px}px"];
            case 'borderRadius':
            case 'borderRadiusTopLeft':
            case 'borderRadiusTopRight':
            case 'borderRadiusBottomRight':
            case 'borderRadiusBottomLeft':
            case 'formRadius':
                $var = self::cssVar($class);
                if ($var !== null) {
                    return ['borderRadius' => "var({$var})"];
                }

                return array_key_exists($key, self::RADIUS_CSS) ? ['borderRadius' => self::RADIUS_CSS[$key]] : [];
            case 'shape':
                return array_key_exists($key, Shapes::SHAPES)
                    ? ['maskImage' => 'url("' . Shapes::url($key) . '")', 'maskSize' => '100% 100%', 'maskRepeat' => 'no-repeat', 'backgroundColor' => 'currentColor']
                    : [];
        }

        return [];
    }

    // Pre:  $value is a colour utility's value: [var(--fl-x)], a named colour, either with /<opacity>
    // Post: returns its CSS colour (opacity through color-mix in oklab, as Tailwind 4 does), or null
    private static function color(string $value): ?string
    {
        $opacity = null;
        if (preg_match('#^(.+)/(\d{1,3})$#D', $value, $m) === 1) {
            $value = $m[1];
            $opacity = (int) $m[2];
        }
        if (preg_match('/^\[var\((--fl-[a-z0-9-]+)\)\]$/D', $value, $m) === 1) {
            $color = "var({$m[1]})";
        } elseif (array_key_exists($value, self::NAMED_COLORS)) {
            $color = self::NAMED_COLORS[$value];
        } else {
            return null;
        }

        return $opacity === null || $color === 'transparent' ? $color : "color-mix(in oklab, {$color} {$opacity}%, transparent)";
    }

    // Pre:  none
    // Post: returns $value as an int when it is whole, else unchanged
    private static function number(float $value): int|float
    {
        return floor($value) === $value ? (int) $value : $value;
    }

    // Pre:  none
    // Post: returns $value when it is a map (or empty); throws naming $where otherwise
    private static function map(mixed $value, string $where): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new \UnexpectedValueException("{$where}: must be a map.");
        }

        return $value;
    }

    // Pre:  none
    // Post: returns normally when every key of $map is in $allowed; throws naming $where otherwise
    private static function checkKeys(array $map, array $allowed, string $where): void
    {
        $unknown = array_values(array_diff(array_map('strval', array_keys($map)), $allowed));
        if ($unknown !== []) {
            throw new \UnexpectedValueException("{$where}: unknown keys [" . implode(', ', $unknown) . '].');
        }
    }
}
