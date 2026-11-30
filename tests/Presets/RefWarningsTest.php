<?php

use celo4ever\fieldslibrary\console\controllers\PresetsController;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\tests\Presets\Support\Manifests;
use yii\console\ExitCode;

// Reference warnings (docs/specs/P2-CONTRACTS.md §7.2): a node ref or a top-level ref that names a preset of
// a component the manifest does not allow there, or no preset at all, is a non-blocking warning
// {path, code, message} in validate, create, update, duplicate, import and install, and in the console
// output. In the inline manifests, promo's refs.card and its button node's styleRef both accept 'badge'.

const FL_RW_MISSING = '0d0d0d0d-0000-4000-8000-00000000dead';

// Pre:  $result is ['status', 'body']
// Post: returns the body as the client receives it (encoded, then decoded with objects as arrays)
function fl_rw_json(array $result): array
{
    return json_decode(ApiEnvelope::encode($result['body']), true, 512, JSON_THROW_ON_ERROR);
}

// Pre:  none
// Post: returns the expected warning entry
function fl_rw_warning(string $path, string $code, string $message): array
{
    return ['path' => $path, 'code' => $code, 'message' => $message];
}

// Pre:  $uid is the uid of the promo preset 'other'
// Post: returns the ref_wrong_component warning for promo's refs.card at $prefix
function fl_rw_wrong_card(string $uid, string $prefix = 'settings.'): array
{
    return fl_rw_warning("{$prefix}refs.card", PresetManager::W_REF_WRONG_COMPONENT, "References the promo preset 'other' ({$uid}); ref 'card' expects a badge preset.");
}

// Pre:  none
// Post: returns the dangling_ref warning for $uid at $path
function fl_rw_dangling(string $path, string $uid = FL_RW_MISSING): array
{
    return fl_rw_warning($path, PresetManager::W_DANGLING_REF, "References preset {$uid}, which does not exist.");
}

// Pre:  none
// Post: returns a harness holding a badge preset 'pill' and a promo preset 'other', and both presets
function fl_rw_setup(): array
{
    $h = Harness::make();

    return [$h, $h->create('badge', 'default', 'pill')->preset, $h->create('promo', 'default', 'other')->preset];
}

// Pre:  none
// Post: returns the inline manifests with promo's ref and button styleRef pointing at 'zeta' (a badge
//       clone), so a promo shipped file that references a zeta one comes first in install order
function fl_rw_forward_manifests(): array
{
    $promo = Manifests::promo();
    $promo['refs']['card']['component'] = 'zeta';
    $promo['variants']['default']['nodes'][0]['children'][2]['styleRef'] = ['zeta'];
    $zeta = Manifests::badge();
    $zeta['handle'] = 'zeta';
    $zeta['name'] = 'Zeta';

    return ['promo' => $promo, 'zeta' => $zeta];
}

describe('the checks', function () {
    it('warns when a node ref names a preset of a component outside its styleRef list', function () {
        [$h, , $other] = fl_rw_setup();
        $outcome = $h->manager()->validateSettings('promo', 'default', ['nodes' => ['button' => ['ref' => $other->uid]]]);

        expect($outcome->ok())->toBeTrue()
            ->and($outcome->warnings())->toBe([fl_rw_warning('nodes.button.ref', 'ref_wrong_component', "References the promo preset 'other' ({$other->uid}); node 'button' only accepts presets of badge.")]);
    });

    it("warns when a top-level ref names a preset of another component than the manifest ref's", function () {
        [$h, , $other] = fl_rw_setup();
        $outcome = $h->manager()->validateSettings('promo', 'default', ['refs' => ['card' => $other->uid]]);

        expect($outcome->ok())->toBeTrue()->and($outcome->warnings())->toBe([fl_rw_wrong_card($other->uid, '')]);
    });

    it('warns when a ref uid matches no stored preset', function () {
        [$h] = fl_rw_setup();
        $outcome = $h->manager()->validateSettings('promo', 'default', ['nodes' => ['button' => ['ref' => FL_RW_MISSING]], 'refs' => ['card' => FL_RW_MISSING]]);

        expect($outcome->ok())->toBeTrue()
            ->and($outcome->warnings())->toBe([fl_rw_dangling('nodes.button.ref'), fl_rw_dangling('refs.card')]);
    });

    it('gives no warning for refs that name presets of the allowed component', function () {
        [$h, $pill] = fl_rw_setup();
        $outcome = $h->manager()->validateSettings('promo', 'default', ['nodes' => ['button' => ['ref' => $pill->uid]], 'refs' => ['card' => $pill->uid]]);

        expect($outcome->ok())->toBeTrue()->and($outcome->warnings())->toBe([]);
    });

    it('matches a same-batch uid whatever its letter case', function () {
        [$h] = fl_rw_setup();
        $prepared = $h->manager()->prepare(
            new Preset('', 'promo', 'default', 'x', 'X', 1, ['refs' => ['card' => strtoupper(FL_RW_MISSING)]]),
            [FL_RW_MISSING => ['component' => 'badge', 'handle' => 'b']],
        );

        expect($prepared->ok)->toBeTrue()->and($prepared->warnings)->toBe([]);
    });

    it('reports errors, not ref warnings, for settings that do not validate', function () {
        [$h, , $other] = fl_rw_setup();
        $outcome = $h->manager()->validateSettings('promo', 'default', ['refs' => ['card' => $other->uid], 'nodes' => ['nope' => ['extra' => 'x']]]);

        expect($outcome->ok())->toBeFalse()->and($outcome->warnings())->toBe([]);
    });
});

