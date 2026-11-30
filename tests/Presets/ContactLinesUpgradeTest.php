<?php

use celo4ever\fieldslibrary\presets\ContactLinesUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.17.0 footer contact lines (ContactLinesUpgrade): a stored footer that styles its phone takes the shipped look
// for the email and the address; only the 2.17.0 migration applies it.

it('gives a footer that styles its phone the email and address look, after the phone', function () {
    $settings = ['nodes' => ['contact' => [], 'phone' => ['style' => ['textStyle' => 'h3']], 'description' => []], 'toggles' => []];

    expect(array_keys(ContactLinesUpgrade::upgradeSettings('footer', 'default', $settings)['nodes']))->toBe(['contact', 'phone', 'email', 'address', 'description'])
        ->and(ContactLinesUpgrade::upgradeSettings('footer', 'default', $settings)['nodes']['email'])->toBe(ContactLinesUpgrade::LINES['email']);
});

it('leaves a footer that does not style its phone, one that sets both lines, the footer with form and other components alone', function () {
    $both = ['nodes' => ['phone' => [], 'email' => [], 'address' => []]];

    expect(ContactLinesUpgrade::upgradeSettings('footer', 'default', ['nodes' => ['logo' => []]]))->toBeNull()
        ->and(ContactLinesUpgrade::upgradeSettings('footer', 'default', $both))->toBeNull()
        ->and(ContactLinesUpgrade::upgradeSettings('footer', 'form', ['nodes' => ['phone' => []]]))->toBeNull()
        ->and(ContactLinesUpgrade::upgradeSettings('nav', 'default', ['nodes' => ['phone' => []]]))->toBeNull();
});

it('names nodes of the footer without form, and every shipped footer holds what it gives', function () {
    foreach (array_keys(ContactLinesUpgrade::LINES) as $id) {
        expect(fl_mf_library()->get('footer')->node('default', $id))->not->toBeNull($id);
    }
    foreach (glob(dirname(__DIR__, 2) . '/src/components/footer/presets/*.json') as $file) {
        $preset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        expect(ContactLinesUpgrade::upgradeSettings('footer', $preset['variant'], $preset['settings']))->toBeNull(basename($file));
    }
});

it('is not a settings upgrade: a later rewrite or import leaves the lines as they are', function () {
    $settings = ['nodes' => ['phone' => ['style' => ['textStyle' => 'h3']]]];

    expect(SettingsUpgrades::apply('footer', 'default', $settings)['settings']['nodes'])->not->toHaveKey('email');
});
