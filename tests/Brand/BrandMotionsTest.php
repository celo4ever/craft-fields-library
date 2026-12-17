<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMotions;
use celo4ever\fieldslibrary\brand\BrandTiming;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The Brand's motions (brand\BrandMotions, docs/specs/MOTION.md): the library every Brand keeps, keyframes parsed and written
// back so a pasted motion cannot leave its block, the CSS a preset's Motion plays, and how Project Config keeps them.

it('keeps a library of motions whose keyframes all parse, entrances, attention and loops that repeat within five seconds', function () {
    $library = BrandMotions::library();

    expect(array_column($library, 'slug'))->toBe(array_keys(BrandMotions::LIBRARY))
        ->and(array_filter($library, static fn (array $m): bool => $m['keyframes'] === []))->toBe([]);
    foreach ($library as $motion) {
        $runs = $motion['iterations'] === 'infinite' ? INF : (int) $motion['iterations'];
        $ms = is_int($motion['duration']) ? $motion['duration'] : BrandTiming::DEFAULTS[$motion['duration']];
        expect($ms * $runs)->toBeLessThanOrEqual(5000, $motion['slug']);
    }
});

it('parses a keyframe rule\'s body into keyframes and writes it back the same', function () {
    $keyframes = BrandMotions::parse('/* a rise */ from { opacity: 0; transform: translateY(24px) } 50%, 60% { opacity: .5 } to { opacity: 1; color: var(--fl-primary-500) }');

    expect($keyframes)->toBe([
        ['at' => ['from'], 'declarations' => [['opacity', '0'], ['transform', 'translateY(24px)']]],
        ['at' => ['50%', '60%'], 'declarations' => [['opacity', '.5']]],
        ['at' => ['to'], 'declarations' => [['opacity', '1'], ['color', 'var(--fl-primary-500)']]],
    ])
        ->and(BrandMotions::parse(BrandMotions::write($keyframes)))->toBe($keyframes);
});

it('refuses anything that could leave the block, fetch something or animate a property it does not allow', function (string $css) {
    expect(BrandMotions::parse($css))->toBeNull();
})->with([
    'a rule after the block' => ['from { opacity: 0 } } body { color: red } x {'],
    'text outside a block' => ['from { opacity: 0 } @import "x.css";'],
    'a url' => ['from { background-position: url(https://e.test/x.png) }'],
    'quotes' => ['from { transform: "x" }'],
    'a property it does not allow' => ['from { width: 0 } to { width: 100% }'],
    'a variable not the Brand\'s' => ['from { color: var(--evil) }'],
    'a selector no keyframe\'s' => ['.x { opacity: 0 }'],
    'nothing' => ['   '],
]);

it('writes each motion\'s keyframes and a utility that plays it only without reduced motion, its timing a preset may set', function () {
    $model = BrandModel::defaults();
    $css = BrandMotions::css($model);
    $plain = BrandMotions::css($model, false);

    expect($css)->toContain("@keyframes fl-motion-rise {\n  from { opacity: 0; transform: translateY(24px) }\n  to { opacity: 1; transform: none }\n}")
        ->and($css)->toContain("@utility fl-motion-rise {\n  @media (prefers-reduced-motion: no-preference) {\n    animation: fl-motion-rise var(--fl-motion-duration, var(--fl-duration-slow)) var(--fl-motion-ease, var(--fl-ease-out)) calc(var(--fl-motion-delay, 0ms) + min(var(--fl-motion-index, 0) * var(--fl-motion-step, 0ms), var(--fl-stagger-span, 400ms))) var(--fl-motion-iterations, 1) both;")
        ->and($plain)->toContain(".fl-motion-rise {\n  @media (prefers-reduced-motion: no-preference) {")
        ->and($plain)->not->toContain('@utility');
});

it('stores only the library motions a site changed, and its own, and reads the library back where nothing is stored', function () {
    $motions = BrandMotions::library();
    $motions[1]['duration'] = 900;
    $own = ['slug' => 'glow', 'name' => 'Glow', 'keyframes' => BrandMotions::parse('from { box-shadow: 0 0 0 #000 } to { box-shadow: 0 0 24px #2e55f5 }'), 'duration' => 1200, 'easing' => 'ease-in-out', 'iterations' => '2'];
    $config = BrandMotions::toConfig([...$motions, $own]);

    expect(array_keys($config))->toBe(['rise', 'glow'])
        ->and($config['rise']['duration'])->toBe(900)
        ->and($config['glow']['keyframes'])->toBe("from { box-shadow: 0 0 0 #000 }\nto { box-shadow: 0 0 24px #2e55f5 }")
        ->and(BrandMotions::fromConfig($config))->toBe([...$motions, $own])
        ->and(BrandMotions::fromConfig(null))->toBe(BrandMotions::library());
});

