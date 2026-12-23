<?php

use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\figma\build\NodeHistory;
use celo4ever\fieldslibrary\presets\BatchReport;
use celo4ever\fieldslibrary\presets\ImportNewParts;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\SettingsHasher;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// An import's edited preset takes the parts a rebuild added since it was saved (src/presets/ImportNewParts.php): the
// lock's since says which build each part came in, the stored preset's settingsVersion which build it was saved at.
// The inline 'promo' stands for the import: its manifest is at settings version 2, and its Badge came in at 2.

const FL_INP_DEFAULT = '7c0e4a51-9d0b-4a8e-9c3f-2b6f1d4e8a10';
const FL_INP_COPY = '3f9a2c71-5b4e-4d6a-8f1c-0e2d7b9a6c54';
const FL_INP_FILE = ['nodes' => ['title' => ['style' => ['textColor' => 'white']], 'badge' => ['style' => ['fontWeight' => 'bold', 'textColor' => 'black']]]];
// The site made the title black in the editor; the badge did not exist when it saved.
const FL_INP_EDITED = ['nodes' => ['title' => ['style' => ['textColor' => 'black']]]];
const FL_INP_SHIPPED = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const FL_INP_LOCK = ['nodes' => ['content' => ['base' => '1:1'], 'title' => ['base' => '1:2'], 'badge' => ['base' => '1:3'], 'button' => ['base' => '1:4']], 'version' => 2, 'since' => ['badge' => 2]];

// Pre:  $files maps a preset file's handle => [uid, name, settings]; $lock is what figma.lock.json holds but its handle
// Post: returns a directory holding promo/presets/<handle>.json for each and promo/figma.lock.json, as an import's
//       package lies under the site's components
function fl_inp_package(array $files, array $lock): string
{
    $presets = [];
    foreach ($files as $handle => [$uid, $name, $settings]) {
        $presets["promo/{$handle}.json"] = ['component' => 'promo', 'handle' => $handle, 'name' => $name, 'variant' => 'default', 'uid' => $uid, 'settings' => $settings];
    }
    $dir = Harness::shippedDir($presets);
    file_put_contents("{$dir}/promo/figma.lock.json", json_encode(['handle' => 'promo'] + $lock));

    return $dir;
}

// Pre:  $uid is a version-4 UUID
// Post: the promo preset $uid is stored as Project Config from another environment holds it: saved at settings version
//       $version with $settings, installed with $shippedHash (null: never installed from a file)
function fl_inp_stored(Harness $h, string $uid, string $handle, int $version, array $settings, ?string $shippedHash, string $name = 'Default'): void
{
    $h->config->applyExternal(Preset::configPath('promo', $uid), [
        'handle' => $handle, 'name' => $name, 'variant' => 'default', 'settingsVersion' => $version, 'settings' => $settings,
        'sortOrder' => 1, 'source' => $shippedHash === null ? 'user' : 'default', 'shippedHash' => $shippedHash,
    ]);
}

// Pre:  $dir is fl_inp_package()'s
// Post: returns the install report of its presets, followed as the presets service follows an import
function fl_inp_install(Harness $h, string $dir, bool $dryRun = false): BatchReport
{
    $report = $h->manager()->install(ShippedPresets::load($dir), $dryRun);
    Presets::followImport($h->manager(), "{$dir}/promo", 'promo', $report);

    return $report;
}

it('takes from the file only the parts above the preset\'s version that it lacks, with their samples, and nothing else', function () {
    $stored = ['nodes' => ['title' => ['style' => ['textColor' => 'black']], 'badge' => ['style' => ['textColor' => 'white']]], 'samples' => ['visual' => 'a']];
    $file = [
        'nodes' => ['title' => ['style' => ['textColor' => 'white']], 'badge' => ['style' => ['textColor' => 'black']], 'icon' => ['style' => ['textColor' => 'black']], 'frame' => ['style' => ['padding' => '4']]],
        'samples' => ['icon' => 'b', 'visual' => 'c'],
    ];
    $since = ['badge' => 2, 'icon' => 3, 'frame' => 2, 'ghost' => 3];

    expect(ImportNewParts::unseen($stored, 1, $since))->toBe(['icon', 'frame', 'ghost'])
        ->and(ImportNewParts::unseen($stored, 2, $since))->toBe(['icon', 'ghost'])
        ->and(ImportNewParts::settings($stored, 1, $since, $file))->toBe(['settings' => [
            'nodes' => ['title' => ['style' => ['textColor' => 'black']], 'badge' => ['style' => ['textColor' => 'white']], 'icon' => ['style' => ['textColor' => 'black']], 'frame' => ['style' => ['padding' => '4']]],
            'samples' => ['visual' => 'a', 'icon' => 'b'],
        ], 'nodes' => ['icon', 'frame']])
        ->and(ImportNewParts::settings($stored, 3, $since, $file))->toBeNull();
});

