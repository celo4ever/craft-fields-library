<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The active look of a tabs component (docs/figma/J6-TABS.md): the states active (data-active:) and activeTab
// (in-data-active:), which only a component whose manifest says editor.tabs may use.

// Pre:  $tabs is the manifest's editor.tabs, or null to leave it out
// Post: returns the definition of a demo module with a text node, loaded against the real registry
function fl_ts_demo(?bool $tabs): \celo4ever\fieldslibrary\manifest\ComponentDefinition
{
    return (new ManifestLoader())->fromArray(fl_mf_manifest($tabs === null ? [] : ['editor' => ['tabs' => $tabs]]), RenderHarness::registry());
}

describe('tabs states (J6)', function () {
    it('names the two states after the hover ones and gives them to every group that takes the hover', function () {
        $registry = RenderHarness::registry();

        expect(array_column($registry->toArray()['states'], 'prefix', 'key'))->toBe(['hover' => 'hover:', 'itemHover' => 'group-hover/item:', 'groupHover' => 'group-hover/fl:', 'styleHover' => 'group-hover/style:', 'siblingHover' => 'fl-sibling-hover:', 'active' => 'data-active:', 'activeTab' => 'in-data-active:', 'focus' => 'focus-visible:', 'itemFocus' => 'group-fl-focus-visible-within/item:', 'styleFocus' => 'group-focus-visible/style:', 'focusInside' => 'has-focus-visible:', 'fieldFocus' => 'group-focus-within/field:', 'optionFocus' => '[[data-fl-choice]:focus-visible+&,&_:focus-visible]:', 'mediaFocus' => '[[data-fl-media][data-fl-media]_&]:focus-visible:', 'invalid' => 'aria-[invalid=true]:', 'fieldInvalid' => 'group-has-[[aria-invalid=true]]/field:', 'disabled' => 'disabled:', 'pressed' => 'active:', 'first' => 'first:', 'last' => 'last:', 'oddLast' => 'odd:last:', 'notFirst' => 'not-first:', 'even' => 'even:', 'inEven' => 'group-even/item:', 'currentSlide' => 'in-aria-[current=true]:', 'expanded' => 'aria-expanded:', 'inExpanded' => 'in-aria-expanded:', 'closed' => 'not-data-fl-open:', 'starting' => 'motion-safe:starting:', 'paused' => 'data-fl-paused:', 'inPaused' => 'in-data-fl-paused:', 'scrolled' => 'data-fl-scrolled:', 'scrollHidden' => 'data-fl-scroll-hidden:', 'inScrolled' => 'in-data-fl-scrolled:', 'stuck' => 'data-fl-stuck:', 'inStuck' => 'in-data-fl-stuck:', 'ended' => 'data-fl-ended:', 'inEnded' => 'in-data-fl-ended:', 'current' => 'aria-[current=true]:', 'loop' => 'data-[fl-video=loop]:', 'backgroundVideo' => 'data-[fl-media=video]:']);
        foreach ($registry->order() as $group) {
            $states = $registry->group($group)['states'];
            expect(in_array('active', $states, true) && in_array('activeTab', $states, true))->toBe(in_array('hover', $states, true), $group);
        }
    });

    it('compiles the active look per breakpoint after the hover', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => ['textColor' => ['base' => 'black', 'hover' => 'white', 'active' => 'white', 'md:activeTab' => 'black']]]);

        expect(Compiler::splitTokens($classes))->toBe(['text-black', 'hover:text-white', 'data-active:text-white', 'md:in-data-active:text-black']);
    });

    it('lets only a tabs component use them, and reads editor.tabs as a boolean, false by default', function () {
        $settings = ['nodes' => ['text' => ['style' => ['textColor' => ['base' => 'black', 'active' => 'white', 'lg:activeTab' => 'black']]]]];
        $codes = static fn (?bool $tabs): array => array_column(SettingsValidator::validate(fl_ts_demo($tabs), 'default', $settings, RenderHarness::registry())->errors(), 'path');

        expect($codes(true))->toBe([])
            ->and($codes(false))->toBe(['nodes.text.style.textColor.active', 'nodes.text.style.textColor.lg:activeTab'])
            ->and(fl_ts_demo(null)->tabs())->toBeFalse()
            ->and(fl_ts_demo(true)->tabs())->toBeTrue()
            ->and(fl_mf_error_keys(fn () => (new ManifestLoader())->fromArray(fl_mf_manifest(['editor' => ['tabs' => 'yes']]), RenderHarness::registry())))->toBe(['editor.tabs invalid_type']);
    });
});
