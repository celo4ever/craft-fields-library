<?php

use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// A figma/styles file marks itself keepEdited (import finding #185): importing it again keeps a button or link style
// the site changed in the editor, where it rewrote every style it held and dropped the site's hover colours.

/**
 * @pre $textColor is a registry value of textColor.
 * @post Returns a figma/styles-like payload holding one link-style preset whose link's text colour is $textColor.
 */
function fl_ke_payload(string $textColor, bool $keepEdited = true): array
{
    return ['keepEdited' => $keepEdited, 'presets' => [
        ['uid' => 'a1b2c3d4-0000-4000-8000-000000000185', 'component' => 'link-style', 'variant' => 'default', 'handle' => 'nav', 'name' => 'Text link · Nav', 'settings' => ['nodes' => ['link' => ['style' => ['textColor' => $textColor]]]]],
    ]];
}

/**
 * @pre the manager holds the payload's preset.
 * @post Returns that preset.
 */
function fl_ke_stored(PresetManager $manager): \celo4ever\fieldslibrary\presets\Preset
{
    return $manager->byUid('a1b2c3d4-0000-4000-8000-000000000185');
}

it('records what an import wrote, and updates a style the site left as imported', function () {
    $h = Harness::real();
    $h->manager()->import(fl_ke_payload('white'));
    $created = fl_ke_stored($h->manager());
    $report = $h->manager()->import(fl_ke_payload('black'));

    expect($created->shippedHash)->toBe($created->settingsHash())
        ->and(array_column($report->items(), 'action'))->toBe(['update'])
        ->and(fl_ke_stored($h->manager())->settings['nodes']['link']['style']['textColor'])->toBe('black')
        ->and(fl_ke_stored($h->manager())->shippedHash)->toBe(fl_ke_stored($h->manager())->settingsHash());
});

it('keeps a style the site changed in the editor, and replaces it with --overwrite', function () {
    $h = Harness::real();
    $h->manager()->import(fl_ke_payload('white'));
    $edited = fl_ke_stored($h->manager());
    $h->manager()->save($edited->with(['settings' => ['nodes' => ['link' => ['style' => ['textColor' => 'ink']]]] + $edited->settings]), 'Edit in the editor');
    $kept = $h->manager()->import(fl_ke_payload('black'));
    $afterKept = fl_ke_stored($h->manager())->settings['nodes']['link']['style']['textColor'];
    $replaced = $h->manager()->import(fl_ke_payload('black'), false, true);

    expect(array_column($kept->items(), 'action'))->toBe(['skip'])
        ->and(array_column($kept->items()[0]['warnings'], 'code'))->toContain(PresetManager::W_EDITED_KEPT)
        ->and($kept->ok())->toBeTrue()
        ->and($afterKept)->toBe('ink')
        ->and(array_column($replaced->items(), 'action'))->toBe(['update'])
        ->and(fl_ke_stored($h->manager())->settings['nodes']['link']['style']['textColor'])->toBe('black');
});

it('keeps a style imported before imports were recorded, and leaves any other payload as it was', function () {
    $h = Harness::real();
    $h->manager()->import(fl_ke_payload('white', false));
    $unrecorded = fl_ke_stored($h->manager());
    $kept = $h->manager()->import(fl_ke_payload('black'));
    $plain = $h->manager()->import(fl_ke_payload('black', false));

    expect($unrecorded->shippedHash)->toBeNull()
        ->and(array_column($kept->items(), 'action'))->toBe(['skip'])
        ->and(array_column($plain->items(), 'action'))->toBe(['update'])
        ->and(fl_ke_stored($h->manager())->settings['nodes']['link']['style']['textColor'])->toBe('black');
});
