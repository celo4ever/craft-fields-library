<?php

use craft\elements\Entry;
use craft\elements\GlobalSet;
use celo4ever\fieldslibrary\console\controllers\PresetsController;
use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\fields\presetfield\PresetValue;
use celo4ever\fieldslibrary\packages\PackageInstaller;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\WriteResult;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\services\Usage;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;
use yii\console\ExitCode;

// The content that relies on a component's default preset (code review B22, owner decision 2026-10-22):
// a PresetField whose value names no preset of its component renders the component's default, so it
// counts as a user of that default, exactly like a value that chose it. The guards live in the preset
// domain (B2): PresetManager refuses the delete and the isDefault removal on the usage port's answer, and
// the API, the console, the import and the importer's package removal translate that refusal.

const FL_DC_SPLIT = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const FL_DC_CENTERED = 'd327fb60-cea4-4fdd-b90a-47e60576bb93';
const FL_DC_BUTTON = '427378fc-e682-4fdc-9d80-7f551f488c8e';
const FL_DC_DANGLING = '99999999-9999-4999-8999-999999999999';

// The hero PresetField in the hero module entry type's layout (1), the header hero field of a global
// set's layout (2) and a CTA PresetField (layout 6).
const FL_DC_HERO = 'af692b5b-a8c9-4d0d-98b9-c7fde8560075';
const FL_DC_GLOBAL_HERO = '11111111-2222-4333-8444-555555555555';
const FL_DC_CTA = '22222222-3333-4444-8555-666666666666';

// Pre:  none
// Post: returns a harness with the shipped presets installed and the hero fields placed; hero «Split», the shipped hero
//       default, stays the default when $splitIsDefault and is not one otherwise
function fl_dc_harness(bool $splitIsDefault = true): Harness
{
    $h = Harness::real();
    expect($h->service->install()->ok())->toBeTrue();
    $h->place('hero', FL_DC_HERO, 'fl_hero_dropdown', 'Hero', 1);
    $h->place('hero', FL_DC_GLOBAL_HERO, 'fl_header_hero', 'Header hero', 2);
    $h->place('cta', FL_DC_CTA, 'fl_cta_dropdown', 'CTA', 6);
    $split = fl_dc_stored($h, FL_DC_SPLIT);
    if ($split->isDefault !== $splitIsDefault) {
        expect($h->manager()->save($split->with(['isDefault' => $splitIsDefault]))->ok)->toBeTrue();
    }

    return $h;
}

// Pre:  $h has its presets stored
// Post: returns the stored preset with $uid (fails the test when there is none)
function fl_dc_stored(Harness $h, string $uid): Preset
{
    $preset = $h->manager()->byUid($uid);
    expect($preset)->not->toBeNull();

    return $preset;
}

// Pre:  $h is fl_dc_harness()'s
// Post: $h holds one hero placement of every storage form, in an entry's own field, nested Matrix
//       entries, a draft and a global set, and the placements that are no users of the default
function fl_dc_content(Harness $h): void
{
    // Page 10 holds a section block (20) holding hero blocks; page 30 has a hero field of its own.
    $h->element(10, 9);
    $h->element(20, 8, [], 10);
    $h->element(100, 1, [], 20);
    $h->element(100, 1, [], 20, siteId: 2);
    $h->element(30, 1, [FL_DC_HERO => null]);
    $h->element(102, 1, [FL_DC_HERO => '   '], 20);
    $h->element(103, 1, [FL_DC_HERO => FL_DC_DANGLING], 20);
    $h->element(104, 1, [FL_DC_HERO => FL_DC_BUTTON], 20);
    $h->element(105, 1, [FL_DC_HERO => 216], 20);
    // A draft of page 12 and the hero block it owns.
    $h->element(12, 9, [], null, Entry::class, draftId: 5);
    $h->element(101, 1, [FL_DC_HERO => ''], 12);
    // A global set holding the field directly, with a row id.
    $h->element(200, 2, [FL_DC_GLOBAL_HERO => '216'], null, GlobalSet::class);

    // No users of the default: it uses another hero preset, it chose «Split», it is trashed, its owner is
    // trashed, it is a revision, its owner is a revision, its layout has no hero field, it is a CTA field.
    $h->element(106, 1, [FL_DC_HERO => FL_DC_CENTERED], 20);
    $h->element(107, 1, [FL_DC_HERO => FL_DC_SPLIT], 20);
    $h->element(108, 1, [], 20, trashed: true);
    $h->element(13, 9, [], null, trashed: true);
    $h->element(109, 1, [], 13);
    $h->element(14, 9, [], null, revisionId: 3);
    $h->element(110, 1, [], 14, revisionId: 4);
    $h->element(111, 1, [], 14);
    $h->element(112, 7, [], 10);
    $h->element(113, 6, [], 10);
}

