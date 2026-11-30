<?php

use craft\db\Migration;
use celo4ever\fieldslibrary\migrations\m261126_002600_fl_section_presets as Fold;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ShippedPresets;

// The 2.23.0 Section presets (docs/specs/DIVIDERS.md): Compact folds into Space above, Light and Grey into Slant band,
// Dark and Brand into Wave band, and the kept presets take names that say their look. The DB-free part of the
// migration: which stored presets fold, the schema it runs at, and the shipped set it leaves.

// Pre:  $uid is a key of Fold::FOLDED
// Post: returns a stored Section preset with $uid as it was shipped (its settings hash its shippedHash), $changes applied
function fl_sp_stored(string $uid, array $changes = []): Preset
{
    $settings = ['nodes' => ['section' => ['style' => ['paddingTop' => 'section']]]];
    $preset = new Preset($uid, 'section', 'default', 'folded-' . substr($uid, 0, 4), 'Folded', 1, $settings, 0, Preset::SOURCE_DEFAULT, null);

    return $preset->with(['shippedHash' => $preset->settingsHash()])->with($changes);
}

describe('folded', function () {
    it('folds every Compact and colour band preset stored as it was shipped, when its target is stored', function () {
        $result = Fold::folded(array_map('fl_sp_stored', array_keys(Fold::FOLDED)), static fn (): bool => true);

        expect(array_map(static fn (Preset $preset): string => $preset->uid, $result['fold']))->toBe(array_keys(Fold::FOLDED))
            ->and($result['keep'])->toBe([]);
    });

    it('keeps one the site edited, made the Section\'s default or whose target is not stored', function () {
        [$compact, $light, $grey, $dark] = array_keys(Fold::FOLDED);
        $edited = fl_sp_stored($compact)->with(['settings' => ['nodes' => ['section' => ['style' => ['paddingTop' => 'lg']]]]]);
        $default = fl_sp_stored($light, ['isDefault' => true]);
        $held = static fn (string $uid): bool => $uid !== Fold::WAVE_BAND;
        $result = Fold::folded([$edited, $default, fl_sp_stored($grey), fl_sp_stored($dark)], $held);

        expect(array_map(static fn (Preset $preset): string => $preset->uid, $result['fold']))->toBe([$grey])
            ->and(array_map(static fn (Preset $preset): string => $preset->uid, $result['keep']))->toBe([$compact, $light, $dark]);
    });
});

describe('migration', function () {
    it('runs as the 2.23.0 migration, which the plugin declares, and refuses to go down', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261126_002600_fl_section_presets.php');

        expect(Fold::SCHEMA_VERSION)->toBe('2.23.0')
            ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
            ->and(version_compare($declared[1], '2.23.0', '>='))->toBeTrue()
            ->and(is_subclass_of(Fold::class, Migration::class))->toBeTrue()
            ->and(Fold::configPending('2.22.0'))->toBeTrue()
            ->and(Fold::configPending('2.23.0'))->toBeFalse()
            ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
            ->and($source)->toContain('pre-section-presets');
    });

    it('ships the targets under their new names, Space above the Section\'s default, and no preset it folds', function () {
        $shipped = array_values(array_filter(ShippedPresets::load(dirname(__DIR__, 2) . '/src/components'), static fn (array $entry): bool => $entry['component'] === 'section'));
        $byUid = array_column($shipped, null, 'uid');

        expect(array_intersect(array_column($shipped, 'uid'), array_keys(Fold::FOLDED)))->toBe([])
            ->and(array_map(static fn (array $names): string => $names[1], Fold::RENAMED))->toBe(array_map(static fn (string $uid): string => $byUid[$uid]['name'], array_combine(array_keys(Fold::RENAMED), array_keys(Fold::RENAMED))))
            ->and($byUid[Fold::SLANT_BAND]['name'])->toBe('Slant band')
            ->and(array_column(array_filter($shipped, static fn (array $entry): bool => $entry['isDefault']), 'uid'))->toBe([Fold::SPACE_ABOVE]);
    });

    it('draws each shape band\'s divider at its bottom only, Wave band its wave and Slant band its slant', function () {
        $shipped = array_column(array_values(array_filter(ShippedPresets::load(dirname(__DIR__, 2) . '/src/components'), static fn (array $entry): bool => $entry['component'] === 'section')), null, 'uid');

        foreach ([Fold::WAVE_BAND => 'wave', Fold::SLANT_BAND => 'slant'] as $uid => $shape) {
            $nodes = $shipped[$uid]['settings']['nodes'];
            expect($nodes['dividerTop']['style']['visibility'] ?? null)->toBe('hidden', $uid)
                ->and($nodes['dividerBottom']['style']['visibility'] ?? null)->toBeNull()
                ->and($nodes['dividerBottom']['style']['shape'])->toBe($shape);
        }
    });
});
