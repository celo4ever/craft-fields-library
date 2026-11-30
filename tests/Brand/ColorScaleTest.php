<?php

use celo4ever\fieldslibrary\brand\ColorScale;

// The brand colour scale (docs/specs/P4-BRAND.md §4, REG9, BR2): ten stops; 50, 100, 200, 400, 500, 600 and 800
// keep the values of the site CSS generated before P4.

describe('colour scale', function () {
    it('makes the ten stops 50–900, including 300, 700 and 900, in order', function () {
        expect(array_keys(ColorScale::generate('#4000ff')))->toBe([50, 100, 200, 300, 400, 500, 600, 700, 800, 900]);
    });

    it('keeps every v1 stop value (the values of the generated site CSS before P4)', function () {
        $scale = ColorScale::generate('#4000ff');
        $v1 = ['50' => '#f5f2ff', '100' => '#e8e0ff', '200' => '#cfbfff', '400' => '#8359ff', '500' => '#4000ff', '600' => '#3600d9', '800' => '#260099'];
        $neutral = ColorScale::generate('8a8478');

        expect(array_intersect_key($scale, $v1))->toBe($v1)
            ->and(array_intersect_key($neutral, $v1))->toBe(['50' => '#f9f9f8', '100' => '#f1f0ef', '200' => '#e2e0dd', '400' => '#b3afa7', '500' => '#8a8478', '600' => '#757066', '800' => '#534f48']);
    });

    it('matches the shared fixture the TS twin is tested against', function () {
        $fixture = json_decode((string) file_get_contents(__DIR__ . '/fixtures/scale.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($fixture as $hex => $stops) {
            expect(ColorScale::generate($hex))->toBe($stops);
        }
    });

    it('accepts a bare or uppercase hex and returns lowercase; anything else gives no scale', function () {
        expect(ColorScale::generate('4000FF')['500'])->toBe('#4000ff')
            ->and(ColorScale::generate(' #4000ff '))->toHaveCount(10)
            ->and(ColorScale::generate('#40f'))->toBe([])
            ->and(ColorScale::generate('#zzzzzz'))->toBe([])
            ->and(ColorScale::generate(''))->toBe([]);
    });
});
