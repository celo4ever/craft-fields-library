<?php

use celo4ever\fieldslibrary\render\views\PricingTable;

// The comparison table of a Pricing block (render\views\PricingTable): the plans' features turned into rows, one
// cell per plan, grouped by each feature's group in the order the plans first name them.

// Pre:  $features lists [label, value, excluded, group]
// Post: returns a plan with that name and those features, as a template reads an item
function fl_pt_plan(string $name, array $features): array
{
    return ['name' => $name, 'features' => array_map(static fn (array $f): array => ['label' => $f[0], 'value' => $f[1] ?? null, 'excluded' => $f[2] ?? false, 'group' => $f[3] ?? null], $features)];
}

it('makes a row per feature, a cell per plan, grouped in the order the plans first name them', function () {
    $plans = [
        fl_pt_plan('Solo', [['Sites', '1', false, 'Basics'], ['Figma imports', null, true, 'Imports'], ['Email support', null, false, 'Support']]),
        fl_pt_plan('Team', [['Sites', '5', false, 'Basics'], ['Editor and presets', null, false, 'Basics'], ['Figma imports', null, false, 'Imports']]),
    ];
    $table = PricingTable::of($plans);
    $rows = static fn (array $group): array => array_map(static fn (array $row): array => [$row['label'], array_map(static fn (array $c): array => [$c['value'], $c['included']], $row['cells'])], $group['rows']);

    expect(array_column($table['groups'], 'label'))->toBe(['Basics', 'Imports', 'Support'])
        ->and($rows($table['groups'][0]))->toBe([['Sites', [['1', true], ['5', true]]], ['Editor and presets', [[null, false], [null, true]]]])
        ->and($rows($table['groups'][1]))->toBe([['Figma imports', [[null, false], [null, true]]]])
        ->and($rows($table['groups'][2]))->toBe([['Email support', [[null, true], [null, false]]]])
        ->and(array_column($table['plans'], 'name'))->toBe(['Solo', 'Team']);
});

it('keeps the features without a group in a group of no label, where the plans first name one', function () {
    $table = PricingTable::of([fl_pt_plan('Solo', [['Sites', '1'], ['Backups', null, false, 'Extras']]), fl_pt_plan('Team', [['Sites', '5']])]);

    expect(array_column($table['groups'], 'label'))->toBe([null, 'Extras'])
        ->and(array_column($table['groups'][0]['rows'], 'label'))->toBe(['Sites']);
});

it('keeps a feature on one row, in the group the plans first give it, when plans give it different groups', function () {
    $table = PricingTable::of([fl_pt_plan('Solo', [['Sites', '1', false, 'Basics']]), fl_pt_plan('Team', [['Sites', '5'], ['Backups', null, false, 'Basics']])]);

    expect(array_map(static fn (array $group): array => [$group['label'], array_column($group['rows'], 'label')], $table['groups']))->toBe([['Basics', ['Sites', 'Backups']]])
        ->and(array_column($table['groups'][0]['rows'][0]['cells'], 'value'))->toBe(['1', '5']);
});

it('reads items that are ArrayAccess, as a site render gives them, and skips a feature with no label', function () {
    $item = new ArrayObject(['name' => 'Solo', 'features' => [new ArrayObject(['label' => 'Sites', 'value' => '1', 'excluded' => null, 'group' => '']), new ArrayObject(['label' => '  ', 'value' => null, 'excluded' => false, 'group' => null])]]);
    $table = PricingTable::of([$item]);

    expect($table['groups'])->toHaveCount(1)
        ->and($table['groups'][0]['label'])->toBeNull()
        ->and($table['groups'][0]['rows'][0]['cells'])->toBe([['value' => '1', 'included' => true]])
        ->and(PricingTable::of([]))->toBe(['plans' => [], 'groups' => []]);
});
