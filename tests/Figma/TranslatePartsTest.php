<?php

use celo4ever\fieldslibrary\figma\toolkit\Box;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Numbers;
use celo4ever\fieldslibrary\figma\translate\Declarations;
use celo4ever\fieldslibrary\figma\translate\GradientGeometry;
use celo4ever\fieldslibrary\figma\translate\Keyboard;
use celo4ever\fieldslibrary\figma\translate\Lengths;
use celo4ever\fieldslibrary\figma\translate\Mapping;
use celo4ever\fieldslibrary\figma\translate\NodeStyle;
use celo4ever\fieldslibrary\figma\translate\Placement;
use celo4ever\fieldslibrary\figma\translate\Responsive;
use celo4ever\fieldslibrary\figma\translate\StateLook;
use celo4ever\fieldslibrary\figma\translate\StylePresets;
use celo4ever\fieldslibrary\figma\translate\States;

require_once __DIR__ . '/support.php';

// Translate's parts one rule at a time (docs/figma/CONTRACTS.md §4): each is pure, so its rule is tested here on its
// own, and the module's whole result in ModulesTest and GoldenTest. They run over the test file's registry and
// foundations (fl_fg_figma_vocabulary(), fl_fg_foundations()).

describe('gradient geometry (GradientGeometry)', function () {
    it('draws a linear gradient at the normal of its colour lines, its stops projected on CSS\'s gradient line', function () {
        expect(GradientGeometry::linear([[0, 0.5], [1, 0.5], [0, 1]], 100, 100, [0.0, 1.0]))->toBe(['head' => 'linear-gradient(90deg', 'angle' => 90.0, 'positions' => [0.0, 100.0]])
            // In a 2:1 box, handles from corner to corner whose width handle runs along the top: the colour is
            // constant along the box's rows, so CSS's direction is straight down.
            ->and(GradientGeometry::linear([[0, 0], [1, 1], [1, 0]], 200, 100, [0.0, 0.5, 1.0]))->toBe(['head' => 'linear-gradient(180deg', 'angle' => 180.0, 'positions' => [0.0, 50.0, 100.0]])
            ->and(GradientGeometry::linear([[0.5, 0.5], [0.5, 0.5], [0, 1]], 100, 100, [0.0, 1.0]))->toBeNull();
    });

    it('draws a radial gradient as its ellipse in % of the box, and refuses one CSS cannot turn', function () {
        expect(GradientGeometry::radial([[0.5, 0.5], [1, 0.5], [0.5, 1]], 200, 100, [0.0, 1.0]))->toBe(['head' => 'radial-gradient(50%_50%_at_50%_50%', 'radii' => [50.0, 50.0], 'centre' => [50.0, 50.0], 'positions' => [0.0, 100.0]])
            ->and(GradientGeometry::radial([[0.5, 0.5], [1, 1], [0, 1]], 100, 200, [0.0, 1.0]))->toBeNull();
    });

    it('draws an angular gradient as a conic turn, a mirrored one read backwards', function () {
        $clockwise = GradientGeometry::conic([[0.5, 0.5], [0.5, 0], [1, 0.5]], 100, 100, [0.0, 0.25, 1.0]);
        $mirrored = GradientGeometry::conic([[0.5, 0.5], [0.5, 0], [0, 0.5]], 100, 100, [0.0, 0.25, 1.0]);

        expect($clockwise['head'])->toBe('conic-gradient(from_0deg_at_50%_50%')
            ->and($clockwise['positions'])->toBe([0.0, 25.0, 100.0])
            ->and($clockwise['order'])->toBe([0, 1, 2])
            ->and($clockwise['stretched'])->toBeFalse()
            ->and($mirrored['positions'])->toBe([100.0, 75.0, 0.0])
            ->and($mirrored['order'])->toBe([2, 1, 0]);
    });
});

describe('exact numbers (Lengths)', function () {
    $lengths = static fn (): Lengths => new Lengths(fl_fg_figma_vocabulary());

    it('takes a step only when it measures the value exactly, else the exact value, never a nearby step', function () use ($lengths) {
        $l = $lengths();

        expect($l->exactLength('borderWidthBottom', 2.0))->toBe('medium')
            ->and($l->exactLength('borderWidthBottom', 3.0))->toBe('3px')
            ->and($l->length('minHeight', 63.5))->toMatchArray(['value' => '63.5px', 'exact' => true, 'measure' => 63.5, 'delta' => 0.0])
            ->and($l->spacingValue('gap', 24.0))->toBe('6')
            ->and($l->spacingValue('gap', 1.0))->toBe('px')
            ->and($l->spacingValue('gap', 412.0))->toBe('412px')
            // A spacing step counts as exact within half the snapshot's 0.01 px, as every other length does.
            ->and($l->spacingValue('gap', 24.004))->toBe('6')
            ->and($l->spacingValue('gap', 24.008))->toBe('24.01px')
            ->and($l->stepOrExact('opacity', '50', 50.0))->toBe('50')
            ->and($l->stepOrExact('opacity', '72.2', 72.2))->toBe('72.2%')
            ->and($l->stepOrExact('transitionDuration', '400', 400.0))->toBe('400ms')
            ->and($l->exactValue('textAlign', 3.0))->toBeNull();
    });

    it('takes a width as its fraction of the row only when it is that share, and an aspect ratio as its step or its exact ratio', function () use ($lengths) {
        $l = $lengths();
        $third = $l->fraction('imageWidth', 400.0, 1200.0);
        $other = $l->fraction('imageWidth', 410.0, 1200.0);

        expect($third)->toMatchArray(['value' => '1/3', 'exact' => false, 'delta' => 0.04])
            ->and($other)->toMatchArray(['value' => '410px', 'exact' => true, 'measure' => 410.0])
            ->and($other['nearest']['value'])->toBe('1/3')
            ->and($l->ratio('aspectRatio', 16 / 9))->toBe(['value' => 'video', 'exact' => false, 'measure' => 1.7778])
            ->and($l->ratio('aspectRatio', 1.234)['exact'])->toBeTrue();
    });

    it('calls a measure far beyond max(1 px, 1 %)', function () {
        expect(Lengths::far(100.0, 101.5))->toBeTrue()
            ->and(Lengths::far(100.0, 100.9))->toBeFalse()
            ->and(Lengths::far(400.0, 403.9))->toBeFalse()
            ->and(Lengths::far(400.0, 404.1))->toBeTrue();
    });
});

