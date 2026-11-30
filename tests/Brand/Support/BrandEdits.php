<?php

namespace celo4ever\fieldslibrary\tests\Brand\Support;

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\ColorScale;

/**
 * The edits of a schema-2 Brand model the tests make, as the Brand page posts them: a colour group with its ten stops
 * written out, a font, an entry of a list changed. They work on a model and on the 'brand' of a decoded GET api/brand
 * answer alike, since both are the same lists. Pure.
 */
final class BrandEdits
{
    // Pre:  $model is a Brand model; $hex a 6-digit hex
    // Post: returns $model with the group $slug ({slug, name, role, enabled}; in its place when it has one, else
    //       last) and its ten stops ColorScale generates from $hex, replacing the group's colours it had (in their
    //       place, else appended)
    public static function group(array $model, string $slug, string $name, string $hex, bool $enabled = true, string $role = ''): array
    {
        $model = self::put($model, 'colorGroups', ['slug' => $slug, 'name' => $name, 'role' => $role, 'enabled' => $enabled]);
        $stops = [];
        foreach (ColorScale::generate($hex) as $stop => $value) {
            $stops[] = ['slug' => "{$slug}-{$stop}", 'group' => $slug, 'hex' => $value, 'name' => ''];
        }
        $at = array_search($slug, array_column($model['colors'], 'group'), true);
        $others = array_values(array_filter($model['colors'], static fn (array $c): bool => $c['group'] !== $slug));
        array_splice($others, $at === false ? count($others) : $at, 0, $stops);
        $model['colors'] = $others;

        return $model;
    }

    // Pre:  $model is a Brand model
    // Post: returns $model without the group $slug and its colours
    public static function withoutGroup(array $model, string $slug): array
    {
        $model['colorGroups'] = array_values(array_filter($model['colorGroups'], static fn (array $g): bool => $g['slug'] !== $slug));
        $model['colors'] = array_values(array_filter($model['colors'], static fn (array $c): bool => $c['group'] !== $slug));

        return $model;
    }

    // Pre:  $model is a Brand model; $font holds a slug and a family
    // Post: returns $model with $font (source google, no url, file or fallback unless given) in its place when the
    //       Brand has a font with its slug, else last
    public static function font(array $model, array $font): array
    {
        return self::put($model, 'fonts', $font + ['source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null]);
    }

    // Pre:  $model is a Brand model; $styles are slugs of its text styles
    // Post: returns $model with each of $styles drawing with the font $font
    public static function styleFont(array $model, array $styles, string $font): array
    {
        foreach ($styles as $style) {
            $model = self::set($model, 'textStyles', $style, ['font' => $font]);
        }

        return $model;
    }

    // Pre:  $model is a Brand model; $list one of its lists, holding an entry $slug
    // Post: returns $model with that entry's keys in $values replaced (a nested map whole)
    public static function set(array $model, string $list, string $slug, array $values): array
    {
        foreach ($model[$list] as $i => $entry) {
            if ($entry['slug'] === $slug) {
                $model[$list][$i] = array_replace($entry, $values);

                return $model;
            }
        }
        throw new \InvalidArgumentException("The Brand has no {$list} entry {$slug}.");
    }

    // Pre:  $model is a Brand model
    // Post: returns the hex of its colour $slug, or null when it has none
    public static function hex(array $model, string $slug): ?string
    {
        return BrandModel::entry($model, 'colors', $slug)['hex'] ?? null;
    }

    // Pre:  $entry holds a slug
    // Post: returns $model with $entry in $list: in place of the entry with its slug, else last
    private static function put(array $model, string $list, array $entry): array
    {
        foreach ($model[$list] as $i => $item) {
            if ($item['slug'] === $entry['slug']) {
                $model[$list][$i] = $entry;

                return $model;
            }
        }
        $model[$list][] = $entry;

        return $model;
    }
}
