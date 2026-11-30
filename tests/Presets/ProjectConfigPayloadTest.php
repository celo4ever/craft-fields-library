<?php

use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\helpers\StringHelper;
use craft\services\ProjectConfig;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\SettingsHasher;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use Symfony\Component\Yaml\Yaml;

// The Project Config side of preset storage (docs/specs/P2-CONTRACTS.md §3): the payload at
// fieldsLibrary.componentPresets.<component>.<uid>, the {uid}.{uid} handler pattern, and the handlers as
// the only DB writers.

// Pre:  none
// Post: returns settings for a 'promo' default preset
function fl_pc_settings(): array
{
    return [
        'nodes' => [
            'content' => ['style' => ['padding' => ['base' => '4', 'lg' => '8']], 'bg' => ['image' => '11111111-1111-4111-8111-111111111111']],
            'title' => ['style' => ['textColor' => ['base' => 'black', 'hover' => 'white']], 'extra' => 'tracking-tight  uppercase'],
        ],
        'options' => ['align' => 'center'],
        'samples' => ['visual' => '44444444-4444-4444-8444-444444444444'],
    ];
}

describe('payload shape', function () {
    it('holds exactly the contract keys, in contract order', function () {
        $preset = new Preset('00000000-0000-4000-8000-000000000009', 'promo', 'default', 'split', 'Split', 2, ['nodes' => []], 3, Preset::SOURCE_IMPORT, null, isDefault: true);

        expect($preset->toConfig())->toBe([
            'handle' => 'split',
            'name' => 'Split',
            'variant' => 'default',
            'settingsVersion' => 2,
            'settings' => ['nodes' => []],
            'sortOrder' => 3,
            'source' => 'import',
            'shippedHash' => null,
            'isDefault' => true,
        ])->and(array_keys($preset->toConfig()))->toBe(Preset::CONFIG_KEYS)
            ->and(Preset::fromConfig('promo', $preset->uid, $preset->toConfig())->isDefault)->toBeTrue()
            ->and(Preset::fromConfig('promo', $preset->uid, ['handle' => 'x'])->isDefault)->toBeFalse();
    });

    it('lives at fieldsLibrary.componentPresets.<component>.<uid>', function () {
        $uid = StableUid::forComponentPreset('testimonials-card', 'dark');

        expect(Preset::configPath('testimonials-card', $uid))->toBe('fieldsLibrary.componentPresets.testimonials-card.' . $uid)
            ->and(Presets::HANDLER_PATH)->toBe('fieldsLibrary.componentPresets.{uid}.{uid}');
    });

    it("is matched by Craft's {uid} token for a kebab-case component and a v4 uid", function () {
        $uid = StableUid::forComponentPreset('testimonials-card', 'dark');
        $pattern = '/^(?P<path>' . preg_quote(Presets::HANDLER_PATH, '/') . ')(?P<extra>\..+)?$/';
        $pattern = str_replace('\{uid\}', '(' . ProjectConfig::UID_PATTERN . ')', $pattern);

        expect(preg_match($pattern, "fieldsLibrary.componentPresets.testimonials-card.{$uid}.settings.nodes", $m))->toBe(1)
            ->and(array_values(array_slice($m, 3)))->toContain('testimonials-card', $uid)
            ->and(preg_match($pattern, 'fieldsLibrary.presets.hero.' . $uid))->toBe(0)
            ->and($uid)->toMatch('/^' . StringHelper::UUID_PATTERN . '$/D');
    });

    it('survives cleanupConfig and a YAML round trip back into the same canonical preset', function () {
        $h = Harness::make();
        $saved = $h->create('promo', 'default', 'split', fl_pc_settings())->preset;

        $yaml = Yaml::parse(Yaml::dump(ProjectConfigHelper::cleanupConfig($saved->toConfig()), 20, 2));
        $h->manager()->applyConfig('promo', $saved->uid, $yaml);
        $read = $h->manager()->byUid($saved->uid);

        expect(json_encode($read->settings))->toBe(json_encode($saved->settings))
            ->and($read->toConfig())->toBe($saved->toConfig())
            ->and(SettingsHasher::hash($yaml['settings']))->toBe($saved->settingsHash());
    });

    it('rebuilds an empty cache from Project Config\'s presets, as after the plugin is installed again (launch bug P3)', function () {
        $before = Harness::make();
        $own = $before->create('promo', 'default', 'own', fl_pc_settings())->preset;
        $other = $before->create('promo', 'default', 'other', fl_pc_settings())->preset;
        $after = Harness::make();

        $count = $after->manager()->rebuildCache(['promo' => [$own->uid => $own->toConfig(), $other->uid => $other->toConfig()], 'broken' => 'not a map']);

        expect($count)->toBe(2)
            ->and($after->manager()->byUid($own->uid)?->handle)->toBe('own')
            ->and($after->manager()->byUid($other->uid)?->toConfig())->toBe($other->toConfig());
    });
});

