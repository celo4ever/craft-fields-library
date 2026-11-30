<?php

namespace celo4ever\fieldslibrary\tests\Presets\Support;

/**
 * Inline component manifests (docs/specs/P2-CONTRACTS.md §1) for the preset tests, valid against
 * TestRegistry: 'promo' (two variants, a nested node tree, a background node, a styleRef node, a toggle
 * owned by a node, an option and a ref owned by the roots, and a sample) and 'badge' (one variant, nothing but nodes).
 */
final class Manifests
{
    // Pre:  none
    // Post: returns the 'promo' manifest
    public static function promo(): array
    {
        return [
            'handle' => 'promo',
            'name' => 'Promo',
            'category' => 'modules',
            'settingsVersion' => 2,
            'toggles' => ['badge' => ['label' => 'Show badge', 'node' => 'badge']],
            'options' => ['align' => ['label' => 'Align', 'values' => [['value' => 'left', 'label' => 'Left'], ['value' => 'center', 'label' => 'Center']]]],
            'refs' => ['card' => ['label' => 'Card style', 'component' => 'badge']],
            'samples' => ['visual' => ['label' => 'Visual']],
            'variants' => [
                'default' => ['label' => 'Promo', 'nodes' => [
                    ['id' => 'content', 'label' => 'Container', 'tag' => 'div', 'background' => true, 'children' => [
                        ['id' => 'title', 'label' => 'Title', 'tag' => 'h2'],
                        ['id' => 'badge', 'label' => 'Badge', 'tag' => 'span'],
                        ['id' => 'button', 'label' => 'Button', 'tag' => 'a', 'profile' => 'button', 'styleRef' => ['badge']],
                    ]],
                ]],
                'wide' => ['label' => 'Wide', 'nodes' => [
                    ['id' => 'content', 'label' => 'Section', 'tag' => 'section', 'children' => [
                        ['id' => 'title', 'label' => 'Title', 'tag' => 'h2', 'controls' => ['-padding']],
                    ]],
                ]],
            ],
        ];
    }

    // Pre:  none
    // Post: returns the 'badge' manifest
    public static function badge(): array
    {
        return [
            'handle' => 'badge',
            'name' => 'Badge',
            'category' => 'styles',
            'settingsVersion' => 1,
            'variants' => [
                'default' => ['label' => 'Badge', 'nodes' => [
                    ['id' => 'root', 'label' => 'Badge', 'tag' => 'span'],
                ]],
            ],
        ];
    }

    // Pre:  none
    // Post: returns handle => manifest for every test manifest
    public static function all(): array
    {
        return ['promo' => self::promo(), 'badge' => self::badge()];
    }
}