describe('warnings never block, and surface in every write', function () {
    it('saves through the manager with the warnings under settings.', function () {
        [$h, , $other] = fl_rw_setup();
        $result = $h->create('promo', 'default', 'uses-other', ['refs' => ['card' => $other->uid], 'nodes' => ['button' => ['ref' => FL_RW_MISSING]]]);

        expect($result->ok)->toBeTrue()
            ->and($result->warnings)->toBe([fl_rw_dangling('settings.nodes.button.ref'), fl_rw_wrong_card($other->uid)])
            ->and($h->repo->findByUid($result->preset->uid)->settings['refs']['card'])->toBe($other->uid);
    });

    it('carries them in the API envelope of validate, create, update and duplicate', function () {
        [$h, $pill, $other] = fl_rw_setup();
        $api = $h->api();
        $wrong = ['refs' => ['card' => $other->uid]];

        $validated = $api->validate(['component' => 'promo', 'variant' => 'default', 'settings' => $wrong]);
        $created = $api->create(['component' => 'promo', 'variant' => 'default', 'handle' => 'wrong', 'name' => 'Wrong', 'settings' => $wrong]);
        $clean = fl_rw_json($api->create(['component' => 'promo', 'variant' => 'default', 'handle' => 'clean', 'name' => 'Clean', 'settings' => ['refs' => ['card' => $pill->uid]]]));
        $updated = $api->update($clean['data']['uid'], ['settings' => $wrong]);
        $duplicated = $api->duplicate(fl_rw_json($created)['data']['uid'], []);

        foreach ([$validated, $created, $updated, $duplicated] as $response) {
            expect($response['status'])->toBe(200)
                ->and(fl_rw_json($response)['ok'])->toBeTrue()
                ->and(fl_rw_json($response)['warnings'])->toBe([fl_rw_wrong_card($other->uid)]);
        }
        expect($clean)->not->toHaveKey('warnings')
            ->and(count($h->repo->rows))->toBe(5);
    });

    it('keeps the warnings next to the errors when a write fails for another reason', function () {
        [$h, , $other] = fl_rw_setup();
        $body = fl_rw_json($h->api()->create(['component' => 'promo', 'variant' => 'default', 'handle' => 'other', 'name' => 'Taken', 'settings' => ['refs' => ['card' => $other->uid]]]));

        expect($body['ok'])->toBeFalse()
            ->and($body['errors'][0]['code'])->toBe('handle_taken')
            ->and($body['warnings'])->toBe([fl_rw_wrong_card($other->uid)]);
    });

    it('puts them on import items and in the envelope, dry run and real', function () {
        [$h, , $other] = fl_rw_setup();
        $payload = ['presets' => [['component' => 'promo', 'variant' => 'default', 'handle' => 'imported', 'name' => 'Imported', 'settings' => ['refs' => ['card' => $other->uid]]]]];

        foreach ([true, false] as $dryRun) {
            $body = fl_rw_json($h->api()->import($payload, $dryRun));

            expect($body['ok'])->toBeTrue()
                ->and($body['data']['items'][0]['warnings'])->toBe([fl_rw_wrong_card($other->uid)])
                ->and($body['warnings'])->toBe([fl_rw_wrong_card($other->uid, 'presets[0].settings.')]);
        }
        expect($h->manager()->byHandle('promo', 'imported'))->not->toBeNull();
    });
});

