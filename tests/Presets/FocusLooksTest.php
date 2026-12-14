<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\presets\ShippedPresets;

require_once dirname(__DIR__) . '/Manifest/support.php';

// Press and keyboard focus in the shipped presets (the motion standard's press and focus, WCAG 2.4.7): every element a
// visitor can focus whose look is its own draws one focus ring, an outline that follows the ground and stays in forced
// colours, where box shadows are dropped; it takes its hover look on the keyboard focus, an item's hover look takes
// the item's focus, a style's the style's focus; and a button style shrinks to 97 % while pressed. An element inside a
// scroller (overflow auto or scroll at some breakpoint) draws the ring inside its box, as the scroller clips what is
// drawn outside its edges, and so does a popup's dialog, whose edges may be the screen's.

const FL_FL_RING = ['outlineStyle' => 'solid', 'outlineWidth' => 'medium', 'outlineInset' => 'out-medium', 'outlineColor' => 'ink-accent'];

// Pre:  none
// Post: yields [entry, node, own settings, own look, in a scroller] for every node of every shipped preset's variant,
//       where own look says the node draws its own look rather than a style preset's, and in a scroller that an
//       ancestor scrolls (overflow auto or scroll at some breakpoint) in that preset
function fl_fl_nodes(): Generator
{
    $library = fl_mf_library();
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        $walk = function (array $nodes, bool $scrolled) use (&$walk, $entry): Generator {
            foreach ($nodes as $node) {
                $settings = $entry['settings']['nodes'][$node['id']] ?? [];
                $styled = ($node['styleRef'] ?? []) !== [] && (isset($settings['ref']) || ($node['defaultStyle'] ?? false));
                $scrolls = false;
                foreach (['overflow', 'overflowX', 'overflowY'] as $group) {
                    $scrolls = $scrolls || array_intersect((array) ($settings['style'][$group] ?? []), ['auto', 'scroll']) !== [];
                }
                yield [$entry, $node, $settings, !$styled, $scrolled, $scrolls];
                yield from $walk($node['children'] ?? [], $scrolled || $scrolls);
            }
        };
        yield from $walk($library->get($entry['component'])->toArray()['variants'][$entry['variant']]['nodes'], false);
    }
}

it('draws the focus ring on every shipped element a visitor can focus, and no box-shadow ring', function () {
    $missing = [];
    $shadows = [];
    $inside = [];
    foreach (fl_fl_nodes() as [$entry, $node, $settings, $own, $scrolled, $scrolls]) {
        $where = "{$entry['component']}/{$entry['handle']}.{$node['id']}";
        $style = $settings['style'] ?? [];
        foreach ((array) ($style['boxShadow'] ?? []) as $key => $value) {
            if (str_ends_with((string) $key, 'focus')) {
                $shadows[] = $where;
            }
        }
        if ($own && Registry::takesControlState('focus', (string) $node['profile'], (string) $node['tag'], (bool) ($node['focusable'] ?? false))) {
            // A scroller itself and a popup's dialog draw it inside too: a full-screen popup's edges are the screen's.
            $ringInside = $scrolled || $scrolls || $node['tag'] === 'dialog';
            if ($ringInside) {
                $inside[] = $where;
            }
            foreach ($ringInside ? ['outlineInset' => 'medium'] + FL_FL_RING : FL_FL_RING as $group => $value) {
                if ((($style[$group] ?? [])['focus'] ?? null) !== $value) {
                    $missing[] = "{$where} {$group}";
                }
            }
        }
    }

    expect($missing)->toBe([])
        ->and($shadows)->toBe([])
        ->and($inside)->toBe([
            'pricing/comparison.scroller', 'section/popup-centered.popup', 'section/popup-centered.close', 'section/popup-centered.bgVideo.pause', 'section/popup-full.popup',
            'section/popup-full.close', 'section/popup-full.bgVideo.pause', 'section/popup-side.popup', 'section/popup-side.close',
            'section/popup-side.bgVideo.pause', 'tabs/accordion.tab', 'tabs/side.tab', 'tabs/underline.tab', 'toc/bar.link',
        ]);
});

it('gives every shipped hover look its keyboard twin', function () {
    $registry = fl_mf_registry();
    $twins = ['hover' => 'focus', 'itemHover' => 'itemFocus', 'styleHover' => 'styleFocus'];
    $missing = [];
    foreach (fl_fl_nodes() as [$entry, $node, $settings]) {
        $focusable = Registry::takesControlState('focus', (string) $node['profile'], (string) $node['tag'], (bool) ($node['focusable'] ?? false));
        foreach ($settings['style'] ?? [] as $group => $value) {
            foreach (is_array($value) ? $value : [] as $key => $hover) {
                $bp = str_contains((string) $key, ':') ? strstr((string) $key, ':', true) . ':' : '';
                $twin = $twins[substr((string) $key, strlen($bp))] ?? null;
                if ($twin === null || ($twin === 'focus' && !$focusable) || !in_array($twin, $registry->group($group)['states'] ?? [], true)) {
                    continue;
                }
                if (!array_key_exists($bp . $twin, $value)) {
                    $missing[] = "{$entry['component']}/{$entry['handle']}.{$node['id']} {$group} {$bp}{$twin}";
                }
            }
        }
    }

    expect($missing)->toBe([]);
});

it('shrinks every shipped button style to 97 % while pressed', function () {
    $scales = [];
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        if ($entry['component'] === 'button-style') {
            $scales[$entry['handle']] = $entry['settings']['nodes']['button']['style']['scale']['pressed'] ?? null;
        }
    }

    expect($scales)->toHaveCount(7)
        ->and(array_unique(array_values($scales)))->toBe(['97']);
});
