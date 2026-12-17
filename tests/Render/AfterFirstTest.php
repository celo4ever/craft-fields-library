<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/Manifest/support.php';

// A style for every item after the first (docs/specs/P10-ITEM-HOVER.md § After the first): a styled node the manifest
// marks item, repeated once per entry of a list (a CTA's buttons), takes another style preset under notFirst, so one
// button keeps the first style and the ones after it take the second.

// Pre:  none
// Post: returns a demo module: a row of buttons, each an item, and a button outside any list
function fl_af_demo(): \celo4ever\fieldslibrary\manifest\ComponentDefinition
{
    return (new ManifestLoader())->fromArray(fl_mf_with_nodes([
        ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
            ['use' => 'button', 'id' => 'single', 'label' => 'Single'],
            ['id' => 'row', 'label' => 'Row', 'tag' => 'div', 'children' => [
                ['use' => 'button', 'id' => 'button', 'label' => 'Button', 'item' => true],
            ]],
        ]],
    ]), RenderHarness::registry());
}

describe('after the first (notFirst)', function () {
    it('lets a styled item take a style preset after the first, and no other node', function () {
        $registry = RenderHarness::registry();
        $uid = '0b8d5a3e-6a3f-4c4a-9d6e-2f7a1b3c4d5e';
        $outcome = static fn (string $node, array $stateRefs) => SettingsValidator::validate(fl_af_demo(), 'default', ['nodes' => [$node => ['stateRefs' => $stateRefs]]], $registry);
        $codes = static fn (string $node, array $stateRefs): array => array_column($outcome($node, $stateRefs)->errors(), 'code');

        expect($codes('button', ['notFirst' => $uid, 'md:notFirst' => $uid]))->toBe([])
            ->and(array_keys($outcome('button', ['md:notFirst' => $uid, 'notFirst' => $uid])->normalized()['nodes']['button']['stateRefs']))->toBe(['notFirst', 'md:notFirst'])
            ->and($codes('single', ['notFirst' => $uid]))->toBe(['state_not_allowed'])
            ->and($codes('button', ['last' => $uid]))->toBe(['unknown_key']);
    });

    it('writes the second preset\'s look under not-first:, its own hover too, and adds no group to the list', function () {
        $compiler = new Compiler(RenderHarness::registry());
        $presets = ['primary' => ['style' => ['bgColor' => ['base' => 'black', 'hover' => 'neutral-800'], 'textColor' => 'white', 'paddingX' => '6']], 'secondary' => ['style' => ['bgColor' => 'white', 'textColor' => 'black']]];
        $resolve = static fn (string $uid): ?array => $presets[$uid] ?? null;

        expect(Compiler::splitTokens($compiler->compileNode(['ref' => 'primary', 'stateRefs' => ['notFirst' => 'secondary']], $resolve)))->toBe([
            'text-white', 'bg-black', 'hover:bg-[var(--fl-neutral-800)]', 'px-6',
            'not-first:text-black', 'not-first:bg-white', 'not-first:hover:bg-white',
        ]);

        $registry = RenderHarness::registry();
        $c = new NodeClasses(fl_af_demo(), 'default', ['nodes' => ['button' => ['ref' => '427378fc-e682-4fdc-9d80-7f551f488c8e', 'stateRefs' => ['notFirst' => '37497ec2-6f0e-43d0-b78e-70eadd088944']]]], new Compiler($registry), new StyleRefs(RenderHarness::library(), ShippedPresetSource::shipped()), [], false);

        expect(array_filter(Compiler::splitTokens($c->get('button')), static fn (string $t): bool => str_starts_with($t, 'not-first:')))->not->toBe([])
            ->and(Compiler::splitTokens($c->get('button')))->not->toContain('group/item')
            ->and(Compiler::splitTokens($c->get('row')))->not->toContain('group/item');
    });

    it("keeps over a picture the media ring the first style draws, on a button after the first whose style draws none there, by the mark's specificity", function () {
        $compiler = new Compiler(RenderHarness::registry());
        $ring = ['outlineColor' => ['focus' => 'ink-accent', 'mediaFocus' => 'black'], 'boxShadow' => ['mediaFocus' => '0px_0px_0px_2px_#ffffff']];
        $presets = [
            'primary' => ['style' => $ring],
            'secondary' => ['style' => ['outlineColor' => ['focus' => 'ink-accent']]],
            'secondary-media' => ['style' => $ring],
        ];
        $resolve = static fn (string $uid): ?array => $presets[$uid] ?? null;
        $tokens = static fn (string $second): array => Compiler::splitTokens($compiler->compileNode(['ref' => 'primary', 'stateRefs' => ['notFirst' => $second]], $resolve));
        $media = '[[data-fl-media][data-fl-media]_&]:focus-visible:';

        expect($tokens('secondary'))->toBe([
            'focus-visible:outline-[var(--fl-ink-accent)]', "{$media}outline-black", "{$media}shadow-[0px_0px_0px_2px_#ffffff]",
            'not-first:focus-visible:outline-[var(--fl-ink-accent)]',
        ])
            ->and($tokens('secondary-media'))->toContain("not-first:{$media}outline-black")
            ->and(array_column(RenderHarness::registry()->toArray()['states'], 'prefix', 'key')['mediaFocus'] ?? null)->toBe($media);
    });
});
