<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\css\CssVerifier;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once dirname(__DIR__) . '/Figma/support.php';

// The item hover (docs/specs/P10-ITEM-HOVER.md): a node's itemHover value applies while the pointer is on the
// item around it, a node the manifest marks 'item', which takes the named group group/item.

// Pre:  none
// Post: returns a demo module: a list of cards, each card an item holding a title and a nested panel
function fl_ih_demo(): \celo4ever\fieldslibrary\manifest\ComponentDefinition
{
    return (new ManifestLoader())->fromArray(fl_mf_with_nodes([
        ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
            ['id' => 'heading', 'label' => 'Heading', 'tag' => 'h2'],
            ['id' => 'card', 'label' => 'Card', 'tag' => 'div', 'item' => true, 'children' => [
                ['id' => 'title', 'label' => 'Title', 'tag' => 'p'],
                ['id' => 'panel', 'label' => 'Panel', 'tag' => 'div', 'children' => [
                    ['id' => 'body', 'label' => 'Body', 'tag' => 'p'],
                ]],
            ]],
        ]],
    ]), RenderHarness::registry());
}

// Pre:  $nodes are the demo's node settings
// Post: returns its NodeClasses in site mode
function fl_ih_classes(array $nodes): NodeClasses
{
    $registry = RenderHarness::registry();

    return new NodeClasses(fl_ih_demo(), 'default', ['nodes' => $nodes], new Compiler($registry), new StyleRefs(RenderHarness::library(), ShippedPresetSource::shipped()), [], false);
}

