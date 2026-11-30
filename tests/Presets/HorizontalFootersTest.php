<?php

use craft\db\Migration;
use celo4ever\fieldslibrary\migrations\m261111_001300_fl_horizontal_footers as Fold;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\services\ContentMove;

// The 2.10.0 footers (docs/specs/LAYOUT.md): the four Spacious — Horizontal presets fold into Spacious. The DB-free part
// of the migration: which stored presets fold, the content rewrite, the schema it runs at, and the shipped set it
// leaves. The stored presets are the reference site's at schema 2.5.0 (tests/fixtures/presets-2.5.0/stored).

// Pre:  $handle is a footer preset of the 2.5.0 stored fixtures
// Post: returns it as the Preset the site stores, $changes applied
function fl_hf_stored(string $handle, array $changes = []): Preset
{
    $data = json_decode((string) file_get_contents(dirname(__DIR__) . "/fixtures/presets-2.5.0/stored/footer/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR);
    $preset = new Preset($data['uid'], 'footer', $data['variant'], $data['handle'], $data['handle'], 1, $data['settings'], 0, Preset::SOURCE_DEFAULT, $data['shippedHash']);

    return $preset->with($changes);
}

const FL_HF_HORIZONTAL = ['spacious-horizontal-none', 'spacious-horizontal-compact', 'spacious-horizontal-default', 'spacious-horizontal-wide'];

describe('folded', function () {
    it('folds every Horizontal preset the reference site stores as it was shipped', function () {
        $horizontal = array_map('fl_hf_stored', FL_HF_HORIZONTAL);
        $result = Fold::folded(fl_hf_stored('spacious', ['isDefault' => true]), $horizontal);

        expect(array_map(static fn (Preset $preset): string => $preset->uid, $result['fold']))->toBe(Fold::FOLDED)
            ->and($result['keep'])->toBe([]);
    });

    it('keeps a Horizontal preset the site edited, or made the footer\'s default, and every one when Spacious is not stored', function () {
        $wide = fl_hf_stored('spacious-horizontal-wide');
        $edited = $wide->with(['settings' => ['nodes' => ['footer' => ['style' => ['bgColor' => 'black']]]]]);
        $default = fl_hf_stored('spacious-horizontal-none', ['isDefault' => true]);
        $mine = fl_hf_stored('spacious-horizontal-default', ['shippedHash' => null]);
        $result = Fold::folded(fl_hf_stored('spacious'), [$edited, $default, $mine, fl_hf_stored('spacious-horizontal-compact')]);

        expect(array_map(static fn (Preset $preset): string => $preset->handle, $result['fold']))->toBe(['spacious-horizontal-compact'])
            ->and(array_map(static fn (Preset $preset): string => $preset->handle, $result['keep']))->toBe(['spacious-horizontal-wide', 'spacious-horizontal-none', 'spacious-horizontal-default'])
            ->and(Fold::folded(null, [$wide])['keep'])->toBe([$wide]);
    });
});

describe('ContentMove::rewrite', function () {
    $field = '0b047827-326f-4842-b839-8bc097ae9b13';
    $other = '3b1188f6-8b9b-4f00-ba41-92ee980c7fbf';
    $map = [Fold::FOLDED[3] => Fold::INTO];

    it('names the new preset under the given keys, any case and surrounding spaces, and leaves every other value', function () use ($field, $other, $map) {
        $content = [$field => ' ' . strtoupper(Fold::FOLDED[3]) . ' ', $other => Fold::FOLDED[3], 'title' => 'Footer'];

        expect(ContentMove::rewrite($content, [$field], $map))->toBe([$field => Fold::INTO, $other => Fold::FOLDED[3], 'title' => 'Footer']);
    });

    it('returns null when no value changes, so a second run writes nothing', function () use ($field, $map) {
        $moved = ContentMove::rewrite([$field => Fold::FOLDED[3]], [$field], $map);

        expect(ContentMove::rewrite($moved, [$field], $map))->toBeNull()
            ->and(ContentMove::rewrite([$field => Fold::FOLDED[0]], [$field], $map))->toBeNull()
            ->and(ContentMove::rewrite([$field => ['not' => 'a uid']], [$field], $map))->toBeNull()
            ->and(ContentMove::rewrite([], [$field], $map))->toBeNull();
    });
});

describe('migration', function () {
    it('runs as the 2.10.0 migration, which the plugin declares, and refuses to go down', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261111_001300_fl_horizontal_footers.php');

        expect(Fold::SCHEMA_VERSION)->toBe('2.10.0')
            ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
            ->and(version_compare($declared[1], '2.10.0', '>='))->toBeTrue()
            ->and(is_subclass_of(Fold::class, Migration::class))->toBeTrue()
            ->and(Fold::configPending(null))->toBeTrue()
            ->and(Fold::configPending('2.9.0'))->toBeTrue()
            ->and(Fold::configPending('2.10.0'))->toBeFalse()
            ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
            ->and($source)->toContain('pre-horizontal-footers');
    });

    it('leaves Spacious the footer\'s default, and ships no preset it folds', function () {
        $shipped = ShippedPresets::load(dirname(__DIR__, 2) . '/src/components');
        $footers = array_values(array_filter($shipped, static fn (array $entry): bool => $entry['component'] === 'footer'));
        $defaults = array_values(array_filter($footers, static fn (array $entry): bool => $entry['isDefault']));

        expect(array_map(static fn (array $entry): array => [$entry['handle'], $entry['uid']], $defaults))->toBe([['spacious', Fold::INTO]])
            ->and(array_intersect(array_column($shipped, 'uid'), Fold::FOLDED))->toBe([]);
    });
});
