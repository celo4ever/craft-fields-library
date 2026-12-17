<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\ImportRings;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once __DIR__ . '/support.php';

// figma/keyboard-looks on an imported component: a control over a video an import ringed in the Brand's accent
// takes the two-tone media ring its package now declares, and every other value stays as the site stored it.
// home-teaser's package is the case: its play control and its video slot's pause and play controls.

/**
 * @pre none
 * @post Returns home-teaser's built package manifest, or that manifest as a build before 1.12.0 wrote it, its controls'
 *       media rings undeclared.
 */
function fl_irg_manifest(bool $declared = true): array
{
    $manifest = require dirname(__DIR__) . '/fixtures/figma/home-teaser/expected/package/home-teaser/component.php';
    if ($declared) {
        return $manifest;
    }
    $strip = static function (array $nodes) use (&$strip): array {
        foreach ($nodes as $i => $node) {
            unset($nodes[$i]['initial']);
            if (isset($node['children'])) {
                $nodes[$i]['children'] = $strip($node['children']);
            }
        }

        return $nodes;
    };
    foreach ($manifest['variants'] as $name => $variant) {
        $manifest['variants'][$name]['nodes'] = $strip($variant['nodes']);
    }

    return $manifest;
}

/**
 * @pre none
 * @post Returns a harness over home-teaser's package (fl_irg_manifest($declared)) and its design system's registry, as
 *       the site that imported it has (fl_fg_system()).
 */
function fl_irg_harness(bool $declared = true): Harness
{
    return Harness::of(new ComponentLibrary(fl_fg_system(fl_fg_cases()['home-teaser'][2])['registry'], ComponentLibrary::discover(Harness::componentsDir(['home-teaser' => fl_irg_manifest($declared)]))));
}

/**
 * @pre none
 * @post Returns home-teaser's built preset: with the media ring on its three controls over the video, or, $old, with the
 *       Brand's ring an import gave them before 1.12.0.
 */
function fl_irg_preset(bool $old = false): array
{
    $preset = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/figma/home-teaser/expected/package/home-teaser/presets/default.json'), true, 512, JSON_THROW_ON_ERROR);
    if ($old) {
        foreach (array_keys(fl_irg_media()) as $id) {
            $preset['settings']['nodes'][$id]['style']['outlineColor'] = ['focus' => 'ink-accent'];
            unset($preset['settings']['nodes'][$id]['style']['boxShadow']);
        }
    }

    return $preset;
}

/**
 * @pre none
 * @post Returns home-teaser's controls over its video, each with the media ring its package declares.
 */
function fl_irg_media(): array
{
    return ['video.video.play' => 'media', 'video.video.pause' => 'media', 'playButton' => 'media-inside'];
}

/**
 * @pre $preset is fl_irg_preset()'s.
 * @post Stores it as figma/import installs an import's preset, as imported.
 */
function fl_irg_import(Harness $h, array $preset): void
{
    $h->manager()->import(['keepEdited' => true, 'presets' => [$preset]]);
}

/**
 * @pre the harness stores home-teaser's preset.
 * @post Returns it.
 */
function fl_irg_stored(Harness $h): Preset
{
    return $h->manager()->byUid(fl_irg_preset()['uid']);
}

it('gives each control over the video the media ring its package declares in place of the accent ring an import gave it, and leaves every other value', function () {
    $h = fl_irg_harness();
    fl_irg_import($h, fl_irg_preset(true));
    $before = fl_irg_stored($h);
    $run = ImportRings::run($h->manager(), false);
    $after = fl_irg_stored($h);
    $accent = static fn (string $inset): string => "solid medium {$inset} ink-accent";

    expect($before->source)->toBe(Preset::SOURCE_IMPORT)
        ->and(array_column($run['items'], 'status'))->toBe([ImportRings::REPLACES])
        ->and($run['items'][0]['looks'])->toBe([['~', 'video.video.play', $accent('out-medium')], ['~', 'video.video.pause', $accent('out-medium')], ['~', 'playButton', $accent('medium')]])
        // The ring a build of this version gives them, and nothing else changed: a re-import still updates it.
        ->and($after->settings)->toEqual(fl_irg_preset()['settings'])
        ->and($after->isModified())->toBeFalse();
    foreach (fl_irg_media() as $id => $ring) {
        expect(array_intersect_key($after->settings['nodes'][$id]['style'], Registry::MEDIA_RING['outside']))->toEqual(array_map(static fn (string $value): array => ['focus' => $value], Registry::focusRing($ring)));
    }
});

