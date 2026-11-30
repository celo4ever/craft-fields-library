<?php

use celo4ever\fieldslibrary\migrations\m261016_000200_fl_purge_v1 as Purge;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetPayload;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// Presets without legacyUid (docs/internal/records/P6-PURGE.md §4): the shipped files, the Project Config payload, the API data
// and the install. Installing the shipped presets stays idempotent, both on a new site and on this site, whose
// entries held legacyUid until the purge migration removed it.

// Pre:  $h installed the shipped presets
// Post: returns path => stored payload of every component preset in $h
function fl_lu_payloads(Harness $h): array
{
    return array_filter($h->config->values, static fn (string $path): bool => str_starts_with($path, Preset::CONFIG_ROOT . '.'), ARRAY_FILTER_USE_KEY);
}

describe('no legacyUid', function () {
    it('is in no shipped preset file, and ShippedPresets never reads one', function () {
        $files = glob(Harness::shippedComponentsDir() . '/*/presets/*.json') ?: [];
        $withKey = array_filter($files, static fn (string $f): bool => array_key_exists('legacyUid', json_decode((string) file_get_contents($f), true, 512, JSON_THROW_ON_ERROR)));
        $entries = ShippedPresets::load(Harness::shippedComponentsDir());
        $legacy = ShippedPresets::load(Harness::shippedDir(['promo/split.json' => ['name' => 'Split', 'variant' => 'default', 'settings' => [], 'legacyUid' => '36fd3b19-95b4-4041-814d-a095ba8dc454']]));

        expect($files)->toHaveCount(90)
            ->and($withKey)->toBe([])
            ->and(array_filter($entries, static fn (array $e): bool => array_key_exists('legacyUid', $e)))->toBe([])
            ->and($legacy[0]['errors'])->toBe([])
            ->and($legacy[0])->not->toHaveKey('legacyUid');
    });

    it('is in no Project Config payload, API data, payload field or preset version', function () {
        $preset = new Preset('00000000-0000-4000-8000-000000000001', 'promo', 'default', 'split', 'Split', 1, []);
        $parsed = PresetPayload::single(['component' => 'promo', 'variant' => 'default', 'handle' => 'split', 'name' => 'Split', 'settings' => [], 'legacyUid' => 'x']);

        expect(Preset::CONFIG_KEYS)->not->toContain('legacyUid')
            ->and($preset->toConfig())->not->toHaveKey('legacyUid')
            ->and($preset->toArray())->not->toHaveKey('legacyUid')
            ->and(property_exists(Preset::class, 'legacyUid'))->toBeFalse()
            ->and(PresetPayload::OPTIONAL_STRINGS)->toBe(['uid'])
            ->and($parsed['errors'])->toBe([])
            ->and($parsed['data'])->not->toHaveKey('legacyUid')
            ->and(Preset::fromConfig('promo', $preset->uid, $preset->toConfig() + ['legacyUid' => 'x'])->toConfig())->toBe($preset->toConfig())
            ->and(PresetVersion::fromData($preset->toArray() + ['legacyUid' => 'x']))->toBe(PresetVersion::of($preset));
    });
});

describe('installing the shipped presets', function () {
    it('adds all 90 without legacyUid on a new site, and a second install leaves them unchanged', function () {
        $h = Harness::real();
        $shipped = ShippedPresets::load(Harness::shippedComponentsDir());
        $first = $h->manager()->install($shipped);
        $payloads = fl_lu_payloads($h);
        $writes = count($h->config->writes);
        $second = $h->manager()->install($shipped);

        expect($first->counts())->toBe(['add' => 90])
            ->and($payloads)->toHaveCount(90)
            ->and(array_filter($payloads, static fn (array $p): bool => array_key_exists('legacyUid', $p)))->toBe([])
            ->and($second->counts())->toBe(['unchanged' => 90])
            ->and(count($h->config->writes))->toBe($writes)
            ->and(fl_lu_payloads($h))->toBe($payloads);
    });

    it('stays unchanged on this site before and after the purge removes legacyUid from its entries', function () {
        $h = Harness::real();
        $shipped = ShippedPresets::load(Harness::shippedComponentsDir());
        $h->manager()->install($shipped);
        $installed = fl_lu_payloads($h);
        $hashes = array_map(static fn (Preset $p): ?string => $p->shippedHash, $h->manager()->all());

        foreach ($installed as $path => $payload) {
            $h->config->applyExternal($path, $payload + ['legacyUid' => '36fd3b19-95b4-4041-814d-a095ba8dc454']);
        }
        $writes = count($h->config->writes);
        $before = $h->manager()->install($shipped);

        expect($before->counts())->toBe(['unchanged' => 90])
            ->and(count($h->config->writes))->toBe($writes);

        foreach (fl_lu_payloads($h) as $path => $payload) {
            $h->config->set($path, Purge::withoutLegacyUid($payload), 'Remove legacyUid');
        }
        $stripped = count($h->config->writes);
        $after = $h->manager()->install($shipped);

        expect($stripped - $writes)->toBe(90)
            ->and(fl_lu_payloads($h))->toBe($installed)
            ->and($after->counts())->toBe(['unchanged' => 90])
            ->and(count($h->config->writes))->toBe($stripped)
            ->and(array_map(static fn (Preset $p): ?string => $p->shippedHash, $h->manager()->all()))->toBe($hashes);
    });
});
