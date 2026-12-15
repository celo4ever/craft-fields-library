<?php

use celo4ever\fieldslibrary\presets\ShippedPresets;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once __DIR__ . '/Support/surface-contract.php';

// The motion standard's state rows in the shipped presets and the looks a new preset starts with: every element that
// transitions runs Only what changes (auto) at a Brand duration and a Brand curve, by its role (FL_SC_TIMING in
// Support/surface-contract.php), so a site's Timing card moves them all and no shipped transition names a number or a
// CSS keyword curve.

const FL_TT_DURATIONS = ['fast', 'base', 'slow'];
const FL_TT_CURVES = ['brand-out', 'brand-in-out'];

// Pre:  $style is a node's style
// Post: returns what in its transition breaks the standard: a transition other than auto, a duration that is not a
//       Brand duration (a closed one included), a curve that is not a Brand curve
function fl_tt_problems(array $style): array
{
    $problems = [];
    if (($style['transition'] ?? null) !== 'auto') {
        $problems[] = 'transition ' . json_encode($style['transition'] ?? null);
    }
    foreach ((array) ($style['transitionDuration'] ?? null) as $value) {
        if (!in_array($value, FL_TT_DURATIONS, true)) {
            $problems[] = 'duration ' . json_encode($value);
        }
    }
    foreach ((array) ($style['transitionEase'] ?? null) as $value) {
        if (!in_array($value, FL_TT_CURVES, true)) {
            $problems[] = 'ease ' . json_encode($value);
        }
    }

    return $problems;
}

it('times every shipped transition by its role: Only what changes, a Brand duration and a Brand curve', function () {
    $problems = [];
    $used = [];
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        foreach ($entry['settings']['nodes'] ?? [] as $id => $node) {
            $style = $node['style'] ?? [];
            if (!isset($style['transition']) && !isset($style['transitionDuration'])) {
                continue;
            }
            $where = "{$entry['component']}/{$entry['handle']}.{$id}";
            $used[$entry['component']][$id] = true;
            $role = FL_SC_TIMING[$entry['component']][$id] ?? null;
            if ($role === null) {
                $problems[$where] = 'no role';
                continue;
            }
            [$duration, $ease, $closed] = FL_SC_TIMING_ROLES[$role];
            $expected = ['transition' => 'auto', 'transitionDuration' => $closed === null ? $duration : ['base' => $duration, 'closed' => $closed], 'transitionEase' => $ease];
            $actual = array_intersect_key($style, $expected);
            if ($actual !== $expected || fl_tt_problems($style) !== []) {
                $problems[$where] = $actual;
            }
        }
    }

    expect($problems)->toBe([])
        // Every row names a node that transitions, so the map holds no stale role.
        ->and(array_map('array_keys', $used))->toEqualCanonicalizing(array_map('array_keys', FL_SC_TIMING));
});

it('starts every new preset\'s transition on Only what changes at a Brand duration and curve', function () {
    $problems = [];
    $library = fl_mf_library();
    foreach ($library->handles() as $handle) {
        foreach ($library->get($handle)->toArray()['variants'] as $variant => $definition) {
            $walk = function (array $nodes) use (&$walk, &$problems, $handle, $variant): void {
                foreach ($nodes as $node) {
                    $style = $node['initial']['style'] ?? [];
                    if (isset($style['transition']) || isset($style['transitionDuration'])) {
                        foreach (fl_tt_problems($style) as $problem) {
                            $problems[] = "{$handle}/{$variant}.{$node['id']}: {$problem}";
                        }
                    }
                    $walk($node['children'] ?? []);
                }
            };
            $walk($definition['nodes']);
        }
    }

    expect(array_values(array_unique($problems)))->toBe([]);
});
