<?php

use craft\elements\Entry;
use craft\elements\GlobalSet;
use celo4ever\fieldslibrary\console\controllers\PresetsController;
use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\presets\ComponentView;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\WriteResult;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\services\Usage;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\tests\Presets\Support\TestRegistry;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;
use yii\console\ExitCode;

// Preset usage (docs/specs/P4-CONTRACTS.md §2 API5, owner decision §0.1.4): content values found in
// elements_sites.content JSON under the PresetField layout element uids, typed by their owner chain, plus
// preset-to-preset refs, plus the presets whose defaultStyle nodes fall back to a component's default
// preset; delete refuses with 409 in_use while a non-revision user exists, and so does the console's
// presets/delete.

const FL_US_HERO_UID = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const FL_US_LINK_PRIMARY = 'a0b79920-3572-49c4-9078-0a1c0d279bd9';
const FL_US_CARD_DARK = '0d764f8d-9c3c-415a-a96c-44a56b32d1ea';
const FL_US_BUTTON_PRIMARY = '427378fc-e682-4fdc-9d80-7f551f488c8e';
const FL_US_BUTTON_SECONDARY = '37497ec2-6f0e-43d0-b78e-70eadd088944';

// The hero PresetField's layout element on this site and a second placement of the same component.
const FL_US_HERO_KEY = 'af692b5b-a8c9-4d0d-98b9-c7fde8560075';
const FL_US_HERO_KEY_2 = '11111111-2222-4333-8444-555555555555';

// Pre:  none
// Post: returns the shipped presets, installed through the real stack
function fl_us_presets(): array
{
    $h = Harness::real();
    expect($h->service->install()->ok())->toBeTrue();

    return $h->manager()->all();
}

// Pre:  $contents maps "elementId:siteId" => the elements_sites.content JSON text of that row; $elements
//       maps id => element data (type, draftId, revisionId, trashed, ownerId, layout); $views maps
//       component => ComponentView; $defaults maps component => its default preset; $templates are the stored
//       page templates
// Post: returns a Usage over those fixtures: placements are the hero field (layout 1) and a second hero
//       field (layout 2), the values are read from the content JSON, titles are "Title <id>" with an edit
//       URL per element
function fl_us_usage(array $contents, array $elements, array $presets = [], ?array &$asked = null, array $views = [], array $defaults = [], ?Closure $describe = null, array $templates = []): Usage
{
    $asked = [];
    $rows = static function () use ($contents): array {
        $rows = [];
        foreach ($contents as $key => $json) {
            [$elementId, $siteId] = array_map('intval', explode(':', $key));
            $rows[] = [$elementId, $siteId, json_decode($json, true, 512, JSON_THROW_ON_ERROR)];
        }

        return $rows;
    };

    return new Usage(
        static fn (): array => $presets,
        static fn (string $component): array => $component === 'hero' ? [
            FL_US_HERO_KEY => ['field' => 'fl_hero_dropdown', 'name' => 'Hero', 'layout' => 1],
            FL_US_HERO_KEY_2 => ['field' => 'fl_hero_alt', 'name' => 'Alternative hero', 'layout' => 2],
        ] : [],
        static function (array $uids) use ($rows): array {
            $found = [];
            foreach ($rows() as [$elementId, $siteId, $content]) {
                foreach ($uids as $uid) {
                    if (array_key_exists($uid, $content)) {
                        $found[] = ['elementId' => $elementId, 'siteId' => $siteId, 'layoutElementUid' => $uid, 'raw' => $content[$uid]];
                    }
                }
            }

            return $found;
        },
        static function (array $placements) use ($rows, $elements): array {
            $found = [];
            foreach ($rows() as [$elementId, $siteId, $content]) {
                $element = $elements[$elementId] ?? [];
                foreach ($placements as $uid => $layout) {
                    if (($element['layout'] ?? null) === $layout && empty($element['trashed']) && empty($element['revisionId'])) {
                        $found[] = ['elementId' => $elementId, 'siteId' => $siteId, 'layoutElementUid' => $uid, 'raw' => $content[$uid] ?? null];
                    }
                }
            }

            return $found;
        },
        static function (array $ids) use ($elements, &$asked): array {
            $asked[] = $ids;

            return array_intersect_key($elements, array_flip($ids));
        },
        $describe ?? static fn (int $id, int $siteId): array => ['title' => "Title {$id}", 'cpEditUrl' => "https://cp.test/admin/edit/{$id}?site={$siteId}"],
        static fn (string $component): ?ComponentView => $views[$component] ?? null,
        static fn (string $component): ?Preset => $defaults[$component] ?? null,
        static fn (): array => $templates,
    );
}

// Pre:  none
// Post: returns the Usage the harness's manager guards with (its content fixture is empty unless the test
//       fills it)
function fl_us_harness_usage(Harness $h): Usage
{
    return $h->usage;
}

// Pre:  $h has its presets stored
// Post: returns the stored preset with $uid (fails the test when there is none)
function fl_us_stored(Harness $h, string $uid): Preset
{
    $preset = $h->manager()->byUid($uid);
    expect($preset)->not->toBeNull();

    return $preset;
}

// Pre:  $nodes are flat root nodes, each an id with optional styleRef and defaultStyle
// Post: returns the view of a one-variant $handle manifest over $nodes, loaded against TestRegistry: a node
//       with a styleRef is a button link, any other a div
function fl_us_view(string $handle, array $nodes, string $variant = 'default'): ComponentView
{
    $tree = array_map(static fn (array $node): array => $node + ['label' => ucfirst($node['id'])] + (isset($node['styleRef']) ? ['tag' => 'a', 'profile' => 'button'] : ['tag' => 'div']), $nodes);

    return new ComponentView((new ManifestLoader())->fromArray(['handle' => $handle, 'name' => ucfirst($handle), 'category' => 'modules', 'settingsVersion' => 1, 'variants' => [$variant => ['label' => ucfirst($variant), 'nodes' => $tree]]], TestRegistry::get()));
}

// Pre:  none
// Post: returns a hero preset with the shipped split uid (and $dateUpdated)
function fl_us_hero(string $dateUpdated = '2026-10-14 10:00:00'): Preset
{
    return new Preset(FL_US_HERO_UID, 'hero', 'default', 'split', 'Split', 1, [], 0, Preset::SOURCE_DEFAULT, dateUpdated: $dateUpdated);
}

// Pre:  none
// Post: returns an element entry for the fixtures
function fl_us_el(?int $ownerId = null, string $type = Entry::class, ?int $draftId = null, ?int $revisionId = null, bool $trashed = false): array
{
    return ['type' => $type, 'draftId' => $draftId, 'revisionId' => $revisionId, 'trashed' => $trashed, 'ownerId' => $ownerId];
}

