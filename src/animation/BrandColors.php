<?php

namespace celo4ever\fieldslibrary\animation;

use celo4ever\fieldslibrary\brand\BrandModel;

/**
 * The Brand colours a pasted animation's colour may take (docs/specs/ANIMATIONS.md): exactly those the Brand's CSS writes
 * (BrandCss::sections()), each by the variable the page holds, so the scene follows a Brand change. Pure.
 *
 * @internal
 */
final class BrandColors
{
    // White and black are the Brand's keywords, written beside its tokens.
    private const KEYWORDS = ['white' => ['White', '#ffffff'], 'black' => ['Black', '#000000']];

    // Pre:  $model is a Brand model; $labels is CraftTokenSets::labelsFromModel()'s, token => the name a person reads
    // Post: returns [{slug, label, hex, group}] in the Brand page's order: each stop of an active group (the group's
    //       name and the stop as label, 'Primary 600', so a chosen one reads whole; the group's name as group), the
    //       colours of no group (their name, else the slug), then white and black, these under 'Colours'
    public static function options(array $model, array $labels): array
    {
        $active = BrandModel::activeColors($model);
        $names = array_column($model['colorGroups'], 'name', 'slug');
        $options = [];
        foreach (BrandModel::activeGroups($model) as $group) {
            foreach ($model['colors'] as $color) {
                if ($color['group'] === $group && isset($active[$color['slug']])) {
                    $name = (string) ($names[$group] ?? $group);
                    $stop = substr($color['slug'], strlen((string) $group) + 1);
                    $options[] = ['slug' => $color['slug'], 'label' => $stop !== '' ? "{$name} {$stop}" : $color['slug'], 'hex' => $active[$color['slug']], 'group' => $name];
                }
            }
        }
        foreach ($model['colors'] as $color) {
            if ($color['group'] === null && isset($active[$color['slug']])) {
                $options[] = ['slug' => $color['slug'], 'label' => (string) ($labels[$color['slug']] ?? $color['slug']), 'hex' => $active[$color['slug']], 'group' => 'Colours'];
            }
        }
        foreach (self::KEYWORDS as $slug => [$label, $hex]) {
            $options[] = ['slug' => $slug, 'label' => $label, 'hex' => $hex, 'group' => 'Colours'];
        }

        return $options;
    }

    // Pre:  $model is a Brand model
    // Post: returns the CSS variable the Brand writes for $slug (BrandModel::colorVar(), or a keyword's), or null for
    //       a colour it does not write
    public static function variable(array $model, string $slug): ?string
    {
        if (isset(self::KEYWORDS[$slug])) {
            return "--fl-{$slug}";
        }

        return isset(BrandModel::activeColors($model)[$slug]) ? BrandModel::colorVar($model, $slug) : null;
    }
}
