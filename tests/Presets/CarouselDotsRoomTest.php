<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once __DIR__ . '/Support/room.php';

// A carousel keeps its row of dots inside its own block (docs/specs/CAROUSEL.md). A row placed below the slides
// (top-full) hangs from its containing block, the nearest ancestor that positions or transforms it; a Section that
// follows the block paints and takes clicks above anything that hangs past the block's box, since each Section closes
// its own stacking context. So where the row is drawn below the slides, the bottom padding of the nodes between that
// containing block and the carousel's root reaches past the row: its top margin, the height of a dot's target and its
// focus ring. The containing block's own padding lies above the row and does not count. The room holds one row of dots:
// a row that wraps (more slides than fit the carousel's width) needs more, which the preset sets. A length the Brand
// writes is read from the default Brand.

// Pre:  $value is a padding utility's value ('9', '[var(--fl-section-py)]', '[var(--fl-spacing-md)]', '[12px]')
// Post: returns its px under the default Brand, or null for a value it does not read
function fl_cdr_length(string $value): ?float
{
    $brand = BrandModel::defaults();
    if (preg_match('/^\d+(?:\.\d+)?$/', $value) === 1) {
        return (float) $value * 4;
    }
    if (preg_match('/^\[(\d+(?:\.\d+)?)px\]$/', $value, $m) === 1) {
        return (float) $m[1];
    }
    if ($value === '[var(--fl-section-py)]') {
        return (float) $brand['layout']['sectionPy'];
    }
    if (preg_match('/^\[var\(--fl-spacing-([a-z0-9-]+)\)\]$/', $value, $m) === 1) {
        foreach ($brand['spacing'] as $step) {
            if ($step['slug'] === $m[1]) {
                return (float) $step['value'];
            }
        }
    }

    return null;
}

// Pre:  $classes is a node's class string; $bp is one of FL_ROOM_BREAKPOINTS
// Post: returns the px of its bottom padding at $bp: the widest breakpoint at or below it that sets pb, py or p, under
//       no other variant, pb before py before p at the same breakpoint (Tailwind orders the narrower property later);
//       0 when none does or the value is not read
function fl_cdr_bottom_padding(string $classes, string $bp): float
{
    $rank = ['p' => 0, 'py' => 1, 'pb' => 2];
    $best = [-1, -1, 0.0];
    foreach (Compiler::splitTokens($classes) as $token) {
        [$variants, $utility] = fl_room_split($token);
        $at = array_search($variants, FL_ROOM_BREAKPOINTS, true);
        if ($at === false || $at > array_search($bp, FL_ROOM_BREAKPOINTS, true) || preg_match('/^(pb|py|p)-(.+)$/', $utility, $m) !== 1) {
            continue;
        }
        if ([$at, $rank[$m[1]]] >= [$best[0], $best[1]]) {
            $best = [$at, $rank[$m[1]], fl_cdr_length($m[2]) ?? 0.0];
        }
    }

    return $best[2];
}

// Pre:  $classes is a node's class string; $bp is one of FL_ROOM_BREAKPOINTS
// Post: returns true if the node is a containing block for an absolutely placed descendant at $bp: positioned
//       (relative, absolute, fixed or sticky, by the widest breakpoint at or below $bp that sets a position) or
//       transformed (a translate, scale, rotate or skew utility under no other variant)
function fl_cdr_contains(string $classes, string $bp): bool
{
    $position = 'static';
    $from = -1;
    foreach (Compiler::splitTokens($classes) as $token) {
        [$variants, $utility] = fl_room_split($token);
        $at = array_search($variants, FL_ROOM_BREAKPOINTS, true);
        if ($at === false || $at > array_search($bp, FL_ROOM_BREAKPOINTS, true)) {
            continue;
        }
        if (in_array($utility, ['static', 'relative', 'absolute', 'fixed', 'sticky'], true) && $at >= $from) {
            [$position, $from] = [$utility, $at];
        }
        if (preg_match('/^-?(translate|scale|rotate|skew)(-|$)/', $utility) === 1) {
            return true;
        }
    }

    return $position !== 'static';
}

// Pre:  none
// Post: returns 'component/handle' => [definition, variant, node classes] for every shipped carousel and hero carousel
//       preset whose variant draws a row of dots, and 'carousel/(a new preset)' for each variant's initial settings, the
//       ones a site's new carousel preset starts from
function fl_cdr_cases(): array
{
    $library = fl_mf_library();
    $source = ShippedPresetSource::shipped();
    $compiler = new Compiler(fl_mf_registry());
    $refs = new StyleRefs($library, $source);
    $cases = [];
    foreach ($source->all() as $preset) {
        $definition = $library->get($preset->component);
        if (in_array($preset->component, ['carousel', 'hero-carousel'], true) && $definition->node($preset->variant, 'controls.dots') !== null) {
            $cases["{$preset->component}/{$preset->handle}"] = [$definition, $preset->variant, new NodeClasses($definition, $preset->variant, $preset->settings, $compiler, $refs, [], false)];
        }
    }
    foreach (['carousel', 'hero-carousel'] as $component) {
        $definition = $library->get($component);
        foreach ($definition->variantNames() as $variant) {
            if ($definition->node($variant, 'controls.dots') !== null) {
                $cases["{$component}/(a new preset, {$variant})"] = [$definition, $variant, new NodeClasses($definition, $variant, $definition->initialSettings($variant), $compiler, $refs, [], false)];
            }
        }
    }
    ksort($cases);

    return $cases;
}

