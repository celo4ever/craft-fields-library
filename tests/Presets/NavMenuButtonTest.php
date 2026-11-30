<?php

use celo4ever\fieldslibrary\presets\ShippedPresets;

// The phone menu's button is the only way to the links on a phone: its bars must not take the colour of the bar they
// sit on, as Links Right Dark's did (WCAG 1.4.11), which axe does not measure on a drawing.

// Pre:  $nodes is a manifest node tree; $id a node in it
// Post: returns the ids of $id's ancestors, the outermost first, or null when $id is not in $nodes
function fl_nmb_ancestors(array $nodes, string $id, array $path = []): ?array
{
    foreach ($nodes as $node) {
        if ($node['id'] === $id) {
            return $path;
        }
        $found = fl_nmb_ancestors($node['children'] ?? [], $id, [...$path, $node['id']]);
        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

// Pre:  $value is a style group's value
// Post: returns its value at rest
function fl_nmb_rest(mixed $value): mixed
{
    return is_array($value) ? ($value['base'] ?? null) : $value;
}

it('draws every shipped nav\'s menu bars in another colour than the bar behind them', function () {
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/schemas/manifests.json'), true)['components']['nav'];
    $checked = 0;
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        if ($entry['component'] !== 'nav') {
            continue;
        }
        $nodes = $entry['settings']['nodes'];
        $ancestors = fl_nmb_ancestors($manifest['variants'][$entry['variant']]['nodes'], 'barTop') ?? [];
        $behind = 'white';
        foreach ($ancestors as $id) {
            $fill = fl_nmb_rest($nodes[$id]['style']['bgColor'] ?? null);
            if ($fill !== null && $fill !== 'transparent') {
                $behind = $fill;
            }
        }
        foreach (['barTop', 'barMiddle', 'barBottom'] as $bar) {
            expect(fl_nmb_rest($nodes[$bar]['style']['bgColor'] ?? null))->not->toBe($behind, "nav/{$entry['handle']} {$bar}");
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(0);
});
