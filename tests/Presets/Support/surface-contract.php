<?php

use celo4ever\fieldslibrary\controls\KeyboardLooks;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;

require_once dirname(__DIR__, 2) . '/Manifest/support.php';

// The surfaces and corners standard as it reached the shipped presets (docs/specs/LAYOUT.md § Surfaces and corners,
// 2026-11-29): a shipped design change presets/install brings, which no upgrade makes. The tests that replay how a
// stored preset reaches today's shipped one apply it last.

const FL_SC_CARD = ['bgColor' => 'white', 'borderWidth' => 'thin', 'borderColor' => 'neutral-200', 'borderRadius' => 'lg', 'ground' => 'page'];

// Component => handle => node => [groups set at rest, groups removed]
const FL_SC_EDITS = [
    'button-style' => [
        'outline-dark' => ['button' => [['borderRadius' => 'full'], []]],
        'outline' => ['button' => [['borderRadius' => 'full'], []]],
        'solid-dark' => ['button' => [['borderRadius' => 'full'], []]],
        'solid' => ['button' => [['borderRadius' => 'full'], []]],
    ],
    'carousel' => ['minimal' => ['image' => [['borderRadius' => 'lg'], []]]],
    'content' => [
        'card' => ['grid' => [[], ['boxShadow']]],
        'image-left' => ['image' => [['borderRadius' => 'lg'], []]],
        'image-right' => ['image' => [['borderRadius' => 'lg'], []]],
    ],
    'countdown' => ['boxes' => [
        'daysUnit' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []],
        'hoursUnit' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []],
        'minutesUnit' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []],
        'secondsUnit' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []],
    ]],
    'cta' => [
        'media-left' => ['card' => [['bgColor' => 'white', 'ground' => 'page'], []], 'image' => [['borderRadius' => 'lg'], []]],
        'media-top' => ['card' => [['bgColor' => 'white', 'ground' => 'page'], []], 'image' => [['borderRadius' => 'lg'], []]],
        'text-center' => ['card' => [['bgColor' => 'white', 'ground' => 'page'], []], 'image' => [['borderRadius' => 'lg'], []]],
        'text-left' => ['card' => [['bgColor' => 'white', 'ground' => 'page'], []], 'image' => [['borderRadius' => 'lg'], []]],
    ],
    'entries' => [
        'blog-cards' => ['item' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'featured-grid' => ['item' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'portfolio-grid' => ['item' => [['borderRadius' => 'lg'], []]],
    ],
    'faqs' => [
        'accordion' => ['item' => [FL_SC_CARD, []]],
        'two-columns' => ['card' => [['borderRadius' => 'lg'], []]],
    ],
    'feature' => [
        'feature-grid' => ['item' => [['borderColor' => 'neutral-200'], []]],
        'illustrated-cards' => ['item' => [['borderColor' => 'neutral-200'], []], 'image' => [['borderRadius' => 'lg'], []]],
        'numbered-list' => ['item' => [FL_SC_CARD + ['paddingAll' => 'lg'], ['paddingBottom', 'borderWidthBottom']]],
    ],
    'footer' => [
        'newsletter-band' => ['formBox' => [['bgColor' => 'white', 'borderWidth' => 'thin', 'borderColor' => 'neutral-200', 'ground' => 'page'], []]],
        'newsletter-column' => ['formBox' => [['bgColor' => 'white', 'ground' => 'page'], []]],
    ],
    'nav' => [
        'links-center' => ['dropdownPanel' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'links-left' => ['dropdownPanel' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'links-right' => ['dropdownPanel' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'links-right-dark' => ['dropdownPanel' => [['borderRadius' => 'lg'], []]],
        'links-right-light' => ['dropdownPanel' => [['borderRadius' => 'lg'], []]],
    ],
    'pricing' => [
        'detailed' => ['card' => [['borderRadius' => 'lg'], []], 'featuredCard' => [['borderRadius' => 'lg'], []]],
        'featured' => ['card' => [['borderRadius' => 'lg'], []], 'featuredCard' => [['borderRadius' => 'lg'], []]],
        'monthly-yearly' => ['card' => [['borderRadius' => 'lg'], []], 'featuredCard' => [['borderRadius' => 'lg'], []]],
    ],
    'section' => ['popup-centered' => ['panel' => [['borderRadius' => 'lg', 'borderWidth' => 'thin', 'borderColor' => 'neutral-200', 'boxShadow' => 'lg'], []]]],
    'toc' => ['card' => ['nav' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []]]],
];

// The button style Secondary, which every button after the first takes in the CTA and Hero presets (decision 3)
const FL_SC_SECONDARY = '37497ec2-6f0e-43d0-b78e-70eadd088944';

// The visual review of 2026-11-30 (docs/internal/roadmap/QA-2026-11-30.md) and its decision 3: shipped design fixes of the same
// kind. A map value replaces its group whole; 'ref' among the removed takes the node's style reference away; a null
// node goes; a node's 'stateRefs' key sets its stateRefs.
const FL_SC_REVIEW = [
    'brands' => ['row' => ['wrapper' => [['gap' => 'lg'], []], 'item' => [['imageWidth' => ['base' => '32', 'md' => '44']], []]]],
    'feature' => ['split-showcase' => ['imageCol' => [['containerDisplay' => 'grid'], []]]],
    'nav' => [
        'links-center' => [
            'link' => [['textColor' => ['hover' => 'neutral-500/80'], 'transition' => 'default'], ['ref']],
            'dropdown' => [[], ['ref']],
            'dropdownHeaderLink' => null,
        ],
        'links-right-dark' => ['barTop' => [['bgColor' => 'white'], []], 'barMiddle' => [['bgColor' => 'white'], []], 'barBottom' => [['bgColor' => 'white'], []]],
    ],
    'cta' => [
        'media-left' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]]],
        'media-top' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]]],
        'text-center' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]]],
        'text-left' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]]],
    ],
    'hero' => [
        'centered' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]], 'buttonsRow' => [[], ['alignItems']]],
        'full-screen' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]], 'buttonsRow' => [[], ['alignItems']]],
    ],
];

