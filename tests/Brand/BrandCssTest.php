<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandFonts;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\figma\verify\PreviewRenderer;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

require_once __DIR__ . '/Support/brand-files.php';
require_once dirname(__DIR__) . '/Manifest/support.php';

// The brand CSS and fonts (docs/specs/P4-BRAND.md §5–§6, docs/specs/BRAND-TOKENS.md §3): build() for the site build,
// rootCss() as plain CSS for a page the build does not compile.

// Pre:  $edit changes a Brand model (null: none)
// Post: returns this site's model after $edit
function fl_brand_model(?Closure $edit = null): array
{
    $model = BrandHarness::siteModel();

    return $edit === null ? $model : $edit($model);
}

// Pre:  $model is a Brand model
// Post: returns $model with a second font, Playfair Display, the one display, h1 and h2 draw with
function fl_brand_with_serif(array $model): array
{
    return BrandEdits::styleFont(BrandEdits::font($model, ['slug' => 'secondary', 'family' => 'Playfair Display']), ['display', 'h1', 'h2'], 'secondary');
}

describe('brand CSS', function () {
    it('is deterministic and equals the exported site file', function () {
        $css = BrandCss::build(fl_brand_model());

        expect($css)->toBe(BrandCss::build(fl_brand_model()))
            ->and($css)->toBe(BrandHarness::siteCss())
            ->and($css)->not->toMatch('/\d{4}-\d{2}-\d{2} \d{2}:\d{2}/')
            ->and($css)->toStartWith(BrandCss::HEADER . "\n");
    });

    it('writes the Brand\'s content width, which every block\'s cap reads (docs/specs/LAYOUT.md)', function () {
        $model = fl_brand_model();
        $model['layout']['sectionMax'] = '1200px';

        expect(BrandCss::build(fl_brand_model()))->toContain('  --fl-section-max: 1280px;')
            ->and(BrandCss::build($model))->toContain('  --fl-section-max: 1200px;');
    });

    it('defines the 300 stops the registry offers (REG9), and 700 and 900, for every active group', function () {
        $css = BrandCss::build(fl_brand_model());

        expect($css)->toContain('  --fl-primary-300: #a98cff;')
            ->and($css)->toContain('  --fl-neutral-300: #cac8c2;')
            ->and($css)->toContain('  --fl-secondary-300: #8c8c8c;')
            ->and($css)->toContain('  --fl-neutral-900: #3e3b36;')
            ->and(preg_match_all('/--fl-(primary|secondary|neutral)-\d+:/', $css))->toBe(30);
    });

    it('writes each stop the Brand stores as it stores it, not one generated from its 500', function () {
        $vars = BrandCss::vars(BrandEdits::set(fl_brand_model(), 'colors', 'primary-300', ['hex' => '#abcdef']));

        expect($vars['--fl-primary-300'])->toBe('#abcdef')
            ->and($vars['--fl-primary-500'])->toBe('#4000ff')
            ->and($vars['--fl-primary-400'])->toBe('#8359ff');
    });

    it('leaves the secondary group out while it is off, and drops a gradient whose end is inactive', function () {
        $gradient = static function (bool $secondary): Closure {
            return static function (array $m) use ($secondary): array {
                $m = BrandEdits::set($m, 'colorGroups', 'secondary', ['enabled' => $secondary]);
                $m['gradient'] = ['enabled' => true, 'from' => 'primary-500', 'to' => 'secondary-500'];

                return $m;
            };
        };
        $off = BrandCss::build(fl_brand_model($gradient(false)));
        $on = BrandCss::vars(fl_brand_model($gradient(true)));
        $stops = BrandCss::vars(fl_brand_model(static fn (array $m): array => ['gradient' => ['enabled' => true, 'from' => 'primary-300', 'to' => 'neutral-900']] + $m));

        expect($off)->not->toContain('--fl-secondary-')
            ->and($off)->not->toContain('--fl-gradient')
            ->and($on['--fl-gradient'])->toBe('linear-gradient(90deg, var(--fl-primary-500), var(--fl-secondary-500))')
            ->and($stops['--fl-gradient'])->toBe('linear-gradient(90deg, var(--fl-primary-300), var(--fl-neutral-900))');
    });

    it('draws a colour group of the Brand\'s own and each text style\'s own font', function () {
        $model = fl_brand_with_serif(BrandEdits::group(fl_brand_model(), 'sand', 'Sand', '#d8c3a5'));
        $vars = BrandCss::vars($model);
        $sections = array_column(BrandCss::sections($model), 0);

        expect($vars['--fl-sand-300'])->toBe('#ede4d7')
            ->and($vars['--fl-sand-500'])->toBe('#d8c3a5')
            ->and(array_slice($sections, 0, 6))->toBe(['primary', 'secondary', 'neutral', 'sand', 'keywords', 'background tones'])
            ->and($vars['--fl-font-secondary'])->toBe("'Playfair Display', 'Playfair Display Fallback', sans-serif")
            ->and($vars['--fl-text-h1-family'])->toBe("'Playfair Display', 'Playfair Display Fallback', sans-serif")
            ->and($vars['--fl-text-h3-family'])->toBe("'Manrope', 'Manrope Fallback', sans-serif")
            ->and($vars['--fl-text-h2-leading'])->toBe('1.15')
            ->and($vars['--fl-text-display'])->toBe('105px');
    });

    it('writes a colour of no group as its own variable, --fl-c-<slug>, apart from every other token\'s, as the registry offers it', function () {
        $model = fl_brand_model();
        $model['colors'][] = ['slug' => 'accent', 'group' => null, 'hex' => '#123456', 'name' => 'Accent'];
        $sections = array_column(BrandCss::sections($model), 1, 0);

        expect(BrandModel::activeColors($model))->toHaveKey('accent')
            ->and($sections['colors'])->toBe(['--fl-c-accent' => '#123456'])
            ->and(BrandCss::vars($model))->not->toHaveKey('--fl-accent')
            ->and([BrandModel::colorVar($model, 'accent'), BrandModel::colorVar($model, 'primary-500')])->toBe(['--fl-c-accent', '--fl-primary-500'])
            ->and(BrandCss::sections(fl_brand_model()))->not->toContain(['colors', []]);
    });

    it('writes white and black as constants for the custom values that name them, whatever the Brand holds', function () {
        $sections = array_column(BrandCss::sections(fl_brand_model()), 1, 0);

        expect($sections['keywords'])->toBe(['--fl-white' => '#ffffff', '--fl-black' => '#000000'])
            ->and(BrandCss::build(fl_brand_model()))->toContain("  /* keywords */\n  --fl-white: #ffffff;\n  --fl-black: #000000;\n");
    });

    it('writes each value a text style sets at a breakpoint as the constant a preset\'s override names', function () {
        $model = BrandEdits::set(fl_brand_model(), 'textStyles', 'h1', ['sizes' => ['base' => 40, 'lg' => 56], 'lineHeights' => ['base' => 1.2, 'lg' => 1.1]]);
        $sections = array_column(BrandCss::sections($model), 1, 0);

        expect($sections['text style values'])->toMatchArray(['--fl-text-h1--base' => '40px', '--fl-text-h1--lg' => '56px', '--fl-leading-h1--base' => '1.2', '--fl-leading-h1--lg' => '1.1', '--fl-text-h2--base' => '32px'])
            ->and($sections['text style values'])->not->toHaveKey('--fl-leading-h2--base')
            ->and(array_column(BrandCss::sections($model), 0))->toContain('text style values');
    });

    it('gives each text style its own letter spacing in em, whatever its font, and no font a letter spacing', function () {
        $model = fl_brand_with_serif(fl_brand_model());
        $model = BrandEdits::set($model, 'textStyles', 'h1', ['letterSpacings' => ['base' => 0.05]]);
        $model = BrandEdits::set($model, 'textStyles', 'caption', ['letterSpacings' => ['base' => 0]]);
        $vars = BrandCss::vars($model);

        expect($vars['--fl-text-h1-tracking'])->toBe('0.05em')
            ->and($vars['--fl-text-h2-tracking'])->toBe('-0.01em')
            ->and($vars['--fl-text-h3-tracking'])->toBe('-0.01em')
            ->and($vars['--fl-text-caption-tracking'])->toBe('0em')
            ->and(preg_grep('/^--fl-font-.+-tracking$/', array_keys($vars)))->toBe([]);
    });

    it('keeps a colour group whose slug equals a section title apart from that section', function () {
        $vars = BrandCss::vars(BrandEdits::group(fl_brand_model(), 'spacing', 'Spacing', '#123456'));

        expect($vars['--fl-spacing-500'])->toBe('#123456')
            ->and($vars['--fl-spacing-xs'])->toBe('4px')
            ->and($vars['--fl-radius-full'])->toBe('9999px');
    });

    it('writes an @font-face for an uploaded font with a file, never for one without or a font that is not uploaded', function () {
        $uid = '11111111-2222-4333-8444-555555555555';
        $files = static fn (string $u): ?array => $u === $uid ? ['url' => 'https://cdn.example/brand.woff2', 'filename' => 'brand.woff2'] : null;
        $css = BrandCss::build(fl_brand_model(static function (array $m) use ($uid): array {
            $m = BrandEdits::set($m, 'fonts', 'principal', ['family' => 'Brand Sans', 'source' => 'upload', 'url' => '', 'assetUid' => $uid]);
            $m = BrandEdits::font($m, ['slug' => 'serif', 'family' => 'Brand Serif', 'source' => 'upload', 'assetUid' => '99999999-2222-4333-8444-555555555555']);

            return BrandEdits::font($m, ['slug' => 'display', 'family' => 'Lora', 'source' => 'google', 'assetUid' => $uid]);
        }), $files);

        expect($css)->toContain("/* principal font-face (uploaded) */\n@font-face {\n  font-family: 'Brand Sans';\n  src: url('https://cdn.example/brand.woff2') format('woff2');\n  font-weight: 100 900;")
            ->and(substr_count($css, 'font-face (uploaded)'))->toBe(1)
            ->and(strpos($css, '@font-face'))->toBeLessThan(strpos($css, ':root {'))
            ->and(BrandCss::fontFormat('OTF'))->toBe('opentype')
            ->and(BrandCss::fontFormat('eot'))->toBeNull();
    });

    it('rejects an unsafe uploaded font URL in @font-face', function (string $badUrl) {
        $uid = '11111111-2222-4333-8444-555555555555';
        $model = fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['family' => 'Brand Sans', 'source' => 'upload', 'url' => '', 'assetUid' => $uid]));
        $files = static fn (string $u): ?array => $u === $uid ? ['url' => $badUrl, 'filename' => 'brand.woff2'] : null;

        expect(fn () => BrandCss::build($model, $files))->toThrow(\InvalidArgumentException::class, 'The brand CSS would hold the font URL');
    })->with([
        'javascript scheme' => ['javascript:alert(1)'],
        'closing paren injection' => ['https://cdn.example/f.woff2); } body { color: red'],
        'backslash escape' => ["https://cdn.example/f\\'.woff2"],
        'style tag' => ['https://cdn.example/</style><script>alert(1)</script>'],
        'newline' => ["https://cdn.example/f.woff2\n}"],
    ]);
});

