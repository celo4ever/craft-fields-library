<?php

use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\interpret\ComponentHover;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\interpret\LayerPaths;
use celo4ever\fieldslibrary\figma\interpret\Layers;
use celo4ever\fieldslibrary\figma\interpret\Lists;
use celo4ever\fieldslibrary\figma\interpret\Looks;
use celo4ever\fieldslibrary\figma\interpret\Normalize;
use celo4ever\fieldslibrary\figma\interpret\Tabs;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\toolkit\TagMark;
use celo4ever\fieldslibrary\figma\translate\Mapping;

require_once __DIR__ . '/support.php';

// Interpret's parts one rule at a time (docs/figma/CONTRACTS.md §3): each is pure, so its rule is tested here on
// its own, and the module's whole result in ModulesTest and GoldenTest.

// Pre:  $properties are a set's variant properties (property => options); $variants lists each variant's
//       properties, in order
// Post: returns a figma-snapshot@1 of that set, each variant named after its properties, its tree an empty frame
//       of $width px
function fl_fgi_set(array $properties, array $variants, int $width = 390): array
{
    $out = [];
    foreach ($variants as $i => $props) {
        $name = implode(', ', array_map(static fn (string $p, string $v): string => "{$p}={$v}", array_keys($props), $props));
        $out[] = ['nodeId' => "1:{$i}", 'name' => $name, 'properties' => $props, 'image' => "images/1-{$i}.png", 'tree' => ['id' => "1:{$i}", 'name' => $name, 'type' => 'COMPONENT', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => $width, 'height' => 100]]];
    }

    return ['schema' => SnapshotBuilder::SCHEMA, 'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'nodeId' => '1:0', 'version' => '1', 'lastModified' => ''], 'root' => ['id' => '9:9', 'name' => 'Set', 'type' => 'COMPONENT_SET', 'properties' => $properties], 'variants' => $out, 'styles' => [], 'components' => [], 'componentSets' => []];
}

