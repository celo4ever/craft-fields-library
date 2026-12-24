<?php

use celo4ever\fieldslibrary\migrations\m261123_002000_fl_entry_editor as EntryEditor;
use celo4ever\fieldslibrary\presets\ContactLinesUpgrade;
use celo4ever\fieldslibrary\presets\HeadingChipUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\presets\AnimationSlotsUpgrade;
use celo4ever\fieldslibrary\presets\CardLinkUpgrade;
use celo4ever\fieldslibrary\presets\DividersUpgrade;
use celo4ever\fieldslibrary\presets\RunningTextUpgrade;
use celo4ever\fieldslibrary\presets\TemplateLooksUpgrade;
use celo4ever\fieldslibrary\presets\MarqueeControlUpgrade;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once __DIR__ . '/Support/surface-contract.php';
require_once __DIR__ . '/Support/motion-roles.php';

// The 2.17.0 entry editor migration (m261123_002000_fl_entry_editor): its DB-free parts.

// Pre:  $component/$handle is a shipped preset, or $settings stand in for its settings
// Post: returns it as a stored Preset, unmodified since install unless $modified
function fl_eem_preset(string $component, string $handle, ?array $settings = null, bool $modified = false, bool $isDefault = false): Preset
{
    $file = json_decode((string) file_get_contents(dirname(__DIR__, 2) . "/src/components/{$component}/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR);
    $settings ??= $file['settings'];
    $hash = celo4ever\fieldslibrary\presets\SettingsHasher::hash($settings);

    return new Preset((string) $file['uid'], $component, $file['variant'], $handle, $file['name'], 1, $settings, 0, Preset::SOURCE_DEFAULT, $modified ? 'other' : $hash, isDefault: $isDefault);
}

describe('upgrade', function () {
    it('turns every 2.16.0 shipped preset of the components it touches into its 2.17.0 file, whole, which 2.18.0\'s marquee control, 2.19.0\'s template looks, 2.21.0\'s dividers, 2.24.0\'s animation slots and 2.28.0\'s card links follow; the nav\'s phone menu option is presets/install\'s', function () {
        $without = static function (array $settings): array {
            unset($settings['options']['mobileDropdowns']);

            return $settings;
        };
        $checked = 0;
        foreach (glob(dirname(__DIR__) . '/fixtures/presets-2.16.0/*/*.json') as $fixture) {
            [$component, $handle] = [basename(dirname($fixture)), basename($fixture, '.json')];
            $old = json_decode((string) file_get_contents($fixture), true, 512, JSON_THROW_ON_ERROR)['settings'];
            if ($component === 'section' && in_array($handle, ['vertical-compact', 'band-light', 'band-grey', 'band-dark', 'band-brand'], true)) {
                // Folded in 2.23.0 (m261126_002600_fl_section_presets): no shipped file to compare with.
                continue;
            }
            $shipped = json_decode((string) file_get_contents(dirname(__DIR__, 2) . "/src/components/{$component}/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR)['settings'];
            $upgraded = EntryEditor::upgrade(fl_eem_preset($component, $handle, $old), null, false) ?? $old;
            $upgraded = MarqueeControlUpgrade::upgradeSettings($component, fl_eem_preset($component, $handle)->variant, $upgraded) ?? $upgraded;
            // The upgrades every rewrite applies (the nav's retired choices, the carousels' arrows), then 2.19.0's, 2.20.0's,
            // 2.21.0's, 2.24.0's and 2.28.0's.
            $upgraded = SettingsUpgrades::apply($component, fl_eem_preset($component, $handle)->variant, $upgraded)['settings'];
            $upgraded = TemplateLooksUpgrade::upgradeSettings($component, fl_eem_preset($component, $handle)->variant, $upgraded) ?? $upgraded;
            $upgraded = RunningTextUpgrade::upgradeSettings($component, fl_eem_preset($component, $handle)->variant, $upgraded) ?? $upgraded;
            $upgraded = DividersUpgrade::upgradeSettings($component, fl_eem_preset($component, $handle)->variant, $upgraded) ?? $upgraded;
            $upgraded = AnimationSlotsUpgrade::upgradeSettings($component, fl_eem_preset($component, $handle)->variant, $upgraded) ?? $upgraded;
            $upgraded = CardLinkUpgrade::upgradeSettings($component, fl_eem_preset($component, $handle)->variant, $upgraded) ?? $upgraded;
            if ("{$component}/{$handle}" === 'feature/split-showcase') {
                // Its checks took the accent's tone tokens after the secondary accent, which ships off, left them
                // transparent (2026-11-27): a shipped design change presets/install brings, which no upgrade makes.
                $upgraded['nodes']['check']['style'] = ['textColor' => 'ink-accent-strong', 'bgColor' => 'ink-surface-accent'] + $upgraded['nodes']['check']['style'];
            }
            $upgraded = fl_roles_apply($component, fl_eem_preset($component, $handle)->variant, fl_sc_apply($component, $handle, $upgraded));
            $upgraded = SettingsValidator::canonicalize(fl_mf_library()->get($component), fl_eem_preset($component, $handle)->variant, $upgraded, fl_mf_registry());
            $shipped = SettingsValidator::canonicalize(fl_mf_library()->get($component), fl_eem_preset($component, $handle)->variant, $shipped, fl_mf_registry());
            expect($without($upgraded))->toEqual($without($shipped), "{$component}/{$handle}");
            $checked++;
        }
        expect($checked)->toBe(58);
    });

    it('gives a stored preset the heading chip and the contact lines', function () {
        $hero = fl_eem_preset('hero', 'split', ['nodes' => []]);
        $footer = fl_eem_preset('footer', 'split-image', ['nodes' => ['phone' => ['style' => ['textStyle' => 'h3']]]]);

        expect(EntryEditor::upgrade($hero, null, false)['nodes'])->toBe(HeadingChipUpgrade::upgradeSettings('hero', ['nodes' => []])['nodes'])
            ->and(array_keys(EntryEditor::upgrade($footer, null, false)['nodes']))->toBe(['phone', ...array_keys(ContactLinesUpgrade::LINES)]);
    });

    it('drops «Vertical: None»\'s stray hover image when the site left it as installed, and keeps a site\'s own', function () {
        $settings = fl_eem_preset('section', 'vertical-none')->settings;
        $settings['nodes']['content']['bg'] = ['image' => null, 'hover' => EntryEditor::STRAY_HOVER];
        $installed = fl_eem_preset('section', 'vertical-none', $settings);
        $edited = fl_eem_preset('section', 'vertical-none', $settings, modified: true);

        expect(EntryEditor::upgrade($installed, null, false)['nodes']['content'])->not->toHaveKey('bg')
            ->and(EntryEditor::upgrade($edited, null, false))->toBeNull();
    });

    it('flattens the phone menu of the nav preset the Header shows, only when its switch was off and it sets no option', function () {
        $nav = fl_eem_preset('nav', 'links-left', ['nodes' => [], 'options' => ['openMode' => 'click']]);
        $set = fl_eem_preset('nav', 'links-left', ['nodes' => [], 'options' => ['mobileDropdowns' => 'expand']]);

        expect(EntryEditor::upgrade($nav, strtoupper($nav->uid), true)['options'])->toBe(['openMode' => 'click', 'mobileDropdowns' => 'flatten'])
            ->and(EntryEditor::upgrade($nav, $nav->uid, false))->toBeNull()
            ->and(EntryEditor::upgrade($nav, '00000000-0000-4000-8000-000000000000', true))->toBeNull()
            ->and(EntryEditor::upgrade($set, $set->uid, true))->toBeNull();
    });
});

describe('the Header switch', function () {
    it('flattens when every site that saved the switch saved it off, and keeps Expand for a Header nobody saved', function () {
        expect(EntryEditor::flattens([]))->toBeFalse()
            ->and(EntryEditor::flattens([null, '']))->toBeFalse()
            ->and(EntryEditor::flattens([false, null, '']))->toBeTrue()
            ->and(EntryEditor::flattens([false, true]))->toBeFalse()
            ->and(EntryEditor::flattens(['1']))->toBeFalse()
            ->and(EntryEditor::flattens([1]))->toBeFalse();
    });

    it('reads the Header\'s preset as stored when it names a nav preset, else the nav\'s default, in lower case', function () {
        $known = static fn (string $uid): bool => strtolower($uid) === '474c3672-3f18-4571-b84d-56c24fb407c5';

        expect(EntryEditor::headerPreset(['474C3672-3F18-4571-B84D-56C24FB407C5'], 'DEFAULT-UID', $known))->toBe('474c3672-3f18-4571-b84d-56c24fb407c5')
            ->and(EntryEditor::headerPreset(['11111111-1111-4111-8111-111111111111'], 'DEFAULT-UID', $known))->toBe('default-uid')
            ->and(EntryEditor::headerPreset([null, ''], 'default-uid', $known))->toBe('default-uid')
            ->and(EntryEditor::headerPreset([], null, $known))->toBeNull();
    });

    it('reads the primary site\'s value first', function () {
        $rows = [['siteId' => 2, 'raw' => 'b'], ['siteId' => 1, 'raw' => 'a'], ['siteId' => 3, 'raw' => 'c']];

        expect(array_column(EntryEditor::primaryFirst($rows, 1), 'raw'))->toBe(['a', 'b', 'c']);
    });

    it('marks a flattened preset as the site\'s change, its shipped hash the settings it had with Expand', function () {
        $nav = fl_eem_preset('nav', 'links-left');
        $flattened = $nav->with(['settings' => ['options' => ['mobileDropdowns' => 'flatten'] + $nav->settings['options']] + $nav->settings]);
        $marked = EntryEditor::markedFlat($flattened->with(['shippedHash' => $flattened->settingsHash()]));

        expect($marked?->isModified())->toBeTrue()
            ->and($marked?->shippedHash)->toBe($flattened->with(['settings' => ['options' => ['mobileDropdowns' => 'expand'] + $flattened->settings['options']] + $flattened->settings])->settingsHash())
            ->and(EntryEditor::markedFlat($nav))->toBeNull();
    });
});

describe('the Section fold', function () {
    it('names the four «No Title» presets and their spacing presets, and renames the ones it keeps as shipped (Compact folded and the others renamed again in 2.23.0)', function () {
        $handle = static fn (string $uid): ?string => array_values(array_filter(
            glob(dirname(__DIR__, 2) . '/src/components/section/presets/*.json'),
            static fn (string $f): bool => json_decode((string) file_get_contents($f), true)['uid'] === $uid,
        ))[0] ?? null;

        expect(array_map(static fn (string $into): ?string => $handle($into) === null ? null : basename($handle($into), '.json'), array_values(EntryEditor::FOLDED)))
            ->toBe(['vertical-none', null, 'vertical-default', 'vertical-wide'])
            ->and(array_map(static fn (string $uid): ?string => $handle($uid), array_keys(EntryEditor::FOLDED)))->toBe([null, null, null, null])
            ->and(array_map(static fn (string $uid): ?string => $handle($uid) === null ? null : json_decode((string) file_get_contents($handle($uid)), true)['name'], array_keys(EntryEditor::RENAMED)))
            ->toBe(['None', null, 'Space above', 'Space above wide']);
    });

    it('folds a «No Title» preset as shipped whose blocks show no heading, and keeps a modified one, one whose blocks have heading text, or one without its spacing preset', function () {
        $noTitle = static fn (string $uid, bool $modified = false): Preset => new Preset($uid, 'section', 'default', 'x-' . substr($uid, 0, 4), 'X', 1, ['nodes' => []], 0, Preset::SOURCE_DEFAULT, $modified ? 'other' : celo4ever\fieldslibrary\presets\SettingsHasher::hash(['nodes' => []]));
        [$none, $compact, $default, $wide] = array_keys(EntryEditor::FOLDED);
        $into = fl_eem_preset('section', 'vertical-none');
        $edited = fl_eem_preset('section', 'vertical-none', modified: true);
        $intos = [$none => $into, $compact => $into, $default => $into, $wide => $edited];
        $result = EntryEditor::folded([$noTitle($none), $noTitle($compact, true), $noTitle($default), $noTitle($wide)], $intos, static fn (Preset $p): bool => $p->uid === $default);

        expect(array_map(static fn (Preset $p): string => $p->uid, $result['fold']))->toBe([$none])
            ->and(array_map(static fn (Preset $p): string => $p->uid, $result['keep']))->toBe([$compact, $default, $wide])
            ->and(EntryEditor::folded([$noTitle($none)], [$none => null], static fn (): bool => false)['keep'])->toHaveCount(1);
    });

    it('renames a spacing preset still named as shipped, and keeps a site\'s own name', function () {
        [$none, $compact] = array_keys(EntryEditor::RENAMED);
        $named = static fn (string $uid, string $name): Preset => new Preset($uid, 'section', 'default', 'h', $name, 1, ['nodes' => []], 0, Preset::SOURCE_DEFAULT, null);

        expect(array_map(static fn (Preset $p): string => $p->name, EntryEditor::renamed([$named($none, 'Vertical: None'), $named($compact, 'Our compact band')])))->toBe(['Space above: None']);
    });
});

describe('the migration', function () {
    it('is the plugin schema 2.17.0, which the plugin declares, and writes Project Config only below it', function () {
        preg_match('/public string \$schemaVersion = \'([0-9.]+)\';/', (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php'), $schema);

        expect(EntryEditor::SCHEMA_VERSION)->toBe('2.17.0')
            ->and(version_compare($schema[1] ?? '0', '2.17.0', '>='))->toBeTrue()
            ->and(EntryEditor::configPending('2.16.0'))->toBeTrue()
            ->and(EntryEditor::configPending('2.17.0'))->toBeFalse();
    });

    it('refuses to be reverted, naming its rollback snapshot', function () {
        ob_start();
        $down = (new ReflectionClass(EntryEditor::class))->newInstanceWithoutConstructor()->safeDown();
        $out = (string) ob_get_clean();

        expect($down)->toBeFalse()->and($out)->toContain('pre-entry-editor');
    });
});
