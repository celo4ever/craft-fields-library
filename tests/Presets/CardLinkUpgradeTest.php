<?php

use celo4ever\fieldslibrary\migrations\m261218_003200_fl_entries_card_link as CardLink;
use celo4ever\fieldslibrary\presets\CardLinkUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/Render/support.php';
require_once __DIR__ . '/Support/surface-contract.php';

// The 2.28.0 card link (docs/specs/CARD-LINK.md): a stored Entries preset of Cards, Portfolio or Featured gets each card
// link it lacks hidden with its starting look, and its card a place for it, so it draws as before and showing the link
// is one switch, as in a new preset; applied once by m261218_003200_fl_entries_card_link.

// Pre:  none
// Post: returns the shipped Entries presets, handle => [variant, settings]
function fl_cl_shipped(): array
{
    $presets = [];
    foreach (glob(dirname(__DIR__, 2) . '/src/components/entries/presets/*.json') ?: [] as $file) {
        $preset = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $presets[$preset['handle']] = [$preset['variant'], $preset['settings']];
    }

    return $presets;
}

it('gives a preset that lacks a card link it hidden, after its other nodes, and its card a place', function () {
    $cards = CardLinkUpgrade::upgradeSettings('entries', 'cards', ['nodes' => ['item' => ['style' => ['borderRadius' => 'lg']]], 'toggles' => []]);
    $featured = CardLinkUpgrade::upgradeSettings('entries', 'featured', ['nodes' => []]);

    expect(array_keys($cards['nodes']))->toBe(['item', 'link'])
        ->and($cards['nodes']['item']['style'])->toBe(['position' => 'relative', 'borderRadius' => 'lg'])
        ->and($cards['nodes']['link'])->toBe(CardLinkUpgrade::VALUES)
        ->and($cards['toggles'])->toBe([])
        ->and(CardLinkUpgrade::VALUES['style']['visibility'])->toBe('hidden')
        ->and(array_keys($featured['nodes']))->toBe(['featuredWrapper', 'featuredLink', 'item', 'link'])
        ->and($featured['nodes']['featuredWrapper'])->toBe(['style' => ['position' => 'relative']])
        ->and($featured['nodes']['featuredLink'])->toBe(CardLinkUpgrade::VALUES);
});

it('keeps a card that places itself, leaves a preset that holds its links, and every other component and variant alone', function () {
    $absolute = ['nodes' => ['item' => ['style' => ['position' => ['base' => 'absolute', 'md' => 'static']]]]];
    $held = CardLinkUpgrade::upgradeSettings('entries', 'portfolio', ['nodes' => []]);
    $half = ['nodes' => ['link' => ['style' => ['visibility' => 'hidden']]]];

    expect(CardLinkUpgrade::upgradeSettings('entries', 'cards', $absolute)['nodes']['item']['style'])->toBe($absolute['nodes']['item']['style'])
        ->and(CardLinkUpgrade::upgradeSettings('entries', 'portfolio', $held))->toBeNull()
        ->and(array_keys(CardLinkUpgrade::upgradeSettings('entries', 'featured', $half)['nodes']))->toBe(['link', 'featuredWrapper', 'featuredLink'])
        ->and(CardLinkUpgrade::upgradeSettings('entries', 'list', ['nodes' => []]))->toBeNull()
        ->and(CardLinkUpgrade::upgradeSettings('feature', 'grid', ['nodes' => []]))->toBeNull()
        ->and(CardLinkUpgrade::upgradeSettings('carousel', 'cards', ['nodes' => []]))->toBeNull();
});

it('turns each shipped Entries preset of 2.27.0, the same without its card links and their cards\' places, into its 2.28.0 file', function () {
    $checked = 0;
    foreach (fl_cl_shipped() as $handle => [$variant, $shipped]) {
        $before = $shipped;
        foreach (CardLinkUpgrade::LINKS[$variant] as $link => $card) {
            unset($before['nodes'][$link]);
            if (($before['nodes'][$card]['style']['position'] ?? null) === 'relative') {
                unset($before['nodes'][$card]['style']['position']);
            }
        }
        // Portfolio Grid shows its link, a shipped design change no upgrade makes (fl_sc_apply()).
        $upgraded = fl_sc_apply('entries', $handle, CardLinkUpgrade::upgradeSettings('entries', $variant, $before));
        ksort($upgraded['nodes']);
        $expected = $shipped['nodes'];
        ksort($expected);

        expect(array_map(static fn (array $node): array => $node['style'] ?? [], $upgraded['nodes']))->toEqualCanonicalizing(array_map(static fn (array $node): array => $node['style'] ?? [], $expected), $handle)
            ->and(CardLinkUpgrade::upgradeSettings('entries', $variant, $shipped))->toBeNull($handle);
        $checked++;
    }
    expect($checked)->toBe(3);
});

it('gives a stored preset what a new preset starts with, and runs as the 2.28.0 migration, which the plugin declares, refusing to go down', function () {
    $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261218_003200_fl_entries_card_link.php');
    foreach (CardLinkUpgrade::LINKS as $variant => $links) {
        $initial = RenderHarness::library()->get('entries')?->initialSettings($variant)['nodes'];
        foreach ($links as $link => $card) {
            expect($initial[$link] ?? null)->toEqual(CardLinkUpgrade::VALUES, "{$variant}/{$link}")
                ->and($initial[$card]['style']['position'] ?? null)->toBe('relative', "{$variant}/{$card}");
        }
    }

    expect(CardLink::SCHEMA_VERSION)->toBe('2.28.0')
        ->and(SettingsUpgrades::SINCE['2.28.0'])->toBe([SettingsUpgrades::CARD_LINK])
        ->and(SettingsUpgrades::sinceSchema('2.27.0', 'entries', 'cards', ['nodes' => []])['applied'])->toBe([SettingsUpgrades::CARD_LINK])
        ->and(SettingsUpgrades::sinceSchema('2.28.0', 'entries', 'cards', ['nodes' => []])['applied'])->toBe([])
        ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
        ->and(version_compare($declared[1], '2.28.0', '>='))->toBeTrue()
        ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
        ->and($source)->toContain('pre-entries-card-link');
});
