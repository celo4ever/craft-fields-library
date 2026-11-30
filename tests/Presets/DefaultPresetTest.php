<?php

use celo4ever\fieldslibrary\presets\ApiActions;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// The preset-level isDefault flag (docs/specs/P2-CONTRACTS.md §6.3): at most one default per component,
// kept by save() rewriting the previous default's Project Config entry in the same request, and
// Presets::defaultFor() for the P3 renderer.

// Pre:  $h is a harness
// Post: returns the uids of $component's presets flagged isDefault in the DB cache
function fl_dp_defaults(Harness $h, string $component): array
{
    return array_map(fn (Preset $p) => $p->uid, $h->repo->findDefaults($component));
}

// Pre:  $h is a harness
// Post: returns the isDefault value of preset $uid in Project Config
function fl_dp_config(Harness $h, Preset $preset): mixed
{
    return $h->config->values[$preset->path()]['isDefault'] ?? null;
}

describe('defaultFor', function () {
    it('returns null while a component has no default, and the default once one is saved', function () {
        $h = Harness::make();
        $h->create('badge', 'default', 'pill');
        expect($h->service->defaultFor('badge'))->toBeNull();

        $solid = $h->manager()->save(new Preset('', 'badge', 'default', 'solid', 'Solid', 1, ['nodes' => ['root' => ['style' => ['textColor' => 'white']]]], isDefault: true))->preset;

        expect($h->service->defaultFor('badge')->uid)->toBe($solid->uid)
            ->and($h->service->defaultFor('badge')->settings['nodes']['root']['style'])->toBe(['textColor' => 'white'])
            ->and($h->service->defaultFor('promo'))->toBeNull();
    });

    it('picks the first by sortOrder when Project Config arrives with several', function () {
        $h = Harness::make();
        foreach (['b' => 5, 'a' => 2] as $handle => $sortOrder) {
            $h->config->applyExternal("fieldsLibrary.componentPresets.badge.00000000-0000-4000-8000-00000000000{$sortOrder}", [
                'handle' => $handle, 'name' => strtoupper($handle), 'variant' => 'default', 'sortOrder' => $sortOrder, 'isDefault' => true,
            ]);
        }

        expect($h->service->defaultFor('badge')->handle)->toBe('a');
    });
});

