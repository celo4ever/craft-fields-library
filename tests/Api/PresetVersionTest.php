<?php

use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\presets\ApiActions;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// Optimistic concurrency (docs/specs/P4-CONTRACTS.md §2, API6): an opaque 'version' on every preset payload, a
// hash of the stored preset, and expectedVersion on update and delete answered with 409 'version_conflict'
// and the current preset.

// Pre:  $result is ['status', 'body']
// Post: returns the body as the client receives it
function fl_pv_json(array $result): array
{
    return json_decode(ApiEnvelope::encode($result['body']), true, 512, JSON_THROW_ON_ERROR);
}

// Pre:  none
// Post: returns [api, harness, uid] with one stored 'promo' preset
function fl_pv_stack(): array
{
    $h = Harness::make();
    $uid = $h->create('promo', 'default', 'summer')->preset->uid;

    return [new ApiActions($h->manager()), $h, $uid];
}

// Pre:  none
// Post: returns a stored-looking preset with the given changes
function fl_pv_preset(array $changes = []): Preset
{
    $preset = new Preset(
        '00000000-0000-4000-8000-000000000001',
        'promo',
        'default',
        'summer',
        'Summer',
        1,
        ['nodes' => ['title' => ['style' => ['textSize' => 'lg', 'textColor' => 'primary-500']]], 'toggles' => ['image' => true]],
        0,
        id: 5,
        dateCreated: '2026-10-14 10:00:00',
        dateUpdated: '2026-10-14 10:00:00',
    );

    return $preset->with($changes);
}

describe('version', function () {
    it('is an opaque hash of the stored preset, the same in every payload shape', function () {
        $preset = fl_pv_preset();
        $version = PresetVersion::of($preset);

        expect($version)->toMatch('/^[0-9a-f]{40}$/')
            ->and(PresetVersion::fromData(ApiEnvelope::presetData($preset)))->toBe($version)
            ->and(PresetVersion::payload($preset)['version'])->toBe($version)
            ->and(PresetVersion::withVersion($preset->toArray())['version'])->toBe($version);
    });

    it('survives a Project Config round trip: key order, dropped empty maps and nulls, a null sortOrder', function () {
        $preset = fl_pv_preset();
        $readBack = $preset->with([
            'settings' => ['toggles' => ['image' => true], 'refs' => [], 'nodes' => ['title' => ['style' => ['textColor' => 'primary-500', 'textSize' => 'lg'], 'extra' => null]]],
            'sortOrder' => null,
        ]);

        expect(PresetVersion::of($readBack))->toBe(PresetVersion::of($preset));
    });

    it('ignores dateUpdated, ids and dates, and changes with every stored field', function (array $changes) {
        $preset = fl_pv_preset();

        expect(PresetVersion::of($preset->with(['dateUpdated' => '2026-10-15 08:00:00', 'id' => 9, 'dateCreated' => null])))->toBe(PresetVersion::of($preset))
            ->and(PresetVersion::of($preset->with($changes)))->not->toBe(PresetVersion::of($preset));
    })->with([
        'settings' => [['settings' => ['nodes' => ['title' => ['style' => ['textSize' => 'xl']]]]]],
        'name' => [['name' => 'Winter']],
        'handle' => [['handle' => 'winter']],
        'isDefault' => [['isDefault' => true]],
        'sortOrder' => [['sortOrder' => 3]],
    ]);

    it('tells apart two writes stamped with the same second', function () {
        [$api, $h, $uid] = fl_pv_stack();
        $before = $h->manager()->byUid($uid);
        $update = fl_pv_json(ApiController::versioned($before, ['name' => 'Renamed'], static fn (mixed $body) => $api->update($uid, $body)));
        $after = $h->manager()->byUid($uid);

        expect($after->dateUpdated)->toBe($before->dateUpdated)
            ->and($update['data']['version'])->toBe(PresetVersion::of($after))
            ->and($update['data']['version'])->not->toBe(PresetVersion::of($before));
    });

    it('rides on every preset payload: list, create, update, duplicate and delete', function () {
        [$api, $h, $uid] = fl_pv_stack();
        $list = fl_pv_json(ApiEnvelope::withVersions($api->presets('promo'), true));
        $update = fl_pv_json(ApiController::versioned($h->manager()->byUid($uid), ['name' => 'Renamed'], static fn (mixed $body) => $api->update($uid, $body)));
        $copy = fl_pv_json(ApiEnvelope::withVersions($api->duplicate($uid, [])));
        $created = fl_pv_json(ApiEnvelope::withVersions($api->create(['component' => 'promo', 'variant' => 'default', 'handle' => 'winter', 'name' => 'Winter', 'settings' => []])));

        expect($list['data'][0]['version'])->toMatch('/^[0-9a-f]{40}$/')
            ->and($update['data']['version'])->toBe(PresetVersion::of($h->manager()->byUid($uid)))
            ->and($update['data']['name'])->toBe('Renamed')
            ->and($copy['data']['version'])->toBe(PresetVersion::of($h->manager()->byUid($copy['data']['uid'])))
            ->and($created['data']['version'])->toBe(PresetVersion::of($h->manager()->byUid($created['data']['uid'])));

        $stored = $h->manager()->byUid($uid);
        $deleted = fl_pv_json(ApiController::versioned($stored, [], static fn () => $api->delete($uid)));
        expect($deleted['data']['version'])->toBe(PresetVersion::of($stored))
            ->and($h->manager()->byUid($uid))->toBeNull();
    });

    it('leaves failures untouched', function () {
        [$api] = fl_pv_stack();
        $result = ApiEnvelope::withVersions($api->update('00000000-0000-4000-8000-999999999999', ['name' => 'x']));

        expect($result['status'])->toBe(404)->and($result['body'])->not->toHaveKey('data');
    });
});

