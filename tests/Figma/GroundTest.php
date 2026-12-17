<?php

use celo4ever\fieldslibrary\figma\Pipeline;

require_once __DIR__ . '/support.php';

// The ground (DESIGN-CONTRACT C22): a frame that paints its own fill declares the Brand's Background tone it reads as
// through its explicit mode of the file's «Ground» collection, which Translate decides as the group ground, and a layer
// bound to one of that collection's inks takes the ink token, which follows the tone in force. Before any browser, the
// plan warns where a keyboard ring, the ink-accent of the tone in force, reads under 3:1 on the solid colour under it
// (contract.ground). home-header is the case: its menu panel paints #10162b, where the page's ring reads 2.02:1.

// Pre:  $modes maps a layer name to the Ground mode id each of its layers sets, at the variants whose index is listed
//       (every variant when the list is null); $inks maps a layer name to the Ground ink its fills are bound to
// Post: returns home-header's plan with fl_fg_system()'s foundations and a Ground collection (Page, Tinted, Dark, Brand,
//       its inks ink-accent and ink-strong), its snapshot's layers given those modes and bindings
function fl_fgr_plan(array $modes = [], array $inks = []): array
{
    [$handle, $name, $system] = fl_fg_cases()['home-header'];
    $context = fl_fg_system($system);
    $figma = $context['figma'] + ['ground' => [
        'collection' => 'C:ground',
        'modes' => ['g:page' => 'page', 'g:tinted' => 'tinted', 'g:dark' => 'dark', 'g:brand' => 'brand'],
        'inks' => [
            ['slug' => 'ink-accent', 'name' => 'ink-accent', 'id' => 'V:ink-accent', 'hex' => '#0e12f1'],
            ['slug' => 'ink-strong', 'name' => 'ink-strong', 'id' => 'V:ink-strong', 'hex' => '#111827'],
        ],
    ]];
    $snapshot = fl_fg_snapshot('home-header');
    $walk = static function (array $node, int $variant) use (&$walk, $modes, $inks): array {
        $layer = (string) ($node['name'] ?? '');
        if (isset($modes[$layer]) && ($modes[$layer][1] === null || in_array($variant, $modes[$layer][1], true))) {
            $node['explicitVariableModes'] = ['C:ground' => $modes[$layer][0]];
        }
        if (isset($inks[$layer])) {
            foreach ($node['fills'] ?? [] as $i => $fill) {
                $node['fills'][$i]['boundVariables']['color'] = ['type' => 'VARIABLE_ALIAS', 'id' => $inks[$layer]];
            }
        }
        foreach ($node['children'] ?? [] as $i => $child) {
            $node['children'][$i] = $walk($child, $variant);
        }

        return $node;
    };
    foreach ($snapshot['variants'] as $i => $variant) {
        $snapshot['variants'][$i]['tree'] = $walk($variant['tree'], $i);
    }

    return (new Pipeline($context['vocabulary'], $context['mapping'], $figma))->run($snapshot, $handle, $name);
}

// Pre:  $plan is fl_fgr_plan()'s; $code an issue code
// Post: returns its translation's issues of that code
function fl_fgr_issues(array $plan, string $code): array
{
    return array_values(array_filter($plan['styles']['issues'], static fn (array $issue): bool => $issue['code'] === $code));
}

describe('the ground (DESIGN-CONTRACT C22)', function () {
    it('warns, before any browser, where the page\'s keyboard ring reads under 3:1 on the menu panel\'s fill', function () {
        $warnings = fl_fgr_issues(fl_fgr_plan(), 'contract.ground');

        expect($warnings)->toHaveCount(1)
            ->and($warnings[0]['severity'])->toBe('warning')
            ->and($warnings[0]['node'])->toBe('menuPanel')
            ->and($warnings[0]['message'])->toBe('C22 · S2: “Menu panel” paints #10162b, on which the keyboard ring (page\'s ink-accent, #0e12f1) reads 2.02:1, under 3:1. Set the «Ground» mode of “Menu panel” to the tone of its fill (Dark or Brand), in every version.')
            ->and($warnings[0]['data'])->toMatchArray(['colour' => '#10162b', 'ring' => '#0e12f1', 'tone' => 'page', 'ratio' => 2.02, 'focusables' => ['textLink2'], 'tones' => ['dark', 'brand'], 'rule' => 'C22', 'step' => 'S2']);
    });

    it('takes the Ground mode the panel declares as its tone, and then warns no more', function () {
        $plan = fl_fgr_plan(['Menu panel' => ['g:dark', null]]);
        $panel = $plan['styles']['nodes']['menuPanel'];

        expect($panel['style']['ground'])->toBe('dark')
            ->and(array_values(array_filter($panel['decisions'], static fn (array $d): bool => $d['group'] === 'ground')))->toBe([['breakpoint' => null, 'group' => 'ground', 'value' => 'dark', 'rule' => 'ground.mode', 'figma' => 'g:dark', 'measure' => null, 'delta' => null]])
            ->and(fl_fgr_issues($plan, 'contract.ground'))->toBe([])
            ->and(fl_fgr_issues($plan, 'translate.ground.versions'))->toBe([]);
    });

    it('still warns when the tone declared does not read: the tinted ring on the panel', function () {
        $warnings = fl_fgr_issues(fl_fgr_plan(['Menu panel' => ['g:tinted', null]]), 'contract.ground');

        expect($warnings)->toHaveCount(1)
            ->and($warnings[0]['data'])->toMatchArray(['tone' => 'tinted', 'tones' => ['dark', 'brand']]);
    });

    it('keeps the widest version\'s tone where the versions differ, and says so', function () {
        // The pill shows at every width; its Desktop variants set Dark, its Mobile ones none.
        $plan = fl_fgr_plan(['Pill' => ['g:dark', [0, 1, 6, 7]]]);
        $versions = fl_fgr_issues($plan, 'translate.ground.versions');

        expect($plan['styles']['nodes']['pill']['style']['ground'])->toBe('dark')
            ->and($versions)->toHaveCount(1)
            ->and($versions[0]['node'])->toBe('pill')
            ->and($versions[0]['message'])->toBe('“Pill” sets its Ground mode otherwise per version (base none, lg dark): a tone holds at every width, so it takes dark, its widest version\'s.')
            ->and($versions[0]['data'])->toBe(['tones' => ['base' => null, 'lg' => 'dark'], 'ground' => 'dark']);
    });

    it('translates a layer bound to a Ground ink to the ink token, with no warning that it paints another mode\'s value', function () {
        $plan = fl_fgr_plan(inks: ['Logo' => 'V:ink-strong']);
        $logo = $plan['styles']['nodes']['logo'];
        $modes = array_filter(fl_fgr_issues($plan, 'translate.color.mode'), static fn (array $issue): bool => $issue['node'] === 'logo');

        expect($logo['style']['textColor'])->toBe('ink-strong')
            ->and(array_column(array_filter($logo['decisions'], static fn (array $d): bool => $d['group'] === 'textColor'), 'rule'))->toContain('figma.variable')
            ->and($modes)->toBe([])
            ->and(fl_fgr_issues($plan, 'contract.token'))->toBe([]);
    });
});