describe('content users from the content JSON', function () {
    it('finds the uid under the PresetField keys, typed by the owner chain, root title and URL', function () {
        $hero = FL_US_HERO_UID;
        $contents = [
            // a nested hero entry of page 10
            '100:1' => json_encode([FL_US_HERO_KEY => $hero, 'aaaaaaaa-0000-4000-8000-000000000000' => 'Some title']),
            // the same nested entry in a second site, with the uid in other case and spaces
            '100:2' => json_encode([FL_US_HERO_KEY => '  ' . strtoupper($hero) . ' ']),
            // a nested entry owned by a draft of page 10
            '101:1' => json_encode([FL_US_HERO_KEY => $hero]),
            // a nested entry owned by a revision
            '102:1' => json_encode([FL_US_HERO_KEY => $hero]),
            // a global set holding the value directly, under the second placement
            '200:1' => json_encode([FL_US_HERO_KEY_2 => $hero]),
            // not users: row ids (an integer and a digit string), another preset, another row id, null, a
            // trashed element, a trashed owner, a missing owner
            '103:1' => json_encode([FL_US_HERO_KEY => 216]),
            '104:1' => json_encode([FL_US_HERO_KEY => '216']),
            '105:1' => json_encode([FL_US_HERO_KEY => '88dd1d99-290b-4047-9a83-bd755bce7b5e']),
            '106:1' => json_encode([FL_US_HERO_KEY => 217]),
            '107:1' => json_encode([FL_US_HERO_KEY => null]),
            '108:1' => json_encode([FL_US_HERO_KEY => $hero]),
            '109:1' => json_encode([FL_US_HERO_KEY => $hero]),
            '110:1' => json_encode([FL_US_HERO_KEY => $hero]),
            // the uid under a key that is no hero placement
            '111:1' => json_encode(['bbbbbbbb-0000-4000-8000-000000000000' => $hero]),
        ];
        $elements = [
            10 => fl_us_el(),
            11 => fl_us_el(null, Entry::class, draftId: 5),
            12 => fl_us_el(null, Entry::class, revisionId: 7),
            13 => fl_us_el(trashed: true),
            100 => fl_us_el(10),
            101 => fl_us_el(11),
            102 => fl_us_el(12, Entry::class, revisionId: 8),
            103 => fl_us_el(10),
            104 => fl_us_el(10),
            105 => fl_us_el(10),
            106 => fl_us_el(10),
            107 => fl_us_el(10),
            108 => fl_us_el(10, trashed: true),
            109 => fl_us_el(13),
            110 => fl_us_el(999),
            111 => fl_us_el(10),
            200 => fl_us_el(null, GlobalSet::class),
        ];

        $usage = fl_us_usage($contents, $elements, [], $asked)->of(fl_us_hero());

        expect(array_map(static fn (array $c): array => [$c['elementId'], $c['siteId'], $c['type'], $c['field'], $c['rootId']], $usage['content']))->toBe([
            [100, 1, 'entry', 'fl_hero_dropdown', 10],
            [100, 2, 'entry', 'fl_hero_dropdown', 10],
            [200, 1, 'global', 'fl_hero_alt', 200],
            [101, 1, 'draft', 'fl_hero_dropdown', 11],
            [102, 1, 'revision', 'fl_hero_dropdown', 12],
        ])
            ->and($usage['content'][0]['title'])->toBe('Title 10')
            ->and($usage['content'][0]['cpEditUrl'])->toBe('https://cp.test/admin/edit/10?site=1')
            ->and($usage['content'][1]['cpEditUrl'])->toBe('https://cp.test/admin/edit/10?site=2')
            ->and(array_keys($usage['content'][0]))->toBe(['elementId', 'siteId', 'title', 'cpEditUrl', 'hidden', 'type', 'field', 'fieldName', 'rootId'])
            ->and(array_column($usage['content'], 'fieldName'))->toBe(['Hero', 'Hero', 'Alternative hero', 'Hero', 'Hero'])
            ->and($usage['presets'])->toBe([])
            ->and(Usage::blocking($usage))->toBeTrue()
            // owners are read level by level, each id once
            ->and(array_map(static fn (array $ids): array => array_values(array_unique($ids)), $asked))->toBe([
                [100, 101, 102, 200, 108, 109, 110],
                [10, 11, 12, 13, 999],
            ]);
    });

    it('reports nothing for a component without placements or a preset nobody uses', function () {
        $other = new Preset('33333333-3333-4333-8333-333333333333', 'hero', 'default', 'other', 'Other', 1, []);
        $cta = new Preset(FL_US_HERO_UID, 'cta', 'default', 'x', 'X', 1, []);
        $usage = fl_us_usage(['100:1' => json_encode([FL_US_HERO_KEY => FL_US_HERO_UID])], [100 => fl_us_el()]);

        expect($usage->of($other))->toBe(['content' => [], 'presets' => [], 'templates' => []])
            ->and($usage->of($cta))->toBe(['content' => [], 'presets' => [], 'templates' => []]);
    });

    it('does not block on revisions only', function () {
        $usage = fl_us_usage(['102:1' => json_encode([FL_US_HERO_KEY => FL_US_HERO_UID])], [12 => fl_us_el(null, Entry::class, revisionId: 7), 102 => fl_us_el(12)])->of(fl_us_hero());

        expect(array_column($usage['content'], 'type'))->toBe(['revision'])
            ->and(Usage::blocking($usage))->toBeFalse();
    });
});

describe('Usage::matches and Usage::classify', function () {
    it('matches the uid in any case and nothing else', function (mixed $raw, bool $expected) {
        expect(Usage::matches($raw, FL_US_HERO_UID))->toBe($expected);
    })->with([
        'uid' => [FL_US_HERO_UID, true],
        'upper case, spaces' => [' ' . strtoupper(FL_US_HERO_UID), true],
        'other uid' => ['88dd1d99-290b-4047-9a83-bd755bce7b5e', false],
        'v1 id' => [216, false],
        'v1 id string' => ['216', false],
        'float' => [216.0, false],
        'null' => [null, false],
        'array' => [[FL_US_HERO_UID], false],
        'zero' => [0, false],
    ]);

    it('types a value by its owner chain and drops trashed, missing and looping chains', function () {
        $elements = [
            1 => fl_us_el(),
            2 => fl_us_el(1),
            3 => fl_us_el(2),
            4 => fl_us_el(null, Entry::class, draftId: 9),
            5 => fl_us_el(4),
            6 => fl_us_el(null, GlobalSet::class),
            7 => fl_us_el(6),
            8 => fl_us_el(1, revisionId: 3),
            9 => fl_us_el(1, trashed: true),
            10 => fl_us_el(9),
            11 => fl_us_el(12),
            12 => fl_us_el(11),
            13 => fl_us_el(404),
        ];

        expect(Usage::classify(3, $elements))->toBe(['type' => 'entry', 'rootId' => 1])
            ->and(Usage::classify(5, $elements))->toBe(['type' => 'draft', 'rootId' => 4])
            ->and(Usage::classify(7, $elements))->toBe(['type' => 'global', 'rootId' => 6])
            ->and(Usage::classify(6, $elements))->toBe(['type' => 'global', 'rootId' => 6])
            ->and(Usage::classify(8, $elements))->toBe(['type' => 'revision', 'rootId' => 1])
            ->and(Usage::classify(10, $elements))->toBeNull()
            ->and(Usage::classify(11, $elements))->toBeNull()
            ->and(Usage::classify(13, $elements))->toBeNull()
            ->and(Usage::classify(404, $elements))->toBeNull();
    });
});

