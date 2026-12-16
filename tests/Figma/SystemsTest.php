<?php

use celo4ever\fieldslibrary\figma\styles\StylePresetBuilder;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\render\OverlayPresetSource;

require_once __DIR__ . '/support.php';

// The design systems the fixtures run in, frozen beside them (docs/internal/figma/PLAN.md §30): the tests and the bench read
// a system's foundations, map, style presets and Brand from these files alone, never from the site, so a system the
// site no longer installs still measures as it was imported.

it('freezes every fixture\'s design system whole: foundations, map, a Brand file, and every style preset its map names', function (string $system) {
    $map = json_decode((string) file_get_contents(fl_fg_fixture("map-{$system}.json")), true, 512, JSON_THROW_ON_ERROR)['components'];
    $named = array_values(array_unique(array_column($map, 'preset')));
    $presets = is_file(fl_fg_fixture("presets-{$system}.json"))
        ? OverlayPresetSource::presetsOf(json_decode((string) file_get_contents(fl_fg_fixture("presets-{$system}.json")), true, 512, JSON_THROW_ON_ERROR))
        : [];

    expect(fl_fg_fixture("foundations-{$system}.json"))->toBeFile()
        ->and(fl_fg_fixture("brands/{$system}.json"))->toBeFile()
        ->and(array_map(static fn ($preset): string => $preset->uid, $presets))->toEqualCanonicalizing($named);
})->with(array_values(array_unique(array_column(fl_fg_cases(), 2))));

it('freezes each style preset with the keyboard looks figma/styles gives it now, its focus ring and press, so the bench measures the ring an import draws', function () {
    $library = new ComponentLibrary(fl_fg_registry(), ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'));
    $files = fl_fg_glob('presets-*.json');
    $stale = [];
    foreach ($files as $file) {
        foreach (json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['presets'] as $preset) {
            $definition = $library->get($preset['component']);
            $allowed = [];
            foreach ($definition->nodeIds('default') as $id) {
                $allowed[$id] = $definition->allowedGroups('default', $id) ?? [];
            }
            $nodes = $preset['settings']['nodes'];
            if (StylePresetBuilder::keyboardLooks(fl_fg_registry(), $preset['component'], $nodes, $allowed) !== $nodes) {
                $stale[] = basename($file) . ' ' . $preset['handle'];
            }
        }
    }

    // The public systems' files at least; the design kits' where the private repository is cloned (fl_fg_glob()).
    expect(count($files))->toBeGreaterThanOrEqual(2)
        ->and($stale)->toBe([]);
});
