<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;

require_once dirname(__DIR__) . '/support.php';

// The Timeline manifest (docs/specs/TIMELINE.md): its Craft wiring, its tree, its props and the presets it ships. The shared
// checks of every component live in AllComponentsTest.php; this file pins the Timeline's own decisions.

// Pre:  none
// Post: returns the loaded Timeline definition
function fl_timeline(): ComponentDefinition
{
    return fl_mf_library()->get('timeline');
}

it('identifies the Timeline and its Craft wiring', function () {
    $timeline = fl_timeline();

    expect([$timeline->handle(), $timeline->name(), $timeline->category(), $timeline->settingsVersion()])->toBe(['timeline', 'Timeline', 'modules', 1])
        ->and($timeline->craft())->toBe(['entryType' => 'fl_timeline_module', 'engine' => 'modules', 'presetField' => 'fl_timeline_dropdown', 'global' => null])
        ->and($timeline->variantNames())->toBe(['default']);
});

it('has its tree: the events an ordered list of items along a line, each its marker, when and card', function () {
    $nodes = array_column(fl_timeline()->nodes('default'), null, 'id');
    $own = array_filter($nodes, static fn (array $n): bool => $n['fragment'] === null);

    expect(array_map(static fn (array $n): array => [$n['tag'], $n['parent'], $n['item']], $own))->toBe([
        'section' => ['div', null, false],
        'events' => ['div', 'section', false],
        'track' => ['div', 'events', false],
        'list' => ['ol', 'events', false],
        'event' => ['li', 'list', true],
        'marker' => ['span', 'event', false],
        'when' => ['p', 'event', false],
        'card' => ['div', 'event', false],
        'title' => ['h3', 'card', false],
        'text' => ['div', 'card', false],
    ])
        ->and($nodes['media']['parent'])->toBe('card')
        ->and($nodes['button']['parent'])->toBe('card');
});

it('reads its events from the block\'s list, each field relative to one event', function () {
    expect(array_intersect_key(fl_mf_prop_shape(fl_timeline()), array_flip(['events', 'events.when', 'events.headline', 'events.text', 'events.image', 'events.animation', 'events.button'])))->toBe([
        'events' => ['blocks', 'fl_timeline_events'],
        'events.when' => ['text', 'when'],
        'events.headline' => ['text', 'headline'],
        'events.text' => ['richText', 'fl_simple_rich_text'],
        'events.image' => ['asset', 'fl_image_video'],
        'events.animation' => ['animation', 'fl_animation'],
        'events.button' => ['link', 'fl_link'],
    ])
        ->and(fl_timeline()->editor()['repeat'])->toBe(['prop' => 'events', 'default' => 3, 'min' => 1, 'max' => 12]);
});

it('ships One side as its default, and Alternating and Compact', function () {
    $presets = [];
    foreach (glob(dirname(__DIR__, 3) . '/src/components/timeline/presets/*.json') ?: [] as $file) {
        $preset = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $presets[$preset['handle']] = [$preset['name'], $preset['isDefault']];
    }
    ksort($presets);

    expect($presets)->toBe(['alternating' => ['Alternating', false], 'compact' => ['Compact', false], 'one-side' => ['One side', true]]);
});
