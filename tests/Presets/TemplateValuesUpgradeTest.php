<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\migrations\m261022_000700_fl_template_values as TemplateValues;
use celo4ever\fieldslibrary\presets\CardLinkUpgrade;
use celo4ever\fieldslibrary\presets\HeadingChipUpgrade;
use celo4ever\fieldslibrary\presets\MarqueeControlUpgrade;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsHasher;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\presets\RunningTextUpgrade;
use celo4ever\fieldslibrary\presets\TemplateLooksUpgrade;
use celo4ever\fieldslibrary\presets\TemplateValuesUpgrade;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once __DIR__ . '/Support/layout-contract.php';
require_once __DIR__ . '/Support/surface-contract.php';
require_once __DIR__ . '/Support/motion-roles.php';
require_once __DIR__ . '/Support/type-scale.php';
require_once __DIR__ . '/Support/ink.php';

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.6.0 template values (docs/specs/TEMPLATE-VALUES.md): TemplateValuesUpgrade, its place in the upgrade list
// every settings rewrite and import goes through, the classes its values compile to against the literals the
// templates drew, real pre-upgrade payloads (the shipped presets of plugin schema 2.5.0, and the presets the
// reference site stores, in tests/fixtures/presets-2.5.0), the DB-free part of the migration and the import of
// a preset exported before 2.6.0.

// Every node whose look moved out of its template: [component, variant, node, the classes its template drew
// before 2.6.0 (before 2.3.0 for the description and the section CTA, whose templates already lost them), the
// classes the template still adds]. The brands fades are a mask now, a different technique for the same look
// (the record has the screenshots), so they are pinned by their own case.
const FL_TV_LITERALS = [
    ['entries', 'cards', 'loadMoreRow', 'mt-10 text-center', ''],
    ['entries', 'portfolio', 'loadMoreRow', 'mt-10 text-center', ''],
    ['nav', 'start', 'linkList', 'md:flex hidden items-center gap-10', 'hidden'],
    ['footer', 'default', 'socialRow', 'flex items-center gap-3 mt-4', ''],
    ['footer', 'default', 'socialRowBottom', 'flex items-center gap-3', ''],
    ['faqs', 'columns', 'questionIcon', 'size-3.5 fill-current ml-auto shrink-0', 'fill-current ml-auto shrink-0'],
    // The description's colour is the Brand's neutral-600, by the owner's choice, where the template drew Tailwind's.
    ['footer', 'default', 'description', 'text-sm/6 text-[var(--fl-neutral-600)] max-w-96', ''],
    ['entries', 'featured', 'sectionCtaButton', 'inline-block px-8 py-3 bg-[var(--fl-primary-500)] text-white rounded-full text-sm font-semibold', 'inline-flex items-center'],
];

// An old token the registry cannot write => the tokens that give the same CSS: size-3.5 is w-3.5 h-3.5;
// text-sm/6 a 14 px text on a 24 px line (1.7143, 24.0002 px); max-w-96 24rem, 384 px at the root size; a
// one-line link's inline-block box is the template's inline-flex items-center one, pixel for pixel.
const FL_TV_EQUIVALENT = [
    'size-3.5' => ['w-3.5', 'h-3.5'],
    'text-sm/6' => ['text-sm', 'leading-[1.7143]'],
    'max-w-96' => ['max-w-[384px]'],
    'inline-block' => ['inline-flex', 'items-center'],
];

// Pre:  $classes is a class string
// Post: returns its tokens, sorted
function fl_tv_tokens(string $classes): array
{
    $tokens = Compiler::splitTokens($classes);
    sort($tokens);

    return $tokens;
}

// Pre:  $component/$variant is a shipped variant; $node one of its nodes
// Post: returns the classes the upgrade gives the node of a preset that sets nothing on it, with the classes
//       its template adds
function fl_tv_classes(string $component, string $variant, string $node, string $static): string
{
    $settings = TemplateValuesUpgrade::upgradeSettings($component, $variant, ['nodes' => []]);

    return trim((new Compiler(fl_mf_registry()))->compileNode($settings['nodes'][$node] ?? []) . ' ' . $static);
}

