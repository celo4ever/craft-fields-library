<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\controls\CraftTokenSets;

require_once dirname(__DIR__) . '/Brand/Support/foundations.php';

// The names the editor reads for the Brand's tokens (CraftTokenSets::labelsFromModel()): a named colour's, a stop the
// Figma file the Brand was loaded from names, a text style's and its values per breakpoint. Pure.

// Pre:  none
// Post: returns the default Brand loaded from a file that names the stop primary-500 «primary/500» and the colour
//       navy/bg, with Heading 1 (36 → 56)
function fl_cts_loaded(): array
{
    return FoundationsMerge::firstLoad(BrandModel::defaults(), fl_fs_section([
        'colors' => [fl_fs_color('primary-500', '#112233', 'primary/500'), fl_fs_color('navy-bg', '#000080', 'navy/bg')],
        'sizes' => [fl_fs_size('font-size-h1', ['base' => 36, 'lg' => 56])],
        'textStyles' => [fl_fs_style('h1', 'Heading 1', 'Inter', 'font-size-h1')],
    ]));
}

it('names a stop the Figma file declares as the file names it, its path spaced, and leaves the stops it does not to the registry', function () {
    $labels = CraftTokenSets::labelsFromModel(fl_cts_loaded());

    expect($labels['primary-500'])->toBe('primary / 500')
        ->and($labels)->not->toHaveKey('primary-600')
        ->and($labels)->not->toHaveKey('neutral-500');
});

it('names a named colour by its own name, which wins over the file\'s', function () {
    $model = fl_cts_loaded();
    foreach ($model['colors'] as $i => $color) {
        if ($color['slug'] === 'navy-bg') {
            $model['colors'][$i]['name'] = 'Night';
        }
    }

    expect(CraftTokenSets::labelsFromModel($model)['navy-bg'])->toBe('Night');
});

it('names each text style and its value at every breakpoint it sets one', function () {
    $labels = CraftTokenSets::labelsFromModel(fl_cts_loaded());

    expect(array_intersect_key($labels, array_flip(['h1', 'h1--base', 'h1--lg', 'h2', 'h2--base'])))->toBe([
        'h1' => 'Heading 1', 'h1--base' => 'Heading 1 · base', 'h1--lg' => 'Heading 1 · lg', 'h2' => 'Heading 2', 'h2--base' => 'Heading 2 · base',
    ]);
});

it('names no stop of a Brand never loaded from Figma', function () {
    $labels = CraftTokenSets::labelsFromModel(BrandModel::defaults());

    expect(array_filter(array_keys($labels), static fn (string $token): bool => preg_match('/^(primary|secondary|neutral)-\d+$/', $token) === 1))->toBe([]);
});
