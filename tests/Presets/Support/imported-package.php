<?php

use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__, 2) . '/Figma/support.php';

// A component imported from Figma as a site holds it: home-teaser's package as 1.11.0's importer built it
// (tests/fixtures/keyboard-looks/1.11.0, its manifest naming no ring on its controls over the video, which its preset
// rings in the Brand's accent), or as the importer builds it now (the goldens' package, which declares the media ring).
// Its presets are stored as its migration stores them: presets/install, as shipped, with its file's shippedHash.

/**
 * @pre $built is '1.11.0' or 'current'.
 * @post Returns home-teaser's package directory as that build wrote it.
 */
function fl_pkg_dir(string $built): string
{
    return dirname(__DIR__, 2) . ($built === 'current' ? '/fixtures/figma/home-teaser/expected/package/home-teaser' : "/fixtures/keyboard-looks/{$built}/home-teaser");
}

/**
 * @pre $built as fl_pkg_dir()'s.
 * @post Returns a harness over that package alone, with its design system's registry, as the site that imported it has.
 */
function fl_pkg_harness(string $built): Harness
{
    return Harness::of(new ComponentLibrary(fl_fg_system(fl_fg_cases()['home-teaser'][2])['registry'], ComponentLibrary::discover(dirname(fl_pkg_dir($built)))));
}

/**
 * @pre none
 * @post Returns home-teaser's controls over its video.
 */
function fl_pkg_media(): array
{
    return ['video.video.play', 'video.video.pause', 'playButton'];
}

/**
 * @pre $built as fl_pkg_dir()'s.
 * @post Returns its package's preset file; $ringless, with no focus ring on its controls over the video, as an import
 *       before 1.11.0 left them (the Home's home-intro and home-branding hold theirs so).
 */
function fl_pkg_preset(string $built, bool $ringless = false): array
{
    $preset = json_decode((string) file_get_contents(fl_pkg_dir($built) . '/presets/default.json'), true, 512, JSON_THROW_ON_ERROR);

    return $ringless ? fl_pkg_unring($preset, fl_pkg_media()) : $preset;
}

/**
 * @pre $preset is a preset file; $ids are nodes of it.
 * @post Returns it with no focus ring on those nodes, every other value kept.
 */
function fl_pkg_unring(array $preset, array $ids): array
{
    foreach ($ids as $id) {
        foreach (['outlineStyle', 'outlineWidth', 'outlineInset', 'outlineColor', 'boxShadow'] as $group) {
            unset($preset['settings']['nodes'][$id]['style'][$group]['focus']);
            if (($preset['settings']['nodes'][$id]['style'][$group] ?? null) === []) {
                unset($preset['settings']['nodes'][$id]['style'][$group]);
            }
        }
    }

    return $preset;
}

// A package shaped as the Home's home-code, home-figma, home-modular, home-reuse and home-templates: a picture slot
// that also takes a video (the image fragment's 'video'), whose pause control the fragment itself declares over the
// video, so its manifest names no ring. An importer before 1.12.0 stored no ring on that control; it stores the media
// ring now.

/**
 * @pre none
 * @post Returns that package's manifest: a title, then a picture slot that also takes a video.
 */
function fl_pkg_slot_manifest(): array
{
    return [
        'handle' => 'home-code',
        'name' => 'Home · Code',
        'category' => 'modules',
        'settingsVersion' => 1,
        'props' => ['codeScreenshot' => ['type' => 'asset', 'label' => 'Code screenshot', 'source' => 'codeScreenshot', 'sample' => 'codeScreenshot']],
        'samples' => ['codeScreenshot' => ['label' => 'Code screenshot']],
        'variants' => ['default' => ['label' => 'Default', 'nodes' => [
            ['id' => 'section', 'label' => 'Home · Code', 'tag' => 'div', 'children' => [
                ['id' => 'title', 'label' => 'Title', 'tag' => 'h2'],
                ['use' => 'image', 'id' => 'codeScreenshot', 'label' => 'Code screenshot', 'sample' => 'codeScreenshot', 'video' => true],
            ]],
        ]]],
    ];
}

/**
 * @pre none
 * @post Returns a harness over that package alone, with the registry of the Home's design system (home-teaser's).
 */
function fl_pkg_slot_harness(): Harness
{
    return Harness::of(new ComponentLibrary(fl_fg_system(fl_fg_cases()['home-teaser'][2])['registry'], ComponentLibrary::discover(Harness::componentsDir(['home-code' => fl_pkg_slot_manifest()]))));
}

/**
 * @pre none
 * @post Returns the pause control the picture slot's video draws.
 */
function fl_pkg_slot_pause(): string
{
    return 'codeScreenshot.video.pause';
}

/**
 * @pre none
 * @post Returns its package's preset file as the importer builds it now, the pause with the media ring the fragment
 *       declares; $ringless, with no focus ring on the pause, as an importer before 1.12.0 left it.
 */
function fl_pkg_slot_preset(bool $ringless = false): array
{
    $settings = fl_pkg_slot_harness()->manager()->catalog()->component('home-code')->definition()->initialSettings('default');
    $preset = ['component' => 'home-code', 'handle' => 'default', 'name' => 'Default', 'variant' => 'default', 'uid' => '0b8f4c1e-5d2a-4e7b-9c3f-436000000001', 'sortOrder' => 1, 'isDefault' => true, 'settings' => $settings + ['toggles' => [], 'options' => [], 'refs' => [], 'samples' => []]];

    return $ringless ? fl_pkg_unring($preset, [fl_pkg_slot_pause()]) : $preset;
}

/**
 * @pre the harness serves $preset's component; $preset is a preset file of its package.
 * @post Stores it as the package's migration does (presets/install) and returns the stored preset.
 */
function fl_pkg_install(Harness $h, array $preset): Preset
{
    $dir = Harness::shippedDir(["{$preset['component']}/default.json" => $preset]);
    $report = $h->manager()->install(ShippedPresets::loadDirs(["{$dir}/{$preset['component']}"]));
    if (!$report->ok()) {
        throw new \RuntimeException('The package preset did not install: ' . json_encode($report->allErrors()));
    }

    return $h->manager()->byUid($preset['uid']);
}

/**
 * @pre the harness stores $preset; $node is a text node of it.
 * @post Saves it with that node's colour changed, as the site edits it in the editor, and returns the stored preset.
 */
function fl_pkg_edit(Harness $h, Preset $preset, string $node = 'heading'): Preset
{
    $settings = $preset->settings;
    $settings['nodes'][$node]['style']['textColor'] = 'ink';
    $h->manager()->save($preset->with(['settings' => $settings]), 'Edit in the editor');

    return $h->manager()->byUid($preset->uid);
}