// Pre:  $dir is a fixture directory of tests/fixtures/presets-2.5.0
// Post: returns component/handle => [the fixture's component, variant, settings and shippedHash (null for a
//       shipped file)], for every preset of it
function fl_tv_fixtures(string $dir): array
{
    $presets = [];
    foreach (glob(dirname(__DIR__) . "/fixtures/presets-2.5.0/{$dir}/*/*.json") as $file) {
        $preset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $presets["{$preset['component']}/{$preset['handle']}"] = [$preset['component'], $preset['variant'], $preset['settings'], $preset['shippedHash'] ?? null];
    }
    ksort($presets);

    return $presets;
}

// The shipped presets' node settings changed after 2.6.0, component/handle => node => settings: presets/install gives
// them to the presets a site stores unmodified, after the upgrade (the WCAG AA contrast, docs/specs/A11Y.md; the brands
// grid fluid on phones, docs/internal/records/CROSS-BROWSER.md; the plugin's own values for what the UI-kit licence audit found,
// docs/internal/records/UI-KITS-AUDIT.md).
const FL_TV_SHIPPED_SINCE = [
    'brands/grid' => ['wrapper' => ['style' => ['imageWidth' => ['base' => 'full', 'md' => 'max']]], 'item' => ['style' => ['paddingX' => 'md', 'imageWidth' => ['base' => 'full', 'md' => '48'], 'imageHeight' => ['base' => '16', 'md' => '20']]], 'image' => ['style' => ['imageHeight' => ['base' => '8', 'md' => '10'], 'imageWidth' => 'full', 'objectFit' => 'contain'], 'extra' => '']],
    'brands/row' => ['wrapper' => ['style' => ['gap' => 'xl']], 'item' => ['style' => ['paddingX' => 'md', 'imageWidth' => ['base' => '40', 'md' => '48'], 'imageHeight' => ['base' => '16', 'md' => '20']]], 'image' => ['style' => ['imageHeight' => ['base' => '8', 'md' => '10'], 'imageWidth' => 'full', 'objectFit' => 'contain'], 'extra' => '']],
    'brands/scroll' => ['wrapper' => ['style' => ['fadeLeft' => ['base' => '16', 'md' => '32'], 'fadeRight' => ['base' => '16', 'md' => '32']]], 'item' => ['style' => ['paddingX' => 'md', 'imageWidth' => ['base' => '40', 'md' => '48'], 'imageHeight' => ['base' => '16', 'md' => '20']]], 'image' => ['style' => ['imageHeight' => ['base' => '8', 'md' => '10'], 'imageWidth' => 'full', 'objectFit' => 'contain']]],
    'entries/blog-cards' => ['meta' => ['style' => ['textColor' => 'neutral-500']], 'loadMoreRow' => ['style' => ['marginTop' => '0']]],
    'footer/spacious' => ['socialIcon' => ['style' => ['textColor' => ['base' => 'ink-soft', 'hover' => 'ink-accent'], 'transition' => 'colors']], 'imagePanel' => ['style' => ['visibility' => 'hidden']], 'contact' => ['style' => ['visibility' => 'hidden']],
        'grid' => ['style' => ['borderColor' => 'neutral-200']], 'columnsCol' => ['style' => ['containerDisplay' => 'grid', 'gridCols' => ['base' => '2', 'sm' => '3'], 'gap' => 'lg', 'imageWidth' => ['md' => '1/2']]],
        'columnHeader' => ['style' => ['textColor' => 'ink-strong', 'marginBottom' => 'md']], 'columnList' => ['style' => ['spaceY' => '2']], 'columnList.link' => ['style' => ['textColor' => ['base' => 'ink-muted', 'hover' => 'ink-strong'], 'transition' => 'colors']],
        'copyright' => ['style' => ['textColor' => 'ink-muted']], 'privacyNav.link' => ['style' => ['textColor' => ['base' => 'ink-muted', 'hover' => 'ink-strong'], 'transition' => 'colors']], 'socialRow' => ['style' => ['gap' => 'md', 'marginTop' => 'lg']]],
    'entries/portfolio-grid' => ['loadMoreRow' => ['style' => ['marginTop' => '0']]],
    'entries/featured-grid' => ['featuredLabel' => ['style' => ['textColor' => 'white']], 'meta' => ['style' => ['textColor' => 'neutral-500']]],
    'nav/ilumnia-dark' => ['dropdown' => ['style' => ['textColor' => ['base' => 'white', 'hover' => 'primary-300']]], 'cta' => ['ref' => '418958e3-0b03-46a1-a878-91881c3e4d55']],
];

