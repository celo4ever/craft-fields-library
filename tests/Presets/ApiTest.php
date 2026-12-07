<?php

use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\presets\ApiActions;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\BatchReport;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\presets\WriteResult;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// The v2 API (docs/specs/P2-CONTRACTS.md §3): the {ok, data?, errors?, warnings?} envelope, the permission
// and read-only gate, the CP URL rules, and every endpoint run through ApiActions over the fakes.

// Pre:  $result is ['status', 'body']
// Post: returns the body as the client receives it (encoded, then decoded with objects as arrays)
function fl_api_json(array $result): array
{
    return json_decode(ApiEnvelope::encode($result['body']), true, 512, JSON_THROW_ON_ERROR);
}

// Pre:  none
// Post: returns the API actions over a fresh harness, and the harness
function fl_api(): array
{
    $h = Harness::make();

    return [new ApiActions($h->manager()), $h];
}

describe('envelope', function () {
    it('omits data and warnings when there are none', function () {
        expect(ApiEnvelope::success())->toBe(['ok' => true])
            ->and(ApiEnvelope::success(['a' => 1], ['careful']))->toBe(['ok' => true, 'data' => ['a' => 1], 'warnings' => ['careful']])
            ->and(ApiEnvelope::failure([ValidationOutcome::error('x', 'c', 'm')]))->toBe(['ok' => false, 'errors' => [['path' => 'x', 'code' => 'c', 'message' => 'm']]]);
    });

    it('carries only the contract keys', function () {
        $body = ApiEnvelope::failure([ValidationOutcome::error('', 'c', 'm')], ['w'], ['d' => 1]);

        expect(array_keys($body))->toBe(['ok', 'data', 'errors', 'warnings']);
    });

    it('encodes empty settings maps as {} and leaves slashes and unicode unescaped', function () {
        $preset = new Preset('00000000-0000-4000-8000-000000000001', 'promo', 'default', 'x', 'Café/Bar', 2, ['nodes' => [], 'toggles' => ['badge' => true]], 0);
        $json = ApiEnvelope::encode(ApiEnvelope::success(ApiEnvelope::presetData($preset)));

        expect($json)->toContain('"settings":{"nodes":{},"toggles":{"badge":true}}')
            ->and($json)->toContain('"name":"Café/Bar"');
    });

    it('maps error codes to statuses', function () {
        $e = static fn (string $code) => [ValidationOutcome::error('', $code, '')];

        expect(ApiEnvelope::statusFor($e('read_only')))->toBe(403)
            ->and(ApiEnvelope::statusFor($e('forbidden')))->toBe(403)
            ->and(ApiEnvelope::statusFor($e('not_found')))->toBe(404)
            ->and(ApiEnvelope::statusFor($e('unknown_component')))->toBe(404)
            ->and(ApiEnvelope::statusFor([...$e('not_found'), ...$e('required')]))->toBe(400)
            ->and(ApiEnvelope::statusFor($e('unknown_node')))->toBe(400);
    });

    it('wraps write results and batch reports', function () {
        $report = new BatchReport('import', true);
        $report->add(['action' => 'invalid', 'path' => 'presets[0]', 'errors' => [ValidationOutcome::error('handle', 'required', 'm')]]);

        expect(ApiEnvelope::fromWriteResult(WriteResult::failure([ValidationOutcome::error('uid', 'not_found', 'm')]))['status'])->toBe(404)
            ->and(fl_api_json(ApiEnvelope::fromReport($report))['errors'][0]['path'])->toBe('presets[0].handle')
            ->and(fl_api_json(ApiEnvelope::fromReport(new BatchReport('import', true))))->toBe(['ok' => true, 'data' => ['operation' => 'import', 'dryRun' => true, 'ok' => true, 'counts' => [], 'items' => []]])
            ->and(ApiEnvelope::encode(ApiEnvelope::fromReport(new BatchReport('import', true))['body']))->toContain('"counts":{}');
    });

    it('reads query flags', function () {
        foreach (['1', 'true', 'TRUE', 'yes', 'on', true] as $on) {
            expect(ApiEnvelope::flag($on))->toBeTrue();
        }
        foreach ([null, '', '0', 'false', 'no', 'off', [], false] as $off) {
            expect(ApiEnvelope::flag($off))->toBeFalse();
        }
    });
});

