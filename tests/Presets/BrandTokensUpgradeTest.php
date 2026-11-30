<?php

use celo4ever\fieldslibrary\brand\TextTokens;
use celo4ever\fieldslibrary\presets\BrandTokensUpgrade;

require_once dirname(__DIR__) . '/Brand/Support/foundations.php';

// The 2.16.0 Brand tokens (docs/specs/BRAND-TOKENS.md §7): a preset names the Brand's tokens. A Figma colour token
// c-<slug> is the Brand's <slug>; inside a custom value or an extra token a group's stop and the white and black
// keywords drop the c- of their variable, while a named colour keeps --fl-c-<slug>, its own variable
// (BrandModel::colorVar()); a text's values are its Brand text style with the overrides it needs (TextTokens).

// Pre:  none
// Post: returns the default Brand loaded from a file with the stop primary-500, the named colours navy / bg and
//       c / accent (slug c-accent), the size h1 (36 → 56) and the text style h1 that takes it
function fl_btu_brand(): array
{
    static $brand = null;

    return $brand ??= TextTokens::sectionModel(fl_fs_section([
        'colors' => [fl_fs_color('primary-500', '#112233', 'primary/500'), fl_fs_color('navy-bg', '#000080', 'navy/bg'), fl_fs_color('c-accent', '#ff6600', 'c/accent')],
        'sizes' => [fl_fs_size('font-size-h1', ['base' => 36, 'lg' => 56]), fl_fs_size('font-size-orphan', ['base' => 10, 'lg' => 10])],
        'textStyles' => [fl_fs_style('h1', 'Heading 1', 'Inter', 'font-size-h1', ['weight' => 700])],
    ]));
}

// Pre:  $nodes maps a node id to its settings
// Post: returns preset settings holding those nodes
function fl_btu_settings(array $nodes): array
{
    return ['nodes' => $nodes, 'toggles' => [], 'options' => []];
}

describe('colours', function () {
    it('names each Figma colour token c-<slug> by the Brand\'s slug, white and black by the registry\'s keywords, at every breakpoint and state', function () {
        $settings = fl_btu_settings(['root' => ['style' => [
            'bgColor' => 'c-navy-bg',
            'textColor' => ['base' => 'c-white', 'hover' => 'c-black', 'md:hover' => 'c-primary-500'],
            'borderColor' => 'c-primary-500',
            'paddingX' => 'section',
        ]]]);

        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand()))->toBe(['settings' => fl_btu_settings(['root' => ['style' => [
            'bgColor' => 'navy-bg',
            'textColor' => ['base' => 'white', 'hover' => 'black', 'md:hover' => 'primary-500'],
            'borderColor' => 'primary-500',
            'paddingX' => 'section',
        ]]]), 'unmapped' => []]);
    });

    it('drops the c- of a stop\'s and a keyword\'s variable in gradients, shadows, strokes and extra tokens, and keeps a named colour\'s', function () {
        $settings = fl_btu_settings(['card' => [
            'style' => [
                'bgColor' => 'radial-gradient(at_20%_0%,color-mix(in_srgb,var(--fl-c-white)_85%,transparent)_0%,transparent_65%),linear-gradient(90deg,var(--fl-c-primary-500)_0%,var(--fl-c-navy-bg)_100%)',
                'boxShadow' => '0px_-4px_20px_0px_var(--fl-c-black)',
                'stroke' => ['base' => '0px_-1px_0px_0px_var(--fl-c-navy-bg)', 'lg' => '0px_-1px_0px_0px_var(--fl-c-primary-500)'],
            ],
            'extra' => 'bg-[var(--fl-c-primary-500)] min-w-0',
        ]]);

        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand())['settings']['nodes']['card'])->toBe([
            'style' => [
                'bgColor' => 'radial-gradient(at_20%_0%,color-mix(in_srgb,var(--fl-white)_85%,transparent)_0%,transparent_65%),linear-gradient(90deg,var(--fl-primary-500)_0%,var(--fl-c-navy-bg)_100%)',
                'boxShadow' => '0px_-4px_20px_0px_var(--fl-black)',
                'stroke' => ['base' => '0px_-1px_0px_0px_var(--fl-c-navy-bg)', 'lg' => '0px_-1px_0px_0px_var(--fl-primary-500)'],
            ],
            'extra' => 'bg-[var(--fl-primary-500)] min-w-0',
        ]);
    });

    it('keeps a value c-<slug> that is itself one of the Brand\'s colours, and renames the old token of that colour to it', function () {
        $settings = fl_btu_settings([
            'label' => ['style' => ['textColor' => 'c-accent']],
            'chip' => ['style' => ['textColor' => 'c-c-accent', 'bgColor' => 'linear-gradient(90deg,var(--fl-c-c-accent),transparent)']],
        ]);

        $upgraded = BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand())['settings'];

        expect($upgraded['nodes']['label'])->toBe(['style' => ['textColor' => 'c-accent']])
            ->and($upgraded['nodes']['chip'])->toBe(['style' => ['textColor' => 'c-accent', 'bgColor' => 'linear-gradient(90deg,var(--fl-c-c-accent),transparent)']]);
    });

    it('renames c-<slug> only in the colour groups, where it is a Figma colour, and a var(--fl-c-…) wherever it is', function () {
        $settings = fl_btu_settings(['root' => ['style' => [
            'textStyle' => 'c-lead',
            'transition' => 'c-navy-bg',
            'boxShadow' => '0px_2px_4px_0px_var(--fl-c-primary-500)',
            'bgColor' => 'c-navy-bg',
        ]]]);

        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand())['settings']['nodes']['root']['style'])->toBe([
            'textStyle' => 'c-lead',
            'transition' => 'c-navy-bg',
            'boxShadow' => '0px_2px_4px_0px_var(--fl-primary-500)',
            'bgColor' => 'navy-bg',
        ]);
    });

    it('reports no missing colour for a c-<slug> value outside the colour groups', function () {
        $settings = fl_btu_settings(['root' => ['style' => ['textStyle' => 'c-gone', 'bgColor' => 'c-navy-bg']]]);

        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand())['unmapped'])->toBe([]);
    });

    it('reports a Figma colour token the Brand does not have and leaves the preset as it was', function () {
        $settings = fl_btu_settings(['root' => ['style' => ['bgColor' => 'c-navy-bg', 'textColor' => 'c-gone']]]);

        $upgraded = BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand());

        expect($upgraded['settings'])->toBeNull()
            ->and($upgraded['unmapped'])->not->toBe([]);
    });
});

