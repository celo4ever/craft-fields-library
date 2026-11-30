<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\helpers\Slug;
use celo4ever\fieldslibrary\presets\PresetHandle;

// The one slug rule (helpers\Slug) and the three names built on it: preset handles, Brand extra colour slugs
// and the Figma foundations' CSS names.

it('lower-cases ASCII and turns every other run into one hyphen, trimmed', function () {
    expect(Slug::kebab('  Warm Sand! '))->toBe('warm-sand')
        ->and(Slug::kebab('black/Light gray'))->toBe('black-light-gray')
        ->and(Slug::kebab('Ámbar 2'))->toBe('mbar-2')
        ->and(Slug::kebab('0'))->toBe('0')
        ->and(Slug::kebab('***'))->toBe('');
});

it('is the kernel of the colour, foundation and handle slugs, each adding only its own rules', function () {
    foreach (['Warm Sand!', 'black/Light gray', 'Brand · 500', 'x'] as $name) {
        expect(BrandModel::slugify($name))->toBe(Slug::kebab($name))
            ->and(FigmaFoundations::slug($name))->toBe(Slug::kebab($name))
            ->and(PresetHandle::fromName($name))->toBe(Slug::kebab($name));
    }

    expect(BrandModel::slugify('***'))->toBe('color')
        ->and(FigmaFoundations::slug('***'))->toBe('')
        ->and(PresetHandle::fromName('***'))->toBe('preset')
        ->and(PresetHandle::fromName('Ámbar 2'))->toBe('ambar-2')
        ->and(PresetHandle::fromName('2 columns'))->toBe('p-2-columns');
});