describe('versions and roles (Versions)', function () {
    it('takes a variant property for a role by its name alone: a State with no Hover option names states, never a style', function () {
        $properties = ['Theme' => ['Light', 'Dark'], 'Breakpoint' => ['Mobile', 'Desktop'], 'State' => ['Default', 'Disabled'], 'Active' => ['One'], 'Device' => ['Phone']];

        expect(Versions::roles($properties))->toBe(['breakpoint' => 'Breakpoint', 'state' => 'State', 'tabs' => 'Active', 'menu' => null, 'scroll' => null])
            ->and(Versions::roles(['Menu' => ['Closed', 'Open']])['menu'])->toBe('Menu')
            ->and(Versions::isRole('Menu'))->toBeTrue()
            ->and(Versions::styleProperties($properties))->toBe(['Theme' => ['Light', 'Dark']])
            ->and(Versions::isRole('Interaction'))->toBeTrue()
            ->and(Versions::isRole('Viewport'))->toBeTrue()
            ->and(Versions::isRole('Tab'))->toBeTrue()
            ->and(Versions::isRole('Style'))->toBeFalse()
            ->and(Versions::hoverOption(['Default', 'Pressed', 'Hovered', 'Hover']))->toBe('Hovered')
            ->and(Versions::hoverOption(['Default', 'Disabled']))->toBeNull()
            ->and(Mapping::styleKeyOf(['componentId' => '1:1', 'component' => 'Style=Primary, State=Disabled', 'set' => 'Button']))->toBe('Button|Style=Primary');
    });

    it('names each version\'s breakpoint, map.json\'s names first, and a Desktop beside a Laptop on xl', function () {
        $versions = new Versions(['Phone' => 'base', 'Desktop XL' => 'xl', 'Huge' => '2xl']);

        expect($versions->breakpointsFor(['Mobile', 'Tablet', 'Laptop', 'Desktop']))->toBe(['mobile' => 'base', 'tablet' => 'md', 'laptop' => 'lg', 'desktop' => 'xl'])
            ->and($versions->breakpointsFor(['Desktop', 'Mobile']))->toBe(['desktop' => 'lg', 'mobile' => 'base'])
            ->and($versions->breakpointsFor(['PHONE', 'Desktop XL', 'Huge', 'Watch']))->toBe(['phone' => 'base', 'desktop xl' => 'xl'])
            ->and($versions->breakpointOf('ipad'))->toBe('md')
            ->and(Versions::sorted(['xl' => 1, 'base' => 2, 'md' => 3]))->toBe(['base' => 2, 'md' => 3, 'xl' => 1]);
    });

    it('selects the versions at the default style and state, their hovers, the unknown options and the other states', function () {
        $snapshot = fl_fgi_set(['Breakpoint' => ['Desktop', 'Mobile', 'Watch'], 'State' => ['Default', 'Hover', 'Pressed'], 'Theme' => ['Light', 'Dark']], [
            ['Breakpoint' => 'Desktop', 'State' => 'Default', 'Theme' => 'Light'],
            ['Breakpoint' => 'Desktop', 'State' => 'Hover', 'Theme' => 'Light'],
            ['Breakpoint' => 'Mobile', 'State' => 'Default', 'Theme' => 'Light'],
            ['Breakpoint' => 'Watch', 'State' => 'Default', 'Theme' => 'Light'],
            ['Breakpoint' => 'Desktop', 'State' => 'Pressed', 'Theme' => 'Light'],
            ['Breakpoint' => 'Desktop', 'State' => 'Default', 'Theme' => 'Dark'],
        ]);
        $default = (new Versions())->select($snapshot);
        $dark = (new Versions())->select($snapshot, ['Theme' => 'Dark']);

        expect($default['property'])->toBe('Breakpoint')
            ->and(array_map(static fn (array $v): string => $v['nodeId'], $default['versions']))->toBe(['base' => '1:2', 'lg' => '1:0'])
            ->and($default['options'])->toBe(['base' => 'Mobile', 'lg' => 'Desktop'])
            ->and(array_map(static fn (array $v): string => $v['nodeId'], $default['hovers']))->toBe(['lg' => '1:1'])
            ->and($default['unknown'])->toBe(['Watch'])
            ->and($default['ignored'])->toBe(['Breakpoint=Desktop, State=Pressed, Theme=Light'])
            ->and($default['fallback']['nodeId'])->toBe('1:0')
            ->and(array_map(static fn (array $v): string => $v['nodeId'], $dark['versions']))->toBe(['lg' => '1:5'])
            ->and($dark['hovers'])->toBe([]);
    });

    it('keeps the handle the lock gives a style combination\'s variants when its option is renamed, and names a new one by its kebab case', function () {
        $snapshot = fl_fgi_set(['Breakpoint' => ['Mobile', 'Desktop'], 'Style' => ['Transparent', 'Solid', 'Bar']], [
            ['Breakpoint' => 'Mobile', 'Style' => 'Transparent'],
            ['Breakpoint' => 'Desktop', 'Style' => 'Transparent'],
            ['Breakpoint' => 'Mobile', 'Style' => 'Solid'],
            ['Breakpoint' => 'Desktop', 'Style' => 'Solid'],
            ['Breakpoint' => 'Mobile', 'Style' => 'Bar'],
            ['Breakpoint' => 'Desktop', 'Style' => 'Bar'],
        ]);
        // 1:2 and 1:3 were «Bar», renamed «Solid» since; 1:4 and 1:5 are a new option named «Bar»; «gone» lost its variants.
        $kept = ['bar' => ['base' => '1:2', 'lg' => '1:3'], 'gone' => ['base' => '9:9'], 'default' => ['base' => '1:0']];

        expect(Interpreter::styleVariants($snapshot, $kept))->toBe([
            ['handle' => 'bar', 'name' => 'Solid', 'properties' => ['Style' => 'Solid']],
            ['handle' => 'bar2', 'name' => 'Bar', 'properties' => ['Style' => 'Bar']],
        ])->and(array_column(Interpreter::styleVariants($snapshot), 'handle'))->toBe(['solid', 'bar']);
    });

    it('leaves out a style combination the site dropped, every other one keeping its handle', function () {
        $snapshot = fl_fgi_set(['Breakpoint' => ['Mobile'], 'Style' => ['Light', 'Dark', 'Brand']], [
            ['Breakpoint' => 'Mobile', 'Style' => 'Light'],
            ['Breakpoint' => 'Mobile', 'Style' => 'Dark'],
            ['Breakpoint' => 'Mobile', 'Style' => 'Brand'],
        ]);

        expect(array_column(Interpreter::styleVariants($snapshot, [], ['dark']), 'handle'))->toBe(['brand'])
            ->and(array_column(Interpreter::styleVariants($snapshot), 'handle'))->toBe(['dark', 'brand']);
    });

    it('reads a set whose State has no Hover option as states: no preset per state, and the other states left out with an info', function () {
        $snapshot = fl_fgi_set(['Breakpoint' => ['Mobile'], 'State' => ['Default', 'Disabled']], [
            ['Breakpoint' => 'Mobile', 'State' => 'Default'],
            ['Breakpoint' => 'Mobile', 'State' => 'Disabled'],
        ]);
        $structure = (new Interpreter())->interpret($snapshot, 'set', 'Set');

        expect(Interpreter::styleVariants($snapshot))->toBe([])
            ->and($structure)->not->toHaveKey('style')
            ->and($structure['versions'])->toBe(['base' => '1:0'])
            ->and(array_column($structure['issues'], 'code'))->toBe(['interpret.variants.ignored']);
    });

    it('lets the first variant at the default properties stand for a component whose options name no breakpoint', function () {
        $snapshot = fl_fgi_set(['Breakpoint' => ['Small', 'Big'], 'Theme' => ['Light', 'Dark']], [
            ['Breakpoint' => 'Small', 'Theme' => 'Dark'],
            ['Breakpoint' => 'Big', 'Theme' => 'Light'],
        ]);

        expect((new Versions())->select($snapshot)['fallback']['nodeId'])->toBe('1:1')
            ->and((new Interpreter())->interpret($snapshot, 'set', 'Set')['versions'])->toBe(['base' => '1:1']);
    });
});

