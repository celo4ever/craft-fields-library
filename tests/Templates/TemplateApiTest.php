<?php

use celo4ever\fieldslibrary\controllers\TemplatesController;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\templates\TemplateApiActions;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// The page templates' API (docs/specs/PAGE-TEMPLATES.md §4.1): the envelope {ok, data, errors, warnings} with each
// template's version, the presets' status codes (403 read-only, 404, 409 conflict, 400), and its gate.

it('lists, creates and reads templates, each with its version', function () {
    [$manager] = fl_tpl_manager();
    $api = new TemplateApiActions($manager);
    $created = $api->save(fl_tpl_body());
    $uid = $created['body']['data']['uid'];

    expect($created['status'])->toBe(200)
        ->and(array_keys($created['body']['data']))->toBe(['uid', 'handle', 'name', 'sortOrder', 'sections', 'version'])
        ->and($api->list()['body']['data'][0]['uid'])->toBe($uid)
        ->and($api->view($uid)['body']['data']['version'])->toBe($created['body']['data']['version'])
        ->and($api->view('66666666-6666-4666-8666-666666666666')['status'])->toBe(404);
});

it('answers a stale update with 409 and the current template, an invalid one with 400, and read-only with 403', function () {
    [$manager] = fl_tpl_manager();
    $api = new TemplateApiActions($manager);
    $saved = $api->save(fl_tpl_body())['body']['data'];
    $api->save(fl_tpl_body(['uid' => $saved['uid'], 'name' => 'Home page', PresetVersion::FIELD => $saved['version']]));
    $stale = $api->save(fl_tpl_body(['uid' => $saved['uid'], 'name' => 'Front', PresetVersion::FIELD => $saved['version']]));
    [$readOnly] = fl_tpl_manager(canEdit: false);

    expect($stale['status'])->toBe(409)
        ->and($stale['body']['data']['name'])->toBe('Home page')
        ->and($api->save(fl_tpl_body(['handle' => 'Bad handle']))['status'])->toBe(400)
        ->and((new TemplateApiActions($readOnly))->save(fl_tpl_body())['status'])->toBe(403);
});

it('validates without writing, even while read-only', function () {
    [$readOnly, $store] = fl_tpl_manager(canEdit: false);
    $api = new TemplateApiActions($readOnly);
    $valid = $api->validate(fl_tpl_body());

    expect($valid['status'])->toBe(200)
        ->and($valid['body']['data']['sections'][0]['modules'][0]['preset'])->toBe(FL_TPL_HERO)
        ->and($api->validate(fl_tpl_body(['name' => '']))['status'])->toBe(400)
        ->and($store->writes)->toBe([]);
});

it('deletes at the version the body sends, and answers 409 on a stale one', function () {
    [$manager] = fl_tpl_manager();
    $api = new TemplateApiActions($manager);
    $saved = $api->save(fl_tpl_body())['body']['data'];

    expect($api->delete($saved['uid'], [PresetVersion::FIELD => 'f00'])['status'])->toBe(409)
        ->and($api->delete($saved['uid'], [PresetVersion::FIELD => $saved['version']])['status'])->toBe(200)
        ->and($api->delete($saved['uid'], null)['status'])->toBe(404);
});

it('gates the API: the plugin permission first, then POST for the writes and validation', function () {
    expect(TemplatesController::gate('list', false, false)['status'])->toBe(403)
        ->and(TemplatesController::gate('list', false, true))->toBeNull()
        ->and(TemplatesController::gate('save', false, true)['status'])->toBe(405)
        ->and(TemplatesController::gate('delete', false, true)['status'])->toBe(405)
        ->and(TemplatesController::gate('validate', true, true))->toBeNull()
        ->and(array_keys(TemplatesController::cpUrlRules()))->toBe([
            'GET fields-library/templates',
            'GET fields-library/templates/new',
            'GET fields-library/templates/<uid:{uid}>',
            'GET fields-library/api/templates',
            'POST fields-library/api/templates',
            'POST fields-library/api/templates/validate',
            'GET fields-library/api/templates/<uid:{uid}>',
            'POST fields-library/api/templates/<uid:{uid}>/delete',
        ]);
});

it('offers the Section and every module to compose from, by name, each with its default preset', function () {
    $h = RenderHarness::make();
    $components = TemplatesController::components($h->engine->library()->all(), static fn (string $handle): ?Preset => $h->presets->defaultFor($handle));
    $handles = array_column($components['modules'], 'handle');
    $names = array_column($components['modules'], 'name');
    $sorted = $names;
    natcasesort($sorted);

    expect($components['section'])->toMatchArray(['handle' => 'section', 'name' => 'Section', 'defaultPreset' => $h->presets->defaultFor('section')->uid])
        ->and($handles)->toContain('hero', 'feature', 'cta', 'tabs', 'pricing')
        ->and($handles)->not->toContain('section', 'nav', 'footer', 'button-style')
        ->and($names)->toBe(array_values($sorted))
        ->and(array_keys($components['modules'][0]))->toBe(['handle', 'name', 'icon', 'defaultPreset']);
});