describe('save keeps at most one default per component', function () {
    it('clears the previous default by rewriting its Project Config entry in the same request', function () {
        $h = Harness::make();
        $first = $h->manager()->save(new Preset('', 'badge', 'default', 'first', 'First', 1, [], isDefault: true))->preset;
        $other = $h->manager()->save(new Preset('', 'promo', 'default', 'promo-default', 'Promo default', 1, [], isDefault: true))->preset;
        $writes = count($h->config->writes);

        $result = $h->manager()->save(new Preset('', 'badge', 'default', 'second', 'Second', 1, [], isDefault: true));
        $second = $result->preset;
        $newWrites = array_slice($h->config->writes, $writes);

        expect($result->ok)->toBeTrue()
            ->and(array_column($newWrites, 1))->toBe([$first->path(), $second->path()])
            ->and(fl_dp_config($h, $first))->toBeFalse()
            ->and(fl_dp_config($h, $second))->toBeTrue()
            ->and(fl_dp_defaults($h, 'badge'))->toBe([$second->uid])
            ->and(fl_dp_defaults($h, 'promo'))->toBe([$other->uid])
            ->and($result->warnings)->toHaveCount(1)
            ->and($result->warnings[0])->toMatchArray(['path' => 'isDefault', 'code' => 'default_replaced'])
            ->and($result->warnings[0]['message'])->toContain('badge/first')->toContain('no longer the default');
    });

    it('makes an existing preset the default through an update', function () {
        $h = Harness::make();
        $first = $h->manager()->save(new Preset('', 'badge', 'default', 'first', 'First', 1, [], isDefault: true))->preset;
        $pill = $h->create('badge', 'default', 'pill')->preset;

        $h->manager()->save($pill->with(['isDefault' => true]));

        expect(fl_dp_defaults($h, 'badge'))->toBe([$pill->uid])
            ->and($h->manager()->byUid($first->uid)->isDefault)->toBeFalse()
            ->and($h->manager()->byUid($first->uid)->settings)->toBe($first->settings);
    });

    it('rewrites nothing else when the default is saved again or a non-default is saved', function () {
        $h = Harness::make();
        $default = $h->manager()->save(new Preset('', 'badge', 'default', 'first', 'First', 1, [], isDefault: true))->preset;
        $h->create('badge', 'default', 'pill');
        $writes = count($h->config->writes);

        $h->manager()->save($default->with(['name' => 'First renamed']));
        $plain = $h->create('badge', 'default', 'plain')->preset;

        expect(array_column(array_slice($h->config->writes, $writes), 1))->toBe([$default->path(), $plain->path()])
            ->and(fl_dp_defaults($h, 'badge'))->toBe([$default->uid]);
    });

    it('clears every extra default when Project Config held several', function () {
        $h = Harness::make();
        foreach ([1, 2] as $n) {
            $h->config->applyExternal("fieldsLibrary.componentPresets.badge.00000000-0000-4000-8000-00000000009{$n}", [
                'handle' => "d{$n}", 'name' => "D{$n}", 'variant' => 'default', 'sortOrder' => $n, 'isDefault' => true,
            ]);
        }

        $result = $h->manager()->save(new Preset('', 'badge', 'default', 'only', 'Only', 1, [], isDefault: true));

        expect(fl_dp_defaults($h, 'badge'))->toBe([$result->preset->uid])->and($result->warnings)->toHaveCount(2);
    });

    it('syncs a row whose Project Config entry already says not default', function () {
        $h = Harness::make();
        $stale = $h->manager()->save(new Preset('', 'badge', 'default', 'stale', 'Stale', 1, [], isDefault: true))->preset;
        $h->config->values[$stale->path()]['isDefault'] = false;

        $h->manager()->save(new Preset('', 'badge', 'default', 'fresh', 'Fresh', 1, [], isDefault: true));

        expect($h->repo->findByUid($stale->uid)->isDefault)->toBeFalse();
    });

    it('writes nothing, the previous default included, when the new default is invalid or read-only', function () {
        $h = Harness::make();
        $first = $h->manager()->save(new Preset('', 'badge', 'default', 'first', 'First', 1, [], isDefault: true))->preset;
        $writes = $h->config->writes;

        $h->manager()->save(new Preset('', 'badge', 'default', 'Bad Handle', 'Bad', 1, [], isDefault: true));
        $h->canEdit = false;
        $h->manager()->save(new Preset('', 'badge', 'default', 'ok', 'Ok', 1, [], isDefault: true));

        expect($h->config->writes)->toBe($writes)->and(fl_dp_defaults($h, 'badge'))->toBe([$first->uid]);
    });

    it('does not carry the flag over to a duplicate', function () {
        $h = Harness::make();
        $default = $h->manager()->save(new Preset('', 'badge', 'default', 'first', 'First', 1, [], isDefault: true))->preset;
        $copy = $h->manager()->duplicate($default->uid)->preset;

        expect($copy->isDefault)->toBeFalse()->and(fl_dp_defaults($h, 'badge'))->toBe([$default->uid]);
    });
});

