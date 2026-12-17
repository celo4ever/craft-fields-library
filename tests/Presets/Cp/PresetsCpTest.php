<?php

use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\controllers\EditorController;
use celo4ever\fieldslibrary\controllers\PresetsCpController;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetHandle;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;

// The presets CP pages and the API routes D adds (docs/specs/P4-CONTRACTS.md §2, §7.1–7.4): route matching
// against the patterns Craft's UrlManager receives, the listing boot payload over the shipped components,
// the create form's pure parts and its 404/400 decisions, the asset payload, and the page templates.

// Pre:  $pattern is a CP URL rule pattern without its verb ('<name:regex>' segments, {uid} token)
// Post: returns the anchored regex Craft's UrlRule would build from it
function fl_cp_regex(string $pattern): string
{
    $uid = '[A-Za-z0-9]{8}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{12}';
    $regex = preg_replace_callback('/<(\w+):([^>]+)>/', static fn (array $m): string => '(?P<' . $m[1] . '>' . str_replace('{uid}', $uid, $m[2]) . ')', $pattern);

    return '#^' . $regex . '$#';
}

// Pre:  $rules are cpUrlRules() (merged in order); $verb and $path a request
// Post: returns [route, params] of the first rule matching, or null
function fl_cp_match(array $rules, string $verb, string $path): ?array
{
    foreach ($rules as $pattern => $route) {
        [$ruleVerb, $rulePath] = str_contains($pattern, ' ') ? explode(' ', $pattern, 2) : [null, $pattern];
        if (($ruleVerb === null || $ruleVerb === $verb) && preg_match(fl_cp_regex($rulePath), $path, $m) === 1) {
            return [$route, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY)];
        }
    }

    return null;
}

const FL_CP_UID = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';

