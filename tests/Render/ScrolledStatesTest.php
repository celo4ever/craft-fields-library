<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once __DIR__ . '/support.php';

// The look inside a scrolled header (docs/guide/presets/editor.md, A nav that scrolls): the runtime marks a nav
// data-fl-scrolled once the page has scrolled, which its own Scrolled look styles, and its children's Inside a scrolled
// header (inScrolled), such as a bar inside it that turns solid. Who may use it is the manifest's: a node inside one its
// editor.states names for scrolled, the library's nav and every imported header alike.

// Pre:  $states is a demo component's editor.states (fl_mf_manifest(): a div 'root' holding a p 'text'); $settings its
//       settings
// Post: returns the paths of the validator's errors
function fl_sc_errors(array $states, array $settings): array
{
    $demo = (new ManifestLoader())->fromArray(fl_mf_manifest(['category' => 'globals', 'editor' => ['states' => $states]]), RenderHarness::registry());

    return array_column(SettingsValidator::validate($demo, 'default', $settings, RenderHarness::registry())->errors(), 'path');
}

describe('the look inside a scrolled header', function () {
    it('is the runtime\'s data-fl-scrolled around the node, on every group that takes the Scrolled look', function () {
        $registry = RenderHarness::registry();
        $prefixes = array_column($registry->toArray()['states'], 'prefix', 'key');

        expect($prefixes['inScrolled'])->toBe('in-data-fl-scrolled:')
            ->and(Registry::IN_SCROLLED)->toBe('inScrolled');
        foreach ($registry->order() as $group) {
            $states = $registry->group($group)['states'];
            expect(in_array('inScrolled', $states, true))->toBe(in_array('scrolled', $states, true), $group);
        }
    });

    it('compiles a value inside a scrolled header per breakpoint', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => ['bgColor' => ['base' => 'transparent', 'inScrolled' => 'white', 'lg:inScrolled' => 'black']]]);

        expect(Compiler::splitTokens($classes))->toBe(['bg-transparent', 'in-data-fl-scrolled:bg-white', 'lg:in-data-fl-scrolled:bg-black']);
    });

    it('lets a node inside one the runtime marks scrolled take it, and no other', function () {
        $inside = ['bgColor' => ['base' => 'transparent', 'inScrolled' => 'white']];

        expect(fl_sc_errors(['scrolled' => ['root']], ['nodes' => ['text' => ['style' => $inside]]]))->toBe([])
            ->and(fl_sc_errors(['scrolled' => ['root']], ['nodes' => ['root' => ['style' => $inside]]]))->toBe(['nodes.root.style.bgColor.inScrolled'])
            ->and(fl_sc_errors([], ['nodes' => ['text' => ['style' => $inside]]]))->toBe(['nodes.text.style.bgColor.inScrolled']);
    });

    it('is taken inside the library\'s nav, whose root the runtime marks scrolled', function () {
        $settings = fl_mf_shipped_settings('nav', 'links-left');
        $settings['nodes']['link']['style']['opacity'] = ['base' => '100', 'inScrolled' => '90'];
        $nav = fl_mf_library()->get('nav');
        $errors = SettingsValidator::validate($nav, $nav->variantNames()[0], $settings, fl_mf_registry())->errors();

        expect(array_column($errors, 'path'))->toBe([]);
    });
});
