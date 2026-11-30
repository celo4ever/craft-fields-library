<?php

use celo4ever\fieldslibrary\migrations\m261125_002300_fl_running_text as RunningTextMigration;
use celo4ever\fieldslibrary\presets\RunningTextUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

require_once dirname(__DIR__) . '/Manifest/support.php';

// Plugin schema 2.20.0 (docs/specs/P15-EVERY-VALUE.md, follow-ups): texts of the library that took their type and ink from
// the site's body rule take the Brand's running-text style and an ink of their own, where neither they nor a node around
// them sets one.

it('gives a text the running-text style where neither it nor a node around it sets a text style, keeping its own size and weight', function () {
    $upgraded = RunningTextUpgrade::upgradeSettings('button-style', 'default', ['nodes' => ['button' => ['style' => ['textSize' => 'text-sm', 'fontWeight' => 'semibold']]]]);

    expect($upgraded['nodes']['button']['style'])->toBe(['textSize' => 'text-sm', 'fontWeight' => 'semibold', 'textStyle' => 'body-md']);
});

it('keeps a text style the text or a node around it sets, and fills only the base of one set at a wider breakpoint', function () {
    $own = ['nodes' => ['link' => ['style' => ['textStyle' => 'caption']]]];
    $around = ['nodes' => ['container' => ['style' => ['textStyle' => 'body-sm']], 'link' => ['style' => ['fontWeight' => 'medium']]]];
    $wider = RunningTextUpgrade::upgradeSettings('footer', 'default', ['nodes' => ['description' => ['style' => ['textStyle' => ['md' => 'body-lg']]], 'socialLabel' => ['style' => ['textStyle' => 'caption']]]]);

    expect(RunningTextUpgrade::upgradeSettings('link-style', 'default', $own))->toBeNull()
        ->and(RunningTextUpgrade::upgradeSettings('nav', 'center', $around)['nodes']['link'])->toBe(['style' => ['fontWeight' => 'medium']])
        ->and($wider['nodes']['description']['style']['textStyle'])->toEqual(['base' => 'body-md', 'md' => 'body-lg']);
});

it('gives a title and a caption the ink of their siblings where neither they nor a node around them sets a colour or a tone', function () {
    $content = RunningTextUpgrade::upgradeSettings('content', 'standard', ['nodes' => ['heading.title' => ['style' => ['textStyle' => 'h2']]]]);
    $band = RunningTextUpgrade::upgradeSettings('content', 'standard', ['nodes' => ['section' => ['style' => ['ground' => 'dark']], 'heading.title' => ['style' => ['textStyle' => 'h2']]]]);
    $caption = RunningTextUpgrade::upgradeSettings('pricing', 'table', ['nodes' => []]);

    expect($content['nodes']['heading.title']['style'])->toBe(['textStyle' => 'h2', 'textColor' => 'ink'])
        ->and($band)->toBeNull()
        ->and($caption['nodes']['caption']['style'])->toBe(['textStyle' => 'body-md', 'textColor' => 'ink-soft'])
        ->and(RunningTextUpgrade::upgradeSettings('pricing', 'cards', ['nodes' => []]))->toBeNull();
});

it('changes nothing a second time, nor in a component it does not list', function () {
    $once = RunningTextUpgrade::upgradeSettings('nav', 'end', ['nodes' => []]);

    expect($once)->not->toBeNull()
        ->and(RunningTextUpgrade::upgradeSettings('nav', 'end', $once))->toBeNull()
        ->and(RunningTextUpgrade::upgradeSettings('hero', 'split', ['nodes' => []]))->toBeNull();
});

it('names for each text the nodes around it its manifest has, so a node around it that sets a style is found', function () {
    $library = fl_mf_library();
    // Pre:  $nodes are a variant's manifest nodes; $around the ids above them
    // Post: returns node id => the ids above it, outermost first
    $parents = static function (array $nodes, array $around = []) use (&$parents): array {
        $out = [];
        foreach ($nodes as $node) {
            $out[$node['id']] = $around;
            $out += $parents($node['children'] ?? [], [...$around, $node['id']]);
        }

        return $out;
    };
    foreach ([RunningTextUpgrade::TEXTS, RunningTextUpgrade::INKS] as $map) {
        foreach ($map as $component => $variants) {
            $definition = $library->get($component);
            foreach ($variants as $variant => $texts) {
                foreach ($variant === '*' ? $definition->variantNames() : [$variant] as $name) {
                    $tree = $parents($definition->variant($name)['nodes']);
                    foreach ($texts as $id => $entry) {
                        expect($entry['around'])->toBe($tree[$id], "{$component} › {$name} › {$id}");
                    }
                }
            }
        }
    }
});

it('starts a new preset of every component it lists with its texts\' own type and ink', function () {
    $library = fl_mf_library();
    foreach (array_unique([...array_keys(RunningTextUpgrade::TEXTS), ...array_keys(RunningTextUpgrade::INKS)]) as $component) {
        $definition = $library->get($component);
        foreach ($definition->variantNames() as $variant) {
            expect(RunningTextUpgrade::upgradeSettings($component, $variant, $definition->initialSettings($variant)))->toBeNull("{$component} › {$variant}");
        }
    }
});

it('runs as the 2.20.0 migration, which the plugin declares, refusing to go down', function () {
    $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261125_002300_fl_running_text.php');

    expect(RunningTextMigration::SCHEMA_VERSION)->toBe('2.20.0')
        ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
        ->and(version_compare($declared[1], '2.20.0', '>='))->toBeTrue()
        ->and(SettingsUpgrades::SINCE['2.20.0'])->toBe([SettingsUpgrades::RUNNING_TEXT])
        ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
        ->and($source)->toContain('pre-running-text');
});