describe('item hover (P10)', function () {
    it('gives the item the item group when a node inside it uses the item hover, and only then', function () {
        $c = fl_ih_classes(['body' => ['style' => ['textColor' => ['base' => 'black', 'lg:itemHover' => 'white']]]]);
        $plain = fl_ih_classes(['body' => ['style' => ['textColor' => ['base' => 'black', 'hover' => 'white']]]]);

        expect(Compiler::splitTokens($c->get('card')))->toContain('group/item')
            ->and(Compiler::splitTokens($c->get('body')))->toBe(['text-black', 'lg:group-hover/item:text-white'])
            ->and(Compiler::splitTokens($c->get('root')))->not->toContain('group/item')->not->toContain('group/fl')
            ->and(Compiler::splitTokens($plain->get('card')))->not->toContain('group/item');
    });

    it('gives the item its group for an item hover set as an Advanced class too', function () {
        $c = fl_ih_classes(['title' => ['extra' => 'group-hover/item:opacity-60']]);

        expect(Compiler::splitTokens($c->get('card')))->toContain('group/item');
    });

    it('gives the item its group when its only item hover is a styled node\'s stateRefs preset', function () {
        $primary = '427378fc-e682-4fdc-9d80-7f551f488c8e';
        $secondary = '37497ec2-6f0e-43d0-b78e-70eadd088944';
        $registry = RenderHarness::registry();
        $definition = (new ManifestLoader())->fromArray(fl_mf_with_nodes([
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
                ['id' => 'card', 'label' => 'Card', 'tag' => 'div', 'item' => true, 'children' => [
                    ['use' => 'button', 'id' => 'button', 'label' => 'Button'],
                ]],
            ]],
        ]), $registry);
        $classes = static fn (array $button): NodeClasses => new NodeClasses($definition, 'default', ['nodes' => ['button' => $button]], new Compiler($registry), new StyleRefs(RenderHarness::library(), ShippedPresetSource::shipped()), [], false);
        $c = $classes(['ref' => $primary, 'stateRefs' => ['lg:itemHover' => $secondary]]);
        $plain = $classes(['ref' => $primary]);

        expect(Compiler::splitTokens($c->get('card')))->toContain('group/item')
            ->and(Compiler::splitTokens($c->get('button')))->toContain('lg:group-hover/item:text-[var(--fl-ink-accent)]')
            ->and(Compiler::splitTokens($c->get('root')))->not->toContain('group/item')->not->toContain('group/fl')
            ->and(Compiler::splitTokens($plain->get('card')))->not->toContain('group/item');
    });

    it('lets only a node inside an item use it: not the item itself, not a node outside', function () {
        $codes = static fn (string $node): array => array_column(SettingsValidator::validate(fl_ih_demo(), 'default', ['nodes' => [$node => ['style' => ['textColor' => ['itemHover' => 'white']]]]], RenderHarness::registry())->errors(), 'code');

        expect($codes('body'))->toBe([])
            ->and($codes('title'))->toBe([])
            ->and($codes('card'))->toBe(['state_not_allowed'])
            ->and($codes('heading'))->toBe(['state_not_allowed'])
            ->and(fl_ih_demo()->itemOf('default', 'body'))->toBe('card')
            ->and(fl_ih_demo()->itemOf('default', 'card'))->toBeNull();
    });

    it('drops a styled node\'s own appearance in every state, and takes another preset\'s look while its container is hovered', function () {
        $compiler = new Compiler(RenderHarness::registry());
        $presets = ['dark' => ['style' => ['bgColor' => ['base' => 'black', 'hover' => 'neutral-800'], 'textColor' => 'white', 'paddingX' => '6']], 'light' => ['style' => ['bgColor' => 'white', 'textColor' => 'black', 'paddingX' => '6']]];
        $resolve = static fn (string $uid): ?array => $presets[$uid] ?? null;
        $node = ['ref' => 'dark', 'stateRefs' => ['lg:itemHover' => 'light'], 'style' => ['bgColor' => ['itemHover' => 'neutral-100'], 'marginTop' => '4']];

        // Light's appearance under the state's prefix, its base background also under Dark's own hover state.
        expect(Compiler::splitTokens($compiler->compileNode($node, $resolve)))->toBe([
            'text-white', 'bg-black', 'hover:bg-[var(--fl-neutral-800)]', 'px-6',
            'lg:group-hover/item:text-black', 'lg:group-hover/item:bg-white', 'lg:group-hover/item:hover:bg-white',
            'mt-4',
        ])
            ->and(Compiler::splitTokens($compiler->compileNode(['stateRefs' => ['itemHover' => 'light']], $resolve)))->toBe([]);
    });

    it('validates stateRefs: container states only, on a styled node, the item hover inside an item, in canonical order', function () {
        $registry = RenderHarness::registry();
        $definition = (new ManifestLoader())->fromArray(fl_mf_with_nodes([
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
                ['use' => 'button', 'id' => 'outside', 'label' => 'Outside'],
                ['id' => 'card', 'label' => 'Card', 'tag' => 'div', 'item' => true, 'children' => [
                    ['use' => 'button', 'id' => 'button', 'label' => 'Button'],
                    ['id' => 'title', 'label' => 'Title', 'tag' => 'p'],
                ]],
            ]],
        ]), $registry);
        $outcome = static fn (string $node, array $stateRefs) => SettingsValidator::validate($definition, 'default', ['nodes' => [$node => ['stateRefs' => $stateRefs]]], $registry);
        $codes = static fn (string $node, array $stateRefs): array => array_column($outcome($node, $stateRefs)->errors(), 'code');
        $uid = '0b8d5a3e-6a3f-4c4a-9d6e-2f7a1b3c4d5e';

        expect($codes('button', ['lg:itemHover' => $uid, 'groupHover' => $uid]))->toBe([])
            ->and(array_keys($outcome('button', ['lg:itemHover' => $uid, 'groupHover' => $uid])->normalized()['nodes']['button']['stateRefs']))->toBe(['groupHover', 'lg:itemHover'])
            ->and($codes('button', ['hover' => $uid]))->toBe(['unknown_key'])
            ->and($codes('outside', ['itemHover' => $uid]))->toBe(['state_not_allowed'])
            ->and($codes('title', ['itemHover' => $uid]))->toBe(['ref_not_allowed']);
    });

    it('writes the item hover under group-hover/item:, and takes the item group for a marker', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => ['textColor' => ['base' => 'black', 'itemHover' => 'white', 'lg:itemHover' => 'neutral-50']]]);

        expect($classes)->toBe('text-black group-hover/item:text-white lg:group-hover/item:text-[var(--fl-neutral-50)]')
            ->and(CssVerifier::isMarker('group/item'))->toBeTrue()
            ->and(RenderHarness::registry()->system()['itemGroup'])->toBe('group/item');
    });
});