describe('preset users', function () {
    it('lists the shipped presets that reference a style through a node ref, and cards through refs', function () {
        $presets = fl_us_presets();
        $link = Usage::presetUsers(FL_US_LINK_PRIMARY, $presets);
        $card = Usage::presetUsers(FL_US_CARD_DARK, $presets);

        expect(array_map(static fn (array $u): array => [$u['component'], $u['handle'], $u['via'], $u['paths']], $link))->toEqualCanonicalizing([
            ['hero', 'split', 'ref', ['nodes.button.ref']],
        ])
            ->and(array_map(static fn (array $u): array => [$u['component'], $u['handle'], $u['via'], $u['paths']], $card))->toBe([
                ['testimonials', 'grid', 'refs', ['refs.card']],
            ])
            ->and(array_keys($card[0]))->toBe(['uid', 'component', 'handle', 'name', 'via', 'paths'])
            ->and(Usage::presetUsers('99999999-9999-4999-8999-999999999999', $presets))->toBe([]);
    });

    it('blocks the delete of a referenced preset with no content user', function () {
        $presets = fl_us_presets();
        $style = array_values(array_filter($presets, static fn (Preset $p): bool => $p->uid === FL_US_LINK_PRIMARY))[0];
        $usage = fl_us_usage([], [], $presets)->of($style);

        expect($usage['content'])->toBe([])
            ->and(count($usage['presets']))->toBe(1)
            ->and(Usage::blocking($usage))->toBeTrue()
            ->and(Usage::inUseMessage($style, $usage))->toBe('The link-style preset “Primary” is still used by 1 preset. Change it to another preset first.');
    });
});

describe('GET api/presets/<uid>/usage and the guarded delete', function () {
    it('answers the usage, or 404', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $h->place('hero', FL_US_HERO_KEY, 'fl_hero_dropdown', 'Hero', 1);
        $h->element(10, 9);
        $h->element(100, 1, [FL_US_HERO_KEY => FL_US_HERO_UID], 10);
        $ok = $h->api()->usage(FL_US_HERO_UID);
        $missing = $h->api()->usage('99999999-9999-4999-8999-999999999999');

        expect($ok['status'])->toBe(200)
            ->and($ok['body']['data']['content'][0]['type'])->toBe('entry')
            ->and(json_decode(ApiEnvelope::encode($ok['body']), true)['data']['presets'])->toBe([])
            ->and($missing)->toBe(['status' => 404, 'body' => ['ok' => false, 'errors' => [['path' => 'uid', 'code' => 'not_found', 'message' => 'No preset with uid 99999999-9999-4999-8999-999999999999.']]]]);
    });

    it('refuses with 409 in_use and the usage as data, deleting nothing', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $h->place('hero', FL_US_HERO_KEY, 'fl_hero_dropdown', 'Hero', 1);
        $h->element(10, 9, [], null, Entry::class, draftId: 5);
        $h->element(100, 1, [FL_US_HERO_KEY => FL_US_HERO_UID], 10);
        $hero = fl_us_stored($h, FL_US_HERO_UID);
        $writes = $h->config->writes;

        $result = ApiController::versioned($hero, ['expectedVersion' => PresetVersion::of($hero)], static fn () => $h->api()->delete($hero->uid));

        expect($result['status'])->toBe(409)
            ->and($result['body']['errors'])->toBe([['path' => 'uid', 'code' => 'in_use', 'message' => 'The hero preset “Split” is still used by 1 draft value. Change it to another preset first.']])
            ->and($result['body']['data'])->toBe(['content' => [[
                'elementId' => 100, 'siteId' => 1, 'title' => 'Title 10', 'cpEditUrl' => 'https://cp.test/admin/edit/10?site=1', 'hidden' => false,
                'type' => 'draft', 'field' => 'fl_hero_dropdown', 'fieldName' => 'Hero', 'rootId' => 10,
            ]], 'presets' => [], 'templates' => []])
            ->and($h->config->writes)->toBe($writes)
            ->and($h->manager()->byUid(FL_US_HERO_UID))->not->toBeNull();
    });

    it('checks the version first: a stale expectedVersion is a 409 version_conflict, nothing asked', function () {
        $hero = fl_us_hero();
        $asked = false;
        $result = ApiController::versioned($hero, ['expectedVersion' => '2026-01-01T00:00:00+00:00'], static function () use (&$asked): array {
            $asked = true;

            return ['status' => 200, 'body' => ApiEnvelope::success([])];
        });

        expect($result['status'])->toBe(409)
            ->and($result['body']['errors'][0]['code'])->toBe('version_conflict')
            ->and($asked)->toBeFalse();
    });

    it('deletes when only revisions use the preset, and the handler drops its review', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $h->place('hero', FL_US_HERO_KEY, 'fl_hero_dropdown', 'Hero', 1);
        $h->element(12, 9, [], null, Entry::class, revisionId: 7);
        $h->element(102, 1, [FL_US_HERO_KEY => FL_US_HERO_UID], 12, revisionId: 8);
        $hero = fl_us_stored($h, FL_US_HERO_UID);
        $h->reviews->set(FL_US_HERO_UID, 'open', 'Check it', true, 1);

        expect(array_column($h->manager()->usage($hero)['content'], 'type'))->toBe(['revision']);

        $result = ApiController::versioned($hero, ['expectedVersion' => PresetVersion::of($hero)], static fn () => $h->api()->delete($hero->uid));

        expect($result['status'])->toBe(200)
            ->and($result['body']['data']['version'])->toBe(PresetVersion::of($hero))
            ->and($h->manager()->byUid(FL_US_HERO_UID))->toBeNull()
            ->and($h->reviews->rowFor(FL_US_HERO_UID))->toBeNull();
    });

    it('answers 404 for a missing preset', function () {
        $h = Harness::real();
        $result = ApiController::versioned(null, ['expectedVersion' => 'x'], static fn () => $h->api()->delete('99999999-9999-4999-8999-999999999999'));

        expect($result['status'])->toBe(404)
            ->and($result['body']['errors'][0]['code'])->toBe('not_found');
    });

    it('deletes through the real stack only when unused, end to end with the manager', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $card = fl_us_stored($h, FL_US_CARD_DARK);
        $refused = $h->api()->delete($card->uid);

        expect($refused['status'])->toBe(409)
            ->and($refused['body']['data']['presets'][0]['handle'])->toBe('grid')
            ->and($h->manager()->byUid($card->uid))->not->toBeNull();

        $unused = $h->create('testimonials-card', 'dark', 'spare')->preset;
        $done = $h->api()->delete($unused->uid);

        expect($done['status'])->toBe(200)
            ->and($done['body'])->not->toHaveKey('warnings')
            ->and($h->manager()->byUid($unused->uid))->toBeNull();
    });
});

