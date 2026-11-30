<?php

use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\packages\structure\ContentModelWriter;
use celo4ever\fieldslibrary\packages\structure\ManifestWriter;
use celo4ever\fieldslibrary\packages\structure\PresetWriter;
use celo4ever\fieldslibrary\packages\structure\StructureDocument;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// The writers of a structure package (docs/specs/STRUCTURE-MODE.md §4.3): the manifest, the content model and the
// starting preset, each written from the document alone, the same document giving the same bytes.

require_once __DIR__ . '/support.php';

// Pre:  $case names a fixture
// Post: returns its document, read
function fl_sw_doc(string $case): array
{
    return StructureDocument::read(fl_sd_fixture($case));
}

describe('ManifestWriter', function () {
    it('writes a manifest the plugin loads, with a node per element', function (string $case) {
        $document = fl_sw_doc($case);
        $definition = (new ManifestLoader())->fromArray(ManifestWriter::manifest($document), RenderHarness::registry());
        $ids = array_map(static fn (array $walked): string => $walked['element']['id'], StructureDocument::walk($document));

        expect($definition->handle())->toBe($document['handle'])
            ->and(array_values(array_intersect($ids, $definition->nodeIds('default'))))->toBe($ids);
    })->with(fl_sd_cases());

    it('writes component.php as data under a fixed comment, which returns the manifest', function () {
        $document = fl_sw_doc('list');
        $path = sys_get_temp_dir() . '/fl-sw-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($path, ManifestWriter::source($document));
        $manifest = include $path;
        unlink($path);

        expect($manifest)->toBe(ManifestWriter::manifest($document))
            ->and(ManifestWriter::source($document))->toStartWith("<?php\n\n// pricing-cards: generated from structure.json by Structure mode")
            ->and(ManifestWriter::source($document))->toBe(ManifestWriter::source($document));
    });

    it('binds the block as components/create does, its first title the heading', function () {
        $manifest = ManifestWriter::manifest(fl_sw_doc('two-titles'));

        expect($manifest['category'])->toBe('modules')
            ->and($manifest['craft'])->toBe(['entryType' => 'twoTitles', 'engine' => 'modules', 'presetField' => 'twoTitlesPreset', 'global' => null])
            ->and($manifest['heading'])->toBe('headline')
            ->and(array_key_exists('heading', ManifestWriter::manifest(fl_sw_doc('blank'))))->toBeFalse();
    });

    it('gives each text kind its prop, its label the placeholder', function () {
        $props = ManifestWriter::manifest(fl_sw_doc('texts'))['props'];

        expect($props['headline'])->toBe(['type' => 'richText', 'label' => 'Title', 'source' => 'headline', 'placeholder' => 'Title'])
            ->and($props['intro'])->toBe(['type' => 'text', 'label' => 'Intro', 'source' => 'intro', 'placeholder' => 'Intro'])
            ->and($props['summary']['type'])->toBe('text')
            ->and($props['body']['type'])->toBe('richText')
            ->and($props['note']['type'])->toBe('richText');
    });

    it('draws an image through the image fragment, which takes a video and an animation', function () {
        $manifest = ManifestWriter::manifest(fl_sw_doc('image'));

        expect($manifest['variants']['default']['nodes'][0]['children'][1])->toBe(['use' => 'image', 'id' => 'visual', 'label' => 'Visual', 'sample' => 'visual', 'video' => true, 'animation' => true, 'initial' => ['style' => ['imageWidth' => 'full']]])
            ->and($manifest['props']['visual'])->toBe(['type' => 'asset', 'label' => 'Visual', 'source' => 'visual', 'placeholder' => ['picture' => 1], 'sample' => 'visual'])
            ->and($manifest['props']['visualAnimation'])->toBe(['type' => 'animation', 'label' => 'Visual animation', 'source' => 'visualAnimation'])
            ->and($manifest['samples'])->toBe(['visual' => ['label' => 'Visual']]);
    });

    it('draws a button through the button fragment, its label the placeholder', function () {
        $manifest = ManifestWriter::manifest(fl_sw_doc('button'));

        expect($manifest['props']['cta'])->toBe(['use' => 'button', 'source' => 'cta', 'label' => 'Call to action', 'placeholder' => ['label' => 'Call to action', 'url' => '#']]);
    });

    it('writes a list as its container and its item, a blocks prop with flat sub-props, and the editor\'s repeat', function () {
        $manifest = ManifestWriter::manifest(fl_sw_doc('list'));
        $list = $manifest['variants']['default']['nodes'][0]['children'][1];

        expect($list['id'])->toBe('plans')
            ->and($list['tag'])->toBe('div')
            ->and($list['children'][0]['id'])->toBe('plan')
            ->and($list['children'][0]['item'])->toBeTrue()
            ->and($manifest['props']['plans'])->toBe(['type' => 'blocks', 'label' => 'Plans', 'source' => 'pricingCardsPlans', 'placeholder' => array_fill(0, 3, ['planName' => 'Plan name', 'planButton' => ['label' => 'Button', 'url' => '#']])])
            ->and($manifest['props']['plans.planName'])->toBe(['type' => 'text', 'label' => 'Plan name', 'source' => 'planName'])
            ->and($manifest['props']['plans.planButton'])->toBe(['use' => 'button', 'source' => 'planButton', 'label' => 'Button'])
            ->and($manifest['editor'])->toBe(['previewStates' => [], 'repeat' => ['prop' => 'plans', 'default' => 3, 'min' => 1, 'max' => 8]]);
    });

    it('starts each element on the palette\'s look, the root on the layout contract', function () {
        $root = ManifestWriter::manifest(fl_sw_doc('texts'))['variants']['default']['nodes'][0];

        expect($root['initial']['style'])->toBe(['containerDisplay' => 'flex', 'flexDirection' => 'column', 'gap' => 'lg', 'paddingX' => 'section', 'maxWidth' => 'section', 'centerX' => 'auto'])
            ->and($root['children'][0]['initial']['style'])->toBe(['textStyle' => 'h2', 'textColor' => 'ink'])
            ->and($root['children'][1]['initial']['style'])->toBe(['textStyle' => 'body-md', 'textColor' => 'ink-body']);
    });
});