describe('the plain brand CSS', function () {
    it('is the build without its Tailwind utilities: the same :root, media queries, marks and motions (each a plain class), no @utility and no @source', function () {
        $model = BrandEdits::set(json_decode((string) file_get_contents(__DIR__ . '/fixtures/brand-marks-model.json'), true, 512, JSON_THROW_ON_ERROR), 'textStyles', 'h1', ['sizes' => ['base' => 56, 'md' => 64]]);
        $root = BrandCss::rootCss($model);
        $build = BrandCss::build($model);

        expect($root)->not->toContain('@utility')
            ->and($root)->not->toContain('@source')
            ->and($root)->toStartWith(BrandCss::HEADER . "\n")
            ->and($root)->toEndWith("}\n")
            ->and($root)->toContain("@media (width >= 48rem) {\n  :root {\n    --fl-text-h1: 64px;\n  }\n}")
            ->and($root)->toContain(".fl-mark-accent {\n  color: var(--fl-primary-600);")
            ->and($root)->toContain(".fl-motion-rise {\n  @media (prefers-reduced-motion: no-preference) {")
            ->and($build)->toContain('@utility fl-text-h1 {')
            // Removing the utilities' block from the build, and taking each motion's utility as a plain class, leaves the plain CSS.
            ->and(str_replace('@utility fl-motion-', '.fl-motion-', (string) preg_replace('/\n\/\* brand text styles: [^\n]*\*\/\n.*?(?=\n\/\* brand text marks:)/s', '', $build)))->toBe($root);
    });

    it('leaves the utilities of the text styles a Figma file brought out and keeps their variables', function () {
        $model = FoundationsMerge::firstLoad(fl_brand_model(), FigmaFoundations::fromExport(fl_bf_export('K', 'Kit'))['figma']);
        $root = BrandCss::rootCss($model);

        expect(BrandCss::build($model))->toContain('@utility fl-text-heading-1 {')
            ->and(BrandCss::build($model))->not->toContain('@utility ts-')
            ->and($root)->not->toContain('@utility')
            ->and($root)->toContain('  --fl-c-brand-ink: #051b1d;')
            ->and($root)->toContain('  --fl-text-heading-1--lg: 56px;')
            ->and($root)->toContain("  font-family: 'Crimson Text Fallback';");
    });
});