describe('access gate', function () {
    it('refuses every action, reads included, without the plugin permission', function () {
        foreach (['components', 'controls', 'presets', 'validate', 'create', 'import'] as $action) {
            $gate = ApiEnvelope::gate($action, true, false, true);

            expect($gate['status'])->toBe(403)->and($gate['body']['errors'][0]['code'])->toBe('forbidden');
        }
        expect(ApiEnvelope::PERMISSION)->toBe('accessPlugin-fields-library');
    });

    it('lets reads through in read-only mode', function () {
        foreach (['components', 'component', 'schema', 'controls', 'presets'] as $action) {
            expect(ApiEnvelope::gate($action, false, true, false))->toBeNull();
        }
        expect(ApiEnvelope::gate('validate', true, true, false))->toBeNull()
            ->and(ApiEnvelope::gate('import', true, true, false, true))->toBeNull();
    });

    it('refuses writes with 403 read_only and the reason while read-only', function () {
        foreach (['create', 'update', 'duplicate', 'delete', 'import'] as $action) {
            $gate = ApiEnvelope::gate($action, true, true, false);

            expect($gate['status'])->toBe(403)
                ->and($gate['body']['ok'])->toBeFalse()
                ->and($gate['body']['errors'][0]['code'])->toBe('read_only')
                ->and($gate['body']['errors'][0]['message'])->toContain('allowAdminChanges');
        }
    });

    it('answers 405 when a POST endpoint is reached another way', function () {
        foreach (ApiEnvelope::POST_ACTIONS as $action) {
            expect(ApiEnvelope::gate($action, false, true, true)['status'])->toBe(405);
        }
        expect(ApiEnvelope::gate('create', true, true, true))->toBeNull();
    });
});

describe('cpUrlRules', function () {
    it('routes the eleven §3 endpoints, the P4 editor bootstrap and the import line\'s endpoints with their verbs', function () {
        expect(array_keys(ApiController::cpUrlRules()))->toEqualCanonicalizing([
            'GET fields-library/api/editor/bootstrap',
            'GET fields-library/api/components',
            'GET fields-library/api/components/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>',
            'GET fields-library/api/components/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>/schema',
            'GET fields-library/api/controls',
            'GET fields-library/api/presets',
            'GET fields-library/api/presets/export',
            'POST fields-library/api/presets/validate',
            'POST fields-library/api/presets',
            'POST fields-library/api/presets/<uid:{uid}>',
            'POST fields-library/api/presets/<uid:{uid}>/duplicate',
            'POST fields-library/api/presets/<uid:{uid}>/delete',
            'POST fields-library/api/presets/import',
            'GET fields-library/api/reviews',
            'GET fields-library/api/presets/<uid:{uid}>/usage',
            'GET fields-library/api/presets/<uid:{uid}>/contexts',
            'POST fields-library/api/presets/<uid:{uid}>/review',
            'GET fields-library/api/assets/<uid:{uid}>',
            'GET fields-library/api/assets/<id:\\d+>',
            'GET fields-library/api/line/files',
            'GET fields-library/api/line/files/<fileKey:[A-Za-z0-9]+>',
            'POST fields-library/api/line/files/<fileKey:[A-Za-z0-9]+>/sync',
            'POST fields-library/api/line/files/<fileKey:[A-Za-z0-9]+>/forget',
            'POST fields-library/api/line/files/<fileKey:[A-Za-z0-9]+>/remove-imports',
            'GET fields-library/api/line/items/<fileKey:[A-Za-z0-9]+>/<node:\\d+-\\d+>',
            'GET fields-library/api/line/items/<fileKey:[A-Za-z0-9]+>/<node:\\d+-\\d+>/measure',
            'POST fields-library/api/line/items/<fileKey:[A-Za-z0-9]+>/<node:\\d+-\\d+>/check',
            'POST fields-library/api/line/items/<fileKey:[A-Za-z0-9]+>/<node:\\d+-\\d+>/verdict',
            'POST fields-library/api/line/items/<fileKey:[A-Za-z0-9]+>/<node:\\d+-\\d+>/problems',
            'POST fields-library/api/line/items/<fileKey:[A-Za-z0-9]+>/<node:\\d+-\\d+>/problems/<id:\\d+>/move',
            'POST fields-library/api/line/items/<fileKey:[A-Za-z0-9]+>/<node:\\d+-\\d+>/problems/<id:\\d+>/close',
            'POST fields-library/api/line/items/<fileKey:[A-Za-z0-9]+>/<node:\\d+-\\d+>/deliver',
            'POST fields-library/api/imports/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>/form',
            'POST fields-library/api/imports/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>/presets/<preset:[a-z0-9]+(?:-[a-z0-9]+)*>/drop',
            'POST fields-library/api/imports/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>/remove',
            'POST fields-library/api/structure/preview',
            'POST fields-library/api/structure/create',
            'POST fields-library/api/structure/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>/apply',
        ]);
    });

    it('points every rule at an existing action and agrees with the gate on POST', function () {
        foreach (ApiController::cpUrlRules() as $pattern => $route) {
            [$verb] = explode(' ', $pattern, 2);
            $action = substr($route, strlen(ApiController::ROUTE_PREFIX) + 1);

            expect(str_starts_with($route, 'fields-library/api/'))->toBeTrue()
                ->and(method_exists(ApiController::class, 'action' . str_replace(' ', '', ucwords(str_replace('-', ' ', $action)))))->toBeTrue()
                ->and(in_array($action, ApiEnvelope::POST_ACTIONS, true))->toBe($verb === 'POST');
        }
    });

    it('lists literal preset routes before the <uid> ones', function () {
        $patterns = array_keys(ApiController::cpUrlRules());
        $firstUid = min(array_keys(array_filter($patterns, fn ($p) => str_contains($p, '<uid:'))));

        expect(array_search('POST fields-library/api/presets/validate', $patterns))->toBeLessThan($firstUid)
            ->and(array_search('POST fields-library/api/presets/import', $patterns))->toBeLessThan($firstUid);
    });
});

