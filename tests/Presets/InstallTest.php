<?php

use celo4ever\fieldslibrary\brand\SavedBrands;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\presets\InstallPlanner;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsHasher;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Brand/Support/brand-files.php';

// install() of the shipped defaults (docs/specs/P2-CONTRACTS.md §3): missing → add (source default,
// shippedHash); present and unmodified → update; present and modified → skip and report, unless its settings are
// already the shipped ones → adopted (an update that writes them unchanged with the new shippedHash).

// Pre:  $settings is a settings object
// Post: returns a stored 'promo' preset with those settings and $shippedHash
function fl_it_stored(array $settings, ?string $shippedHash, string $component = 'promo', string $variant = 'default', int $version = 2): Preset
{
    return new Preset('00000000-0000-4000-8000-000000000001', $component, $variant, 'split', 'Split', $version, $settings, 0, Preset::SOURCE_DEFAULT, $shippedHash);
}

// Pre:  none
// Post: returns the shipped preset files used by the end-to-end cases
function fl_it_files(string $titleWeight = 'bold'): array
{
    return [
        'promo/split.json' => ['name' => 'Split', 'variant' => 'default', 'settings' => ['nodes' => ['title' => ['style' => ['fontWeight' => $titleWeight]]]]],
        'promo/wide.json' => ['name' => 'Wide', 'variant' => 'wide', 'settings' => ['nodes' => ['content' => ['style' => ['padding' => '8']]]]],
        'badge/pill.json' => ['name' => 'Pill', 'variant' => 'default', 'settings' => ['nodes' => ['root' => ['style' => ['textColor' => 'white']]]]],
    ];
}

// Pre:  none
// Post: returns the report items of $report keyed by '<component>/<handle>'
function fl_it_items(array $report): array
{
    $items = [];
    foreach ($report['items'] as $item) {
        $items[$item['component'] . '/' . $item['handle']] = $item;
    }

    return $items;
}

describe('InstallPlanner::decide', function () {
    $settings = ['nodes' => ['title' => ['style' => ['fontWeight' => 'bold']]]];
    $hash = SettingsHasher::hash($settings);

    it('adds a missing preset', function () use ($hash) {
        expect(InstallPlanner::decide('promo', null, null, $hash, 'default', 2))->toBe(['action' => 'add', 'reason' => null]);
    });

    it('reports a conflict when the handle of a missing preset is taken', function () use ($hash, $settings) {
        $holder = fl_it_stored($settings, null);

        expect(InstallPlanner::decide('promo', null, $holder, $hash, 'default', 2)['action'])->toBe('conflict');
    });

    it('reports a conflict when the uid belongs to another component', function () use ($hash, $settings) {
        expect(InstallPlanner::decide('promo', fl_it_stored($settings, $hash, 'badge'), null, $hash, 'default', 2)['action'])->toBe('conflict');
    });

    it('skips a preset that was not installed from a shipped default', function () use ($hash) {
        $decision = InstallPlanner::decide('promo', fl_it_stored(['nodes' => ['title' => ['style' => ['fontWeight' => 'normal']]]], null), null, $hash, 'default', 2);

        expect($decision['action'])->toBe('skip')->and($decision['reason'])->toContain('shippedHash');
    });

    it('skips a modified preset (current hash differs from its shippedHash)', function () use ($hash) {
        $modified = fl_it_stored(['nodes' => ['title' => ['style' => ['fontWeight' => 'normal']]]], $hash);
        $decision = InstallPlanner::decide('promo', $modified, null, $hash, 'default', 2);

        expect($decision['action'])->toBe('skip')->and($decision['reason'])->toContain('modified');
    });

    it('leaves an unmodified preset that already matches the shipped one unchanged', function () use ($hash, $settings) {
        expect(InstallPlanner::decide('promo', fl_it_stored($settings, $hash), null, $hash, 'default', 2)['action'])->toBe('unchanged');
    });

    it('updates an unmodified preset when the shipped settings, variant or settingsVersion changed', function () use ($hash, $settings) {
        $stored = fl_it_stored($settings, $hash);
        $newHash = SettingsHasher::hash(['nodes' => ['title' => ['style' => ['fontWeight' => 'normal']]]]);

        expect(InstallPlanner::decide('promo', $stored, null, $newHash, 'default', 2)['action'])->toBe('update')
            ->and(InstallPlanner::decide('promo', $stored, null, $hash, 'wide', 2)['action'])->toBe('update')
            ->and(InstallPlanner::decide('promo', $stored, null, $hash, 'default', 3)['action'])->toBe('update');
    });

    it('adopts a modified or unrecorded preset whose settings are already the shipped ones', function () use ($hash, $settings) {
        $older = SettingsHasher::hash(['nodes' => ['title' => ['style' => ['fontWeight' => 'normal']]]]);

        expect(InstallPlanner::decide('promo', fl_it_stored($settings, $older), null, $hash, 'default', 2))->toBe(['action' => 'update', 'reason' => InstallPlanner::ADOPTED])
            ->and(InstallPlanner::decide('promo', fl_it_stored($settings, null), null, $hash, 'default', 2))->toBe(['action' => 'update', 'reason' => InstallPlanner::ADOPTED])
            ->and(InstallPlanner::decide('promo', fl_it_stored($settings, $older), null, $hash, 'wide', 3))->toBe(['action' => 'update', 'reason' => InstallPlanner::ADOPTED]);
    });

    it('adopts nothing it already records: the same hash is unchanged, or an update only for a new variant or settingsVersion', function () use ($hash, $settings) {
        $stored = fl_it_stored($settings, $hash);

        expect(InstallPlanner::decide('promo', $stored, null, $hash, 'default', 2))->toBe(['action' => 'unchanged', 'reason' => null])
            ->and(InstallPlanner::decide('promo', $stored, null, $hash, 'wide', 2))->toBe(['action' => 'update', 'reason' => null])
            ->and(InstallPlanner::decide('promo', $stored, null, $hash, 'default', 3))->toBe(['action' => 'update', 'reason' => null]);
    });

    it('compares hashes, not key order', function () use ($hash) {
        $reordered = fl_it_stored(['nodes' => ['title' => ['style' => ['fontWeight' => 'bold']]], 'toggles' => []], $hash);

        expect(InstallPlanner::decide('promo', $reordered, null, $hash, 'default', 2)['action'])->toBe('unchanged');
    });
});

