<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once __DIR__ . '/support.php';

// The stuck look (docs/specs/STICKY.md): a sticky element carries the runtime hook data-fl-sticky, the runtime marks it
// data-fl-stuck while it sticks, and its values (stuck) and its children's (inStuck) style that, on the groups that take
// the nav's Scrolled look. Who may use them is the settings': stuck a node that sets position sticky, inStuck a node
// inside one.

// Pre:  $settings are a demo component's settings (fl_mf_manifest(): a div 'root' holding a p 'text')
// Post: returns the paths of the validator's errors
function fl_sk_errors(array $settings): array
{
    $demo = (new ManifestLoader())->fromArray(fl_mf_manifest(), RenderHarness::registry());

    return array_column(SettingsValidator::validate($demo, 'default', $settings, RenderHarness::registry())->errors(), 'path');
}

describe('the stuck states', function () {
    it('are the runtime\'s data-fl-stuck, on the element and inside it, on every group that takes the Scrolled look', function () {
        $registry = RenderHarness::registry();
        $prefixes = array_column($registry->toArray()['states'], 'prefix', 'key');

        expect($prefixes['stuck'])->toBe('data-fl-stuck:')
            ->and($prefixes['inStuck'])->toBe('in-data-fl-stuck:')
            ->and(Registry::STICKY_STATES)->toBe(['stuck', 'inStuck']);
        foreach ($registry->order() as $group) {
            $states = $registry->group($group)['states'];
            expect(in_array('stuck', $states, true) && in_array('inStuck', $states, true))->toBe(in_array('scrolled', $states, true), $group);
        }
    });

    it('compiles a stuck value and a value inside a stuck element per breakpoint', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => ['textColor' => ['base' => 'black', 'stuck' => 'white', 'md:inStuck' => 'black']]]);

        expect(Compiler::splitTokens($classes))->toBe(['text-black', 'data-fl-stuck:text-white', 'md:in-data-fl-stuck:text-black']);
    });

    it('lets a node that sets position sticky take stuck, and a node inside one take inStuck, and no other', function () {
        $stuck = ['textColor' => ['base' => 'black', 'stuck' => 'white']];
        $inside = ['textColor' => ['base' => 'black', 'inStuck' => 'white']];

        expect(fl_sk_errors(['nodes' => ['root' => ['style' => ['position' => 'sticky', 'top' => '0'] + $stuck]]]))->toBe([])
            ->and(fl_sk_errors(['nodes' => ['root' => ['style' => ['position' => ['lg' => 'sticky']] + $stuck]]]))->toBe([])
            ->and(fl_sk_errors(['nodes' => ['root' => ['style' => $stuck]]]))->toBe(['nodes.root.style.textColor.stuck'])
            ->and(fl_sk_errors(['nodes' => ['root' => ['style' => ['position' => 'sticky']], 'text' => ['style' => $inside]]]))->toBe([])
            ->and(fl_sk_errors(['nodes' => ['text' => ['style' => $inside]]]))->toBe(['nodes.text.style.textColor.inStuck'])
            ->and(fl_sk_errors(['nodes' => ['root' => ['style' => ['position' => 'sticky']], 'text' => ['style' => $stuck]]]))->toBe(['nodes.text.style.textColor.stuck']);
    });
});

describe('the sticky hook', function () {
    it('marks an element its preset makes sticky, at any breakpoint, on the site and in the preview', function () {
        $h = RenderHarness::make();
        // Links Left is the shipped nav that sticks to the top.
        $sticky = $h->presets->byHandle('nav', 'links-left');
        foreach (['site', 'preview'] as $mode) {
            $nav = fl_rd_dom((string) $h->engine->renderPreset('nav', $sticky, ['mode' => $mode]));
            expect($nav->query('//*[@data-fl-nav]')->item(0)?->hasAttribute('data-fl-sticky'))->toBeTrue($mode)
                ->and($nav->query('//*[@data-fl-sticky]')->length)->toBe(1);
        }
        $settings = ['nodes' => ['section' => ['style' => ['position' => ['lg' => 'sticky'], 'top' => 'header']]]];
        $cta = (string) $h->engine->renderPreset('cta', null, ['mode' => 'site', 'settings' => $settings]);

        expect(substr_count($cta, 'data-fl-sticky'))->toBe(1)
            ->and($cta)->toContain('lg:sticky')
            ->and($cta)->toContain('top-[var(--fl-header-offset,0px)]');
    });

    it('leaves an element that is never sticky unmarked', function () {
        expect((string) RenderHarness::make()->engine->renderPreset('hero', null, ['mode' => 'site']))->not->toContain('data-fl-sticky');
    });
});

describe('below the header', function () {
    it('is a top inset that reads the header\'s offset the runtime keeps, none without a header', function () {
        $top = array_column(RenderHarness::registry()->group('top')['values'], 'class', 'value');

        expect($top['header'])->toBe('top-[var(--fl-header-offset,0px)]');
    });
});