describe('default style users (P4-CONTRACTS §11 carry-over)', function () {
    it('lists the shipped presets whose defaultStyle nodes render with the default, as StyleRefs::effectiveRef() resolves them', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $presets = $h->manager()->all();
        $primary = fl_us_stored($h, FL_US_BUTTON_PRIMARY);
        $library = $h->catalog->library();
        $refs = new StyleRefs($library, new ShippedPresetSource($presets));
        $expected = [];
        foreach ($presets as $preset) {
            $definition = $library->get($preset->component);
            if ($preset->uid === $primary->uid || $definition === null) {
                continue;
            }
            foreach ($definition->nodeIds($preset->variant) as $id) {
                $settings = $preset->settings['nodes'][$id] ?? [];
                if (($settings['ref'] ?? null) !== $primary->uid && $refs->effectiveRef($definition->node($preset->variant, $id), $settings) === $primary->uid) {
                    $expected["{$preset->component}/{$preset->handle}"][] = "nodes.{$id}";
                }
            }
        }

        $users = Usage::defaultUsers($primary, $presets, $h->manager()->defaultFor('button-style'), static fn (string $c): ?ComponentView => $h->catalog->component($c));
        $actual = [];
        foreach ($users as $user) {
            $actual["{$user['component']}/{$user['handle']}"] = $user['paths'];
        }

        expect($actual)->toBe($expected)
            ->and(count($actual))->toBeGreaterThan(20)
            ->and($actual['cta/text-left'])->toBe(['nodes.button'])
            // its section CTA button has no default style
            ->and($actual['entries/featured-grid'])->toBe(['nodes.featuredButton', 'nodes.button'])
            // its cta node names the default explicitly, so only its mobile cta falls back
            ->and($actual['nav/links-left'])->toBe(['nodes.mobileCta'])
            // its buttons name another style preset
            ->and($actual)->not->toHaveKey('hero/split')
            ->and(array_keys($users[0]))->toBe(['uid', 'component', 'handle', 'name', 'via', 'paths'])
            ->and(array_unique(array_column($users, 'via')))->toBe(['default']);
    });

    it('lists nothing for a preset that is not its component’s effective default', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $presets = $h->manager()->all();
        $primary = fl_us_stored($h, FL_US_BUTTON_PRIMARY);
        $secondary = fl_us_stored($h, FL_US_BUTTON_SECONDARY);
        $view = static fn (string $c): ?ComponentView => $h->catalog->component($c);

        expect(Usage::defaultUsers($secondary, $presets, $primary, $view))->toBe([])
            ->and(Usage::defaultUsers($primary, $presets, null, $view))->toBe([])
            // flagged isDefault too, but the default the renderer picks is another one
            ->and(Usage::defaultUsers($primary, $presets, $secondary->with(['isDefault' => true]), $view))->toBe([]);
    });

    it('follows the stored ref, the variant and styleRef[0] node by node', function () {
        $default = new Preset('aaaaaaaa-0000-4000-8000-000000000001', 'button-style', 'default', 'main', 'Main', 1, [], 0, isDefault: true);
        $alt = new Preset('aaaaaaaa-0000-4000-8000-000000000002', 'button-style', 'default', 'alt', 'Alt', 1, [], 1);
        $link = new Preset('aaaaaaaa-0000-4000-8000-000000000003', 'link-style', 'default', 'plain', 'Plain', 1, [], 0, isDefault: true);
        $hero = new Preset('aaaaaaaa-0000-4000-8000-000000000004', 'hero', 'default', 'split', 'Split', 1, []);
        $promo = static fn (string $n, array $nodes, string $variant = 'default'): Preset => new Preset('bbbbbbbb-0000-4000-8000-00000000000' . $n, 'promo', $variant, "p-{$n}", "P {$n}", 1, ['nodes' => $nodes]);
        $presets = [
            $default, $alt, $link, $hero,
            $promo('1', []),
            $promo('2', ['cta' => ['ref' => '']]),
            $promo('3', ['cta' => ['ref' => '99999999-9999-4999-8999-999999999999']]),
            $promo('4', ['cta' => ['ref' => $hero->uid]]),
            $promo('5', ['cta' => ['ref' => $link->uid]]),
            $promo('6', ['cta' => ['ref' => $alt->uid]]),
            $promo('7', ['cta' => ['ref' => $default->uid]]),
            $promo('8', [], 'retired'),
            new Preset('cccccccc-0000-4000-8000-000000000001', 'ghost', 'default', 'g', 'G', 1, []),
        ];
        $views = ['promo' => fl_us_view('promo', [
            ['id' => 'cta', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true],
            ['id' => 'more', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => false],
            ['id' => 'text', 'styleRef' => ['link-style', 'button-style'], 'defaultStyle' => true],
            ['id' => 'box'],
        ])];
        $view = static fn (string $c): ?ComponentView => $views[$c] ?? null;
        $summary = static fn (array $users): array => array_map(static fn (array $u): array => [$u['handle'], $u['paths']], $users);

        expect($summary(Usage::defaultUsers($default, $presets, $default, $view)))->toBe([
            ['p-1', ['nodes.cta']],
            ['p-2', ['nodes.cta']],
            ['p-3', ['nodes.cta']],
            ['p-4', ['nodes.cta']],
            ['p-8', ['nodes.cta']],
        ])
            ->and($summary(Usage::defaultUsers($link, $presets, $link, $view)))->toBe(array_map(static fn (string $n): array => ["p-{$n}", ['nodes.text']], ['1', '2', '3', '4', '5', '6', '7', '8']))
            // p-7 names the default itself: an explicit ref user, not a default one
            ->and(array_map(static fn (array $u): array => [$u['handle'], $u['via']], Usage::presetUsers($default->uid, $presets)))->toBe([['p-7', 'ref']]);
    });

    it('adds the default users to the usage, blocks on them, and says how to unblock', function () {
        $default = new Preset('aaaaaaaa-0000-4000-8000-000000000001', 'button-style', 'default', 'main', 'Main', 1, [], 0, isDefault: true);
        $presets = [
            $default,
            new Preset('bbbbbbbb-0000-4000-8000-000000000001', 'promo', 'default', 'p-1', 'P 1', 1, []),
            new Preset('bbbbbbbb-0000-4000-8000-000000000002', 'promo', 'default', 'p-2', 'P 2', 1, ['nodes' => ['cta' => ['ref' => $default->uid]], 'refs' => ['badge' => $default->uid]]),
            new Preset('bbbbbbbb-0000-4000-8000-000000000003', 'promo', 'default', 'p-3', 'P 3', 1, []),
        ];
        $views = ['promo' => fl_us_view('promo', [
            ['id' => 'cta', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true],
            ['id' => 'extra', 'styleRef' => ['button-style'], 'defaultStyle' => true],
        ])];
        $usage = fl_us_usage([], [], $presets, $asked, $views, ['button-style' => $default])->of($default);
        $only = ['content' => [], 'presets' => array_values(array_filter($usage['presets'], static fn (array $u): bool => $u['via'] === Usage::VIA_DEFAULT))];
        $withContent = ['content' => [['elementId' => 100, 'siteId' => 1, 'title' => 'Home', 'cpEditUrl' => null, 'type' => 'entry', 'field' => 'fl_promo', 'rootId' => 10]], 'presets' => $only['presets']];

        expect(array_map(static fn (array $u): array => [$u['handle'], $u['via'], $u['paths']], $usage['presets']))->toBe([
            ['p-2', 'ref', ['nodes.cta.ref']],
            ['p-2', 'refs', ['refs.badge']],
            ['p-1', 'default', ['nodes.cta', 'nodes.extra']],
            ['p-2', 'default', ['nodes.extra']],
            ['p-3', 'default', ['nodes.cta', 'nodes.extra']],
        ])
            ->and(Usage::blocking($usage))->toBeTrue()
            ->and(Usage::blocking($only))->toBeTrue()
            ->and(Usage::inUseMessage($default, $usage))->toBe('The button-style preset “Main” is still used by 1 preset, 3 presets as the default style. Change it to another preset and make another button-style preset the default first.')
            ->and(Usage::inUseMessage($default, $only))->toBe('The button-style preset “Main” is still used by 3 presets as the default style. Make another button-style preset the default first.')
            ->and(Usage::inUseMessage($default, $withContent))->toBe('The button-style preset “Main” is still used by 1 entry value, 3 presets as the default style. Change it to another preset and make another button-style preset the default first.')
            // a preset that is not the default has no default users
            ->and(fl_us_usage([], [], $presets, $asked, $views, [])->of($default)['presets'])->toHaveCount(2);
    });

    it('refuses to delete the default button style through the real stack until another preset is the default', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $usage = fl_us_harness_usage($h);
        $primary = fl_us_stored($h, FL_US_BUTTON_PRIMARY);
        $refused = ApiController::versioned($primary, ['expectedVersion' => PresetVersion::of($primary)], static fn () => $h->api()->delete($primary->uid));
        $body = json_decode(ApiEnvelope::encode($refused['body']), true, 512, JSON_THROW_ON_ERROR);
        $implicit = array_values(array_filter($body['data']['presets'], static fn (array $u): bool => $u['via'] === 'default'));

        expect($refused['status'])->toBe(409)
            ->and($body['errors'][0]['code'])->toBe('in_use')
            ->and($body['errors'][0]['message'])->toStartWith('The button-style preset “Primary” is still used by 6 presets, ')
            ->and($body['errors'][0]['message'])->toEndWith(' presets as the default style. Change them to another preset and make another button-style preset the default first.')
            ->and(count($implicit))->toBeGreaterThan(20)
            ->and(array_keys($implicit[0]))->toBe(['uid', 'component', 'handle', 'name', 'via', 'paths'])
            ->and(array_map(static fn (array $u): array => [$u['component'], $u['handle'], $u['via']], $body['data']['presets']))->toContain(['nav', 'links-left', 'ref'], ['form', 'stacked', 'ref'], ['form', 'split', 'ref'], ['footer', 'newsletter-column', 'ref'], ['nav', 'links-left', 'default'], ['cta', 'text-left', 'default'])
            ->and($h->manager()->byUid($primary->uid))->not->toBeNull();

        expect($h->manager()->save(fl_us_stored($h, FL_US_BUTTON_SECONDARY)->with(['isDefault' => true]))->ok)->toBeTrue();
        $after = $usage->of(fl_us_stored($h, FL_US_BUTTON_PRIMARY));

        expect(array_map(static fn (array $u): array => [$u['component'], $u['handle'], $u['via']], $after['presets']))->toBe([['footer', 'newsletter-column', 'ref'], ['footer', 'newsletter-top', 'ref'], ['footer', 'newsletter-band', 'ref'], ['form', 'stacked', 'ref'], ['form', 'split', 'ref'], ['nav', 'links-left', 'ref']])
            ->and(array_column($usage->of(fl_us_stored($h, FL_US_BUTTON_SECONDARY))['presets'], 'via'))->toContain('default');
    });

    it('deletes a default preset that no node falls back to', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $spare = $h->manager()->save(new Preset('', 'link-style', 'default', 'spare', 'Spare', 1, [], null, Preset::SOURCE_USER, isDefault: true))->preset;
        $usage = fl_us_harness_usage($h);

        expect($h->manager()->defaultFor('link-style')?->uid)->toBe($spare->uid)
            ->and($usage->of($spare))->toBe(['content' => [], 'presets' => [], 'templates' => []]);

        $done = $h->api()->delete($spare->uid);

        expect($done['status'])->toBe(200)
            ->and($h->manager()->byUid($spare->uid))->toBeNull();
    });
});

