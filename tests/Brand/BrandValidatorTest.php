<?php

use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The lists of a posted Brand (docs/specs/BRAND-TOKENS.md §2, §4): every library name present, each slug kebab-case and
// once in its list, a colour group's ten stops, a text style's font one of the Brand's, its values per breakpoint in
// range. Errors carry the path the page maps to the input.

// Pre:  $edit changes the posted Brand (this site's model, as GET api/brand answers it)
// Post: returns the validate() result of the Brand after $edit
function fl_bv_validate(Closure $edit): array
{
    $h = BrandHarness::site();
    $posted = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);

    return (new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001'))->validate($edit($posted));
}

// Pre:  $result is a validate() result
// Post: returns its errors as '<path> <code>'
function fl_bv_errors(array $result): array
{
    return array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", $result['errors']);
}

// Pre:  $b is a posted Brand; $list one of its lists
// Post: returns $b without the entry $slug of $list
function fl_bv_without(array $b, string $list, string $slug): array
{
    $b[$list] = array_values(array_filter($b[$list], static fn (array $entry): bool => $entry['slug'] !== $slug));

    return $b;
}

describe('a posted Brand', function () {
    it('is this site\'s Brand back when nothing changed', function () {
        $result = fl_bv_validate(static fn (array $b): array => $b);

        expect($result['errors'])->toBe([])
            ->and($result['model'])->toBe(BrandHarness::siteModel());
    });

    it('takes a Brand\'s own colour group, named colour, font and text style', function () {
        $result = fl_bv_validate(static function (array $b): array {
            $b = BrandEdits::font(BrandEdits::group($b, 'sand', 'Sand', '#D8C3A5'), ['slug' => 'serif', 'family' => 'Lora']);
            $b['colors'][] = ['slug' => 'accent', 'group' => null, 'hex' => '123456'];
            $b['textStyles'][] = ['slug' => 'lead', 'name' => 'Lead', 'font' => 'serif', 'weight' => 500, 'sizes' => ['base' => 20, 'lg' => 24], 'lineHeights' => ['base' => 1.4], 'letterSpacings' => ['base' => -0.01, 'xl' => 0]];

            return $b;
        });

        expect($result['errors'])->toBe([])
            ->and(BrandModel::entry($result['model'], 'colorGroups', 'sand'))->toBe(['slug' => 'sand', 'name' => 'Sand', 'role' => '', 'enabled' => true])
            ->and(BrandEdits::hex($result['model'], 'sand-500'))->toBe('#d8c3a5')
            ->and(BrandModel::entry($result['model'], 'colors', 'accent'))->toBe(['slug' => 'accent', 'group' => null, 'hex' => '#123456', 'name' => ''])
            // A style posted without them is upright, with its own case and a unitless line height.
            ->and(BrandModel::entry($result['model'], 'textStyles', 'lead'))->toBe(['slug' => 'lead', 'name' => 'Lead', 'font' => 'serif', 'weight' => 500, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 20, 'lg' => 24], 'lineHeights' => ['base' => 1.4], 'letterSpacings' => ['base' => -0.01, 'xl' => 0]]);
    });

    it('keeps primary and neutral on, whatever it posts', function () {
        $result = fl_bv_validate(static function (array $b): array {
            foreach (BrandNames::COLOR_GROUPS as $group) {
                $b = BrandEdits::set($b, 'colorGroups', $group, ['enabled' => false]);
            }

            return $b;
        });

        expect(array_column($result['model']['colorGroups'], 'enabled', 'slug'))->toBe(['primary' => true, 'secondary' => false, 'neutral' => true]);
    });
});

