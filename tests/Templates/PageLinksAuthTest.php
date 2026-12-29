<?php

use craft\elements\Entry;
use celo4ever\fieldslibrary\controllers\PageLinksController;
use celo4ever\fieldslibrary\controllers\TemplatesController;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\services\PageLinks;
use celo4ever\fieldslibrary\services\Usage;
use celo4ever\fieldslibrary\templates\Template;

require_once __DIR__ . '/support.php';

// Permission and element-visibility checks on PageLinksController, TemplatesController, PageLinks and Usage
// (Track 1A checklist items 2 & 3).

it('gates PageLinksController::sectionGate() with 403 forbidden when createEntries:<sectionUid> is missing', function () {
    $denied = PageLinksController::sectionGate(false, 'Pages');
    $deniedGeneric = PageLinksController::sectionGate(false);

    expect(PageLinksController::sectionGate(true, 'Pages'))->toBeNull()
        ->and($denied['status'])->toBe(403)
        ->and($denied['body']['errors'][0]['code'])->toBe(PresetManager::E_FORBIDDEN)
        ->and($denied['body']['errors'][0]['message'])->toContain('Pages')
        ->and($deniedGeneric['status'])->toBe(403)
        ->and($deniedGeneric['body']['errors'][0]['code'])->toBe(PresetManager::E_FORBIDDEN);
});

it('filters TemplatesController::viewableLinked() to entries the user may view', function () {
    $makeEntry = static function (int $id, string $title): Entry {
        $entry = new class ($id, $title) extends Entry {
            public function __construct(int $id, string $title)
            {
                $this->id = $id;
                $this->title = $title;
            }

            public function getCpEditUrl(): string
            {
                return "/admin/entries/pages/{$this->id}";
            }
        };

        return $entry;
    };

    $visible = $makeEntry(1, 'Public Page');
    $hidden = $makeEntry(2, 'Secret Page');

    $linked = TemplatesController::viewableLinked(
        [$visible, $hidden],
        static fn (Entry $page): bool => $page->id === 1,
    );

    expect($linked)->toBe([
        ['title' => 'Public Page', 'cpEditUrl' => '/admin/entries/pages/1'],
    ]);
});

it('hides elementId, title and cpUrl in Usage::holderPlace() when the user cannot view the element', function () {
    $element = new class () {
        public string $title = 'Private Landing';

        public function getCpEditUrl(): string
        {
            return '/admin/entries/private/42';
        }
    };

    $allowed = Usage::holderPlace($element, 42, Usage::TYPE_ENTRY, static fn (): bool => true);
    $denied = Usage::holderPlace($element, 42, Usage::TYPE_ENTRY, static fn (): bool => false);
    $missing = Usage::holderPlace(null, 99, Usage::TYPE_DRAFT, static fn (): bool => true);

    expect($allowed)->toBe([
        'elementId' => 42,
        'kind' => 'entry',
        'title' => 'Private Landing',
        'cpUrl' => '/admin/entries/private/42',
    ])
        ->and($denied)->toBe([
            'elementId' => null,
            'kind' => 'entry',
            'title' => 'A place you can’t view',
            'cpUrl' => null,
        ])
        ->and($missing)->toBe([
            'elementId' => null,
            'kind' => 'draft',
            'title' => 'A place you can’t view',
            'cpUrl' => null,
        ]);
});

it('never leaks unviewable page titles in PageLinks draft and content refusal messages', function () {
    $makeEntry = static function (int $id, string $title): Entry {
        $entry = (new ReflectionClass(Entry::class))->newInstanceWithoutConstructor();
        $entry->id = $id;
        $entry->title = $title;

        return $entry;
    };
    $p1 = $makeEntry(1, 'Home');
    $p2 = $makeEntry(2, 'Secret Roadmap');
    $p3 = $makeEntry(3, 'Private Board');
    $canView = static fn (Entry $page): bool => $page->id === 1;

    expect(PageLinks::draftPageNames([$p1, $p2], $canView))->toBe('Home, 1 page you can’t view')
        ->and(PageLinks::draftPageNames([$p2, $p3], $canView))->toBe('2 pages you can’t view');

    $slotId = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1';
    $template = new Template('77777777-7777-4777-8777-777777777777', 't', 'T', 1, [
        ['id' => $slotId, 'preset' => '37cb81f5-75cf-4e79-bcba-de3aba76ec3f', 'modules' => []],
    ]);
    $places = PageLinks::contentPlaces(
        $template,
        [$p1, $p2],
        [$slotId],
        static fn (Entry $page): array => [$slotId => $page],
        static fn (): bool => true,
        $canView,
    );

    expect($places)->toBe([
        'Home (Section 1)',
        'A page you can’t view (Section 1)',
    ]);
});