describe('expectedVersion', function () {
    it('lets a write through when it names the current version', function () {
        [$api, $h, $uid] = fl_pv_stack();
        foreach (['First', 'Second'] as $name) {
            $current = $h->manager()->byUid($uid);
            $result = ApiController::versioned($current, ['expectedVersion' => PresetVersion::of($current), 'name' => $name], static fn (mixed $body) => $api->update($uid, $body));

            expect($result['status'])->toBe(200)
                ->and($result['body']['data']['name'])->toBe($name);
        }
    });

    it('answers 409 version_conflict to a stale tab within the same second, and writes nothing', function () {
        [$api, $h, $uid] = fl_pv_stack();
        $stale = PresetVersion::of($h->manager()->byUid($uid));
        ApiController::versioned($h->manager()->byUid($uid), ['expectedVersion' => $stale, 'name' => 'Theirs'], static fn (mixed $body) => $api->update($uid, $body));
        $current = PresetVersion::of($h->manager()->byUid($uid));
        $writes = count($h->repo->writes);
        $result = ApiController::versioned($h->manager()->byUid($uid), ['expectedVersion' => $stale, 'name' => 'Mine'], static fn (mixed $body) => $api->update($uid, $body));
        $json = fl_pv_json($result);

        expect($result['status'])->toBe(409)
            ->and($json['ok'])->toBeFalse()
            ->and($json['errors'])->toBe([['path' => 'expectedVersion', 'code' => 'version_conflict', 'message' => "Preset {$uid} changed since version {$stale}; its current version is {$current}."]])
            ->and($json['data']['uid'])->toBe($uid)
            ->and($json['data']['name'])->toBe('Theirs')
            ->and($json['data']['version'])->toBe($current)
            ->and($json['data']['settings'])->toBeArray()
            ->and(count($h->repo->writes))->toBe($writes);
    });

    it('answers 409 to a date-style version, the format before P5', function () {
        [$api, $h, $uid] = fl_pv_stack();
        $result = ApiController::versioned($h->manager()->byUid($uid), ['expectedVersion' => '2026-10-14T10:00:00+00:00', 'name' => 'x'], static fn (mixed $body) => $api->update($uid, $body));

        expect($result['status'])->toBe(409)
            ->and($result['body']['errors'][0]['code'])->toBe(PresetVersion::E_CONFLICT);
    });

    it('answers 409 on delete and keeps the preset', function () {
        [$api, $h, $uid] = fl_pv_stack();
        $result = ApiController::versioned($h->manager()->byUid($uid), ['expectedVersion' => str_repeat('0', 40)], static fn () => $api->delete($uid));

        expect($result['status'])->toBe(409)
            ->and($result['body']['errors'][0]['code'])->toBe(PresetVersion::E_CONFLICT)
            ->and($h->manager()->byUid($uid))->not->toBeNull();
    });

    it('refuses a non-string expectedVersion with 400 and ignores it on an unknown uid (the endpoint answers 404)', function () {
        [$api, $h, $uid] = fl_pv_stack();
        $bad = ApiController::versioned($h->manager()->byUid($uid), ['expectedVersion' => 5], static fn (mixed $body) => $api->update($uid, $body));
        $missing = ApiController::versioned(null, ['expectedVersion' => 'x'], static fn (mixed $body) => $api->update('00000000-0000-4000-8000-999999999999', $body));

        expect($bad['status'])->toBe(400)
            ->and($bad['body']['errors'][0])->toBe(['path' => 'expectedVersion', 'code' => 'invalid_type', 'message' => "'expectedVersion' must be the preset's version string."])
            ->and($missing['status'])->toBe(404);
    });

    it('never passes expectedVersion on to the write', function () {
        expect(PresetVersion::strip(['expectedVersion' => 'v', 'name' => 'x']))->toBe(['name' => 'x'])
            ->and(PresetVersion::strip(null))->toBeNull()
            ->and(PresetVersion::expected(['expectedVersion' => null]))->toBe([false, null])
            ->and(PresetVersion::expected('text'))->toBe([false, null]);
    });
});