describe('console presets/delete', function () {
    it('refuses an in-use preset with the API rule: lists the users, exits DATAERR, asks and deletes nothing', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $usage = fl_us_harness_usage($h);
        $primary = fl_us_stored($h, FL_US_BUTTON_PRIMARY);
        $asked = false;
        $deleted = false;
        $outcome = PresetsController::runDelete(
            $primary->uid,
            $primary,
            static fn (string $uid): ?WriteResult => $h->manager()->deleteRefusal($uid),
            static function () use (&$asked): bool {
                $asked = true;

                return true;
            },
            static function () use (&$deleted): WriteResult {
                $deleted = true;

                return WriteResult::failure([]);
            },
        );
        $line = static fn (string $what, string $via, string $paths, string $uid): array => ['stdout', '    ' . str_pad('preset', 9) . ' ' . str_pad($what, 36) . ' ' . str_pad($via, 24) . ' ' . $paths . "  ({$uid})\n"];

        expect($outcome['exit'])->toBe(ExitCode::DATAERR)
            ->and($outcome['output'][0])->toBe(['stderr', 'error [in_use] uid: ' . Usage::inUseMessage($primary, $usage->of($primary)) . "\n"])
            ->and($outcome['output'][1])->toBe(['stdout', "Used by:\n"])
            ->and($outcome['output'])->toContain(
                $line('nav/links-left', 'ref', 'nodes.cta.ref', '66f46f17-7ee5-48b8-9012-27d78ac53af3'),
                $line('nav/links-left', 'default', 'nodes.mobileCta', '66f46f17-7ee5-48b8-9012-27d78ac53af3'),
            )
            ->and(count($outcome['output']))->toBe(2 + count($usage->of($primary)['presets']))
            ->and($asked)->toBeFalse()
            ->and($deleted)->toBeFalse()
            ->and($h->manager()->byUid($primary->uid))->not->toBeNull();
    });

    it('prints content users with their edit URL and marks revisions as not blocking', function () {
        $usage = ['content' => [
            ['elementId' => 100, 'siteId' => 1, 'title' => 'Home', 'cpEditUrl' => 'https://cp.test/admin/entries/pages/10', 'type' => 'entry', 'field' => 'fl_hero_dropdown', 'rootId' => 10],
            ['elementId' => 102, 'siteId' => 2, 'title' => null, 'cpEditUrl' => null, 'type' => 'revision', 'field' => 'fl_hero_dropdown', 'rootId' => 12],
        ], 'presets' => [['uid' => FL_US_LINK_PRIMARY, 'component' => 'nav', 'handle' => 'links-center', 'name' => 'Links center', 'via' => 'ref', 'paths' => ['nodes.link.ref', 'nodes.dropdown.ref']]]];

        expect(PresetsController::renderInUse(fl_us_hero(), $usage))->toBe([
            ['stderr', "error [in_use] uid: The hero preset “Split” is still used by 1 entry value, 1 preset. Change them to another preset first.\n"],
            ['stdout', "Used by:\n"],
            ['stdout', '    entry     ' . str_pad('Home', 36) . ' ' . str_pad('fl_hero_dropdown', 24) . " https://cp.test/admin/entries/pages/10\n"],
            ['stdout', '    revision  ' . str_pad('Element 102', 36) . ' ' . str_pad('fl_hero_dropdown', 24) . " element 102, site 2  (kept, not blocking)\n"],
            ['stdout', '    preset    ' . str_pad('nav/links-center', 36) . ' ' . str_pad('ref', 24) . ' nodes.link.ref, nodes.dropdown.ref  (' . FL_US_LINK_PRIMARY . ")\n"],
        ]);
    });

    it('prints the page templates that use the preset', function () {
        $usage = ['content' => [], 'presets' => [], 'templates' => [['uid' => '77777777-7777-4777-8777-777777777777', 'handle' => 'home', 'name' => 'Home', 'paths' => ['sections.0.modules.0.preset']]]];

        expect(PresetsController::renderInUse(fl_us_hero(), $usage))->toBe([
            ['stderr', "error [in_use] uid: The hero preset “Split” is still used by the page template “Home”. Change it to another preset first.\n"],
            ['stdout', "Used by:\n"],
            ['stdout', '    template  ' . str_pad('home', 36) . ' ' . str_pad('Home', 24) . " sections.0.modules.0.preset  (77777777-7777-4777-8777-777777777777)\n"],
        ]);
    });

    it('asks, then deletes an unused preset; revisions alone do not block; not confirmed deletes nothing', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $spare = $h->create('testimonials-card', 'dark', 'spare')->preset;
        $h->place('testimonials-card', FL_US_HERO_KEY, 'fl_card', 'Card', 4);
        $h->element(12, 9, [], null, Entry::class, revisionId: 7);
        $h->element(102, 4, [FL_US_HERO_KEY => $spare->uid], 12, revisionId: 8);
        $revisionOnly = static fn (string $uid): ?WriteResult => $h->manager()->deleteRefusal($uid);
        $delete = static fn (string $uid): WriteResult => $h->service->delete($uid);

        expect(array_column($h->manager()->usage($spare)['content'], 'type'))->toBe(['revision']);
        $questions = [];

        $declined = PresetsController::runDelete($spare->uid, $spare, $revisionOnly, static function (string $q) use (&$questions): bool {
            $questions[] = $q;

            return false;
        }, $delete);

        expect($declined)->toBe(['output' => [], 'exit' => ExitCode::OK])
            ->and($questions)->toBe(['Delete the “Spare” testimonials-card preset (spare)?'])
            ->and($h->manager()->byUid($spare->uid))->not->toBeNull();

        $done = PresetsController::runDelete($spare->uid, $spare, $revisionOnly, static fn (): bool => true, $delete);

        expect($done)->toBe(['output' => [['success', "Deleted testimonials-card/spare ({$spare->uid})."]], 'exit' => ExitCode::OK])
            ->and($h->manager()->byUid($spare->uid))->toBeNull();
    });

    it('answers NOINPUT for an unknown uid without reading usage, and NOPERM when read-only, before asking', function () {
        $unknown = PresetsController::runDelete('99999999-9999-4999-8999-999999999999', null, static fn () => throw new \LogicException('not asked'), static fn () => throw new \LogicException('not asked'), static fn () => throw new \LogicException('not asked'));

        expect($unknown)->toBe(['output' => [['stderr', "No preset with uid 99999999-9999-4999-8999-999999999999.\n"]], 'exit' => ExitCode::NOINPUT]);

        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $spare = $h->create('testimonials-card', 'dark', 'spare')->preset;
        $h->canEdit = false;
        $refused = PresetsController::runDelete($spare->uid, $spare, static fn (string $uid): ?WriteResult => $h->manager()->deleteRefusal($uid), static fn (): bool => throw new \LogicException('not asked'), static fn (): WriteResult => throw new \LogicException('not deleted'));

        expect($refused)->toBe(['output' => [['stderr', 'error [read_only] ' . PresetManager::READ_ONLY_REASON . "\n"]], 'exit' => ExitCode::NOPERM])
            ->and($h->manager()->byUid($spare->uid))->not->toBeNull();
    });
});

