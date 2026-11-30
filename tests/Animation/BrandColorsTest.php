<?php

use celo4ever\fieldslibrary\animation\BrandColors;
use celo4ever\fieldslibrary\brand\BrandModel;

// The Brand colours an animation's colour may take (docs/specs/ANIMATIONS.md): those the Brand's CSS writes, so the
// scene follows a Brand change.

// Pre:  none
// Post: returns the default Brand with a named colour «Navy / bg» and its secondary group on
function fl_an_brand(): array
{
    $model = BrandModel::defaults();
    $model['colors'][] = ['slug' => 'navy-bg', 'group' => null, 'hex' => '#0b1b3f', 'name' => 'Navy / bg'];
    foreach ($model['colorGroups'] as $i => $group) {
        $model['colorGroups'][$i]['enabled'] = true;
    }

    return $model;
}

describe('BrandColors', function () {
    it('offers each stop of an active group under its group, the named colours, then white and black', function () {
        $options = BrandColors::options(fl_an_brand(), ['navy-bg' => 'Navy / bg']);
        $primary = array_values(array_filter($options, static fn (array $o): bool => str_starts_with($o['slug'], 'primary-')));

        expect(count($primary))->toBe(10)
            ->and($primary[6])->toMatchArray(['slug' => 'primary-600', 'label' => 'Primary 600', 'group' => 'Primary'])
            ->and($primary[6]['hex'])->toMatch('/^#[0-9a-f]{6}$/')
            ->and(array_slice($options, -3))->toBe([
                ['slug' => 'navy-bg', 'label' => 'Navy / bg', 'hex' => '#0b1b3f', 'group' => 'Colours'],
                ['slug' => 'white', 'label' => 'White', 'hex' => '#ffffff', 'group' => 'Colours'],
                ['slug' => 'black', 'label' => 'Black', 'hex' => '#000000', 'group' => 'Colours'],
            ]);
    });

    it('leaves out the stops of a group that is off', function () {
        $model = BrandModel::defaults();
        $off = array_values(array_filter($model['colorGroups'], static fn (array $g): bool => !$g['enabled']))[0]['slug'];

        expect(array_filter(BrandColors::options($model, []), static fn (array $o): bool => str_starts_with($o['slug'], "{$off}-")))->toBe([]);
    });

    it('gives the CSS variable the Brand writes for a colour it offers, and none for another', function () {
        $model = fl_an_brand();

        expect(BrandColors::variable($model, 'primary-600'))->toBe('--fl-primary-600')
            ->and(BrandColors::variable($model, 'navy-bg'))->toBe('--fl-c-navy-bg')
            ->and(BrandColors::variable($model, 'white'))->toBe('--fl-white')
            ->and(BrandColors::variable($model, 'black'))->toBe('--fl-black')
            ->and(BrandColors::variable($model, 'gone-500'))->toBeNull()
            ->and(BrandColors::variable(BrandModel::defaults(), 'secondary-500'))->toBeNull();
    });
});
