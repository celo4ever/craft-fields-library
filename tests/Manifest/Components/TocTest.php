<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;

require_once dirname(__DIR__) . '/support.php';

// The Table of contents manifest (docs/specs/TOC.md): its Craft wiring, its tree, the page's sections it reads through the
// 'sections' resolver, its Current state and the presets it ships.

// Pre:  none
// Post: returns the loaded Table of contents definition
function fl_toc(): ComponentDefinition
{
    return fl_mf_library()->get('toc');
}

it('identifies the Table of contents and its Craft wiring', function () {
    expect([fl_toc()->handle(), fl_toc()->name(), fl_toc()->category()])->toBe(['toc', 'Table of contents', 'modules'])
        ->and(fl_toc()->craft())->toBe(['entryType' => 'fl_toc_module', 'engine' => 'modules', 'presetField' => 'fl_toc_dropdown', 'global' => null]);
});

it('is a navigation holding an ordered list of links, one per item', function () {
    $nodes = array_column(fl_toc()->nodes('default'), null, 'id');

    expect([$nodes['nav']['tag'], $nodes['nav']['parent']])->toBe(['nav', 'section'])
        ->and([$nodes['list']['tag'], $nodes['list']['parent']])->toBe(['ol', 'nav'])
        ->and([$nodes['item']['tag'], $nodes['item']['item']])->toBe(['li', true])
        ->and([$nodes['link']['tag'], $nodes['link']['parent']])->toBe(['a', 'item']);
});

it('reads the page\'s anchored Sections through the sections resolver, each its anchor and its heading\'s title', function () {
    $props = fl_toc()->props();

    expect([$props['sections']['type'], $props['sections']['resolver']])->toBe(['entries', 'sections'])
        ->and(fl_mf_prop_shape(fl_toc())['sections.anchor'])->toBe(['text', 'fl_anchor'])
        ->and(fl_mf_prop_shape(fl_toc())['sections.label'])->toBe(['richText', 'fl_section_titles.fl_title_field.fl_inline_text'])
        ->and(fl_toc()->editor()['states'])->toBe(['current' => ['link']]);
});

it('ships Card as its default, and Bar and Numbered', function () {
    $presets = [];
    foreach (glob(dirname(__DIR__, 3) . '/src/components/toc/presets/*.json') ?: [] as $file) {
        $preset = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $presets[$preset['handle']] = [$preset['name'], $preset['isDefault']];
    }
    ksort($presets);

    expect($presets)->toBe(['bar' => ['Bar', false], 'card' => ['Card', true], 'numbered' => ['Numbered', false]]);
});
