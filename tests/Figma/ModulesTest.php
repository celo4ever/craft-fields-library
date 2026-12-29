<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\TextTokens;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\figma\Pipeline;
use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\build\PhpArray;
use celo4ever\fieldslibrary\figma\build\SampleImages;
use celo4ever\fieldslibrary\figma\extract\FigmaUrl;
use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\translate\Mapping;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\figma\translate\Vocabulary;
use celo4ever\fieldslibrary\figma\validate\ContractValidator;
use celo4ever\fieldslibrary\figma\validate\FoundationsCheck;
use celo4ever\fieldslibrary\figma\validate\PrepareReport;
use celo4ever\fieldslibrary\figma\verify\PreviewRenderer;
use celo4ever\fieldslibrary\figma\verify\SampleAssetSource;
use celo4ever\fieldslibrary\figma\verify\VerifyMeta;
use celo4ever\fieldslibrary\figma\styles\StylePresetBuilder;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\packages\MigrationWriter;
use celo4ever\fieldslibrary\packages\SampleAssets;
use celo4ever\fieldslibrary\presets\KeyboardLooksUpgrade;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Render/support.php';

// The importer's modules one rule at a time (docs/internal/figma/PLAN.md §2), over small synthetic Figma trees; the
// whole chain over real snapshots is GoldenTest.

// Pre:  $children are REST nodes
// Post: returns a REST node of $type named $name with $props, at (x, y, w, h) $box; a frame, component or
//       instance hugs its content vertically unless $props say otherwise, as Figma's auto layout does
function fl_fg_node(string $type, string $name, array $props = [], array $children = [], array $box = [0, 0, 100, 100]): array
{
    static $id = 0;
    $id++;
    $hug = in_array($type, ['FRAME', 'COMPONENT', 'INSTANCE'], true) ? ['layoutSizingVertical' => 'HUG'] : [];

    return ['id' => "1:{$id}", 'name' => $name, 'type' => $type, 'absoluteBoundingBox' => ['x' => $box[0], 'y' => $box[1], 'width' => $box[2], 'height' => $box[3]]] + $props + $hug + ($children === [] ? [] : ['children' => $children]);
}

// Pre:  $tree is a REST node of the test file 'k'
// Post: returns a one-variant figma-snapshot@1 around it, declared as the contract asks (fl_fg_declare()), with
//       the test file's text styles and the given components and sets
function fl_fg_snap(array $tree, array $components = [], array $sets = []): array
{
    return [
        'schema' => SnapshotBuilder::SCHEMA,
        'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => $tree['id'], 'version' => '1', 'lastModified' => ''],
        'root' => ['id' => $tree['id'], 'name' => $tree['name'], 'type' => $tree['type'], 'properties' => []],
        'variants' => [['nodeId' => $tree['id'], 'name' => $tree['name'], 'properties' => [], 'image' => 'images/x.png', 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))]],
        'styles' => fl_fg_style_map(),
        'components' => $components,
        'componentSets' => $sets,
    ];
}

// Pre:  $versions is Breakpoint option => REST tree, in order (the trees of one component's versions)
// Post: returns a figma-snapshot@1 of a component set with a Breakpoint property and one variant per option,
//       declared as fl_fg_snap() declares its tree, with the given components and sets
function fl_fg_set_snap(array $versions, array $components = [], array $sets = []): array
{
    $variants = [];
    foreach ($versions as $option => $tree) {
        $variants[] = ['nodeId' => $tree['id'], 'name' => "Breakpoint={$option}", 'properties' => ['Breakpoint' => $option], 'image' => 'images/' . str_replace(':', '-', $tree['id']) . '.png', 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))];
    }

    return [
        'schema' => SnapshotBuilder::SCHEMA,
        'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '9:9', 'version' => '1', 'lastModified' => ''],
        'root' => ['id' => '9:9', 'name' => 'Split', 'type' => 'COMPONENT_SET', 'properties' => ['Breakpoint' => array_keys($versions)]],
        'variants' => $variants,
        'styles' => fl_fg_style_map(),
        'components' => $components,
        'componentSets' => $sets,
    ];
}

// Pre:  as fl_fg_snap(); $mapping is map.json, or null for none
// Post: returns the structure Interpret makes of it
function fl_fg_structure(array $tree, array $overrides = [], array $components = [], array $sets = [], ?Mapping $mapping = null): array
{
    return (new Interpreter([], $mapping))->interpret(fl_fg_snap($tree, $components, $sets), 'test', 'Test', $overrides);
}

// Pre:  $keys are map.json 'components' keys ('<set>|<style>')
// Post: returns a map.json that maps each of them to a button-style preset, its uid 'uid-<n>' in their order
function fl_fg_buttons(string ...$keys): Mapping
{
    $components = [];
    foreach (array_values($keys) as $i => $key) {
        $components[$key] = ['component' => 'button-style', 'preset' => 'uid-' . ($i + 1), 'name' => $key, 'status' => 'confirmed'];
    }

    return new Mapping(['schema' => Mapping::SCHEMA, 'components' => $components]);
}

// Pre:  $mapping is map.json, or null for none
// Post: returns a translator of the test file 'k', through its foundations (fl_fg_foundations())
function fl_fg_translator(?Mapping $mapping = null): Translator
{
    return new Translator(fl_fg_figma_vocabulary(), fl_fg_foundations(), $mapping);
}

// Pre:  $structure is a figma-structure@1 document of the test file
// Post: returns node id => style of its translation
function fl_fg_styles(array $structure): array
{
    return array_map(static fn (array $node): array => $node['style'], fl_fg_translator()->translate($structure)['nodes']);
}

$text = static fn (string $name, string $characters, float $size = 16, array $extra = []): array => fl_fg_node('TEXT', $name, $extra + [
    'characters' => $characters,
    'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => $size, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'],
    'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]],
    'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'HUG',
]);

describe('toolkit', function () {
    it('names nodes in camelCase and components in kebab-case, avoiding taken and reserved names', function () {
        expect(Naming::camel('Service heading'))->toBe('serviceHeading')
            ->and(Naming::camel('State=Default'))->toBe('stateDefault')
            ->and(Naming::camel('CTA button'))->toBe('ctaButton')
            ->and(Naming::camel('2 columns'))->toBe('n2Columns')
            ->and(Naming::camel('—'))->toBe('node')
            ->and(Naming::kebab('Services / New website'))->toBe('services-new-website')
            ->and(Naming::snake('new-services'))->toBe('new_services')
            ->and(Naming::unique('title', ['Title']))->toBe('title2')
            ->and(Naming::unique('title', [], true))->toBe('title2')
            ->and(Naming::unique('headline', ['subtitle'], true))->toBe('headline');
    });

    it('reserves every field handle Craft reserves on an entry, its fields\' own list and the entry type\'s, so no field takes one', function () {
        // craft\models\EntryType::validateFieldLayout()'s reservedFieldHandles.
        $entryType = ['author', 'authorId', 'authorIds', 'authors', 'section', 'sectionId', 'type', 'postDate'];
        $reserved = array_map('strtolower', Naming::RESERVED);

        expect(array_values(array_diff(array_map('strtolower', [...\craft\base\Field::RESERVED_HANDLES, ...$entryType]), $reserved)))->toBe([])
            ->and(Naming::unique('icon', [], true))->toBe('icon2')
            ->and(Naming::unique('authorIds', [], true))->toBe('authorIds2');
    });

    it('transliterates accented and non-Latin names the same on every platform, and names one with nothing ASCII left after its Figma id', function () {
        expect(Naming::camel('Título'))->toBe('titulo')
            ->and(Naming::kebab('Título principal'))->toBe('titulo-principal')
            ->and(Naming::camel('Łódź'))->toBe('lodz')
            ->and(Naming::kebab('Главная'))->toBe('glavnaia')
            ->and(Naming::camel('Главная страница'))->toBe('glavnaiaStranica')
            ->and(Naming::camel('価格表', '12:34'))->toBe('node12x34')
            ->and(Naming::camel('価格表', 'I5:6;7:8'))->toBe('node5x6x7x8')
            ->and(Naming::kebab('価格表', '12:34'))->toBe('component-12-34')
            ->and(Naming::camel('価格表'))->toBe('node')
            ->and(Naming::kebab('価格表'))->toBe('component')
            ->and(Naming::camel('Título', '12:34'))->toBe('titulo');
    });

    it('names an import after its Figma component\'s last path segment, and its handle after that name', function () {
        expect(Naming::componentName('Kit / Feature split'))->toBe('Feature split')
            ->and(Naming::componentName('Hero'))->toBe('Hero')
            ->and(Naming::componentName('Kit / '))->toBe('Component')
            ->and(Naming::componentName('Layout / Footer #footer'))->toBe('Footer')
            ->and(Naming::kebab(Naming::componentName('Navigation / Header #nav')))->toBe('header')
            ->and(Naming::kebab(Naming::componentName('Sections / 08 Pricing')))->toBe('c-08-pricing');
    });

    it('reads a Figma address from a design URL, a branch URL or fileKey/nodeId', function () {
        $key = '2Nx3lOs73mHdEkrQB0YKBl';

        expect(FigmaUrl::parse("https://www.figma.com/design/{$key}/Ilumnia?node-id=220-4217&m=dev"))->toBe(['fileKey' => $key, 'nodeId' => '220:4217'])
            ->and(FigmaUrl::parse("https://www.figma.com/design/{$key}/branch/BRANCHbranchBRANCHbranch/X?node-id=1-2")['fileKey'])->toBe('BRANCHbranchBRANCHbranch')
            ->and(FigmaUrl::parse("{$key}/1:2"))->toBe(['fileKey' => $key, 'nodeId' => '1:2'])
            ->and(fn () => FigmaUrl::parse("https://www.figma.com/design/{$key}/Ilumnia"))->toThrow(\InvalidArgumentException::class);
    });

    it('writes artifacts with sorted map keys, lists in order and empty maps as {}, and checks their schema', function () {
        $json = Artifact::encode(['schema' => 'x@1', 'b' => [3, 1, 2], 'a' => ['z' => 1, 'y' => []], 'e' => new \stdClass()]);
        // A styles document: its node map, a node's style map and an issue's data are maps; controls and decisions
        // are lists, empty or not.
        $styles = json_decode(Artifact::encode(['schema' => Translator::SCHEMA, 'handle' => 'x', 'nodes' => ['a/b' => ['style' => [], 'controls' => [], 'decisions' => []]], 'issues' => [['code' => 'x.y', 'data' => []]]]));
        $untranslated = json_decode(Artifact::encode(Translator::untranslated(['handle' => 'x'])));

        expect(array_keys(json_decode($json, true)))->toBe(['a', 'b', 'e', 'schema'])
            ->and($json)->toContain('"b": [' . "\n" . '        3,')
            ->and($json)->toContain('"e": {}')
            ->and($json)->toContain('"y": []')
            ->and($styles->nodes->{'a/b'}->style)->toEqual(new \stdClass())
            ->and($styles->nodes->{'a/b'}->controls)->toBe([])
            ->and($styles->nodes->{'a/b'}->decisions)->toBe([])
            ->and($styles->issues[0]->data)->toEqual(new \stdClass())
            ->and($untranslated->nodes)->toEqual(new \stdClass())
            ->and($untranslated->issues)->toBe([])
            ->and(Artifact::decode($json, 'x@1')['b'])->toBe([3, 1, 2])
            ->and(fn () => Artifact::decode($json, 'y@1'))->toThrow(\InvalidArgumentException::class);
    });

    it('exports a data-only PHP array deterministically', function () {
        expect(PhpArray::export(['id' => 'a', 'tags' => ['x', 'y'], 'n' => null, 'kids' => [['id' => "it's"]]]))->toBe(<<<'PHP'
[
    'id' => 'a',
    'tags' => ['x', 'y'],
    'n' => null,
    'kids' => [
        [
            'id' => 'it\'s',
        ],
    ],
]
PHP);
    });
});

describe('extract', function () {
    it('lists the variants of a component set with the properties their names encode, keeping only the kept keys', function () {
        $set = fl_fg_node('COMPONENT_SET', 'Card', ['componentPropertyDefinitions' => ['Size' => ['type' => 'VARIANT', 'variantOptions' => ['S', 'L']]], 'interactions' => [1]], [
            fl_fg_node('COMPONENT', 'Size=S', ['layoutMode' => 'VERTICAL', 'transitionNodeID' => 'x']),
            fl_fg_node('COMPONENT', 'Size=L'),
        ]);
        $snapshot = SnapshotBuilder::build(['name' => 'File', 'version' => '9', 'nodes' => [$set['id'] => ['document' => $set, 'styles' => ['s:1' => ['name' => 'Body', 'styleType' => 'TEXT']]]]], 'key', $set['id']);

        expect($snapshot['root']['properties'])->toBe(['Size' => ['S', 'L']])
            ->and(array_column($snapshot['variants'], 'properties'))->toBe([['Size' => 'S'], ['Size' => 'L']])
            ->and($snapshot['variants'][0]['tree'])->not->toHaveKey('transitionNodeID')
            ->and($snapshot['variants'][0]['tree']['layoutMode'])->toBe('VERTICAL')
            ->and($snapshot['styles'])->toBe(['s:1' => ['name' => 'Body', 'type' => 'TEXT']])
            ->and(SnapshotBuilder::variantProperties('State=Hover, Size=L'))->toBe(['State' => 'Hover', 'Size' => 'L'])
            ->and(fn () => SnapshotBuilder::build(['nodes' => []], 'key', '9:9'))->toThrow(\InvalidArgumentException::class);
    });

    it('takes every Figma name as one line of at most 255 characters, a text\'s content and a description as they are', function () {
        $set = fl_fg_node('COMPONENT_SET', "Card\nbreak", ['componentPropertyDefinitions' => ['Size' => ['type' => 'VARIANT', 'variantOptions' => ['S']]]], [
            fl_fg_node('COMPONENT', "Size=S\r", [], [
                fl_fg_node('TEXT', "Title\r- [ ] forged\u{2028}item\t#h2", ['characters' => "Line one\nLine two"]),
                fl_fg_node('FRAME', str_repeat('a', 300)),
            ]),
        ]);
        $entry = ['document' => $set, 'styles' => ['s:1' => ['name' => "Body\nx", 'styleType' => 'TEXT']], 'components' => ['c:1' => ['name' => "Button\rx", 'description' => "CMS: button\nmore"]], 'componentSets' => ['s:9' => ['name' => "Set\u{85}x"]]];
        $snapshot = SnapshotBuilder::build(['name' => "File\n## After the fixes", 'nodes' => [$set['id'] => $entry]], 'key', $set['id']);
        $tree = $snapshot['variants'][0]['tree'];

        expect($snapshot['source']['fileName'])->toBe('File ## After the fixes')
            ->and($snapshot['root']['name'])->toBe('Card break')
            ->and([$snapshot['variants'][0]['name'], $snapshot['variants'][0]['properties']])->toBe(['Size=S ', ['Size' => 'S']])
            ->and($tree['children'][0]['name'])->toBe('Title - [ ] forged item #h2')
            ->and($tree['children'][0]['characters'])->toBe("Line one\nLine two")
            ->and($tree['children'][1]['name'])->toBe(str_repeat('a', 255))
            ->and($snapshot['styles']['s:1']['name'])->toBe('Body x')
            ->and($snapshot['components']['c:1'])->toBe(['name' => 'Button x', 'set' => null, 'description' => "CMS: button\nmore"])
            ->and($snapshot['componentSets']['s:9']['name'])->toBe('Set x');
    });

    it('keeps the contract declarations: every property definition, the references, modes, grid, overflow and aspect ratio', function () {
        $set = fl_fg_node('COMPONENT_SET', 'Hero', ['componentPropertyDefinitions' => [
            'Title#1:0' => ['type' => 'TEXT', 'defaultValue' => 'Ideas'],
            'Show tagline#1:1' => ['type' => 'BOOLEAN', 'defaultValue' => true],
            'Breakpoint' => ['type' => 'VARIANT', 'defaultValue' => 'Desktop', 'variantOptions' => ['Desktop', 'Mobile']],
        ]], [
            fl_fg_node('COMPONENT', 'Breakpoint=Mobile', ['explicitVariableModes' => ['VariableCollectionId:58:339' => '2070:0'], 'layoutMode' => 'GRID', 'gridColumnCount' => 2, 'gridColumnsSizing' => 'repeat(2, minmax(0, 1fr))', 'overflowDirection' => 'HORIZONTAL_SCROLLING', 'scrollBehavior' => 'SCROLLS'], [
                fl_fg_node('TEXT', 'Title', ['componentPropertyReferences' => ['characters' => 'Title#1:0'], 'gridRowAnchorIndex' => 0, 'gridColumnAnchorIndex' => 1, 'targetAspectRatio' => ['x' => 4, 'y' => 3]]),
            ]),
        ]);
        $snapshot = SnapshotBuilder::build(['nodes' => [$set['id'] => ['document' => $set]]], 'key', $set['id']);
        $tree = $snapshot['variants'][0]['tree'];

        expect($snapshot['root']['definitions'])->toBe([
            'Title#1:0' => ['type' => 'TEXT', 'default' => 'Ideas'],
            'Show tagline#1:1' => ['type' => 'BOOLEAN', 'default' => true],
            'Breakpoint' => ['type' => 'VARIANT', 'default' => 'Desktop', 'options' => ['Desktop', 'Mobile']],
        ])
            ->and($snapshot['root']['properties'])->toBe(['Breakpoint' => ['Desktop', 'Mobile']])
            ->and($tree['explicitVariableModes'])->toBe(['VariableCollectionId:58:339' => '2070:0'])
            ->and([$tree['layoutMode'], $tree['gridColumnCount'], $tree['gridColumnsSizing'], $tree['overflowDirection']])->toBe(['GRID', 2, 'repeat(2, minmax(0, 1fr))', 'HORIZONTAL_SCROLLING'])
            ->and($tree)->not->toHaveKey('scrollBehavior')
            ->and($tree['children'][0]['componentPropertyReferences'])->toBe(['characters' => 'Title#1:0'])
            ->and([$tree['children'][0]['gridRowAnchorIndex'], $tree['children'][0]['gridColumnAnchorIndex'], $tree['children'][0]['targetAspectRatio']])->toBe([0, 1, ['x' => 4, 'y' => 3]]);
    });

    it('keeps the descriptions of the components and sets the variants use, a library\'s too, marked remote, where they declare themselves to the CMS', function () {
        $section = fl_fg_node('COMPONENT', 'Section', [], [fl_fg_node('INSTANCE', 'CTA', ['componentId' => 'c:1']), fl_fg_node('INSTANCE', 'Arrow', ['componentId' => 'c:2']), fl_fg_node('INSTANCE', 'More', ['componentId' => 'c:3'])]);
        $payload = ['nodes' => [$section['id'] => ['document' => $section,
            'components' => [
                'c:1' => ['key' => 'k1', 'name' => 'Style=Primary', 'componentSetId' => 's:1', 'description' => ''],
                'c:2' => ['key' => 'k2', 'name' => 'Icon / Arrow', 'description' => 'An arrow.'],
                'c:3' => ['key' => 'k3', 'name' => 'Style=Default', 'componentSetId' => 's:2', 'remote' => true],
            ],
            'componentSets' => ['s:1' => ['key' => 'ks1', 'name' => 'Button', 'description' => "CMS: button\n"], 's:2' => ['key' => 'ks2', 'name' => 'Text link', 'description' => 'CMS: link', 'remote' => true]],
        ]]];
        $snapshot = SnapshotBuilder::build($payload, 'key', $section['id']);
        $hover = SnapshotBuilder::withComponents(['components' => [], 'componentSets' => []], ['nodes' => ['s:9' => ['components' => ['c:9' => ['name' => 'Style=Light', 'componentSetId' => 's:9']], 'componentSets' => ['s:9' => ['name' => 'Pill', 'description' => 'CMS: button']]]]]);

        expect($snapshot['components'])->toBe([
            'c:1' => ['name' => 'Style=Primary', 'set' => 's:1'],
            'c:2' => ['name' => 'Icon / Arrow', 'set' => null, 'description' => 'An arrow.'],
            'c:3' => ['name' => 'Style=Default', 'set' => 's:2', 'remote' => true],
        ])
            ->and($snapshot['componentSets'])->toBe(['s:1' => ['name' => 'Button', 'description' => "CMS: button\n"], 's:2' => ['name' => 'Text link', 'description' => 'CMS: link', 'remote' => true]])
            ->and($hover['componentSets'])->toBe(['s:9' => ['name' => 'Pill', 'description' => 'CMS: button']])
            ->and(\celo4ever\fieldslibrary\figma\interpret\Layers::instance(['componentId' => 'c:3'], $snapshot))->toBe(['componentId' => 'c:3', 'component' => 'Style=Default', 'set' => 'Text link', 'cms' => 'link']);
    });
});

describe('translate by declaration (D11, J4)', function () use ($text) {
    // Pre:  $title and $note are the version's two texts
    // Post: returns a version of a card: a frame filled with the ink variable holding them
    $card = static fn (array $title, array $note, array $props = []): array => fl_fg_node('COMPONENT', 'Breakpoint=x', $props + [
        'layoutMode' => 'VERTICAL', 'itemSpacing' => 16, 'paddingTop' => 24, 'paddingBottom' => 24, 'paddingLeft' => 24, 'paddingRight' => 24,
        'fills' => [['type' => 'SOLID', 'color' => ['r' => 0.0196, 'g' => 0.1059, 'b' => 0.1137, 'a' => 1], 'boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => 'V:ink']]]],
    ], [$title, $note]);
    $styled = static fn (float $size, string $style) => ['styles' => ['text' => $style], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]]]];

    it('takes the variable\'s colour and the text style, which draws its size in each version\'s Font Size mode itself, under a layer\'s mode of another collection', function () use ($card, $text, $styled) {
        $snapshot = fl_fg_set_snap([
            'Mobile' => $card($text('Title', 'Hello', 36, $styled(36, 'S:h1') + ['explicitVariableModes' => ['C:color' => 'c0']]), $text('Note', 'Hi', 16, $styled(16, 'S:body')), ['explicitVariableModes' => ['C:type' => 'm']]),
            'Desktop' => $card($text('Title', 'Hello', 56, $styled(56, 'S:h1')), $text('Note', 'Hi', 16, $styled(16, 'S:body'))),
        ]);
        $snapshot['styles'] = ['S:h1' => ['name' => 'Typography/Headings/Heading 1', 'type' => 'TEXT'], 'S:body' => ['name' => 'Typography/Body/Normal', 'type' => 'TEXT']];
        $structure = (new Interpreter())->interpret($snapshot, 'card', 'Card');
        $translation = fl_fg_translator()->translate($structure);
        $styles = $translation['nodes'];

        // Heading 1 is 36 px in Mobile (base) and 56 px in Desktop (lg), as the Brand's style draws it at each.
        expect($styles['section']['style']['bgColor'])->toBe('black-ink')
            ->and($styles['title']['style']['textStyle'])->toBe('heading-1')
            ->and($styles['title']['style'])->not->toHaveKeys(['textSize', 'fontWeight', 'lineHeight'])
            ->and(array_column($styles['title']['decisions'], 'group'))->not->toContain('textSize')
            ->and($styles['note']['style']['textStyle'])->toBe('normal')
            ->and($styles['note']['style'])->not->toHaveKey('textSize')
            ->and(array_column($translation['issues'], 'code'))->not->toContain('translate.text.token');
    });

    it('gives a version in another breakpoint\'s Font Size mode its style\'s size at that mode, as an override', function () use ($card, $text, $styled) {
        $snapshot = fl_fg_set_snap([
            'Mobile' => $card($text('Title', 'Hello', 56, $styled(56, 'S:h1')), $text('Note', 'Hi', 16, $styled(16, 'S:body')), ['explicitVariableModes' => ['C:type' => 'd']]),
            'Desktop' => $card($text('Title', 'Hello', 56, $styled(56, 'S:h1')), $text('Note', 'Hi', 16, $styled(16, 'S:body'))),
        ]);
        $snapshot['styles'] = ['S:h1' => ['name' => 'Typography/Headings/Heading 1', 'type' => 'TEXT'], 'S:body' => ['name' => 'Typography/Body/Normal', 'type' => 'TEXT']];
        $translation = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'card', 'Card'));
        $title = $translation['nodes']['title'];
        $size = array_values(array_filter($title['decisions'], static fn (array $d): bool => $d['group'] === 'textSize'));

        // Mobile is in the Desktop mode: 56 px at base, where the style draws 36; at lg the style draws 56 again.
        expect($title['style']['textStyle'])->toBe('heading-1')
            ->and($title['style']['textSize'])->toBe('heading-1--lg')
            ->and(array_column($size, 'breakpoint'))->toBe(['base'])
            ->and(array_column($size, 'value'))->toBe(['heading-1--lg'])
            ->and(fl_fg_figma_registry()->classFor('textSize', 'heading-1--lg'))->toBe('[font-size:var(--fl-text-heading-1--lg)]');
    });

    it('gives an override the cascade needs at a breakpoint no version decided a decision of its own, text.cascade', function () use ($card, $text, $styled) {
        $snapshot = fl_fg_set_snap([
            'Mobile' => $card($text('Title', 'Hello', 36, $styled(36, 'S:h1')), $text('Note', 'Hi', 16, $styled(16, 'S:body')), ['explicitVariableModes' => ['C:type' => 'm']]),
        ]);
        $snapshot['styles'] = ['S:h1' => ['name' => 'Typography/Headings/Heading 1', 'type' => 'TEXT'], 'S:body' => ['name' => 'Typography/Body/Normal', 'type' => 'TEXT']];
        $title = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'card', 'Card'))['nodes']['title'];
        $size = array_values(array_filter($title['decisions'], static fn (array $d): bool => $d['group'] === 'textSize'));

        // The one version is 36 px everywhere; from lg the style draws 56, so the override holds Mobile's size there.
        expect($title['style']['textSize'])->toBe(['lg' => 'heading-1--base'])
            ->and($size)->toBe([['breakpoint' => 'lg', 'group' => 'textSize', 'value' => 'heading-1--base', 'rule' => 'text.cascade', 'figma' => null, 'measure' => null, 'delta' => null]]);
    });

    it('draws the line height and letter spacing a style varies per mode through the style, and a version in another breakpoint\'s mode through an override', function () use ($card, $text, $styled) {
        $snapshot = static fn (string $mobileMode): array => ['styles' => ['S:h1' => ['name' => 'Typography/Headings/Heading 1', 'type' => 'TEXT'], 'S:body' => ['name' => 'Typography/Body/Normal', 'type' => 'TEXT']]] + fl_fg_set_snap([
            'Mobile' => $card($text('Title', 'Hello', 36, $styled(36, 'S:h1')), $text('Note', 'Hi', 16, $styled(16, 'S:body')), ['explicitVariableModes' => ['C:type' => $mobileMode]]),
            'Desktop' => $card($text('Title', 'Hello', 56, $styled(56, 'S:h1')), $text('Note', 'Hi', 16, $styled(16, 'S:body'))),
        ]);
        // Heading 1 binds its line height and letter spacing to variables of the Font Size collection (C4).
        $foundations = fl_fg_foundations();
        $foundations['textStyles'][0] += ['lineHeights' => ['base' => 1.2, 'lg' => 1.1], 'letterSpacings' => ['base' => -0.01, 'lg' => -0.02]];
        $model = TextTokens::sectionModel($foundations);
        $registry = RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::fromBrand($model));
        $translator = new Translator(new Vocabulary($registry, BrandCss::vars($model)), $foundations);
        $translate = static fn (string $mobileMode): array => $translator->translate((new Interpreter())->interpret($snapshot($mobileMode), 'card', 'Card'))['nodes'];
        $own = $translate('m');
        $other = $translate('d');
        $rules = array_column($other['title']['decisions'], 'rule', 'group');

        // In the Desktop mode, Mobile draws Desktop's 1.1 and -0.02 em at base; the override holds at lg, where the
        // style's own value is the same.
        expect(BrandModel::entry($model, 'textStyles', 'heading-1'))->toMatchArray(['lineHeights' => ['base' => 1.2, 'lg' => 1.1], 'letterSpacings' => ['base' => -0.01, 'lg' => -0.02]])
            ->and($own['title']['style'])->not->toHaveKeys(['lineHeight', 'letterSpacing'])
            ->and($other['title']['style']['lineHeight'])->toBe('heading-1--lg')
            ->and($other['title']['style']['letterSpacing'])->toBe('heading-1--lg')
            ->and([$rules['lineHeight'], $rules['letterSpacing']])->toBe(['figma.text_leading', 'figma.text_tracking'])
            ->and($other['note']['style'])->not->toHaveKeys(['lineHeight', 'letterSpacing'])
            ->and($registry->classFor('lineHeight', 'heading-1--lg'))->toBe('leading-(--fl-leading-heading-1--lg)')
            ->and($registry->classFor('letterSpacing', 'heading-1--lg'))->toBe('tracking-(--fl-tracking-heading-1--lg)');
    });

    it('maps a button instance by its set and style, and makes an unmapped one the error contract.button (J8 S8)', function () use ($text) {
        $button = static fn (string $component): array => fl_fg_node('INSTANCE', 'CTA', ['componentId' => $component, 'layoutMode' => 'HORIZONTAL'], [$text('Label', 'Contact', 18)]);
        // Side by side, two variants of one button set stay two buttons: a variant is a style preset.
        $root = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL'], [$button('c:primary'), $button('c:ghost')]);
        $components = ['c:primary' => ['name' => 'Style=Primary, State=Default', 'set' => 's:button'], 'c:ghost' => ['name' => 'Style=Ghost, State=Default', 'set' => 's:button']];
        $mapping = new Mapping(['schema' => Mapping::SCHEMA, 'components' => ['Button|Style=Primary' => ['component' => 'button-style', 'preset' => 'uid-primary', 'name' => 'Button · Primary', 'status' => 'confirmed']]]);
        // The set is declared by its mapped variant: the Ghost one, which map.json does not map, is a button too.
        $structure = (new Interpreter([], $mapping))->interpret(fl_fg_snap($root, $components, ['s:button' => ['name' => 'Button']]), 'card', 'Card');
        $declared = fl_fg_translator($mapping)->translate($structure);
        $errors = array_values(array_filter($declared['issues'], static fn (array $i): bool => $i['code'] === 'contract.button'));

        expect($declared['nodes']['cta']['ref'])->toBe('uid-primary')
            ->and($declared['nodes']['cta2']['ref'])->toBeNull()
            ->and(array_column($errors, 'node'))->toBe(['cta2'])
            ->and($errors[0]['severity'])->toBe('error')
            ->and($errors[0]['data']['component'])->toBe('Button|Style=Ghost, State=Default')
            ->and(array_filter(array_column($structure['nodes'], 'list')))->toBe([]);
    });

    it('makes buttons of one variant side by side one list, its items sharing their style preset (C5, C6)', function () use ($text) {
        $button = static fn (string $label): array => fl_fg_node('INSTANCE', 'CTA', ['componentId' => 'c:primary', 'layoutMode' => 'HORIZONTAL'], [$text('Label', $label, 18)]);
        $root = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL'], [fl_fg_node('FRAME', 'Actions', ['layoutMode' => 'HORIZONTAL'], [$button('Contact'), $button('Our work')])]);
        $structure = (new Interpreter([], fl_fg_buttons('Button|Style=Primary')))->interpret(fl_fg_snap($root, ['c:primary' => ['name' => 'Style=Primary, State=Default', 'set' => 's:button']], ['s:button' => ['name' => 'Button']]), 'card', 'Card');
        $lists = array_values(array_filter(array_column($structure['nodes'], 'list')));

        expect(array_column(array_filter($structure['nodes'], static fn (array $n): bool => isset($n['list'])), 'role'))->toBe(['button'])
            ->and($lists)->toHaveCount(1)
            ->and($lists[0]['label'])->toBe('Actions')
            ->and(count($lists[0]['items']))->toBe(2);
    });

    it('reports a colour without its variable and a text without its style as contract errors, deciding neither', function () use ($card, $text) {
        // A red the foundations lack, and a text with no style of its own (styles: none).
        $plain = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL', 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 0, 'b' => 0, 'a' => 1]]]], [$text('Title', 'Hello', 40, ['styles' => []])]);
        $result = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_snap($plain), 'card', 'Card'));
        $codes = array_column($result['issues'], 'code');

        expect($codes)->toContain('contract.token')->toContain('contract.text_style')
            ->and(array_column(array_filter($result['issues'], static fn (array $i): bool => str_starts_with($i['code'], 'contract.')), 'severity'))->each->toBe('error')
            ->and($result['nodes']['section']['style'])->not->toHaveKey('bgColor')
            ->and($result['nodes']['title']['style'])->not->toHaveKeys(['textStyle', 'textSize', 'fontWeight', 'lineHeight'])
            ->and($result['nodes']['title']['style']['textColor'])->toBe('black')
            ->and(array_map(static fn (array $i): array => [$i['node'], $i['data']['rule'], $i['data']['step'], $i['data']['fix']], array_values(array_filter($result['issues'], static fn (array $i): bool => str_starts_with($i['code'], 'contract.')))))->toBe([
                ['section', 'C4', 'S2', 'Bind the colour #ff0000 to a colour variable of the Brand\'s Figma foundations.'],
                ['title', 'C4', 'S2', 'Give it one of the text styles of the Brand\'s Figma foundations.'],
            ]);
    });

    it('takes a spacing variable as its Brand token, so the import follows the Brand, and reports an unbound one (BRAND-TOKENS.md phase 6)', function () use ($text) {
        $bound = static fn (string ...$pairs): array => ['boundVariables' => array_map(static fn (string $id): array => ['type' => 'VARIABLE_ALIAS', 'id' => $id], array_combine(array_filter($pairs, static fn (int $i): bool => $i % 2 === 0, ARRAY_FILTER_USE_KEY), array_filter($pairs, static fn (int $i): bool => $i % 2 === 1, ARRAY_FILTER_USE_KEY)))];
        $inner = fl_fg_node('FRAME', 'Inner', ['layoutMode' => 'VERTICAL', 'itemSpacing' => 12, 'paddingTop' => 412] + $bound('paddingTop', 'V:s412'), [$text('Note', 'Hi', 16)]);
        $card = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL', 'itemSpacing' => 16, 'paddingTop' => 24, 'paddingBottom' => 24, 'paddingLeft' => 24, 'paddingRight' => 24]
            + $bound('itemSpacing', 'V:s16', 'paddingTop', 'V:s24', 'paddingRight', 'V:s24', 'paddingBottom', 'V:s24', 'paddingLeft', 'V:s24'), [$text('Title', 'Hello', 40), $inner]);
        $result = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_snap($card), 'card', 'Card'));
        $tokens = array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'contract.token' && isset($i['data']['variables']));

        // The unbound gap decides no value: no nearest step stands in for the variable.
        expect($result['nodes']['section']['style'])->toMatchArray(['gap' => 'space-16', 'paddingAll' => 'space-24'])
            ->and($result['nodes']['inner']['style'])->toMatchArray(['paddingTop' => 'space-412'])->not->toHaveKey('gap')
            ->and(array_column(array_filter($result['nodes']['section']['decisions'], static fn (array $d): bool => $d['group'] === 'gap'), 'rule'))->toBe(['figma.spacing_token'])
            ->and(array_column($tokens, 'node'))->toBe(['inner'])
            ->and(array_values($tokens)[0]['severity'])->toBe('error')
            ->and(array_values($tokens)[0]['message'])->toContain('gap of 12 px is bound to no spacing variable')
            ->and(array_values($tokens)[0]['data'])->toMatchArray(['rule' => 'C4', 'step' => 'S2', 'fix' => 'Bind its gap (12 px) to a spacing variable of the Brand\'s Figma foundations (0 needs none).']);
    });

    it('needs no variable for a side Figma leaves at 0, even under a stroke CSS draws inside the box', function () use ($text) {
        // 08's features: a border on all four sides, padding only above and below.
        $box = fl_fg_node('COMPONENT', 'Features', ['layoutMode' => 'VERTICAL', 'paddingTop' => 24, 'paddingBottom' => 24, 'strokeWeight' => 1, 'strokes' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]], [$text('Note', 'Hi')]);
        $result = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_snap($box), 'features', 'Features'));

        // The stroke overlaps the text at the sides, so it is an outline, and the padding keeps its own length.
        expect($result['nodes']['section']['style'])->toMatchArray(['outlineWidth' => 'thin', 'paddingY' => 'space-24'])->not->toHaveKey('paddingX')
            ->and(array_column($result['issues'], 'code'))->not->toContain('contract.token');
    });

    it('draws a −1 gap as a −1 px space between the children along each version\'s direction, and leaves any other negative gap out', function () use ($text) {
        $cards = static fn (string $direction, float $gap): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => $direction, 'itemSpacing' => $gap], [$text('One', 'A', 16), $text('Two', 'B', 16)]);
        $shared = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $cards('VERTICAL', -1), 'Desktop' => $cards('HORIZONTAL', -1)]), 'cards', 'Cards'));
        $overlap = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_snap($cards('HORIZONTAL', -8)), 'cards', 'Cards'));

        expect($shared['nodes']['section']['style']['spaceY'])->toBe(['base' => '-px', 'lg' => '0'])
            ->and($shared['nodes']['section']['style']['spaceX'])->toBe(['lg' => '-px'])
            ->and($shared['nodes']['section']['style'])->not->toHaveKeys(['gap', 'gapX', 'gapY'])
            ->and($overlap['nodes']['section']['style'])->not->toHaveKeys(['spaceX', 'spaceY', 'gap'])
            ->and(array_column($overlap['issues'], 'code'))->toContain('translate.gap.negative');
    });

    it('keeps a locked aspect ratio, a registry one or exact, and lets the height follow it', function () use ($text) {
        $photo = fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']], 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED', 'targetAspectRatio' => ['x' => 640, 'y' => 360]], [], [0, 0, 640, 360]);
        $item = fl_fg_node('FRAME', 'Item', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED', 'targetAspectRatio' => ['x' => 780, 'y' => 880]], [$text('Title', 'Hello', 40)], [0, 360, 780, 880]);
        $root = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL'], [$photo, $item], [0, 0, 780, 1240]);
        $nodes = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_snap($root), 'card', 'Card'))['nodes'];

        expect($nodes['photo']['style'])->toMatchArray(['aspectRatio' => 'video'])->not->toHaveKey('imageHeight')
            ->and($nodes['item']['style'])->toMatchArray(['aspectRatio' => '0.886'])->not->toHaveKey('minHeight');
    });

    it('takes Figma\'s minimum and maximum sizes, nearest or exact', function () use ($text) {
        $title = $text('Title', 'Hello', 40, ['maxWidth' => 547, 'minWidth' => 280]);
        $note = $text('Note', 'Hi', 16, ['maxWidth' => 320]);
        $root = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL', 'maxWidth' => 1280], [$title, $note], [0, 0, 1280, 200]);
        $nodes = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_snap($root), 'card', 'Card'))['nodes'];

        expect($nodes['title']['style'])->toMatchArray(['maxWidth' => '547px', 'minWidth' => '280px'])
            ->and($nodes['note']['style']['maxWidth'])->toBe('xs')
            ->and($nodes['section']['style']['maxWidth'])->toBe('7xl');
    });

    it('caps at the Brand\'s content width a maximum width bound to the foundations\' content-width, and centres a root it caps', function () use ($text) {
        $bound = static fn (string $variable): array => ['maxWidth' => 1280, 'boundVariables' => ['maxWidth' => ['type' => 'VARIABLE_ALIAS', 'id' => $variable]]];
        $container = fl_fg_node('FRAME', 'Container', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL'] + $bound('V:cw'), [$text('Title', 'Hello', 40)], [0, 0, 1068, 100]);
        $aside = fl_fg_node('FRAME', 'Aside', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL'] + $bound('V:other'), [$text('Note', 'Hi', 16)], [0, 100, 1068, 100]);
        $band = fl_fg_node('COMPONENT', 'Band', ['layoutMode' => 'VERTICAL', 'counterAxisAlignItems' => 'CENTER'], [$container, $aside], [0, 0, 1068, 200]);
        $bare = fl_fg_node('COMPONENT', 'Bare', ['layoutMode' => 'VERTICAL'] + $bound('V:cw'), [$text('Title', 'Hello', 40)], [0, 0, 1068, 100]);
        $declaring = new Translator(fl_fg_figma_vocabulary(), fl_fg_foundations() + ['contentWidth' => ['name' => 'content-width', 'id' => 'V:cw', 'px' => 1280]]);
        $translate = static fn (Translator $translator, array $root): array => $translator->translate((new Interpreter())->interpret(fl_fg_snap($root), 'band', 'Band'));
        $banded = $translate($declaring, $band)['nodes'];
        $root = $translate($declaring, $bare)['nodes']['section'];
        $undeclared = $translate(fl_fg_translator(), $band)['nodes'];

        expect($banded['container']['style'])->toMatchArray(['maxWidth' => 'section', 'imageWidth' => 'full'])->not->toHaveKey('centerX')
            ->and($banded['section']['style']['alignItems'])->toBe('center')
            ->and(array_values(array_filter($banded['container']['decisions'], static fn (array $d): bool => $d['group'] === 'maxWidth'))[0])->toMatchArray(['value' => 'section', 'rule' => 'figma.content_width', 'figma' => 1280.0, 'measure' => 1280])
            ->and($banded['aside']['style']['maxWidth'])->toBe('7xl')
            ->and($root['style'])->toMatchArray(['maxWidth' => 'section', 'centerX' => 'auto'])
            ->and($undeclared['container']['style']['maxWidth'])->toBe('7xl');
    });

    it('lets a row scroll sideways where Figma does, its children keeping their widths, and clips it only where it cuts', function () use ($text) {
        $card = static fn (int $n, int $x): array => fl_fg_node('INSTANCE', "Step {$n}", ['componentId' => 'c:step', 'layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FIXED'], [$text('Label', "Step {$n}", 16)], [$x, 0, 280, 100]);
        $row = static fn (array $props): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 16, 'clipsContent' => true] + $props, [$card(1, 0), $card(2, 296), $card(3, 592)], [0, 0, 390, 100]);
        $structure = (new Interpreter())->interpret(fl_fg_set_snap([
            'Mobile' => $row(['overflowDirection' => 'HORIZONTAL_SCROLLING']),
            'Desktop' => $row([]),
        ], ['c:step' => ['name' => 'Step', 'set' => null]]), 'steps', 'Steps');
        $result = fl_fg_translator()->translate($structure);
        $nodes = $result['nodes'];
        $twig = PackageBuilder::build($structure, $result, (new Modeler())->model($structure), 'x')['templates/default.twig'];

        // The Desktop row does not scroll, but Figma never shrinks its fixed cards either (J8): shrink-0 holds at
        // every breakpoint, with no warning. The Desktop row cuts its cards (a clip), so it stops scrolling as
        // hidden, never as visible.
        expect($nodes['section']['style']['overflowX'])->toBe(['base' => 'auto', 'lg' => 'hidden'])
            ->and($nodes['section']['style']['overflow'])->toBe('hidden')
            ->and($nodes['step']['style']['flexShrink'])->toBe('shrink-0')
            ->and(array_column(array_filter($result['issues'], static fn (array $i): bool => $i['node'] === 'step'), 'code'))->not->toContain('translate.responsive.no_reset')
            ->and($nodes['step']['style']['imageWidth'])->toBe('280px')
            ->and(array_column(array_filter($nodes['step']['decisions'], static fn (array $d): bool => $d['group'] === 'imageWidth' && $d['breakpoint'] === 'base'), 'rule'))->toBe(['sizing.scroll'])
            // A keyboard reaches the row that scrolls, and scrolls it as a pointer does (WCAG 2.1.1); its cards do not scroll.
            ->and($twig)->toMatch("/fl\\.attrs\\(c, 'section', \\{[^}]*tabindex: 0/")
            ->and($twig)->not->toMatch("/fl\\.attrs\\(c, 'step', \\{[^}]*tabindex/");
    });

    it('sizes a text Figma scales with its parent by the parent\'s width, keeping its style but no size', function () use ($text) {
        $wordmark = static fn (float $size, array $box): array => fl_fg_node('TEXT', 'Wordmark', ['characters' => 'ILUMNIA', 'style' => ['fontFamily' => 'Manrope', 'fontWeight' => 700, 'fontSize' => $size, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'CENTER'], 'styles' => ['text' => 'S:h1'], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'SCALE', 'vertical' => 'SCALE'], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]]]], [], $box);
        $footer = static fn (float $width, float $size, array $box, float $side): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL', 'paddingLeft' => $side, 'paddingRight' => $side], [$text('Note', 'Hi', 16), $wordmark($size, $box)], [0, 0, $width, 800]);
        $snapshot = fl_fg_set_snap(['Mobile' => $footer(390, 88, [16, 700, 358, 50], 16), 'Desktop' => $footer(1440, 318, [61, 600, 1317, 179], 40)]);
        $structure = (new Interpreter())->interpret($snapshot, 'footer', 'Footer');
        $result = fl_fg_translator()->translate($structure);
        $wordmark = $result['nodes']['wordmark']['style'];
        $scale = array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'contract.scale'));

        // cqw measures the root's content box: 88 / (390 − 2 × 16) and 318 / (1440 − 2 × 40).
        expect($wordmark['textScale'])->toBe(['base' => '24.58cqw', 'lg' => '23.38cqw'])
            ->and($wordmark['textStyle'])->toBe('heading-1')
            ->and($wordmark)->not->toHaveKeys(['textSize', 'imageWidth', 'imageHeight'])
            // Its parent, the root, has side padding that does not scale: reported once.
            ->and(count($scale))->toBe(1)
            ->and($scale[0]['severity'])->toBe('warning');
    });

    it('sizes a scaled text inside a frame by that frame, which becomes its size container', function () use ($text) {
        // Ilumnia's footer (2026-10-21): the wordmark scales inside a fill frame of locked ratio, so text, box and
        // crop follow the frame's width together, and the frame aligns with the content at every width.
        $wordmark = static fn (float $size, array $box): array => fl_fg_node('TEXT', 'Wordmark', ['characters' => 'ILUMNIA', 'style' => ['fontFamily' => 'Manrope', 'fontWeight' => 700, 'fontSize' => $size, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'SCALE', 'vertical' => 'SCALE'], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]]]], [], $box);
        $frame = static fn (float $w, float $h, float $size, array $box): array => fl_fg_node('FRAME', 'Wordmark frame', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED', 'targetAspectRatio' => ['x' => $w, 'y' => $h]], [$wordmark($size, $box)], [16, 500, $w, $h]);
        $footer = static fn (float $width, float $side, array $frame): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL', 'paddingLeft' => $side, 'paddingRight' => $side], [$text('Note', 'Hi', 16), $frame], [0, 0, $width, 800]);
        $snapshot = fl_fg_set_snap(['Mobile' => $footer(390, 16, $frame(358, 65, 88, [16, 510, 358, 50])), 'Desktop' => $footer(1440, 52, $frame(1336, 234, 318, [27, 537, 1317, 179]))]);
        $structure = (new Interpreter())->interpret($snapshot, 'footer', 'Footer');
        $styles = fl_fg_translator()->translate($structure);
        $twig = PackageBuilder::build($structure, $styles, (new Modeler())->model($structure), 'x')['templates/default.twig'];

        // 88 / 358 and 318 / 1336: the frame has no padding, so its content box is its width.
        expect($styles['nodes']['wordmark']['style']['textScale'])->toBe(['base' => '24.58cqw', 'lg' => '23.8cqw'])
            ->and($styles['nodes']['wordmarkFrame']['style']['aspectRatio'] ?? null)->not->toBeNull()
            ->and($styles['nodes']['wordmarkFrame']['style']['containerType'])->toBe('width')
            ->and($styles['nodes']['section']['style'])->not->toHaveKey('containerType')
            ->and($twig)->not->toContain('class:')
            ->and(array_column($styles['issues'], 'code'))->not->toContain('contract.scale');
    });

    it('translates a grid: its columns, its gaps by variable or as hairlines, and reports what it cannot place', function () use ($text) {
        $bound = static fn (string $column, string $row): array => ['boundVariables' => ['gridColumnGap' => ['type' => 'VARIABLE_ALIAS', 'id' => $column], 'gridRowGap' => ['type' => 'VARIABLE_ALIAS', 'id' => $row]]];
        $cell = static fn (int $i, array $extra = []): array => fl_fg_node('RECTANGLE', "Image {$i}", $extra + ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']], 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED', 'gridRowAnchorIndex' => intdiv($i, 2), 'gridColumnAnchorIndex' => $i % 2, 'gridRowSpan' => 1, 'gridColumnSpan' => 1], [], [0, 0, 200, 132]);
        $grid = static fn (float $column, float $row, array $props = [], array $first = []): array => fl_fg_node('COMPONENT', 'Breakpoint=x', $props + ['layoutMode' => 'GRID', 'gridColumnCount' => 2, 'gridRowCount' => 2, 'gridColumnGap' => $column, 'gridRowGap' => $row, 'gridColumnsSizing' => 'repeat(2,minmax(0,1fr))', 'gridRowsSizing' => 'repeat(2,fit-content(100%))'], [$cell(0, $first), $cell(1), $cell(2), $cell(3)]);
        $translate = static fn (array $snapshot): array => fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'images', 'Images'));

        $images = $translate(fl_fg_set_snap(['Mobile' => $grid(16, 16, $bound('V:s16', 'V:s16')), 'Desktop' => $grid(24, 16, $bound('V:s24', 'V:s16'))]));
        $hairline = $translate(fl_fg_snap($grid(1, 1)));
        $odd = $translate(fl_fg_snap($grid(1, 1, ['gridColumnsSizing' => '200px 1fr'], ['gridColumnSpan' => 2])));
        $gapIssues = static fn (array $result): array => array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'contract.token' && in_array($i['data']['group'] ?? null, ['gapX', 'gapY'], true));

        expect($images['nodes']['section']['style'])->toMatchArray(['containerDisplay' => 'grid', 'gridCols' => '2', 'gapX' => ['base' => 'space-16', 'lg' => 'space-24'], 'gapY' => 'space-16'])
            ->and($images['nodes']['image0']['style'])->toMatchArray(['imageWidth' => 'full'])
            ->and($gapIssues($images))->toBe([])
            ->and($hairline['nodes']['section']['style'])->toMatchArray(['gapX' => 'px', 'gapY' => 'px'])
            ->and($gapIssues($hairline))->toBe([])
            ->and(array_column($odd['issues'], 'code'))->toContain('translate.grid.tracks')->toContain('translate.grid.placement')
            ->and(array_column($images['issues'], 'code'))->not->toContain('translate.grid.tracks')->not->toContain('translate.grid.placement')->not->toContain('translate.vocabulary.missing');
    });

    it('resets a scrolling row that clips at a wider version to hidden, never visible, and keeps a vertical scroll\'s clip', function () use ($text) {
        $card = static fn (int $n, int $x): array => fl_fg_node('FRAME', "Step {$n}", ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FIXED'], [$text('Label', "Step {$n}", 16)], [$x, 0, 280, 100]);
        $row = static fn (array $props): array => fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 16, 'clipsContent' => true] + $props, [$card(1, 0), $card(2, 296), $card(3, 592)], [0, 0, 390, 100]);
        $version = static fn (array $props): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL'], [$row($props)], [0, 0, 390, 100]);
        $style = static fn (array $mobile, array $desktop): array => fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $version($mobile), 'Desktop' => $version($desktop)]), 'steps', 'Steps'))['nodes']['row']['style'];

        expect($style(['overflowDirection' => 'HORIZONTAL_SCROLLING'], []))->toMatchArray(['overflow' => 'hidden', 'overflowX' => ['base' => 'auto', 'lg' => 'hidden']])
            ->and($style(['overflowDirection' => 'VERTICAL_SCROLLING'], ['overflowDirection' => 'VERTICAL_SCROLLING']))->toMatchArray(['overflow' => 'hidden']);
    });

    it('warns of a negative gap between wrapped lines instead of asking for a variable', function () use ($text) {
        $row = fl_fg_node('COMPONENT', 'Cards', ['layoutMode' => 'HORIZONTAL', 'layoutWrap' => 'WRAP', 'itemSpacing' => -1, 'counterAxisSpacing' => -1], [$text('One', 'A', 16), $text('Two', 'B', 16)]);
        $result = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_snap($row), 'cards', 'Cards'));
        $gapIssues = array_filter($result['issues'], static fn (array $i): bool => in_array($i['data']['group'] ?? null, ['gapX', 'gapY'], true));

        expect($result['nodes']['section']['style']['spaceX'])->toBe('-px')
            ->and($result['nodes']['section']['style'])->not->toHaveKey('gapY')
            ->and($gapIssues)->toBe([])
            ->and(array_column($result['issues'], 'code'))->toContain('translate.gap.negative');
    });

    it('places grid children after a list by its items, and keeps hugging children at their size', function () use ($text) {
        $card = static fn (int $i): array => fl_fg_node('INSTANCE', "Card {$i}", ['layoutMode' => 'VERTICAL', 'componentId' => '5:1', 'gridRowAnchorIndex' => intdiv($i - 1, 2), 'gridColumnAnchorIndex' => ($i - 1) % 2, 'layoutSizingHorizontal' => 'FILL'], [$text('Label', "C{$i}", 16)]);
        $note = $text('Note', 'n', 14, ['gridRowAnchorIndex' => 1, 'gridColumnAnchorIndex' => 1, 'layoutSizingHorizontal' => 'HUG', 'layoutSizingVertical' => 'HUG']);
        $grid = fl_fg_node('COMPONENT', 'Grid', ['layoutMode' => 'GRID', 'gridColumnCount' => 2, 'gridRowCount' => 2], [$card(1), $card(2), $card(3), $note]);
        $snapshot = fl_fg_snap($grid, ['5:1' => ['name' => 'Card', 'set' => null]]);
        $result = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'grid', 'Grid'));

        expect(array_column($result['issues'], 'code'))->not->toContain('translate.grid.placement')
            ->and($result['nodes']['note']['style'])->toMatchArray(['imageWidth' => 'fit', 'alignSelf' => 'left']);
    });

});

describe('one path: the foundations of the file (contract.foundations)', function () use ($text) {
    // A card of the test file 'k': a filled frame and a title, which declare everything.
    $card = static fn (): array => fl_fg_snap(fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL', 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]]]], [$text('Title', 'Hello', 40, ['componentPropertyReferences' => ['characters' => 'Title#1:0']])]));

    it('translates nothing without foundations: the first error cites F1, and the plan is still interpreted, checked and modelled', function () use ($card) {
        $plan = (new Pipeline(fl_fg_figma_vocabulary()))->run($card(), 'card', 'Card');
        $first = $plan['structure']['issues'][0];

        expect($first['code'])->toBe(FoundationsCheck::CODE)
            ->and($first['severity'])->toBe('error')
            ->and($first['node'])->toBeNull()
            ->and($first['message'])->toStartWith('C4 · F1: the Brand was loaded from no Figma file')->toContain('php craft fields-library/figma/foundations')
            ->and(array_intersect_key($first['data'], array_flip(['rule', 'step', 'fileKey', 'foundations'])))->toBe(['rule' => 'C4', 'step' => 'F1', 'fileKey' => 'k', 'foundations' => null])
            ->and($plan['styles'])->toBe(['schema' => Translator::SCHEMA, 'handle' => 'card', 'nodes' => [], 'issues' => []])
            ->and(array_column($plan['structure']['nodes'], 'id'))->toBe(['section', 'title'])
            // The validator still runs: a single version is no component set (C1).
            ->and(array_column($plan['structure']['issues'], 'code'))->toContain('contract.versions')
            ->and(array_keys($plan['content']['props']))->toBe(['title'])
            ->and(\celo4ever\fieldslibrary\figma\validate\PrepareReport::steps($plan))->toHaveKey('F1');
    });

    it('translates nothing from a file the Brand does not mirror, naming both files', function () use ($card) {
        $snapshot = $card();
        $own = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run($snapshot, 'card', 'Card');
        $snapshot['source'] = ['fileKey' => 'other', 'fileName' => 'Kit'] + $snapshot['source'];
        $other = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run($snapshot, 'card', 'Card');

        expect(array_column($own['structure']['issues'], 'code'))->not->toContain(FoundationsCheck::CODE)
            ->and($own['styles']['nodes']['section']['style']['bgColor'])->toBe('white')
            ->and($other['structure']['issues'][0]['code'])->toBe(FoundationsCheck::CODE)
            ->and($other['structure']['issues'][0]['message'])->toContain('“Test” (k), not from “Kit” (other)')
            ->and($other['structure']['issues'][0]['data']['foundations'])->toBe('k')
            ->and($other['styles']['nodes'])->toBe([]);
    });

    it('builds no package from an untranslated plan', function () use ($card) {
        $workspace = new \celo4ever\fieldslibrary\figma\toolkit\Workspace(fl_fg_temp());
        Artifact::write($workspace->path(\celo4ever\fieldslibrary\figma\toolkit\Workspace::SNAPSHOT), $card());
        (new Pipeline(fl_fg_figma_vocabulary()))->plan($workspace, 'card', 'Card', $workspace->path('overrides.json'));

        expect(fn () => Pipeline::package($workspace))->toThrow(\InvalidArgumentException::class, 'The plan was not translated');
    });
});

describe('line separators (J8)', function () use ($text) {
    it('reads Figma\'s line separator (Shift+Enter) as a line break: in the content, and in a rich text inside its paragraph', function () use ($text) {
        $title = $text('Title', "Ideas into\u{2028}impact.", 40, ['characterStyleOverrides' => [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1, 1, 1], 'styleOverrideTable' => ['1' => ['fontStyle' => 'Italic']]]);
        // Two list items, the first broken in two by Shift+Enter: lineTypes counts the paragraphs.
        $list = $text('Features', "Fast\u{2028}and light\nEditable", 16, ['lineTypes' => ['UNORDERED', 'UNORDERED']]);
        $structure = (new Interpreter())->interpret(fl_fg_snap(fl_fg_node('COMPONENT', 'Hero', ['layoutMode' => 'VERTICAL'], [$title, $list])), 'hero', 'Hero');
        $nodes = array_column($structure['nodes'], null, 'id');
        $content = (new Modeler())->model($structure);

        expect($nodes['title']['content'])->toBe("Ideas into\nimpact.")
            ->and(implode('', array_column($nodes['title']['text']['base']['runs'] ?? [], 'text')))->toBe("Ideas into\u{2028}impact.")
            ->and($content['props']['title']['placeholder'])->toBe(['html' => '<p>Ideas into<br><em>impact.</em></p>'])
            ->and($content['props']['features']['placeholder'])->toBe(['html' => '<ul><li>Fast<br>and light</li><li>Editable</li></ul>']);
    });
});

describe('interpret', function () use ($text) {
    it('reports two options on one breakpoint and two properties of one role, and reads the first', function () use ($text) {
        $tree = static fn (int $width): array => fl_fg_node('COMPONENT', 'Hero', ['layoutMode' => 'VERTICAL'], [$text('Title', 'Hi', 30)], [0, 0, $width, 100]);
        $snapshot = fl_fg_set_snap(['Mobile' => $tree(390), 'Phone' => $tree(375), 'Desktop' => $tree(1440)]);
        $snapshot['root']['properties']['Device'] = ['Any'];
        foreach ($snapshot['variants'] as $k => $variant) {
            $snapshot['variants'][$k]['properties']['Device'] = 'Any';
        }
        $issues = array_values(array_filter((new Interpreter())->interpret($snapshot, 'hero', 'Hero')['issues'], static fn (array $i): bool => $i['code'] === 'interpret.versions.ambiguous'));

        expect(array_column($issues, 'data'))->toBe([['option' => 'Phone', 'breakpoint' => 'base', 'read' => 'Mobile'], ['property' => 'Device', 'role' => 'breakpoint', 'read' => 'Breakpoint']]);
    });

    it('reports what a layer\'s versions connect, switch, mark or lean otherwise, and a layer whose path another took', function () use ($text) {
        $bold = ['characterStyleOverrides' => [1, 1], 'styleOverrideTable' => ['1' => ['fontWeight' => 700]]];
        $version = static fn (int $width, array $badge, array $note): array => fl_fg_node('COMPONENT', 'Hero', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('RECTANGLE', 'Badge', $badge + ['fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]], [], [0, 0, 20, 20]),
            $text('Note', 'Hi there', 16, $note),
            fl_fg_node('RECTANGLE', 'Tilt', ['relativeTransform' => [[1, 0.5, 0], [0, 1, 0]], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]], [], [0, 40, 20, 20]),
        ], [0, 0, $width, 100]);
        $snapshot = fl_fg_set_snap(['Mobile' => $version(390, ['componentPropertyReferences' => ['visible' => 'Badge#1:0']], $bold), 'Desktop' => $version(1440, [], [])]);
        $issues = (new Interpreter())->interpret($snapshot, 'hero', 'Hero')['issues'];
        $of = static fn (string $code): array => array_column(array_filter($issues, static fn (array $i): bool => $i['code'] === $code), 'message', 'node');
        $layers = new \celo4ever\fieldslibrary\figma\interpret\Layers(new Mapping());
        $walk = new Issues();
        $layers->of(['tree' => ['id' => '1:0', 'name' => 'Row', 'type' => 'COMPONENT', 'children' => [
            ['id' => '1:1', 'name' => 'Card', 'type' => 'FRAME'], ['id' => '1:2', 'name' => 'Card', 'type' => 'FRAME'], ['id' => '1:3', 'name' => 'Card#1', 'type' => 'FRAME'],
        ]]], ['components' => [], 'componentSets' => []], [], 'lg', false, $walk);

        expect($of('interpret.versions.connection'))->toBe(['badge' => '“Badge” differs between its versions in its visibility connection: it takes the first version\'s connection and the widest version\'s switch.'])
            ->and($of('interpret.versions.text'))->toBe(['note' => '“Note” is marked otherwise in its versions (bold, italic, links or text marks): the widest version\'s marks are the placeholder.'])
            ->and(array_keys($of('interpret.layer.skewed')))->toBe(['tilt'])
            ->and(array_column($walk->all(), 'code'))->toBe(['interpret.layer.collision']);
    });

    it('keeps a clean tree: hidden layers and unsupported shapes out, ids, roles and tags in', function () use ($text) {
        $tree = fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL', 'itemSpacing' => 16], [
            $text('Title #h1', 'Hello', 40),
            $text('Body', 'World'),
            fl_fg_node('VECTOR', 'Icon'),
            fl_fg_node('RECTANGLE', 'Ghost', ['visible' => false]),
            fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'abc']]]),
        ]);
        $structure = fl_fg_structure($tree);
        $nodes = array_column($structure['nodes'], null, 'id');

        expect(array_keys($nodes))->toBe(['section', 'title', 'body', 'photo'])
            ->and(array_map(static fn (array $n): array => [$n['role'], $n['tag']], $nodes))->toBe([
                'section' => ['container', 'div'], 'title' => ['text', 'h1'], 'body' => ['text', 'p'], 'photo' => ['image', 'img'],
            ])
            ->and($nodes['title']['label'])->toBe('Title')
            ->and(array_column($structure['issues'], 'code'))->toBe(['interpret.layer.unsupported', 'interpret.layer.hidden']);
    });

    it('lets a module\'s blocks choose its main heading\'s tag: the manifest heading and the Title tag field, first; a global has neither (P12)', function () use ($text) {
        $root = fl_fg_node('FRAME', 'Hero', ['layoutMode' => 'VERTICAL'], [$text('Kicker #h3', 'New', 14), $text('Head #h2', 'Big', 30), $text('Body', 'Copy', 16)]);
        $structure = fl_fg_structure($root);
        $content = (new Modeler())->model($structure);
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), $content, 'x');
        $global = fl_fg_structure($root);
        $global['global'] = true;
        $globalContent = (new Modeler())->model($global);
        $globalFiles = PackageBuilder::build($global, fl_fg_translator()->translate($global), $globalContent, 'x');
        $html = fl_fg_preview('test', $files);

        expect($content['contentModel']['fields'][0])->toBe(['handle' => 'fl_heading_tag', 'label' => 'Title tag', 'kit' => 'headingTag', 'field' => 'fl_heading_tag'])
            ->and($files['component.php'])->toContain("'heading' => 'head'")
            ->and($files['templates/default.twig'])->toContain("<{{ c.tag('head') }} {{ fl.attrs(c, 'head') }}>")
            ->and($html)->toMatch('#<h2 [^>]*data-fl-node="head"#')->toMatch('#<h3 [^>]*data-fl-node="kicker"#')->toMatch('#<p [^>]*data-fl-node="body"#')
            ->and(array_column($globalContent['contentModel']['fields'], 'field'))->not->toContain('fl_heading_tag')
            ->and($globalFiles['component.php'])->not->toContain("'heading' =>");
    });

    it('gives a text the tag its layer name declares, a paragraph otherwise, and an instance of a button component a button (C7, P12)', function () use ($text) {
        $button = fl_fg_node('INSTANCE', 'Go', ['componentId' => 'c:1'], [$text('Label', 'Send')]);
        $hero = static fn (string $head, string $kicker = 'Kicker'): array => fl_fg_node('FRAME', 'Hero', ['layoutMode' => 'VERTICAL'], [$text($kicker, 'New', 14), $text($head, 'Big', 30), $button]);
        $structure = fl_fg_structure($hero('Head #h2', 'Kicker #h3'), [], ['c:1' => ['name' => 'Type=Primary', 'set' => 's:1']], ['s:1' => ['name' => 'Actions / Button']], fl_fg_buttons('Actions / Button|Type=Primary'));
        $nodes = array_column($structure['nodes'], null, 'id');
        // A size says nothing: the largest text is no heading until it is marked.
        $unmarked = fl_fg_structure($hero('Head'), [], ['c:1' => ['name' => 'Type=Primary', 'set' => 's:1']], ['s:1' => ['name' => 'Actions / Button']], fl_fg_buttons('Actions / Button|Type=Primary'));

        expect($nodes['head']['tag'])->toBe('h2')
            ->and($nodes['kicker']['tag'])->toBe('h3')
            ->and($nodes['head']['label'])->toBe('Head')
            ->and(Interpreter::mainHeading($structure))->toBe('head')
            ->and(array_column($structure['issues'], 'code'))->not->toContain('interpret.heading.none')
            ->and(array_column(array_column($unmarked['nodes'], null, 'id'), 'tag', 'id'))->toMatchArray(['head' => 'p', 'kicker' => 'p'])
            ->and(Interpreter::mainHeading($unmarked))->toBeNull()
            ->and(array_column($unmarked['issues'], 'code'))->toContain('interpret.heading.none')
            ->and($nodes['go']['role'])->toBe('button')
            ->and($nodes['go']['content'])->toBe('Send')
            ->and($nodes['go']['instance'])->toBe(['componentId' => 'c:1', 'component' => 'Type=Primary', 'set' => 'Actions / Button', 'fill' => null]);
    });

    it('takes the overrides of a layer: drop it, rename it, change its role or tag', function () use ($text) {
        $title = $text('Title', 'Hi', 30);
        $note = $text('Note', 'x');
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$title, $note]), ['nodes' => [
            $title['id'] => ['id' => 'headline', 'tag' => 'h1', 'label' => 'Headline'],
            $note['id'] => ['role' => 'drop'],
        ]]);

        expect(array_map(static fn (array $n): array => [$n['id'], $n['tag'], $n['label']], $structure['nodes']))->toBe([['section', 'div', 'Test'], ['headline', 'h1', 'Headline']]);
    });

    it('plans a set with no component in it as an error, not a crash: it has no version to read', function () {
        $snapshot = fl_fg_set_snap([]);
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run($snapshot, 'empty', 'Empty');
        $none = array_values(array_filter($plan['structure']['issues'], static fn (array $i): bool => $i['code'] === 'interpret.versions.none'));

        expect(array_column($none, 'severity'))->toBe(['error'])
            ->and($none[0]['message'])->toBe('“Split” holds no component, so it has no version to import: add its variants in Figma, or point the import at a component.')
            ->and($plan['structure']['nodes'])->toBe([])
            ->and($plan['content']['props'])->toBe([])
            ->and(PackageBuilder::errors($plan['structure'], $plan['styles'], $plan['content']))->not->toBe([]);
    });

    it('refuses a button or icon role an override gives a layer that is no instance, and reads the layer as it is', function () use ($text) {
        $card = fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL'], [$text('Label', 'Go', 16)]);
        $badge = fl_fg_node('RECTANGLE', 'Badge', ['fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]], [], [0, 0, 20, 20]);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$card, $badge]), ['nodes' => [
            $card['id'] => ['role' => 'button'],
            $badge['id'] => ['role' => 'icon'],
        ]]);
        $roles = array_column($structure['nodes'], 'role', 'id');
        $refused = array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'interpret.override.role'));

        expect($roles)->toMatchArray(['card' => 'container', 'label' => 'text', 'badge' => 'shape'])
            ->and(array_column($refused, 'severity'))->toBe(['warning', 'warning'])
            ->and(array_column(array_column($refused, 'data'), 'figmaId'))->toBe([$card['id'], $badge['id']])
            ->and($refused[0]['message'])->toBe('The override gives “Card” (FRAME) the role button, which only an instance of a component takes: it is read as a container.');
    });

    it('reports an image fill on a vector, star or boolean shape, which draws as a rectangular image, and not on a rectangle or an ellipse', function () {
        $photo = [['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL']];
        $shapes = array_map(static fn (string $type): array => fl_fg_node($type, "Photo {$type}", ['fills' => $photo], [], [0, 0, 40, 40]), ['VECTOR', 'STAR', 'BOOLEAN_OPERATION', 'RECTANGLE', 'ELLIPSE']);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], $shapes));
        $warned = array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'interpret.image.shape'));

        expect(array_count_values(array_column($structure['nodes'], 'role')))->toMatchArray(['image' => 5])
            ->and(array_column($warned, 'node'))->toBe(['photoVector', 'photoStar', 'photoBooleanOperation'])
            ->and(array_column($warned, 'severity'))->toBe(['warning', 'warning', 'warning'])
            ->and($warned[0]['message'])->toBe('“Photo VECTOR” is a vector filled with an image: the CMS draws an image in a box, so it renders rectangular, without the shape\'s outline.');
    });
});

describe('translate', function () use ($text) {
    it('collapses padding and keeps stretch when every child fills the cross axis', function () use ($text) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL', 'itemSpacing' => 254, 'paddingTop' => 52, 'paddingBottom' => 52, 'paddingLeft' => 32, 'paddingRight' => 32], [$text('A', 'a')]));
        $style = fl_fg_styles($structure)['section'];

        // Each value is its variable's Brand token, so it follows the Brand.
        expect($style)->toMatchArray(['containerDisplay' => 'flex', 'flexDirection' => 'column', 'gap' => 'space-254', 'paddingY' => 'space-52', 'paddingX' => 'space-32'])
            ->and($style)->not->toHaveKey('alignItems')
            ->and(fl_fg_styles(fl_fg_structure(fl_fg_node('FRAME', 'R', ['layoutMode' => 'HORIZONTAL', 'paddingTop' => 16, 'paddingBottom' => 16, 'paddingLeft' => 16, 'paddingRight' => 16])))['section'])->toMatchArray(['paddingAll' => 'space-16']);
    });

    it('sizes children: Fill along a row grows, a Fixed width along it is a fraction of the parent that never shrinks, Fill across a start-aligned column is full', function () use ($text) {
        $row = fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL'], [
            fl_fg_node('FRAME', 'Grow', ['layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'HUG']),
            fl_fg_node('FRAME', 'Half', ['layoutSizingHorizontal' => 'FIXED'], [], [0, 0, 500, 10]),
        ], [0, 0, 1000, 100]);
        $column = fl_fg_node('FRAME', 'Col', ['layoutMode' => 'VERTICAL'], [$text('Wide', 'w'), fl_fg_node('INSTANCE', 'Hug', ['layoutSizingHorizontal' => 'HUG'])]);
        $rowStyles = fl_fg_styles(fl_fg_structure($row));
        $columnStyles = fl_fg_styles(fl_fg_structure($column));

        expect($rowStyles['grow'])->toBe(['flexGrow' => 'fill'])
            ->and($rowStyles['half'])->toBe(['flexShrink' => 'shrink-0', 'imageWidth' => '1/2'])
            ->and($rowStyles['section'])->toMatchArray(['alignItems' => 'left'])
            ->and($columnStyles['wide'])->toMatchArray(['imageWidth' => 'full']);
    });

    it('makes an image that fills across a column, or its grid cell, full width: its width attribute is a definite width no stretch widens', function () use ($text) {
        $photo = static fn (string $name): array => fl_fg_node('RECTANGLE', $name, ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']], 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED'], [], [0, 0, 343, 600]);
        // Every child fills the column's width, so the column keeps CSS's stretch: the text needs no width.
        $column = fl_fg_node('FRAME', 'Col', ['layoutMode' => 'VERTICAL'], [$text('Caption', 'c', 16, ['layoutSizingHorizontal' => 'FILL']), $photo('Photo')], [0, 0, 343, 700]);
        $grid = fl_fg_node('FRAME', 'Grid', ['layoutMode' => 'GRID', 'gridColumnCount' => 2, 'gridRowCount' => 1, 'gridColumnsSizing' => 'repeat(2,minmax(0,1fr))', 'gridRowsSizing' => 'repeat(1,fit-content(100%))'], [$photo('Left'), fl_fg_node('FRAME', 'Right', ['layoutSizingHorizontal' => 'FILL'], [], [343, 0, 343, 600])], [0, 0, 686, 600]);
        $columnNodes = fl_fg_translator()->translate(fl_fg_structure($column))['nodes'];
        $gridNodes = fl_fg_translator()->translate(fl_fg_structure($grid))['nodes'];
        $decision = static fn (array $node): ?string => array_values(array_filter($node['decisions'], static fn (array $d): bool => $d['group'] === 'imageWidth'))[0]['rule'] ?? null;

        expect($columnNodes['section']['style'])->not->toHaveKey('alignItems')
            ->and($columnNodes['caption']['style'])->not->toHaveKey('imageWidth')
            ->and($columnNodes['photo']['style'])->toMatchArray(['imageWidth' => 'full', 'imageHeight' => '600px'])
            ->and($decision($columnNodes['photo']))->toBe('sizing.fill_image')
            ->and($gridNodes['left']['style'])->toMatchArray(['imageWidth' => 'full'])
            ->and($gridNodes['right']['style'])->not->toHaveKey('imageWidth');
    });

    it('stretches a child that fills a row\'s height when the row aligns its other children otherwise', function () use ($text) {
        // Area's Highlights at Desktop: a text column that hugs beside a media column that fills the row's height.
        $row = fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL', 'counterAxisAlignItems' => 'MIN'], [
            fl_fg_node('FRAME', 'Content', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'HUG'], [$text('Title', 'T')], [0, 0, 500, 300]),
            fl_fg_node('FRAME', 'Media', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FILL', 'layoutAlign' => 'STRETCH'], [], [500, 0, 500, 700]),
        ], [0, 0, 1000, 700]);
        $all = fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL', 'counterAxisAlignItems' => 'MIN'], [
            fl_fg_node('FRAME', 'Left', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FILL', 'layoutAlign' => 'STRETCH'], [], [0, 0, 500, 700]),
            fl_fg_node('FRAME', 'Right', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FILL', 'layoutAlign' => 'STRETCH'], [], [500, 0, 500, 700]),
        ], [0, 0, 1000, 700]);
        $styles = fl_fg_styles(fl_fg_structure($row));
        $stretched = fl_fg_styles(fl_fg_structure($all));

        expect($styles['section'])->toMatchArray(['alignItems' => 'left'])
            ->and($styles['media'])->toMatchArray(['alignSelf' => 'stretch'])
            ->and($styles['content'])->not->toHaveKey('alignSelf')
            // Every child fills: the row keeps CSS's stretch, and no child needs its own.
            ->and($stretched['section'])->not->toHaveKey('alignItems')
            ->and($stretched['left'])->not->toHaveKey('alignSelf');
    });

    it('grows an image that fills its parent\'s main axis from 0 along it, so its file\'s size never grows a parent of fixed size', function () {
        // Area's logo tile: 150 × 82, padding 20, the logo filling both axes and contained (110 × 42).
        $logo = static fn (string $mode): array => fl_fg_node('FRAME', 'Tile', ['layoutMode' => $mode, 'paddingTop' => 20, 'paddingRight' => 20, 'paddingBottom' => 20, 'paddingLeft' => 20, 'layoutSizingVertical' => 'FIXED'], [
            fl_fg_node('RECTANGLE', 'Logo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FIT']], 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FILL'], [], [20, 20, 110, 42]),
        ], [0, 0, 150, 82]);
        $column = fl_fg_styles(fl_fg_structure($logo('VERTICAL')));
        $row = fl_fg_styles(fl_fg_structure($logo('HORIZONTAL')));

        // flex-1's 0 % basis is the content in a column of indefinite height (the tile's height is its minimum):
        // from a height of 0, the logo takes the tile's 42 px whatever its file's ratio.
        expect($column['logo'])->toMatchArray(['flexGrow' => 'grow', 'imageHeight' => '0px', 'imageWidth' => 'full'])
            ->and($row['logo'])->toMatchArray(['flexGrow' => 'grow', 'imageWidth' => '0px'])
            ->and($row['logo'])->not->toHaveKey('imageHeight');
    });

    it('translates a text by its style: the style, which draws its size in the version\'s mode, its alignment and its colour, nothing measured', function () use ($text) {
        // Bold 48 px with a 60 px line height: the style carries size, family, weight, line height and tracking.
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [
            $text('Big', 'x', 48, ['style' => ['fontFamily' => 'Inter', 'fontWeight' => 700, 'fontSize' => 48, 'lineHeightUnit' => 'PIXELS', 'lineHeightPx' => 60, 'letterSpacing' => 1.5, 'textAlignHorizontal' => 'CENTER']]),
        ]));
        $translation = fl_fg_translator()->translate($structure);
        $big = $translation['nodes']['big'];

        expect($big['style'])->toBe(['textStyle' => 'size-48', 'textAlign' => 'center', 'textColor' => 'black'])
            ->and(array_column($big['decisions'], 'rule', 'group'))->toBe(['textStyle' => 'figma.text_style', 'textAlign' => 'text.align', 'textColor' => 'figma.variable'])
            ->and($translation['issues'])->toBe([]);
    });

    it('leaves a styled text\'s case to its style\'s utility, and gives an unstyled one its own case where the registry has it', function () use ($text) {
        // Figma detaches a text style from a text whose case is set on the text: an upper-case styled text is its
        // style's (Eyebrow), and REST reports the style's case on the node.
        $case = static fn (string $name, string $case, array $styles): array => $text($name, 'Label', 16, $styles + ['style' => ['fontFamily' => 'Manrope', 'fontWeight' => 700, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT', 'textCase' => $case]]);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [
            $case('Eyebrow', 'UPPER', ['styles' => ['text' => 'S:eyebrow']]),
            $case('Loud', 'UPPER', ['styles' => []]),
            $case('Quiet', 'LOWER', ['styles' => []]),
        ]));
        $translation = fl_fg_translator()->translate($structure);
        $nodes = $translation['nodes'];
        $codes = static fn (string $id): array => array_values(array_column(array_filter($translation['issues'], static fn (array $i): bool => $i['node'] === $id), 'code'));

        expect($nodes['eyebrow']['style'])->toBe(['textStyle' => 'eyebrow', 'textColor' => 'black'])
            ->and(fl_fg_foundations()['textStyles'][2])->toMatchArray(['slug' => 'eyebrow', 'case' => 'uppercase'])
            ->and(BrandModel::entry(TextTokens::sectionModel(fl_fg_foundations()), 'textStyles', 'eyebrow')['case'])->toBe('uppercase')
            ->and($codes('eyebrow'))->toBe([])
            ->and($nodes['loud']['style'])->toMatchArray(['textTransform' => 'uppercase'])->not->toHaveKey('textStyle')
            ->and($codes('loud'))->toBe(['contract.text_style'])
            ->and($nodes['quiet']['style'])->not->toHaveKey('textTransform')
            ->and($codes('quiet'))->toBe(['contract.text_style', 'translate.text.case']);
    });

    it('sizes a text whose style has no size variable at its own size, exactly', function () use ($text) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$text('Mark', 'x', 22, ['styles' => ['text' => 'S:plain']])]));
        $mark = fl_fg_translator()->translate($structure)['nodes']['mark'];

        expect($mark['style'])->toMatchArray(['textStyle' => 'plain', 'textSize' => '22px'])
            ->and(array_column($mark['decisions'], 'rule', 'group')['textSize'])->toBe('text.size.exact');
    });

    it('declares a group the node profile lacks as a control', function () {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL', 'itemSpacing' => 8], [fl_fg_node('FRAME', 'Inner #p', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 8])]));
        $translation = fl_fg_translator()->translate($structure);

        expect($translation['nodes']['section']['controls'])->toBe([])
            ->and($translation['nodes']['inner']['profile'])->toBe('tag:p')
            ->and($translation['nodes']['inner']['controls'])->toContain('+gap');
    });
});

describe('responsive (I2)', function () use ($text) {
    $split = static fn (string $direction, float $titleSize, bool $media, array $extra = [], float $width = 1440): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => $direction, 'itemSpacing' => $direction === 'HORIZONTAL' ? 64 : 24, 'paddingTop' => 24, 'paddingBottom' => 24, 'paddingLeft' => 24, 'paddingRight' => 24], array_values(array_filter([
        fl_fg_node('FRAME', 'Copy', ['layoutMode' => 'VERTICAL', 'itemSpacing' => 16, 'layoutSizingHorizontal' => 'FILL'], [$text('Heading', 'Hello', $titleSize), ...$extra]),
        $media ? fl_fg_node('RECTANGLE', 'Media', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'x']], 'layoutSizingHorizontal' => 'FIXED'], [], [0, 0, 560, 400]) : null,
    ])), [0, 0, $width, 500]);

    it('aligns the versions into one tree, a layer missing from a version only where it exists', function () use ($split, $text) {
        $snapshot = fl_fg_set_snap(['Mobile' => $split('VERTICAL', 24, false, [$text('Note', 'Mobile only')], 390), 'Desktop' => $split('HORIZONTAL', 48, true)]);
        $structure = (new Interpreter())->interpret($snapshot, 'split', 'Split');
        $nodes = array_column($structure['nodes'], null, 'id');

        expect(array_keys($structure['versions']))->toBe(['base', 'lg'])
            ->and(array_keys($nodes))->toBe(['section', 'copy', 'heading', 'note', 'media'])
            ->and(array_keys($nodes['media']['figmaId']))->toBe(['lg'])
            ->and(array_keys($nodes['note']['figmaId']))->toBe(['base'])
            ->and(array_keys($nodes['heading']['text']))->toBe(['base', 'lg'])
            ->and($nodes['heading']['tag'])->toBe('p')
            ->and($structure['source']['images'])->toHaveKeys(['base', 'lg']);
    });

    it('maps Mobile, Tablet, Laptop and Desktop to base, md, lg and xl, and a Desktop without a Laptop to lg', function () use ($split) {
        $four = fl_fg_set_snap(['Mobile' => $split('VERTICAL', 24, false, [], 390), 'Tablet' => $split('VERTICAL', 32, true, [], 768), 'Laptop' => $split('HORIZONTAL', 40, true, [], 1024), 'Desktop' => $split('HORIZONTAL', 48, true)]);
        $two = fl_fg_set_snap(['Mobile' => $split('VERTICAL', 24, false, [], 390), 'Desktop' => $split('HORIZONTAL', 48, true)]);

        expect(array_keys((new Interpreter())->interpret($four, 'split', 'Split')['versions']))->toBe(['base', 'md', 'lg', 'xl'])
            ->and(array_keys((new Interpreter())->interpret($two, 'split', 'Split')['versions']))->toBe(['base', 'lg']);
    });

    it('keeps each group\'s changes by breakpoint, hides a node where a version lacks it, and resets what a wider version drops', function () use ($split) {
        $snapshot = fl_fg_set_snap(['Mobile' => $split('VERTICAL', 24, false, [], 390), 'Tablet' => $split('VERTICAL', 32, true, [], 768), 'Desktop' => $split('HORIZONTAL', 48, true)]);
        $styles = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'split', 'Split'))['nodes'];

        expect($styles['section']['style']['flexDirection'])->toBe(['base' => 'column', 'lg' => 'row'])
            ->and($styles['section']['style']['gapY'])->toBe(['base' => 'space-24', 'lg' => '0'])
            ->and($styles['section']['style']['gapX'])->toBe(['lg' => 'space-64'])
            ->and($styles['section']['style'])->not->toHaveKey('gap')
            ->and($styles['section']['style']['paddingAll'])->toBe('space-24')
            // Each version's heading takes its own text style, which draws its size: with no Font Size mode declared,
            // each in the default, whose sizes the styles draw themselves.
            ->and($styles['heading']['style']['textStyle'])->toBe(['base' => 'size-24', 'md' => 'size-32', 'lg' => 'size-48'])
            ->and($styles['heading']['style'])->not->toHaveKey('textSize')
            ->and($styles['media']['style']['visibility'])->toBe(['base' => 'hidden', 'md' => 'visible'])
            ->and($styles['copy']['style']['flexGrow'])->toBe(['lg' => 'fill'])
            ->and(array_values(array_unique(array_column($styles['heading']['decisions'], 'breakpoint'))))->toBe(['base', 'md', 'lg']);
    });

    it('keeps a version\'s own text colour, and a group the registry does not make responsive at its base value, saying what is lost', function () use ($text) {
        $version = static fn (array $rgb, float $width): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL'], [
            $text('Note', 'n', 16, ['fills' => [['type' => 'SOLID', 'color' => ['r' => $rgb[0], 'g' => $rgb[1], 'b' => $rgb[2], 'a' => 1]]]]),
        ], [0, 0, $width, 100]);
        $structure = (new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $version([0, 0, 0], 390), 'Desktop' => $version([1, 1, 1], 1440)]), 'note', 'Note');
        $sources = RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls');
        $sources['groups']['textColor']['responsive'] = false;
        $figma = fl_fg_foundations();
        $model = TextTokens::sectionModel($figma);
        $fixedColour = new Vocabulary(RegistryBuilder::build($sources, TokenSets::fromBrand($model)), BrandCss::vars($model));
        $responsive = fl_fg_translator()->translate($structure);
        $translation = (new Translator($fixedColour, $figma))->translate($structure);
        $fixed = array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === 'translate.responsive.fixed_group'));

        expect($responsive['nodes']['note']['style']['textColor'])->toBe(['base' => 'black', 'lg' => 'white'])
            ->and(array_column(array_column($fixed, 'data'), 'group'))->toBe(['textColor'])
            ->and($translation['nodes']['note']['style']['textColor'])->toBe('black');
    });

    it('undoes a fill at a wider version that hugs, with CSS\'s initial flex (J4b)', function () use ($text) {
        $version = static fn (string $sizing, float $width): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'HORIZONTAL'], [
            $text('Column', 'c', 16, ['layoutSizingHorizontal' => $sizing]),
        ], [0, 0, $width, 100]);
        $style = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $version('FILL', 390), 'Desktop' => $version('HUG', 1440)]), 'row', 'Row'))['nodes']['column']['style'];

        expect($style['flexGrow'])->toBe(['base' => 'fill', 'lg' => 'none']);
    });

    it('stretches again at a wider version whose children all fill the cross axis', function () use ($text) {
        $row = static fn (string $align, string $sizing, int $w) => fl_fg_node('FRAME', 'Row', ['layoutMode' => 'VERTICAL', 'counterAxisAlignItems' => $align], [
            $text('A', 'a', 16, ['layoutSizingHorizontal' => $sizing]), $text('B', 'b', 16, ['layoutSizingHorizontal' => $sizing]),
        ], [0, 0, $w, 100]);
        $structure = (new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $row('CENTER', 'HUG', 390), 'Desktop' => $row('MIN', 'FILL', 1440)]), 'row', 'Row');

        expect(fl_fg_styles($structure)['section']['alignItems'])->toBe(['base' => 'center', 'lg' => 'stretch']);
    });

    it('requires a Mobile version: a wide single version, or a breakpoint property without Mobile, is an error', function () use ($split, $text) {
        $codes = static fn (array $structure): array => array_column(array_filter($structure['issues'], static fn (array $i): bool => $i['severity'] === 'error'), 'code');
        $wide = fl_fg_structure(fl_fg_node('FRAME', 'Wide', ['layoutMode' => 'VERTICAL'], [$text('A', 'a')], [0, 0, 1440, 200]));
        $narrow = fl_fg_structure(fl_fg_node('FRAME', 'Narrow', ['layoutMode' => 'VERTICAL'], [$text('A', 'a')], [0, 0, 390, 200]));
        $desktop = (new Interpreter())->interpret(fl_fg_set_snap(['Tablet' => $split('VERTICAL', 32, false, [], 768), 'Desktop' => $split('HORIZONTAL', 48, true)]), 'split', 'Split');

        expect($codes($wide))->toBe(['interpret.versions.no_mobile'])
            ->and($codes($narrow))->toBe([])
            ->and($codes($desktop))->toBe(['interpret.versions.no_mobile']);
    });

    it('reads a design system\'s own version names through map.json\'s versions (D7)', function () use ($split) {
        $snapshot = fl_fg_set_snap(['Small' => $split('VERTICAL', 24, false, [], 390), 'Large' => $split('HORIZONTAL', 48, true)]);
        $mapping = new \celo4ever\fieldslibrary\figma\translate\Mapping(['versions' => ['small' => 'base', 'Large' => 'lg', 'Huge' => 'xxl']]);
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), $mapping, fl_fg_foundations()))->run($snapshot, 'split', 'Split');

        expect(array_keys($plan['structure']['versions']))->toBe(['base', 'lg'])
            ->and($mapping->versions())->toBe(['small' => 'base', 'Large' => 'lg', 'Huge' => 'xxl'])
            ->and(array_keys((new Interpreter())->interpret($snapshot, 'split', 'Split')['versions']))->toBe(['base']);
    });

    it('translates a structure read back from its file as it translates the one in memory', function () use ($split) {
        $structure = (new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $split('VERTICAL', 24, false, [], 390), 'Tablet' => $split('VERTICAL', 32, false, [], 768), 'Desktop' => $split('HORIZONTAL', 48, true)]), 'split', 'Split');
        $file = Artifact::decode(Artifact::encode($structure), Interpreter::SCHEMA);

        expect(array_keys($file['versions']))->toBe(['base', 'lg', 'md'])
            ->and(Artifact::encode(fl_fg_translator()->translate($file)))->toBe(Artifact::encode(fl_fg_translator()->translate($structure)));
    });

    it('validates the responsive preset against the manifest Build writes', function () use ($split) {
        $snapshot = fl_fg_set_snap(['Mobile' => $split('VERTICAL', 24, false, [], 390), 'Desktop' => $split('HORIZONTAL', 48, true)]);
        $structure = (new Interpreter())->interpret($snapshot, 'split', 'Split');
        $styles = fl_fg_translator()->translate($structure);
        $content = (new Modeler())->model($structure);
        $files = PackageBuilder::build($structure, $styles, $content, 'x');
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('split', $files)]);
        $preset = json_decode($files['presets/default.json'], true);

        expect($library->validate('split', 'default', $preset['settings'])->errors())->toBe([]);
    });
});

describe('style keys (J8)', function () {
    it('keys an instance by its set and its style option, leaving its state and version out, as figma/styles writes the keys', function () {
        $mapping = new Mapping(['schema' => Mapping::SCHEMA, 'components' => [
            'Button|Style=Primary' => ['component' => 'button-style', 'preset' => 'p-1', 'name' => 'Button · Primary', 'status' => 'proposed'],
            'Actions / Button — Solid|Color=Default' => ['component' => 'button-style', 'preset' => 'p-2', 'name' => 'Solid', 'status' => 'proposed'],
            'Chip' => ['component' => 'button-style', 'preset' => 'p-3', 'name' => 'Chip', 'status' => 'proposed'],
            'Logo button' => ['component' => 'button-style', 'preset' => 'p-4', 'name' => 'Logo button', 'status' => 'proposed'],
            'Button|Style=Ghost, State=Default' => ['component' => 'button-style', 'preset' => 'p-old', 'name' => 'A variant\'s full name', 'status' => 'proposed'],
        ]]);

        expect(Mapping::styleKeyOf(['componentId' => '1:1', 'component' => 'Style=Primary, State=Default', 'set' => 'Button']))->toBe('Button|Style=Primary')
            ->and(Mapping::styleKeyOf(['componentId' => '1:2', 'component' => 'Style=Footer, State=Default, Breakpoint=Mobile', 'set' => 'Text link']))->toBe('Text link|Style=Footer')
            ->and(Mapping::styleKeyOf(['componentId' => '1:4', 'component' => 'Style=Primary, State=Default, Size=Small', 'set' => 'Button']))->toBe('Button|Size=Small, Style=Primary')
            ->and(Mapping::styleKeyOf(['componentId' => '1:5', 'component' => 'Size=Small, Style=Primary', 'set' => 'Button']))->toBe('Button|Size=Small, Style=Primary')
            ->and(Mapping::styleKeyOf(['componentId' => '1:3', 'component' => 'Logo', 'set' => null]))->toBeNull()
            ->and(Mapping::styleKey('Button', []))->toBe('Button')
            ->and($mapping->component(['componentId' => '1:1', 'component' => 'Style=Primary, State=Hover', 'set' => 'Button'])['preset'])->toBe('p-1')
            ->and($mapping->component(['componentId' => '1:4', 'component' => 'Color=Default', 'set' => 'Actions / Button — Solid'])['preset'])->toBe('p-2')
            // A set whose variants have no style property is keyed by its name, a standalone component by its own.
            ->and(Mapping::styleKeyOf(['componentId' => '1:6', 'component' => 'State=Default', 'set' => 'Chip']))->toBe('Chip')
            ->and($mapping->component(['componentId' => '1:6', 'component' => 'State=Default', 'set' => 'Chip'])['preset'])->toBe('p-3')
            ->and($mapping->component(['componentId' => '1:7', 'component' => 'Logo button', 'set' => null])['preset'])->toBe('p-4')
            // A key of a variant's full name is no style key: nothing reads it.
            ->and($mapping->component(['componentId' => '1:8', 'component' => 'Style=Ghost, State=Default', 'set' => 'Button']))->toBeNull();
    });

    it('merges a set\'s style presets into map.json: its new entries in, the keys it no longer builds out, a confirmed entry kept', function () {
        $entry = static fn (string $preset, string $status = 'proposed'): array => ['component' => 'button-style', 'preset' => $preset, 'name' => $preset, 'status' => $status];
        $map = ['schema' => Mapping::SCHEMA, 'components' => [
            'Button|Style=Primary' => $entry('old-primary', 'confirmed'),
            'Button|Style=Ghost' => $entry('ghost'),
            'Button' => $entry('bare'),
            'Buttons|Style=Primary' => $entry('other-set'),
            'Text link|Style=Default' => $entry('link'),
        ], 'versions' => ['Phone' => 'base']];
        [$merged, $dropped] = Mapping::withStyles($map, 'Button', ['Button|Style=Primary' => $entry('new-primary'), 'Button|Style=Dark' => $entry('dark')]);

        expect($dropped)->toBe(['Button|Style=Ghost', 'Button'])
            ->and(array_keys($merged['components']))->toBe(['Button|Style=Primary', 'Buttons|Style=Primary', 'Text link|Style=Default', 'Button|Style=Dark'])
            ->and($merged['components']['Button|Style=Primary']['preset'])->toBe('old-primary')
            ->and($merged['versions'])->toBe(['Phone' => 'base'])
            ->and(Mapping::withStyles([], 'Button', ['Button|Style=Dark' => $entry('dark')]))->toBe([['schema' => Mapping::SCHEMA, 'components' => ['Button|Style=Dark' => $entry('dark')]], []]);
    });
});

describe('paint (I4c)', function () use ($text) {
    // Pre:  $children are REST nodes
    // Post: returns the translation of a vertical root frame around them, each filling its width unless it says
    //       otherwise, so their paint is all they set
    $translate = static fn (array ...$children): array => fl_fg_translator()->translate(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'HUG'], array_map(static fn (array $child): array => $child + ['layoutSizingHorizontal' => 'FILL'], $children), [0, 0, 1000, 1000])));
    // Pre:  $translation is a figma-styles@1 document
    // Post: returns the issue codes of node $id
    $codes = static fn (array $translation, string $id): array => array_values(array_column(array_filter($translation['issues'], static fn (array $i): bool => $i['node'] === $id), 'code'));
    $rgba = static fn (float $r, float $g, float $b, float $a = 1): array => ['r' => $r, 'g' => $g, 'b' => $b, 'a' => $a];
    $shadow = static fn (string $type, float $x, float $y, float $blur, array $color): array => ['type' => $type, 'visible' => true, 'offset' => ['x' => $x, 'y' => $y], 'radius' => $blur, 'spread' => 0, 'color' => $color];

    it('reports a colour Figma paints other than its variable\'s value in the foundations, as another mode does', function () use ($translate, $codes, $rgba) {
        // «Panel» sits in a dark mode of the colour collection: «white» paints #111111 there.
        $panel = fl_fg_node('FRAME', 'Panel', ['layoutMode' => 'VERTICAL', 'fills' => [['type' => 'SOLID', 'color' => $rgba(0.0667, 0.0667, 0.0667), 'boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => 'V:white']]]]], [], [0, 0, 1000, 100]);
        $translation = $translate($panel, fl_fg_node('FRAME', 'Plain', ['layoutMode' => 'VERTICAL', 'fills' => [['type' => 'SOLID', 'color' => $rgba(1, 1, 1)]]], [], [0, 100, 1000, 100]));
        $issue = array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === 'translate.color.mode'));

        expect($translation['nodes']['panel']['style']['bgColor'])->toBe('white')
            ->and($issue)->toHaveCount(1)
            ->and($issue[0])->toMatchArray(['severity' => 'warning', 'node' => 'panel', 'data' => ['group' => 'bgColor', 'figma' => '#111111', 'variable' => 'V:white', 'brand' => '#ffffff']])
            ->and($issue[0]['message'])->toBe('Figma paints #111111 with the colour variable “white”, whose value in the Brand\'s foundations (its collection\'s default mode) is #ffffff: the CMS draws #ffffff.')
            ->and($codes($translation, 'plain'))->toBe([]);
    });

    it('reports the paints and effects no group draws: another paint kind, an image\'s crop, a second image, a progressive or second blur, an effect of another kind, a shadow that blends', function () use ($translate, $rgba) {
        $image = ['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL'];
        $translation = $translate(
            fl_fg_node('RECTANGLE', 'Pattern', ['fills' => [['type' => 'PATTERN']]], [], [0, 0, 300, 40]),
            fl_fg_node('RECTANGLE', 'Cropped', ['fills' => [$image + ['imageTransform' => [[0.5, 0, 0.25], [0, 0.5, 0.25]]]]], [], [0, 40, 300, 40]),
            fl_fg_node('RECTANGLE', 'Double', ['fills' => [['type' => 'SOLID', 'color' => $rgba(0, 0, 0)], $image + ['opacity' => 0.5], $image]], [], [0, 80, 300, 40]),
            fl_fg_node('FRAME', 'Frosted', ['layoutMode' => 'VERTICAL', 'effects' => [['type' => 'LAYER_BLUR', 'radius' => 8, 'blurType' => 'PROGRESSIVE'], ['type' => 'LAYER_BLUR', 'radius' => 4], ['type' => 'NOISE']]], [], [0, 120, 300, 40]),
            fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL', 'effects' => [['type' => 'DROP_SHADOW', 'offset' => ['x' => 0, 'y' => 4], 'radius' => 8, 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 0.2], 'blendMode' => 'MULTIPLY']]], [], [0, 160, 300, 40]),
        );
        $of = static fn (string $code, string $node): array => array_values(array_column(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === $code && $i['node'] === $node), 'message'));

        expect($of('translate.fill.unsupported', 'pattern'))->toBe(['A pattern fill on “Pattern” is left out: only an image layer, or a frame\'s background, shows an image.'])
            ->and($of('translate.image.crop', 'cropped'))->toBe(['The image of “Cropped” sets crop in Figma, which no group draws: it covers its box, centred.'])
            ->and($of('translate.fill.unsupported', 'double'))->toBe(['The image of “Double” is translucent over another fill, which a layer\'s opacity cannot draw apart: it draws opaque.', 'A second image fill on “Double” is left out: an image layer draws its first image.'])
            ->and($of('translate.effect.unsupported', 'frosted'))->toBe(['“Frosted” has a progressive blur, drawn uniform, a second layer blur, a noise effect in Figma, which no group draws: left out.'])
            ->and(implode('', $of('translate.blend.unsupported', 'card')))->toContain('a shadow with multiply');
    });

    it('keeps a layer opacity\'s third decimal, and sizes a grid cell\'s icon and a fixed width in a row with no inner width exactly', function () use ($translate, $rgba) {
        $nodes = $translate(fl_fg_node('RECTANGLE', 'Veil', ['opacity' => 0.125, 'fills' => [['type' => 'SOLID', 'color' => $rgba(0, 0, 0)]]], [], [0, 0, 300, 50]))['nodes'];
        $icon = fl_fg_node('INSTANCE', 'Check', ['componentId' => 'c:check', 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED', 'gridRowAnchorIndex' => 0, 'gridColumnAnchorIndex' => 0], [
            fl_fg_node('VECTOR', 'Vector', ['fills' => [['type' => 'SOLID', 'color' => $rgba(0, 0, 0)]]], [], [1, 1, 12, 12]),
        ], [0, 0, 14, 14]);
        $grid = fl_fg_node('FRAME', 'Grid', ['layoutMode' => 'GRID', 'gridColumnCount' => 2, 'gridRowCount' => 1], [$icon], [0, 0, 400, 14]);
        $gridStyles = fl_fg_styles(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$grid]), [], ['c:check' => ['name' => 'Check', 'set' => null, 'description' => 'CMS: icon']]));
        $tight = fl_fg_node('FRAME', 'Tight', ['layoutMode' => 'HORIZONTAL', 'paddingLeft' => 24, 'paddingRight' => 24, 'layoutSizingHorizontal' => 'FIXED'], [fl_fg_node('RECTANGLE', 'Bar', ['fills' => [['type' => 'SOLID', 'color' => $rgba(0, 0, 0)]], 'layoutSizingHorizontal' => 'FIXED'], [], [24, 0, 30, 4])], [0, 0, 48, 4]);
        $tightStyles = fl_fg_styles(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$tight])));

        expect($nodes['veil']['style']['opacity'] ?? null)->toBe('12.5%')
            ->and($gridStyles['check']['imageHeight'] ?? null)->toBe('3.5')
            ->and($tightStyles['bar']['imageWidth'] ?? null)->toBe('30px');
    });

    it('fades a text by its fill\'s alpha and an image by its image fill\'s, as the layer\'s opacity', function () use ($translate, $text, $rgba) {
        $faded = $text('Note', 'Muted', 16, ['fills' => [['type' => 'SOLID', 'color' => $rgba(0, 0, 0), 'opacity' => 0.6]]]);
        $photo = fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL', 'opacity' => 0.5]]], [], [0, 40, 300, 200]);
        $nodes = $translate($faded, $photo)['nodes'];

        expect([$nodes['note']['style']['textColor'], $nodes['note']['style']['opacity'] ?? null])->toBe(['black', '60'])
            ->and($nodes['photo']['style']['opacity'] ?? null)->toBe('50');
    });

    it('draws the top one of several strokes, as Figma paints the last on top, and reports the others', function () use ($translate, $codes, $rgba) {
        $box = fl_fg_node('FRAME', 'Box', ['layoutMode' => 'VERTICAL', 'strokeWeight' => 1, 'paddingTop' => 25, 'paddingRight' => 25, 'paddingBottom' => 25, 'paddingLeft' => 25, 'strokes' => [['type' => 'SOLID', 'color' => $rgba(0, 0, 0)], ['type' => 'SOLID', 'color' => $rgba(1, 1, 1)]]], [], [0, 0, 1000, 100]);
        $translation = $translate($box);
        $issue = array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === 'translate.stroke.layers'));

        expect($translation['nodes']['box']['style']['borderColor'] ?? null)->toBe('white')
            ->and($issue)->toHaveCount(1)
            ->and($issue[0]['message'])->toBe('“Box” has 2 strokes, and a border is one: it takes the top one, and the stroke under it is left out.');
    });

    it('leaves out and reports a fill over an image layer\'s image, which the element paints under it, and keeps one under it', function () use ($translate, $codes, $rgba) {
        $photo = static fn (string $name, array $fills): array => fl_fg_node('RECTANGLE', $name, ['fills' => $fills], [], [0, 0, 300, 200]);
        $image = ['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL'];
        $black = ['type' => 'SOLID', 'color' => $rgba(0, 0, 0)];
        $translation = $translate($photo('Scrim', [$image, $black]), $photo('Backed', [$black, $image]));
        $issue = array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === 'translate.fill.over_image'));

        expect($translation['nodes']['scrim']['style'])->not->toHaveKey('bgColor')
            ->and($issue)->toHaveCount(1)
            ->and($issue[0])->toMatchArray(['severity' => 'warning', 'node' => 'scrim', 'message' => 'A solid fill is painted over the image of “Scrim”, which the CMS draws over its element\'s own background: it is left out. Put it in a layer of its own over the image (C8: an Absolute position child, an overlay).'])
            ->and($translation['nodes']['backed']['style']['bgColor'] ?? null)->toBe('black')
            ->and($codes($translation, 'backed'))->not->toContain('translate.fill.over_image');
    });

    it('draws a solid stroke on every side as borderWidth and borderColor, a width the registry lacks exactly', function () use ($translate, $codes, $rgba) {
        $stroke = ['strokes' => [['type' => 'SOLID', 'color' => $rgba(0.85, 0.86, 0.89)]]];
        $padding = ['paddingTop' => 25, 'paddingRight' => 25, 'paddingBottom' => 25, 'paddingLeft' => 25];
        $translation = $translate(
            fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL', 'strokeWeight' => 1] + $padding + $stroke, [], [0, 0, 300, 200]),
            fl_fg_node('FRAME', 'Thick', ['layoutMode' => 'VERTICAL', 'strokeWeight' => 3] + $padding + $stroke, [], [0, 0, 300, 200]),
        );
        $card = $translation['nodes']['card'];

        expect($card['style'])->toMatchArray(['borderWidth' => 'thin', 'borderColor' => 'neutral-200'])
            ->and(array_column($card['decisions'], 'rule', 'group'))->toMatchArray(['borderWidth' => 'paint.stroke', 'borderColor' => 'figma.variable'])
            // Its padding is its variable less the border: a length, which follows no Brand token (an info).
            ->and(array_map(static fn (array $i): array => [$i['code'], $i['data']], array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['node'] === 'card'))))->toBe([['translate.spacing.inset', ['group' => 'paddingAll', 'variable' => 'space/25', 'inset' => 1.0]]])
            ->and($translation['nodes']['thick']['style']['borderWidth'])->toBe('3px')
            ->and($codes($translation, 'thick'))->toBe(['translate.value.exact', 'translate.spacing.inset']);
    });

    it('draws a stroke a border cannot draw in Figma\'s place as an outline, or as the stroke, an inset shadow per side, which take no room', function () use ($translate, $codes, $rgba, $shadow) {
        // Area's featured column: a 1 px stroke, rows flush to its sides. A border would narrow them by 2 px.
        $stroke = ['strokes' => [['type' => 'SOLID', 'color' => $rgba(0.85, 0.86, 0.89)]]];
        $translation = $translate(
            fl_fg_node('FRAME', 'Featured', ['layoutMode' => 'VERTICAL', 'strokeWeight' => 1, 'paddingTop' => 24, 'paddingBottom' => 24] + $stroke, [], [0, 0, 200, 600]),
            fl_fg_node('FRAME', 'Thick', ['layoutMode' => 'VERTICAL', 'strokeWeight' => 3] + $stroke, [], [0, 0, 300, 200]),
            // A stroke on some sides only is the stroke group (P14); a dashed one stays a border, its overlap an info.
            fl_fg_node('FRAME', 'Top', ['layoutMode' => 'VERTICAL', 'individualStrokeWeights' => ['top' => 1, 'right' => 0, 'bottom' => 0, 'left' => 0]] + $stroke, [], [0, 0, 300, 200]),
            // The Area hero's iPad: a stroke on three sides over a drop shadow, each its own group.
            fl_fg_node('FRAME', 'Device', ['layoutMode' => 'VERTICAL', 'individualStrokeWeights' => ['top' => 2, 'right' => 2, 'bottom' => 0, 'left' => 2], 'effects' => [$shadow('DROP_SHADOW', 0, -4, 20, $rgba(0, 0, 0, 0.1))]] + $stroke, [], [0, 0, 300, 200]),
            fl_fg_node('FRAME', 'Dashed', ['layoutMode' => 'VERTICAL', 'strokeWeight' => 1, 'strokeDashes' => [4, 4]] + $stroke, [], [0, 0, 300, 200]),
            // Half a pixel, which a browser draws a whole pixel wide even beside a padding that gives it back: Area's
            // comparison rows, each a pixel taller, their texts a pixel narrower.
            fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL', 'paddingTop' => 32, 'paddingBottom' => 32, 'individualStrokeWeights' => ['top' => 0, 'right' => 0, 'bottom' => 0.5, 'left' => 0]] + $stroke, [], [0, 0, 300, 79]),
            fl_fg_node('FRAME', 'Hairline', ['layoutMode' => 'VERTICAL', 'paddingTop' => 8, 'paddingRight' => 8, 'paddingBottom' => 8, 'paddingLeft' => 8, 'strokeWeight' => 0.5] + $stroke, [], [0, 0, 300, 79]),
        );
        $featured = $translation['nodes']['featured'];

        expect($featured['style'])->toMatchArray(['outlineWidth' => 'thin', 'outlineInset' => 'thin', 'outlineColor' => 'neutral-200', 'paddingY' => 'space-24'])
            ->and($featured['style'])->not->toHaveKey('borderWidth')
            ->and(array_column($featured['decisions'], 'rule', 'group'))->toMatchArray(['outlineWidth' => 'paint.stroke_outline', 'outlineInset' => 'paint.stroke_outline', 'outlineColor' => 'figma.variable'])
            ->and($codes($translation, 'featured'))->toBe([])
            ->and(array_intersect_key($translation['nodes']['thick']['style'], array_flip(['outlineWidth', 'outlineInset'])))->toBe(['outlineWidth' => '3px', 'outlineInset' => '3px'])
            ->and($translation['nodes']['top']['style'])->toMatchArray(['stroke' => '0px_1px_0px_0px_var(--fl-neutral-200)'])
            ->and($translation['nodes']['top']['style'])->not->toHaveKeys(['borderWidthTop', 'boxShadow'])
            ->and(array_column($translation['nodes']['top']['decisions'], 'rule', 'group'))->toMatchArray(['stroke' => 'paint.stroke_shadow'])
            ->and(array_intersect_key($translation['nodes']['device']['style'], array_flip(['stroke', 'boxShadow'])))->toBe([
                'stroke' => '0px_2px_0px_0px_var(--fl-neutral-200),-2px_0px_0px_0px_var(--fl-neutral-200),2px_0px_0px_0px_var(--fl-neutral-200)',
                'boxShadow' => '0px_-4px_20px_0px_#0000001a',
            ])
            ->and($translation['nodes']['dashed']['style'])->toMatchArray(['borderWidth' => 'thin', 'borderStyle' => 'dashed'])
            ->and($codes($translation, 'dashed'))->toContain('translate.stroke.overlap')
            ->and($translation['nodes']['row']['style'])->toMatchArray(['stroke' => '0px_-0.5px_0px_0px_var(--fl-neutral-200)', 'paddingY' => 'space-32'])
            ->and($translation['nodes']['row']['style'])->not->toHaveKey('borderWidthBottom')
            ->and($translation['nodes']['hairline']['style'])->toMatchArray(['outlineWidth' => '0.5px', 'outlineInset' => '0.5px', 'paddingAll' => 'space-8']);
    });

    it('gives the padding the width of a stroke Figma keeps out of the layout, so the box keeps its size (S4)', function () use ($translate, $codes, $rgba) {
        $stroke = ['strokes' => [['type' => 'SOLID', 'color' => $rgba(1, 1, 1)]], 'strokeWeight' => 4];
        $padding = ['paddingTop' => 16, 'paddingRight' => 24, 'paddingBottom' => 16, 'paddingLeft' => 24];
        $translation = $translate(
            fl_fg_node('FRAME', 'Inside', ['layoutMode' => 'HORIZONTAL', 'strokeAlign' => 'INSIDE'] + $padding + $stroke),
            fl_fg_node('FRAME', 'Laid out', ['layoutMode' => 'HORIZONTAL', 'strokeAlign' => 'INSIDE', 'strokesIncludedInLayout' => true] + $padding + $stroke),
            fl_fg_node('FRAME', 'Outside', ['layoutMode' => 'HORIZONTAL', 'strokeAlign' => 'OUTSIDE'] + $padding + $stroke),
            fl_fg_node('FRAME', 'Bar', ['layoutMode' => 'HORIZONTAL', 'individualStrokeWeights' => ['top' => 0, 'right' => 0, 'bottom' => 4, 'left' => 0]] + $padding + $stroke),
        );
        $style = static function (string $id) use ($translation): array {
            $style = array_intersect_key($translation['nodes'][$id]['style'], array_flip(['paddingAll', 'paddingY', 'paddingX', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'borderWidth', 'borderWidthBottom']));
            ksort($style);

            return $style;
        };

        // The padding is its variable's length less the stroke: space/16 less 4 px is 12 px, the step 3, a length that
        // follows no Brand token (the info translate.spacing.inset); a stroke laid out keeps the tokens.
        expect($style('inside'))->toBe(['borderWidth' => 'thick', 'paddingX' => '5', 'paddingY' => '3'])
            ->and(array_values(array_filter($translation['nodes']['inside']['decisions'], static fn (array $d): bool => $d['group'] === 'paddingY'))[0])->toMatchArray(['rule' => 'figma.spacing', 'figma' => 12.0, 'measure' => 12.0])
            ->and($codes($translation, 'inside'))->toBe(['translate.spacing.inset', 'translate.spacing.inset'])
            ->and($style('laidOut'))->toBe(['borderWidth' => 'thick', 'paddingX' => 'space-24', 'paddingY' => 'space-16'])
            ->and($style('outside'))->toBe(['borderWidth' => 'thick', 'paddingX' => '5', 'paddingY' => '3'])
            ->and($codes($translation, 'outside'))->toBe(['translate.stroke.align', 'translate.spacing.inset', 'translate.spacing.inset'])
            ->and($style('bar'))->toBe(['borderWidthBottom' => 'thick', 'paddingBottom' => '3', 'paddingLeft' => 'space-24', 'paddingRight' => 'space-24', 'paddingTop' => 'space-16']);
    });

    it('draws a stroke on some sides with the axes\' or the sides\' width groups (S4), and reports a text stroke', function () use ($translate, $codes, $rgba, $text) {
        $stroke = ['strokes' => [['type' => 'SOLID', 'color' => $rgba(1, 1, 1)]], 'strokeWeight' => 1];
        $translation = $translate(
            fl_fg_node('FRAME', 'Row', ['individualStrokeWeights' => ['top' => 0, 'right' => 0, 'bottom' => 1, 'left' => 0]] + $stroke),
            fl_fg_node('FRAME', 'Corner', ['individualStrokeWeights' => ['top' => 1, 'right' => 0, 'bottom' => 0, 'left' => 3]] + $stroke),
            fl_fg_node('FRAME', 'Rule', ['individualStrokeWeights' => ['top' => 2, 'right' => 0, 'bottom' => 2, 'left' => 0]] + $stroke),
            fl_fg_node('FRAME', 'Frame', ['individualStrokeWeights' => ['top' => 1, 'right' => 4, 'bottom' => 1, 'left' => 4]] + $stroke),
            $text('Outlined', 'x', 16, $stroke),
        );
        $border = static fn (string $id): array => array_filter($translation['nodes'][$id]['style'], static fn (string $group): bool => str_starts_with($group, 'borderWidth'), ARRAY_FILTER_USE_KEY);

        expect($border('row'))->toBe(['borderWidthBottom' => 'thin'])
            ->and($translation['nodes']['row']['style']['borderColor'])->toBe('white')
            ->and(array_column($translation['nodes']['row']['decisions'], 'rule', 'group')['borderWidthBottom'])->toBe('paint.stroke_sides')
            ->and($codes($translation, 'row'))->toBe([])
            ->and($border('corner'))->toBe(['borderWidthTop' => 'thin', 'borderWidthLeft' => '3px'])
            ->and($border('rule'))->toBe(['borderWidthY' => 'medium'])
            ->and($border('frame'))->toBe(['borderWidthY' => 'thin', 'borderWidthX' => 'thick'])
            ->and($translation['nodes']['outlined']['style'])->not->toHaveKey('borderColor')
            ->and($codes($translation, 'outlined'))->toBe(['translate.stroke.text']);
    });

    it('rounds corners by their radius variables, as the Brand\'s radius tokens: equal ones as borderRadius, different ones a corner group each', function () use ($translate, $codes) {
        // A radius variable is its Brand token (BRAND-TOKENS.md phase 6); a spacing variable stays a length, exact: the
        // fixed xl of 12 px would draw a Brand radius «xl» instead.
        $translation = $translate(
            fl_fg_node('FRAME', 'Tab', ['rectangleCornerRadii' => [16, 16, 0, 0]], [], [0, 0, 300, 200]),
            fl_fg_node('FRAME', 'Tile', ['cornerRadius' => 10], [], [0, 0, 300, 200]),
            // A corner bound to a spacing variable is a declared number too (an export without scopes has no radii).
            fl_fg_node('FRAME', 'Box', ['cornerRadius' => 12, 'boundVariables' => array_fill_keys(['topLeftRadius', 'topRightRadius', 'bottomRightRadius', 'bottomLeftRadius'], ['type' => 'VARIABLE_ALIAS', 'id' => 'V:s12'])], [], [0, 0, 300, 200]),
        );
        $nodes = $translation['nodes'];

        expect($nodes['tab']['style'])->toBe(['borderRadiusTopLeft' => 'radius-16', 'borderRadiusTopRight' => 'radius-16'])
            ->and(array_unique(array_column($nodes['tab']['decisions'], 'rule')))->toBe(['figma.radius_token'])
            ->and($nodes['tab']['controls'])->toBe([])
            ->and($nodes['tile']['style'])->toBe(['borderRadius' => 'radius-10'])
            ->and($nodes['tile']['decisions'][0])->toMatchArray(['rule' => 'figma.radius_token', 'figma' => 10.0, 'measure' => 10.0, 'delta' => 0.0])
            ->and($nodes['box']['style'])->toBe(['borderRadius' => '12px'])
            ->and($codes($translation, 'box'))->toBe(['translate.radius.spacing'])
            ->and($codes($translation, 'tab'))->toBe([]);
    });

    it('draws an ellipse, and corners at half the smaller side, as full: a shape, which needs no variable', function () use ($translate) {
        $translation = $translate(
            fl_fg_node('FRAME', 'Pill', ['cornerRadius' => 9999], [], [0, 0, 120, 40]),
            fl_fg_node('FRAME', 'Chip', ['cornerRadius' => 30, 'boundVariables' => []], [], [0, 0, 120, 40]),
            fl_fg_node('ELLIPSE', 'Dot', ['fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]], [], [0, 0, 40, 40]),
        );
        $nodes = $translation['nodes'];

        expect($nodes['pill']['style'])->toBe(['borderRadius' => 'full'])
            ->and($nodes['pill']['decisions'][0])->toMatchArray(['rule' => 'paint.radius_full', 'figma' => 9999.0, 'measure' => 20.0, 'delta' => 0.0])
            ->and($nodes['chip']['style'])->toBe(['borderRadius' => 'full'])
            ->and($nodes['dot']['style'])->toMatchArray(['borderRadius' => 'full', 'bgColor' => 'black'])
            ->and($translation['issues'])->toBe([]);
    });

    it('reports a corner radius bound to no variable as contract.token, deciding no radius', function () use ($translate, $codes) {
        $translation = $translate(
            fl_fg_node('FRAME', 'Card', ['cornerRadius' => 12, 'boundVariables' => []], [], [0, 0, 300, 200]),
            fl_fg_node('FRAME', 'Tab', ['rectangleCornerRadii' => [12, 16, 0, 0], 'boundVariables' => ['topRightRadius' => ['type' => 'VARIABLE_ALIAS', 'id' => 'V:r16']]], [], [0, 0, 300, 200]),
            fl_fg_node('FRAME', 'Odd', ['cornerRadius' => 8, 'boundVariables' => array_fill_keys(['topLeftRadius', 'topRightRadius', 'bottomRightRadius', 'bottomLeftRadius'], ['type' => 'VARIABLE_ALIAS', 'id' => 'V:unknown'])], [], [0, 0, 300, 200]),
        );
        $tokens = array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === 'contract.token'));

        expect($translation['nodes']['card']['style'])->not->toHaveKey('borderRadius')
            ->and($translation['nodes']['tab']['style'])->toBe(['borderRadiusTopRight' => 'radius-16'])
            ->and($translation['nodes']['odd']['style'])->not->toHaveKey('borderRadius')
            ->and(array_column($tokens, 'node'))->toBe(['card', 'tab', 'odd'])
            ->and(array_unique(array_column($tokens, 'severity')))->toBe(['error'])
            ->and($tokens[0]['message'])->toBe('C4 · S2: the borderRadius of 12 px is bound to no number variable of the Brand\'s Figma foundations: bind one in Figma (0 needs none).')
            ->and($tokens[1]['data']['group'])->toBe('borderRadiusTopLeft')
            ->and($tokens[2]['message'])->toContain('not one of the foundations\' number variables')
            // The instruction prepare.md gives on each node (C4 · S2).
            ->and(array_map(static fn (array $i): array => [$i['data']['rule'], $i['data']['step'], $i['data']['fix']], $tokens))->toBe([
                ['C4', 'S2', 'Bind its borderRadius (12 px) to a radius variable of the Brand\'s Figma foundations (0 needs none).'],
                ['C4', 'S2', 'Bind its borderRadiusTopLeft (12 px) to a radius variable of the Brand\'s Figma foundations (0 needs none).'],
                ['C4', 'S2', 'Bind its borderRadius (8 px) to one of the foundations\' number variables.'],
            ]);
    });

    it('takes a Brand radius named like a fixed one in its place, and keeps a radius larger than half the box as Figma draws it (BRAND-TOKENS.md phase 6)', function () use ($codes) {
        // A file whose radius «xl» is 16 px, where the controls' fixed xl is Tailwind's 12 px (owner, 2026-11-21).
        $foundations = fl_fg_foundations();
        $foundations['radii'][] = ['slug' => 'xl', 'name' => 'xl', 'id' => 'V:xl', 'px' => 16];
        $model = TextTokens::sectionModel($foundations);
        $registry = RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::fromBrand($model));
        $translator = new Translator(new Vocabulary($registry, BrandCss::vars($model)), $foundations);
        $all = static fn (string $id): array => ['boundVariables' => array_fill_keys(['topLeftRadius', 'topRightRadius', 'bottomRightRadius', 'bottomLeftRadius'], ['type' => 'VARIABLE_ALIAS', 'id' => $id])];
        $translation = $translator->translate(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'HUG'], [
            fl_fg_node('FRAME', 'Card', ['cornerRadius' => 16, 'layoutSizingHorizontal' => 'FILL'] + $all('V:xl'), [], [0, 0, 300, 200]),
            // One corner bound to radius/24 on a box 40 px high: Figma draws it at 20.
            fl_fg_node('FRAME', 'Tag', ['rectangleCornerRadii' => [24, 0, 0, 0], 'layoutSizingHorizontal' => 'FILL', 'boundVariables' => ['topLeftRadius' => ['type' => 'VARIABLE_ALIAS', 'id' => 'V:r24']]], [], [0, 200, 300, 40]),
        ], [0, 0, 1000, 1000])));

        expect($translation['nodes']['card']['style'])->toBe(['borderRadius' => 'xl'])
            ->and($registry->classFor('borderRadius', 'xl'))->toBe('rounded-[var(--fl-radius-xl)]')
            ->and($translation['nodes']['card']['decisions'][0])->toMatchArray(['rule' => 'figma.radius_token', 'measure' => 16.0])
            ->and($translation['nodes']['tag']['style'])->toBe(['borderRadiusTopLeft' => '20px'])
            ->and($codes($translation, 'tag'))->toBe(['translate.radius.clamped']);
    });

    it('keeps a corner of a length that a Brand radius would take over as that length, and a «full» radius under half the box as Figma draws it', function () {
        // The library's registry: no Brand radius xl, 2xl or 3xl, so the fixed ones stand, 12, 16 and 24 px.
        $foundations = fl_fg_foundations();
        $foundations['radii'][] = ['slug' => 'full', 'name' => 'full', 'id' => 'V:full', 'px' => 24];
        $translator = new Translator(new Vocabulary(fl_fg_registry(), BrandCss::vars(TextTokens::sectionModel($foundations))), $foundations);
        $spacing = $foundations['spacing'][array_search(16, array_column($foundations['spacing'], 'px'))];
        $corners = static fn (string $id): array => ['boundVariables' => array_fill_keys(['topLeftRadius', 'topRightRadius', 'bottomRightRadius', 'bottomLeftRadius'], ['type' => 'VARIABLE_ALIAS', 'id' => $id])];
        $translation = $translator->translate(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'HUG'], [
            // 16 px through a spacing variable: a length, never the fixed 2xl a Brand radius «2xl» would redraw.
            fl_fg_node('FRAME', 'Box', ['cornerRadius' => 16, 'layoutSizingHorizontal' => 'FILL'] + $corners((string) $spacing['id']), [], [0, 0, 300, 200]),
            // A variable named full at 24 px on one corner of a 60 px high box: Figma draws 24, not a pill.
            fl_fg_node('FRAME', 'Tag', ['rectangleCornerRadii' => [24, 0, 0, 0], 'layoutSizingHorizontal' => 'FILL', 'boundVariables' => ['topLeftRadius' => ['type' => 'VARIABLE_ALIAS', 'id' => 'V:full']]], [], [0, 200, 300, 60]),
        ], [0, 0, 1000, 1000])));

        expect($translation['nodes']['box']['style'])->toBe(['borderRadius' => '16px'])
            ->and($translation['nodes']['tag']['style'])->toBe(['borderRadiusTopLeft' => '24px']);
    });

    it('refuses a padding bound to a spacing variable the Brand has no token of (C4 · F1)', function () {
        // The library's registry, which holds no space-* token of the test file.
        $translator = new Translator(new Vocabulary(fl_fg_registry(), BrandCss::vars(TextTokens::sectionModel(fl_fg_foundations()))), fl_fg_foundations());
        $box = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL', 'paddingTop' => 24, 'paddingBottom' => 24, 'paddingLeft' => 24, 'paddingRight' => 24]);
        $translation = $translator->translate((new Interpreter())->interpret(fl_fg_snap($box), 'card', 'Card'));
        $issue = array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === 'contract.token'));

        expect($translation['nodes']['section']['style'])->not->toHaveKey('paddingAll')
            ->and($issue)->toHaveCount(1)
            ->and($issue[0]['message'])->toBe('C4 · F1: the paddingAll is bound to the spacing variable «space/24», which the Brand has no token of.')
            ->and($issue[0]['data'])->toMatchArray(['rule' => 'C4', 'step' => 'F1']);
    });

    it('draws every shadow exactly, the top one first, its colour by its variable or as Figma paints it', function () use ($translate, $codes, $rgba, $shadow, $text) {
        $bound = static fn (string $variable, float $spread, array $color): array => ['type' => 'DROP_SHADOW', 'visible' => true, 'offset' => ['x' => 0, 'y' => 8], 'radius' => 24, 'spread' => $spread, 'color' => $color, 'boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => $variable]]];
        $translation = $translate(
            fl_fg_node('FRAME', 'Raised', ['effects' => [$shadow('DROP_SHADOW', 0, 10, 15, $rgba(0, 0, 0, 0.1))]]),
            // The Area Hero's devices: a shadow cast upwards, which no registry shadow draws.
            fl_fg_node('FRAME', 'Device', ['effects' => [$shadow('DROP_SHADOW', 0, -4, 20, $rgba(0, 0, 0, 0.1))]]),
            fl_fg_node('FRAME', 'Soft', ['effects' => [$shadow('DROP_SHADOW', 0, 4, 4, $rgba(0, 0, 0, 0.25)), $shadow('DROP_SHADOW', 0, 1, 2, $rgba(0, 0, 0, 0.1))]]),
            fl_fg_node('FRAME', 'Glow', ['effects' => [$shadow('DROP_SHADOW', 0, 0, 48, $rgba(0.2, 0.4, 1, 0.5))]]),
            fl_fg_node('FRAME', 'Well', ['effects' => [$shadow('INNER_SHADOW', 0, 2, 4, $rgba(0, 0, 0, 0.05))]]),
            fl_fg_node('FRAME', 'Inked', ['effects' => [$bound('V:ink', 4, $rgba(0.0196, 0.1059, 0.1137, 1))]]),
            fl_fg_node('FRAME', 'Faint', ['effects' => [$bound('V:ink', 0, $rgba(0.0196, 0.1059, 0.1137, 0.5))]]),
            fl_fg_node('FRAME', 'Stray', ['effects' => [$bound('V:nope', 0, $rgba(0, 0, 0, 1))]]),
            $text('Lifted', 'x', 16, ['effects' => [$shadow('DROP_SHADOW', 0, 2, 4, $rgba(0, 0, 0, 0.2))]]),
        );
        $nodes = $translation['nodes'];

        expect($nodes['raised']['style'])->toBe(['boxShadow' => '0px_10px_15px_0px_#0000001a'])
            ->and($nodes['raised']['decisions'][0])->toMatchArray(['rule' => 'paint.shadow', 'measure' => '0px_10px_15px_0px_#0000001a', 'delta' => 0.0])
            ->and($codes($translation, 'raised'))->toBe([])
            ->and($nodes['device']['style'])->toBe(['boxShadow' => '0px_-4px_20px_0px_#0000001a'])
            // Figma lists the bottom shadow first; CSS draws the first on top.
            ->and($nodes['soft']['style'])->toBe(['boxShadow' => '0px_1px_2px_0px_#0000001a,0px_4px_4px_0px_#00000040'])
            ->and($codes($translation, 'soft'))->toBe([])
            ->and($nodes['glow']['style'])->toBe(['boxShadow' => '0px_0px_48px_0px_#3366ff80'])
            ->and($codes($translation, 'glow'))->toBe([])
            ->and($nodes['well']['style'])->toBe(['boxShadow' => 'inset_0px_2px_4px_0px_#0000000d'])
            ->and($nodes['inked']['style'])->toBe(['boxShadow' => '0px_8px_24px_4px_var(--fl-c-black-ink)'])
            ->and($nodes['faint']['style'])->toBe(['boxShadow' => '0px_8px_24px_0px_color-mix(in_srgb,var(--fl-c-black-ink)_50%,transparent)'])
            ->and($nodes['stray']['style'])->not->toHaveKey('boxShadow')
            ->and($codes($translation, 'stray'))->toBe(['contract.token'])
            ->and($nodes['lifted']['style'])->not->toHaveKey('boxShadow')
            ->and($codes($translation, 'lifted'))->toBe(['translate.shadow.text']);
    });

    it('takes a layer blur as blur and a background blur as backdropBlur, nearest at half the Figma radius', function () use ($translate, $codes) {
        $translation = $translate(
            fl_fg_node('FRAME', 'Frost', ['effects' => [['type' => 'LAYER_BLUR', 'visible' => true, 'radius' => 16]]]),
            fl_fg_node('FRAME', 'Glass', ['effects' => [['type' => 'BACKGROUND_BLUR', 'visible' => true, 'radius' => 24]]]),
        );
        $nodes = $translation['nodes'];

        expect($nodes['frost']['style'])->toBe(['blur' => 'sm'])
            ->and($nodes['frost']['decisions'][0])->toMatchArray(['rule' => 'paint.blur', 'figma' => ['radius' => 16.0, 'css' => 8.0], 'measure' => 8.0, 'delta' => 0.0])
            ->and($nodes['glass']['style'])->toBe(['backdropBlur' => 'md'])
            ->and(array_column($nodes['glass']['decisions'], 'rule'))->toBe(['paint.backdrop_blur'])
            ->and($codes($translation, 'frost'))->toBe([])
            ->and($codes($translation, 'glass'))->toBe([]);
    });

    it('draws Figma\'s Glass as its lit rim over the layer\'s own shadows, and leaves it out on a text', function () use ($translate, $codes, $rgba, $shadow, $text) {
        // The REST API gives a Glass only its type: none of its frost, refraction or light.
        $glass = ['type' => 'GLASS', 'visible' => true];
        $translation = $translate(
            fl_fg_node('FRAME', 'Pill', ['effects' => [$glass]]),
            fl_fg_node('FRAME', 'Raised', ['effects' => [$shadow('DROP_SHADOW', 0, 10, 15, $rgba(0, 0, 0, 0.1)), $glass, $glass]]),
            $text('Frosted', 'x', 16, ['effects' => [$glass]]),
        );
        $nodes = $translation['nodes'];
        $messages = static fn (string $code, string $node): array => array_values(array_column(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === $code && $i['node'] === $node), 'message'));

        expect($nodes['pill']['style'])->toBe(['boxShadow' => 'inset_-1px_-1px_0px_0px_#ffffff33,inset_1px_1px_0px_0px_#ffffff4d'])
            ->and($nodes['pill']['decisions'][0])->toMatchArray(['rule' => 'paint.shadow', 'delta' => 0.0])
            ->and($messages('translate.effect.glass', 'pill'))->toBe(['“Pill” has Figma\'s Glass: drawn as its lit 1 px rim, without its frost or refraction.'])
            ->and($nodes['raised']['style'])->toBe(['boxShadow' => 'inset_-1px_-1px_0px_0px_#ffffff33,inset_1px_1px_0px_0px_#ffffff4d,0px_10px_15px_0px_#0000001a'])
            ->and($codes($translation, 'raised'))->toBe(['translate.effect.glass'])
            ->and($nodes['frosted']['style'])->not->toHaveKey('boxShadow')
            ->and($messages('translate.effect.unsupported', 'frosted'))->toBe(['“Frosted” has a glass effect in Figma, which no group draws: left out.']);
    });

    // Pre:  $color is a REST colour; $variable a colour variable id of fl_fg_foundations(), or null for none
    // Post: returns a REST gradient stop at $position, its colour bound to $variable
    $stop = static fn (array $color, float $position, ?string $variable = null): array => ['color' => $color, 'position' => $position] + ($variable === null ? [] : ['boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => $variable]]]);
    // Pre:  $type is a REST gradient type; $handles three [x, y] in the normalized box; $stops REST stops
    // Post: returns the REST gradient paint, with $extra (an opacity)
    $gradient = static fn (string $type, array $handles, array $stops, array $extra = []): array => ['type' => $type, 'gradientHandlePositions' => array_map(static fn (array $p): array => ['x' => $p[0], 'y' => $p[1]], $handles), 'gradientStops' => $stops] + $extra;
    $ink = $rgba(0.0196, 0.1059, 0.1137);
    $white = $rgba(1, 1, 1);
    // Pre:  $translation is a figma-styles@1 document
    // Post: returns the decision of node $id's bgColor
    $decision = static fn (array $translation, string $id): array => array_values(array_filter($translation['nodes'][$id]['decisions'], static fn (array $d): bool => $d['group'] === 'bgColor'))[0];

    it('keeps a gradient\'s stops with their colour variables, their alpha times the paint\'s, and its handles (Normalize)', function () use ($stop, $gradient, $ink, $rgba) {
        $paints = \celo4ever\fieldslibrary\figma\interpret\Normalize::paints([
            $gradient('GRADIENT_LINEAR', [[0, 0.5], [1, 0.5], [0, 1]], [$stop($ink, 0, 'V:ink'), $stop($rgba(1, 1, 1, 0.5), 1)], ['opacity' => 0.5]),
            $gradient('GRADIENT_RADIAL', [[0.5, 0.5]], [$stop($ink, 0), $stop($ink, 1)]),
        ]);

        expect($paints[0])->toBe(['type' => 'gradient', 'kind' => 'linear', 'stops' => [
            ['hex' => '#051b1d', 'opacity' => 0.5, 'position' => 0.0, 'variable' => 'V:ink'],
            ['hex' => '#ffffff', 'opacity' => 0.25, 'position' => 1.0, 'variable' => null],
        ], 'handles' => [[0.0, 0.5], [1.0, 0.5], [0.0, 1.0]]])
            ->and($paints[1]['handles'])->toBeNull();
    });

    it('draws a linear gradient at the angle and stop positions Figma draws in the node\'s box, its stops by their variables', function () use ($translate, $codes, $stop, $gradient, $ink, $white, $rgba, $decision) {
        $translation = $translate(
            // Left to right in a 100 × 100 box: 90deg, the CSS line is the box's width.
            fl_fg_node('FRAME', 'Fade', ['fills' => [$gradient('GRADIENT_LINEAR', [[0, 0.5], [1, 0.5], [0, 1]], [$stop($ink, 0, 'V:ink'), $stop($white, 1, 'V:white')])]], [], [0, 0, 100, 100]),
            // In a 200 × 100 box, from (50, 0) to (150, 100) px, the width handle at (0, 50) px, square to it: the
            // direction (1, 1)/√2 is 135deg. CSS's line runs through the centre (100, 50) and is 200·sin 45° + 100·cos 45°
            // = 212.13 px long; the start projects to −70.71 px from the centre, so 50 − 33.33 = 16.67 %, the middle stop
            // onto the centre, 50 %, and the end to 83.33 %. A stop at 0 opacity needs no variable: transparent.
            fl_fg_node('FRAME', 'Diagonal', ['fills' => [$gradient('GRADIENT_LINEAR', [[0.25, 0], [0.75, 1], [0, 0.5]], [$stop($ink, 0, 'V:ink'), $stop($rgba(0.0196, 0.1059, 0.1137, 0.5), 0.5, 'V:ink'), $stop($rgba(1, 1, 1, 0), 1)])]], [], [0, 0, 200, 100]),
            // A paint at 50 % multiplies every stop's alpha: 0.5 × 0.5 and 1 × 0.5. Top to bottom: 180deg.
            fl_fg_node('FRAME', 'Veil', ['fills' => [$gradient('GRADIENT_LINEAR', [[0.5, 0], [0.5, 1], [1, 0]], [$stop($rgba(0.0196, 0.1059, 0.1137, 0.5), 0, 'V:ink'), $stop($white, 1, 'V:white')], ['opacity' => 0.5])]], [], [0, 0, 100, 100]),
            // Drawn corner to corner in a square and stretched with its box to 200 × 100: the width handle (−0.5, 0.5)
            // stays square to the diagonal in the normalized box, so the colour runs along the other diagonal, as CSS's
            // "to bottom right" draws it: the normal (100, 200)/223.61 is 153.43deg, the line 178.89 px, and the corners
            // are 0 and 100 %. Read along start→end instead, it would be 116.57deg.
            fl_fg_node('FRAME', 'Stretched', ['fills' => [$gradient('GRADIENT_LINEAR', [[0, 0], [1, 1], [-0.5, 0.5]], [$stop($ink, 0, 'V:ink'), $stop($white, 1, 'V:white')])]], [], [0, 0, 200, 100]),
        );
        $nodes = $translation['nodes'];

        expect($nodes['fade']['style']['bgColor'])->toBe('linear-gradient(90deg,var(--fl-c-black-ink)_0%,var(--fl-white)_100%)')
            ->and($decision($translation, 'fade'))->toMatchArray(['rule' => 'paint.fill_gradient', 'measure' => ['head' => 'linear-gradient(90deg', 'angle' => 90.0, 'positions' => [0.0, 100.0]], 'delta' => 0.0])
            ->and($nodes['diagonal']['style']['bgColor'])->toBe('linear-gradient(135deg,var(--fl-c-black-ink)_16.67%,color-mix(in_srgb,var(--fl-c-black-ink)_50%,transparent)_50%,transparent_83.33%)')
            ->and($nodes['veil']['style']['bgColor'])->toBe('linear-gradient(180deg,color-mix(in_srgb,var(--fl-c-black-ink)_25%,transparent)_0%,color-mix(in_srgb,var(--fl-white)_50%,transparent)_100%)')
            ->and($nodes['veil']['style'])->not->toHaveKey('opacity')
            ->and($nodes['stretched']['style']['bgColor'])->toBe('linear-gradient(153.43deg,var(--fl-c-black-ink)_0%,var(--fl-white)_100%)');
        foreach (['fade', 'diagonal', 'veil', 'stretched'] as $id) {
            expect($codes($translation, $id))->toBe([], $id);
        }
    });

    it('makes a visible stop without its colour variable the error contract.token, and the gradient decides no value', function () use ($translate, $stop, $gradient, $ink, $rgba) {
        $translation = $translate(fl_fg_node('FRAME', 'Loose', ['fills' => [$gradient('GRADIENT_LINEAR', [[0, 0.5], [1, 0.5], [0, 1]], [$stop($ink, 0, 'V:ink'), $stop($rgba(1, 0, 0, 0.5), 0.4), $stop($rgba(1, 0, 0, 0), 1)])]]));
        $issues = array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['node'] === 'loose'));

        expect($translation['nodes']['loose']['style'])->not->toHaveKey('bgColor')
            ->and(array_column($issues, 'code'))->toBe(['contract.token'])
            ->and($issues[0]['severity'])->toBe('error')
            ->and($issues[0]['message'])->toBe('C4 · S2: the gradient\'s stop 2 (#ff0000 at 50 % opacity, at 40 %) is bound to no colour variable of the Brand\'s Figma foundations: bind it in Figma (a stop at 0 opacity needs none).')
            ->and($issues[0]['data'])->toMatchArray(['group' => 'bgColor', 'stop' => 2, 'figma' => '#ff0000', 'variable' => null, 'rule' => 'C4', 'step' => 'S2', 'fix' => 'Bind the gradient\'s stop 2 (#ff0000 at 50 % opacity, at 40 %) to a colour variable of the Brand\'s Figma foundations (a stop at 0 opacity needs none).']);
    });

    it('draws a radial gradient as its ellipse in % of the box and an angular one as a conic turn; a diamond and a turned ellipse are left out', function () use ($translate, $codes, $stop, $gradient, $ink, $white, $rgba) {
        $translation = $translate(
            // Figma's default radial in a 200 × 100 box: radii 100 and 50 px, half the box each way.
            fl_fg_node('FRAME', 'Halo', ['fills' => [$gradient('GRADIENT_RADIAL', [[0.5, 0.5], [1, 0.5], [0.5, 1]], [$stop($white, 0, 'V:white'), $stop($rgba(1, 1, 1, 0), 1)])]], [], [0, 0, 200, 100]),
            // Radii of 25 and 50 px along the box's axes, the first one vertical, centred at (25 %, 75 %).
            fl_fg_node('FRAME', 'Spot', ['fills' => [$gradient('GRADIENT_RADIAL', [[0.25, 0.75], [0.25, 1], [0.75, 0.75]], [$stop($ink, 0, 'V:ink'), $stop($white, 0.6, 'V:white'), $stop($white, 1, 'V:white')])]], [], [0, 0, 100, 100]),
            fl_fg_node('FRAME', 'Tilted', ['fills' => [$gradient('GRADIENT_RADIAL', [[0.5, 0.5], [0.8, 0.8], [0.4, 0.6]], [$stop($ink, 0, 'V:ink'), $stop($white, 1, 'V:white')])]], [], [0, 0, 100, 100]),
            // The start towards the right (90deg), turning clockwise towards the bottom: the quarter is at 25 %.
            fl_fg_node('FRAME', 'Dial', ['fills' => [$gradient('GRADIENT_ANGULAR', [[0.5, 0.5], [1, 0.5], [0.5, 1]], [$stop($ink, 0, 'V:ink'), $stop($white, 0.25, 'V:white'), $stop($ink, 1, 'V:ink')])]], [], [0, 0, 100, 100]),
            // Mirrored handles turn counter-clockwise: the same turn read backwards, so the quarter is at 75 %.
            fl_fg_node('FRAME', 'Mirror', ['fills' => [$gradient('GRADIENT_ANGULAR', [[0.5, 0.5], [1, 0.5], [0.5, 0]], [$stop($ink, 0, 'V:ink'), $stop($white, 0.25, 'V:white'), $stop($ink, 1, 'V:ink')])]], [], [0, 0, 100, 100]),
            // Stretched to 200 × 100 the turn is uneven between its stops; the quarter still draws at the bottom.
            fl_fg_node('FRAME', 'Wide dial', ['fills' => [$gradient('GRADIENT_ANGULAR', [[0.5, 0.5], [1, 0.5], [0.5, 1]], [$stop($ink, 0, 'V:ink'), $stop($white, 0.25, 'V:white'), $stop($ink, 1, 'V:ink')])]], [], [0, 0, 200, 100]),
            fl_fg_node('FRAME', 'Gem', ['fills' => [$gradient('GRADIENT_DIAMOND', [[0.5, 0.5], [1, 0.5], [0.5, 1]], [$stop($ink, 0, 'V:ink'), $stop($white, 1, 'V:white')])]]),
        );
        $nodes = $translation['nodes'];
        $warning = static fn (string $id): array => array_values(array_filter($translation['issues'], static fn (array $i): bool => $i['node'] === $id))[0];

        expect($nodes['halo']['style']['bgColor'])->toBe('radial-gradient(50%_50%_at_50%_50%,var(--fl-white)_0%,transparent_100%)')
            ->and($nodes['spot']['style']['bgColor'])->toBe('radial-gradient(50%_25%_at_25%_75%,var(--fl-c-black-ink)_0%,var(--fl-white)_60%,var(--fl-white)_100%)')
            ->and($nodes['dial']['style']['bgColor'])->toBe('conic-gradient(from_90deg_at_50%_50%,var(--fl-c-black-ink)_0%,var(--fl-white)_25%,var(--fl-c-black-ink)_100%)')
            ->and($nodes['mirror']['style']['bgColor'])->toBe('conic-gradient(from_90deg_at_50%_50%,var(--fl-c-black-ink)_0%,var(--fl-white)_75%,var(--fl-c-black-ink)_100%)')
            ->and($nodes['wideDial']['style']['bgColor'])->toBe('conic-gradient(from_90deg_at_50%_50%,var(--fl-c-black-ink)_0%,var(--fl-white)_25%,var(--fl-c-black-ink)_100%)')
            ->and($codes($translation, 'wideDial'))->toBe(['translate.fill.gradient_stretched'])
            ->and($nodes['tilted']['style'])->not->toHaveKey('bgColor')
            ->and($warning('tilted'))->toMatchArray(['code' => 'translate.fill.gradient', 'severity' => 'warning'])
            ->and($warning('tilted')['message'])->toContain('CSS cannot turn')
            ->and($nodes['gem']['style'])->not->toHaveKey('bgColor')
            ->and($warning('gem'))->toMatchArray(['code' => 'translate.fill.gradient', 'severity' => 'warning'])
            ->and($warning('gem')['message'])->toBe('A diamond gradient has no CSS equivalent (CSS draws linear, radial and conic gradients): it is left out.');
        foreach (['halo', 'spot', 'dial', 'mirror'] as $id) {
            expect($codes($translation, $id))->toBe([], $id);
        }
    });

    it('reports a text painted with a gradient, which a text colour cannot draw, instead of losing it', function () use ($translate, $stop, $gradient, $ink, $white) {
        $fill = $gradient('GRADIENT_LINEAR', [[0, 0.5], [1, 0.5], [0, 1]], [$stop($ink, 0, 'V:ink'), $stop($white, 1, 'V:white')]);
        $result = $translate(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [fl_fg_node('TEXT', 'Title', ['characters' => 'Hi', 'fills' => [$fill]])]));
        $issue = array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'translate.text.fill'))[0] ?? null;

        expect($issue['severity'] ?? null)->toBe('warning')
            ->and($issue['node'] ?? null)->toBe('title')
            ->and($result['nodes']['title']['style'])->not->toHaveKey('textColor');
    });

    it('takes a text\'s colour from its top visible fill, warning when others lie under it', function () use ($translate, $codes, $ink, $white) {
        // REST lists fills bottom first: ink under white is a white text.
        $solid = static fn (array $color, string $variable, bool $visible = true): array => ['type' => 'SOLID', 'color' => $color, 'visible' => $visible, 'boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => $variable]]];
        $text = static fn (string $name, array $fills): array => fl_fg_node('TEXT', $name, ['characters' => 'Hi', 'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16], 'fills' => $fills]);
        $result = $translate(
            $text('Stacked', [$solid($ink, 'V:ink'), $solid($white, 'V:white')]),
            $text('Hidden top', [$solid($ink, 'V:ink'), $solid($white, 'V:white', false)]),
            $text('Hidden bottom', [$solid($ink, 'V:ink', false), $solid($white, 'V:white')]),
        );
        $structure = array_column(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$text('Stacked', [$solid($ink, 'V:ink'), $solid($white, 'V:white')])]))['nodes'], null, 'id')['stacked']['text']['base'];
        $issue = array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'translate.text.fills'))[0];

        expect(array_map(static fn (string $id): string => $result['nodes'][$id]['style']['textColor'], ['stacked', 'hiddenTop', 'hiddenBottom']))->toBe(['white', 'black-ink', 'white'])
            ->and([$structure['color']['variable'], array_column($structure['fillsUnder'], 'variable')])->toBe(['V:white', ['V:ink']])
            ->and([$issue['node'], $issue['severity'], $issue['data']])->toBe(['stacked', 'warning', ['fills' => 2, 'breakpoint' => 'base']])
            ->and($issue['message'])->toBe('“Stacked” has 2 visible fills, and a text has one colour: it takes the top one, and the fill under it is left out. Keep one fill in Figma.')
            ->and([...$codes($result, 'hiddenTop'), ...$codes($result, 'hiddenBottom')])->not->toContain('translate.text.fills');
    });

    it('draws a version\'s own angle where its box differs, and a stack of paints as Figma does', function () use ($translate, $stop, $gradient, $ink, $white) {
        // The same normalized handles, corner to corner and square in the normalized box, in boxes of other shapes:
        // 180 − atan(400 / 390) = 134.27deg on Mobile, 180 − atan(400 / 1440) = 164.48deg on Desktop.
        $paint = ['fills' => [$gradient('GRADIENT_LINEAR', [[0, 0], [1, 1], [-0.5, 0.5]], [$stop($ink, 0, 'V:ink'), $stop($white, 1, 'V:white')])]];
        $version = static fn (float $width): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'FIXED'] + $paint, [], [0, 0, $width, 400]);
        $translation = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $version(390), 'Desktop' => $version(1440)]), 'banner', 'Banner'));
        // REST lists paints bottom first. A gradient over a solid colour is two layers, the top first, the colour
        // as a gradient of one colour; an opaque colour on top hides what is under it.
        $sheen = $gradient('GRADIENT_LINEAR', [[0, 0.5], [1, 0.5], [0, 1]], [$stop($white, 0, 'V:white'), $stop(['a' => 0] + $white, 1, 'V:white')]);
        $stacked = $translate(fl_fg_node('FRAME', 'Stack', ['fills' => [['type' => 'SOLID', 'color' => $ink], $sheen]]));
        $covered = $translate(fl_fg_node('FRAME', 'Stack', ['fills' => [$sheen, ['type' => 'SOLID', 'color' => $ink]]]));
        // A paint over a container's image fill cannot be its background, which Build draws under the image.
        $image = ['type' => 'IMAGE', 'imageRef' => 'img:1', 'scaleMode' => 'FILL'];
        $overMedia = $translate(fl_fg_node('FRAME', 'Stack', ['fills' => [$image, $sheen]], [fl_fg_node('TEXT', 'Note', ['characters' => 'Hi'])]));
        $underMedia = $translate(fl_fg_node('FRAME', 'Stack', ['fills' => [['type' => 'SOLID', 'color' => $ink], $image]], [fl_fg_node('TEXT', 'Note', ['characters' => 'Hi'])]));

        expect($translation['nodes']['section']['style']['bgColor'])->toBe([
            'base' => 'linear-gradient(134.27deg,var(--fl-c-black-ink)_0%,var(--fl-white)_100%)',
            'lg' => 'linear-gradient(164.48deg,var(--fl-c-black-ink)_0%,var(--fl-white)_100%)',
        ])
            ->and($stacked['nodes']['stack']['style']['bgColor'])->toBe('linear-gradient(90deg,var(--fl-white)_0%,transparent_100%),linear-gradient(0deg,var(--fl-c-black-ink)_0%,var(--fl-c-black-ink)_100%)')
            ->and(array_column($stacked['nodes']['stack']['decisions'], 'rule', 'group')['bgColor'])->toBe('paint.fill_layers')
            ->and($covered['nodes']['stack']['style']['bgColor'])->toBe('black-ink')
            ->and($overMedia['nodes']['stack']['style'])->not->toHaveKey('bgColor')
            ->and(array_column($overMedia['issues'], 'code'))->toContain('translate.fill.over_media')
            ->and($underMedia['nodes']['stack']['style']['bgColor'])->toBe('black-ink')
            ->and(array_column($underMedia['issues'], 'code'))->not->toContain('translate.fill.over_media');
    });

    it('draws a version\'s own border, resetting the width where a version drops it (J4b)', function () use ($rgba) {
        $version = static fn (array $paint, float $width): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL'], [fl_fg_node('FRAME', 'Card', $paint)], [0, 0, $width, 500]);
        $snapshot = fl_fg_set_snap(['Mobile' => $version(['strokes' => [['type' => 'SOLID', 'color' => $rgba(1, 1, 1)]], 'strokeWeight' => 1], 390), 'Desktop' => $version([], 1440)]);
        $translation = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'card', 'Card'));
        $codes = array_column($translation['issues'], 'code');

        // The colour has no neutral value, so it stays; with no width at lg it draws nothing there, and no
        // warning says it is kept.
        expect($translation['nodes']['card']['style'])->toMatchArray(['borderWidth' => ['base' => 'thin', 'lg' => 'none'], 'borderColor' => 'white'])
            ->and($codes)->not->toContain('translate.responsive.fixed_group')->not->toContain('translate.responsive.no_reset');
    });
});

describe('exact values (review A7)', function () use ($text) {
    // Pre:  $children are REST nodes
    // Post: returns the translation of a vertical root frame 1000 px wide around them
    $translate = static fn (array ...$children): array => fl_fg_translator()->translate(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'HUG'], $children, [0, 0, 1000, 1000])));
    $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];
    // Pre:  $translation is a figma-styles@1 document
    // Post: returns node $id's decision of $group
    $decision = static fn (array $translation, string $id, string $group): array => array_values(array_filter($translation['nodes'][$id]['decisions'], static fn (array $d): bool => $d['group'] === $group))[0];

    it('takes a layer\'s opacity exactly: 15 % is the exact 15%, 50 % the step 50, a translucent shape\'s alpha too', function () use ($translate, $decision, $black) {
        $translation = $translate(
            fl_fg_node('FRAME', 'Veil', ['opacity' => 0.15, 'layoutSizingHorizontal' => 'FILL']),
            fl_fg_node('FRAME', 'Half', ['opacity' => 0.5, 'layoutSizingHorizontal' => 'FILL']),
            fl_fg_node('RECTANGLE', 'Shade', ['fills' => [['type' => 'SOLID', 'opacity' => 0.7215686440467834, 'color' => $black]], 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED'], [], [0, 0, 1000, 40]),
        );
        $nodes = $translation['nodes'];

        expect($nodes['veil']['style']['opacity'])->toBe('15%')
            ->and($decision($translation, 'veil', 'opacity'))->toMatchArray(['rule' => 'paint.opacity', 'figma' => 0.15, 'measure' => 0.15, 'delta' => 0.0])
            ->and($nodes['half']['style']['opacity'])->toBe('50')
            ->and($nodes['shade']['style'])->toMatchArray(['bgColor' => 'black', 'opacity' => '72.2%'])
            ->and($decision($translation, 'shade', 'opacity')['rule'])->toBe('paint.fill_alpha')
            ->and(array_column($translation['issues'], 'code'))->not->toContain('translate.length.far');
    });

    it('takes a blur exactly at half Figma\'s radius, a radius the scale has as its step', function () use ($translate) {
        $translation = $translate(
            fl_fg_node('FRAME', 'Haze', ['effects' => [['type' => 'LAYER_BLUR', 'visible' => true, 'radius' => 12]], 'layoutSizingHorizontal' => 'FILL']),
            fl_fg_node('FRAME', 'Glass', ['effects' => [['type' => 'BACKGROUND_BLUR', 'visible' => true, 'radius' => 5]], 'layoutSizingHorizontal' => 'FILL']),
            fl_fg_node('FRAME', 'Frost', ['effects' => [['type' => 'LAYER_BLUR', 'visible' => true, 'radius' => 16]], 'layoutSizingHorizontal' => 'FILL']),
        );
        $nodes = $translation['nodes'];

        expect($nodes['haze']['style'])->toBe(['blur' => '6px'])
            ->and($nodes['glass']['style'])->toBe(['backdropBlur' => '2.5px'])
            ->and($nodes['frost']['style'])->toBe(['blur' => 'sm'])
            ->and(array_column($translation['issues'], 'code'))->not->toContain('translate.length.far');
    });

    it('keeps a size a step only when the step is that size: a 301 px height, a width near a third and a ratio near 16:9 are exact', function () use ($translate, $text) {
        $translation = $translate(
            fl_fg_node('FRAME', 'Panel', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED'], [$text('Title', 'Hi')], [0, 0, 1000, 301]),
            fl_fg_node('FRAME', 'Block', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED'], [$text('Note', 'Hi')], [0, 0, 1000, 300]),
            fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL', 'layoutSizingHorizontal' => 'FILL'], [
                fl_fg_node('FRAME', 'Third', ['layoutSizingHorizontal' => 'FIXED'], [], [0, 0, 333.33, 10]),
                fl_fg_node('FRAME', 'Narrow', ['layoutSizingHorizontal' => 'FIXED'], [], [0, 0, 330, 10]),
            ], [0, 0, 1000, 10]),
            fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']], 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED', 'targetAspectRatio' => ['x' => 177, 'y' => 100]], [], [0, 0, 1000, 565]),
            fl_fg_node('RECTANGLE', 'Video', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']], 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED', 'targetAspectRatio' => ['x' => 1600, 'y' => 900]], [], [0, 0, 1000, 562.5]),
        );
        $nodes = $translation['nodes'];

        expect($nodes['panel']['style']['minHeight'])->toBe('301px')
            ->and($nodes['block']['style']['minHeight'])->toBe('300px')
            ->and($nodes['third']['style']['imageWidth'])->toBe('1/3')
            ->and($nodes['narrow']['style']['imageWidth'])->toBe('330px')
            ->and($nodes['photo']['style']['aspectRatio'])->toBe('1.77')
            ->and($nodes['video']['style']['aspectRatio'])->toBe('video');
    });
});

describe('model', function () use ($text) {
    it('gives each content node a prop and a kit field instance, renaming handles Craft reserves', function () use ($text) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$text('Title', 'Hi', 30), $text('Type', 't'), $text('Title copy', 'x')]));
        $content = (new Modeler())->model($structure, ['props' => ['titleCopy' => ['kind' => 'richText', 'label' => 'Intro']]]);

        expect(array_map(static fn (array $p): array => [$p['kind'], $p['handle'], $p['label']], $content['props']))->toBe([
            'title' => ['text', 'headline', 'Title'],
            'type' => ['text', 'kind', 'Type'],
            'titleCopy' => ['richText', 'titleCopy', 'Intro'],
        ])
            ->and(array_column($content['contentModel']['fields'], 'field'))->toBe(['fl_simpleLabel', 'fl_simpleLabel', 'fl_simple_rich_text'])
            ->and($content['contentModel']['entryType'])->toBe(['handle' => 'fl_test_module', 'name' => 'Test'])
            ->and($content['contentModel']['presetField'])->toBe(['handle' => 'fl_test_dropdown', 'name' => 'Test Style']);
    });
});

describe('fields by declaration (D11, J5)', function () use ($text) {
    // Pre:  $tree is a REST node; $definitions the set's component property definitions
    // Post: returns the structure of a declared file's one-variant snapshot of $tree
    $declared = static function (array $tree, array $definitions, array $components = [], array $sets = []): array {
        $snapshot = fl_fg_snap($tree, $components, $sets);
        $snapshot['root']['definitions'] = $definitions;

        return (new Interpreter())->interpret($snapshot, 'card', 'Card');
    };
    $definitions = [
        'Title#1:0' => ['type' => 'TEXT', 'default' => 'Hello'],
        'Note#2:0' => ['type' => 'TEXT', 'default' => 'Hi'],
        'Show note#3:0' => ['type' => 'BOOLEAN', 'default' => true],
        'Breakpoint' => ['type' => 'VARIANT', 'default' => 'Desktop', 'options' => ['Desktop', 'Mobile']],
    ];

    it('names a text\'s field after its property, shares it between its layers and gives a boolean visibility a switch', function () use ($text, $declared, $definitions) {
        $root = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL'], [
            $text('Heading', 'Hello', 40, ['componentPropertyReferences' => ['characters' => 'Title#1:0']]),
            $text('Caption', 'Hello', 12, ['componentPropertyReferences' => ['characters' => 'Title#1:0']]),
            $text('Small print', 'Hi', 14, ['componentPropertyReferences' => ['characters' => 'Note#2:0', 'visible' => 'Show note#3:0']]),
            $text('Loose', 'Loose text', 14),
        ]);
        $structure = $declared($root, $definitions);
        $content = (new Modeler())->model($structure);
        $props = $content['props'];

        expect($structure['properties'])->toBe([
            'Title#1:0' => ['type' => 'TEXT', 'label' => 'Title', 'default' => 'Hello'],
            'Note#2:0' => ['type' => 'TEXT', 'label' => 'Note', 'default' => 'Hi'],
            'Show note#3:0' => ['type' => 'BOOLEAN', 'label' => 'Show note', 'default' => true],
        ])
            ->and(array_map(static fn (array $p): array => [$p['kind'], $p['handle'], $p['label'], $p['nodes'] ?? [$p['node']]], $props))->toBe([
                'heading' => ['text', 'headline', 'Title', ['heading', 'caption']],
                'showNote' => ['switch', 'showNote', 'Show note', ['smallPrint']],
                'smallPrint' => ['text', 'note', 'Note', ['smallPrint']],
                'loose' => ['text', 'loose', 'Loose', ['loose']],
            ])
            ->and($props['showNote']['placeholder'])->toBeTrue()
            ->and(array_column($content['contentModel']['fields'], 'field', 'handle'))->toBe(['headline' => 'fl_simpleLabel', 'showNote' => 'fl_light_switch', 'note' => 'fl_simpleLabel', 'loose' => 'fl_simpleLabel']);

        $styles = fl_fg_translator()->translate($structure);
        $template = PackageBuilder::build($structure, $styles, $content, 'x')['templates/default.twig'];
        $manifest = PackageBuilder::build($structure, $styles, $content, 'x')['component.php'];

        expect($template)->toContain("{% if c.visible('caption') and p.heading is not empty %}")
            ->and($template)->toContain("{{ fl.inlineIn(p.heading|nl2br, c, 'caption') }}</{{ c.tag('caption') }}>")
            ->and($template)->toContain("{% if c.visible('smallPrint') and p.showNote and p.smallPrint is not empty %}")
            ->and($manifest)->toContain("'type' => 'custom'")->toContain("'source' => 'showNote'");
    });

    it('keys a switch apart from the layer it shows when both take one name, in a list too', function () use ($text, $declared) {
        $image = static fn (string $name, string $property): array => fl_fg_node('RECTANGLE', $name, ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL']], 'componentPropertyReferences' => ['visible' => $property]]);
        $tile = static fn (int $i): array => fl_fg_node('INSTANCE', "Tile {$i}", ['layoutMode' => 'VERTICAL', 'componentId' => 'c:tile'], [$image('Logo', 'Logo#5:0'), $text('Label', "Tile {$i}", 16)]);
        $root = fl_fg_node('COMPONENT', 'Gallery', ['layoutMode' => 'VERTICAL'], [$image('Image', 'Image#4:0'), fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL'], [$tile(1), $tile(2)])]);
        $structure = $declared($root, ['Image#4:0' => ['type' => 'BOOLEAN', 'default' => true]], ['c:tile' => ['name' => 'Tile', 'set' => null]]);
        $content = (new Modeler())->model($structure);
        $row = $content['props']['row2'];
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), $content, 'x');
        $definition = (new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('card', $files)]))->get('card');

        // Each prop keeps its field: the switch takes the free key, the image its node id.
        expect(array_map(static fn (array $p): array => [$p['kind'], $p['handle'], $p['node']], [$content['props']['image2'], $content['props']['image'], $row['items']['logo2'], $row['items']['logo']]))->toBe([
            ['switch', 'image', 'image'], ['image', 'image2', 'image'], ['switch', 'logo', 'logo'], ['image', 'logo2', 'logo'],
        ])
            ->and(array_column($content['contentModel']['fields'], 'kit', 'handle'))->toBe(['image' => 'switch', 'image2' => 'image', 'fl_card_row' => 'list'])
            ->and(array_column($content['contentModel']['lists'][0]['fields'], 'kit', 'handle'))->toBe(['logo' => 'switch', 'logo2' => 'image', 'label' => 'text'])
            ->and($row['placeholder'])->toBe([['logo2' => true, 'label' => 'Tile 1'], ['logo2' => true, 'label' => 'Tile 2']])
            ->and($files['templates/default.twig'])->toContain("{% if c.visible('image') and p.image2 %}{% include '_fl/_fragments/image.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: 'image', asset: p.image} only %}")
            ->and($files['templates/default.twig'])->toContain("{% if c.visible('logo') and item.logo2 %}{% include '_fl/_fragments/image.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: 'logo', key: loop.index, asset: item.logo} only %}")
            ->and(array_map(static fn (array $p): string => $p['source'], $definition->props()))->toBe(['image2' => 'image', 'image' => 'image2', 'row2' => 'fl_card_row', 'row2.logo2' => 'logo', 'row2.logo' => 'logo2', 'row2.label' => 'label']);
    });

    it('makes a list of instances of one component only, named after its frame and its item after the component', function () use ($text, $declared) {
        $item = static fn (int $i): array => fl_fg_node('INSTANCE', "Plan {$i}", ['layoutMode' => 'VERTICAL', 'componentId' => '5:1'], [$text('Label', "Plan {$i}", 16, ['componentPropertyReferences' => ['characters' => 'Label#7:0']])]);
        $numbered = static fn (int $i): array => fl_fg_node('FRAME', "Card {$i}", ['layoutMode' => 'VERTICAL'], [$text('Body', "Card {$i}", 16)]);
        $root = fl_fg_node('COMPONENT', 'Pricing', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Plans', ['layoutMode' => 'HORIZONTAL'], [$item(1), $item(2), $item(3)]),
            fl_fg_node('FRAME', 'Notes', ['layoutMode' => 'HORIZONTAL'], [$numbered(1), $numbered(2)]),
        ]);
        $structure = $declared($root, [], ['5:1' => ['name' => 'Size=Large', 'set' => '5:0']], ['5:0' => ['name' => 'Card / Plan']]);
        $content = (new Modeler())->model($structure);
        $lists = array_values(array_filter($structure['nodes'], static fn (array $n): bool => isset($n['list'])));

        expect(array_map(static fn (array $n): array => [$n['id'], $n['label'], $n['list']['label'], count($n['list']['items'])], $lists))->toBe([['cardPlan', 'Card Plan', 'Plans', 3]])
            ->and(array_column($structure['nodes'], 'id'))->toContain('card1')->toContain('card2')
            ->and($content['props']['plans2']['items']['label']['label'])->toBe('Label')
            ->and(array_column($content['contentModel']['lists'], 'field'))->toBe([['handle' => 'fl_card_plans', 'name' => 'Card · Plans']]);
    });

    it('stops a list whose items are on different style options of their set, its fix the step S6 of prepare.md (C6)', function () use ($text, $declared) {
        $plan = static fn (string $componentId, string $title): array => fl_fg_node('INSTANCE', 'Plan', ['layoutMode' => 'VERTICAL', 'componentId' => $componentId], [$text('Title', $title, 16, ['componentPropertyReferences' => ['characters' => 'Title#7:0']])]);
        $root = fl_fg_node('COMPONENT', 'Pricing', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Plans', ['layoutMode' => 'HORIZONTAL'], [$plan('5:1', 'Basic'), $plan('5:2', 'Premium')]),
        ]);
        $structure = $declared($root, [], ['5:1' => ['name' => 'Style=Default', 'set' => '5:0'], '5:2' => ['name' => 'Style=Featured', 'set' => '5:0']], ['5:0' => ['name' => 'Plan']]);
        $error = array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'contract.list'));
        $steps = PrepareReport::steps(['structure' => $structure, 'styles' => ['issues' => []], 'content' => ['issues' => []]]);

        expect($error)->toHaveCount(1)
            ->and($error[0]['severity'])->toBe('error')
            ->and($error[0]['data']['styles'])->toBe(['Plan|Style=Default', 'Plan|Style=Featured'])
            ->and($steps['S6'])->toContain(['instruction' => 'On “Plan”: give the items of “Plans” the same style options; or, if each is a fixed element with its own look, make each an instance of a component of its own, not of one set\'s variants.', 'severity' => 'error']);
    });

});

describe('background media (J6)', function () use ($text) {
    it('makes a container\'s image fill its background media prop, drawn as a layer behind its content', function () use ($text) {
        $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FIT'];
        $root = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Background', ['layoutMode' => 'VERTICAL', 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]], $image]], [$text('Title', 'Hello', 40)]),
        ]);
        $snapshot = fl_fg_snap($root);
        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $structure = (new Interpreter())->interpret($snapshot, 'card', 'Card');
        $styles = fl_fg_translator()->translate($structure);
        $content = (new Modeler())->model($structure);
        $files = PackageBuilder::build($structure, $styles, $content, 'x');

        expect($content['props']['background'])->toMatchArray(['kind' => 'image', 'label' => 'Background', 'background' => 'fit'])
            ->and(array_column($content['contentModel']['fields'], 'field', 'handle')['background'])->toBe('fl_image_video')
            ->and(array_column($styles['issues'], 'code'))->not->toContain('translate.fill.unsupported')
            ->and($styles['nodes']['background']['style']['bgColor'])->toBe('black')
            // The layer is a node of its own (P15), its look its values; the video fragment draws it, as the library's
            // block background: an image through the image fragment, a video as a decorative loop.
            ->and($files['templates/default.twig'])->toContain("{% include '_fl/_fragments/video.twig' with {c: c, fl: fl, meta: meta, id: 'background.background', name: 'background-background', video: p.background, mode: 'loop', layer: true, decorative: true, dims: false} only %}")
            // It follows its box's corners, as Figma paints a frame's own fill inside its radius, clip or not.
            ->and($styles['nodes']['background.background']['style'])->toBe(['position' => 'absolute', 'insetAll' => '0', 'zIndex' => '-10', 'imageWidth' => 'full', 'imageHeight' => 'full', 'borderRadius' => 'inherit', 'objectFit' => 'contain', 'pointerEvents' => 'none'])
            ->and($styles['nodes']['background']['style'])->toMatchArray(['position' => 'relative', 'isolation' => 'isolate'])
            ->and(array_keys(SampleImages::of($structure, $snapshot, static fn (string $path): ?string => $path === 'fills/r1.png' ? (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=') : null)))->toBe(['background']);
    });

    it('plays a video in a box\'s background as a decorative loop behind its content, its pause control a child of the box on top, with the media ring', function () use ($text) {
        $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
        $root = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Panel', ['layoutMode' => 'VERTICAL', 'fills' => [$image]], [$text('Title', 'Hello', 40)], [0, 0, 640, 360]),
        ]);
        $snapshot = fl_fg_snap($root);
        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $structure = (new Interpreter())->interpret($snapshot, 'card', 'Card');
        $styles = fl_fg_translator()->translate($structure);
        $files = PackageBuilder::build($structure, $styles, (new Modeler())->model($structure), 'x', ['panel' => ['ext' => 'png', 'bytes' => '']]);
        $pause = $styles['nodes']['panel.background.pause'];
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('card', $files)]);

        // The pause control and its icons are the video fragment's, with a loop slot's values: the control sits in
        // the box, beside the layer and not in it, so it takes clicks and stacks above the box's content in the
        // stacking context the box makes.
        expect($pause)->toMatchArray(['parent' => 'panel', 'tag' => 'button', 'label' => 'Pause control', 'profile' => 'button', 'focusRing' => 'media'])
            ->and($pause['style'])->toMatchArray(['position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10', 'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white', 'outlineColor' => ['focus' => 'black']])
            ->and($pause['decisions'][0]['rule'])->toBe('media.background')
            ->and($styles['nodes']['panel.background.pauseIcon'])->toMatchArray(['parent' => 'panel.background.pause', 'tag' => 'svg'])
            ->and($styles['nodes']['panel.background.resumeIcon'])->toMatchArray(['parent' => 'panel.background.pause', 'tag' => 'svg'])
            ->and($styles['nodes']['panel']['style'])->toMatchArray(['position' => 'relative', 'isolation' => 'isolate'])
            ->and($library->get('card')->node('default', 'panel.background.pause')['initial']['focusRing'] ?? null)->toBe('media')
            ->and($library->validate('card', 'default', json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)['settings'])->errors())->toBe([]);

        $dom = fl_rd_dom(fl_fg_preview('card', $files, [SampleAssets::uid('card', 'panel') => AssetView::fromElement(new FakeAsset('/uploads/loop.mp4', null, null, 1920, 1080, 'video', 'video/mp4'))]));
        $video = $dom->query('//*[@data-fl-node="panel"]/*[1]')->item(0);
        $control = $dom->query('//*[@data-fl-node="panel"]/button[@data-fl-video-pause]')->item(0);

        expect($video?->nodeName)->toBe('video')
            ->and($video->getAttribute('data-fl-node'))->toBe('panel.background')
            ->and($video->getAttribute('data-fl-video'))->toBe('loop')
            ->and($video->hasAttribute('controls'))->toBeFalse()
            ->and($control?->getAttribute('data-fl-node'))->toBe('panel.background.pause')
            ->and($control->getAttribute('aria-label'))->toBe('Pause background video')
            ->and($control->getAttribute('aria-controls'))->toBe($video->getAttribute('id'));
    });

    it('puts the pause control of a background layer\'s loop in the layer\'s parent, after the content drawn over the layer (J6)', function () use ($text) {
        $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
        $black = ['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]];
        // A footer's backdrop covers it, and its opaque panel is drawn over the backdrop and the stacking context the
        // backdrop's media gives it.
        $root = fl_fg_node('COMPONENT', 'Footer', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Backdrop', ['fills' => [$image], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM']], [], [0, 0, 640, 360]),
            fl_fg_node('FRAME', 'Panel', ['layoutMode' => 'VERTICAL', 'fills' => [$black]], [$text('Title', 'Hello', 40)], [0, 0, 640, 360]),
        ], [0, 0, 640, 360]);
        $snapshot = fl_fg_snap($root);
        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $structure = (new Interpreter())->interpret($snapshot, 'footer', 'Footer');
        $styles = fl_fg_translator()->translate($structure);
        $files = PackageBuilder::build($structure, $styles, (new Modeler())->model($structure), 'x', ['backdrop' => ['ext' => 'png', 'bytes' => '']]);
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('footer', $files)]);
        $root = $structure['root'];
        $pause = $styles['nodes']['backdrop.background.pause'];

        // The control sits in the footer beside the panel, at the footer's corner, the panel holding no media; it keeps
        // the media ring of its loop's box.
        expect($pause['parent'])->toBe($root)
            ->and($pause['style'])->toMatchArray(['position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10'])
            ->and($styles['nodes']['backdrop.background']['parent'])->toBe('backdrop')
            ->and($library->get('footer')->node('default', 'backdrop.background.pause')['initial']['focusRing'] ?? null)->toBe('media')
            ->and($library->validate('footer', 'default', json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)['settings'])->errors())->toBe([]);

        $dom = fl_rd_dom(fl_fg_preview('footer', $files, [SampleAssets::uid('footer', 'backdrop') => AssetView::fromElement(new FakeAsset('/uploads/loop.mp4', null, null, 1920, 1080, 'video', 'video/mp4'))]));
        $video = $dom->query('//*[@data-fl-node="backdrop"]/video')->item(0);
        $children = iterator_to_array($dom->query("//*[@data-fl-node=\"{$root}\"]/*"));
        $last = end($children);

        // The backdrop draws its video alone; the footer draws the control last, after the panel, so it paints above.
        expect($video?->getAttribute('data-fl-video'))->toBe('loop')
            ->and($dom->query('//*[@data-fl-node="backdrop"]//button')->length)->toBe(0)
            ->and($dom->query('//button[@data-fl-video-pause]')->length)->toBe(1)
            ->and($last->getAttribute('data-fl-node'))->toBe('backdrop.background.pause')
            ->and($last->getAttribute('aria-controls'))->toBe($video->getAttribute('id'))
            ->and($last->getAttribute('aria-label'))->toBe('Pause background video');
    });

    it('gives a background loop\'s pause control the bottom-left corner when the box holds media of its own, whose loop has the bottom-right (J6)', function () use ($text) {
        $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
        $card = static fn (array $content): array => fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Tile', ['layoutMode' => 'VERTICAL', 'paddingLeft' => 20, 'paddingRight' => 20, 'paddingTop' => 20, 'paddingBottom' => 20, 'fills' => [$image]], $content, [0, 0, 640, 360]),
        ], [0, 0, 640, 360]);
        $pauses = static function (array $root): array {
            $snapshot = fl_fg_snap($root);
            $snapshot['fills'] = ['r1' => 'fills/r1.png'];
            $styles = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'card', 'Card'));

            return array_map(static fn (array $node): array => array_intersect_key($node['style'], array_flip(['left', 'right'])), array_filter($styles['nodes'], static fn (string $id): bool => str_ends_with($id, '.pause'), ARRAY_FILTER_USE_KEY));
        };

        // A tile framing a screenshot, an image whose field takes a video, as Ilumnia's steps do; with a text alone,
        // the tile's control keeps the bottom-right.
        expect($pauses($card([fl_fg_node('RECTANGLE', 'Screenshot', ['fills' => [$image]], [], [20, 20, 600, 320])]))['tile.background.pause'])->toBe(['left' => '3'])
            ->and($pauses($card([$text('Title', 'Hello', 40)]))['tile.background.pause'])->toBe(['right' => '3']);
    });

    $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
    $black = ['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]];
    $padded = ['paddingTop' => 40, 'paddingBottom' => 40, 'paddingLeft' => 40, 'paddingRight' => 40];
    // Pre:  $root are the footer's props in one version, $panel its panel's, $more the children drawn after the panel
    // Post: returns that version of a footer whose backdrop covers it, with a panel stretched across it in its flow
    $footer = static fn (array $root, array $panel, array $more = []): array => fl_fg_node('COMPONENT', 'Footer', $root + ['layoutMode' => 'VERTICAL'], [
        fl_fg_node('FRAME', 'Backdrop', ['fills' => [$image], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM']], [], [0, 0, 640, 360]),
        fl_fg_node('FRAME', 'Panel', $panel + ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'fills' => [$black]], [], [0, 0, 640, 360]),
        ...$more,
    ], [0, 0, 640, 360]);
    // Pre:  $snapshot is a figma-snapshot@1 whose image fills are r1; $layer a background layer's node
    // Post: returns [its visibility, its pause control's, the breakpoints media.covered names] in the translation
    $covered = static function (array $snapshot, string $layer): array {
        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $nodes = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'footer', 'Footer'))['nodes'];
        $decision = array_values(array_filter($nodes[$layer]['decisions'], static fn (array $d): bool => $d['rule'] === 'media.covered'));

        return [$nodes[$layer]['style']['visibility'] ?? null, $nodes["{$layer}.pause"]['style']['visibility'] ?? null, $decision[0]['figma'] ?? null];
    };

    it('hides a background layer\'s loop and its pause control in a version whose opaque panel covers the layer\'s parent whole (J6)', function () use ($footer, $covered, $padded) {
        $snapshot = fl_fg_set_snap(['Mobile' => $footer([], []), 'Desktop' => $footer($padded, [])]);

        // In Mobile the panel fills the footer, which has no padding: nothing of the backdrop shows there. In Desktop
        // the footer's padding shows the backdrop around the panel.
        expect($covered($snapshot, 'backdrop.background'))->toBe([['base' => 'hidden', 'lg' => 'visible'], ['base' => 'hidden', 'lg' => 'visible'], ['base' => 'panel']]);

        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $structure = (new Interpreter())->interpret($snapshot, 'footer', 'Footer');
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x', ['backdrop' => ['ext' => 'png', 'bytes' => '']]);
        $dom = fl_rd_dom(fl_fg_preview('footer', $files, [SampleAssets::uid('footer', 'backdrop') => AssetView::fromElement(new FakeAsset('/uploads/loop.mp4', null, null, 1920, 1080, 'video', 'video/mp4'))]));
        $classes = static fn (?DOMNode $node): array => $node instanceof DOMElement ? explode(' ', $node->getAttribute('class')) : [];

        // The page draws the video and its control, each hidden below lg, where the runtime's observer never finds the
        // video in view, so it neither loads nor plays.
        expect($classes($dom->query('//*[@data-fl-node="backdrop"]/video')->item(0)))->toContain('max-lg:hidden!')
            ->and($classes($dom->query('//button[@data-fl-video-pause]')->item(0)))->toContain('max-lg:hidden!');
    });

    it('keeps a background layer\'s loop and its pause control wherever its later siblings leave some of it to see (J6)', function (array $root, array $panel, bool $note) use ($footer, $covered, $padded, $text) {
        $more = $note ? [$text('Note', 'Hi', 16)] : [];
        $snapshot = fl_fg_set_snap(['Mobile' => $footer($root, $panel, $more), 'Desktop' => $footer($padded, $panel, $more)]);

        expect($covered($snapshot, 'backdrop.background'))->toBe([null, null, null]);
    })->with([
        'a footer with padding' => [['paddingTop' => 8], [], false],
        'a translucent panel' => [[], ['fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1], 'opacity' => 0.9]]], false],
        'a rounded panel' => [[], ['cornerRadius' => 12], false],
        'a panel that multiplies with what is under it' => [[], ['blendMode' => 'MULTIPLY'], false],
        'a panel beside another child in the flow' => [[], [], true],
        'a panel hugging its content in a footer of fixed height' => [['layoutSizingVertical' => 'FIXED'], [], false],
    ]);

    it('hides a background layer\'s loop under an opaque layer placed over its parent whole, and a box\'s own under its only child filling it (J6)', function () use ($covered, $image, $black, $padded, $text) {
        $shaded = fl_fg_snap(fl_fg_node('COMPONENT', 'Footer', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Backdrop', ['fills' => [$image], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM']], [], [0, 0, 640, 360]),
            $text('Title', 'Hello', 40),
            fl_fg_node('RECTANGLE', 'Shade', ['fills' => [$black], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM']], [], [0, 0, 640, 360]),
        ], [0, 0, 640, 360]));
        $card = static fn (array $tile): array => fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Tile', ['layoutMode' => 'VERTICAL', 'fills' => [$image]] + $tile, [
                fl_fg_node('FRAME', 'Cover', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'fills' => [$black]], [$text('Title', 'Hello', 40)], [0, 0, 640, 360]),
            ], [0, 0, 640, 360]),
        ], [0, 0, 640, 360]);

        // The shade hides the backdrop in the one version; the tile's padding shows its own image around the cover
        // in Desktop.
        expect($covered($shaded, 'backdrop.background'))->toBe(['hidden', 'hidden', ['base' => 'shade']])
            ->and($covered(fl_fg_set_snap(['Mobile' => $card([]), 'Desktop' => $card($padded)]), 'tile.background'))->toBe([['base' => 'hidden', 'lg' => 'visible'], ['base' => 'hidden', 'lg' => 'visible'], ['base' => 'cover']]);
    });
});

describe('sample images (I4h)', function () {
    // Pre:  $image is a GD image; $ext is png or webp
    // Post: returns it encoded as a file of that type
    $encode = static function (\GdImage $image, string $ext): string {
        ob_start();
        $ext === 'png' ? imagepng($image, null, 9) : imagewebp($image, null, 75);

        return (string) ob_get_clean();
    };
    // Pre:  $bytes are an image file's
    // Post: returns [x, y] => [GD alpha (0 opaque to 127 transparent), rgb] of the decoded image at each point
    $probe = static function (string $bytes, array $points): array {
        $image = imagecreatefromstring($bytes);
        $out = ['size' => [imagesx($image), imagesy($image)]];
        foreach ($points as [$x, $y]) {
            $c = imagecolorat($image, $x, $y);
            $out["{$x},{$y}"] = [($c >> 24) & 0x7F, $c & 0xFFFFFF];
        }

        return $out;
    };

    it('keeps the transparency of an image it scales down: an alpha channel, a palette\'s transparent entry, a transparent colour', function () use ($encode, $probe) {
        // 2000 × 100: the left half transparent, the right half opaque red under a translucent green band.
        $rgba = imagecreatetruecolor(2000, 100);
        imagealphablending($rgba, false);
        imagesavealpha($rgba, true);
        imagefilledrectangle($rgba, 0, 0, 999, 99, imagecolorallocatealpha($rgba, 0, 0, 255, 127));
        imagefilledrectangle($rgba, 1000, 0, 1999, 99, imagecolorallocatealpha($rgba, 255, 0, 0, 0));
        imagefilledrectangle($rgba, 1000, 0, 1999, 49, imagecolorallocatealpha($rgba, 0, 255, 0, 64));
        $palette = imagecreate(2000, 100);
        imagecolorallocate($palette, 255, 0, 0);
        imagefilledrectangle($palette, 0, 0, 999, 99, imagecolortransparent($palette, imagecolorallocate($palette, 1, 2, 3)));
        $keyed = imagecreatetruecolor(2000, 100);
        imagefilledrectangle($keyed, 1000, 0, 1999, 99, imagecolorallocate($keyed, 255, 0, 0));
        imagecolortransparent($keyed, imagecolorallocate($keyed, 0, 0, 0));
        $points = [[10, 36], [1400, 60], [1400, 10]];
        $red = [0, 0xFF0000];

        $sample = SampleImages::scale($encode($rgba, 'png'), 'png');
        $png = $probe($sample, $points);
        // An RGBA PNG (colour type 6), alpha kept exactly.
        expect(ord($sample[25]))->toBe(6)
            ->and([$png['size'], $png['10,36'][0], $png['1400,60'], $png['1400,10']])->toBe([[1440, 72], 127, $red, [64, 0x00FF00]]);
        foreach (['palette' => $palette, 'transparent colour' => $keyed] as $case => $image) {
            $out = $probe(SampleImages::scale($encode($image, 'png'), 'png'), $points);
            expect([$out['size'], $out['10,36'][0], $out['1400,60']])->toBe([[1440, 72], 127, $red], $case);
        }
        if (function_exists('imagewebp')) {
            $webp = $probe(SampleImages::scale($encode($rgba, 'webp'), 'webp'), $points);
            expect([$webp['size'], $webp['10,36'][0], $webp['1400,60'][0], $webp['1400,10'][0]])->toBe([[1440, 72], 127, 0, 64]);
        }
    });

    it('scales an opaque image as imagescale() does, with or without an alpha channel, and leaves a narrow one as it is', function () use ($encode) {
        $opaque = imagecreatetruecolor(2000, 100);
        imagealphablending($opaque, false);
        imagesavealpha($opaque, true);
        imagefilledrectangle($opaque, 0, 0, 1999, 99, imagecolorallocatealpha($opaque, 10, 20, 30, 0));
        imagefilledrectangle($opaque, 500, 20, 1500, 80, imagecolorallocatealpha($opaque, 200, 100, 50, 0));
        $withAlpha = $encode($opaque, 'png');
        imagesavealpha($opaque, false);
        $withoutAlpha = $encode($opaque, 'png');
        $plain = static fn (string $bytes): string => $encode(imagescale(imagecreatefromstring($bytes), SampleImages::WIDTH), 'png');
        $narrow = $encode(imagecreatetruecolor(1440, 10), 'png');

        expect([ord($withAlpha[25]), ord($withoutAlpha[25])])->toBe([6, 2])
            ->and(SampleImages::scale($withAlpha, 'png'))->toBe($plain($withAlpha))
            ->and(SampleImages::scale($withoutAlpha, 'png'))->toBe($plain($withoutAlpha))
            ->and(SampleImages::scale($narrow, 'png'))->toBe($narrow);
    });

    it('gives figma/demo every sample\'s image as Figma has it, where the package carries it at 1440 px (#313)', function () use ($encode) {
        $run = fl_fg_run('home-hero', ...array_slice(fl_fg_fixture_case('home-hero'), 0, 2));
        $snapshot = fl_fg_snapshot('home-hero');
        $wide = $encode(imagecreatetruecolor(2000, 100), 'png');
        $read = static fn (string $path): ?string => str_starts_with($path, 'fills/') ? $wide : null;
        $originals = SampleImages::originals($run['structure'], $snapshot, $read);
        $samples = SampleImages::of($run['structure'], $snapshot, $read);

        expect($originals)->not->toBe([])
            ->and(array_keys($originals))->toBe(array_keys($samples))
            ->and(array_values(array_unique(array_map(static fn (array $o): int => imagesx(imagecreatefromstring($o['bytes'])), $originals))))->toBe([2000])
            ->and(array_values(array_unique(array_map(static fn (array $s): int => imagesx(imagecreatefromstring($s['bytes'])), $samples))))->toBe([SampleImages::WIDTH])
            ->and(array_column($originals, 'ext'))->toBe(array_column($samples, 'ext'));
    });
})->skip(!function_exists('imagecreatetruecolor'), 'GD is not installed');

describe('background media in a list (J6 Steps)', function () use ($text) {
    it('gives each list item its own background field, named after its layer, drawn in the item\'s loop at its fill\'s opacity', function () use ($text) {
        $art = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL', 'opacity' => 0.2];
        $tile = static fn (string $id): array => ['id' => $id, 'name' => 'Tile', 'type' => 'INSTANCE', 'componentId' => 'c:tile', 'layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'HUG', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 200, 'height' => 100], 'fills' => [$art], 'children' => [
            ['id' => "{$id}t", 'name' => 'Caption', 'type' => 'TEXT', 'characters' => 'Hi', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 200, 'height' => 20], 'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]],
        ]];
        $root = fl_fg_node('COMPONENT', 'Gallery', ['layoutMode' => 'HORIZONTAL'], [$tile('3:1'), $tile('3:2'), $tile('3:3')]);
        $structure = (new Interpreter())->interpret(fl_fg_snap($root, ['c:tile' => ['name' => 'Tile', 'set' => null]]), 'gallery', 'Gallery');
        $content = (new Modeler())->model($structure);
        $styles = fl_fg_translator()->translate($structure);
        $files = PackageBuilder::build($structure, $styles, $content, 'x');
        $list = array_values(array_filter($content['props'], static fn (array $p): bool => $p['kind'] === 'list'))[0];

        expect($list['items']['tile'])->toMatchArray(['kind' => 'image', 'label' => 'Tile background', 'handle' => 'tileBackground', 'background' => 'fill'])
            ->and($files['templates/default.twig'])->toContain("id: 'tile.background', name: 'tile-background-' ~ loop.index, video: item.tile,")
            ->and($styles['nodes']['tile.background']['style'])->toMatchArray(['objectFit' => 'cover', 'opacity' => '20']);
    });
});

describe('lists (I4a, C6)', function () use ($text) {
    // Pre:  $name is the instance's layer name; $title and $body its texts
    // Post: returns an instance of the component «Card» (c:card) holding them
    $card = static fn (string $name, string $title, string $body) => fl_fg_node('INSTANCE', $name, ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'], [$text('Title', $title, 20), $text('Body', $body)]);
    $components = ['c:card' => ['name' => 'Card', 'set' => null]];

    it('names the layers, lists and handles of a design in a script with no ASCII after their Figma ids, never by a counter', function () use ($text) {
        $item = static fn (string $name): array => fl_fg_node('INSTANCE', $name, ['componentId' => '5:1', 'layoutMode' => 'VERTICAL'], [$text('見出し', $name, 20)]);
        $title = $text('タイトル', 'Prices', 30);
        $frame = fl_fg_node('FRAME', '価格表', ['layoutMode' => 'VERTICAL'], [$item('プラン 1'), $item('プラン 2')]);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$title, $frame]), [], ['5:1' => ['name' => 'プラン', 'set' => null]]);
        $model = (new Modeler())->model($structure)['contentModel'];
        $of = static fn (array $layer): string => str_replace(':', 'x', $layer['id']);
        $ids = array_column($structure['nodes'], 'id');

        expect($ids)->toContain('node' . $of($title), 'node' . $of($frame), 'node5x1')
            ->and(array_intersect($ids, ['node', 'node2', 'node3']))->toBe([])
            ->and($model['lists'][0]['field']['handle'])->toBe('fl_test_component_' . str_replace(':', '_', $frame['id']))
            ->and($model['lists'][0]['entryType']['handle'])->toBe('fl_test_component_' . str_replace(':', '_', $frame['children'][0]['id']) . '_item')
            ->and(Naming::kebab(Naming::componentName('セクション / 価格表'), '12:34'))->toBe('component-12-34');
    });

    it('gives a list a handle no other Craft object of the package takes: a list «Dropdown» is no PresetField', function () use ($card, $components) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Dropdown', ['layoutMode' => 'VERTICAL'], [$card('Card 1', 'One', 'a'), $card('Card 2', 'Two', 'b')]),
            fl_fg_node('FRAME', 'Module', ['layoutMode' => 'VERTICAL'], [$card('Card 3', 'Three', 'c'), $card('Card 4', 'Four', 'd')]),
        ]), [], $components);
        $model = (new Modeler())->model($structure)['contentModel'];
        $handles = [$model['presetField']['handle'], $model['entryType']['handle'], ...array_column(array_column($model['lists'], 'field'), 'handle'), ...array_column(array_column($model['lists'], 'entryType'), 'handle')];

        expect($model['presetField']['handle'])->toBe('fl_test_dropdown')
            ->and($model['entryType']['handle'])->toBe('fl_test_module')
            ->and(array_column(array_column($model['lists'], 'field'), 'handle'))->toEqualCanonicalizing(['fl_test_dropdown2', 'fl_test_module2'])
            ->and(array_unique($handles))->toHaveCount(count($handles));
    });

    it('stops a plan whose derived Craft handle is longer than Craft stores, naming it (model.handle.long)', function () use ($card, $components) {
        $frame = 'All of the frequently asked questions with their full answers';
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', $frame, ['layoutMode' => 'VERTICAL'], [$card('Card 1', 'One', 'a'), $card('Card 2', 'Two', 'b')]),
        ]), [], $components);
        $long = array_values(array_filter((new Modeler())->model($structure)['issues'], static fn (array $i): bool => $i['code'] === 'model.handle.long'));
        $handle = 'fl_test_all_of_the_frequently_asked_questions_with_their_full_answers';

        expect(strlen($handle))->toBe(69)
            ->and(array_column($long, 'severity'))->toBe(['error'])
            ->and($long[0]['data'])->toBe(['handle' => $handle])
            ->and($long[0]['node'])->toBe('card')
            ->and($long[0]['message'])->toBe("The Craft handle “{$handle}” is 69 characters, more than the 64 Craft stores: give the list, its item component or the component a shorter name in Figma, or import it under a shorter --handle.")
            ->and(array_column((new Modeler())->model(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$card('Card 1', 'One', 'a'), $card('Card 2', 'Two', 'b')]), [], $components))['issues'], 'code'))->not->toContain('model.handle.long');
    });

    it('names the layer that keeps instances of one component side by side from being one list, and lists them as they are', function () use ($text, $card, $components) {
        $badged = fl_fg_node('INSTANCE', 'Card 2', ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'], [$text('Title', 'Two', 20), fl_fg_node('FRAME', 'Badge', ['layoutMode' => 'HORIZONTAL'], [$text('Label', 'New', 12)]), $text('Body', 'b')]);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Grid', ['layoutMode' => 'HORIZONTAL'], [$card('Card 1', 'One', 'a'), $badged, $card('Card 3', 'Three', 'c')]), [], $components);
        $warned = array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'interpret.list.differs'));
        $same = fl_fg_structure(fl_fg_node('FRAME', 'Grid', ['layoutMode' => 'HORIZONTAL'], [$card('Card 1', 'One', 'a'), $card('Card 2', 'Two', 'b')]), [], $components);

        expect(array_filter(array_column($structure['nodes'], 'list')))->toBe([])
            ->and(array_column($warned, 'severity'))->toBe(['warning'])
            ->and($warned[0]['message'])->toBe('“Card 1” and “Card 2”, instances of “Card” side by side, differ in the layer “Badge”: they are no list, so each imports as an element of its own.')
            ->and($warned[0]['data'])->toBe(['layer' => 'Badge', 'items' => ['Card 1', 'Card 2', 'Card 3'], 'figmaId' => ['base' => $badged['id']]])
            ->and(array_column($same['issues'], 'code'))->not->toContain('interpret.list.differs');
    });

    it('makes an item\'s text an inline text when any item\'s is marked, and previews each item\'s own link', function () use ($text, $components) {
        $bold = ['characterStyleOverrides' => [1, 1, 1, 1], 'styleOverrideTable' => ['1' => ['fontWeight' => 700]]];
        $linked = static fn (string $url): array => ['style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT', 'hyperlink' => ['type' => 'URL', 'url' => $url]]];
        $card = static fn (string $name, string $title, array $titleProps, string $url): array => fl_fg_node('INSTANCE', $name, ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'], [$text('Title', $title, 20, $titleProps), $text('More', 'More', 16, $linked($url))]);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Grid', ['layoutMode' => 'HORIZONTAL'], [
            $card('Card 1', 'Fast lane', [], 'https://a.test'), $card('Card 2', 'Safe lane', $bold, 'https://b.test'),
        ]), [], $components);
        // The list is named after the frame that holds the run, here the component's root.
        $list = (new Modeler())->model($structure)['props']['test'];

        expect($list['items']['title']['kind'])->toBe('inlineText')
            ->and(array_column($list['placeholder'], 'title'))->toBe([['html' => 'Fast lane'], ['html' => '<strong>Safe</strong> lane']])
            ->and(array_column(array_column($list['placeholder'], 'more'), 'url'))->toBe(['https://a.test', 'https://b.test']);
    });

    it('reports an instance swap connection and an image that differs per version, which no field holds', function () {
        $photo = static fn (string $ref): array => fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => $ref, 'scaleMode' => 'FILL']]], [], [0, 0, 300, 200]);
        $logo = fl_fg_node('INSTANCE', 'Logo', ['componentId' => 'c:logo', 'layoutMode' => 'HORIZONTAL', 'componentPropertyReferences' => ['mainComponent' => 'Brand#2:0']], [fl_fg_node('RECTANGLE', 'Mark', ['fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]])]);
        $snapshot = fl_fg_set_snap([
            'Mobile' => fl_fg_node('COMPONENT', 'Breakpoint=Mobile', ['layoutMode' => 'VERTICAL'], [$photo('phone'), $logo], [0, 0, 390, 400]),
            'Desktop' => fl_fg_node('COMPONENT', 'Breakpoint=Desktop', ['layoutMode' => 'VERTICAL'], [$photo('wide'), $logo], [0, 0, 1440, 400]),
        ], ['c:logo' => ['name' => 'Logo', 'set' => null]]);
        $snapshot['root']['definitions'] = ['Brand#2:0' => ['type' => 'INSTANCE_SWAP', 'default' => 'c:logo']];
        $issues = (new Modeler())->model((new Interpreter())->interpret($snapshot, 'hero', 'Hero'))['issues'];
        $of = static fn (string $code): array => array_column(array_filter($issues, static fn (array $i): bool => $i['code'] === $code), 'data', 'node');

        expect($of('model.field.swap'))->toBe(['logo' => ['property' => 'Brand#2:0']])
            ->and($of('model.image.versions'))->toBe(['photo' => ['images' => ['base' => 'phone', 'lg' => 'wide']]]);
    });

    it('collapses a run of instances of one component into the first, the template, named after the component, with every item\'s content', function () use ($text, $card, $components) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Grid', ['layoutMode' => 'HORIZONTAL'], [
            $text('Heading', 'Why', 30),
            $card('Card 1', 'Fast', 'a'), $card('Card 2', 'Safe', 'b'), $card('Card 3', 'Calm', 'c'),
            fl_fg_node('INSTANCE', 'Card 4', ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'], [$text('Title', 'Odd', 20)]),
        ]), [], $components);
        $nodes = array_column($structure['nodes'], null, 'id');

        expect(array_keys($nodes))->toBe(['section', 'heading', 'card', 'title', 'body', 'card4', 'title4'])
            ->and($nodes['section']['children'])->toBe(['heading', 'card', 'card4'])
            ->and($nodes['card']['label'])->toBe('Card')
            ->and($nodes['title']['parent'])->toBe('card')
            ->and($nodes['card']['list']['id'])->toBe('cards')
            ->and($nodes['card']['list']['label'])->toBe('Cards')
            ->and(array_column($nodes['card']['list']['items'], 'content'))->toBe([
                ['title' => 'Fast', 'body' => 'a'], ['title' => 'Safe', 'body' => 'b'], ['title' => 'Calm', 'body' => 'c'],
            ])
            ->and(array_column($structure['issues'], 'code'))->toContain('interpret.list.found');
    });

    it('makes instances of one component, or of one set\'s variants, a list whatever their names, but not instances of two components', function () use ($text) {
        $chip = static fn (string $name, string $component, string $label) => fl_fg_node('INSTANCE', $name, ['componentId' => $component], [$text('Label', $label)]);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL'], [
            $chip('Design', 'c:1', 'Design'), $chip('Craft', 'c:1', 'Craft'),
            $chip('Go', 'c:2', 'Go'), $chip('Stop', 'c:3', 'Stop'),
            $chip('Badge', 'c:4', 'New'), $chip('Flag', 'c:5', 'Hot'),
        ]), [], ['c:1' => ['name' => 'Chip', 'set' => null], 'c:2' => ['name' => 'Kind=A', 'set' => 's:1'], 'c:3' => ['name' => 'Kind=B', 'set' => 's:1'], 'c:4' => ['name' => 'Badge', 'set' => null], 'c:5' => ['name' => 'Flag', 'set' => null]], ['s:1' => ['name' => 'Tag']]);
        $nodes = array_column($structure['nodes'], null, 'id');

        expect($nodes['section']['children'])->toBe(['chip', 'tag', 'badge', 'flag'])
            ->and($nodes['chip']['list']['label'])->toBe('Chips')
            ->and(array_column($nodes['chip']['list']['items'], 'content'))->toBe([['label' => 'Design'], ['label' => 'Craft']])
            ->and($nodes['chip']['instance']['componentId'])->toBe('c:1')
            ->and(array_column($nodes['tag']['list']['items'], 'content'))->toBe([['label3' => 'Go'], ['label3' => 'Stop']])
            ->and(isset($nodes['badge']['list']))->toBeFalse();
    });

    it('makes no list of repeated layers that are not instances, and the validator reports them (C6)', function () use ($text) {
        $note = static fn (int $i): array => fl_fg_node('FRAME', "Note {$i}", ['layoutMode' => 'VERTICAL'], [$text('Body', "Note {$i}")]);
        $version = static fn (float $width): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'HORIZONTAL'], [$note(1), $note(2), $note(3)], [0, 0, $width, 100]);
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run(fl_fg_set_snap(['Mobile' => $version(390), 'Desktop' => $version(1440)]), 'notes', 'Notes');
        $lists = array_values(array_filter(array_column($plan['structure']['issues'], 'code'), static fn (string $code): bool => $code === 'contract.list'));

        expect(array_filter(array_column($plan['structure']['nodes'], 'list')))->toBe([])
            ->and(array_column($plan['structure']['nodes'], 'id'))->toBe(['section', 'note1', 'body', 'note2', 'body2', 'note3', 'body3'])
            ->and($lists)->toBe(['contract.list']);
    });

    it('models a list as a blocks prop whose Matrix entry type holds the template\'s content fields', function () use ($card, $text, $components) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Grid', ['layoutMode' => 'HORIZONTAL'], [$text('Title', 'Why', 30), $card('Card 1', 'Fast', 'a'), $card('Card 2', 'Safe', 'b')]), [], $components);
        $content = (new Modeler())->model($structure);
        $list = $content['props']['cards'];

        expect(array_keys($content['props']))->toBe(['title', 'cards'])
            ->and($content['props']['title']['handle'])->toBe('headline')
            ->and([$list['kind'], $list['handle'], $list['node']])->toBe(['list', 'fl_test_cards', 'card'])
            ->and(array_map(static fn (array $p): array => [$p['kind'], $p['handle']], $list['items']))->toBe(['title2' => ['text', 'title2'], 'body' => ['text', 'body']])
            ->and($list['placeholder'])->toBe([['title2' => 'Fast', 'body' => 'a'], ['title2' => 'Safe', 'body' => 'b']])
            ->and(array_column($content['contentModel']['fields'], 'kit', 'handle'))->toBe(['headline' => 'text', 'fl_test_cards' => 'list'])
            ->and($content['contentModel']['lists'])->toBe([[
                'prop' => 'cards',
                'field' => ['handle' => 'fl_test_cards', 'name' => 'Test · Cards'],
                'entryType' => ['handle' => 'fl_test_card_item', 'name' => 'Test · Card'],
                'fields' => [
                    ['handle' => 'title2', 'label' => 'Title', 'kit' => 'text', 'field' => 'fl_simpleLabel'],
                    ['handle' => 'body', 'label' => 'Body', 'kit' => 'text', 'field' => 'fl_simpleLabel'],
                ],
            ]]);
    });

    it('builds a loop over the list prop, with the item count as the editor repeat, that the plugin loads', function () use ($card, $text, $components) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Grid', ['layoutMode' => 'HORIZONTAL'], [$text('Heading', 'Why', 30), $card('Card 1', 'Fast', 'a'), $card('Card 2', 'Safe', 'b'), $card('Card 3', 'Calm', 'c')]), [], $components);
        $styles = fl_fg_translator()->translate($structure);
        $content = (new Modeler())->model($structure);
        $files = PackageBuilder::build($structure, $styles, $content, 'x');
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('test', $files)]);
        $definition = $library->get('test');
        $model = json_decode($files['content-model.json'], true);

        expect($files['templates/default.twig'])->toContain("{% for item in p.cards %}")
            ->and($files['templates/default.twig'])->toContain("{% if c.visible('title') and item.title is not empty %}")
            ->and(array_keys($definition->props()))->toBe(['heading', 'cards', 'cards.title', 'cards.body'])
            ->and($definition->props()['cards']['type'])->toBe('blocks')
            ->and($definition->editor()['repeat'])->toBe(['prop' => 'cards', 'default' => 3, 'min' => 1, 'max' => 8])
            ->and(array_column($model['lists'][0]['fields'], 'handle'))->toBe(['headline', 'body'])
            ->and($model['lists'][0]['field']['uid'])->toBe(\celo4ever\fieldslibrary\helpers\StableUid::forFigmaImport('test', 'list:cards'));
    });
});

describe('hover (I4b)', function () use ($text) {
    // A component set with State = Default | Hover: $paint fills the root, $color the title, per state.
    $states = static function (array $default, array $hover) use ($text): array {
        $tree = static fn (string $id, array $state) => ['id' => $id, 'name' => 'State=' . $state['name'], 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 400, 'height' => 200],
            'fills' => [['type' => 'SOLID', 'color' => $state['fill'] + ['a' => 1]]],
            'children' => [
                ['id' => "{$id}1", 'name' => 'Title', 'type' => 'TEXT', 'characters' => 'Hi', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 400, 'height' => 40], 'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'], 'fills' => [['type' => 'SOLID', 'color' => $state['color'] + ['a' => 1]]]],
                ...($state['extra'] ?? []),
            ]];
        $variants = [];
        foreach (['8:1' => $default + ['name' => 'Default'], '8:2' => $hover + ['name' => 'Hover']] as $id => $state) {
            $variants[] = ['nodeId' => $id, 'name' => 'State=' . $state['name'], 'properties' => ['State' => $state['name']], 'image' => "images/{$id}.png", 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree($id, $state)))];
        }

        return ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '8:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '8:0', 'name' => 'Card', 'type' => 'COMPONENT_SET', 'properties' => ['State' => ['Default', 'Hover']]],
            'variants' => $variants, 'styles' => fl_fg_style_map(), 'components' => [], 'componentSets' => []];
    };
    $white = ['r' => 1, 'g' => 1, 'b' => 1];
    $black = ['r' => 0, 'g' => 0, 'b' => 0];
    $grey = ['r' => 0.9, 'g' => 0.9, 'b' => 0.9];

    it('keeps the Default state as the version and records what the Hover state changes', function () use ($states, $white, $black, $grey) {
        $ghost = ['id' => '8:29', 'name' => 'Glow', 'type' => 'RECTANGLE', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10], 'fills' => [['type' => 'SOLID', 'color' => $black + ['a' => 1]]]];
        $structure = (new Interpreter())->interpret($states(['fill' => $white, 'color' => $black], ['fill' => $grey, 'color' => $black, 'extra' => [$ghost]]), 'card', 'Card');
        $nodes = array_column($structure['nodes'], null, 'id');

        expect($structure['versions'])->toBe(['base' => '8:1'])
            ->and($structure['source']['hoverImages'])->toBe(['base' => 'images/8:2.png'])
            ->and($nodes['section']['hover']['paint']['fills'][0]['hex'])->toBe('#e6e6e6')
            ->and(isset($nodes['title']['hover']))->toBeFalse()
            ->and($nodes['glow']['hoverOnly'])->toBeTrue()
            ->and($nodes['section']['children'])->toBe(['title', 'glow'])
            ->and(array_column($structure['issues'], 'code'))->toBe(['interpret.heading.none']);
    });

    it('takes away on hover what the hover variant no longer paints: a border turns transparent, a radius is reported', function () use ($states, $white, $black) {
        $frame = static fn (string $id, array $extra): array => ['id' => $id, 'name' => 'Panel', 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'paddingTop' => 25, 'paddingRight' => 25, 'paddingBottom' => 25, 'paddingLeft' => 25, 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 400, 'height' => 100]] + $extra;
        $ruled = ['strokes' => [['type' => 'SOLID', 'color' => $black + ['a' => 1]]], 'strokeWeight' => 1, 'cornerRadius' => 8];
        $translation = fl_fg_translator()->translate((new Interpreter())->interpret($states(['fill' => $white, 'color' => $black, 'extra' => [$frame('8:19', $ruled)]], ['fill' => $white, 'color' => $black, 'extra' => [$frame('8:29', [])]]), 'card', 'Card'));
        $style = $translation['nodes']['panel']['style'];

        expect($style['borderColor'] ?? null)->toBe(['base' => 'black', 'groupHover' => 'transparent'])
            ->and($style['borderWidth'] ?? null)->toBe('thin')
            ->and(array_column(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === 'translate.hover.unsupported'), 'data'))->toBe([['group' => 'borderRadius', 'value' => 'none', 'state' => 'groupHover']]);
    });

    it('reports what a hover changes that a look does not draw: a place, a padding, a text', function () use ($states, $white, $black, $text) {
        $badge = static fn (string $id, float $x): array => ['id' => $id, 'name' => 'Badge', 'type' => 'FRAME', 'layoutPositioning' => 'ABSOLUTE', 'absoluteBoundingBox' => ['x' => $x, 'y' => 10, 'width' => 40, 'height' => 20], 'fills' => [['type' => 'SOLID', 'color' => $black + ['a' => 1]]]];
        $panel = static fn (string $id, int $padding): array => ['id' => $id, 'name' => 'Panel', 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'paddingLeft' => $padding, 'layoutSizingHorizontal' => 'FILL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 400, 'height' => 40]];
        $structure = (new Interpreter())->interpret($states(['fill' => $white, 'color' => $black, 'extra' => [$badge('8:19', 10), $panel('8:18', 8)]], ['fill' => $white, 'color' => $black, 'extra' => [$badge('8:29', 30), $panel('8:28', 16)]]), 'card', 'Card');
        $issue = array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'interpret.look.geometry'));
        $still = (new Interpreter())->interpret($states(['fill' => $white, 'color' => $black, 'extra' => [$badge('8:19', 10)]], ['fill' => $black, 'color' => $white, 'extra' => [$badge('8:29', 10)]]), 'card', 'Card');

        expect($issue)->toHaveCount(1)
            ->and($issue[0])->toMatchArray(['severity' => 'warning', 'node' => null, 'data' => ['look' => 'hover', 'breakpoint' => 'base', 'nodes' => ['badge' => ['position'], 'panel' => ['padding']]]])
            ->and($issue[0]['message'])->toBe('On hover, Figma changes “Badge”\'s position; “Panel”\'s padding, which a look does not draw: they stay as at rest.')
            ->and(array_column($still['issues'], 'code'))->not->toContain('interpret.look.geometry');
    });

    it('draws an icon a hover swaps for another, the rest one hidden on the component\'s hover, its root the group', function () use ($states, $white, $black) {
        $arrow = static fn (string $id, string $component): array => ['id' => $id, 'name' => 'Arrow', 'type' => 'INSTANCE', 'componentId' => $component, 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED', 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 14, 'height' => 14], 'children' => [
            ['id' => "{$id}1", 'name' => 'Vector', 'type' => 'VECTOR', 'absoluteBoundingBox' => ['x' => 1, 'y' => 41, 'width' => 12, 'height' => 12], 'fills' => [['type' => 'SOLID', 'color' => $black + ['a' => 1]]]],
        ]];
        $snapshot = $states(['fill' => $white, 'color' => $black, 'extra' => [$arrow('8:19', 'c:right')]], ['fill' => $white, 'color' => $black, 'extra' => [$arrow('8:29', 'c:up')]]);
        $snapshot['components'] = ['c:right' => ['name' => 'Arrow right', 'set' => null, 'description' => 'CMS: icon'], 'c:up' => ['name' => 'Arrow up', 'set' => null, 'description' => 'CMS: icon']];
        $snapshot['icons'] = ['c:right' => 'icons/right.svg', 'c:up' => 'icons/up.svg'];
        $structure = (new Interpreter())->interpret($snapshot, 'card', 'Card');
        $svg = ['icons/right.svg' => '<svg viewBox="0 0 14 14"><path d="M1 7h12"/></svg>', 'icons/up.svg' => '<svg viewBox="0 0 14 14"><path d="M7 1v12"/></svg>'];
        $icons = \celo4ever\fieldslibrary\figma\build\Icons::of($structure, $snapshot, static fn (string $path): ?string => $svg[$path] ?? null);
        $styles = fl_fg_translator()->translate($structure);
        $twig = PackageBuilder::build($structure, $styles, (new Modeler())->model($structure), 'x', [], $icons)['templates/default.twig'];

        // Each drawing is a node (P15); the renderer makes the root the group its hover look names.
        expect(array_keys($icons))->toBe(['arrow', 'arrow@hover'])
            ->and($twig)->toContain('<svg {{ fl.attrs(c, \'arrow.drawing\', {\'aria-hidden\': \'true\'}) }} viewBox="0 0 14 14"><path d="M1 7h12"/></svg><svg {{ fl.attrs(c, \'arrow.lookDrawing\', {\'aria-hidden\': \'true\'}) }} viewBox="0 0 14 14"><path d="M7 1v12"/></svg>')
            ->and($styles['nodes']['arrow.drawing']['style'])->toBe(['size' => 'full', 'containerDisplay' => ['base' => 'block', 'groupHover' => 'none']])
            ->and($styles['nodes']['arrow.lookDrawing']['style'])->toBe(['size' => 'full', 'containerDisplay' => ['base' => 'none', 'groupHover' => 'block']])
            ->and($styles['nodes']['section']['style']['overflowY'])->toBe('clip')
            ->and($twig)->not->toContain('group/fl');
    });

    it('recolours an icon on hover through its colour, as at rest, with no box painted behind it', function () use ($states, $white, $black) {
        $arrow = static fn (string $id, array $color): array => ['id' => $id, 'name' => 'Arrow', 'type' => 'INSTANCE', 'componentId' => 'c:arrow', 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED', 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 14, 'height' => 14], 'children' => [
            ['id' => "{$id}1", 'name' => 'Vector', 'type' => 'VECTOR', 'absoluteBoundingBox' => ['x' => 1, 'y' => 41, 'width' => 12, 'height' => 12], 'fills' => [['type' => 'SOLID', 'color' => $color + ['a' => 1]]]],
        ]];
        $snapshot = $states(['fill' => $white, 'color' => $black, 'extra' => [$arrow('8:19', $black)]], ['fill' => $white, 'color' => $black, 'extra' => [$arrow('8:29', $white)]]);
        $snapshot['components'] = ['c:arrow' => ['name' => 'Arrow', 'set' => null, 'description' => 'CMS: icon']];
        $styles = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'card', 'Card'));

        expect($styles['nodes']['arrow']['style']['textColor'])->toBe(['base' => 'black', 'groupHover' => 'white'])
            ->and($styles['nodes']['arrow']['style'])->not->toHaveKey('bgColor')
            ->and(array_column($styles['issues'], 'code'))->not->toContain('translate.hover.unsupported');
    });

    it('keeps a hover-only layer\'s own opacity per breakpoint under the component hover', function () use ($white, $black) {
        $glow = static fn (string $id): array => ['id' => $id, 'name' => 'Glow', 'type' => 'RECTANGLE', 'opacity' => 0.8, 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10], 'fills' => [['type' => 'SOLID', 'color' => $black + ['a' => 1]]]];
        $tree = static fn (string $id, float $width, array $extra) => ['id' => $id, 'name' => 'Card', 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => $width, 'height' => 200], 'fills' => [['type' => 'SOLID', 'color' => $white + ['a' => 1]]], 'children' => $extra];
        $variants = [];
        foreach ([['8:1', 'Mobile', 'Default', 390, []], ['8:2', 'Mobile', 'Hover', 390, []], ['8:3', 'Desktop', 'Default', 1440, []], ['8:4', 'Desktop', 'Hover', 1440, [$glow('8:49')]]] as [$id, $bp, $state, $width, $extra]) {
            $variants[] = ['nodeId' => $id, 'name' => "Breakpoint={$bp}, State={$state}", 'properties' => ['Breakpoint' => $bp, 'State' => $state], 'image' => "images/{$id}.png", 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree($id, $width, $extra)))];
        }
        $snapshot = ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '8:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '8:0', 'name' => 'Card', 'type' => 'COMPONENT_SET', 'properties' => ['Breakpoint' => ['Mobile', 'Desktop'], 'State' => ['Default', 'Hover']]],
            'variants' => $variants, 'styles' => fl_fg_style_map(), 'components' => [], 'componentSets' => []];
        $styles = fl_fg_styles((new Interpreter())->interpret($snapshot, 'card', 'Card'));

        expect($styles['glow']['opacity'])->toBe(['base' => '0', 'groupHover' => '100', 'lg:groupHover' => '80']);
    });

    it('fades in a layer only the hover variant has, and fades out one it lacks, on the component\'s hover (P9)', function () use ($states, $white, $black) {
        $glow = ['id' => '8:29', 'name' => 'Glow', 'type' => 'RECTANGLE', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10], 'fills' => [['type' => 'SOLID', 'color' => $black + ['a' => 1]]]];
        $badge = ['id' => '8:19', 'name' => 'Badge', 'type' => 'RECTANGLE', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10], 'fills' => [['type' => 'SOLID', 'color' => $black + ['a' => 1]]]];
        $styles = fl_fg_styles((new Interpreter())->interpret($states(['fill' => $white, 'color' => $black, 'extra' => [$badge]], ['fill' => $white, 'color' => $black, 'extra' => [$glow]]), 'card', 'Card'));

        expect($styles['glow']['opacity'])->toBe(['base' => '0', 'groupHover' => '100'])
            ->and($styles['glow']['transition'])->toBe('auto')
            ->and($styles['badge']['opacity'])->toBe(['groupHover' => '0']);
    });

    it('draws a stroke\'s hover as the stroke its versions draw, never as a border (P14)', function () use ($states, $white, $black, $grey) {
        // A whole pixel on one side beside no padding: the stroke group at every version, so on the hover too.
        $row = static fn (string $id, array $colour): array => ['id' => $id, 'name' => 'Row', 'type' => 'FRAME', 'layoutMode' => 'HORIZONTAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 400, 'height' => 40], 'individualStrokeWeights' => ['top' => 0, 'right' => 0, 'bottom' => 1, 'left' => 0], 'strokes' => [['type' => 'SOLID', 'color' => $colour + ['a' => 1]]], 'children' => []];
        $styles = fl_fg_styles((new Interpreter())->interpret($states(['fill' => $white, 'color' => $black, 'extra' => [$row('8:19', $black)]], ['fill' => $white, 'color' => $black, 'extra' => [$row('8:29', $grey)]]), 'card', 'Card'));

        expect($styles['row']['stroke'])->toBe(['base' => '0px_-1px_0px_0px_var(--fl-black)', 'groupHover' => '0px_-1px_0px_0px_var(--fl-neutral-100)'])
            ->and($styles['row'])->not->toHaveKeys(['borderColor', 'borderWidthBottom']);
    });

    it('gives the root its own hover values and a child its component hover ones, each with the default transition (P9)', function () use ($states, $white, $black, $grey) {
        $structure = (new Interpreter())->interpret($states(['fill' => $white, 'color' => $black], ['fill' => $grey, 'color' => $white]), 'card', 'Card');
        $translation = fl_fg_translator()->translate($structure);
        $root = $translation['nodes']['section'];
        $title = $translation['nodes']['title'];

        expect($root['style']['bgColor'])->toBe(['base' => 'white', 'hover' => 'neutral-100'])
            ->and([$root['style']['transition'], $root['style']['transitionDuration'], $root['style']['transitionEase']])->toBe(['auto', 'fast', 'brand-out'])
            ->and($title['style']['textColor'])->toBe(['base' => 'black', 'groupHover' => 'white'])
            ->and($title['style']['transition'])->toBe('auto')
            ->and(array_column($translation['issues'], 'code'))->not->toContain('translate.hover.group');
    });

    it('times the component\'s own hover by its prototype, the layers it shows included (C9)', function () use ($states, $white, $black, $grey) {
        $glow = ['id' => '8:29', 'name' => 'Glow', 'type' => 'RECTANGLE', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10], 'fills' => [['type' => 'SOLID', 'color' => $black + ['a' => 1]]]];
        $snapshot = $states(['fill' => $white, 'color' => $black], ['fill' => $grey, 'color' => $white, 'extra' => [$glow]]);
        $snapshot['variants'][0]['tree']['interactions'] = [['trigger' => ['type' => 'ON_HOVER'], 'actions' => [['type' => 'NODE', 'destinationId' => '8:2', 'navigation' => 'CHANGE_TO', 'transition' => ['type' => 'DISSOLVE', 'duration' => 0.3, 'easing' => ['type' => 'EASE_OUT']]]]]];
        $structure = (new Interpreter())->interpret($snapshot, 'card', 'Card');
        $styles = fl_fg_styles($structure);

        expect($structure['hover'])->toBe(['transition' => ['type' => 'DISSOLVE', 'ms' => 300, 'easing' => 'EASE_OUT']])
            ->and(array_map(static fn (array $s): array => [$s['transitionDuration'], $s['transitionEase']], [$styles['section'], $styles['title'], $styles['glow']]))->toBe([['300', 'out'], ['300', 'out'], ['300', 'out']])
            ->and(isset((new Interpreter())->interpret($states(['fill' => $white, 'color' => $black], ['fill' => $grey, 'color' => $white]), 'card', 'Card')['hover']))->toBeFalse();
    });

    it('times a 400 ms prototype exactly and a 300 ms one as its step, in a preset that validates (A7)', function () use ($states, $white, $black, $grey) {
        $timed = static function (float $seconds) use ($states, $white, $black, $grey): array {
            $snapshot = $states(['fill' => $white, 'color' => $black], ['fill' => $grey, 'color' => $white]);
            $snapshot['variants'][0]['tree']['interactions'] = [['trigger' => ['type' => 'ON_HOVER'], 'actions' => [['type' => 'NODE', 'destinationId' => '8:2', 'navigation' => 'CHANGE_TO', 'transition' => ['type' => 'DISSOLVE', 'duration' => $seconds, 'easing' => ['type' => 'EASE_OUT']]]]]];

            return (new Interpreter())->interpret($snapshot, 'card', 'Card');
        };
        $structure = $timed(0.4);
        $translation = fl_fg_translator()->translate($structure);
        $duration = array_values(array_filter($translation['nodes']['section']['decisions'], static fn (array $d): bool => $d['group'] === 'transitionDuration'))[0];
        $files = PackageBuilder::build($structure, $translation, (new Modeler())->model($structure), 'x');
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('card', $files)]);
        $preset = json_decode($files['presets/default.json'], true);

        expect($translation['nodes']['section']['style']['transitionDuration'])->toBe('400ms')
            ->and($translation['nodes']['title']['style']['transitionDuration'])->toBe('400ms')
            ->and($duration)->toMatchArray(['rule' => 'prototype.transition', 'figma' => 400, 'delta' => 0.0])
            ->and(fl_fg_styles($timed(0.3))['section']['transitionDuration'])->toBe('300')
            ->and($library->validate('card', 'default', $preset['settings'])->errors())->toBe([])
            ->and(fl_fg_figma_registry()->classFor('transitionDuration', $preset['settings']['nodes']['section']['style']['transitionDuration']))->toBe('motion-safe:duration-[400ms]');
    });

    it('builds a preset with the hover value that validates against its manifest', function () use ($states, $white, $black, $grey) {
        $structure = (new Interpreter())->interpret($states(['fill' => $white, 'color' => $black], ['fill' => $grey, 'color' => $black]), 'card', 'Card');
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x');
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('card', $files)]);
        $preset = json_decode($files['presets/default.json'], true);

        expect($preset['settings']['nodes']['section']['style']['bgColor'])->toBe(['base' => 'white', 'hover' => 'neutral-100'])
            ->and($library->validate('card', 'default', $preset['settings'])->errors())->toBe([]);
    });
});

describe('tabs (J6)', function () use ($text) {
    // A set with Active = $options: a selector row of «Tab» instances (State=Selected in their own tab, white on
    // black) and a row of «Panel / <option>» frames, each visible in its own tab only, or in the tabs $shows
    // gives it (panel index => option indices). $prototype, when given, is each trigger's interaction: {trigger,
    // transition}, changing the set to the trigger's own tab.
    $tabs = static function (array $options, array $shows = [], ?array $prototype = null): array {
        $white = ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1];
        $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];
        $label = static fn (string $id, array $color): array => ['id' => $id, 'name' => 'Label', 'type' => 'TEXT', 'characters' => 'Tab', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 80, 'height' => 20], 'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'], 'fills' => [['type' => 'SOLID', 'color' => $color]]];
        $variants = [];
        foreach ($options as $i => $active) {
            $id = '8:' . ($i + 1);
            $triggers = [];
            foreach ($options as $j => $option) {
                $selected = $i === $j;
                $interactions = $prototype === null ? [] : ['interactions' => [['trigger' => ['type' => $prototype['trigger']], 'actions' => [['type' => 'NODE', 'destinationId' => '8:' . ($j + 1), 'navigation' => 'CHANGE_TO', 'transition' => $prototype['transition'] ?? null]]]]];
                $triggers[] = ['id' => "{$id}t{$j}", 'name' => 'Tab', 'type' => 'INSTANCE', 'componentId' => $selected ? 'c:sel' : 'c:def', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => $j * 100, 'y' => 0, 'width' => 100, 'height' => 40], 'fills' => [['type' => 'SOLID', 'color' => $selected ? $black : $white]], 'children' => [$label("{$id}t{$j}l", $selected ? $white : $black)]] + $interactions;
            }
            $panels = [];
            foreach ($options as $j => $option) {
                $panels[] = ['id' => "{$id}p{$j}", 'name' => "Panel / {$option}", 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'visible' => in_array($i, $shows[$j] ?? [$j], true), 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 300, 'height' => 100], 'children' => [
                    ['id' => "{$id}p{$j}b", 'name' => 'Body', 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 300, 'height' => 100], 'children' => [$label("{$id}p{$j}t", $black)]],
                ]];
            }
            $tree = ['id' => $id, 'name' => "Active={$active}", 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 300, 'height' => 140], 'children' => [
                ['id' => "{$id}r", 'name' => 'Selector row', 'type' => 'FRAME', 'layoutMode' => 'HORIZONTAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 300, 'height' => 40], 'children' => $triggers],
                ['id' => "{$id}s", 'name' => 'Panels', 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 300, 'height' => 100], 'children' => $panels],
            ]];
            $variants[] = ['nodeId' => $id, 'name' => "Active={$active}", 'properties' => ['Active' => $active], 'image' => "images/{$id}.png", 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))];
        }

        return ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '8:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '8:0', 'name' => 'Steps', 'type' => 'COMPONENT_SET', 'properties' => ['Active' => $options]],
            'variants' => $variants, 'styles' => fl_fg_style_map(),
            'components' => ['c:sel' => ['name' => 'State=Selected', 'set' => 's:tab'], 'c:def' => ['name' => 'State=Default', 'set' => 's:tab']],
            'componentSets' => ['s:tab' => ['name' => 'Tab']]];
    };
    $marks = static function (array $structure): array {
        $marks = [];
        foreach ($structure['nodes'] as $node) {
            if (isset($node['tab'])) {
                $marks[$node['id']] = $node['tab'];
            }
        }

        return $marks;
    };

    it('makes every option a tab: a panel per option, in Figma\'s order, and a trigger per option with its active look', function () use ($tabs, $marks) {
        $structure = (new Interpreter())->interpret($tabs(['Discover', 'Design', 'Develop']), 'steps', 'Steps');
        $nodes = array_column($structure['nodes'], null, 'id');
        $panels = array_values(array_filter($structure['nodes'], static fn (array $n): bool => isset($n['tab']['panel'])));
        $trigger = $nodes['tab'];

        expect($structure['tabs'])->toBe(['property' => 'Active', 'options' => ['Discover', 'Design', 'Develop'], 'activation' => 'click'])
            ->and($structure['versions'])->toBe(['base' => '8:1'])
            ->and(array_column($panels, 'label'))->toBe(['Panel / Discover', 'Panel / Design', 'Panel / Develop'])
            ->and($marks($structure))->toBe(['tab' => ['trigger' => 1], 'panelDiscover' => ['panel' => 1], 'panelDesign' => ['panel' => 2], 'panelDevelop' => ['panel' => 3]])
            ->and(count($trigger['list']['items']))->toBe(3)
            ->and($trigger['instance']['componentId'])->toBe('c:def')
            ->and($trigger['active']['paint']['fills'][0]['hex'])->toBe('#000000')
            ->and($nodes['label']['active']['text']['color']['hex'])->toBe('#ffffff')
            ->and(isset($nodes['label4']['active']))->toBeFalse()
            ->and(array_column($structure['issues'], 'code'))->toBe(['interpret.tabs.activation', 'interpret.list.found', 'interpret.heading.none']);
    });

    it('activates as the triggers\' prototype declares: on the pointer entering them, with its animation (C12, T7)', function () use ($tabs) {
        $snapshot = $tabs(['Discover', 'Design', 'Develop'], [], ['trigger' => 'MOUSE_ENTER', 'transition' => ['type' => 'DISSOLVE', 'easing' => ['type' => 'EASE_OUT'], 'duration' => 0.30000001192092896]]);
        $structure = (new Interpreter())->interpret($snapshot, 'steps', 'Steps');
        $content = (new Modeler())->model($structure);
        $styles = fl_fg_translator()->translate($structure);
        $twig = PackageBuilder::build($structure, $styles, $content, 'x')['templates/default.twig'];
        $tab = $styles['nodes']['tab']['style'];
        $panel = $styles['nodes']['panelDesign']['style'];

        expect($structure['tabs']['activation'])->toBe('hover')
            ->and($structure['tabs']['transition'])->toBe(['type' => 'DISSOLVE', 'ms' => 300, 'easing' => 'EASE_OUT', 'fade' => true])
            ->and(in_array('interpret.tabs.activation', array_column($structure['issues'], 'code'), true))->toBeFalse()
            ->and([$tab['transition'], $tab['transitionDuration'], $tab['transitionEase']])->toBe(['auto', '300', 'out'])
            ->and([$panel['transition'], $panel['transitionDuration'], $panel['transitionEase']])->toBe(['auto', '300', 'out'])
            ->and($twig)->toContain("'data-fl-tabs': true, 'data-fl-tabs-activate': 'hover'")
            // Each panel starts transparent as it appears, its own Appearing value (P15).
            ->and($panel['opacity'])->toBe(['starting' => '0'])
            ->and($styles['nodes']['panelDiscover']['style']['opacity'])->toBe(['starting' => '0'])
            ->and($twig)->not->toContain('starting:');
    });

    it('activates on a click when the prototype says so, changing at once without an animation', function () use ($tabs) {
        $structure = (new Interpreter())->interpret($tabs(['Monthly', 'Yearly'], [], ['trigger' => 'ON_CLICK']), 'plans', 'Plans');
        $styles = fl_fg_translator()->translate($structure);
        $twig = PackageBuilder::build($structure, $styles, (new Modeler())->model($structure), 'x')['templates/default.twig'];

        expect($structure['tabs'])->toBe(['property' => 'Active', 'options' => ['Monthly', 'Yearly'], 'activation' => 'click'])
            // No prototype animation: an active tab is a state change, at the Brand's base duration.
            ->and($styles['nodes']['tab']['style']['transitionDuration'])->toBe('base')
            ->and($twig)->not->toContain('data-fl-tabs-activate')
            ->and($twig)->not->toContain('starting:opacity-0');
    });

    it('with two tabs, takes the triggers in tab order: the first trigger is selected in the first tab', function () use ($tabs, $marks) {
        $structure = (new Interpreter())->interpret($tabs(['Monthly', 'Yearly']), 'plans', 'Plans');
        $nodes = array_column($structure['nodes'], null, 'id');

        expect($marks($structure))->toBe(['tab' => ['trigger' => 1], 'panelMonthly' => ['panel' => 1], 'panelYearly' => ['panel' => 2]])
            ->and($nodes['tab']['instance']['componentId'])->toBe('c:def')
            ->and($nodes['tab']['active']['paint']['fills'][0]['hex'])->toBe('#000000');
    });

    it('keeps a layer that shows in some tabs but not all as the first one\'s panel, and reports it', function () use ($tabs, $marks) {
        $structure = (new Interpreter())->interpret($tabs(['Discover', 'Design', 'Develop'], [1 => [1, 2], 2 => []]), 'steps', 'Steps');
        $issue = array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'interpret.tabs.panel'))[0];

        expect($marks($structure))->toBe(['tab' => ['trigger' => 1], 'panelDiscover' => ['panel' => 1], 'panelDesign' => ['panel' => 2]])
            ->and($issue['severity'])->toBe('warning')
            ->and($issue['data']['tabs'])->toBe([2, 3]);
    });

    it('reports what another tab changes on a layer every tab shows, and an instance whose variants read as no tab\'s trigger', function () use ($tabs, $text) {
        $snapshot = $tabs(['A', 'B', 'C', 'D']);
        $snapshot['components'] += ['c:x' => ['name' => 'Dot X', 'set' => null], 'c:y' => ['name' => 'Dot Y', 'set' => null]];
        foreach ($snapshot['variants'] as $k => $variant) {
            $snapshot['variants'][$k]['tree']['children'][] = SnapshotBuilder::trim(fl_fg_declare($text('Heading', 'Step ' . ($k + 1), 24)));
            $snapshot['variants'][$k]['tree']['children'][] = SnapshotBuilder::trim(fl_fg_declare(fl_fg_node('INSTANCE', 'Dot', ['componentId' => $k < 2 ? 'c:x' : 'c:y', 'layoutMode' => 'HORIZONTAL'], [], [0, 0, 8, 8])));
        }
        $issues = (new Interpreter())->interpret($snapshot, 'steps', 'Steps')['issues'];
        $of = static fn (string $code): array => array_column(array_filter($issues, static fn (array $i): bool => $i['code'] === $code), 'message');

        expect($of('interpret.tabs.shared'))->toBe(['Other tabs change “Heading”, a layer every tab shows: it shows the first tab\'s look and text in every tab.'])
            ->and($of('interpret.tabs.trigger'))->toBe(['“Dot” takes another variant in some tabs, but not one tab\'s own (C12): it is no trigger, and it keeps the first tab\'s look.']);
    });

    it('reports a tab\'s own versions as the component\'s, naming the tab', function () use ($text) {
        $variant = static fn (string $id, string $tab, string $bp, int $width): array => ['nodeId' => $id, 'name' => "Active={$tab}, Breakpoint={$bp}", 'properties' => ['Active' => $tab, 'Breakpoint' => $bp], 'image' => "images/{$id}.png", 'tree' => SnapshotBuilder::trim(fl_fg_declare(['id' => $id, 'name' => "Active={$tab}, Breakpoint={$bp}", 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => $width, 'height' => 100], 'children' => [$text('Title', $tab, 24)]]))];
        $snapshot = ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '8:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '8:0', 'name' => 'Steps', 'type' => 'COMPONENT_SET', 'properties' => ['Active' => ['A', 'B'], 'Breakpoint' => ['Mobile', 'Desktop']]],
            'variants' => [$variant('8:1', 'A', 'Mobile', 390), $variant('8:2', 'A', 'Desktop', 1440), $variant('8:3', 'B', 'Desktop', 1440)],
            'styles' => fl_fg_style_map(), 'components' => [], 'componentSets' => []];
        $issues = array_values(array_filter((new Interpreter())->interpret($snapshot, 'steps', 'Steps')['issues'], static fn (array $i): bool => $i['code'] === 'interpret.versions.no_mobile'));

        expect($issues)->toHaveCount(1)
            ->and($issues[0]['message'])->toStartWith('The tab “B”: There is no Mobile version')
            ->and($issues[0]['data']['tab'])->toBe('B');
    });

    it('keeps each tab\'s own switches when it merges the panels into the tabs list', function () {
        $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];
        $label = static fn (string $id, string $chars): array => ['id' => $id, 'name' => 'Title', 'type' => 'TEXT', 'characters' => $chars, 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 80, 'height' => 20], 'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'], 'fills' => [['type' => 'SOLID', 'color' => $black]]];
        $options = ['Discover', 'Design'];
        $variants = [];
        foreach ($options as $i => $active) {
            $id = '8:' . ($i + 1);
            $triggers = $panels = [];
            foreach ($options as $j => $option) {
                $triggers[] = ['id' => "{$id}t{$j}", 'name' => 'Tab', 'type' => 'INSTANCE', 'componentId' => $i === $j ? 'c:sel' : 'c:def', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => $j * 100, 'y' => 0, 'width' => 100, 'height' => 40], 'children' => [$label("{$id}t{$j}l", $option)]];
                // Only Design's panel shows its badge.
                $badge = ['id' => "{$id}p{$j}x", 'name' => 'Badge', 'type' => 'RECTANGLE', 'visible' => $j === 1, 'componentPropertyReferences' => ['visible' => 'Badge#1:0'], 'fills' => [['type' => 'SOLID', 'color' => $black]], 'absoluteBoundingBox' => ['x' => 0, 'y' => 60, 'width' => 20, 'height' => 20]];
                $panels[] = ['id' => "{$id}p{$j}", 'name' => 'Panel', 'type' => 'INSTANCE', 'componentId' => 'c:panel', 'layoutMode' => 'VERTICAL', 'visible' => $i === $j, 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 300, 'height' => 100], 'children' => [$label("{$id}p{$j}b", "{$option} services"), $badge]];
            }
            $tree = ['id' => $id, 'name' => "Active={$active}", 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 300, 'height' => 140], 'children' => [
                ['id' => "{$id}r", 'name' => 'Selector row', 'type' => 'FRAME', 'layoutMode' => 'HORIZONTAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 300, 'height' => 40], 'children' => $triggers],
                ['id' => "{$id}s", 'name' => 'Panels', 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 300, 'height' => 100], 'children' => $panels],
            ]];
            $variants[] = ['nodeId' => $id, 'name' => "Active={$active}", 'properties' => ['Active' => $active], 'image' => "images/{$id}.png", 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))];
        }
        $snapshot = ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '8:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '8:0', 'name' => 'Steps', 'type' => 'COMPONENT_SET', 'properties' => ['Active' => $options], 'definitions' => ['Badge#1:0' => ['type' => 'BOOLEAN', 'default' => false]]], 'variants' => $variants, 'styles' => fl_fg_style_map(),
            'components' => ['c:sel' => ['name' => 'State=Selected', 'set' => 's:tab'], 'c:def' => ['name' => 'State=Default', 'set' => 's:tab'], 'c:panel' => ['name' => 'Panel', 'set' => null]],
            'componentSets' => ['s:tab' => ['name' => 'Tab']]];
        $content = (new Modeler())->model((new Interpreter())->interpret($snapshot, 'steps', 'Steps'));
        $list = array_values(array_filter($content['props'], static fn (array $p): bool => $p['kind'] === 'list'))[0];
        $switchKey = array_keys(array_filter($list['items'], static fn (array $item): bool => $item['kind'] === 'switch'))[0];

        expect(array_column($list['placeholder'], $switchKey))->toBe([false, true]);
    });

    it('merges triggers and panels that are lists of one item per tab into one list «Tabs», looped twice with the runtime hooks (T5, T6)', function () {
        $white = ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1];
        $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];
        $label = static fn (string $id, string $name, string $chars, array $color): array => ['id' => $id, 'name' => $name, 'type' => 'TEXT', 'characters' => $chars, 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 80, 'height' => 20], 'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'], 'fills' => [['type' => 'SOLID', 'color' => $color]]];
        $options = ['Discover', 'Design', 'Develop'];
        $variants = [];
        foreach ($options as $i => $active) {
            $id = '8:' . ($i + 1);
            $triggers = $panels = [];
            foreach ($options as $j => $option) {
                $on = $i === $j;
                $triggers[] = ['id' => "{$id}t{$j}", 'name' => 'Tab', 'type' => 'INSTANCE', 'componentId' => $on ? 'c:sel' : 'c:def', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => $j * 100, 'y' => 0, 'width' => 100, 'height' => 40], 'fills' => [['type' => 'SOLID', 'color' => $on ? $black : $white]], 'children' => [$label("{$id}t{$j}l", 'Title', $option, $on ? $white : $black)]];
                $panels[] = ['id' => "{$id}p{$j}", 'name' => 'Panel', 'type' => 'INSTANCE', 'componentId' => 'c:panel', 'layoutMode' => 'VERTICAL', 'visible' => $on, 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 300, 'height' => 100], 'children' => [$label("{$id}p{$j}b", 'Title', "{$option} services", $black)]];
            }
            $tree = ['id' => $id, 'name' => "Active={$active}", 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 300, 'height' => 140], 'children' => [
                ['id' => "{$id}b", 'name' => 'Body', 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 300, 'height' => 140], 'children' => [
                    ['id' => "{$id}r", 'name' => 'Selector row', 'type' => 'FRAME', 'layoutMode' => 'HORIZONTAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 300, 'height' => 40], 'children' => $triggers],
                    ['id' => "{$id}s", 'name' => 'Panels', 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => ['x' => 0, 'y' => 40, 'width' => 300, 'height' => 100], 'children' => $panels],
                ]],
            ]];
            $variants[] = ['nodeId' => $id, 'name' => "Active={$active}", 'properties' => ['Active' => $active], 'image' => "images/{$id}.png", 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))];
        }
        $snapshot = ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '8:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '8:0', 'name' => 'Steps', 'type' => 'COMPONENT_SET', 'properties' => ['Active' => $options]], 'variants' => $variants, 'styles' => fl_fg_style_map(),
            'components' => ['c:sel' => ['name' => 'State=Selected', 'set' => 's:tab'], 'c:def' => ['name' => 'State=Default', 'set' => 's:tab'], 'c:panel' => ['name' => 'Panel', 'set' => null]],
            'componentSets' => ['s:tab' => ['name' => 'Tab']]];
        $structure = (new Interpreter())->interpret($snapshot, 'steps', 'Steps');
        $content = (new Modeler())->model($structure);
        $styles = fl_fg_translator()->translate($structure);
        $files = PackageBuilder::build($structure, $styles, $content, 'x');
        $lists = array_values(array_filter($content['props'], static fn (array $p): bool => $p['kind'] === 'list'));
        $key = (string) array_search($lists[0], $content['props'], true);
        $twig = $files['templates/default.twig'];

        expect(count($lists))->toBe(1)
            ->and($lists[0]['label'])->toBe('Tabs')
            ->and($lists[0]['handle'])->toBe('fl_steps_tabs')
            ->and(array_column($lists[0]['items'], 'label'))->toBe(['Title', 'Panel title'])
            ->and($lists[0]['placeholder'][1])->toBe([array_keys($lists[0]['items'])[0] => 'Design', array_keys($lists[0]['items'])[1] => 'Design services'])
            ->and(array_column(array_column($content['contentModel']['lists'], 'entryType'), 'handle'))->toBe(['fl_steps_tab_item'])
            ->and(substr_count($twig, "{% for item in p.{$key} %}"))->toBe(2)
            ->and($twig)->toContain("{'data-fl-tabs': true}")
            ->and($twig)->toContain("'data-fl-tab': loop.index, 'data-active': loop.first")
            ->and($twig)->toContain("'data-fl-tab-panel': loop.index, 'data-active': loop.first, hidden: not loop.first")
            ->and($files['component.php'])->toContain("'tabs' => true")
            ->and($styles['nodes']['tab']['style']['bgColor'])->toMatchArray(['active' => 'black'])
            ->and($structure['source']['tabImages'])->toBe(['2' => ['base' => 'images/8:2.png'], '3' => ['base' => 'images/8:3.png']]);
    });

    it('gives the merged tabs\' item type a handle no other list of the package takes (a «Tab» list of its own)', function () {
        $label = static fn (string $id, string $chars): array => ['id' => $id, 'name' => 'Title', 'type' => 'TEXT', 'characters' => $chars, 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 80, 'height' => 20], 'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]];
        $box = static fn (int $x, int $y, int $w, int $h): array => ['x' => $x, 'y' => $y, 'width' => $w, 'height' => $h];
        $options = ['Discover', 'Design'];
        $variants = [];
        foreach ($options as $i => $active) {
            $id = '8:' . ($i + 1);
            $triggers = $panels = $tags = [];
            foreach ($options as $j => $option) {
                $triggers[] = ['id' => "{$id}t{$j}", 'name' => 'Trigger', 'type' => 'INSTANCE', 'componentId' => $i === $j ? 'c:sel' : 'c:def', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => $box($j * 100, 0, 100, 40), 'children' => [$label("{$id}t{$j}l", $option)]];
                $panels[] = ['id' => "{$id}p{$j}", 'name' => 'Panel', 'type' => 'INSTANCE', 'componentId' => 'c:panel', 'layoutMode' => 'VERTICAL', 'visible' => $i === $j, 'absoluteBoundingBox' => $box(0, 40, 300, 100), 'children' => [$label("{$id}p{$j}b", "{$option} services")]];
                $tags[] = ['id' => "{$id}g{$j}", 'name' => 'Tab', 'type' => 'INSTANCE', 'componentId' => 'c:tag', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => $box($j * 100, 140, 100, 20), 'children' => [$label("{$id}g{$j}l", "Tag {$j}")]];
            }
            $tree = ['id' => $id, 'name' => "Active={$active}", 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => $box(0, 0, 300, 160), 'children' => [
                ['id' => "{$id}r", 'name' => 'Selector row', 'type' => 'FRAME', 'layoutMode' => 'HORIZONTAL', 'absoluteBoundingBox' => $box(0, 0, 300, 40), 'children' => $triggers],
                ['id' => "{$id}s", 'name' => 'Panels', 'type' => 'FRAME', 'layoutMode' => 'VERTICAL', 'absoluteBoundingBox' => $box(0, 40, 300, 100), 'children' => $panels],
                ['id' => "{$id}g", 'name' => 'Tags', 'type' => 'FRAME', 'layoutMode' => 'HORIZONTAL', 'absoluteBoundingBox' => $box(0, 140, 300, 20), 'children' => $tags],
            ]];
            $variants[] = ['nodeId' => $id, 'name' => "Active={$active}", 'properties' => ['Active' => $active], 'image' => "images/{$id}.png", 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))];
        }
        $snapshot = ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '8:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '8:0', 'name' => 'Steps', 'type' => 'COMPONENT_SET', 'properties' => ['Active' => $options]], 'variants' => $variants, 'styles' => fl_fg_style_map(),
            'components' => ['c:sel' => ['name' => 'State=Selected', 'set' => 's:trigger'], 'c:def' => ['name' => 'State=Default', 'set' => 's:trigger'], 'c:panel' => ['name' => 'Panel', 'set' => null], 'c:tag' => ['name' => 'Tab', 'set' => null]],
            'componentSets' => ['s:trigger' => ['name' => 'Trigger']]];
        $model = (new Modeler())->model((new Interpreter())->interpret($snapshot, 'steps', 'Steps'))['contentModel'];

        expect(array_column(array_column($model['lists'], 'entryType'), 'handle'))->toEqualCanonicalizing(['fl_steps_tab_item', 'fl_steps_tab_item2'])
            ->and(array_column(array_column($model['lists'], 'field'), 'handle'))->toEqualCanonicalizing(['fl_steps_tabs', 'fl_steps_tags']);
    });

    it('is no tabs component without a tabs property', function () use ($text) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL'], [$text('Title', 'Hi')]));

        expect(isset($structure['tabs']))->toBeFalse()
            ->and(array_filter($structure['nodes'], static fn (array $n): bool => isset($n['tab'])))->toBe([]);
    });
});

describe('a menu on phones (C16)', function () use ($text) {
    // A Nav set as Area's: Breakpoint Desktop | Mobile × Menu Closed | Open (Open on phones only). The bar holds a
    // logo, a row of two «Text link» buttons and a «Button»; on phones those hide and a «Menu icon» (an icon, bars)
    // shows, whose click changes the set to the Open variant; there the icon is the close one, and «Menu panel»
    // (absolute, below the bar) shows the same links and button. $options are the Menu property's; $toggle the
    // menu icon's component; $closing the animation of the close icon's click back to Closed, null for none.
    $nav = static function (array $options = ['Closed', 'Open'], string $toggle = 'c:bars', ?array $closing = ['type' => 'DISSOLVE', 'easing' => ['type' => 'EASE_OUT'], 'duration' => 0.2]) use ($text): array {
        $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];
        $link = static fn (string $label): array => fl_fg_node('INSTANCE', 'Text link', ['componentId' => 'c:link', 'layoutMode' => 'HORIZONTAL'], [$text('Label', $label, 14)], [0, 0, 60, 20]);
        $links = static fn (bool $visible): array => fl_fg_node('FRAME', 'Links', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 24, 'visible' => $visible], [$link('Benefits'), $link('Contact')], [0, 0, 144, 20]);
        $button = static fn (bool $visible): array => fl_fg_node('INSTANCE', 'Button', ['componentId' => 'c:primary', 'layoutMode' => 'HORIZONTAL', 'visible' => $visible], [$text('Label', 'Learn more', 14)], [0, 0, 120, 40]);
        $icon = static fn (string $component, bool $visible, array $extra = []): array => fl_fg_node('INSTANCE', 'Menu icon', $extra + ['componentId' => $component, 'visible' => $visible, 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'], [
            fl_fg_node('VECTOR', 'Vector', ['fills' => [['type' => 'SOLID', 'color' => $black]]], [], [3, 6, 18, 12]),
        ], [0, 0, 24, 24]);
        $panel = static fn (bool $visible): array => fl_fg_node('FRAME', 'Menu panel', ['layoutMode' => 'VERTICAL', 'layoutPositioning' => 'ABSOLUTE', 'itemSpacing' => 32, 'visible' => $visible], [$links(true), $button(true)], [0, 78, 375, 200]);
        $change = static fn (string $to, ?array $transition): array => ['interactions' => [['trigger' => ['type' => 'ON_CLICK'], 'actions' => [['type' => 'NODE', 'destinationId' => $to, 'navigation' => 'CHANGE_TO', 'transition' => $transition]]]]];
        $variant = static function (string $id, string $breakpoint, string $menu, array $children, int $width) use ($text): array {
            $tree = fl_fg_node('COMPONENT', "Breakpoint={$breakpoint}, Menu={$menu}", ['layoutMode' => 'HORIZONTAL', 'primaryAxisAlignItems' => 'SPACE_BETWEEN', 'counterAxisAlignItems' => 'CENTER'], [$text('Logo', 'Area', 24), ...$children], [0, 0, $width, 78]);
            $tree['id'] = $id;

            return ['nodeId' => $id, 'name' => $tree['name'], 'properties' => ['Breakpoint' => $breakpoint, 'Menu' => $menu], 'image' => 'images/' . str_replace(':', '-', $id) . '.png', 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))];
        };

        return [
            'schema' => SnapshotBuilder::SCHEMA,
            'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '7:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '7:0', 'name' => 'Nav', 'type' => 'COMPONENT_SET', 'properties' => ['Breakpoint' => ['Desktop', 'Mobile'], 'Menu' => $options]],
            'variants' => [
                $variant('7:1', 'Desktop', $options[0], [$links(true), $button(true), $icon($toggle, false), $panel(false)], 1280),
                $variant('7:2', 'Mobile', $options[0], [$links(false), $button(false), $icon($toggle, true, $change('7:3', ['type' => 'DISSOLVE', 'easing' => ['type' => 'EASE_OUT'], 'duration' => 0.2])), $panel(false)], 375),
                $variant('7:3', 'Mobile', $options[1], [$links(false), $button(false), $icon('c:close', true, $change('7:2', $closing)), $panel(true)], 375),
            ],
            'styles' => fl_fg_style_map(),
            'components' => ['c:link' => ['name' => 'Style=Plain', 'set' => 's:link'], 'c:primary' => ['name' => 'Style=Primary', 'set' => 's:button'], 'c:bars' => ['name' => 'State=Closed', 'set' => 's:menu'], 'c:close' => ['name' => 'State=Open', 'set' => 's:menu'], 'c:shape' => ['name' => 'Bars', 'set' => null]],
            'componentSets' => ['s:link' => ['name' => 'Text link'], 's:button' => ['name' => 'Button'], 's:menu' => ['name' => 'Icon / Menu', 'description' => 'CMS: icon']],
            'icons' => ['c:bars' => 'icons/c-bars.svg', 'c:close' => 'icons/c-close.svg'],
        ];
    };
    $interpreter = static fn (): Interpreter => new Interpreter([], fl_fg_buttons('Text link|Style=Plain', 'Button|Style=Primary'));

    it('reports what the Open variant changes on the bar besides its panel and its toggle', function () use ($nav, $interpreter) {
        $snapshot = $nav();
        $snapshot['variants'][2]['tree']['fills'] = [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1], 'boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => 'V:white']]]];
        $issues = $interpreter()->interpret($snapshot, 'nav', 'Nav')['issues'];
        $quiet = $interpreter()->interpret($nav(), 'nav', 'Nav')['issues'];

        expect(array_column(array_filter($issues, static fn (array $i): bool => $i['code'] === 'interpret.menu.look'), 'message'))->toBe(['The Open variant also changes the bar itself: the CMS draws the bar as it is closed, and opens only its panel.'])
            ->and(array_column($quiet, 'code'))->not->toContain('interpret.menu.look');
    });

    it('reads the menu: its toggle, the close icon its Open look takes, its panel in Figma\'s place, named in its own namespace, and its links and button as mirrors', function () use ($nav, $interpreter) {
        $structure = $interpreter()->interpret($nav(), 'nav', 'Nav');
        $nodes = array_column($structure['nodes'], null, 'id');

        $fade = ['type' => 'DISSOLVE', 'ms' => 200, 'easing' => 'EASE_OUT', 'fade' => true];
        expect($structure['menu'])->toBe(['property' => 'Menu', 'options' => ['Closed', 'Open'], 'transition' => $fade, 'closing' => $fade])
            ->and($structure['versions'])->toBe(['base' => '7:2', 'lg' => '7:1'])
            ->and($structure['source']['menuImages'])->toBe(['base' => 'images/7-3.png'])
            ->and(array_column($structure['nodes'], 'id'))->toBe(['section', 'logo', 'links', 'textLink', 'button', 'menuIcon', 'menuPanel', 'menuLinks', 'textLink2', 'menuButton'])
            // The bar keeps the names it has without a menu, so a menu added to an import keeps its field uids.
            ->and($nodes['textLink']['list']['id'])->toBe('links2')
            ->and($nodes['menuIcon']['menu']['toggle'])->toBeTrue()
            ->and($nodes['menuIcon']['menu']['open']['icon'])->toBe('c:close')
            ->and($nodes['menuPanel']['menu'])->toBe(['panel' => true])
            ->and($nodes['textLink2']['mirror'])->toBe('textLink')
            ->and($nodes['menuButton']['mirror'])->toBe('button')
            ->and(isset($nodes['menuLinks']['mirror']))->toBeFalse()
            ->and(array_filter($structure['issues'], static fn (array $i): bool => $i['severity'] === 'error'))->toBe([]);
    });

    it('gives the mirrors no field, and builds the toggle as a disclosure button drawing both icons, the panel showing the bar\'s content', function () use ($nav, $interpreter) {
        $snapshot = $nav();
        $structure = $interpreter()->interpret($snapshot, 'nav', 'Nav');
        $content = (new Modeler())->model($structure);
        $styles = fl_fg_translator()->translate($structure);
        $icons = \celo4ever\fieldslibrary\figma\build\Icons::of($structure, $snapshot, static fn (string $path): ?string => str_contains($path, 'close') ? '<svg viewBox="0 0 24 24"><path d="M5 5L19 19"/></svg>' : '<svg viewBox="0 0 24 24"><path d="M3 6H21"/></svg>');
        $files = PackageBuilder::build($structure, $styles, $content, 'x', [], $icons);
        $twig = $files['templates/default.twig'];
        $list = (string) array_key_first(array_filter($content['props'], static fn (array $p): bool => $p['kind'] === 'list'));

        expect(array_keys($content['props']))->toEqualCanonicalizing(['logo', $list, 'button'])
            ->and($content['props'][$list]['handle'])->toBe('fl_nav_links')
            ->and(count($content['contentModel']['lists']))->toBe(1)
            ->and($twig)->toContain("{%- set menuId = 'fl-nav-' ~ meta.blockId ~ '-menu' -%}")
            ->and($twig)->toContain("'data-fl-toggle': menuId, 'aria-controls': menuId, 'aria-expanded': menuOpen ? 'true' : 'false', 'aria-label': 'Menu'|t('fields-library')")
            ->and($twig)->toContain('<path d="M3 6H21"/>')
            ->and($twig)->toContain('<path d="M5 5L19 19"/>')
            // The toggle's two drawings show by its pressed state, and the panel sits by its values (P15).
            ->and($styles['nodes']['menuIcon.drawing']['style']['containerDisplay'])->toBe(['base' => 'block', 'inExpanded' => 'none'])
            ->and($styles['nodes']['menuIcon.openDrawing']['style']['containerDisplay'])->toBe(['base' => 'none', 'inExpanded' => 'block'])
            ->and($twig)->toContain("{id: menuId, 'data-fl-open': menuOpen ?: null, 'data-fl-pinned': menuOpen ? 'menuOpen' : false}")
            ->and($styles['nodes']['menuPanel']['style'])->toMatchArray(['position' => 'absolute', 'top' => '78px', 'left' => '0'])
            ->and($styles['nodes']['menuPanel']['style']['zIndex'])->toBe('50')
            ->and($styles['nodes']['menuPanel']['style']['containerDisplay']['closed'])->toBe('none')
            ->and(substr_count($twig, "{% for item in p.{$list} %}"))->toBe(2)
            ->and(substr_count($twig, 'link: p.button'))->toBe(2)
            ->and($files['component.php'])->toContain("'key' => 'menuOpen',\n                'label' => 'Menu open',\n                'reveals' => ['menuPanel'],");
    });

    it('fades the panel as the toggle\'s prototype declares: timed by it, from its Appearing look and, when it closes fading, to its Closed one', function () use ($nav, $interpreter) {
        $build = static function (?array $closing) use ($nav, $interpreter): array {
            $snapshot = $nav(['Closed', 'Open'], 'c:bars', $closing);
            $structure = $interpreter()->interpret($snapshot, 'nav', 'Nav');
            $styles = fl_fg_translator()->translate($structure);
            $icons = \celo4ever\fieldslibrary\figma\build\Icons::of($structure, $snapshot, static fn (string $path): string => '<svg viewBox="0 0 24 24"></svg>');
            $twig = PackageBuilder::build($structure, $styles, (new Modeler())->model($structure), 'x', [], $icons)['templates/default.twig'];

            return [$structure, $styles['nodes']['menuPanel']['style'], $twig];
        };
        [$both, $bothStyle, $bothTwig] = $build(['type' => 'DISSOLVE', 'easing' => ['type' => 'EASE_OUT'], 'duration' => 0.2]);
        [$opening, $openingStyle] = $build(null);
        [$slower, $slowerStyle] = $build(['type' => 'DISSOLVE', 'easing' => ['type' => 'LINEAR'], 'duration' => 0.5]);
        $warnings = static fn (array $structure): array => array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'interpret.menu.transition'));

        expect([$bothStyle['transition'], $bothStyle['transitionDuration'], $bothStyle['transitionEase']])->toBe(['auto', '200', 'out'])
            ->and([$bothStyle['opacity'], $bothStyle['transitionBehavior']])->toBe([['starting' => '0', 'closed' => '0'], 'discrete'])
            ->and($bothTwig)->not->toContain('data-fl-fade')
            ->and($warnings($both))->toBe([])
            ->and(isset($opening['menu']['closing']))->toBeFalse()
            ->and($openingStyle['opacity'])->toBe(['starting' => '0'])
            ->and(isset($openingStyle['transitionBehavior']))->toBeFalse()
            ->and($warnings($slower)[0]['severity'])->toBe('warning')
            ->and($warnings($slower)[0]['message'])->toContain('opens in 200 ms (EASE_OUT) and closes in 500 ms (LINEAR)')
            ->and($slowerStyle['transitionDuration'])->toBe('200');
    });

    // The panel's «Links» as a phone menu draws it: a column, each link a row, its set declared «CMS: link». $links,
    // $link and $button are props on «Links», on each of its links and on the panel's button, in every variant.
    $column = static function (array $links, array $link, array $button = []) use ($nav): array {
        $snapshot = $nav();
        $snapshot['componentSets']['s:link']['description'] = 'CMS: link';
        foreach ($snapshot['variants'] as $k => $variant) {
            $panel = array_key_last($variant['tree']['children']);
            $list = array_replace($variant['tree']['children'][$panel]['children'][0], ['layoutMode' => 'VERTICAL'], $links);
            $list['children'] = array_map(static fn (array $child): array => array_replace($child, $link), $list['children']);
            $snapshot['variants'][$k]['tree']['children'][$panel]['children'][0] = $list;
            $snapshot['variants'][$k]['tree']['children'][$panel]['children'][1] = array_replace($variant['tree']['children'][$panel]['children'][1], $button);
        }

        return $snapshot;
    };

    it('warns when a link stacked in the panel takes less than its row: not Fill width, or its column gapped', function () use ($column, $interpreter) {
        $rows = static fn (array $snapshot): array => array_values(array_filter($interpreter()->interpret($snapshot, 'nav', 'Nav')['issues'], static fn (array $i): bool => $i['code'] === 'interpret.menu.row'));
        $fill = ['layoutSizingHorizontal' => 'FILL'];

        $hugged = $rows($column(['itemSpacing' => 20, 'layoutSizingHorizontal' => 'HUG'], ['layoutSizingHorizontal' => 'HUG']));
        expect(array_column($hugged, 'message'))->toBe(['C16: in the menu panel, “Text link” and “Links” are only as wide as their content, and “Links” spaces its links by 20 px: a tap beside a link\'s text or between two rows opens nothing.'])
            ->and($hugged[0]['severity'])->toBe('warning')
            ->and($hugged[0]['data'])->toMatchArray(['rule' => 'C16', 'step' => 'S11'])
            ->and($hugged[0]['data']['figmaIds'])->toHaveCount(2);

        $gapped = $rows($column(['itemSpacing' => 20] + $fill, $fill));
        expect(array_column($gapped, 'message'))->toBe(['C16: in the menu panel, “Links” spaces its links by 20 px: a tap beside a link\'s text or between two rows opens nothing.']);

        expect($rows($column(['itemSpacing' => 0] + $fill, $fill + ['paddingTop' => 10, 'paddingBottom' => 10])), 'each link fills its row, padded where the gap was')->toBe([])
            ->and($rows($column(['itemSpacing' => 0, 'layoutSizingHorizontal' => 'HUG'], $fill)), 'a link filling a list that hugs is as narrow')->toHaveCount(1)
            ->and($rows($column(['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 24, 'layoutSizingHorizontal' => 'HUG'], ['layoutSizingHorizontal' => 'HUG'])), 'links side by side in a row are no menu rows')->toBe([]);
    });

    it('takes a link\'s Fixed height as its row\'s minimum height, while a button keeps its style\'s bounds', function () use ($column, $interpreter) {
        $row = ['layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 375, 'height' => 44]];
        $structure = $interpreter()->interpret($column(['itemSpacing' => 0, 'layoutSizingHorizontal' => 'FILL'], $row, ['layoutSizingVertical' => 'FIXED']), 'nav', 'Nav');
        $nodes = fl_fg_translator(fl_fg_buttons('Text link|Style=Plain', 'Button|Style=Primary'))->translate($structure)['nodes'];
        $heights = array_filter(array_map(static fn (array $node): mixed => $node['style']['minHeight'] ?? null, $nodes));
        $kinds = array_column(array_map(static fn (array $node): array => ['id' => $node['id'], 'cms' => $node['instance']['cms'] ?? null], $structure['nodes']), 'cms', 'id');

        expect(array_values($heights))->toBe(['44px'])
            ->and($kinds[array_key_first($heights)])->toBe('link')
            ->and(array_column(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'interpret.menu.row'), 'code'))->toBe([]);
    });

    it('is the error contract.menu when the options are not Closed then Open, or the toggle is no icon', function () use ($nav, $interpreter) {
        $order = $interpreter()->interpret($nav(['Open', 'Closed']), 'nav', 'Nav');
        $shape = $interpreter()->interpret($nav(['Closed', 'Open'], 'c:shape'), 'nav', 'Nav');
        $errors = static fn (array $structure): array => array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'contract.menu'));

        expect(isset($order['menu']))->toBeFalse()
            ->and($errors($order)[0]['severity'])->toBe('error')
            ->and($errors($order)[0]['data']['rule'])->toBe('C16')
            ->and($errors($order)[0]['message'])->toContain('two options, Closed then Open')
            ->and(isset($shape['menu']))->toBeFalse()
            ->and($errors($shape)[0]['message'])->toContain('is no icon');
    });
});

describe('a global laid over the first section (C21)', function () use ($text) {
    // Pre:  $description is the set's; $variantDescription the Desktop variant's own, or null
    // Post: returns a figma-snapshot@1 of a set «Header #nav» with a Breakpoint Desktop | Mobile, its bar a logo
    $snapshot = static function (string $description, ?string $variantDescription = null) use ($text): array {
        $variant = static function (string $id, string $breakpoint, int $width) use ($text): array {
            $tree = fl_fg_node('COMPONENT', "Breakpoint={$breakpoint}", ['layoutMode' => 'HORIZONTAL'], [$text('Logo', 'Brand', 24)], [0, 0, $width, 72]);
            $tree['id'] = $id;

            return ['nodeId' => $id, 'name' => $tree['name'], 'properties' => ['Breakpoint' => $breakpoint], 'image' => 'images/x.png', 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))];
        };

        return [
            'schema' => SnapshotBuilder::SCHEMA,
            'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '7:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '7:0', 'name' => 'Header #nav', 'type' => 'COMPONENT_SET', 'description' => $description, 'properties' => ['Breakpoint' => ['Desktop', 'Mobile']]],
            'variants' => [$variant('7:1', 'Desktop', 1280), $variant('7:2', 'Mobile', 375)],
            'styles' => fl_fg_style_map(),
            'components' => ['7:1' => ['name' => 'Breakpoint=Desktop', 'set' => '7:0'] + ($variantDescription === null ? [] : ['description' => $variantDescription]), '7:2' => ['name' => 'Breakpoint=Mobile', 'set' => '7:0']],
            'componentSets' => [],
        ];
    };
    $root = static fn (array $structure): array => fl_fg_translator()->translate($structure)['nodes']['section']['style'];

    it('lays a global that declares CMS: overlay over the top of the page, across it and above it, in the set or in a variant', function () use ($snapshot, $root) {
        $set = (new Interpreter())->interpret($snapshot("CMS: global\nCMS: overlay"), 'header', 'Header');
        $variant = (new Interpreter())->interpret($snapshot('CMS: global', 'CMS: overlay'), 'header', 'Header');
        $plain = (new Interpreter())->interpret($snapshot('CMS: global'), 'header', 'Header');

        expect($set['overlay'])->toBeTrue()
            ->and($variant['overlay'])->toBeTrue()
            ->and($plain)->not->toHaveKey('overlay')
            ->and(array_intersect_key($root($set), array_flip(['position', 'top', 'insetX', 'zIndex'])))->toBe(['position' => 'absolute', 'top' => '0', 'insetX' => '0', 'zIndex' => '50'])
            ->and($root($plain))->not->toHaveKey('position');
    });

    it('gives every imported nav the nav\'s scroll behaviours, declared or not: a footer and a module take none', function () use ($snapshot) {
        // Pre:  $name is the set's name, $description its description
        // Post: returns [manifest, template, default preset] of the set built
        $build = static function (string $name, string $description) use ($snapshot): array {
            $set = $snapshot($description);
            $set['root']['name'] = $name;
            $structure = (new Interpreter())->interpret($set, 'bar', 'Bar');
            $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x');
            $manifest = require fl_fg_write_package('bar-' . md5($name . $description), $files) . '/component.php';

            return [$manifest, $files['templates/default.twig'], json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)];
        };
        [$nav, $navTemplate, $navPreset] = $build('Header #nav', 'CMS: global');
        [$footer, $footerTemplate] = $build('Footer #footer', 'CMS: global');
        [$module, $moduleTemplate] = $build('Promo', '');

        expect(array_keys($nav['options']))->toBe(['scrolledAfter', 'hideAfter'])
            ->and($nav['options']['hideAfter'])->toMatchArray(['default' => '80', 'section' => 'interactions', 'node' => 'section'])
            ->and($nav['editor']['states'])->toMatchArray(['scrolled' => ['section'], 'scrollHidden' => ['section']])
            ->and($navTemplate)->toContain("'data-fl-nav': true, 'data-fl-nav-scrolled-after': o.scrolledAfter, 'data-fl-nav-hide-after': o.hideAfter")
            ->and($navPreset['settings']['options'])->toBe(['scrolledAfter' => '20', 'hideAfter' => '80'])
            ->and($footer)->not->toHaveKey('options')
            ->and($footer['editor'])->not->toHaveKey('states')
            ->and($footerTemplate)->not->toContain('data-fl-nav')
            ->and($module)->not->toHaveKey('options')
            ->and($moduleTemplate)->not->toContain('data-fl-nav');
    });

    it('refuses CMS: overlay on a set that is no global', function () use ($snapshot) {
        $module = $snapshot('CMS: overlay');
        $module['root']['name'] = 'Hero';
        $structure = (new Interpreter())->interpret($module, 'hero', 'Hero');

        expect($structure)->not->toHaveKey('overlay')
            ->and(array_column(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'contract.overlay'), 'severity'))->toBe([Issues::ERROR]);
    });
});

describe('a header that scrolls (C19)', function () use ($text) {
    // A header set «Header #nav» (CMS: global): Breakpoint Desktop | Mobile × Scroll Top | Scrolled. The bar holds a
    // logo and a «Links» frame; its Scrolled variants paint the bar white. $options are the Scroll property's;
    // $description the set's; $scrolledExtra a layer only the Scrolled variants add; $linksFill a fill the Scrolled
    // variants give «Links»; $padding the bar's [top, bottom] padding {Top, Scrolled} by Breakpoint, none by default.
    $header = static function (array $options = ['Top', 'Scrolled'], string $description = 'CMS: global', ?array $scrolledExtra = null, ?array $linksFill = null, array $padding = []) use ($text): array {
        $white = [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1], 'boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => 'V:white']]]];
        $variant = static function (string $id, string $breakpoint, string $scroll, int $width) use ($text, $options, $white, $scrolledExtra, $linksFill, $padding): array {
            $scrolled = $scroll === $options[1];
            $links = fl_fg_node('FRAME', 'Links', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 24] + ($scrolled && $linksFill !== null ? ['fills' => $linksFill] : []), [$text('About', 'About', 14)], [0, 0, 120, 20]);
            $children = [$text('Logo', 'Brand', 24), $links, ...($scrolled && $scrolledExtra !== null ? [$scrolledExtra] : [])];
            [$top, $bottom] = $padding[$breakpoint][$scrolled ? 'Scrolled' : 'Top'] ?? [0, 0];
            $tree = fl_fg_node('COMPONENT', "Breakpoint={$breakpoint}, Scroll={$scroll}", ['layoutMode' => 'HORIZONTAL', 'primaryAxisAlignItems' => 'SPACE_BETWEEN', 'counterAxisAlignItems' => 'CENTER', 'paddingTop' => $top, 'paddingBottom' => $bottom] + ($scrolled ? ['fills' => $white] : []), $children, [0, 0, $width, 72 + $top + $bottom]);
            $tree['id'] = $id;

            return ['nodeId' => $id, 'name' => $tree['name'], 'properties' => ['Breakpoint' => $breakpoint, 'Scroll' => $scroll], 'image' => 'images/' . str_replace(':', '-', $id) . '.png', 'tree' => SnapshotBuilder::trim(fl_fg_declare($tree))];
        };

        return [
            'schema' => SnapshotBuilder::SCHEMA,
            'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '8:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '8:0', 'name' => 'Header #nav', 'type' => 'COMPONENT_SET', 'description' => $description, 'properties' => ['Breakpoint' => ['Desktop', 'Mobile'], 'Scroll' => $options]],
            'variants' => [
                $variant('8:1', 'Desktop', $options[0], 1280),
                $variant('8:2', 'Desktop', $options[1], 1280),
                $variant('8:3', 'Mobile', $options[0], 375),
                $variant('8:4', 'Mobile', $options[1], 375),
            ],
            'styles' => fl_fg_style_map(),
            'components' => [],
            'componentSets' => [],
        ];
    };
    $errors = static fn (array $structure, string $code): array => array_column(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === $code), 'message');

    it('keeps an overlaid header that scrolls at the top of the page, fixed instead of sticky (C21)', function () use ($header) {
        $structure = (new Interpreter())->interpret($header(description: "CMS: global\nCMS: overlay"), 'header', 'Header');
        $style = fl_fg_translator()->translate($structure)['nodes']['section']['style'];

        expect(array_intersect_key($style, array_flip(['position', 'top', 'insetX', 'zIndex'])))->toEqual(['position' => 'fixed', 'top' => '0', 'insetX' => '0', 'zIndex' => '50']);
    });

    it('reads the Scrolled variant of each version as the header\'s Scrolled look, and the hide line', function () use ($header, $errors) {
        $structure = (new Interpreter())->interpret($header(), 'header', 'Header');
        $hidden = (new Interpreter())->interpret($header(description: "CMS: global\nCMS: hide-on-scroll"), 'header', 'Header');
        $root = array_column($structure['nodes'], null, 'id')['section'];

        expect($structure['scroll'])->toBe(['property' => 'Scroll', 'options' => ['Top', 'Scrolled'], 'hide' => false])
            ->and($hidden['scroll']['hide'])->toBeTrue()
            ->and($structure['versions'])->toBe(['base' => '8:3', 'lg' => '8:1'])
            ->and(array_keys($root['scrolled']))->toBe(['base', 'lg'])
            ->and($root['scrolled']['lg']['figmaId'])->toBe('8:2')
            ->and($root['scrolled']['lg'])->toHaveKey('paint')
            ->and(array_filter($structure['issues'], static fn (array $i): bool => $i['severity'] === 'error'))->toBe([])
            ->and($errors($structure, 'interpret.scroll.look'))->toBe([]);
    });

    it('keeps the header at the top and gives it its Scrolled look; with the hide line it slides up as the page scrolls down', function () use ($header) {
        $root = fl_fg_styles((new Interpreter())->interpret($header(), 'header', 'Header'))['section'];
        $hiding = fl_fg_styles((new Interpreter())->interpret($header(description: "CMS: global\nCMS: hide-on-scroll"), 'header', 'Header'))['section'];

        expect($root)->toMatchArray(['position' => 'sticky', 'top' => '0', 'zIndex' => '50', 'transition' => 'auto', 'transitionDuration' => 'base', 'transitionEase' => 'brand-out'])
            ->and($root['bgColor'])->toMatchArray(['scrolled' => 'white', 'lg:scrolled' => 'white'])
            ->and($root)->not->toHaveKey('translateY')
            ->and($hiding['translateY'])->toBe(['scrollHidden' => '-full'])
            ->and($hiding)->toMatchArray(['transition' => 'auto', 'transitionDuration' => 'base', 'transitionEase' => 'brand-out']);
    });

    it('moves a header that sheds the space above its bar once scrolled up by it, at each version (C21)', function () use ($header, $errors) {
        $structure = (new Interpreter())->interpret($header(padding: ['Desktop' => ['Top' => [40, 12], 'Scrolled' => [12, 12]], 'Mobile' => ['Top' => [24, 8], 'Scrolled' => [8, 8]]]), 'header', 'Header');
        $root = fl_fg_styles($structure)['section'];
        $geometry = array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === 'interpret.look.geometry');

        expect($root['translateY'])->toBe(['scrolled' => '-16px', 'lg:scrolled' => '-28px'])
            ->and($root['paddingTop'])->toBe(['base' => 'space-24', 'lg' => 'space-40'])
            ->and($geometry)->toBe([]);
    });

    it('warns of any other padding a header changes once scrolled, which stays as at the top', function () use ($header) {
        $structure = (new Interpreter())->interpret($header(padding: ['Desktop' => ['Top' => [12, 12], 'Scrolled' => [12, 4]], 'Mobile' => ['Top' => [10, 10], 'Scrolled' => [10, 10]]]), 'header', 'Header');
        $translator = fl_fg_translator();
        $styles = $translator->translate($structure);
        $codes = array_column($styles['issues'] ?? [], 'code');

        expect($styles['nodes']['section']['style'])->not->toHaveKey('translateY')
            ->and($codes)->toContain('translate.scroll.padding');
    });

    it('builds the nav\'s hooks on the root, its two distances as options of its presets, and its states', function () use ($header) {
        $structure = (new Interpreter())->interpret($header(), 'header', 'Header');
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x');
        $definition = (new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('header', $files)]))->get('header');
        $preset = json_decode($files['presets/default.json'], true);

        expect($files['templates/default.twig'])->toContain("'data-fl-nav': true, 'data-fl-nav-scrolled-after': o.scrolledAfter, 'data-fl-nav-hide-after': o.hideAfter")
            ->and(array_keys($definition->options()))->toBe(['scrolledAfter', 'hideAfter'])
            ->and($definition->options()['scrolledAfter']['node'])->toBe(['section'])
            ->and($preset['settings']['options'])->toBe(['scrolledAfter' => '20', 'hideAfter' => '80'])
            ->and($definition->takesRuntimeState('scrolled', 'section'))->toBeTrue();
    });

    it('stops at contract.scroll when the header does not declare itself as C19 says, and warns of a change inside it', function () use ($header, $errors) {
        $interpret = static fn (array $snapshot): array => (new Interpreter())->interpret($snapshot, 'header', 'Header');
        $extra = fl_fg_node('FRAME', 'Shadow', ['layoutMode' => 'HORIZONTAL'], [], [0, 0, 10, 10]);
        $blue = [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 1, 'a' => 1], 'boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => 'V:white']]]];

        expect($errors($interpret($header(description: 'A header.')), 'contract.scroll'))->toHaveCount(1)
            ->and($errors($interpret($header(['Up', 'Down'])), 'contract.scroll'))->toHaveCount(1)
            ->and($errors($interpret($header(scrolledExtra: $extra)), 'contract.scroll')[0] ?? '')->toStartWith('C19 · S12: ')->toContain('adds “Shadow”')
            ->and(isset($interpret($header(description: 'A header.'))['scroll']))->toBeFalse()
            ->and($errors($interpret($header(linksFill: $blue)), 'interpret.scroll.look'))->toHaveCount(1);
    });
});

describe('item hover (P10)', function () use ($text) {
    $white = ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1];
    $image = ['type' => 'IMAGE', 'imageRef' => 'bg', 'scaleMode' => 'FILL'];
    $prototype = [['trigger' => ['type' => 'ON_HOVER'], 'actions' => [['type' => 'NODE', 'destinationId' => 'h:1', 'navigation' => 'CHANGE_TO', 'transition' => ['type' => 'SMART_ANIMATE', 'easing' => ['type' => 'EASE_OUT'], 'duration' => 0.30000001192092896]]]]];
    // A section of two cards, instances of one component whose Desktop variant has a State=Hover sibling: the
    // hover shows a hidden background image and turns the title white.
    $card = static fn (string $component, float $y, float $w) => fl_fg_node('INSTANCE', 'Card', ['componentId' => $component, 'layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'clipsContent' => true], [
        fl_fg_node('RECTANGLE', 'Background', ['visible' => false, 'fills' => [$image], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM']], [], [0, $y, $w, 200]),
        // The instance overrides its hidden overlay opaque, a look that never shows: the hover's wins.
        fl_fg_node('RECTANGLE', 'Overlay', ['visible' => false, 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM']], [], [0, $y, $w, 200]),
        $text('Title', 'Card', 24),
        fl_fg_node('INSTANCE', 'Button', ['componentId' => 'b:dark', 'layoutMode' => 'HORIZONTAL'], [$text('Label', 'Go', 16)], [0, $y + 100, 120, 40]),
    ], [0, $y, $w, 200]);
    $section = static fn (string $component, float $w) => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL'], [
        fl_fg_node('FRAME', 'Cards', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL'], [$card($component, 0, $w), $card($component, 200, $w)], [0, 0, $w, 400]),
    ], [0, 0, $w, 400]);
    $snapshot = static function () use ($section, $text, $white, $image, $prototype): array {
        $snap = fl_fg_set_snap(['Mobile' => $section('c:m', 390), 'Desktop' => $section('c:d', 1440)]);
        $snap['components'] = ['c:m' => ['name' => 'State=Default, Breakpoint=Mobile', 'set' => 's:card'], 'c:d' => ['name' => 'State=Default, Breakpoint=Desktop', 'set' => 's:card'],
            'b:dark' => ['name' => 'Style=Dark', 'set' => 's:button'], 'b:light' => ['name' => 'Style=Light', 'set' => 's:button']];
        $snap['componentSets'] = ['s:card' => ['name' => 'Card'], 's:button' => ['name' => 'Button']];
        $snap['itemHovers'] = ['c:d' => ['nodeId' => 'h:1', 'name' => 'State=Hover, Breakpoint=Desktop', 'image' => 'images/h-1.png', 'interactions' => $prototype,
            'tree' => SnapshotBuilder::trim(fl_fg_declare(fl_fg_node('COMPONENT', 'State=Hover, Breakpoint=Desktop', ['layoutMode' => 'VERTICAL'], [
                fl_fg_node('RECTANGLE', 'Background', ['fills' => [$image], 'layoutPositioning' => 'ABSOLUTE'], [], [0, 0, 1440, 200]),
                fl_fg_node('RECTANGLE', 'Overlay', ['fills' => [['type' => 'SOLID', 'opacity' => 0.5, 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]], 'layoutPositioning' => 'ABSOLUTE'], [], [0, 0, 1440, 200]),
                $text('Title', 'Card', 24, ['fills' => [['type' => 'SOLID', 'color' => $white]]]),
                fl_fg_node('INSTANCE', 'Button', ['componentId' => 'b:light', 'layoutMode' => 'HORIZONTAL'], [$text('Label', 'Go', 16)], [0, 100, 120, 40]),
            ], [0, 0, 1440, 200])))]];

        return $snap;
    };

    it('reports a layer only the card\'s hover has, with no hidden copy in the card', function () use ($snapshot) {
        $snap = $snapshot();
        $snap['itemHovers']['c:d']['tree']['children'][] = SnapshotBuilder::trim(fl_fg_declare(fl_fg_node('RECTANGLE', 'Glow', ['fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]]]], [], [0, 0, 20, 20])));
        $issues = array_values(array_filter((new Interpreter())->interpret($snap, 'cards', 'Cards')['issues'], static fn (array $i): bool => $i['code'] === 'interpret.hover.appears'));

        expect(array_column($issues, 'message'))->toBe(['“Glow” shows only on its item\'s hover, and the item has no hidden copy of it: it is left out.']);
    });

    it('gives a layer the card\'s hover shows the hover\'s radius and stroke, as its other paints', function () use ($snapshot) {
        $snap = $snapshot();
        $snap['itemHovers']['c:d']['tree']['children'][1]['cornerRadius'] = 12;
        $nodes = array_column((new Interpreter())->interpret($snap, 'cards', 'Cards')['nodes'], null, 'id');

        expect($nodes['overlay']['paint']['lg']['radius'])->toBe([12.0, 12.0, 12.0, 12.0]);
    });

    it('extracts the hover sibling of a component the section uses, with the component\'s prototype', function () use ($prototype) {
        $snapshot = fl_fg_snap(fl_fg_node('FRAME', 'Section', [], [fl_fg_node('INSTANCE', 'Card', ['componentId' => 'c:d'])]), ['c:d' => ['name' => 'State=Default, Size=L', 'set' => 's:card']]);
        $sets = ['nodes' => ['s:card' => ['document' => ['id' => 's:card', 'type' => 'COMPONENT_SET', 'children' => [
            ['id' => 'c:d', 'name' => 'State=Default, Size=L', 'type' => 'COMPONENT', 'interactions' => $prototype],
            ['id' => 'h:2', 'name' => 'State=Hover, Size=S', 'type' => 'COMPONENT'],
            ['id' => 'h:1', 'name' => 'State=Hover, Size=L', 'type' => 'COMPONENT'],
        ]]]]];
        $hovers = SnapshotBuilder::itemHovers($snapshot, $sets);

        expect(array_keys($hovers))->toBe(['c:d'])
            ->and($hovers['c:d']['nodeId'])->toBe('h:1')
            ->and($hovers['c:d']['image'])->toBe('images/h-1.png')
            ->and($hovers['c:d']['interactions'])->toBe($prototype);
    });

    it('makes the card an item: its hover-only layer and its looks under the item hover from the hover\'s breakpoint, timed by the prototype, and under the item focus', function () use ($snapshot) {
        $mapping = new Mapping(['schema' => Mapping::SCHEMA, 'components' => [
            'Button|Style=Dark' => ['component' => 'button-style', 'preset' => 'uid-dark', 'name' => 'Button · Dark', 'status' => 'confirmed'],
            'Button|Style=Light' => ['component' => 'button-style', 'preset' => 'uid-light', 'name' => 'Button · Light', 'status' => 'confirmed'],
        ]]);
        $structure = (new Interpreter([], $mapping))->interpret($snapshot(), 'cards', 'Cards');
        $nodes = array_column($structure['nodes'], null, 'id');
        $styles = fl_fg_translator($mapping)->translate($structure);
        $files = PackageBuilder::build($structure, $styles, (new Modeler())->model($structure), 'x');
        $title = $styles['nodes']['title']['style'];
        // The package as a site loads it: Another item hovered is the card's alone, since its mark is the item's.
        $package = fl_fg_temp() . '/cards';
        mkdir($package, 0775, true);
        file_put_contents("{$package}/component.php", $files['component.php']);
        $definition = (new ManifestLoader())->load($package, fl_fg_registry());
        $dims = static fn (string $node): array => array_column(SettingsValidator::validate($definition, 'default', ['nodes' => [$node => ['style' => ['opacity' => ['base' => '100', 'siblingHover' => '60']]]]], fl_fg_registry())->errors(), 'path');

        expect($nodes['card']['item'])->toBe(['breakpoint' => 'lg', 'figmaId' => 'h:1', 'transition' => ['type' => 'SMART_ANIMATE', 'ms' => 300, 'easing' => 'EASE_OUT']])
            ->and($nodes['background']['itemHoverOnly'])->toBe(['breakpoint' => 'lg'])
            ->and($nodes['title']['itemHover']['text']['color']['hex'])->toBe('#ffffff')
            ->and($structure['source']['itemHoverImages'])->toBe(['card' => ['lg' => 'images/h-1.png']])
            ->and($title['textColor'])->toMatchArray(['lg:itemHover' => 'white'])
            ->and([$title['transitionDuration'], $title['transitionEase']])->toBe(['300', 'out'])
            // A design draws no keyboard-focus look: each item hover's value is the card's focus look too (keyboard.twin).
            ->and($styles['nodes']['background']['style']['opacity'])->toBe(['base' => '0', 'lg:itemHover' => '100', 'lg:itemFocus' => '100'])
            ->and($styles['nodes']['overlay']['style']['opacity'])->toBe(['base' => '0', 'lg:itemHover' => '50', 'lg:itemFocus' => '50'])
            ->and($title['textColor'])->toMatchArray(['lg:itemFocus' => 'white'])
            // The button component rules: on the card's hover it is the Light preset the design swaps in.
            ->and($styles['nodes']['button']['ref'])->toBe('uid-dark')
            ->and($styles['nodes']['button']['stateRefs'])->toBe(['lg:itemHover' => 'uid-light', 'lg:itemFocus' => 'uid-light'])
            ->and(array_values(array_filter($styles['nodes']['button']['decisions'], static fn (array $d): bool => $d['rule'] === 'keyboard.twin')))->toBe([
                ['breakpoint' => 'lg:itemFocus', 'group' => 'stateRefs', 'value' => 'uid-light', 'rule' => 'keyboard.twin', 'figma' => null, 'measure' => null, 'delta' => null],
            ])
            // Its style preset draws its ring, so the button takes none of its own.
            ->and($styles['nodes']['button']['style'])->not->toHaveKeys(['bgColor', 'textColor', 'outlineStyle'])
            ->and($styles['nodes']['button']['style']['transitionDuration'])->toBe('300')
            ->and($files['presets/default.json'])->toContain('"lg:itemHover": "uid-light"')
            ->and($files['component.php'])->toContain("'item' => true")
            ->and($dims('card'))->toBe([])
            ->and($dims('title'))->toBe(['nodes.title.style.opacity.siblingHover'])
            // The hover-only layer covers the card where it exists, by its values (P15).
            ->and($styles['nodes']['background']['style'])->toMatchArray(['position' => ['lg' => 'absolute'], 'insetAll' => ['lg' => '0'], 'imageWidth' => ['lg' => 'full'], 'imageHeight' => ['lg' => 'full']])
            ->and($files['templates/default.twig'])->not->toContain('class:');
    });

    it('names the item\'s hover when a group it changes has no item hover state', function () use ($snapshot) {
        // The card's hover also centres its title: textAlign takes no state.
        $snap = $snapshot();
        $snap['itemHovers']['c:d']['tree']['children'][2]['style']['textAlignHorizontal'] = 'CENTER';
        $styles = fl_fg_translator()->translate((new Interpreter())->interpret($snap, 'cards', 'Cards'));
        $issues = array_values(array_filter($styles['issues'], static fn (array $i): bool => $i['code'] === 'translate.hover.unsupported'));

        expect(array_map(static fn (array $i): array => [$i['node'], $i['message'], $i['data']], $issues))->toBe([[
            'title',
            'textAlign changes to center on the item\'s hover, but the registry gives textAlign no itemHover state: it is left out.',
            ['group' => 'textAlign', 'value' => 'center', 'state' => 'lg:itemHover'],
        ]])
            ->and($styles['nodes']['title']['style'])->not->toHaveKey('textAlign');
    });
});

describe('globals (J8, C11)', function () use ($text) {
    it('makes a component that declares itself a global a global set with its PresetField, rendered by fl.renderGlobal()', function () use ($text) {
        $snapshot = fl_fg_snap(fl_fg_node('FRAME', 'Header', ['layoutMode' => 'HORIZONTAL'], [$text('Brand', 'Ilumnia')]));
        $snapshot['root']['description'] = "Site header.\nCMS: global";
        $structure = (new Interpreter())->interpret($snapshot, 'site-nav', 'Site nav');
        $content = (new Modeler())->model($structure);
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), $content, 'x');
        $model = json_decode($files['content-model.json'], true);
        $definition = (new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('site-nav', $files)]))->get('site-nav');

        expect($structure['global'])->toBeTrue()
            ->and($model['engine'])->toBe('globals')
            ->and($model['globalSet']['handle'])->toBe('fl_site_nav')
            ->and($model)->not->toHaveKey('entryType')
            ->and($model['presetField']['handle'])->toBe('fl_site_nav_dropdown')
            ->and($definition->category())->toBe('globals')
            ->and($definition->craft())->toBe(['entryType' => null, 'engine' => null, 'presetField' => null, 'global' => 'fl_site_nav.fl_site_nav_dropdown']);
    });

    it('keeps a component without the declaration a module', function () use ($text) {
        $snapshot = fl_fg_snap(fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL'], [$text('Title', 'Hi')]));
        $snapshot['root']['description'] = 'A card. CMS: global is only a whole line.';
        $structure = (new Interpreter())->interpret($snapshot, 'card', 'Card');

        expect(isset($structure['global']))->toBeFalse()
            ->and((new Modeler())->model($structure)['contentModel']['engine'])->toBe('modules');
    });
});

describe('the root\'s tag (C7, C11)', function () use ($text) {
    // Pre:  $name is the component set's name; $global whether its description declares CMS: global
    // Post: returns the plan and the package of a two-version set of that name holding a title, read by Pipeline as
    //       a file of the test foundations
    $import = static function (string $name, bool $global, array $children = []) use ($text): array {
        $tree = static fn (int $w): array => fl_fg_node('COMPONENT', 'Root', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FIXED'], [$text('Title #h2', 'Hello'), ...$children], [0, 0, $w, 100]);
        $snapshot = fl_fg_set_snap(['Mobile' => $tree(390), 'Desktop' => $tree(1440)]);
        $snapshot['root']['name'] = $name;
        $snapshot['root']['description'] = $global ? "The site's chrome.\nCMS: global" : '';
        $handle = Naming::kebab(Naming::componentName($name));
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run($snapshot, $handle, Naming::componentName($name));
        $plan = array_map(static fn (array $doc): array => json_decode(Artifact::encode($doc), true), $plan);

        return $plan + ['handle' => $handle, 'package' => PackageBuilder::build($plan['structure'], $plan['styles'], $plan['content'], 'x')];
    };
    $root = static fn (array $plan): array => array_column($plan['structure']['nodes'], null, 'id')['section'];
    $landmarks = static fn (array $plan): array => array_values(array_filter($plan['structure']['issues'], static fn (array $i): bool => $i['code'] === 'contract.landmark'));

    it('makes a module\'s root a div in the structure, the manifest and the template, with a div\'s controls', function () use ($import, $root, $landmarks) {
        $plan = $import('Sections / Hero', false);
        $manifest = require fl_fg_write_package($plan['handle'], $plan['package']) . '/component.php';

        expect($root($plan)['tag'])->toBe('div')
            ->and($plan['styles']['nodes']['section']['profile'])->toBe('tag:div')
            ->and($manifest['variants']['default']['nodes'][0])->toMatchArray(['id' => 'section', 'tag' => 'div'])
            ->and($manifest['variants']['default']['nodes'][0])->not->toHaveKey('profile')
            ->and($plan['package']['templates/default.twig'])->toContain("<div {{ fl.attrs(c, 'section'")
            ->and($landmarks($plan))->toBe([])
            // A module's root keeps the controls a section root had: the two profiles allow the same groups, so
            // the presets stored under the old tag stay valid.
            ->and(fl_fg_figma_vocabulary()->allowed('tag:div'))->toEqualCanonicalizing(fl_fg_figma_vocabulary()->allowed('tag:section'));
    });

    it('renders a global\'s root as the landmark its set\'s name marks, #footer or #nav, keeping a div\'s controls and the name without the mark', function () use ($import, $root, $landmarks) {
        $footer = $import('Layout / Footer #footer', true);
        $nav = $import('Navigation / Header #nav', true);
        $dir = fl_fg_write_package($footer['handle'], $footer['package']);
        $manifest = require "{$dir}/component.php";
        $library = new ComponentLibrary(fl_fg_figma_registry(), [$dir]);
        $flex = ['nodes' => ['section' => ['style' => ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'textAlign' => 'center']]], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => []];

        expect($root($footer)['tag'])->toBe('footer')
            ->and($root($nav)['tag'])->toBe('nav')
            ->and($footer['handle'])->toBe('footer')
            ->and($footer['structure']['name'])->toBe('Footer')
            ->and($root($footer)['label'])->toBe('Footer')
            ->and($footer['content']['contentModel']['globalSet'])->toBe(['handle' => 'fl_footer', 'name' => 'Footer'])
            ->and($footer['styles']['nodes']['section']['profile'])->toBe('tag:div')
            ->and($manifest['variants']['default']['nodes'][0])->toMatchArray(['id' => 'section', 'tag' => 'footer', 'profile' => 'tag:div'])
            ->and($library->validate('footer', 'default', $flex)->errors())->toBe([])
            ->and($footer['package']['templates/default.twig'])->toContain("<footer {{ fl.attrs(c, 'section'")->toContain('</footer>')
            ->and($nav['package']['templates/default.twig'])->toContain("<nav {{ fl.attrs(c, 'section'")
            ->and(fl_fg_preview('footer', $footer['package']))->toMatch('#<footer [^>]*data-fl-node="section"#')
            ->and(fl_fg_preview('header', $nav['package']))->toMatch('#<nav [^>]*data-fl-node="section"#')
            ->and($landmarks($footer))->toBe([])
            ->and($landmarks($nav))->toBe([]);
    });

    it('warns of a global whose set\'s name marks no landmark, or one that is no landmark, and renders its root a div', function () use ($import, $root, $landmarks) {
        $bare = $import('Layout / Footer', true);
        $heading = $import('Layout / Footer #h2', true);

        expect($root($bare)['tag'])->toBe('div')
            ->and($root($heading)['tag'])->toBe('div')
            ->and($heading['structure']['name'])->toBe('Footer')
            ->and(array_map(static fn (array $i): array => [$i['severity'], $i['data']['rule'], $i['data']['step']], [...$landmarks($bare), ...$landmarks($heading)]))->toBe([['warning', 'C11', 'S1'], ['warning', 'C11', 'S1']])
            ->and($landmarks($bare)[0]['message'])->toContain('declares no landmark')
            ->and($landmarks($heading)[0]['message'])->toContain('marks #h2, which is no landmark')
            ->and($bare['package']['templates/default.twig'])->toContain("declares no landmark (DESIGN-CONTRACT C11)");
    });

    it('warns of a mark on a module\'s set, and of a landmark marked on a layer, and leaves each mark out of the names', function () use ($import, $root, $landmarks, $text) {
        $module = $import('Sections / Hero #footer', false);
        $layer = $import('Sections / Hero', false, [fl_fg_node('FRAME', 'Links #nav', ['layoutMode' => 'HORIZONTAL'], [$text('Link', 'Home')])]);
        $links = array_column($layer['structure']['nodes'], null, 'id')['links'] ?? null;

        expect($root($module)['tag'])->toBe('div')
            ->and($module['handle'])->toBe('hero')
            ->and(array_map(static fn (array $i): array => [$i['severity'], $i['data']['rule'], $i['data']['step']], $landmarks($module)))->toBe([['warning', 'C7', 'S1']])
            ->and($landmarks($module)[0]['message'])->toContain('is a module')
            ->and($links)->not->toBeNull()
            ->and($links['label'])->toBe('Links')
            ->and($links['tag'])->toBe('div')
            ->and(array_map(static fn (array $i): array => [$i['data']['rule'], $i['data']['step'], $i['node']], $landmarks($layer)))->toBe([['C7', 'S4', 'links']]);
    });

    it('lists a global\'s missing landmark in prepare.md as a check under S1', function () use ($import) {
        $steps = PrepareReport::steps(['structure' => $import('Layout / Footer', true)['structure'], 'styles' => ['issues' => []], 'content' => ['issues' => []]]);

        expect($steps['S1'] ?? [])->toContain(['instruction' => 'Mark the name of the set “Layout / Footer” with its landmark: #nav for a navigation (the site layout wraps it in the page\'s header), #footer for a footer, #header for a whole header the layout does not wrap.', 'severity' => 'warning']);
    });
});

describe('mirrors (J8 2a)', function () use ($text) {
    $mark = static fn (array $transform): array => fl_fg_node('TEXT', 'Wordmark', ['characters' => 'ilumnia', 'relativeTransform' => $transform,
        'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 40, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT'],
        'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]], 'layoutSizingHorizontal' => 'HUG', 'layoutSizingVertical' => 'HUG']);

    it('keeps a layer Figma mirrors upside down, and draws it so in the template', function () use ($mark) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Footer', ['layoutMode' => 'VERTICAL'], [$mark([[1, 0, 0], [0, -1, 48]])]));
        $nodes = array_column($structure['nodes'], null, 'id');
        $styles = fl_fg_translator()->translate($structure);

        expect($nodes['wordmark']['flip'])->toBe(['base' => ['x' => false, 'y' => true]])
            ->and(isset($nodes['section']['flip']))->toBeFalse()
            ->and($styles['nodes']['wordmark']['style']['scaleY'])->toBe('mirrored')
            ->and($styles['nodes']['section']['style'])->not->toHaveKeys(['scaleX', 'scaleY']);
    });

    it('mirrors only the versions Figma mirrors, and reports a turn it cannot draw', function () use ($mark) {
        $snapshot = fl_fg_set_snap([
            'Mobile' => fl_fg_node('COMPONENT', 'Breakpoint=Mobile', ['layoutMode' => 'VERTICAL'], [$mark([[-1, 0, 100], [0, 1, 0]])], [0, 0, 390, 100]),
            'Desktop' => fl_fg_node('COMPONENT', 'Breakpoint=Desktop', ['layoutMode' => 'VERTICAL'], [$mark([[0.7071, -0.7071, 0], [0.7071, 0.7071, 0]])], [0, 0, 1440, 100]),
        ]);
        $structure = (new Interpreter())->interpret($snapshot, 'f', 'F');
        $node = array_column($structure['nodes'], null, 'id')['wordmark'];
        $styles = fl_fg_translator()->translate($structure);
        expect($node['flip'])->toBe(['base' => ['x' => true, 'y' => false], 'lg' => ['x' => false, 'y' => false]])
            ->and($styles['nodes']['wordmark']['style']['scaleX'])->toBe(['base' => 'mirrored', 'lg' => 'normal'])
            // The turn is recorded, clockwise as CSS turns, for Translate to decide: an eighth turn changes the box.
            ->and($node['rotation'])->toBe(['lg' => 45.0])
            ->and(array_column(array_filter(fl_fg_translator()->translate($structure)['issues'], static fn (array $i): bool => $i['code'] === 'translate.rotate.unsupported'), 'data'))->toBe([['rotation' => 45.0, 'breakpoint' => 'lg']]);
    });

    it('turns a square a quarter turn as Figma does, clockwise, its box kept, and reports a turn that changes the box', function () {
        $chevron = static fn (string $name, array $box): array => fl_fg_node('RECTANGLE', $name, ['fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]], 'relativeTransform' => [[0, -1, 0], [1, 0, 0]], 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'], [], $box);
        $translation = fl_fg_translator()->translate(fl_fg_structure(fl_fg_node('FRAME', 'Row', ['layoutMode' => 'HORIZONTAL'], [$chevron('Chevron', [0, 0, 16, 16]), $chevron('Bar', [20, 0, 16, 40])])));

        expect($translation['nodes']['chevron']['style']['rotate'] ?? null)->toBe('90')
            ->and($translation['nodes']['bar']['style'])->not->toHaveKey('rotate')
            ->and(array_column(array_filter($translation['issues'], static fn (array $i): bool => $i['code'] === 'translate.rotate.unsupported'), 'node'))->toBe(['bar']);
    });

    it('leaves a layer Figma draws as it is alone', function () use ($mark) {
        expect(\celo4ever\fieldslibrary\figma\interpret\Normalize::transform(['relativeTransform' => [[1, 0, 12], [0, 1, 30]]]))->toBeNull()
            ->and(\celo4ever\fieldslibrary\figma\interpret\Normalize::transform([]))->toBeNull()
            ->and(\celo4ever\fieldslibrary\figma\interpret\Normalize::transform(['relativeTransform' => [[-1, 0, 0], [0, -1, 0]]]))->toBe(['x' => true, 'y' => true, 'rotation' => 0.0]);
    });
});

describe('absolute layers (I4d)', function () use ($text) {
    // A 400×200 card: a cover layer under everything, a 40×40 badge pinned 8 px from the top right corner
    // that overflows the bottom when $overflow, and a title in the flow.
    $card = static function (bool $overflow = false) use ($text): array {
        $cover = fl_fg_node('RECTANGLE', 'Shade', ['layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM'], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1], 'opacity' => 0.5]]], [], [0, 0, 400, 200]);
        $badge = fl_fg_node('RECTANGLE', 'Badge', ['layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'RIGHT', 'vertical' => 'TOP'], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 0, 'b' => 0, 'a' => 1]]]], [], [352, $overflow ? 180 : 8, 40, 40]);

        return fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL', 'clipsContent' => true], [$cover, $badge, $text('Title', 'Hi')], [0, 0, 400, 200]);
    };

    it('records where an absolute layer is anchored, and whether it covers its parent', function () use ($card) {
        $nodes = array_column(fl_fg_structure($card())['nodes'], null, 'id');

        expect($nodes['shade']['position']['base'])->toBe(['h' => 'stretch', 'v' => 'stretch', 'inset' => [0.0, 0.0, 0.0, 0.0], 'fill' => true])
            ->and($nodes['badge']['position']['base'])->toBe(['h' => 'end', 'v' => 'start', 'inset' => [8.0, 8.0, 152.0, 352.0], 'fill' => false])
            ->and(isset($nodes['title']['position']))->toBeFalse();
    });

    it('places them by their values: absolute with their insets, a relative parent, later siblings above (P15)', function () use ($card) {
        $structure = fl_fg_structure($card());
        $styles = fl_fg_styles($structure);
        $twig = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x')['templates/default.twig'];

        expect($styles['section'])->toMatchArray(['position' => 'relative', 'overflowY' => 'clip'])
            ->and($styles['shade'])->toMatchArray(['position' => 'absolute', 'insetAll' => '0'])
            ->and($styles['badge'])->toMatchArray(['position' => 'absolute', 'top' => '8px', 'right' => '8px'])
            ->and($styles['title']['position'])->toBe('relative')
            ->and($twig)->not->toContain('class:');
    });

    it('sizes an absolute layer exactly, draws a translucent shape as colour and opacity, and clips only what overflows', function () use ($card) {
        $inside = fl_fg_styles(fl_fg_structure($card()));
        $outside = fl_fg_styles(fl_fg_structure($card(true)));

        expect($inside['badge'])->toMatchArray(['imageWidth' => '40px', 'imageHeight' => '40px'])
            ->and($inside['shade'])->not->toHaveKey('imageWidth')
            ->and($inside['shade'])->toMatchArray(['bgColor' => 'black', 'opacity' => '50'])
            ->and($inside['section'])->not->toHaveKey('overflow')
            ->and($outside['section']['overflow'])->toBe('hidden');
    });

    it('spans a stretched image across its parent, its insets lost with a warning (an image keeps its own size between them)', function () use ($text) {
        $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
        $styles = static function (array $constraints, array $box) use ($text): array {
            $background = fl_fg_node('RECTANGLE', 'Background', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL']], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => $constraints], [], $box);
            $snapshot = fl_fg_snap(fl_fg_node('COMPONENT', 'Hero', ['layoutMode' => 'VERTICAL'], [$text('Title', 'Hello', 40), $background], [0, 0, 400, 300]));
            $snapshot['fills'] = ['r1' => 'fills/r1.png'];
            $styles = fl_fg_translator()->translate((new Interpreter())->interpret($snapshot, 'hero', 'Hero'));

            return [$styles['nodes']['background']['style'], array_values(array_filter($styles['issues'], static fn (array $issue): bool => $issue['code'] === 'translate.image.stretch'))];
        };
        // Stretched both ways, 10 px in from the top and the sides: it covers the hero, and each axis says what it lost.
        [$inset, $issues] = $styles(['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM'], [10, 10, 380, 290]);
        // Stretched sideways only, flush with both sides, at its own height from the top: no inset is lost.
        [$flush, $none] = $styles(['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP'], [0, 20, 400, 100]);

        expect($inset)->toMatchArray(['position' => 'absolute', 'insetAll' => '0', 'imageWidth' => 'full', 'imageHeight' => 'full'])
            ->and(array_column($issues, 'severity'))->toBe(['warning', 'warning'])
            ->and($issues[0]['message'])->toBe('“Background” is an image stretched between insets of 10px and 10px at base: an image keeps its own size between insets, so it spans its parent\'s whole width and the insets are lost.')
            ->and($flush)->toMatchArray(['position' => 'absolute', 'left' => '0', 'right' => '0', 'top' => '20px', 'imageWidth' => 'full'])
            ->and($none)->toBe([]);
    });

    it('lets an absolute layer that hugs its content along an axis take its content\'s size there (an open menu\'s panel)', function () use ($text) {
        $panel = fl_fg_node('FRAME', 'Panel', ['layoutMode' => 'VERTICAL', 'layoutPositioning' => 'ABSOLUTE', 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'HUG', 'primaryAxisSizingMode' => 'AUTO', 'constraints' => ['horizontal' => 'LEFT', 'vertical' => 'TOP']], [$text('Link', 'Benefits')], [0, 78, 300, 284]);
        $styles = fl_fg_styles(fl_fg_structure(fl_fg_node('FRAME', 'Bar', ['layoutMode' => 'HORIZONTAL'], [$text('Logo', 'Area'), $panel], [0, 0, 400, 78])));

        expect($styles['panel']['imageWidth'])->toBe('300px')
            ->and($styles['panel'])->not->toHaveKey('imageHeight');
    });
});

describe('rich text (I4e)', function () use ($text) {
    // A text whose characters 6..9 ('bold') are bold, 11..16 ('italic') italic and linked, 18..21 bigger.
    $mixed = static fn (string $name = 'Body', float $size = 16) => $text($name, "Some bold italic tail\nNext line", $size, [
        'characterStyleOverrides' => [0, 0, 0, 0, 0, 1, 1, 1, 1, 0, 2, 2, 2, 2, 2, 2, 0, 3, 3, 3, 3],
        'styleOverrideTable' => [
            '1' => ['fontWeight' => 700],
            '2' => ['fontStyle' => 'Italic', 'hyperlink' => ['type' => 'URL', 'url' => 'https://example.com/?a=1&b=2']],
            '3' => ['fontSize' => 24],
        ],
    ]);

    it('reads the runs of a text: bold, italic and links, and what else a run changes', function () use ($mixed) {
        $runs = \celo4ever\fieldslibrary\figma\interpret\Normalize::runs($mixed());

        expect(array_map(static fn (array $r): array => [$r['text'], $r['bold'], $r['italic'], $r['link'], $r['other']], $runs))->toBe([
            ['Some ', false, false, null, []],
            ['bold', true, false, null, []],
            [' ', false, false, null, []],
            ['italic', false, true, 'https://example.com/?a=1&b=2', []],
            [' ', false, false, null, []],
            ['tail', false, false, null, ['size']],
            ["\nNext line", false, false, null, []],
        ]);
    });

    it('keeps a web, mail, phone or relative link of a run and drops any other scheme, as a browser reads it (SECURITY-REVIEW-2026-11.md F22)', function () use ($text) {
        $linked = static fn (string $url) => \celo4ever\fieldslibrary\figma\interpret\Normalize::runs($text('Body', 'Read', 16, ['characterStyleOverrides' => [1, 1, 1, 1], 'styleOverrideTable' => ['1' => ['hyperlink' => ['type' => 'URL', 'url' => $url]]]]))[0]['link'];
        $html = \celo4ever\fieldslibrary\figma\model\RichText::class;
        $kept = ['https://example.com/a', 'http://example.com', 'mailto:hi@example.com', 'tel:+34600000000', '/docs', '#top', '?page=2', '//cdn.example.com/x', 'docs/start'];
        $dropped = ['javascript:alert(1)', 'JaVaScRiPt:alert(1)', " \tjava\nscript:alert(1)", "\x01javascript:alert(1)", 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)', 'file:///etc/passwd'];

        expect(array_map($linked, $kept))->toBe($kept)
            ->and(array_map($linked, $dropped))->toBe(array_fill(0, count($dropped), null))
            ->and($html::html(['runs' => [['text' => 'Read', 'bold' => false, 'italic' => false, 'link' => 'javascript:alert(1)', 'mark' => null]]], '', true))->toBe('Read')
            ->and($html::html(['runs' => [['text' => 'Read', 'bold' => false, 'italic' => false, 'link' => '/docs', 'mark' => null]]], '', true))->toBe('<a href="/docs">Read</a>')
            ->and(\celo4ever\fieldslibrary\render\views\LinkView::fromPlaceholder(['label' => 'Read', 'url' => 'javascript:alert(1)'])?->url)->toBe('#');
    });

    it('keeps a blank line as Figma draws its height: an empty paragraph, or an empty line in a heading', function () {
        $runs = [['text' => "One\n\nTwo", 'bold' => false, 'italic' => false, 'link' => null]];
        $html = \celo4ever\fieldslibrary\figma\model\RichText::class;

        expect($html::html(['runs' => $runs], '', false))->toBe('<p>One</p><p>&nbsp;</p><p>Two</p>')
            ->and($html::html(['runs' => $runs], '', true))->toBe('One<br><br>Two');
    });

    it('reports what a style sets that no group draws, and leaves what a run changes to the contract (C18)', function () use ($text) {
        $spaced = $text('Body', "First\nSecond", 16, ['characterStyleOverrides' => [0, 0, 0, 0, 0, 0, 1, 1], 'styleOverrideTable' => ['1' => ['letterSpacing' => 2, 'fontWeight' => 500]],
            'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT', 'paragraphSpacing' => 24, 'textTruncation' => 'ENDING', 'maxLines' => 2]]);
        $single = $text('Lead', 'One paragraph', 16, ['style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT', 'paragraphSpacing' => 24]]);
        $issues = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$spaced, $single]))['issues'];
        $of = static fn (string $code, string $node): array => array_column(array_filter($issues, static fn (array $i): bool => $i['code'] === $code && $i['node'] === $node), 'data');

        expect(array_filter($issues, static fn (array $i): bool => str_starts_with($i['code'], 'interpret.text.mixed')))->toBe([])
            ->and($of('interpret.text.unsupported', 'body'))->toBe([['properties' => ['paragraph spacing', 'truncation']]])
            ->and($of('interpret.text.unsupported', 'lead'))->toBe([]);
    });

    it('reports a text whose box is off its lines, which Figma draws with an old version of its style', function () {
        $title = static fn (string $name, array $style, float $height, string $characters = 'Article title'): array => fl_fg_node('TEXT', $name, [
            'characters' => $characters,
            'style' => $style + ['fontFamily' => 'Inter', 'fontWeight' => 500, 'fontSize' => 18, 'lineHeightPx' => 27, 'lineHeightUnit' => 'FONT_SIZE_%', 'textAlignHorizontal' => 'LEFT', 'textAutoResize' => 'WIDTH_AND_HEIGHT'],
            'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]],
        ], [], [0, 0, 200, $height]);
        $issues = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [
            $title('Stale', [], 30),
            $title('Fresh', [], 27),
            $title('Wrapped', ['textAutoResize' => 'HEIGHT'], 54),
            $title('Trimmed', ['leadingTrim' => 'CAP_HEIGHT'], 13),
            $title('Broken', [], 54, "Two\nlines"),
            // Figma lays each line of a percent line height at a whole pixel: six lines of 27.43 px are 162 px.
            $title('Rounded', ['textAutoResize' => 'HEIGHT', 'lineHeightPx' => 27.43], 162),
            $title('Old', ['textAutoResize' => 'HEIGHT', 'lineHeightPx' => 27.43], 150),
            // A pixel line height lays the block out whole, then rounds it up: two lines of 47.5 px are 95 px.
            $title('Pixels', ['textAutoResize' => 'HEIGHT', 'lineHeightPx' => 47.5, 'lineHeightUnit' => 'PIXELS'], 95),
            $title('Spaced', ['textAutoResize' => 'WIDTH_AND_HEIGHT', 'paragraphSpacing' => 12], 66, "Two\nlines"),
        ]))['issues'];

        expect(array_column(array_filter($issues, static fn (array $i): bool => $i['code'] === 'interpret.text.stale'), 'node'))->toBe(['stale', 'old']);
    });

    it('writes the HTML of a rich text: inline for a heading, paragraphs and lists otherwise, escaped', function () {
        $runs = [['text' => "A <b> ", 'bold' => false, 'italic' => false, 'link' => null], ['text' => "bold\nitem one\nitem two", 'bold' => true, 'italic' => false, 'link' => null]];
        $html = \celo4ever\fieldslibrary\figma\model\RichText::class;

        expect($html::html(['runs' => $runs], '', true))->toBe('A &lt;b&gt; <strong>bold</strong><br><strong>item one</strong><br><strong>item two</strong>')
            ->and($html::html(['runs' => $runs, 'lines' => ['none', 'unordered', 'unordered']], '', false))->toBe('<p>A &lt;b&gt; <strong>bold</strong></p><ul><li><strong>item one</strong></li><li><strong>item two</strong></li></ul>');
    });

    it('makes a marked heading an inline text and a marked text of lines a rich text in a div', function () use ($mixed, $text) {
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$mixed('Title #h2', 40), $mixed('Body')]));
        $nodes = array_column($structure['nodes'], null, 'id');
        $content = (new Modeler())->model($structure);
        $twig = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), $content, 'x')['templates/default.twig'];

        expect([$nodes['title']['tag'], $nodes['body']['tag']])->toBe(['h2', 'div'])
            ->and($content['props']['title']['kind'])->toBe('inlineText')
            ->and($content['props']['title']['placeholder'])->toBe(['html' => 'Some <strong>bold</strong> <a href="https://example.com/?a=1&amp;b=2"><em>italic</em></a> tail<br>Next line'])
            ->and($content['props']['body']['placeholder']['html'])->toStartWith('<p>Some <strong>bold</strong>')
            ->and(array_column($content['contentModel']['fields'], 'field'))->toBe(['fl_heading_tag', 'fl_inline_text', 'fl_simple_rich_text'])
            ->and($twig)->toContain("{{ fl.inlineIn(p.title, c, 'title') }}</{{ c.tag('title') }}>")
            ->and($twig)->toContain("<div {{ fl.attrs(c, 'body') }}>{{ p.body }}</div>");
    });
});

describe('text marks (C18, docs/figma/TEXT-MARKS.md)', function () use ($text) {
    $red = ['fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 0, 'b' => 0, 'a' => 1]]]];
    $styles = ['S:accent' => ['name' => 'Marks/Accent', 'type' => 'FILL'], 'S:light' => ['name' => 'Marks / Light', 'type' => 'TEXT'], 'S:other' => ['name' => 'Marks/Other', 'type' => 'TEXT'], 'S:link' => ['name' => 'Marks/Link', 'type' => 'TEXT']];
    // Pre:  $override is the style override of the heading's last word
    // Post: returns the snapshot of a component with the heading «Less possibility.», its word «possibility.» styled
    //       by $override, and the Marks styles of $styles
    $snap = static function (array $override) use ($text, $styles): array {
        $title = $text('Title #h2', 'Less possibility.', 32, ['characterStyleOverrides' => [...array_fill(0, 5, 0), ...array_fill(0, 12, 1)], 'styleOverrideTable' => ['1' => $override]]);
        $snapshot = fl_fg_snap(fl_fg_node('COMPONENT', 'Root', ['layoutMode' => 'VERTICAL'], [$title]));
        $snapshot['styles'] += $styles;

        return $snapshot;
    };
    $runs = static fn (array $override): array => array_map(static fn (array $run): array => [$run['text'], $run['bold'], $run['mark'], $run['other']], \celo4ever\fieldslibrary\figma\interpret\Normalize::runs(
        ['characters' => 'Less possibility.', 'style' => ['fontWeight' => 400, 'fontSize' => 32], 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]], 'characterStyleOverrides' => [...array_fill(0, 5, 0), ...array_fill(0, 12, 1)], 'styleOverrideTable' => ['1' => $override]],
        $styles,
    ));

    it('gives a run the mark its Marks paint or text style names, which holds what it changes; two names are a conflict', function () use ($runs, $red) {
        expect($runs($red + ['inheritFillStyleId' => 'S:accent']))->toBe([['Less ', false, null, []], ['possibility.', false, 'Accent', []]])
            ->and($runs(['fontWeight' => 700, 'fontSize' => 40, 'inheritTextStyleId' => 'S:light']))->toBe([['Less ', false, null, []], ['possibility.', false, 'Light', []]])
            ->and($runs($red + ['fontSize' => 40, 'inheritFillStyleId' => 'S:accent']))->toBe([['Less ', false, null, []], ['possibility.', false, 'Accent', ['size']]])
            ->and($runs($red + ['inheritFillStyleId' => 'S:accent', 'inheritTextStyleId' => 'S:other']))->toBe([['Less ', false, null, []], ['possibility.', false, 'Accent', ['marks']]])
            ->and($runs($red))->toBe([['Less ', false, null, []], ['possibility.', false, null, ['color']]])
            ->and($runs(['fontWeight' => 700]))->toBe([['Less ', false, null, []], ['possibility.', true, null, []]]);
    });

    it('reports a range styled apart with no text mark, and one whose two styles name two marks, as contract.text_run (C18 · S4)', function () use ($snap, $red) {
        $of = static fn (array $override): array => array_values(array_filter((new ContractValidator())->validate($snap($override)), static fn (array $i): bool => $i['code'] === 'contract.text_run'));
        $loose = $of($red);
        $two = $of($red + ['inheritFillStyleId' => 'S:accent', 'inheritTextStyleId' => 'S:other']);

        expect($of($red + ['inheritFillStyleId' => 'S:accent']))->toBe([])
            ->and($of(['fontWeight' => 700]))->toBe([])
            ->and(array_column($loose, 'severity'))->toBe([Issues::ERROR])
            ->and($loose[0]['message'])->toBe('C18 · S4: Part of “Title #h2” changes its colour with no text mark: rich text keeps only bold, italic and links, so that part would take the text\'s own style. Give it a text mark: a paint style Marks/<name> for its colour or gradient, a text style Marks/<name> for its font, of the Brand\'s Figma foundations; or give it the text\'s own style.')
            ->and([$loose[0]['data']['rule'], $loose[0]['data']['step']])->toBe(['C18', 'S4'])
            ->and($two[0]['message'])->toContain('has a range whose paint style and text style name two text marks');
    });

    it('tells how an underlined link keeps its line, a text style Marks/Link with Underline, which imports as the link and its mark (F14)', function () use ($snap, $styles) {
        $link = ['hyperlink' => ['type' => 'URL', 'url' => 'https://example.com/more'], 'textDecoration' => 'UNDERLINE'];
        $of = static fn (array $override): array => array_values(array_filter((new ContractValidator())->validate($snap($override)), static fn (array $i): bool => $i['code'] === 'contract.text_run'));
        $linked = $of($link);
        $plain = $of(['textDecoration' => 'UNDERLINE']);
        $marked = \celo4ever\fieldslibrary\figma\interpret\Normalize::runs(
            ['characters' => 'Less possibility.', 'style' => ['fontWeight' => 400, 'fontSize' => 32], 'characterStyleOverrides' => [...array_fill(0, 5, 0), ...array_fill(0, 12, 1)], 'styleOverrideTable' => ['1' => $link + ['inheritTextStyleId' => 'S:link']]],
            $styles,
        );

        expect(array_column($linked, 'severity'))->toBe([Issues::ERROR])
            ->and($linked[0]['message'])->toContain("changes its decoration with no text mark")
            ->and($linked[0]['message'])->toEndWith("A link's underline is such a change: a link in a text takes the text's look, with no line, so a text mark draws it, a text style Marks/Link with Underline in the text's font, its size bound to no variable.")
            ->and($linked[0]['data']['fix'])->toEndWith("For the underlined link, apply a text style Marks/Link with Underline, in the text's font and its size bound to no variable.")
            ->and($plain)->toHaveCount(1)
            ->and($plain[0]['message'])->not->toContain('Marks/Link')
            ->and($plain[0]['data']['fix'])->not->toContain('Marks/Link')
            ->and($of($link + ['inheritTextStyleId' => 'S:link']))->toBe([])
            ->and(array_map(static fn (array $run): array => [$run['text'], $run['link'], $run['mark'], $run['other']], $marked))->toBe([['Less ', null, null, []], ['possibility.', 'https://example.com/more', 'Link', []]]);
    });

    it('makes a marked heading an inline text whose word is the mark\'s span, and refuses a mark the foundations lack (contract.text_mark)', function () use ($snap, $red) {
        $snapshot = $snap($red + ['inheritFillStyleId' => 'S:accent']);
        $structure = (new Interpreter())->interpret($snapshot, 'test', 'Test');
        $content = (new Modeler())->model($structure);
        $missing = array_values(array_filter(fl_fg_translator()->translate($structure)['issues'], static fn (array $i): bool => $i['code'] === 'contract.text_mark'));
        $declared = (new Translator(fl_fg_figma_vocabulary(), fl_fg_foundations() + ['marks' => [['slug' => 'accent', 'name' => 'Accent', 'fill' => ['color' => 'black-black-1']]]]))->translate($structure);
        $twig = PackageBuilder::build($structure, $declared, $content, 'x')['templates/default.twig'];

        expect($content['props']['title'])->toMatchArray(['kind' => 'inlineText', 'placeholder' => ['html' => 'Less <span class="fl-mark-accent">possibility.</span>']])
            ->and(array_column($content['contentModel']['fields'], 'field', 'handle')[$content['props']['title']['handle']])->toBe('fl_inline_text')
            ->and($twig)->toContain("{{ fl.inlineIn(p.title, c, 'title') }}")
            ->and(count($missing))->toBe(1)
            ->and($missing[0]['message'])->toBe('C18 · F1: part of “Title” uses the text mark “Accent”, which the Brand\'s Figma foundations do not have: export the foundations again.')
            ->and(array_filter($declared['issues'], static fn (array $i): bool => $i['code'] === 'contract.text_mark'))->toBe([]);
    });

    it('keeps a one-paragraph marked text a paragraph, an inline text, and a marked text of two paragraphs a rich text in a div', function () use ($text, $styles, $red) {
        $marked = static fn (string $name, string $characters): array => $text($name, $characters, 16, ['characterStyleOverrides' => [0, 0, 1, 1], 'styleOverrideTable' => ['1' => $red + ['inheritFillStyleId' => 'S:accent']]]);
        $snapshot = fl_fg_snap(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$marked('Lead', 'A bold claim'), $marked('Body', "A bold\nclaim")]));
        $snapshot['styles'] += $styles;
        $structure = (new Interpreter())->interpret($snapshot, 'test', 'Test');
        $nodes = array_column($structure['nodes'], null, 'id');
        $content = (new Modeler())->model($structure);

        expect([$nodes['lead']['tag'], $nodes['body']['tag']])->toBe(['p', 'div'])
            ->and([$content['props']['lead']['kind'], $content['props']['body']['kind']])->toBe(['inlineText', 'richText'])
            ->and($content['props']['lead']['placeholder'])->toBe(['html' => 'A <span class="fl-mark-accent">bo</span>ld claim']);
    });
});

describe('linked texts (I4g)', function () use ($text) {
    it('makes a text that is one link a link prop, its <a> keeping the text\'s look, and renders it', function () use ($text) {
        $more = $text('More', 'Read more', 16, ['style' => ['fontFamily' => 'Inter', 'fontWeight' => 600, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT', 'hyperlink' => ['type' => 'URL', 'url' => 'https://example.com/more']]]);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$text('Title', 'Hi', 30), $more]));
        $content = (new Modeler())->model($structure);
        $styles = fl_fg_translator()->translate($structure);
        $files = PackageBuilder::build($structure, $styles, $content, 'x');
        $html = fl_fg_preview('test', $files);

        expect(array_column($structure['nodes'], null, 'id')['more']['tag'])->toBe('a')
            ->and($content['props']['more'])->toMatchArray(['kind' => 'link', 'placeholder' => ['label' => 'Read more', 'url' => 'https://example.com/more']])
            ->and($content['contentModel']['fields'][1]['field'])->toBe('fl_link')
            ->and($styles['nodes']['more']['style']['textStyle'])->toBe('normal')
            // A link's profile has no text style: it is a control of its own, optional.
            ->and($styles['nodes']['more']['controls'])->toContain('+?textStyle')
            ->and($html)->toMatch('#<a href="https://example.com/more" class="[^"]*fl-text-normal[^"]*"[^>]*data-fl-node="more"[^>]*>Read more</a>#');
    });
});

describe('frames without auto layout (I4f)', function () use ($text) {
    it('places every child of a frame without auto layout by its constraints, the frame keeping its height', function () use ($text) {
        $title = ['absoluteBoundingBox' => ['x' => 100, 'y' => 150, 'width' => 200, 'height' => 24]] + $text('Title', 'Hi', 16, ['constraints' => ['horizontal' => 'CENTER', 'vertical' => 'BOTTOM']]);
        $tree = fl_fg_node('FRAME', 'Poster', ['layoutSizingVertical' => 'FIXED'], [$title], [0, 0, 400, 200]);
        $structure = fl_fg_structure($tree);
        $styles = fl_fg_styles($structure);
        $twig = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x')['templates/default.twig'];

        expect(array_column($structure['nodes'], null, 'id')['title']['position']['base'])->toMatchArray(['h' => 'center', 'v' => 'end', 'inset' => [150.0, 100.0, 26.0, 100.0]])
            ->and($styles['section']['minHeight'])->toBe('200px')
            ->and($styles['title']['imageWidth'])->toBe('200px')
            ->and($styles['title'])->toMatchArray(['position' => 'absolute', 'bottom' => '26px', 'left' => '1/2', 'translateX' => '-1/2'])
            ->and($twig)->not->toContain('class:')
            ->and(array_column($structure['issues'], 'severity', 'code')['interpret.layout.none'])->toBe('info');
    });
});

describe('fidelity (I5a)', function () use ($text) {
    it('keeps a container\'s fixed height as its minimum height, the root\'s too', function () use ($text) {
        $tree = fl_fg_node('FRAME', 'Hero', ['layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'FIXED'], [
            fl_fg_node('FRAME', 'Panel', ['layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'FIXED'], [$text('A', 'a')], [0, 0, 400, 300]),
        ], [0, 0, 400, 600]);
        $styles = fl_fg_styles(fl_fg_structure($tree));

        expect($styles['section']['minHeight'])->toBe('600px')
            ->and($styles['panel']['minHeight'])->toBe('300px');
    });
});

describe('text boxes and widths (J8)', function () use ($text) {
    // Pre:  $resize and $alignV are Figma's textAutoResize (null: the default NONE, which REST leaves out) and
    //       textAlignVertical; $box is the text's (x, y, w, h)
    // Post: returns a 16 px text with that box
    $boxed = static fn (string $name, ?string $resize, string $alignV, array $box, array $extra = []): array => ['absoluteBoundingBox' => ['x' => $box[0], 'y' => $box[1], 'width' => $box[2], 'height' => $box[3]]] + $text($name, $name, 16, $extra + [
        'style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT', 'textAlignVertical' => $alignV] + ($resize === null ? [] : ['textAutoResize' => $resize]),
    ]);

    it('keeps a text\'s vertical alignment and auto resize, and gives a box Figma fixes in the flow its height and its alignment', function () use ($boxed) {
        // The Hero tagline: it hugs its line on Mobile; on Desktop its box is fixed at 85 px, the line centred.
        $version = static fn (array $tagline, array $title, array $foot): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL'], [$tagline, $title, $foot], [0, 0, 400, 400]);
        $snapshot = fl_fg_set_snap([
            'Mobile' => $version(
                $boxed('Tagline', 'HEIGHT', 'TOP', [0, 0, 400, 25]),
                $boxed('Title', 'HEIGHT', 'CENTER', [0, 25, 400, 40]),
                $boxed('Foot', 'HEIGHT', 'TOP', [0, 65, 400, 20]),
            ),
            'Desktop' => $version(
                $boxed('Tagline', null, 'CENTER', [0, 0, 400, 85], ['layoutSizingVertical' => 'FIXED']),
                $boxed('Title', 'HEIGHT', 'CENTER', [0, 85, 400, 40]),
                $boxed('Foot', 'TRUNCATE', 'BOTTOM', [0, 125, 400, 60], ['layoutSizingVertical' => 'FIXED']),
            ),
        ]);
        $structure = (new Interpreter())->interpret($snapshot, 'hero', 'Hero');
        $nodes = array_column($structure['nodes'], null, 'id');
        $result = fl_fg_translator()->translate($structure);
        $styles = array_map(static fn (array $node): array => $node['style'], $result['nodes']);

        expect(array_intersect_key($nodes['tagline']['text']['base'], array_flip(['alignV', 'autoResize'])))->toBe(['alignV' => 'top', 'autoResize' => 'height'])
            ->and(array_intersect_key($nodes['tagline']['text']['lg'], array_flip(['alignV', 'autoResize'])))->toBe(['alignV' => 'center', 'autoResize' => 'none'])
            ->and($styles['tagline']['minHeight'])->toBe(['lg' => '85px'])
            ->and($styles['tagline']['textAlignY'])->toBe(['lg' => 'center'])
            ->and(array_column(array_filter($result['nodes']['tagline']['decisions'], static fn (array $d): bool => $d['breakpoint'] === 'lg'), 'rule', 'group'))->toMatchArray(['minHeight' => 'sizing.fixed_height.exact', 'textAlignY' => 'text.align_vertical'])
            // A box that follows its lines has no room to align in: the Footer title's Center draws nothing.
            ->and($styles['title'])->not->toHaveKey('textAlignY')->not->toHaveKey('minHeight')
            // A truncated box is fixed too; a narrower version that hugs resets the alignment.
            ->and($styles['foot']['textAlignY'])->toBe(['lg' => 'bottom'])
            ->and($styles['foot']['minHeight'])->toBe(['lg' => '60px'])
            ->and(array_column($result['issues'], 'code'))->not->toContain('translate.responsive.no_reset');
    });

    it('aligns an absolute text in the box its insets set, and gives one pinned by a single edge its height', function () use ($boxed) {
        // The Footer wordmark: Scale constraints set its box from its insets, 179 px for a 12 px line.
        $wordmark = $boxed('Wordmark', null, 'CENTER', [40, 400, 1300, 179], ['layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'SCALE', 'vertical' => 'SCALE'], 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED']);
        $badge = $boxed('Badge', null, 'BOTTOM', [40, 20, 200, 48], ['layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT', 'vertical' => 'TOP'], 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED']);
        $tree = fl_fg_node('FRAME', 'Footer', ['layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'FIXED'], [$boxed('Note', 'HEIGHT', 'TOP', [0, 0, 1440, 20]), $wordmark, $badge], [0, 0, 1440, 600]);
        $styles = fl_fg_styles(fl_fg_structure($tree));

        expect($styles['wordmark']['textAlignY'])->toBe('center')
            ->and($styles['wordmark'])->not->toHaveKey('minHeight')
            ->and($styles['badge'])->toMatchArray(['textAlignY' => 'bottom', 'minHeight' => '48px', 'imageWidth' => '200px']);
    });

    it('keeps widths Figma never changes: a fixed width across a column, no shrinking along a row, no wrapping of an auto-width text', function () use ($boxed, $text) {
        // 08's price row: an auto-width price beside a fixed 187 px tax label, in a row 1.25 px too narrow.
        $row = fl_fg_node('FRAME', 'Price row', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 4, 'layoutSizingHorizontal' => 'FILL'], [
            $boxed('Price', 'WIDTH_AND_HEIGHT', 'TOP', [0, 0, 93, 53], ['layoutSizingHorizontal' => 'HUG']),
            $boxed('Tax', 'HEIGHT', 'TOP', [97, 0, 187, 22], ['layoutSizingHorizontal' => 'FIXED']),
            $boxed('Rest', 'HEIGHT', 'TOP', [284, 0, 0, 22], ['layoutSizingHorizontal' => 'FILL']),
        ], [0, 0, 282.75, 53]);
        // 07's title: fixed at 852 px across a column that hugs it.
        $heading = fl_fg_node('FRAME', 'Heading', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'HUG'], [
            $boxed('Title', 'HEIGHT', 'TOP', [0, 0, 852, 141], ['layoutSizingHorizontal' => 'FIXED']),
            $text('Subtitle', 'Sub'),
        ], [0, 0, 852, 170]);
        $result = fl_fg_translator()->translate(fl_fg_structure(fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL', 'counterAxisAlignItems' => 'MIN'], [$row, $heading], [0, 0, 1000, 400])));
        $styles = array_map(static fn (array $node): array => $node['style'], $result['nodes']);
        $rule = static fn (string $id, string $group): ?string => array_column($result['nodes'][$id]['decisions'], 'rule', 'group')[$group] ?? null;

        expect($styles['price'])->toMatchArray(['flexShrink' => 'shrink-0', 'textWrap' => 'nowrap'])
            ->and($rule('price', 'flexShrink'))->toBe('sizing.no_shrink')
            ->and($rule('price', 'textWrap'))->toBe('text.auto_width')
            ->and($styles['tax'])->toMatchArray(['flexShrink' => 'shrink-0'])
            ->and($styles['tax'])->toHaveKey('imageWidth')->not->toHaveKey('textWrap')
            ->and($styles['rest'])->toMatchArray(['flexGrow' => 'fill'])->not->toHaveKey('flexShrink')
            ->and($styles['title']['imageWidth'])->toBe('852px')
            ->and($rule('title', 'imageWidth'))->toBe('sizing.fixed_cross')
            ->and($styles['title'])->not->toHaveKey('flexShrink');
    });

    it('keeps a fixed height along a column, as Figma never shrinks it, and lets a child that hugs or fills size as before (#311)', function () use ($boxed, $text) {
        // Area's hero at md: the iPad's screen, 453 px high, in a frame of 423 px whose padding leaves it 409.
        $screen = fl_fg_node('RECTANGLE', 'Screen', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']], 'layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FIXED'], [], [14, 14, 612, 453]);
        $ipad = fl_fg_node('FRAME', 'iPad', ['layoutMode' => 'VERTICAL', 'paddingTop' => 14, 'paddingLeft' => 14, 'paddingRight' => 14, 'layoutSizingVertical' => 'FIXED', 'clipsContent' => true], [
            $screen,
            $boxed('Caption', 'HEIGHT', 'TOP', [14, 467, 612, 20], ['layoutSizingHorizontal' => 'FILL']),
            $boxed('Rest', 'HEIGHT', 'TOP', [14, 487, 612, 0], ['layoutSizingHorizontal' => 'FILL', 'layoutSizingVertical' => 'FILL']),
        ], [0, 0, 640, 423]);
        $result = fl_fg_translator()->translate(fl_fg_structure(fl_fg_node('FRAME', 'Hero', ['layoutMode' => 'VERTICAL'], [$ipad], [0, 0, 640, 500])));
        $styles = array_map(static fn (array $node): array => $node['style'], $result['nodes']);
        $rule = static fn (string $id, string $group): ?string => array_column($result['nodes'][$id]['decisions'], 'rule', 'group')[$group] ?? null;

        expect($styles['screen'])->toMatchArray(['flexShrink' => 'shrink-0', 'imageHeight' => '453px'])
            ->and($rule('screen', 'flexShrink'))->toBe('sizing.no_shrink')
            ->and($styles['caption'])->not->toHaveKey('flexShrink')
            ->and($styles['rest'])->toMatchArray(['flexGrow' => 'fill'])->not->toHaveKey('flexShrink');
    });

    it('clips where a descendant passes a clipping frame, as Figma cuts every descendant, unless a frame between holds it', function () use ($boxed) {
        // 08's Mobile title: fixed at 656 px inside a 358 px column of a 390 px root that clips.
        $root = static fn (array $column, bool $columnClips = false): array => fl_fg_node('FRAME', 'Pricing', ['layoutMode' => 'VERTICAL', 'clipsContent' => true, 'paddingLeft' => 16, 'paddingRight' => 16], [
            fl_fg_node('FRAME', 'Heading', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'clipsContent' => $columnClips], [$column], [16, 0, 358, 60]),
        ], [0, 0, 390, 400]);
        $title = static fn (): array => $boxed('Title', 'HEIGHT', 'TOP', [16, 0, 656, 53], ['layoutSizingHorizontal' => 'FIXED']);
        $open = fl_fg_styles(fl_fg_structure($root($title())));
        $held = fl_fg_styles(fl_fg_structure($root($title(), true)));
        // A layer of a list item past the edge counts too, not only the template's.
        $cards = fl_fg_node('FRAME', 'Cards', ['layoutMode' => 'HORIZONTAL', 'layoutSizingHorizontal' => 'FILL'], [
            fl_fg_node('FRAME', 'Card 1', ['layoutMode' => 'VERTICAL'], [$boxed('Label', 'HEIGHT', 'TOP', [16, 100, 100, 20])], [16, 100, 100, 20]),
            fl_fg_node('FRAME', 'Card 2', ['layoutMode' => 'VERTICAL'], [$boxed('Label', 'HEIGHT', 'TOP', [290, 100, 187, 20], ['layoutSizingHorizontal' => 'FIXED'])], [290, 100, 80, 20]),
        ], [16, 100, 358, 20]);
        $listed = fl_fg_styles(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL', 'clipsContent' => true], [$cards], [0, 0, 390, 400])));

        expect($open['section']['overflow'] ?? null)->toBe('hidden')
            ->and($open['heading'])->not->toHaveKey('overflow')
            ->and($open['title']['imageWidth'])->toBe('656px')
            ->and($held['heading']['overflow'] ?? null)->toBe('hidden')
            ->and($held['section'])->not->toHaveKey('overflow')
            ->and($listed['section']['overflow'] ?? null)->toBe('hidden');
    });

    it('draws a photo in an ellipse round, as its layer\'s outline, and one in a rectangle square', function () {
        $photo = static fn (string $type): array => fl_fg_node($type, 'Avatar', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']], 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'], [], [0, 0, 48, 48]);
        $structure = static fn (string $type): array => fl_fg_structure(fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL'], [$photo($type)], [0, 0, 300, 100]));
        $round = $structure('ELLIPSE');
        $nodes = array_column($round['nodes'], null, 'id');

        expect([$nodes['avatar']['role'], $nodes['avatar']['shape'] ?? null])->toBe(['image', 'ellipse'])
            ->and(fl_fg_styles($round)['avatar']['borderRadius'] ?? null)->toBe('full')
            ->and(fl_fg_styles($structure('RECTANGLE'))['avatar'])->not->toHaveKey('borderRadius');
    });

    it('clips a rounded frame whose painted descendant reaches into a corner, as a flush photo under a card\'s radius', function () {
        $photo = static fn (array $props = []): array => fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']], 'layoutSizingHorizontal' => 'FILL'] + $props, [], [0, 0, 300, 160]);
        $card = static fn (array $child, array $props = ['cornerRadius' => 16]): array => fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL', 'clipsContent' => true] + $props, [$child, fl_fg_node('FRAME', 'Body', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL'], [], [0, 160, 300, 140])], [0, 0, 300, 300]);
        $styles = static fn (array $root): array => fl_fg_styles(fl_fg_structure($root));

        expect($styles($card($photo()))['section']['overflow'] ?? null)->toBe('hidden')
            ->and($styles($card($photo(), []))['section'])->not->toHaveKey('overflow')
            ->and($styles($card($photo(['rectangleCornerRadii' => [16, 16, 0, 0]])))['section'])->not->toHaveKey('overflow')
            ->and($styles($card(fl_fg_node('FRAME', 'Spacer', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL'], [], [0, 0, 300, 160])))['section'])->not->toHaveKey('overflow')
            // A header ruled along its bottom paints neither top corner.
            ->and($styles($card(fl_fg_node('FRAME', 'Header', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL', 'strokes' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]], 'strokeWeight' => 1, 'individualStrokeWeights' => ['top' => 0, 'right' => 0, 'bottom' => 1, 'left' => 0]], [], [0, 0, 300, 160])))['section'])->not->toHaveKey('overflow');
    });

    it('justifies a justified text', function () use ($text) {
        $justified = $text('Body', 'Text', 16, ['style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'JUSTIFIED']]);

        expect(fl_fg_styles(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$justified])))['body']['textAlign'] ?? null)->toBe('justify');
    });

    it('orders the children as each version does: Mobile\'s photo above its text, Desktop\'s after it', function () use ($text) {
        $photo = static fn (): array => fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']]], [], [0, 0, 300, 200]);
        $snapshot = fl_fg_set_snap([
            'Mobile' => fl_fg_node('COMPONENT', 'Breakpoint=Mobile', ['layoutMode' => 'VERTICAL'], [$photo(), $text('Title', 'Hi', 30)], [0, 0, 390, 400]),
            'Desktop' => fl_fg_node('COMPONENT', 'Breakpoint=Desktop', ['layoutMode' => 'HORIZONTAL'], [$text('Title', 'Hi', 30), $photo()], [0, 0, 1440, 400]),
        ]);
        $structure = (new Interpreter())->interpret($snapshot, 'split', 'Split');
        $nodes = array_column($structure['nodes'], null, 'id');
        $styles = array_map(static fn (array $n): array => $n['style'], fl_fg_translator()->translate($structure)['nodes']);

        expect($nodes['section']['children'])->toBe(['title', 'photo'])
            ->and([$nodes['title']['order'] ?? null, $nodes['photo']['order'] ?? null])->toBe([['base' => 2], ['base' => 1]])
            ->and([$styles['title']['order'] ?? null, $styles['photo']['order'] ?? null])->toBe([['base' => '2', 'lg' => 'none'], ['base' => '1', 'lg' => 'none']]);
    });

    it('underlines an underlined text, and reports a strikethrough, which no group draws', function () use ($text) {
        $decorated = static fn (string $decoration): array => $text('Note', 'Terms apply', 16, ['style' => ['fontFamily' => 'Inter', 'fontWeight' => 400, 'fontSize' => 16, 'lineHeightUnit' => 'INTRINSIC_%', 'textAlignHorizontal' => 'LEFT', 'textDecoration' => $decoration]]);
        $translate = static fn (string $decoration): array => fl_fg_translator()->translate(fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$decorated($decoration)])));
        $struck = $translate('STRIKETHROUGH');
        $issue = array_values(array_filter($struck['issues'], static fn (array $i): bool => $i['code'] === 'translate.text.decoration'));
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$decorated('UNDERLINE')]));
        $html = fl_fg_preview('test', PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x'));

        expect($translate('UNDERLINE')['nodes']['note']['style']['textDecoration'] ?? null)->toBe('always')
            ->and($html)->toMatch('#<p class="[^"]*\\bunderline\\b[^"]*"[^>]*data-fl-node="note"#')
            ->and($struck['nodes']['note']['style'])->not->toHaveKey('textDecoration')
            ->and($issue)->toHaveCount(1)
            ->and($issue[0])->toMatchArray(['severity' => 'warning', 'node' => 'note', 'message' => '“Note” is struck through in Figma, which the registry\'s Underline does not draw: it is left out.'])
            ->and($translate('NONE')['nodes']['note']['style'])->not->toHaveKey('textDecoration');
    });

    it('gives a rich text with list lines its markers and indent, which the plugin renders', function () use ($text) {
        $features = $text('Features', "Editable\nFast", 20, ['lineTypes' => ['UNORDERED', 'UNORDERED']]);
        $heading = $text('Kicker #h2', "One\nTwo", 30, ['lineTypes' => ['UNORDERED', 'NONE'], 'characterStyleOverrides' => [], 'styleOverrideTable' => []]);
        $structure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$heading, $features, $text('Plain', 'No list')]));
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x');
        $twig = $files['templates/default.twig'];
        $html = fl_fg_preview('test', $files);

        // Its lists are nodes of their own, which fl.richText() gives their classes (P15).
        expect($twig)->toContain("<div {{ fl.attrs(c, 'features') }}>{{ fl.richText(p.features, c, 'features') }}</div>")
            ->and($twig)->toContain("{{ fl.inlineIn(p.kicker, c, 'kicker') }}</{{ c.tag('kicker') }}>")
            ->and($twig)->not->toContain("fl.attrs(c, 'kicker', {class:")
            ->and($twig)->toContain("<{{ c.tag('plain') }} {{ fl.attrs(c, 'plain') }}>")
            ->and($html)->toMatch('#<div [^>]*data-fl-node="features"[^>]*><ul class="list-disc ps-\[1\.5em\]"[^>]*data-fl-node="features\.list"[^>]*><li>Editable</li><li>Fast</li></ul></div>#');
    });
});

describe('style variants as presets (I4i)', function () use ($text) {
    // A component set with Theme = Light | Dark: Dark paints the root black and has no Badge, but an extra Note.
    $themes = static function () use ($text): array {
        $variant = static fn (string $id, string $theme, array $fill, array $children) => ['nodeId' => $id, 'name' => "Theme={$theme}", 'properties' => ['Theme' => $theme], 'image' => "images/{$id}.png",
            'tree' => SnapshotBuilder::trim(fl_fg_declare(['id' => $id, 'name' => "Theme={$theme}", 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'layoutSizingVertical' => 'HUG', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 400, 'height' => 100], 'fills' => [['type' => 'SOLID', 'color' => $fill]], 'children' => $children]))];
        $white = ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1];
        $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];

        return ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '9:0', 'version' => '1', 'lastModified' => ''],
            'root' => ['id' => '9:0', 'name' => 'Promo', 'type' => 'COMPONENT_SET', 'properties' => ['Theme' => ['Light', 'Dark']]],
            'variants' => [
                $variant('9:1', 'Light', $white, [$text('Title', 'Hi', 24), $text('Badge', 'New')]),
                $variant('9:2', 'Dark', $black, [$text('Title', 'Hi', 24, ['fills' => [['type' => 'SOLID', 'color' => $white]]]), $text('Note', 'Extra')]),
            ],
            'styles' => fl_fg_style_map(), 'components' => [], 'componentSets' => []];
    };

    it('gives each other style combination a preset of the default tree, hiding what it lacks and reporting what it adds', function () use ($themes) {
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run($themes(), 'promo', 'Promo');
        $dark = $plan['styles']['presets']['dark'];
        $files = PackageBuilder::build($plan['structure'], $plan['styles'], $plan['content'], 'x');
        $preset = json_decode($files['presets/dark.json'], true);

        expect($plan['structure']['style'])->toBe(['name' => 'Light', 'properties' => ['Theme' => 'Light']])
            ->and([$dark['name'], $dark['versions']])->toBe(['Dark', ['base' => '9:2']])
            ->and($plan['styles']['nodes']['section']['style']['bgColor'])->toBe('white')
            ->and($dark['nodes']['section']['style']['bgColor'])->toBe('black')
            ->and($dark['nodes']['title']['style']['textColor'])->toBe('white')
            ->and($dark['nodes']['badge']['style'])->toBe(['visibility' => 'hidden'])
            ->and(array_column(array_filter($plan['styles']['issues'], static fn (array $i): bool => str_starts_with($i['code'], 'translate.preset')), 'code'))->toBe(['translate.preset.missing', 'translate.preset.extra'])
            ->and(json_decode($files['presets/default.json'], true)['name'])->toBe('Light')
            ->and([$preset['handle'], $preset['name'], $preset['isDefault'], $preset['sortOrder']])->toBe(['dark', 'Dark', false, 2]);
    });

    it('names the variant in the instruction of a contract issue only a style variant has, as in its message', function () use ($themes) {
        $snapshot = $themes();
        $snapshot['variants'][1]['tree']['fills'] = [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 0, 'b' => 0, 'a' => 1]]];
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run($snapshot, 'promo', 'Promo');
        $token = array_values(array_filter($plan['styles']['issues'], static fn (array $i): bool => $i['code'] === 'contract.token'))[0];

        expect($token['message'])->toBe('Dark: C4 · S2: the colour #ff0000 is bound to no colour variable of the Brand\'s Figma foundations: bind it in Figma.')
            ->and($token['data'])->toMatchArray(['rule' => 'C4', 'step' => 'S2', 'fix' => 'In the “Dark” variant: bind the colour #ff0000 to a colour variable of the Brand\'s Figma foundations.', 'preset' => 'dark'])
            ->and(PrepareReport::steps($plan)['S2'])->toBe([['instruction' => 'On “Promo”: in the “Dark” variant: bind the colour #ff0000 to a colour variable of the Brand\'s Figma foundations.', 'severity' => 'error']]);
    });

    it('removes from the package what a rebuild no longer writes, a dropped variant\'s preset or a sample of another type, but not its corrections', function () use ($themes) {
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run($themes(), 'promo', 'Promo');
        $files = PackageBuilder::build($plan['structure'], $plan['styles'], $plan['content'], 'x', ['hero' => ['ext' => 'png', 'bytes' => 'png']]);
        $existing = [...array_keys($files), 'presets/sepia.json', 'samples/hero.jpg', PackageBuilder::OVERRIDES, 'notes/overrides.json'];

        expect(PackageBuilder::stale($files, $existing))->toBe(['notes/overrides.json', 'presets/sepia.json', 'samples/hero.jpg'])
            ->and(PackageBuilder::stale($files, array_keys($files)))->toBe([]);
    });
});

describe('lists inside lists (I4a part 2)', function () use ($text) {
    // A heading and two plans, instances of «Plan», each a title and its own run of «Feature» instances (two and
    // three).
    $plan = static fn (string $name, string $title, array $features) => fl_fg_node('INSTANCE', $name, ['componentId' => 'c:plan', 'layoutMode' => 'VERTICAL'], [
        $text('Title', $title, 20),
        ...array_map(static fn (int $i, string $feature) => fl_fg_node('INSTANCE', 'Feature ' . ($i + 1), ['componentId' => 'c:feature', 'layoutMode' => 'HORIZONTAL'], [$text('Label', $feature)]), array_keys($features), $features),
    ]);
    $tree = static fn () => fl_fg_node('FRAME', 'Pricing', ['layoutMode' => 'HORIZONTAL'], [$text('Heading', 'Prices', 30), $plan('Plan 1', 'Basic', ['One page', 'Email']), $plan('Plan 2', 'Pro', ['Ten pages', 'Email', 'Phone'])]);
    $components = ['c:plan' => ['name' => 'Plan', 'set' => null], 'c:feature' => ['name' => 'Feature', 'set' => null]];

    it('collapses the inner lists first, so plans with different feature counts are one list, each item keeping its features', function () use ($tree, $components) {
        $structure = fl_fg_structure($tree(), [], $components);
        $nodes = array_column($structure['nodes'], null, 'id');
        $content = (new Modeler())->model($structure);
        $plans = $content['props']['plans'];

        expect(array_keys($nodes))->toBe(['section', 'heading', 'plan', 'title', 'feature', 'label'])
            ->and($nodes['plan']['list']['id'])->toBe('plans')
            ->and($nodes['feature']['list']['id'])->toBe('features')
            ->and(array_keys($plans['items']))->toBe(['title', 'features'])
            ->and($plans['items']['features']['kind'])->toBe('list')
            ->and($plans['placeholder'])->toBe([
                ['title' => 'Basic', 'features' => [['label' => 'One page'], ['label' => 'Email']]],
                ['title' => 'Pro', 'features' => [['label' => 'Ten pages'], ['label' => 'Email'], ['label' => 'Phone']]],
            ])
            ->and(array_column($content['contentModel']['lists'], 'prop'))->toBe(['features', 'plans'])
            ->and(array_column($content['contentModel']['lists'][1]['fields'], 'kit', 'handle'))->toBe(['headline' => 'text', 'fl_test_features' => 'list']);
    });

    it('builds nested loops that the plugin loads and renders, every item with its own features', function () use ($tree, $components) {
        $structure = fl_fg_structure($tree(), [], $components);
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x');
        $definition = (new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('test', $files)]))->get('test');
        $html = fl_fg_preview('test', $files);
        preg_match_all('#data-fl-node="label"[^>]*>([^<]+)<#', $html, $labels);

        expect($files['templates/default.twig'])->toContain('{% for item2 in item.features %}')
            ->and($files['templates/default.twig'])->toContain('item2.label')
            ->and(array_keys($definition->props()))->toBe(['heading', 'plans', 'plans.title', 'plans.features', 'plans.features.label'])
            ->and($labels[1])->toBe(['One page', 'Email', 'Ten pages', 'Email', 'Phone']);
    });

    it('gives the background video of each item of a list inside a list an id of its own, which its pause control names (J6)', function () use ($text, $components) {
        $art = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
        $plan = static fn (string $name, string $title, array $features) => fl_fg_node('INSTANCE', $name, ['componentId' => 'c:plan', 'layoutMode' => 'VERTICAL'], [
            $text('Title', $title, 20),
            ...array_map(static fn (int $i, string $feature) => fl_fg_node('INSTANCE', 'Feature ' . ($i + 1), ['componentId' => 'c:feature', 'layoutMode' => 'HORIZONTAL', 'fills' => [$art]], [$text('Label', $feature)]), array_keys($features), $features),
        ]);
        $tree = fl_fg_node('FRAME', 'Pricing', ['layoutMode' => 'HORIZONTAL'], [$text('Heading', 'Prices', 30), $plan('Plan 1', 'Basic', ['One page', 'Email']), $plan('Plan 2', 'Pro', ['Ten pages', 'Email', 'Phone'])]);
        $structure = fl_fg_structure($tree, [], $components);
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x', ['feature' => ['ext' => 'png', 'bytes' => '']]);
        $dom = fl_rd_dom(fl_fg_preview('test', $files, [SampleAssets::uid('test', 'feature') => AssetView::fromElement(new FakeAsset('/uploads/loop.mp4', null, null, 1920, 1080, 'video', 'video/mp4'))]));
        $ids = array_map(static fn (DOMElement $video): string => $video->getAttribute('id'), iterator_to_array($dom->query('//video[@data-fl-node="feature.background"]')));
        $controls = array_map(static fn (DOMElement $pause): string => $pause->getAttribute('aria-controls'), iterator_to_array($dom->query('//button[@data-fl-node="feature.background.pause"]')));

        expect($files['templates/default.twig'])->toContain("name: 'feature-background-' ~ loop.parent.loop.index ~ '-' ~ loop.index, video: item2.feature,")
            ->and(array_map(static fn (string $id): string => (string) preg_replace('#^.*-feature-background-#', '', $id), $ids))->toBe(['1-1', '1-2', '2-1', '2-2', '2-3'])
            ->and($controls)->toBe($ids);
    });

    it('gives the video of each item\'s image, in a list inside a list, an id of its own, which its pause control names', function () use ($text, $components) {
        $art = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
        $plan = static fn (string $name, string $title, array $features) => fl_fg_node('INSTANCE', $name, ['componentId' => 'c:plan', 'layoutMode' => 'VERTICAL'], [
            $text('Title', $title, 20),
            ...array_map(static fn (int $i, string $feature) => fl_fg_node('INSTANCE', 'Feature ' . ($i + 1), ['componentId' => 'c:feature', 'layoutMode' => 'HORIZONTAL'], [fl_fg_node('RECTANGLE', 'Photo', ['fills' => [$art]], [], [0, 0, 64, 64]), $text('Label', $feature)]), array_keys($features), $features),
        ]);
        $tree = fl_fg_node('FRAME', 'Pricing', ['layoutMode' => 'HORIZONTAL'], [$text('Heading', 'Prices', 30), $plan('Plan 1', 'Basic', ['One page', 'Email']), $plan('Plan 2', 'Pro', ['Ten pages', 'Email', 'Phone'])]);
        $structure = fl_fg_structure($tree, [], $components);
        $files = PackageBuilder::build($structure, fl_fg_translator()->translate($structure), (new Modeler())->model($structure), 'x', ['photo' => ['ext' => 'png', 'bytes' => '']]);
        $dom = fl_rd_dom(fl_fg_preview('test', $files, [SampleAssets::uid('test', 'photo') => AssetView::fromElement(new FakeAsset('/uploads/loop.mp4', null, null, 1920, 1080, 'video', 'video/mp4'))]));
        $ids = array_map(static fn (DOMElement $video): string => $video->getAttribute('id'), iterator_to_array($dom->query('//video[@data-fl-node="photo.video"]')));
        $controls = array_map(static fn (DOMElement $pause): string => $pause->getAttribute('aria-controls'), iterator_to_array($dom->query('//button[@data-fl-node="photo.video.pause"]')));

        // Every item renders the image, so the item's key keeps each video's id, and its pause control's, its own.
        expect($files['templates/default.twig'])->toContain("id: 'photo', key: loop.parent.loop.index ~ '-' ~ loop.index, asset: item2.photo}")
            ->and(array_map(static fn (string $id): string => (string) preg_replace('#^.*-photo-#', '', $id), $ids))->toBe(['1-1', '1-2', '2-1', '2-2', '2-3'])
            ->and($controls)->toBe($ids);
    });
});

describe('buttons declared in Figma or by map.json (C5)', function () use ($text) {
    // A section of four instances: two variants of «Button», whose Primary only map.json maps, a «Card / CTA» card
    // and a «Link card» outside a set, both named like buttons and declared or mapped by nothing.
    $section = static fn (): array => fl_fg_node('COMPONENT', 'Section', ['layoutMode' => 'VERTICAL'], [
        fl_fg_node('INSTANCE', 'Primary', ['componentId' => 'b:primary', 'layoutMode' => 'HORIZONTAL'], [$text('Label', 'Contact', 18)]),
        fl_fg_node('INSTANCE', 'Ghost', ['componentId' => 'b:ghost', 'layoutMode' => 'HORIZONTAL'], [$text('Label', 'More', 18)]),
        fl_fg_node('INSTANCE', 'Offer', ['componentId' => 'c:cta', 'layoutMode' => 'VERTICAL'], [$text('Title', 'Save 20 %', 24), $text('Body', 'This week only', 16)]),
        fl_fg_node('INSTANCE', 'Story', ['componentId' => 'c:link', 'layoutMode' => 'VERTICAL'], [$text('Heading', 'Our story', 24)]),
    ]);
    $components = [
        'b:primary' => ['name' => 'Style=Primary, State=Default', 'set' => 's:button'], 'b:ghost' => ['name' => 'Style=Ghost, State=Default', 'set' => 's:button'],
        'c:cta' => ['name' => 'Theme=Light', 'set' => 's:cta'], 'c:link' => ['name' => 'Link card', 'set' => null],
    ];
    $sets = ['s:button' => ['name' => 'Button'], 's:cta' => ['name' => 'Card / CTA']];
    $unmapped = static fn (array $issues): array => array_values(array_filter($issues, static fn (array $i): bool => $i['code'] === 'interpret.button.unmapped'));

    it('reports a button on another style in a narrower version, which takes the widest one\'s preset', function () use ($text) {
        $version = static fn (string $component, int $width): array => fl_fg_node('COMPONENT', 'Hero', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('INSTANCE', 'CTA', ['componentId' => $component, 'layoutMode' => 'HORIZONTAL'], [$text('Label', 'Contact', 18)]),
        ], [0, 0, $width, 200]);
        $components = ['b:small' => ['name' => 'Style=Primary, Size=Small', 'set' => 's:button'], 'b:large' => ['name' => 'Style=Primary, Size=Large', 'set' => 's:button'], 'b:phone' => ['name' => 'Style=Primary, Size=Large, Breakpoint=Mobile', 'set' => 's:button']];
        $sets = ['s:button' => ['name' => 'Button', 'description' => 'CMS: button']];
        $issues = static fn (string $mobile): array => array_values(array_filter((new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $version($mobile, 390), 'Desktop' => $version('b:large', 1440)], $components, $sets), 'hero', 'Hero')['issues'], static fn (array $i): bool => $i['code'] === 'interpret.button.variant_per_version'));
        $issue = $issues('b:small');

        expect($issue)->toHaveCount(1)
            ->and($issue[0])->toMatchArray(['severity' => 'warning', 'node' => 'cta', 'data' => ['variants' => ['base' => 'Button|Size=Small, Style=Primary', 'lg' => 'Button|Size=Large, Style=Primary']]])
            ->and($issue[0]['message'])->toBe('“CTA” is on another style in some versions (Button|Size=Small, Style=Primary at base, Button|Size=Large, Style=Primary at lg): a button takes one style preset, so every breakpoint draws the widest version\'s.')
            ->and($issues('b:large'))->toBe([])
            // Switching an inner instance to its own Mobile (S9) keeps its style.
            ->and($issues('b:phone'))->toBe([]);
    });

    it('reports a button\'s label per version and what an instance changes inside its button, which its style preset draws whole', function () use ($text) {
        $icon = static fn (string $component, bool $visible = true): array => fl_fg_node('INSTANCE', 'Arrow', ['componentId' => $component, 'visible' => $visible], [fl_fg_node('VECTOR', 'Vector', ['fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]])]);
        $button = static fn (string $name, array $children): array => fl_fg_node('INSTANCE', $name, ['componentId' => 'b:primary', 'layoutMode' => 'HORIZONTAL'], $children);
        $components = ['b:primary' => ['name' => 'Style=Primary', 'set' => 's:button'], 'c:right' => ['name' => 'Arrow right', 'set' => null, 'description' => 'CMS: icon'], 'c:up' => ['name' => 'Arrow up', 'set' => null, 'description' => 'CMS: icon']];
        $sets = ['s:button' => ['name' => 'Button', 'description' => 'CMS: button']];
        $version = static fn (string $label, int $width): array => fl_fg_node('COMPONENT', 'Hero', ['layoutMode' => 'VERTICAL'], [
            $button('Primary', [$text('Label', $label, 18), $icon('c:right')]),
            $button('Badge', [$text('Label', 'Try', 18), $text('Tag', 'New', 12), $icon('c:right', false)]),
            $button('Other', [$text('Label', 'More', 18), $icon('c:up')]),
        ], [0, 0, $width, 300]);
        $issues = (new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $version('Start', 390), 'Desktop' => $version('Get started', 1440)], $components, $sets), 'hero', 'Hero')['issues'];
        $of = static fn (string $code): array => array_column(array_filter($issues, static fn (array $i): bool => $i['code'] === $code), 'data', 'node');

        expect($of('interpret.versions.text'))->toBe(['primary' => ['texts' => ['Start', 'Get started']]])
            ->and($of('interpret.button.internals'))->toBe(['badge' => ['changes' => ['a second text «New»', 'its icon hidden']], 'other' => ['changes' => ['another icon than “Primary”']]]);
    });

    it('makes an instance a button only when map.json maps its component or a variant of its set, and stops a look-alike nothing declares', function () use ($section, $components, $sets, $unmapped) {
        $mapping = fl_fg_buttons('Button|Style=Primary');
        $structure = fl_fg_structure($section(), [], $components, $sets, $mapping);
        $nodes = array_column($structure['nodes'], null, 'id');
        $lookAlikes = $unmapped($structure['issues']);
        $styles = fl_fg_translator($mapping)->translate($structure);
        $errors = array_values(array_filter($styles['issues'], static fn (array $i): bool => $i['code'] === 'contract.button'));

        expect(array_column($structure['nodes'], 'role', 'id'))->toMatchArray(['primary' => 'button', 'ghost' => 'button', 'offer' => 'container', 'story' => 'container'])
            // The card's layers are its own nodes, not a button's label.
            ->and($nodes['offer']['children'])->toBe(['title', 'body'])
            ->and($nodes['story']['children'])->toBe(['heading'])
            ->and($nodes['offer']['instance'])->toBe(['componentId' => 'c:cta', 'component' => 'Theme=Light', 'set' => 'Card / CTA'])
            // The name decides nothing: it asks the design to declare what it is, once per set, on its first node.
            ->and(array_column($lookAlikes, 'node'))->toBe(['offer', 'story'])
            ->and(array_column($lookAlikes, 'severity'))->each->toBe('error')
            ->and($lookAlikes[0]['message'])->toBe('“Card / CTA” is named like a button or a link, but its description declares none of CMS: button, CMS: link, CMS: icon and CMS: container, and map.json maps none of its variants, so the plan cannot tell what “Offer” is (C5 · F2): if it is a button or a link, declare it and import it as style presets (php craft fields-library/figma/styles); if it is an icon, declare it CMS: icon; if it is neither, declare it CMS: container.')
            ->and($lookAlikes[0]['data'])->toMatchArray(['component' => 'Card / CTA|Theme=Light', 'rule' => 'C5', 'step' => 'F2', 'fix' => 'If “Card / CTA” is a button or a link, add the line `CMS: button` (or `CMS: link`) to its description and import it as style presets (php craft fields-library/figma/styles); if it is an icon, the line `CMS: icon`; if it is neither, the line `CMS: container`.'])
            ->and($lookAlikes[1]['data']['component'])->toBe('Link card')
            // An unmapped Style option of a declared set is still a button, and still the error.
            ->and($styles['nodes']['primary']['ref'])->toBe('uid-1')
            ->and(array_column($errors, 'node'))->toBe(['ghost'])
            ->and($errors[0]['severity'])->toBe('error')
            ->and($errors[0]['message'])->toBe('“Button|Style=Ghost, State=Default” is a button or link component map.json does not map (C5 · F2): import its set as style presets (php craft fields-library/figma/styles), or map it to one.')
            ->and($errors[0]['data'])->toMatchArray(['rule' => 'C5', 'step' => 'F2', 'fix' => 'Import the set “Button” as style presets (php craft fields-library/figma/styles), so map.json maps its variant “Style=Ghost, State=Default”, or map that variant to a style preset.']);
    });

    it('takes no instance for a button by its name without map.json, and declares nothing of a set it maps no variant of', function () use ($section, $components, $sets, $unmapped) {
        $bare = fl_fg_structure($section(), [], $components, $sets);
        $other = new Mapping(['schema' => Mapping::SCHEMA, 'components' => ['Button set|Style=Primary' => ['component' => 'button-style', 'preset' => 'p', 'name' => 'x', 'status' => 'proposed'], 'Button|Style=Draft' => ['component' => 'button-style', 'name' => 'no preset']]]);

        expect(array_unique(array_column(array_filter($bare['nodes'], static fn (array $n): bool => isset($n['instance'])), 'role')))->toBe(['container'])
            ->and(array_column(array_column($unmapped($bare['issues']), 'data'), 'component'))->toBe(['Button|Style=Primary, State=Default', 'Card / CTA|Theme=Light', 'Link card'])
            ->and($other->declaresButton(['componentId' => 'b:primary', 'component' => 'Style=Primary, State=Default', 'set' => 'Button']))->toBeFalse()
            ->and($other->declaresButton(['componentId' => 'b:x', 'component' => 'Style=Primary', 'set' => 'Button set']))->toBeTrue()
            ->and(fl_fg_buttons('Link card')->declaresButton(['componentId' => 'c:link', 'component' => 'Link card', 'set' => null]))->toBeTrue();
    });

    it('takes a set its description declares CMS: button for a button set, so its instances are the error contract.button until it is imported', function () use ($section, $components, $sets, $unmapped) {
        // «Button» declares itself; «Card / CTA» does not, whatever its name; «Link card» declares itself on its own.
        $declared = $sets;
        $declared['s:button']['description'] = "The library button.\nCMS: button";
        $standalone = $components;
        $standalone['c:link']['description'] = 'cms : Link';
        $structure = fl_fg_structure($section(), [], $standalone, $declared);
        $nodes = array_column($structure['nodes'], null, 'id');
        $styles = fl_fg_translator()->translate($structure);
        $errors = array_values(array_filter($styles['issues'], static fn (array $i): bool => $i['code'] === 'contract.button'));
        $imported = fl_fg_translator(fl_fg_buttons('Button|Style=Primary'))->translate(fl_fg_structure($section(), [], $standalone, $declared, fl_fg_buttons('Button|Style=Primary')));

        expect(array_column($structure['nodes'], 'role', 'id'))->toMatchArray(['primary' => 'button', 'ghost' => 'button', 'offer' => 'container', 'story' => 'button'])
            ->and($nodes['primary']['instance'])->toBe(['componentId' => 'b:primary', 'component' => 'Style=Primary, State=Default', 'set' => 'Button', 'cms' => 'button', 'fill' => null])
            ->and($nodes['story']['instance']['cms'])->toBe('link')
            ->and(array_column($unmapped($structure['issues']), 'node'))->toBe(['offer'])
            // Not imported yet: every instance of the declared sets is the error, and the build refuses the plan.
            ->and(array_column($errors, 'node'))->toBe(['primary', 'ghost', 'story'])
            ->and(array_column($errors, 'severity'))->each->toBe('error')
            ->and($errors[0]['message'])->toBe('“Button|Style=Primary, State=Default” is a button or link component map.json does not map (C5 · F2): import its set as style presets (php craft fields-library/figma/styles), or map it to one.')
            ->and(array_column(array_column($errors, 'data'), 'fix'))->toBe([
                'Import the set “Button” as style presets (php craft fields-library/figma/styles): map.json maps none of its variants yet.',
                'Import the set “Button” as style presets (php craft fields-library/figma/styles): map.json maps none of its variants yet.',
                'Import “Link card” as a style preset (php craft fields-library/figma/styles), or map it to one in map.json.',
            ])
            // Declared and imported: the mapped variant takes its preset, the one added since is still the error.
            ->and($imported['nodes']['primary']['ref'])->toBe('uid-1')
            ->and(array_column(array_filter($imported['issues'], static fn (array $i): bool => $i['code'] === 'contract.button'), 'node'))->toBe(['ghost', 'story']);
    });

    it('walks a look-alike that declares CMS: container as one, with no issue, its set\'s or its own line', function () use ($section, $components, $sets, $unmapped) {
        $declared = $sets;
        $declared['s:cta']['description'] = "A promotion card.\nCMS: container";
        $standalone = $components;
        $standalone['c:link']['description'] = 'cms: Container';
        $structure = fl_fg_structure($section(), [], $standalone, $declared, fl_fg_buttons('Button|Style=Primary'));
        $nodes = array_column($structure['nodes'], null, 'id');

        expect(array_column($structure['nodes'], 'role', 'id'))->toMatchArray(['offer' => 'container', 'story' => 'container'])
            ->and($nodes['offer']['children'])->toBe(['title', 'body'])
            ->and($unmapped($structure['issues']))->toBe([])
            // Only the declared one is left alone: the other look-alike still stops the plan.
            ->and(array_column($unmapped(fl_fg_structure($section(), [], $components, $declared, fl_fg_buttons('Button|Style=Primary'))['issues']), 'node'))->toBe(['story']);
    });

    it('leaves a look-alike the import\'s overrides make a container, and one whose component the snapshot lacks', function () use ($section, $components, $sets, $unmapped) {
        $tree = $section();
        $mapping = fl_fg_buttons('Button|Style=Primary');
        $figmaIds = array_column(fl_fg_structure($tree, [], $components, $sets, $mapping)['nodes'], 'figmaId', 'id');
        $overridden = fl_fg_structure($tree, ['nodes' => [$figmaIds['offer']['base'] => ['role' => 'container']]], $components, $sets, $mapping);
        $unknown = fl_fg_structure(fl_fg_node('COMPONENT', 'Section', ['layoutMode' => 'VERTICAL'], [fl_fg_node('INSTANCE', 'CTA', ['componentId' => 'x:gone', 'layoutMode' => 'VERTICAL'], [fl_fg_node('TEXT', 'Label', ['characters' => 'Go'])])]), [], $components, $sets, $mapping);

        // An override is the site's declaration, for a library set it cannot edit; a layer's own name declares nothing.
        expect(array_column($unmapped($overridden['issues']), 'node'))->toBe(['story'])
            ->and($unmapped($unknown['issues']))->toBe([]);
    });

    it('reads every CMS line of a description with the one parser, the global one included', function () {
        $snapshot = static fn (string $description): array => ['root' => ['description' => $description]];

        expect(CmsDeclaration::roles("The site's header.\r\nCMS: global\r\n  cms :  Button  \nCMS: global"))->toBe(['global', 'button'])
            ->and(CmsDeclaration::roles('Uses CMS: button inline, which declares nothing.'))->toBe([])
            ->and(CmsDeclaration::declares('CMS: global', CmsDeclaration::GLOBAL))->toBeTrue()
            ->and(CmsDeclaration::buttonRole("CMS: global\nCMS: link"))->toBe(CmsDeclaration::LINK)
            ->and(CmsDeclaration::buttonRole('CMS: global'))->toBeNull()
            ->and(CmsDeclaration::declares("A card.\nCMS: container", CmsDeclaration::CONTAINER))->toBeTrue()
            ->and(CmsDeclaration::buttonRole('CMS: container'))->toBeNull()
            ->and(CmsDeclaration::roles(null))->toBe([])
            ->and(Interpreter::isGlobal($snapshot("Footer\n  CMS:global")))->toBeTrue()
            ->and(Interpreter::isGlobal($snapshot('CMS: button')))->toBeFalse()
            ->and(Interpreter::isGlobal($snapshot('Not CMS: global')))->toBeFalse();
    });
});

describe('media a design draws but does not declare (C3, interpret.media.undeclared)', function () use ($text) {
    $solid = ['type' => 'SOLID', 'color' => ['r' => 0.9, 'g' => 0.9, 'b' => 0.9, 'a' => 1]];
    $gradient = ['type' => 'GRADIENT_LINEAR', 'gradientHandlePositions' => [['x' => 0, 'y' => 0.5], ['x' => 1, 'y' => 0.5], ['x' => 0, 'y' => 1]], 'gradientStops' => [['color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1], 'position' => 0], ['color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1], 'position' => 1]]];
    $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
    // Pre:  $children are REST nodes
    // Post: returns the interpret.media.undeclared issues of a component holding $children
    $undeclared = static fn (array $children): array => array_values(array_filter(
        (new Interpreter())->interpret(fl_fg_snap(fl_fg_node('COMPONENT', 'Teaser', ['layoutMode' => 'VERTICAL'], $children)), 'teaser', 'Teaser')['issues'],
        static fn (array $i): bool => $i['code'] === 'interpret.media.undeclared',
    ));

    it('warns once, under C3 · S5, on a layer named like media that draws a stand-in and holds no media fill', function () use ($text, $gradient, $undeclared) {
        $issues = $undeclared([
            fl_fg_node('FRAME', 'Video placeholder', ['layoutMode' => 'VERTICAL', 'fills' => [$gradient]], [
                fl_fg_node('ELLIPSE', 'Play', ['fills' => [$gradient]], [], [0, 0, 40, 40]),
                $text('Video coming soon', 'Video coming soon', 14),
            ]),
        ]);

        expect($issues)->toHaveCount(1)
            ->and($issues[0])->toMatchArray(['severity' => 'warning', 'node' => 'videoPlaceholder'])
            ->and($issues[0]['message'])->toBe('“Video placeholder” is named like media and draws a stand-in, but declares no image or video fill, so it is imported as a drawing and no editor can put media there. If an editor should change it, give the layer an image fill (Fill): it becomes a media field that takes an image or a video (C3 · S5).')
            ->and($issues[0]['data'])->toBe(['rule' => 'C3', 'step' => 'S5', 'fix' => 'If it holds media an editor changes, give it an image fill (Fill), the media\'s poster or a sample: it becomes a media field that takes an image or a video. If it is a drawing, leave it.'])
            ->and(PrepareReport::listed($issues[0]))->toBeTrue();
    });

    it('warns on a shape named like a logo that paints a solid colour', function () use ($solid, $undeclared) {
        expect(array_column($undeclared([fl_fg_node('RECTANGLE', 'Logo', ['fills' => [$solid]], [], [0, 0, 120, 40])]), 'node'))->toBe(['logo']);
    });

    it('says nothing of a block that holds its media, a layout block named after one, a layer with an image fill or a text', function () use ($text, $solid, $image, $undeclared) {
        expect($undeclared([
            fl_fg_node('FRAME', 'Media', ['layoutMode' => 'VERTICAL', 'fills' => [$solid]], [fl_fg_node('RECTANGLE', 'Image', ['fills' => [$image]], [], [0, 0, 320, 200])]),
            fl_fg_node('FRAME', 'Below image', ['layoutMode' => 'VERTICAL'], [$text('Caption', 'A caption', 14)]),
            fl_fg_node('RECTANGLE', 'Photo', ['fills' => [$image]], [], [0, 0, 320, 200]),
            $text('Logo', 'Fields Library.', 24),
        ]))->toBe([]);
    });
});

describe('link boxes (C20)', function () use ($text) {
    // Pre:  $url is a URL
    // Post: returns a layer's REST props for a prototype that opens $url on a click («On click → Open link»)
    $opens = static fn (string $url): array => ['interactions' => [['trigger' => ['type' => 'ON_CLICK'], 'actions' => [['type' => 'URL', 'url' => $url]]]]];
    $components = ['c:card' => ['name' => 'Card', 'set' => null]];
    // Pre:  $children are REST nodes; $root the root's own REST props
    // Post: returns [structure nodes by id, content, package files, issues] of a Header holding $children
    $plan = static function (array $children, array $root = []) use ($components): array {
        $structure = (new Interpreter())->interpret(fl_fg_snap(fl_fg_node('COMPONENT', 'Header', ['layoutMode' => 'HORIZONTAL'] + $root, $children, [0, 0, 1440, 80]), $components), 'header', 'Header');
        $content = (new Modeler())->model($structure);

        return [array_column($structure['nodes'], null, 'id'), $content, PackageBuilder::build($structure, fl_fg_translator()->translate($structure), $content, 'x'), $structure['issues']];
    };
    $codes = static fn (array $issues, string $node): array => array_values(array_column(array_filter($issues, static fn (array $i): bool => $i['node'] === $node), 'code'));

    it('makes a frame whose click opens a link one link around its content, with a link field of its own', function () use ($opens, $plan, $text) {
        [$nodes, $content, $files, $issues] = $plan([
            fl_fg_node('FRAME', 'Brand', ['layoutMode' => 'HORIZONTAL'] + $opens('https://example.com/'), [
                fl_fg_node('RECTANGLE', 'Logo mark', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL']]], [], [0, 0, 32, 32]),
                $text('Name', 'Fields Library', 20),
            ], [0, 0, 240, 32]),
        ]);
        $template = $files['templates/default.twig'];

        expect($nodes['brand']['href'])->toBe('https://example.com/')
            ->and($content['props']['brandLink'])->toMatchArray(['kind' => 'link', 'label' => 'Brand link', 'node' => 'brand', 'box' => true, 'placeholder' => ['label' => 'Brand', 'url' => 'https://example.com/']])
            ->and($content['contentModel']['fields'])->toContain(['handle' => 'brandLink', 'label' => 'Brand link', 'kit' => 'link', 'field' => 'fl_link'])
            ->and($template)->toContain("{% if p.brandLink and p.brandLink.url %}<a {{ fl.attrs(c, 'brand', p.brandLink.attrs()) }}>{% else %}<div {{ fl.attrs(c, 'brand') }}>{% endif %}")
            ->and($template)->toContain('{% if p.brandLink and p.brandLink.url %}</a>{% else %}</div>{% endif %}')
            ->and(array_filter($issues, static fn (array $i): bool => str_contains($i['code'], 'link')))->toBe([]);
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('header', $files)]);
        $html = fl_fg_preview('header', $files);

        $brand = json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)['settings']['nodes']['brand']['style'];

        expect($library->validate('header', 'default', json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)['settings'])->errors())->toBe([])
            // A link the keyboard reaches: its manifest node declares it, and it takes the library's ring (keyboard.ring).
            ->and($library->get('header')->toArray()['variants']['default']['nodes'][0]['children'][0]['focusable'] ?? null)->toBeTrue()
            ->and(array_intersect_key($brand, array_flip(['outlineStyle', 'outlineColor'])))->toBe(['outlineStyle' => ['focus' => 'solid'], 'outlineColor' => ['focus' => 'ink-accent']])
            ->and($html)->toMatch('~<a href="https://example\.com/"[^>]*data-fl-node="brand"[^>]*>\s*<img [^>]*data-fl-node="logoMark"~')
            ->and($html)->toMatch('~Fields Library</p>\s*</a>~');
    });

    it('declares the side of each link box\'s ring, inside where a box that clips would cut it, and presets/keyboard-looks rings an edited preset there', function () use ($opens, $plan, $text) {
        // A card that clips its rounded corners holds a link flush with its left edge and one clear of every edge.
        [, , $files] = $plan([
            fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL', 'clipsContent' => true, 'cornerRadius' => 16], [
                fl_fg_node('FRAME', 'Edge link', ['layoutMode' => 'HORIZONTAL'] + $opens('https://example.com/a'), [$text('Edge label', 'Docs', 16)], [0, 8, 120, 24]),
                fl_fg_node('FRAME', 'Inner link', ['layoutMode' => 'HORIZONTAL'] + $opens('https://example.com/b'), [$text('Inner label', 'Blog', 16)], [40, 40, 120, 24]),
            ], [0, 0, 400, 72]),
        ]);
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('header', $files)]);
        $preset = json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR);
        $side = static fn (string $id): ?string => $library->get('header')->node('default', $id)['initial']['focusRing'] ?? null;
        $inside = array_map(static fn (string $value): array => ['focus' => $value], Registry::FOCUS_RING['inside']);

        expect($side('edgeLink'))->toBe('inside')
            ->and($side('innerLink'))->toBe('outside')
            ->and($preset['settings']['nodes']['edgeLink']['style']['outlineInset'] ?? null)->toBe(['focus' => 'medium'])
            ->and($preset['settings']['nodes']['innerLink']['style']['outlineInset'] ?? null)->toBe(['focus' => 'out-medium']);

        // An edited preset of the import whose edge link lost its ring, or holds the box-shadow ring before 1.10.0:
        // the command gives it the Brand's ring on the side its package declares, not outside, where the card cuts it.
        foreach (['ringless' => [], 'the old ring' => ['boxShadow' => ['focus' => '0px_0px_0px_5px_#1199ff'], 'outlineStyle' => ['focus' => 'none']]] as $case => $ring) {
            $h = Harness::of($library);
            expect($h->manager()->install(ShippedPresets::loadDirs([Harness::shippedDir(['header/default.json' => $preset]) . '/header']))->ok())->toBeTrue();
            $stored = $h->manager()->byUid($preset['uid']);
            $settings = $stored->settings;
            $settings['nodes']['edgeLink']['style'] = array_diff_key($settings['nodes']['edgeLink']['style'], array_flip(['outlineStyle', 'outlineWidth', 'outlineInset', 'outlineColor', 'boxShadow'])) + $ring;
            $h->manager()->save($stored->with(['settings' => $settings]), 'Edit in the editor');
            KeyboardLooksUpgrade::run($h->manager(), false, ['header']);

            expect(array_intersect_key($h->manager()->byUid($preset['uid'])->settings['nodes']['edgeLink']['style'], $inside))->toEqual($inside, $case);
        }
    });

    it('gives each card of a list the link its own prototype opens', function () use ($opens, $plan, $text) {
        $card = static fn (string $title, string $url): array => fl_fg_node('INSTANCE', $title, ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'] + $opens($url), [$text('Title', $title, 20)]);
        [, $content] = $plan([fl_fg_node('FRAME', 'Cards', ['layoutMode' => 'HORIZONTAL'], [$card('Docs', 'https://example.com/docs'), $card('Blog', 'https://example.com/blog')])]);
        $list = array_values(array_filter($content['props'], static fn (array $prop): bool => $prop['kind'] === 'list'))[0];

        expect($list['items']['cardLink'])->toMatchArray(['kind' => 'link', 'box' => true])
            ->and(array_column(array_column($list['placeholder'], 'cardLink'), 'url'))->toBe(['https://example.com/docs', 'https://example.com/blog']);
    });

    it('refuses a link on the root or around a link, and imports a layer that is no frame as it is', function () use ($opens, $plan, $text, $codes) {
        $hyperlink = $text('Read more', 'Read more', 16, ['characterStyleOverrides' => [], 'style' => ['hyperlink' => ['type' => 'URL', 'url' => 'https://example.com/more']]]);
        [, $rootContent, , $rootIssues] = $plan([$text('Title', 'Hello', 20)], $opens('https://example.com/'));
        [$nodes, , $files, $issues] = $plan([
            fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL'] + $opens('https://example.com/card'), [$hyperlink]),
            $text('Tagline', 'Linked text', 16, $opens('https://example.com/text')),
        ]);

        expect(array_column(array_filter($rootIssues, static fn (array $i): bool => $i['code'] === 'contract.link'), 'severity'))->toBe([Issues::ERROR])
            ->and(array_column($rootContent['props'], 'kind'))->not->toContain('link')
            ->and($codes($issues, 'card'))->toContain('contract.link')
            ->and($files['templates/default.twig'])->not->toContain('<a ')
            ->and($nodes['card'])->not->toHaveKey('href')
            ->and($codes($issues, 'tagline'))->toContain('interpret.link.role')
            ->and($nodes['tagline'])->not->toHaveKey('href');
    });
});

describe('video slots (C17)', function () use ($text) {
    $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
    // Pre:  $target is a REST node id
    // Post: returns a layer's REST props for a prototype that plays $target on a click («Play video»)
    $plays = static fn (string $target): array => ['interactions' => [['trigger' => ['type' => 'ON_CLICK'], 'actions' => [['type' => 'UPDATE_MEDIA_RUNTIME', 'mediaAction' => 'PLAY', 'destinationId' => $target]]]]];
    // Pre:  $children are REST nodes; $samples is image node id => {ext, bytes}, as SampleImages::of() gives them
    // Post: returns [structure nodes by id, content, package files, issues, styles] of a Teaser holding $children, its
    //       presets previewing each of $samples at its sample uid
    $plan = static function (array $children, array $samples = []): array {
        $snapshot = fl_fg_snap(fl_fg_node('COMPONENT', 'Teaser', ['layoutMode' => 'VERTICAL'], $children, [0, 0, 1440, 600]));
        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $structure = (new Interpreter())->interpret($snapshot, 'teaser', 'Teaser');
        $styles = fl_fg_translator()->translate($structure);
        $content = (new Modeler())->model($structure);

        return [array_column($structure['nodes'], null, 'id'), $content, PackageBuilder::build($structure, $styles, $content, 'x', $samples), $structure['issues'], $styles];
    };

    it('makes the layer a control\'s «Play video» plays a player, with its poster, captions and «Plays as», and the control its button', function () use ($image, $plays, $plan) {
        // Figma plays a video only from a layer outside it: the Teaser's shape, the video an absolute layer under its
        // sibling play button.
        $video = fl_fg_node('FRAME', 'Video', ['fills' => [$image], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'STRETCH', 'vertical' => 'STRETCH']], [], [0, 0, 640, 360]);
        $button = fl_fg_node('FRAME', 'Play button', ['layoutMode' => 'VERTICAL', 'layoutGrow' => 1, 'layoutAlign' => 'STRETCH', 'primaryAxisAlignItems' => 'CENTER', 'counterAxisAlignItems' => 'CENTER'] + $plays($video['id']), [
            fl_fg_node('ELLIPSE', 'Play', ['fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]]]], [], [296, 156, 48, 48]),
        ], [0, 0, 640, 360]);
        [$nodes, $content, $files, , $styles] = $plan([fl_fg_node('FRAME', 'Player', ['layoutMode' => 'VERTICAL', 'clipsContent' => true, 'cornerRadius' => 16], [$video, $button], [0, 0, 640, 360])], ['video' => ['ext' => 'png', 'bytes' => '']]);
        $template = $files['templates/default.twig'];

        expect($nodes['video']['video'])->toBe(['mode' => 'player'])
            ->and($nodes['playButton']['play'])->toBe('video')
            ->and($content['props']['video'])->toMatchArray(['kind' => 'image', 'label' => 'Video', 'handle' => 'video'])
            ->and(array_column($content['contentModel']['fields'], 'field', 'handle'))->toMatchArray(['video' => 'fl_image_video', 'videoPoster' => 'fl_image', 'videoCaptions' => 'fl_video_captions', 'videoMode' => 'fl_video_mode', 'videoLink' => 'fl_video_link'])
            ->and(array_column($content['contentModel']['fields'], 'label', 'handle'))->toMatchArray(['videoLink' => 'Video link'])
            // The video is a node of the slot, and the slot and its play control sit by their values (P15).
            ->and($template)->toContain("{% include '_fl/_fragments/video.twig' with {c: c, fl: fl, meta: meta, id: 'video.video', name: 'video-video', video: p.video, link: p.videoLink, poster: p.videoPoster, captions: p.videoCaptions, mode: p.videoMode ?: 'player', control: true, layer: true, dims: false} only %}")
            ->and($template)->toContain("<div {{ fl.attrs(c, 'video') }}>")
            ->and($styles['nodes']['video']['style'])->toMatchArray(['position' => 'absolute', 'insetAll' => '0'])
            ->and($styles['nodes']['video.video']['style'])->toMatchArray(['position' => 'absolute', 'insetAll' => '0', 'imageWidth' => 'full', 'imageHeight' => 'full', 'objectFit' => 'cover'])
            ->and($styles['nodes']['playButton']['style']['position'])->toBe('relative')
            ->and($template)->not->toContain('_fl/_fragments/image.twig')
            ->and($template)->toContain("{% if c.visible('playButton') and (p.videoMode ?: 'player') == 'player' and (meta.mode == 'preview' or (p.video and p.video.isVideo()) or p.videoLink) %}")
            ->and($template)->toContain("<button type=\"button\" {{ fl.attrs(c, 'playButton', {'data-fl-video-play': true, 'aria-controls': 'fl-' ~ meta.component ~ '-' ~ meta.blockId ~ '-video-video', 'aria-label': 'Play video'|t('fields-library')})")
            ->and($template)->toContain("<span {{ fl.attrs(c, 'play') }} aria-hidden=\"true\"></span>");
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('teaser', $files)]);
        $preset = json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR);

        expect(array_keys($library->get('teaser')->props()))->toContain('video', 'videoPoster', 'videoCaptions', 'videoMode', 'videoLink')
            ->and($library->get('teaser')->props()['videoLink'])->toMatchArray(['type' => 'embed', 'source' => 'videoLink', 'placeholder' => ''])
            ->and($library->validate('teaser', 'default', $preset['settings'])->errors())->toBe([])
            // The play control is a <button> over the video: it takes the two-tone media ring, inside, since it fills
            // the player, whose rounded clip would cut a ring drawn outside it, and the player's corners, which it
            // paints nothing to show at rest, so its ring follows them. Its package node names that ring, as the
            // video's own controls do, which is what figma/keyboard-looks reads.
            ->and($preset['settings']['nodes']['player']['style']['overflow'] ?? null)->toBe('hidden')
            ->and($preset['settings']['nodes']['playButton']['style']['outlineStyle'] ?? null)->toBe(['focus' => 'solid'])
            ->and($preset['settings']['nodes']['playButton']['style']['outlineInset'] ?? null)->toBe(['focus' => 'medium'])
            ->and($preset['settings']['nodes']['playButton']['style']['outlineColor'] ?? null)->toBe(['focus' => 'black'])
            ->and($preset['settings']['nodes']['playButton']['style']['boxShadow'] ?? null)->toBe(['focus' => 'inset_0px_0px_0px_4px_#ffffff'])
            ->and($preset['settings']['nodes']['playButton']['style']['borderRadius'] ?? null)->toBe($preset['settings']['nodes']['player']['style']['borderRadius'] ?? 'none')
            ->and($library->get('teaser')->node('default', 'playButton')['initial']['focusRing'] ?? null)->toBe('media-inside')
            ->and($library->get('teaser')->node('default', 'video.video.pause')['initial']['focusRing'] ?? null)->toBe('media')
            ->and($library->get('teaser')->node('default', 'video.video.play')['initial']['focusRing'] ?? null)->toBe('media')
            ->and($library->get('teaser')->node('default', 'video')['initial']['focusRing'] ?? null)->toBeNull()
            ->and(array_key_exists('focusRing', $preset['settings']['nodes']['playButton']))->toBeFalse();
        // With a video in the slot (the sample's asset a video here), the player renders with its native controls,
        // which the keyboard reaches; the runtime takes them away, and the video out of the Tab order, only while its
        // play control shows (resources/runtime/video.js).
        $player = fl_rd_dom(fl_fg_preview('teaser', $files, [SampleAssets::uid('teaser', 'video') => AssetView::fromElement(new FakeAsset('/uploads/loop.mp4', null, null, 1920, 1080, 'video', 'video/mp4'))]))->query('//video')->item(0);

        expect($player?->getAttribute('data-fl-video'))->toBe('player')
            ->and($player->hasAttribute('controls'))->toBeTrue()
            ->and($player->hasAttribute('tabindex'))->toBeFalse();
    });

    it('makes a layer marked #video a loop, its own node the video', function () use ($image, $plan) {
        [$nodes, $content, $files] = $plan([fl_fg_node('RECTANGLE', 'Media #video', ['fills' => [$image]], [], [0, 0, 640, 360])], ['media' => ['ext' => 'png', 'bytes' => '']]);

        expect($nodes['media']['video'])->toBe(['mode' => 'loop'])
            ->and($nodes['media']['label'])->toBe('Media')
            ->and(array_keys($content['props']))->toContain('media', 'mediaPoster', 'mediaCaptions', 'mediaMode', 'mediaLink')
            // The layer is the video's box; the video and its pause control are the nodes Translate writes for it,
            // so the fragment finds the control a loop needs (a player otherwise).
            ->and($files['templates/default.twig'])->toContain("<div {{ fl.attrs(c, 'media') }}>{% include '_fl/_fragments/video.twig' with {c: c, fl: fl, meta: meta, id: 'media.video', name: 'media', video: p.media, link: p.mediaLink, poster: p.mediaPoster, captions: p.mediaCaptions, mode: p.mediaMode ?: 'loop'} only %}</div>")
            ->and(array_keys(json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)['settings']['nodes']))->toContain('media', 'media.video', 'media.video.pause');
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('teaser', $files)]);
        // With a video in the slot, the import's loop is the fragment's: no keyboard stop, its pause control its
        // control.
        $x = fl_rd_dom(fl_fg_preview('teaser', $files, [SampleAssets::uid('teaser', 'media') => AssetView::fromElement(new FakeAsset('/uploads/loop.mp4', null, null, 1920, 1080, 'video', 'video/mp4'))]));

        expect($library->validate('teaser', 'default', json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)['settings'])->errors())->toBe([])
            ->and($library->get('teaser')->node('default', 'media.video.pause')['initial']['focusRing'] ?? null)->toBe('media')
            ->and(json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)['settings']['nodes']['media.video.pause']['style']['outlineColor'] ?? null)->toBe(['focus' => 'black'])
            ->and($x->query('//video')->item(0)?->getAttribute('data-fl-video'))->toBe('loop')
            ->and($x->query('//video')->item(0)->getAttribute('tabindex'))->toBe('-1')
            ->and($x->query('//button[@data-fl-video-pause]')->item(0)?->hasAttribute('tabindex'))->toBeFalse();
    });

    it('keeps a loop\'s video out of a stacking context of its own, so its pause stacks above the layers laid over it', function () use ($image, $plan) {
        $white = ['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]];
        $cover = ['layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'STRETCH', 'vertical' => 'STRETCH']];
        [$nodes, , $files, , $styles] = $plan([
            fl_fg_node('FRAME', 'Background #video', ['fills' => [$image]] + $cover, [], [0, 0, 1440, 600]),
            fl_fg_node('FRAME', 'Overlay', ['fills' => [$white], 'opacity' => 0.4] + $cover, [], [0, 0, 1440, 600]),
            fl_fg_node('FRAME', 'Content', ['layoutMode' => 'VERTICAL'], [fl_fg_node('RECTANGLE', 'Mark', ['fills' => [$white]], [], [0, 0, 40, 40])], [0, 0, 1440, 40]),
        ]);
        $template = $files['templates/default.twig'];

        expect($nodes['background']['video'])->toBe(['mode' => 'loop'])
            ->and($template)->toContain("<div {{ fl.attrs(c, 'background') }}>")
            ->and($template)->toContain("link: p.backgroundLink, poster: p.backgroundPoster, captions: p.backgroundCaptions, mode: p.backgroundMode ?: 'loop', layer: true, dims: false} only %}")
            // The slot, its video and its pause control sit by their values (P15); the slot isolates nothing, so the
            // pause control stacks above the overlay.
            ->and($styles['nodes']['background']['style'])->toMatchArray(['position' => 'absolute', 'insetAll' => '0'])
            ->and($styles['nodes']['background']['style'])->not->toHaveKey('isolation')
            ->and($styles['nodes']['background.video.pause']['style'])->toMatchArray(['position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10'])
            // A loop layer lets clicks through to what is laid over it.
            ->and($styles['nodes']['background.video']['style']['pointerEvents'])->toBe(['loop' => 'none'])
            ->and($styles['nodes']['content']['style']['position'])->toBe('relative');
    });

    it('warns of a «Play video» on a layer with no media fill and of a #video with none, and makes no slot', function () use ($plays, $plan) {
        $box = fl_fg_node('FRAME', 'Box', ['layoutMode' => 'VERTICAL'], [], [0, 0, 640, 360]);
        $play = fl_fg_node('FRAME', 'Play', ['layoutMode' => 'HORIZONTAL'] + $plays($box['id']), [], [0, 360, 48, 48]);
        [$nodes, $content, , $issues] = $plan([$box, $play, fl_fg_node('FRAME', 'Clip #video', ['layoutMode' => 'VERTICAL'], [], [0, 400, 640, 100])]);
        $codes = array_column(array_filter($issues, static fn (array $i): bool => str_starts_with($i['code'], 'interpret.video.')), 'data', 'code');

        expect(array_keys($codes))->toEqualCanonicalizing(['interpret.video.target', 'interpret.video.no_fill'])
            ->and([$codes['interpret.video.target']['rule'], $codes['interpret.video.target']['step'], $codes['interpret.video.no_fill']['step']])->toBe(['C17', 'S5', 'S5'])
            ->and(array_filter($nodes, static fn (array $node): bool => isset($node['video']) || isset($node['play'])))->toBe([])
            ->and($nodes['clip']['label'])->toBe('Clip');
    });

    // A list's item has no poster, captions, «Plays as» or link of its own (Modeler::videoParts()): a video slot, and
    // the control that plays it, sit outside a list (C17 · S5). Inside an item an image takes a video all the same.
    $components = ['c:card' => ['name' => 'Card', 'set' => null]];
    $white = ['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]];
    // Pre:  $item returns the REST layers of one card; $around are REST nodes before the list
    // Post: returns [structure nodes by id, content, issues, PackageBuilder::errors()] of a Teaser holding $around, then
    //       a frame “Cards” holding two instances of the component Card, a list, each holding $item()'s layers
    $listed = static function (\Closure $item, array $around = []) use ($components): array {
        $cards = fl_fg_node('FRAME', 'Cards', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 20], [
            fl_fg_node('INSTANCE', 'Card 1', ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'], $item(), [0, 0, 640, 360]),
            fl_fg_node('INSTANCE', 'Card 2', ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'], $item(), [660, 0, 640, 360]),
        ], [0, 0, 1300, 360]);
        $snapshot = fl_fg_snap(fl_fg_node('COMPONENT', 'Teaser', ['layoutMode' => 'VERTICAL'], [...$around, $cards], [0, 0, 1440, 800]), $components);
        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $structure = (new Interpreter())->interpret($snapshot, 'teaser', 'Teaser');
        $content = (new Modeler())->model($structure);

        return [array_column($structure['nodes'], null, 'id'), $content, $structure['issues'], PackageBuilder::errors($structure, fl_fg_translator()->translate($structure), $content)];
    };
    // Pre:  $issues are a plan's issues
    // Post: returns its contract.video issues, in order
    $refused = static fn (array $issues): array => array_values(array_filter($issues, static fn (array $i): bool => $i['code'] === 'contract.video'));

    it('refuses a layer marked #video inside a list\'s item, once for the list, and imports it as the image it is', function () use ($image, $listed, $refused) {
        // The mark is one layer below the item's root, so the list is read up the item, not on the layer alone.
        [$nodes, $content, $issues, $errors] = $listed(static fn (): array => [fl_fg_node('RECTANGLE', 'Media #video', ['fills' => [$image]], [], [0, 0, 640, 360])]);
        $video = $refused($issues);

        expect($video)->toHaveCount(1)
            ->and([$video[0]['severity'], $video[0]['node']])->toBe([Issues::ERROR, 'media'])
            ->and(array_intersect_key($video[0]['data'], array_flip(['rule', 'step', 'list'])))->toBe(['rule' => 'C17', 'step' => 'S5', 'list' => 'Cards'])
            ->and($video[0]['data']['fix'])->toContain('out of the list')
            ->and($video[0]['message'])->toBe('“Media” is marked #video inside an item of the list “Cards”: a video slot sits outside a list, so none is made and it is imported as an image (C17 · S5).')
            ->and($nodes['media']['parent'])->toBe('card')
            ->and($nodes['media'])->not->toHaveKey('video')
            ->and(array_keys($content['props']))->not->toContain('mediaPoster', 'mediaCaptions', 'mediaMode', 'mediaLink')
            ->and(array_column($errors, 'code'))->toContain('contract.video');
    });

    it('refuses the video a «Play video» plays inside a list\'s item, and imports its control as a drawing', function () use ($image, $plays, $white, $listed, $refused) {
        // Each card's button plays its own card's video, as Figma lets a prototype play only a layer outside it.
        [$nodes, , $issues] = $listed(static function () use ($image, $plays, $white): array {
            $video = fl_fg_node('FRAME', 'Video', ['fills' => [$image], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'STRETCH', 'vertical' => 'STRETCH']], [], [0, 0, 640, 360]);
            $button = fl_fg_node('FRAME', 'Play button', ['layoutMode' => 'VERTICAL', 'layoutGrow' => 1, 'layoutAlign' => 'STRETCH', 'primaryAxisAlignItems' => 'CENTER', 'counterAxisAlignItems' => 'CENTER'] + $plays($video['id']), [
                fl_fg_node('ELLIPSE', 'Play', ['fills' => [$white]], [], [296, 156, 48, 48]),
            ], [0, 0, 640, 360]);

            return [fl_fg_node('FRAME', 'Player', ['layoutMode' => 'VERTICAL', 'clipsContent' => true], [$video, $button], [0, 0, 640, 360])];
        });
        $video = $refused($issues);

        expect(array_column($video, 'node'))->toBe(['video'])
            ->and($video[0]['severity'])->toBe(Issues::ERROR)
            ->and($video[0]['data']['list'])->toBe('Cards')
            ->and($video[0]['message'])->toContain('«Play video»')->toContain('its control is imported as a drawing')
            ->and($nodes['video'])->not->toHaveKey('video')
            ->and($nodes['playButton'])->not->toHaveKey('play');
    });

    it('refuses a play control inside a list\'s item whose video sits outside the list, which makes no player of that video', function () use ($image, $plays, $white, $listed, $refused) {
        // Its condition would read the item's fields, which hold no video: on the site it would never show.
        $video = fl_fg_node('FRAME', 'Video', ['fills' => [$image]], [], [0, 0, 640, 360]);
        [$nodes, , $issues] = $listed(static fn (): array => [
            fl_fg_node('FRAME', 'Play button', ['layoutMode' => 'VERTICAL'] + $plays($video['id']), [fl_fg_node('ELLIPSE', 'Play', ['fills' => [$white]], [], [0, 0, 48, 48])], [0, 0, 48, 48]),
        ], [$video]);
        $refusal = $refused($issues);

        expect(array_column($refusal, 'node'))->toBe(['playButton'])
            ->and($refusal[0]['severity'])->toBe(Issues::ERROR)
            ->and($refusal[0]['data']['list'])->toBe('Cards')
            ->and($refusal[0]['message'])->toBe('“Play button” plays a video from inside an item of the list “Cards”: a video\'s play control sits outside a list, beside its video, so it plays none and is imported as a drawing (C17 · S5).')
            ->and($nodes['video'])->not->toHaveKey('video')
            ->and($nodes['playButton'])->not->toHaveKey('play');
    });

    it('stops figma/plan and figma/build with the error where a video slot in a list\'s item made them fail on a PHP warning', function () use ($image, $components) {
        // Mobile and Desktop, so the refusal is the plan's only error: the plan then builds the package to check it
        // against the site, which, before the rule, read a video slot's key Model never gave a slot in a list.
        $version = static fn (int $width): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Cards', ['layoutMode' => 'VERTICAL', 'itemSpacing' => 24], [
                fl_fg_node('INSTANCE', 'Card 1', ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'], [fl_fg_node('RECTANGLE', 'Media #video', ['fills' => [$image]], [], [0, 0, $width, 300])], [0, 0, $width, 300]),
                fl_fg_node('INSTANCE', 'Card 2', ['componentId' => 'c:card', 'layoutMode' => 'VERTICAL'], [fl_fg_node('RECTANGLE', 'Media #video', ['fills' => [$image]], [], [0, 0, $width, 300])], [0, 324, $width, 300]),
            ], [0, 0, $width, 624]),
        ], [0, 0, $width, 624]);
        $snapshot = fl_fg_set_snap(['Mobile' => $version(390), 'Desktop' => $version(1440)], $components);
        $snapshot['root']['definitions'] = [];
        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $root = fl_fg_temp();
        mkdir("{$root}/workspaces/gallery", 0775, true);
        mkdir("{$root}/migrations", 0775, true);
        Artifact::write("{$root}/workspaces/gallery/snapshot.json", $snapshot);
        $rebuild = new Rebuild(new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()), "{$root}/packages", "{$root}/migrations", "{$root}/workspaces", static fn (array $model): array => [], static fn (string $handle): bool => false);
        // Craft's error handler turns a warning into an exception, which stopped the command.
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        }, E_WARNING | E_NOTICE);
        try {
            $plan = $rebuild->plan('gallery', null, 'Gallery');
            $build = $rebuild->build('gallery');
        } finally {
            restore_error_handler();
        }
        $errors = array_values(array_filter($plan['issues'], static fn (array $i): bool => $i['severity'] === Issues::ERROR));

        expect(array_column($errors, 'code'))->toBe(['contract.video'])
            ->and($errors[0]['node'])->toBe('media')
            ->and($plan['failed'])->toBeTrue()
            ->and($build['refused']['reason'] ?? null)->toBe('plan')
            ->and($build['refused']['messages'] ?? [])->toHaveCount(1)
            ->and($build['refused']['messages'][0] ?? '')->toStartWith('contract.video [media] “Media” is marked #video inside an item of the list “Cards”')
            ->and(is_dir("{$root}/packages/gallery"))->toBeFalse()
            ->and(glob("{$root}/migrations/*"))->toBe([]);
    });
});

describe('the picture a button sits on (Keyboard, Build)', function () use ($text) {
    it('declares media the node whose video a button a style dresses sits on, through a translucent overlay, so the style\'s Focus over an image applies there', function () use ($text) {
        $image = ['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL'];
        $cover = ['layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'STRETCH', 'vertical' => 'STRETCH']];
        $ink = ['r' => 0.0196, 'g' => 0.1059, 'b' => 0.1137, 'a' => 1];
        // Ilumnia's Kit / Video loop: a loop under the ink at 60 %, a mapped button in the content above both.
        $root = fl_fg_node('COMPONENT', 'Banner', ['layoutMode' => 'VERTICAL', 'fills' => [['type' => 'SOLID', 'color' => $ink]]], [
            fl_fg_node('FRAME', 'Background #video', ['fills' => [$image]] + $cover, [], [0, 0, 1440, 600]),
            fl_fg_node('FRAME', 'Overlay', ['fills' => [['type' => 'SOLID', 'color' => $ink, 'opacity' => 0.6]]] + $cover, [], [0, 0, 1440, 600]),
            fl_fg_node('FRAME', 'Content', ['layoutMode' => 'VERTICAL'], [
                $text('Title', 'Hello', 40),
                fl_fg_node('INSTANCE', 'CTA', ['componentId' => 'c:primary', 'layoutMode' => 'HORIZONTAL'], [$text('Label', 'Contact', 18)], [40, 300, 160, 54]),
            ], [40, 160, 640, 200]),
        ], [0, 0, 1440, 600]);
        // A well-formed uid for the style, so the preset the import writes validates whole.
        $mapping = new Mapping(['schema' => Mapping::SCHEMA, 'components' => ['Button|Style=Primary' => ['component' => 'button-style', 'preset' => '5b0c2f6e-8d1a-4c3e-9f7b-2a6d4e8c1b30', 'name' => 'Button|Style=Primary', 'status' => 'confirmed']]]);
        $snapshot = fl_fg_snap($root, ['c:primary' => ['name' => 'Style=Primary, State=Default', 'set' => 's:button']], ['s:button' => ['name' => 'Button']]);
        $snapshot['fills'] = ['r1' => 'fills/r1.png'];
        $structure = (new Interpreter([], $mapping))->interpret($snapshot, 'banner', 'Banner');
        $styles = fl_fg_translator($mapping)->translate($structure);
        $content = (new Modeler())->model($structure);
        $files = PackageBuilder::build($structure, $styles, $content, 'x');
        $library = new ComponentLibrary(fl_fg_figma_registry(), [fl_fg_write_package('banner', $files)]);

        expect(array_column($structure['nodes'], 'role', 'id'))->toMatchArray(['background' => 'container', 'cta' => 'button'])
            ->and(array_keys(array_filter($styles['nodes'], static fn (array $node): bool => isset($node['media']))))->toBe(['section'])
            ->and($styles['nodes']['section']['media'])->toBeTrue()
            // The package declares it, as a hero carousel's manifest does, so fl.attrs marks the element data-fl-media.
            ->and($files['component.php'])->toContain("'media' => true")
            ->and($library->get('banner')->node('default', 'section')['media'] ?? null)->toBeTrue()
            ->and($library->get('banner')->node('default', 'content')['media'] ?? null)->not->toBeTrue()
            // The button's ring is its style's, under Focus over an image there: the import gives it none of its own.
            ->and($styles['nodes']['cta'])->not->toHaveKey('focusRing')
            ->and($library->validate('banner', 'default', json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR)['settings'])->errors())->toBe([]);
    });
});

describe('masks, blend modes, dashes and alignments the snapshot keeps', function () use ($text) {
    $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];

    it('warns of a layer in the flow past its parent\'s padding and of an absolute row item off the row\'s centre line (contract.box), but of no crop, scroll, overlay, decoration or hidden layer', function () use ($text, $black) {
        // The Area header: a row centring its items under 20 px of top padding, its links pill set to Absolute
        // position 2 px below their line, and a «Promo» frame too wide for the row.
        $at = static fn (array $node, float $x, float $y, float $w, float $h): array => array_replace($node, ['absoluteBoundingBox' => ['x' => $x, 'y' => $y, 'width' => $w, 'height' => $h]]);
        $header = static fn (): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'HORIZONTAL', 'counterAxisAlignItems' => 'CENTER', 'paddingTop' => 20, 'paddingRight' => 40, 'paddingLeft' => 40], [
            $at($text('Logo', 'Area', 24), 40, 26, 59, 36),
            fl_fg_node('FRAME', 'Links', ['layoutMode' => 'HORIZONTAL', 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'CENTER', 'vertical' => 'TOP']], [$at($text('Label', 'Benefits', 16), 462.5, 36, 55, 20)], [438.5, 16, 403, 60]),
            fl_fg_node('FRAME', 'Promo', ['layoutMode' => 'HORIZONTAL'], [], [100, 20, 1200, 48]),
            // A crop, a scrolling row, an overlay and a decoration: the design's, not reported.
            fl_fg_node('FRAME', 'Crop', ['layoutMode' => 'VERTICAL', 'clipsContent' => true], [fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']]], [], [300, 0, 300, 300])], [300, 20, 100, 48]),
            fl_fg_node('FRAME', 'Strip', ['layoutMode' => 'HORIZONTAL', 'overflowDirection' => 'HORIZONTAL_SCROLLING'], [fl_fg_node('FRAME', 'Card', ['layoutMode' => 'VERTICAL'], [], [400, 20, 900, 48])], [400, 20, 100, 48]),
            fl_fg_node('FRAME', 'Glass', ['layoutMode' => 'VERTICAL', 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'LEFT_RIGHT', 'vertical' => 'TOP_BOTTOM']], [fl_fg_node('RECTANGLE', 'Tint', [], [], [0, 0, 1280, 68])], [0, 0, 1280, 68]),
            fl_fg_node('ELLIPSE', 'Glow', ['layoutPositioning' => 'ABSOLUTE', 'fills' => [['type' => 'SOLID', 'color' => $black]]], [], [600, 0, 40, 40]),
            fl_fg_node('FRAME', 'Old', ['layoutMode' => 'VERTICAL', 'visible' => false], [], [2000, 0, 10, 10]),
        ], [0, 0, 1280, 68]);
        $snapshot = fl_fg_set_snap(['Mobile' => $header(), 'Desktop' => $header()]);
        $boxes = array_values(array_filter((new ContractValidator())->validate($snapshot), static fn (array $i): bool => $i['code'] === 'contract.box'));

        expect(array_column($boxes, 'message'))->toBe([
            'C8 · S2: “Links” is set to Absolute position in a row that centres its items, 2 px below the row\'s centre line: its siblings sit on that line, so it looks misaligned. Centre it on the row\'s content (inside its padding).',
            'C8 · S2: “Promo” sticks out of its parent, past its padding: a layer in the flow lies within its parent\'s content box. Let it fill or hug, or size the parent to hold it; a layer meant to overhang is set to Absolute position.',
        ])
            ->and(array_column($boxes, 'severity'))->each->toBe('warning')
            ->and($boxes[0]['data'])->toMatchArray(['rule' => 'C8', 'step' => 'S2', 'fix' => 'Move “Links” 2 px up so its centre is the row\'s centre line, inside the row\'s padding.', 'versions' => ['Mobile', 'Desktop']]);
    });

    it('makes a shown mask layer the error contract.mask, inside a component too, since the CMS would draw it as a shape', function () use ($black) {
        $photo = static fn (): array => fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']]], [], [0, 0, 200, 200]);
        $version = static fn (): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL'], [
            fl_fg_node('FRAME', 'Media', ['layoutMode' => 'VERTICAL'], [fl_fg_node('ELLIPSE', 'Crop', ['isMask' => true, 'fills' => [['type' => 'SOLID', 'color' => $black]]], [], [0, 0, 200, 200]), $photo()]),
            fl_fg_node('INSTANCE', 'Avatar', ['componentId' => 'c:avatar', 'layoutMode' => 'VERTICAL'], [fl_fg_node('RECTANGLE', 'Circle', ['isMask' => true, 'fills' => [['type' => 'SOLID', 'color' => $black]]]), $photo()]),
            fl_fg_node('RECTANGLE', 'Old crop', ['isMask' => true, 'visible' => false, 'fills' => [['type' => 'SOLID', 'color' => $black]]]),
        ]);
        $snapshot = fl_fg_set_snap(['Mobile' => $version(), 'Desktop' => $version()], ['c:avatar' => ['name' => 'Avatar', 'set' => null]]);
        $masks = static fn (array $issues): array => array_values(array_filter($issues, static fn (array $i): bool => $i['code'] === 'contract.mask'));
        $issues = $masks((new ContractValidator())->validate($snapshot));
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), null, fl_fg_foundations()))->run($snapshot, 'media', 'Media');

        expect(array_column($issues, 'message'))->toBe([
            'C8 · S2: “Media › Crop” is a mask, which the CMS cannot draw: it would show as a shape over the layers it masks. Crop with a frame instead (Clip content, with the corner radius of the crop), or bake the masked result into an image fill.',
            'C8 · S2: “Circle” in the component “Avatar” is a mask, which the CMS cannot draw: it would show as a shape over the layers it masks. Crop with a frame instead (Clip content, with the corner radius of the crop), or bake the masked result into an image fill.',
        ])
            ->and(array_column($issues, 'severity'))->each->toBe('error')
            ->and($issues[0]['data'])->toMatchArray(['rule' => 'C8', 'step' => 'S2', 'fix' => 'Replace the mask “Media › Crop” with a frame that clips its content (Clip content, with the corner radius of the crop), or bake the masked result into an image fill.', 'figmaId' => $snapshot['variants'][1]['tree']['children'][0]['children'][0]['id'], 'versions' => ['Mobile', 'Desktop']])
            ->and($issues[1]['data']['figmaId'])->toBeNull()
            // In the plan it is an error on the node the mask became, so figma/build refuses the plan.
            ->and(array_column($masks($plan['structure']['issues']), 'node'))->toBe(['crop', null]);
    });

    it('warns once of a layer or a paint that blends, which no registry group draws, and is silent on pass-through and normal', function () use ($black) {
        $version = static fn (string $layer, string $fill): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL', 'blendMode' => 'PASS_THROUGH'], [
            fl_fg_node('RECTANGLE', 'Tint', ['blendMode' => $layer, 'fills' => [['type' => 'SOLID', 'blendMode' => $fill, 'color' => $black]], 'layoutSizingHorizontal' => 'FILL'], [], [0, 0, 100, 100]),
        ]);
        $structure = (new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $version('MULTIPLY', 'SCREEN'), 'Desktop' => $version('MULTIPLY', 'COLOR_DODGE')]), 'tint', 'Tint');
        $blended = fl_fg_translator()->translate($structure);
        $plain = fl_fg_translator()->translate((new Interpreter())->interpret(fl_fg_snap($version('NORMAL', 'NORMAL')), 'tint', 'Tint'));
        $warnings = array_values(array_filter($blended['issues'], static fn (array $i): bool => $i['code'] === 'translate.blend.unsupported'));
        $tint = array_column($structure['nodes'], null, 'id')['tint'];

        expect([$tint['paint']['base']['blend'], $tint['paint']['base']['fills'][0]['blend'], $tint['paint']['lg']['fills'][0]['blend']])->toBe(['multiply', 'screen', 'color-dodge'])
            ->and(array_column($structure['nodes'], null, 'id')['section']['paint']['base'])->not->toHaveKey('blend')
            ->and(array_column($warnings, 'message'))->toBe(['“Tint” blends the layer with multiply, a fill with screen and a fill with color-dodge in Figma: the registry has no blend mode, so it draws as normal.'])
            ->and($warnings[0]['data'])->toBe(['property' => 'blendMode', 'value' => ['multiply', 'screen', 'color-dodge']])
            ->and($warnings[0]['node'])->toBe('tint')
            ->and($blended['nodes']['tint']['style']['bgColor'])->toBe('black')
            ->and(array_column($plain['issues'], 'code'))->not->toContain('translate.blend.unsupported');
    });

    it('warns of wrapped lines spread across the height, which the registry cannot align, and reads it only where the layout wraps', function () use ($text) {
        $tags = static fn (array $props): array => fl_fg_node('COMPONENT', 'Tags', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 8, 'counterAxisSpacing' => 8] + $props, [$text('One', 'A', 16), $text('Two', 'B', 16)]);
        $plan = static function (array $props) use ($tags): array {
            $structure = (new Interpreter())->interpret(fl_fg_snap($tags($props)), 'tags', 'Tags');

            return [$structure['nodes'][0]['layout']['base'], array_values(array_filter(fl_fg_translator()->translate($structure)['issues'], static fn (array $i): bool => $i['code'] === 'translate.layout.align_content'))];
        };
        [$spreadLayout, $spread] = $plan(['layoutWrap' => 'WRAP', 'counterAxisAlignContent' => 'SPACE_BETWEEN']);
        [$packedLayout, $packed] = $plan(['layoutWrap' => 'WRAP', 'counterAxisAlignContent' => 'AUTO']);
        [$lineLayout, $line] = $plan(['counterAxisAlignContent' => 'SPACE_BETWEEN']);

        expect($spreadLayout['alignContent'])->toBe('between')
            ->and(array_column($spread, 'message'))->toBe(['“Tags” spreads its wrapped lines across its height in Figma (counterAxisAlignContent SPACE_BETWEEN): the registry has no align-content, so the lines stack at the start, the cross gap apart.'])
            ->and($spread[0]['data'])->toBe(['property' => 'counterAxisAlignContent', 'value' => 'SPACE_BETWEEN'])
            ->and($packedLayout)->not->toHaveKey('alignContent')
            ->and($packed)->toBe([])
            ->and($lineLayout)->not->toHaveKey('alignContent')
            ->and($line)->toBe([]);
    });

    it('sits a grid child where Figma aligns it in its cell: across the row by alignSelf, centred along it by centerX, and warns of the end', function () use ($text) {
        $child = static fn (string $name, string $h, string $v, string $width, string $height, int $i): array => fl_fg_node('FRAME', $name, [
            'layoutMode' => 'VERTICAL', 'gridRowAnchorIndex' => intdiv($i, 3), 'gridColumnAnchorIndex' => $i % 3, 'gridChildHorizontalAlign' => $h, 'gridChildVerticalAlign' => $v,
            'layoutSizingHorizontal' => $width, 'layoutSizingVertical' => $height,
        ], [$text('Label', $name, 16)], [0, 0, 100, 60]);
        $grid = fl_fg_node('COMPONENT', 'Grid', ['layoutMode' => 'GRID', 'gridColumnCount' => 3, 'gridRowCount' => 2, 'gridColumnsSizing' => 'repeat(3,minmax(0,1fr))', 'gridRowsSizing' => 'repeat(2,fit-content(100%))'], [
            $child('Auto', 'AUTO', 'AUTO', 'HUG', 'HUG', 0),
            $child('Middle', 'CENTER', 'CENTER', 'HUG', 'HUG', 1),
            $child('Bottom', 'MIN', 'MAX', 'FIXED', 'FIXED', 2),
            $child('Right', 'MAX', 'MIN', 'HUG', 'FIXED', 3),
            $child('Filled', 'CENTER', 'CENTER', 'FILL', 'FILL', 4),
        ]);
        $structure = fl_fg_structure($grid);
        $nodes = array_column($structure['nodes'], null, 'id');
        $result = fl_fg_translator()->translate($structure);
        $style = static fn (string $id): array => $result['nodes'][$id]['style'];
        $warnings = array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'translate.grid.align'));

        expect($nodes['middle']['size']['base']['gridAlign'])->toBe(['h' => 'center', 'v' => 'center'])
            ->and($nodes['auto']['size']['base'])->not->toHaveKey('gridAlign')
            ->and($style('auto'))->toMatchArray(['imageWidth' => 'fit', 'alignSelf' => 'left'])->not->toHaveKey('centerX')
            ->and($style('middle'))->toMatchArray(['imageWidth' => 'fit', 'alignSelf' => 'center', 'centerX' => 'auto'])
            ->and($style('bottom'))->toMatchArray(['alignSelf' => 'right'])->not->toHaveKey('centerX')
            ->and($style('right'))->toMatchArray(['alignSelf' => 'left'])->not->toHaveKey('centerX')
            ->and($style('filled'))->not->toHaveKeys(['alignSelf', 'centerX'])
            ->and(array_column($warnings, 'node'))->toBe(['right'])
            ->and($warnings[0]['message'])->toBe('“Right” sits at the end of its grid cell in Figma (gridChildHorizontalAlign MAX): the registry has no horizontal alignment of a grid child, so it sits at the start.')
            ->and((new \celo4ever\fieldslibrary\controls\Compiler(fl_fg_figma_registry()))->compileNode(['style' => $result['nodes']['middle']['style']]))->toContain('mx-auto')->toContain('self-center');
    });

    it('draws dashed strokes as a dashed border, warning that CSS dashes at its own length, and a version without dashes solid', function () {
        $box = static fn (array $dashes): array => fl_fg_node('FRAME', 'Box', ['layoutMode' => 'VERTICAL', 'strokeWeight' => 1, 'strokes' => [['type' => 'SOLID', 'color' => ['r' => 0.902, 'g' => 0.902, 'b' => 0.902, 'a' => 1]]], 'layoutSizingHorizontal' => 'FILL'] + ($dashes === [] ? [] : ['strokeDashes' => $dashes]), [], [0, 0, 200, 100]);
        $version = static fn (array $dashes): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL'], [$box($dashes)]);
        $structure = (new Interpreter())->interpret(fl_fg_set_snap(['Mobile' => $version([4, 2]), 'Desktop' => $version([])]), 'box', 'Box');
        $result = fl_fg_translator()->translate($structure);
        $warnings = array_values(array_filter($result['issues'], static fn (array $i): bool => $i['code'] === 'translate.stroke.dashes'));
        $box = array_column($structure['nodes'], null, 'id')['box'];

        expect($box['paint']['base']['dashes'])->toBe([4.0, 2.0])
            ->and($box['paint']['lg'])->not->toHaveKey('dashes')
            ->and($result['nodes']['box']['style'])->toMatchArray(['borderWidth' => 'thin', 'borderColor' => 'neutral-100', 'borderStyle' => ['base' => 'dashed', 'lg' => 'solid']])
            ->and(array_column($warnings, 'message'))->toBe(['“Box” has a dashed border in Figma (dashes and gaps of 4, 2 px): border-dashed draws its dashes at the browser\'s own length.'])
            ->and((new \celo4ever\fieldslibrary\controls\Compiler(fl_fg_figma_registry()))->compileNode(['style' => $result['nodes']['box']['style']]))->toContain('border-dashed')->toContain('lg:border-solid');
    });
});

describe('prepare.md files each issue under its step (PrepareReport)', function () use ($text) {
    $black = ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1];

    it('files the contract issues of a real plan under the step their data names, Translate\'s on their nodes, a button look-alike as a step and a warning as a check', function () use ($text, $black) {
        $wordmark = static fn (float $size, array $box): array => fl_fg_node('TEXT', 'Wordmark', ['characters' => 'ILUMNIA', 'style' => ['fontFamily' => 'Manrope', 'fontWeight' => 700, 'fontSize' => $size, 'lineHeightUnit' => 'INTRINSIC_%'], 'styles' => ['text' => 'S:h1'], 'layoutPositioning' => 'ABSOLUTE', 'constraints' => ['horizontal' => 'SCALE', 'vertical' => 'SCALE'], 'fills' => [['type' => 'SOLID', 'color' => $black]]], [], $box);
        // The flow's layers lie inside the variant's side padding, as Figma lays them out (contract.box otherwise).
        $inside = static function (array $node, float $dx) use (&$inside): array {
            $node['absoluteBoundingBox']['x'] += $dx;
            $node['children'] = array_map(static fn (array $child): array => $inside($child, $dx), $node['children'] ?? []);

            return $node['children'] === [] ? array_diff_key($node, ['children' => true]) : $node;
        };
        $version = static fn (float $width, float $size, array $box, float $side): array => fl_fg_node('COMPONENT', 'Breakpoint=x', ['layoutMode' => 'VERTICAL', 'paddingLeft' => $side, 'paddingRight' => $side], [
            ...array_map(static fn (array $layer): array => $inside($layer, $side), [
                fl_fg_node('INSTANCE', 'Ghost', ['componentId' => 'b:ghost', 'layoutMode' => 'HORIZONTAL'], [$text('Label', 'More', 18)]),
                fl_fg_node('INSTANCE', 'Offer', ['componentId' => 'c:cta', 'layoutMode' => 'VERTICAL'], [$text('Title', 'Save 20 %', 24)]),
                fl_fg_node('FRAME', 'Media', ['layoutMode' => 'VERTICAL'], [fl_fg_node('ELLIPSE', 'Crop', ['isMask' => true, 'fills' => [['type' => 'SOLID', 'color' => $black]]]), fl_fg_node('RECTANGLE', 'Photo', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r', 'scaleMode' => 'FILL']]])]),
                fl_fg_node('FRAME', 'Badge', ['layoutMode' => 'VERTICAL', 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 0, 'b' => 0, 'a' => 1]]]], [], [0, 0, 40, 40]),
            ]),
            $wordmark($size, $box),
        ], [0, 0, $width, 800]);
        $snapshot = fl_fg_set_snap(['Mobile' => $version(390, 88, [16, 700, 358, 50], 16), 'Desktop' => $version(1440, 318, [61, 600, 1317, 179], 40)],
            ['b:ghost' => ['name' => 'Style=Ghost, State=Default', 'set' => 's:button'], 'c:cta' => ['name' => 'Theme=Light', 'set' => 's:cta']], ['s:button' => ['name' => 'Button'], 's:cta' => ['name' => 'Card / CTA']]);
        $plan = (new Pipeline(fl_fg_figma_vocabulary(), fl_fg_buttons('Button|Style=Primary'), fl_fg_foundations()))->run($snapshot, 'promo', 'Promo');
        $steps = PrepareReport::steps($plan);
        $markdown = PrepareReport::markdown($plan);

        expect(array_keys($steps))->toBe(['F2', 'S2', 'S5', 'S7'])
            ->and($steps['F2'])->toBe([
                // Both errors, in the plan's order: Interpret's look-alike before Translate's unmapped variant.
                ['instruction' => 'On “Offer”: if “Card / CTA” is a button or a link, add the line `CMS: button` (or `CMS: link`) to its description and import it as style presets (php craft fields-library/figma/styles); if it is an icon, the line `CMS: icon`; if it is neither, the line `CMS: container`.', 'severity' => 'error'],
                ['instruction' => 'On “Ghost”: import the set “Button” as style presets (php craft fields-library/figma/styles), so map.json maps its variant “Style=Ghost, State=Default”, or map that variant to a style preset.', 'severity' => 'error'],
            ])
            ->and($steps['S2'])->toBe([
                ['instruction' => 'Replace the mask “Media › Crop” with a frame that clips its content (Clip content, with the corner radius of the crop), or bake the masked result into an image fill.', 'severity' => 'error'],
                ['instruction' => 'On “Badge”: bind the colour #ff0000 to a colour variable of the Brand\'s Figma foundations.', 'severity' => 'error'],
            ])
            ->and($steps['S7'])->toBe([['instruction' => 'On “Wordmark”: put it alone in a frame that fills the content, without padding and with its ratio locked, and scale it in that frame.', 'severity' => 'warning']])
            ->and($markdown)->toContain("## F2 · Base components\n\n- [ ] On “Offer”: if “Card / CTA” is a button or a link")
            ->and($markdown)->toContain('- [ ] On “Ghost”: import the set “Button”')
            ->and($markdown)->toContain('- [ ] Check: on “Wordmark”: put it alone in a frame')
            ->and($markdown)->not->toContain('Other contract points')
            // A listed issue is not counted again outside the contract.
            ->and(PrepareReport::listed(array_values(array_filter($plan['structure']['issues'], static fn (array $i): bool => $i['code'] === 'interpret.button.unmapped'))[0]))->toBeTrue()
            ->and(PrepareReport::listed(['code' => 'translate.blend.unsupported', 'data' => ['property' => 'blendMode']]))->toBeFalse();
    });

    it('files a colour without its registry token under F1 and a text with a size of its own under S9, which their messages do not cite', function () use ($text) {
        $card = fl_fg_node('COMPONENT', 'Card', ['layoutMode' => 'VERTICAL', 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0.0196, 'g' => 0.1059, 'b' => 0.1137, 'a' => 1]]]], [$text('Note', 'Hi', 20, ['styles' => ['text' => 'S:body']])]);
        $structure = (new Interpreter())->interpret(fl_fg_snap($card), 'card', 'Card');
        // A Brand whose site build lacks the foundations' tokens: the variable is bound, the registry has no class. The
        // note's black is the registry's own keyword, which no load gives.
        $stale = (new Translator(new Vocabulary(fl_fg_registry(), BrandCss::vars(BrandModel::defaults())), fl_fg_foundations()))->translate($structure);
        $sized = fl_fg_translator()->translate($structure);
        $steps = PrepareReport::steps(['structure' => $structure, 'styles' => ['issues' => [...$stale['issues'], ...$sized['issues']]], 'content' => ['issues' => []]]);

        expect($steps['F1'])->toBe([
            ['instruction' => 'On “Card”: run php craft fields-library/figma/foundations and the site build, so the colour variable “black/ink” gets its bgColor token.', 'severity' => 'error'],
        ])
            ->and($steps['S9'])->toBe([['instruction' => 'On “Note”: give it its style\'s size, “body/normal” (16 px in its version\'s mode): set the version\'s Font Size mode on its variant, and give no styled run a size of its own.', 'severity' => 'warning']])
            ->and($steps)->not->toHaveKey(PrepareReport::OTHER);
    });
});

describe('the rules the commands apply, each in its module', function () {
    it('refuses to build a plan with an error in any of its documents, listing every error in order (Build)', function () {
        $issue = static fn (string $code, string $severity): array => ['code' => $code, 'severity' => $severity, 'node' => null, 'message' => $code, 'data' => []];
        $structure = ['issues' => [$issue('interpret.layer.hidden', Issues::INFO), $issue('contract.tree', Issues::ERROR)]];
        $styles = ['issues' => [$issue('translate.value.exact', Issues::INFO), $issue('contract.token', Issues::ERROR)]];

        expect(array_column(PackageBuilder::errors($structure, $styles, ['issues' => [$issue('model.props.none', Issues::WARNING)]]), 'code'))->toBe(['contract.tree', 'contract.token'])
            ->and(PackageBuilder::errors(['issues' => []], ['issues' => [$issue('contract.text_size', Issues::WARNING)]], ['issues' => []]))->toBe([]);
    });

    it('takes a set\'s style component from its description\'s CMS line, never from its name (C5)', function () {
        $set = static fn (?string $description): array => ['root' => ['name' => 'Link button', 'description' => $description]];

        expect(StylePresetBuilder::componentFor($set("Buttons of the brand.\nCMS: button")))->toBe('button-style')
            ->and(StylePresetBuilder::componentFor($set('cms: Link')))->toBe('link-style')
            ->and(StylePresetBuilder::componentFor($set('CMS: global')))->toBeNull()
            ->and(StylePresetBuilder::componentFor($set(null)))->toBeNull();
    });

    it('records where a variant lies in its PNG when Figma exports past its box (a shadow), and gives Verify that origin', function () {
        $variant = static fn (string $id, string $name, array $box, ?array $render): array => ['id' => $id, 'name' => $name, 'type' => 'COMPONENT', 'absoluteBoundingBox' => $box, 'absoluteRenderBounds' => $render, 'children' => []];
        $document = ['id' => '5:0', 'name' => 'Nav', 'type' => 'COMPONENT_SET', 'children' => [
            $variant('5:1', 'Breakpoint=Desktop', ['x' => 0, 'y' => 0, 'width' => 1280, 'height' => 68], ['x' => 0, 'y' => 0, 'width' => 1280, 'height' => 68]),
            $variant('5:2', 'Breakpoint=Mobile', ['x' => 2220, 'y' => 1878, 'width' => 375, 'height' => 78], ['x' => 2216, 'y' => 1876, 'width' => 383, 'height' => 86]),
            $variant('5:3', 'Breakpoint=Tablet', ['x' => 1400, 'y' => 0, 'width' => 800, 'height' => 68], null),
        ]];
        $snapshot = SnapshotBuilder::build(['nodes' => ['5:0' => ['document' => $document, 'components' => [], 'componentSets' => [], 'styles' => []]]], 'k', '5:0');
        $structure = ['nodes' => [['id' => 'section', 'parent' => null, 'size' => []]], 'source' => ['images' => []]];

        expect(array_map(static fn (array $v): ?array => $v['imageOrigin'] ?? null, $snapshot['variants']))->toBe([null, ['x' => 4, 'y' => 2], null])
            ->and(isset($snapshot['variants'][1]['tree']['absoluteRenderBounds']))->toBeFalse()
            ->and(VerifyMeta::of('nav', $structure, [], $snapshot)['origins'])->toBe(['images/5-2.png' => ['x' => 4, 'y' => 2]]);
    });

    it('gives Verify each version\'s width and image, and each style variant\'s page and images (Verify)', function () {
        $run = fl_fg_run('ilumnia-hero', 'ilumnia-hero', 'Ilumnia · Hero');
        $meta = VerifyMeta::of('ilumnia-hero', $run['structure'], $run['styles'], fl_fg_snapshot('ilumnia-hero'));

        expect($meta['schema'])->toBe(VerifyMeta::SCHEMA)
            ->and($meta['widths'])->toBe(['base' => 390, 'lg' => 1440, 'md' => 768])
            ->and($meta['images'])->toBe($run['structure']['source']['images'])
            ->and($meta['presets'])->toBe(['editorial' => ['html' => 'render-editorial.html', 'images' => ['base' => 'images/2075-4008.png', 'lg' => 'images/251-921.png', 'md' => 'images/2129-4095.png']]])
            ->and(VerifyMeta::page())->toBe('render.html')
            ->and($meta['root'])->toBe('fl-verify');
    });

    it('lists the samples a site may fill with a looping video: an image\'s, each list item\'s own, a loop slot\'s and a box\'s own fill, never a player\'s (Verify)', function () {
        $node = static fn (string $id, ?string $parent, string $role, array $more = []): array => ['id' => $id, 'parent' => $parent, 'role' => $role] + $more;
        $structure = ['nodes' => [
            $node('section', null, 'container'),
            $node('card', 'section', 'container', ['list' => ['id' => 'cards', 'items' => [['images' => ['photo' => 'a']], ['images' => ['photo' => 'b']], ['images' => ['photo' => 'a']], ['images' => ['photo' => 'c']]]]]),
            $node('photo', 'card', 'image'),
            $node('loop', 'section', 'container', ['video' => ['mode' => 'loop']]),
            $node('player', 'section', 'container', ['video' => ['mode' => 'player']]),
            $node('panel', 'section', 'container', ['paint' => ['base' => ['fills' => [['type' => 'image', 'imageRef' => 'd']]]]]),
        ]];

        expect(VerifyMeta::loops($structure))->toBe(['photo', 'photoItem2', 'photoItem4', 'loop', 'panel']);
    });

    it('serves each sample a site may fill with a looping video as a video of the same file, and the others as images (Verify)', function () {
        $samples = dirname(__DIR__) . '/fixtures/figma/home-code/expected/package/home-code/samples';
        $dir = fl_fg_temp();
        mkdir("{$dir}/samples", 0775, true);
        foreach (['logo.png', 'codeScreenshot.png'] as $file) {
            copy("{$samples}/{$file}", "{$dir}/samples/{$file}");
        }
        $site = new \celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource(['site' => new AssetView('/uploads/site.jpg')]);
        $logo = SampleAssets::uid('home-code', 'logo');
        $shot = SampleAssets::uid('home-code', 'codeScreenshot');
        $found = (new SampleAssetSource('home-code', $dir, 'package/home-code', $site, ['logo']))->find([$logo, $shot, 'site']);
        [$width, $height] = (array) getimagesize("{$samples}/logo.png");

        expect($found[$logo]?->kind)->toBe('video')
            ->and($found[$logo]?->url)->toBe('package/home-code/samples/logo.png')
            ->and([$found[$logo]?->width, $found[$logo]?->height])->toBe([$width, $height])
            ->and($found[$shot]?->kind)->toBe('image')
            ->and($found['site']?->url)->toBe('/uploads/site.jpg')
            ->and((new SampleAssetSource('home-code', $dir, 'package/home-code', $site))->find([$logo])[$logo]?->kind)->toBe('image');
    });

    it('shows each loop\'s pause control on the video page as the runtime does on load, so a change to what the runtime does there fails here (Verify)', function () {
        $root = dirname(__DIR__, 2);
        $body = static function (string $file, string $start, string $end) use ($root): string {
            $source = (string) file_get_contents("{$root}/{$file}");
            $from = substr($source, (int) strpos($source, $start));

            return substr($from, 0, (int) strpos($from, $end));
        };
        $init = $body('resources/runtime/video.js', 'export function initVideos(', "\n}\n");
        $stops = $body('resources/figma/shoot.mjs', 'const pauseStops = ', "\n};\n");

        // On load, initVideos() shows every pause control of a loop and presses it only under reduced motion, which
        // the bench does not emulate; pauseStops() does the first and nothing else.
        expect(array_values(preg_grep('/pause/i', explode("\n", $init))))->toBe([
            '    const pauses = controls.filter((control) => control.matches(PAUSE));',
            '    for (const pause of pauses) {',
            '      /** @type {HTMLElement} */ (pause).hidden = false;',
            '      pressed(pauses, true);',
        ])
            ->and($init)->toContain("\n    if (reduce) {\n      pressed(pauses, true);\n    }\n")
            ->and($stops)->toBe("const pauseStops = (root) => {\n  for (const pause of document.querySelectorAll(`#\${root} [data-fl-video-pause]`)) pause.hidden = false;");
    });

    it('gives the render page the Brand\'s focus ring and the media ring on each side, as classes its CSS compiles, which the focus walk reads (Verify)', function () {
        expect(PreviewRenderer::focusRings(fl_fg_figma_registry()))->toBe(
            "<template data-fl-focus-ring=\"outside\" class=\"outline-solid outline-2 outline-offset-2 outline-[var(--fl-ink-accent)]\"></template>\n"
            . "<template data-fl-focus-ring=\"inside\" class=\"outline-solid outline-2 -outline-offset-2 outline-[var(--fl-ink-accent)]\"></template>\n"
            . "<template data-fl-focus-ring=\"media\" class=\"outline-solid outline-2 outline-offset-2 outline-black shadow-[0px_0px_0px_2px_#ffffff]\"></template>\n"
            . "<template data-fl-focus-ring=\"media-inside\" class=\"outline-solid outline-2 -outline-offset-2 outline-black shadow-[inset_0px_0px_0px_4px_#ffffff]\"></template>\n",
        );
    });

    it('gives the CP check\'s preview frame the same templates after its body, over the registry that compiled the page («Check automatically»)', function () {
        $root = dirname(__DIR__, 2);
        $frame = (string) file_get_contents("{$root}/src/templates/preview/frame.twig");
        $controller = (string) file_get_contents("{$root}/src/controllers/PreviewController.php");

        expect($frame)->toContain("{{ body }}\n\t\t{{ focusRings }}\n\t</body>")
            ->and($controller)->toContain("'focusRings' => new Markup(PreviewRenderer::focusRings(\$engine->library()->registry()), 'UTF-8')")
            ->and(substr_count($controller, '$this->document('))->toBe(substr_count($controller, ', $engine);'));
    });
});

describe('a generated file runs nothing a Figma name holds (F1, F2)', function () {
    it('heads component.php and the template with the handle, file key and node id only: they require and render as data', function () {
        $snapshot = fl_fg_snapshot('area-comparison');
        $snapshot['source']['fileName'] = "Kit ?><?php echo 'pw' . 'ned'; ?> #}{{ 'pw' ~ 'ned' }}{#";
        $snapshot['root']['name'] = "Comparison\rprint('pw' . 'ned');";
        $package = fl_fg_run('area-comparison', 'area-comparison', "Area ?><?= 'pw' . 'ned' ?> #}{{ 'pw' ~ 'ned' }}", $snapshot)['package'];
        $dir = fl_fg_write_package('area-comparison', $package);
        ob_start();
        $manifest = (static fn (string $path): mixed => require $path)("{$dir}/component.php");
        $printed = ob_get_clean();
        $header = implode(' ', array_map(static fn (string $line): string => substr($line, 3), array_filter(explode("\n", $package['component.php']), static fn (string $line): bool => str_starts_with($line, '// '))));
        $head = strstr($package['templates/default.twig'], '-#}', true);
        $source = "from file {$snapshot['source']['fileKey']} node {$snapshot['source']['nodeId']}";

        expect($printed)->toBe('')
            ->and($manifest)->toBeArray()
            ->and($manifest['handle'])->toBe('area-comparison')
            ->and($header)->toContain("area-comparison: imported from Figma by the Fields Library importer (docs/figma/CONTRACTS.md), {$source};")
            ->and($header)->not->toContain('pw')
            ->and($head)->toContain('Imported from Figma (file ' . $snapshot['source']['fileKey'] . ' node ' . $snapshot['source']['nodeId'] . ')')
            ->and($head)->not->toContain('pw')
            ->and(fl_fg_preview('area-comparison', $package))->not->toContain('pwned');
    });
});

describe('one import migration per package', function () {
    // Pre:  $files maps a migration file name to its source
    // Post: returns a new temporary migrations directory holding them
    $dir = static function (array $files): string {
        $dir = sys_get_temp_dir() . '/fl-migrations-' . bin2hex(random_bytes(6));
        mkdir($dir);
        foreach ($files as $name => $source) {
            file_put_contents("{$dir}/{$name}", $source);
        }

        return $dir;
    };
    // Pre:  $dir is one $dir() made
    // Post: it and its files are gone
    $clean = static function (string $dir): void {
        array_map('unlink', glob("{$dir}/*") ?: []);
        rmdir($dir);
    };
    $package = ['content-model.json' => '{"component":"hero"}'];
    $current = MigrationWriter::identity($package);
    $migration = static fn (string $handle, string $hash, string $at): array => [MigrationWriter::className($handle, new \DateTimeImmutable($at)) . '.php' => MigrationWriter::source($handle, $hash, MigrationWriter::className($handle, new \DateTimeImmutable($at)))];

    it('keeps the newest import migration that installs the package, removes the handle\'s others and touches no other migration', function () use ($dir, $clean, $package, $current, $migration) {
        $migrations = $dir([
            ...$migration('hero', $current, '2026-10-20 10:00:00'),
            ...$migration('hero', 'an older content model', '2026-10-21 10:00:00'),
            ...$migration('hero', $current, '2026-10-22 10:00:00'),
            ...$migration('promo-hero', 'another package', '2026-10-19 10:00:00'),
            'm261019_000001_fl_drop_figma_frankensteins.php' => '<?php // a site migration',
        ]);
        $plan = MigrationWriter::plan($migrations, 'hero', $package, new \DateTimeImmutable('2026-10-23 10:00:00'));
        $before = scandir($migrations);

        expect(MigrationWriter::files($migrations, 'hero'))->toBe(['m261020_100000_fl_import_hero.php', 'm261021_100000_fl_import_hero.php', 'm261022_100000_fl_import_hero.php'])
            ->and(MigrationWriter::files($migrations, 'promo-hero'))->toBe(['m261019_100000_fl_import_promo_hero.php'])
            ->and([$plan['migration'], $plan['source']])->toBe(['m261022_100000_fl_import_hero.php', null])
            ->and($plan['remove'])->toBe(['m261020_100000_fl_import_hero.php', 'm261021_100000_fl_import_hero.php'])
            // A dry run plans only: every file is still there.
            ->and(scandir($migrations))->toBe($before);

        MigrationWriter::apply($migrations, $plan);

        expect(array_values(array_diff(scandir($migrations), ['.', '..'])))->toBe(['m261019_000001_fl_drop_figma_frankensteins.php', 'm261019_100000_fl_import_promo_hero.php', 'm261022_100000_fl_import_hero.php']);
        $clean($migrations);
    });

    it('writes a new migration for a package no migration installs, and removes every other of the handle', function () use ($dir, $clean, $package, $migration) {
        $migrations = $dir([...$migration('hero', 'an older content model', '2026-10-21 10:00:00'), ...$migration('promo-hero', 'another package', '2026-10-19 10:00:00')]);
        $plan = MigrationWriter::plan($migrations, 'hero', $package, new \DateTimeImmutable('2026-10-23 10:00:00'));
        MigrationWriter::apply($migrations, $plan);

        expect($plan['migration'])->toBe('m261023_100000_fl_import_hero.php')
            ->and($plan['remove'])->toBe(['m261021_100000_fl_import_hero.php'])
            ->and(array_values(array_diff(scandir($migrations), ['.', '..'])))->toBe(['m261019_100000_fl_import_promo_hero.php', 'm261023_100000_fl_import_hero.php'])
            ->and((string) file_get_contents("{$migrations}/m261023_100000_fl_import_hero.php"))->toContain('content-model ' . MigrationWriter::identity($package))
            ->and(MigrationWriter::exists($migrations, 'hero', MigrationWriter::identity($package)))->toBeTrue()
            ->and(MigrationWriter::files(sys_get_temp_dir() . '/fl-no-such-dir', 'hero'))->toBe([]);
        $clean($migrations);
    });
});

describe('icons (C15) and switched-off layers (C3)', function () use ($text) {
    $ink = ['r' => 0.0196, 'g' => 0.1059, 'b' => 0.1137, 'a' => 1];
    // Pre:  $name names the instance, $component its icon component; $extra its own props (a visibility reference)
    // Post: returns a 14 px instance of an icon component, its one vector painted in ink
    $icon = static fn (string $name, string $component, array $extra = []): array => fl_fg_node('INSTANCE', $name, $extra + ['componentId' => $component, 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'], [
        fl_fg_node('VECTOR', 'Vector', ['fills' => [['type' => 'SOLID', 'color' => $ink]]], [], [1, 1, 12, 12]),
    ], [0, 0, 14, 14]);
    $components = ['c:check' => ['name' => 'Check icon', 'set' => null, 'description' => 'CMS: icon'], 'c:cross' => ['name' => 'Close icon', 'set' => null, 'description' => 'CMS: icon'], 'c:row' => ['name' => 'Row', 'set' => null]];
    $definitions = ['Cross#1:0' => ['type' => 'BOOLEAN', 'default' => false], 'Check#2:0' => ['type' => 'BOOLEAN', 'default' => true], 'Text#3:0' => ['type' => 'TEXT', 'default' => 'Fast']];
    $svg = '<?xml version="1.0" encoding="UTF-8"?><svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">' . "\n" . '<path d="M2 8L6 12L14 4" stroke="#000000" stroke-width="1.5"/><!-- drawn --></svg>';

    it('makes an SVG an inline drawing in its element\'s box and colour, and tells no SVG', function () use ($svg) {
        expect(\celo4ever\fieldslibrary\figma\build\Icons::normalize($svg))->toBe('<svg viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M2 8L6 12L14 4" stroke="currentColor" stroke-width="1.5"/></svg>')
            ->and(\celo4ever\fieldslibrary\figma\build\Icons::normalize('<svg width="24px" height="10" class="x"><rect fill="red"/></svg>'))->toBe('<svg viewBox="0 0 24 10"><rect fill="currentColor"/></svg>')
            ->and(\celo4ever\fieldslibrary\figma\build\Icons::normalize("<svg viewBox='0 0 10 10' viewBox=\"0 0 10 10\"><rect fill='#123456'  stroke='rgb(0,0,0)'/></svg>"))->toBe('<svg viewBox="0 0 10 10"><rect fill="currentColor" stroke="currentColor"/></svg>')
            ->and(\celo4ever\fieldslibrary\figma\build\Icons::normalize('<div></div>'))->toBeNull();
    });

    it('inlines only a drawing, as a style\'s icon holds one: shapes, no text, link, style or brace, and its own root', function () {
        $refused = [
            '<svg viewBox="0 0 1 1"><script>alert(1)</script></svg>',
            '<svg viewBox="0 0 1 1"><text>{{ 7*7 }}</text></svg>',
            '<svg viewBox="0 0 1 1"><foreignObject><div/></foreignObject></svg>',
            '<svg viewBox="0 0 1 1"><image href="https://example.test/a.png"/></svg>',
            '<svg viewBox="0 0 1 1"><rect style="fill:red"/></svg>',
            '<svg viewBox="0 0 1 1"><rect id="x{% endverbatim %}{{ 7*7 }}"/></svg>',
            '<svg viewBox="0 0 1 1"><path d="M0 0" transform="{{ 7*7 }}"/></svg>',
            '<svg viewBox="{{ 7*7 }}"><rect/></svg>',
            '<svg viewBox="0 0 1 1"><rect/></svg>{{ 7*7 }}',
            '{{ 7*7 }}<svg viewBox="0 0 1 1"><rect/></svg>',
            // Nodes the drawing check does not re-serialize (SECURITY-REVIEW-2026-11.md F16): a processing instruction or
            // a comment after the root, a comment the strip rebuilds, a child's namespace declaration.
            '<svg viewBox="0 0 1 1"><rect/></svg><?x {{ 7*7 }} ?>',
            '<svg viewBox="0 0 1 1"><!<!---->-- {{ 7*7 }} --><rect/></svg>',
            '<svg viewBox="0 0 1 1"><rect/></svg><!<!---->-- {{ 7*7 }} -->',
            '<svg viewBox="0 0 1 1"><rect xmlns:a="{{ 7*7 }}"/></svg>',
            '<svg viewBox="0 0 1 1"><rect xmlns="{{ 7*7 }}"/></svg>',
        ];

        expect(array_map(\celo4ever\fieldslibrary\figma\build\Icons::normalize(...), $refused))->toBe(array_fill(0, count($refused), null))
            ->and(\celo4ever\fieldslibrary\figma\build\Icons::normalize('<svg viewBox="0 0 1 1" onload="alert(1)" class="{{ 7*7 }}" xmlns="{{ 7*7 }}"><rect/></svg>'))->toBe('<svg viewBox="0 0 1 1" xmlns="http://www.w3.org/2000/svg"><rect/></svg>');
    });

    it('pulls the SVG of every icon component an instance uses, a hidden one too, once', function () use ($icon, $components, $svg) {
        $tree = fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL'], [$icon('Check', 'c:check'), $icon('Cross', 'c:cross', ['visible' => false]), $icon('Check again', 'c:check')]);
        $snapshot = fl_fg_snap($tree, $components);
        $entries = ['9:1' => ['document' => $tree + ['id' => '9:1'], 'components' => array_map(static fn (array $c): array => ['name' => $c['name'], 'description' => $c['description'] ?? ''], $components), 'componentSets' => []]];
        $source = new FlFgSource($entries, [], 'k', ['c:check' => $svg, 'c:cross' => '<svg/>']);
        $workspace = new \celo4ever\fieldslibrary\figma\toolkit\Workspace(fl_fg_temp());
        $pulled = (new \celo4ever\fieldslibrary\figma\extract\Extractor($source))->extract('k', '9:1', $workspace);

        expect(\celo4ever\fieldslibrary\figma\extract\Extractor::iconComponents($snapshot))->toBe(['c:check', 'c:cross'])
            ->and($pulled['icons'])->toBe(['c:check' => 'icons/c-check.svg', 'c:cross' => 'icons/c-cross.svg'])
            ->and(file_get_contents($workspace->path('icons/c-check.svg')))->toBe($svg)
            ->and(array_values(array_filter($source->calls, static fn (array $c): bool => $c[0] === 'svgs')))->toBe([['svgs', 'k', ['c:check', 'c:cross']]]);
    });

    // Pre:  $tree is a component's REST node using the test's local icons and $library's, a team library's components
    //       ({name, description}); $svgs maps a node id to its SVG as Figma draws it; $iconNodes as Extractor::extract()
    // Post: returns [the pulled snapshot, its workspace, the ids Extract asked Figma to draw]
    $pull = static function (array $tree, array $library, array $svgs, array $iconNodes = []) use ($components): array {
        $local = array_map(static fn (array $c): array => ['name' => $c['name'], 'description' => $c['description'] ?? '', 'remote' => false], $components);
        $remote = array_map(static fn (array $c): array => $c + ['remote' => true], $library);
        $source = new FlFgSource(['9:1' => ['document' => $tree, 'components' => $local + $remote, 'componentSets' => []]], [], 'k', $svgs);
        $workspace = new \celo4ever\fieldslibrary\figma\toolkit\Workspace(fl_fg_temp());
        $pulled = (new \celo4ever\fieldslibrary\figma\extract\Extractor($source))->extract('k', '9:1', $workspace, $iconNodes);
        $asked = array_values(array_filter($source->calls, static fn (array $c): bool => $c[0] === 'svgs'));

        return [$pulled, $workspace, array_merge([], ...array_column($asked, 2))];
    };
    $library = ['c:arrow' => ['name' => 'Arrow icon', 'description' => 'CMS: icon']];

    it('keeps which components and sets live in a team library, and says nothing of a local one (F13)', function () use ($icon) {
        $tree = fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL'], [$icon('Arrow', 'c:arrow'), $icon('Check', 'c:check')]);
        $entries = ['9:1' => ['document' => $tree, 'componentSets' => ['s:arrows' => ['name' => 'Arrows', 'description' => 'CMS: icon', 'remote' => true]], 'components' => [
            'c:arrow' => ['name' => 'Direction=Right', 'description' => '', 'componentSetId' => 's:arrows', 'remote' => true],
            'c:check' => ['name' => 'Check icon', 'description' => 'CMS: icon', 'remote' => false],
        ]]];
        $snapshot = SnapshotBuilder::build((new FlFgSource($entries))->nodes('k', ['9:1']), 'k', '9:1');

        expect($snapshot['components'])->toBe(['c:arrow' => ['name' => 'Direction=Right', 'set' => 's:arrows', 'remote' => true], 'c:check' => ['name' => 'Check icon', 'set' => null, 'description' => 'CMS: icon']])
            ->and($snapshot['componentSets'])->toBe(['s:arrows' => ['name' => 'Arrows', 'description' => 'CMS: icon', 'remote' => true]]);
    });

    it('draws a team library\'s icon from an instance in the file that draws it as its component does: not turned or flipped, its layers changed in colour only (F13)', function () use ($icon, $svg, $pull, $library) {
        $flipped = $icon('Flipped', 'c:arrow', ['relativeTransform' => [[-1, 0, 14], [0, 1, 0]]]);
        $hidden = $icon('Hidden', 'c:arrow', ['visible' => false]);
        $kept = $icon('Kept', 'c:arrow', ['relativeTransform' => [[1, 0, 40], [0, 1, 0]]]);
        $kept['overrides'] = [['id' => $kept['id'], 'overriddenFields' => ['name', 'width', 'height']], ['id' => $kept['children'][0]['id'], 'overriddenFields' => ['strokes', 'fills']]];
        $tree = fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL'], [$icon('Check', 'c:check'), $flipped, $hidden, $kept]);
        [$pulled, $workspace, $asked] = $pull($tree, $library, ['c:check' => $svg, $kept['id'] => '<svg kept/>', $flipped['id'] => '<svg flipped/>']);

        expect($asked)->toBe(['c:check', $kept['id']])
            ->and($pulled['icons'])->toBe(['c:check' => 'icons/c-check.svg', 'c:arrow' => 'icons/c-arrow.svg'])
            ->and(file_get_contents($workspace->path('icons/c-arrow.svg')))->toBe('<svg kept/>')
            ->and($pulled['iconInstances'])->toBe(['c:arrow' => ['node' => $kept['id'], 'changes' => []]]);
    });

    it('draws a team library\'s icon from its least changed instance when none draws it as its component does, and warns which (F13, contract.icon)', function () use ($icon, $pull, $library, $components) {
        $turned = $icon('Turned', 'c:arrow', ['relativeTransform' => [[0, -1, 14], [1, 0, 0]]]);
        $turned['overrides'] = [['id' => $turned['children'][0]['id'], 'overriddenFields' => ['strokeWeight']]];
        $emptied = $icon('Emptied', 'c:arrow');
        $emptied['children'][0]['visible'] = false;
        $emptied['overrides'] = [['id' => $emptied['children'][0]['id'], 'overriddenFields' => ['visible']]];
        $tree = fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL'], [$turned, $emptied]);
        [$pulled, , $asked] = $pull($tree, $library, [$emptied['id'] => '<svg emptied/>']);
        $snapshot = fl_fg_snap($tree, $components + ['c:arrow' => $library['c:arrow'] + ['set' => null, 'remote' => true]]);
        $snapshot['icons'] = $pulled['icons'];
        $snapshot['iconInstances'] = $pulled['iconInstances'];
        $issues = array_values(array_filter((new ContractValidator())->validate($snapshot), static fn (array $i): bool => $i['code'] === 'contract.icon'));

        expect($asked)->toBe([$emptied['id']])
            ->and($pulled['iconInstances'])->toBe(['c:arrow' => ['node' => $emptied['id'], 'changes' => ['overrides visible on “Vector”']]])
            ->and(array_column($issues, 'message'))->toBe(['C15 · S6: “Emptied”, an icon of “Arrow icon” from a team library, overrides visible on “Vector”: Figma draws a team library\'s icon from an instance in this file, and no instance here draws it as its component does, so the CMS draws it as “Emptied” shows it.'])
            ->and($issues[0]['severity'])->toBe('warning')
            ->and($issues[0]['data']['fix'])->toBe('Place one instance of the icon “Arrow icon” that draws it as its component does, not turned or flipped and with no override on its layers but their colour, and pull again.');
    });

    it('gives a team library\'s icon no drawing when every instance of it is hidden, which Figma does not draw, and says how to show one (F13, contract.icon)', function () use ($icon, $pull, $library, $components) {
        $hidden = $icon('Arrow', 'c:arrow', ['visible' => false]);
        $tree = fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL'], [$hidden]);
        [$pulled, , $asked] = $pull($tree, $library, []);
        $snapshot = fl_fg_snap($tree, $components + ['c:arrow' => $library['c:arrow'] + ['set' => null, 'remote' => true]]);
        $snapshot['icons'] = $pulled['icons'] ?? [];
        $issues = array_values(array_filter((new ContractValidator())->validate($snapshot), static fn (array $i): bool => $i['code'] === 'contract.icon'));

        expect($asked)->toBe([])
            ->and($pulled['icons'] ?? [])->toBe([])
            ->and($pulled['iconInstances'] ?? [])->toBe([])
            ->and(array_column($issues, 'message'))->toBe(['C15 · S6: “Arrow”, an icon of “Arrow icon” from a team library, is hidden, and so is every other instance of it here: Figma draws a team library\'s icon from an instance in this file, and only a visible one, so the build has no drawing for it.'])
            ->and($issues[0]['severity'])->toBe('error')
            ->and($issues[0]['data']['fix'])->toBe('Show one instance of the icon “Arrow icon” in a version, for example with its boolean property on, and pull again.');
    });

    it('draws an icon the import\'s overrides declare, a local one from its component and a team library\'s from its instance, keeping the drawings in the order Figma answers (F13)', function () use ($icon, $pull) {
        $local = $icon('Star', 'c:star');
        $remote = $icon('Heart', 'c:heart');
        $tree = fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL'], [$local, $remote]);
        $library = ['c:heart' => ['name' => 'Heart', 'description' => '']];
        [$pulled, , $asked] = $pull($tree, $library + ['c:star' => ['name' => 'Star', 'description' => '', 'remote' => false]], [$remote['id'] => '<svg heart/>', 'c:star' => '<svg star/>'], [$local['id'], $remote['id']]);

        expect(Pipeline::iconNodes(['interpret' => ['nodes' => [$local['id'] => ['role' => 'icon'], $remote['id'] => ['role' => 'icon'], '7:7' => ['role' => 'container']]]]))->toBe([$local['id'], $remote['id']])
            ->and($asked)->toBe(['c:star', $remote['id']])
            ->and($pulled['icons'])->toBe(['c:heart' => 'icons/c-heart.svg', 'c:star' => 'icons/c-star.svg']);
    });

    it('draws an icon inline in its colour and size, with no field, a switched-off one kept for its switch', function () use ($icon, $components, $definitions, $text, $svg) {
        $tree = fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 8], [
            $icon('Check', 'c:check', ['componentPropertyReferences' => ['visible' => 'Check#2:0']]),
            $icon('Cross', 'c:cross', ['visible' => false, 'componentPropertyReferences' => ['visible' => 'Cross#1:0']]),
            $text('Text', 'Fast', 12, ['componentPropertyReferences' => ['characters' => 'Text#3:0']]),
        ], [0, 0, 400, 20]);
        $snapshot = fl_fg_snap($tree, $components);
        $snapshot['root']['definitions'] = $definitions;
        $snapshot['icons'] = ['c:check' => 'icons/c-check.svg', 'c:cross' => 'icons/c-cross.svg'];
        $structure = (new Interpreter())->interpret($snapshot, 'row', 'Row');
        $nodes = array_column($structure['nodes'], null, 'id');
        $styles = fl_fg_translator()->translate($structure);
        $content = (new Modeler())->model($structure);
        $icons = \celo4ever\fieldslibrary\figma\build\Icons::of($structure, $snapshot, static fn (string $path): ?string => $svg);
        $files = PackageBuilder::build($structure, $styles, $content, 'x', [], $icons);

        expect(array_map(static fn (array $n): array => [$n['role'], $n['tag'], $n['icon'] ?? null, $n['shown'] ?? true], [$nodes['check'], $nodes['cross']]))->toBe([['icon', 'span', 'c:check', true], ['icon', 'span', 'c:cross', false]])
            // A fixed width along a row is exact and never shrinks; 14 px tall is Tailwind's 3.5 step exactly.
            ->and($styles['nodes']['check']['style'])->toBe(['flexShrink' => 'shrink-0', 'imageWidth' => '14px', 'imageHeight' => '3.5', 'textColor' => 'black-ink'])
            // A switch's prop takes the first numbered form of its handle that no node id takes; its field keeps the handle.
            ->and(array_map(static fn (array $prop): array => [$prop['kind'], $prop['handle'], $prop['placeholder'] ?? null], $content['props']))->toBe(['check2' => ['switch', 'check', true], 'cross2' => ['switch', 'cross', false], 'text' => ['text', 'text', 'Fast']])
            // Its drawing is a node of its own (P15), filling the icon's box.
            ->and($files['templates/default.twig'])->toContain("{% if c.visible('check') and p.check2 %}<span {{ fl.attrs(c, 'check') }} aria-hidden=\"true\"><svg {{ fl.attrs(c, 'check.drawing', {'aria-hidden': 'true'}) }} viewBox=\"0 0 16 16\" fill=\"none\" xmlns=\"http://www.w3.org/2000/svg\"><path d=\"M2 8L6 12L14 4\" stroke=\"currentColor\" stroke-width=\"1.5\"/></svg></span>{% endif %}")
            ->and($styles['nodes']['check.drawing']['style'])->toBe(['size' => 'full', 'containerDisplay' => 'block'])
            ->and($files['templates/default.twig'])->toContain("{% if c.visible('cross') and p.cross2 %}<span {{ fl.attrs(c, 'cross') }} aria-hidden=\"true\">")
            ->and(fn () => PackageBuilder::build($structure, $styles, $content, 'x'))->toThrow(\InvalidArgumentException::class, 'The icon “Check” has no SVG');
    });

    it('draws an icon each version draws otherwise, each drawing at its own breakpoints', function () use ($ink) {
        $icon = static fn (string $component): array => fl_fg_node('INSTANCE', 'Arrow', ['componentId' => $component, 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'], [
            fl_fg_node('VECTOR', 'Vector', ['fills' => [['type' => 'SOLID', 'color' => $ink]]], [], [1, 1, 12, 12]),
        ], [0, 0, 14, 14]);
        $components = ['c:short' => ['name' => 'Arrow short', 'set' => null, 'description' => 'CMS: icon'], 'c:long' => ['name' => 'Arrow long', 'set' => null, 'description' => 'CMS: icon']];
        $snapshot = fl_fg_set_snap([
            'Mobile' => fl_fg_node('COMPONENT', 'Breakpoint=Mobile', ['layoutMode' => 'HORIZONTAL'], [$icon('c:short')], [0, 0, 390, 20]),
            'Desktop' => fl_fg_node('COMPONENT', 'Breakpoint=Desktop', ['layoutMode' => 'HORIZONTAL'], [$icon('c:long')], [0, 0, 1440, 20]),
        ], $components);
        $snapshot['icons'] = ['c:short' => 'icons/short.svg', 'c:long' => 'icons/long.svg'];
        $structure = (new Interpreter())->interpret($snapshot, 'row', 'Row');
        $svg = ['icons/short.svg' => '<svg viewBox="0 0 14 14"><path d="M1 7h6"/></svg>', 'icons/long.svg' => '<svg viewBox="0 0 14 14"><path d="M1 7h12"/></svg>'];
        $icons = \celo4ever\fieldslibrary\figma\build\Icons::of($structure, $snapshot, static fn (string $path): ?string => $svg[$path] ?? null);
        $styles = fl_fg_translator()->translate($structure);
        $twig = PackageBuilder::build($structure, $styles, (new Modeler())->model($structure), 'x', [], $icons)['templates/default.twig'];

        // Each drawing is a node, visible on the breakpoints that draw it (P15).
        expect(array_column($structure['nodes'], null, 'id')['arrow']['icons'])->toBe(['base' => 'c:short', 'lg' => 'c:long'])
            ->and($twig)->toContain('<svg {{ fl.attrs(c, \'arrow.drawing\', {\'aria-hidden\': \'true\'}) }} viewBox="0 0 14 14"><path d="M1 7h6"/></svg><svg {{ fl.attrs(c, \'arrow.drawing2\', {\'aria-hidden\': \'true\'}) }} viewBox="0 0 14 14"><path d="M1 7h12"/></svg>')
            ->and($styles['nodes']['arrow.drawing']['style']['visibility'])->toBe(['lg' => 'hidden'])
            ->and($styles['nodes']['arrow.drawing2']['style']['visibility'])->toBe(['base' => 'hidden', 'lg' => 'visible']);
    });

    it('colours an outline icon by its stroke, which its inline drawing paints in its element\'s colour', function () use ($components, $ink) {
        $outline = fl_fg_node('INSTANCE', 'Check', ['componentId' => 'c:check', 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'], [
            fl_fg_node('VECTOR', 'Vector', ['fills' => [], 'strokes' => [['type' => 'SOLID', 'color' => $ink]], 'strokeWeight' => 1.5], [], [1, 1, 12, 12]),
        ], [0, 0, 14, 14]);
        $styles = fl_fg_styles((new Interpreter())->interpret(fl_fg_snap(fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL'], [$outline], [0, 0, 400, 20]), $components), 'row', 'Row'));

        $faded = fl_fg_node('INSTANCE', 'Check', ['componentId' => 'c:check', 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'], [
            fl_fg_node('VECTOR', 'Vector', ['fills' => [['type' => 'SOLID', 'color' => $ink, 'opacity' => 0.4]]], [], [1, 1, 12, 12]),
        ], [0, 0, 14, 14]);
        $fadedStyles = fl_fg_styles((new Interpreter())->interpret(fl_fg_snap(fl_fg_node('COMPONENT', 'Row', ['layoutMode' => 'HORIZONTAL'], [$faded], [0, 0, 400, 20]), $components), 'row', 'Row'));

        expect($styles['check']['textColor'] ?? null)->toBe('black-ink')
            ->and($styles['check'])->not->toHaveKey('borderColor')
            // A translucent drawing fades the icon, its colour the token's.
            ->and([$fadedStyles['check']['textColor'] ?? null, $fadedStyles['check']['opacity'] ?? null])->toBe(['black-ink', '40']);
    });

    it('keeps a list whose items switch a layer on or off, each item its own switch, the switched-off subtree whole', function () use ($icon, $components, $definitions, $text) {
        // Rows of one component: a feature with a check or a cross; a spec block switched off, a text hidden inside it.
        $row = static fn (int $i, bool $check) => fl_fg_node('INSTANCE', "Row {$i}", ['layoutMode' => 'HORIZONTAL', 'componentId' => 'c:row', 'layoutSizingHorizontal' => 'FILL'], [
            $icon('Check', 'c:check', ['visible' => $check, 'componentPropertyReferences' => ['visible' => 'Check#2:0']]),
            $icon('Cross', 'c:cross', ['visible' => !$check, 'componentPropertyReferences' => ['visible' => 'Cross#1:0']]),
            $text('Text', "Feature {$i}", 12, ['componentPropertyReferences' => ['characters' => 'Text#3:0']]),
            fl_fg_node('FRAME', 'Spec', ['layoutMode' => 'HORIZONTAL', 'visible' => false, 'layoutAlign' => 'STRETCH', 'layoutSizingHorizontal' => 'FIXED', 'componentPropertyReferences' => ['visible' => 'Show spec#4:0']], [$text('Value', '42', 12, ['visible' => $i !== 2])], [0, 0, 396, 20]),
        ], [0, 20 * $i, 400, 20]);
        $tree = fl_fg_node('COMPONENT', 'Table', ['layoutMode' => 'VERTICAL'], [fl_fg_node('FRAME', 'Rows', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL'], [$row(1, true), $row(2, false), $row(3, true)], [0, 0, 400, 60])], [0, 0, 400, 60]);
        $snapshot = fl_fg_snap($tree, $components);
        $snapshot['root']['definitions'] = $definitions + ['Show spec#4:0' => ['type' => 'BOOLEAN', 'default' => true]];
        $structure = (new Interpreter())->interpret($snapshot, 'table', 'Table');
        $nodes = array_column($structure['nodes'], null, 'id');
        $list = $nodes['row']['list'];
        $content = (new Modeler())->model($structure);
        $rows = $content['props'][$list['id']];

        expect(count($list['items']))->toBe(3)
            ->and(array_column($list['items'], 'shown'))->toBe([['check' => true, 'cross' => false, 'spec' => false], ['check' => false, 'cross' => true, 'spec' => false], ['check' => true, 'cross' => false, 'spec' => false]])
            ->and($list['items'][1]['boxes']['cross']['base'] ?? null)->not->toBeNull()
            ->and($list['items'][0]['boxes']['cross'])->toBe(['base' => null])
            // The switched-off block keeps its hidden text, and fills its row's height as its STRETCH says, not FIXED.
            ->and($nodes['spec']['children'])->toBe(['value'])
            ->and([$nodes['spec']['shown'] ?? true, $nodes['value']['shown'] ?? true])->toBe([false, false])
            ->and($nodes['spec']['size']['base']['v']['sizing'])->toBe('fill')
            // Each item's switch is its own layer's state, not the property's default (Show spec defaults to on).
            ->and(array_map(static fn (array $item): array => [$item['check2'], $item['cross2'], $item['showSpec']], $rows['placeholder']))->toBe([[true, false, false], [false, true, false], [true, false, false]]);
    });

    it('keeps each item\'s switches in a list inside a list, under the template\'s node ids', function () use ($icon, $components, $definitions, $text) {
        // Area's comparison: competitor columns, each a list of rows with a check or a cross.
        $row = static fn (int $i, bool $check) => fl_fg_node('INSTANCE', "Row {$i}", ['layoutMode' => 'HORIZONTAL', 'componentId' => 'c:row', 'layoutSizingHorizontal' => 'FILL'], [
            $icon('Check', 'c:check', ['visible' => $check, 'componentPropertyReferences' => ['visible' => 'Check#2:0']]),
            $icon('Cross', 'c:cross', ['visible' => !$check, 'componentPropertyReferences' => ['visible' => 'Cross#1:0']]),
            $text('Text', "Feature {$i}", 12, ['componentPropertyReferences' => ['characters' => 'Text#3:0']]),
        ], [0, 20 * $i, 200, 20]);
        $column = static fn (int $c, bool $check) => fl_fg_node('INSTANCE', "Column {$c}", ['layoutMode' => 'VERTICAL', 'componentId' => 'c:column'], [
            fl_fg_node('FRAME', 'Rows', ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FILL'], [$row(1, $check), $row(2, $check)], [200 * $c, 0, 200, 40]),
        ], [200 * $c, 0, 200, 40]);
        $tree = fl_fg_node('COMPONENT', 'Table', ['layoutMode' => 'HORIZONTAL'], [$column(1, true), $column(2, false)], [0, 0, 400, 40]);
        $snapshot = fl_fg_snap($tree, $components + ['c:column' => ['name' => 'Column', 'set' => null]]);
        $snapshot['root']['definitions'] = $definitions;
        $structure = (new Interpreter())->interpret($snapshot, 'table', 'Table');
        $nodes = array_column($structure['nodes'], null, 'id');
        $inner = array_map(static fn (array $item): array => array_column($item['lists']['row'], 'shown'), $nodes['column']['list']['items']);

        expect($inner)->toBe([[['check' => true, 'cross' => false], ['check' => true, 'cross' => false]], [['check' => false, 'cross' => true], ['check' => false, 'cross' => true]]]);
    });

    it('warns of an icon that paints more than one colour, which the CMS draws in one (contract.icon), a variable and its own hex counting once', function () use ($components) {
        $two = fl_fg_node('INSTANCE', 'Badge', ['componentId' => 'c:check'], [
            fl_fg_node('VECTOR', 'Ring', ['fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]]]], [], [0, 0, 14, 14]),
            fl_fg_node('VECTOR', 'Tick', ['fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 1]]]], [], [0, 0, 14, 14]),
        ], [0, 0, 14, 14]);
        $black = ['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]];
        $one = fl_fg_node('INSTANCE', 'Bars', ['componentId' => 'c:check'], [
            fl_fg_node('VECTOR', 'Lines', ['fills' => [$black + ['boundVariables' => ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => 'VariableID:1:1']]]], 'strokes' => [$black]], [], [0, 0, 14, 14]),
        ], [0, 0, 14, 14]);
        $snapshot = fl_fg_set_snap(['Mobile' => fl_fg_node('COMPONENT', 'Breakpoint=Mobile', ['layoutMode' => 'VERTICAL'], [$two, $one], [0, 0, 390, 100]), 'Desktop' => fl_fg_node('COMPONENT', 'Breakpoint=Desktop', ['layoutMode' => 'VERTICAL'], [$two, $one], [0, 0, 1440, 100])], $components);
        $issues = array_values(array_filter((new ContractValidator())->validate($snapshot), static fn (array $i): bool => $i['code'] === 'contract.icon'));

        expect(array_column($issues, 'message'))->toBe(['C15 · S6: “Badge”, an icon of “Check icon”, paints 2 colours: the CMS draws an icon in one colour, its element\'s, so the others would be lost. Draw it in one colour, or make it an image.'])
            ->and($issues[0]['severity'])->toBe('warning');
    });

    it('refuses an icon that holds an image, which its drawing cannot carry and the build stops on (contract.icon), and leaves a text, which Figma outlines', function () use ($components) {
        $black = ['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 1]];
        $photo = fl_fg_node('INSTANCE', 'Avatar', ['componentId' => 'c:check'], [
            fl_fg_node('RECTANGLE', 'Face', ['fills' => [['type' => 'IMAGE', 'imageRef' => 'r1', 'scaleMode' => 'FILL']]], [], [0, 0, 14, 14]),
        ], [0, 0, 14, 14]);
        $letter = fl_fg_node('INSTANCE', 'Monogram', ['componentId' => 'c:check'], [
            fl_fg_node('TEXT', 'A', ['characters' => 'A', 'fills' => [$black]], [], [0, 0, 14, 14]),
        ], [0, 0, 14, 14]);
        $snapshot = fl_fg_set_snap(['Mobile' => fl_fg_node('COMPONENT', 'Breakpoint=Mobile', ['layoutMode' => 'VERTICAL'], [$photo, $letter], [0, 0, 390, 100]), 'Desktop' => fl_fg_node('COMPONENT', 'Breakpoint=Desktop', ['layoutMode' => 'VERTICAL'], [$photo, $letter], [0, 0, 1440, 100])], $components);
        $issues = array_values(array_filter((new ContractValidator())->validate($snapshot), static fn (array $i): bool => $i['code'] === 'contract.icon'));

        expect(array_column($issues, 'message'))->toBe(['C15 · S6: “Avatar”, an icon of “Check icon”, holds an image (“Face”): the CMS draws an icon of vectors only, so the build cannot draw it.'])
            ->and($issues[0]['severity'])->toBe('error')
            ->and($issues[0]['data']['fix'])->toBe('Flatten the image inside the icon “Check icon” into vectors, or make the icon an image.');
    });
});