describe('API routes', function () {
    it('routes usage, review, reviews and the two asset lookups, keeping every earlier route', function () {
        $rules = ApiController::cpUrlRules();
        $p = 'fields-library/api';

        expect(fl_cp_match($rules, 'GET', "{$p}/presets/" . FL_CP_UID . '/usage'))->toBe(["{$p}/usage", ['uid' => FL_CP_UID]])
            ->and(fl_cp_match($rules, 'POST', "{$p}/presets/" . FL_CP_UID . '/review'))->toBe(["{$p}/review", ['uid' => FL_CP_UID]])
            ->and(fl_cp_match($rules, 'GET', "{$p}/presets/" . FL_CP_UID . '/review'))->toBeNull()
            ->and(fl_cp_match($rules, 'GET', "{$p}/reviews"))->toBe(["{$p}/reviews", []])
            ->and(fl_cp_match($rules, 'GET', "{$p}/assets/41a4497d-f427-4030-8443-7e332b792c6f"))->toBe(["{$p}/asset", ['uid' => '41a4497d-f427-4030-8443-7e332b792c6f']])
            ->and(fl_cp_match($rules, 'GET', "{$p}/assets/1234"))->toBe(["{$p}/asset-by-id", ['id' => '1234']])
            ->and(fl_cp_match($rules, 'GET', "{$p}/assets/12ab"))->toBeNull()
            ->and(fl_cp_match($rules, 'POST', "{$p}/presets/" . FL_CP_UID))->toBe(["{$p}/update", ['uid' => FL_CP_UID]])
            ->and(fl_cp_match($rules, 'POST', "{$p}/presets/" . FL_CP_UID . '/delete'))->toBe(["{$p}/delete", ['uid' => FL_CP_UID]])
            ->and(fl_cp_match($rules, 'POST', "{$p}/presets"))->toBe(["{$p}/create", []])
            ->and(fl_cp_match($rules, 'POST', "{$p}/presets/import"))->toBe(["{$p}/import", []])
            ->and(fl_cp_match($rules, 'GET', "{$p}/presets/export"))->toBe(["{$p}/export", []])
            ->and(fl_cp_match($rules, 'GET', "{$p}/editor/bootstrap"))->toBe(["{$p}/bootstrap", []])
            ->and(fl_cp_match($rules, 'POST', "{$p}/structure/preview"))->toBe(["{$p}/structure-preview", []])
            ->and(fl_cp_match($rules, 'POST', "{$p}/structure/create"))->toBe(["{$p}/structure-create", []])
            ->and(fl_cp_match($rules, 'POST', "{$p}/structure/pricing-cards/apply"))->toBe(["{$p}/structure-apply", ['component' => 'pricing-cards']])
            ->and(fl_cp_match($rules, 'GET', "{$p}/presets/" . FL_CP_UID . '/contexts'))->toBe(["{$p}/contexts", ['uid' => FL_CP_UID]])
            ->and(fl_cp_match($rules, 'POST', "{$p}/imports/home-header/presets/bar/drop"))->toBe(["{$p}/import-drop", ['component' => 'home-header', 'preset' => 'bar']])
            ->and(fl_cp_match($rules, 'POST', "{$p}/imports/home-header/remove"))->toBe(["{$p}/import-remove", ['component' => 'home-header']])
            ->and(count($rules))->toBe(38);
    });

    it('answers the asset payload with typed fields, or 404 at uid or id', function () {
        $ok = ApiController::assetResult('41a4497d-f427-4030-8443-7e332b792c6f', [
            'uid' => '41a4497d-f427-4030-8443-7e332b792c6f',
            'url' => 'https://site.test/599.jpg',
            'thumbUrl' => '',
            'title' => '599',
            'kind' => 'image',
            'width' => '1600',
            'height' => null,
        ]);
        $byId = ApiController::assetResult('1234', ['uid' => '41a4497d-f427-4030-8443-7e332b792c6f', 'url' => null, 'title' => 'Logo', 'kind' => 'image', 'width' => 200, 'height' => 80]);

        expect($ok)->toBe(['status' => 200, 'body' => ['ok' => true, 'data' => [
            'uid' => '41a4497d-f427-4030-8443-7e332b792c6f',
            'url' => 'https://site.test/599.jpg',
            'thumbUrl' => null,
            'title' => '599',
            'kind' => 'image',
            'width' => 1600,
            'height' => null,
        ]]])
            ->and($byId['body']['data']['uid'])->toBe('41a4497d-f427-4030-8443-7e332b792c6f')
            ->and($byId['body']['data']['width'])->toBe(200)
            ->and(ApiController::assetResult('41a4497d-f427-4030-8443-7e332b792c6f', null))->toBe(ApiEnvelope::error(404, 'not_found', 'No asset with uid 41a4497d-f427-4030-8443-7e332b792c6f.', 'uid'))
            ->and(ApiController::assetResult('1234', null))->toBe(ApiEnvelope::error(404, 'not_found', 'No asset with id 1234.', 'id'));
    });

    it('builds both asset payloads with one builder', function () {
        $source = file_get_contents(dirname(__DIR__, 3) . '/src/controllers/ApiController.php');

        expect(substr_count($source, 'self::assetInfo('))->toBe(2)
            ->and($source)->toContain('Asset::find()->uid($uid)->status(null)->one()')
            ->and($source)->toContain('Asset::find()->id($id)->status(null)->one()');
    });
});