describe('endpoints', function () {
    it('GET components lists summaries; GET components/<c> returns the normalized manifest or 404', function () {
        [$api] = fl_api();
        $list = fl_api_json($api->components());
        $promo = fl_api_json($api->component('promo'));

        expect($list['ok'])->toBeTrue()
            ->and(array_column($list['data'], 'handle'))->toEqualCanonicalizing(['promo', 'badge'])
            ->and(array_column($list['data'], 'variants', 'handle')['promo'])->toBe([['name' => 'default', 'label' => 'Promo'], ['name' => 'wide', 'label' => 'Wide']])
            ->and($promo['data']['handle'])->toBe('promo')
            ->and($promo['data']['variants']['default']['nodes'][0]['children'][2]['allowedGroups'])->toBe(['textColor', 'bgColor', 'padding', 'fontWeight'])
            ->and($api->component('ghost')['status'])->toBe(404)
            ->and(fl_api_json($api->component('ghost'))['errors'][0]['code'])->toBe('unknown_component');
    });

    it('encodes a component without toggles with toggles as {}', function () {
        [$api] = fl_api();

        expect(ApiEnvelope::encode($api->component('badge')['body']))->toContain('"toggles":{}');
    });

    it('GET components/<c>/schema returns the JSON Schema, or 404 for an unknown variant', function () {
        [$api] = fl_api();
        $schema = fl_api_json($api->schema('promo'));

        expect($schema['data']['$schema'])->toBe('https://json-schema.org/draft/2020-12/schema')
            ->and(array_keys($schema['data']['x-fl-variants']))->toBe(['default', 'wide'])
            ->and(fl_api_json($api->schema('promo', 'wide'))['data']['$ref'])->toBe('#/$defs/variant-wide')
            ->and($api->schema('promo', 'tall')['status'])->toBe(404)
            ->and($api->schema('ghost')['status'])->toBe(404);
    });

    it('GET controls returns the registry the components are validated against', function () {
        [$api, $h] = fl_api();
        $data = fl_api_json($api->controls())['data'];

        expect($data['hash'])->toBe($h->catalog->registry()->hash())
            ->and($data['order'])->toBe(['fontWeight', 'textColor', 'padding', 'display', 'bgColor']);
    });

    it('GET presets filters by component, uid and handle', function () {
        [$api, $h] = fl_api();
        $split = $h->create('promo', 'default', 'split')->preset;
        $h->create('badge', 'default', 'pill');

        expect(array_column(fl_api_json($api->presets())['data'], 'handle'))->toBe(['pill', 'split'])
            ->and(array_column(fl_api_json($api->presets('promo'))['data'], 'handle'))->toBe(['split'])
            ->and(array_column(fl_api_json($api->presets(null, $split->uid))['data'], 'handle'))->toBe(['split'])
            ->and(fl_api_json($api->presets('badge', $split->uid))['data'])->toBe([])
            ->and(array_column(fl_api_json($api->presets('promo', null, 'split'))['data'], 'uid'))->toBe([$split->uid])
            ->and($api->presets(null, null, 'split')['status'])->toBe(400)
            ->and(fl_api_json($api->presets(null, $split->uid))['data'][0])->toHaveKeys(['uid', 'component', 'variant', 'handle', 'name', 'settingsVersion', 'settings', 'sortOrder', 'source', 'shippedHash', 'modified'])
            ->and(fl_api_json($api->presets(null, $split->uid))['data'][0])->not->toHaveKey('legacyUid');
    });

    it('POST presets/validate returns canonical settings, or the errors under settings.', function () {
        [$api, $h] = fl_api();
        $ok = fl_api_json($api->validate(['component' => 'promo', 'variant' => 'default', 'settings' => ['nodes' => ['title' => ['style' => ['textColor' => 'white', 'fontWeight' => 'bold']]]]]));
        $bad = $api->validate(['component' => 'promo', 'variant' => 'default', 'settings' => ['nodes' => ['title' => ['style' => ['display' => 'flex']]]]]);

        expect($ok['data']['settings']['nodes']['title']['style'])->toBe(['fontWeight' => 'bold', 'textColor' => 'white'])
            ->and($ok['data']['settings']['toggles'])->toBe(['badge' => true])
            ->and($bad['status'])->toBe(400)
            ->and(fl_api_json($bad)['errors'][0])->toMatchArray(['path' => 'settings.nodes.title.style.display', 'code' => 'disallowed_group'])
            ->and($api->validate(['component' => 'promo'])['status'])->toBe(400)
            ->and(fl_api_json($api->validate(['component' => 'promo', 'variant' => 'tall', 'settings' => []]))['errors'][0]['path'])->toBe('variant')
            ->and($api->validate(['component' => 'ghost', 'variant' => 'default', 'settings' => []])['status'])->toBe(404)
            ->and($h->config->writes)->toBe([]);
    });

    it('POST presets creates a user preset; a taken uid or a bad body is a 400', function () {
        [$api, $h] = fl_api();
        $created = fl_api_json($api->create(['component' => 'promo', 'variant' => 'default', 'handle' => 'split', 'name' => 'Split', 'settings' => []]));

        expect($created['ok'])->toBeTrue()
            ->and($created['data']['source'])->toBe('user')
            ->and($created['data']['settings']['nodes'])->toBe([])
            ->and(ApiEnvelope::encode($api->presets()['body']))->toContain('"nodes":{}')
            ->and($api->create(['component' => 'promo', 'variant' => 'default', 'handle' => 'x', 'name' => 'X', 'settings' => [], 'uid' => $created['data']['uid']])['status'])->toBe(400)
            ->and(array_column(fl_api_json($api->create(['component' => 'promo', 'settings' => [1, 2]]))['errors'], 'path'))->toBe(['variant', 'handle', 'name', 'settings'])
            ->and($api->create('nope')['status'])->toBe(400)
            ->and(fl_api_json($api->create(['component' => 'promo', 'variant' => 'default', 'handle' => 'split', 'name' => 'Again', 'settings' => []]))['errors'][0]['code'])->toBe('handle_taken')
            ->and(count($h->repo->rows))->toBe(1);
    });

    it('POST presets/<uid> updates the given fields only; component and uid are immutable', function () {
        [$api, $h] = fl_api();
        $preset = $h->create('promo', 'default', 'split', ['options' => ['align' => 'center']])->preset;
        $updated = fl_api_json($api->update($preset->uid, ['name' => 'Renamed']));

        expect($updated['data']['name'])->toBe('Renamed')
            ->and($updated['data']['handle'])->toBe('split')
            ->and($updated['data']['settings']['options'])->toBe(['align' => 'center'])
            ->and(fl_api_json($api->update($preset->uid, ['settings' => []]))['data']['settings']['options'])->toBe(['align' => 'left'])
            ->and(fl_api_json($api->update($preset->uid, ['component' => 'badge']))['errors'][0]['code'])->toBe('immutable')
            ->and(fl_api_json($api->update($preset->uid, ['uid' => '00000000-0000-4000-8000-999999999999']))['errors'][0]['code'])->toBe('immutable')
            ->and($api->update('00000000-0000-4000-8000-999999999999', ['name' => 'x'])['status'])->toBe(404)
            ->and(fl_api_json($api->update($preset->uid, ['variant' => 'wide', 'settings' => ['nodes' => ['button' => ['extra' => 'x']]]]))['errors'][0]['code'])->toBe('unknown_node');
    });

    it('POST presets/<uid>/duplicate and /delete', function () {
        [$api, $h] = fl_api();
        $preset = $h->create('promo', 'default', 'split')->preset;
        $copy = fl_api_json($api->duplicate($preset->uid, []));
        $named = fl_api_json($api->duplicate($preset->uid, ['handle' => 'mine', 'name' => 'Mine']));
        $deleted = fl_api_json($api->delete($preset->uid));

        expect($copy['data']['handle'])->toBe('split-copy')
            ->and($named['data']['handle'])->toBe('mine')
            ->and($api->duplicate($preset->uid, ['handle' => 5])['status'])->toBe(400)
            ->and($deleted['data']['uid'])->toBe($preset->uid)
            ->and($api->delete($preset->uid)['status'])->toBe(404)
            ->and(count($h->repo->rows))->toBe(2);
    });

    it('POST presets/import dry-runs and imports', function () {
        [$api, $h] = fl_api();
        $payload = ['presets' => [['component' => 'badge', 'variant' => 'default', 'handle' => 'pill', 'name' => 'Pill', 'settings' => []]]];
        $dry = fl_api_json($api->import($payload, true));

        expect($dry['data']['dryRun'])->toBeTrue()
            ->and($dry['data']['counts'])->toBe(['create' => 1])
            ->and($h->repo->rows)->toBe([])
            ->and(fl_api_json($api->import($payload, false))['data']['counts'])->toBe(['create' => 1])
            ->and(count($h->repo->rows))->toBe(1)
            ->and($api->import(['presets' => [['component' => 'badge']]], true)['status'])->toBe(400);
    });

    it('GET presets/export answers the preset file of a component or a preset, read-only too, or 404', function () {
        [$api, $h] = fl_api();
        $pill = $h->create('badge', 'default', 'pill')->preset;
        $h->create('promo', 'default', 'split', ['nodes' => ['button' => ['ref' => $pill->uid]]]);
        $h->canEdit = false;
        $promo = fl_api_json($api->export('promo', null, 'Test site', '2026-11-24T18:00:00Z'));
        $one = fl_api_json($api->export(null, $pill->uid, 'Test site', '2026-11-24T18:00:00Z'));

        expect($promo['data']['schema'])->toBe('fields-library-presets@1')
            ->and(array_column($promo['data']['presets'], 'handle'))->toBe(['split', 'pill'])
            ->and(array_column($one['data']['presets'], 'handle'))->toBe(['pill'])
            ->and($api->export('nope', null, 'Test site', '2026-11-24T18:00:00Z')['status'])->toBe(404)
            ->and($api->export(null, '0f0f0f0f-0000-4000-8000-0000000000aa', 'Test site', '2026-11-24T18:00:00Z')['status'])->toBe(404);
    });

    it('returns 403 read_only from the actions too when read-only slips past the gate', function () {
        [$api, $h] = fl_api();
        $preset = $h->create('promo', 'default', 'split')->preset;
        $h->canEdit = false;

        expect($api->update($preset->uid, ['name' => 'x'])['status'])->toBe(403)
            ->and($api->delete($preset->uid)['status'])->toBe(403)
            ->and($api->import(['component' => 'badge', 'variant' => 'default', 'handle' => 'p', 'name' => 'P', 'settings' => []], false)['status'])->toBe(403);
    });
});
