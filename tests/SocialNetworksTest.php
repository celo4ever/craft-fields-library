<?php

use celo4ever\fieldslibrary\social\Networks;

// The social networks a social link chooses (social\Networks, src/social/networks.json built from bootstrap-icons):
// the Company global's «Network» options and the icon a footer draws for each.

it('offers «Other», the link\'s own icon, first and then every network by its label, the stored value its slug', function () {
    $options = Networks::options();

    expect($options[0])->toBe(['label' => 'Other — upload its icon', 'value' => ''])
        ->and(array_slice($options, 1, 4))->toBe([
            ['label' => 'Facebook', 'value' => 'facebook'],
            ['label' => 'Instagram', 'value' => 'instagram'],
            ['label' => 'LinkedIn', 'value' => 'linkedin'],
            ['label' => 'X', 'value' => 'x'],
        ])
        ->and($options)->toHaveCount(23)
        ->and(array_column($options, 'value'))->toBe(array_values(array_unique(array_column($options, 'value'))));
});

it('draws each network in currentColor, hidden from assistive technology, filling its box', function () {
    foreach (array_slice(Networks::options(), 1) as $option) {
        $network = Networks::get($option['value']);

        expect($network['label'])->toBe($option['label'])
            // Its size is the footer's socialImage node's (P15): the drawing carries no class.
            ->and($network['icon'])->toStartWith('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" focusable="false">')
            ->and($network['icon'])->toEndWith('</svg>');
    }
});

it('draws only paths, with no script, link or event attribute', function () {
    foreach (array_slice(Networks::options(), 1) as $option) {
        $drawing = substr(Networks::get($option['value'])['icon'], strpos(Networks::get($option['value'])['icon'], '>') + 1, -6);

        expect(trim((string) preg_replace('/<path(?: fill-rule="evenodd")? d="[^"<>]*"(?: fill-rule="evenodd")?\/>/', '', $drawing)))->toBe('', $option['value']);
    }
});

it('knows no network for an empty, unknown or non-string value', function () {
    expect(Networks::get(''))->toBeNull()
        ->and(Networks::get('myspace'))->toBeNull()
        ->and(Networks::get(null))->toBeNull();
});
