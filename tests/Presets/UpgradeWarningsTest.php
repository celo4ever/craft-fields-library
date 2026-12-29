<?php

use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// Every upgrade name emitted by SettingsUpgrades (both apply() and SINCE) must have a matching warning entry
// in PresetManager::UPGRADE_WARNINGS so importing an older preset never crashes with Undefined array key.

it('maps every SettingsUpgrades constant, SINCE entry and apply() upgrade in PresetManager::UPGRADE_WARNINGS', function () {
    $upgradesRef = new ReflectionClass(SettingsUpgrades::class);
    $stringConstants = array_filter(
        $upgradesRef->getConstants(),
        static fn (mixed $value): bool => is_string($value),
    );
    $sinceNames = array_merge(...array_values(SettingsUpgrades::SINCE));

    // Also inspect SettingsUpgrades::apply() source for every self::* constant it pushes into $applied.
    $source = (string) file_get_contents((string) $upgradesRef->getFileName());
    preg_match('/public static function apply\(.*?\n    \}/s', $source, $applyMatch);
    preg_match_all('/\$applied\[\]\s*=\s*self::([A-Z0-9_]+);/', $applyMatch[0] ?? '', $appliedMatches);
    $applyNames = array_map(
        static fn (string $constName): string => (string) $upgradesRef->getConstant($constName),
        $appliedMatches[1] ?? [],
    );

    $allNames = array_values(array_unique([
        ...array_values($stringConstants),
        ...$sinceNames,
        ...$applyNames,
    ]));

    $managerRef = new ReflectionClass(PresetManager::class);
    /** @var array<string, array{0: string, 1: string, 2: string}> $warnings */
    $warnings = $managerRef->getConstant('UPGRADE_WARNINGS');

    expect($allNames)->not->toBeEmpty();
    foreach ($allNames as $name) {
        expect($warnings)->toHaveKey($name)
            ->and($warnings[$name])->toHaveCount(3)
            ->and($warnings[$name][0])->toBeString()->not->toBe('')
            ->and($warnings[$name][1])->toBeString()->not->toBe('')
            ->and($warnings[$name][2])->toBeString()->not->toBe('');
    }
    expect(array_keys($warnings))->toEqualCanonicalizing($allNames);
});

it('imports pre-2.21.0, pre-2.24.0, retired marquee and pre-2.28.0 presets without crashing and emits their warnings', function () {
    $h = Harness::real();

    $report = $h->manager()->import([
        'schemaVersion' => '2.20.0',
        'presets' => [
            [
                'component' => 'section',
                'variant' => 'default',
                'handle' => 'legacy-section',
                'name' => 'Legacy Section',
                'settings' => ['nodes' => ['section' => ['style' => ['paddingTop' => 'section']]]],
            ],
            [
                'component' => 'hero',
                'variant' => 'default',
                'handle' => 'legacy-hero',
                'name' => 'Legacy Hero',
                'settings' => ['nodes' => ['image' => ['style' => ['imageWidth' => 'full']]]],
            ],
            [
                'component' => 'brands',
                'variant' => 'scroll',
                'handle' => 'legacy-marquee',
                'name' => 'Legacy Marquee',
                'settings' => ['nodes' => ['track' => ['style' => ['animation' => 'logos']]]],
            ],
            [
                'component' => 'entries',
                'variant' => 'cards',
                'handle' => 'legacy-entries',
                'name' => 'Legacy Entries',
                'settings' => ['nodes' => ['item' => ['style' => ['borderRadius' => 'lg']]]],
            ],
        ],
    ]);

    expect($report->ok())->toBeTrue();
    $items = $report->items();
    expect(array_column($items[0]['warnings'] ?? [], 'code'))->toContain(PresetManager::W_DIVIDERS_ADDED)
        ->and(array_column($items[1]['warnings'] ?? [], 'code'))->toContain(PresetManager::W_ANIMATION_SLOTS_ADDED)
        ->and(array_column($items[2]['warnings'] ?? [], 'code'))->toContain(PresetManager::W_MARQUEE_LOOPS_UPGRADED)
        ->and(array_column($items[3]['warnings'] ?? [], 'code'))->toContain(PresetManager::W_CARD_LINK_ADDED);
});
