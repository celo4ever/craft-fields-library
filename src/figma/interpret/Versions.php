<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * Which variants of a component are what (docs/figma/DESIGN-CONTRACT.md C1, C9, C10, C12; CONTRACTS.md §3): the
 * variant properties that are roles, by their names (a Breakpoint names the versions, a State the states, an Active
 * the tabs; every other property is a style, whose options are presets), the breakpoint each version option names,
 * and the variants that are a component's versions and their hover variants. Interpret, the validator, Extract,
 * map.json's style keys and the style presets' builder read variants through it, so they agree on every component.
 * Pure.
 *
 * @internal
 */
final class Versions
{
    // A variant property that names the versions of a component (docs/internal/figma/PLAN.md D7).
    public const BREAKPOINT_PROPERTY = '/^(breakpoint|device|viewport|screen)$/i';

    // A variant property that names a component's states, and its option for the hover state (C9).
    public const STATE_PROPERTY = '/^(state|interaction)$/i';

    public const HOVER_OPTION = '/^hover(ed)?$/i';

    // A variant property whose options are a tabs component's tabs (docs/figma/J6-TABS.md T1).
    public const TABS_PROPERTY = '/^(active|tab)$/i';

    // The variant property of a menu on phones (DESIGN-CONTRACT C16): Closed, then Open.
    public const MENU_PROPERTY = '/^menu$/i';

    // The variant property of a header that scrolls (DESIGN-CONTRACT C19): Top, then Scrolled.
    public const SCROLL_PROPERTY = '/^scroll$/i';

    // Version option (lower case) => registry breakpoint.
    public const VERSION_BREAKPOINTS = [
        'mobile' => 'base', 'phone' => 'base', 'tablet' => 'md', 'ipad' => 'md',
        'desktop' => 'lg', 'laptop' => 'lg', 'wide' => 'xl', 'large' => 'xl',
    ];

    // The registry's breakpoints, narrowest first: the keys of every per-breakpoint map of the artifacts.
    public const BREAKPOINT_ORDER = ['base', 'sm', 'md', 'lg', 'xl'];

    // A component's only version at least this wide is a tablet or desktop design: it needs a Mobile version (the
    // owner's decision, 2026-10-19). A narrower one is mobile-first and applies at every width.
    public const MOBILE_WIDTH = 768;

    // Version option (lower case) => registry breakpoint: VERSION_BREAKPOINTS with map.json's 'versions' over it.
    private readonly array $names;

    // Pre:  $versions maps a design system's version option names to registry breakpoints (map.json's 'versions',
    //       D7), or [] for VERSION_BREAKPOINTS alone
    // Post: the version options are read through them, case-insensitively and before VERSION_BREAKPOINTS; a
    //       breakpoint the registry lacks is left out
    public function __construct(array $versions = [])
    {
        $known = array_filter($versions, static fn (mixed $bp): bool => in_array($bp, self::BREAKPOINT_ORDER, true));
        $this->names = array_change_key_case($known, CASE_LOWER) + self::VERSION_BREAKPOINTS;
    }

    // Pre:  none
    // Post: returns the breakpoint the version option $option names, or null
    public function breakpointOf(string $option): ?string
    {
        return $this->names[strtolower($option)] ?? null;
    }

    // Pre:  $options are a component's Breakpoint options
    // Post: returns option (lower case) => breakpoint for the options that name one, with a Desktop beside a Laptop
    //       on the same breakpoint moved to xl: the Laptop then serves 1024–1279 and the Desktop applies from 1280
    //       (DESIGN-CONTRACT §5.1)
    public function breakpointsFor(array $options): array
    {
        $map = [];
        foreach ($options as $option) {
            $bp = $this->breakpointOf((string) $option);
            if ($bp !== null) {
                $map[strtolower((string) $option)] = $bp;
            }
        }
        if (isset($map['desktop'], $map['laptop']) && $map['desktop'] === $map['laptop'] && $map['desktop'] !== 'xl') {
            $map['desktop'] = 'xl';
        }

        return $map;
    }

    // Pre:  $properties are a snapshot root's variant properties (property => options)
    // Post: returns {breakpoint, state, tabs, menu, scroll}: the first property named as BREAKPOINT_PROPERTY,
    //       STATE_PROPERTY, TABS_PROPERTY, MENU_PROPERTY and SCROLL_PROPERTY, each null when there is none. A role is its name: a State without a
    //       Hover option still names states (the hover is hoverOption()'s), and an Active of one option still names
    //       tabs
    public static function roles(array $properties): array
    {
        $roles = ['breakpoint' => null, 'state' => null, 'tabs' => null, 'menu' => null, 'scroll' => null];
        foreach (array_keys($properties) as $property) {
            $role = self::roleOf((string) $property);
            if ($role !== null && $roles[$role] === null) {
                $roles[$role] = (string) $property;
            }
        }

        return $roles;
    }

