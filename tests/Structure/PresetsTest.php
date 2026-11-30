<?php

use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\packages\structure\ManifestWriter;
use celo4ever\fieldslibrary\packages\structure\PresetWriter;
use celo4ever\fieldslibrary\packages\structure\StructureDocument;
use celo4ever\fieldslibrary\packages\structure\StructurePresets;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// A component's stored presets after an Apply (docs/specs/STRUCTURE-MODE.md §4.5 step 5, the owner's decision 2): the
// settings of the nodes the new structure lacks go, and each node new to it starts on its look in every preset.

require_once __DIR__ . '/support.php';

// Pre:  $document is a read() document
// Post: returns its definition over the test registry
function fl_spr_definition(array $document): \celo4ever\fieldslibrary\manifest\ComponentDefinition
{
    return (new ManifestLoader())->fromArray(ManifestWriter::manifest($document), RenderHarness::registry());
}

it('drops the settings of removed nodes, a fragment\'s parts included, and gives a new node its starting look', function () {
    $old = StructureDocument::read(fl_sd_fixture('image'));
    $new = $old;
    array_pop($new['root']['children']);
    $new['root']['children'][] = ['id' => 'caption', 'kind' => 'text', 'tag' => 'p', 'label' => 'Caption'];
    $new = StructureDocument::read($new);
    $settings = PresetWriter::preset($old, RenderHarness::registry())['settings'];
    $settings['nodes']['headline']['style']['textColor'] = 'ink-accent';
    $upgraded = StructurePresets::upgrade($settings, fl_spr_definition($old), fl_spr_definition($new));

    expect(array_keys($upgraded['nodes']))->not->toContain('visual')
        ->and(array_filter(array_keys($upgraded['nodes']), static fn (string $id): bool => str_starts_with($id, 'visual.')))->toBe([])
        ->and($upgraded['nodes']['caption'])->toBe(['style' => ['textStyle' => 'body-md', 'textColor' => 'ink-body']])
        ->and($upgraded['nodes']['headline']['style']['textColor'])->toBe('ink-accent')
        ->and(SettingsValidator::validate(fl_spr_definition($new), 'default', $upgraded, RenderHarness::registry())->ok())->toBeTrue();
});

it('keeps a node\'s own look when the node stays, and leaves the settings alone when nothing changes', function () {
    $document = StructureDocument::read(fl_sd_fixture('list'));
    $settings = PresetWriter::preset($document, RenderHarness::registry())['settings'];
    $settings['nodes']['plans']['style']['gap'] = 'xl';

    expect(StructurePresets::upgrade($settings, fl_spr_definition($document), fl_spr_definition($document)))->toBe($settings);
});
