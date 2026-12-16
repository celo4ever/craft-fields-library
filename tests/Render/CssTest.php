<?php

use celo4ever\fieldslibrary\brand\SavedBrands;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\css\CssVerifier;
use celo4ever\fieldslibrary\css\SafelistBuilder;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/Brand/Support/brand-files.php';

// css/export and css/verify (P3-CONTRACTS §5.2).

describe('SafelistBuilder', function () {
    it('covers every compiled node token of the 90 presets, refs, defaults, extra and bg resolved', function () {
        $h = RenderHarness::make();
        $presets = ShippedPresetSource::shipped()->all();
        $result = (new SafelistBuilder($h->engine))->build($presets);
        $tokens = array_flip($result['tokens']);

        expect(count($presets))->toBe(90)
            ->and($result['presets'])->toBe(90)
            ->and($result['errors'])->toBe([])
            ->and($result['skipped'])->toBe([]);

        foreach ($presets as $preset) {
            $c = $h->engine->context($preset->component, $preset, ['mode' => 'site'])['vars']['c'];
            foreach ($c->ids() as $id) {
                foreach (Compiler::splitTokens($c->get($id)) as $token) {
                    expect(isset($tokens[$token]))->toBeTrue("{$preset->component}/{$preset->handle} {$id}: {$token}");
                }
            }
        }

        // refs (hero split → link-style primary), the default button style (hero full-screen), extra,
        // the bg system bundles
        expect($result['byPreset']['de2cb205-d3a0-4dca-8ebd-d0872887cdf7'])->toContain('underline-offset-4', 'decoration-2')
            ->and($result['byPreset']['88dd1d99-290b-4047-9a83-bd755bce7b5e'])->toContain('bg-[var(--fl-primary-500)]', 'px-5', 'py-2.5')
            ->and($result['tokens'])->toContain('animate-marquee-x', 'animate-marquee-y', '[animation-duration:25s]', '[animation-duration:24s]', '[animation-direction:reverse]', '-translate-x-1/2', 'lg:col-span-3')
            ->and($result['tokens'])->toContain('bg-[image:var(--fl-bg)]', 'bg-cover', 'bg-center', 'bg-no-repeat', 'hover:bg-[image:var(--fl-bg-hover)]')
            ->and($result['tokens'])->toBe(array_values(array_unique($result['tokens'])))
            ->and(SafelistBuilder::fileContent(['a', 'b']))->toBe("a\nb\n");
    });

    it('reports the presets of an import whose Brand is not active instead of failing, and fails the others', function () {
        $h = RenderHarness::make();
        $shipped = ShippedPresetSource::shipped()->all();
        $hero = array_values(array_filter($shipped, static fn ($p): bool => $p->component === 'hero' && $p->handle === 'split'))[0];
        $settings = $hero->settings;
        $settings['nodes']['section']['style']['bgColor'] = 'c-area-olive';
        $other = $hero->with(['settings' => $settings]);
        $reason = 'hero is imported from “Area” (AREA), not from the file the Brand was loaded from (ILU).';
        $seen = [];
        $inactive = (new SafelistBuilder($h->engine))->build([$other], static function (string $component, array $errors, array $unknown) use ($reason, &$seen): ?string {
            $seen = [$component, array_keys($errors), $unknown];

            return $component === 'hero' ? $reason : null;
        });
        $failed = (new SafelistBuilder($h->engine))->build([$other], static fn (): ?string => null);

        expect($inactive['errors'])->toBe([])
            ->and($inactive['inactive'])->toBe([$hero->uid => ['component' => 'hero', 'handle' => 'split', 'reason' => $reason, 'nodes' => 1]])
            ->and($inactive['tokens'])->not->toBe([])
            ->and(array_keys($failed['errors']))->toBe(["{$hero->uid} section"])
            ->and($failed['inactive'])->toBe([])
            ->and($seen)->toBe(['hero', ['section'], ['section' => 'c-area-olive']]);
    });

    it('lets a stored preset wait when every value it fails on is a token of a saved Brand that is not active, as presets/install does, and tells one preset so', function () {
        $h = RenderHarness::make();
        $hero = array_values(array_filter(ShippedPresetSource::shipped()->all(), static fn ($p): bool => $p->component === 'hero' && $p->handle === 'split'))[0];
        // Each value its own preset uid: the engine keeps a preset's compiled nodes by its uid.
        $with = static function (string $value, string $uid) use ($hero) {
            $settings = $hero->settings;
            $settings['nodes']['section']['style']['bgColor'] = $value;

            return $hero->with(['uid' => $uid, 'settings' => $settings]);
        };
        $onSavedPreset = $with('ilumnia-ink', '6d1f0a52-3c1e-4a8e-9f2b-000000000381');
        $wrongPreset = $with('c-nowhere', '6d1f0a52-3c1e-4a8e-9f2b-000000000382');
        $saved = "its values are tokens of the Brand saved in ilumnia.json (“Ilumnia”, ILU), whose Figma file is not the active Brand's.";
        $waiting = SavedBrands::waiting(static fn (string $component): ?string => null, SavedBrands::inactiveTokens(['ilumnia.json' => fl_sb_file('ILU', 'Ilumnia', 'ilumnia')], null));
        $builder = new SafelistBuilder($h->engine);
        $onSaved = $builder->build([$onSavedPreset], $waiting);
        $wrong = $builder->build([$wrongPreset], $waiting);
        $import = static fn (string $component, array $errors, array $unknown): ?string => $component === 'hero' ? 'hero is imported from “Area” (AREA).' : null;

        expect($onSaved['inactive'])->toBe([$onSavedPreset->uid => ['component' => 'hero', 'handle' => 'split', 'reason' => $saved, 'nodes' => 1]])
            ->and($onSaved['errors'])->toBe([])
            ->and(array_keys($wrong['errors']))->toBe(["{$wrongPreset->uid} section"])
            ->and($wrong['inactive'])->toBe([])
            ->and($builder->waiting($onSavedPreset, $waiting))->toBe($saved)
            ->and($builder->waiting($wrongPreset, $waiting))->toBeNull()
            ->and($builder->waiting($hero, $waiting))->toBeNull()
            ->and($builder->waiting($hero, $import))->toBe('hero is imported from “Area” (AREA).');
    });

    it('lists the classes a background layer\'s <img> takes from its holder, which no node compiles', function () {
        $h = RenderHarness::make();
        $preset = ShippedPresetSource::shipped()->byHandle('section', 'vertical-none');
        $settings = $preset->settings;
        $settings['nodes']['section']['style'] = ['bgSize' => 'contain', 'bgPosition' => ['base' => 'top', 'lg' => 'bottom-right']] + $settings['nodes']['section']['style'];
        $result = (new SafelistBuilder($h->engine))->build([$preset->with(['settings' => $settings])]);

        expect($result['byPreset'][$preset->uid])->toContain('object-contain', 'object-top', 'lg:object-right-bottom', 'rounded-[inherit]');
    });
});

