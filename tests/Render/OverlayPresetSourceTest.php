<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\render\OverlayPresetSource;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

// A design system's style presets in front of the site's (figma/render --presets, the bench): the overlay serves its
// uids, the source behind it every other one, so an import's buttons draw with their own system's look whatever the
// site stores under the same uid.

// Pre:  $overrides are fields to set on the overlay's one preset
// Post: returns a presets/import payload of one button-style preset, the shipped primary's uid by default
function fl_ops_payload(array $overrides = []): array
{
    $shipped = ShippedPresetSource::shipped()->byHandle('button-style', 'primary');

    return ['presets' => [$overrides + ['component' => 'button-style', 'variant' => $shipped->variant, 'handle' => 'frozen', 'name' => 'Frozen', 'uid' => $shipped->uid, 'sortOrder' => 7, 'isDefault' => false, 'settings' => ['nodes' => ['button' => ['style' => ['paddingX' => '6']]]]]]];
}

it('serves its presets before the source behind it, and that source for every other uid', function () {
    $behind = ShippedPresetSource::shipped();
    $primary = $behind->byHandle('button-style', 'primary');
    $link = $behind->all()[array_key_last($behind->all())];
    $overlay = new OverlayPresetSource(OverlayPresetSource::presetsOf(fl_ops_payload()), $behind);

    expect($overlay->byUid($primary->uid)?->handle)->toBe('frozen')
        ->and($overlay->byUid($primary->uid)?->settings)->toBe(['nodes' => ['button' => ['style' => ['paddingX' => '6']], 'icon' => ['style' => ['visibility' => 'hidden']]], 'options' => []])
        ->and($overlay->byUid($primary->uid)?->sortOrder)->toBe(7)
        ->and($overlay->byUid($link->uid)?->handle)->toBe($link->handle)
        ->and($overlay->byUid('no-such-uid'))->toBeNull();
});

it('upgrades its presets as an import does, their Brand tokens only under the Brand it is given', function () {
    $payload = fl_ops_payload(['settings' => ['nodes' => ['button' => ['style' => ['textSize' => 'body-sm', 'textColor' => 'neutral-900']]]]]);

    expect(OverlayPresetSource::presetsOf($payload, BrandModel::defaults())[0]->settings['nodes']['button'])->toBe(['style' => ['textStyle' => 'body-sm', 'textColor' => 'neutral-900']])
        ->and(OverlayPresetSource::presetsOf($payload)[0]->settings['nodes']['button'])->toBe(['style' => ['textSize' => 'body-sm', 'textColor' => 'neutral-900']]);
});

it('takes a component\'s default from its own presets first, else from the source behind it', function () {
    $behind = ShippedPresetSource::shipped();
    $plain = new OverlayPresetSource(OverlayPresetSource::presetsOf(fl_ops_payload(['uid' => 'frozen-uid'])), $behind);
    $default = new OverlayPresetSource(OverlayPresetSource::presetsOf(fl_ops_payload(['uid' => 'frozen-uid', 'isDefault' => true])), $behind);

    expect($plain->defaultFor('button-style')?->uid)->toBe($behind->defaultFor('button-style')?->uid)
        ->and($default->defaultFor('button-style')?->uid)->toBe('frozen-uid');
});

it('refuses a payload it cannot read, and a preset without its uid', function (mixed $data, string $message) {
    expect(static fn () => OverlayPresetSource::presetsOf($data))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no payload' => [null, 'Not a presets payload'],
    'presets not a list' => [['presets' => 'x'], "'presets' must be a list."],
    'a preset with no uid' => [fl_ops_payload(['uid' => null]), 'presets[0]: a preset of the overlay needs its uid.'],
    'a preset with no handle' => [['presets' => [['component' => 'button-style', 'variant' => 'default', 'name' => 'X', 'uid' => 'u', 'settings' => []]]], 'presets[0]'],
]);