// Pre:  $usage is a usage
// Post: returns its content items as [elementId, siteId, type, field, fieldName, rootId, via or null]
function fl_dc_rows(array $usage): array
{
    return array_map(static fn (array $c): array => [$c['elementId'], $c['siteId'], $c['type'], $c['field'], $c['fieldName'], $c['rootId'], $c['via'] ?? null], $usage['content']);
}

describe('content that relies on the default', function () {
    it('counts every empty or unresolved value as a user of the default: entries, nested Matrix entries, drafts and global sets', function () {
        $h = fl_dc_harness();
        fl_dc_content($h);

        $usage = $h->manager()->usage(fl_dc_stored($h, FL_DC_SPLIT));

        expect(fl_dc_rows($usage))->toBe([
            // the block that chose it
            [107, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, null],
            // no key in either site, '   ', a dangling uid, another component's preset, a row id
            [100, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, 'default'],
            [100, 2, 'entry', 'fl_hero_dropdown', 'Hero', 10, 'default'],
            [102, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, 'default'],
            [103, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, 'default'],
            [104, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, 'default'],
            [105, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, 'default'],
            // JSON null in an entry's own field
            [30, 1, 'entry', 'fl_hero_dropdown', 'Hero', 30, 'default'],
            // a row id string in a global set
            [200, 1, 'global', 'fl_header_hero', 'Header hero', 200, 'default'],
            // '' in a draft's block
            [101, 1, 'draft', 'fl_hero_dropdown', 'Hero', 12, 'default'],
        ])
            ->and($usage['content'][1]['title'])->toBe('Title 10')
            ->and($usage['content'][1]['cpEditUrl'])->toBe('https://cp.test/admin/edit/10?site=1')
            ->and(array_keys($usage['content'][1]))->toBe(['elementId', 'siteId', 'title', 'cpEditUrl', 'hidden', 'type', 'field', 'fieldName', 'rootId', 'via'])
            ->and($usage['presets'])->toBe([])
            ->and(Usage::blocking($usage))->toBeTrue()
            ->and(Usage::inUseMessage(fl_dc_stored($h, FL_DC_SPLIT), $usage))->toBe('The hero preset “Split” is still used by 1 entry value, 9 values relying on the default. Change it to another preset and make another hero preset the default first.');
    });

    it('lists nothing for a preset that is not the default, nor for a component with no default', function () {
        $h = fl_dc_harness(false);
        fl_dc_content($h);

        expect($h->manager()->defaultFor('hero'))->toBeNull()
            ->and(fl_dc_rows($h->manager()->usage(fl_dc_stored($h, FL_DC_SPLIT))))->toBe([[107, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, null]])
            ->and(fl_dc_rows($h->manager()->usage(fl_dc_stored($h, FL_DC_CENTERED))))->toBe([[106, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, null]]);

        expect($h->manager()->save(fl_dc_stored($h, FL_DC_SPLIT)->with(['isDefault' => true]))->ok)->toBeTrue()
            ->and(array_column($h->manager()->usage(fl_dc_stored($h, FL_DC_CENTERED))['content'], 'via'))->toBe([]);
    });

    it('counts exactly the values the renderer renders with the default', function (mixed $raw) {
        $presets = array_map(static fn (Preset $p): Preset => $p->uid === FL_DC_SPLIT ? $p->with(['isDefault' => true]) : $p, ShippedPresetSource::shipped()->all());
        $render = RenderHarness::make(['presets' => new ShippedPresetSource($presets)]);
        $hero = [];
        foreach ($presets as $preset) {
            if ($preset->component === 'hero') {
                $hero[strtolower($preset->uid)] = true;
            }
        }

        expect(Usage::relies($raw, $hero))->toBe($render->engine->resolvePreset('hero', PresetValue::normalize($raw)) === null);
    })->with([
        'no value' => [null],
        'empty string' => [''],
        'spaces' => ['   '],
        'row id' => [216],
        'row id string' => ['216'],
        'not a uid' => ['split'],
        'array' => [[FL_DC_SPLIT]],
        'dangling uid' => [FL_DC_DANGLING],
        'another component' => [FL_DC_BUTTON],
        'the default itself' => [FL_DC_SPLIT],
        'with spaces' => ['  ' . FL_DC_SPLIT . ' '],
        'another hero preset' => [FL_DC_CENTERED],
    ]);
});