describe('isDefault through import, install and the API', function () {
    it('imports a default (replacing the current one) and rejects two defaults per component in one payload', function () {
        $h = Harness::make();
        $current = $h->manager()->save(new Preset('', 'badge', 'default', 'current', 'Current', 1, [], isDefault: true))->preset;
        $entry = static fn (string $handle, bool $isDefault) => ['component' => 'badge', 'variant' => 'default', 'handle' => $handle, 'name' => ucfirst($handle), 'settings' => [], 'isDefault' => $isDefault];

        $bad = $h->manager()->import([$entry('a', true), $entry('b', true)]);
        $typed = $h->manager()->import([['isDefault' => 'yes'] + $entry('c', false)]);
        $good = $h->manager()->import([$entry('a', true), $entry('b', false)]);

        expect($bad->ok())->toBeFalse()
            ->and(array_column($bad->allErrors(), 'path'))->toContain('presets[1].isDefault')
            ->and(array_column($typed->allErrors(), 'path'))->toContain('presets[0].isDefault')
            ->and($good->ok())->toBeTrue()
            ->and($h->service->defaultFor('badge')->handle)->toBe('a')
            ->and($h->manager()->byUid($current->uid)->isDefault)->toBeFalse();
    });

    it('installs a shipped default only while the component has none', function () {
        $files = [
            'badge/pill.json' => ['name' => 'Pill', 'variant' => 'default', 'settings' => [], 'isDefault' => true],
            'badge/solid.json' => ['name' => 'Solid', 'variant' => 'default', 'settings' => [], 'isDefault' => true],
        ];
        $fresh = Harness::make();
        $report = $fresh->manager()->install(ShippedPresets::load(Harness::shippedDir($files)));

        expect($fresh->service->defaultFor('badge')->handle)->toBe('pill')
            ->and($report->items()[1]['warnings'][0])->toMatchArray(['path' => 'isDefault', 'code' => 'default_exists'])
            ->and($report->items()[1]['warnings'][0]['message'])->toContain('already has a default');

        $owned = Harness::make();
        $mine = $owned->manager()->save(new Preset('', 'badge', 'default', 'mine', 'Mine', 1, [], isDefault: true))->preset;
        $owned->manager()->install(ShippedPresets::load(Harness::shippedDir($files)));

        expect($owned->service->defaultFor('badge')->uid)->toBe($mine->uid);
    });

    it('keeps the user default choice when an unmodified shipped preset is updated', function () {
        $files = ['badge/pill.json' => ['name' => 'Pill', 'variant' => 'default', 'settings' => [], 'isDefault' => true]];
        $h = Harness::make();
        $h->manager()->install(ShippedPresets::load(Harness::shippedDir($files)));
        $mine = $h->manager()->save(new Preset('', 'badge', 'default', 'mine', 'Mine', 1, [], isDefault: true))->preset;

        $files['badge/pill.json']['settings'] = ['nodes' => ['root' => ['style' => ['fontWeight' => 'bold']]]];
        $items = $h->manager()->install(ShippedPresets::load(Harness::shippedDir($files)))->items();

        expect($items[0]['action'])->toBe('update')->and($h->service->defaultFor('badge')->uid)->toBe($mine->uid);
    });

    it('creates and updates defaults through the API and exposes isDefault in preset data', function () {
        $h = Harness::make();
        $api = new ApiActions($h->manager());
        $first = $api->create(['component' => 'badge', 'variant' => 'default', 'handle' => 'first', 'name' => 'First', 'settings' => [], 'isDefault' => true])['body']['data'];
        $second = $api->create(['component' => 'badge', 'variant' => 'default', 'handle' => 'second', 'name' => 'Second', 'settings' => []])['body']['data'];
        $promoted = $api->update($second['uid'], ['isDefault' => true]);

        expect($first['isDefault'])->toBeTrue()
            ->and($second['isDefault'])->toBeFalse()
            ->and($promoted['body']['data']['isDefault'])->toBeTrue()
            ->and($promoted['body']['warnings'][0])->toMatchArray(['path' => 'isDefault', 'code' => 'default_replaced'])
            ->and($promoted['body']['warnings'][0]['message'])->toContain('badge/first')
            ->and(json_decode(ApiEnvelope::encode($api->presets('badge', $first['uid'])['body']), true)['data'][0]['isDefault'])->toBeFalse()
            ->and($api->update($second['uid'], ['isDefault' => 'yes'])['status'])->toBe(400);
    });
});

it('ships exactly one default preset for every component with presets, so a block left on None looks finished', function () {
    $defaults = [];
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        $defaults[$entry['component']] = ($defaults[$entry['component']] ?? 0) + ($entry['isDefault'] ? 1 : 0);
    }

    expect($defaults)->not->toBeEmpty()
        ->and(array_filter($defaults, static fn (int $count): bool => $count !== 1))->toBe([]);
});

describe('a layer is never a default (docs/specs/POPUPS.md)', function () {
    it('refuses a popup preset as the Section\'s default, which would turn every Section without a preset into a hidden popup', function () {
        $h = Harness::real();
        $result = $h->manager()->save(new Preset('', 'section', 'popup', 'site-popup', 'Site popup', 1, [], isDefault: true));
        $plain = $h->manager()->save(new Preset('', 'section', 'popup', 'site-popup', 'Site popup', 1, []));

        expect($result->ok)->toBeFalse()
            ->and(array_map(static fn (array $e): string => $e['path'] . ':' . $e['code'], $result->errors))->toBe(['isDefault:layer_default'])
            ->and($plain->ok)->toBeTrue();
    });
});