    // Pre:  none
    // Post: returns whether the variant property $name is a role (roles()): every other property is a style
    //       property, and together they name a preset (C10)
    public static function isRole(string $name): bool
    {
        return self::roleOf($name) !== null;
    }

    // Pre:  as roles()
    // Post: returns the style properties, property => options: every one that is no role
    public static function styleProperties(array $properties): array
    {
        return array_filter($properties, static fn (string|int $property): bool => !self::isRole((string) $property), ARRAY_FILTER_USE_KEY);
    }

    // Pre:  $options are a state property's options
    // Post: returns its hover option (HOVER_OPTION), the first one, or null when it has none
    public static function hoverOption(array $options): ?string
    {
        foreach ($options as $option) {
            if (self::isHover((string) $option)) {
                return (string) $option;
            }
        }

        return null;
    }

    // Pre:  $option is a state property's option
    // Post: returns whether it is the hover state
    public static function isHover(string $option): bool
    {
        return preg_match(self::HOVER_OPTION, $option) === 1;
    }

    // Pre:  $byBreakpoint is keyed by registry breakpoints
    // Post: returns it in BREAKPOINT_ORDER
    public static function sorted(array $byBreakpoint): array
    {
        uksort($byBreakpoint, static fn (string $a, string $b): int => array_search($a, self::BREAKPOINT_ORDER, true) <=> array_search($b, self::BREAKPOINT_ORDER, true));

        return $byBreakpoint;
    }

    // Pre:  $snapshot is a figma-snapshot@1 document; $style is a style combination ({<property>: option}), [] for
    //       the default one (every style property at its first option)
    // Post: returns {property, versions, options, hovers, fallback, unknown, ignored}, each map in BREAKPOINT_ORDER:
    //       - property: the breakpoint property, or null;
    //       - versions: breakpoint => the first variant at that breakpoint's option, with the style properties as
    //         $style says and every other property at its first option (without a breakpoint property, that
    //         variant alone at base; none when no variant matches);
    //       - options: breakpoint => the option the version has;
    //       - hovers: breakpoint => the variant that is the hover of that breakpoint's version: the same
    //         properties, the state property at its hover option;
    //       - fallback: the variant that stands for the component when no version is found: the first variant
    //         at those properties whatever its breakpoint option, else the first variant;
    //       - unknown: the breakpoint options of those variants that name no breakpoint, in variant order, once each;
    //       - ignored: the names of the variants at a state that is neither the state's first option nor its hover;
    //       - duplicates: option => [breakpoint, the option read there] for an option whose breakpoint another took
    public function select(array $snapshot, array $style = []): array
    {
        $properties = $snapshot['root']['properties'];
        ['breakpoint' => $property, 'state' => $state] = self::roles($properties);
        $defaults = array_replace(array_map(static fn (array $options): ?string => $options[0] ?? null, $properties), array_intersect_key($style, $properties));
        unset($defaults[(string) $property]);
        $hover = $state === null ? null : self::hoverOption($properties[$state]);
        $hoverDefaults = $hover === null ? null : array_replace($defaults, [$state => $hover]);
        $breakpoints = $this->breakpointsFor($property === null ? [] : $properties[$property]);
        $versions = [];
        $options = [];
        $hovers = [];
        $unknown = [];
        $duplicates = [];
        $fallback = null;
        foreach ($snapshot['variants'] as $variant) {
            $isHover = $hoverDefaults !== null && array_intersect_assoc($hoverDefaults, $variant['properties']) === $hoverDefaults;
            if (!$isHover && array_intersect_assoc($defaults, $variant['properties']) !== $defaults) {
                continue;
            }
            $fallback ??= $isHover ? null : $variant;
            $option = $property === null ? null : (string) ($variant['properties'][$property] ?? '');
            $bp = $option === null ? 'base' : ($breakpoints[strtolower($option)] ?? null);
            if ($bp === null) {
                if (!$isHover && !in_array($option, $unknown, true)) {
                    $unknown[] = $option;
                }
                continue;
            }
            if ($isHover) {
                $hovers[$bp] ??= $variant;
            } elseif (!isset($versions[$bp])) {
                $versions[$bp] = $variant;
                if ($option !== null) {
                    $options[$bp] = $option;
                }
            } elseif ($option !== null && $option !== ($options[$bp] ?? null)) {
                $duplicates[$option] = [$bp, $options[$bp] ?? ''];
            }
        }
        $states = $state === null ? null : [$properties[$state][0] ?? null, $hover];
        $ignored = $states === null ? [] : array_column(array_filter($snapshot['variants'], static fn (array $v): bool => !in_array($v['properties'][$state] ?? null, $states, true)), 'name');

        return ['property' => $property, 'versions' => self::sorted($versions), 'options' => self::sorted($options), 'hovers' => self::sorted($hovers), 'fallback' => $fallback ?? $snapshot['variants'][0] ?? null, 'unknown' => $unknown, 'ignored' => $ignored, 'duplicates' => $duplicates];
    }