describe('same-batch references', function () {
    it('resolves an import ref to a later entry of the payload, dry run and real', function () {
        $h = Harness::make();
        $pillUid = '7b0c3e4a-1d2f-4a5b-9c6d-7e8f9a0b1c2d';
        $payload = [
            ['component' => 'promo', 'variant' => 'default', 'handle' => 'first', 'name' => 'First', 'settings' => ['refs' => ['card' => $pillUid], 'nodes' => ['button' => ['ref' => $pillUid]]]],
            ['component' => 'badge', 'variant' => 'default', 'handle' => 'pill', 'name' => 'Pill', 'settings' => [], 'uid' => $pillUid],
        ];

        $dry = $h->manager()->import($payload, true);
        expect($dry->ok())->toBeTrue()->and($dry->allWarnings())->toBe([])->and($h->repo->rows)->toBe([]);

        $real = $h->manager()->import($payload);
        expect($real->ok())->toBeTrue()
            ->and($real->allWarnings())->toBe([])
            ->and(array_column($real->items(), 'action'))->toBe(['create', 'create'])
            ->and($h->manager()->byHandle('promo', 'first')->settings['refs']['card'])->toBe($pillUid);
    });

    it('still checks the component of a same-batch target, and warns on uids neither stored nor in the payload', function () {
        $h = Harness::make();
        $promoUid = '7b0c3e4a-1d2f-4a5b-9c6d-7e8f9a0b1c2e';
        $report = $h->manager()->import([
            ['component' => 'promo', 'variant' => 'default', 'handle' => 'first', 'name' => 'First', 'settings' => ['refs' => ['card' => $promoUid], 'nodes' => ['button' => ['ref' => FL_RW_MISSING]]]],
            ['component' => 'promo', 'variant' => 'default', 'handle' => 'other', 'name' => 'Other', 'settings' => [], 'uid' => $promoUid],
        ], true);

        expect($report->items()[0]['warnings'])->toBe([fl_rw_dangling('settings.nodes.button.ref'), fl_rw_wrong_card($promoUid)])
            ->and($report->items()[1])->not->toHaveKey('warnings');
    });

    it('resolves an install ref to a preset a later shipped file adds, dry run and real', function () {
        $h = Harness::make(fl_rw_forward_manifests());
        $pillUid = StableUid::forComponentPreset('zeta', 'pill');
        $dir = Harness::shippedDir([
            'promo/split.json' => ['name' => 'Split', 'variant' => 'default', 'settings' => ['refs' => ['card' => $pillUid], 'nodes' => ['button' => ['ref' => $pillUid]]]],
            'zeta/pill.json' => ['name' => 'Pill', 'variant' => 'default', 'settings' => []],
        ]);
        $shipped = ShippedPresets::load($dir);
        expect(array_column($shipped, 'component'))->toBe(['promo', 'zeta']);

        $dry = $h->manager()->install($shipped, true);
        expect($dry->counts())->toBe(['add' => 2])->and($dry->allWarnings())->toBe([]);

        $real = $h->manager()->install($shipped);
        expect($real->counts())->toBe(['add' => 2])
            ->and($real->allWarnings())->toBe([])
            ->and($h->manager()->byHandle('promo', 'split')->settings['refs']['card'])->toBe($pillUid)
            ->and($h->manager()->install($shipped)->counts())->toBe(['unchanged' => 2]);
    });

    it('warns on an install ref to a preset neither stored nor added, and still installs it', function () {
        $h = Harness::make(fl_rw_forward_manifests());
        $ghost = StableUid::forComponentPreset('zeta', 'ghost');
        $report = $h->manager()->install(ShippedPresets::load(Harness::shippedDir([
            'promo/split.json' => ['name' => 'Split', 'variant' => 'default', 'settings' => ['refs' => ['card' => $ghost]]],
        ])));

        expect($report->ok())->toBeTrue()
            ->and($report->items()[0]['action'])->toBe('add')
            ->and($report->items()[0]['warnings'])->toBe([fl_rw_dangling('settings.refs.card', $ghost)])
            ->and($report->allWarnings())->toBe([fl_rw_dangling('promo/presets/split.json.settings.refs.card', $ghost)])
            ->and($h->manager()->byHandle('promo', 'split'))->not->toBeNull();
    });

    it('installs every real shipped preset into an empty store without a single ref warning', function () {
        $h = Harness::real();
        $shipped = ShippedPresets::load(Harness::shippedComponentsDir());
        $withRefs = array_filter($shipped, static fn (array $e) => ($e['settings']['refs'] ?? []) !== [] || str_contains((string) json_encode($e['settings']), '"ref":'));

        $dry = $h->manager()->install($shipped, true);
        $real = $h->manager()->install($shipped);

        expect(count($shipped))->toBe(90)
            ->and(count($withRefs))->toBeGreaterThan(0)
            ->and($dry->counts())->toBe(['add' => 90])
            ->and($dry->allWarnings())->toBe([])
            ->and($real->counts())->toBe(['add' => 90])
            ->and($real->allWarnings())->toBe([])
            ->and($h->manager()->install($shipped, true)->counts())->toBe(['unchanged' => 90]);
    });
});

