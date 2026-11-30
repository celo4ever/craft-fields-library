<?php

use celo4ever\fieldslibrary\presets\ApiActions;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\render\editor\BrandVars;
use celo4ever\fieldslibrary\render\editor\EditorBootstrap;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// The editor bootstrap (docs/specs/P4-CONTRACTS.md §2, API1), as GET api/editor/bootstrap answers it and the
// CP editor page inlines it, over the shipped components and presets.

const FL_EB_URLS = ['api' => '/admin/fields-library/api', 'preview' => '/admin/fields-library/preview', 'cp' => '/admin/fields-library', 'assetsModal' => '/admin/actions/element-selector-modals/body'];

// Pre:  none
// Post: returns [harness with every shipped preset installed, its bootstrap builder]
function fl_eb_stack(bool $canEdit = true): array
{
    $h = Harness::real();
    $report = $h->service->install();
    expect($report->ok())->toBeTrue();
    $h->canEdit = $canEdit;
    $brand = static fn (): array => ['vars' => ['--fl-primary-500' => '#4000ff'], 'fonts' => [['role' => 'principal', 'family' => 'Manrope', 'source' => 'google', 'href' => 'https://fonts.example/manrope']]];

    return [$h, new EditorBootstrap($h->manager(), $brand, FL_EB_URLS, ['name' => 'CRAFT_CSRF_TOKEN', 'token' => 'tok'])];
}

// Pre:  none
// Post: returns [status, body] as GET api/editor/bootstrap answers $boot's outcome
function fl_eb_build(EditorBootstrap $boot, string $component, ?string $presetUid = null): array
{
    return ApiEnvelope::fromOutcome($boot->build($component, $presetUid));
}

// Pre:  $result is ['status', 'body']
// Post: returns the body as the client receives it, objects decoded as arrays
function fl_eb_json(array $result): array
{
    return json_decode(ApiEnvelope::encode($result['body']), true, 512, JSON_THROW_ON_ERROR);
}

describe('bootstrap forms', function () {
    it('lists the forms plugin\'s forms, in its order, for a component with a form sample and for no other', function () {
        [$h] = fl_eb_stack();
        $brand = static fn (): array => ['vars' => [], 'fonts' => []];
        $csrf = ['name' => 'CRAFT_CSRF_TOKEN', 'token' => 'tok'];
        $boot = new EditorBootstrap($h->manager(), $brand, FL_EB_URLS, $csrf, null, static fn (): array => ['newsletter' => 'Newsletter', 'contact' => 'Contact']);

        expect(fl_eb_json(fl_eb_build($boot, 'form'))['data']['forms'])->toBe([['handle' => 'newsletter', 'name' => 'Newsletter'], ['handle' => 'contact', 'name' => 'Contact']])
            ->and(fl_eb_json(fl_eb_build($boot, 'hero'))['data'])->not->toHaveKey('forms')
            ->and(fl_eb_json(fl_eb_build(new EditorBootstrap($h->manager(), $brand, FL_EB_URLS, $csrf), 'form'))['data']['forms'])->toBe([]);
    });
});