describe('a list', function () {
    it('requires each of the library\'s names, naming the missing one', function (string $list, string $slug, string $message) {
        $result = fl_bv_validate(static fn (array $b): array => fl_bv_without($b, $list, $slug));

        expect($result['model'])->toBeNull()
            ->and(array_filter($result['errors'], static fn (array $e): bool => $e['path'] === "brand.{$list}" && $e['code'] === 'required'))->not->toBe([])
            ->and(array_column($result['errors'], 'message'))->toContain($message);
    })->with([
        'a colour group' => ['colorGroups', 'neutral', "The Brand has no colour 'neutral': the library's presets use it."],
        'a text style' => ['textStyles', 'caption', "The Brand has no text style 'caption': the library's presets use it."],
        'a spacing' => ['spacing', 'xl', "The Brand has no spacing 'xl': the library's presets use it."],
        'a radius' => ['radius', 'full', "The Brand has no radius 'full': the library's presets use it."],
        'the principal font' => ['fonts', 'principal', "The Brand has no font 'principal': the library's presets use it."],
    ]);

    it('requires each of a colour group\'s ten stops among the colours, the library\'s and a Brand\'s own', function () {
        $library = fl_bv_validate(static fn (array $b): array => fl_bv_without($b, 'colors', 'primary-300'));
        $own = fl_bv_validate(static fn (array $b): array => fl_bv_without(BrandEdits::group($b, 'sand', 'Sand', '#d8c3a5'), 'colors', 'sand-900'));

        expect(fl_bv_errors($library))->toBe(['brand.colors required'])
            ->and($library['errors'][0]['message'])->toContain("'primary-300'")
            ->and(fl_bv_errors($own))->toBe(['brand.colors required'])
            ->and($own['errors'][0]['message'])->toContain("'sand-900'");
    });

    it('is refused as a map or a value that is no list, and so is an entry that is no object', function () {
        $map = fl_bv_validate(static function (array $b): array {
            $b['spacing'] = array_column($b['spacing'], null, 'slug');

            return $b;
        });
        $entry = fl_bv_validate(static function (array $b): array {
            $b['radius'][] = 'x';

            return $b;
        });

        expect(fl_bv_errors($map)[0])->toBe('brand.spacing invalid_type')
            ->and(fl_bv_errors($entry))->toBe(['brand.radius.4 invalid_type']);
    });
});

describe('a slug', function () {
    it('is kebab-case and once in its list, the second one refused', function (Closure $edit, string $path) {
        expect(fl_bv_errors(fl_bv_validate($edit)))->toContain("{$path} invalid_value");
    })->with([
        'a colour group twice' => [static fn (array $b): array => [...$b, 'colorGroups' => [...$b['colorGroups'], $b['colorGroups'][0]]], 'brand.colorGroups.3.slug'],
        'a colour twice' => [static fn (array $b): array => [...$b, 'colors' => [...$b['colors'], $b['colors'][4]]], 'brand.colors.30.slug'],
        'a font twice' => [static fn (array $b): array => [...$b, 'fonts' => [...$b['fonts'], $b['fonts'][0]]], 'brand.fonts.1.slug'],
        'a text style twice' => [static fn (array $b): array => [...$b, 'textStyles' => [...$b['textStyles'], $b['textStyles'][2]]], 'brand.textStyles.8.slug'],
        'a spacing twice' => [static fn (array $b): array => [...$b, 'spacing' => [...$b['spacing'], $b['spacing'][1]]], 'brand.spacing.7.slug'],
        'a colour not kebab-case' => [static fn (array $b): array => [...$b, 'colors' => [...$b['colors'], ['slug' => 'Warm Sand', 'group' => null, 'hex' => '#123456']]], 'brand.colors.30.slug'],
        'a radius not kebab-case' => [static fn (array $b): array => BrandEdits::set($b, 'radius', 'lg', ['slug' => 'lg-']), 'brand.radius.2.slug'],
        'a text style of no text' => [static fn (array $b): array => BrandEdits::set($b, 'textStyles', 'h3', ['slug' => 3]), 'brand.textStyles.3.slug'],
    ]);
});

describe('a colour', function () {
    it('belongs to one of the Brand\'s groups or to none, and is a 6-digit hex', function () {
        $result = fl_bv_validate(static function (array $b): array {
            $b['colors'][] = ['slug' => 'stone', 'group' => 'ghost', 'hex' => '#123456'];
            $b['colors'][] = ['slug' => 'mist', 'group' => null, 'hex' => '#12345'];

            return $b;
        });

        expect(fl_bv_errors($result))->toBe(['brand.colors.30.group invalid_value', 'brand.colors.31.hex invalid_value']);
    });
});