describe('deleting the default', function () {
    it('is refused with 409 in_use and the users that rely on it, deleting nothing', function () {
        $h = fl_dc_harness();
        fl_dc_content($h);
        $split = fl_dc_stored($h, FL_DC_SPLIT);
        $writes = $h->config->writes;

        $result = ApiController::versioned($split, ['expectedVersion' => PresetVersion::of($split)], static fn () => $h->api()->delete(FL_DC_SPLIT));
        $body = json_decode(ApiEnvelope::encode($result['body']), true, 512, JSON_THROW_ON_ERROR);

        expect($result['status'])->toBe(409)
            ->and($body['errors'][0]['code'])->toBe('in_use')
            ->and($body['errors'][0]['message'])->toBe(Usage::inUseMessage($split, $h->manager()->usage($split)))
            ->and(count(array_filter($body['data']['content'], static fn (array $c): bool => ($c['via'] ?? null) === 'default')))->toBe(9)
            ->and($h->config->writes)->toBe($writes)
            ->and($h->manager()->byUid(FL_DC_SPLIT))->not->toBeNull();
    });

    it('is refused for empty placements alone', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [], 10);

        $result = $h->manager()->delete(FL_DC_SPLIT);

        expect($result->ok)->toBeFalse()
            ->and($result->errors)->toBe([['path' => 'uid', 'code' => 'in_use', 'message' => 'The hero preset “Split” is still used by 1 value relying on the default. Make another hero preset the default first.']])
            ->and(fl_dc_rows($result->usage))->toBe([[100, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, 'default']])
            ->and($h->manager()->byUid(FL_DC_SPLIT))->not->toBeNull();
    });

    it('succeeds once another preset is the default, which takes those users over', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [], 10);
        $h->element(200, 2, [], null, GlobalSet::class);

        expect($h->api()->update(FL_DC_CENTERED, ['isDefault' => true])['status'])->toBe(200)
            ->and($h->manager()->defaultFor('hero')?->uid)->toBe(FL_DC_CENTERED)
            ->and(fl_dc_rows($h->manager()->usage(fl_dc_stored($h, FL_DC_SPLIT))))->toBe([])
            ->and(fl_dc_rows($h->manager()->usage(fl_dc_stored($h, FL_DC_CENTERED))))->toBe([
                [100, 1, 'entry', 'fl_hero_dropdown', 'Hero', 10, 'default'],
                [200, 1, 'global', 'fl_header_hero', 'Header hero', 200, 'default'],
            ]);

        $done = $h->api()->delete(FL_DC_SPLIT);

        expect($done['status'])->toBe(200)
            ->and($h->manager()->byUid(FL_DC_SPLIT))->toBeNull()
            ->and($h->api()->delete(FL_DC_CENTERED)['status'])->toBe(409);
    });

    it('is refused by the console with exit 65, listing the users that rely on it, before asking', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [], 10);
        $h->element(12, 9, [], null, Entry::class, draftId: 5);
        $h->element(101, 1, [FL_DC_HERO => ''], 12);
        $split = fl_dc_stored($h, FL_DC_SPLIT);

        $outcome = PresetsController::runDelete(
            FL_DC_SPLIT,
            $split,
            static fn (string $uid): ?WriteResult => $h->manager()->deleteRefusal($uid),
            static fn (): bool => throw new \LogicException('not asked'),
            static fn (): WriteResult => throw new \LogicException('not deleted'),
        );

        expect($outcome)->toBe(['output' => [
            ['stderr', "error [in_use] uid: The hero preset “Split” is still used by 2 values relying on the default. Make another hero preset the default first.\n"],
            ['stdout', "Used by:\n"],
            ['stdout', '    entry     ' . str_pad('Title 10', 36) . ' ' . str_pad('fl_hero_dropdown', 24) . " https://cp.test/admin/edit/10?site=1  (relies on the default)\n"],
            ['stdout', '    draft     ' . str_pad('Title 12', 36) . ' ' . str_pad('fl_hero_dropdown', 24) . " https://cp.test/admin/edit/12?site=1  (relies on the default)\n"],
        ], 'exit' => ExitCode::DATAERR])
            ->and(ExitCode::DATAERR)->toBe(65)
            ->and($h->manager()->byUid(FL_DC_SPLIT))->not->toBeNull();
    });

    it('renders a refusal the delete itself returns, when the preset came into use after the check', function () {
        $h = fl_dc_harness();
        $split = fl_dc_stored($h, FL_DC_SPLIT);
        $outcome = PresetsController::runDelete(FL_DC_SPLIT, $split, static fn (): ?WriteResult => null, static fn (): bool => true, static function (string $uid) use ($h): WriteResult {
            $h->element(10, 9);
            $h->element(100, 1, [], 10);

            return $h->service->delete($uid);
        });

        expect($outcome['exit'])->toBe(ExitCode::DATAERR)
            ->and($outcome['output'][0])->toBe(['stderr', "error [in_use] uid: The hero preset “Split” is still used by 1 value relying on the default. Make another hero preset the default first.\n"])
            ->and($h->manager()->byUid(FL_DC_SPLIT))->not->toBeNull();
    });
});