describe('the responsive merge (Responsive)', function () {
    $merge = static function (array $values, ?Issues $issues = null): array {
        return (new Responsive(fl_fg_figma_registry()))->merge($values, ['base', 'md', 'lg'], 'node', $issues ?? new Issues());
    };

    it('keeps each group\'s changes, undoing at a wider breakpoint what it drops', function () use ($merge) {
        expect($merge(['base' => ['gap' => '4'], 'md' => [], 'lg' => ['gap' => '8']]))->toBe(['gap' => ['base' => '4', 'md' => '0', 'lg' => '8']])
            ->and($merge(['base' => ['gap' => '4'], 'md' => ['gap' => '4'], 'lg' => ['gap' => '4']]))->toBe(['gap' => '4'])
            // A node missing below its first version: its first value is its base one for a group that is not
            // responsive.
            ->and($merge(['lg' => ['transition' => 'all']]))->toBe(['transition' => 'all']);
    });

    it('undoes a side, axis or corner with the broader group that covers it at the wider breakpoint, which CSS would let it beat', function () use ($merge) {
        // The Area Hero's iPad: two top corners at md, every corner at lg; lg:rounded-tl-none would square them.
        expect($merge(['md' => ['borderRadiusTopLeft' => '18px', 'borderRadiusTopRight' => '18px'], 'lg' => ['borderRadius' => '3xl']]))->toBe([
            'borderRadiusTopLeft' => ['md' => '18px', 'lg' => '3xl'],
            'borderRadiusTopRight' => ['md' => '18px', 'lg' => '3xl'],
            'borderRadius' => ['lg' => '3xl'],
        ])
            // A side takes its axis before every side; an axis takes every side.
            ->and($merge(['base' => ['paddingTop' => '4', 'paddingX' => '2'], 'lg' => ['paddingY' => '8', 'paddingAll' => '6']]))->toBe([
                'paddingTop' => ['base' => '4', 'lg' => '8'],
                'paddingX' => ['base' => '2', 'lg' => '6'],
                'paddingY' => ['lg' => '8'],
                'paddingAll' => ['lg' => '6'],
            ])
            ->and($merge(['base' => ['borderWidthLeft' => '1.5px'], 'lg' => ['borderWidth' => 'medium']]))->toBe(['borderWidthLeft' => ['base' => '1.5px', 'lg' => 'medium'], 'borderWidth' => ['lg' => 'medium']])
            // Without a broader group there, the neutral value still undoes it.
            ->and($merge(['base' => ['borderRadiusTopLeft' => '18px'], 'lg' => []]))->toBe(['borderRadiusTopLeft' => ['base' => '18px', 'lg' => 'none']]);
    });

    it('warns of a group with no neutral value or no breakpoints, unless what it keeps draws nothing', function () use ($merge) {
        $issues = new Issues();
        $kept = $merge(['base' => ['textColor' => 'c-ink', 'borderColor' => 'c-ink', 'borderWidth' => 'thin'], 'md' => [], 'lg' => []], $issues);
        $fixed = new Issues();
        $base = $merge(['base' => ['transition' => 'all'], 'md' => ['transition' => 'colors'], 'lg' => ['transition' => 'colors']], $fixed);

        expect($kept)->toBe(['textColor' => 'c-ink', 'borderColor' => 'c-ink', 'borderWidth' => ['base' => 'thin', 'md' => 'none']])
            ->and(array_column($issues->all(), 'data'))->toBe([['group' => 'textColor', 'breakpoint' => 'md'], ['group' => 'textColor', 'breakpoint' => 'lg']])
            ->and(array_unique(array_column($issues->all(), 'code')))->toBe(['translate.responsive.no_reset'])
            ->and($base)->toBe(['transition' => 'all'])
            ->and(array_column($fixed->all(), 'code'))->toBe(['translate.responsive.fixed_group']);
    });

    it('hides a node at the breakpoints it is missing from', function () {
        expect(Responsive::visibility(['base', 'md', 'lg'], ['lg']))->toBe(['base' => 'hidden', 'lg' => 'visible'])
            ->and(Responsive::visibility(['base', 'md', 'lg'], ['base', 'md']))->toBe(['lg' => 'hidden'])
            ->and(Responsive::visibility(['base', 'lg'], []))->toBe('hidden');
    });
});

describe('looks (StateLook, States)', function () {
    $node = static fn (array $extra = []): array => $extra + ['id' => 'title', 'parent' => 'section', 'figmaId' => ['lg' => '1:2']];
    $states = static fn (Issues $issues, ?Mapping $mapping = null): States => new States(fl_fg_figma_registry(), new Lengths(fl_fg_figma_vocabulary()), $mapping ?? new Mapping(), $issues);

    it('names each look\'s state: the root\'s own hover, the component\'s, the active tab\'s, the item\'s from its breakpoint', function () use ($node) {
        $item = ['item' => ['transition' => ['ms' => 300, 'easing' => 'EASE_OUT']]];

        expect(StateLook::componentHover(['parent' => null], null)->state)->toBe('hover')
            ->and(StateLook::componentHover($node(), null)->state)->toBe('groupHover')
            ->and(StateLook::componentHover($node(), null)->when())->toBe('on the component\'s hover')
            ->and(StateLook::activeTab($node(['tab' => ['trigger' => 1]]), null)->state)->toBe('active')
            ->and(StateLook::activeTab($node(), null)->when())->toBe('in the active tab')
            ->and(StateLook::itemHover($node(['itemHover' => ['breakpoint' => 'lg']]), $item)->state)->toBe('lg:itemHover')
            ->and(StateLook::itemHover($node(['itemHover' => ['breakpoint' => 'lg']]), $item)->bare())->toBe('itemHover')
            ->and(StateLook::itemHover($node(['itemHover' => ['breakpoint' => 'lg']]), $item)->container())->toBeTrue()
            ->and(StateLook::itemHover($node(['itemHover' => ['breakpoint' => 'base'], 'item' => []]), $item)->state)->toBe('hover')
            ->and(StateLook::itemHover($node(['itemHover' => ['breakpoint' => 'lg']]), $item)->timing)->toBe(['ms' => 300, 'easing' => 'EASE_OUT'])
            ->and(StateLook::activeTab($node(), null)->container())->toBeFalse();
    });

    it('puts a look\'s values under its state, drops what its variant no longer paints, times it by its prototype and reports a group with no such state', function () use ($node, $states) {
        $issues = new Issues();
        $out = new NodeStyle(['bgColor' => 'c-ink', 'opacity' => '80', 'gap' => '4']);
        $changed = ['textColor' => ['value' => 'c-white', 'rule' => 'figma.variable', 'figma' => '#ffffff', 'measure' => '#ffffff', 'delta' => 0.0], 'gap' => ['value' => '8', 'rule' => 'figma.spacing', 'figma' => 32.0, 'measure' => 32.0, 'delta' => 0.0]];
        $states($issues)->apply('title', StateLook::componentHover($node(), ['ms' => 400, 'easing' => 'EASE_OUT']), $changed, ['bgColor' => 'c-ink', 'opacity' => '80', 'gap' => '4'], false, $out);

        expect($out->style)->toBe([
            'bgColor' => ['base' => 'c-ink', 'groupHover' => 'transparent'], 'opacity' => ['base' => '80', 'groupHover' => '100'], 'gap' => '4',
            'textColor' => ['groupHover' => 'c-white'], 'transition' => 'auto', 'transitionDuration' => '400ms', 'transitionEase' => 'out',
        ])
            ->and(array_column($out->decisions, 'rule'))->toBe(['figma.variable', 'hover.reset', 'hover.reset', 'prototype.transition', 'prototype.transition', 'prototype.transition'])
            ->and(array_column($issues->all(), 'code'))->toBe(['translate.hover.unsupported'])
            ->and($issues->all()[0]['message'])->toContain('on the component\'s hover');
    });

    it('gives a button its swapped variant\'s style preset under a container\'s look only, and fades in what a look alone shows', function () use ($node, $states) {
        $issues = new Issues();
        $mapping = new Mapping(['schema' => Mapping::SCHEMA, 'components' => ['Button|Style=Light' => ['component' => 'button-style', 'preset' => 'uid-light', 'name' => 'Button · Light', 'status' => 'confirmed']]]);
        $light = ['componentId' => 'c:2', 'component' => 'Style=Light', 'set' => 'Button', 'fill' => '#ffffff'];
        $out = new NodeStyle([]);
        $states($issues, $mapping)->button('go', $light, StateLook::itemHover($node(['itemHover' => ['breakpoint' => 'lg']]), ['item' => []]), $out);
        $states($issues, $mapping)->button('go', $light, StateLook::componentHover(['parent' => null], null), new NodeStyle([]));
        $shown = new NodeStyle(['opacity' => ['base' => '90', 'lg' => '60']]);
        $states($issues)->hoverOnly($node(), $shown, null);

        expect($out->stateRefs)->toBe(['lg:itemHover' => 'uid-light'])
            // No prototype: an item hover is a hover look, fast and easing out (Registry::STATE_TIMING).
            ->and($out->style)->toBe(['transition' => 'auto', 'transitionDuration' => 'fast', 'transitionEase' => 'brand-out'])
            ->and(array_column($issues->all(), 'code'))->toBe(['translate.hover.style'])
            ->and($issues->all()[0]['message'])->toStartWith('On hover the button becomes')
            ->and($shown->style['opacity'])->toBe(['base' => '0', 'groupHover' => '90', 'lg:groupHover' => '60']);
    });

    it('fades in a layer its item\'s hover shows with its own opacity at each breakpoint from the hover\'s on', function () use ($node, $states) {
        $base = new NodeStyle(['opacity' => ['base' => '90', 'lg' => '60']]);
        $states(new Issues())->itemHoverOnly($node(), $base, 'itemHover', null);
        $lg = new NodeStyle(['opacity' => ['base' => '90', 'md' => '70', 'lg' => '60', 'xl' => '50']]);
        $states(new Issues())->itemHoverOnly($node(), $lg, 'lg:itemHover', null);

        expect($base->style['opacity'])->toBe(['base' => '0', 'itemHover' => '90', 'lg:itemHover' => '60'])
            ->and($lg->style['opacity'])->toBe(['base' => '0', 'lg:itemHover' => '60', 'xl:itemHover' => '50']);
    });
});