it('keeps an edited import edited, and a ring the site drew on a control its own', function () {
    $h = fl_irg_harness();
    fl_irg_import($h, fl_irg_preset(true));
    $preset = fl_irg_stored($h);
    $settings = $preset->settings;
    $settings['nodes']['video.video.play']['style']['outlineWidth'] = ['focus' => 'thick'];
    $settings['nodes']['heading']['style']['textColor'] = 'ink';
    $h->manager()->save($preset->with(['settings' => $settings]), 'Edit in the editor');
    $run = ImportRings::run($h->manager(), false);
    $after = fl_irg_stored($h);

    expect(array_column($run['items'][0]['looks'], 0, 1))->toBe(['video.video.play' => '=', 'video.video.pause' => '~', 'playButton' => '~'])
        ->and($after->settings['nodes']['video.video.play']['style'])->toBe($settings['nodes']['video.video.play']['style'])
        ->and($after->settings['nodes']['heading']['style']['textColor'])->toBe('ink')
        ->and($after->settings['nodes']['video.video.pause']['style']['outlineColor'])->toBe(['focus' => 'black'])
        ->and($after->shippedHash)->toBe($preset->shippedHash)
        ->and($after->isModified())->toBeTrue();
});

it('leaves an import that has the media ring as it is, and lists one whose package was built before its controls declared it', function () {
    $h = fl_irg_harness();
    fl_irg_import($h, fl_irg_preset());
    $writes = count($h->config->writes);
    $current = ImportRings::run($h->manager(), false);
    $old = fl_irg_harness(false);
    fl_irg_import($old, fl_irg_preset(true));
    $stored = fl_irg_stored($old)->settings;
    $rebuild = ImportRings::run($old->manager(), false);

    expect(array_column($current['items'], 'status'))->toBe([ImportRings::COMPLETE])
        ->and($current['items'][0]['looks'])->toBe([])
        ->and(count($h->config->writes))->toBe($writes)
        ->and(array_column($rebuild['items'], 'status'))->toBe([ImportRings::REBUILD])
        ->and(fl_irg_stored($old)->settings)->toBe($stored)
        ->and(ImportRings::lines($rebuild['items'])[0])->toContain('figma/plan home-teaser')
        ->and(ImportRings::lines($rebuild['items'])[0])->toContain('figma/build home-teaser');
});

it('reads only an import\'s component presets: a preset the site made, and the imported styles figma/keyboard-looks reads in map.json, are not its', function () {
    $h = fl_irg_harness();
    $h->create('home-teaser', 'default', 'mine', fl_irg_preset(true)['settings']);

    expect(ImportRings::run($h->manager(), false)['items'])->toBe([]);
    $real = Harness::real();
    $real->manager()->import(['keepEdited' => true, 'presets' => [
        ['uid' => 'a1b2c3d4-0000-4000-8000-000000000414', 'component' => 'button-style', 'variant' => 'default', 'handle' => 'primary', 'name' => 'Button · Primary', 'settings' => ['nodes' => ['button' => ['style' => ['bgColor' => 'black']]]]],
    ]]);

    expect(ImportRings::run($real->manager(), false)['items'])->toBe([]);
});

it('writes nothing while admin changes are off, and its dry run lists the lines the run that writes them prints', function () {
    $h = fl_irg_harness();
    fl_irg_import($h, fl_irg_preset(true));
    $stored = fl_irg_stored($h)->settings;
    $writes = count($h->config->writes);
    $dry = ImportRings::run($h->manager(), true);

    expect(fl_irg_stored($h)->settings)->toBe($stored)
        ->and(count($h->config->writes))->toBe($writes);
    $h->canEdit = false;
    $refused = ImportRings::run($h->manager(), false);
    $h->canEdit = true;
    $lines = ImportRings::lines(ImportRings::run($h->manager(), false)['items']);

    expect($refused)->toBe(['readOnly' => true, 'items' => []])
        ->and(ImportRings::lines($dry['items']))->toBe($lines)
        ->and($lines)->toBe([
            '  home-teaser/default  “' . fl_irg_preset()['name'] . '”  ' . fl_irg_preset()['uid'] . '  replaces 3 ring(s) with the media ring:',
            "    ~ video.video.play  replaces the Brand's ring solid medium out-medium ink-accent",
            "    ~ video.video.pause  replaces the Brand's ring solid medium out-medium ink-accent",
            "    ~ playButton  replaces the Brand's ring solid medium medium ink-accent",
            '  1 import takes the media ring, 0 have it, 0 to rebuild',
        ]);
});