describe('layer paths (LayerPaths)', function () {
    it('keys each child by its cleaned name and its rank among its namesakes, keeping its index', function () {
        $sep = LayerPaths::SEP;
        $children = [['name' => 'Card'], 'not a node', ['name' => 'Title #h2'], ['name' => 'Card'], ['name' => ' Card '], ['name' => 'Card #p']];
        $paths = array_map(static fn (array $entry): string => $entry[0], LayerPaths::children($children, 'root'));

        expect($paths)->toBe([0 => "root{$sep}Card", 2 => "root{$sep}Title", 3 => "root{$sep}Card#1", 4 => "root{$sep}Card#2", 5 => "root{$sep}Card#3"])
            ->and(LayerPaths::parent("root{$sep}Card#1{$sep}Title"))->toBe("root{$sep}Card#1")
            ->and(LayerPaths::within("root{$sep}Card#1{$sep}Title", "root{$sep}Card#1"))->toBeTrue()
            ->and(LayerPaths::within("root{$sep}Card#1", "root{$sep}Card#1"))->toBeTrue()
            ->and(LayerPaths::within("root{$sep}Card#10", "root{$sep}Card#1"))->toBeFalse();
    });
});

describe('the layer walk (Layers)', function () {
    // A frame holding a text, a hidden text, a dropped one, a vector and an instance of a set map.json maps.
    $tree = static fn (): array => ['id' => '1:0', 'name' => 'Root', 'type' => 'COMPONENT', 'absoluteBoundingBox' => ['x' => 10, 'y' => 20, 'width' => 100, 'height' => 50], 'children' => [
        ['id' => '1:1', 'name' => 'Title #h2', 'type' => 'TEXT'],
        ['id' => '1:2', 'name' => 'Note', 'type' => 'TEXT', 'visible' => false],
        ['id' => '1:3', 'name' => 'Draft', 'type' => 'TEXT'],
        ['id' => '1:4', 'name' => 'Icon', 'type' => 'VECTOR'],
        ['id' => '1:5', 'name' => 'Go', 'type' => 'INSTANCE', 'componentId' => 'c:1', 'children' => [['id' => 'I1:5;1', 'name' => 'Label', 'type' => 'TEXT']]],
        ['id' => '1:6', 'name' => 'Photo', 'type' => 'RECTANGLE', 'fills' => [['type' => 'IMAGE', 'imageRef' => 'r']]],
    ]];
    $snapshot = ['components' => ['c:1' => ['name' => 'Style=Primary', 'set' => 's:1']], 'componentSets' => ['s:1' => ['name' => 'Button']]];

    it('keeps the layers that become nodes, by path and role, and reports what it leaves out unless it walks quietly', function () use ($tree, $snapshot) {
        $layers = new Layers(new Mapping(['schema' => Mapping::SCHEMA, 'components' => ['Button|Style=Primary' => ['component' => 'button-style', 'preset' => 'p', 'name' => 'Button', 'status' => 'confirmed']]]));
        $issues = new Issues();
        $kept = $layers->of(['tree' => $tree()], $snapshot, ['1:3' => ['role' => 'drop']], 'lg', true, $issues);
        $quiet = $layers->of(['tree' => $tree()], $snapshot, ['1:3' => ['role' => 'drop']], 'lg', true, null);
        $sep = LayerPaths::SEP;

        expect(array_map(static fn (array $l): string => $l['role'], $kept))->toBe(['' => 'container', "{$sep}Title" => 'text', "{$sep}Go" => 'button', "{$sep}Photo" => 'image'])
            ->and($kept["{$sep}Go"]['instance'])->toBe(['componentId' => 'c:1', 'component' => 'Style=Primary', 'set' => 'Button'])
            ->and($kept["{$sep}Title"]['origin'])->toBe(['x' => 10, 'y' => 20, 'width' => 100, 'height' => 50])
            ->and(array_column($issues->all(), 'code'))->toBe(['interpret.layer.hidden', 'interpret.layer.dropped', 'interpret.layer.unsupported'])
            ->and($issues->all()[0]['message'])->toContain('(lg)')
            ->and(array_keys($quiet))->toBe(array_keys($kept))
            ->and(array_keys(Layers::tree($tree())))->toBe(['', "{$sep}Title", "{$sep}Note", "{$sep}Draft", "{$sep}Icon", "{$sep}Go", "{$sep}Go{$sep}Label", "{$sep}Photo"])
            ->and(array_keys(Layers::visible($tree())))->not->toContain("{$sep}Note")
            ->and((new Layers(new Mapping()))->classify($tree()['children'][4], $snapshot))->toBe('container');
    });

    it('takes a rectangle or an ellipse for a shape whatever it paints, and leaves out only a drawing', function () {
        $classify = static fn (array $node): ?string => (new Layers(new Mapping()))->classify($node + ['id' => '1:9', 'name' => 'Layer'], ['components' => [], 'componentSets' => []]);
        $issues = new Issues();
        (new Layers(new Mapping()))->of(['tree' => ['id' => '1:0', 'name' => 'Root', 'type' => 'COMPONENT', 'children' => [['id' => '1:1', 'name' => 'Arrow', 'type' => 'VECTOR']]]], ['components' => [], 'componentSets' => []], [], 'lg', false, $issues);

        expect($classify(['type' => 'RECTANGLE', 'fills' => []]))->toBe('shape')
            ->and($classify(['type' => 'ELLIPSE', 'fills' => [], 'strokes' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0]]]]))->toBe('shape')
            ->and($classify(['type' => 'RECTANGLE', 'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0]]]]))->toBe('shape')
            ->and($classify(['type' => 'LINE']))->toBeNull()
            ->and($issues->all()[0]['message'])->toBe('Layer “Arrow” (VECTOR) is left out: the CMS draws no vector, line, star, polygon or boolean shape. Draw an icon as an icon component (CMS: icon), a divider as a rectangle, or remove it.');
    });

    it('unites the versions\' paths in the widest one\'s order, a narrower one\'s own layer after its previous sibling\'s subtree', function () {
        $sep = LayerPaths::SEP;
        $layer = static fn (?string $parent): array => ['parent' => $parent];
        $wide = ['' => $layer(null), "{$sep}A" => $layer(''), "{$sep}A{$sep}x" => $layer("{$sep}A"), "{$sep}C" => $layer('')];
        $narrow = ['' => $layer(null), "{$sep}A" => $layer(''), "{$sep}B" => $layer(''), "{$sep}C" => $layer(''), "{$sep}C{$sep}y" => $layer("{$sep}C")];

        expect(Layers::union(['base' => $narrow, 'lg' => $wide], 'lg'))->toBe(['', "{$sep}A", "{$sep}A{$sep}x", "{$sep}B", "{$sep}C", "{$sep}C{$sep}y"]);
    });
});