describe('removing isDefault from a default that presets fall back to (block and list)', function () {
    it('reports who relies on the default, and words the refusal by kind', function () {
        $default = new Preset('aaaaaaaa-0000-4000-8000-000000000001', 'button-style', 'default', 'main', 'Main', 1, [], 0, isDefault: true);
        $alt = new Preset('aaaaaaaa-0000-4000-8000-000000000002', 'button-style', 'default', 'alt', 'Alt', 1, [], 1);
        $promo = new Preset('bbbbbbbb-0000-4000-8000-000000000001', 'promo', 'default', 'p-1', 'P 1', 1, []);
        $views = ['promo' => fl_us_view('promo', [['id' => 'cta', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true]])];
        $usage = fl_us_usage([], [], [], $asked, $views);
        $cleared = $default->with(['isDefault' => false]);
        $value = ['elementId' => 100, 'siteId' => 1, 'title' => 'Home', 'cpEditUrl' => null, 'type' => 'entry', 'field' => 'fl_button', 'fieldName' => 'Button', 'rootId' => 10, 'via' => 'default'];

        expect(array_map(static fn (array $u): array => [$u['handle'], $u['via'], $u['paths']], $usage->ofDefault($default, [$cleared, $alt, $promo])['presets']))->toBe([['p-1', 'default', ['nodes.cta']]])
            ->and($usage->ofDefault($default, [$cleared, $alt, $promo])['content'])->toBe([])
            // nobody falls back to it
            ->and($usage->ofDefault($default, [$cleared, $alt]))->toBe(['content' => [], 'presets' => [], 'templates' => []])
            ->and(Usage::defaultInUseMessage($default, ['content' => [], 'presets' => [['uid' => $promo->uid], ['uid' => 'x']]]))->toBe('The button-style preset “Main” is the default style of 2 presets. Make another button-style preset the default first.')
            ->and(Usage::defaultInUseMessage($default, ['content' => [], 'presets' => [['uid' => $promo->uid]]]))->toBe('The button-style preset “Main” is the default style of 1 preset. Make another button-style preset the default first.')
            ->and(Usage::defaultInUseMessage($default, ['content' => [$value], 'presets' => []]))->toBe('The button-style preset “Main” is the default of 1 value with no preset of their own. Make another button-style preset the default first.')
            ->and(Usage::defaultInUseMessage($default, ['content' => [$value, $value + ['elementId' => 101]], 'presets' => [['uid' => $promo->uid]]]))->toBe('The button-style preset “Main” is the default style of 1 preset and the default of 2 values with no preset of their own. Make another button-style preset the default first.');
    });

    it('refuses the API update with 409 in_use and the users, writing nothing; other updates pass', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $primary = fl_us_stored($h, FL_US_BUTTON_PRIMARY);
        $writes = $h->config->writes;
        $refused = $h->api()->update(FL_US_BUTTON_PRIMARY, ['isDefault' => false, 'name' => 'Renamed']);
        $body = json_decode(ApiEnvelope::encode($refused['body']), true, 512, JSON_THROW_ON_ERROR);
        $users = Usage::defaultUsers($primary, $h->manager()->all(), $primary, static fn (string $c): ?ComponentView => $h->catalog->component($c));

        expect($refused['status'])->toBe(409)
            ->and($body['errors'])->toBe([['path' => 'isDefault', 'code' => 'in_use', 'message' => 'The button-style preset “Primary” is the default style of ' . count($users) . ' presets. Make another button-style preset the default first.']])
            ->and($body['data'])->toBe(['content' => [], 'presets' => $users, 'templates' => []])
            ->and(count($users))->toBeGreaterThan(20)
            ->and($h->config->writes)->toBe($writes)
            ->and(fl_us_stored($h, FL_US_BUTTON_PRIMARY)->isDefault)->toBeTrue()
            ->and(fl_us_stored($h, FL_US_BUTTON_PRIMARY)->name)->toBe('Primary');

        expect($h->api()->update(FL_US_BUTTON_PRIMARY, ['name' => 'Primary button'])['status'])->toBe(200)
            ->and($h->api()->update(FL_US_BUTTON_PRIMARY, ['isDefault' => true])['status'])->toBe(200)
            ->and($h->api()->update('99999999-9999-4999-8999-999999999999', ['isDefault' => false])['status'])->toBe(404)
            ->and(fl_us_stored($h, FL_US_BUTTON_PRIMARY)->name)->toBe('Primary button');
    });

    it('lets another preset become the default, which moves the users; a default nobody falls back to may be cleared', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();

        $moved = $h->api()->update(FL_US_BUTTON_SECONDARY, ['isDefault' => true]);
        $primary = fl_us_stored($h, FL_US_BUTTON_PRIMARY);

        expect($moved['status'])->toBe(200)
            ->and($primary->isDefault)->toBeFalse()
            ->and($h->api()->update(FL_US_BUTTON_PRIMARY, ['isDefault' => false])['status'])->toBe(200)
            ->and($h->api()->update(FL_US_BUTTON_SECONDARY, ['isDefault' => false])['status'])->toBe(409);

        $spare = $h->manager()->save(new Preset('', 'link-style', 'default', 'spare', 'Spare', 1, [], null, Preset::SOURCE_USER, isDefault: true))->preset;
        $cleared = $h->api()->update($spare->uid, ['isDefault' => false]);

        expect($cleared['status'])->toBe(200)
            ->and(fl_us_stored($h, $spare->uid)->isDefault)->toBeFalse();
    });

    it('marks an import entry that clears the default invalid, unless the payload makes another preset the default', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $primary = fl_us_stored($h, FL_US_BUTTON_PRIMARY);
        $secondary = fl_us_stored($h, FL_US_BUTTON_SECONDARY);
        $entry = static fn (Preset $p, bool $isDefault): array => ['uid' => $p->uid, 'component' => $p->component, 'variant' => $p->variant, 'handle' => $p->handle, 'name' => $p->name, 'settings' => $p->settings, 'isDefault' => $isDefault];
        $writes = $h->config->writes;
        $users = Usage::defaultUsers($primary, $h->manager()->all(), $primary, static fn (string $c): ?ComponentView => $h->catalog->component($c));
        $expected = ['path' => 'isDefault', 'code' => 'in_use', 'message' => 'The button-style preset “Primary” is the default style of ' . count($users) . ' presets. Make another button-style preset the default first.'];

        $refused = $h->manager()->import(['presets' => [$entry($secondary, false), $entry($primary, false)]]);
        $checked = $h->manager()->validatePayload(['presets' => [$entry($primary, false)]]);

        expect($refused->ok())->toBeFalse()
            ->and(array_column($refused->items(), 'action'))->toBe(['update', 'invalid'])
            ->and($refused->items()[1]['errors'])->toBe([$expected])
            ->and($h->config->writes)->toBe($writes)
            ->and(fl_us_stored($h, FL_US_BUTTON_PRIMARY)->isDefault)->toBeTrue()
            ->and(array_column($checked->items(), 'action'))->toBe(['invalid'])
            ->and($checked->items()[0]['errors'])->toBe([$expected]);

        $moved = $h->manager()->import(['presets' => [$entry($primary, false), $entry($secondary, true)]]);

        expect($moved->ok())->toBeTrue()
            ->and(fl_us_stored($h, FL_US_BUTTON_PRIMARY)->isDefault)->toBeFalse()
            ->and(fl_us_stored($h, FL_US_BUTTON_SECONDARY)->isDefault)->toBeTrue()
            ->and($h->manager()->defaultFor('button-style')?->uid)->toBe(FL_US_BUTTON_SECONDARY);
    });

    it('lets an import clear the default when its own entries give every fallback node a style', function () {
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $primary = fl_us_stored($h, FL_US_BUTTON_PRIMARY);
        $presets = $h->manager()->all();
        $view = static fn (string $c): ?ComponentView => $h->catalog->component($c);
        $entries = [['uid' => $primary->uid, 'component' => 'button-style', 'variant' => $primary->variant, 'handle' => $primary->handle, 'name' => $primary->name, 'settings' => $primary->settings, 'isDefault' => false]];
        foreach (Usage::defaultUsers($primary, $presets, $primary, $view) as $user) {
            $preset = fl_us_stored($h, $user['uid']);
            $settings = $preset->settings;
            foreach ($user['paths'] as $path) {
                $settings['nodes'][substr($path, strlen('nodes.'))]['ref'] = FL_US_BUTTON_SECONDARY;
            }
            $entries[] = ['uid' => $preset->uid, 'component' => $preset->component, 'variant' => $preset->variant, 'handle' => $preset->handle, 'name' => $preset->name, 'settings' => $settings];
        }

        $report = $h->manager()->import(['presets' => $entries]);

        expect($report->ok())->toBeTrue()
            ->and(fl_us_stored($h, FL_US_BUTTON_PRIMARY)->isDefault)->toBeFalse()
            ->and($h->manager()->defaultFor('button-style'))->toBeNull();
    });
});