    // Pre:  $snapshot is a figma-snapshot@1 document with at least one variant; $style as select(); $issues records
    //       what the choice reports, or null to record nothing (a tab's other options)
    // Post: returns [versions, hovers], Interpret's versions of select(): breakpoint => variant, in breakpoint order,
    //       else the fallback variant at base; and breakpoint => the variant that is that version's hover. A
    //       breakpoint property without a Mobile has its narrowest version stand in for it, with the error
    //       interpret.versions.no_mobile, as has a single version MOBILE_WIDTH wide or more; an option that names no
    //       breakpoint is a warning, and the variants no version, hover or preset imports (other states) an info
    public function choose(array $snapshot, array $style, ?Issues $issues): array
    {
        $issues ??= new Issues();
        $selection = $this->select($snapshot, $style);
        $property = $selection['property'];
        ['versions' => $versions, 'hovers' => $hovers] = $selection;
        foreach ($selection['duplicates'] as $option => [$bp, $kept]) {
            $issues->add('interpret.versions.ambiguous', Issues::WARNING, null, "The {$property} options “{$kept}” and “{$option}” name one breakpoint ({$bp}): “{$kept}” is read, and “{$option}”'s variants are left out.", ['option' => (string) $option, 'breakpoint' => $bp, 'read' => $kept]);
        }
        $roles = self::roles($snapshot['root']['properties']);
        foreach (array_keys($snapshot['root']['properties']) as $name) {
            $role = self::roleOf((string) $name);
            if ($role !== null && $roles[$role] !== (string) $name) {
                $issues->add('interpret.versions.ambiguous', Issues::WARNING, null, "The properties “{$roles[$role]}” and “{$name}” both name the {$role}: “{$roles[$role]}” is read, and “{$name}” is left at its first option.", ['property' => (string) $name, 'role' => $role, 'read' => $roles[$role]]);
            }
        }
        foreach ($selection['unknown'] as $option) {
            $issues->add('interpret.versions.unknown', Issues::WARNING, null, "The {$property} option “{$option}” names no breakpoint (Mobile, Tablet, Laptop, Desktop, Wide, or map.json's versions): its variant is left out.", ['option' => $option]);
        }
        if ($versions === []) {
            $versions['base'] = $selection['fallback'];
        }
        if (!isset($versions['base'])) {
            $first = (string) array_key_first($versions);
            $issues->add('interpret.versions.no_mobile', Issues::ERROR, null, "There is no Mobile version: add one in Figma ({$property} = Mobile), so phones get a layout of their own. The {$first} version stands in for it in this plan.", ['breakpoint' => $first]);
            $versions = self::sorted(['base' => $versions[$first]] + array_diff_key($versions, [$first => true]));
            if (isset($hovers[$first])) {
                $hovers = ['base' => $hovers[$first]] + array_diff_key($hovers, [$first => true]);
            }
        }
        $width = (float) ($versions['base']['tree']['absoluteBoundingBox']['width'] ?? 0);
        if ($property === null && $width >= self::MOBILE_WIDTH) {
            $issues->add('interpret.versions.no_mobile', Issues::ERROR, null, sprintf('The component has one version, %d px wide: add a Mobile version in Figma (a Breakpoint property, Mobile and Desktop), so phones get a layout of their own.', round($width)), ['width' => $width]);
        }
        $hovers = self::sorted(array_intersect_key($hovers, $versions));
        if ($selection['ignored'] !== []) {
            $issues->add('interpret.variants.ignored', Issues::INFO, null, 'Variants left out: a state is imported only at its first option and its Hover (C9): ' . implode(', ', $selection['ignored']) . '.', ['variants' => $selection['ignored']]);
        }

        return [$versions, $hovers];
    }

    // Pre:  none
    // Post: returns the role a variant property named $name has ('breakpoint', 'state' or 'tabs'), or null
    private static function roleOf(string $name): ?string
    {
        return match (true) {
            preg_match(self::BREAKPOINT_PROPERTY, $name) === 1 => 'breakpoint',
            preg_match(self::STATE_PROPERTY, $name) === 1 => 'state',
            preg_match(self::TABS_PROPERTY, $name) === 1 => 'tabs',
            preg_match(self::MENU_PROPERTY, $name) === 1 => 'menu',
            preg_match(self::SCROLL_PROPERTY, $name) === 1 => 'scroll',
            default => null,
        };
    }
}
