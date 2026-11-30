<?php

// The type scale of the shipped presets (plugin schema 2.13.0, docs/specs/P4-BRAND.md §5): a Brand text size applies its
// slot's weight and line height, so the shipped presets dropped every weight and line height of their own that the
// default Brand's slot gives anyway. The tests that replay how a stored preset reaches the current shipped one apply
// it as presets/install updates an unmodified preset.

const FL_TS_BREAKPOINTS = ['base', 'sm', 'md', 'lg', 'xl'];

// The default Brand's [weight, line height] per slot (brand\BrandModel), and the value keys' numbers.
const FL_TS_SLOTS = ['display' => [700, 1.25], 'h1' => [700, 1.25], 'h2' => [700, 1.25], 'h3' => [700, 1.25], 'body-lg' => [400, 1.6], 'body-md' => [400, 1.6], 'body-sm' => [400, 1.6], 'caption' => [400, 1.6]];
const FL_TS_VALUES = [['normal' => 400, 'medium' => 500, 'semibold' => 600, 'bold' => 700], ['none' => 1.0, 'tight' => 1.25, 'relaxed' => 1.625]];

// Pre:  $settings are a preset's settings
// Post: returns them with each node's fontWeight and lineHeight entries dropped, highest breakpoint first, wherever
//       dropping one leaves the value at every breakpoint the same (an entry in force, else the slot's of the Brand
//       text style in force: textStyle since plugin schema 2.16.0, textSize before it); a group left with base only is
//       that value, one left empty is gone
function fl_ts_apply(array $settings): array
{
    $entries = static fn (mixed $value): array => $value === null ? [] : (is_array($value) ? $value : ['base' => $value]);
    $inForce = static function (array $entries, string $bp): mixed {
        $found = null;
        foreach (array_slice(FL_TS_BREAKPOINTS, 0, array_search($bp, FL_TS_BREAKPOINTS, true) + 1) as $b) {
            $found = $entries[$b] ?? $found;
        }

        return $found;
    };
    foreach ($settings['nodes'] as $id => $node) {
        $style = $node['style'] ?? [];
        $sizes = $entries($style['textStyle'] ?? $style['textSize'] ?? null);
        if (array_intersect($sizes, array_keys(FL_TS_SLOTS)) === []) {
            continue;
        }
        foreach (['fontWeight', 'lineHeight'] as $index => $group) {
            if (!isset($style[$group])) {
                continue;
            }
            $values = static function (array $kept) use ($inForce, $sizes, $index): array {
                return array_map(static function (string $bp) use ($inForce, $kept, $sizes, $index): mixed {
                    $value = $inForce($kept, $bp);
                    if ($value !== null) {
                        return FL_TS_VALUES[$index][$value] ?? "raw:{$value}";
                    }

                    return FL_TS_SLOTS[$inForce($sizes, $bp)][$index] ?? null;
                }, FL_TS_BREAKPOINTS);
            };
            $kept = $entries($style[$group]);
            foreach (array_reverse(FL_TS_BREAKPOINTS) as $bp) {
                $trial = array_diff_key($kept, [$bp => true]);
                if (isset($kept[$bp]) && !in_array(null, $values($kept), true) && $values($trial) === $values($kept)) {
                    $kept = $trial;
                }
            }
            if ($kept === []) {
                unset($style[$group]);
            } else {
                $style[$group] = array_keys($kept) === ['base'] ? $kept['base'] : $kept;
            }
        }
        $settings['nodes'][$id]['style'] = $style;
    }

    return $settings;
}