describe('taking isDefault away from the default', function () {
    it('is refused by the API update (the grid toggle and the editor save) with the users as data', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [], 10);
        $h->element(200, 2, [FL_DC_GLOBAL_HERO => null], null, GlobalSet::class);
        $writes = $h->config->writes;

        $refused = $h->api()->update(FL_DC_SPLIT, ['isDefault' => false]);
        $body = json_decode(ApiEnvelope::encode($refused['body']), true, 512, JSON_THROW_ON_ERROR);

        expect($refused['status'])->toBe(409)
            ->and($body['errors'])->toBe([['path' => 'isDefault', 'code' => 'in_use', 'message' => 'The hero preset “Split” is the default of 2 values with no preset of their own. Make another hero preset the default first.']])
            ->and(array_map(static fn (array $c): array => [$c['elementId'], $c['type'], $c['via']], $body['data']['content']))->toBe([[100, 'entry', 'default'], [200, 'global', 'default']])
            ->and($body['data']['presets'])->toBe([])
            ->and($h->config->writes)->toBe($writes)
            ->and(fl_dc_stored($h, FL_DC_SPLIT)->isDefault)->toBeTrue();

        // the domain write itself, for every caller of save()
        $result = $h->manager()->save(fl_dc_stored($h, FL_DC_SPLIT)->with(['isDefault' => false, 'name' => 'Renamed']));

        expect(array_column($result->errors, 'code'))->toBe(['in_use'])
            ->and($result->usage['content'])->toHaveCount(2)
            ->and(fl_dc_stored($h, FL_DC_SPLIT)->name)->toBe('Split');
    });

    it('marks an import entry that takes it away invalid, unless the payload makes another hero preset the default', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [], 10);
        $entry = static fn (Preset $p, bool $isDefault): array => ['uid' => $p->uid, 'component' => $p->component, 'variant' => $p->variant, 'handle' => $p->handle, 'name' => $p->name, 'settings' => $p->settings, 'isDefault' => $isDefault];
        $split = fl_dc_stored($h, FL_DC_SPLIT);
        $centered = fl_dc_stored($h, FL_DC_CENTERED);
        $writes = $h->config->writes;

        $refused = $h->manager()->import(['presets' => [$entry($split, false)]]);

        expect($refused->ok())->toBeFalse()
            ->and($refused->items()[0]['errors'])->toBe([['path' => 'isDefault', 'code' => 'in_use', 'message' => 'The hero preset “Split” is the default of 1 value with no preset of their own. Make another hero preset the default first.']])
            ->and($h->config->writes)->toBe($writes);

        $moved = $h->manager()->import(['presets' => [$entry($split, false), $entry($centered, true)]]);

        expect($moved->ok())->toBeTrue()
            ->and($h->manager()->defaultFor('hero')?->uid)->toBe(FL_DC_CENTERED);
    });

    it('is allowed when nothing relies on the default', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [FL_DC_HERO => FL_DC_CENTERED], 10);

        expect($h->api()->update(FL_DC_SPLIT, ['isDefault' => false])['status'])->toBe(200)
            ->and($h->manager()->defaultFor('hero'))->toBeNull();
    });
});

