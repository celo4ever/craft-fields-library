<?php

use craft\db\Migration;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\migrations\m261111_001400_fl_inner_container as InnerContainer;
use celo4ever\fieldslibrary\presets\InnerContainerUpgrade;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.11.0 container (docs/specs/LAYOUT.md, the inner rule): InnerContainerUpgrade, its place last in the upgrade list
// every settings rewrite and import goes through (SettingsUpgrades), the DB-free part of the migration and the import
// of a nav exported before it.

// Pre:  $entry is a ShippedPresets entry of the nav or the footer
// Post: returns its settings as they were before 2.11.0: the Container's groups on the root, and no Container node
function fl_ic_before(array $entry): array
{
    $root = InnerContainerUpgrade::ROOTS[$entry['component']];
    $settings = $entry['settings'];
    $settings['nodes'][$root]['style'] = [...$settings['nodes'][$root]['style'], ...$settings['nodes'][InnerContainerUpgrade::NODE]['style']];
    unset($settings['nodes'][InnerContainerUpgrade::NODE]);

    return $settings;
}

// The footers shipped from 2.14.0 on, after the Container: they never had a root that laid their content out, and Split
// with image lays its own root out (its image panel beside the Container), so the replay leaves them out.
const FL_IC_SHIPPED_AFTER = ['stacked', 'centered', 'minimal', 'split-image', 'newsletter-column', 'newsletter-top', 'newsletter-band'];

// Pre:  $node is a node's settings
// Post: returns its compiled class tokens, sorted
function fl_ic_tokens(array $node): array
{
    $tokens = Compiler::splitTokens((new Compiler(fl_mf_registry()))->compileNode($node));
    sort($tokens);

    return $tokens;
}

describe('upgradeSettings', function () {
    it('moves every group that lays the content out to a Container after the root, whole, and leaves the paint on the root', function () {
        $settings = ['nodes' => [
            'nav' => [
                'style' => [
                    'textColor' => 'neutral-600', 'bgColor' => ['base' => 'white', 'hover' => 'neutral-50'], 'paddingX' => ['base' => 'section', 'md' => 'xl'],
                    'imageWidth' => 'full', 'imageHeight' => '70px', 'zIndex' => '20', 'containerDisplay' => 'flex', 'justifyContent' => 'between',
                    'alignItems' => 'center', 'gapX' => ['lg' => 'md'], 'maxWidth' => 'section', 'centerX' => 'auto', 'marginTop' => 'md', 'borderWidthBottom' => 'thin',
                ],
                'extra' => 'shadow-sm',
            ],
            'logo' => ['style' => ['imageHeight' => '12']],
        ]];

        expect(InnerContainerUpgrade::upgradeSettings('nav', $settings))->toBe(['nodes' => [
            'nav' => [
                'style' => ['textColor' => 'neutral-600', 'bgColor' => ['base' => 'white', 'hover' => 'neutral-50'], 'imageWidth' => 'full', 'zIndex' => '20', 'marginTop' => 'md', 'borderWidthBottom' => 'thin'],
                'extra' => 'shadow-sm',
            ],
            'container' => ['style' => [
                'paddingX' => ['base' => 'section', 'md' => 'xl'], 'imageHeight' => '70px', 'containerDisplay' => 'flex', 'justifyContent' => 'between',
                'alignItems' => 'center', 'gapX' => ['lg' => 'md'], 'maxWidth' => 'section', 'centerX' => 'auto',
            ]],
            'logo' => ['style' => ['imageHeight' => '12']],
        ]]);
    });

    it('moves every padding, so the Container keeps the root\'s box and height, and drops a root it leaves empty', function () {
        $footer = ['nodes' => ['footer' => ['style' => ['paddingAll' => 'lg', 'paddingTop' => 'xl', 'minHeight' => '200px']]]];

        expect(InnerContainerUpgrade::upgradeSettings('footer', $footer))->toBe(['nodes' => ['container' => ['style' => ['paddingAll' => 'lg', 'paddingTop' => 'xl', 'minHeight' => '200px']]]]);
    });

    it('changes nothing it does not own: another component, a preset that has its Container, a root that lays nothing out, and its own result', function () {
        $nav = ['nodes' => ['nav' => ['style' => ['paddingX' => 'section', 'bgColor' => 'white']]]];
        $once = InnerContainerUpgrade::upgradeSettings('nav', $nav);

        expect(InnerContainerUpgrade::upgradeSettings('cta', ['nodes' => ['section' => ['style' => ['paddingX' => 'section']]]]))->toBeNull()
            ->and(InnerContainerUpgrade::upgradeSettings('nav', ['nodes' => ['nav' => ['style' => ['paddingX' => 'md']], 'container' => ['style' => ['maxWidth' => 'section']]]]))->toBeNull()
            ->and(InnerContainerUpgrade::upgradeSettings('footer', ['nodes' => ['footer' => ['style' => ['bgColor' => 'white']]]]))->toBeNull()
            ->and(InnerContainerUpgrade::upgradeSettings('nav', ['nodes' => []]))->toBeNull()
            ->and(InnerContainerUpgrade::upgradeSettings('nav', $once))->toBeNull();
    });

    it('turns every shipped nav and footer, as it was before, into the shipped one, drawing the same classes over root and Container', function () {
        $checked = 0;
        foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
            if (!isset(InnerContainerUpgrade::ROOTS[$entry['component']]) || ($entry['component'] === 'footer' && in_array($entry['handle'], FL_IC_SHIPPED_AFTER, true))) {
                continue;
            }
            $root = InnerContainerUpgrade::ROOTS[$entry['component']];
            $before = fl_ic_before($entry);
            $after = InnerContainerUpgrade::upgradeSettings($entry['component'], $before);
            $split = [...fl_ic_tokens($after['nodes'][$root]), ...fl_ic_tokens($after['nodes']['container'])];
            sort($split);

            // Equal whatever the order of its nodes: a shipped file keeps them in its manifest's order.
            expect($after)->toEqual($entry['settings'], "{$entry['component']}/{$entry['handle']}")
                ->and($split)->toBe(fl_ic_tokens($before['nodes'][$root]), "{$entry['component']}/{$entry['handle']}");
            $checked++;
        }
        expect($checked)->toBe(6);
    });
});

