<?php

use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\helpers\Contrast;
use celo4ever\fieldslibrary\render\EditStage;
use celo4ever\fieldslibrary\render\HandOff;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';

// A Section's colours handed on from the Section before (#369 3A, docs/specs/MOTION.md): the renderer carries each page
// block's band, its Background tone and its background colour at each width, to the next block's root, which writes it
// while its Color from the Section before is on and both bands are solid colours, with the point its texts switch at,
// derived from both tones' contrast.

const FL_HO_POPUP = '4faed18a-ec2f-4ed1-b75a-da592f1859cf';
const FL_HO_GRADIENT = 'linear-gradient(90deg,transparent_0%,var(--fl-a)_100%)';

// Pre:  none
// Post: returns [the registry, the default Brand's colours slug => hex with white and black, its tones' inks]
function fl_ho_brand(): array
{
    $model = BrandModel::defaults();

    return [RenderHarness::library()->registry(), BrandModel::activeColors($model) + ['white' => '#ffffff', 'black' => '#000000'], BrandGrounds::colours($model)];
}

// Pre:  $preset is a Section preset uid; $background null, or the kind of asset the block paints behind it
// Post: returns a Section block of id $id on $preset, holding one hero block
function fl_ho_section(string $preset, int $id, ?string $background = null): FakeElement
{
    $asset = match ($background) {
        'image' => [new FakeAsset('/uploads/bg.jpg', 'Alt', null, 3000, 2000)],
        'video' => [new FakeAsset('/uploads/loop.mp4', 'Alt', null, 1920, 1080, 'video', 'video/mp4')],
        default => [],
    };

    return new FakeElement($id, 'fl_section_module', [
        'fl_section_dropdown' => $preset,
        'fl_anchor' => 'part-' . $id,
        'fl_modules_engine' => new FakeQuery([fl_rd_hero_block()]),
        'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block(['fl_image_video' => new FakeQuery($asset)])]),
    ]);
}

// Pre:  none
// Post: returns [the shipped presets with band-dark-wave, band-slant and vertical-none turned to hand off, and a copy of
//       vertical-none painting a gradient (handle gradient) doing so; their uids by handle]
function fl_ho_presets(): array
{
    $presets = [];
    $uids = [];
    foreach (ShippedPresetSource::shipped()->all() as $preset) {
        if ($preset->component === 'section' && in_array($preset->handle, ['band-dark-wave', 'band-slant', 'vertical-none'], true)) {
            $settings = $preset->settings;
            $settings['nodes']['section']['style'] = ['handOff' => 'on'] + ($settings['nodes']['section']['style'] ?? []);
            $preset = $preset->with(['settings' => $settings]);
            $uids[$preset->handle] = $preset->uid;
            if ($preset->handle === 'vertical-none') {
                $settings['nodes']['section']['style']['bgColor'] = FL_HO_GRADIENT;
                $uids['gradient'] = 'e1e1e1e1-0000-4000-8000-000000000002';
                $presets[] = $preset->with(['uid' => $uids['gradient'], 'handle' => 'gradient', 'settings' => $settings]);
            }
        }
        $presets[] = $preset;
    }

    return [new ShippedPresetSource($presets), $uids];
}

// Pre:  $html holds rendered Sections
// Post: returns each <section>'s id => [class list, data-fl-before or null, style or null], in the page's order
function fl_ho_sections(string $html): array
{
    $sections = [];
    foreach (fl_rd_dom($html)->query('//section') as $s) {
        $sections[$s->getAttribute('id')] = [
            explode(' ', $s->getAttribute('class')),
            $s->hasAttribute('data-fl-before') ? $s->getAttribute('data-fl-before') : null,
            $s->hasAttribute('style') ? $s->getAttribute('style') : null,
        ];
    }

    return $sections;
}