describe('looks (Looks)', function () {
    it('finds what another look changes, a button by its variant and fill, and its prototype\'s animation', function () {
        $text = static fn (array $color): array => ['node' => ['type' => 'TEXT', 'characters' => 'Hi', 'style' => ['fontSize' => 16], 'fills' => [['type' => 'SOLID', 'color' => $color]]]];
        $node = ['role' => 'text'];
        $button = ['role' => 'button', 'instance' => ['componentId' => 'c:1', 'component' => 'Style=Dark', 'set' => 'Button', 'fill' => '#000000']];
        $swapped = ['instance' => ['componentId' => 'c:2', 'component' => 'Style=Light', 'set' => 'Button'], 'node' => ['type' => 'INSTANCE', 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1, 'a' => 0.4]]], 'children' => [['type' => 'FRAME', 'fills' => [['type' => 'SOLID', 'color' => ['r' => 1, 'g' => 1, 'b' => 1]]]]]]];
        $interactions = [['trigger' => ['type' => 'ON_CLICK'], 'actions' => []], ['trigger' => ['type' => 'ON_HOVER'], 'actions' => [['navigation' => 'CHANGE_TO', 'destinationId' => '2:2', 'transition' => ['type' => 'DISSOLVE', 'duration' => 0.4, 'easing' => ['type' => 'EASE_OUT']]]]]];

        expect(Looks::diff($node, $text(['r' => 0, 'g' => 0, 'b' => 0]), $text(['r' => 0, 'g' => 0, 'b' => 0]), ['styles' => []]))->toBe([])
            ->and(array_keys(Looks::diff($node, $text(['r' => 0, 'g' => 0, 'b' => 0]), $text(['r' => 1, 'g' => 0, 'b' => 0]), ['styles' => []])))->toBe(['text'])
            ->and(Looks::diff($button, [], $swapped, ['styles' => []]))->toBe(['instance' => ['componentId' => 'c:2', 'component' => 'Style=Light', 'set' => 'Button', 'fill' => '#ffffff']])
            ->and(Looks::prototype($interactions, '2:2'))->toBe(['type' => 'DISSOLVE', 'ms' => 400, 'easing' => 'EASE_OUT'])
            ->and(Looks::prototype($interactions, '3:3'))->toBeNull();
    });

    it('finds what another look changes that a look does not draw, a fixed size but not a hugging one', function () {
        $layer = static fn (array $node): array => ['node' => $node + ['type' => 'FRAME', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 40]], 'origin' => ['x' => 0, 'y' => 0]];
        $wider = ['absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 120, 'height' => 40]];
        $turned = ['relativeTransform' => [[0.7071, -0.7071, 0], [0.7071, 0.7071, 0]]];
        $label = static fn (string $characters): array => ['node' => ['type' => 'TEXT', 'characters' => $characters, 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 40, 'height' => 20], 'layoutSizingHorizontal' => 'HUG'], 'origin' => ['x' => 0, 'y' => 0]];

        expect(Looks::geometry($layer([]), $layer([])))->toBe([])
            ->and(Looks::geometry($layer([]), $layer($wider)))->toBe(['size'])
            ->and(Looks::geometry($layer(['layoutSizingHorizontal' => 'HUG']), $layer(['layoutSizingHorizontal' => 'HUG'] + $wider)))->toBe([])
            ->and(Looks::geometry($layer(['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 8]), $layer(['layoutMode' => 'VERTICAL', 'itemSpacing' => 16])))->toBe(['gap', 'layout'])
            ->and(Looks::geometry($layer([]), $layer($turned)))->toBe(['rotation'])
            ->and(Looks::geometry($label('More'), $label('Less')))->toBe(['text']);
    });
});

describe('the component\'s hover (ComponentHover)', function () {
    it('joins a layer only the hover variant shows to its version, where the hover variant has it', function () {
        $sep = LayerPaths::SEP;
        $layer = static fn (?string $parent): array => ['parent' => $parent];
        $version = ['' => $layer(null), "{$sep}Card" => $layer('')];
        $hover = ['' => $layer(null), "{$sep}Card" => $layer(''), "{$sep}Card{$sep}Glow" => $layer("{$sep}Card")];
        [$layers, $only] = ComponentHover::reveal(['lg' => $version], ['lg' => $hover]);

        expect(array_keys($layers['lg']))->toBe(['', "{$sep}Card", "{$sep}Card{$sep}Glow"])
            ->and($only)->toBe(["{$sep}Card{$sep}Glow" => true])
            ->and(ComponentHover::reveal(['lg' => $version], []))->toBe([['lg' => $version], []])
            ->and(ComponentHover::transition(['lg' => ['tree' => ['interactions' => []]]], []))->toBeNull();
    });
});

describe('tabs (Tabs)', function () {
    it('takes a trigger\'s tab from the one option that gives it its own variant, or with two tabs from the first trigger\'s selected variant', function () {
        expect(Tabs::triggerKey(['0' => 'on', '1' => 'off', '2' => 'off'], []))->toBe(0)
            ->and(Tabs::triggerKey(['0' => 'off', '1' => 'off', '2' => 'on'], []))->toBe(2)
            ->and(Tabs::triggerKey(['0' => 'a', '1' => 'b', '2' => 'c'], []))->toBeNull()
            ->and(Tabs::triggerKey(['0' => 'off', '1' => 'on'], ['first' => ['0' => 'on', '1' => 'off'], 'second' => ['0' => 'off', '1' => 'on']]))->toBe(1);
    });
});

describe('lists (Lists)', function () {
    // A row of instances, each holding a title: of the set $sets names (null: a standalone component), on the variant
    // $variants names (Size=L by default).
    $nodes = static function (array $sets, array $variants = []): array {
        $out = ['section' => ['id' => 'section', 'label' => 'Cards', 'parent' => null, 'children' => [], 'role' => 'container', 'figmaId' => ['base' => '0'], 'size' => ['base' => ['box' => ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1]]]]];
        foreach ($sets as $i => $set) {
            $id = $i === 0 ? 'card' : 'card' . ($i + 1);
            $out[$id] = ['id' => $id, 'label' => 'Card', 'parent' => 'section', 'children' => ["{$id}Title"], 'role' => 'container', 'instance' => ['componentId' => "c:{$i}", 'component' => $variants[$i] ?? 'Size=L', 'set' => $set], 'figmaId' => ['base' => "1:{$i}"], 'size' => ['base' => ['box' => ['x' => $i, 'y' => 0, 'w' => 1, 'h' => 1]]]];
            $out["{$id}Title"] = ['id' => "{$id}Title", 'label' => 'Title', 'parent' => $id, 'children' => [], 'role' => 'text', 'content' => "Title {$i}", 'figmaId' => ['base' => "2:{$i}"], 'size' => ['base' => ['box' => ['x' => $i, 'y' => 0, 'w' => 1, 'h' => 1]]]];
            $out['section']['children'][] = $id;
        }

        return $out;
    };

    it('collapses a run of one set\'s instances into its first item, named after the set and listed under the frame\'s name', function () use ($nodes) {
        $issues = new Issues();
        $all = Lists::collapse($nodes(['Card / Service', 'Card / Service', 'Card / Service']), $issues);

        expect(array_keys($all))->toBe(['section', 'cardService', 'cardTitle'])
            ->and($all['cardService']['label'])->toBe('Card Service')
            ->and($all['cardService']['list']['id'])->toBe('cards')
            ->and($all['cardService']['list']['label'])->toBe('Cards')
            ->and(array_column($all['cardService']['list']['items'], 'content'))->toBe([['cardTitle' => 'Title 0'], ['cardTitle' => 'Title 1'], ['cardTitle' => 'Title 2']])
            ->and(array_column($issues->all(), 'code'))->toBe(['interpret.list.found']);
    });

    it('keeps instances of different sets apart, and a run that is not the whole frame takes the plural of the item\'s name', function () use ($nodes) {
        $all = Lists::collapse($nodes(['Card / Service', 'Card / Service', 'Card / Other']), new Issues());

        expect(array_keys($all))->toBe(['section', 'cardService', 'cardTitle', 'card3', 'card3Title'])
            ->and($all['cardService']['list']['label'])->toBe('Card Services')
            ->and(Lists::itemKey($all, 'card3'))->toStartWith('container|set:Card / Other|')
            ->and(Lists::itemKey($all, 'card3Title'))->toBeNull();
    });

    it('reports items on different style options of their set as the error contract.list, and still collapses them', function () use ($nodes) {
        $issues = new Issues();
        $all = Lists::collapse($nodes(['Pricing', 'Pricing'], ['Breakpoint=Desktop, Style=Default', 'Breakpoint=Desktop, Style=Featured']), $issues);
        $error = array_values(array_filter($issues->all(), static fn (array $i): bool => $i['code'] === 'contract.list'));

        expect(count($all['pricing']['list']['items']))->toBe(2)
            ->and($error)->toHaveCount(1)
            ->and($error[0])->toMatchArray(['severity' => 'error', 'node' => 'pricing'])
            ->and($error[0]['data'])->toMatchArray(['rule' => 'C6', 'step' => 'S6', 'styles' => ['Pricing|Style=Default', 'Pricing|Style=Featured']])
            ->and($error[0]['message'])->toBe('C6 · S6: the 2 items “Pricing” of “Cards” are on different styles (Pricing|Style=Default, Pricing|Style=Featured): a list\'s items share one style, so every item would take the first one\'s look.')
            ->and($error[0]['data']['fix'])->toBe('Give the items of “Cards” the same style options; or, if each is a fixed element with its own look, make each an instance of a component of its own, not of one set\'s variants.');
    });

    it('takes items that differ only in a role property (State, Breakpoint) for one style', function () use ($nodes) {
        $issues = new Issues();
        Lists::collapse($nodes(['Step', 'Step', 'Step'], ['Breakpoint=Desktop, State=Done, Size=L', 'Breakpoint=Mobile, State=Current, Size=L', 'Breakpoint=Desktop, State=Next, Size=L']), $issues);

        expect(array_column($issues->all(), 'code'))->toBe(['interpret.list.found']);
    });

    it('makes no list of instances of two standalone components, the fix contract.list gives', function () use ($nodes) {
        $issues = new Issues();
        $all = Lists::collapse($nodes([null, null], ['Pricing / Basic', 'Pricing / Premium']), $issues);

        expect(array_filter(array_column($all, 'list')))->toBe([])
            ->and($issues->all())->toBe([]);
    });

    it('keeps each item\'s own look, which the template cannot: an item\'s overriding colour reaches Verify', function () use ($nodes) {
        $text = static fn (string $hex): array => ['base' => ['color' => ['hex' => $hex, 'opacity' => 1.0, 'type' => 'solid', 'variable' => null], 'sizePx' => 16.0, 'weight' => 500, 'lineHeight' => ['unit' => 'percent', 'value' => 150.0], 'letterSpacingPx' => -0.4, 'mixed' => false, 'family' => 'DM Sans', 'align' => 'left']];
        $row = $nodes(['Card', 'Card']);
        $row['cardTitle']['text'] = $text('#111111');
        $row['card2Title']['text'] = $text('#2244ff');
        $row['card2']['paint'] = ['base' => ['fills' => [['type' => 'solid', 'hex' => '#ffffff', 'opacity' => 1.0, 'variable' => null]], 'opacity' => 0.8, 'strokes' => []]];
        $issues = new Issues();
        $items = Lists::collapse($row, $issues)['card']['list']['items'];
        $look = array_values(array_filter($issues->all(), static fn (array $i): bool => $i['code'] === 'interpret.list.item_look'));

        expect($look)->toHaveCount(1)
            ->and($look[0]['data'])->toBe(['items' => [2], 'nodes' => ['card' => [2], 'cardTitle' => [2]]])
            ->and($look[0]['message'])->toBe('The item 2 of “Cards” look otherwise than its template in Figma (card, cardTitle): a list draws one look, so every item takes the template\'s.')
            ->and($items[0]['looks'])->toBe(['cardTitle' => ['base' => ['text' => ['color' => ['hex' => '#111111', 'opacity' => 1.0, 'type' => 'solid', 'variable' => null], 'sizePx' => 16.0, 'weight' => 500, 'lineHeight' => ['unit' => 'percent', 'value' => 150.0], 'letterSpacingPx' => -0.4, 'mixed' => false]]]])
            ->and($items[1]['looks']['cardTitle']['base']['text']['color']['hex'])->toBe('#2244ff')
            ->and($items[1]['looks']['card'])->toBe(['base' => ['fills' => [['type' => 'solid', 'hex' => '#ffffff', 'opacity' => 1.0, 'variable' => null]], 'opacity' => 0.8]]);
    });

    it('reports an item whose own strokes differ from the template\'s, its paint or its widths', function () use ($nodes) {
        $line = static fn (string $hex, float $width): array => ['base' => ['fills' => [], 'strokes' => [['type' => 'solid', 'hex' => $hex, 'opacity' => 1.0, 'variable' => null]], 'strokeWidths' => [0.0, 0.0, $width, 0.0], 'opacity' => 1.0]];
        $row = $nodes(['Card', 'Card', 'Card']);
        $row['card']['paint'] = $line('#dddddd', 1.0);
        $row['card2']['paint'] = $line('#dddddd', 1.0);
        $row['card3']['paint'] = $line('#dddddd', 2.0);
        $issues = new Issues();
        Lists::collapse($row, $issues);
        $look = array_values(array_filter($issues->all(), static fn (array $i): bool => $i['code'] === 'interpret.list.item_look'));

        expect($look)->toHaveCount(1)
            ->and($look[0]['data'])->toBe(['items' => [3], 'nodes' => ['card' => [3]]]);
        $row['card3']['paint'] = $line('#dddddd', 1.0);
        $issues = new Issues();
        Lists::collapse($row, $issues);
        expect(array_column($issues->all(), 'code'))->not->toContain('interpret.list.item_look');
    });

    it('reports an item whose photo its fill crops or fits otherwise than the template\'s, its image aside', function () use ($nodes) {
        $photo = static fn (string $ref, string $mode, array $crop = []): array => ['base' => ['fills' => [['type' => 'image', 'imageRef' => $ref, 'scaleMode' => $mode, 'opacity' => 1.0] + ($crop === [] ? [] : ['adjusted' => ['crop'], 'crop' => $crop])], 'strokes' => [], 'opacity' => 1.0]];
        $row = $nodes(['Card', 'Card', 'Card']);
        $row['card']['paint'] = $photo('a', 'fill');
        $row['card2']['paint'] = $photo('b', 'fill');
        $row['card3']['paint'] = $photo('c', 'stretch', [[0.533, 0.0, 0.2], [0.0, 0.207, 0.712]]);
        $issues = new Issues();
        Lists::collapse($row, $issues);
        $look = array_values(array_filter($issues->all(), static fn (array $i): bool => $i['code'] === 'interpret.list.item_look'));

        expect($look)->toHaveCount(1)
            ->and($look[0]['data'])->toBe(['items' => [3], 'nodes' => ['card' => [3]]]);
    });

    it('takes for template the first item that has every version, and keeps each item\'s own link', function () use ($nodes) {
        $row = $nodes(['Card', 'Card', 'Card']);
        // The first card is a Desktop card only; the others show on phones too.
        $row['card']['figmaId'] = ['lg' => '1:0'];
        foreach (['card2', 'card3'] as $card) {
            $row[$card]['figmaId'] = ['base' => "m:{$card}", 'lg' => "d:{$card}"];
        }
        foreach (['cardTitle' => 'https://a.test', 'card2Title' => 'https://b.test', 'card3Title' => 'https://c.test'] as $title => $url) {
            $row[$title]['link'] = $url;
        }
        // Each card looks the same at the versions it has: the first card, Desktop only, is no other look.
        $grey = ['fills' => [['type' => 'solid', 'hex' => '#f5f5f5', 'opacity' => 1.0, 'variable' => null]], 'strokes' => [], 'opacity' => 1.0];
        $row['card']['paint'] = ['lg' => $grey];
        $row['card2']['paint'] = $row['card3']['paint'] = ['base' => $grey, 'lg' => $grey];
        $issues = new Issues();
        $all = Lists::collapse($row, $issues);
        $item = array_values(array_filter($all, static fn (array $n): bool => is_array($n['list'] ?? null)))[0];
        $versions = array_values(array_filter($issues->all(), static fn (array $i): bool => $i['code'] === 'interpret.list.versions'));

        expect($item['figmaId'])->toBe(['base' => 'm:card2', 'lg' => 'd:card2'])
            ->and(array_column($item['list']['items'], 'links'))->toBe([['card2Title' => 'https://a.test'], ['card2Title' => 'https://b.test'], ['card2Title' => 'https://c.test']])
            ->and(array_column($versions, 'data'))->toBe([['item' => 0, 'breakpoints' => ['base']]])
            ->and(array_column($issues->all(), 'code'))->not->toContain('interpret.list.item_look');
    });

    it('reports items that draw different icons, which take the first one\'s: no field chooses an item\'s icon', function () use ($nodes) {
        $row = $nodes(['Feature', 'Feature', 'Feature']);
        foreach (['card' => 'c:bolt', 'card2' => 'c:lock', 'card3' => 'c:bolt'] as $card => $drawing) {
            $row["{$card}Icon"] = ['id' => "{$card}Icon", 'label' => 'Icon', 'parent' => $card, 'children' => [], 'role' => 'icon', 'icon' => $drawing, 'figmaId' => ['base' => "4:{$card}"], 'size' => $row[$card]['size']];
            array_unshift($row[$card]['children'], "{$card}Icon");
        }
        $issues = new Issues();
        Lists::collapse($row, $issues);
        $same = new Issues();
        Lists::collapse(array_map(static fn (array $node): array => $node['role'] === 'icon' ? ['icon' => 'c:bolt'] + $node : $node, $row), $same);
        $issue = array_values(array_filter($issues->all(), static fn (array $i): bool => $i['code'] === 'interpret.list.item_icon'));

        expect($issue)->toHaveCount(1)
            ->and($issue[0])->toMatchArray(['severity' => 'warning', 'node' => 'cardIcon', 'data' => ['icons' => [0 => 'c:bolt', 1 => 'c:lock', 2 => 'c:bolt']]])
            ->and($issue[0]['message'])->toBe('“Icon” draws 2 different icons in the items of “Cards”: every item draws the first one\'s, since no field chooses an item\'s icon.')
            ->and(array_column($same->all(), 'code'))->toBe(['interpret.list.found']);
    });

    it('keys the looks of a list inside a list by the template\'s nodes, in every outer item, as Verify finds them', function () {
        $box = ['base' => ['box' => ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1]]];
        $text = ['base' => ['color' => ['hex' => '#111111', 'opacity' => 1.0, 'type' => 'solid', 'variable' => null], 'sizePx' => 16.0, 'weight' => 500, 'lineHeight' => ['unit' => 'auto', 'value' => null], 'letterSpacingPx' => 0.0, 'mixed' => false]];
        $all = ['section' => ['id' => 'section', 'label' => 'Cards', 'parent' => null, 'children' => ['card', 'card2'], 'role' => 'container', 'figmaId' => ['base' => '0'], 'size' => $box]];
        foreach (['card', 'card2'] as $c => $card) {
            $all[$card] = ['id' => $card, 'label' => 'Card', 'parent' => 'section', 'children' => [], 'role' => 'container', 'instance' => ['componentId' => 'c:card', 'component' => 'Size=L', 'set' => 'Card'], 'figmaId' => ['base' => "1:{$c}"], 'size' => $box];
            foreach (['Tag', 'Tag2'] as $t => $tag) {
                $all["{$card}{$tag}"] = ['id' => "{$card}{$tag}", 'label' => 'Tag', 'parent' => $card, 'children' => ["{$card}{$tag}Label"], 'role' => 'container', 'instance' => ['componentId' => 'c:tag', 'component' => 'Size=S', 'set' => 'Tag'], 'figmaId' => ['base' => "2:{$c}{$t}"], 'size' => $box];
                $all["{$card}{$tag}Label"] = ['id' => "{$card}{$tag}Label", 'label' => 'Label', 'parent' => "{$card}{$tag}", 'children' => [], 'role' => 'text', 'content' => "Tag {$c}{$t}", 'text' => $text, 'figmaId' => ['base' => "3:{$c}{$t}"], 'size' => $box];
                $all[$card]['children'][] = "{$card}{$tag}";
            }
        }
        $all = Lists::collapse($all, new Issues());
        $outer = $all['card']['list']['items'];
        $inner = array_merge(...array_map(static fn (array $item): array => array_merge(...array_values($item['lists'] ?? [])), $outer));
        $keys = array_merge(...array_map(static fn (array $item): array => array_keys($item['looks']), $inner));

        expect($inner)->toHaveCount(4)
            ->and(array_values(array_diff($keys, array_keys($all))))->toBe([])
            ->and(array_map(static fn (array $item): array => array_keys($item['looks']), $inner))->toBe(array_map(static fn (array $item): array => array_keys($item['content']), $inner));
    });

    it('keeps buttons of two styles apart, as two buttons with no error', function () use ($nodes) {
        $issues = new Issues();
        $row = $nodes(['Button', 'Button'], ['Style=Primary', 'Style=Secondary']);
        $row['card']['role'] = $row['card2']['role'] = 'button';
        $all = Lists::collapse($row, $issues);

        expect(array_filter(array_column($all, 'list')))->toBe([])
            ->and($issues->all())->toBe([]);
    });
});