describe('PresetManager::install with fakes', function () {
    it('adds every shipped preset with source default, its shippedHash and a StableUid uid', function () {
        $h = Harness::make();
        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir(fl_it_files())))->toArray();

        expect($report['ok'])->toBeTrue()->and($report['counts'])->toBe(['add' => 3]);

        $split = $h->manager()->byHandle('promo', 'split');
        expect($split->uid)->toBe(StableUid::forComponentPreset('promo', 'split'))
            ->and($split->source)->toBe(Preset::SOURCE_DEFAULT)
            ->and($split->shippedHash)->toBe(SettingsHasher::hash($split->settings))
            ->and($split->settingsVersion)->toBe(2)
            ->and($split->isModified())->toBeFalse()
            ->and($split->settings['toggles'])->toBe(['badge' => true])
            ->and(array_keys($h->config->values))->toContain('fieldsLibrary.componentPresets.promo.' . $split->uid);
    });

    it('is idempotent: a second run reports unchanged and writes nothing', function () {
        $h = Harness::make();
        $dir = Harness::shippedDir(fl_it_files());
        $h->manager()->install(ShippedPresets::load($dir));
        $writes = count($h->config->writes);

        $report = $h->manager()->install(ShippedPresets::load($dir))->toArray();

        expect($report['counts'])->toBe(['unchanged' => 3])->and(count($h->config->writes))->toBe($writes);
    });

    it('updates unmodified presets and skips modified ones when the shipped settings change', function () {
        $h = Harness::make();
        $h->manager()->install(ShippedPresets::load(Harness::shippedDir(fl_it_files())));
        $wide = $h->manager()->byHandle('promo', 'wide');
        $edited = $h->manager()->save($wide->with(['name' => 'My wide', 'settings' => ['nodes' => ['content' => ['style' => ['padding' => '0']]]]]));
        expect($edited->ok)->toBeTrue()->and($edited->preset->isModified())->toBeTrue();

        $files = fl_it_files('normal');
        $files['promo/wide.json']['settings']['nodes']['content']['style']['padding'] = '4';
        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir($files)))->toArray();
        $items = fl_it_items($report);

        expect($items['promo/split']['action'])->toBe('update')
            ->and($items['promo/wide']['action'])->toBe('skip')
            ->and($items['promo/wide']['reason'])->toContain('modified')
            ->and($items['badge/pill']['action'])->toBe('unchanged')
            ->and($report['ok'])->toBeTrue();

        $split = $h->manager()->byHandle('promo', 'split');
        expect($split->settings['nodes']['title']['style']['fontWeight'])->toBe('normal')
            ->and($split->shippedHash)->toBe(SettingsHasher::hash($split->settings))
            ->and($split->isModified())->toBeFalse()
            ->and($h->manager()->byHandle('promo', 'wide')->settings['nodes']['content']['style']['padding'])->toBe('0')
            ->and($h->manager()->byHandle('promo', 'wide')->name)->toBe('My wide');
    });

    it('adopts a library preset edited to what a newer version ships, writing its settings unchanged, and still skips one a value apart', function () {
        $h = Harness::make();
        $h->manager()->install(ShippedPresets::load(Harness::shippedDir(fl_it_files())));
        $caughtUp = ['nodes' => ['title' => ['style' => ['fontWeight' => 'normal']]]];
        $split = $h->manager()->save($h->manager()->byHandle('promo', 'split')->with(['settings' => $caughtUp]))->preset;
        $wide = $h->manager()->save($h->manager()->byHandle('promo', 'wide')->with(['settings' => ['nodes' => ['content' => ['style' => ['padding' => '0']]]]]))->preset;
        expect($split->isModified())->toBeTrue()->and($wide->isModified())->toBeTrue();

        $files = fl_it_files('normal');
        $files['promo/wide.json']['settings']['nodes']['content']['style']['padding'] = '4';
        $dir = Harness::shippedDir($files);
        $dry = fl_it_items($h->manager()->install(ShippedPresets::load($dir), true)->toArray());
        $items = fl_it_items($h->manager()->install(ShippedPresets::load($dir))->toArray());

        expect($dry['promo/split'])->toMatchArray(['action' => 'update', 'reason' => InstallPlanner::ADOPTED])
            ->and($items['promo/split'])->toMatchArray(['action' => 'update', 'reason' => InstallPlanner::ADOPTED])
            ->and($items['promo/wide'])->toMatchArray(['action' => 'skip', 'reason' => 'modified since it was installed']);
        $adopted = $h->manager()->byHandle('promo', 'split');
        expect(json_encode($adopted->settings))->toBe(json_encode($split->settings))
            ->and($adopted->shippedHash)->toBe(SettingsHasher::hash($adopted->settings))
            ->and($adopted->isModified())->toBeFalse()
            ->and($h->manager()->byHandle('promo', 'wide')->settings['nodes']['content']['style']['padding'])->toBe('0');
    });

    it('adopts an import\'s preset, shipped under its own uid, that the site set to what its file now declares', function () {
        $uid = '7b0c1c52-3d4e-4f60-8a71-92b3c4d5e6f7';
        $file = fn (string $weight): array => ['promo/hero.json' => ['uid' => $uid, 'name' => 'Hero', 'variant' => 'default', 'settings' => ['nodes' => ['title' => ['style' => ['fontWeight' => $weight]]]]]];
        $h = Harness::make();
        $h->manager()->install(ShippedPresets::load(Harness::shippedDir($file('bold'))));
        $edited = $h->manager()->save($h->manager()->byUid($uid)->with(['settings' => ['nodes' => ['title' => ['style' => ['fontWeight' => 'normal']]]]]))->preset;

        $items = fl_it_items($h->manager()->install(ShippedPresets::load(Harness::shippedDir($file('normal'))))->toArray());

        expect($items['promo/hero'])->toMatchArray(['action' => 'update', 'reason' => InstallPlanner::ADOPTED, 'uid' => $uid]);
        $adopted = $h->manager()->byUid($uid);
        expect(json_encode($adopted->settings))->toBe(json_encode($edited->settings))
            ->and($adopted->isModified())->toBeFalse();
    });

    it('keeps the name, handle and sortOrder a user gave an unmodified preset when updating it', function () {
        $h = Harness::make();
        $h->manager()->install(ShippedPresets::load(Harness::shippedDir(fl_it_files())));
        $split = $h->manager()->byHandle('promo', 'split');
        $h->manager()->save($split->with(['name' => 'Renamed', 'handle' => 'split-renamed', 'sortOrder' => 7]));

        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir(fl_it_files('normal'))))->toArray();
        $after = $h->manager()->byUid($split->uid);

        expect(fl_it_items($report)['promo/split']['action'])->toBe('update')
            ->and([$after->name, $after->handle, $after->sortOrder])->toBe(['Renamed', 'split-renamed', 7])
            ->and($after->settings['nodes']['title']['style']['fontWeight'])->toBe('normal');
    });

    it('reports a conflict, without writing, when a user preset holds a shipped handle', function () {
        $h = Harness::make();
        $h->create('promo', 'default', 'split');
        $writes = count($h->config->writes);

        $items = fl_it_items($h->manager()->install(ShippedPresets::load(Harness::shippedDir(['promo/split.json' => fl_it_files()['promo/split.json']])))->toArray());

        expect($items['promo/split']['action'])->toBe('conflict')->and(count($h->config->writes))->toBe($writes);
    });

    it('reports invalid files and settings, and still installs the valid ones', function () {
        $h = Harness::make();
        $files = fl_it_files() + [
            'promo/broken.json' => '{not json',
            'promo/bad-node.json' => ['name' => 'Bad', 'variant' => 'default', 'settings' => ['nodes' => ['nope' => ['extra' => 'x']]]],
            'promo/bad-variant.json' => ['name' => 'Bad', 'variant' => 'tall', 'settings' => []],
            'ghost/thing.json' => ['name' => 'Ghost', 'variant' => 'default', 'settings' => []],
        ];
        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir($files)))->toArray();
        $items = fl_it_items($report);

        expect($report['ok'])->toBeFalse()
            ->and($report['counts'])->toBe(['add' => 3, 'invalid' => 4])
            ->and($items['promo/broken']['errors'][0]['code'])->toBe(PresetManager::E_INVALID_TYPE)
            ->and($items['promo/bad-node']['errors'][0])->toMatchArray(['path' => 'settings.nodes.nope', 'code' => 'unknown_node'])
            ->and($items['promo/bad-variant']['errors'][0])->toMatchArray(['path' => 'variant', 'code' => 'unknown_variant'])
            ->and($items['ghost/thing']['errors'][0])->toMatchArray(['path' => 'component', 'code' => 'unknown_component'])
            ->and(count($h->repo->rows))->toBe(3);
    });

    it('lets a preset whose Brand is not active wait for it, writing nothing for it, and still fails what is invalid otherwise', function () {
        $h = Harness::make();
        // A token of another design system's Brand: an unknown value while that Brand is not loaded.
        $files = fl_it_files() + [
            'promo/other-system.json' => ['name' => 'Other', 'variant' => 'default', 'settings' => ['nodes' => ['title' => ['style' => ['fontWeight' => 'c-other-ink']]]]],
            'promo/broken.json' => '{not json',
            'badge/other-system.json' => ['name' => 'Other', 'variant' => 'default', 'settings' => ['nodes' => ['root' => ['style' => ['textColor' => 'c-other-ink']]]]],
        ];
        $inactive = static fn (string $component, array $errors, array $unknown): ?string => $component === 'promo' ? 'promo is imported from “Other” (OTHER).' : null;
        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir($files)), false, $inactive)->toArray();
        $items = fl_it_items($report);

        expect($items['promo/other-system'])->toMatchArray(['action' => PresetManager::BRAND_INACTIVE, 'reason' => 'Brand not active: promo is imported from “Other” (OTHER).'])
            ->and($items['promo/other-system'])->not->toHaveKey('errors')
            ->and($items['promo/broken']['action'])->toBe('invalid')
            ->and($items['badge/other-system']['action'])->toBe('invalid')
            ->and($report['counts'])->toEqual(['add' => 3, 'inactive' => 1, 'invalid' => 2])
            ->and($h->manager()->byHandle('promo', 'other-system'))->toBeNull()
            ->and(count($h->repo->rows))->toBe(3);

        unset($files['promo/broken.json'], $files['badge/other-system.json']);
        expect($h->manager()->install(ShippedPresets::load(Harness::shippedDir($files)), false, $inactive)->ok())->toBeTrue();
    });

    it('lets a preset wait when every value it fails on is a token of a saved Brand that is not active, as css/export does', function () {
        $h = Harness::make();
        // The site's own package (no lock) built on the Brand saved in ilumnia.json while another Brand is active.
        $files = fl_it_files() + [
            'badge/ilumnia.json' => ['name' => 'Ilumnia', 'variant' => 'default', 'settings' => ['nodes' => ['root' => ['style' => ['textColor' => 'ilumnia-ink']]]]],
            'badge/ilumnia-wrong.json' => ['name' => 'Ilumnia wrong', 'variant' => 'default', 'settings' => ['nodes' => ['root' => ['style' => ['textColor' => 'ilumnia-ink', 'shadow' => 'lg']]]]],
        ];
        $waiting = SavedBrands::waiting(static fn (string $component): ?string => null, SavedBrands::inactiveTokens(['ilumnia.json' => fl_sb_file('ILU', 'Ilumnia', 'ilumnia')], null));
        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir($files)), false, $waiting)->toArray();
        $items = fl_it_items($report);

        expect($items['badge/ilumnia'])->toMatchArray(['action' => PresetManager::BRAND_INACTIVE, 'reason' => "Brand not active: its values are tokens of the Brand saved in ilumnia.json (“Ilumnia”, ILU), whose Figma file is not the active Brand's."])
            ->and($items['badge/ilumnia'])->not->toHaveKey('errors')
            ->and($items['badge/ilumnia-wrong']['action'])->toBe('invalid')
            ->and($report['counts'])->toEqual(['add' => 3, 'inactive' => 1, 'invalid' => 1])
            ->and($h->manager()->byHandle('badge', 'ilumnia'))->toBeNull();

        unset($files['badge/ilumnia-wrong.json']);
        expect($h->manager()->install(ShippedPresets::load(Harness::shippedDir($files)), false, $waiting)->ok())->toBeTrue();
    });

    it('writes nothing on a dry run but reports the same decisions', function () {
        $h = Harness::make();
        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir(fl_it_files())), true)->toArray();

        expect($report['dryRun'])->toBeTrue()
            ->and($report['counts'])->toBe(['add' => 3])
            ->and($h->config->writes)->toBe([])
            ->and($h->repo->writes)->toBe([]);
    });

    it('refuses in read-only mode with a batch error and writes nothing', function () {
        $h = Harness::make();
        $h->canEdit = false;
        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir(fl_it_files())));

        expect($report->ok())->toBeFalse()
            ->and($report->errors()[0]['code'])->toBe(PresetManager::E_READ_ONLY)
            ->and($report->items())->toBe([])
            ->and($h->config->writes)->toBe([]);
    });

    it('still plans a dry run in read-only mode', function () {
        $h = Harness::make();
        $h->canEdit = false;

        expect($h->manager()->install(ShippedPresets::load(Harness::shippedDir(fl_it_files())), true)->counts())->toBe(['add' => 3]);
    });
});

describe('ShippedPresets::load', function () {
    it('defaults the handle to the file name and sortOrder to the file position per component', function () {
        $entries = ShippedPresets::load(Harness::shippedDir(fl_it_files()));
        $byFile = array_column($entries, null, 'file');

        expect(array_keys($byFile))->toBe(['badge/presets/pill.json', 'promo/presets/split.json', 'promo/presets/wide.json'])
            ->and($byFile['promo/presets/split.json']['handle'])->toBe('split')
            ->and($byFile['promo/presets/split.json']['sortOrder'])->toBe(0)
            ->and($byFile['promo/presets/wide.json']['sortOrder'])->toBe(1)
            ->and($byFile['badge/presets/pill.json']['sortOrder'])->toBe(0);
    });

    it('rejects a file whose component key disagrees with its directory', function () {
        $entries = ShippedPresets::load(Harness::shippedDir(['promo/x.json' => ['component' => 'badge', 'name' => 'X', 'variant' => 'default', 'settings' => []]]));

        expect($entries[0]['errors'][0]['path'])->toBe('component');
    });
});