it('gives an edited preset the part a rebuild added since it was saved, keeps every value it set, and writes nothing on a second run', function () {
    $h = Harness::make();
    $dir = fl_inp_package(['default' => [FL_INP_DEFAULT, 'Default', FL_INP_FILE]], FL_INP_LOCK);
    fl_inp_stored($h, FL_INP_DEFAULT, 'default', 1, FL_INP_EDITED, FL_INP_SHIPPED);
    $report = fl_inp_install($h, $dir);
    $stored = $h->manager()->byUid(FL_INP_DEFAULT);

    expect(array_column($report->items(), 'action'))->toBe(['skip', 'complete'])
        ->and($report->items()[1])->toBe(['action' => 'complete', 'component' => 'promo', 'handle' => 'default', 'uid' => FL_INP_DEFAULT, 'reason' => 'new since it was saved: badge'])
        ->and($stored->settings['nodes']['title'])->toBe(['style' => ['textColor' => 'black']])
        ->and($stored->settings['nodes']['badge']['style'])->toEqual(['fontWeight' => 'bold', 'textColor' => 'black'])
        ->and([$stored->settingsVersion, $stored->shippedHash, $stored->name, $stored->isModified()])->toBe([2, FL_INP_SHIPPED, 'Default', true]);

    $values = $h->config->values;
    $again = fl_inp_install($h, $dir);

    expect(array_column($again->items(), 'action'))->toBe(['skip'])
        ->and($h->config->values)->toBe($values);
});

it('gives a preset edited before its lock kept parts only the part a rebuild adds, and keeps a part it shipped as the site styled or cleared it', function () {
    // Built before the lock kept its parts: content and title are Figma's nodes, the badge a part its preset styles.
    $old = fl_inp_package(['default' => [FL_INP_DEFAULT, 'Default', FL_INP_FILE]], ['nodes' => ['content' => ['base' => '1:1'], 'title' => ['base' => '1:2']]]);
    $before = Rebuild::earlierLock("{$old}/promo");
    // The rebuild adds the button under the content. Read without its parts, the lock would count the badge as new too.
    $history = NodeHistory::next($before, ['content', 'title', 'badge', 'button']);

    expect($before['parts'])->toBe(['badge'])
        ->and(NodeHistory::next(array_diff_key($before, ['parts' => true]), ['content', 'title', 'badge', 'button'])['since'])->toBe(['badge' => 2, 'button' => 2])
        ->and($history)->toBe(['version' => 2, 'since' => ['button' => 2]]);

    $file = ['nodes' => FL_INP_FILE['nodes'] + ['button' => ['style' => ['textColor' => 'white']]]];
    $dir = fl_inp_package(['default' => [FL_INP_DEFAULT, 'Default', $file]], ['nodes' => $before['nodes'], 'parts' => ['badge', 'button']] + NodeHistory::lock($history));
    // One site restyled the badge; the other cleared it, which the store keeps as no badge at all.
    $styled = Harness::make();
    fl_inp_stored($styled, FL_INP_DEFAULT, 'default', 1, ['nodes' => FL_INP_EDITED['nodes'] + ['badge' => ['style' => ['textColor' => 'white']]]], FL_INP_SHIPPED);
    $cleared = Harness::make();
    fl_inp_stored($cleared, FL_INP_DEFAULT, 'default', 1, FL_INP_EDITED, FL_INP_SHIPPED);

    expect(fl_inp_install($styled, $dir)->items()[1]['reason'])->toBe('new since it was saved: button')
        ->and(fl_inp_install($cleared, $dir)->items()[1]['reason'])->toBe('new since it was saved: button')
        ->and($styled->manager()->byUid(FL_INP_DEFAULT)->settings['nodes'])->toEqual(['title' => ['style' => ['textColor' => 'black']], 'badge' => ['style' => ['textColor' => 'white']], 'button' => ['style' => ['textColor' => 'white']]])
        ->and($cleared->manager()->byUid(FL_INP_DEFAULT)->settings['nodes'])->toEqual(['title' => ['style' => ['textColor' => 'black']], 'button' => ['style' => ['textColor' => 'white']]]);
});