describe('presets CP routes', function () {
    it('routes the index, the grid and the create form, beside the editor route', function () {
        $rules = array_merge(PresetsCpController::cpUrlRules(), EditorController::cpUrlRules());

        expect(fl_cp_match($rules, 'GET', 'fields-library/presets'))->toBe(['fields-library/presets-cp/index', []])
            ->and(fl_cp_match($rules, 'GET', 'fields-library/presets/hero'))->toBe(['fields-library/presets-cp/component', ['component' => 'hero']])
            ->and(fl_cp_match($rules, 'GET', 'fields-library/presets/testimonials-card'))->toBe(['fields-library/presets-cp/component', ['component' => 'testimonials-card']])
            ->and(fl_cp_match($rules, 'GET', 'fields-library/presets/hero/new'))->toBe(['fields-library/presets-cp/new', ['component' => 'hero']])
            ->and(fl_cp_match($rules, 'POST', 'fields-library/presets/hero/new'))->toBe(['fields-library/presets-cp/create', ['component' => 'hero']])
            ->and(fl_cp_match($rules, 'GET', 'fields-library/presets/hero/' . FL_CP_UID))->toBe(['fields-library/editor/edit', ['component' => 'hero', 'uid' => FL_CP_UID]])
            ->and(fl_cp_match($rules, 'POST', 'fields-library/presets/hero'))->toBeNull()
            ->and(fl_cp_match($rules, 'GET', 'fields-library/presets/Hero'))->toBeNull()
            ->and(fl_cp_match($rules, 'GET', 'fields-library/presets/hero/new/x'))->toBeNull();
    });

    it('routes the imports index, a Figma file\'s page and an imported component\'s grid', function () {
        $rules = array_merge(PresetsCpController::cpUrlRules(), EditorController::cpUrlRules());
        $key = 'aBO6tKTGKPyZFnKAWRG9Vn';

        expect(fl_cp_match($rules, 'GET', 'fields-library/imports'))->toBe(['fields-library/presets-cp/imports', []])
            ->and(fl_cp_match($rules, 'GET', "fields-library/imports/{$key}"))->toBe(['fields-library/presets-cp/import', ['fileKey' => $key]])
            ->and(fl_cp_match($rules, 'GET', "fields-library/imports/{$key}/ilumnia-hero"))->toBe(['fields-library/presets-cp/component', ['fileKey' => $key, 'component' => 'ilumnia-hero']])
            ->and(fl_cp_match($rules, 'GET', 'fields-library/imports/a-b'))->toBeNull()
            ->and(fl_cp_match($rules, 'GET', "fields-library/imports/{$key}/Hero"))->toBeNull()
            ->and(fl_cp_match($rules, 'GET', "fields-library/imports/{$key}/ilumnia-hero/new/x"))->toBeNull()
            ->and(fl_cp_match($rules, 'POST', 'fields-library/imports'))->toBeNull()
            ->and(count(PresetsCpController::cpUrlRules()))->toBe(11);
    });

    it('routes an imported component\'s editor and create form under its file, as its grid', function () {
        $rules = array_merge(PresetsCpController::cpUrlRules(), EditorController::cpUrlRules());
        $key = 'aBO6tKTGKPyZFnKAWRG9Vn';
        $base = "fields-library/imports/{$key}/ilumnia-hero";
        $params = ['fileKey' => $key, 'component' => 'ilumnia-hero'];

        expect(fl_cp_match($rules, 'GET', "{$base}/" . FL_CP_UID))->toBe(['fields-library/editor/edit', $params + ['uid' => FL_CP_UID]])
            ->and(fl_cp_match($rules, 'GET', "{$base}/new"))->toBe(['fields-library/presets-cp/new', $params])
            ->and(fl_cp_match($rules, 'POST', "{$base}/new"))->toBe(['fields-library/presets-cp/create', $params])
            ->and(fl_cp_match($rules, 'POST', "{$base}/" . FL_CP_UID))->toBeNull()
            ->and(fl_cp_match($rules, 'GET', "{$base}/not-a-uid"))->toBeNull()
            ->and(fl_cp_match($rules, 'GET', "fields-library/imports/a-b/ilumnia-hero/new"))->toBeNull()
            ->and(fl_cp_match($rules, 'GET', 'fields-library/presets/hero/' . FL_CP_UID))->toBe(['fields-library/editor/edit', ['component' => 'hero', 'uid' => FL_CP_UID]]);
    });

    it('404s an unknown component and a from preset that is unknown or of another component; 400s a bad variant', function () {
        $h = Harness::real();
        $catalog = $h->catalog;
        $hero = new Preset(FL_CP_UID, 'hero', 'default', 'split', 'Split', 1, []);

        expect(PresetsCpController::requireView($catalog, 'hero')->handle)->toBe('hero')
            ->and(fn () => PresetsCpController::requireView($catalog, 'nope'))->toThrow(NotFoundHttpException::class)
            ->and(PresetsCpController::resolveFrom(null, 'hero', null))->toBeNull()
            ->and(PresetsCpController::resolveFrom('', 'hero', null))->toBeNull()
            ->and(PresetsCpController::resolveFrom(FL_CP_UID, 'hero', $hero))->toBe($hero)
            ->and(fn () => PresetsCpController::resolveFrom(FL_CP_UID, 'cta', $hero))->toThrow(NotFoundHttpException::class)
            ->and(fn () => PresetsCpController::resolveFrom(FL_CP_UID, 'hero', null))->toThrow(NotFoundHttpException::class)
            ->and(fn () => PresetsCpController::resolveFrom(['x'], 'hero', null))->toThrow(NotFoundHttpException::class);

        $entries = PresetsCpController::requireView($catalog, 'entries');
        expect(PresetsCpController::resolveVariant($entries, null))->toBe('cards')
            ->and(PresetsCpController::resolveVariant($entries, 'portfolio'))->toBe('portfolio')
            ->and(fn () => PresetsCpController::resolveVariant($entries, 'grid'))->toThrow(BadRequestHttpException::class);
    });
});