describe('auto layout (Normalize)', function () {
    // A row of two items 30 px apart, the gap bound to a spacing variable.
    $row = static fn (string $justify, array $more = []): array => $more + ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 30, 'counterAxisSpacing' => 12, 'primaryAxisAlignItems' => $justify, 'boundVariables' => ['itemSpacing' => ['id' => 'VariableID:1:1'], 'counterAxisSpacing' => ['id' => 'VariableID:1:2']]];

    it('keeps the gap of a row that packs its items, and its variable', function () use ($row) {
        $layout = Normalize::layout($row('MIN'));

        expect($layout['gap'])->toBe(30.0)
            ->and($layout['justify'])->toBe('start')
            ->and($layout['variables']['gap'])->toBe('VariableID:1:1');
    });

    it('drops the gap Figma ignores when the items spread along the row (Auto spacing), and its variable', function () use ($row) {
        // fields-library-web's Entries heading row: 671 + 291 px in a 962 px row, no gap between them in Figma.
        $layout = Normalize::layout($row('SPACE_BETWEEN'));
        $wrapped = Normalize::layout($row('SPACE_BETWEEN', ['layoutWrap' => 'WRAP']));

        expect($layout['gap'])->toBe(0.0)
            ->and($layout['justify'])->toBe('between')
            ->and($layout['variables']['gap'])->toBeNull()
            ->and($wrapped['gap'])->toBe(0.0)
            ->and($wrapped['crossGap'])->toBe(12.0)
            ->and($wrapped['variables'])->toBe(['padding' => [null, null, null, null], 'gap' => null, 'crossGap' => 'VariableID:1:2']);
    });
});

