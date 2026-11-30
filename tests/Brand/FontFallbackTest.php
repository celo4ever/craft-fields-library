<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\brand\FontFallback;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// A Brand font's fallback (docs/specs/P4-BRAND.md §6): a system font sized to its metrics, so a text drawn before the
// font arrives takes the room it will take and nothing moves when it swaps in; the method web.dev recommends and
// next/font and Fontaine apply.

// Pre:  $edit changes this site's model
// Post: returns the model after $edit
function fl_ff_model(Closure $edit): array
{
    return $edit(BrandHarness::siteModel());
}

describe('the fallback of a Google family', function () {
    it('sizes Arial to DM Sans as Fontaine does: its width ratio, then each metric over the adjusted em', function () {
        // capsize: DM Sans 1000 upm, ascent 992, descent -310, lineGap 0, xWidthAvg 466; Arial 2048, 913.
        expect(FontFallback::forFamily('DM Sans'))->toBe(['local' => 'Arial', 'sizeAdjust' => 104.53, 'ascent' => 94.9, 'descent' => 29.66, 'lineGap' => 0.0])
            ->and(FontFallback::forMetrics([1000, 992, -310, 0, 466], [2048, 1854, -434, 67, 913]))->toBe(['sizeAdjust' => 104.53, 'ascent' => 94.9, 'descent' => 29.66, 'lineGap' => 0.0]);
    });

    it('is built on the system font of its category: Times New Roman for a serif, Courier New for a monospace, else Arial', function () {
        expect(FontFallback::forFamily('Crimson Text')['local'] ?? null)->toBe('Times New Roman')
            ->and(FontFallback::forFamily('Roboto Mono')['local'] ?? null)->toBe('Courier New')
            ->and(FontFallback::forFamily('Inter')['local'] ?? null)->toBe('Arial')
            ->and(FontFallback::forFamily('No Such Family'))->toBeNull();
    });

    it('is written as a face of its own, and every stack names it before sans-serif', function () {
        expect(FontFallback::face('DM Sans', FontFallback::forFamily('DM Sans')))->toBe([
            '@font-face {',
            "  font-family: 'DM Sans Fallback';",
            "  src: local('Arial');",
            '  size-adjust: 104.53%;',
            '  ascent-override: 94.9%;',
            '  descent-override: 29.66%;',
            '  line-gap-override: 0%;',
            '}',
        ])->and(FontFallback::stack('DM Sans'))->toBe("'DM Sans', 'DM Sans Fallback', sans-serif");
    });
});

describe('a measured fallback', function () {
    it('is kept when it is one, and dropped otherwise, never refused', function () {
        $valid = ['local' => 'Arial', 'sizeAdjust' => 101.2, 'ascent' => 95.1, 'descent' => 25.4, 'lineGap' => 0];

        expect(FontFallback::normalize($valid))->toBe(['local' => 'Arial', 'sizeAdjust' => 101.2, 'ascent' => 95.1, 'descent' => 25.4, 'lineGap' => 0.0])
            ->and(FontFallback::normalize(['local' => "Arial'); } body { color: red"] + $valid))->toBeNull()
            ->and(FontFallback::normalize(['sizeAdjust' => '101%'] + $valid))->toBeNull()
            ->and(FontFallback::normalize(['ascent' => 900] + $valid))->toBeNull()
            ->and(FontFallback::normalize(null))->toBeNull();
    });

    it('travels with its font through the validator and Project Config, and a Brand stored before it has none', function () {
        $fallback = ['local' => 'Arial', 'sizeAdjust' => 101.2, 'ascent' => 95.1, 'descent' => 25.4, 'lineGap' => 0.0];
        $posted = fl_ff_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['fallback' => $fallback]));
        $config = BrandHarness::siteConfig();
        unset($config['fonts']['principal']['fallback']);
        $schema1 = BrandHarness::schema1('site')['config'];
        unset($schema1['fonts']['principal']['fallback']);

        $validator = new BrandValidator(BrandHarness::siteModel(), BrandHarness::site(), static fn (): string => 'aaaaaaaa-0000-4000-8000-000000000001');
        $model = $validator->validate($posted)['model'];

        expect($model['fonts'][0]['fallback'] ?? 'missing')->toBe($fallback)
            ->and(BrandModel::fromConfig(BrandModel::toConfig($model))['fonts'][0]['fallback'])->toBe($fallback)
            ->and(BrandModel::fromConfig($config)['fonts'][0]['fallback'])->toBeNull()
            ->and(BrandModel::fromConfig($schema1)['fonts'][0]['fallback'])->toBeNull();
    });
});

describe('the brand CSS', function () {
    it('gives each family it uses one fallback face: a link or upload font its measured one, else its family\'s metrics', function () {
        $measured = ['local' => 'Arial', 'sizeAdjust' => 101.2, 'ascent' => 95.1, 'descent' => 25.4, 'lineGap' => 0.0];
        $css = static fn (Closure $edit): string => BrandCss::build(fl_ff_model($edit));
        $measuredLink = $css(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['fallback' => $measured]));
        $unknownUpload = $css(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['family' => 'Brand Sans', 'source' => 'upload', 'url' => '', 'assetUid' => null, 'fallback' => null]));
        // Two fonts of one family share its face.
        $twice = $css(static fn (array $m): array => BrandEdits::font($m, ['slug' => 'display', 'family' => 'Manrope', 'source' => 'link', 'url' => 'https://fonts.example/manrope.css', 'fallback' => $measured]));
        // A second font a text style draws with, and a third none does.
        $googleAndStyle = $css(static function (array $m): array {
            $m = BrandEdits::set($m, 'fonts', 'principal', ['source' => 'google', 'fallback' => ['local' => 'Arial', 'sizeAdjust' => 50.0, 'ascent' => 50.0, 'descent' => 10.0, 'lineGap' => 0.0]]);
            $m = BrandEdits::font($m, ['slug' => 'crimson-text', 'family' => 'Crimson Text']);
            $m = BrandEdits::font($m, ['slug' => 'lora', 'family' => 'Lora']);

            return BrandEdits::styleFont($m, ['display'], 'crimson-text');
        });

        expect($measuredLink)->toContain("  font-family: 'Manrope Fallback';\n  src: local('Arial');\n  size-adjust: 101.2%;")
            ->and(substr_count($measuredLink, '@font-face'))->toBe(1)
            ->and(substr_count($twice, "font-family: 'Manrope Fallback';"))->toBe(1)
            ->and($unknownUpload)->not->toContain('@font-face')
            ->and($unknownUpload)->toContain("--fl-font-principal: 'Brand Sans', 'Brand Sans Fallback', sans-serif;")
            // A Google font ignores a stored fallback: its family's metrics are the source.
            ->and($googleAndStyle)->toContain("  font-family: 'Manrope Fallback';\n  src: local('Arial');\n  size-adjust: " . FontFallback::forFamily('Manrope')['sizeAdjust'] . '%;')
            ->and($googleAndStyle)->toContain("  font-family: 'Crimson Text Fallback';\n  src: local('Times New Roman');")
            ->and($googleAndStyle)->toContain("--fl-text-display-family: 'Crimson Text', 'Crimson Text Fallback', sans-serif;")
            // A font no text style or mark draws with loads nothing and gets no face.
            ->and($googleAndStyle)->not->toContain("font-family: 'Lora Fallback';");
    });
});
