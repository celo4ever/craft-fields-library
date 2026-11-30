<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\brand\TextTokens;

require_once __DIR__ . '/Support/foundations.php';

// A text's style values in the Brand's tokens (docs/specs/BRAND-TOKENS.md §2, §7): textStyle the Brand text style, and
// textSize, lineHeight and letterSpacing only the overrides the CSS cascade needs to draw what the old Figma tokens
// drew. The file has a Mobile (base), Tablet (md) and Desktop (lg) mode.

// Pre:  none
// Post: returns the section of a file with the sizes h1 (32/40/56), body (14/16/16), display (40/56/72) and an orphan
//       no style takes, and the styles h1, body-md, eyebrow (the body size, uppercase) and display, whose line height
//       and letter spacing vary per mode
function fl_tt_file(): array
{
    return fl_fs_section([
        'modes' => ['m' => ['name' => 'Mobile', 'breakpoint' => 'base'], 't' => ['name' => 'Tablet', 'breakpoint' => 'md'], 'd' => ['name' => 'Desktop', 'breakpoint' => 'lg']],
        'sizes' => [
            fl_fs_size('font-size-h1', ['base' => 32, 'md' => 40, 'lg' => 56]),
            fl_fs_size('font-size-body', ['base' => 14, 'md' => 16, 'lg' => 16]),
            fl_fs_size('font-size-display', ['base' => 40, 'md' => 56, 'lg' => 72]),
            fl_fs_size('font-size-orphan', ['base' => 10, 'md' => 10, 'lg' => 10]),
        ],
        'textStyles' => [
            fl_fs_style('h1', 'Heading 1', 'Inter', 'font-size-h1', ['weight' => 700, 'lineHeight' => 1.25, 'letterSpacing' => -0.02]),
            fl_fs_style('body-md', 'Body', 'Inter', 'font-size-body'),
            fl_fs_style('eyebrow', 'Eyebrow', 'Inter', 'font-size-body', ['case' => 'uppercase']),
            fl_fs_style('display', 'Display', 'Inter', 'font-size-display', ['weight' => 700, 'lineHeight' => 1.2, 'letterSpacing' => -0.01, 'lineHeights' => ['base' => 1.2, 'lg' => 1.1], 'letterSpacings' => ['base' => -0.01, 'lg' => -0.02]]),
        ],
    ]);
}

// Pre:  none
// Post: returns the default Brand loaded from fl_tt_file()
function fl_tt_brand(): array
{
    static $brand = null;

    return $brand ??= TextTokens::sectionModel(fl_tt_file());
}

describe('a library text', function () {
    it('moves its text style from textSize to textStyle, in the place textSize held', function () {
        $converted = TextTokens::convert(['textColor' => 'ink-strong', 'textSize' => 'h2', 'fontWeight' => 'bold'], BrandModel::defaults());

        expect($converted['style'])->toBe(['textColor' => 'ink-strong', 'textStyle' => 'h2', 'fontWeight' => 'bold'])
            ->and(array_keys($converted['style']))->toBe(['textColor', 'textStyle', 'fontWeight'])
            ->and($converted['unmapped'])->toBe([]);
    });

    it('moves its text style per breakpoint and keeps a size that is no text style in textSize', function () {
        $converted = TextTokens::convert(['textSize' => ['base' => 'h3', 'md' => 'h2', 'lg' => 'text-sm']], BrandModel::defaults());

        expect($converted['style'])->toBe(['textStyle' => ['base' => 'h3', 'md' => 'h2'], 'textSize' => ['lg' => 'text-sm']]);
    });
});

