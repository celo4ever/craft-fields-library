<?php

use celo4ever\fieldslibrary\migrations\m261113_001600_fl_type_scale as Migration;

// The 2.13.0 type scale (m261113_001600_fl_type_scale): a preset's Brand text size applies its slot's weight and line
// height, and the shipped presets' titles take them from the Brand instead of setting bold and tight themselves. A
// stored heading still at the old defaults (600, 1.1) takes the new ones (700, 1.25), the look those titles had; one
// the site changed keeps its values, which now apply.

// Pre:  $weight and $lineHeight are a slot's
// Post: returns a stored slot of the principal font at $weight and $lineHeight
function fl_tsm_slot(int|float $size, int|float $weight, int|float $lineHeight): array
{
    return ['family' => 'principal', 'lineHeight' => $lineHeight, 'size' => $size, 'weight' => $weight];
}

it('gives each heading value still at its old default the new one, and leaves the rest as stored', function () {
    $stored = [
        'body-md' => fl_tsm_slot(16, 400, 1.6),
        'display' => fl_tsm_slot(80, 600, 1.1),
        'h1' => ['family' => 'principal', 'size' => 48, 'weight' => 600],
        'h2' => fl_tsm_slot(36, 500, 1.1),
        'h3' => fl_tsm_slot(24, 500, 1.2),
    ];
    ['typeScale' => $typeScale, 'slots' => $slots] = Migration::upgraded($stored);

    expect($slots)->toBe(['display', 'h1', 'h2'])
        ->and($typeScale['display'])->toBe(fl_tsm_slot(80, 700, 1.25))
        // A value it does not store already reads as the new default.
        ->and($typeScale['h1'])->toBe(['family' => 'principal', 'size' => 48, 'weight' => 700])
        ->and($typeScale['h2'])->toBe(fl_tsm_slot(36, 500, 1.25))
        ->and($typeScale['h3'])->toBe($stored['h3'])
        ->and($typeScale['body-md'])->toBe($stored['body-md']);
});

it('reads the stored numbers as numbers, whatever their type, and changes nothing when no heading value is at its default', function () {
    $loose = Migration::upgraded(['h2' => fl_tsm_slot(36, 600.0, '1.1')]);
    $none = Migration::upgraded(['h2' => fl_tsm_slot(36, 700, 1.25), 'caption' => fl_tsm_slot(12, 600, 1.1)]);

    expect($loose['slots'])->toBe(['h2'])
        ->and($loose['typeScale']['h2'])->toMatchArray(['weight' => 700, 'lineHeight' => 1.25])
        ->and($none['slots'])->toBe([])
        ->and($none['typeScale']['caption'])->toBe(fl_tsm_slot(12, 600, 1.1));
});

it('writes Project Config only while the files are below 2.13.0', function () {
    expect(Migration::configPending(null))->toBeTrue()
        ->and(Migration::configPending('2.12.0'))->toBeTrue()
        ->and(Migration::configPending('2.13.0'))->toBeFalse();
});