describe('a text style', function () {
    it('draws with one of the Brand\'s fonts', function () {
        $result = fl_bv_validate(static fn (array $b): array => BrandEdits::set($b, 'textStyles', 'h2', ['font' => 'serif']));
        $missing = fl_bv_validate(static function (array $b): array {
            unset($b['textStyles'][2]['font']);

            return $b;
        });

        expect(fl_bv_errors($result))->toBe(['brand.textStyles.2.font invalid_value'])
            ->and($result['errors'][0]['message'])->toBe('A text style draws with one of the Brand\'s fonts.')
            ->and(fl_bv_errors($missing))->toBe(['brand.textStyles.2.font invalid_value']);
    });

    it('has a name and a weight of 100 to 900 in steps of 100', function () {
        $result = fl_bv_validate(static function (array $b): array {
            $b = BrandEdits::set($b, 'textStyles', 'h1', ['name' => ' ', 'weight' => 1000]);

            return BrandEdits::set($b, 'textStyles', 'h2', ['weight' => '500']);
        });

        expect(fl_bv_errors($result))->toBe(['brand.textStyles.1.name required', 'brand.textStyles.1.weight invalid_value', 'brand.textStyles.2.weight invalid_value']);
    });

    it('sets each value per breakpoint within its range: a size of 1 to 400 px, a line height of 0 to 10, a letter spacing of -1 to 1 em', function (array $values, array $errors) {
        $result = fl_bv_validate(static fn (array $b): array => BrandEdits::set($b, 'textStyles', 'body-md', $values));

        expect(fl_bv_errors($result))->toBe($errors);
    })->with([
        'every edge in range' => [['sizes' => ['base' => 1, 'xl' => 400], 'lineHeights' => ['base' => 0, 'md' => 10], 'letterSpacings' => ['base' => -1, 'sm' => 1]], []],
        'a Figma wordmark\'s line height of 0.038' => [['lineHeights' => ['base' => 0.038]], []],
        'a size of 0 at base' => [['sizes' => ['base' => 0]], ['brand.textStyles.5.sizes.base invalid_value']],
        'a size over 400 at lg' => [['sizes' => ['base' => 16, 'lg' => 401]], ['brand.textStyles.5.sizes.lg invalid_value']],
        'a line height of 11 at md' => [['lineHeights' => ['base' => 1.6, 'md' => 11]], ['brand.textStyles.5.lineHeights.md invalid_value']],
        'a negative line height' => [['lineHeights' => ['base' => -0.5]], ['brand.textStyles.5.lineHeights.base invalid_value']],
        'a letter spacing of -2 at base' => [['letterSpacings' => ['base' => -2]], ['brand.textStyles.5.letterSpacings.base invalid_value']],
        'a value that is no number' => [['sizes' => ['base' => '16']], ['brand.textStyles.5.sizes.base invalid_value']],
        'a value at an unknown breakpoint' => [['sizes' => ['base' => 16, 'xxl' => 20]], ['brand.textStyles.5.sizes.xxl invalid_value']],
        'no value at base' => [['lineHeights' => ['md' => 1.5]], ['brand.textStyles.5.lineHeights.base required']],
    ]);

    it('keeps its values in breakpoint order, whatever order they are posted in', function () {
        $result = fl_bv_validate(static fn (array $b): array => BrandEdits::set($b, 'textStyles', 'h1', ['sizes' => ['xl' => 72, 'base' => 40, 'md' => 56]]));

        expect(BrandModel::entry($result['model'], 'textStyles', 'h1')['sizes'])->toBe(['base' => 40, 'md' => 56, 'xl' => 72]);
    });
});