describe('bootstrap shape', function () {
    it('holds the contract keys, the API payloads and the preset', function () {
        [$h, $boot] = fl_eb_stack();
        $api = new ApiActions($h->manager());
        $preset = $h->manager()->all('hero')[0];
        $result = fl_eb_build($boot, 'hero', $preset->uid);
        $data = fl_eb_json($result)['data'];

        expect($result['status'])->toBe(200)
            ->and(array_keys($data))->toBe(['registry', 'display', 'manifest', 'presets', 'refPresets', 'refRoots', 'brand', 'canEdit', 'urls', 'csrfTokenName', 'csrfToken', 'version', 'preset', 'review'])
            ->and($data['registry'])->toBe(fl_eb_json($api->controls())['data'])
            ->and($data['display'])->toBe($data['registry']['display'])
            ->and(array_keys($data['display']))->toBe(['bgSlots', 'breakpoints', 'groups', 'sectionLayout', 'sectionOverrides', 'stateSections', 'stateTriggers', 'values'])
            ->and($data['manifest'])->toBe(fl_eb_json($api->component('hero'))['data'])
            ->and(array_column($data['presets'], 'uid'))->toBe(array_column(fl_eb_json($api->presets('hero'))['data'], 'uid'))
            ->and($data['preset']['uid'])->toBe($preset->uid)
            ->and($data['preset']['version'])->toBe(PresetVersion::of($preset))
            ->and($data['brand'])->toBe(['vars' => ['--fl-primary-500' => '#4000ff'], 'fonts' => [['role' => 'principal', 'family' => 'Manrope', 'source' => 'google', 'href' => 'https://fonts.example/manrope']]])
            ->and($data['canEdit'])->toBeTrue()
            ->and($data['urls'])->toBe(FL_EB_URLS)
            ->and($data['csrfTokenName'])->toBe('CRAFT_CSRF_TOKEN')
            ->and($data['csrfToken'])->toBe('tok')
            ->and($data['version'])->toBe(EditorBootstrap::VERSION);
        foreach ($data['presets'] as $item) {
            $withoutVersion = $item;
            unset($withoutVersion['version']);
            expect($item['version'])->toBe(PresetVersion::of($h->manager()->byUid($item['uid'])))
                ->and($withoutVersion)->toBe(array_values(array_filter(fl_eb_json($api->presets('hero'))['data'], static fn (array $p): bool => $p['uid'] === $item['uid']))[0]);
        }
    });

    it('leaves preset out when none is asked for, and reports read-only', function () {
        [, $boot] = fl_eb_stack(false);
        $data = $boot->data('section');

        expect($data)->not->toHaveKey('preset')
            ->and($data['canEdit'])->toBeFalse();
    });

    it('carries the presets of every referenced component', function () {
        [$h, $boot] = fl_eb_stack();
        $nav = fl_eb_json(fl_eb_build($boot, 'nav'))['data']['refPresets'];
        $testimonials = fl_eb_json(fl_eb_build($boot, 'testimonials'))['data']['refPresets'];
        $section = fl_eb_build($boot, 'section')['body']['data']['refPresets'];

        expect(array_keys($nav))->toBe(['button-style', 'link-style'])
            ->and(array_column($nav['button-style'], 'uid'))->toBe(array_map(static fn ($p) => $p->uid, $h->manager()->all('button-style')))
            ->and($nav['button-style'][0])->toHaveKey('version')
            ->and(array_keys($testimonials))->toContain('testimonials-card')
            ->and(ApiEnvelope::encode(['x' => $section]))->toBe('{"x":{}}');
    });

    it('carries the root of each variant of every referenced component, as StyleRefs reads a style preset', function () {
        [$h, $boot] = fl_eb_stack();
        $nav = fl_eb_json(fl_eb_build($boot, 'nav'))['data'];
        $testimonials = fl_eb_json(fl_eb_build($boot, 'testimonials'))['data']['refRoots'];
        $card = $h->manager()->catalog()->component('testimonials-card');

        expect($nav['refRoots'])->toBe(['button-style' => ['default' => 'button'], 'link-style' => ['default' => 'link']])
            ->and(array_keys($nav['refRoots']))->toBe(array_keys($nav['refPresets']))
            ->and($testimonials['testimonials-card'])->toBe(array_combine($card->variantNames(), array_map(static fn (string $v): string => $card->nodeIds($v)[0], $card->variantNames())))
            ->and(ApiEnvelope::encode(['x' => fl_eb_build($boot, 'section')['body']['data']['refRoots']]))->toBe('{"x":{}}');
    });

    it('encodes empty maps as objects and the CP page JSON as the API data', function () {
        [, $boot] = fl_eb_stack();
        $data = $boot->data('hero');
        $json = EditorBootstrap::encode($data);

        expect($json)->toContain('"variants":{}')
            ->and(json_decode($json, true))->toBe(fl_eb_json(fl_eb_build($boot, 'hero'))['data']);
    });
});

describe('bootstrap errors', function () {
    it('answers 404 for an unknown component, an unknown uid and a uid of another component', function () {
        [$h, $boot] = fl_eb_stack();
        $buttonStyle = $h->manager()->all('button-style')[0]->uid;

        expect(fl_eb_json(fl_eb_build($boot, 'nope')))->toBe(['ok' => false, 'errors' => [['path' => 'component', 'code' => 'unknown_component', 'message' => "Unknown component 'nope'."]]])
            ->and(fl_eb_build($boot, 'nope')['status'])->toBe(404)
            ->and(fl_eb_build($boot, 'hero', '00000000-0000-4000-8000-999999999999')['status'])->toBe(404)
            ->and(fl_eb_build($boot, 'hero', $buttonStyle)['body']['errors'][0]['code'])->toBe('not_found')
            ->and($boot->data('hero', $buttonStyle))->toBeNull();
    });
});

describe('brand', function () {
    it('reads every --fl-* property of the :root rules of the brand CSS', function () {
        $css = "/* generated */\n@font-face { font-family: 'X'; src: url('x.woff2'); }\n:root {\n  /* primary */\n  --fl-primary-500: #4000ff;\n  --fl-gradient: linear-gradient(90deg, var(--fl-primary-500), var(--fl-secondary-500));\n  --fl-font-principal: 'Manrope', sans-serif;\n  --fl-text-h1: 56px;\n}\n:root { --fl-text-h1: 60px; }\n";

        expect(BrandVars::parseCss($css))->toBe([
            '--fl-primary-500' => '#4000ff',
            '--fl-gradient' => 'linear-gradient(90deg, var(--fl-primary-500), var(--fl-secondary-500))',
            '--fl-font-principal' => "'Manrope', sans-serif",
            '--fl-text-h1' => '60px',
        ])->and(BrandVars::parseCss(''))->toBe([]);
    });
});