it('validates the motions of a saved Brand: every library motion kept, a site\'s own named, its keyframes parsed, its timing checked', function () {
    $h = BrandHarness::site();
    $validator = new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001');
    $input = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);
    $input['motions'] = [
        ['slug' => 'rise', 'name' => 'Rise up', 'keyframes' => 'from { opacity: 0 } to { opacity: 1 }', 'duration' => 800, 'easing' => 'ease-out', 'iterations' => '1'],
        ['name' => 'Glow pulse', 'keyframes' => 'from { opacity: .6 } to { opacity: 1 }', 'duration' => 1000, 'easing' => 'steps(4, end)', 'iterations' => 'infinite'],
    ];
    $ok = $validator->validate($input);
    $input['motions'][] = ['name' => 'Bad', 'keyframes' => 'from { width: 0 }', 'duration' => 10, 'easing' => 'bouncy', 'iterations' => '20'];
    $bad = $validator->validate($input);

    expect($ok['errors'])->toBe([])
        ->and(array_column($ok['model']['motions'], 'slug'))->toBe([...array_keys(BrandMotions::LIBRARY), 'glow-pulse'])
        ->and($ok['model']['motions'][1]['name'])->toBe('Rise up')
        ->and(array_column($bad['errors'], 'path'))->toBe(['brand.motions.2.keyframes', 'brand.motions.2.duration', 'brand.motions.2.easing', 'brand.motions.2.iterations']);
});

it('never names a site\'s motion as the motion group\'s own value or the classes motion.css uses, so the registry always builds', function () {
    $h = BrandHarness::site();
    $validator = new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001');
    $input = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);
    foreach (['None', 'On view', 'Stagger 100'] as $name) {
        $input['motions'][] = ['name' => $name, 'keyframes' => 'from { opacity: 0 } to { opacity: 1 }', 'duration' => 600, 'easing' => 'ease-out', 'iterations' => '1'];
    }
    $result = $validator->validate($input);
    $slugs = array_slice(array_column($result['model']['motions'], 'slug'), -3);

    expect($result['errors'])->toBe([])
        ->and($slugs)->toBe(['motion-none', 'motion-on-view', 'motion-stagger-100'])
        ->and(fn () => \celo4ever\fieldslibrary\controls\RegistryBuilder::build(\celo4ever\fieldslibrary\controls\RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), \celo4ever\fieldslibrary\controls\TokenSets::fromBrand($result['model'])))->not->toThrow(\Throwable::class);
});

it('drops a stored motion named as a reserved one, so a Brand saved before the rule keeps the site up', function () {
    $stored = ['none' => ['name' => 'None', 'keyframes' => 'from { opacity: 0 } to { opacity: 1 }', 'duration' => 600, 'easing' => 'ease-out', 'iterations' => '1', 'sortOrder' => 1]];
    $model = BrandModel::defaults();
    $model['motions'] = [...$model['motions'], ['slug' => 'on-view', 'name' => 'On view', 'keyframes' => BrandMotions::parse('from { opacity: 0 } to { opacity: 1 }'), 'duration' => 600, 'easing' => 'ease-out', 'iterations' => '1']];

    expect(array_column(BrandMotions::fromConfig($stored), 'slug'))->not->toContain('none')
        ->and(\celo4ever\fieldslibrary\controls\TokenSets::fromBrand($model)['motions'])->not->toContain('on-view');
});

it('refuses a keyframe value whose parentheses do not balance, as the site\'s CSS build would', function (string $css) {
    expect(BrandMotions::parse($css))->toBeNull();
})->with([
    'an unclosed one' => ['from { opacity: 0; transform: translateY(24px } to { opacity: 1 }'],
    'a closing one first' => ['from { transform: translateY)24px( }'],
    'one too many closing' => ['to { transform: scale(1)) }'],
]);

it('bounds a motion\'s keyframes, the number of motions, and the repeat count\'s form', function () {
    $h = BrandHarness::site();
    $validator = new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001');
    $input = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);
    $long = 'from { opacity: 0 } ' . str_repeat('50% { opacity: .5 } ', 500) . 'to { opacity: 1 }';
    $input['motions'][] = ['name' => 'Long', 'keyframes' => $long, 'duration' => 600, 'easing' => 'ease-out', 'iterations' => '1'];
    $tooLong = $validator->validate($input);
    $many = $input;
    $many['motions'] = array_map(static fn (int $i): array => ['name' => "Motion {$i}", 'keyframes' => 'from { opacity: 0 } to { opacity: 1 }', 'duration' => 600, 'easing' => 'ease-out', 'iterations' => '1'], range(1, BrandMotions::MAX_OWN + 1));
    $tooMany = $validator->validate($many);

    expect(strlen($long))->toBeGreaterThan(BrandMotions::MAX_KEYFRAMES)
        ->and(array_column($tooLong['errors'], 'path'))->toContain('brand.motions.' . (count($input['motions']) - 1) . '.keyframes')
        ->and(array_column($tooMany['errors'], 'path'))->toContain('brand.motions')
        ->and(BrandMotions::iterations("1\n"))->toBeFalse();
});

