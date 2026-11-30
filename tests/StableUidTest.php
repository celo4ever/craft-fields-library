<?php

use celo4ever\fieldslibrary\helpers\StableUid;

it('is deterministic for the same module handle and preset name', function () {
    expect(StableUid::forPreset('hero', 'Split'))->toBe(StableUid::forPreset('hero', 'Split'));
});

it('produces a different uid for a different preset name', function () {
    expect(StableUid::forPreset('hero', 'Split'))->not->toBe(StableUid::forPreset('hero', 'Centered'));
});

it('produces a different uid for the same preset name under a different module handle', function () {
    expect(StableUid::forPreset('hero', 'Split'))->not->toBe(StableUid::forPreset('brands', 'Split'));
});

it('matches the RFC 4122 v5 shape Craft\'s ProjectConfig expects for a {uid} token', function () {
    expect(StableUid::forPreset('hero', 'Split'))
        ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});