describe('a gradient', function () {
    it('ends at colours of the Brand, or at none', function () {
        $stops = fl_bv_validate(static fn (array $b): array => ['gradient' => ['enabled' => true, 'from' => 'primary-300', 'to' => 'neutral-900']] + $b);
        $none = fl_bv_validate(static fn (array $b): array => ['gradient' => ['enabled' => false, 'from' => '', 'to' => null]] + $b);
        $unknown = fl_bv_validate(static fn (array $b): array => ['gradient' => ['enabled' => true, 'from' => 'primary', 'to' => 'gold-500']] + $b);

        expect($stops['model']['gradient'])->toBe(['enabled' => true, 'from' => 'primary-300', 'to' => 'neutral-900'])
            ->and($none['model']['gradient'])->toBe(['enabled' => false, 'from' => null, 'to' => null])
            ->and(fl_bv_errors($unknown))->toBe(['brand.gradient.from invalid_value', 'brand.gradient.to invalid_value']);
    });

    it('keeps an end in a group that is off, which it draws again when the group is back on, as the default Brand\'s', function () {
        $result = fl_bv_validate(static fn (array $b): array => BrandEdits::set(['gradient' => ['enabled' => false, 'from' => 'primary-500', 'to' => 'secondary-500']] + $b, 'colorGroups', 'secondary', ['enabled' => false]));

        expect(fl_bv_errors($result))->toBe([])
            ->and($result['model']['gradient'] ?? null)->toBe(['enabled' => false, 'from' => 'primary-500', 'to' => 'secondary-500']);
    });
});

describe('one owner per CSS variable', function () {
    it('refuses a token whose variable another token, the layout or a reserved name writes, naming the later row', function (Closure $edit, string $path) {
        expect(fl_bv_errors(fl_bv_validate($edit)))->toBe(["{$path} invalid_value"]);
    })->with([
        'a colour group\'s stop on a radius' => [static function (array $b): array {
            $b['radius'][] = ['slug' => '500', 'value' => '4px', 'name' => ''];

            return BrandEdits::group($b, 'radius', 'Radius', '#ff0000');
        }, 'brand.colors.35.slug'],
        'a text style on another\'s line height' => [static function (array $b): array {
            $b['textStyles'][] = ['slug' => 'h1-leading'] + $b['textStyles'][1];

            return $b;
        }, 'brand.textStyles.8.slug'],
        'a text style on the family override' => [static function (array $b): array {
            $b['textStyles'][] = ['slug' => 'family'] + $b['textStyles'][1];

            return $b;
        }, 'brand.textStyles.8.slug'],
        'a colour on a text colour that follows the background' => [static function (array $b): array {
            $b['colors'][] = ['slug' => 'ink-strong', 'group' => null, 'hex' => '#ff0000'];

            return $b;
        }, 'brand.colors.30.slug'],
        'a colour group\'s stop on a spacing' => [static function (array $b): array {
            $b['spacing'][] = ['slug' => 'x-300', 'value' => '12px', 'name' => ''];

            return BrandEdits::group($b, 'spacing-x', 'Spacing x', '#ff0000');
        }, 'brand.colors.33.slug'],
        'a colour group\'s stop on a font' => [static function (array $b): array {
            return BrandEdits::group(BrandEdits::font($b, ['slug' => '900', 'family' => 'Lora']), 'font', 'Font', '#ff0000');
        }, 'brand.colors.39.slug'],
    ]);

    it('takes a named colour whose variable is its own, --fl-c-<slug>, even with another token\'s name', function () {
        $result = fl_bv_validate(static function (array $b): array {
            foreach (['accent', 'radius-sm', 'section-max', 'font-principal', 'text-h1'] as $slug) {
                $b['colors'][] = ['slug' => $slug, 'group' => null, 'hex' => '#ff0000', 'name' => ''];
            }

            return $b;
        });

        expect($result['errors'])->toBe([])
            ->and(BrandModel::entry($result['model'], 'colors', 'accent'))->toBe(['slug' => 'accent', 'group' => null, 'hex' => '#ff0000', 'name' => ''])
            ->and(BrandModel::colorVar($result['model'], 'radius-sm'))->toBe('--fl-c-radius-sm');
    });
});

