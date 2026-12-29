<?php

use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandMotionSystem;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\controllers\BrandController;
use celo4ever\fieldslibrary\controls\CraftTokenSets;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\render\editor\BrandVars;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;
use celo4ever\fieldslibrary\twig\FlHelper;

// Brand v2 wiring (docs/specs/P4-BRAND.md §6–§7): the CP routes and API gate, fl.brandFonts(), the editor
// bootstrap's brand vars and fonts, and the registry's extra colour tokens.

// Pre:  $rules are cpUrlRules(); $verb and $path a request
// Post: returns the route of the first rule matching, or null
function fl_brand_route(array $rules, string $verb, string $path): ?string
{
    foreach ($rules as $pattern => $route) {
        [$ruleVerb, $rulePath] = str_contains($pattern, ' ') ? explode(' ', $pattern, 2) : [null, $pattern];
        if (($ruleVerb === null || $ruleVerb === $verb) && $rulePath === $path) {
            return $route;
        }
    }

    return null;
}

afterEach(function () {
    Brand::swap(null);
});

describe('routes and gate', function () {
    it('routes GET and POST api/brand and the page at fields-library/brand-v2 until wave 3', function () {
        $rules = BrandController::cpUrlRules();

        expect(fl_brand_route($rules, 'GET', 'fields-library/api/brand'))->toBe('fields-library/brand/get')
            ->and(fl_brand_route($rules, 'POST', 'fields-library/api/brand'))->toBe('fields-library/brand/save')
            ->and(fl_brand_route($rules, 'GET', 'fields-library/brand-v2'))->toBe('fields-library/brand/index')
            ->and(fl_brand_route($rules, 'GET', 'fields-library/brand'))->toBeNull()
            ->and(fl_brand_route($rules, 'GET', 'fields-library/brand/edit'))->toBeNull()
            ->and(fl_brand_route($rules, 'GET', 'fields-library/api/brand/file'))->toBe('fields-library/brand/file')
            ->and(fl_brand_route($rules, 'POST', 'fields-library/api/brand/load'))->toBe('fields-library/brand/load')
            ->and(fl_brand_route($rules, 'GET', 'fields-library/api/brand/load'))->toBeNull()
            ->and(fl_brand_route($rules, 'GET', 'fields-library/api/brand/figma'))->toBe('fields-library/brand/figma')
            ->and(fl_brand_route($rules, 'POST', 'fields-library/api/brand/figma'))->toBe('fields-library/brand/apply-figma')
            ->and(fl_brand_route($rules, 'GET', 'fields-library/api/brand/motion-sample'))->toBe('fields-library/brand/motion-sample')
            ->and(fl_brand_route($rules, 'POST', 'fields-library/api/brand/motion-sample'))->toBeNull()
            ->and(BrandController::gate('motion-sample', false, true))->toBeNull();
    });

    it('moves the page to fields-library/brand and the v1 URL in the wave-3 set', function () {
        $rules = BrandController::cpUrlRules(true);

        expect(fl_brand_route($rules, 'GET', 'fields-library/brand'))->toBe('fields-library/brand/index')
            ->and(fl_brand_route($rules, 'GET', 'fields-library/brand/edit'))->toBe('fields-library/brand/index')
            ->and(fl_brand_route($rules, 'GET', 'fields-library/brand-v2'))->toBeNull()
            ->and(fl_brand_route($rules, 'POST', 'fields-library/api/brand'))->toBe('fields-library/brand/save');
    });

    it('refuses the API without the plugin permission, and a save without POST', function () {
        expect(BrandController::gate('get', false, true))->toBeNull()
            ->and(BrandController::gate('save', true, true))->toBeNull()
            ->and(BrandController::gate('figma', false, true))->toBeNull()
            ->and(BrandController::gate('apply-figma', false, true)['status'] ?? null)->toBe(405)
            ->and(BrandController::gate('get', false, false))->toBe(['status' => 403, 'body' => ['ok' => false, 'errors' => [['path' => '', 'code' => 'forbidden', 'message' => 'You need the “accessPlugin-fields-library” permission.']]]])
            ->and(BrandController::gate('save', false, true)['status'])->toBe(405)
            ->and(BrandController::gate('file', false, true))->toBeNull()
            ->and(BrandController::gate('load', true, true))->toBeNull()
            ->and(BrandController::gate('load', false, true)['body']['errors'][0]['message'])->toBe("The 'load' endpoint only accepts POST.");
    });

    it('answers a read-only save with the 403 read_only envelope', function () {
        $h = BrandHarness::site();
        $h->canEdit = false;
        $body = json_decode(ApiEnvelope::encode(ApiEnvelope::fromOutcome($h->brand->save(['brand' => $h->brand->current(), 'expectedVersion' => Brand::version($h->brand->current())]))['body']), true);

        expect($body)->toBe(['ok' => false, 'errors' => [['path' => '', 'code' => 'read_only', 'message' => 'Administrative changes are disabled on this environment (allowAdminChanges is false), so presets are read-only.']]])
            ->and($h->brand->data()['canEdit'])->toBeFalse();
    });

    it('renders the CP page with the escaped boot JSON and the brand mount point', function () {
        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/src/templates/brand/index.twig');

        expect($template)->toContain("{% extends '_layouts/cp' %}")
            ->and($template)->toContain('<div id="fl-brand" class="fl-brand-host" data-boot="{{ bootJson|e(\'html_attr\') }}"></div>')
            ->and(BrandController::hasEntry())->toBe(is_file(dirname(__DIR__, 2) . '/src/assetbundles/editor/brand.js'));
    });
});

