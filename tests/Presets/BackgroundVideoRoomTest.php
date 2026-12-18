<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once __DIR__ . '/Support/background-video-room.php';
require_once __DIR__ . '/Support/room.php';

// A block's background video keeps its own content clear of its pause control at the bottom right (docs/specs/A11Y.md):
// every shipped preset whose block holds the control has a verdict, and a block that makes room gives at least what the
// control takes, its inset from the bottom, its height and its focus ring's reach, read from the classes it renders. A
// picture, a text, a button, a link or another control within the ring is a fault alike. Room and need are compared at
// each breakpoint, as the control's place may change with the width. The control lies over the video
// it controls, never over a divider the block draws at its bottom: the divider's box counts, not its shape, which a
// preset can switch.

const FL_BVR_STATE = 'data-[fl-media=video]';

// Pre:  none
// Post: returns 'component/handle' => [the nodes With a background video is offered on, the classes of the first, the
//       pause control's classes, the classes of each divider the block draws at its bottom], for every shipped preset
//       whose block holds the background video's pause control
function fl_bvr_blocks(): array
{
    $library = fl_mf_library();
    $source = ShippedPresetSource::shipped();
    $compiler = new Compiler(fl_mf_registry());
    $refs = new StyleRefs($library, $source);
    $blocks = [];
    foreach ($source->all() as $preset) {
        $definition = $library->get($preset->component);
        $ids = $definition->nodeIds($preset->variant);
        if (!in_array('bgVideo.pause', $ids, true)) {
            continue;
        }
        $filled = array_values(array_intersect($definition->editor()['states']['backgroundVideo'] ?? [], $ids));
        $classes = new NodeClasses($definition, $preset->variant, $preset->settings, $compiler, $refs, [], false);
        $dividers = [];
        foreach ($ids as $id) {
            $drawn = ($definition->node($preset->variant, $id)['profile'] ?? null) === 'section:divider' && $classes->visible($id);
            if ($drawn && fl_room_at($classes->get($id), '/^bottom-(\d+(?:\.\d+)?)$/', '') !== null) {
                $dividers[$id] = $classes->get($id);
            }
        }
        $blocks["{$preset->component}/{$preset->handle}"] = [$filled, $filled === [] ? '' : $classes->get($filled[0]), $classes->get('bgVideo.pause'), $dividers];
    }
    ksort($blocks);

    return $blocks;
}

// Pre:  $classes is the pause control's class string; $bp is one of FL_ROOM_BREAKPOINTS
// Post: returns the px it takes up from the block's bottom at $bp: its inset, its height and its focus ring's reach
function fl_bvr_needs(string $classes, string $bp): float
{
    return (fl_room_at($classes, '/^bottom-(\d+(?:\.\d+)?)$/', $bp) ?? 0)
        + (fl_room_at($classes, '/^(?:h|size)-(\d+(?:\.\d+)?)$/', $bp) ?? 0)
        + fl_room_ring($classes);
}

// Pre:  $classes is a node's class string
// Post: returns the px of each bottom padding it takes With a background video, at any width
function fl_bvr_room(string $classes): array
{
    return fl_room_px($classes, '/^pb-(\d+(?:\.\d+)?)$/', static fn (string $v): bool => preg_match('/^((sm|md|lg|xl|2xl):)?' . preg_quote(FL_BVR_STATE, '/') . '$/', $v) === 1, 4);
}

it('gives every shipped preset whose block holds a background video\'s pause control a verdict, and no other', function () {
    expect(array_keys(fl_bvr_blocks()))->toBe(array_keys(fl_bvr_verdicts()));
});

it('offers With a background video on the one node each such block\'s video fills', function () {
    $offered = array_map(static fn (array $block): int => count($block[0]), fl_bvr_blocks());

    expect(array_unique(array_values($offered)))->toBe([1]);
});

it('keeps each block\'s content clear of its pause control: the room it makes reaches past the control and its ring at every breakpoint, or the measure found it clear', function () {
    $short = [];
    $unlike = [];
    foreach (fl_bvr_blocks() as $where => [, $block, $pause]) {
        $verdict = fl_bvr_verdicts()[$where];
        if ($verdict[0] === 'room') {
            foreach (FL_ROOM_BREAKPOINTS as $bp) {
                $room = fl_room_at($block, '/^pb-(\d+(?:\.\d+)?)$/', $bp, FL_BVR_STATE);
                if ($room === null || $room <= fl_bvr_needs($pause, $bp)) {
                    $short[] = "{$where} at " . ($bp === '' ? 'base' : $bp) . ': ' . ($room ?? 'no') . ' px for ' . fl_bvr_needs($pause, $bp);
                }
            }
        } elseif (fl_bvr_room($block) !== [] || ($verdict[1] ?? '') === '') {
            $unlike[] = $where;
        }
    }

    expect($short)->toBe([])
        ->and($unlike)->toBe([]);
});

it('lays each block\'s pause control over its video, above a divider the block draws at its bottom: past the divider\'s box by the control\'s own inset from the block\'s side, at every width the divider shows', function () {
    $over = [];
    $checked = 0;
    foreach (fl_bvr_blocks() as $where => [, , $pause, $dividers]) {
        foreach ($dividers as $id => $divider) {
            foreach (FL_ROOM_BREAKPOINTS as $bp) {
                if (fl_room_hidden($divider, $bp)) {
                    continue;
                }
                $top = (fl_room_at($divider, '/^bottom-(\d+(?:\.\d+)?)$/', $bp) ?? 0) + (fl_room_at($divider, '/^h-(\d+(?:\.\d+)?)$/', $bp) ?? INF);
                $bottom = fl_room_at($pause, '/^bottom-(\d+(?:\.\d+)?)$/', $bp) ?? 0;
                $inset = fl_room_at($pause, '/^right-(\d+(?:\.\d+)?)$/', $bp) ?? 0;
                if ($bottom < $top + $inset) {
                    $over[] = "{$where} {$id} at " . ($bp === '' ? 'base' : $bp) . ": the control {$bottom} px up, the divider {$top} px tall, its inset {$inset} px";
                }
                $checked++;
            }
        }
    }

    // Section's Band slant and Band dark wave draw one, at all six breakpoints.
    expect($over)->toBe([])
        ->and($checked)->toBe(12);
});
