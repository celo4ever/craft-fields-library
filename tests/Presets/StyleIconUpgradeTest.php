<?php

use craft\db\Migration;
use celo4ever\fieldslibrary\migrations\m261026_001000_fl_style_icon as StyleIcon;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\presets\StyleIconUpgrade;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// The 2.8.0 style icon (docs/specs/P13-STYLE-ICON.md): a button or link style's icon options become its «Icon»
// element, every stored style as it renders.

// Pre:  $options and $button are a 2.7 button style's options and button style
// Post: returns its settings
function fl_siu_settings(array $options, array $button = []): array
{
    return ['nodes' => ['button' => ['style' => $button + ['bgColor' => 'primary-500']]], 'toggles' => [], 'options' => $options, 'refs' => [], 'samples' => []];
}

describe('the style icon upgrade (schema 2.8.0)', function () {
    it('hides the «Icon» of a style with no icon, and drops its old options', function () {
        $next = StyleIconUpgrade::upgradeSettings('button-style', fl_siu_settings(['icon' => 'none', 'iconPosition' => 'right']));

        expect($next['nodes'])->toBe(['button' => ['style' => ['bgColor' => 'primary-500']], 'icon' => ['style' => ['visibility' => 'hidden']]])
            ->and($next['options'])->toBe([]);
    });

    it('shows the icon of a style with one, first in the row when it was on the left, its iconGap its gap and the old default the gap 2', function () {
        $left = StyleIconUpgrade::upgradeSettings('link-style', ['nodes' => ['link' => ['style' => ['iconGap' => 'small']]], 'options' => ['icon' => 'chevron-right', 'iconPosition' => 'left']]);
        $exact = StyleIconUpgrade::upgradeSettings('button-style', fl_siu_settings(['icon' => '<svg viewBox="0 0 7 20"></svg>', 'iconPosition' => 'right'], ['iconGap' => '2px']));
        $default = StyleIconUpgrade::upgradeSettings('button-style', fl_siu_settings(['icon' => 'arrow-right', 'iconPosition' => 'right']));

        expect($left['nodes'])->toBe(['link' => ['style' => ['gap' => '1']], 'icon' => ['style' => ['order' => 'first']]])
            ->and($left['options'])->toBe(['icon' => 'chevron-right'])
            ->and($exact['nodes']['button']['style'])->toBe(['bgColor' => 'primary-500', 'gap' => '2px'])
            ->and($exact['nodes'])->not->toHaveKey('icon')
            ->and($default['nodes']['button']['style']['gap'])->toBe('2');
    });

    it('keeps a gap the root sets, is idempotent, and leaves other components and new styles alone', function () {
        $once = StyleIconUpgrade::upgradeSettings('button-style', fl_siu_settings(['icon' => 'arrow-right', 'iconPosition' => 'right'], ['gap' => '4', 'iconGap' => 'large']));

        expect($once['nodes']['button']['style']['gap'])->toBe('4')
            ->and(StyleIconUpgrade::upgradeSettings('button-style', $once))->toBeNull()
            ->and(StyleIconUpgrade::upgradeSettings('cta', fl_siu_settings(['icon' => 'none'])))->toBeNull()
            ->and(StyleIconUpgrade::upgradeSettings('button-style', fl_siu_settings(['icon' => 'arrow-right'])))->toBeNull();
    });

    it('is the last of the settings upgrades, and what it writes validates and renders as before for a style with no icon', function () {
        $old = fl_siu_settings(['icon' => 'none', 'iconPosition' => 'right']);
        $result = SettingsUpgrades::apply('button-style', 'default', $old);
        $library = RenderHarness::library();
        $valid = $library->validate('button-style', 'default', $result['settings']);

        expect($result['applied'])->toBe([SettingsUpgrades::STYLE_ICON])
            ->and($valid->errors())->toBe([])
            ->and($valid->normalized()['options'])->toBe(['icon' => 'arrow-right']);
    });

    it('runs as the 2.8.0 migration, which the plugin declares, and refuses to go down', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261026_001000_fl_style_icon.php');

        expect(StyleIcon::SCHEMA_VERSION)->toBe('2.8.0')
            ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
            ->and(version_compare($declared[1], '2.8.0', '>='))->toBeTrue()
            ->and(is_subclass_of(StyleIcon::class, Migration::class))->toBeTrue()
            ->and(StyleIcon::configPending('2.7.1'))->toBeTrue()
            ->and(StyleIcon::configPending('2.8.0'))->toBeFalse()
            ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
            ->and($source)->toContain('pre-style-icon');
    });
});