describe('SettingsUpgrades', function () {
    it('applies the container last, after the stroke', function () {
        $settings = ['nodes' => ['nav' => ['style' => ['paddingX' => 'section', 'boxShadow' => 'inset_0px_-1px_0px_0px_var(--fl-neutral-200)']]]];
        $result = SettingsUpgrades::apply('nav', 'end', $settings);

        expect(array_slice($result['applied'], -2))->toBe([SettingsUpgrades::STROKE, SettingsUpgrades::INNER_CONTAINER])
            ->and($result['settings']['nodes']['nav'])->toBe(['style' => ['stroke' => '0px_-1px_0px_0px_var(--fl-neutral-200)']])
            ->and($result['settings']['nodes']['container'])->toBe(['style' => ['paddingX' => 'section']]);
    });
});

describe('migration', function () {
    it('runs as the 2.11.0 migration, which the plugin declares, and refuses to go down', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261111_001400_fl_inner_container.php');

        expect(InnerContainer::SCHEMA_VERSION)->toBe('2.11.0')
            ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
            ->and(version_compare($declared[1], '2.11.0', '>='))->toBeTrue()
            ->and(is_subclass_of(InnerContainer::class, Migration::class))->toBeTrue()
            ->and(InnerContainer::configPending(null))->toBeTrue()
            ->and(InnerContainer::configPending('2.10.0'))->toBeTrue()
            ->and(InnerContainer::configPending('2.11.0'))->toBeFalse()
            ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
            ->and($source)->toContain('pre-inner-container');
    });
});

describe('import', function () {
    it('upgrades a nav exported with its layout on its root and says so', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'nav', 'variant' => 'end', 'handle' => 'old', 'name' => 'Old', 'settings' => ['nodes' => ['nav' => ['style' => ['bgColor' => 'white', 'paddingX' => 'section', 'containerDisplay' => 'flex', 'justifyContent' => 'between']]]]],
        ]);
        $old = array_values(array_filter($h->manager()->all('nav'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toContain(PresetManager::W_INNER_CONTAINER_UPGRADED)
            ->and($old->settings['nodes']['nav']['style'])->toBe(['bgColor' => 'white'])
            ->and($old->settings['nodes']['container']['style'])->toBe(['paddingX' => 'section', 'containerDisplay' => 'flex', 'justifyContent' => 'between']);
    });
});
