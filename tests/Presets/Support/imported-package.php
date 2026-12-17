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
    foreach ($ringless ? fl_pkg_media() : [] as $id) {
        foreach (['outlineStyle', 'outlineWidth', 'outlineInset', 'outlineColor', 'boxShadow'] as $group) {
            unset($preset['settings']['nodes'][$id]['style'][$group]['focus']);
            if (($preset['settings']['nodes'][$id]['style'][$group] ?? null) === []) {
                unset($preset['settings']['nodes'][$id]['style'][$group]);
            }
        }
    }

    return $preset;
}

/**
 * @pre the harness serves home-teaser; $preset is a preset file of its package.
 * @post Stores it as the package's migration does (presets/install) and returns the stored preset.
 */
function fl_pkg_install(Harness $h, array $preset): Preset
{
    $dir = Harness::shippedDir(['home-teaser/default.json' => $preset]);
    $report = $h->manager()->install(ShippedPresets::loadDirs(["{$dir}/home-teaser"]));
    if (!$report->ok()) {
        throw new \RuntimeException('The package preset did not install: ' . json_encode($report->allErrors()));
    }

    return $h->manager()->byUid($preset['uid']);
}

/**
 * @pre the harness stores $preset.
 * @post Saves it with the heading's colour changed, as the site edits it in the editor, and returns the stored preset.
 */
function fl_pkg_edit(Harness $h, Preset $preset): Preset
{
    $settings = $preset->settings;
    $settings['nodes']['heading']['style']['textColor'] = 'ink';
    $h->manager()->save($preset->with(['settings' => $settings]), 'Edit in the editor');

    return $h->manager()->byUid($preset->uid);
}