it('says in a dry run which parts it would give, and writes nothing', function () {
    $h = Harness::make();
    $dir = fl_inp_package(['default' => [FL_INP_DEFAULT, 'Default', FL_INP_FILE]], FL_INP_LOCK);
    fl_inp_stored($h, FL_INP_DEFAULT, 'default', 1, FL_INP_EDITED, FL_INP_SHIPPED);
    $values = $h->config->values;
    $dry = fl_inp_install($h, $dir, true);

    expect(array_column($dry->items(), 'action'))->toBe(['skip', 'complete'])
        ->and($h->config->values)->toBe($values)
        ->and($h->manager()->byUid(FL_INP_DEFAULT)->settings['nodes'])->not->toHaveKey('badge');
});

it('leaves a preset the run updates, one saved after the part came, a part it holds, and a preset whose file does not validate', function () {
    $dir = fl_inp_package(['default' => [FL_INP_DEFAULT, 'Default', FL_INP_FILE]], FL_INP_LOCK);

    // Unmodified: the install writes the whole file, the part with it.
    $unmodified = Harness::make();
    fl_inp_stored($unmodified, FL_INP_DEFAULT, 'default', 1, FL_INP_EDITED, SettingsHasher::hash(FL_INP_EDITED));

    // Saved after the part came: the site left the badge without a look, or cleared it.
    $cleared = Harness::make();
    fl_inp_stored($cleared, FL_INP_DEFAULT, 'default', 2, FL_INP_EDITED, FL_INP_SHIPPED);

    $held = Harness::make();
    fl_inp_stored($held, FL_INP_DEFAULT, 'default', 1, ['nodes' => FL_INP_EDITED['nodes'] + ['badge' => ['style' => ['textColor' => 'white']]]], FL_INP_SHIPPED);

    $invalid = Harness::make();
    fl_inp_stored($invalid, FL_INP_DEFAULT, 'default', 1, FL_INP_EDITED, FL_INP_SHIPPED);
    $teal = fl_inp_package(['default' => [FL_INP_DEFAULT, 'Default', ['nodes' => ['title' => ['style' => ['textColor' => 'teal']]] + FL_INP_FILE['nodes']]]], FL_INP_LOCK);

    expect(array_column(fl_inp_install($unmodified, $dir, true)->items(), 'action'))->toBe(['update'])
        ->and(array_column(fl_inp_install($cleared, $dir)->items(), 'action'))->toBe(['skip'])
        ->and($cleared->manager()->byUid(FL_INP_DEFAULT)->settings['nodes'])->not->toHaveKey('badge')
        ->and(array_column(fl_inp_install($held, $dir)->items(), 'action'))->toBe(['skip'])
        ->and($held->manager()->byUid(FL_INP_DEFAULT)->settings['nodes']['badge'])->toBe(['style' => ['textColor' => 'white']])
        ->and(array_column(fl_inp_install($invalid, $teal)->items(), 'action'))->toBe(['invalid']);
});

it('lists a preset with no file of its own that lacks the part, and never writes it', function () {
    $h = Harness::make();
    $dir = fl_inp_package(['default' => [FL_INP_DEFAULT, 'Default', FL_INP_FILE]], FL_INP_LOCK);
    fl_inp_stored($h, FL_INP_COPY, 'default-copy', 1, FL_INP_EDITED, null, 'Default (copy)');
    $report = fl_inp_install($h, $dir);
    $copy = $h->manager()->byUid(FL_INP_COPY);

    expect(array_column($report->items(), 'action'))->toBe(['add', 'incomplete'])
        ->and($report->items()[1])->toBe(['action' => 'incomplete', 'component' => 'promo', 'handle' => 'default-copy', 'uid' => FL_INP_COPY, 'reason' => 'new since it was saved: badge; it has no preset file to take them from: give them a look in the editor'])
        ->and($report->ok())->toBeTrue()
        ->and([$copy->settings['nodes'], $copy->settingsVersion])->toBe([FL_INP_EDITED['nodes'], 1]);
});

it('gives the part before it follows a Figma option renamed, since the rename saves the preset at the current version', function () {
    $h = Harness::make();
    $dir = fl_inp_package(['default' => [FL_INP_DEFAULT, 'Dark', FL_INP_FILE]], FL_INP_LOCK + ['names' => ['default' => ['Default']]]);
    fl_inp_stored($h, FL_INP_DEFAULT, 'default', 1, FL_INP_EDITED, FL_INP_SHIPPED);
    $report = fl_inp_install($h, $dir);
    $stored = $h->manager()->byUid(FL_INP_DEFAULT);

    expect(array_column($report->items(), 'action'))->toBe(['skip', 'complete', 'rename'])
        ->and($stored->name)->toBe('Dark')
        ->and($stored->settings['nodes'])->toHaveKey('badge');
});