describe('keyboard looks (Keyboard)', function () {
    $structure = static fn (string $id, ?string $parent, string $role, string $tag, array $extra = []): array => ['id' => $id, 'parent' => $parent, 'role' => $role, 'tag' => $tag] + $extra;
    $translated = static fn (string $profile, array $style, array $extra = []): array => ['profile' => $profile, 'style' => $style, 'ref' => null, 'controls' => [], 'decisions' => []] + $extra;
    $ring = static fn (string $inset): array => ['outlineStyle' => ['focus' => 'solid'], 'outlineWidth' => ['focus' => 'medium'], 'outlineInset' => ['focus' => $inset], 'outlineColor' => ['focus' => 'ink-accent']];
    $media = static fn (string $inset): array => ['outlineStyle' => ['focus' => 'solid'], 'outlineWidth' => ['focus' => 'medium'], 'outlineInset' => ['focus' => $inset], 'outlineColor' => ['focus' => 'black'], 'boxShadow' => ['focus' => $inset === 'medium' ? 'inset_0px_0px_0px_4px_#ffffff' : '0px_0px_0px_2px_#ffffff']];

    it('gives what Build renders as a link or a button the library\'s ring, and each box that holds one its hover on Focus inside, each value a decision', function () use ($structure, $translated, $ring) {
        $byId = array_column([
            $structure('section', null, 'container', 'section'),
            $structure('card', 'section', 'container', 'div', ['href' => 'link']),
            $structure('title', 'card', 'text', 'h3'),
            $structure('more', 'section', 'text', 'p', ['link' => 'https://example.com']),
            $structure('menu', 'section', 'icon', 'span', ['menu' => ['toggle' => true]]),
            $structure('tab', 'section', 'container', 'div', ['tab' => ['trigger' => 1]]),
        ], null, 'id');
        $out = Keyboard::apply(fl_fg_figma_registry(), [
            'section' => $translated('tag:div', ['bgColor' => ['base' => 'c-ink', 'hover' => 'c-white']]),
            'card' => $translated('tag:div', []),
            'title' => $translated('tag:h3', ['textColor' => ['base' => 'c-ink', 'groupHover' => 'c-white']]),
            'more' => $translated('tag:p', []),
            'menu' => $translated('tag:span', []),
            'menu.drawing' => $translated('tag:span', ['size' => 'full'], ['parent' => 'menu', 'tag' => 'svg']),
            'tab' => $translated('tag:div', []),
        ], $byId);

        expect($out['section']['style'])->toBe(['bgColor' => ['base' => 'c-ink', 'hover' => 'c-white', 'focusInside' => 'c-white']])
            ->and($out['section']['decisions'])->toBe([['breakpoint' => 'focusInside', 'group' => 'bgColor', 'value' => 'c-white', 'rule' => 'keyboard.twin', 'figma' => null, 'measure' => null, 'delta' => null]])
            ->and($out['card']['style'])->toBe($ring('out-medium'))
            ->and(array_column($out['card']['decisions'], 'rule'))->toBe(array_fill(0, 4, 'keyboard.ring'))
            ->and(array_column($out['card']['decisions'], 'breakpoint'))->toBe(array_fill(0, 4, 'focus'))
            ->and($out['more']['style'])->toBe($ring('out-medium'))
            ->and($out['menu']['style'])->toBe($ring('out-medium'))
            ->and($out['tab']['style'])->toBe($ring('out-medium') + ['zIndex' => ['focus' => '10']])
            // Each ring names its side, which Build declares in the package for the keyboard-looks commands to read.
            ->and(array_map(static fn (array $node): ?string => $node['focusRing'] ?? null, $out))->toBe(['section' => null, 'card' => 'outside', 'title' => null, 'more' => 'outside', 'menu' => 'outside', 'menu.drawing' => null, 'tab' => 'outside'])
            // The component's hover has no keyboard state (DESIGN-CONTRACT), and a drawing is no control.
            ->and($out['title']['style'])->toBe(['textColor' => ['base' => 'c-ink', 'groupHover' => 'c-white']])
            ->and($out['title']['decisions'])->toBe([])
            ->and($out['menu.drawing']['style'])->toBe(['size' => 'full']);
    });

    it('gives a scroll area and what it holds the ring inside, which its clip would cut outside, and a button dressed by a style preset none', function () use ($structure, $translated, $ring) {
        $byId = array_column([
            $structure('section', null, 'container', 'section'),
            $structure('track', 'section', 'container', 'div', ['layout' => ['base' => ['scroll' => 'x'], 'lg' => []]]),
            $structure('cardLink', 'track', 'container', 'div', ['href' => 'link']),
            $structure('cta', 'section', 'button', 'a'),
        ], null, 'id');
        $out = Keyboard::apply(fl_fg_figma_registry(), [
            'section' => $translated('tag:div', []),
            'track' => $translated('tag:div', ['overflowX' => ['base' => 'auto', 'lg' => 'visible']]),
            'cardLink' => $translated('tag:div', []),
            'cta' => $translated('button', [], ['ref' => 'uid-dark', 'stateRefs' => ['lg:itemHover' => 'uid-light']]),
        ], $byId);

        expect($out['track']['style'])->toBe(['overflowX' => ['base' => 'auto', 'lg' => 'visible']] + $ring('medium'))
            ->and($out['track']['focusRing'])->toBe('inside')
            ->and($out['cardLink']['style'])->toBe($ring('medium'))
            ->and($out['cardLink']['focusRing'])->toBe('inside')
            ->and($out['cta']['style'])->toBe([])
            ->and($out['cta'])->not->toHaveKey('focusRing')
            ->and($out['cta']['stateRefs'])->toBe(['lg:itemHover' => 'uid-light', 'lg:itemFocus' => 'uid-light'])
            ->and($out['cta']['decisions'])->toBe([['breakpoint' => 'lg:itemFocus', 'group' => 'stateRefs', 'value' => 'uid-light', 'rule' => 'keyboard.twin', 'figma' => null, 'measure' => null, 'delta' => null]]);
    });

    it('rings inside a node that reaches an edge of a box that clips, whose clip would cut its ring outside, along the axes the box clips', function () use ($structure, $translated, $ring, $media) {
        $box = static fn (float $x, float $y, float $w, float $h): array => ['box' => ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h]];
        // home-teaser's play control fills its player, which clips its rounded corners (expected/styles.json).
        $byId = array_column([
            $structure('section', null, 'container', 'section', ['size' => ['base' => $box(0, 0, 390, 600), 'lg' => $box(0, 0, 1440, 900)]]),
            $structure('player', 'section', 'container', 'div', ['size' => ['base' => $box(24, 301, 342, 192.38), 'lg' => $box(154, 413, 760, 427.5)]]),
            $structure('playButton', 'player', 'container', 'div', ['play' => ['video' => 'video'], 'size' => ['base' => $box(24, 301, 342, 192.38), 'lg' => $box(154, 413, 760, 427.5)]]),
            $structure('badge', 'player', 'container', 'div', ['href' => 'link', 'size' => ['base' => $box(32, 309, 60, 24), 'lg' => $box(162, 421, 60, 24)]]),
            $structure('edgeLink', 'player', 'container', 'div', ['href' => 'link', 'size' => ['base' => $box(24, 400, 80, 30), 'lg' => $box(154, 600, 80, 30)]]),
            $structure('row', 'section', 'container', 'div', ['size' => ['base' => $box(0, 520, 390, 80)]]),
            $structure('rowLink', 'row', 'container', 'div', ['href' => 'link', 'size' => ['base' => $box(8, 520, 100, 40)]]),
        ], null, 'id');
        $out = Keyboard::apply(fl_fg_figma_registry(), [
            'section' => $translated('tag:div', []),
            'player' => $translated('tag:div', ['borderRadius' => 'radius-10', 'overflow' => 'hidden']),
            'playButton' => $translated('tag:div', []),
            'badge' => $translated('tag:div', []),
            'edgeLink' => $translated('tag:div', []),
            'row' => $translated('tag:div', ['overflowX' => 'hidden']),
            'rowLink' => $translated('tag:div', []),
        ], $byId);

        expect($out['playButton']['style'])->toBe($media('medium') + ['borderRadius' => 'radius-10'])
            ->and($out['playButton']['focusRing'])->toBe('media-inside')
            ->and($out['badge']['style'])->toBe($ring('out-medium'))
            ->and($out['badge']['focusRing'])->toBe('outside')
            // A plain link flush with the player's left edge, which clips: its ring is drawn inside, and it says so.
            ->and($out['edgeLink']['style'])->toBe($ring('medium'))
            ->and($out['edgeLink']['focusRing'])->toBe('inside')
            // The row clips sideways only, and the link reaches its top edge alone.
            ->and($out['rowLink']['style'])->toBe($ring('out-medium'))
            ->and($out['rowLink']['focusRing'])->toBe('outside');
    });

    it('gives a focusable node that fills a rounded box and paints nothing the box\'s corners at rest, where they draw no pixel, so its ring follows them', function () use ($structure, $translated, $ring) {
        $box = static fn (float $x, float $y, float $w, float $h): array => ['box' => ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h]];
        $card = ['base' => $box(0, 0, 300, 200), 'lg' => $box(0, 0, 600, 300)];
        $fill = ['paint' => ['base' => ['fills' => [['type' => 'solid', 'hex' => '#ffffff', 'opacity' => 1.0]], 'strokes' => [], 'effects' => []]]];
        $byId = array_column([
            $structure('section', null, 'container', 'section'),
            $structure('card', 'section', 'container', 'div', ['size' => $card]),
            $structure('cover', 'card', 'container', 'div', ['href' => 'link', 'size' => $card]),
            $structure('painted', 'card', 'container', 'div', ['href' => 'link', 'size' => $card] + $fill),
            $structure('clipping', 'card', 'container', 'div', ['href' => 'link', 'size' => $card]),
            $structure('padded', 'section', 'container', 'div', ['size' => $card]),
            $structure('inset', 'padded', 'container', 'div', ['href' => 'link', 'size' => ['base' => $box(16, 16, 268, 168), 'lg' => $box(16, 16, 568, 268)]]),
        ], null, 'id');
        $radius = ['base' => 'radius-10', 'lg' => 'radius-16'];
        $out = Keyboard::apply(fl_fg_figma_registry(), [
            'section' => $translated('tag:div', []),
            'card' => $translated('tag:div', ['borderRadius' => $radius]),
            'cover' => $translated('tag:div', []),
            'painted' => $translated('tag:div', ['bgColor' => 'white']),
            'clipping' => $translated('tag:div', ['overflow' => 'hidden']),
            'padded' => $translated('tag:div', ['borderRadius' => $radius]),
            'inset' => $translated('tag:div', []),
        ], $byId);
        $decision = static fn (string $bp, string $value): array => ['breakpoint' => $bp, 'group' => 'borderRadius', 'value' => $value, 'rule' => 'keyboard.ring', 'figma' => null, 'measure' => null, 'delta' => null];

        expect($out['cover']['style'])->toBe($ring('out-medium') + ['borderRadius' => $radius])
            ->and(array_slice($out['cover']['decisions'], -2))->toBe([$decision('base', 'radius-10'), $decision('lg', 'radius-16')])
            // A radius would round what it paints, and what it clips that the card does not.
            ->and($out['painted']['style'])->toBe(['bgColor' => 'white'] + $ring('out-medium'))
            ->and($out['clipping']['style'])->toBe(['overflow' => 'hidden'] + $ring('out-medium'))
            // A box of another size than the rounded one's is not filling it.
            ->and($out['inset']['style'])->toBe($ring('out-medium'));
    });

    it('gives a part named after its node the ring by its own element, its node holding it', function () use ($structure, $translated, $media) {
        $byId = array_column([$structure('section', null, 'container', 'section'), $structure('photo', 'section', 'image', 'img')], null, 'id');
        $out = Keyboard::apply(fl_fg_figma_registry(), [
            'section' => $translated('tag:div', []),
            'photo' => $translated('tag:img', ['opacity' => ['base' => '100', 'hover' => '80']]),
            'photo.video' => $translated('tag:span', []),
            'photo.video.pause' => $translated('button', ['bgColor' => 'black']),
        ], $byId);

        expect($out['photo.video.pause']['style'])->toBe(['bgColor' => 'black'] + $media('out-medium'))
            ->and($out['photo.video.pause']['focusRing'])->toBe('media')
            ->and($out['photo']['style']['opacity'])->toBe(['base' => '100', 'hover' => '80', 'focusInside' => '80'])
            ->and($out['photo.video']['style'])->toBe([]);
    });

    it('gives a video slot\'s pause and play controls and the design\'s play control the two-tone media ring and names it, and a link beside them the Brand\'s', function () use ($structure, $translated, $ring, $media) {
        // home-teaser's player (expected/styles.json): its video slot, the play control the design draws over it, and a
        // link of its own beside them.
        $byId = array_column([
            $structure('section', null, 'container', 'section'),
            $structure('player', 'section', 'container', 'div'),
            $structure('video', 'player', 'container', 'div', ['video' => ['mode' => 'player']]),
            $structure('playButton', 'player', 'container', 'div', ['play' => 'video']),
            $structure('more', 'section', 'container', 'div', ['href' => 'link']),
        ], null, 'id');
        $part = static fn (string $parent, string $tag, string $profile, array $style = []): array => $translated($profile, $style, ['parent' => $parent, 'tag' => $tag]);
        $out = Keyboard::apply(fl_fg_figma_registry(), [
            'section' => $translated('tag:div', []),
            'player' => $translated('tag:div', []),
            'video' => $translated('tag:div', []),
            'playButton' => $translated('tag:div', []),
            'more' => $translated('tag:div', []),
            'video.video' => $part('video', 'video', 'tag:video'),
            'video.video.pause' => $part('video', 'button', 'button', ['bgColor' => 'black']),
            'video.video.pauseIcon' => $part('video.video.pause', 'svg', 'tag:span'),
            'video.video.play' => $part('video.video', 'button', 'button', ['bgColor' => 'black']),
        ], $byId);

        expect($out['video.video.pause']['style'])->toBe(['bgColor' => 'black'] + $media('out-medium'))
            ->and($out['video.video.play']['style'])->toBe(['bgColor' => 'black'] + $media('out-medium'))
            ->and($out['playButton']['style'])->toBe($media('out-medium'))
            ->and(array_column($out['playButton']['decisions'], 'rule'))->toBe(array_fill(0, 5, 'keyboard.ring'))
            ->and(array_map(static fn (array $node): ?string => $node['focusRing'] ?? null, $out))->toBe([
                'section' => null, 'player' => null, 'video' => null, 'playButton' => 'media', 'more' => 'outside',
                'video.video' => null, 'video.video.pause' => 'media', 'video.video.pauseIcon' => null, 'video.video.play' => 'media',
            ])
            ->and($out['more']['style'])->toBe($ring('out-medium'))
            ->and($out['video.video']['style'])->toBe([]);
    });

    it('leaves out of the ground check a control over a video, whose two-tone ring reads on any colour', function () use ($structure, $translated) {
        $box = ['base' => ['box' => ['x' => 0, 'y' => 0, 'w' => 64, 'h' => 64]]];
        $vocabulary = fl_fg_figma_vocabulary();
        $accent = (string) $vocabulary->groundInk('page', 'ink-accent');
        // The accent on itself reads 1:1: a ring of it would vanish on the box.
        $byId = array_column([
            $structure('section', null, 'container', 'section'),
            $structure('box', 'section', 'container', 'div', ['size' => ['base' => ['box' => ['x' => 0, 'y' => 0, 'w' => 400, 'h' => 200]]], 'paint' => ['base' => ['fills' => [['type' => 'solid', 'hex' => $accent, 'opacity' => 1.0]], 'strokes' => [], 'effects' => []]]]),
            $structure('video', 'box', 'container', 'div', ['video' => ['mode' => 'player'], 'size' => $box]),
            $structure('playButton', 'box', 'container', 'div', ['play' => 'video', 'size' => $box]),
            $structure('more', 'box', 'container', 'div', ['href' => 'link', 'size' => $box]),
        ], null, 'id');
        $nodes = Keyboard::apply($vocabulary->registry(), [
            'section' => $translated('tag:div', []),
            'box' => $translated('tag:div', []),
            'video' => $translated('tag:div', []),
            'playButton' => $translated('tag:div', []),
            'more' => $translated('tag:div', []),
        ], $byId);
        $issues = new Issues();
        Keyboard::grounds($vocabulary, $nodes, $byId, $issues);
        $grounds = array_values(array_filter($issues->all(), static fn (array $issue): bool => $issue['code'] === 'contract.ground'));

        expect($grounds)->toHaveCount(1)
            ->and($grounds[0]['node'])->toBe('box')
            ->and($grounds[0]['data']['focusables'])->toBe(['more']);
    });

    describe('the picture a ring sits on', function () use ($structure, $translated, $ring, $media) {
        // Ilumnia's Kit / Overlay (expected/structure.json): a section of the ink, a photo laid over it, a veil of the
        // ink at 90 % over the photo, and the content above both, at Mobile and Desktop.
        $box = static fn (float $x, float $y, float $w, float $h): array => ['box' => ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h]];
        $layer = static fn (array $at): array => ['absolute' => true] + $at;
        $paint = static fn (array ...$fills): array => ['fills' => $fills, 'strokes' => [], 'effects' => []];
        $ink = ['type' => 'solid', 'hex' => '#092c4c', 'opacity' => 1.0];
        $photo = ['type' => 'image', 'opacity' => 1.0];
        $veil = ['type' => 'gradient', 'stops' => [['hex' => '#092c4c', 'opacity' => 0.9], ['hex' => '#092c4c', 'opacity' => 0.9], ['hex' => '#092c4c', 'opacity' => 0.0]]];
        $full = ['base' => $box(0, 0, 390, 377), 'lg' => $box(0, 0, 1440, 525)];
        $section = $structure('section', null, 'container', 'div', ['size' => $full, 'paint' => ['base' => $paint($ink), 'lg' => $paint($ink)]]);
        $background = $structure('background', 'section', 'image', 'img', ['size' => array_map($layer, $full), 'paint' => ['base' => $paint($photo), 'lg' => $paint($photo)]]);
        $overlay = $structure('overlay', 'section', 'shape', 'div', ['size' => array_map($layer, $full), 'paint' => ['base' => $paint($veil), 'lg' => $paint($veil)]]);
        $content = $structure('content', 'section', 'container', 'div', ['size' => ['base' => $box(16, 96, 358, 185), 'lg' => $box(40, 160, 640, 205)]]);
        $at = static fn (float $y): array => ['base' => $box(16, 229 + $y, 148, 52), 'lg' => $box(40, 311 + $y, 161, 54)];
        // Pre:  $byId are structure nodes by id
        // Post: returns Keyboard::apply()'s nodes for them, each translated as its role is: a button dressed by a style
        //       preset, any other node by its tag
        $apply = static fn (array $byId): array => Keyboard::apply(fl_fg_figma_registry(), array_map(static fn (array $node): array => $node['role'] === 'button' ? $translated('button', [], ['ref' => 'uid-light']) : $translated("tag:{$node['tag']}", []), $byId), $byId);
        // Pre:  $nodes are Keyboard::apply()'s
        // Post: returns the ids of the nodes it marks media
        $marked = static fn (array $nodes): array => array_keys(array_filter($nodes, static fn (array $node): bool => ($node['media'] ?? false) === true));

        it('marks media the node whose picture every button a style dresses sits on, through a translucent veil, and gives the buttons no ring of their own', function () use ($section, $background, $overlay, $content, $structure, $at, $apply, $marked) {
            $out = $apply(array_column([$section, $background, $overlay, $content, $structure('button', 'content', 'button', 'a', ['size' => $at(0)])], null, 'id'));

            expect($marked($out))->toBe(['section'])
                ->and($out['button']['style'])->toBe([])
                ->and($out['button'])->not->toHaveKey('focusRing');
        });

        it('marks nothing where a button a style dresses sits on an opaque fill over the picture, at whatever depth', function () use ($section, $background, $overlay, $content, $structure, $box, $paint, $at, $apply, $marked) {
            // Ilumnia's Footer: its buttons on a panel of the ink, which the photo lies under.
            $panel = $structure('panel', 'content', 'container', 'div', ['size' => ['base' => $box(16, 300, 358, 80), 'lg' => $box(40, 380, 640, 100)], 'paint' => ['base' => $paint(['type' => 'solid', 'hex' => '#051b1d', 'opacity' => 1.0]), 'lg' => $paint(['type' => 'solid', 'hex' => '#051b1d', 'opacity' => 1.0])]]);
            $out = $apply(array_column([$section, $background, $overlay, $content, $structure('button', 'content', 'button', 'a', ['size' => $at(0)]), $panel, $structure('footerButton', 'panel', 'button', 'a', ['size' => $at(80)])], null, 'id'));

            expect($marked($out))->toBe([]);
        });

        it('marks nothing where a button sits on the picture at some of the versions it shows only', function () use ($section, $structure, $box, $paint, $content, $at, $apply, $marked) {
            // Ilumnia's Services: the photo lies under the button at Desktop, and above the content in the flow on phones.
            $photo = $structure('background', 'section', 'image', 'img', ['size' => ['base' => $box(0, 0, 390, 200), 'lg' => ['absolute' => true] + $box(0, 0, 1440, 525)], 'paint' => ['base' => $paint(['type' => 'image', 'opacity' => 1.0]), 'lg' => $paint(['type' => 'image', 'opacity' => 1.0])]]);
            $out = $apply(array_column([$section, $photo, $content, $structure('button', 'content', 'button', 'a', ['size' => $at(0)])], null, 'id'));

            expect($marked($out))->toBe([]);
        });

        it('marks media a box whose own image fill draws the picture its button sits on, and not the boxes around it', function () use ($section, $structure, $box, $paint, $at, $apply, $marked) {
            // The Home's Intro: its card's image fill (J6) is a layer Build draws behind the card's content.
            $card = $structure('card', 'section', 'container', 'div', ['size' => ['base' => $box(16, 96, 358, 260), 'lg' => $box(40, 160, 640, 300)], 'paint' => ['base' => $paint(['type' => 'image', 'opacity' => 1.0]), 'lg' => $paint(['type' => 'image', 'opacity' => 1.0])]]);
            $out = $apply(array_column([$section, $card, $structure('button', 'card', 'button', 'a', ['size' => $at(0)])], null, 'id'));

            expect($marked($out))->toBe(['card']);
        });

        it('gives a focusable no style dresses that sits on the picture the media ring and names it, which the ground check leaves out, and one on an opaque panel the Brand\'s', function () use ($section, $background, $overlay, $content, $structure, $box, $paint, $at, $marked, $translated, $ring, $media) {
            $vocabulary = fl_fg_figma_vocabulary();
            $accent = (string) $vocabulary->groundInk('page', 'ink-accent');
            // The accent on itself reads 1:1: a ring of it would vanish on the panel.
            $panel = $structure('panel', 'content', 'container', 'div', ['size' => ['base' => $box(16, 300, 358, 80), 'lg' => $box(40, 380, 640, 100)], 'paint' => ['base' => $paint(['type' => 'solid', 'hex' => $accent, 'opacity' => 1.0]), 'lg' => $paint(['type' => 'solid', 'hex' => $accent, 'opacity' => 1.0])]]);
            $byId = array_column([$section, $background, $overlay, $content, $structure('more', 'content', 'container', 'div', ['href' => 'link', 'size' => $at(0)]), $panel, $structure('kept', 'panel', 'container', 'div', ['href' => 'link', 'size' => $at(80)])], null, 'id');
            $nodes = Keyboard::apply($vocabulary->registry(), array_map(static fn (array $node): array => $translated("tag:{$node['tag']}", []), $byId), $byId);
            $issues = new Issues();
            Keyboard::grounds($vocabulary, $nodes, $byId, $issues);
            $grounds = array_values(array_filter($issues->all(), static fn (array $issue): bool => $issue['code'] === 'contract.ground'));

            expect($nodes['more']['style'])->toBe($media('out-medium'))
                ->and($nodes['more']['focusRing'])->toBe('media')
                ->and($nodes['kept']['style'])->toBe($ring('out-medium'))
                ->and($nodes['kept']['focusRing'])->toBe('outside')
                // Only a style's root draws a look under Focus over an image: no button, so no node is marked.
                ->and($marked($nodes))->toBe([])
                ->and($grounds)->toHaveCount(1)
                ->and($grounds[0]['data']['focusables'])->toBe(['kept']);
        });

        it('marks nothing over a video whose only controls are its own and the play control drawn over it, which draw the media ring', function () use ($structure, $box, $apply, $marked) {
            // The Home's Teaser: its player's video slot, and the play control laid over it.
            $player = ['base' => $box(24, 301, 342, 192), 'lg' => $box(154, 413, 760, 428)];
            $out = $apply(array_column([
                $structure('section', null, 'container', 'div', ['size' => ['base' => $box(0, 0, 390, 600), 'lg' => $box(0, 0, 1440, 900)]]),
                $structure('player', 'section', 'container', 'div', ['size' => $player]),
                $structure('video', 'player', 'container', 'div', ['video' => ['mode' => 'player'], 'size' => array_map(static fn (array $at): array => ['absolute' => true] + $at, $player)]),
                $structure('playButton', 'player', 'container', 'div', ['play' => 'video', 'size' => $player]),
            ], null, 'id'));

            expect($marked($out))->toBe([])
                ->and($out['playButton']['focusRing'])->toBe('media');
        });

        it('leaves to the pixels a ring over a layer that paints nothing itself but holds what does, warning nothing', function () use ($structure, $box, $paint, $translated) {
            $vocabulary = fl_fg_figma_vocabulary();
            $accent = (string) $vocabulary->groundInk('page', 'ink-accent');
            $whole = ['base' => $box(0, 0, 390, 300)];
            $byId = array_column([
                $structure('section', null, 'container', 'div', ['size' => $whole, 'paint' => ['base' => $paint(['type' => 'solid', 'hex' => $accent, 'opacity' => 1.0])]]),
                // A decoration group laid under the link, whose shape paints the accent.
                $structure('decoration', 'section', 'container', 'div', ['size' => ['base' => ['absolute' => true] + $box(0, 0, 390, 300)]]),
                $structure('blob', 'decoration', 'shape', 'div', ['size' => ['base' => $box(0, 0, 390, 300)], 'paint' => ['base' => $paint(['type' => 'solid', 'hex' => $accent, 'opacity' => 1.0])]]),
                $structure('more', 'section', 'container', 'div', ['href' => 'link', 'size' => ['base' => $box(16, 16, 120, 40)]]),
            ], null, 'id');
            $nodes = Keyboard::apply($vocabulary->registry(), array_map(static fn (array $node): array => $translated("tag:{$node['tag']}", []), $byId), $byId);
            $issues = new Issues();
            Keyboard::grounds($vocabulary, $nodes, $byId, $issues);

            expect(array_column($issues->all(), 'code'))->not->toContain('contract.ground')
                ->and($nodes['more']['focusRing'])->toBe('outside');
        });
    });
});

