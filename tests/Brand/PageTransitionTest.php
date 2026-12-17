<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The Brand's page transitions (#369 1A, docs/specs/MOTION.md › Page transitions): one switch that makes the site's
// pages crossfade into each other where the browser offers cross-document View Transitions, at the Page duration and
// the Ease out curve. Off until a site turns it on, never under reduced motion, and only on the site's own pages.

// Pre:  $on is a posted pageTransition value, or null to post none
// Post: returns the validate() result of this site's Brand with it
function fl_pt_validate(mixed $on): array
{
    $h = BrandHarness::site();
    $posted = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);
    unset($posted['pageTransition']);

    return (new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001'))->validate(($on === null ? [] : ['pageTransition' => $on]) + $posted);
}

// Pre:  $on says whether the Brand turns the page transitions on
// Post: returns the default Brand with the switch set
function fl_pt_model(bool $on): array
{
    $model = BrandModel::defaults();
    $model['pageTransition'] = $on;

    return $model;
}

describe('the model', function () {
    it('starts off and stores the switch only when it is on', function () {
        expect(BrandModel::defaults()['pageTransition'])->toBeFalse()
            ->and(BrandModel::toConfig(fl_pt_model(false)))->not->toHaveKey('pageTransition')
            ->and(BrandModel::toConfig(fl_pt_model(true))['pageTransition'])->toBeTrue()
            ->and(BrandModel::fromConfig(BrandModel::toConfig(fl_pt_model(true))))->toBe(fl_pt_model(true))
            // A Brand stored before the switch reads it off, and only a stored true turns it on.
            ->and(BrandModel::fromConfig(BrandModel::toConfig(BrandHarness::siteModel()))['pageTransition'])->toBeFalse()
            ->and(BrandModel::fromConfig(['pageTransition' => 'yes'] + BrandModel::toConfig(BrandHarness::siteModel()))['pageTransition'])->toBeFalse();
    });

    it('takes true or false from a posted Brand, and none as off', function () {
        $bad = fl_pt_validate('on');

        expect(fl_pt_validate(true)['model']['pageTransition'])->toBeTrue()
            ->and(fl_pt_validate(false)['model']['pageTransition'])->toBeFalse()
            ->and(fl_pt_validate(null)['model']['pageTransition'])->toBeFalse()
            ->and(array_column($bad['errors'], 'path'))->toBe(['brand.pageTransition']);
    });

    it('says a file changes the page transitions', function () {
        expect(BrandFile::changes(fl_pt_model(false), fl_pt_model(true)))->toContain('Page transitions')
            ->and(BrandFile::changes(fl_pt_model(true), fl_pt_model(true)))->not->toContain('Page transitions');
    });
});

describe('the CSS', function () {
    it('writes the crossfade into the site build\'s CSS, last and only for a visitor who has not asked for reduced motion', function () {
        $css = BrandCss::build(fl_pt_model(true));
        $block = substr($css, (int) strpos($css, '/* page transitions:'));

        expect($block)->toStartWith("/* page transitions: a crossfade between the site's pages where the browser offers it (docs/specs/MOTION.md) */\n@media (prefers-reduced-motion: no-preference) {\n  @view-transition {\n    navigation: auto;\n  }")
            ->and($block)->toEndWith(BrandCss::PAGE_TRANSITION . "\n")
            ->and($block)->toContain('animation-duration: var(--fl-duration-page);')
            ->and($block)->toContain('animation-timing-function: var(--fl-ease-out);')
            ->and(substr_count($css, '@view-transition'))->toBe(1);
    });

    it('writes nothing while the switch is off, and never into the CSS of pages that are no site page', function () {
        $off = BrandCss::build(fl_pt_model(false));

        expect($off)->not->toContain('view-transition')
            ->and($off)->toBe(BrandCss::build(BrandModel::defaults()))
            ->and(BrandCss::rootCss(fl_pt_model(true)))->not->toContain('view-transition')
            ->and(BrandCss::rootCss(fl_pt_model(true)))->toBe(BrandCss::rootCss(fl_pt_model(false)));
    });

    it('keeps the editor\'s preview frame out of them, after the site\'s CSS', function () {
        $frame = (string) file_get_contents(dirname(__DIR__, 2) . '/src/templates/preview/frame.twig');
        $optOut = strpos($frame, '<style>@view-transition { navigation: none; }</style>');

        expect($optOut)->not->toBeFalse()
            ->and($optOut)->toBeGreaterThan((int) strpos($frame, "craft.vite.script('src/js/app.js')"));
    });
});
