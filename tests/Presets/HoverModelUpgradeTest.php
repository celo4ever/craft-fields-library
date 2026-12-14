<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\migrations\m261019_000300_fl_hover_model as HoverModel;
use celo4ever\fieldslibrary\presets\HoverModelUpgrade;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\presets\RunningTextUpgrade;
use celo4ever\fieldslibrary\presets\TemplateLooksUpgrade;

require_once __DIR__ . '/Support/ink.php';
require_once __DIR__ . '/Support/surface-contract.php';

// The P7 hover model upgrade (docs/specs/P7-EDITOR-UX.md, plugin schema 2.2.0): HoverModelUpgrade, its place
// first in the upgrade list every settings rewrite and import goes through (SettingsUpgrades), the DB-free
// parts of its migration and the import of presets exported before it.

// The classes every replaced value compiled to before P7, which its upgrade must compile to as well.
const FL_HMU_REPLACED_CLASSES = [
    'hoverEffect' => [
        'none' => 'transition-none',
        'smooth' => 'transition-all duration-200',
        'scale' => 'hover:scale-105 transition-all duration-200',
        'lift' => 'hover:-translate-y-0.5 hover:shadow-lg transition-all duration-200',
        'fade' => 'hover:opacity-80 transition-all duration-200',
        'fill-slide' => 'relative overflow-hidden isolate transition-all duration-200 before:absolute before:inset-0 before:-z-10 before:origin-left before:scale-x-0 before:bg-[var(--fl-primary-600)] hover:before:scale-x-100 before:transition-all before:duration-300',
        'icon-slide' => 'transition-all duration-200 [&_svg]:transition-transform [&_svg]:duration-200 hover:[&_svg]:translate-x-1',
    ],
    'imageHoverEffect' => [
        'none' => 'transition-none',
        'smooth' => 'transition-all duration-200',
        'scale' => 'hover:scale-105 transition-all duration-200',
        'lift' => 'hover:-translate-y-0.5 hover:shadow-lg transition-all duration-200',
        'fade' => 'hover:opacity-80 transition-all duration-200',
    ],
    'linkHoverEffect' => [
        'none' => 'transition-none',
        'smooth' => 'transition-all duration-200',
        'fade' => 'hover:opacity-80 transition-all duration-200',
        'icon-slide' => 'transition-all duration-200 [&_svg]:transition-transform [&_svg]:duration-200 hover:[&_svg]:translate-x-1',
    ],
];

// The tokens the animations kept by P7 drew until 2.19.0. P15 made each read its parts' variables, falling back to the
// value it drew (docs/specs/P15-EVERY-VALUE.md, phase 4): their tokens changed and their CSS did not.
const FL_HMU_BUNDLES_2_18 = [
    'fill-slide' => 'relative overflow-hidden isolate before:absolute before:inset-0 before:-z-10 before:origin-left before:scale-x-0 before:bg-[var(--fl-primary-600)] hover:before:scale-x-100 before:transition-all before:duration-300',
    'icon-slide' => '[&_svg]:transition-transform [&_svg]:duration-200 hover:[&_svg]:translate-x-1',
];

// Pre:  $tokens are class tokens a value compiled to before 2026-12-13
// Post: returns them as they compile since: an element's transition and its duration under motion-safe:, so a visitor
//       who asks for reduced motion sees the change at once (docs/specs/A11Y.md)
function fl_hmu_motion_safe(array $tokens): array
{
    return array_map(static fn (string $token): string => preg_match('/^(?:transition(?:-(?!none$).+)?|duration-.+)$/', $token) === 1 ? "motion-safe:{$token}" : $token, $tokens);
}

