<?php

use craft\helpers\StringHelper;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// services\Presets / PresetManager behaviour (docs/specs/P2-CONTRACTS.md §3): reads, the save checks,
// read-only mode, duplicate, delete and import — all over the in-memory fakes.

// Pre:  $result is a failed WriteResult
// Post: returns its errors as 'path:code' strings
function fl_pm_codes($result): array
{
    return array_map(static fn (array $e) => $e['path'] . ':' . $e['code'], $result->errors);
}

describe('reads', function () {
    it('gets presets by uid, by component + handle, and lists them by component in sortOrder', function () {
        $h = Harness::make();
        $b = $h->create('promo', 'default', 'b-one')->preset;
        $a = $h->create('promo', 'wide', 'a-two')->preset;
        $pill = $h->create('badge', 'default', 'pill')->preset;

        expect($h->service->getByUid($b->uid)->handle)->toBe('b-one')
            ->and($h->service->getByHandle('promo', 'a-two')->uid)->toBe($a->uid)
            ->and($h->service->getByHandle('badge', 'a-two'))->toBeNull()
            ->and(array_map(fn (Preset $p) => $p->handle, $h->service->getAll('promo')))->toBe(['b-one', 'a-two'])
            ->and(array_map(fn (Preset $p) => $p->handle, $h->service->getAll()))->toBe(['pill', 'b-one', 'a-two'])
            ->and([$b->sortOrder, $a->sortOrder, $pill->sortOrder])->toBe([0, 1, 0]);
    });

    it('returns settings in canonical order although the DB stores them ksorted', function () {
        $h = Harness::make();
        $uid = $h->create('promo', 'default', 'x', ['nodes' => ['title' => ['style' => ['textColor' => 'white', 'fontWeight' => 'bold']]]])->preset->uid;
        $row = $h->repo->rows[$uid];

        expect(array_keys($row->settings))->toBe(['nodes', 'options', 'refs', 'samples', 'toggles'])
            ->and(array_keys($h->service->getByUid($uid)->settings))->toBe(['nodes', 'toggles', 'options', 'refs', 'samples'])
            ->and(array_keys($h->service->getByUid($uid)->settings['nodes']['title']['style']))->toBe(['fontWeight', 'textColor']);
    });
});

describe('save', function () {
    it('generates a v4 uid, stamps the manifest settingsVersion and trims the name', function () {
        $h = Harness::make();
        $preset = $h->manager()->save(new Preset('', 'promo', 'default', 'split', '  Split  ', 99, []))->preset;

        expect($preset->uid)->toMatch('/^' . StringHelper::UUID_PATTERN . '$/D')
            ->and($preset->settingsVersion)->toBe(2)
            ->and($preset->name)->toBe('Split');
    });

    it('rejects bad handles, names, sources, unknown components and variants', function () {
        $h = Harness::make();
        $m = $h->manager();

        expect(fl_pm_codes($m->save(new Preset('', 'promo', 'default', 'Split', 'X', 1, []))))->toBe(['handle:invalid_value'])
            ->and(fl_pm_codes($m->save(new Preset('', 'promo', 'default', '', ' ', 1, []))))->toBe(['handle:required', 'name:required'])
            ->and(fl_pm_codes($m->save(new Preset('', 'promo', 'default', 'x', 'X', 1, [], null, 'magic'))))->toBe(['source:invalid_value'])
            ->and(fl_pm_codes($m->save(new Preset('', 'ghost', 'default', 'x', 'X', 1, []))))->toBe(['component:unknown_component'])
            ->and(fl_pm_codes($m->save(new Preset('', 'promo', 'tall', 'x', 'X', 1, []))))->toBe(['variant:unknown_variant'])
            ->and(fl_pm_codes($m->save(new Preset('not-a-uid', 'promo', 'default', 'x', 'X', 1, []))))->toBe(['uid:invalid_value'])
            ->and($h->config->writes)->toBe([]);
    });

    it('reports the manifest engine errors under settings.', function () {
        $h = Harness::make();
        $result = $h->create('promo', 'wide', 'x', [
            'nodes' => ['title' => ['style' => ['padding' => '4']], 'button' => ['extra' => 'x'], 'content' => ['bg' => ['image' => '11111111-1111-4111-8111-111111111111']]],
            'toggles' => ['badge' => 'yes'],
        ]);

        expect(fl_pm_codes($result))->toBe([
            'settings.nodes.title.style.padding:disallowed_group',
            'settings.nodes.button:unknown_node',
            'settings.nodes.content.bg:bg_not_allowed',
            'settings.toggles.badge:invalid_type',
        ]);
    });

    it('keeps handles unique per component, not across components', function () {
        $h = Harness::make();
        $h->create('promo', 'default', 'split');

        expect(fl_pm_codes($h->create('promo', 'wide', 'split')))->toBe(['handle:handle_taken'])
            ->and($h->create('badge', 'default', 'split')->ok)->toBeTrue();
    });

    it('does not let a preset move to another component', function () {
        $h = Harness::make();
        $preset = $h->create('promo', 'default', 'split')->preset;

        expect(fl_pm_codes($h->manager()->save($preset->with(['component' => 'badge']))))->toContain('component:immutable');
    });

    it('updates in place, keeping uid, source and sortOrder', function () {
        $h = Harness::make();
        $h->create('promo', 'default', 'first');
        $preset = $h->create('promo', 'default', 'split', [], 'Split', Preset::SOURCE_DEFAULT)->preset;
        $updated = $h->manager()->save($preset->with(['handle' => 'split-two', 'settings' => ['options' => ['align' => 'center']]]))->preset;

        expect([$updated->uid, $updated->source, $updated->sortOrder, $updated->handle])->toBe([$preset->uid, 'default', 1, 'split-two'])
            ->and($updated->settings['options'])->toBe(['align' => 'center']);
    });
});

