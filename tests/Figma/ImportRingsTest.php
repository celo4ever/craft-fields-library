<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\ImportRings;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\KeyboardLooksUpgrade;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Presets/Support/imported-package.php';

// figma/keyboard-looks on an imported component: a control over a video an import ringed in the Brand's accent
// takes the two-tone media ring its package now declares, and every other value stays as the site stored it.
// home-teaser's package is the case: its play control and its video slot's pause and play controls. Its presets are
// the ones its package ships, which its migration stores through presets/install, and an import's preset brought in
// with presets/import.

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
 * @pre $id is a control over a video with no ring.
 * @post Returns the looks figma/keyboard-looks lists for it as it gives it the outside media ring, one per value.
 */
function fl_irg_given(string $id): array
{
    return array_map(static fn (string $group, string $value): array => ['+', $id, $group, 'focus', $value], array_keys(Registry::MEDIA_RING['outside']), Registry::MEDIA_RING['outside']);
}

/**
 * @pre $preset is fl_irg_preset()'s.
 * @post Stores it as presets/import brings in an import's preset, as imported.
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
    $run = ImportRings::run($h->manager(), false, ['home-teaser']);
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
    $run = ImportRings::run($h->manager(), false, ['home-teaser']);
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
    $current = ImportRings::run($h->manager(), false, ['home-teaser']);
    $old = fl_irg_harness(false);
    fl_irg_import($old, fl_irg_preset(true));
    $stored = fl_irg_stored($old)->settings;
    $rebuild = ImportRings::run($old->manager(), false, ['home-teaser']);

    expect(array_column($current['items'], 'status'))->toBe([ImportRings::COMPLETE])
        ->and($current['items'][0]['looks'])->toBe([])
        ->and(count($h->config->writes))->toBe($writes)
        ->and(array_column($rebuild['items'], 'status'))->toBe([ImportRings::REBUILD])
        ->and(fl_irg_stored($old)->settings)->toBe($stored)
        ->and(ImportRings::lines($rebuild['items'])[0])->toContain('figma/plan home-teaser')
        ->and(ImportRings::lines($rebuild['items'])[0])->toContain('figma/build home-teaser');
});

it('lists for a rebuild a package 1.11.0 built, whose presets presets/install stored as its own, and writes nothing', function () {
    $h = fl_pkg_harness('1.11.0');
    $stored = fl_pkg_install($h, fl_pkg_preset('1.11.0'));
    $writes = count($h->config->writes);
    $run = ImportRings::run($h->manager(), false, ['home-teaser']);
    $lines = ImportRings::lines($run['items']);

    expect($stored->source)->toBe(Preset::SOURCE_DEFAULT)
        ->and($h->manager()->byUid($stored->uid)->settings)->toBe($stored->settings)
        ->and(count($h->config->writes))->toBe($writes)
        ->and(array_column($run['items'], 'status'))->toBe([ImportRings::REBUILD])
        ->and($lines[0])->toContain('figma/plan home-teaser and figma/build home-teaser')
        ->and($lines[array_key_last($lines)])->toBe('  0 imports take the media ring, 0 have it, 1 to rebuild');
});

it('gives the presets of the rebuilt package the media ring in place of the Brand\'s ring 1.11.0 gave them: one as installed stays as shipped, an edited one keeps its edits', function () {
    $installed = fl_pkg_harness('current');
    $asShipped = fl_pkg_install($installed, fl_pkg_preset('1.11.0'));
    $edited = fl_pkg_harness('current');
    $mine = fl_pkg_edit($edited, fl_pkg_install($edited, fl_pkg_preset('1.11.0')));
    $runs = [ImportRings::run($installed->manager(), false, ['home-teaser']), ImportRings::run($edited->manager(), false, ['home-teaser'])];
    $after = [$installed->manager()->byUid($asShipped->uid), $edited->manager()->byUid($mine->uid)];

    foreach ([[$asShipped, $runs[0], $after[0]], [$mine, $runs[1], $after[1]]] as [$before, $run, $stored]) {
        expect(array_column($run['items'], 'status'))->toBe([ImportRings::REPLACES])
            ->and(array_column($run['items'][0]['looks'], 0, 1))->toBe(array_fill_keys(fl_pkg_media(), '~'))
            // Nothing but the three rings changed.
            ->and(array_diff_key($stored->settings['nodes'], array_flip(fl_pkg_media())))->toEqual(array_diff_key($before->settings['nodes'], array_flip(fl_pkg_media())));
        foreach (fl_irg_media() as $id => $ring) {
            expect(array_intersect_key($stored->settings['nodes'][$id]['style'], Registry::MEDIA_RING['outside']))->toEqual(array_map(static fn (string $value): array => ['focus' => $value], Registry::focusRing($ring)));
        }
    }
    // The preset as installed follows its shippedHash, so presets/install still updates it; the edited one stays edited.
    expect($after[0]->isModified())->toBeFalse()
        ->and($after[1]->isModified())->toBeTrue()
        ->and($after[1]->shippedHash)->toBe($mine->shippedHash)
        ->and($after[1]->settings['nodes']['heading']['style']['textColor'])->toBe('ink');
});

it('replaces, once the package is rebuilt, the Brand\'s ring presets/keyboard-looks of 1.12.0 gave a ringless import\'s controls over the video', function () {
    $old = fl_pkg_harness('1.11.0');
    $catalog = $old->manager()->catalog();
    [$written, $looks] = KeyboardLooksUpgrade::lacking($catalog->registry(), $catalog->component('home-teaser')->definition(), 'default', fl_pkg_preset('1.11.0', true)['settings']);
    $h = fl_pkg_harness('current');
    $stored = fl_pkg_install($h, fl_pkg_preset('1.11.0', true));
    $h->manager()->save($stored->with(['settings' => $written]), 'presets/keyboard-looks of 1.12.0');
    $run = ImportRings::run($h->manager(), false, ['home-teaser']);
    $after = $h->manager()->byUid($stored->uid)->settings['nodes'];

    // 1.12.0 took them for plain controls and gave them the Brand's ring, as the canary's dry run listed.
    expect(array_values(array_filter($looks, static fn (array $look): bool => $look[0] === '+' && $look[2] === 'outlineColor' && in_array($look[1], fl_pkg_media(), true))))->toBe(array_map(static fn (string $id): array => ['+', $id, 'outlineColor', 'focus', 'ink-accent'], fl_pkg_media()))
        ->and(array_column($run['items'], 'status'))->toBe([ImportRings::REPLACES])
        ->and(array_column($run['items'][0]['looks'], 0, 1))->toBe(array_fill_keys(fl_pkg_media(), '~'));
    // The media ring takes the side the package declares, whatever side the ring it replaces was on: 1.12.0 drew the
    // play button's outside, where the box it fills cuts it.
    foreach (fl_irg_media() as $id => $ring) {
        expect(array_intersect_key($after[$id]['style'], Registry::MEDIA_RING['outside']))->toEqual(array_map(static fn (string $value): array => ['focus' => $value], Registry::focusRing($ring)));
    }
});

it('moves a media ring to the side its package declares, and lists the ring it moves', function () {
    // 1.12.0's presets/keyboard-looks drew the media ring outside a play button whose box clips: the outside one.
    $preset = fl_irg_preset();
    foreach (['video.video.pause' => 'inside', 'playButton' => 'outside'] as $id => $side) {
        foreach (Registry::MEDIA_RING[$side] as $group => $value) {
            $preset['settings']['nodes'][$id]['style'][$group] = ['focus' => $value];
        }
    }
    $h = fl_irg_harness();
    fl_irg_import($h, $preset);
    $run = ImportRings::run($h->manager(), false, ['home-teaser']);
    $lines = ImportRings::lines($run['items']);

    expect(array_column($run['items'], 'status'))->toBe([ImportRings::REPLACES])
        ->and($run['items'][0]['looks'])->toBe([['~', 'video.video.pause', implode(' ', Registry::MEDIA_RING['inside'])], ['~', 'playButton', implode(' ', Registry::MEDIA_RING['outside'])]])
        // As a build of this version stores it, so a re-import still updates it.
        ->and(fl_irg_stored($h)->settings)->toEqual(fl_irg_preset()['settings'])
        ->and($lines)->toContain('    ~ video.video.pause  moves the media ring outside its box, as its import draws it')
        ->and($lines)->toContain('    ~ playButton  moves the media ring inside its box, which would cut it outside');
});

it('lists for a rebuild a package whose picture slot\'s video pause holds no ring, as presets/install stored it, and writes nothing', function () {
    // The Home's home-code, home-figma, home-modular, home-reuse and home-templates: presets/install would store their
    // package's own ringless file again, so only a rebuild gives the pause its ring.
    $h = fl_pkg_slot_harness();
    $stored = fl_pkg_install($h, fl_pkg_slot_preset(true));
    $writes = count($h->config->writes);
    $run = ImportRings::run($h->manager(), false, ['home-code']);
    $lines = ImportRings::lines($run['items']);

    expect($stored->isModified())->toBeFalse()
        ->and(array_column($run['items'], 'status'))->toBe([ImportRings::REBUILD])
        ->and($h->manager()->byUid($stored->uid)->settings)->toBe($stored->settings)
        ->and(count($h->config->writes))->toBe($writes)
        ->and($lines[0])->toContain('built before the importer gave its controls over a video the media ring')
        ->and($lines[0])->toContain('figma/plan home-code and figma/build home-code')
        ->and($lines[array_key_last($lines)])->toBe('  0 imports take the media ring, 0 have it, 1 to rebuild');
});

it('gives the media ring to a picture slot\'s video pause that holds no ring in an edited package preset, and keeps the edits', function () {
    $h = fl_pkg_slot_harness();
    $mine = fl_pkg_edit($h, fl_pkg_install($h, fl_pkg_slot_preset(true)), 'title');
    $run = ImportRings::run($h->manager(), false, ['home-code']);
    $after = $h->manager()->byUid($mine->uid);
    $expected = $mine->settings;
    $expected['nodes'][fl_pkg_slot_pause()] = fl_pkg_slot_preset()['settings']['nodes'][fl_pkg_slot_pause()];

    expect(array_column($run['items'], 'status'))->toBe([ImportRings::REPLACES])
        ->and($run['items'][0]['looks'])->toBe(fl_irg_given(fl_pkg_slot_pause()))
        // The ring a build of this version stores there, and nothing else changed.
        ->and($after->settings)->toEqual($expected)
        ->and($after->isModified())->toBeTrue()
        ->and($after->shippedHash)->toBe($mine->shippedHash)
        ->and(ImportRings::lines($run['items']))->toBe([
            '  home-code/default  “Default”  ' . $mine->uid . '  gives 1 control(s) the media ring:',
            '    + ' . fl_pkg_slot_pause() . '  outlineStyle  focus  solid',
            '    + ' . fl_pkg_slot_pause() . '  outlineWidth  focus  medium',
            '    + ' . fl_pkg_slot_pause() . '  outlineInset  focus  out-medium',
            '    + ' . fl_pkg_slot_pause() . '  outlineColor  focus  black',
            '    + ' . fl_pkg_slot_pause() . '  boxShadow  focus  0px_0px_0px_2px_#ffffff',
            '  1 import takes the media ring, 0 have it, 0 to rebuild',
        ]);
});

it('gives the media ring to a control over a video that holds no ring in an import presets/import brought in, which read as having it', function () {
    $h = fl_pkg_slot_harness();
    $h->manager()->import(['keepEdited' => true, 'presets' => [fl_pkg_slot_preset(true)]]);
    $run = ImportRings::run($h->manager(), false, []);
    $after = $h->manager()->byUid(fl_pkg_slot_preset()['uid']);

    expect($after->source)->toBe(Preset::SOURCE_IMPORT)
        ->and(array_column($run['items'], 'status'))->toBe([ImportRings::REPLACES])
        ->and($run['items'][0]['looks'])->toBe(fl_irg_given(fl_pkg_slot_pause()))
        ->and($after->settings)->toEqual(fl_pkg_slot_preset()['settings']);
});

it('leaves a package whose picture slot\'s video pause has the media ring as it is', function () {
    $h = fl_pkg_slot_harness();
    fl_pkg_install($h, fl_pkg_slot_preset());
    $writes = count($h->config->writes);
    $run = ImportRings::run($h->manager(), false, ['home-code']);

    expect(array_column($run['items'], 'status'))->toBe([ImportRings::COMPLETE])
        ->and($run['items'][0]['looks'])->toBe([])
        ->and(count($h->config->writes))->toBe($writes);
});

it('reads only an import\'s component presets: a preset the site made, a library component\'s shipped presets, and the imported styles figma/keyboard-looks reads in map.json, are not its', function () {
    $h = fl_irg_harness();
    $h->create('home-teaser', 'default', 'mine', fl_irg_preset(true)['settings']);

    expect(ImportRings::run($h->manager(), false, ['home-teaser'])['items'])->toBe([]);
    $real = Harness::real();
    // Content's presets ring a background video's and a picture's controls with the media ring, as installed.
    $real->manager()->install(array_values(array_filter(ShippedPresets::load(Harness::shippedComponentsDir()), static fn (array $entry): bool => $entry['component'] === 'content')));
    $real->manager()->import(['keepEdited' => true, 'presets' => [
        ['uid' => 'a1b2c3d4-0000-4000-8000-000000000414', 'component' => 'button-style', 'variant' => 'default', 'handle' => 'primary', 'name' => 'Button · Primary', 'settings' => ['nodes' => ['button' => ['style' => ['bgColor' => 'black']]]]],
    ]]);

    expect(ImportRings::run($real->manager(), false, [])['items'])->toBe([]);
});

it('writes nothing while admin changes are off, and its dry run lists the lines the run that writes them prints', function () {
    $h = fl_irg_harness();
    fl_irg_import($h, fl_irg_preset(true));
    $stored = fl_irg_stored($h)->settings;
    $writes = count($h->config->writes);
    $dry = ImportRings::run($h->manager(), true, ['home-teaser']);

    expect(fl_irg_stored($h)->settings)->toBe($stored)
        ->and(count($h->config->writes))->toBe($writes);
    $h->canEdit = false;
    $refused = ImportRings::run($h->manager(), false, ['home-teaser']);
    $h->canEdit = true;
    $lines = ImportRings::lines(ImportRings::run($h->manager(), false, ['home-teaser'])['items']);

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
