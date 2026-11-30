<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;

require_once dirname(__DIR__) . '/support.php';

// The Countdown manifest (docs/specs/COUNTDOWN.md): its Craft wiring, its tree, its props, its Ended states and the presets
// it ships. The shared checks of every component live in AllComponentsTest.php.

// Pre:  none
// Post: returns the loaded Countdown definition
function fl_countdown(): ComponentDefinition
{
    return fl_mf_library()->get('countdown');
}

it('identifies the Countdown and its Craft wiring', function () {
    $countdown = fl_countdown();

    expect([$countdown->handle(), $countdown->name(), $countdown->category(), $countdown->settingsVersion()])->toBe(['countdown', 'Countdown', 'modules', 1])
        ->and($countdown->craft())->toBe(['entryType' => 'fl_countdown_module', 'engine' => 'modules', 'presetField' => 'fl_countdown_dropdown', 'global' => null]);
});

it('has a node per unit, each its number and label, beside the pause control, then the message and the button', function () {
    $nodes = array_column(fl_countdown()->nodes('default'), 'parent', 'id');

    expect(array_keys(array_filter($nodes, static fn (?string $parent): bool => $parent === 'units')))->toBe(['daysUnit', 'hoursUnit', 'minutesUnit', 'secondsUnit'])
        ->and($nodes['secondsValue'])->toBe('secondsUnit')
        ->and($nodes['secondsLabel'])->toBe('secondsUnit')
        ->and($nodes['countdown.pause'])->toBe('clock')
        ->and($nodes['message'])->toBe('section')
        ->and($nodes['button'])->toBe('section');
});

it('reads when it ends from a date field, its message and its button, each drawn where it shows', function () {
    $props = fl_countdown()->props();

    expect(array_intersect_key(fl_mf_prop_shape(fl_countdown()), array_flip(['ends', 'endedText', 'button'])))->toBe([
        'ends' => ['date', 'fl_date_time'],
        'endedText' => ['text', 'endedText'],
        'button' => ['link', 'fl_link'],
    ])
        ->and($props['ends']['placeholder'])->toBe('+3 days 7 hours 25 minutes');
});

it('takes its Ended look on the countdown and inside it, and its pause control\'s Paused look', function () {
    $states = fl_countdown()->editor()['states'];

    expect($states['ended'])->toBe(['section'])
        ->and($states['inEnded'])->toContain('clock', 'message', 'button')
        ->and($states['paused'])->toBe(['countdown.pause']);
});

it('ships Boxes as its default, and Inline and Banner', function () {
    $presets = [];
    foreach (glob(dirname(__DIR__, 3) . '/src/components/countdown/presets/*.json') ?: [] as $file) {
        $preset = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $presets[$preset['handle']] = [$preset['name'], $preset['isDefault']];
    }
    ksort($presets);

    expect($presets)->toBe(['banner' => ['Banner', false], 'boxes' => ['Boxes', true], 'inline' => ['Inline', false]]);
});