// The image frames of 2026-12-11 (CHANGELOG, Split Showcase and Featured + Grid frame their image at 3:2): a box that
// declared only a minimum height took its file's height, which no image size could bound. A shipped design change of
// the same kind.
const FL_SC_FRAMES = [
    'entries' => ['featured-grid' => ['featuredImageCol' => [[
        'imageWidth' => 'full',
        'aspectRatio' => ['base' => '18/12', 'md' => 'auto'],
        'maxHeight' => ['md' => '640px'],
    ], []]]],
    'feature' => ['split-showcase' => ['imageCol' => [['aspectRatio' => '18/12'], []]]],
];

// The carousels' row of dots lets a click through, only its dots taking one (1.12.0, CHANGELOG): the row spans the
// carousel's width on the controls' layer, over the Hero carousel's rotation control and its slide in Full screen. A
// shipped design change of the same kind.
const FL_SC_DOTS_ROW = ['controls.dots' => [['pointerEvents' => 'none'], []], 'controls.dotButton' => [['pointerEvents' => 'auto'], []]];
const FL_SC_DOTS = [
    'carousel' => ['film-strip' => FL_SC_DOTS_ROW, 'hero-slide' => FL_SC_DOTS_ROW, 'minimal' => FL_SC_DOTS_ROW, 'standard' => FL_SC_DOTS_ROW],
    'hero-carousel' => ['cinematic' => FL_SC_DOTS_ROW, 'full-screen' => FL_SC_DOTS_ROW],
];

// Balanced headings (2026-12-14, the motion layer's base level): every heading node, its manifest tag h1 to h4, sets
// Line balance › Balance at rest. A shipped design change of the same kind.
const FL_SC_HEADINGS = ['h1', 'h2', 'h3', 'h4'];

