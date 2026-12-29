<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMotionSystem;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The Brand's motion system (docs/specs/MOTION-SYSTEM.md): eight choices, auto until a site picks, the values their CSS
// reads, and the CSS on the role classes. tests/fixtures/brand/motion-system-css.json is the CSS of every option, which
// the Motion tab's twin (resources/editor/src/brand/motionSystem.ts) writes the same.

// Pre:  $choices and $values are a motionSystem and a motionValues map
// Post: returns the default Brand with them
function fl_ms_model(array $choices = [], array $values = []): array
{
    $model = BrandModel::defaults();
    $model['motionSystem'] = BrandMotionSystem::readChoices($choices);
    $model['motionValues'] = BrandMotionSystem::readValues($values);

    return $model;
}

// Pre:  $model is a model
// Post: returns its motion system CSS as BrandCss::build() writes it
function fl_ms_css(array $model): string
{
    return BrandMotionSystem::css($model, array_keys(BrandModel::activeColors($model)), array_column($model['fonts'], 'slug'));
}

// Pre:  $posted is what the post sets over this site's Brand
// Post: returns the validate() result
function fl_ms_validate(array $posted): array
{
    $h = BrandHarness::site();
    $brand = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);

    return (new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001'))->validate($posted + $brand);
}

// Pre:  none
// Post: returns the fixture's cases: one per choice and option, then the mixed cases
function fl_ms_cases(): array
{
    $cases = [];
    foreach (BrandMotionSystem::CHOICES as $key => $options) {
        foreach ($options as $option) {
            $cases[] = ['name' => "{$key} {$option}", 'motionSystem' => [$key => $option], 'motionValues' => []];
        }
    }
    $cases[] = ['name' => 'every choice auto', 'motionSystem' => [], 'motionValues' => []];
    $cases[] = ['name' => 'every choice auto, the link glide off', 'motionSystem' => [], 'motionValues' => ['linkGlide' => 0]];
    $cases[] = ['name' => 'the side rail beside the browser\'s scrollbar', 'motionSystem' => ['scrollIndicator' => 'rail'], 'motionValues' => ['railScrollbar' => 0]];
    $cases[] = ['name' => 'a rhythm with every behaviour', 'motionSystem' => ['rhythm' => 'lively', 'navHover' => 'dot', 'titleEntrance' => 'chars', 'scrollIndicator' => 'bar', 'scrollPace' => 'inertia', 'listHover' => 'dim', 'scrollReveal' => 'zoom', 'viewTransition' => 'curtain'], 'motionValues' => []];
    $cases[] = ['name' => 'links and buttons both roll', 'motionSystem' => ['navHover' => 'roll', 'buttonHover' => 'roll'], 'motionValues' => []];
    $cases[] = ['name' => 'a button lift and an arrow nudge set', 'motionSystem' => ['buttonHover' => 'lift'], 'motionValues' => ['liftPx' => 3, 'arrowPx' => 6]];
    $cases[] = ['name' => 'set values and picks', 'motionSystem' => ['navHover' => 'invert', 'scrollIndicator' => 'percent'], 'motionValues' => ['navMs' => 250, 'dimOpacity' => 0.3, 'ink' => 'primary-700', 'paper' => 'ink-surface/40', 'rule' => 'nothing-drawn', 'percentFont' => 'principal', 'blockPadding' => '4px 10px']];

    return $cases;
}