describe('CssVerifier', function () {
    it('finds classes behind Tailwind v4 escapes and variants', function () {
        $css = <<<'CSS'
            .md\:flex{display:flex}
            @media (hover:hover){.hover\:bg-\[var\(--fl-primary-600\)\]:hover{background:red}}
            .\[font-size\:var\(--fl-text-h2\)\]{font-size:1px}
            .w-1\/2{width:50%}.size-3\.5{width:1px}.-translate-x-1\/2{--x:1}
            .\[\&\>div\]\:w-80>div{width:20rem}
            .\32 xl\:p-0{padding:0}
            .max-lg\:text-center{text-align:center}.mt-30{margin:0}
            CSS;
        $v = new CssVerifier($css);

        expect($v->verify(['md:flex', 'hover:bg-[var(--fl-primary-600)]', '[font-size:var(--fl-text-h2)]', 'w-1/2', 'size-3.5', '-translate-x-1/2', '[&>div]:w-80', '2xl:p-0', 'max-lg:text-center', 'mt-3', 'group', 'fx-text-swap']))
            ->toBe(['checked' => 10, 'missing' => ['mt-3'], 'markers' => ['group', 'fx-text-swap']]);
    });

    it('extracts the static tokens of templates and the class strings of the runtime', function () {
        $twig = <<<'TWIG'
            {# class: 'commented' #}
            <div {{ fl.attrs(c, 'section', {class: 'relative overflow-hidden', style: x}) }}>
            <span class="mr-4 {{ dynamic }}">
            {% set closedState = 'opacity-0 invisible' %}
            {% include 'x' with {class: "inline-flex items-center", itemClass: 'block'} only %}
            TWIG;
        $js = <<<'JS'
            // classList.add('commented')
            const HIDE_CLASS = '-translate-y-full';
            const SCROLLED_CLASSES = ['bg-white/90', 'backdrop-blur-sm'];
            el.classList.toggle('hidden', open); el.classList.remove("invisible"); el.classList.contains('fl-tag');
            JS;

        expect(CssVerifier::templateTokens($twig))->toBe(['block', 'inline-flex', 'invisible', 'items-center', 'mr-4', 'opacity-0', 'overflow-hidden', 'relative'])
            ->and(CssVerifier::scriptTokens($js))->toBe(['-translate-y-full', 'backdrop-blur-sm', 'bg-white/90', 'hidden', 'invisible']);
    });

    it('reads the plugin templates and runtime the verify command scans', function () {
        $root = dirname(__DIR__, 2);

        expect(CssVerifier::templateTokens((string) file_get_contents($root . '/src/components/hero/templates/default.twig')))->toBe([])
            // P15: the nav runtime marks states and writes no class, its looks being its presets'.
            ->and(CssVerifier::scriptTokens((string) file_get_contents($root . '/resources/runtime/nav.js')))->toBe([]);
    });

    it('finds every url() of the built CSS that names no image or font, as a published .env comes out', function () {
        $css = <<<'CSS'
            .a{background:url(data:image/png;base64,AA)}.b{src:url("data:font/woff2;base64,AA") format("woff2")}
            .c{background:url(/dist/assets/x-1.webp?v=2)}.d{background:url('https://example.test/a.jpg')}.e{fill:url(#g)}
            .x{background-image:url(data:application/octet-stream;base64,RFVNTVk=)}.y{--y:url( '/dist/assets/.env-1' )}
            .z{background-image:URL(data:text/plain;base64,AA)}.w{background-image:url(data:application/octet-stream;base64,AA)}
            /* url(data:text/html,commented) */
            CSS;

        expect(CssVerifier::urls($css))->toBe(['checked' => 9, 'foreign' => ['data:application/octet-stream', '/dist/assets/.env-1', 'data:text/plain']])
            ->and(CssVerifier::urls('.a{color:red}'))->toBe(['checked' => 0, 'foreign' => []]);
    });
});
