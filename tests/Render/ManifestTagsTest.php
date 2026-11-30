<?php

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';

// A node renders with the tag its manifest declares (P12: the manifest's tag is the one c.tag() writes, and a
// node's controls derive from it unless the manifest names a profile), or with the tag its preset chooses for a
// text. Checked on every shipped preset's preview, where each element of a node carries data-fl-node and its
// component root data-fl-component and data-fl-preset, with every preview state on so the dropdowns, the
// mobile menu and its sub-lists render too.

// Pre:  $preset is a shipped preset
// Post: returns '<component>/<preset handle> <node>: <rendered tag> != <expected tag>' for every element of
//       its preview whose tag is not its node's
function fl_mt_mismatches(Preset $preset): array
{
    $library = RenderHarness::library();
    $presets = ShippedPresetSource::shipped();
    $definition = $library->get($preset->component);
    $states = $definition->previewStateKeys();
    $html = (string) RenderHarness::make()->engine->renderPreset($preset->component, $preset, ['mode' => RenderEngine::MODE_PREVIEW, 'states' => $states]);

    $mismatches = [];
    $xpath = fl_rd_dom($html);
    foreach ($xpath->query('//*[@data-fl-node]') as $element) {
        $root = $xpath->query('ancestor-or-self::*[@data-fl-component][1]', $element)->item(0);
        $uid = $root === null ? $preset->uid : (string) $root->getAttribute('data-fl-preset');
        $owner = $uid === $preset->uid ? $preset : ($presets->byUid($uid) ?? $preset);
        $component = $library->get($owner->component);
        $id = $element->getAttribute('data-fl-node');
        $node = $component->node($owner->variant, $id);
        $expected = $node === null ? null : $node['tag'];
        $chosen = $owner->settings['nodes'][$id]['tag'] ?? null;
        if (is_string($chosen) && in_array($chosen, $component->tagChoices($owner->variant, $id), true)) {
            $expected = $chosen;
        }
        // The image fragment draws an SVG asset inline, so an <img> node may render as <svg>.
        if ($element->nodeName !== $expected && !($expected === 'img' && $element->nodeName === 'svg')) {
            $mismatches[] = "{$owner->component}/{$owner->handle} {$id}: <{$element->nodeName}> != <" . ($expected ?? 'unknown node') . '>';
        }
    }

    return array_values(array_unique($mismatches));
}

describe('manifest tags', function () {
    it('render every node with its manifest tag, or the text tag its preset chooses', function () {
        $mismatches = [];
        foreach (ShippedPresetSource::shipped()->all() as $preset) {
            array_push($mismatches, ...fl_mt_mismatches($preset));
        }

        expect($mismatches)->toBe([]);
    });

    it('render a text with the tag its preset chooses, and flag one that renders another', function () {
        $shipped = ShippedPresetSource::shipped()->byHandle('faqs', 'accordion');
        $settings = $shipped->settings;
        $settings['nodes']['heading.title']['tag'] = 'h3';
        $chosen = new Preset($shipped->uid, $shipped->component, $shipped->variant, $shipped->handle, $shipped->name, $shipped->settingsVersion, $settings);

        expect(fl_mt_mismatches($chosen))->toBe([]);
    });
});