describe('listing boot payload', function () {
    // Pre:  none
    // Post: returns [harness with the shipped presets installed, its component views in discovery order]
    $stack = static function (): array {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $views = array_map(static fn (string $handle) => $h->catalog->component($handle), $h->catalog->handles());

        return [$h, $views];
    };
    $urls = ['api' => '/admin/fields-library/api', 'preview' => '/admin/fields-library/preview', 'cp' => '/admin/fields-library', 'presets' => '/admin/fields-library/presets'];
    $labels = PresetsCpController::CATEGORIES;

    it('groups every component by category with preset counts and open reviews (index)', function () use ($stack, $urls, $labels) {
        [$h, $views] = $stack();
        $presets = $h->manager()->all();
        $hero = $h->manager()->byHandle('hero', 'split');
        $reviews = [
            ['presetUid' => $hero->uid, 'status' => 'open', 'component' => 'hero'],
            ['presetUid' => 'x', 'status' => 'resolved', 'component' => 'nav'],
        ];
        $boot = PresetsCpController::boot('index', null, $views, $presets, $reviews, false, $labels, $urls, ['name' => 'CRAFT_CSRF_TOKEN', 'token' => 'tok']);
        $byHandle = array_column($boot['components'], null, 'handle');

        expect(array_keys($boot))->toBe(['version', 'page', 'component', 'canEdit', 'urls', 'csrfTokenName', 'csrfToken', 'categories', 'components', 'manifest', 'variant', 'usage', 'presets', 'reviews', 'section', 'import', 'imports', 'line', 'review', 'brandFigma', 'admin', 'structure', 'styleOrigins', 'styles'])
            ->and($boot['page'])->toBe('index')
            ->and($boot['canEdit'])->toBeFalse()
            ->and($boot['categories'])->toBe([
                ['key' => 'modules', 'label' => 'Modules'],
                ['key' => 'sections', 'label' => 'Sections'],
                ['key' => 'globals', 'label' => 'Globals'],
                ['key' => 'styles', 'label' => 'Styles'],
            ])
            ->and(count($boot['components']))->toBe(24)
            ->and($byHandle['hero']['presetCount'])->toBe(count($h->manager()->all('hero')))
            ->and($byHandle['hero']['openReviews'])->toBe(1)
            ->and($byHandle['nav']['openReviews'])->toBe(0)
            ->and($byHandle['hero-carousel']['category'])->toBe('modules')
            ->and($byHandle['testimonials-card']['category'])->toBe('styles')
            ->and($byHandle['button-style']['variants'])->toBe([['name' => 'default', 'label' => 'Button style', 'nodes' => 2, 'element' => true, 'layer' => false]])
            ->and(array_filter(array_column($boot['components'], 'layers', 'handle')))->toHaveKeys(['section'])
            ->and(count(array_filter(array_column($boot['components'], 'layers', 'handle'))))->toBe(1)
            ->and($byHandle['testimonials-card']['variants'][0]['element'])->toBeFalse()
            ->and($byHandle['hero']['variants'][0]['element'])->toBeFalse()
            ->and(array_column($byHandle['entries']['variants'], 'name'))->toBe(['cards', 'portfolio', 'featured'])
            ->and($boot['manifest'])->toBeNull()
            ->and($boot['presets'])->toBe([])
            ->and($boot['reviews'])->toBe([$reviews[0]])
            ->and($boot['section'])->toBe('presets')
            ->and($boot['import'])->toBeNull()
            ->and($boot['imports'])->toBe([])
            ->and(array_unique(array_column($boot['components'], 'import')))->toBe([null])
            ->and(array_unique(array_column($boot['components'], 'customisation')))->toBe([null])
            ->and(array_unique(array_column($boot['components'], 'group')))->toBe(['library'])
            ->and(array_unique(array_column($boot['components'], 'origin')))->toBe([null]);

        $fork = ['marks' => ['fork', 'ejected'], 'variants' => ['ejected' => ['split']], 'originalChanged' => true, 'findings' => [['kind' => 'changed', 'message' => 'm', 'diff' => null]]];
        $customised = PresetsCpController::boot('index', null, $views, $presets, $reviews, false, $labels, $urls, ['name' => 'CRAFT_CSRF_TOKEN', 'token' => 'tok'], customisations: ['hero' => $fork]);

        expect(array_column($customised['components'], 'customisation', 'handle')['hero'])->toBe(['marks' => ['fork', 'ejected'], 'variants' => ['ejected' => ['split']], 'originalChanged' => true]);
    });

    it('gives each component its default preset for a preview, else its first, else none (index)', function () use ($stack, $urls, $labels) {
        [$h, $views] = $stack();
        $presets = $h->manager()->all();
        $default = static fn (string $handle): Preset => array_values(array_filter($h->manager()->all($handle), static fn (Preset $p): bool => $p->isDefault))[0];
        // Without a default, the component's first preset by sortOrder; without presets, none.
        $withoutDefault = array_values(array_filter(array_map(static fn (Preset $p): Preset => $p->component === 'cta' ? $p->with(['isDefault' => false]) : $p, $presets), static fn (Preset $p): bool => $p->component !== 'faqs'));
        usort($withoutDefault, static fn (Preset $a, Preset $b): int => $b->sortOrder <=> $a->sortOrder);
        $boot = PresetsCpController::boot('index', null, $views, $withoutDefault, [], false, $labels, $urls, ['name' => 'CRAFT_CSRF_TOKEN', 'token' => 'tok']);
        $byHandle = array_column($boot['components'], 'preview', 'handle');
        $first = array_reduce($h->manager()->all('cta'), static fn (?Preset $carry, Preset $p): Preset => $carry === null || $p->sortOrder < $carry->sortOrder ? $p : $carry);

        expect($byHandle['hero'])->toBe(['uid' => $default('hero')->uid, 'variant' => $default('hero')->variant])
            ->and($byHandle['cta'])->toBe(['uid' => $first->uid, 'variant' => $first->variant])
            ->and($byHandle['faqs'])->toBeNull();
    });

    it('lists a layer variant apart from its component, with its own count and preview, from the manifest (popups, the cursor label)', function () use ($stack, $urls, $labels) {
        [$h, $views] = $stack();
        $presets = $h->manager()->all();
        $section = array_column(PresetsCpController::boot('index', null, $views, $presets, [], false, $labels, $urls, [])['components'], null, 'handle')['section'];
        $of = static fn (string $variant): array => array_values(array_filter($h->manager()->all('section'), static fn (Preset $p): bool => $p->variant === $variant));
        $first = static fn (array $layer): Preset => array_reduce($layer, static fn (?Preset $carry, Preset $p): Preset => $carry === null || $p->sortOrder < $carry->sortOrder ? $p : $carry);
        [$popups, $cursors] = [$of('popup'), $of('cursor')];

        expect($section['layers'])->toBe([
            ['name' => 'popup', 'label' => 'Popup', 'url' => $urls['presets'] . '/section?variant=popup', 'icon' => 'popup', 'presetCount' => count($popups), 'preview' => ['uid' => $first($popups)->uid, 'variant' => 'popup']],
            ['name' => 'cursor', 'label' => 'Cursor label', 'url' => $urls['presets'] . '/section?variant=cursor', 'icon' => 'cursor', 'presetCount' => count($cursors), 'preview' => ['uid' => $first($cursors)->uid, 'variant' => 'cursor']],
        ])
            ->and($section['presetCount'])->toBe(count($h->manager()->all('section')) - count($popups) - count($cursors))
            ->and($section['preview']['variant'])->toBe('default')
            ->and(array_column($section['variants'], 'layer', 'name'))->toBe(['default' => false, 'popup' => true, 'cursor' => true]);
    });

    it('takes a layer variant of the component page as its variant, and no other', function () use ($stack, $urls, $labels) {
        [$h, $views] = $stack();
        $presets = $h->manager()->all();
        $boot = static fn (string $component, ?string $variant): ?string => PresetsCpController::boot('component', $component, $views, $presets, [], true, $labels, $urls, [], variant: $variant)['variant'];

        expect($boot('section', 'popup'))->toBe('popup')
            ->and($boot('section', 'default'))->toBeNull()
            ->and($boot('section', 'nope'))->toBeNull()
            ->and($boot('hero', 'popup'))->toBeNull()
            ->and($boot('section', null))->toBeNull()
            ->and(PresetsCpController::listingKey('section', 'popup'))->toBe('section/popup')
            ->and(PresetsCpController::listingKey('section', null))->toBe('section')
            ->and(PresetsCpController::withQuery('/index.php?p=admin/fields-library/presets/section', ['variant' => 'popup']))->toBe('/index.php?p=admin/fields-library/presets/section&variant=popup');
    });

    it('carries the component page manifest, its presets with versions and all its reviews', function () use ($stack, $urls, $labels) {
        [$h, $views] = $stack();
        $presets = $h->manager()->all();
        $boot = PresetsCpController::boot('component', 'section', $views, $presets, [['presetUid' => 'x', 'status' => 'resolved', 'component' => 'section'], ['presetUid' => 'y', 'status' => 'open', 'component' => 'hero']], true, $labels, $urls, []);
        $json = json_decode(json_encode($boot), true);

        expect($boot['page'])->toBe('component')
            ->and($boot['component'])->toBe('section')
            ->and($json['manifest']['options']['opens']['default'])->toBe('link')
            ->and($json['manifest']['toggles'])->toBe([])
            ->and($json['manifest']['options']['opens']['node'])->toBe(['popup'])
            ->and($json['manifest']['options'])->not->toHaveKey('spacing')
            ->and(array_column($boot['presets'], 'handle'))->toBe(array_map(static fn (Preset $p) => $p->handle, $h->manager()->all('section')))
            ->and($boot['presets'][0]['version'])->toBe(PresetVersion::of($h->manager()->all('section')[0]))
            ->and(array_column($boot['reviews'], 'presetUid'))->toBe(['x']);
    });

    it('falls back to the index for an unknown component', function () use ($stack, $urls, $labels) {
        [$h, $views] = $stack();
        $boot = PresetsCpController::boot('component', 'nope', $views, $h->manager()->all(), [], true, $labels, $urls, []);

        expect($boot['page'])->toBe('index')
            ->and($boot['component'])->toBeNull();
    });
});

