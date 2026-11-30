<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\ManifestCatalog;
use celo4ever\fieldslibrary\presets\SchemaExporter;
use celo4ever\fieldslibrary\render\editor\ManifestExporter;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\tests\Presets\Support\Manifests;
use celo4ever\fieldslibrary\tests\Presets\Support\MiniSchemaValidator;
use celo4ever\fieldslibrary\tests\Presets\Support\TestRegistry;

// SchemaExporter: JSON Schema 2020-12 of a component's preset settings (docs/specs/P2-CONTRACTS.md §3),
// against the small inline 'promo' component and registry.

// Pre:  $variant is null or a promo variant
// Post: returns the exported promo schema, round-tripped through JSON with objects as \stdClass
function fl_se_schema(?string $variant = null, string $component = 'promo'): stdClass
{
    $view = Harness::make()->catalog->component($component);
    $json = json_encode((new SchemaExporter(TestRegistry::get()))->export($view, $variant), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

    return json_decode($json, false, 512, JSON_THROW_ON_ERROR);
}

// Pre:  none
// Post: returns the exported promo schema decoded as arrays
function fl_se_array(?string $variant = null): array
{
    return json_decode(json_encode(fl_se_schema($variant)), true);
}

// Pre:  $settings is a settings array (empty maps given as [])
// Post: returns the failures of $settings against the promo schema (variant $variant or all)
function fl_se_errors(array $settings, ?string $variant = null): array
{
    return (new MiniSchemaValidator(fl_se_schema($variant)))->errors(ApiEnvelope::settingsValue($settings));
}

describe('document', function () {
    it('is a 2020-12 document with one $defs entry per variant and anyOf them at the root', function () {
        $schema = fl_se_array();

        expect($schema['$schema'])->toBe('https://json-schema.org/draft/2020-12/schema')
            ->and($schema['$id'])->toBe('urn:fields-library:component:promo:settings')
            ->and($schema['x-fl-component'])->toBe('promo')
            ->and($schema['x-fl-settingsVersion'])->toBe(2)
            ->and($schema['x-fl-registryHash'])->toBe(TestRegistry::get()->hash())
            ->and($schema['x-fl-variants'])->toBe(['default' => '#/$defs/variant-default', 'wide' => '#/$defs/variant-wide'])
            ->and($schema['anyOf'])->toBe([['$ref' => '#/$defs/variant-default'], ['$ref' => '#/$defs/variant-wide']]);
    });

    it('exports one variant as a $ref root with only that variant defined', function () {
        $schema = fl_se_array('wide');

        expect($schema['$ref'])->toBe('#/$defs/variant-wide')
            ->and($schema)->not->toHaveKey('anyOf')
            ->and($schema['$id'])->toBe('urn:fields-library:component:promo:wide:settings')
            ->and(array_values(array_filter(array_keys($schema['$defs']), fn ($k) => str_starts_with($k, 'variant-'))))->toBe(['variant-wide'])
            ->and(array_keys($schema['x-fl-variants']))->toBe(['wide']);
    });

    it('throws for an unknown variant', function () {
        fl_se_schema('tall');
    })->throws(InvalidArgumentException::class);

    it('closes every settings object and lists only the five sections', function () {
        $variant = fl_se_array()['$defs']['variant-default'];

        expect($variant['additionalProperties'])->toBeFalse()
            ->and(array_keys($variant['properties']))->toBe(['nodes', 'toggles', 'options', 'refs', 'samples'])
            ->and($variant['properties']['nodes']['propertyNames']['enum'])->toBe(['content', 'title', 'badge', 'button']);
    });
});

describe('nodes', function () {
    it('allows exactly each node its allowed groups, in priority order', function () {
        $nodes = fl_se_array()['$defs']['variant-default']['properties']['nodes']['properties'];
        $wide = fl_se_array()['$defs']['variant-wide']['properties']['nodes']['properties'];

        expect(array_keys($nodes['title']['properties']['style']['properties']))->toBe(['fontWeight', 'textColor', 'padding'])
            ->and($nodes['button']['properties']['style']['propertyNames']['enum'])->toBe(['textColor', 'bgColor', 'padding', 'fontWeight'])
            ->and(array_keys($wide['title']['properties']['style']['properties']))->toBe(['fontWeight', 'textColor'])
            ->and($nodes['content']['x-fl-tag'])->toBe('div');
    });

    it('offers ref and stateRefs only on styleRef nodes, bg only on background nodes and tag only on texts whose tag can be chosen', function () {
        $nodes = fl_se_array()['$defs']['variant-default']['properties']['nodes']['properties'];

        expect(array_keys($nodes['button']['properties']))->toBe(['style', 'extra', 'ref', 'stateRefs'])
            ->and($nodes['button']['properties']['ref']['x-fl-components'])->toBe(['badge'])
            ->and($nodes['button']['properties']['stateRefs']['additionalProperties']['x-fl-components'])->toBe(['badge'])
            ->and(array_keys($nodes['content']['properties']))->toBe(['style', 'extra', 'bg'])
            ->and(array_keys($nodes['title']['properties']))->toBe(['style', 'extra', 'tag'])
            ->and($nodes['title']['properties']['tag']['enum'])->toBe(['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p']);
    });

    it('defines each group as a value key or a map over the registry style keys', function () {
        $defs = fl_se_array()['$defs'];

        expect($defs['value-padding']['enum'])->toBe(['0', '4', '8'])
            ->and($defs['style-padding']['oneOf'][1]['propertyNames']['enum'])->toBe(TestRegistry::get()->styleKeys('padding'))
            ->and($defs['style-textColor']['oneOf'][1]['propertyNames']['enum'])->toBe(['base', 'hover'])
            ->and($defs['style-fontWeight']['oneOf'][1]['propertyNames']['enum'])->toBe(['base'])
            ->and($defs['style-textColor']['x-fl-appearance'])->toBeTrue();
    });
});

describe('toggles, options, refs, samples', function () {
    it('describes them from the manifest', function () {
        $props = fl_se_array()['$defs']['variant-default']['properties'];

        expect($props['toggles']['properties']['badge'])->toBe(['type' => 'boolean', 'title' => 'Show badge', 'default' => true])
            ->and($props['options']['properties']['align']['enum'])->toBe(['left', 'center'])
            ->and($props['options']['properties']['align']['default'])->toBe('left')
            ->and($props['refs']['properties']['card']['x-fl-component'])->toBe('badge')
            ->and($props['samples']['properties']['visual']['type'])->toBe(['string', 'null']);
    });

    it('describes a form sample as a form handle', function () {
        $h = Harness::real();
        $schema = json_decode(json_encode((new SchemaExporter($h->catalog->registry()))->export($h->catalog->component('form')), JSON_THROW_ON_ERROR), true);

        expect($schema['$defs']['variant-default']['properties']['samples']['properties'])->toBe(['form' => ['title' => 'Form', 'type' => ['string', 'null'], 'pattern' => '^' . FormProvider::HANDLE_PATTERN . '$']]);
    });

    it('encodes a component with none of them as empty objects', function () {
        $json = json_encode((new SchemaExporter(TestRegistry::get()))->export(Harness::make()->catalog->component('badge')), JSON_UNESCAPED_SLASHES);

        expect($json)->toContain('"toggles":{"type":"object","additionalProperties":false,"properties":{}}')
            ->and($json)->toContain('"samples":{"type":"object","additionalProperties":false,"properties":{}}');
    });
});

describe('conformance', function () {
    it('accepts the canonical settings the manifest engine produces, for every variant', function () {
        $h = Harness::make();
        $cases = [
            'default' => [
                'nodes' => [
                    'content' => ['style' => ['padding' => ['base' => '4', 'lg' => '8'], 'display' => 'flex'], 'bg' => ['image' => '11111111-1111-4111-8111-111111111111', 'hover' => null]],
                    'title' => ['style' => ['textColor' => ['base' => 'black', 'hover' => 'white']], 'extra' => 'uppercase'],
                    'button' => ['ref' => '22222222-2222-4222-8222-222222222222'],
                ],
                'toggles' => ['badge' => false],
                'options' => ['align' => 'center'],
                'refs' => ['card' => '33333333-3333-4333-8333-333333333333'],
                'samples' => ['visual' => '44444444-4444-4444-8444-444444444444'],
            ],
            'wide' => ['nodes' => ['title' => ['style' => ['fontWeight' => 'bold']]]],
        ];

        foreach ($cases as $variant => $settings) {
            $outcome = $h->catalog->validate('promo', $variant, $settings);

            expect($outcome->ok())->toBeTrue()
                ->and(fl_se_errors($outcome->normalized()))->toBe([])
                ->and(fl_se_errors($outcome->normalized(), $variant))->toBe([]);
        }
    });

    it('rejects what the validator rejects', function () {
        $bad = [
            'unknown node' => ['nodes' => ['ghost' => ['extra' => 'x']]],
            'disallowed group' => ['nodes' => ['title' => ['style' => ['display' => 'flex']]]],
            'unknown value' => ['nodes' => ['title' => ['style' => ['fontWeight' => 'black']]]],
            'bp on a non-responsive group' => ['nodes' => ['title' => ['style' => ['fontWeight' => ['md' => 'bold']]]]],
            'ref on a plain node' => ['nodes' => ['title' => ['ref' => '22222222-2222-4222-8222-222222222222']]],
            'bg on a plain node' => ['nodes' => ['title' => ['bg' => ['image' => '11111111-1111-4111-8111-111111111111']]]],
            'toggle type' => ['toggles' => ['badge' => 'yes']],
            'option value' => ['options' => ['align' => 'right']],
            'unknown section' => ['nodes' => [], 'extra' => []],
            'bad uid' => ['refs' => ['card' => 'nope']],
        ];

        foreach ($bad as $case => $settings) {
            expect(fl_se_errors($settings, 'default'))->not->toBe([], $case);
        }
    });
});

describe('custom values (docs/figma/I3B-EXACT-VALUES.md)', function () {
    it('accepts an exact value of a group\'s kind beside its value keys, scalar or per key, and nothing else', function () {
        $library = ManifestExporter::library(dirname(__DIR__, 2));
        $export = (new SchemaExporter($library->registry()))->export(ManifestCatalog::viewOf($library->get('hero')), null);
        $defs = json_decode(json_encode($export['$defs'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), false);
        // Pre:  $group has a style def in the hero schema
        // Post: returns the failures of $value against it
        $errors = fn (string $group, mixed $value): array => (new MiniSchemaValidator((object) ['$defs' => $defs, '$ref' => "#/\$defs/style-{$group}"]))->errors($value);

        expect($export['$defs']['value-lineHeight'])->toBe([
            'type' => 'string',
            'anyOf' => [['enum' => ['none', 'tight', 'relaxed']], ['pattern' => '^\\d+(?:\\.\\d+)?$']],
            'x-fl-custom' => 'ratio',
        ])
            ->and($export['$defs']['value-fontWeight'])->not->toHaveKey('anyOf')
            ->and($errors('imageWidth', '547px'))->toBe([])
            ->and($errors('imageWidth', (object) ['base' => 'full', 'md' => '547.5px']))->toBe([])
            ->and($errors('lineHeight', '1.1'))->toBe([])
            ->and($errors('letterSpacing', '-0.02em'))->toBe([])
            ->and($errors('lineHeight', 'tight'))->toBe([])
            ->and($errors('imageWidth', '547'))->not->toBe([])
            ->and($errors('letterSpacing', '0.02'))->not->toBe([])
            ->and($errors('fontWeight', '547px'))->not->toBe([]);
    });

    it('accepts a gradient on bgColor beside its colours, per breakpoint, and refuses a raw colour in it', function () {
        $library = ManifestExporter::library(dirname(__DIR__, 2));
        $export = (new SchemaExporter($library->registry()))->export(ManifestCatalog::viewOf($library->get('hero')), null);
        $defs = json_decode(json_encode($export['$defs'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), false);
        $errors = fn (mixed $value): array => (new MiniSchemaValidator((object) ['$defs' => $defs, '$ref' => '#/$defs/style-bgColor']))->errors($value);
        $linear = 'linear-gradient(135deg,var(--fl-c-navy)_16.67%,color-mix(in_srgb,var(--fl-c-navy)_50%,transparent)_50%,transparent_83.33%)';

        expect($export['$defs']['value-bgColor']['x-fl-custom'])->toBe('gradient')
            ->and($export['$defs']['value-bgColor']['anyOf'][1])->toBe(['pattern' => Registry::GRADIENT_PATTERN])
            ->and($errors($linear))->toBe([])
            ->and($errors((object) ['base' => 'white', 'lg' => 'radial-gradient(50%_50%_at_50%_50%,var(--fl-c-navy)_0%,transparent_100%)', 'hover' => $linear]))->toBe([])
            ->and($errors('white'))->toBe([])
            ->and($errors('linear-gradient(135deg,#051b1d_0%,transparent_100%)'))->not->toBe([])
            ->and($errors('linear-gradient(135deg,var(--fl-c-navy)_0%)'))->not->toBe([]);
    });
});