// The motion standard's state rows (its part 2): each role's transition, its Brand duration and curve, and its duration
// while closing where it closes faster.
const FL_SC_TIMING_ROLES = [
    // a hover, focus or press look: a button, a link, a control, a box's own hover
    'hover' => ['fast', 'brand-out', null],
    // a card's picture on the card's hover
    'picture' => ['base', 'brand-out', null],
    // what opens in place and turns back: the FAQ's answer, a chevron, the menu button's bars
    'disclosure' => ['base', 'brand-in-out', null],
    // a tab's indicator, its active look, and the billing switch's, which moves between two places
    'tab' => ['base', 'brand-in-out', null],
    // a tab panel fading in
    'panel' => ['base', 'brand-out', null],
    // a popup opening, and closing faster
    'dialog' => ['base', 'brand-out', 'fast'],
    // the header: its hide on scroll, its menu panel, the sticky bar's shadow
    'header' => ['base', 'brand-out', null],
];

// Every shipped node that transitions, by its role (2026-12-15, the motion standard's numbers): component => node => role.
const FL_SC_TIMING = [
    'brands' => ['marquee.pause' => 'hover'],
    'button-style' => ['button' => 'hover'],
    'content' => ['image.animation.pause' => 'hover'],
    'countdown' => ['countdown.pause' => 'hover'],
    'cta' => ['image.animation.pause' => 'hover'],
    'entries' => ['image' => 'picture'],
    'faqs' => ['answerWrap' => 'disclosure', 'item' => 'hover'],
    'feature' => ['image.animation.pause' => 'hover'],
    'footer' => ['columnList.link' => 'hover', 'privacyNav.link' => 'hover', 'socialIcon' => 'hover'],
    'hero' => ['image.animation.pause' => 'hover'],
    'link-style' => ['link' => 'hover'],
    'nav' => [
        'barTop' => 'disclosure', 'barMiddle' => 'disclosure', 'barBottom' => 'disclosure', 'dropdownChevron' => 'disclosure',
        'mobileDropdownChevron' => 'disclosure', 'dropdown' => 'hover', 'dropdownHeaderLink' => 'hover', 'dropdownLink' => 'hover',
        'link' => 'hover', 'dropdownPanel' => 'header', 'nav' => 'header',
    ],
    'pricing' => ['switchButton' => 'tab'],
    'section' => ['close' => 'hover', 'panel' => 'dialog', 'popup' => 'dialog', 'section' => 'header'],
    'tabs' => ['headerButton' => 'tab', 'headerIcon' => 'disclosure', 'media.animation.pause' => 'hover', 'panel' => 'panel', 'tab' => 'tab'],
    'testimonials' => ['marquee.pause' => 'hover'],
    'timeline' => ['media.animation.pause' => 'hover'],
    'toc' => ['link' => 'hover'],
];

// Pre:  $settings are a preset's settings; $handle its current shipped handle
// Post: returns them with the standard's, the review's, the frames' and the dots' edits for that preset: each group set at rest
//       (another breakpoint's or state's value kept, unless the value is a map), each removed group or reference gone;
//       then with the focus ring, the hover looks' keyboard twins and the press (fl_sc_focus()), the balanced
//       headings (fl_sc_balance()) and the transitions' Brand timing (fl_sc_timing())
function fl_sc_apply(string $component, string $handle, array $settings): array
{
    foreach ([FL_SC_EDITS, FL_SC_REVIEW, FL_SC_FRAMES, FL_SC_DOTS] as $edits) {
        foreach ($edits[$component][$handle] ?? [] as $node => $edit) {
            if ($edit === null) {
                unset($settings['nodes'][$node]);
                continue;
            }
            [$set, $remove] = $edit;
            if (isset($edit[2])) {
                $settings['nodes'][$node]['stateRefs'] = $edit[2];
            }
            $style = $settings['nodes'][$node]['style'] ?? [];
            foreach ($set as $group => $value) {
                $style[$group] = is_array($value) ? $value : (is_array($style[$group] ?? null) ? ['base' => $value] + $style[$group] : $value);
            }
            foreach ($remove as $group) {
                if ($group === 'ref') {
                    unset($settings['nodes'][$node]['ref']);
                } else {
                    unset($style[$group]);
                }
            }
            $settings['nodes'][$node]['style'] = $style;
        }
    }

    return fl_sc_timing($component, $handle, fl_sc_balance($component, $handle, fl_sc_focus($component, $handle, $settings)));
}

