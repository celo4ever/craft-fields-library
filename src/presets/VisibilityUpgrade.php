<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The P8 node visibility upgrade (docs/specs/P8-VISIBILITY.md): before P8 a preset showed or hid a node through
 * a preset-wide gate toggle ("Show icon"); since P8 every node has its own visibility group. A gate that was
 * off becomes the visibility 'hidden' (every breakpoint) of each node it gated in the preset's variant, which
 * renders the same HTML: the templates leave out a node hidden on every breakpoint as they left out a gated
 * one. Every gate leaves the toggles, on or off, also where the variant had no node for it.
 *
 * GATES is frozen from the manifests before P8 (schemas/manifests.json at plugin schema 2.2.0): the
 * manifests no longer declare gates, so the upgrade cannot read them. The entries 'loadMore' gate hid the
 * load-more button with its wrapper div, the 'loadMoreRow' node since P8. The Content 'subtitle' gate names
 * 'heading.subtitle', a node Content lost in 2.4.0 and drew again from 2.17.0.
 *
 * @internal
 */
final class VisibilityUpgrade
{
    public const GATES = [
        'brands' => [
            'scroll' => ['heading' => ['heading']],
            'row' => ['heading' => ['heading']],
            'grid' => ['heading' => ['heading']],
        ],
        'carousel' => [
            'default' => ['heading' => ['heading']],
        ],
        'columns' => [
            'default' => ['heading' => ['heading'], 'icon' => ['icon'], 'button' => ['button']],
        ],
        'content' => [
            'standard' => ['image' => ['imageCol'], 'subtitle' => ['heading.subtitle'], 'description' => ['heading.description']],
            'card' => ['image' => ['image'], 'subtitle' => ['heading.subtitle'], 'description' => ['heading.description']],
        ],
        'cta' => [
            'default' => ['image' => ['imageCol'], 'buttons' => ['buttonsRow']],
        ],
        'entries' => [
            'cards' => ['heading' => ['heading'], 'image' => ['image'], 'meta' => ['meta'], 'description' => ['description'], 'button' => ['button'], 'loadMore' => ['loadMoreRow']],
            'portfolio' => ['heading' => ['heading'], 'image' => ['image'], 'meta' => ['meta'], 'button' => ['button'], 'loadMore' => ['loadMoreRow']],
            'featured' => [
                'heading' => ['heading'], 'meta' => ['featuredLabel', 'meta'], 'description' => ['featuredDescription'],
                'button' => ['featuredButton', 'button'], 'featuredImage' => ['featuredImageCol'], 'image' => ['image'],
                'loadMore' => ['loadMoreRow'], 'sectionCta' => ['sectionCta'],
            ],
        ],
        'faqs' => [
            'columns' => ['heading' => ['heading']],
            'two-columns' => ['heading' => ['heading']],
        ],
        'feature' => [
            'grid' => ['heading' => ['heading'], 'image' => ['image'], 'button' => ['button']],
            'list' => ['heading' => ['heading'], 'link' => ['link']],
            'split' => ['heading' => ['heading'], 'image' => ['imageCol']],
        ],
        'footer' => [
            'default' => ['newsletter' => ['newsletterCol']],
        ],
        'hero-carousel' => [
            'default' => ['description' => ['heading.description'], 'buttons' => ['buttonsRow']],
        ],
        'hero' => [
            'default' => ['description' => ['heading.description'], 'buttons' => ['buttonsRow'], 'image' => ['imageCol']],
        ],
        'section' => [
            'default' => ['heading' => ['heading']],
        ],
        'testimonials' => [
            'grid' => ['heading' => ['heading']],
            'scroll' => ['heading' => ['heading']],
            'vertical' => ['heading' => ['heading']],
        ],
    ];

    // Pre:  none
    // Post: returns the gate toggle names of $component across its variants, in GATES order
    public static function gateNames(string $component): array
    {
        $names = [];
        foreach (self::GATES[$component] ?? [] as $gates) {
            foreach (array_keys($gates) as $name) {
                $names[$name] = true;
            }
        }

        return array_map('strval', array_keys($names));
    }

    // Pre:  $settings is a preset settings object of $component
    // Post: returns whether its toggles hold a gate of $component
    public static function needsUpgrade(string $component, array $settings): bool
    {
        $toggles = is_array($settings['toggles'] ?? null) ? $settings['toggles'] : [];

        return array_intersect(array_map('strval', array_keys($toggles)), self::gateNames($component)) !== [];
    }

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with every gate of $component out of the toggles and, for each gate that
    //       was false, the visibility of its nodes in $variant set to 'hidden' (other style groups and keys
    //       kept in place); null when the toggles hold no gate
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        if (!self::needsUpgrade($component, $settings)) {
            return null;
        }
        $gates = self::GATES[$component][$variant] ?? [];
        foreach (self::gateNames($component) as $name) {
            if (!array_key_exists($name, $settings['toggles'])) {
                continue;
            }
            if ($settings['toggles'][$name] === false) {
                foreach ($gates[$name] ?? [] as $id) {
                    $node = is_array($settings['nodes'][$id] ?? null) ? $settings['nodes'][$id] : [];
                    $style = is_array($node['style'] ?? null) ? $node['style'] : [];
                    $style['visibility'] = 'hidden';
                    $node['style'] = $style;
                    $settings['nodes'][$id] = $node;
                }
            }
            unset($settings['toggles'][$name]);
        }

        return $settings;
    }
}