describe('the review row', function () {
    it('goes with the preset on every removal path: the domain delete, a Project Config removal from another environment, and a row with no config entry', function () {
        $h = fl_dc_harness(false);
        $spare = static fn (string $handle): Preset => $h->create('testimonials-card', 'dark', $handle)->preset;
        $viaDelete = $spare('via-delete');
        $viaApply = $spare('via-apply');
        $kept = $spare('kept');
        // a cached row whose Project Config entry is gone, so no handler fires for it
        $orphan = new Preset('33333333-4444-4555-8666-777777777777', 'testimonials-card', 'dark', 'orphan', 'Orphan', 1, []);
        $h->repo->upsert($orphan);
        foreach ([$viaDelete, $viaApply, $orphan, $kept] as $preset) {
            $h->reviews->set($preset->uid, 'open', 'Check it', true, 1);
        }

        expect($h->config->get($orphan->path()))->toBeNull()
            ->and($h->manager()->delete($viaDelete->uid)->ok)->toBeTrue()
            ->and($h->manager()->delete($orphan->uid)->ok)->toBeTrue();
        $h->config->remove($viaApply->path(), 'Applied from another environment');

        expect($h->reviews->rowFor($viaDelete->uid))->toBeNull()
            ->and($h->reviews->rowFor($viaApply->uid))->toBeNull()
            ->and($h->manager()->byUid($viaApply->uid))->toBeNull()
            ->and($h->reviews->rowFor($orphan->uid))->toBeNull()
            ->and($h->manager()->byUid($orphan->uid))->toBeNull()
            ->and($h->reviews->rowFor($kept->uid)['status'])->toBe('open');
    });

    it('stays while a delete is refused', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [], 10);
        $h->reviews->set(FL_DC_SPLIT, 'open', null, false, 1);

        expect($h->manager()->delete(FL_DC_SPLIT)->ok)->toBeFalse()
            ->and($h->reviews->rowFor(FL_DC_SPLIT))->not->toBeNull();
    });
});

