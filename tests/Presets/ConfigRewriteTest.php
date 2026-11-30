<?php

use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;

// The settings migrations' rewrite of the stored presets (presets\ConfigRewrite): what one preset's upgrade leads to.
// An upgraded preset is written; one that no longer validates stops the rewrite when its component is the plugin's
// own (the shipped upgrade is wrong) and is left as it was when the component is the site's, so a developer's
// component never blocks a plugin upgrade.

it('writes an upgraded preset, whatever its component', function () {
    $next = new Preset('d2a5c7e0-0000-4000-8000-000000000001', 'hero', 'default', 'split', 'Split', 1, ['nodes' => []]);

    expect(ConfigRewrite::outcome($next, true))->toBe(ConfigRewrite::WRITE)
        ->and(ConfigRewrite::outcome($next, false))->toBe(ConfigRewrite::WRITE);
});

it('stops at a preset of the plugin\'s own component that does not validate upgraded', function () {
    expect(ConfigRewrite::outcome(null, true))->toBe(ConfigRewrite::BLOCK);
});

it('leaves a preset of the site\'s own component, or of one no longer there, as it was', function () {
    expect(ConfigRewrite::outcome(null, false))->toBe(ConfigRewrite::KEEP);
});

it('keeps an unmodified preset unmodified only where its shipped file is upgraded too: the plugin\'s own component', function () {
    $before = new Preset('d2a5c7e0-0000-4000-8000-000000000002', 'hero', 'default', 'split', 'Split', 1, ['nodes' => ['title' => ['style' => ['textColor' => 'neutral-800']]]]);
    $before = $before->with(['shippedHash' => $before->settingsHash()]);
    $next = $before->with(['settings' => ['nodes' => ['title' => ['style' => ['textColor' => 'neutral-900']]]]]);

    expect(ConfigRewrite::tracked($before, $next, true)->isModified())->toBeFalse()
        ->and(ConfigRewrite::tracked($before, $next, false)->isModified())->toBeTrue()
        ->and(ConfigRewrite::tracked($before, $next, false)->shippedHash)->toBe($before->shippedHash);
});