describe('the choices', function () {
    it('starts every choice on auto, stores only the others, and reads an unknown option as auto', function () {
        $model = fl_ms_model(['navHover' => 'dot', 'rhythm' => 'crisp']);

        expect(BrandModel::defaults()['motionSystem'])->toBe(array_fill_keys(array_keys(BrandMotionSystem::CHOICES), 'auto'))
            ->and(BrandModel::toConfig(BrandModel::defaults()))->not->toHaveKey('motionSystem')
            ->and(BrandModel::toConfig($model)['motionSystem'])->toBe(['navHover' => 'dot', 'rhythm' => 'crisp'])
            ->and(BrandModel::fromConfig(BrandModel::toConfig($model)))->toBe($model)
            ->and(BrandMotionSystem::readChoices(['navHover' => 'wobble', 'rhythm' => 7])['navHover'])->toBe('auto')
            // A Brand stored before the motion system reads every choice as auto.
            ->and(BrandModel::fromConfig(BrandHarness::siteConfig())['motionSystem'])->toBe(BrandModel::defaults()['motionSystem']);
    });

    it('takes auto or one of a choice\'s options from a posted Brand, and refuses anything else at its path', function () {
        $ok = fl_ms_validate(['motionSystem' => ['titleEntrance' => 'words', 'listHover' => 'auto']]);
        $bad = fl_ms_validate(['motionSystem' => ['titleEntrance' => 'spin', 'bounce' => 'yes']]);

        expect($ok['errors'])->toBe([])
            ->and($ok['model']['motionSystem']['titleEntrance'])->toBe('words')
            ->and($bad['model'])->toBeNull()
            ->and(array_column($bad['errors'], 'path'))->toBe(['brand.motionSystem.titleEntrance', 'brand.motionSystem.bounce'])
            ->and(fl_ms_validate(['motionSystem' => 'lively'])['errors'][0]['path'])->toBe('brand.motionSystem');
    });

    it('keeps the page transition switch in step with a chosen view transition, and resets it when returning to auto', function () {
        expect(fl_ms_validate(['motionSystem' => ['viewTransition' => 'slide'], 'pageTransition' => false])['model']['pageTransition'])->toBeTrue()
            ->and(fl_ms_validate(['motionSystem' => ['viewTransition' => 'instant'], 'pageTransition' => true])['model']['pageTransition'])->toBeFalse()
            ->and(fl_ms_validate(['pageTransition' => true])['model']['pageTransition'])->toBeTrue()
            ->and(BrandMotionSystem::viewTransition(fl_ms_model()))->toBe('instant')
            ->and(BrandMotionSystem::viewTransition(['pageTransition' => true] + fl_ms_model()))->toBe('fade')
            ->and(BrandMotionSystem::viewTransition(fl_ms_model(['viewTransition' => 'curtain'])))->toBe('curtain');

        // Returning from a chosen view transition to auto resets pageTransition even if stale true is posted.
        $h = BrandHarness::site();
        $h->config['fieldsLibrary']['brand']['motionSystem'] = ['viewTransition' => 'slide'];
        $h->config['fieldsLibrary']['brand']['pageTransition'] = true;
        $posted = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);
        $posted['motionSystem']['viewTransition'] = 'auto';
        $reset = (new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001'))->validate($posted);
        expect($reset['errors'])->toBe([])
            ->and($reset['model']['pageTransition'])->toBeFalse();
    });
});

