<?php

use celo4ever\fieldslibrary\presets\ShippedPresets;

require_once __DIR__ . '/Support/surface-contract.php';
require_once __DIR__ . '/Support/motion-roles.php';

// The surfaces and corners of the shipped presets (docs/specs/LAYOUT.md § Surfaces and corners): one card, one floating
// panel, one featured plan, pictures and fields at the Brand's corners, every button and badge a pill.

// Component => the nodes that are cards (a card, a panel, a list's box), each checked where a preset gives it a surface
const FL_SC_CARDS = [
    'brands' => ['item'],
    'content' => ['grid'],
    'countdown' => ['daysUnit', 'hoursUnit', 'minutesUnit', 'secondsUnit'],
    'cta' => ['card'],
    'entries' => ['item', 'featuredWrapper'],
    'faqs' => ['card', 'item'],
    'feature' => ['item'],
    'footer' => ['formBox'],
    'pricing' => ['card', 'featuredCard'],
    'testimonials-card' => ['card'],
    'toc' => ['nav'],
];

// Component => the panels that float over the page
const FL_SC_FLOATING = ['nav' => ['dropdownPanel'], 'section' => ['panel']];

// Component => the nodes that are pictures or videos, checked wherever they show
const FL_SC_MEDIA = [
    'carousel' => ['image'], 'content' => ['image'], 'cta' => ['image'], 'entries' => ['image', 'featuredImage'], 'feature' => ['image'],
    'hero' => ['image'], 'tabs' => ['media'], 'timeline' => ['media'],
];

// Component => media node => the card that may clip it: a picture that fills its card to the card's edge takes no
// corners of its own where that card clips its content (overflow hidden) at the card's corners
const FL_SC_CLIPS = ['content' => ['image' => 'grid'], 'entries' => ['image' => 'item', 'featuredImage' => 'featuredWrapper'], 'feature' => ['image' => 'imageCol']];

// 'component/handle/node' of the lists drawn in boxes (owner, 2026-11-29: a list of rows is a list of boxes)
const FL_SC_BOXES = ['faqs/accordion/item', 'faqs/two-columns/card', 'feature/numbered-list/item'];

// Component => the nodes that are pills: a button style, a badge
const FL_SC_PILLS = ['button-style' => ['button'], 'pricing' => ['badge', 'featuredBadge', 'planBadge', 'featuredPlanBadge']];

// 'component/handle/node' => why it is a declared exception (LAYOUT.md § Surfaces and corners)
const FL_SC_EXCEPTIONS = [
    'testimonials-card/dark/card' => 'named look: its fill',
    'testimonials-card/gradient/card' => 'named look: its fill',
    'entries/portfolio-grid/item' => 'named look: its fill',
    'entries/featured-grid/featuredWrapper' => 'named look: its fill',
    'pricing/detailed/featuredCard' => 'named look: its fill',
    'feature/feature-grid/image' => 'a picture the size of an icon',
    'feature/feature-row/image' => 'a picture the size of an icon',
    'carousel/hero-slide/image' => 'edge to edge',
    'section/popup-side/panel' => 'edge to edge',
    'section/popup-full/panel' => 'edge to edge',
];

// Pre:  $value is a style group's value
// Post: returns its value at rest: the base breakpoint's, or the value itself when it is not responsive
function fl_sc_rest(mixed $value): mixed
{
    return is_array($value) ? ($value['base'] ?? null) : $value;
}

// Pre:  $style is a node's style groups
// Post: returns whether the node draws a surface at rest: a fill, a border round it or a shadow; a border on one side
//       is a line, as type draws it, not a surface
function fl_sc_surfaced(array $style): bool
{
    foreach (['bgColor', 'borderWidth', 'borderWidthX', 'borderWidthY', 'boxShadow', 'stroke'] as $group) {
        if (!in_array(fl_sc_rest($style[$group] ?? null), [null, 'none', 'transparent'], true)) {
            return true;
        }
    }

    return false;
}

// Pre:  $style is a node's style groups; $kind is 'card', 'floating' or 'featured'; $fill whether it is a declared
//       named look, which keeps its fill and its border and takes the corners
// Post: returns the ways it differs from the role's surface at rest, [] when it meets it
function fl_sc_card_problems(array $style, string $kind, bool $fill): array
{
    $expected = $fill ? ['borderRadius' => 'lg'] : ['borderRadius' => 'lg', 'borderWidth' => 'thin', 'borderColor' => 'neutral-200', 'bgColor' => 'white', 'boxShadow' => null];
    if ($kind === 'floating') {
        $expected['boxShadow'] = 'lg';
    }
    if ($kind === 'featured') {
        $expected = ['boxShadow' => 'lg'] + ($fill ? [] : ['borderWidth' => 'medium', 'borderColor' => 'ink-accent']) + $expected;
    }
    $problems = [];
    foreach ($expected as $group => $value) {
        $actual = fl_sc_rest($style[$group] ?? null);
        if ($actual !== $value) {
            $problems[] = "{$group} " . json_encode($actual) . ' instead of ' . json_encode($value);
        }
    }
    foreach (['borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft'] as $corner) {
        if (isset($style[$corner])) {
            $problems[] = "{$corner} set";
        }
    }

    return $problems;
}

