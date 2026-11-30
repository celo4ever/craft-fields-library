<?php

use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\ManifestException;
use celo4ever\fieldslibrary\presets\ApiActions;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\ManifestCatalog;
use celo4ever\fieldslibrary\presets\SchemaExporter;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\tests\Presets\Support\Manifests;
use celo4ever\fieldslibrary\tests\Presets\Support\TestRegistry;

// ManifestCatalog: the preset side's adapter over the manifest engine (manifest\ComponentLibrary,
// ComponentDefinition, SettingsValidator), docs/specs/P2-CONTRACTS.md §1.4.

describe('over inline manifests', function () {
    it('lists handles in discovery order and resolves the library lazily', function () {
        $calls = 0;
        $library = new ComponentLibrary(TestRegistry::get(), ComponentLibrary::discover(Harness::componentsDir(Manifests::all())));
        $catalog = new ManifestCatalog(function () use (&$calls, $library) {
            $calls++;

            return $library;
        });
        expect($calls)->toBe(0);

        expect($catalog->handles())->toBe(['badge', 'promo'])
            ->and($catalog->registry())->toBe(TestRegistry::get())
            ->and($catalog->component('ghost'))->toBeNull()
            ->and($calls)->toBe(1);
    });

    it('flattens every variant tree in pre-order with parent ids and allowed groups', function () {
        $view = Harness::make()->catalog->component('promo');

        expect($view->nodeIds('default'))->toBe(['content', 'title', 'badge', 'button'])
            ->and($view->node('default', 'button'))->toMatchArray(['parent' => 'content', 'tag' => 'a', 'styleRef' => ['badge'], 'background' => false])
            ->and($view->node('default', 'content'))->toMatchArray(['parent' => null, 'background' => true])
            ->and($view->node('wide', 'title')['allowedGroups'])->toBe(['fontWeight', 'textColor'])
            ->and($view->node('default', 'content'))->not->toHaveKey('children')
            ->and([$view->settingsVersion, $view->category, $view->name])->toBe([2, 'modules', 'Promo'])
            ->and(array_keys($view->toggles))->toBe(['badge'])
            ->and($view->options['align']['default'])->toBe('left');
    });

    it('serves its definition\'s normalized manifest, with empty name-keyed maps encoding as {}', function () {
        $view = Harness::make()->catalog->component('badge');
        $json = json_encode($view->manifestJson(), JSON_UNESCAPED_SLASHES);

        expect($view->definition()->toArray()['variants']['default']['nodes'][0]['id'])->toBe('root')
            ->and($json)->toBe(json_encode($view->definition()->toJsonValue(), JSON_UNESCAPED_SLASHES))
            ->and($json)->toContain('"toggles":{}')->toContain('"props":{}')->toContain('"refs":{}');
    });

    it('passes the validator errors and canonical settings through unchanged', function () {
        $catalog = Harness::make()->catalog;
        $bad = $catalog->validate('promo', 'default', ['nodes' => ['ghost' => []], 'refs' => ['card' => 'nope']]);
        $good = $catalog->validate('promo', 'default', ['toggles' => ['badge' => false]]);

        expect($bad->ok())->toBeFalse()
            ->and(array_column($bad->errors(), 'code'))->toBe(['unknown_node', 'invalid_value'])
            ->and(array_column($bad->errors(), 'path'))->toBe(['nodes.ghost', 'refs.card'])
            ->and($good->normalized())->toBe(['nodes' => [], 'toggles' => ['badge' => false], 'options' => ['align' => 'left'], 'refs' => [], 'samples' => []])
            ->and($catalog->validate('ghost', 'default', [])->errors()[0])->toMatchArray(['path' => 'component', 'code' => 'unknown_component']);
    });

    it('surfaces a broken manifest as ManifestException, which the component list turns into a warning', function () {
        $manifests = Manifests::all();
        $manifests['broken'] = ['handle' => 'broken', 'name' => 'Broken', 'category' => 'modules', 'settingsVersion' => 1, 'variants' => ['default' => ['label' => 'B', 'nodes' => [['id' => 'x', 'label' => 'X', 'tag' => 'blink']]]]];
        $h = Harness::make($manifests);

        expect(fn () => $h->catalog->component('broken'))->toThrow(ManifestException::class);

        $list = (new ApiActions($h->manager()))->components()['body'];
        expect(array_column($list['data'], 'handle'))->toBe(['badge', 'promo'])
            ->and($list['warnings'][0])->toMatchArray(['path' => 'component', 'code' => 'component_unavailable'])
            ->and($list['warnings'][0]['message'])->toContain("'broken'");
    });

    it('lets the Project Config handler store a preset of a broken component without throwing', function () {
        $manifests = Manifests::all();
        $manifests['broken'] = ['handle' => 'broken', 'name' => 'Broken', 'category' => 'modules', 'settingsVersion' => 1, 'variants' => []];
        $h = Harness::make($manifests);
        $h->config->applyExternal('fieldsLibrary.componentPresets.broken.00000000-0000-4000-8000-000000000077', ['handle' => 'x', 'name' => 'X', 'variant' => 'default']);

        expect($h->manager()->byUid('00000000-0000-4000-8000-000000000077')->handle)->toBe('x');
    });
});

describe('over the plugin components', function () {
    $dirs = ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components');

    it('exports a JSON Schema per variant for every shipped component', function () use ($dirs) {
        $registry = RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::defaults());
        $catalog = new ManifestCatalog(static fn () => new ComponentLibrary($registry, $dirs));

        expect($catalog->handles())->not->toBeEmpty();
        foreach ($catalog->handles() as $handle) {
            $view = $catalog->component($handle);
            $schema = (new SchemaExporter($registry))->export($view);

            expect(array_keys($schema['x-fl-variants']))->toBe($view->variantNames())
                ->and(ApiEnvelope::encode(ApiEnvelope::success($schema)))->toBeString();
        }
    });
});
