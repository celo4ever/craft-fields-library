<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/Manifest/support.php';

// Press and keyboard focus (the motion standard, WCAG 2.4.7): every element a visitor can focus may draw a focus ring,
// whatever its profile or its controls list; a button or a link takes Focus and Pressed by its element as well as by its
// profile; and the transforms take both, so a button shrinks while pressed.

// Pre:  $component and $handle name a shipped preset; $nodes are node settings to add over its own
// Post: returns the paths the validator refuses in that preset with them
function fl_fp_refused(string $component, string $handle, array $nodes): array
{
    $preset = ShippedPresetSource::shipped()->byHandle($component, $handle);
    $settings = $preset->settings;
    $settings['nodes'] = array_replace_recursive($settings['nodes'], $nodes);

    return array_column(SettingsValidator::validate(RenderHarness::library()->get($component), $preset->variant, $settings, RenderHarness::registry())->errors(), 'path');
}

describe('press and focus', function () {
    it('lets every shipped element a visitor can focus draw a focus ring, and adds nothing to the others', function () {
        $library = RenderHarness::library();
        $missing = [];
        foreach ($library->handles() as $handle) {
            $definition = $library->get($handle);
            foreach ($definition->variantNames() as $variant) {
                foreach ($definition->nodes($variant) as $node) {
                    if (Registry::takesControlState('focus', (string) $node['profile'], (string) $node['tag'])) {
                        $lacks = array_diff(Registry::FOCUS_RING_GROUPS, $definition->allowedGroups($variant, $node['id']) ?? []);
                        if ($lacks !== []) {
                            $missing[] = "{$handle}.{$variant}.{$node['id']}: " . implode(', ', $lacks);
                        }
                    }
                }
            }
        }
        $demo = (new ManifestLoader())->fromArray(fl_mf_with_nodes([
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
                ['id' => 'text', 'label' => 'Text', 'tag' => 'p', 'controls' => ['textColor']],
                ['id' => 'go', 'label' => 'Go', 'tag' => 'button', 'profile' => 'tag:span', 'controls' => ['textColor']],
            ]],
        ]), RenderHarness::registry());

        expect($missing)->toBe([])
            ->and($demo->allowedGroups('default', 'text'))->toBe(fl_mf_with_universal(['textColor']))
            ->and($demo->allowedGroups('default', 'go'))->toBe(fl_mf_with_universal(['textColor', ...Registry::FOCUS_RING_GROUPS]));
    });

    it('lets every element a render or its runtime makes focusable take Focus: a tabindex of 0 or more, a tab panel', function () {
        // A tab panel takes tabindex 0 from the runtime while its content takes no focus (resources/runtime/tabs.js), so
        // no render shows it; every other one is in the markup. A template that adds one must declare its node.
        $library = RenderHarness::library();
        $shipped = ShippedPresetSource::shipped();
        $undeclared = [];
        foreach (glob(dirname(__DIR__) . '/golden/v2/*/*.preview.html') as $file) {
            $component = basename(dirname($file));
            $handle = basename($file, '.preview.html');
            $definition = $library->get($component);
            $nodes = array_column($definition->nodes($shipped->byHandle($component, $handle)->variant), null, 'id');
            preg_match_all('/<[a-z][a-z0-9-]*\s[^>]*>/i', (string) file_get_contents($file), $tags);
            foreach ($tags[0] as $tag) {
                $focusable = preg_match('/\stabindex="(\d+)"/', $tag) === 1 || str_contains($tag, ' data-fl-tab-panel');
                if ($focusable && preg_match('/\sdata-fl-node="([^"]+)"/', $tag, $id) === 1) {
                    $node = $nodes[$id[1]] ?? null;
                    if ($node === null || !Registry::takesControlState('focus', (string) $node['profile'], (string) $node['tag'], (bool) ($node['focusable'] ?? false))) {
                        $undeclared["{$component}.{$id[1]}"] = true;
                    }
                }
            }
        }

        expect(array_keys($undeclared))->toBe([]);
    });

    it('lets a button or a link take Focus and Pressed by its element, a dialog or a node declared focusable Focus, whatever its profile, and no other element', function () {
        $look = ['style' => ['textColor' => ['focus' => 'ink-accent'], 'outlineWidth' => ['pressed' => 'medium']]];
        $ring = ['outlineStyle' => ['focus' => 'solid'], 'outlineWidth' => ['focus' => 'medium'], 'outlineInset' => ['focus' => 'medium'], 'outlineColor' => ['focus' => 'ink-accent']];

        expect(fl_fp_refused('tabs', 'pills', ['tab' => $look]))->toBe([])
            ->and(fl_fp_refused('toc', 'card', ['link' => $look]))->toBe([])
            // A popup scrolls, and Firefox puts a scroller in the tab order: its dialog draws the ring, and is never pressed.
            ->and(fl_fp_refused('section', 'popup-centered', ['popup' => ['style' => $ring]]))->toBe([])
            ->and(fl_fp_refused('section', 'popup-centered', ['popup' => ['style' => ['outlineWidth' => ['pressed' => 'medium']]]]))->toBe(['nodes.popup.style.outlineWidth.pressed'])
            // A tab panel the keyboard reaches by its tabindex is declared focusable: the ring, never pressed.
            ->and(fl_fp_refused('tabs', 'pills', ['panel' => ['style' => $ring]]))->toBe([])
            ->and(fl_fp_refused('tabs', 'pills', ['panel' => ['style' => ['outlineWidth' => ['pressed' => 'medium']]]]))->toBe(['nodes.panel.style.outlineWidth.pressed'])
            ->and(fl_fp_refused('tabs', 'pills', ['tabList' => ['style' => ['borderColor' => ['focus' => 'ink-accent']]]]))->toBe(['nodes.tabList.style.borderColor.focus']);
    });

    it('moves, turns and scales an element on its focus and while it is pressed, a button down to 97 %', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => [
            'scale' => ['pressed' => '97'], 'translateX' => ['focus' => '1'], 'translateY' => ['pressed' => 'px'], 'rotate' => ['focus' => '3'],
        ]]);

        expect(Compiler::splitTokens($classes))->toEqualCanonicalizing(['active:scale-97', 'focus-visible:translate-x-1', 'active:translate-y-px', 'focus-visible:rotate-3']);
    });

    it('draws an outline outside the box, as a focus ring does', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => [
            'outlineStyle' => ['focus' => 'solid'], 'outlineWidth' => ['focus' => 'medium'], 'outlineInset' => ['focus' => 'out-medium'], 'outlineColor' => ['focus' => 'ink-accent'],
        ]]);

        expect(Compiler::splitTokens($classes))->toEqualCanonicalizing(['focus-visible:outline-solid', 'focus-visible:outline-2', 'focus-visible:outline-offset-2', 'focus-visible:outline-[var(--fl-ink-accent)]']);
    });
});