describe('create form', function () {
    it('suggests a free name and handle, from a variant or a preset', function () {
        $from = new Preset(FL_CP_UID, 'hero', 'default', 'split', 'Split', 1, []);

        expect(PresetsCpController::suggest(null, [], 'Hero'))->toBe(['name' => 'New hero preset', 'handle' => 'new-hero-preset'])
            ->and(PresetsCpController::suggest(null, ['new-hero-preset', 'new-hero-preset-2'], 'Hero'))->toBe(['name' => 'New hero preset', 'handle' => 'new-hero-preset-3'])
            ->and(PresetsCpController::suggest($from, ['split', 'split-copy'], 'Hero'))->toBe(['name' => 'Split (copy)', 'handle' => 'split-copy-2'])
            ->and(PresetHandle::fromName('Évènement 2 · Wide!'))->toBe('evenement-2-wide')
            ->and(PresetHandle::fromName('2 columns'))->toBe('p-2-columns')
            ->and(PresetHandle::fromName('!!!'))->toBe('preset')
            ->and(strlen(PresetHandle::free(str_repeat('a', 70), static fn (string $c): bool => $c === str_repeat('a', 64))))->toBe(64)
            ->and(PresetHandle::free(str_repeat('a', 70), static fn (string $c): bool => $c === str_repeat('a', 64)))->toEndWith('-2');
    });

    it('drafts the preset to save: the initial settings of the variant, or the from preset copied', function () {
        $h = Harness::real();
        $entries = $h->catalog->component('entries');
        $from = new Preset(FL_CP_UID, 'entries', 'portfolio', 'grid', 'Grid', 1, ['toggles' => ['image' => false]]);
        $empty = PresetsCpController::draft($entries, ['name' => ' Mine ', 'handle' => ' mine ', 'variant' => 'cards'], null);
        $copy = PresetsCpController::draft($entries, ['name' => 'Copy', 'handle' => 'copy', 'variant' => 'cards'], $from);

        expect([$empty->component, $empty->variant, $empty->handle, $empty->name, $empty->settings, $empty->source, $empty->uid])
            ->toBe(['entries', 'cards', 'mine', 'Mine', $entries->initialSettings('cards'), 'user', ''])
            ->and($empty->settings['nodes']['loadMoreRow'])->toBe(['style' => ['textAlign' => 'center', 'marginTop' => '10', 'visibility' => 'hidden']])
            ->and($copy->variant)->toBe('portfolio')
            ->and($copy->settings)->toBe(['toggles' => ['image' => false]]);
    });

    it('leaves the name, handle and variant checks to the save, with the API\'s messages, filed by field', function () {
        $h = Harness::real();
        $content = $h->catalog->component('content');
        $bad = $h->service->save(PresetsCpController::draft($content, ['name' => ' ', 'handle' => 'Not Kebab', 'variant' => 'grid'], null));
        $blank = $h->service->save(PresetsCpController::draft($content, ['name' => 'x', 'handle' => '', 'variant' => 'standard'], null));

        expect($bad->ok)->toBeFalse()
            ->and(array_column($bad->errors, 'code', 'path'))->toBe(['handle' => 'invalid_value', 'name' => 'required', 'variant' => 'unknown_variant'])
            ->and(PresetsCpController::fieldErrors($bad->errors))->toBe([
                'handle' => ['The handle must match ^[a-z][a-z0-9-]*$ and be at most 64 characters.'],
                'name' => ['A name is required.'],
                'variant' => ["Component 'content' has no variant 'grid'."],
            ])
            ->and($blank->errors)->toBe(PresetHandle::errors(''))
            ->and($h->manager()->all('content'))->toBe([]);
    });

    it('creates through the real stack and reports handle_taken at its field', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $hero = $h->catalog->component('hero');
        $entries = $h->catalog->component('entries');
        $ok = $h->service->save(PresetsCpController::draft($hero, ['name' => 'Mine', 'handle' => 'mine', 'variant' => 'default'], null));
        $taken = $h->service->save(PresetsCpController::draft($hero, ['name' => 'Other', 'handle' => 'split', 'variant' => 'default'], null));
        $featured = $h->service->save(PresetsCpController::draft($entries, ['name' => 'Mine', 'handle' => 'mine', 'variant' => 'featured'], null));

        expect($ok->ok)->toBeTrue()
            ->and($ok->preset->settings['toggles'])->toBe([])
            ->and($ok->preset->settings['nodes'])->toBe($hero->initialSettings('default')['nodes'])
            ->and($ok->preset->settings['nodes']['heading.chipIcon'])->toBe(['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']])
            ->and($featured->ok)->toBeTrue()
            ->and($featured->preset->settings['nodes'])->toBe($entries->initialSettings('featured')['nodes'])
            ->and($featured->preset->settings['nodes']['sectionCta'])->toBe(['style' => ['visibility' => 'hidden']])
            ->and($ok->preset->source)->toBe('user')
            ->and($taken->ok)->toBeFalse()
            ->and(PresetsCpController::fieldErrors($taken->errors))->toHaveKey('handle')
            ->and(PresetsCpController::fieldErrors([ValidationOutcome::error('settings.nodes.x', 'unknown_node', 'No node.')]))->toBe(['' => ['No node.']]);
    });
});