// Pre:  $case is one of fl_cdr_cases(); $bp is one of FL_ROOM_BREAKPOINTS
// Post: returns [verdict, room px, reach px]: 'not drawn' where the row does not show at $bp, 'inside' where it is not
//       placed below its containing block, 'no containing block' where no node of the carousel positions it, else
//       'holds' or 'hangs out' as the room below the containing block reaches past the row or not
function fl_cdr_verdict(array $case, string $bp): array
{
    [$definition, $variant, $classes] = $case;
    $dots = $classes->get('controls.dots');
    if (!$classes->visible('controls.dots') || fl_room_hidden($dots, $bp)) {
        return ['not drawn', 0.0, 0.0];
    }
    $top = null;
    $from = -1;
    foreach (Compiler::splitTokens($dots) as $token) {
        [$variants, $utility] = fl_room_split($token);
        $at = array_search($variants, FL_ROOM_BREAKPOINTS, true);
        if ($at !== false && $at <= array_search($bp, FL_ROOM_BREAKPOINTS, true) && $at >= $from && str_starts_with($utility, 'top-')) {
            [$top, $from] = [$utility, $at];
        }
    }
    if ($top !== 'top-full') {
        return ['inside', 0.0, 0.0];
    }
    $target = $classes->get('controls.dotButton');
    $reach = (fl_room_at($dots, '/^mt-(\d+(?:\.\d+)?)$/', $bp) ?? 0)
        + (fl_room_at($target, '/^(?:h|size)-(\d+(?:\.\d+)?)$/', $bp) ?? 0)
        + fl_room_ring($target);
    $id = $definition->node($variant, 'controls.dots')['parent'];
    while ($id !== null && !fl_cdr_contains($classes->get($id), $bp)) {
        $id = $definition->node($variant, $id)['parent'];
    }
    if ($id === null) {
        return ['no containing block', 0.0, $reach];
    }
    $room = 0.0;
    for ($up = $definition->node($variant, $id)['parent']; $up !== null; $up = $definition->node($variant, $up)['parent']) {
        $room += fl_cdr_bottom_padding($classes->get($up), $bp);
    }

    return [$room >= $reach ? 'holds' : 'hangs out', $room, $reach];
}

it('gives every carousel a verdict on its row of dots: inside its block, not drawn, or held by the room below the slides', function () {
    $verdicts = array_map(
        static fn (array $case): array => array_values(array_unique(array_map(static fn (string $bp): string => fl_cdr_verdict($case, $bp)[0], FL_ROOM_BREAKPOINTS))),
        fl_cdr_cases(),
    );

    // Standard and a new carousel hold by the Carousel's Bottom padding, 36 px; Film strip by its root's section spacing,
    // the default Brand's 80 px, so it holds while a Brand's section spacing is at least 36 px.
    expect($verdicts)->toBe([
        'carousel/(a new preset, default)' => ['holds'],
        'carousel/film-strip' => ['holds'],
        'carousel/hero-slide' => ['not drawn'],
        'carousel/minimal' => ['not drawn'],
        'carousel/standard' => ['holds'],
        'hero-carousel/(a new preset, default)' => ['inside'],
        'hero-carousel/cinematic' => ['not drawn'],
        'hero-carousel/full-screen' => ['inside'],
    ]);
});

it('keeps a row of dots below the slides inside the carousel\'s block: the room under its containing block reaches past its margin, its targets and their ring at every breakpoint', function () {
    $short = [];
    $checked = 0;
    foreach (fl_cdr_cases() as $where => $case) {
        foreach (FL_ROOM_BREAKPOINTS as $bp) {
            [$verdict, $room, $reach] = fl_cdr_verdict($case, $bp);
            if ($verdict === 'hangs out' || $verdict === 'no containing block') {
                $short[] = "{$where} at " . ($bp === '' ? 'base' : $bp) . ": {$verdict}, {$room} px for {$reach}";
            }
            $checked += in_array($verdict, ['holds', 'hangs out', 'no containing block'], true) ? 1 : 0;
        }
    }

    // Standard, Film strip and a new carousel draw the row below the slides, at all six breakpoints.
    expect($short)->toBe([])
        ->and($checked)->toBe(18);
});

it('reads the room below the containing block only: padding on the block that places the row moves the row with it', function () {
    [$definition, $variant] = fl_cdr_cases()['carousel/standard'];
    $settings = ShippedPresetSource::shipped()->byHandle('carousel', 'standard')->settings;
    $settings['nodes']['stage']['style']['position'] = 'static';
    $settings['nodes']['wrapper']['style']['position'] = 'relative';
    $classes = new NodeClasses($definition, $variant, $settings, new Compiler(fl_mf_registry()), new StyleRefs(fl_mf_library(), ShippedPresetSource::shipped()), [], false);

    expect(fl_cdr_verdict([$definition, $variant, $classes], 'md'))->toBe(['hangs out', 0.0, 36.0])
        ->and(fl_cdr_verdict(fl_cdr_cases()['carousel/standard'], 'md'))->toBe(['holds', 36.0, 36.0]);
});