// Pre:  $settings are a preset's settings
// Post: returns them with every node that transitions (its Transition or Duration set) on Only what changes (auto) at
//       its role's Brand duration and curve (FL_SC_TIMING), a dialog closing at its own; throws for a node that
//       transitions with no role, so a new one is placed in the standard's rows
function fl_sc_timing(string $component, string $handle, array $settings): array
{
    foreach ($settings['nodes'] ?? [] as $id => $node) {
        $style = $node['style'] ?? [];
        if (!isset($style['transition']) && !isset($style['transitionDuration'])) {
            continue;
        }
        $role = FL_SC_TIMING[$component][$id] ?? throw new LogicException("{$component}/{$handle}.{$id} transitions with no timing role.");
        [$duration, $ease, $closed] = FL_SC_TIMING_ROLES[$role];
        $style['transition'] = 'auto';
        $style['transitionDuration'] = $closed === null ? $duration : ['base' => $duration, 'closed' => $closed];
        $style['transitionEase'] = $ease;
        $settings['nodes'][$id]['style'] = $style;
    }

    return $settings;
}

// Pre:  $component and $handle name a shipped preset file
// Post: returns that file's variant
function fl_sc_variant(string $component, string $handle): string
{
    $file = dirname(__DIR__, 3) . "/src/components/{$component}/presets/{$handle}.json";

    return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['variant'];
}

// Pre:  $settings are a preset's settings; $handle its current shipped handle
// Post: returns them with Line balance › Balance at rest on every heading node of the shipped preset's variant (its
//       other breakpoints' values kept)
function fl_sc_balance(string $component, string $handle, array $settings): array
{
    foreach (fl_mf_library()->get($component)->nodes(fl_sc_variant($component, $handle)) as $node) {
        if (in_array($node['tag'], FL_SC_HEADINGS, true)) {
            $current = $settings['nodes'][$node['id']]['style']['textBalance'] ?? null;
            $settings['nodes'][$node['id']]['style']['textBalance'] = is_array($current) ? fl_sc_state($current, 'base', 'balance') : 'balance';
        }
    }

    return $settings;
}

// Press and keyboard focus (2026-12-14, the motion standard's press and focus, WCAG 2.4.7; each hover look's keyboard
// twin 2026-12-15): a shipped design change of the same kind, whose rule is KeyboardLooks, the one a Figma import takes.
// Pre:  $settings are a preset's settings; $handle its current shipped handle
// Post: returns them with KeyboardLooks::apply() on each node of the shipped preset's variant, told what the manifest
//       says the node is: focusable, holding a focusable node, inside a scroller (overflow auto or scroll at some
//       breakpoint, its own or an ancestor's) or a dialog, dressed by a style preset (picked or by default), a form
//       option, or a button style's button; and, where its ring is outside and the node fills a rounded box with no
//       radius or margin of its own, the box's corners (fl_sc_corners())
function fl_sc_focus(string $component, string $handle, array $settings): array
{
    $variant = fl_sc_variant($component, $handle);
    $registry = fl_mf_registry();
    $definition = fl_mf_library()->get($component);
    $scrolled = fl_sc_scrolled($definition->toArray()['variants'][$variant]['nodes'], $settings, false);
    $nodes = $definition->nodes($variant);
    $focusables = array_filter($nodes, fn (array $node): bool => Registry::takesControlState('focus', (string) $node['profile'], (string) $node['tag'], (bool) ($node['focusable'] ?? false)));
    $holders = [];
    foreach ($focusables as $node) {
        for ($parent = $node['parent']; $parent !== null; $parent = $definition->node($variant, $parent)['parent'] ?? null) {
            $holders[$parent] = true;
        }
    }
    foreach ($nodes as $index => $node) {
        $id = $node['id'];
        $own = $settings['nodes'][$id] ?? [];
        $style = $own['style'] ?? [];
        $focusable = isset($focusables[$index]);
        $inside = isset($scrolled[$id]) || fl_sc_scrolls($style) || $node['tag'] === 'dialog';
        $styled = ($node['styleRef'] ?? []) !== [] && (isset($own['ref']) || ($node['defaultStyle'] ?? false));
        [$style, $refs] = KeyboardLooks::apply($registry, $style, $own['stateRefs'] ?? [], [
            'focusable' => $focusable,
            'holder' => isset($holders[$id]),
            'inside' => $inside,
            'styled' => $styled,
            'option' => Registry::takesControlState('optionFocus', (string) $node['profile'], (string) $node['tag']),
            'press' => $component === 'button-style' && $id === 'button',
            // An element with no margin of its own, outside a scroller, fills the box around it that sets no padding.
            'corners' => $focusable && !$inside && fl_sc_sets($style, 'margin') === [] ? fl_sc_corners($definition, $variant, $settings, $node['parent']) : [],
        ]);
        if ($style !== []) {
            $settings['nodes'][$id]['style'] = $style;
        }
        if ($refs !== []) {
            $settings['nodes'][$id]['stateRefs'] = $refs;
        }
    }

    return $settings;
}

