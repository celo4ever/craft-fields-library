<?php

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetExport;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// The preset file an export writes and an import reads (docs/guide/presets/grid.md, «Export presets»): the presets
// asked for, then every preset their references reach, in the keys PresetPayload reads, with the plugin schema.

// Pre:  $h holds the presets
// Post: returns PresetExport::of() over $presets, resolving uids through $h's stored presets
function fl_export(Harness $h, array $presets): array
{
    return PresetExport::of($presets, static fn (string $uid): ?Preset => $h->manager()->byUid($uid), 'Test site', '2026-11-24T18:00:00Z', '2.18.0');
}

it('writes the file with its schema, its site, the plugin schema and the import keys of each preset, without isDefault', function () {
    $h = Harness::make();
    $pill = $h->create('badge', 'default', 'pill', ['nodes' => ['root' => ['style' => ['textColor' => 'white']]]], 'Pill')->preset;

    $file = fl_export($h, [$pill])['file'];

    expect(array_keys($file))->toBe(['schema', 'savedAt', 'site', 'schemaVersion', 'presets'])
        ->and([$file['schema'], $file['savedAt'], $file['site'], $file['schemaVersion']])->toBe(['fields-library-presets@1', '2026-11-24T18:00:00Z', 'Test site', '2.18.0'])
        ->and($file['presets'])->toBe([[
            'component' => 'badge', 'variant' => 'default', 'handle' => 'pill', 'name' => 'Pill', 'uid' => $pill->uid,
            'sortOrder' => $pill->sortOrder, 'settingsVersion' => $pill->settingsVersion, 'settings' => $pill->settings,
        ]]);
});

it('adds every preset the references reach, a node ref, a stateRef and a manifest ref, each once, after the ones asked for', function () {
    $preset = static fn (string $uid, string $component, string $handle, array $settings = []): Preset => new Preset($uid, $component, 'default', $handle, ucfirst($handle), 1, $settings, 0);
    $dark = $preset('00000000-0000-4000-8000-00000000000d', 'button-style', 'dark');
    $light = $preset('00000000-0000-4000-8000-00000000000e', 'button-style', 'light');
    $card = $preset('00000000-0000-4000-8000-00000000000c', 'testimonials-card', 'card');
    $split = $preset('00000000-0000-4000-8000-000000000001', 'hero', 'split', [
        'nodes' => ['button' => ['ref' => $dark->uid, 'stateRefs' => ['groupHover' => $light->uid]]],
        'refs' => ['card' => $card->uid],
    ]);
    $other = $preset('00000000-0000-4000-8000-000000000002', 'hero', 'other', ['nodes' => ['button' => ['ref' => $dark->uid]]]);
    $stored = [$dark->uid => $dark, $light->uid => $light, $card->uid => $card];

    $file = PresetExport::of([$split, $other], static fn (string $uid): ?Preset => $stored[$uid] ?? null, 'Test site', '2026-11-24T18:00:00Z', '2.18.0')['file'];

    expect(array_column($file['presets'], 'handle'))->toBe(['split', 'other', 'dark', 'light', 'card']);
});

it('follows a chain of references to its end', function () {
    $h = Harness::make();
    $card = $h->create('badge', 'default', 'card')->preset;
    $inner = $h->create('promo', 'default', 'inner', ['refs' => ['card' => $card->uid]])->preset;
    $outer = $h->create('promo', 'default', 'outer', ['refs' => ['card' => $inner->uid]])->preset;

    expect(array_column(fl_export($h, [$outer])['file']['presets'], 'handle'))->toBe(['outer', 'inner', 'card']);
});

it('warns about a reference to no preset, and about images the other site lacks', function () {
    $h = Harness::make();
    $image = '0f0f0f0f-0000-4000-8000-000000000001';
    $promo = $h->create('promo', 'default', 'split', [
        'nodes' => ['button' => ['ref' => '0f0f0f0f-0000-4000-8000-0000000000aa'], 'content' => ['bg' => ['image' => $image]]],
    ])->preset;

    $warnings = fl_export($h, [$promo])['warnings'];

    expect(array_column($warnings, 'code'))->toBe(['dangling_ref', 'asset_refs'])
        ->and($warnings[1]['message'])->toContain("promo preset 'split'");
});

