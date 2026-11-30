<?php

use craft\helpers\StringHelper;
use celo4ever\fieldslibrary\helpers\StableUid;

// StableUid::forComponentPreset() (docs/specs/P2-CONTRACTS.md §3): deterministic, version nibble 4 and
// variant 8-b, so Craft writes one YAML file per preset; forPreset() stays the name-based v5 generator.

describe('StableUid::forComponentPreset', function () {
    it('is pinned: shipped and converted uids never change across releases', function () {
        expect(StableUid::forComponentPreset('hero', 'split'))->toBe('4f8a7579-bbf3-4948-af7b-7ec868cd084d')
            ->and(StableUid::forComponentPreset('testimonials-card', 'v1:3f1c2a9e-5b7d-5e1a-9c3b-0a1b2c3d4e5f'))->toBe('f78a025d-20b8-4b99-8f4c-df0b26ab0e34');
    });

    it('is deterministic', function () {
        expect(StableUid::forComponentPreset('cta', 'row-left'))->toBe(StableUid::forComponentPreset('cta', 'row-left'));
    });

    it('matches StringHelper::UUID_PATTERN with version 4 and variant 8-b for many inputs', function () {
        for ($i = 0; $i < 300; $i++) {
            $uid = StableUid::forComponentPreset('component-' . ($i % 17), 'preset-' . $i);

            expect($uid)->toMatch('/^' . StringHelper::UUID_PATTERN . '$/D')
                ->and($uid)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D')
                ->and(StringHelper::isUUID($uid))->toBeTrue();
        }
    });

    it('differs per component and per key', function () {
        expect(StableUid::forComponentPreset('hero', 'split'))->not->toBe(StableUid::forComponentPreset('cta', 'split'))
            ->and(StableUid::forComponentPreset('hero', 'split'))->not->toBe(StableUid::forComponentPreset('hero', 'centered'));
    });

    it('keeps (component, key) pairs that concatenate alike apart', function () {
        expect(StableUid::forComponentPreset('a', 'b:c'))->not->toBe(StableUid::forComponentPreset('a:b', 'c'));
    });

    it('does not collide with the v1 generator for the same words', function () {
        expect(StableUid::forComponentPreset('hero', 'Split'))->not->toBe(StableUid::forPreset('hero', 'Split'))
            ->and(StableUid::forPreset('hero', 'Split'))->toBe('c2f81636-104a-59ba-8e2b-b059e20147bd')
            ->and(substr(StableUid::forPreset('hero', 'Split'), 14, 1))->toBe('5');
    });
});
