<?php

use celo4ever\fieldslibrary\css\SafelistBuilder;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';

// A preset's Motion (docs/specs/MOTION.md): a Brand motion, when it plays and its timing compile to the motion's utility and
// the variables it reads, on any element; one played When in view takes the runtime's hook (HOOKS.md §19); and the page's
// first content block plays none that starts without the pointer, so its first paint holds the LCP element.

// Pre:  $style is a style map of the Hero title
// Post: returns the classes and the runtime hook of the Hero title in a page of two Hero blocks on the default Hero preset
//       with $style on its title: [[first's classes, first's hook], [second's classes, second's hook]]
function fl_mo_titles(array $style): array
{
    $shipped = ShippedPresetSource::shipped();
    $hero = $shipped->defaultFor('hero');
    $settings = $hero->settings;
    $settings['nodes']['heading.title']['style'] = $style + ($settings['nodes']['heading.title']['style'] ?? []);
    $moving = $hero->with(['settings' => $settings]);
    $presets = new ShippedPresetSource([...array_filter($shipped->all(), static fn ($p): bool => $p->uid !== $hero->uid), $moving]);
    $block = static fn (): object => fl_rd_hero_block(fields: ['fl_hero_dropdown' => $moving->uid]);
    $html = (string) RenderHarness::make(['presets' => $presets])->engine->renderBlocks([$block(), $block()]);

    return array_map(
        static fn (DOMElement $title): array => [explode(' ', $title->getAttribute('class')), $title->hasAttribute('data-fl-motion')],
        iterator_to_array(fl_rd_dom($html)->query('//h1')),
    );
}

it('compiles an element\'s motion, its timing and its stagger, and marks it for the runtime when it plays in view', function () {
    [, [$classes, $hook]] = fl_mo_titles([
        'motion' => ['base' => 'rise', 'hover' => 'wiggle'], 'motionTrigger' => 'view', 'motionDuration' => '700', 'motionDelay' => '200',
        'motionEase' => 'spring', 'motionIterations' => '2', 'motionStagger' => '100',
    ]);

    expect($classes)->toContain('fl-motion-rise', 'hover:fl-motion-wiggle', 'fl-motion-on-view', '[--fl-motion-duration:700ms]', '[--fl-motion-delay:200ms]', '[--fl-motion-ease:cubic-bezier(0.2,0.8,0.2,1)]', '[--fl-motion-iterations:2]', 'fl-motion-stagger-100')
        ->and($hook)->toBeTrue();
});

it('leaves an element whose motion plays on load without the runtime\'s hook', function () {
    [, [$classes, $hook]] = fl_mo_titles(['motion' => 'pop']);

    expect($classes)->toContain('fl-motion-pop')
        ->and($hook)->toBeFalse();
});

it('plays no motion that starts without the pointer in the page\'s first content block, and keeps its hover motions', function () {
    [[$first, $firstHook], [$second, $secondHook]] = fl_mo_titles(['motion' => ['base' => 'rise', 'md' => 'pop', 'hover' => 'wiggle'], 'motionTrigger' => 'view', 'motionDuration' => '700']);

    expect($first)->toContain('hover:fl-motion-wiggle', '[--fl-motion-duration:700ms]')
        ->and($first)->not->toContain('fl-motion-rise')
        ->and($first)->not->toContain('md:fl-motion-pop')
        ->and($first)->not->toContain('fl-motion-on-view')
        ->and($firstHook)->toBeFalse()
        ->and($second)->toContain('fl-motion-rise', 'md:fl-motion-pop', 'hover:fl-motion-wiggle', 'fl-motion-on-view')
        ->and($secondHook)->toBeTrue();
});

it('plays a motion With the scroll in CSS alone, without the runtime\'s hook, and none in the page\'s first content block', function () {
    [[$first, $firstHook], [$second, $secondHook]] = fl_mo_titles(['motion' => 'parallax-10', 'motionTrigger' => 'scroll']);

    expect($second)->toContain('fl-motion-parallax-10', 'fl-scroll-linked')
        ->and($secondHook)->toBeFalse()
        // The owner, 2026-12-17: the hero stays still, so a parallax is dropped there as every motion that starts by itself.
        ->and(array_filter($first, static fn (string $c): bool => str_starts_with($c, 'fl-motion-') || $c === 'fl-scroll-linked'))->toBe([])
        ->and($firstHook)->toBeFalse();
});

it('keeps every motion in the safelist and in a component rendered alone: only a page\'s first block drops its entrances', function () {
    $hero = ShippedPresetSource::shipped()->defaultFor('hero');
    $settings = $hero->settings;
    $settings['nodes']['heading.title']['style'] = ['motion' => ['base' => 'rise', 'hover' => 'wiggle'], 'motionTrigger' => 'view'] + ($settings['nodes']['heading.title']['style'] ?? []);
    $moving = $hero->with(['settings' => $settings]);
    $engine = RenderHarness::make(['presets' => new ShippedPresetSource([$moving])])->engine;
    $alone = fl_rd_dom((string) $engine->renderPreset('hero', $moving->uid, ['mode' => 'site', 'source' => fl_rd_hero_block()]))->query('//h1')->item(0);

    expect((new SafelistBuilder($engine))->build([$moving])['tokens'])->toContain('fl-motion-rise', 'hover:fl-motion-wiggle', 'fl-motion-on-view')
        ->and(explode(' ', (string) $alone?->getAttribute('class')))->toContain('fl-motion-rise', 'fl-motion-on-view');
});