it('reads a band from a root\'s Background tone and background colour, per width only where it changes, and none from a picture or a gradient', function () {
    [$registry] = fl_ho_brand();

    expect(HandOff::band(['bgColor' => 'neutral-900', 'ground' => 'dark'], false, $registry))->toBe(['tone' => 'dark', 'colours' => ['base' => 'var(--fl-neutral-900)']])
        ->and(HandOff::band([], false, $registry))->toBe(HandOff::PAGE)
        ->and(HandOff::band(['bgColor' => ['base' => 'white', 'md' => 'white', 'lg' => 'neutral-100', 'hover' => 'black'], 'ground' => 'tinted'], false, $registry))
        ->toBe(['tone' => 'tinted', 'colours' => ['base' => 'white', 'lg' => 'var(--fl-neutral-100)']])
        ->and(HandOff::band(['bgColor' => ['lg' => 'neutral-900']], false, $registry))->toBe(['tone' => 'page', 'colours' => ['base' => 'transparent', 'lg' => 'var(--fl-neutral-900)']])
        ->and(HandOff::band(['bgColor' => 'black/40'], false, $registry)['colours'])->toBe(['base' => 'color-mix(in srgb, black 40%, transparent)'])
        ->and(HandOff::band(['bgColor' => 'ink-surface', 'ground' => 'dark'], false, $registry)['colours'])->toBe(['base' => 'var(--fl-ink-surface)'])
        ->and(HandOff::band(['bgColor' => 'neutral-900', 'ground' => 'dark'], true, $registry))->toBeNull()
        ->and(HandOff::band(['bgColor' => FL_HO_GRADIENT], false, $registry))->toBeNull()
        ->and(HandOff::band(['bgColor' => ['base' => 'white', 'lg' => FL_HO_GRADIENT]], false, $registry))->toBeNull();
});

it('switches the texts where both tones read best on the blend, in the middle when every point reads alike', function () {
    [, $hex, $inks] = fl_ho_brand();
    $at = HandOff::switchAt('page', 'transparent', 'dark', 'var(--fl-neutral-900)', $hex, $inks);
    // The worst moment, each text ink's least contrast over what it needs, at a switch point.
    $worst = static function (float $switch) use ($hex, $inks): float {
        $needs = ['ink-strong' => 3.0, 'ink' => 3.0];
        $least = HandOff::leastContrast('page', 'transparent', 'dark', 'var(--fl-neutral-900)', $hex, $inks, $switch);

        return min(array_map(static fn (string $ink, float $r): float => $r / ($needs[$ink] ?? 4.5), array_keys($least), $least));
    };

    expect($at)->toBeGreaterThan(0.3)->toBeLessThan(0.7)
        ->and($worst($at))->toBeGreaterThanOrEqual($worst($at - 0.1))
        ->and($worst($at))->toBeGreaterThanOrEqual($worst($at + 0.1))
        ->and($worst($at))->toBeGreaterThanOrEqual($worst(0.5))
        // Light into light reads alike everywhere; a colour the Brand does not draw gives the middle.
        ->and(HandOff::switchAt('page', 'transparent', 'tinted', 'var(--fl-neutral-100)', $hex, $inks))->toBeLessThan(0.1)
        ->and(HandOff::switchAt('page', 'white', 'page', 'white', $hex, $inks))->toBe(0.5)
        ->and(HandOff::switchAt('page', 'transparent', 'dark', 'var(--fl-nowhere-900)', $hex, $inks))->toBe(0.5)
        ->and(HandOff::leastContrast('page', 'transparent', 'dark', 'var(--fl-nowhere-900)', $hex, $inks, 0.5))->toBe([]);
});

it('meets the band at the switch in both tones\' inks: the Section\'s own on the way down, the one before\'s on the way back', function () {
    [$registry, $hex, $inks] = fl_ho_brand();
    // Black at 40 % on the page, into the page: the band lightens from 0.6 to white, each text ink's contrast changing
    // one way along it, so each tone reads least at an end of its stretch: the one before's from the start to the
    // switch, the Section's own from the switch to the end.
    $before = HandOff::band(['bgColor' => 'black/40', 'ground' => 'dark'], false, $registry)['colours']['base'];
    $switch = HandOff::switchAt('dark', $before, 'page', 'transparent', $hex, $inks);
    $on = static function (string $ink, float $grey): float {
        $alpha = strlen($ink) === 9 ? hexdec(substr($ink, 7, 2)) / 255 : 1.0;

        return Contrast::ofRgb(array_map(static fn (float $c): float => $c * $alpha + $grey * (1 - $alpha), Contrast::rgb($ink)), [$grey, $grey, $grey]);
    };
    $atSwitch = 0.6 + 0.4 * $switch;
    $least = HandOff::leastContrast('dark', $before, 'page', 'transparent', $hex, $inks, $switch);

    expect($switch)->toBeGreaterThan(0.0)->toBeLessThan(0.1)->and($least)->toHaveKeys(['ink-strong', 'ink-body']);
    foreach ($least as $ink => $ratio) {
        $expected = min($on($inks['dark'][$ink], 0.6), $on($inks['dark'][$ink], $atSwitch), $on($inks['page'][$ink], $atSwitch), $on($inks['page'][$ink], 1.0));
        expect($ratio)->toEqualWithDelta($expected, 1e-9);
    }
});