describe('page templates', function () {
    $root = dirname(__DIR__, 3) . '/src/templates/presets';

    it('mounts the listing app with the escaped boot JSON and a sidebar by category', function () use ($root) {
        $template = file_get_contents("{$root}/index.twig");

        expect($template)->toContain("{% extends '_layouts/cp' %}")
            ->and($template)->toContain('<div id="fl-presets" class="fl-presets-host" data-boot="{{ bootJson|e(\'html_attr\') }}">')
            ->and($template)->toContain('{% block sidebar %}')
            ->and($template)->toContain("{% include 'fields-library/presets/_sidebar' %}")
            ->and(file_get_contents("{$root}/_sidebar.twig"))->toContain('boot.components|filter(c => c.group == \'library\' and c.category == category.key)')
            ->and($template)->toContain("{% set selectedSubnavItem = boot.section %}")
            ->and(PresetsCpController::TEMPLATE_INDEX)->toBe('fields-library/presets/index');
    });

    it('posts the create form to the same URL with the CSRF token and no write control while read-only', function () use ($root) {
        $template = file_get_contents("{$root}/new.twig");

        expect($template)->toContain('<form method="post" action="{{ cpUrl(action) }}"')
            ->and($template)->toContain('{{ csrfInput() }}')
            ->and($template)->toContain("{%- if canEdit %}\n\t\t\t\t<button type=\"submit\"")
            ->and($template)->toContain('disabled: not canEdit,')
            ->and(PresetsCpController::TEMPLATE_NEW)->toBe('fields-library/presets/new');
    });
});
