<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMotionReport;
use celo4ever\fieldslibrary\brand\BrandMotions;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;

// The library's parallax motions (#369 2A, docs/specs/MOTION.md › With the scroll): a picture that moves 5, 10 or 15 % of
// its height inside a frame that clips, drawn just larger enough to hide its travel, played With the scroll
// (fl-scroll-linked). They join every Brand by themselves, so a Brand stored before them must read, save and build as
// it did.

// Pre:  $slug is a stored motion's slug; $keyframes its keyframes CSS
// Post: returns a Project Config motions map that holds that motion as a site's own
function fl_px_stored(string $slug, string $keyframes): array
{
    return [$slug => ['name' => 'Ours', 'keyframes' => $keyframes, 'duration' => 800, 'easing' => 'ease-out', 'iterations' => '2', 'sortOrder' => 0]];
}

describe('the library', function () {
    it('moves each picture N % of its height, the standard\'s 5 to 15 %, at the smallest scale that hides the travel', function () {
        foreach (BrandMotions::PARALLAX as $slug => $scale) {
            $travel = round(($scale - 1) * 100, 2);
            $half = rtrim(rtrim(number_format($travel / 2, 2, '.', ''), '0'), '.');

            expect(BrandMotions::LIBRARY[$slug][1])->toBe("from { transform: translateY(-{$half}%) scale({$scale}) } to { transform: translateY({$half}%) scale({$scale}) }")
                ->and(BrandMotions::LIBRARY[$slug][0])->toBe('Parallax ' . (int) $travel . '%')
                ->and($travel)->toBeGreaterThanOrEqual(5.0)->toBeLessThanOrEqual(15.0)
                ->and(BrandMotions::CLASSES[$slug])->toBe('scroll');
        }
        expect(array_keys(BrandMotions::PARALLAX))->toBe(['parallax-5', 'parallax-10', 'parallax-15']);
    });

    it('draws a picture larger only while the Brand keeps the parallax\'s keyframes, whatever its clock', function () {
        $model = BrandModel::defaults();
        $index = array_search('parallax-10', array_column($model['motions'], 'slug'), true);
        $timed = $model;
        $timed['motions'][$index]['duration'] = 900;
        $rewritten = $model;
        $rewritten['motions'][$index]['keyframes'] = BrandMotions::parse('from { opacity: 0 } to { opacity: 1 }');

        expect(BrandMotions::parallaxScale($model, 'parallax-10'))->toBe(1.1)
            ->and(BrandMotions::parallaxScale($model, 'parallax-15'))->toBe(1.15)
            ->and(BrandMotions::parallaxScale($timed, 'parallax-10'))->toBe(1.1)
            ->and(BrandMotions::parallaxScale($rewritten, 'parallax-10'))->toBeNull()
            ->and(BrandMotions::parallaxScale($model, 'zoom-out'))->toBeNull()
            ->and(BrandMotions::parallaxScale(['motions' => []], 'parallax-10'))->toBeNull();
    });

    it('reports each as a scroll motion with the clock it would play on load: slow and linear, within the 600 ms ceiling', function () {
        $motions = array_column(BrandMotionReport::of(BrandModel::defaults(), '1.10.0')['motions'], null, 'slug');

        expect($motions['parallax-10'])->toBe(['slug' => 'parallax-10', 'name' => 'Parallax 10%', 'class' => 'scroll', 'source' => 'library', 'duration' => ['ms' => 450, 'token' => 'slow'], 'easing' => ['curve' => 'linear', 'token' => null], 'iterations' => 1, 'totalMs' => 450])
            ->and(array_column(array_intersect_key($motions, BrandMotions::PARALLAX), 'class'))->each->toBe('scroll');
    });
});

describe('a Brand stored before them', function () {
    it('keeps its own motion named on-scroll: the Plays class With the scroll is fl-scroll-linked, outside the motions\' names', function () {
        $stored = fl_px_stored('on-scroll', 'from { opacity: 0 } to { opacity: 1 }');
        $motions = BrandMotions::fromConfig($stored);
        $own = $motions[count($motions) - 1];
        $model = ['motions' => $motions] + BrandModel::defaults();

        expect($own)->toBe(['slug' => 'on-scroll', 'name' => 'Ours', 'keyframes' => BrandMotions::parse('from { opacity: 0 } to { opacity: 1 }'), 'duration' => 800, 'easing' => 'ease-out', 'iterations' => '2'])
            ->and(BrandMotions::toConfig($motions))->toBe(['on-scroll' => ['name' => 'Ours', 'keyframes' => "from { opacity: 0 }\nto { opacity: 1 }", 'duration' => 800, 'easing' => 'ease-out', 'iterations' => '2', 'sortOrder' => 0]])
            ->and(BrandMotions::css($model))->toContain("@keyframes fl-motion-on-scroll {\n  from { opacity: 0 }\n  to { opacity: 1 }\n}\n@utility fl-motion-on-scroll {")
            ->and(TokenSets::fromBrand($model)['motions'])->toContain('on-scroll')
            ->and(fn () => RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::fromBrand($model)))->not->toThrow(\Throwable::class);
    });

    it('keeps its own motion named as a parallax, keyframes and name, as the library motion it edits, and never draws it larger', function () {
        $stored = fl_px_stored('parallax-10', 'from { opacity: 0 } to { opacity: 1 }');
        $motions = BrandMotions::fromConfig($stored);
        $read = array_column($motions, null, 'slug')['parallax-10'];
        $model = ['motions' => $motions] + BrandModel::defaults();

        expect($read)->toBe(['slug' => 'parallax-10', 'name' => 'Ours', 'keyframes' => BrandMotions::parse('from { opacity: 0 } to { opacity: 1 }'), 'duration' => 800, 'easing' => 'ease-out', 'iterations' => '2'])
            ->and(array_count_values(array_column($motions, 'slug'))['parallax-10'])->toBe(1)
            ->and(BrandMotions::toConfig($motions)['parallax-10'])->toBe(['name' => 'Ours', 'keyframes' => "from { opacity: 0 }\nto { opacity: 1 }", 'duration' => 800, 'easing' => 'ease-out', 'iterations' => '2', 'sortOrder' => 0])
            ->and(BrandMotions::css($model))->toContain("@keyframes fl-motion-parallax-10 {\n  from { opacity: 0 }\n  to { opacity: 1 }\n}")
            ->and(BrandMotions::parallaxScale($model, 'parallax-10'))->toBeNull();
    });
});