describe('read-only mode (allowAdminChanges false)', function () {
    it('makes canEdit() false and refuses every write with read_only, writing nothing', function () {
        $h = Harness::make();
        $preset = $h->create('promo', 'default', 'split')->preset;
        $configWrites = $h->config->writes;
        $h->canEdit = false;

        expect($h->service->canEdit())->toBeFalse()
            ->and($h->service->save($preset->with(['name' => 'Other']))->hasErrorCode(PresetManager::E_READ_ONLY))->toBeTrue()
            ->and($h->service->delete($preset->uid)->hasErrorCode(PresetManager::E_READ_ONLY))->toBeTrue()
            ->and($h->service->duplicate($preset->uid)->hasErrorCode(PresetManager::E_READ_ONLY))->toBeTrue()
            ->and($h->service->import(['component' => 'badge', 'variant' => 'default', 'handle' => 'p', 'name' => 'P', 'settings' => []])->errors()[0]['code'])->toBe('read_only')
            ->and($h->config->writes)->toBe($configWrites);
    });

    it('still validates and dry-runs imports', function () {
        $h = Harness::make();
        $h->canEdit = false;
        $payload = ['component' => 'badge', 'variant' => 'default', 'handle' => 'p', 'name' => 'P', 'settings' => []];

        expect($h->service->validateSettings('promo', 'default', [])->ok())->toBeTrue()
            ->and($h->service->validatePayload($payload)->ok())->toBeTrue()
            ->and($h->service->import($payload, true)->counts())->toBe(['create' => 1]);
    });
});

describe('duplicate', function () {
    it("copies as a 'user' preset with '-copy' handles and ' (copy)' names, dropping shippedHash", function () {
        $h = Harness::make();
        $original = $h->manager()->save(new Preset('', 'promo', 'default', 'split', 'Split', 1, ['options' => ['align' => 'center']], null, Preset::SOURCE_DEFAULT, str_repeat('a', 40)))->preset;

        $copy = $h->manager()->duplicate($original->uid)->preset;
        $copy2 = $h->manager()->duplicate($original->uid)->preset;
        $named = $h->manager()->duplicate($original->uid, 'mine', 'Mine')->preset;

        expect([$copy->handle, $copy->name, $copy->source, $copy->shippedHash])->toBe(['split-copy', 'Split (copy)', 'user', null])
            ->and($copy->uid)->not->toBe($original->uid)
            ->and($copy->settings)->toBe($original->settings)
            ->and($copy2->handle)->toBe('split-copy-2')
            ->and([$named->handle, $named->name])->toBe(['mine', 'Mine']);
    });

    it('reports not_found for an unknown uid', function () {
        expect(fl_pm_codes(Harness::make()->manager()->duplicate('00000000-0000-4000-8000-999999999999')))->toBe(['uid:not_found']);
    });
});