describe('declarations (Declarations)', function () {
    it('looks the foundations up as the file binds them', function () {
        $declarations = new Declarations(fl_fg_foundations());

        expect($declarations->color('V:ink')['slug'])->toBe('black-ink')
            ->and($declarations->color(null))->toBeNull()
            ->and($declarations->textStyle('Typography/Headings/Heading 1')['size'])->toBe('heading-h1')
            ->and($declarations->size('heading-h1')['values'])->toBe(['base' => 36, 'lg' => 56])
            ->and($declarations->spacing('V:s24')['px'])->toBe(24)
            ->and($declarations->number('V:r8')['px'])->toBe(8)
            ->and($declarations->number('V:s24')['px'])->toBe(24)
            ->and($declarations->spacing('V:r8'))->toBeNull()
            ->and($declarations->modeBreakpoint(['C:type' => 'm']))->toBe('base')
            ->and($declarations->modeBreakpoint(null))->toBe('lg')
            ->and(Declarations::cite('C4', 'S2', 'Bind it.'))->toBe(['rule' => 'C4', 'step' => 'S2', 'fix' => 'Bind it.']);
    });
});

describe('boxes (Box)', function () {
    it('calls a box outside another when it passes an edge by more than a pixel', function () {
        $frame = ['x' => 0.0, 'y' => 0.0, 'w' => 100.0, 'h' => 50.0];

        expect(Box::outside(['x' => -0.9, 'y' => 0.0, 'w' => 101.8, 'h' => 50.9], $frame))->toBeFalse()
            ->and(Box::outside(['x' => -1.1, 'y' => 0.0, 'w' => 10.0, 'h' => 10.0], $frame))->toBeTrue()
            ->and(Box::outside(['x' => 50.0, 'y' => 45.0, 'w' => 10.0, 'h' => 6.5], $frame))->toBeTrue();
    });

    it('measures how far each edge of a box lies inside another\'s, negative past it', function () {
        expect(Box::gaps(['x' => 8.0, 'y' => 0.0, 'w' => 100.0, 'h' => 40.0], ['x' => 0.0, 'y' => 0.0, 'w' => 390.0, 'h' => 30.0]))->toBe([0.0, 282.0, -10.0, 8.0]);
    });

    it('calls a box past a rounded corner when it reaches into the corner\'s cut, unless it is rounded as much there', function () {
        $frame = ['x' => 0.0, 'y' => 0.0, 'w' => 100.0, 'h' => 50.0];
        $round = [16.0, 16.0, 16.0, 16.0];
        $top = ['x' => 0.0, 'y' => 0.0, 'w' => 100.0, 'h' => 20.0];

        expect(Box::pastCorner($top, $frame, $round))->toBeTrue()
            ->and(Box::pastCorner($top, $frame, [0.0, 0.0, 16.0, 16.0]))->toBeFalse()
            ->and(Box::pastCorner($top, $frame, $round, [16.0, 16.0, 0.0, 0.0]))->toBeFalse()
            ->and(Box::pastCorner($top, $frame, $round, [8.0, 8.0, 0.0, 0.0]))->toBeTrue()
            ->and(Box::pastCorner(['x' => 0.0, 'y' => 34.0, 'w' => 10.0, 'h' => 16.0], $frame, $round))->toBeTrue()
            ->and(Box::pastCorner(['x' => 16.0, 'y' => 0.0, 'w' => 68.0, 'h' => 50.0], $frame, $round))->toBeFalse()
            ->and(Box::pastCorner(['x' => 4.0, 'y' => 4.0, 'w' => 92.0, 'h' => 42.0], $frame, $round))->toBeFalse()
            ->and(Box::pastCorner($top, $frame, [0.5, 0.5, 0.5, 0.5]))->toBeFalse()
            ->and(Box::pastCorner($top, $frame, $round, [], [2, 3]))->toBeFalse()
            ->and(Box::pastCorner($top, $frame, $round, [], [1]))->toBeTrue();
    });
});

