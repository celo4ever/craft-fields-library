<?php

use celo4ever\fieldslibrary\presets\ShippedPresets;

require_once dirname(__DIR__) . '/Manifest/support.php';

// Balanced headings in the shipped presets (the motion layer's base level, 2026-12-14): a heading's lines come out of
// even length, with no word alone on its last line. Every heading node (its manifest tag h1 to h4) of every shipped
// preset sets Line balance › Balance at rest, so it applies at every breakpoint, and a preset added later keeps it.

it('balances every heading of every shipped preset at every breakpoint', function () {
    $library = fl_mf_library();
    $unbalanced = [];
    $headings = 0;
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        foreach ($library->get($entry['component'])->nodes($entry['variant']) as $node) {
            if (!in_array($node['tag'], ['h1', 'h2', 'h3', 'h4'], true)) {
                continue;
            }
            $headings++;
            $value = $entry['settings']['nodes'][$node['id']]['style']['textBalance'] ?? null;
            if ((is_array($value) ? ($value['base'] ?? null) : $value) !== 'balance') {
                $unbalanced[] = "{$entry['component']}/{$entry['handle']}.{$node['id']}";
            }
        }
    }

    expect($unbalanced)->toBe([])
        ->and($headings)->toBe(96);
});