describe('places', function () {
    it('gives each preset the pages and global sets that render it, each once and without drafts, the default those that rely on it, and the presets that reference it', function () {
        $presets = fl_us_presets();
        $default = array_values(array_filter($presets, static fn (Preset $p): bool => $p->component === 'hero' && $p->isDefault))[0];
        $other = array_values(array_filter($presets, static fn (Preset $p): bool => $p->component === 'hero' && !$p->isDefault))[0]->uid;
        $value = static fn (string $key, string $raw): string => json_encode([$key => $raw], JSON_THROW_ON_ERROR);
        $usage = fl_us_usage([
            '10:1' => $value(FL_US_HERO_KEY, $other),
            '20:1' => $value(FL_US_HERO_KEY, strtoupper($other)),
            '12:1' => $value(FL_US_HERO_KEY, $other),
            '13:1' => $value(FL_US_HERO_KEY_2, $other),
            '11:1' => $value(FL_US_HERO_KEY, ''),
        ], [
            10 => fl_us_el() + ['layout' => 1],
            20 => fl_us_el(10) + ['layout' => 1],
            12 => fl_us_el(null, Entry::class, 3) + ['layout' => 1],
            13 => fl_us_el(null, GlobalSet::class) + ['layout' => 2],
            11 => fl_us_el() + ['layout' => 1],
        ], $presets, defaults: ['hero' => $default]);
        $hero = $usage->places('hero');
        $buttons = $usage->places('button-style');
        $referencing = array_values(array_unique(array_column(Usage::presetUsers(FL_US_BUTTON_SECONDARY, $presets), 'name', 'uid')));

        expect($hero[$other])->toBe(['places' => ['Title 10', 'Title 13'], 'presets' => []])
            ->and($hero[$default->uid])->toBe(['places' => ['Title 11'], 'presets' => []])
            ->and(count($hero))->toBe(2)
            ->and($referencing)->not->toBe([])
            ->and($buttons[FL_US_BUTTON_SECONDARY])->toBe(['places' => [], 'presets' => $referencing]);
    });

    it('counts the places the current user may not view, naming only the others', function () {
        $presets = fl_us_presets();
        $other = array_values(array_filter($presets, static fn (Preset $p): bool => $p->component === 'hero' && !$p->isDefault))[0]->uid;
        $value = static fn (string $raw): string => json_encode([FL_US_HERO_KEY => $raw], JSON_THROW_ON_ERROR);
        $usage = fl_us_usage(
            ['10:1' => $value($other), '14:1' => $value($other), '15:1' => $value($other)],
            [10 => fl_us_el() + ['layout' => 1], 14 => fl_us_el() + ['layout' => 1], 15 => fl_us_el() + ['layout' => 1]],
            $presets,
            describe: static fn (int $id, int $siteId): array => $id === 10 ? ['title' => 'Title 10', 'cpEditUrl' => null] : ['title' => null, 'cpEditUrl' => null, 'hidden' => true],
        );

        expect($usage->places('hero')[$other]['places'])->toBe(['Title 10', '2 places you can’t view']);
    });

    it('leaves the element ids out of a place the current user may not view', function () {
        $presets = fl_us_presets();
        $other = array_values(array_filter($presets, static fn (Preset $p): bool => $p->component === 'hero' && !$p->isDefault))[0];
        $value = static fn (string $raw): string => json_encode([FL_US_HERO_KEY => $raw], JSON_THROW_ON_ERROR);
        $usage = fl_us_usage(
            ['10:1' => $value($other->uid), '14:1' => $value($other->uid)],
            [10 => fl_us_el() + ['layout' => 1], 14 => fl_us_el() + ['layout' => 1]],
            $presets,
            describe: static fn (int $id, int $siteId): array => $id === 10 ? ['title' => 'Title 10', 'cpEditUrl' => null] : ['title' => null, 'cpEditUrl' => null, 'hidden' => true],
        );
        $keys = static fn (array $items): array => array_map(static fn (array $item): array => [$item['hidden'], array_keys($item)], $items);
        $visible = ['elementId', 'siteId', 'title', 'cpEditUrl', 'hidden', 'type', 'field', 'fieldName', 'rootId'];
        $hidden = ['siteId', 'title', 'cpEditUrl', 'hidden', 'type', 'field', 'fieldName'];

        expect($keys($usage->of($other)['content']))->toBe([[true, $hidden], [false, $visible]])
            ->and($keys($usage->ofComponent('hero')))->toBe([[true, $hidden], [false, $visible]])
            ->and($usage->places('hero')[$other->uid]['places'])->toBe(['Title 10', '1 place you can’t view']);
    });
});

