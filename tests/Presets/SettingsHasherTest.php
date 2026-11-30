<?php

use craft\helpers\ProjectConfig as ProjectConfigHelper;
use celo4ever\fieldslibrary\presets\SettingsCanonicalizer;
use celo4ever\fieldslibrary\presets\SettingsHasher;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\tests\Presets\Support\TestRegistry;
use Symfony\Component\Yaml\Yaml;

// SettingsHasher (shippedHash and "modified since install") and SettingsCanonicalizer (the stored order of
// docs/specs/P2-CONTRACTS.md §2) — both must survive Project Config and MySQL JSON reordering keys.

// Pre:  none
// Post: returns canonical 'promo' settings exercising every section and node field
function fl_ph_settings(): array
{
    return [
        'nodes' => [
            'content' => ['style' => ['padding' => '4', 'display' => ['base' => 'block', 'md' => 'flex']], 'bg' => ['image' => '11111111-1111-4111-8111-111111111111', 'hover' => null]],
            'title' => ['style' => ['fontWeight' => 'bold', 'textColor' => ['base' => 'black', 'hover' => 'white']], 'extra' => 'tracking-tight'],
            'button' => ['ref' => '22222222-2222-4222-8222-222222222222'],
        ],
        'toggles' => ['badge' => false],
        'options' => ['align' => 'center'],
        'refs' => ['card' => '33333333-3333-4333-8333-333333333333'],
        'samples' => ['visual' => '44444444-4444-4444-8444-444444444444'],
    ];
}

// Pre:  none
// Post: returns $map with every nested map's keys reversed, the worst case for order-sensitive code
function fl_ph_reverse(array $map): array
{
    $reversed = [];
    foreach (array_reverse($map, true) as $key => $value) {
        $reversed[$key] = is_array($value) ? fl_ph_reverse($value) : $value;
    }

    return $reversed;
}

describe('SettingsHasher', function () {
    it('is sha1 of the P1 canonical JSON (keys sorted, no whitespace)', function () {
        $settings = ['toggles' => ['b' => true, 'a' => false], 'nodes' => ['x' => ['style' => ['p' => '4']]]];

        expect(SettingsHasher::hash($settings))->toBe(sha1('{"nodes":{"x":{"style":{"p":"4"}}},"toggles":{"a":false,"b":true}}'))
            ->and(SettingsHasher::hash($settings))->toBe('2192ad1c69eaa488a79ac7f6418f66cafbb6e14a');
    });

    it('does not depend on key order at any depth', function () {
        expect(SettingsHasher::hash(fl_ph_reverse(fl_ph_settings())))->toBe(SettingsHasher::hash(fl_ph_settings()));
    });

    it('ignores null, empty strings and maps that are empty after pruning', function () {
        $pruned = ['nodes' => ['title' => ['style' => ['fontWeight' => 'bold']]]];
        $noisy = [
            'nodes' => ['title' => ['style' => ['fontWeight' => 'bold'], 'extra' => '', 'ref' => null, 'bg' => ['image' => null, 'hover' => null]], 'content' => []],
            'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ];

        expect(SettingsHasher::prune($noisy))->toBe($pruned)
            ->and(SettingsHasher::hash($noisy))->toBe(SettingsHasher::hash($pruned));
    });

    it('keeps false, 0 and "0", and tells a string from an integer', function () {
        expect(SettingsHasher::hash(['toggles' => ['badge' => false]]))->not->toBe(SettingsHasher::hash([]))
            ->and(SettingsHasher::prune(['a' => 0, 'b' => '0', 'c' => false]))->toBe(['a' => 0, 'b' => '0', 'c' => false])
            ->and(SettingsHasher::hash(['options' => ['n' => '4']]))->not->toBe(SettingsHasher::hash(['options' => ['n' => 4]]));
    });

    it('changes when any value changes', function () {
        $changed = fl_ph_settings();
        $changed['nodes']['title']['style']['textColor']['hover'] = 'black';

        expect(SettingsHasher::hash($changed))->not->toBe(SettingsHasher::hash(fl_ph_settings()));
    });

    it('survives a Project Config cleanup and YAML round trip', function () {
        $settings = fl_ph_settings();
        $yaml = Yaml::parse(Yaml::dump(ProjectConfigHelper::cleanupConfig($settings), 20, 2));

        expect(SettingsHasher::hash($yaml))->toBe(SettingsHasher::hash($settings));
    });
});

describe('SettingsCanonicalizer', function () {
    it('restores manifest node order, registry group and style-key order, and section order', function () {
        $view = Harness::make()->catalog->component('promo');
        $canonicalizer = new SettingsCanonicalizer(TestRegistry::get());

        $restored = $canonicalizer->canonicalize(fl_ph_reverse(fl_ph_settings()), $view, 'default');

        expect(json_encode($restored))->toBe(json_encode(fl_ph_settings()));
    });

    it('agrees with the manifest engine on what is stored', function () {
        $h = Harness::make();
        $view = $h->catalog->component('promo');
        $outcome = $h->catalog->validate('promo', 'default', fl_ph_reverse(fl_ph_settings()));

        expect($outcome->ok())->toBeTrue()
            ->and(json_encode((new SettingsCanonicalizer(TestRegistry::get()))->canonicalize($outcome->normalized(), $view, 'default')))
            ->toBe(json_encode($outcome->normalized()));
    });

    it('reads every shipped preset back as the validator stores it, whatever order storage hands it in', function () {
        $h = Harness::real();
        $canonicalizer = new SettingsCanonicalizer($h->catalog->registry());

        $checked = 0;
        foreach (ShippedPresets::load(Harness::shippedComponentsDir()) as $entry) {
            $stored = $h->catalog->validate($entry['component'], $entry['variant'], $entry['settings']);
            expect($stored->ok())->toBeTrue($entry['file']);
            $view = $h->catalog->component($entry['component']);
            foreach ([$stored->normalized(), fl_ph_reverse($stored->normalized())] as $read) {
                expect(json_encode($canonicalizer->canonicalize($read, $view, $entry['variant'])))->toBe(json_encode($stored->normalized()), $entry['file']);
            }
            $checked++;
        }
        expect($checked)->toBeGreaterThanOrEqual(63);
    });

    it('applies the §2 omission rules and collapses a base-only map', function () {
        $canonicalizer = new SettingsCanonicalizer(TestRegistry::get());
        $input = ['nodes' => [
            'title' => ['style' => ['textColor' => ['base' => 'black', 'hover' => null]], 'extra' => '', 'ref' => null, 'bg' => ['image' => null, 'hover' => '']],
            'badge' => ['style' => [], 'extra' => ''],
        ]];

        expect($canonicalizer->canonicalize($input))->toBe([
            'nodes' => ['title' => ['style' => ['textColor' => 'black']]],
            'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ]);
    });

    it('is idempotent and keeps unknown keys after the known ones', function () {
        $canonicalizer = new SettingsCanonicalizer(TestRegistry::get());
        $input = ['legacy' => 1, 'nodes' => ['x' => ['zzz' => 1, 'style' => ['padding' => '4']]]];
        $once = $canonicalizer->canonicalize($input);

        expect($canonicalizer->canonicalize($once))->toBe($once)
            ->and(array_keys($once))->toBe(['nodes', 'toggles', 'options', 'refs', 'samples', 'legacy'])
            ->and(array_keys($once['nodes']['x']))->toBe(['style', 'zzz']);
    });
});