describe('numbers (Numbers)', function () {
    it('writes a number with its decimals and no trailing zeros', function () {
        expect(Numbers::format(16.0))->toBe('16')
            ->and(Numbers::format(1.5))->toBe('1.5')
            ->and(Numbers::format(0.256))->toBe('0.26')
            ->and(Numbers::format(0.7216, 3))->toBe('0.722')
            ->and(Numbers::format(100.0))->toBe('100')
            ->and(Numbers::format(-0.001))->toBe('0');
    });
});

describe('placement (Placement, P15)', function () {
    // Pre:  $more overrides a structure node
    // Post: returns a structure node of the role and versions placement reads
    function fl_tp_node(array $more): array
    {
        return $more + ['id' => 'n', 'parent' => 'root', 'role' => 'container', 'tag' => 'div', 'children' => [], 'size' => ['base' => ['box' => ['x' => 0, 'y' => 0, 'w' => 100, 'h' => 50]], 'md' => ['box' => ['x' => 0, 'y' => 0, 'w' => 100, 'h' => 50]]]];
    }

    it('places a positioned layer by its constraints at each version, a covering image at its size, as the registry\'s values', function () {
        $corner = ['h' => 'end', 'v' => 'start', 'inset' => [8.0, 12.0, 0.0, 0.0], 'fill' => false];
        $centre = ['h' => 'center', 'v' => 'scale', 'inset' => [10.0, 0.0, 30.0, 0.0], 'fill' => false];
        [$values, $decisions] = Placement::of(fl_tp_node(['position' => ['base' => $corner, 'md' => $centre]]), []);
        [$covers] = Placement::of(fl_tp_node(['role' => 'image', 'position' => ['base' => ['h' => 'stretch', 'v' => 'stretch', 'inset' => [0, 0, 0, 0], 'fill' => true]]]), []);

        expect($values['base'])->toBe(['position' => 'absolute', 'top' => '8px', 'right' => '12px'])
            ->and($values['md'])->toBe(['position' => 'absolute', 'top' => '11.11%', 'bottom' => '33.33%', 'left' => '1/2', 'translateX' => '-1/2'])
            ->and(array_unique(array_column($decisions, 'rule')))->toBe(['layout.position', 'layout.constraints'])
            ->and($covers['base'])->toBe(['position' => 'absolute', 'insetAll' => '0', 'imageWidth' => 'full', 'imageHeight' => 'full']);
    });

    it('reports a Center constraint that Figma draws off its parent\'s centre past the slack, and centres it all the same', function () {
        $issues = new Issues();
        $off = ['h' => 'center', 'v' => 'center', 'inset' => [10.0, 20.0, 10.0, 0.0], 'fill' => false];
        $near = ['h' => 'center', 'v' => 'center', 'inset' => [10.0, 1.5, 10.0, 0.0], 'fill' => false];
        [$values] = Placement::of(fl_tp_node(['label' => 'Badge', 'position' => ['base' => $off, 'md' => $near]]), [], $issues);
        $warned = array_values(array_filter($issues->all(), static fn (array $i): bool => $i['code'] === 'translate.place.center'));

        expect($values['base'])->toMatchArray(['left' => '1/2', 'translateX' => '-1/2', 'top' => '1/2', 'translateY' => '-1/2'])
            ->and(array_column($warned, 'data'))->toBe([['breakpoint' => 'base', 'axis' => 'h', 'offset' => -10.0]])
            ->and($warned[0]['node'])->toBe('n')
            ->and($warned[0]['severity'])->toBe('warning')
            ->and($warned[0]['message'])->toBe('“Badge” is centred horizontally by its constraint, yet Figma draws it 10 px off its parent\'s centre at base: it renders exactly centred.');
    });

    it('makes a box relative that a positioned layer sits in or paints after, and its own stacking context with background media', function () {
        $byId = [
            'root' => fl_tp_node(['id' => 'root', 'parent' => null, 'children' => ['layer', 'after']]),
            'layer' => fl_tp_node(['id' => 'layer', 'position' => ['base' => ['h' => 'start', 'v' => 'start', 'inset' => [0, 0, 0, 0], 'fill' => false]]]),
            'after' => fl_tp_node(['id' => 'after']),
        ];
        $media = fl_tp_node(['paint' => ['base' => ['fills' => [['type' => 'image', 'scaleMode' => 'FILL']]]]]);

        expect(Placement::of($byId['root'], $byId)[0]['base'])->toBe(['position' => 'relative'])
            ->and(Placement::of($byId['after'], $byId)[0]['base'])->toBe(['position' => 'relative'])
            ->and(Placement::of($media, [])[0]['md'])->toBe(['position' => 'relative', 'isolation' => 'isolate'])
            ->and(Placement::of(fl_tp_node(['video' => ['mode' => 'loop']] + $media), [])[0]['base'])->toBe(['position' => 'relative'])
            ->and(Placement::of(fl_tp_node([]), [])[0])->toBe([]);
    });

    it('mirrors a layer at each version Figma mirrors it, and clips the root below only when nothing passes it', function () {
        $root = fl_tp_node(['id' => 'root', 'parent' => null, 'children' => ['inside']]);
        $inside = fl_tp_node(['id' => 'inside', 'size' => ['base' => ['box' => ['x' => 10, 'y' => 10, 'w' => 20, 'h' => 20]]]]);
        $past = fl_tp_node(['id' => 'past', 'size' => ['base' => ['box' => ['x' => 10, 'y' => 40, 'w' => 20, 'h' => 30]]]]);

        expect(Placement::flips(fl_tp_node(['flip' => ['base' => ['x' => false, 'y' => true], 'md' => ['x' => true, 'y' => false]]])))->toBe(['base' => ['scaleY' => 'mirrored'], 'md' => ['scaleX' => 'mirrored']])
            ->and(Placement::flips(fl_tp_node([])))->toBe([])
            ->and(Placement::clips($root, ['root' => $root, 'inside' => $inside]))->toBeTrue()
            ->and(Placement::clips($root, ['root' => $root, 'past' => $past]))->toBeFalse()
            ->and(Placement::clips($inside, ['inside' => $inside]))->toBeFalse();
    });
});