describe('the values', function () {
    it('gives each rhythm its row of the table, and every other value the preview\'s', function () {
        foreach (BrandMotionSystem::RHYTHMS as $rhythm => $row) {
            expect(BrandMotionSystem::values(fl_ms_model(['rhythm' => $rhythm])))->toBe($row + BrandMotionSystem::FIXED);
        }
        expect(BrandMotionSystem::RHYTHMS['soft'])->toMatchArray(['navMs' => 600, 'enterMs' => 600, 'leaveMs' => 300, 'frameMs' => 1500, 'charDelayMs' => 25, 'charOffset' => 0.4, 'frameScale' => 1.04, 'dimOpacity' => 0.5])
            ->and(BrandMotionSystem::RHYTHMS['crisp'])->toMatchArray(['ease' => 'cubic-bezier(0.4, 0, 0.2, 1)', 'navMs' => 180, 'enterMs' => 240, 'leaveMs' => 140, 'frameMs' => 500, 'charDelayMs' => 10, 'dimOpacity' => 0.35]);
    });

    it('gives auto the site\'s timing, as it changes, with soft\'s distances', function () {
        $model = fl_ms_model();
        $slower = $model;
        $slower['timing']['slow'] = 600;
        $slower['timing']['stagger'] = 80;
        $slower['timing']['easeOut'] = 'ease-out';

        expect(array_intersect_key(BrandMotionSystem::values($model), array_flip(['ease', 'curtainEase', 'navMs', 'enterMs', 'leaveMs', 'frameMs', 'charDelayMs', 'wordDelayMs', 'charOffset', 'scrollShiftPx'])))
            ->toBe(['ease' => 'cubic-bezier(0.22, 1, 0.36, 1)', 'curtainEase' => 'cubic-bezier(0.65, 0, 0.35, 1)', 'navMs' => 120, 'enterMs' => 450, 'leaveMs' => 225, 'frameMs' => 900, 'charDelayMs' => 24, 'wordDelayMs' => 58, 'charOffset' => 0.4, 'scrollShiftPx' => 22])
            ->and(array_intersect_key(BrandMotionSystem::values($slower), array_flip(['ease', 'enterMs', 'leaveMs', 'frameMs', 'charDelayMs'])))
            ->toBe(['ease' => 'ease-out', 'enterMs' => 600, 'leaveMs' => 300, 'frameMs' => 1200, 'charDelayMs' => 32]);
    });

    it('lays a set value over the rhythm\'s and stores only one that differs from it', function () {
        $model = fl_ms_model(['rhythm' => 'quiet'], ['navMs' => 500, 'enterMs' => 420, 'tint' => 'primary-600']);

        expect(BrandMotionSystem::values($model))->toMatchArray(['navMs' => 500, 'enterMs' => 420, 'leaveMs' => 220, 'tint' => 'primary-600'])
            ->and(BrandModel::toConfig($model)['motionValues'])->toBe(['navMs' => 500, 'tint' => 'primary-600'])
            ->and(BrandModel::toConfig(fl_ms_model(['rhythm' => 'quiet'])))->not->toHaveKey('motionValues')
            ->and(BrandMotionSystem::values(BrandModel::fromConfig(BrandModel::toConfig($model))))->toBe(BrandMotionSystem::values($model));
    });

    it('takes a value of its kind and range, and refuses another at its path', function () {
        $ok = fl_ms_validate(['motionValues' => ['navMs' => 0, 'dimOpacity' => 0.25, 'lineThickness' => 1.5, 'ease' => 'cubic-bezier(0.2, 1.4, 0.4, 1)', 'blockPadding' => '0px 12px', 'ink' => 'ink-strong', 'paper' => 'white/80', 'percentFont' => 'mono', 'railScrollbar' => 0]]);
        $bad = fl_ms_validate(['motionValues' => [
            'navMs' => 600.5, 'enterMs' => 6000, 'dimOpacity' => 1.2, 'charOffset' => 0.333, 'ease' => 'cubic-bezier(1.2, 0, 0, 1)',
            'blockPadding' => '3px', 'ink' => 'ink-glow', 'paper' => 'neutral-500/100', 'percentFont' => 'comic', 'railScrollbar' => true, 'wobble' => 3,
        ]]);

        expect($ok['errors'])->toBe([])
            ->and($ok['model']['motionValues'])->toMatchArray(['navMs' => 0, 'lineThickness' => 1.5, 'paper' => 'white/80', 'railScrollbar' => 0])
            ->and($bad['model'])->toBeNull()
            ->and(array_column($bad['errors'], 'path'))->toBe(array_map(static fn (string $k): string => "brand.motionValues.{$k}", ['navMs', 'enterMs', 'dimOpacity', 'charOffset', 'ease', 'blockPadding', 'ink', 'paper', 'percentFont', 'railScrollbar', 'wobble']))
            ->and(array_column($bad['errors'], 'message', 'path')['brand.motionValues.railScrollbar'] ?? null)->toBe('A switch is 1, on, or 0, off.');
    });

    it('draws a colour pick as its ink token, Brand colour or keyword, mixed with transparent at its alpha', function () {
        $colours = BrandMotionSystem::colours(fl_ms_model([], ['ink' => 'primary-700', 'paper' => 'ink-surface/40', 'rule' => 'nothing-drawn', 'surface' => 'black/5']), array_keys(BrandModel::activeColors(BrandModel::defaults())));

        expect($colours)->toBe([
            '--fl-sys-ink' => 'var(--fl-primary-700)',
            '--fl-sys-paper' => 'color-mix(in srgb, var(--fl-ink-surface) 40%, transparent)',
            '--fl-sys-surface' => 'color-mix(in srgb, var(--fl-black) 5%, transparent)',
            '--fl-sys-tint' => 'var(--fl-ink-accent)',
            '--fl-sys-rule' => 'color-mix(in srgb, var(--fl-ink-muted) 25%, transparent)',
        ]);
    });
});

