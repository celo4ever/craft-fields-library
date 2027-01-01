<?php

use celo4ever\fieldslibrary\migrations\Install;
use celo4ever\fieldslibrary\migrations\m261231_003300_fl_preset_refs as PresetRefsMigration;
use celo4ever\fieldslibrary\services\PresetRefIndex;
use celo4ever\fieldslibrary\services\Usage;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

const FL_PRI_HERO_KEY = 'af692b5b-a8c9-4d0d-98b9-c7fde8560075';
const FL_PRI_CTA_KEY = '11111111-2222-4333-8444-555555555555';
const FL_PRI_HERO_UID = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const FL_PRI_TPL_UID = '99999999-8888-4777-6666-555555555555';

it('extracts normalized presetUids while keeping slot tokens, invalid scalars and empty rows faithful', function () {
    $rows = PresetRefIndex::rowsForElement(
        42,
        2,
        [
            FL_PRI_HERO_KEY => 'hero',
            FL_PRI_CTA_KEY => 'cta',
            '22222222-3333-4444-8555-666666666666' => 'content',
            '33333333-4444-4555-8666-777777777777' => 'section',
        ],
        [
            FL_PRI_HERO_KEY => '  ' . strtoupper(FL_PRI_HERO_UID) . '  ',
            FL_PRI_CTA_KEY => 'template:' . FL_PRI_TPL_UID . ':380deb0e-54c3-4f25-aec6-e6145959658e',
            '22222222-3333-4444-8555-666666666666' => 123,
        ],
    );

    expect($rows)->toBe([
        [
            'elementId' => 42,
            'siteId' => 2,
            'layoutElementUid' => FL_PRI_HERO_KEY,
            'component' => 'hero',
            'presetUid' => FL_PRI_HERO_UID,
            'rawValue' => '  ' . strtoupper(FL_PRI_HERO_UID) . '  ',
        ],
        [
            'elementId' => 42,
            'siteId' => 2,
            'layoutElementUid' => FL_PRI_CTA_KEY,
            'component' => 'cta',
            'presetUid' => null,
            'rawValue' => 'template:' . FL_PRI_TPL_UID . ':380deb0e-54c3-4f25-aec6-e6145959658e',
        ],
        [
            'elementId' => 42,
            'siteId' => 2,
            'layoutElementUid' => '22222222-3333-4444-8555-666666666666',
            'component' => 'content',
            'presetUid' => null,
            'rawValue' => '123',
        ],
        [
            'elementId' => 42,
            'siteId' => 2,
            'layoutElementUid' => '33333333-4444-4555-8666-777777777777',
            'component' => 'section',
            'presetUid' => null,
            'rawValue' => null,
        ],
    ]);
});

it('keeps the Install table definition and the 2.29.0 migration table definition identical', function () {
    $dir = dirname(__DIR__, 3) . '/src/migrations';
    $install = (string) file_get_contents($dir . '/Install.php');
    $migration = (string) file_get_contents($dir . '/m261231_003300_fl_preset_refs.php');

    $extract = static function (string $source): array {
        $start = strpos($source, '$this->createTable(self::PRESET_REFS, [');
        $end = strpos($source, ']);', (int) $start);
        $lines = array_map('trim', explode("\n", substr($source, (int) $start, $end - (int) $start)));
        preg_match_all('/\$this->(?:createIndex|addForeignKey)\(null, self::PRESET_REFS,[^;]*;/', $source, $m);

        return array_values(array_filter([...array_slice($lines, 1), ...$m[0]], static fn (string $l): bool => $l !== ''));
    };

    expect(PresetRefsMigration::SCHEMA_VERSION)->toBe('2.29.0')
        ->and(PresetRefsMigration::PRESET_REFS)->toBe(Install::PRESET_REFS)
        ->and(PresetRefIndex::TABLE)->toBe(Install::PRESET_REFS)
        ->and($extract($migration))->toBe($extract($install));
});

it('feeds Usage identically from indexed rows for direct refs, empty defaults and revisions', function () {
    $h = Harness::real();
    expect($h->service->install()->ok())->toBeTrue();
    $hero = $h->manager()->all()[0];
    foreach ($h->manager()->all() as $preset) {
        if ($preset->component === 'hero' && $preset->isDefault) {
            $hero = $preset;
            break;
        }
    }

    $indexed = [
        ...PresetRefIndex::rowsForElement(10, 1, [FL_PRI_HERO_KEY => 'hero'], [FL_PRI_HERO_KEY => $hero->uid]),
        ...PresetRefIndex::rowsForElement(11, 1, [FL_PRI_HERO_KEY => 'hero'], [FL_PRI_HERO_KEY => null]),
        ...PresetRefIndex::rowsForElement(12, 1, [FL_PRI_HERO_KEY => 'hero'], [FL_PRI_HERO_KEY => $hero->uid]),
    ];

    $elements = [
        10 => ['type' => craft\elements\Entry::class, 'draftId' => null, 'revisionId' => null, 'trashed' => false, 'ownerId' => null],
        11 => ['type' => craft\elements\Entry::class, 'draftId' => null, 'revisionId' => null, 'trashed' => false, 'ownerId' => null],
        12 => ['type' => craft\elements\Entry::class, 'draftId' => null, 'revisionId' => 99, 'trashed' => false, 'ownerId' => null],
    ];

    $usage = new Usage(
        static fn (): array => $h->manager()->all(),
        static fn (string $c): array => $c === 'hero' ? [FL_PRI_HERO_KEY => ['field' => 'fl_hero_dropdown', 'name' => 'Hero', 'layout' => 1]] : [],
        static fn (array $uids): array => array_values(array_map(
            static fn (array $r): array => ['elementId' => $r['elementId'], 'siteId' => $r['siteId'], 'layoutElementUid' => $r['layoutElementUid'], 'raw' => $r['rawValue']],
            array_filter($indexed, static fn (array $r): bool => in_array($r['layoutElementUid'], $uids, true) && $r['rawValue'] !== null),
        )),
        static fn (array $placements): array => array_values(array_map(
            static fn (array $r): array => ['elementId' => $r['elementId'], 'siteId' => $r['siteId'], 'layoutElementUid' => $r['layoutElementUid'], 'raw' => $r['rawValue']],
            array_filter($indexed, static fn (array $r): bool => array_key_exists($r['layoutElementUid'], $placements) && $elements[$r['elementId']]['revisionId'] === null),
        )),
        static fn (array $ids): array => array_intersect_key($elements, array_flip($ids)),
        static fn (int $id, int $siteId): array => ['title' => "Entry {$id}", 'cpEditUrl' => "/cp/{$id}?site={$siteId}"],
        static fn (string $c) => $h->service->getCatalog()->component($c),
        static fn (string $c) => $h->service->defaultFor($c),
    );

    $report = $usage->of($hero);
    $content = $report['content'];

    expect($content)->toHaveCount(3)
        ->and($content[0])->toMatchArray(['elementId' => 10, 'type' => Usage::TYPE_ENTRY])
        ->and($content[1])->toMatchArray(['elementId' => 12, 'type' => Usage::TYPE_REVISION])
        ->and($content[2])->toMatchArray(['elementId' => 11, 'type' => Usage::TYPE_ENTRY, 'via' => Usage::VIA_DEFAULT]);
});