describe('a colour named as one of the registry\'s own colours', function () {
    it('is refused at its slug, since a preset\'s value would name both', function (string $slug) {
        $result = fl_bv_validate(static function (array $b) use ($slug): array {
            $b['colors'][] = ['slug' => $slug, 'group' => null, 'hex' => '#123456', 'name' => 'Mine'];

            return $b;
        });

        expect(fl_bv_errors($result))->toBe(['brand.colors.30.slug invalid_value'])
            ->and($result['errors'][0]['message'])->toBe("“{$slug}” is one of the colours the controls offer beside the Brand's: give it another name.");
    })->with(BrandNames::RESERVED_COLORS);

    it('is refused as a group\'s stop too, and a group whose stops name none of them is taken', function () {
        $amber = fl_bv_validate(static fn (array $b): array => BrandEdits::group($b, 'amber', 'Amber', '#f59e0b'));
        $gold = fl_bv_validate(static fn (array $b): array => BrandEdits::group($b, 'gold', 'Gold', '#f59e0b'));

        expect(fl_bv_errors($amber))->toBe(['brand.colors.34.slug invalid_value'])
            ->and(fl_bv_errors($gold))->toBe([]);
    });
});

describe('a text style named as one of the controls\' own sizes', function () {
    it('is refused at its slug, since a preset\'s textSize value would read as the style', function (string $slug) {
        $result = fl_bv_validate(static function (array $b) use ($slug): array {
            $b['textStyles'][] = ['slug' => $slug, 'name' => 'Small', 'font' => 'principal', 'weight' => 400, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 14], 'lineHeights' => ['base' => 1.5], 'letterSpacings' => ['base' => 0]];

            return $b;
        });

        expect(fl_bv_errors($result))->toBe(['brand.textStyles.8.slug invalid_value'])
            ->and($result['errors'][0]['message'])->toBe("“{$slug}” is one of the sizes the controls offer beside the Brand's styles: give the style another name.");
    })->with(BrandNames::RESERVED_TEXT_STYLES);
});

describe('the fields a Figma file fills', function () {
    it('keeps a colour\'s name, a spacing\'s and a radius\'s, trimmed', function () {
        $result = fl_bv_validate(static function (array $b): array {
            $b['colors'][] = ['slug' => 'navy-bg', 'group' => null, 'hex' => '#0a1f44', 'name' => ' navy / bg '];
            $b['spacing'][] = ['slug' => 'space-16', 'value' => '16px', 'name' => ' space / 16 '];
            $b['radius'][] = ['slug' => 'radius-8', 'value' => '8px', 'name' => 'radius / 8'];

            return $b;
        });

        expect($result['errors'])->toBe([])
            ->and(BrandModel::entry($result['model'], 'colors', 'navy-bg')['name'])->toBe('navy / bg')
            ->and(BrandModel::entry($result['model'], 'spacing', 'space-16')['name'])->toBe('space / 16')
            ->and(BrandModel::entry($result['model'], 'radius', 'radius-8')['name'])->toBe('radius / 8');
    });

    it('refuses a name that is no text or longer than 255 characters', function () {
        $result = fl_bv_validate(static function (array $b): array {
            $b['colors'][] = ['slug' => 'navy-bg', 'group' => null, 'hex' => '#0a1f44', 'name' => ['navy']];

            return BrandEdits::set($b, 'spacing', 'md', ['name' => str_repeat('x', 256)]);
        });

        expect(fl_bv_errors($result))->toBe(['brand.colors.30.name invalid_type', 'brand.spacing.3.name invalid_value']);
    });

    it('keeps a text style\'s italic, case and line-height unit', function () {
        $result = fl_bv_validate(static fn (array $b): array => BrandEdits::set($b, 'textStyles', 'caption', ['italic' => true, 'case' => 'all-small-caps', 'lineHeightUnit' => 'percent']));
        $none = fl_bv_validate(static fn (array $b): array => BrandEdits::set($b, 'textStyles', 'caption', ['italic' => 0, 'case' => '', 'lineHeightUnit' => null]));

        expect($result['errors'])->toBe([])
            ->and(array_intersect_key(BrandModel::entry($result['model'], 'textStyles', 'caption'), array_flip(['italic', 'case', 'lineHeightUnit'])))->toBe(['italic' => true, 'case' => 'all-small-caps', 'lineHeightUnit' => 'percent'])
            ->and(array_intersect_key(BrandModel::entry($none['model'], 'textStyles', 'caption'), array_flip(['italic', 'case', 'lineHeightUnit'])))->toBe(['italic' => false, 'case' => null, 'lineHeightUnit' => null]);
    });

    it('keeps the line-height unit auto, Figma\'s, which draws the font\'s own', function () {
        $result = fl_bv_validate(static fn (array $b): array => BrandEdits::set($b, 'textStyles', 'caption', ['lineHeightUnit' => 'auto']));

        expect($result['errors'])->toBe([])
            ->and(BrandModel::entry($result['model'], 'textStyles', 'caption')['lineHeightUnit'])->toBe('auto');
    });

    it('refuses an italic that is no true or false, a case it cannot draw and a line-height unit other than percent, px or auto', function () {
        $result = fl_bv_validate(static fn (array $b): array => BrandEdits::set($b, 'textStyles', 'caption', ['italic' => 'yes', 'case' => 'shout', 'lineHeightUnit' => 'em']));

        expect(fl_bv_errors($result))->toBe(['brand.textStyles.7.italic invalid_type', 'brand.textStyles.7.case invalid_value', 'brand.textStyles.7.lineHeightUnit invalid_value'])
            ->and($result['errors'][1]['message'])->toBe('A case is uppercase, lowercase, capitalize, small-caps or all-small-caps.');
    });
});

