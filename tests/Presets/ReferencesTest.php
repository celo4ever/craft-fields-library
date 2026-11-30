<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\presets\References;
use celo4ever\fieldslibrary\render\StyleRefs;

// The one scan of a preset's references (presets\References) and the one style-ref fallback rule
// (render\StyleRefs::ownRef()/defaultComponent()), which RefChecker, services\Usage and the renderer share.

describe('References::in', function () {
    it('lists every named uid in settings order: a node\'s ref, its stateRefs, then the manifest refs', function () {
        $settings = [
            'nodes' => [
                'cta' => ['ref' => 'u-1', 'stateRefs' => ['itemHover' => 'u-2', 'groupHover' => '']],
                'box' => ['style' => ['padding' => '4']],
                'more' => ['ref' => '', 'stateRefs' => ['groupHover' => 'u-3']],
                'odd' => 'not a node',
            ],
            'refs' => ['card' => 'u-4', 'none' => null],
        ];

        expect(References::in($settings))->toBe([
            ['path' => 'nodes.cta.ref', 'via' => 'ref', 'node' => 'cta', 'ref' => null, 'uid' => 'u-1'],
            ['path' => 'nodes.cta.stateRefs.itemHover', 'via' => 'ref', 'node' => 'cta', 'ref' => null, 'uid' => 'u-2'],
            ['path' => 'nodes.more.stateRefs.groupHover', 'via' => 'ref', 'node' => 'more', 'ref' => null, 'uid' => 'u-3'],
            ['path' => 'refs.card', 'via' => 'refs', 'node' => null, 'ref' => 'card', 'uid' => 'u-4'],
        ])
            ->and(References::in([]))->toBe([]);
    });
});

describe('StyleRefs fallback rule', function () {
    $node = ['styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true];
    $resolves = static fn (string $uid, array $allowed): bool => $uid === 'kept' && in_array('button-style', $allowed, true);

    it('keeps a stored ref that resolves, else falls back to the first style component\'s default', function () use ($node, $resolves) {
        expect(StyleRefs::ownRef($node, ['ref' => 'kept'], $resolves))->toBe('kept')
            ->and(StyleRefs::defaultComponent($node, ['ref' => 'kept'], $resolves))->toBeNull()
            ->and(StyleRefs::ownRef($node, ['ref' => 'gone'], $resolves))->toBeNull()
            ->and(StyleRefs::defaultComponent($node, ['ref' => 'gone'], $resolves))->toBe('button-style')
            ->and(StyleRefs::defaultComponent($node, [], $resolves))->toBe('button-style')
            ->and(StyleRefs::defaultComponent(['defaultStyle' => false] + $node, [], $resolves))->toBeNull()
            ->and(StyleRefs::defaultComponent(['styleRef' => null, 'defaultStyle' => true], [], $resolves))->toBeNull();
    });
});

describe('ComponentDefinition::choosableText', function () {
    it('lets a text of a heading level or a paragraph choose its tag while its children are phrasing', function () {
        expect(ComponentDefinition::choosableText('h2', []))->toBeTrue()
            ->and(ComponentDefinition::choosableText('p', []))->toBeTrue()
            ->and(ComponentDefinition::choosableText('h2', ['div']))->toBeFalse()
            ->and(ComponentDefinition::choosableText('div', []))->toBeFalse()
            ->and(ComponentDefinition::choosableText(null, []))->toBeFalse();
    });
});