it('blends as a transition does: in sRGB between legacy colours, in Oklab when either band is at an alpha', function () {
    [$registry, $hex, $inks] = fl_ho_brand();
    $dark = HandOff::band(['bgColor' => 'neutral-900', 'ground' => 'dark'], false, $registry)['colours']['base'];
    $mist = HandOff::band(['bgColor' => 'white/75', 'ground' => 'page'], false, $registry)['colours']['base'];
    // Read in Chromium 159 with the transitions seeked at each ms, the texts switching at 0.53 of the way, to the
    // browser's 8-bit colour (#369 3A's browser check): the page into dark, both legacy colours, mixes in sRGB; white at
    // 75 %, a color-mix(), into dark mixes in Oklab, lighter midway, so the body reads less there and the title more.
    $page = HandOff::leastContrast('page', 'transparent', 'dark', $dark, $hex, $inks, 0.53);
    $veiled = HandOff::leastContrast('page', $mist, 'dark', $dark, $hex, $inks, 0.53);

    expect($page['ink-strong'])->toEqualWithDelta(3.0697, 0.01)->and($page['ink-body'])->toEqualWithDelta(2.4973, 0.01)
        ->and($veiled['ink-strong'])->toEqualWithDelta(3.3077, 0.01)->and($veiled['ink-body'])->toEqualWithDelta(2.3177, 0.01);
});

it('writes the tone before, and the band and switch per width only where they change; none unless both bands are solid colours', function () {
    [$registry] = fl_ho_brand();
    $breakpoints = array_column($registry->breakpoints(), 'key');
    $dark = ['tone' => 'dark', 'colours' => ['base' => 'var(--fl-neutral-900)']];
    $attributes = HandOff::attributes(['tone' => 'tinted', 'colours' => ['base' => 'white', 'lg' => 'var(--fl-neutral-100)']], $dark, BrandModel::defaults(), $breakpoints);

    expect($attributes['data-fl-before'])->toBe('tinted')
        ->and($attributes['style'])->toMatch('/^--fl-before-bg: white; --fl-hand-switch: 0\.\d\d; --fl-before-bg-lg: var\(--fl-neutral-100\); --fl-hand-switch-lg: 0\.\d\d$/')
        ->and(HandOff::attributes(HandOff::PAGE, $dark, BrandModel::defaults(), $breakpoints)['style'])->toStartWith('--fl-before-bg: transparent; --fl-hand-switch: 0.')
        ->and(HandOff::attributes(null, $dark, BrandModel::defaults(), $breakpoints))->toBe(['data-fl-before' => 'none', 'style' => ''])
        ->and(HandOff::attributes(HandOff::PAGE, null, BrandModel::defaults(), $breakpoints))->toBe(['data-fl-before' => 'none', 'style' => '']);
});