describe('a text mark', function () {
    // Pre:  $mark sets some of a posted mark's properties; $current is the stored Brand (default: this site's)
    // Post: returns the validate() result of this site's Brand posting the one new mark «Glow» with $mark
    $post = static function (array $mark, ?array $current = null): array {
        $h = BrandHarness::site();
        $current ??= $h->brand->current();
        $posted = json_decode(json_encode($current, JSON_THROW_ON_ERROR), true);
        $posted['marks'] = [$mark + ['uid' => null, 'name' => 'Glow']];

        return (new BrandValidator($current, $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001'))->validate($posted);
    };

    it('takes a fill of one of the Brand\'s colours below full opacity, or a gradient of two or more stops, a stop of none included', function () use ($post) {
        $color = $post(['fill' => ['color' => 'primary-600', 'opacity' => 0.4]]);
        $gradient = $post(['fill' => ['gradient' => ['angle' => 90, 'stops' => [['color' => 'primary-600', 'opacity' => 1, 'position' => 0], ['color' => null, 'opacity' => 0.5, 'position' => 100]]]]]);

        expect($color['errors'])->toBe([])
            ->and($color['model']['marks'][0]['fill'])->toBe(['color' => 'primary-600', 'opacity' => 0.4])
            ->and($gradient['errors'])->toBe([])
            ->and($gradient['model']['marks'][0]['fill'])->toBe(['gradient' => ['angle' => 90, 'stops' => [['color' => 'primary-600', 'opacity' => 1, 'position' => 0], ['color' => null, 'opacity' => 0.5, 'position' => 100]]]]);
    });

    it('takes white and black as a mark\'s colour, its fill or a stop of its gradient', function () use ($post) {
        $color = $post(['color' => 'white']);
        $fill = $post(['fill' => ['color' => 'black', 'opacity' => 0.5]]);
        $stop = $post(['fill' => ['gradient' => ['angle' => 90, 'stops' => [['color' => 'white', 'opacity' => 1, 'position' => 0], ['color' => 'black', 'opacity' => 1, 'position' => 100]]]]]);

        expect($color['errors'])->toBe([])
            ->and($color['model']['marks'][0]['color'])->toBe('white')
            ->and($fill['errors'])->toBe([])
            ->and($stop['errors'])->toBe([]);
    });

    it('refuses a fill it cannot draw at its fill, and a colour and a fill together', function (array $mark, array $errors) use ($post) {
        expect(fl_bv_errors($post($mark)))->toBe($errors);
    })->with([
        'a colour the Brand lacks' => [['fill' => ['color' => 'gone', 'opacity' => 0.5]], ['brand.marks.0.fill invalid_value', 'brand.marks.0 required']],
        'an opacity above 1' => [['fill' => ['color' => 'primary-600', 'opacity' => 2]], ['brand.marks.0.fill invalid_value', 'brand.marks.0 required']],
        'no opacity' => [['fill' => ['color' => 'primary-600']], ['brand.marks.0.fill invalid_value', 'brand.marks.0 required']],
        'a gradient of one stop' => [['fill' => ['gradient' => ['angle' => 90, 'stops' => [['color' => 'primary-600', 'opacity' => 1, 'position' => 0]]]]], ['brand.marks.0.fill invalid_value', 'brand.marks.0 required']],
        'a stop past 100' => [['fill' => ['gradient' => ['angle' => 90, 'stops' => [['color' => 'primary-600', 'opacity' => 1, 'position' => 0], ['color' => 'primary-700', 'opacity' => 1, 'position' => 150]]]]], ['brand.marks.0.fill invalid_value', 'brand.marks.0 required']],
        'an angle of no number' => [['fill' => ['gradient' => ['angle' => '90', 'stops' => [['color' => 'primary-600', 'opacity' => 1, 'position' => 0], ['color' => 'primary-700', 'opacity' => 1, 'position' => 100]]]]], ['brand.marks.0.fill invalid_value', 'brand.marks.0 required']],
        'a fill that is no map' => [['fill' => 'primary-600'], ['brand.marks.0.fill invalid_value', 'brand.marks.0 required']],
        'a colour and a fill' => [['color' => 'primary-600', 'fill' => ['color' => 'primary-700', 'opacity' => 0.5]], ['brand.marks.0.fill invalid_value']],
    ]);

    it('takes a letter spacing of -1 to 1 em and a size of one of the Brand\'s text styles', function () use ($post) {
        $ok = $post(['letterSpacing' => 0.1, 'size' => 'h1']);
        $bad = $post(['letterSpacing' => 2, 'size' => 'huge']);

        expect($ok['errors'])->toBe([])
            ->and(array_intersect_key($ok['model']['marks'][0], array_flip(['letterSpacing', 'size'])))->toBe(['letterSpacing' => 0.1, 'size' => 'h1'])
            ->and(fl_bv_errors($bad))->toBe(['brand.marks.0.letterSpacing invalid_value', 'brand.marks.0.size invalid_value', 'brand.marks.0 required']);
    });

    it('is italic, or the text\'s own: italic off is nothing for a mark of the Brand\'s own', function (mixed $italic, ?bool $stored) use ($post) {
        $result = $post(['color' => 'primary-600', 'italic' => $italic]);

        expect($result['errors'])->toBe([])
            ->and($result['model']['marks'][0]['italic'])->toBe($stored);
    })->with([
        'italic' => [true, true],
        'off' => [false, null],
        'unset' => [null, null],
    ]);

    it('is upright when italic is off on a mark the Figma file declares', function () {
        $h = BrandHarness::site();
        $current = $h->brand->current();
        $current['source'] = ['fileKey' => 'K', 'fileName' => 'Kit', 'exportedAt' => '', 'fingerprint' => null, 'loadedAt' => null, 'foundations' => ['marks' => [['slug' => 'glow', 'name' => 'Glow']]]];
        $current['marks'] = [['uid' => 'bbbbbbbb-0000-4000-8000-000000000001', 'name' => 'Glow', 'slug' => 'glow', 'color' => 'primary-600', 'fill' => null, 'font' => null, 'weight' => null, 'italic' => false, 'letterSpacing' => null, 'size' => null, 'case' => null, 'decoration' => null]];
        $posted = json_decode(json_encode($current, JSON_THROW_ON_ERROR), true);
        $result = (new BrandValidator($current, $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000002'))->validate($posted);

        expect($result['errors'])->toBe([])
            ->and($result['model']['marks'][0]['italic'])->toBeFalse()
            ->and($result['model']['source'])->toBe($current['source']);
    });

    it('refuses an italic that is no true or false', function () use ($post) {
        expect(fl_bv_errors($post(['color' => 'primary-600', 'italic' => 'x'])))->toBe(['brand.marks.0.italic invalid_type']);
    });
});

describe('a spacing or radius token named as one of the controls\' own values', function () {
    it('is refused at its slug, since a preset\'s value would read as either', function (string $list, string $slug) {
        $result = fl_bv_validate(static function (array $b) use ($list, $slug): array {
            $b[$list][] = ['slug' => $slug, 'value' => '24px', 'name' => $slug];

            return $b;
        });

        expect(array_values(array_filter(fl_bv_errors($result), static fn (string $e): bool => str_starts_with($e, "brand.{$list}."))))->toHaveCount(1)
            ->and(implode(' ', array_column($result['errors'], 'message')))->toContain("“{$slug}” is one of the");
    })->with([['spacing', '24'], ['spacing', 'px'], ['spacing', 'section'], ['radius', 'none']]);
});

describe('the Background tones (P15)', function () {
    it('takes each ink as a colour of the Brand, white or black, at an alpha below full, the ones left out at their defaults', function () {
        $result = fl_bv_validate(static fn (array $b): array => ['grounds' => ['dark' => ['ink' => 'primary-100', 'ink-surface' => 'black/35']]] + $b);

        expect(fl_bv_errors($result))->toBe([])
            ->and($result['model']['grounds']['dark']['ink'])->toBe('primary-100')
            ->and($result['model']['grounds']['dark']['ink-surface'])->toBe('black/35')
            ->and($result['model']['grounds']['dark']['ink-strong'])->toBe(BrandGrounds::DEFAULTS['dark']['ink-strong'])
            ->and(array_keys($result['model']['grounds']))->toBe(BrandGrounds::TONES);
    });

    it('refuses a colour the Brand lacks and an alpha that is full, none or past it, at the ink\'s path', function () {
        $result = fl_bv_validate(static fn (array $b): array => ['grounds' => ['page' => ['ink' => 'gold-500', 'ink-soft' => 'white/100', 'ink-muted' => 'white/0', 'ink-body' => 'neutral-500/', 'ink-accent' => 7]]] + $b);

        expect(fl_bv_errors($result))->toBe([
            'brand.grounds.page.ink invalid_value', 'brand.grounds.page.ink-body invalid_value', 'brand.grounds.page.ink-soft invalid_value',
            'brand.grounds.page.ink-muted invalid_value',
        ])->and($result['model'])->toBeNull();
    });

    it('keeps a colour in a group that is off, which the CSS draws at its default until the group is on', function () {
        $result = fl_bv_validate(static fn (array $b): array => BrandEdits::set(['grounds' => ['brand' => ['ink-accent' => 'secondary-300']]] + $b, 'colorGroups', 'secondary', ['enabled' => false]));
        $css = BrandGrounds::declarations($result['model']);

        expect(fl_bv_errors($result))->toBe([])
            ->and($result['model']['grounds']['brand']['ink-accent'])->toBe('secondary-300')
            ->and($css['--fl-ground-brand-ink-accent'])->toBe('var(--fl-white)')
            ->and(BrandGrounds::declarations(BrandEdits::set($result['model'], 'colorGroups', 'secondary', ['enabled' => true]))['--fl-ground-brand-ink-accent'])->toBe('var(--fl-secondary-300)');
    });

    it('draws a named colour through its own variable, at its alpha', function () {
        $model = BrandModel::defaults();
        $model['colors'][] = ['slug' => 'navy-bg', 'group' => null, 'hex' => '#051b1d', 'name' => 'Navy'];
        $model['grounds']['tinted']['ink-surface'] = 'navy-bg/40';

        expect(BrandGrounds::declarations($model)['--fl-ground-tinted-ink-surface'])->toBe('color-mix(in srgb, var(--fl-c-navy-bg) 40%, transparent)');
    });
});