// Pre:  $group is hoverEffect, imageHoverEffect or linkHoverEffect; $value one of its pre-P7 values; $class what it
//       compiled to then
// Post: returns the sorted tokens it compiles to now: an animation P7 kept has today's tokens in place of its old ones,
//       and a transition is under motion-safe:
function fl_hmu_expected(string $group, string $value, string $class): array
{
    $tokens = fl_hmu_motion_safe(Compiler::splitTokens($class));
    if (isset(FL_HMU_BUNDLES_2_18[$value]) && $group !== 'imageHoverEffect') {
        $tokens = [...array_diff($tokens, Compiler::splitTokens(FL_HMU_BUNDLES_2_18[$value])), ...fl_hmu_tokens([$group => $value])];
    }
    sort($tokens);

    return array_values(array_unique($tokens));
}

// Pre:  none
// Post: returns a compiler over the current registry
function fl_hmu_compiler(): Compiler
{
    static $compiler = null;

    return $compiler ??= new Compiler(RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::defaults()));
}

// Pre:  $style is a valid style map for the current registry
// Post: returns the sorted tokens it compiles to
function fl_hmu_tokens(array $style): array
{
    $tokens = Compiler::splitTokens(fl_hmu_compiler()->compileNode(['style' => $style]));
    sort($tokens);

    return $tokens;
}

describe('upgradeStyle', function () {
    it('compiles every replaced value, on its own, to the tokens it compiled to before P7', function () {
        expect(array_map('array_keys', HoverModelUpgrade::REPLACED))->toBe(array_map('array_keys', FL_HMU_REPLACED_CLASSES));
        foreach (FL_HMU_REPLACED_CLASSES as $group => $classes) {
            foreach ($classes as $value => $class) {
                expect(fl_hmu_tokens(HoverModelUpgrade::upgradeStyle([$group => $value])))->toBe(fl_hmu_expected($group, $value, $class), "{$group}.{$value}");
            }
        }
    });

    it('replaces each animation by its property values and the transition, other groups kept in place', function () {
        expect(HoverModelUpgrade::upgradeStyle(['textColor' => 'white', 'hoverEffect' => 'smooth', 'cursor' => 'pointer']))
            ->toBe(['textColor' => 'white', 'cursor' => 'pointer', 'transition' => 'all', 'transitionDuration' => '200'])
            ->and(HoverModelUpgrade::upgradeStyle(['hoverEffect' => 'lift']))
            ->toBe(['translateY' => ['hover' => '-0.5'], 'boxShadow' => ['hover' => 'lg'], 'transition' => 'all', 'transitionDuration' => '200'])
            ->and(HoverModelUpgrade::upgradeStyle(['imageHoverEffect' => 'fade']))
            ->toBe(['opacity' => ['hover' => '80'], 'transition' => 'all', 'transitionDuration' => '200'])
            ->and(HoverModelUpgrade::upgradeStyle(['linkHoverEffect' => 'none']))->toBe(['transition' => 'none'])
            ->and(HoverModelUpgrade::upgradeStyle(['hoverEffect' => ['base' => 'scale']]))
            ->toBe(['scale' => ['hover' => '105'], 'transition' => 'all', 'transitionDuration' => '200']);
    });

    it('keeps the animations P7 kept, adding the element transition they carried', function () {
        expect(HoverModelUpgrade::upgradeStyle(['hoverEffect' => 'fill-slide']))->toBe(['hoverEffect' => 'fill-slide', 'transition' => 'all', 'transitionDuration' => '200'])
            ->and(HoverModelUpgrade::upgradeStyle(['linkHoverEffect' => 'icon-slide']))->toBe(['linkHoverEffect' => 'icon-slide', 'transition' => 'all', 'transitionDuration' => '200'])
            ->and(HoverModelUpgrade::upgradeStyle(['linkHoverEffect' => 'underline-slide']))->toBe(['linkHoverEffect' => 'underline-slide'])
            ->and(HoverModelUpgrade::upgradeStyle(['hoverEffect' => 'text-swap']))->toBe(['hoverEffect' => 'text-swap']);
    });

    it('keeps the node own transition and duration', function () {
        expect(HoverModelUpgrade::upgradeStyle(['transition' => 'colors', 'hoverEffect' => 'smooth']))->toBe(['transition' => 'colors', 'transitionDuration' => '200'])
            ->and(HoverModelUpgrade::upgradeStyle(['transitionDuration' => '300', 'hoverEffect' => 'scale']))
            ->toBe(['transitionDuration' => '300', 'scale' => ['hover' => '105'], 'transition' => 'all'])
            ->and(HoverModelUpgrade::upgradeStyle(['transition' => 'opacity', 'hoverEffect' => 'none']))->toBe(['transition' => 'opacity']);
    });

    it('merges a hover value into the node own value of the group, the node keys winning', function () {
        expect(HoverModelUpgrade::upgradeStyle(['boxShadow' => 'md', 'hoverEffect' => 'lift'])['boxShadow'])->toBe(['base' => 'md', 'hover' => 'lg'])
            ->and(HoverModelUpgrade::upgradeStyle(['scale' => ['hover' => '110'], 'hoverEffect' => 'scale'])['scale'])->toBe(['hover' => '110'])
            ->and(HoverModelUpgrade::upgradeStyle(['opacity' => ['base' => '90', 'md' => '100'], 'hoverEffect' => 'fade'])['opacity'])->toBe(['base' => '90', 'md' => '100', 'hover' => '80']);
    });

    it('compiles a node that sets no transition of its own to the tokens it had, whatever else it sets', function () {
        $v1 = ['bgColor' => ['base' => 'primary-500', 'hover' => 'primary-600'], 'textColor' => 'white', 'cursor' => 'pointer'];
        $before = [...Compiler::splitTokens(fl_hmu_compiler()->compileNode(['style' => $v1])), 'hover:-translate-y-0.5', 'hover:shadow-lg', ...fl_hmu_motion_safe(['transition-all', 'duration-200'])];
        sort($before);

        expect(fl_hmu_tokens(HoverModelUpgrade::upgradeStyle([...$v1, 'hoverEffect' => 'lift'])))->toBe($before);
    });

    it('is idempotent and leaves a style without replaced values untouched', function () {
        $style = ['hoverEffect' => 'icon-slide', 'textColor' => 'white'];
        $once = HoverModelUpgrade::upgradeStyle($style);
        $plain = ['transition' => 'all', 'scale' => ['hover' => '105']];

        expect(HoverModelUpgrade::upgradeStyle($once))->toBe($once)
            ->and(HoverModelUpgrade::needsUpgrade($plain))->toBeFalse()
            ->and(HoverModelUpgrade::upgradeStyle($plain))->toBe($plain);
    });
});