describe('write path', function () {
    it('save() validates, canonicalizes and writes one Project Config entry; the handler writes the row', function () {
        $h = Harness::make();
        $result = $h->create('promo', 'default', 'split', fl_pc_settings());
        $preset = $result->preset;
        $path = Preset::configPath('promo', $preset->uid);

        expect($result->ok)->toBeTrue()
            ->and(array_column($h->config->writes, 1))->toBe([$path])
            ->and($h->repo->writes)->toBe([['upsert', $preset->uid]])
            ->and($h->config->values[$path]['settings']['nodes']['title']['extra'])->toBe('tracking-tight uppercase')
            ->and($h->config->values[$path]['settingsVersion'])->toBe(2)
            ->and($h->config->values[$path]['source'])->toBe('user')
            ->and(array_keys($preset->settings))->toBe(['nodes', 'toggles', 'options', 'refs', 'samples'])
            ->and(array_keys($preset->settings['nodes']))->toBe(['content', 'title'])
            ->and($preset->settings['nodes']['content']['bg'])->toBe(['image' => '11111111-1111-4111-8111-111111111111', 'hover' => null])
            ->and($preset->settings['toggles'])->toBe(['badge' => true]);
    });

    it('stores the Project Config value ksorted with empty maps dropped, as Craft does', function () {
        $h = Harness::make();
        $preset = $h->create('promo', 'default', 'split', ['nodes' => ['title' => ['style' => ['fontWeight' => 'bold']]]])->preset;
        $stored = $h->config->values[Preset::configPath('promo', $preset->uid)];

        expect(array_keys($stored))->toBe(['handle', 'isDefault', 'name', 'settings', 'settingsVersion', 'shippedHash', 'sortOrder', 'source', 'variant'])
            ->and(array_keys($stored['settings']))->toBe(['nodes', 'options', 'toggles']);
    });

    it('does not rewrite an unchanged preset, and re-runs the handler when the row is missing', function () {
        $h = Harness::make();
        $preset = $h->create('promo', 'default', 'split')->preset;
        $h->manager()->save($preset);
        expect(count($h->config->writes))->toBe(1)->and(count($h->repo->writes))->toBe(1);

        unset($h->repo->rows[$preset->uid]);
        $again = $h->manager()->save($preset);

        expect($again->ok)->toBeTrue()->and($h->repo->findByUid($preset->uid))->not->toBeNull();
    });

    it('delete() removes the Project Config entry; the handler deletes the row', function () {
        $h = Harness::make();
        $preset = $h->create('promo', 'default', 'split')->preset;
        $result = $h->manager()->delete($preset->uid);

        expect($result->ok)->toBeTrue()
            ->and($h->config->values)->toBe([])
            ->and(end($h->repo->writes))->toBe(['delete', $preset->uid])
            ->and($h->manager()->byUid($preset->uid))->toBeNull();
    });

    it('applies a change arriving from another environment through the same handler', function () {
        $h = Harness::make();
        $uid = StableUid::forComponentPreset('promo', 'from-yaml');
        $h->config->applyExternal(Preset::configPath('promo', $uid), [
            'variant' => 'default', 'source' => 'default', 'sortOrder' => 4, 'settingsVersion' => 2, 'name' => 'From YAML', 'handle' => 'from-yaml',
            'settings' => ['toggles' => ['badge' => false], 'nodes' => ['title' => ['style' => ['textColor' => 'white', 'fontWeight' => 'bold']], 'content' => ['style' => ['padding' => '4']]]],
        ]);
        $read = $h->manager()->byUid($uid);

        expect($read->handle)->toBe('from-yaml')
            ->and($read->sortOrder)->toBe(4)
            ->and(array_keys($read->settings['nodes']))->toBe(['content', 'title'])
            ->and(array_keys($read->settings['nodes']['title']['style']))->toBe(['fontWeight', 'textColor'])
            ->and($read->shippedHash)->toBeNull();
    });

    it('keeps the row of a preset whose component is no longer discovered, without throwing', function () {
        $h = Harness::make();
        $uid = StableUid::forComponentPreset('gone', 'x');
        $h->config->applyExternal(Preset::configPath('gone', $uid), ['handle' => 'x', 'name' => 'X', 'variant' => 'default', 'settings' => ['nodes' => ['b' => ['extra' => 'y'], 'a' => ['extra' => 'z']]]]);

        expect($h->manager()->byUid($uid)->settings['nodes'])->toBe(['a' => ['extra' => 'z'], 'b' => ['extra' => 'y']]);
    });

    it('never writes the DB outside the handlers', function () {
        $h = Harness::make();
        $preset = $h->create('promo', 'default', 'split')->preset;
        $h->manager()->duplicate($preset->uid);
        $h->manager()->import(['component' => 'badge', 'variant' => 'default', 'handle' => 'pill', 'name' => 'Pill', 'settings' => []]);

        expect(count($h->repo->writes))->toBe(count($h->config->writes));
    });
});