describe('readers of Brand v2', function () {
    it('prints the font tags through fl.brandFonts()', function () {
        $h = BrandHarness::site();
        Brand::swap($h->brand);
        $fl = new FlHelper(static fn () => throw new LogicException('no engine'));

        expect((string) $fl->brandFonts())->toBe('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;display=swap">');
    });

    it('prints the view transitions\' opt-in inline before the font tags while one is in force, and nothing else for it', function () {
        $fonts = '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;display=swap">';
        $tags = static function (array $brand): string {
            $h = BrandHarness::site();
            $h->set('fieldsLibrary.brand', array_merge(BrandHarness::siteConfig(), $brand), 'test');
            Brand::swap($h->brand);

            return (string) (new FlHelper(static fn () => throw new LogicException('no engine')))->brandFonts();
        };

        expect($tags(['motionSystem' => ['viewTransition' => 'slide']]))->toBe(BrandMotionSystem::OPT_IN . "\n" . $fonts)
            ->and($tags(['motionSystem' => ['viewTransition' => 'instant'], 'pageTransition' => true]))->toBe($fonts)
            ->and($tags(['pageTransition' => true]))->toBe(BrandMotionSystem::OPT_IN . "\n" . $fonts)
            ->and($tags(['pageTransition' => false]))->toBe($fonts)
            ->and(BrandMotionSystem::OPT_IN)->toContain('@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }');
    });

    it('feeds the editor bootstrap with the CSS vars and the fonts of the stored model', function () {
        $h = BrandHarness::site();
        Brand::swap($h->brand);
        $current = BrandVars::current();

        expect($current['vars'])->toBe(BrandVars::parseCss(BrandHarness::siteCss()))
            ->and($current['vars']['--fl-primary-300'])->toBe('#a98cff')
            ->and($current['vars']['--fl-neutral-300'])->toBe('#cac8c2')
            ->and($current['fonts'])->toBe([['slug' => 'principal', 'family' => 'Manrope', 'source' => 'link', 'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap']]);
    });

    it('defines a var for every colour token the registry offers while the secondary accent is on (REG9), the ink tokens in the plugin\'s CSS', function () {
        $h = BrandHarness::site();
        Brand::swap($h->brand);
        $vars = BrandVars::current()['vars'];
        $sets = CraftTokenSets::current();
        $ink = [...TokenSets::INK, ...TokenSets::INK_SURFACES];
        $grounds = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/css/grounds.css');

        foreach (array_diff(array_unique([...$sets['textColors'], ...$sets['bgColors']]), $ink) as $token) {
            expect($vars)->toHaveKey("--fl-{$token}");
        }
        foreach ($ink as $token) {
            expect($grounds)->toContain("--fl-{$token}:");
        }
    });

    it('extends the registry token sets with the colour groups in Project Config', function () {
        $h = BrandHarness::site();
        $h->config['fieldsLibrary']['brand'] = BrandModel::toConfig(BrandEdits::group(BrandEdits::group(BrandHarness::siteModel(), 'sand', 'Sand', '#d8c3a5'), 'sky', 'Sky', '#87ceeb'));
        Brand::swap($h->brand);

        $defaults = TokenSets::defaults();
        expect(CraftTokenSets::current()['bgColors'])->toBe([...$defaults['bgColors'], ...BrandNames::stops(['sand', 'sky'])]);
        Brand::swap((new BrandHarness())->brand);
        expect(CraftTokenSets::current())->toBe($defaults);
    });
});