describe('upgradeSettings', function () {
    it('upgrades every node that needs it and returns null when none does', function () {
        $settings = ['nodes' => ['a' => ['style' => ['hoverEffect' => 'smooth']], 'b' => ['style' => ['textColor' => 'white'], 'extra' => 'x']], 'toggles' => []];

        expect(HoverModelUpgrade::upgradeSettings($settings))->toBe(['nodes' => ['a' => ['style' => ['transition' => 'all', 'transitionDuration' => '200']], 'b' => ['style' => ['textColor' => 'white'], 'extra' => 'x']], 'toggles' => []])
            ->and(HoverModelUpgrade::upgradeSettings(['nodes' => ['b' => ['style' => ['textColor' => 'white']]]]))->toBeNull()
            ->and(HoverModelUpgrade::upgradeSettings(['nodes' => ['c' => 'not a node', 'd' => ['style' => 'not a map']]]))->toBeNull()
            ->and(HoverModelUpgrade::upgradeSettings(['nodes' => []]))->toBeNull()
            ->and(HoverModelUpgrade::upgradeSettings(['toggles' => []]))->toBeNull();
    });

    it('finds no replaced value left in the shipped presets', function () {
        foreach (glob(dirname(__DIR__, 2) . '/src/components/*/presets/*.json') as $file) {
            $settings = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['settings'];
            expect(HoverModelUpgrade::upgradeSettings($settings))->toBeNull(basename(dirname($file, 2)) . '/' . basename($file));
        }
    });
});

