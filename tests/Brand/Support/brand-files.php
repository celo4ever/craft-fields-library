<?php

use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// Brand files of two design systems for the tests of docs/specs/P4-BRAND.md §9.

// Pre:  $fileKey and $fileName name a Figma file; $system prefixes its variable and text style names
// Post: returns a small figma-foundations@1 export of it: one colour and one text style
function fl_bf_export(string $fileKey, string $fileName, string $hex = '#051b1d', string $system = 'brand'): array
{
    return [
        'schema' => 'figma-foundations@1',
        'source' => ['fileKey' => $fileKey, 'fileName' => $fileName, 'exportedAt' => '2026-10-23'],
        'collections' => [
            ['id' => 'C:color', 'name' => 'Colors', 'defaultModeId' => 'c0', 'modes' => [['id' => 'c0', 'name' => 'Default']]],
            ['id' => 'C:type', 'name' => 'Font Size', 'defaultModeId' => 'd', 'modes' => [['id' => 'd', 'name' => 'Desktop'], ['id' => 'm', 'name' => 'Mobile'], ['id' => 't', 'name' => 'Tablet']]],
        ],
        'variables' => [
            ['id' => 'V:ink', 'name' => "{$system}/ink", 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => $hex]],
            ['id' => 'V:h1', 'name' => 'heading/h1', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 56, 'm' => 36, 't' => 44]],
        ],
        'textStyles' => [
            ['name' => "{$system}/Headings/Heading 1", 'family' => 'Crimson Text', 'style' => 'Regular', 'size' => 56, 'sizeVariable' => 'V:h1', 'lineHeight' => ['unit' => 'PERCENT', 'value' => 110], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0]],
        ],
    ];
}

// Pre:  none
// Post: returns this site's Brand harness with a colour group of its own renamed after its slug was given (name
//       «Desert», slug «sand») and loaded from the Figma foundations of file ILU with every row's default
function fl_bf_ilumnia(): BrandHarness
{
    $h = BrandHarness::site();
    $h->config['fieldsLibrary']['brand'] = BrandModel::toConfig(BrandEdits::group(BrandHarness::siteModel(), 'sand', 'Desert', '#d8c3a5'));
    $loaded = $h->brand->applyFoundations(FigmaFoundations::fromExport(fl_bf_export('ILU', 'Ilumnia'))['figma'], [], ['fingerprint' => 'ilu-fingerprint', 'loadedAt' => '2026-10-23T08:00:00Z'], false);
    if ($loaded['status'] !== 'saved') {
        throw new RuntimeException('The ILU foundations did not load: ' . implode(' ', $loaded['errors']));
    }
    $h->writes = [];

    return $h;
}

// Pre:  $h holds a Brand
// Post: returns a Brand file of another design system: $h's Brand before its Figma load (this site's) with another
//       primary (its ten stops) and no colour group beyond the library's, loaded from the foundations of file AREA
function fl_bf_area(BrandHarness $h): array
{
    $model = BrandHarness::siteModel();
    $model['uid'] = $h->brand->current()['uid'];
    $primary = BrandModel::entry($model, 'colorGroups', 'primary');
    $model = BrandEdits::group($model, 'primary', $primary['name'], '#3d4a1c', true, $primary['role']);
    foreach (array_diff(array_column($model['colorGroups'], 'slug'), BrandNames::COLOR_GROUPS) as $own) {
        $model = BrandEdits::withoutGroup($model, $own);
    }
    $model = FoundationsMerge::firstLoad($model, FigmaFoundations::fromExport(fl_bf_export('AREA', 'Area', '#3d4a1c', 'area'))['figma']);

    return BrandFile::of($model, '2026-10-23T09:00:00Z', 'Area test');
}

// Pre:  $fileKey, $fileName and $system name a design system's Figma file
// Post: returns a Brand file of this site's Brand loaded from that file (its named colour '<system>-ink')
function fl_sb_file(string $fileKey, string $fileName, string $system): array
{
    $model = FoundationsMerge::firstLoad(BrandHarness::site()->brand->current(), FigmaFoundations::fromExport(fl_bf_export($fileKey, $fileName, '#123456', $system))['figma']);

    return BrandFile::of($model, '2026-10-23T10:00:00Z', 'Craft Base');
}