it('is read back by the import unchanged', function () {
    $h = Harness::make();
    $badge = $h->create('badge', 'default', 'dark', ['nodes' => ['root' => ['style' => ['textColor' => 'white']]]])->preset;
    $promo = $h->create('promo', 'default', 'split', ['nodes' => ['button' => ['ref' => $badge->uid]], 'options' => ['align' => 'center']])->preset;
    $before = array_map(static fn (Preset $p): array => $p->settings, $h->manager()->all());

    $report = $h->manager()->import(fl_export($h, [$promo])['file']);

    expect($report->ok())->toBeTrue()
        ->and(array_column($report->items(), 'action'))->toBe(['update', 'update'])
        ->and($report->allWarnings())->toBe([])
        ->and(array_map(static fn (Preset $p): array => $p->settings, $h->manager()->all()))->toBe($before);
});

it('creates the presets on another site, their references to each other kept and none of them its default', function () {
    $from = Harness::make();
    $pill = $from->create('badge', 'default', 'pill')->preset;
    $from->manager()->save($pill->with(['isDefault' => true]));
    $promo = $from->create('promo', 'default', 'split', ['nodes' => ['button' => ['ref' => $pill->uid]]])->preset;
    $to = Harness::make();
    $theirs = $to->manager()->save(new Preset('0f0f0f0f-0000-4000-8000-0000000000bb', 'badge', 'default', 'theirs', 'Theirs', 1, []))->preset;
    $to->manager()->save($theirs->with(['isDefault' => true]));

    $report = $to->manager()->import(fl_export($from, [$promo])['file']);
    $imported = $to->manager()->byUid($promo->uid);

    expect($report->ok())->toBeTrue()
        ->and(array_column($report->items(), 'action'))->toBe(['create', 'create'])
        ->and($report->allWarnings())->toBe([])
        ->and($imported->settings['nodes']['button']['ref'])->toBe($pill->uid)
        ->and($to->manager()->byUid($pill->uid)->isDefault)->toBeFalse()
        ->and($to->manager()->byUid($theirs->uid)->isDefault)->toBeTrue();
});

describe('the import reads the schema of the file', function () {
    // Pre:  $schema is the file's schemaVersion, or null for a file with none
    // Post: returns the payload of one footer without form that sets only its logo
    $footer = static fn (?string $schema): array => array_filter([
        'schemaVersion' => $schema,
        'presets' => [['component' => 'footer', 'variant' => 'default', 'handle' => 'mine', 'name' => 'Mine', 'settings' => ['nodes' => ['logo' => ['style' => ['imageHeight' => '12']]]]]],
    ], static fn (mixed $value): bool => $value !== null);

    it('applies the upgrades only a migration runs that came after the file, with a warning', function () use ($footer) {
        $h = Harness::real();

        $report = $h->manager()->import($footer('2.13.0'));
        $stored = $h->manager()->byUid($report->items()[0]['uid']);

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->allWarnings(), 'code'))->toContain('nodes_added')
            ->and($stored->settings['nodes']['imagePanel'] ?? null)->toBe(['style' => ['position' => 'relative', 'visibility' => 'hidden']])
            ->and($stored->settings['nodes']['contact'] ?? null)->toBe(['style' => ['visibility' => 'hidden']]);
    });

    it('applies none to a file of the site\'s schema, or to a file with no schema', function () use ($footer) {
        foreach (['2.20.0', null] as $schema) {
            $h = Harness::real();
            $report = $h->manager()->import($footer($schema));

            expect($report->ok())->toBeTrue()
                ->and(array_column($report->allWarnings(), 'code'))->not->toContain('nodes_added')
                ->and($h->manager()->byUid($report->items()[0]['uid'])->settings['nodes'])->not->toHaveKey('imagePanel');
        }
    });

    it('refuses a file from a newer plugin schema, and a schema that is no version', function () use ($footer) {
        $h = Harness::real();
        $newer = $h->manager()->import($footer('2.99.0'));
        $broken = $h->manager()->import(['schemaVersion' => 7] + $footer(null));

        expect($newer->ok())->toBeFalse()
            ->and(array_column($newer->allErrors(), 'code'))->toBe(['newer_schema'])
            ->and($newer->allErrors()[0]['message'])->toContain('2.99.0')
            ->and(array_column($broken->allErrors(), 'code'))->toBe(['invalid_type'])
            ->and(array_map(static fn (Preset $p): string => $p->handle, $h->manager()->all('footer')))->not->toContain('mine');
    });
});