describe('style variants\' presets (StylePresets)', function () {
    it('stops a style variant whose preset handle is longer than a preset handle may be (translate.preset.handle)', function () {
        $empty = ['nodes' => [], 'versions' => [], 'issues' => []];
        $variant = static fn (string $handle): array => ['handle' => $handle, 'name' => 'Long', 'properties' => []];
        $long = StylePresets::preset($empty, $empty, $variant(str_repeat('a', 65)), $empty, $empty)['issues'];

        expect(array_column($long, 'code'))->toBe(['translate.preset.handle'])
            ->and($long[0]['severity'])->toBe('error')
            ->and($long[0]['message'])->toBe('The preset of the style variant “Long” would be the handle “' . str_repeat('a', 65) . '”, 65 characters, more than the 64 a preset handle takes: give its options shorter names in Figma.')
            ->and(StylePresets::preset($empty, $empty, $variant(str_repeat('a', 64)), $empty, $empty)['issues'])->toBe([]);
    });

    it('styles every node of the default translation, the parts Translate adds included, and hides what the variant lacks', function () {
        $styled = static fn (array $style): array => ['profile' => 'p', 'style' => $style, 'ref' => null, 'controls' => [], 'decisions' => []];
        $default = ['nodes' => [['id' => 'menu', 'label' => 'Menu'], ['id' => 'badge', 'label' => 'Badge']], 'versions' => []];
        $defaultStyles = ['nodes' => ['menu' => $styled([]), 'menu.drawing' => $styled(['containerDisplay' => 'block']), 'menu.openDrawing' => $styled(['containerDisplay' => 'none']), 'badge' => $styled([]), 'badge.background' => $styled([])], 'issues' => []];
        $variant = ['nodes' => [['id' => 'menu', 'label' => 'Menu']], 'versions' => []];
        $variantStyles = ['nodes' => ['menu' => $styled(['textColor' => 'white']), 'menu.drawing' => $styled(['containerDisplay' => 'block']), 'menu.openDrawing' => $styled(['containerDisplay' => 'none'])], 'issues' => []];
        $preset = StylePresets::preset($default, $defaultStyles, ['handle' => 'bar', 'name' => 'Bar', 'properties' => []], $variant, $variantStyles);

        // A menu toggle's open drawing stays hidden until it opens: without its node, a variant's toggle drew both.
        expect(array_keys($preset['preset']['nodes']))->toBe(['menu', 'menu.drawing', 'menu.openDrawing', 'badge', 'badge.background'])
            ->and($preset['preset']['nodes']['menu.openDrawing']['style'])->toBe(['containerDisplay' => 'none'])
            ->and($preset['preset']['nodes']['badge']['style'])->toBe(['visibility' => 'hidden'])
            ->and($preset['preset']['nodes']['badge.background']['style'])->toBe(['visibility' => 'hidden'])
            ->and(array_column($preset['issues'], 'node'))->toBe(['badge']);
    });
});
