<?php

use celo4ever\fieldslibrary\presets\ShippedPresets;

require_once dirname(__DIR__) . '/Manifest/support.php';

// ShippedPresets::loadDirs(): the shipped presets of given component directories, the ones that win their handles,
// so a site package that replaces a shipped component ships its own presets only.

// Pre:  $dir exists
// Post: writes $dir/presets/<handle>.json for each handle, a minimal preset of variant 'default'
function fl_spd_presets(string $dir, string ...$handles): string
{
    @mkdir("{$dir}/presets", 0777, true);
    foreach ($handles as $handle) {
        file_put_contents("{$dir}/presets/{$handle}.json", json_encode(['name' => ucfirst($handle), 'variant' => 'default', 'settings' => []]));
    }

    return $dir;
}

it('reads the presets of the directories it is given, by component then file name', function () {
    $plugin = fl_mf_tmp_dir('plugin');
    $site = fl_mf_tmp_dir('site');
    fl_spd_presets("{$plugin}/hero", 'split', 'centered');
    $cta = fl_spd_presets("{$plugin}/cta", 'banner');
    $siteHero = fl_spd_presets("{$site}/hero", 'own');

    $entries = ShippedPresets::loadDirs([$siteHero, $cta]);

    expect(array_map(static fn (array $e): string => "{$e['component']}/{$e['handle']}", $entries))->toBe(['cta/banner', 'hero/own'])
        ->and(array_column($entries, 'file'))->toBe(['cta/presets/banner.json', 'hero/presets/own.json'])
        ->and(array_column($entries, 'sortOrder'))->toBe([0, 0])
        ->and(array_merge(...array_column($entries, 'errors')))->toBe([]);
});

it('reads as load() does for the directories of one components folder', function () {
    $root = fl_mf_tmp_dir('components');
    fl_spd_presets("{$root}/hero", 'split', 'centered');
    fl_spd_presets("{$root}/cta", 'banner');

    expect(ShippedPresets::loadDirs(["{$root}/hero", "{$root}/cta"]))->toBe(ShippedPresets::load($root));
});
