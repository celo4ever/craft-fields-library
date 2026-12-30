<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\presets\ManifestCatalog;
use celo4ever\fieldslibrary\render\editor\ManifestExporter;

require_once __DIR__ . '/support.php';

// The P4 manifest additions (docs/specs/P4-CONTRACTS.md §3.2): per-variant editor values (MAN1), labels on
// fragment props (MAN2), labelled preview states (MAN3), the editor's server nodes (§4.2), and the static
// export schemas/manifests.json (MAN4).

// Pre:  $editor is a manifest 'editor' block; $props replace the demo props
// Post: returns the definition of a two-variant demo manifest with an 'items' entries prop
function fl_emt_load(array $editor, array $props = []): ComponentDefinition
{
    $manifest = fl_mf_manifest([
        'props' => $props ?: [
            'items' => ['type' => 'entries', 'source' => 'fl_entries', 'placeholder' => [['title' => 'One']]],
            'items.title' => ['type' => 'text', 'source' => 'title'],
            'title' => ['type' => 'text', 'placeholder' => 'Title'],
        ],
        'variants' => [
            'default' => ['label' => 'Default', 'nodes' => [['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [['id' => 'text', 'label' => 'Text', 'tag' => 'p']]]]],
            'compact' => ['label' => 'Compact', 'nodes' => [['id' => 'root', 'label' => 'Root', 'tag' => 'div']]],
        ],
        'editor' => $editor,
    ]);

    return (new ManifestLoader())->fromArray($manifest, fl_mf_mini_registry());
}

// Pre:  as fl_emt_load()
// Post: returns the 'path code' errors of loading it
function fl_emt_errors(array $editor): array
{
    return fl_mf_error_keys(fn () => fl_emt_load($editor));
}

describe('MAN1: per-variant editor values', function () {
    it('merges a variant repeat over the component repeat and falls back for other variants', function () {
        $definition = fl_emt_load([
            'repeat' => ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8],
            'variants' => ['compact' => ['repeat' => ['default' => 6], 'placeholders' => ['title' => 'Short']]],
        ]);

        expect($definition->editor()['variants'])->toBe(['compact' => [
            'repeat' => ['prop' => 'items', 'default' => 6, 'min' => 1, 'max' => 8],
            'placeholders' => ['title' => 'Short'],
        ]])
            ->and($definition->editorFor('compact'))->toBe(['previewStates' => [], 'repeat' => ['prop' => 'items', 'default' => 6, 'min' => 1, 'max' => 8], 'placeholders' => ['title' => 'Short']])
            ->and($definition->editorFor('default'))->toBe(['previewStates' => [], 'repeat' => ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8], 'placeholders' => []]);
    });

    it('lists only the keys a variant declares', function () {
        $definition = fl_emt_load(['repeat' => null, 'variants' => ['compact' => ['placeholders' => ['title' => 'Short']]]]);

        expect($definition->editor()['variants'])->toBe(['compact' => ['placeholders' => ['title' => 'Short']]])
            ->and($definition->editorFor('compact')['repeat'])->toBeNull();
    });

    it('reports unknown variants and props, partial repeats with nothing to merge over, and bad ranges', function () {
        expect(fl_emt_errors(['variants' => ['wide' => ['repeat' => ['default' => 2]]]]))->toBe(['editor.variants.wide unknown_variant'])
            ->and(fl_emt_errors(['variants' => ['compact' => ['placeholders' => ['nope' => 'x']]]]))->toBe(['editor.variants.compact.placeholders.nope unknown_prop'])
            ->and(fl_emt_errors(['variants' => ['compact' => ['repeat' => ['default' => 2]]]]))->toContain('editor.variants.compact.repeat.prop missing_key')
            ->and(fl_emt_errors(['repeat' => ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8], 'variants' => ['compact' => ['repeat' => ['default' => 9]]]]))->toBe(['editor.variants.compact.repeat invalid_value'])
            ->and(fl_emt_errors(['variants' => ['compact' => ['size' => 1]]]))->toBe(['editor.variants.compact.size unknown_key'])
            ->and(fl_emt_errors(['variants' => ['compact' => ['placeholders' => []]]]))->toBe(['editor.variants.compact.placeholders invalid_type']);
    });

    it('applies the P2 §10.6 values: feature list repeats 6, entries featured 3', function () {
        $library = fl_mf_library();

        expect($library->get('feature')->editorFor('list')['repeat']['default'])->toBe(6)
            ->and($library->get('feature')->editorFor('grid')['repeat']['default'])->toBe(4)
            ->and($library->get('feature')->editorFor('split')['repeat']['default'])->toBe(4)
            ->and($library->get('entries')->editorFor('featured')['repeat'])->toBe(['prop' => 'items', 'default' => 3, 'min' => 1, 'max' => 9])
            ->and($library->get('entries')->editorFor('cards')['repeat']['default'])->toBe(6);
    });
});

