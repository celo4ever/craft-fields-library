<?php

use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\migrations\m261124_002200_fl_template_looks as TemplateLooks;
use celo4ever\fieldslibrary\migrations\m261126_002600_fl_section_presets as SectionFold;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\RetiredChoicesUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\presets\TemplateLooksUpgrade;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once __DIR__ . '/Support/surface-contract.php';
require_once __DIR__ . '/Support/motion-roles.php';

// P15 (docs/specs/P15-EVERY-VALUE.md): the looks the templates and the runtime drew are preset values. A stored preset
// of 2.18.0 takes them through the choices every rewrite retires (RetiredChoicesUpgrade) and the looks only the 2.19.0
// migration writes (TemplateLooksUpgrade), and then equals its shipped file.

// Pre:  $component and $variant name a manifest variant; $settings are its preset settings
// Post: returns $settings in canonical form
function fl_tl_canonical(string $component, string $variant, array $settings): array
{
    return SettingsValidator::canonicalize(fl_mf_library()->get($component), $variant, $settings, fl_mf_registry());
}

it('turns every 2.18.0 shipped preset of the components it touches into its 2.19.0 file, whole', function () {
    $checked = 0;
    foreach (glob(dirname(__DIR__) . '/fixtures/presets-2.18.0/*/*.json') ?: [] as $fixture) {
        [$component, $handle] = [basename(dirname($fixture)), basename($fixture, '.json')];
        $old = json_decode((string) file_get_contents($fixture), true, 512, JSON_THROW_ON_ERROR);
        if (array_key_exists((string) ($old['uid'] ?? ''), SectionFold::FOLDED)) {
            // Folded in 2.23.0 (m261126_002600_fl_section_presets): no shipped file to compare with.
            continue;
        }
        $shipped = json_decode((string) file_get_contents(dirname(__DIR__, 2) . "/src/components/{$component}/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR);
        $settings = SettingsUpgrades::apply($component, $old['variant'], $old['settings'])['settings'];
        $settings = SettingsUpgrades::sinceSchema('2.18.0', $component, $old['variant'], $settings)['settings'];
        if ("{$component}/{$handle}" === 'feature/split-showcase') {
            // Its checks took the accent's tone tokens after the secondary accent, which ships off, left them
            // transparent (2026-11-27): a shipped design change presets/install brings, which no upgrade makes.
            $settings['nodes']['check']['style'] = ['textColor' => 'ink-accent-strong', 'bgColor' => 'ink-surface-accent'] + $settings['nodes']['check']['style'];
        }

        $settings = fl_roles_apply($component, $shipped['variant'], fl_sc_apply($component, $handle, $settings));

        expect(fl_tl_canonical($component, $old['variant'], $settings))->toBe(fl_tl_canonical($component, $shipped['variant'], $shipped['settings']), "{$component}/{$handle}");
        $checked++;
    }
    expect($checked)->toBe(73);
});

it('turns the nav\'s retired toggles and option into the values they chose, and drops them', function () {
    $sticky = RetiredChoicesUpgrade::upgradeSettings('nav', ['nodes' => ['nav' => ['style' => ['zIndex' => '20']]], 'toggles' => ['sticky' => true, 'hideOnScroll' => false, 'bgOnScroll' => false, 'ctaMobile' => true], 'options' => ['dropdownAnimation' => 'fade', 'openMode' => 'click']]);
    $both = RetiredChoicesUpgrade::upgradeSettings('nav', ['nodes' => [], 'toggles' => ['hideOnScroll' => true, 'bgOnScroll' => true], 'options' => ['dropdownAnimation' => 'fade-slide']]);
    $none = RetiredChoicesUpgrade::upgradeSettings('nav', ['nodes' => [], 'toggles' => ['sticky' => false], 'options' => []]);

    expect($sticky['nodes']['nav']['style'])->toBe(['zIndex' => '50', 'position' => 'sticky', 'top' => '0'])
        ->and($sticky['toggles'])->toBe(['ctaMobile' => true])
        ->and($sticky['options'])->toBe(['openMode' => 'click'])
        ->and($both['nodes']['nav']['style'])->toBe([
            'position' => 'sticky', 'top' => '0', 'zIndex' => '50', 'transition' => 'transform', 'transitionDuration' => '300',
            'translateY' => ['scrollHidden' => '-full'],
            'bgColor' => ['scrolled' => 'white/90'], 'backdropBlur' => ['scrolled' => 'sm'], 'boxShadow' => ['scrolled' => 'sm'],
        ])
        ->and($both['nodes']['dropdownPanel']['style'])->toBe(['translateY' => ['closed' => '-1']])
        ->and($none['nodes']['nav']['style'])->toBe(['position' => 'relative'])
        ->and(RetiredChoicesUpgrade::upgradeSettings('nav', $sticky))->toBeNull()
        ->and(RetiredChoicesUpgrade::upgradeSettings('footer', ['nodes' => [], 'toggles' => ['sticky' => true]]))->toBeNull();
});

it('fills what the templates drew where a preset sets nothing, keeps what it sets, and takes the template\'s side where it won', function () {
    $nav = TemplateLooksUpgrade::upgradeSettings('nav', 'start', ['nodes' => [
        'linkList' => ['style' => ['containerDisplay' => ['md' => 'grid']]],
        'dropdown' => ['ref' => 'a0b79920-3572-49c4-9078-0a1c0d279bd9', 'style' => ['paddingY' => '4']],
        'mobileToggle' => ['style' => ['bgColor' => 'neutral-800', 'imageWidth' => '6', 'imageHeight' => '0.5']],
        'mobileMenu' => ['style' => ['containerDisplay' => ['base' => 'none', 'md' => 'none']]],
    ]])['nodes'];

    expect($nav['linkList']['style']['containerDisplay'])->toBe(['md' => 'grid', 'base' => 'none'])
        ->and($nav['dropdown']['style']['paddingY'])->toBe('4')
        ->and($nav['dropdownHeaderLink'])->toBe(['ref' => 'a0b79920-3572-49c4-9078-0a1c0d279bd9', 'style' => ['paddingY' => '4']])
        ->and($nav['barTop']['style'])->toBe(['bgColor' => 'neutral-800', 'imageWidth' => '6', 'imageHeight' => '0.5', 'containerDisplay' => 'block', 'transition' => 'transform', 'translateY' => ['inExpanded' => '2'], 'rotate' => ['inExpanded' => '45']])
        ->and($nav['mobileToggle']['style'])->toBe(TemplateLooksUpgrade::LOOKS['nav']['*']['mobileToggle'])
        ->and($nav['mobileMenu']['style']['containerDisplay'])->toBe(['base' => 'flex', 'md' => 'none', 'closed' => 'none']);
});

it('opens a FAQ answer by its grid row whatever display it had, and moves the panel\'s invisible to its Closed look', function () {
    $faqs = TemplateLooksUpgrade::upgradeSettings('faqs', 'columns', ['nodes' => ['answerWrap' => ['style' => ['containerDisplay' => 'block'], 'extra' => 'invisible shadow-sm']]])['nodes'];

    expect($faqs['answerWrap'])->toBe([
        'style' => ['containerDisplay' => 'grid', 'overflow' => 'hidden', 'cssVisibility' => ['closed' => 'invisible'], 'gridRows' => ['base' => '1fr', 'closed' => '0fr']],
        'extra' => 'shadow-sm',
    ])
        ->and($faqs['answerClip'])->toBe(['style' => ['minHeight' => '0', 'overflow' => 'hidden']])
        ->and(TemplateLooksUpgrade::upgradeSettings('key-figures', 'default', ['nodes' => []]))->toBeNull();
});

it('upgrades a stored preset in the migration as an import does: the upgrades every rewrite applies first, so a carousel\'s arrows keep the shared arrow\'s look', function () {
    $old = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/presets-2.18.0/carousel/standard.json'), true, 512, JSON_THROW_ON_ERROR);
    $stored = new Preset('270a49a4-0fd8-4fea-8725-5aa717d888d4', 'carousel', $old['variant'], $old['handle'], $old['name'], 1, $old['settings']);
    $shipped = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/src/components/carousel/presets/standard.json'), true, 512, JSON_THROW_ON_ERROR);
    $migrated = SettingsUpgrades::apply('carousel', $old['variant'], TemplateLooks::upgrade($stored))['settings'];

    expect($migrated['nodes']['controls.prev']['style']['bgColor'])->toBe(['base' => 'white/75', 'hover' => 'white'])
        // The arrows' focus ring, the balanced heading and the motion system's roles since then are shipped design
        // changes, which no upgrade makes (fl_sc_apply(), fl_roles_apply()).
        ->and(fl_tl_canonical('carousel', $old['variant'], fl_roles_apply('carousel', $shipped['variant'], fl_sc_apply('carousel', 'standard', $migrated))))->toBe(fl_tl_canonical('carousel', $shipped['variant'], $shipped['settings']));
});

it('runs as the 2.19.0 migration, which the plugin declares, refusing to go down', function () {
    $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261124_002200_fl_template_looks.php');

    expect(TemplateLooks::SCHEMA_VERSION)->toBe('2.19.0')
        ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
        ->and(version_compare($declared[1], '2.19.0', '>='))->toBeTrue()
        ->and(SettingsUpgrades::SINCE['2.19.0'])->toBe([SettingsUpgrades::TEMPLATE_LOOKS])
        ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
        ->and($source)->toContain('pre-template-looks');
});

it('retires the Section\'s Vertical spacing, which drew nothing, and leaves its nodes and other options as they are (2.22.0)', function () {
    $settings = ['nodes' => ['section' => ['style' => ['paddingTop' => 'lg']]], 'toggles' => [], 'options' => ['spacing' => 'compact', 'opens' => 'delay']];

    expect(RetiredChoicesUpgrade::upgradeSettings('section', $settings))->toBe(['nodes' => ['section' => ['style' => ['paddingTop' => 'lg']]], 'toggles' => [], 'options' => ['opens' => 'delay']])
        ->and(RetiredChoicesUpgrade::upgradeSettings('section', ['nodes' => [], 'toggles' => [], 'options' => ['opens' => 'link']]))->toBeNull();
});