describe('brand fonts', function () {
    it('prints this site\'s font link as the layout loads it', function () {
        expect(BrandFonts::tags(fl_brand_model()))->toBe('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;display=swap">');
    });

    it('combines the Google families into one request after the link fonts, and loads nothing for uploads', function () {
        $google = fl_brand_with_serif(fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['source' => 'google', 'family' => 'DM Sans'])));
        $mixed = fl_brand_with_serif(fl_brand_model());
        $upload = fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['source' => 'upload']));

        expect(BrandFonts::tags($google))->toBe(implode("\n", [
            '<link rel="preconnect" href="https://fonts.googleapis.com">',
            '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>',
            '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&amp;family=Playfair+Display:wght@400;500;600;700&amp;display=swap">',
        ]))
            ->and(explode("\n", BrandFonts::tags($mixed))[0])->toStartWith('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope')
            ->and(BrandFonts::tags($mixed))->toContain('family=Playfair+Display:wght@400;500;600;700&amp;display=swap')
            ->and(BrandFonts::tags($upload))->toBe('')
            ->and(BrandFonts::list($upload))->toBe([['slug' => 'principal', 'family' => 'Manrope', 'source' => 'upload', 'href' => null]]);
    });

    it('declares to the pages Verify measures only the families the Brand loads from a URL, never a system one', function () {
        // Manrope from a stylesheet and Playfair Display from Google load; Arial set with no URL and Brand Sans with no
        // file load nothing (a system family, or none), and Inter draws no style: a family with no face is declared
        // only when a face was asked for, or Verify would stop on a fallback.
        $model = BrandEdits::font(BrandEdits::font(fl_brand_with_serif(fl_brand_model()), ['slug' => 'system', 'family' => 'Arial', 'source' => 'link']), ['slug' => 'unused', 'family' => 'Inter']);
        $model = BrandEdits::styleFont(BrandEdits::font($model, ['slug' => 'uploaded', 'family' => 'Brand Sans', 'source' => 'upload']), ['caption'], 'uploaded');
        $model = BrandEdits::styleFont($model, ['body-sm'], 'system');
        $uploaded = fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['source' => 'upload', 'assetUid' => '4491704d-1111-4111-8111-111111111111']));

        expect(BrandFonts::families($model))->toBe(['Manrope', 'Playfair Display'])
            ->and(BrandFonts::families($uploaded))->toBe(['Manrope'])
            ->and(BrandFonts::families(fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['source' => 'upload']))))->toBe([])
            ->and(BrandFonts::declaration($model))->toBe('<meta name="fl-fonts" content="[&quot;Manrope&quot;,&quot;Playfair Display&quot;]">');
    });

    it('declares them in the head of both pages Verify measures, figma-verify\'s render and the CP check\'s preview frame', function () {
        $model = fl_brand_with_serif(fl_brand_model());
        $render = (new \ReflectionMethod(PreviewRenderer::class, 'document'))->invoke(null, '<p>x</p>', $model, fl_mf_registry());
        $root = dirname(__DIR__, 2);
        $head = static fn (string $html): string => (string) strstr($html, '</head>', true);

        expect($head($render))->toContain(BrandFonts::tags($model) . "\n" . BrandFonts::declaration($model))
            ->and($head((string) file_get_contents("{$root}/src/templates/preview/frame.twig")))->toContain("{{ brandFonts }}\n\t\t{{ fontFamilies }}")
            ->and((string) file_get_contents("{$root}/src/controllers/PreviewController.php"))->toContain("'fontFamilies' => new Markup(BrandFonts::declaration(\$model), 'UTF-8')");
    });

    it('asks for a weight outside 400-700 that a style or a mark draws at in a request of its own, which Google may refuse alone', function () {
        $model = fl_brand_model(static function (array $m): array {
            $m = BrandEdits::set($m, 'fonts', 'principal', ['source' => 'google', 'family' => 'Open Sans']);
            $style = $m['textStyles'][0]['slug'];

            return BrandEdits::set($m, 'textStyles', $style, ['weight' => 200]);
        });
        $tags = explode("\n", BrandFonts::tags($model));

        expect(BrandFonts::extraWeights($model))->toBe(['Open Sans' => [200]])
            ->and($tags[2])->toBe('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700&amp;display=swap">')
            ->and($tags[3])->toBe('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@200&amp;display=swap">')
            ->and(BrandFonts::extraWeights(fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['source' => 'google', 'family' => 'Open Sans']))))->toBe([]);
    });

    it('asks for the optical size axis of a family that has one, its whole range with each weight (font-axes.json)', function () {
        $google = static fn (string $family): ?string => BrandFonts::list(fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['family' => $family, 'source' => 'google'])))[0]['href'];

        // Figma draws a variable font at its automatic optical size; without the axis Google serves the static
        // instance at its default (opsz 14), wider at a heading's size.
        expect($google('DM Sans'))->toBe('https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&display=swap')
            // Figma's own Inter is drawn static, so it is left out of font-axes.json and loads as before.
            ->and($google('Inter'))->toBe('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap')
            ->and($google('Open Sans'))->toBe('https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700&display=swap')
            ->and(json_decode((string) file_get_contents(BrandFonts::AXES_FILE), true)['fonts'])->each->toHaveCount(2);
    });

    it('lists the fonts with the stylesheet each loads, in the Brand\'s order, skipping a font without a family', function () {
        $fonts = static fn (array $principal, ?array $second = null): array => BrandFonts::list(fl_brand_model(static function (array $m) use ($principal, $second): array {
            $m = BrandEdits::set($m, 'fonts', 'principal', $principal);

            return $second === null ? $m : BrandEdits::font($m, $second);
        }));

        expect($fonts(['family' => 'Open Sans', 'source' => 'google'], ['slug' => 'serif', 'family' => 'Brand Serif', 'source' => 'link', 'url' => 'https://cdn.example/serif.css']))->toBe([
            ['slug' => 'principal', 'family' => 'Open Sans', 'source' => 'google', 'href' => 'https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700&display=swap'],
            ['slug' => 'serif', 'family' => 'Brand Serif', 'source' => 'link', 'href' => 'https://cdn.example/serif.css'],
        ])
            ->and($fonts(['family' => 'Up', 'source' => 'upload'], ['slug' => 'serif', 'family' => ' ']))->toBe([['slug' => 'principal', 'family' => 'Up', 'source' => 'upload', 'href' => null]])
            ->and($fonts(['family' => ''], ['slug' => 'blank', 'family' => '', 'source' => 'link', 'url' => '']))->toBe([])
            // A link font without its stylesheet's URL loads nothing.
            ->and($fonts(['source' => 'link', 'url' => ''])[0]['href'])->toBeNull();
    });

    it('requests only supported Google weights for families like Instrument Serif and Crimson Text, and adds ital when italic styles or marks exist', function () {
        $model = fl_brand_model(static function (array $m): array {
            $m = BrandEdits::set($m, 'fonts', 'principal', ['source' => 'google', 'family' => 'Instrument Serif']);
            $m = BrandEdits::font($m, ['slug' => 'secondary', 'family' => 'Crimson Text', 'source' => 'google']);
            $m = BrandEdits::font($m, ['slug' => 'accent', 'family' => 'Syne', 'source' => 'google']);
            $m = BrandEdits::styleFont($m, ['display'], 'principal');
            $m = BrandEdits::styleFont($m, ['h1'], 'secondary');
            $m = BrandEdits::styleFont($m, ['h2'], 'accent');
            $m = BrandEdits::set($m, 'textStyles', 'h1', ['italic' => true]);
            $m = BrandEdits::set($m, 'textStyles', 'h2', ['italic' => true]);

            return $m;
        });

        expect(BrandFonts::tags($model))
            ->toContain('family=Instrument+Serif:wght@400&amp;')
            ->not->toContain('Instrument+Serif:wght@400;500')
            ->toContain('family=Crimson+Text:ital,wght@0,400;0,600;0,700;1,400;1,600;1,700&amp;')
            ->toContain('family=Syne:wght@400;500;600;700&amp;')
            ->not->toContain('Syne:ital');

        // Italic mark on an opsz family (DM Sans) requests ital,opsz,wght.
        $opszItalic = fl_brand_model(static function (array $m): array {
            $m = BrandEdits::set($m, 'fonts', 'principal', ['source' => 'google', 'family' => 'DM Sans']);
            $m['marks'][] = ['uid' => 'bbbbbbbb-0000-4000-8000-000000000001', 'name' => 'Em', 'slug' => 'em', 'color' => null, 'fill' => null, 'font' => 'principal', 'weight' => null, 'italic' => true, 'letterSpacing' => null, 'size' => null, 'case' => null, 'decoration' => null];

            return $m;
        });
        expect(BrandFonts::tags($opszItalic))->toContain('family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400;1,9..40,500;1,9..40,600;1,9..40,700&amp;');
    });
});

