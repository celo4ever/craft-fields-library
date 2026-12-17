<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandTiming;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The Brand's motion timing (the motion standard's §3 tokens, B5a): the durations and curves every transition and
// motion can follow, as the Brand's own settings. A site stores only the tokens it changed, so a better default the
// library ships reaches every site that kept it, and a Brand stored before them reads the defaults.

// The motion standard's tokens (its §3).
const FL_BT_DEFAULTS = ['fast' => 120, 'base' => 220, 'slow' => 450, 'page' => 300, 'easeOut' => 'cubic-bezier(0.22, 1, 0.36, 1)', 'easeInOut' => 'cubic-bezier(0.65, 0, 0.35, 1)', 'stagger' => 60, 'staggerSpan' => 400];

// Pre:  $timing is a posted timing map
// Post: returns the validate() result of this site's Brand with it
function fl_bt_validate(mixed $timing): array
{
    $h = BrandHarness::site();
    $posted = json_decode(json_encode($h->brand->current(), JSON_THROW_ON_ERROR), true);

    return (new BrandValidator($h->brand->current(), $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001'))->validate(['timing' => $timing] + $posted);
}

describe('the model', function () {
    it('starts at the motion standard\'s timing and stores only the tokens a site changed', function () {
        $changed = BrandModel::defaults();
        $changed['timing']['fast'] = 150;
        $changed['timing']['easeOut'] = 'cubic-bezier(0.2, 0.8, 0.2, 1)';

        expect(BrandModel::defaults()['timing'])->toBe(FL_BT_DEFAULTS)
            ->and(BrandTiming::DEFAULTS)->toBe(FL_BT_DEFAULTS)
            ->and(BrandModel::toConfig(BrandModel::defaults()))->not->toHaveKey('timing')
            // Key-sorted, as Project Config stores a map.
            ->and(BrandModel::toConfig($changed)['timing'])->toBe(['easeOut' => 'cubic-bezier(0.2, 0.8, 0.2, 1)', 'fast' => 150])
            ->and(BrandModel::fromConfig(BrandModel::toConfig($changed)))->toBe($changed)
            // A Brand stored before the timing reads the defaults.
            ->and(BrandModel::fromConfig(BrandModel::toConfig(BrandHarness::siteModel()))['timing'])->toBe(FL_BT_DEFAULTS)
            ->and(BrandTiming::read(['fast' => 'quick', 'slow' => 600, 'stagger' => -1]))->toBe(array_replace(FL_BT_DEFAULTS, ['slow' => 600]));
    });
});

describe('a posted timing', function () {
    it('takes a duration of 0 to 5000 ms and a curve that is a keyword or a cubic-bezier() of x in 0 to 1', function () {
        $ok = fl_bt_validate(['fast' => 0, 'base' => 220, 'slow' => 5000, 'page' => 250, 'easeOut' => 'ease-out', 'easeInOut' => 'cubic-bezier(0.65, 0, 0.35, 1)', 'stagger' => 60, 'staggerSpan' => 400]);
        $bad = fl_bt_validate(['fast' => -1, 'base' => 5001, 'slow' => '450', 'page' => 300.5, 'easeOut' => 'cubic-bezier(1.2, 0, 0.3, 1)', 'easeInOut' => 'bounce', 'stagger' => 2.5, 'staggerSpan' => null]);

        expect($ok['errors'])->toBe([])
            ->and($ok['model']['timing'])->toBe(['fast' => 0, 'base' => 220, 'slow' => 5000, 'page' => 250, 'easeOut' => 'ease-out', 'easeInOut' => 'cubic-bezier(0.65, 0, 0.35, 1)', 'stagger' => 60, 'staggerSpan' => 400])
            ->and(array_column($bad['errors'], 'path'))->toBe(['brand.timing.fast', 'brand.timing.base', 'brand.timing.slow', 'brand.timing.page', 'brand.timing.easeOut', 'brand.timing.easeInOut', 'brand.timing.stagger', 'brand.timing.staggerSpan'])
            // A Brand posted without it keeps the defaults.
            ->and(fl_bt_validate(null)['model']['timing'])->toBe(FL_BT_DEFAULTS);
    });
});

describe('the CSS', function () {
    it('writes each token on :root, a duration in ms', function () {
        $model = BrandModel::defaults();
        $model['timing']['base'] = 300;

        expect(array_values(array_filter(BrandCss::sections($model), static fn (array $s): bool => $s[0] === 'timing'))[0][1])->toBe([
            '--fl-duration-fast' => '120ms',
            '--fl-duration-base' => '300ms',
            '--fl-duration-slow' => '450ms',
            '--fl-duration-page' => '300ms',
            '--fl-ease-out' => 'cubic-bezier(0.22, 1, 0.36, 1)',
            '--fl-ease-in-out' => 'cubic-bezier(0.65, 0, 0.35, 1)',
            '--fl-stagger' => '60ms',
            '--fl-stagger-span' => '400ms',
        ])
            ->and(BrandTiming::variables())->toBe(['--fl-duration-fast', '--fl-duration-base', '--fl-duration-slow', '--fl-duration-page', '--fl-ease-out', '--fl-ease-in-out', '--fl-stagger', '--fl-stagger-span']);
    });

    it('says a file changes the timing', function () {
        $next = BrandModel::defaults();
        $next['timing']['slow'] = 600;

        expect(BrandFile::changes(BrandModel::defaults(), $next))->toContain('Timing')
            ->and(BrandFile::changes(BrandModel::defaults(), BrandModel::defaults()))->not->toContain('Timing');
    });
});