describe('SettingsUpgrades', function () {
    it('applies the hover model first, before the P8 visibility and the later upgrades', function () {
        $settings = ['nodes' => ['button' => ['style' => ['hoverEffect' => 'scale'], 'ref' => 'x'], 'imageCol' => ['style' => ['borderSide' => 'top']]], 'toggles' => ['image' => false]];

        expect(SettingsUpgrades::apply('content', 'standard', $settings))->toBe([
            'settings' => ['nodes' => [
                'button' => ['style' => ['scale' => ['hover' => '105'], 'transition' => 'all', 'transitionDuration' => '200'], 'ref' => 'x'],
                'imageCol' => ['style' => ['borderWidthTop' => 'thin', 'visibility' => 'hidden']],
            ], 'toggles' => []],
            'applied' => [SettingsUpgrades::HOVER_MODEL, SettingsUpgrades::VISIBILITY, SettingsUpgrades::BORDER_SIDES],
            'unmapped' => [],
        ]);
    });
});

describe('migration', function () {
    it('rewrites Project Config only while the project config files are below 2.2.0', function () {
        expect(HoverModel::SCHEMA_VERSION)->toBe('2.2.0')
            ->and(HoverModel::configPending(null))->toBeTrue()
            ->and(HoverModel::configPending('2.1.0'))->toBeTrue()
            ->and(HoverModel::configPending('2.2.0'))->toBeFalse();
    });
});

describe('import', function () {
    it('upgrades the presets exported before 2.2.0 to the settings P7 and P13 gave the shipped ones (their ink tokens, as presets/install gives them, aside), and says so', function () {
        $dir = dirname(__DIR__) . '/fixtures/presets/pre-2.2.0';
        $payload = array_map(static fn (string $file): array => json_decode(file_get_contents("{$dir}/{$file}"), true, 512, JSON_THROW_ON_ERROR), ['button-style-primary.json', 'link-style-primary.json']);
        $h = Harness::real();
        $report = $h->manager()->import($payload);

        expect($report->ok())->toBeTrue(json_encode($report->items()));
        foreach ([['button-style', 'primary'], ['link-style', 'primary']] as $n => [$component, $handle]) {
            $shipped = json_decode(file_get_contents(Harness::shippedComponentsDir() . "/{$component}/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR);
            $looks = TemplateLooksUpgrade::upgradeSettings($component, 'default', fl_ink_apply($component, 'default', $h->manager()->byHandle($component, $handle)->settings));
            $looks = RunningTextUpgrade::upgradeSettings($component, 'default', $looks) ?? $looks;
            // The focus ring and the press are a shipped design change, which no upgrade makes (fl_sc_focus()).
            $looks = fl_sc_focus($component, $handle, $looks);
            // A link style's underline offset was a free token, and a button style's padding a size bundle, until
            // 2.19.0 (FreeTokensUpgrade, BundlesUpgrade).
            expect(array_column($report->items()[$n]['warnings'] ?? [], 'code'))->toBe([PresetManager::W_HOVER_MODEL_UPGRADED, PresetManager::W_STYLE_ICON_UPGRADED, $component === 'link-style' ? PresetManager::W_FREE_TOKENS_LIFTED : PresetManager::W_BUNDLES_EXPANDED], "{$component}/{$handle}")
                // A file of no schema takes no upgrade only a migration applies; with 2.19.0's looks and 2.20.0's running
                // text it is the shipped file.
            ->and(json_encode($h->catalog->validate($component, 'default', $looks)->normalized()))->toBe(json_encode($h->catalog->validate($component, 'default', $shipped['settings'])->normalized()), "{$component}/{$handle}");
        }
    });
});