describe('a Brand that was not validated', function () {
    it('is never written: a section title, a declaration or a text style that could leave its place in the CSS throws', function () {
        $models = [
            'group slug' => fl_brand_model(static function (array $m): array {
                $m['colorGroups'][] = ['slug' => 'ink} </style><script>', 'name' => 'Ink', 'role' => '', 'enabled' => true];
                $m['colors'][] = ['slug' => 'ink-500', 'group' => 'ink} </style><script>', 'hex' => '#112233'];

                return $m;
            }),
            'colour slug' => fl_brand_model(static function (array $m): array {
                $m['colors'][] = ['slug' => 'primary-950: red; } </style><script>', 'group' => 'primary', 'hex' => '#112233'];

                return $m;
            }),
            'font family' => fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'fonts', 'principal', ['family' => "Evil'; } body { color: red"])),
            'text style slug' => fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'textStyles', 'h1', ['slug' => 'h1 { } .x'])),
            'named colour slug' => fl_brand_model(static function (array $m): array {
                $m['colors'][] = ['slug' => 'ink: 0; } </style>', 'group' => null, 'hex' => '#000000', 'name' => 'Ink'];

                return $m;
            }),
            'font slug' => fl_brand_model(static fn (array $m): array => BrandEdits::font($m, ['slug' => 'serif: x; } </style>', 'family' => 'Lora'])),
            'text style case' => fl_brand_model(static fn (array $m): array => BrandEdits::set($m, 'textStyles', 'h1', ['case' => 'uppercase; } </style><script>window.FL=1</script>'])),
        ];

        foreach ($models as $case => $model) {
            expect(fn () => BrandCss::build($model))->toThrow(\InvalidArgumentException::class, 'The brand CSS would hold');
            // The plain CSS refuses it too, or writes none of it.
            try {
                expect(BrandCss::rootCss($model))->not->toContain('<', $case)->not->toContain('url(', $case);
            } catch (\InvalidArgumentException $e) {
                expect($e->getMessage())->toStartWith('The brand CSS would hold', $case);
            }
        }
        expect(BrandCss::build(fl_brand_model()))->toContain(':root {');
    });
});