describe('delete', function () {
    it('refuses with in_use while presets still reference it, writing nothing, and deletes once they stop', function () {
        $h = Harness::make();
        $badge = $h->create('badge', 'default', 'pill')->preset;
        $user = $h->create('promo', 'default', 'uses-it', ['refs' => ['card' => $badge->uid], 'nodes' => ['button' => ['ref' => $badge->uid]]])->preset;
        $writes = $h->config->writes;

        $result = $h->manager()->delete($badge->uid);

        expect($result->ok)->toBeFalse()
            ->and(fl_pm_codes($result))->toBe(['uid:in_use'])
            ->and($result->errors[0]['message'])->toBe('The badge preset “Pill” is still used by 1 preset. Change it to another preset first.')
            ->and(array_map(static fn (array $u): array => [$u['handle'], $u['via'], $u['paths']], $result->usage['presets']))->toBe([
                ['uses-it', 'ref', ['nodes.button.ref']],
                ['uses-it', 'refs', ['refs.card']],
            ])
            ->and($h->manager()->deleteRefusal($badge->uid)?->errors)->toBe($result->errors)
            ->and($h->config->writes)->toBe($writes)
            ->and($h->manager()->byUid($badge->uid))->not->toBeNull();

        expect($h->manager()->delete($user->uid)->ok)->toBeTrue()
            ->and($h->manager()->deleteRefusal($badge->uid))->toBeNull()
            ->and($h->manager()->delete($badge->uid)->ok)->toBeTrue()
            ->and($h->manager()->byUid($badge->uid))->toBeNull();
    });

    it('reports not_found for an unknown uid', function () {
        expect(fl_pm_codes(Harness::make()->manager()->delete('00000000-0000-4000-8000-999999999999')))->toBe(['uid:not_found']);
    });
});

describe('import', function () {
    it("creates new presets with source 'import' and updates existing ones by uid or component + handle", function () {
        $h = Harness::make();
        $existing = $h->create('promo', 'default', 'split', [], 'Split', Preset::SOURCE_DEFAULT)->preset;

        $report = $h->manager()->import(['presets' => [
            ['component' => 'promo', 'variant' => 'default', 'handle' => 'split', 'name' => 'Split v2', 'settings' => ['options' => ['align' => 'center']]],
            ['component' => 'badge', 'variant' => 'default', 'handle' => 'pill', 'name' => 'Pill', 'settings' => [], 'uid' => '7b0c3e4a-1d2f-4a5b-9c6d-7e8f9a0b1c2d'],
        ]]);

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items(), 'action'))->toBe(['update', 'create'])
            ->and($h->manager()->byUid($existing->uid)->name)->toBe('Split v2')
            ->and($h->manager()->byUid($existing->uid)->source)->toBe('default')
            ->and($h->manager()->byUid('7b0c3e4a-1d2f-4a5b-9c6d-7e8f9a0b1c2d')->source)->toBe('import');
    });

    it('writes nothing when any entry is invalid, and reports every entry', function () {
        $h = Harness::make();
        $report = $h->manager()->import([
            ['component' => 'badge', 'variant' => 'default', 'handle' => 'ok', 'name' => 'Ok', 'settings' => []],
            ['component' => 'badge', 'variant' => 'default', 'handle' => 'bad', 'name' => 'Bad', 'settings' => ['nodes' => ['nope' => []]]],
            ['component' => 'badge', 'variant' => 'default', 'handle' => 'ok', 'name' => 'Dup', 'settings' => []],
            ['variant' => 'default', 'handle' => 'x', 'name' => 'X'],
        ]);

        expect($report->ok())->toBeFalse()
            ->and(array_column($report->items(), 'action'))->toBe(['create', 'invalid', 'invalid', 'invalid'])
            ->and($report->allErrors())->toContain(['path' => 'presets[1].settings.nodes.nope', 'code' => 'unknown_node', 'message' => "Variant 'default' has no node 'nope'."])
            ->and(array_column($report->allErrors(), 'path'))->toContain('presets[2].handle', 'presets[3].component', 'presets[3].settings')
            ->and($h->config->writes)->toBe([]);
    });

    it('rejects payloads that are not a preset, a list or {presets: [...]}', function () {
        $h = Harness::make();

        expect($h->manager()->import('nope')->errors()[0]['code'])->toBe('invalid_type')
            ->and($h->manager()->import(['presets' => 'x'])->errors()[0]['path'])->toBe('presets')
            ->and($h->manager()->import([])->ok())->toBeFalse();
    });
});