describe('ContentModelWriter', function () {
    it('writes a field of the kit per content element, the Title tag with a title', function () {
        $model = ContentModelWriter::model(fl_sw_doc('texts'));

        expect($model['schema'])->toBe('content-model@1')
            ->and($model['group'])->toBe('Custom')
            ->and($model['entryType'])->toBe(['handle' => 'textKinds', 'name' => 'Text kinds'])
            ->and($model['presetField'])->toBe(['handle' => 'textKindsPreset', 'name' => 'Text kinds Style'])
            ->and(array_map(static fn (array $f): string => "{$f['kit']}:{$f['field']}:{$f['handle']}", $model['fields']))->toBe([
                'headingTag:fl_heading_tag:fl_heading_tag', 'inlineText:fl_inline_text:headline', 'text:fl_simpleLabel:intro',
                'longText:fl_excerpt:summary', 'richText:fl_simple_rich_text:body', 'inlineText:fl_inline_text:note',
            ]);
    });

    it('writes an image\'s field and its animation\'s', function () {
        $fields = ContentModelWriter::model(fl_sw_doc('image'))['fields'];

        expect(array_slice($fields, 2))->toBe([
            ['kit' => 'image', 'field' => 'fl_image_video', 'handle' => 'visual', 'label' => 'Visual'],
            ['kit' => 'animation', 'field' => 'fl_animation', 'handle' => 'visualAnimation', 'label' => 'Visual animation'],
        ]);
    });

    it('writes a list as its Matrix field and item entry type, named as a package names them', function () {
        $model = ContentModelWriter::model(fl_sw_doc('list'));

        expect($model['fields'][2])->toBe(['kit' => 'list', 'field' => 'pricingCardsPlans', 'label' => 'Plans'])
            ->and($model['lists'])->toBe([[
                'prop' => 'plans',
                'field' => ['handle' => 'pricingCardsPlans', 'name' => 'Pricing cards · Plans'],
                'entryType' => ['handle' => 'pricingCardsPlan', 'name' => 'Pricing cards · Plan'],
                'fields' => [
                    ['kit' => 'text', 'field' => 'fl_simpleLabel', 'handle' => 'planName', 'label' => 'Plan name'],
                    ['kit' => 'link', 'field' => 'fl_link', 'handle' => 'planButton', 'label' => 'Button'],
                ],
            ]]);
    });

    it('carries the retired lists and the engine', function () {
        expect(ContentModelWriter::model(fl_sw_doc('retired'))['retired'])->toBe([['prop' => 'oldPlans']])
            ->and(ContentModelWriter::model(fl_sw_doc('boxes'))['engine'])->toBe('sections');
    });
});

describe('PresetWriter', function () {
    it('writes the default preset from the elements\' starting looks', function () {
        $document = fl_sw_doc('list');
        $preset = PresetWriter::preset($document, RenderHarness::registry());
        $definition = (new ManifestLoader())->fromArray(ManifestWriter::manifest($document), RenderHarness::registry());

        expect($preset)->toBe(['handle' => 'default', 'name' => 'Default', 'variant' => 'default', 'sortOrder' => 1, 'isDefault' => true, 'settings' => $definition->initialSettings('default') + ['toggles' => [], 'options' => [], 'refs' => [], 'samples' => []]])
            ->and($preset['settings']['nodes']['plans']['style']['containerDisplay'])->toBe('grid');
    });
});