// The item focus, the item hover's keyboard twin (the motion standard: a group's hover has its focus within the
// group): a node's itemFocus value applies while the item around it, or anything inside it, has the keyboard focus.
describe('item focus', function () {
    it('writes it under group-fl-focus-visible-within/item:, and gives the item its group when it is the only item state used', function () {
        $c = fl_ih_classes(['body' => ['style' => ['opacity' => ['base' => '100', 'itemFocus' => '60']]]]);

        expect(Compiler::splitTokens($c->get('body')))->toBe(['opacity-100', 'group-fl-focus-visible-within/item:opacity-60'])
            ->and(Compiler::splitTokens($c->get('card')))->toContain('group/item')
            ->and(Compiler::splitTokens($c->get('root')))->not->toContain('group/item');
    });

    // Tailwind writes a rule for the class only where the site's CSS declares the plugin's variant (resources/css/variants.css,
    // through _fl-sources.css; the editor's bridge.test.ts compiles both), and css/verify lists a class with no rule.
    it('has a rule only in a site CSS that declares the plugin\'s variant, and css/verify lists it otherwise', function () {
        $token = 'group-fl-focus-visible-within/item:opacity-60';
        $declared = ':is(:where(.group\/item):is(:focus-visible, :has(:focus-visible)) .group-fl-focus-visible-within\/item\:opacity-60) { opacity: 60%; }';

        expect((new CssVerifier('.opacity-100 { opacity: 100%; }'))->verify([$token])['missing'])->toBe([$token])
            ->and((new CssVerifier($declared))->verify([$token])['missing'])->toBe([]);
    });

    it('lets only a node inside an item use it, as the item hover', function () {
        $codes = static fn (string $node): array => array_column(SettingsValidator::validate(fl_ih_demo(), 'default', ['nodes' => [$node => ['style' => ['textColor' => ['itemFocus' => 'white']]]]], RenderHarness::registry())->errors(), 'code');

        expect($codes('body'))->toBe([])
            ->and($codes('card'))->toBe(['state_not_allowed'])
            ->and($codes('heading'))->toBe(['state_not_allowed']);
    });

    it('lets a styled node take another style preset on its item\'s focus, as on its hover', function () {
        $registry = RenderHarness::registry();
        $definition = (new ManifestLoader())->fromArray(fl_mf_with_nodes([
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
                ['use' => 'button', 'id' => 'outside', 'label' => 'Outside'],
                ['id' => 'card', 'label' => 'Card', 'tag' => 'div', 'item' => true, 'children' => [
                    ['use' => 'button', 'id' => 'button', 'label' => 'Button'],
                ]],
            ]],
        ]), $registry);
        $codes = static fn (string $node, array $stateRefs): array => array_column(SettingsValidator::validate($definition, 'default', ['nodes' => [$node => ['stateRefs' => $stateRefs]]], $registry)->errors(), 'code');
        $uid = '0b8d5a3e-6a3f-4c4a-9d6e-2f7a1b3c4d5e';

        expect($codes('button', ['itemHover' => $uid, 'itemFocus' => $uid]))->toBe([])
            ->and($codes('outside', ['itemFocus' => $uid]))->toBe(['state_not_allowed']);
    });
});

// Another item hovered: a list item's look while the pointer is on another item of its list, such as the others dimming
// around the one pointed at. Its variant (resources/css/variants.css) reads the item's siblings that carry the same
// class, so pointing at a heading beside the items, or between them, changes none.
describe('another item hovered', function () {
    it('writes it under fl-sibling-hover:, on the opacity only, timed as a hover', function () {
        $registry = RenderHarness::registry();
        $c = fl_ih_classes(['card' => ['style' => ['opacity' => ['base' => '100', 'siblingHover' => '60']]]]);
        $takers = array_values(array_filter($registry->order(), static fn (string $group): bool => in_array('siblingHover', $registry->group($group)['states'], true)));

        expect(array_column($registry->toArray()['states'], 'prefix', 'key')['siblingHover'])->toBe('fl-sibling-hover:')
            ->and(Compiler::splitTokens($c->get('card')))->toContain('fl-sibling-hover:opacity-60')
            ->and($takers)->toBe(['opacity'])
            ->and(Registry::STATE_TIMING['siblingHover'])->toBe(Registry::STATE_TIMING['hover']);
    });

    it('lets only a list item take it', function () {
        $paths = static fn (string $node): array => array_column(SettingsValidator::validate(fl_ih_demo(), 'default', ['nodes' => [$node => ['style' => ['opacity' => ['base' => '100', 'siblingHover' => '60']]]]], RenderHarness::registry())->errors(), 'path');

        expect($paths('card'))->toBe([])
            ->and($paths('title'))->toBe(['nodes.title.style.opacity.siblingHover'])
            ->and($paths('heading'))->toBe(['nodes.heading.style.opacity.siblingHover']);
    });

    // An import's card is an item only when its Figma component has a hover variant (ItemHovers), so the state
    // reaches an imported list through that mark alone, as Build writes it into the package.
    it('lets an import\'s card take it where Build marked the card an item, and nothing else of the import', function () {
        $import = (new ManifestLoader())->load(fl_fg_fixture('ilumnia-services/expected/package/ilumnia-services'), RenderHarness::registry());
        $paths = static fn (string $node): array => array_column(SettingsValidator::validate($import, 'default', ['nodes' => [$node => ['style' => ['opacity' => ['base' => '100', 'siblingHover' => '60']]]]], RenderHarness::registry())->errors(), 'path');

        expect($paths('cardService'))->toBe([])
            ->and($paths('cards'))->toBe(['nodes.cards.style.opacity.siblingHover'])
            ->and($paths('overlay'))->toBe(['nodes.overlay.style.opacity.siblingHover']);
    });
});
