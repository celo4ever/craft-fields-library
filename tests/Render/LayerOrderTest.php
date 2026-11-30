<?php

use celo4ever\fieldslibrary\css\LayerOrder;

// The site's cascade layer order (docs/integrations/FORMS-PRESET-LOOK.md): a forms plugin's layers go after Tailwind's
// base and before its components and utilities, so a preset's classes on the plugin's markup win over its theme and
// the theme still wins over Tailwind's reset. css/export writes the statement, css/verify checks the built CSS.

describe('LayerOrder', function () {
    it('puts the forms plugin\'s layers between Tailwind\'s base and its components', function () {
        expect(LayerOrder::statement(['plugin-base', 'plugin-theme']))->toBe('@layer properties, theme, base, plugin-base, plugin-theme, components, utilities;')
            ->and(LayerOrder::statement([]))->toBe('@layer properties, theme, base, components, utilities;')
            ->and(LayerOrder::fileContent(['plugin-base']))->toEndWith("\n@layer properties, theme, base, plugin-base, components, utilities;\n");
    });

    it('reads the layers a stylesheet declares, in the order it first declares them', function () {
        $css = '@layer properties, theme, base, plugin-base, components, utilities;@layer properties{a{b:c}}@layer theme{}@layer plugin-base{x{y:z}}@layer utilities{.p-1{padding:1px}}';

        expect(LayerOrder::declared($css))->toBe(['properties', 'theme', 'base', 'plugin-base', 'components', 'utilities']);
    });

    it('passes a built stylesheet that declares the plugin\'s layers first, and names each one it declares late or not at all', function () {
        $tailwind = '@layer properties{}@layer theme{}@layer base{}@layer components;@layer utilities{}';
        $ordered = LayerOrder::statement(['plugin-base']) . $tailwind;

        expect(LayerOrder::check($ordered, ['plugin-base']))->toBe([])
            ->and(LayerOrder::check($tailwind . '@layer plugin-base{}', ['plugin-base']))->toHaveCount(1)
            ->and(LayerOrder::check($tailwind, ['plugin-base', 'plugin-theme']))->toHaveCount(2)
            ->and(LayerOrder::check($tailwind, []))->toBe([]);
    });
});