describe('figma/remove (PackageInstaller::removePresets)', function () {
    it('takes its refusal from the domain: nothing is deleted while a preset is in use, the users included the ones that rely on the default', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [], 10);
        $writes = $h->config->writes;
        $log = [];

        $removed = PackageInstaller::removePresets($h->manager(), 'hero', static function (string $line) use (&$log): void {
            $log[] = $line;
        });

        expect($removed)->toBeFalse()
            ->and($log)->toBe(['STOP: the preset hero/split is in use: The hero preset “Split” is still used by 1 value relying on the default. Make another hero preset the default first.'])
            ->and($h->config->writes)->toBe($writes)
            ->and(array_column($h->manager()->all('hero'), 'handle'))->toHaveCount(3);
    });

    it('stops on a read-only refusal, and deletes every preset of the component once nothing uses them', function () {
        $h = fl_dc_harness();
        $log = [];
        $logger = static function (string $line) use (&$log): void {
            $log[] = $line;
        };
        $h->canEdit = false;

        expect(PackageInstaller::removePresets($h->manager(), 'hero', $logger))->toBeFalse()
            ->and($log)->toHaveCount(1)
            ->and($log[0])->toStartWith('STOP: the preset hero/')
            ->and($log[0])->toContain('cannot be deleted: ' . PresetManager::READ_ONLY_REASON);

        $h->canEdit = true;
        $log = [];
        $handles = array_column($h->manager()->all('hero'), 'handle');

        expect(PackageInstaller::removePresets($h->manager(), 'hero', $logger))->toBeTrue()
            ->and($log)->toBe(array_map(static fn (string $handle): string => "deleted the preset hero/{$handle}", $handles))
            ->and($h->manager()->all('hero'))->toBe([]);
    });

    it('checks every preset before removing anything: an import with a preset in use keeps its presets and runs none of its steps', function () {
        $h = fl_dc_harness();
        $h->element(10, 9);
        $h->element(100, 1, [], 10);
        $writes = $h->config->writes;
        $ran = [];
        $log = [];
        $removed = PackageInstaller::removal($h->manager(), 'hero', [
            'the sample images' => static function () use (&$ran): bool {
                $ran[] = 'samples';

                return true;
            },
        ], static function (string $line) use (&$log): void {
            $log[] = $line;
        });

        expect($removed)->toBeFalse()
            ->and($ran)->toBe([])
            ->and($log)->toBe(['STOP: the component hero is still in the content: 1 entry value. Remove that content, or move it to another component, first. Nothing was removed.'])
            ->and($h->config->writes)->toBe($writes);
    });

    // A block whose PresetField is empty once its component has no default selects no preset, so a check of the presets
    // alone let the removal through and Craft trashed the block with its entry type: the content itself is checked.
    it('refuses while a block of the component is in the content, whatever its PresetField holds and whether the component has a default', function () {
        $h = fl_dc_harness(false);
        $h->element(10, 9);
        $h->element(100, 1, [FL_DC_HERO => null], 10);
        $writes = $h->config->writes;
        $ran = [];
        $log = [];
        $removed = PackageInstaller::removal($h->manager(), 'hero', [
            'the content model' => static function () use (&$ran): bool {
                $ran[] = 'model';

                return true;
            },
        ], static function (string $line) use (&$log): void {
            $log[] = $line;
        });

        expect($h->manager()->all('hero'))->each(fn ($preset) => $preset->isDefault->toBeFalse())
            ->and($removed)->toBeFalse()
            ->and($ran)->toBe([])
            ->and($log)->toBe(['STOP: the component hero is still in the content: 1 entry value. Remove that content, or move it to another component, first. Nothing was removed.'])
            ->and($h->config->writes)->toBe($writes)
            ->and(array_column($h->manager()->all('hero'), 'handle'))->toHaveCount(3);
    });

    it('counts a global set and a draft that hold the component as content, and says where a global set is deleted', function () {
        $h = fl_dc_harness(false);
        $h->element(200, 2, [], null, GlobalSet::class);
        $h->element(12, 9, [], null, Entry::class, draftId: 5);
        $h->element(101, 1, [FL_DC_HERO => ''], 12);
        $log = [];

        expect(PackageInstaller::removal($h->manager(), 'hero', [], static function (string $line) use (&$log): void {
            $log[] = $line;
        }))->toBeFalse()
            ->and($log)->toBe(['STOP: the component hero is still in the content: 1 global value, 1 draft value. Remove that content, or move it to another component, first. Delete its global set in Settings › Globals. Nothing was removed.']);
    });

    it('removes nothing where presets are read-only, and says so', function () {
        $h = fl_dc_harness(false);
        $h->canEdit = false;
        $log = [];

        expect(PackageInstaller::removal($h->manager(), 'hero', [], static function (string $line) use (&$log): void {
            $log[] = $line;
        }))->toBeFalse()
            ->and($log)->toBe(['STOP: hero cannot be removed: ' . PresetManager::READ_ONLY_REASON . ' Nothing was removed.']);
    });

    it('lets a revision go, as a preset\'s delete does, and removes a component nothing holds', function () {
        $h = fl_dc_harness(false);
        $h->element(14, 9, [], null, revisionId: 3);
        $h->element(110, 1, [FL_DC_HERO => null], 14, revisionId: 4);
        $log = [];

        expect(PackageInstaller::removal($h->manager(), 'hero', [], static function (string $line) use (&$log): void {
            $log[] = $line;
        }))->toBeTrue()
            ->and($h->manager()->all('hero'))->toBe([])
            ->and(end($log))->toBe('removed the presets');
    });

    it('removes the presets, then each step in order, and stops at a step that fails, saying what was removed and what was not', function () {
        $h = fl_dc_harness();
        $ran = [];
        $log = [];
        $step = static function (string $name, bool $ok) use (&$ran): Closure {
            return static function () use ($name, $ok, &$ran): bool {
                $ran[] = $name;

                return $ok;
            };
        };
        $removed = PackageInstaller::removal($h->manager(), 'hero', [
            'the sample images' => $step('samples', true),
            'the content model' => $step('model', false),
            'the rest' => $step('rest', true),
        ], static function (string $line) use (&$log): void {
            $log[] = $line;
        });

        expect($removed)->toBeFalse()
            ->and($ran)->toBe(['samples', 'model'])
            ->and($h->manager()->all('hero'))->toBe([])
            ->and(array_slice($log, -3))->toBe(['removed the presets', 'removed the sample images', 'STOP: the content model failed; removed: the presets, the sample images; not removed: the content model, the rest.'])
            ->and(PackageInstaller::run(['a' => static fn (): bool => true], static function (string $line) use (&$log): void {
                $log[] = $line;
            }))->toBeTrue()
            ->and(end($log))->toBe('removed a');
    });
});
