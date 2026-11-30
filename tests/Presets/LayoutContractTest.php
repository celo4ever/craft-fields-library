<?php

use celo4ever\fieldslibrary\presets\ShippedPresets;

require_once __DIR__ . '/Support/layout-contract.php';

// The layout contract of the shipped presets (docs/specs/LAYOUT.md): one gutter, the Brand's, one content width, 1280 px
// centred, and the Section's vertical rhythm, so a page built from the defaults is even.

// Pre:  $entry is a ShippedPresets entry
// Post: returns its node $id's style groups ([] when it sets none)
function fl_lc_style(array $entry, string $id): array
{
    return $entry['settings']['nodes'][$id]['style'] ?? [];
}

// Pre:  $style is a node's style groups
// Post: returns the side gutter and cap groups it sets
function fl_lc_frame(array $style): array
{
    return array_intersect_key($style, array_flip(['paddingX', 'paddingLeft', 'paddingRight', 'maxWidth', 'centerX']));
}

it('declares how every shipped module, section and global preset meets the layout contract', function () {
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        if (in_array($entry['component'], ['button-style', 'link-style', 'rich-text-style', 'testimonials-card'], true)) {
            continue;
        }
        expect(fl_lc_rule($entry['component'], $entry['handle']))->not->toBeNull("{$entry['component']}/{$entry['handle']}");
    }
});

it('gives each block the Brand\'s gutter and a centred content of 1280 px, and each section its rhythm', function () {
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        $rule = fl_lc_rule($entry['component'], $entry['handle']);
        if ($rule === null || $rule[0] === 'skip') {
            continue;
        }
        $where = "{$entry['component']}/{$entry['handle']}";
        $root = fl_lc_root($entry['component']);
        match ($rule[0]) {
            'root' => expect(fl_lc_frame(fl_lc_style($entry, $root)))->toEqualCanonicalizing(FL_LC_CONTAINER, $where),
            'inner' => expect(fl_lc_frame(fl_lc_style($entry, $root)))->toBe([], $where)
                ->and(fl_lc_frame(fl_lc_style($entry, $rule[1])))->toEqualCanonicalizing(FL_LC_CONTAINER, $where),
            'section' => expect(fl_lc_style($entry, $root)['paddingTop'] ?? null)->toBe($rule[1], $where)
                ->and(fl_lc_frame(fl_lc_style($entry, $root)))->toBe([], $where)
                ->and(fl_lc_frame(fl_lc_style($entry, 'heading')))->toEqualCanonicalizing(FL_LC_CONTAINER, $where),
        };
    }
});

// Pre:  none
// Post: returns $value with every array's keys sorted, recursively
function fl_lc_sorted(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }
    ksort($value);

    return array_map('fl_lc_sorted', $value);
}

it('applies the contract that the upgrade replays, which changes no shipped preset', function () {
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        $settings = $entry['settings'];
        expect(fl_lc_sorted(fl_lc_apply($entry['component'], $entry['handle'], $settings)))->toBe(fl_lc_sorted($settings), "{$entry['component']}/{$entry['handle']}");
    }
});
