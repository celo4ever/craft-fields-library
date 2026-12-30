<?php

use craft\elements\Entry;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\services\PageLinks;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateApiActions;
use celo4ever\fieldslibrary\templates\TemplateManager;
use celo4ever\fieldslibrary\tests\Presets\Support\InMemoryConfigStore;

require_once __DIR__ . '/support.php';

// Track 2C-1: scoped apply validation and non-destructive draft handling on PageLinks and TemplateManager.

it('returns only changed or removed template uids in PageLinks::changedTemplateIds()', function () {
    $same = ['handle' => 'a', 'name' => 'A', 'sections' => [], 'sortOrder' => 1];
    $oldB = ['handle' => 'b', 'name' => 'B', 'sections' => [], 'sortOrder' => 2];
    $newB = ['handle' => 'b', 'name' => 'B2', 'sections' => [], 'sortOrder' => 2];
    $removedC = ['handle' => 'c', 'name' => 'C', 'sections' => [], 'sortOrder' => 3];

    $changed = PageLinks::changedTemplateIds(
        ['uid-a' => $same, 'uid-b' => $oldB, 'uid-c' => $removedC, 'uid-bad' => 'not-an-array'],
        ['uid-a' => $same, 'uid-b' => $newB, 'uid-d' => ['handle' => 'd', 'name' => 'D', 'sections' => [], 'sortOrder' => 4]],
    );

    expect($changed)->toBe(['uid-b', 'uid-c']);
});

it('allows non-destructive template changes with open drafts and emits a stale_drafts warning without leaking hidden titles', function () {
    $makeEntry = static function (int $id, string $title): Entry {
        $entry = (new ReflectionClass(Entry::class))->newInstanceWithoutConstructor();
        $entry->id = $id;
        $entry->title = $title;

        return $entry;
    };
    $slotC = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    $old = new Template('77777777-7777-4777-8777-777777777777', 't', 'T', 1, [
        ['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => [
            ['id' => FL_TPL_SLOT_B, 'component' => 'hero', 'preset' => FL_TPL_HERO],
        ]],
    ]);
    $added = new Template('77777777-7777-4777-8777-777777777777', 't', 'T', 1, [
        ['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => [
            ['id' => FL_TPL_SLOT_B, 'component' => 'hero', 'preset' => FL_TPL_HERO],
        ]],
        ['id' => $slotC, 'preset' => FL_TPL_SECTION, 'modules' => []],
    ]);
    $visible = $makeEntry(1, 'Home');
    $hidden = $makeEntry(2, 'Secret Draft');
    $canView = static fn (Entry $page): bool => $page->id === 1;

    $result = PageLinks::classifyDraftChanges(
        $old,
        $added,
        [$visible, $hidden],
        static fn (Entry $page): array => [$makeEntry($page->id + 100, 'Draft')],
        static fn (): bool => true,
        $canView,
    );

    expect($result['refusal'])->toBeNull()
        ->and($result['warnings'])->toHaveCount(1)
        ->and($result['warnings'][0]['code'])->toBe('stale_drafts')
        ->and($result['warnings'][0]['path'])->toBe('sections')
        ->and($result['warnings'][0]['message'])->toContain('Home')
        ->and($result['warnings'][0]['message'])->toContain('1 page you can’t view')
        ->and($result['warnings'][0]['message'])->not->toContain('Secret Draft');
});

it('warns when a destructive change only has drafts on unaffected slots and refuses when a draft touches a removed slot', function () {
    $makeEntry = static function (int $id, string $title): Entry {
        $entry = (new ReflectionClass(Entry::class))->newInstanceWithoutConstructor();
        $entry->id = $id;
        $entry->title = $title;

        return $entry;
    };
    $old = new Template('77777777-7777-4777-8777-777777777777', 't', 'T', 1, [
        ['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => [
            ['id' => FL_TPL_SLOT_B, 'component' => 'hero', 'preset' => FL_TPL_HERO],
        ]],
    ]);
    $removedBlock = new Template('77777777-7777-4777-8777-777777777777', 't', 'T', 1, [
        ['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => []],
    ]);
    $visible = $makeEntry(1, 'About');
    $hidden = $makeEntry(2, 'Confidential');
    $canView = static fn (Entry $page): bool => $page->id === 1;

    $unaffected = PageLinks::classifyDraftChanges(
        $old,
        $removedBlock,
        [$visible],
        static fn (): array => [$makeEntry(101, 'Draft')],
        static fn (): bool => false,
        $canView,
    );
    expect($unaffected['refusal'])->toBeNull()
        ->and($unaffected['warnings'])->toHaveCount(1)
        ->and($unaffected['warnings'][0]['code'])->toBe('stale_drafts')
        ->and($unaffected['warnings'][0]['message'])->toContain('About');

    $blocking = PageLinks::classifyDraftChanges(
        $old,
        $removedBlock,
        [$visible, $hidden],
        static fn (): array => [$makeEntry(102, 'Draft')],
        static fn (): bool => true,
        $canView,
    );
    expect($blocking['refusal'])->not->toBeNull()
        ->and($blocking['refusal'])->toContain('About')
        ->and($blocking['refusal'])->toContain('1 page you can’t view')
        ->and($blocking['refusal'])->not->toContain('Confidential')
        ->and($blocking['warnings'])->toBe([]);
});

it('forwards changeWarnings into TemplateManager::save() Outcome and TemplateApiActions::save() envelope', function () {
    $store = new InMemoryConfigStore();
    $presets = fl_tpl_presets();
    $engines = ['section' => 'sections', 'hero' => 'modules'];
    $warning = ['path' => 'sections', 'code' => 'stale_drafts', 'message' => 'Pages have open drafts (Home).'];
    $manager = new TemplateManager(
        $store,
        static fn (): bool => true,
        static fn (string $uid): ?\celo4ever\fieldslibrary\presets\Preset => $presets[$uid] ?? null,
        static fn (string $component): ?string => $engines[$component] ?? null,
        static fn (): string => '00000001-0000-4000-8000-000000000001',
        static fn (): array => [],
        static fn (): ?string => null,
        static fn (): array => [$warning],
    );
    $created = $manager->save(fl_tpl_body())->data;
    $api = new TemplateApiActions($manager);
    $slotC = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    $updated = $api->save(fl_tpl_body([
        'uid' => $created->uid,
        PresetVersion::FIELD => $created->version(),
        'sections' => [
            ['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => [
                ['id' => FL_TPL_SLOT_B, 'component' => 'hero', 'preset' => FL_TPL_HERO],
            ]],
            ['id' => $slotC, 'preset' => FL_TPL_SECTION, 'modules' => []],
        ],
    ]));

    expect($updated['status'])->toBe(200)
        ->and($updated['body']['ok'])->toBeTrue()
        ->and($updated['body']['warnings'])->toBe([$warning]);
});