it('answers the shared keyframe cases as the editor does', function () {
    $shared = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/brand/motion-keyframes.json'), true);

    expect(array_map(static fn (array $case): bool => BrandMotions::parse($case['css']) !== null, $shared['cases']))->toBe(array_column($shared['cases'], 'valid'))
        ->and(BrandMotions::parse('from { opacity: 0 } ' . str_repeat('50% { opacity: .5 } ', 500) . 'to { opacity: 1 }'))->toBeNull();
});

it('lets a motion follow the Brand\'s timing: a duration fast, base or slow, an easing brand-out or brand-in-out', function () {
    $stored = ['rise' => ['name' => 'Rise', 'keyframes' => 'from { opacity: 0 } to { opacity: 1 }', 'duration' => 'slow', 'easing' => 'brand-out', 'iterations' => '1', 'sortOrder' => 0]];
    $model = ['motions' => BrandMotions::fromConfig($stored)];
    $rise = array_values(array_filter($model['motions'], static fn (array $m): bool => $m['slug'] === 'rise'))[0];
    $posted = static function (mixed $duration, mixed $easing): array {
        $h = BrandHarness::site();
        $brand = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);
        $brand['motions'][1]['duration'] = $duration;
        $brand['motions'][1]['easing'] = $easing;

        return (new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001'))->validate($brand);
    };

    expect([$rise['duration'], $rise['easing']])->toBe(['slow', 'brand-out'])
        ->and(BrandMotions::toConfig($model['motions'])['rise'])->toMatchArray(['duration' => 'slow', 'easing' => 'brand-out'])
        ->and(BrandMotions::css($model))->toContain('animation: fl-motion-rise var(--fl-motion-duration, var(--fl-duration-slow)) var(--fl-motion-ease, var(--fl-ease-out))')
        ->and(BrandMotions::fromConfig(['rise' => ['duration' => 'quick', 'easing' => 'brand-up'] + $stored['rise']])[1])->toMatchArray(['duration' => 'slow', 'easing' => 'brand-out'])
        ->and($posted('base', 'brand-in-out')['errors'])->toBe([])
        ->and(array_column($posted('quick', 'brand-up')['errors'], 'path'))->toBe(['brand.motions.1.duration', 'brand.motions.1.easing']);
});

it('times the library by the motion standard\'s classes: no keyword curve, the loops their own cycles', function () {
    $timing = array_map(static fn (array $m): array => [$m[2], $m[3]], BrandMotions::LIBRARY);

    expect(array_intersect_key($timing, array_filter(BrandMotions::CLASSES, static fn (string $c): bool => $c === 'entrance')))
        ->each->toBe(['slow', 'brand-out'])
        ->and(array_intersect_key($timing, array_flip(['wiggle', 'shake', 'bounce'])))->each->toBe(['slow', 'brand-in-out'])
        // Pop's overshoot is the attention it is for; a spin turns evenly; typing steps.
        ->and($timing['pop'])->toBe(['slow', 'cubic-bezier(0.34, 1.56, 0.64, 1)'])
        ->and(array_intersect_key($timing, array_flip(['pulse', 'float', 'blink'])))->toBe(['pulse' => [1600, 'brand-in-out'], 'float' => [2400, 'brand-in-out'], 'blink' => [1200, 'brand-in-out']])
        ->and($timing['spin'])->toBe([1200, 'linear'])
        ->and($timing['typing'])->toBe([1600, 'steps(24)'])
        // A parallax's clock is only what it plays on when a preset plays it on load or in view: With the scroll it is linear.
        ->and(array_intersect_key($timing, BrandMotions::PARALLAX))->each->toBe(['slow', 'linear'])
        ->and(array_filter($timing, static fn (array $t): bool => in_array($t[1], ['ease', 'ease-in', 'ease-out', 'ease-in-out'], true)))->toBe([]);
});

it('sorts the library by the motion standard\'s classes', function () {
    expect(BrandMotions::CLASSES)->toBe([
        'fade-in' => 'entrance', 'rise' => 'entrance', 'drop' => 'entrance', 'slide-in-left' => 'entrance', 'slide-in-right' => 'entrance',
        'pop' => 'attention', 'zoom-out' => 'entrance', 'blur-in' => 'entrance', 'reveal-up' => 'entrance', 'typing' => 'stepped',
        'wiggle' => 'attention', 'shake' => 'attention', 'bounce' => 'attention', 'pulse' => 'loop', 'float' => 'loop', 'spin' => 'loop', 'blink' => 'loop',
        'parallax-5' => 'scroll', 'parallax-10' => 'scroll', 'parallax-15' => 'scroll',
    ])
        ->and(array_keys(BrandMotions::CLASSES))->toBe(array_keys(BrandMotions::LIBRARY));
});
