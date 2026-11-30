<?php

namespace celo4ever\fieldslibrary\controls;

use celo4ever\fieldslibrary\brand\Brand;

// Craft-dependent counterpart of TokenSets: the only file under src/controls/ allowed to touch Craft.
/** @internal */
final class CraftTokenSets
{
    // Pre:  the Craft application is bootstrapped (or Brand::swap() set a service)
    // Post: returns the stored Brand's token sets (TokenSets::fromBrand() of Brand::current(), Project Config
    //       fieldsLibrary.brand); reads only
    public static function current(): array
    {
        return TokenSets::fromBrand(Brand::service()->current());
    }

    // Pre:  the Craft application is bootstrapped (or Brand::swap() set a service)
    // Post: returns the names the stored Brand gives its tokens (labelsFromModel()), for the registry display; reads
    //       only
    public static function labels(): array
    {
        return self::labelsFromModel(Brand::service()->current());
    }

    // Pre:  $model is a Brand model (BrandModel)
    // Post: returns token => the name a person reads: each named colour's name ('navy / bg') and each stop the Figma
    //       file the Brand was loaded from names ('primary / 500'), so the editor offers the design's colours first; each
    //       motion's name; each text style's name, and each of its values at a breakpoint as '<name> · <bp>' ('Heading 1 · lg'); reads nothing
    public static function labelsFromModel(array $model): array
    {
        $labels = [];
        $declared = array_column($model['source']['foundations']['colors'] ?? [], 'name', 'slug');
        foreach ($model['colors'] as $color) {
            $name = $color['name'] !== '' ? $color['name'] : (isset($declared[$color['slug']]) ? implode(' / ', array_map('trim', explode('/', $declared[$color['slug']]))) : '');
            if ($name !== '') {
                $labels[$color['slug']] = $name;
            }
        }
        foreach ($model['motions'] ?? [] as $motion) {
            $labels[$motion['slug']] = $motion['name'];
        }
        foreach ($model['textStyles'] as $style) {
            $labels[$style['slug']] = $style['name'];
            foreach (array_unique([...array_keys($style['sizes']), ...array_keys($style['lineHeights']), ...array_keys($style['letterSpacings'])]) as $bp) {
                $labels["{$style['slug']}--{$bp}"] = "{$style['name']} · {$bp}";
            }
        }

        return $labels;
    }
}