// Pre:  $style is a node's style map; $prefix is padding, margin or borderRadius
// Post: returns its groups of that kind that hold a value other than none or 0 at some breakpoint or state
function fl_sc_sets(array $style, string $prefix): array
{
    return array_filter($style, fn (mixed $value, string $group): bool => str_starts_with($group, $prefix) && array_diff((array) $value, ['none', '0']) !== [], ARRAY_FILTER_USE_BOTH);
}

// Pre:  $parent is the parent of a node of $variant (null at the root); $settings a preset's settings for it
// Post: returns the radius groups of the nearest box around the node that has one, when that box sets no padding and
//       no box between sets padding or margin; else []
function fl_sc_corners(ComponentDefinition $definition, string $variant, array $settings, ?string $parent): array
{
    for (; $parent !== null; $parent = $definition->node($variant, $parent)['parent'] ?? null) {
        $around = $settings['nodes'][$parent]['style'] ?? [];
        if (fl_sc_sets($around, 'borderRadius') !== []) {
            return fl_sc_sets($around, 'padding') === [] ? fl_sc_sets($around, 'borderRadius') : [];
        }
        if (fl_sc_sets($around, 'padding') !== [] || fl_sc_sets($around, 'margin') !== []) {
            return [];
        }
    }

    return [];
}

// Pre:  $nodes is a manifest variant's node tree; $settings a preset's settings for it
// Post: returns the ids of the nodes an ancestor of which scrolls in $settings (overflow auto or scroll at some
//       breakpoint), as keys; $inside says whether $nodes are themselves within one
function fl_sc_scrolled(array $nodes, array $settings, bool $inside): array
{
    $ids = [];
    foreach ($nodes as $node) {
        if ($inside) {
            $ids[$node['id']] = true;
        }
        $ids += fl_sc_scrolled($node['children'] ?? [], $settings, $inside || fl_sc_scrolls($settings['nodes'][$node['id']]['style'] ?? []));
    }

    return $ids;
}

// Pre:  $style is a node's style map
// Post: returns whether it scrolls (overflow auto or scroll at some breakpoint)
function fl_sc_scrolls(array $style): bool
{
    foreach (['overflow', 'overflowX', 'overflowY'] as $group) {
        if (array_intersect((array) ($style[$group] ?? []), ['auto', 'scroll']) !== []) {
            return true;
        }
    }

    return false;
}

// Pre:  $current is a group's stored value or null; $key a state key
// Post: returns it as a map (a value at rest under 'base') with $key set to $value, in place when it was set
function fl_sc_state(mixed $current, string $key, string $value): array
{
    $map = is_array($current) ? $current : ($current === null ? [] : ['base' => $current]);
    $map[$key] = $value;

    return $map;
}