it('carries each page Section\'s band to the next one\'s root, past a popup, and hands off only between two solid colours', function () {
    [$presets, $uid] = fl_ho_presets();
    $by = fl_ho_sections((string) RenderHarness::make(['presets' => $presets])->engine->renderBlocks([
        fl_ho_section($uid['band-dark-wave'], 7201),
        fl_ho_section($uid['band-slant'], 7202),
        fl_ho_section(FL_HO_POPUP, 7203),
        fl_ho_section($uid['band-dark-wave'], 7204),
        fl_ho_section($uid['vertical-none'], 7205),
        fl_ho_section($uid['vertical-none'], 7206, 'image'),
        fl_ho_section($uid['band-slant'], 7207),
        fl_ho_section($uid['gradient'], 7208),
        fl_ho_section($uid['band-slant'], 7209),
        fl_ho_section($uid['band-dark-wave'], 7210, 'video'),
        fl_ho_section($uid['band-slant'], 7211),
        new FakeElement(7212, 'site_partial', []),
        fl_ho_section($uid['band-slant'], 7213),
    ]));

    // The page's first Section has none before it: its hand-off is dropped, as every motion that starts by itself.
    expect($by['part-7201'][0])->not->toContain('fl-hand-off')
        ->and($by['part-7201'][1])->toBeNull()
        ->and($by['part-7202'][0])->toContain('fl-hand-off')
        ->and($by['part-7202'][1])->toBe('dark')
        ->and($by['part-7202'][2])->toStartWith('--fl-before-bg: var(--fl-neutral-900); --fl-hand-switch: 0.')
        // A popup is a layer out of the page's flow: the next Section hands off from the band-slant before it.
        ->and(isset($by['part-7203']))->toBeFalse()
        ->and($by['part-7204'][1])->toBe('tinted')
        ->and($by['part-7204'][2])->toStartWith('--fl-before-bg: var(--fl-neutral-100); --fl-hand-switch: 0.')
        // No background of its own is the page under it, a solid colour.
        ->and($by['part-7205'][1])->toBe('dark')
        ->and($by['part-7205'][2])->toStartWith('--fl-before-bg: var(--fl-neutral-900); --fl-hand-switch: 0.')
        // A picture, a gradient or a video of its own or before it, or a block before that no component draws: none.
        ->and($by['part-7206'][1])->toBe('none')
        ->and($by['part-7206'][2])->toBeNull()
        ->and($by['part-7207'][1])->toBe('none')
        ->and($by['part-7208'][1])->toBe('none')
        ->and($by['part-7209'][1])->toBe('none')
        ->and($by['part-7210'][1])->toBe('none')
        ->and($by['part-7211'][1])->toBe('none')
        ->and($by['part-7213'][1])->toBe('none');
});

it('hands off from the page in a Section drawn alone, and writes nothing on a root whose hand-off is off', function () {
    $shipped = ShippedPresetSource::shipped();
    $band = $shipped->byHandle('section', 'band-dark-wave');
    $settings = $band->settings;
    $settings['nodes']['section']['style']['handOff'] = 'on';
    $on = $band->with(['settings' => $settings]);
    $engine = RenderHarness::make(['presets' => new ShippedPresetSource([$on, $band->with(['uid' => 'e1e1e1e1-0000-4000-8000-000000000001', 'handle' => 'off'])])])->engine;
    $alone = fl_rd_dom((string) $engine->renderPreset('section', $on->uid, ['mode' => 'site', 'source' => fl_ho_section($on->uid, 7301)]))->query('//section')->item(0);
    $off = fl_rd_dom((string) $engine->renderBlocks([fl_ho_section($band->uid, 7302), fl_ho_section('e1e1e1e1-0000-4000-8000-000000000001', 7303)]))->query('//section');

    expect($alone->getAttribute('data-fl-before'))->toBe('page')
        ->and($alone->getAttribute('style'))->toStartWith('--fl-before-bg: transparent; --fl-hand-switch: 0.')
        ->and($off->item(1)->hasAttribute('data-fl-before'))->toBeFalse()
        ->and(explode(' ', $off->item(1)->getAttribute('class')))->not->toContain('fl-hand-off');
});

it('hands off in the editor\'s draft render from the block before it in the page, drawn with the draft where it is on the edited preset', function () {
    [$presets, $uid] = fl_ho_presets();
    $engine = RenderHarness::make(['presets' => $presets])->engine;
    $page = [fl_ho_section($uid['band-dark-wave'], 7401), fl_ho_section($uid['band-slant'], 7402), fl_ho_section($uid['band-slant'], 7403)];
    $draft = $presets->byUid($uid['band-slant'])->settings;
    $draft['nodes']['section']['style'] = ['bgColor' => 'primary-600', 'ground' => 'brand'] + $draft['nodes']['section']['style'];
    $before = static fn (string $html): ?string => array_values(fl_ho_sections($html))[0][1];

    $engine->useStage(new EditStage('7402', 'section', $uid['band-slant']));
    $stage = $before($engine->renderStageBlock($page[1], $page));
    $alone = $before($engine->renderStageBlock($page[1]));
    // The block before the stage is on the edited preset (a mirror): the draft repaints it, so the stage hands off from it.
    $engine->useStage(new EditStage('7403', 'section', $uid['band-slant'], $draft));
    $mirrored = $before($engine->renderStageBlock($page[2], $page));

    expect($stage)->toBe('dark')
        ->and($alone)->toBe('page')
        ->and($mirrored)->toBe('brand');
});