// The shipped node values dropped since: the margins the Entries link button and section CTA took on top of their
// section's gap (2026-11-16, the link row's set to 0 in FL_TV_SHIPPED_SINCE), and Spacious's flex columns, grid text
// colour and underlined links (the UI-kit licence audit, docs/internal/records/UI-KITS-AUDIT.md): component/handle => node => groups.
const FL_TV_SHIPPED_DROPPED = [
    'footer/spacious' => ['grid' => ['textColor'], 'columnsCol' => ['justifyContent', 'flexWrap'], 'columnList.link' => ['textDecoration']],
    'entries/blog-cards' => ['loadMore' => ['marginTop']],
    'entries/portfolio-grid' => ['loadMore' => ['marginTop']],
    'entries/featured-grid' => ['sectionCta' => ['marginTop']],
];

// The shipped toggles changed since: Spacious shows its social icons once, in the logo column (2026-11-16).
const FL_TV_TOGGLES_SINCE = ['footer/spacious' => ['socialBottom' => false]];

// Pre:  $settings are $key's settings after the upgrades
// Post: returns them with the shipped node settings changed since (FL_TV_SHIPPED_SINCE, FL_TV_SHIPPED_DROPPED), a footer's newsletter, its
//       form node and parts as shipped (2026-11-02), the layout contract's values (docs/specs/LAYOUT.md, 2026-11-05) and
//       the type scale's (plugin schema 2.13.0), the ink tokens' (Section backgrounds), the 2.18.0 marquee
//       control's and the 2.28.0 card link's, as presets/install and the migrations update them
function fl_tv_since(string $key, array $settings): array
{
    $settings['nodes'] = array_replace_recursive($settings['nodes'], FL_TV_SHIPPED_SINCE[$key] ?? []);
    $settings['toggles'] = array_replace($settings['toggles'] ?? [], FL_TV_TOGGLES_SINCE[$key] ?? []);
    foreach (FL_TV_SHIPPED_DROPPED[$key] ?? [] as $id => $groups) {
        foreach ($groups as $group) {
            unset($settings['nodes'][$id]['style'][$group]);
        }
    }
    if (str_starts_with($key, 'footer/')) {
        $settings['nodes'] += array_filter(fl_tv_shipped($key)['nodes'], static fn (string $id): bool => $id === 'form' || str_starts_with($id, 'form.'), ARRAY_FILTER_USE_KEY);
    }
    [$component, $handle] = explode('/', $key);
    $settings = HeadingChipUpgrade::upgradeSettings($component, $settings) ?? $settings;
    $settings = MarqueeControlUpgrade::upgradeSettings($component, fl_tv_shipped_variant($key), $settings) ?? $settings;
    $settings = TemplateLooksUpgrade::upgradeSettings($component, fl_tv_shipped_variant($key), $settings) ?? $settings;
    $settings = RunningTextUpgrade::upgradeSettings($component, fl_tv_shipped_variant($key), $settings) ?? $settings;
    $settings = CardLinkUpgrade::upgradeSettings($component, fl_tv_shipped_variant($key), $settings) ?? $settings;

    $settings = fl_ink_apply($component, fl_tv_shipped_variant($key), fl_ts_apply(fl_lc_apply($component, $handle, $settings)));

    return fl_roles_apply($component, fl_tv_shipped_variant($key), fl_sc_apply($component, explode('/', FL_TV_RENAMED[$key] ?? $key)[1], $settings));
}