describe('the verifier repro over the real components', function () {
    it('warns for testimonials/grid with refs.card set to a hero preset, through validate, create, update and import', function () {
        $h = Harness::real();
        $api = $h->api();
        $hero = $h->create('hero', 'default', 'split')->preset;
        $card = $h->create('testimonials-card', 'dark', 'dark')->preset;
        $expected = fl_rw_warning('settings.refs.card', 'ref_wrong_component', "References the hero preset 'split' ({$hero->uid}); ref 'card' expects a testimonials-card preset.");
        $wrong = ['refs' => ['card' => $hero->uid]];
        $grid = ['component' => 'testimonials', 'variant' => 'grid', 'name' => 'Grid'];

        $validated = fl_rw_json($api->validate($grid + ['settings' => $wrong]));
        $created = fl_rw_json($api->create($grid + ['handle' => 'grid', 'settings' => $wrong]));
        $fine = fl_rw_json($api->create($grid + ['handle' => 'fine', 'settings' => ['refs' => ['card' => $card->uid]]]));
        $updated = fl_rw_json($api->update($fine['data']['uid'], ['settings' => $wrong]));
        $dryImport = fl_rw_json($api->import(['presets' => [$grid + ['handle' => 'imported', 'settings' => $wrong]]], true));
        $import = fl_rw_json($api->import(['presets' => [$grid + ['handle' => 'imported', 'settings' => $wrong]]], false));

        expect($validated['warnings'])->toBe([$expected])
            ->and($created['ok'])->toBeTrue()
            ->and($created['warnings'])->toBe([$expected])
            ->and($fine)->not->toHaveKey('warnings')
            ->and($updated['warnings'])->toBe([$expected])
            ->and($dryImport['data']['items'][0]['warnings'])->toBe([$expected])
            ->and($import['data']['items'][0]['warnings'])->toBe([$expected])
            ->and($import['warnings'][0]['path'])->toBe('presets[0].settings.refs.card');
    });
});

describe('console output', function () {
    it('prints the warnings in the --json envelope and in the text report, and keeps exit code OK', function () {
        [$h, , $other] = fl_rw_setup();
        $file = ['presets' => [['component' => 'promo', 'variant' => 'default', 'handle' => 'imported', 'name' => 'Imported', 'settings' => ['refs' => ['card' => $other->uid]]]]];
        $reports = [
            'validate' => $h->service->validatePayload($file),
            'import --dry-run' => $h->service->import($file, true),
            'import' => $h->service->import($file),
        ];

        foreach ($reports as $command => $report) {
            $json = PresetsController::renderReport($report, true);
            $text = PresetsController::renderReport($report, false);
            $body = json_decode($json['output'][0][1], true, 512, JSON_THROW_ON_ERROR);

            expect($json['exit'])->toBe(ExitCode::OK, $command)
                ->and(count($json['output']))->toBe(1)
                ->and($json['output'][0][0])->toBe('stdout')
                ->and($body['warnings'])->toBe([fl_rw_wrong_card($other->uid, 'presets[0].settings.')])
                ->and($body['data']['items'][0]['warnings'])->toBe([fl_rw_wrong_card($other->uid)])
                ->and($text['exit'])->toBe(ExitCode::OK)
                ->and($text['output'])->toContain(['stdout', "    warning [ref_wrong_component] settings.refs.card: References the promo preset 'other' ({$other->uid}); ref 'card' expects a badge preset.\n"]);
        }
    });

    it('prints install warnings the same way', function () {
        $h = Harness::make(fl_rw_forward_manifests());
        $ghost = StableUid::forComponentPreset('zeta', 'ghost');
        $report = $h->service->getManager()->install(ShippedPresets::load(Harness::shippedDir([
            'promo/split.json' => ['name' => 'Split', 'variant' => 'default', 'settings' => ['refs' => ['card' => $ghost]]],
        ])), true);

        $body = json_decode(PresetsController::renderReport($report, true)['output'][0][1], true, 512, JSON_THROW_ON_ERROR);
        $text = PresetsController::renderReport($report, false);

        expect($body['ok'])->toBeTrue()
            ->and($body['warnings'])->toBe([fl_rw_dangling('promo/presets/split.json.settings.refs.card', $ghost)])
            ->and($text['exit'])->toBe(ExitCode::OK)
            ->and($text['output'])->toContain(['stdout', "    warning [dangling_ref] settings.refs.card: References preset {$ghost}, which does not exist.\n"]);
    });

    it('formats one issue as [code] path: message', function () {
        expect(PresetsController::issueLine(['path' => 'settings.refs.card', 'code' => 'dangling_ref', 'message' => 'M.']))->toBe('[dangling_ref] settings.refs.card: M.')
            ->and(PresetsController::issueLine(['path' => '', 'code' => 'read_only', 'message' => 'M.']))->toBe('[read_only] M.');
    });
});