describe('page template users (docs/specs/PAGE-TEMPLATES.md §4.1)', function () {
    // Pre:  $uids are the presets the template's two blocks use
    // Post: returns a template «Home» of one Section on a Section preset holding those blocks
    $template = static fn (string ...$uids): Template => new Template('77777777-7777-4777-8777-777777777777', 'home', 'Home', 1, [[
        'id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'preset' => '88888888-8888-4888-8888-888888888888',
        'modules' => array_map(static fn (string $uid, int $i): array => ['id' => sprintf('bbbbbbbb-bbbb-4bbb-8bbb-%012d', $i), 'component' => 'hero', 'preset' => $uid], $uids, array_keys($uids)),
    ]]);

    it('lists the templates that use a preset, with the paths that name it, and blocks its delete', function () use ($template) {
        $hero = fl_us_hero();
        $usage = fl_us_usage([], [], [$hero], templates: [$template(FL_US_HERO_UID, strtoupper(FL_US_HERO_UID))])->of($hero);

        expect($usage['templates'])->toBe([[
            'uid' => '77777777-7777-4777-8777-777777777777',
            'handle' => 'home',
            'name' => 'Home',
            'paths' => ['sections.0.modules.0.preset', 'sections.0.modules.1.preset'],
        ]])
            ->and(Usage::blocking($usage))->toBeTrue()
            ->and(Usage::inUseMessage($hero, $usage))->toBe('The hero preset “Split” is still used by the page template “Home”. Change it to another preset first.');
    });

    it('lists no template for a preset none uses, which then does not block', function () use ($template) {
        $hero = fl_us_hero();
        $usage = fl_us_usage([], [], [$hero], templates: [$template('99999999-9999-4999-8999-999999999999')])->of($hero);

        expect($usage['templates'])->toBe([])
            ->and(Usage::blocking($usage))->toBeFalse();
    });

    it('names the template among the places on the presets grid', function () use ($template) {
        $hero = fl_us_hero();

        expect(fl_us_usage([], [], [$hero], templates: [$template(FL_US_HERO_UID)])->places('hero'))->toBe([
            FL_US_HERO_UID => ['places' => ['Template · Home'], 'presets' => []],
        ]);
    });
});

describe('batch lookups in Usage', function () {
    it('describes root elements in one batch for of() and loads elements, descriptions and templates once for places()', function () {
        $presets = fl_us_presets();
        $heroPresets = array_values(array_filter($presets, static fn (Preset $p): bool => $p->component === 'hero'));
        expect(count($heroPresets))->toBeGreaterThanOrEqual(2);
        [$first, $second] = [$heroPresets[0], $heroPresets[1]];
        $elementCalls = 0;
        $describeCalls = [];
        $templateCalls = 0;
        $elements = [
            10 => fl_us_el() + ['layout' => 1],
            11 => fl_us_el() + ['layout' => 1],
            100 => fl_us_el(10) + ['layout' => 1],
            101 => fl_us_el(11) + ['layout' => 1],
        ];
        $rows = [
            ['elementId' => 100, 'siteId' => 1, 'layoutElementUid' => FL_US_HERO_KEY, 'raw' => $first->uid],
            ['elementId' => 101, 'siteId' => 1, 'layoutElementUid' => FL_US_HERO_KEY, 'raw' => $second->uid],
            ['elementId' => 100, 'siteId' => 2, 'layoutElementUid' => FL_US_HERO_KEY, 'raw' => $first->uid],
        ];
        $template = new Template('77777777-7777-4777-8777-777777777777', 'home', 'Home', 1, [[
            'id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'preset' => '88888888-8888-4888-8888-888888888888',
            'modules' => [['id' => 'bbbbbbbb-bbbb-4bbb-8bbb-000000000000', 'component' => 'hero', 'preset' => $first->uid]],
        ]]);

        $usage = new Usage(
            static fn (): array => $presets,
            static fn (): array => [FL_US_HERO_KEY => ['field' => 'fl_hero', 'name' => 'Hero', 'layout' => 1]],
            static fn (): array => array_values(array_filter($rows, static fn (array $r): bool => $r['raw'] === $first->uid)),
            static fn (): array => $rows,
            static function (array $ids) use ($elements, &$elementCalls): array {
                $elementCalls++;

                return array_intersect_key($elements, array_flip($ids));
            },
            static fn (): array => throw new RuntimeException('single describe should not be called'),
            static fn (): ?ComponentView => null,
            static fn (): ?Preset => null,
            static function () use ($template, &$templateCalls): array {
                $templateCalls++;

                return [$template];
            },
            static function (array $requests) use (&$describeCalls): array {
                $describeCalls[] = $requests;
                $out = [];
                foreach ($requests as $req) {
                    $out[$req['rootId'] . ':' . $req['siteId']] = ['title' => "Root {$req['rootId']}", 'cpEditUrl' => null];
                }

                return $out;
            },
        );

        $ofFirst = $usage->of($first);
        expect($describeCalls)->toHaveCount(1)
            ->and($describeCalls[0])->toBe([['rootId' => 10, 'siteId' => 1], ['rootId' => 10, 'siteId' => 2]])
            ->and(array_column($ofFirst['content'], 'title'))->toBe(['Root 10', 'Root 10']);

        $elementCalls = 0;
        $describeCalls = [];
        $templateCalls = 0;
        $places = $usage->places('hero');
        expect($elementCalls)->toBe(2) // level 0 (100, 101) + level 1 (10, 11), once for the whole component
            ->and($describeCalls)->toHaveCount(1)
            ->and($templateCalls)->toBe(1)
            ->and($places[$first->uid]['places'])->toBe(['Root 10', 'Template · Home'])
            ->and($places[$second->uid]['places'])->toBe(['Root 11']);
    });
});