// The 7 button-style/link-style/nav presets the 2.5.0 fixtures still know by their old Ilumnia
// handle (frozen history — they really were named that then) were renamed (plugin 2026-11-05, same
// uid, no Ilumnia identity): component/old-handle => component/current-handle, so fl_tv_shipped()
// below can still find today's file for a historical key.
const FL_TV_RENAMED = [
    'button-style/ilumnia-solid' => 'button-style/solid',
    'button-style/ilumnia-solid-dark' => 'button-style/solid-dark',
    'button-style/ilumnia-outline' => 'button-style/outline',
    'button-style/ilumnia-outline-dark' => 'button-style/outline-dark',
    'link-style/ilumnia' => 'link-style/bold',
    'nav/ilumnia-light' => 'nav/links-right-light',
    'nav/ilumnia-dark' => 'nav/links-right-dark',
];

// The four Spacious — Horizontal footers the 2.5.0 fixtures hold were folded into Spacious by 2.10.0
// (m261111_001300_fl_horizontal_footers): deleted, so they reach no current shipped preset.
const FL_TV_FOLDED = ['footer/spacious-horizontal-none', 'footer/spacious-horizontal-compact', 'footer/spacious-horizontal-default', 'footer/spacious-horizontal-wide'];

// Pre:  component/handle is a current shipped preset, or one of FL_TV_RENAMED's historical keys
// Post: returns its settings
function fl_tv_shipped(string $key): array
{
    [$component, $handle] = explode('/', FL_TV_RENAMED[$key] ?? $key);

    return json_decode(file_get_contents(dirname(__DIR__, 2) . "/src/components/{$component}/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR)['settings'];
}

// Pre:  $key is a fixture key whose shipped preset exists (FL_TV_RENAMED applied)
// Post: returns that shipped preset's variant
function fl_tv_shipped_variant(string $key): string
{
    [$component, $handle] = explode('/', FL_TV_RENAMED[$key] ?? $key);

    return json_decode(file_get_contents(dirname(__DIR__, 2) . "/src/components/{$component}/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR)['variant'];
}

// Pre:  $settings are settings of $component's $variant under the current manifests (any upgrade applied)
// Post: returns them in canonical form
function fl_tv_canonical(string $component, string $variant, array $settings): array
{
    return SettingsValidator::canonicalize(fl_mf_library()->get($component), $variant, $settings, fl_mf_registry());
}

describe('upgradeSettings', function () {
    it('drops the newsletter of the footer and the link row of the featured entries, and nothing else', function () {
        $footer = ['nodes' => ['grid' => ['style' => ['gap' => 'lg']], 'newsletterCol' => ['style' => ['visibility' => 'hidden']], 'newsletterInput' => ['extra' => 'outline-none'], 'newsletterButton' => ['ref' => 'x'], 'socialRow' => ['style' => ['gap' => '6']]]];
        $featured = ['nodes' => ['loadMoreRow' => ['style' => ['visibility' => 'hidden']], 'loadMore' => ['style' => ['marginTop' => '12']], 'sectionCta' => ['style' => ['marginTop' => '12']], 'sectionCtaButton' => ['ref' => 'y']]];
        $cards = ['nodes' => ['loadMoreRow' => ['style' => ['marginTop' => '12', 'textAlign' => 'left']], 'loadMore' => ['style' => ['marginTop' => '12']]]];

        expect(array_keys(TemplateValuesUpgrade::upgradeSettings('footer', 'default', $footer)['nodes']))->toBe(['grid', 'socialRow', 'description', 'socialRowBottom'])
            ->and(array_keys(TemplateValuesUpgrade::upgradeSettings('entries', 'featured', $featured)['nodes']))->toBe(['sectionCta', 'sectionCtaButton'])
            ->and(TemplateValuesUpgrade::upgradeSettings('entries', 'cards', $cards))->toBeNull();
    });

    it('gives a node every template value it does not set, keeps what it sets, and adds the template\'s breakpoints where it sets none', function () {
        $brands = ['nodes' => ['wrapper' => ['style' => ['imageWidth' => 'full', 'fadeRight' => ['base' => '16']]]]];
        $nav = ['nodes' => ['linkList' => ['style' => ['gap' => ['lg' => '12'], 'alignItems' => 'left']]]];

        expect(TemplateValuesUpgrade::upgradeSettings('brands', 'scroll', $brands)['nodes']['wrapper']['style'])->toBe(['imageWidth' => 'full', 'fadeRight' => ['base' => '16', 'md' => '40'], 'fadeLeft' => '20'])
            ->and(TemplateValuesUpgrade::upgradeSettings('nav', 'end', $nav)['nodes']['linkList']['style'])->toBe(['gap' => ['lg' => '12', 'base' => '10'], 'alignItems' => 'left', 'containerDisplay' => ['md' => 'flex']]);
    });

    it('gives nothing to a node that references a style preset, and the description the Brand colour only where it sets none', function () {
        $featured = TemplateValuesUpgrade::upgradeSettings('entries', 'featured', ['nodes' => ['sectionCtaButton' => ['ref' => '11111111-2222-4333-8444-555555555555']]]);
        $coloured = TemplateValuesUpgrade::upgradeSettings('footer', 'default', ['nodes' => ['description' => ['style' => ['textColor' => 'neutral-500']]]]);
        $plain = TemplateValuesUpgrade::upgradeSettings('footer', 'default', ['nodes' => ['description' => ['extra' => 'italic']]]);

        expect($featured)->toBeNull()
            ->and($coloured['nodes']['description'])->toBe(['style' => ['textColor' => 'neutral-500', 'textSize' => 'text-sm', 'lineHeight' => '1.7143', 'maxWidth' => '384px']])
            ->and($plain['nodes']['description'])->toBe(['extra' => 'italic', 'style' => ['textSize' => 'text-sm', 'lineHeight' => '1.7143', 'maxWidth' => '384px', 'textColor' => 'neutral-600']]);
    });

    it('returns null for a component it does not touch, and is idempotent', function () {
        foreach (FL_TV_LITERALS as [$component, $variant]) {
            $once = TemplateValuesUpgrade::upgradeSettings($component, $variant, ['nodes' => []]);
            expect(TemplateValuesUpgrade::upgradeSettings($component, $variant, $once))->toBeNull("{$component}/{$variant}");
        }
        expect(TemplateValuesUpgrade::upgradeSettings('hero', 'default', ['nodes' => ['section' => []]]))->toBeNull()
            ->and(TemplateValuesUpgrade::upgradeSettings('brands', 'grid', ['nodes' => []]))->toBeNull();
    });

    it('gives the values the manifests start a new preset with, so a new preset and an upgraded one look alike', function () {
        foreach (TemplateValuesUpgrade::VALUES as $component => $variants) {
            $definition = fl_mf_library()->get($component);
            foreach ($definition->variantNames() as $variant) {
                $upgraded = TemplateValuesUpgrade::upgradeSettings($component, $variant, ['nodes' => []]);
                // P15: the classes the templates still added then are values since 2.19.0 (TemplateLooksUpgrade), and
                // the running text a text took from the site's body since 2.20.0 (RunningTextUpgrade).
                $now = TemplateLooksUpgrade::upgradeSettings($component, $variant, $upgraded ?? ['nodes' => []]) ?? $upgraded;
                $now = RunningTextUpgrade::upgradeSettings($component, $variant, $now ?? ['nodes' => []]) ?? $now;
                $initial = $definition->initialSettings($variant);
                foreach (array_keys($upgraded['nodes'] ?? []) as $id) {
                    $node = $now['nodes'][$id];
                    $start = $initial['nodes'][$id] ?? [];
                    unset($start['style']['visibility']);
                    // A new preset's focusable nodes start with the focus ring since 1.10.0, a shipped design change no
                    // upgrade makes.
                    foreach (Registry::FOCUS_RING['outside'] as $group => $value) {
                        if (($start['style'][$group] ?? null) === ['focus' => $value]) {
                            unset($start['style'][$group]);
                        }
                    }
                    expect(fl_tv_canonical($component, $variant, ['nodes' => [$id => $node]]))->toBe(fl_tv_canonical($component, $variant, ['nodes' => [$id => $start]]), "{$component}/{$variant} {$id}");
                }
            }
        }
    });
});

describe('the template literals', function () {
    it('compiles each node\'s values, with the classes its template still adds, to the classes the template drew', function (string $component, string $variant, string $node, string $literal, string $static) {
        $old = [];
        foreach (Compiler::splitTokens($literal) as $token) {
            array_push($old, ...(FL_TV_EQUIVALENT[$token] ?? [$token]));
        }
        sort($old);

        expect(fl_tv_tokens(fl_tv_classes($component, $variant, $node, $static)))->toBe($old);
    })->with(FL_TV_LITERALS);

    it('keeps in the templates only the classes it says they still add', function () {
        $templates = [
            // P15: the nav's list draws its 'hidden' as a value (TemplateLooksUpgrade).
            'nav' => ['_links.twig', "fl.attrs(c, 'linkList') }}"],
            // P15: the icon's fill, its place and its shrink are values (TemplateLooksUpgrade).
            'faqs' => ['_icon.twig', "fl.attrs(c, 'questionIcon', {'aria-hidden': 'true'})"],
            'footer' => ['default.twig', "fl.attrs(c, 'socialRow')"],
            // P15: the section CTA's inline flex row is its values (TemplateLooksUpgrade).
            'entries' => ['featured.twig', "id: 'sectionCtaButton', link: p.sectionCta} only"],
        ];
        foreach ($templates as $component => [$file, $needle]) {
            expect(file_get_contents(dirname(__DIR__, 2) . "/src/components/{$component}/templates/{$file}"))->toContain($needle);
        }
        foreach (['cards', 'portfolio'] as $variant) {
            expect(file_get_contents(dirname(__DIR__, 2) . "/src/components/entries/templates/{$variant}.twig"))->toContain("fl.attrs(c, 'loadMoreRow') }}")->not->toContain('mt-10');
        }
        expect(file_get_contents(dirname(__DIR__, 2) . '/src/components/brands/templates/scroll.twig'))->not->toContain('from-white');
    });

    it('fades the brands scroll edges as wide as the layers did: 80 px on the left, 80 px and from md 160 px on the right', function () {
        $classes = fl_tv_classes('brands', 'scroll', 'wrapper', '');

        expect(fl_tv_tokens($classes))->toBe(fl_tv_tokens('mask-l-from-[calc(100%-var(--spacing)*20)] mask-r-from-[calc(100%-var(--spacing)*20)] md:mask-r-from-[calc(100%-var(--spacing)*40)]'));
    });
});

describe('real payloads', function () {
    it('upgrades the shipped presets of schema 2.5.0 to the current shipped presets, the footer description\'s 2.3.0 values and the footers 2.10.0 folded aside', function () {
        $fixtures = fl_tv_fixtures('shipped');
        expect(count($fixtures))->toBe(18);
        foreach (array_diff_key($fixtures, array_flip(FL_TV_FOLDED)) as $key => [$component, $variant, $settings]) {
            $upgraded = fl_tv_canonical($component, $variant, fl_tv_since($key, SettingsUpgrades::apply($component, $variant, $settings, BrandModel::defaults())['settings']));
            $current = fl_tv_canonical($component, $variant, fl_tv_shipped($key));
            if ($component === 'footer') {
                // 2.3.0 shipped the description in the Brand's neutral-600, which no site stored: the upgrade keeps a
                // colour a preset sets, and the shipped file is back to the template's own.
                expect($upgraded['nodes']['description'])->toBe(['style' => ['textStyle' => 'body-md', 'textSize' => 'text-sm', 'lineHeight' => '1.7143', 'textColor' => 'neutral-600', 'maxWidth' => '384px']]);
                unset($upgraded['nodes']['description'], $current['nodes']['description']);
            }
            expect($upgraded)->toBe($current, $key);
        }
    });

    it('upgrades every preset the reference site stores to the current shipped preset, so presets/install finds it unmodified and up to date, the footers 2.10.0 folded aside', function () {
        $fixtures = fl_tv_fixtures('stored');
        expect(count($fixtures))->toBe(18);
        foreach ($fixtures as $key => [$component, $variant, $settings, $shippedHash]) {
            expect(SettingsHasher::hash($settings))->toBe($shippedHash, "{$key} is stored unmodified");
            if (in_array($key, FL_TV_FOLDED, true)) {
                continue;
            }
            $upgraded = fl_tv_canonical($component, $variant, fl_tv_since($key, SettingsUpgrades::apply($component, $variant, $settings, BrandModel::defaults())['settings']));

            expect($upgraded)->toBe(fl_tv_canonical($component, $variant, fl_tv_shipped($key)), $key)
                ->and(SettingsHasher::hash($upgraded))->toBe(SettingsHasher::hash(fl_tv_canonical($component, $variant, fl_tv_shipped($key))), $key);
        }
    });

    it('gives every stored preset of the reference site the template\'s look on each moved node', function () {
        $compiler = new Compiler(fl_mf_registry());
        $moved = 0;
        foreach (fl_tv_fixtures('stored') as $key => [$component, $variant, $settings]) {
            $upgraded = SettingsUpgrades::apply($component, $variant, $settings)['settings'];
            foreach (FL_TV_LITERALS as [$c, $v, $node, , $static]) {
                if ($c === $component && ($v === $variant || $c === 'nav' || $c === 'faqs')) {
                    expect(fl_tv_tokens(trim($compiler->compileNode($upgraded['nodes'][$node]) . ' ' . $static)))->toBe(fl_tv_tokens(fl_tv_classes($c, $variant, $node, $static)), "{$key} {$node}");
                    $moved++;
                }
            }
        }
        expect($moved)->toBe(2 + 5 + 3 * 5 + 2 + 1);
    });
});

describe('SettingsUpgrades', function () {
    it('applies the template values last, after the border sides', function () {
        $settings = ['nodes' => ['grid' => ['style' => ['borderSide' => 'top']], 'newsletterCol' => ['style' => ['visibility' => 'hidden']]]];
        $result = SettingsUpgrades::apply('footer', 'default', $settings);

        expect($result['applied'])->toBe([SettingsUpgrades::BORDER_SIDES, SettingsUpgrades::TEMPLATE_VALUES])
            ->and(array_keys($result['settings']['nodes']))->toBe(['grid', 'description', 'socialRow', 'socialRowBottom'])
            ->and($result['settings']['nodes']['grid'])->toBe(['style' => ['borderWidthTop' => 'thin']]);
    });
});

describe('migration', function () {
    it('rewrites Project Config only while the project config files are below 2.6.0, a schema the plugin\'s reaches', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        preg_match('/public string \$schemaVersion = \'([0-9.]+)\';/', $plugin, $schema);

        expect(TemplateValues::SCHEMA_VERSION)->toBe('2.6.0')
            ->and(version_compare($schema[1] ?? '0', '2.6.0', '>='))->toBeTrue()
            ->and(TemplateValues::configPending(null))->toBeTrue()
            ->and(TemplateValues::configPending('2.5.0'))->toBeTrue()
            ->and(TemplateValues::configPending('2.6.0'))->toBeFalse();
    });

    it('refuses to be reverted, naming its rollback snapshot', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261022_000700_fl_template_values.php');

        expect($source)->toContain('return false;')
            ->and($source)->toContain('pre-template-values');
    });
});

describe('import', function () {
    it('upgrades a footer exported with its newsletter and says so', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'footer', 'variant' => 'default', 'handle' => 'old', 'name' => 'Old', 'settings' => ['nodes' => ['newsletterCol' => ['style' => ['visibility' => 'hidden']], 'newsletterInput' => ['extra' => 'outline-none']]]],
        ]);
        $old = array_values(array_filter($h->manager()->all('footer'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toBe([PresetManager::W_TEMPLATE_VALUES_UPGRADED])
            ->and(array_keys($old->settings['nodes']))->toBe(['description', 'socialRow', 'socialRowBottom']);
    });

    it('validates a featured preset exported with its link row as the same upgrade, writing nothing', function () {
        $h = Harness::real();
        $report = $h->manager()->validatePayload([
            ['component' => 'entries', 'variant' => 'featured', 'handle' => 'old', 'name' => 'Old', 'settings' => ['nodes' => ['loadMoreRow' => ['style' => ['visibility' => 'hidden']], 'loadMore' => ['style' => ['marginTop' => '12']]]]],
        ]);

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toBe([PresetManager::W_TEMPLATE_VALUES_UPGRADED])
            ->and(array_filter($h->manager()->all('entries'), static fn ($preset): bool => $preset->handle === 'old'))->toBe([]);
    });
});