describe('a Figma text', function () {
    it('drops the size tokens its text style draws itself', function () {
        $style = ['textAlign' => 'center', 'textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'md' => 'font-size-h1-md', 'lg' => 'font-size-h1-lg'], 'textColor' => 'ink'];

        expect(TextTokens::convert($style, fl_tt_brand()))->toBe(['style' => ['textAlign' => 'center', 'textStyle' => 'h1', 'textColor' => 'ink'], 'unmapped' => []]);
    });

    it('writes a mode its text style does not apply at a breakpoint as <style>--<mode>', function () {
        $style = ['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'md' => 'font-size-h1-md', 'lg' => 'font-size-h1-md']];

        expect(TextTokens::convert($style, fl_tt_brand())['style'])->toBe(['textStyle' => 'h1', 'textSize' => ['lg' => 'h1--md']]);
    });

    it('names another style\'s size by the text style that owns it', function () {
        $style = ['textStyle' => 'eyebrow', 'textSize' => ['base' => 'font-size-h1-base', 'md' => 'font-size-h1-md', 'lg' => 'font-size-h1-lg']];

        expect(TextTokens::convert($style, fl_tt_brand())['style'])->toBe(['textStyle' => 'eyebrow', 'textSize' => ['base' => 'h1--base', 'md' => 'h1--md', 'lg' => 'h1--lg']]);
    });

    it('gives a design with no Tablet version an md override, and lg the one the md override then needs', function () {
        $style = ['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'lg' => 'font-size-h1-lg']];

        expect(TextTokens::convert($style, fl_tt_brand())['style'])->toBe(['textStyle' => 'h1', 'textSize' => ['md' => 'h1--base', 'lg' => 'h1--lg']]);
    });

    it('keeps an exact size at its breakpoint', function () {
        $style = ['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'md' => 'font-size-h1-md', 'lg' => '[60px]']];

        expect(TextTokens::convert($style, fl_tt_brand())['style'])->toBe(['textStyle' => 'h1', 'textSize' => ['lg' => '[60px]']]);
    });

    it('keeps a size that scales with the component at its breakpoint', function () {
        $style = ['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'md' => 'font-size-h1-md'], 'textScale' => ['lg' => '4.5']];

        expect(TextTokens::convert($style, fl_tt_brand())['style'])->toBe(['textStyle' => 'h1', 'textScale' => ['lg' => '4.5']]);
    });

    it('lets a text style set at a higher breakpoint set the size again, while a line height override holds above its own', function () {
        $style = ['textStyle' => ['base' => 'body-md', 'lg' => 'h1'], 'textSize' => ['base' => 'font-size-h1-base', 'lg' => 'font-size-h1-lg'], 'lineHeight' => ['base' => 'none', 'lg' => 'none']];

        expect(TextTokens::convert($style, fl_tt_brand()))->toBe(['style' => ['textStyle' => ['base' => 'body-md', 'lg' => 'h1'], 'textSize' => 'h1--base', 'lineHeight' => 'none'], 'unmapped' => []]);
    });

    it('drops the per-mode line height and letter spacing tokens its text style draws itself', function () {
        $style = [
            'textStyle' => 'display',
            'textSize' => ['base' => 'font-size-display-base', 'md' => 'font-size-display-md', 'lg' => 'font-size-display-lg'],
            'lineHeight' => ['base' => 'display-base', 'lg' => 'display-lg'],
            'letterSpacing' => ['base' => 'display-base', 'lg' => 'display-lg'],
        ];

        expect(TextTokens::convert($style, fl_tt_brand()))->toBe(['style' => ['textStyle' => 'display'], 'unmapped' => []]);
    });

    it('writes a per-mode line height or letter spacing its text style does not apply there as <style>--<mode>', function () {
        $style = ['textStyle' => 'display', 'lineHeight' => 'display-lg', 'letterSpacing' => ['base' => 'display-lg']];

        expect(TextTokens::convert($style, fl_tt_brand()))->toBe(['style' => ['textStyle' => 'display', 'lineHeight' => 'display--lg', 'letterSpacing' => 'display--lg'], 'unmapped' => []]);
    });

    it('reports a size no text style of the Brand takes', function () {
        $converted = TextTokens::convert(['textStyle' => 'body-md', 'textSize' => 'font-size-orphan-base'], fl_tt_brand());

        expect($converted['unmapped'])->toBe(['textSize font-size-orphan-base: no text style of the Brand takes the size font-size-orphan at base']);
    });

    it('reports a line height the old style utility drew at a breakpoint and no Brand token draws', function () {
        $style = ['textStyle' => ['base' => 'body-md', 'lg' => 'h1'], 'textSize' => ['base' => 'font-size-h1-base', 'lg' => 'font-size-h1-lg'], 'lineHeight' => 'none'];

        expect(TextTokens::convert($style, fl_tt_brand())['unmapped'])->toBe(['lineHeight at lg: no token of the Brand draws [1.25,"ratio"]', 'lineHeight at xl: no token of the Brand draws [1.25,"ratio"]']);
    });
});

describe('convert()', function () {
    it('changes nothing in a style it converted already', function (array $style) {
        $converted = TextTokens::convert($style, fl_tt_brand());

        expect($converted)->not->toBeNull()
            ->and(TextTokens::convert($converted['style'], fl_tt_brand()))->toBeNull();
    })->with([
        'a library text' => [['textSize' => ['base' => 'h3', 'lg' => 'h2']]],
        'its own sizes' => [['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'md' => 'font-size-h1-md', 'lg' => 'font-size-h1-lg']]],
        'another style\'s sizes' => [['textStyle' => 'eyebrow', 'textSize' => ['base' => 'font-size-h1-base', 'lg' => 'font-size-h1-lg']]],
        'a missing Tablet version' => [['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'lg' => 'font-size-h1-lg']]],
        'a style per breakpoint' => [['textStyle' => ['base' => 'body-md', 'lg' => 'h1'], 'textSize' => ['base' => 'font-size-h1-base', 'lg' => 'font-size-h1-lg'], 'lineHeight' => ['base' => 'none', 'lg' => 'none']]],
        'per-mode rhythm' => [['textStyle' => 'display', 'lineHeight' => 'display-lg', 'letterSpacing' => ['base' => 'display-lg']]],
    ]);

    it('is null for a Figma text under a Brand never loaded from Figma', function () {
        expect(TextTokens::convert(['textStyle' => 'h1', 'textSize' => ['base' => 'font-size-h1-base', 'lg' => 'font-size-h1-lg']], BrandModel::defaults()))->toBeNull();
    });

    it('is null for a style with no old text value', function (array $style) {
        expect(TextTokens::convert($style, fl_tt_brand()))->toBeNull();
    })->with([
        'no text value' => [['textColor' => 'ink', 'paddingX' => 'md']],
        'a text style alone' => [['textStyle' => 'h1']],
        'the new overrides' => [['textStyle' => 'h1', 'textSize' => ['lg' => 'h1--md'], 'lineHeight' => 'display--lg']],
        'an exact size' => [['textStyle' => 'h1', 'textSize' => '[60px]']],
    ]);
});

describe('the review of 2.16.0', function () {
    it('moves a library style and converts the Figma tokens beside it in one pass', function () {
        $converted = TextTokens::convert(['textSize' => 'h1', 'lineHeight' => 'display-lg'], fl_tt_brand());

        expect($converted)->toBe(['style' => ['textStyle' => 'h1', 'lineHeight' => 'display--lg'], 'unmapped' => []])
            ->and(TextTokens::convert($converted['style'], fl_tt_brand()))->toBeNull();
    });

    it('reads a library style in textSize beside a textStyle as that style\'s size at each breakpoint it sets one', function () {
        expect(TextTokens::convert(['textStyle' => 'eyebrow', 'textSize' => 'h1'], fl_tt_brand())['style'])->toBe(['textStyle' => 'eyebrow', 'textSize' => ['base' => 'h1--base', 'md' => 'h1--md', 'lg' => 'h1--lg']])
            ->and(TextTokens::convert(['textStyle' => 'h2', 'textSize' => 'h1'], BrandModel::defaults())['style'])->toBe(['textStyle' => 'h2', 'textSize' => 'h1--base']);
    });

    it('drops a library style in textSize beside the text style it names, which draws that size itself', function () {
        expect(TextTokens::convert(['textStyle' => 'h1', 'textSize' => 'h1'], fl_tt_brand()))->toBe(['style' => ['textStyle' => 'h1'], 'unmapped' => []]);
    });

    it('drops a per-mode line height or letter spacing token of a style with one value where the style draws it', function () {
        $file = fl_fs_section(['textStyles' => [fl_fs_style('lead', 'Lead', 'Inter', null, ['lineHeights' => ['base' => 1.3], 'letterSpacings' => ['base' => 0.01]]), fl_fs_style('body-md', 'Body', 'Inter', null)]]);

        expect(TextTokens::convert(['textStyle' => 'lead', 'lineHeight' => 'lead-base', 'letterSpacing' => 'lead-base'], TextTokens::sectionModel($file)))->toBe(['style' => ['textStyle' => 'lead'], 'unmapped' => []]);
    });

    it('reports a per-mode token of a style with one value that another style\'s text draws apart, and leaves it out', function () {
        $file = fl_fs_section(['textStyles' => [fl_fs_style('lead', 'Lead', 'Inter', null, ['lineHeights' => ['base' => 1.3]]), fl_fs_style('body-md', 'Body', 'Inter', null)]]);

        $converted = TextTokens::convert(['textStyle' => 'body-md', 'lineHeight' => 'lead-base'], TextTokens::sectionModel($file));

        expect($converted['style'])->toBe(['textStyle' => 'body-md'])
            ->and($converted['unmapped'])->not->toBe([]);
    });

    it('leaves out a size it reports, so the text style\'s own size applies there', function () {
        expect(TextTokens::convert(['textStyle' => 'body-md', 'textSize' => 'font-size-orphan-base'], fl_tt_brand())['style'])->toBe(['textStyle' => 'body-md']);
    });

    it('never reads one of the controls\' own sizes as a text style, even where a model names a style so', function (array $style) {
        $model = BrandModel::defaults();
        $model['textStyles'][] = ['slug' => 'text-sm', 'name' => 'Small', 'font' => 'principal', 'weight' => 400, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 14], 'lineHeights' => ['base' => 1.5], 'letterSpacings' => ['base' => 0]];

        expect(TextTokens::convert($style, $model))->toBeNull();
    })->with([
        'alone' => [['textSize' => 'text-sm']],
        'beside a text style' => [['textStyle' => 'h2', 'textSize' => 'text-sm']],
    ]);
});

describe('sectionModel()', function () {
    it('is the default Brand loaded from the file with every row\'s default', function () {
        expect(TextTokens::sectionModel(fl_tt_file()))->toBe(FoundationsMerge::firstLoad(BrandModel::defaults(), fl_tt_file()));
    });
});