describe('the CSS', function () {
    it('writes nothing while every choice is auto, so a site that upgrades is unchanged', function () {
        expect(fl_ms_css(fl_ms_model([], ['navMs' => 500])))->toBe('')
            ->and(BrandCss::build(fl_ms_model([], ['navMs' => 500])))->toBe(BrandCss::build(BrandModel::defaults()))
            ->and(BrandCss::build(BrandModel::defaults()))->not->toContain('--fl-sys-');
    });

    it('writes each option as the shared fixture holds it, which the Motion tab writes the same', function () {
        $cases = array_map(static fn (array $case): array => $case + ['css' => fl_ms_css(fl_ms_model($case['motionSystem'], $case['motionValues']))], fl_ms_cases());
        $json = json_encode(['cases' => $cases], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        $file = dirname(__DIR__) . '/fixtures/brand/motion-system-css.json';
        if (getenv('FL_UPDATE_GOLDENS') === '1') {
            file_put_contents($file, $json);
        }

        expect(is_file($file))->toBeTrue('tests/fixtures/brand/motion-system-css.json is missing: run with FL_UPDATE_GOLDENS=1')
            ->and($json)->toBe((string) file_get_contents($file));
    });

    it('moves nothing under reduced motion: every transition, animation, hold and pace sits inside the no-preference query', function () {
        foreach (fl_ms_cases() as $case) {
            $css = fl_ms_css(fl_ms_model($case['motionSystem'], $case['motionValues']));
            $still = explode('@media (prefers-reduced-motion: no-preference) {', $css)[0];
            foreach (['transition', 'animation', '@keyframes', '@view-transition', '--fl-sys-pace:', 'opacity: 0;'] as $moving) {
                expect(str_contains($still, $moving))->toBeFalse("{$case['name']}: {$moving} outside the motion query");
            }
        }
    });

    it('writes in no layer, so a choice wins over a role node\'s own utilities, and reveals by an animation that leaves the node\'s transitions', function () {
        foreach (fl_ms_cases() as $case) {
            $css = fl_ms_css(fl_ms_model($case['motionSystem'], $case['motionValues']));
            expect($css)->not->toContain('@layer', $case['name']);
        }
        foreach (['zoom', 'rise', 'fade'] as $option) {
            $css = fl_ms_css(fl_ms_model(['scrollReveal' => $option]));
            expect($css)->toContain("animation: fl-sys-{$option} var(--fl-sys-frame) var(--fl-sys-ease) backwards;")
                ->and(preg_match('/\.fl-role-(media|block)[^{]*\{[^}]*transition/', $css))->toBe(0, $option);
        }
    });

    it('styles only the role classes, ground-scoped paper, the indicator and the page change, and draws every value from its variable', function () {
        foreach (fl_ms_cases() as $case) {
            $css = fl_ms_css(fl_ms_model($case['motionSystem'], $case['motionValues']));
            preg_match_all('/var\((--fl-sys-[a-z0-9-]+)\)/', $css, $used);
            expect(array_diff(array_unique($used[1]), BrandMotionSystem::variables()))->toBe([], $case['name']);
            preg_match_all('/\.(fl-[a-z0-9-]+)/', $css, $classes);
            expect(array_values(array_diff(array_unique($classes[1]), ['fl-role-headline', 'fl-role-media', 'fl-role-block', 'fl-role-item', 'fl-role-nav-link', 'fl-role-link', 'fl-role-button', 'fl-sys-progress', 'fl-sys-progress-fill', 'fl-sys-sr', 'fl-sys-w', 'fl-sys-c', 'fl-ground-page', 'fl-ground-tinted', 'fl-ground-dark', 'fl-ground-brand'])))->toBe([], $case['name']);
        }
    });

    it('inverts --fl-sys-paper on dark and brand grounds when paper is white over an ink token, avoiding 1:1 contrast', function () {
        $css = fl_ms_css(fl_ms_model(['navHover' => 'invert', 'buttonHover' => 'fill', 'scrollIndicator' => 'percent']));

        expect($css)->toContain(':where(:root, .fl-ground-page, .fl-ground-tinted) { --fl-sys-paper: var(--fl-white); }')
            ->toContain(':where(.fl-ground-dark, .fl-ground-brand) { --fl-sys-paper: var(--fl-ground-page-ink-strong); }')
            ->not->toMatch('/:where\(\.fl-role-headline[^}]*--fl-sys-paper:/s');

        $custom = fl_ms_css(fl_ms_model(['navHover' => 'invert'], ['paper' => 'ink-surface/40']));
        expect($custom)->toContain('--fl-sys-paper: color-mix(in srgb, var(--fl-ink-surface) 40%, transparent);')
            ->not->toContain('.fl-ground-dark');
    });

    it('ends the site\'s Brand CSS with it, and leaves the page transitions to it once it chooses the view transition', function () {
        $chosen = ['pageTransition' => true] + fl_ms_model(['viewTransition' => 'slide']);
        $auto = ['pageTransition' => true] + fl_ms_model(['navHover' => 'underline']);

        expect(BrandCss::build($chosen))->toContain('fl-sys-in-up')->not->toContain(BrandCss::PAGE_TRANSITION)
            ->and(BrandCss::build($auto))->toContain(BrandCss::PAGE_TRANSITION)->toContain(':is(.fl-role-nav-link, .fl-role-link)::after')
            ->and(BrandCss::rootCss($chosen))->not->toContain('--fl-sys-');
    });
});

it('says in a Brand file\'s changes which choice moves, and how many values', function () {
    $next = fl_ms_model(['rhythm' => 'crisp', 'scrollPace' => 'smooth'], ['ink' => 'primary-700']);

    expect(BrandFile::changes(fl_ms_model(), $next))->toContain('Motion system: rhythm auto → crisp')
        ->toContain('Motion system: scrollPace auto → smooth')
        ->toContain('Motion values: 13 changed')
        ->and(BrandFile::changes($next, $next))->toBe([]);
});

it('keeps every rule a pointer\'s hover alone starts for a device that hovers, so a tap on a phone leaves no list dimmed', function () {
    $model = BrandModel::defaults();
    foreach ([['listHover', 'dim'], ['listHover', 'tint'], ['listHover', 'slide'], ['navHover', 'opacity']] as [$choice, $option]) {
        $css = BrandMotionSystem::css(array_merge($model, ['motionSystem' => [$choice => $option]]), [], []);
        $outside = (string) preg_replace('/@media \(hover: hover\) \{\n(?:  .*\n)+\}/', '', $css);

        expect($css, "{$choice} {$option}")->toContain("@media (hover: hover) {\n  ")
            ->and($outside, "{$choice} {$option}: no hover rule outside it")->not->toMatch('/:hover\b/');
    }
});


it('steps the elements a reveal brings into view together by their Stagger, else the Brand\'s, within the stagger span; scrub plays with the scroll', function () {
    $model = BrandModel::defaults();
    $delay = 'animation-delay: min(var(--fl-motion-index, 0) * var(--fl-motion-step, var(--fl-stagger)), var(--fl-stagger-span));';
    foreach (['zoom', 'rise', 'fade'] as $option) {
        $css = BrandMotionSystem::css(array_merge($model, ['motionSystem' => ['scrollReveal' => $option]]), [], []);

        expect($css, $option)->toMatch('/\[data-fl-in-view\] \{ animation: fl-sys-' . $option . ' [^}]*; ' . preg_quote($delay, '/') . ' \}/');
    }

    expect(BrandMotionSystem::css(array_merge($model, ['motionSystem' => ['scrollReveal' => 'scrub']]), [], []))->not->toContain('animation-delay');
});

it('hides the browser\'s scrollbar where the side rail stands in for it, and only while its switch is on', function () {
    $model = BrandModel::defaults();
    $with = static fn (string $indicator, array $values = []): string => BrandMotionSystem::css(array_merge($model, ['motionSystem' => ['scrollIndicator' => $indicator], 'motionValues' => $values]), [], []);

    expect($with('rail'))->toContain(BrandMotionSystem::RAIL_SCROLLBAR)
        ->and(BrandMotionSystem::RAIL_SCROLLBAR)->toContain(':root:has(.fl-sys-progress) { scrollbar-width: none; }')
        ->toContain('inset-inline: min(0px, (var(--fl-sys-rail-width) - 24px) / 2)')
        ->toStartWith('@media (width >= 48rem) {')
        ->and($with('rail', ['railScrollbar' => 0]))->not->toContain('scrollbar-width')->not->toContain('pointer-events: auto');
    foreach (['hairline', 'bar', 'percent'] as $indicator) {
        expect($with($indicator), $indicator)->not->toContain('scrollbar-width');
    }
});

it('leaves a dressed link\'s underline, place and a button\'s focus band and press as its style draws them, but while the Brand\'s hover shows', function () {
    $model = BrandModel::defaults();
    $css = static fn (string $choice, string $option): string => BrandMotionSystem::css(array_merge($model, ['motionSystem' => [$choice => $option]]), [], []);
    $rules = static fn (string $text): array => array_map('trim', preg_split('/(?<=\})\s*/', $text, -1, PREG_SPLIT_NO_EMPTY));

    foreach (['underline', 'centerline'] as $line) {
        $none = array_values(array_filter($rules($css('navHover', $line)), static fn (string $rule): bool => str_contains($rule, 'text-decoration-line: none')));
        expect($none, $line)->toHaveCount(1)
            ->and($none[0], $line)->toStartWith('.fl-role-link:is(:hover, :focus-visible, [aria-current="page"], [aria-current="true"])');
    }
    expect($css('navHover', 'invert'))->toContain(".fl-role-nav-link { padding: var(--fl-sys-block-padding); }")
        ->not->toContain('.fl-role-link) { padding');
    foreach (['lift', 'fill', 'invert'] as $option) {
        preg_match_all('/transition-property: ([^;]+);/', $css('buttonHover', $option), $lists);
        expect($lists[1], $option)->not->toBe([]);
        foreach ($lists[1] as $list) {
            expect(array_map('trim', explode(',', $list)), $option)->toContain('transform', 'translate', 'scale')->not->toContain('box-shadow');
        }
    }
});

it('lets a Button hover take the place of a dressed button\'s own hover move, and holds a lifted button under the pointer', function () {
    $model = BrandModel::defaults();
    $css = static fn (array $choices): string => BrandMotionSystem::css(array_merge($model, ['motionSystem' => $choices]), [], []);

    expect(BrandMotionSystem::BUTTON_OWN_MOVE)->toContain('translate: none')->not->toContain('transform')
        ->and($css(['navHover' => 'roll']))->not->toContain(BrandMotionSystem::BUTTON_OWN_MOVE);
    foreach (BrandMotionSystem::CHOICES['buttonHover'] as $option) {
        $text = $css(['buttonHover' => $option]);
        expect(substr_count($text, BrandMotionSystem::BUTTON_OWN_MOVE), $option)->toBe(1)
            ->and(strpos($text, BrandMotionSystem::BUTTON_OWN_MOVE), $option)->toBeLessThan(strpos($text, '@media (prefers-reduced-motion: no-preference)'));
    }
    $hold = '.fl-role-button:hover::after { content: ""; position: absolute; inset: 100% 0 auto; height: var(--fl-sys-lift); }';
    expect($css(['buttonHover' => 'lift']))->toContain($hold)->toContain('.fl-role-button { position: relative; }')->not->toContain(':focus-visible)::after');
    foreach (['fill', 'invert', 'roll', 'arrow'] as $option) {
        expect($css(['buttonHover' => $option]), $option)->not->toContain('.fl-role-button:hover::after');
    }
});

it('rounds the side rail\'s ends by Rail radius, its fill corrected for its scale, clipping no hit area', function () {
    $model = BrandModel::defaults();
    $rail = static fn (array $values): string => BrandMotionSystem::css(array_merge($model, ['motionSystem' => ['scrollIndicator' => 'rail'], 'motionValues' => BrandMotionSystem::readValues($values)]), [], []);

    expect(BrandMotionSystem::values($model)['railRadius'])->toBe(0)
        ->and($rail([]))->toContain('--fl-sys-rail-radius: 0px;')
        ->and($rail(['railRadius' => 3]))->toContain('--fl-sys-rail-radius: 3px;')
        ->and(BrandMotionSystem::readValues(['railRadius' => 12]))->toBe(['railRadius' => 12])
        ->and(BrandMotionSystem::readValues(['railRadius' => 13]), 'out of its range: refused')->toBe([])
        ->and(BrandMotionSystem::readValues(['railRadius' => -1]))->toBe([]);
    $css = $rail(['railRadius' => 3]);
    expect($css)->toMatch('/\.fl-sys-progress \{[^}]*border-radius: var\(--fl-sys-rail-radius\);/')
        ->toContain('.fl-sys-progress-fill { display: block; height: 100%; border-radius: var(--fl-sys-rail-radius) / calc(var(--fl-sys-rail-radius) / max(var(--fl-scroll-progress, 0), 0.01));')
        ->not->toMatch('/\.fl-sys-progress \{[^}]*overflow/');
    foreach (['hairline', 'bar', 'percent'] as $option) {
        expect(BrandMotionSystem::css(array_merge($model, ['motionSystem' => ['scrollIndicator' => $option]]), [], []), $option)->not->toContain('var(--fl-sys-rail-radius)');
    }
});

it('takes a switch as 0 or 1 alone, and writes it to its variable as a bare number', function () {
    expect(BrandMotionSystem::validShape('railScrollbar', 0))->toBeTrue()
        ->and(BrandMotionSystem::validShape('railScrollbar', 1))->toBeTrue();
    foreach ([2, -1, true, '1', 0.5] as $bad) {
        expect(BrandMotionSystem::validShape('railScrollbar', $bad), var_export($bad, true))->toBeFalse();
    }
    expect(BrandMotionSystem::readValues(['railScrollbar' => true]))->toBe([])
        ->and(BrandMotionSystem::declarations(BrandModel::defaults(), []))->toMatchArray(['--fl-sys-rail-scrollbar' => '1'])
        ->and(BrandMotionSystem::declarations(array_merge(BrandModel::defaults(), ['motionValues' => ['railScrollbar' => 0]]), []))->toMatchArray(['--fl-sys-rail-scrollbar' => '0']);
});

it('writes the link glide on the root for the runtime, on unless turned off', function () {
    $model = BrandModel::defaults();

    expect(BrandMotionSystem::declarations($model, []))->toMatchArray(['--fl-sys-link-glide' => '1'])
        ->and(BrandMotionSystem::declarations(array_merge($model, ['motionValues' => ['linkGlide' => 0]]), []))->toMatchArray(['--fl-sys-link-glide' => '0'])
        ->and(BrandMotionSystem::css(array_merge($model, ['motionSystem' => ['scrollPace' => 'smooth'], 'motionValues' => ['linkGlide' => 0]]), [], []))->toContain("  --fl-sys-link-glide: 0;\n")
        ->and(BrandMotionSystem::validShape('linkGlide', 2))->toBeFalse();
});

it('turns the link glide off with every choice on auto, writing that one variable and nothing else', function () {
    $off = array_merge(BrandModel::defaults(), ['motionValues' => ['linkGlide' => 0]]);

    expect(BrandMotionSystem::css($off, [], []))->toBe(":root {\n  --fl-sys-link-glide: 0;\n}")
        ->and(BrandMotionSystem::css(BrandModel::defaults(), [], []))->toBe('');
});
