<?php

use celo4ever\fieldslibrary\models\Settings;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// The settings page's header and footer (Settings::$globals): its choices are the global components, each by its
// global set's name in Craft's Globals; the form's «None» is false; a slot names false or one of them.

describe('the header and footer choices', function () {
    it('are the global components by their global set\'s name, else their own, sorted by it', function () {
        $names = ['fl_global_nav' => 'Library · Header'];

        expect(Settings::choices(RenderHarness::library()->loadable(), static fn (string $set): ?string => $names[$set] ?? null))
            ->toBe(['footer' => 'Footer', 'nav' => 'Library · Header']);
    });
});

describe('the form', function () {
    it('gives «None» as false, each slot apart, and leaves anything else as it is', function () {
        expect(Settings::fromForm(['nav' => 'home-nav', 'footer' => '']))->toBe(['nav' => 'home-nav', 'footer' => false])
            ->and(Settings::fromForm(['nav' => '', 'footer' => 'footer']))->toBe(['nav' => false, 'footer' => 'footer'])
            ->and(Settings::fromForm('x'))->toBe('x');
    });
});

describe('a slot', function () {
    it('names false or a known global component', function () {
        $known = ['nav', 'footer', 'home-nav'];

        expect(Settings::unknownGlobals(['nav' => 'home-nav', 'footer' => false], $known))->toBe([])
            ->and(Settings::unknownGlobals(['nav' => 'gone-nav', 'footer' => 'footer'], $known))->toBe(['nav' => 'gone-nav'])
            ->and(Settings::unknownGlobals(['nav' => 'nav', 'footer' => 3], $known))->toBe(['footer' => '3'])
            ->and(Settings::unknownGlobals(['nav' => 'nav'], $known))->toBe(['footer' => ''])
            ->and(Settings::unknownGlobals('nav', $known))->toBe(['nav' => '', 'footer' => '']);
    });
});

describe('the site-wide popups', function () {
    it('show on every page unless the settings turn them off (docs/specs/POPUPS.md)', function () {
        expect((new Settings())->sitePopups)->toBeTrue()
            ->and((new Settings(['sitePopups' => false]))->sitePopups)->toBeFalse();
    });
});


it('keeps a locked setting\'s stored value when the settings page saves the other one', function () {
    $saved = ['sitePopups' => true];
    $locked = ['globals' => ['nav' => 'home-nav', 'footer' => 'home-footer']];

    expect(\celo4ever\fieldslibrary\BaseFields::keepLocked($saved, $locked))->toBe(['globals' => ['nav' => 'home-nav', 'footer' => 'home-footer'], 'sitePopups' => true])
        ->and(\celo4ever\fieldslibrary\BaseFields::keepLocked($saved, []))->toBe($saved);
});