describe('texts', function () {
    it('names a text\'s Figma style by the Brand text style, without the sizes it draws itself', function () {
        $settings = fl_btu_settings(['title' => ['style' => ['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'lg' => 'font-size-h1-lg'], 'textColor' => 'c-navy-bg'], 'tag' => 'h2']]);

        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand())['settings']['nodes']['title'])->toBe(['style' => ['textStyle' => 'h1', 'textColor' => 'navy-bg'], 'tag' => 'h2']);
    });

    it('moves a library text\'s style from textSize to textStyle', function () {
        $settings = fl_btu_settings(['description' => ['style' => ['textSize' => 'body-lg', 'textColor' => 'ink-body']]]);

        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand())['settings']['nodes']['description'])->toBe(['style' => ['textStyle' => 'body-lg', 'textColor' => 'ink-body']]);
    });

    it('leaves the settings as they were when a text value has no Brand token, and says which node holds it', function () {
        $settings = fl_btu_settings([
            'root' => ['style' => ['bgColor' => 'c-navy-bg']],
            'title' => ['style' => ['textStyle' => 'h1', 'textSize' => 'font-size-orphan-base']],
        ]);

        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand()))->toBe([
            'settings' => null,
            'unmapped' => ['title: textSize font-size-orphan-base: no text style of the Brand takes the size font-size-orphan at base'],
        ]);
    });
});

describe('upgradeSettings()', function () {
    it('changes nothing the second time', function () {
        $settings = fl_btu_settings([
            'root' => ['style' => ['bgColor' => 'linear-gradient(90deg,var(--fl-c-primary-500),var(--fl-c-navy-bg))', 'textColor' => 'c-white'], 'extra' => 'border-[var(--fl-c-navy-bg)]'],
            'title' => ['style' => ['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-lg']]],
            'body' => ['style' => ['textSize' => 'body-md']],
        ]);

        $once = BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand())['settings'];

        expect($once)->not->toBeNull()
            ->and(BrandTokensUpgrade::upgradeSettings($once, fl_btu_brand()))->toBe(['settings' => null, 'unmapped' => []]);
    });

    it('is null for settings that name no old token', function () {
        $settings = fl_btu_settings(['root' => ['style' => ['bgColor' => 'navy-bg', 'textStyle' => 'h1', 'paddingX' => 'section'], 'extra' => 'min-w-0', 'ref' => 'a-uid']]);

        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand()))->toBe(['settings' => null, 'unmapped' => []]);
    });

    it('is null for settings without nodes', function (array $settings) {
        expect(BrandTokensUpgrade::upgradeSettings($settings, fl_btu_brand()))->toBe(['settings' => null, 'unmapped' => []]);
    })->with([
        'no nodes' => [['toggles' => ['image' => true]]],
        'nodes that are no map' => [['nodes' => 'root']],
    ]);
});