describe('MAN2: prop labels', function () {
    it('labels every prop of every shipped component', function () {
        $unlabelled = [];
        foreach (fl_mf_library()->all() as $definition) {
            foreach ($definition->props() as $key => $prop) {
                if ($prop['label'] === null) {
                    $unlabelled[] = $definition->handle() . ':' . $key;
                }
            }
        }

        expect($unlabelled)->toBe([]);
    });

    it('labels heading fragment props after the use label and the part', function () {
        $hero = fl_mf_library()->get('hero')->props();

        expect($hero['heading.title']['label'])->toBe('Heading title')
            ->and($hero['heading.subtitle']['label'])->toBe('Heading subtitle')
            ->and($hero['heading.description']['label'])->toBe('Heading description')
            ->and(fl_mf_library()->get('columns')->props()['heading.chip']['label'])->toBe('Heading chip');
    });
});

describe('MAN3: preview state labels', function () {
    it('normalizes names and {key, label} maps to {key, label, reveals}, deriving labels from names', function () {
        $definition = fl_emt_load(['previewStates' => ['dropdownOpen', ['key' => 'menuOpen', 'label' => 'Menu shown']]]);

        expect($definition->editor()['previewStates'])->toBe([['key' => 'dropdownOpen', 'label' => 'Dropdown open', 'reveals' => [], 'states' => []], ['key' => 'menuOpen', 'label' => 'Menu shown', 'reveals' => [], 'states' => []]])
            ->and($definition->previewStateKeys())->toBe(['dropdownOpen', 'menuOpen']);
    });

    it('reports bad and duplicate states', function () {
        expect(fl_emt_errors(['previewStates' => ['open', 'open']]))->toBe(['editor.previewStates[1] invalid_value'])
            ->and(fl_emt_errors(['previewStates' => [['key' => 'open']]]))->toBe(['editor.previewStates[0].label missing_key'])
            ->and(fl_emt_errors(['previewStates' => 'open']))->toBe(['editor.previewStates invalid_type'])
            ->and(fl_emt_errors(['previewStates' => [['key' => 'open', 'label' => 'Open', 'reveals' => ['nowhere'], 'states' => []]]]))->toBe(['editor.previewStates[0].reveals[0] unknown_node'])
            ->and(fl_emt_errors(['previewStates' => [['key' => 'open', 'label' => 'Open', 'reveals' => 'nowhere']]]))->toBe(['editor.previewStates[0].reveals invalid_type']);
    });

    it('labels the nav states and names the nodes that reveal them', function () {
        expect(fl_mf_library()->get('nav')->editor()['previewStates'])->toBe([
            ['key' => 'dropdownOpen', 'label' => 'Dropdowns open', 'reveals' => ['dropdownPanel'], 'states' => []],
            ['key' => 'mobileMenuOpen', 'label' => 'Mobile menu open', 'reveals' => ['mobileMenu'], 'states' => []],
            ['key' => 'mobileDropdownOpen', 'label' => 'Mobile dropdowns open', 'reveals' => ['mobileDropdownList'], 'states' => []],
        ]);
    });
});

describe('server nodes', function () {
    it('lists the class-dependent nodes of footer and entries', function () {
        $library = fl_mf_library();

        expect($library->get('footer')->editor()['serverNodes'])->toBe(['footerHr', ...array_map(static fn (string $part): string => "form.{$part}", ['sample', 'success', 'failure', 'rows', 'row', 'field', 'label', 'required', 'instructions', 'input', 'textarea', 'select', 'options', 'option', 'error', 'rowButtons', 'buttons', 'submit'])])
            ->and($library->get('entries')->editor()['serverNodes'])->toBe(['button'])
            ->and($library->get('footer')->isServerNode('footerHr'))->toBeTrue()
            ->and($library->get('footer')->isServerNode('footer'))->toBeFalse()
            ->and($library->get('hero')->editor()['serverNodes'])->toBe([]);
    });

    it('rejects ids no variant has', function () {
        expect(fl_emt_errors(['serverNodes' => ['text', 'ghost']]))->toBe(['editor.serverNodes[1] unknown_node']);
    });
});

describe('MAN4: schemas/manifests.json', function () {
    it('is current: the committed file is what fields-library/manifests/export writes', function () {
        $root = fl_mf_root();

        expect(file_get_contents($root . '/' . ManifestExporter::FILE))->toBe(ManifestExporter::json(ManifestExporter::library($root)));
    });

    it('holds every shipped component in the shape of GET api/components/<c>', function () {
        $root = fl_mf_root();
        $data = ManifestExporter::hydrate(json_decode(file_get_contents($root . '/' . ManifestExporter::FILE), true, flags: JSON_THROW_ON_ERROR));
        $library = ManifestExporter::library($root);

        expect(array_keys($data['components']))->toBe($library->handles())
            ->and($data['registryHash'])->toBe($library->registry()->hash());
        foreach ($library->handles() as $handle) {
            $api = json_decode(json_encode(ManifestCatalog::viewOf($library->get($handle))->manifestJson()), true);
            expect($data['components'][$handle])->toBe($api, $handle);
        }
    });

    it('encodes empty editor maps as objects', function () {
        $json = file_get_contents(fl_mf_root() . '/' . ManifestExporter::FILE);
        $hero = json_decode($json)->components->hero;

        expect($hero->editor->variants)->toBeInstanceOf(\stdClass::class)
            ->and($hero->editor->serverNodes)->toBe([])
            ->and(ManifestExporter::json(ManifestExporter::library(fl_mf_root())))->toBe(ManifestExporter::json(ManifestExporter::library(fl_mf_root())));
    });
});