describe('tag marks (TagMark)', function () {
    it('reads the one mark a name declares, a text\'s tag or a global\'s landmark, and strips every mark from the name', function () {
        expect(TagMark::of('Title #h2'))->toBe('h2')
            ->and(TagMark::of('Footer #FOOTER'))->toBe('footer')
            ->and(TagMark::of('Navigation / Header #nav'))->toBe('nav')
            ->and(TagMark::of('Menu #navbar'))->toBeNull()
            ->and(TagMark::of('Card'))->toBeNull()
            ->and(TagMark::strip('Layout / Footer #footer'))->toBe('Layout / Footer')
            ->and(TagMark::strip('  Title #h2 '))->toBe('Title')
            ->and(LayerPaths::clean('Links #nav'))->toBe('Links')
            ->and(TagMark::LANDMARKS)->toBe(['nav', 'header', 'footer']);
    });
});

describe('names (Naming)', function () {
    it('takes the stem repeated siblings share and a property\'s name without Figma\'s id', function () {
        expect(Naming::stem('Card 2'))->toBe('Card')
            ->and(Naming::stem('Item_3'))->toBe('Item')
            ->and(Naming::stem('2024'))->toBe('2024')
            ->and(Naming::propertyLabel('Title#2047:1'))->toBe('Title')
            ->and(Naming::propertyLabel('Show button #12:3'))->toBe('Show button')
            ->and(Naming::propertyLabel('#12:3'))->toBe('#12:3');
    });
});