// Pre:  none
// Post: returns 'component/handle/node' => its problems, for every shipped preset's role node that breaks the standard
function fl_sc_breaches(): array
{
    $breaches = [];
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        $component = $entry['component'];
        $nodes = $entry['settings']['nodes'] ?? [];
        $style = static fn (string $id): array => $nodes[$id]['style'] ?? [];
        $key = static fn (string $id): string => "{$component}/{$entry['handle']}/{$id}";
        $exception = static fn (string $id): ?string => FL_SC_EXCEPTIONS[$key($id)] ?? null;
        foreach (FL_SC_CARDS[$component] ?? [] as $id) {
            if (fl_sc_surfaced($style($id)) || in_array($key($id), FL_SC_BOXES, true)) {
                $kind = $id === 'featuredCard' ? 'featured' : 'card';
                $problems = fl_sc_card_problems($style($id), $kind, $exception($id) !== null);
                if ($problems !== []) {
                    $breaches[$key($id)] = $problems;
                }
            }
        }
        foreach (FL_SC_FLOATING[$component] ?? [] as $id) {
            if (isset($nodes[$id]) && $exception($id) === null && ($problems = fl_sc_card_problems($style($id), 'floating', false)) !== []) {
                $breaches[$key($id)] = $problems;
            }
        }
        foreach (FL_SC_MEDIA[$component] ?? [] as $id) {
            $radius = fl_sc_rest($style($id)['borderRadius'] ?? null);
            $clip = $style(FL_SC_CLIPS[$component][$id] ?? '');
            $clipped = fl_sc_rest($clip['overflow'] ?? null) === 'hidden' && fl_sc_rest($clip['borderRadius'] ?? null) === 'lg';
            if (isset($nodes[$id]) && $exception($id) === null && !$clipped && !in_array($radius, ['lg', 'inherit'], true)) {
                $breaches[$key($id)] = ['borderRadius ' . json_encode($radius) . ' instead of "lg" or "inherit"'];
            }
        }
        foreach (['form.input', 'form.select', 'form.textarea'] as $id) {
            $radius = fl_sc_rest($style($id)['borderRadius'] ?? null);
            if (isset($nodes[$id]) && $radius !== 'md') {
                $breaches[$key($id)] = ['borderRadius ' . json_encode($radius) . ' instead of "md"'];
            }
        }
        foreach ([...(FL_SC_PILLS[$component] ?? []), 'heading.chip'] as $id) {
            if (fl_sc_surfaced($style($id)) && ($radius = fl_sc_rest($style($id)['borderRadius'] ?? null)) !== 'full') {
                $breaches[$key($id)] = ['borderRadius ' . json_encode($radius) . ' instead of "full"'];
            }
        }
    }

    return $breaches;
}

it('draws every card, floating panel, picture, field, button and badge of the shipped presets by the standard', function () {
    expect(fl_sc_breaches())->toBe([]);
});

it('names only exceptions of shipped presets that exist', function () {
    $nodes = [];
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        foreach (array_keys($entry['settings']['nodes'] ?? []) as $id) {
            $nodes["{$entry['component']}/{$entry['handle']}/{$id}"] = true;
        }
    }

    expect(array_diff(array_keys(FL_SC_EXCEPTIONS), array_keys($nodes)))->toBe([]);
});

// Pre:  none
// Post: returns $value with every map's keys sorted, recursively
function fl_sc_sorted(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }
    if (!array_is_list($value)) {
        ksort($value);
    }

    return array_map('fl_sc_sorted', $value);
}

it('replays the standard as the upgrade tests apply it, which changes no shipped preset', function () {
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        $settings = $entry['settings'];
        // The motion system's roles came after the standard, which rebuilds a node it removed without them.
        $replayed = fl_roles_apply($entry['component'], $entry['variant'], fl_sc_apply($entry['component'], $entry['handle'], $settings));
        expect(fl_sc_sorted($replayed))->toBe(fl_sc_sorted($settings), "{$entry['component']}/{$entry['handle']}");
    }
});
