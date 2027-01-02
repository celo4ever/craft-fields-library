<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once dirname(__DIR__) . '/Render/support.php';

// The even item looks (docs/specs/TIMELINE.md): a list item's own look on even positions (even, :nth-child(even)) and the
// look of what an even item holds (inEven, group-even/item:), so a list alternates its items, such as a timeline's two
// sides. The item takes even, as it takes first and last; a node inside an item takes inEven, as it takes the item hover.

const FL_EV_GROUPS = [
    'paddingAll', 'paddingY', 'paddingX', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
    'marginAll', 'marginY', 'marginX', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft',
    'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
    'flexDirection', 'justifyContent', 'alignItems', 'alignSelf', 'order', 'colStart', 'textAlign',
    'insetAll', 'insetY', 'insetX', 'top', 'right', 'bottom', 'left', 'translateX',
];

// Pre:  none
// Post: returns a demo list: a root holding an ol of li items, each holding a marker
function fl_ev_demo(): celo4ever\fieldslibrary\manifest\ComponentDefinition
{
    return (new ManifestLoader())->fromArray(fl_mf_with_nodes([
        ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
            ['id' => 'list', 'label' => 'List', 'tag' => 'ol', 'profile' => 'tag:div', 'children' => [
                ['id' => 'item', 'label' => 'Item', 'tag' => 'li', 'profile' => 'tag:div', 'item' => true, 'children' => [
                    ['id' => 'marker', 'label' => 'Marker', 'tag' => 'span'],
                ]],
            ]],
        ]],
    ]), RenderHarness::registry());
}

// Pre:  $settings are fl_ev_demo()'s settings
// Post: returns the paths of the validator's errors
function fl_ev_errors(array $settings): array
{
    return array_column(SettingsValidator::validate(fl_ev_demo(), 'default', $settings, RenderHarness::registry())->errors(), 'path');
}

it('are an item\'s even position and the even item around a node, on the groups that lay a list out', function () {
    $registry = RenderHarness::registry();
    $prefixes = array_column($registry->toArray()['states'], 'prefix', 'key');
    $taking = array_keys(array_filter($registry->toArray()['groups'], static fn (array $group): bool => in_array('even', $group['states'], true)));
    $inside = array_keys(array_filter($registry->toArray()['groups'], static fn (array $group): bool => in_array('inEven', $group['states'], true)));

    expect($prefixes['even'])->toBe('even:')
        ->and($prefixes['inEven'])->toBe('group-even/item:')
        ->and(Registry::POSITION_STATES)->toBe(['first', 'last', 'oddLast', 'notFirst', 'even'])
        ->and(Registry::ITEM_STATES)->toBe(['itemHover', 'itemFocus', 'inEven'])
        ->and($taking)->toEqualCanonicalizing(FL_EV_GROUPS)
        ->and($inside)->toEqualCanonicalizing(FL_EV_GROUPS);
});

it('compiles an even item\'s look and an even item\'s inside per breakpoint', function () {
    $compiler = new Compiler(RenderHarness::registry());

    expect(Compiler::splitTokens($compiler->compileNode(['style' => ['marginLeft' => ['md:even' => 'auto'], 'textAlign' => ['md' => 'right', 'md:even' => 'left']]])))->toBe(['md:text-right', 'md:even:text-left', 'md:even:ml-auto'])
        ->and(Compiler::splitTokens($compiler->compileNode(['style' => ['left' => ['md:inEven' => '0'], 'right' => ['md:inEven' => 'auto']]])))->toContain('md:group-even/item:left-0', 'md:group-even/item:right-auto');
});

it('lets an item take the even look and a node inside an item the even item\'s, and no other', function () {
    $even = ['textAlign' => ['base' => 'right', 'even' => 'left']];
    $inside = ['left' => ['inEven' => '0']];

    expect(fl_ev_errors(['nodes' => ['item' => ['style' => $even], 'marker' => ['style' => $inside]]]))->toBe([])
        ->and(fl_ev_errors(['nodes' => ['list' => ['style' => $even]]]))->toBe(['nodes.list.style.textAlign.even'])
        ->and(fl_ev_errors(['nodes' => ['marker' => ['style' => $even]]]))->toBe(['nodes.marker.style.textAlign.even'])
        ->and(fl_ev_errors(['nodes' => ['item' => ['style' => $inside]]]))->toBe(['nodes.item.style.left.inEven'])
        ->and(fl_ev_errors(['nodes' => ['list' => ['style' => $inside]]]))->toBe(['nodes.list.style.left.inEven']);
});

it('makes the item a named group only where a node inside it uses the even item\'s look', function () {
    $classes = static fn (array $settings): array => Compiler::splitTokens((new NodeClasses(fl_ev_demo(), 'default', $settings, new Compiler(RenderHarness::registry()), new StyleRefs(RenderHarness::library(), ShippedPresetSource::shipped()), [], false))->get('item'));
    $group = RenderHarness::registry()->system()['itemGroup'];

    expect($classes(['nodes' => ['marker' => ['style' => ['left' => ['md:inEven' => '0']]]]]))->toContain($group)
        ->and($classes(['nodes' => ['item' => ['style' => ['textAlign' => ['even' => 'left']]]]]))->not->toContain($group);
});
