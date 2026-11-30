<?php

use celo4ever\fieldslibrary\figma\extract\Extractor;
use celo4ever\fieldslibrary\figma\extract\SetFingerprint;
use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\interpret\ItemHovers;
use celo4ever\fieldslibrary\figma\interpret\Layers;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\Workspace;

require_once __DIR__ . '/support.php';

// A component set's Figma fingerprint (docs/figma/ASSEMBLY-LINE.md §4): the pull and the sync take it through the
// same trimming, an edit elsewhere in the file leaves it alone, and a change of the set's own subtree moves it.

// Pre:  none
// Post: returns the REST nodes entries of a two-set file: '10:1' Hero (Breakpoint Desktop | Mobile, a title, an image
//       fill and a Button instance) and its sibling '20:1' Card, as Figma's nodes endpoint returns them (decoded
//       JSON, keys Extract does not keep included)
function fl_fgf_entries(): array
{
    $hero = [
        'id' => '10:1', 'name' => 'Hero', 'type' => 'COMPONENT_SET', 'description' => '',
        'componentPropertyDefinitions' => [
            'Breakpoint' => ['type' => 'VARIANT', 'defaultValue' => 'Desktop', 'variantOptions' => ['Desktop', 'Mobile']],
            'Title#1:0' => ['type' => 'TEXT', 'defaultValue' => 'Ideas'],
        ],
        'absoluteRenderBounds' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 1200],
        'children' => [
            [
                'id' => '10:2', 'name' => 'Breakpoint=Desktop', 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'itemSpacing' => 16, 'opacity' => 1.0,
                'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 640.5],
                'fills' => [['type' => 'IMAGE', 'imageRef' => 'f00d', 'scaleMode' => 'FILL', 'blendMode' => 'NORMAL']],
                'exportSettings' => [],
                'children' => [
                    ['id' => '10:3', 'name' => 'Title #h1', 'type' => 'TEXT', 'characters' => 'Ideas', 'componentPropertyReferences' => ['characters' => 'Title#1:0'], 'style' => ['fontSize' => 56, 'lineHeightPercentFontSize' => 110.00000238418579]],
                    ['id' => '10:4', 'name' => 'CTA', 'type' => 'INSTANCE', 'componentId' => 'c:1', 'componentProperties' => []],
                ],
            ],
            [
                'id' => '10:5', 'name' => 'Breakpoint=Mobile', 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'itemSpacing' => 8,
                'absoluteBoundingBox' => ['x' => 0, 'y' => 700, 'width' => 390, 'height' => 800],
                'children' => [['id' => '10:6', 'name' => 'Title #h1', 'type' => 'TEXT', 'characters' => 'Ideas', 'componentPropertyReferences' => ['characters' => 'Title#1:0']]],
            ],
        ],
    ];
    $card = ['id' => '20:1', 'name' => 'Card', 'type' => 'COMPONENT_SET', 'children' => [['id' => '20:2', 'name' => 'Style=Light', 'type' => 'COMPONENT', 'itemSpacing' => 12]]];

    return [
        '10:1' => [
            'document' => $hero,
            'components' => ['c:1' => ['key' => 'kc1', 'name' => 'Style=Primary', 'componentSetId' => 's:1', 'description' => '']],
            'componentSets' => ['10:1' => ['key' => 'k10', 'name' => 'Hero', 'description' => ''], 's:1' => ['key' => 'ks1', 'name' => 'Button', 'description' => 'CMS: button', 'remote' => true]],
            'styles' => [],
        ],
        '20:1' => ['document' => $card, 'components' => [], 'componentSets' => ['20:1' => ['key' => 'k20', 'name' => 'Card', 'description' => '']], 'styles' => []],
    ];
}

// Pre:  $name is an Ilumnia fixture (fl_fg_ilumnia())
// Post: returns its structure as Interpret writes it in the context it was installed in
function fl_fgf_structure(string $name): array
{
    return (new Interpreter([], fl_fg_ilumnia()['mapping']))->interpret(fl_fg_snapshot($name), $name, $name);
}

// Pre:  $entries are fl_fgf_entries()' shape; $file the file's {name, version, lastModified}
// Post: returns the fingerprint of Hero as a sync takes it: one nodes call for both sets, as a REST payload decodes
function fl_fgf_synced(array $entries, array $file = []): string
{
    $source = new FlFgSource($entries, $file);
    $payload = json_decode(json_encode($source->nodes('k', ['20:1', '10:1']), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true, 512, JSON_THROW_ON_ERROR);

    return SetFingerprint::ofPayload($payload, '10:1');
}

describe('the set fingerprint (ASSEMBLY-LINE §4)', function () {
    it('is the same from a pull, its snapshot.json read back, Interpret and a sync of the file\'s sets', function () {
        $source = new FlFgSource(fl_fgf_entries(), ['name' => 'Ilumnia', 'version' => '77', 'lastModified' => '2026-10-22T10:00:00Z']);
        $workspace = new Workspace(fl_fg_temp());
        $pulled = (new Extractor($source))->extract('k', '10:1', $workspace);
        $read = Artifact::read($workspace->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA);
        $fingerprint = $pulled['source']['fingerprint'];
        unset($read['source']['fingerprint']);

        expect($fingerprint)->toMatch('/^[0-9a-f]{8}:[0-9a-f]{40}$/')
            ->and(str_starts_with($fingerprint, SetFingerprint::scheme() . ':'))->toBeTrue()
            ->and(SetFingerprint::of($read))->toBe($fingerprint)
            ->and(fl_fgf_synced(fl_fgf_entries()))->toBe($fingerprint)
            // A frozen snapshot without one: Interpret computes the pull's.
            ->and((new Interpreter())->interpret($read, 'hero', 'Hero')['source']['fingerprint'])->toBe($fingerprint);
    });

    it('is copied from the snapshot to the structure, as it is, unless a pull under another scheme took it', function () {
        $snapshot = SnapshotBuilder::build(['nodes' => fl_fgf_entries()], 'k', '10:1');
        $current = SetFingerprint::scheme() . ':' . str_repeat('b', 40);
        $older = $snapshot;
        $snapshot['source']['fingerprint'] = $current;
        $older['source']['fingerprint'] = '0000ffff:' . str_repeat('b', 40);

        expect((new Interpreter())->interpret($snapshot, 'hero', 'Hero')['source']['fingerprint'])->toBe($current)
            ->and((new Interpreter())->interpret($older, 'hero', 'Hero')['source']['fingerprint'])->toBe(SetFingerprint::of($older));
    });

    it('stays when the file changes elsewhere: a sibling set, the file\'s name, version or date, a used component, a key Extract drops', function () {
        $base = fl_fgf_synced(fl_fgf_entries());
        $sibling = fl_fgf_entries();
        $sibling['20:1']['document']['children'][0]['itemSpacing'] = 40;
        $used = fl_fgf_entries();
        $used['10:1']['components']['c:1']['name'] = 'Style=Secondary';
        $used['10:1']['componentSets']['s:1']['description'] = 'CMS: link';
        $dropped = fl_fgf_entries();
        $dropped['10:1']['document']['absoluteRenderBounds']['height'] = 1300;
        $dropped['10:1']['document']['children'][0]['exportSettings'] = [['format' => 'PNG']];

        expect(fl_fgf_synced($sibling))->toBe($base)
            ->and(fl_fgf_synced(fl_fgf_entries(), ['name' => 'Renamed file', 'version' => '78', 'lastModified' => '2026-10-23T09:00:00Z']))->toBe($base)
            ->and(fl_fgf_synced($used))->toBe($base)
            ->and(fl_fgf_synced($dropped))->toBe($base);
    });

    it('stays when the set moves on its page or a variant in its set: a designer tidying a page changes no design', function () {
        $base = fl_fgf_synced(fl_fgf_entries());
        $shift = static function (array $node, float $dx, float $dy) use (&$shift): array {
            if (isset($node['absoluteBoundingBox'])) {
                $node['absoluteBoundingBox']['x'] += $dx;
                $node['absoluteBoundingBox']['y'] += $dy;
            }
            foreach ($node['children'] ?? [] as $i => $child) {
                $node['children'][$i] = $shift($child, $dx, $dy);
            }

            return $node;
        };
        $page = fl_fgf_entries();
        $page['10:1']['document'] = $shift($page['10:1']['document'], 300.33, 482.66);
        $set = fl_fgf_entries();
        $set['10:1']['document']['children'][1] = $shift($set['10:1']['document']['children'][1], 0, 218);
        $set['10:1']['document']['children'][1]['relativeTransform'] = [[1, 0, 0], [0, 1, 918]];

        expect(fl_fgf_synced($page))->toBe($base)
            ->and(fl_fgf_synced($set))->toBe($base);
    });

    it('stays when only what a pull adds beside the set changes: image paths, image origins, image fills, item hovers, components', function () {
        $snapshot = SnapshotBuilder::build(['nodes' => fl_fgf_entries()], 'k', '10:1');
        $pulled = $snapshot;
        $pulled['variants'][0]['image'] = 'images/elsewhere.png';
        $pulled['variants'][0]['imageOrigin'] = ['x' => 4, 'y' => 2];
        $pulled['fills'] = ['f00d' => 'fills/f00d.jpg'];
        $pulled['itemHovers'] = ['c:9' => ['nodeId' => '9:9', 'name' => 'State=Hover', 'image' => 'images/9-9.png', 'tree' => ['id' => '9:9'], 'interactions' => []]];
        $pulled['components']['c:9'] = ['name' => 'State=Hover', 'set' => 's:9'];

        expect(SetFingerprint::of($pulled))->toBe($snapshot['source']['fingerprint']);
    });

    it('moves when the set itself changes: a variant\'s property, a tree value, a text, a property definition, its name', function () {
        $base = fl_fgf_synced(fl_fgf_entries());
        $changes = [
            'variant property' => static function (array &$e): void { $e['10:1']['document']['children'][1]['name'] = 'Breakpoint=Tablet'; },
            'tree value' => static function (array &$e): void { $e['10:1']['document']['children'][0]['itemSpacing'] = 24; },
            'nested value' => static function (array &$e): void { $e['10:1']['document']['children'][0]['absoluteBoundingBox']['height'] = 641; },
            'text' => static function (array &$e): void { $e['10:1']['document']['children'][1]['children'][0]['characters'] = 'Ideas that ship'; },
            'image fill' => static function (array &$e): void { $e['10:1']['document']['children'][0]['fills'][0]['imageRef'] = 'beef'; },
            'definition' => static function (array &$e): void { $e['10:1']['document']['componentPropertyDefinitions']['Tagline#1:1'] = ['type' => 'TEXT', 'defaultValue' => 'More']; },
            'description' => static function (array &$e): void { $e['10:1']['componentSets']['10:1']['description'] = 'CMS: global'; },
            'name' => static function (array &$e): void { $e['10:1']['document']['name'] = 'Hero / Editorial'; },
        ];
        foreach ($changes as $what => $change) {
            $entries = fl_fgf_entries();
            $change($entries);
            expect(fl_fgf_synced($entries))->not->toBe($base, "{$what} did not move the fingerprint");
        }
    });

    it('compares two fingerprints of one scheme only, and prints a short form', function () {
        $scheme = SetFingerprint::scheme();
        $a = "{$scheme}:" . str_repeat('a', 40);
        $b = "{$scheme}:" . str_repeat('b', 40);

        expect(SetFingerprint::differs($a, $a))->toBeFalse()
            ->and(SetFingerprint::differs($a, $b))->toBeTrue()
            ->and(SetFingerprint::differs(null, $a))->toBeNull()
            ->and(SetFingerprint::differs($a, null))->toBeNull()
            ->and(SetFingerprint::differs('0000ffff:' . str_repeat('a', 40), $a))->toBeNull()
            ->and(SetFingerprint::differs(str_repeat('a', 40), $a))->toBeNull()
            ->and(SetFingerprint::short($b))->toBe(str_repeat('b', 12))
            ->and(SetFingerprint::short('odd'))->toBe('odd')
            ->and($scheme)->toMatch('/^[0-9a-f]{8}$/');
    });

    it('is the pulled trees\', taken before Interpret reveals a card\'s hover in them', function () {
        $snapshot = fl_fg_snapshot('ilumnia-services');
        $shown = (new ItemHovers(new Layers(fl_fg_ilumnia()['mapping'])))->show($snapshot);

        expect($snapshot['itemHovers'])->not->toBe([])
            ->and(SetFingerprint::of($shown))->not->toBe(SetFingerprint::of($snapshot))
            ->and(fl_fgf_structure('ilumnia-services')['source']['fingerprint'])->toBe(SetFingerprint::of($snapshot));
    });

    it('is in every fixture\'s structure and lock: the frozen snapshot\'s own, as Interpret computes it, and as a pull since 2026-10-23 records it (under its scheme then)', function () {
        foreach (fl_fg_glob('*/snapshot.json') as $file) {
            $dir = dirname($file);
            $snapshot = Artifact::read($file, SnapshotBuilder::SCHEMA);
            $structure = Artifact::read("{$dir}/expected/structure.json", Interpreter::SCHEMA);
            $lock = json_decode((string) file_get_contents(glob("{$dir}/expected/package/*/figma.lock.json")[0]), true, 512, JSON_THROW_ON_ERROR);

            $stored = $snapshot['source']['fingerprint'] ?? null;
            expect($stored === null || !str_starts_with($stored, SetFingerprint::scheme() . ':') || $stored === SetFingerprint::of($snapshot))->toBeTrue(basename($dir))
                ->and($structure['source']['fingerprint'])->toBe(SetFingerprint::of($snapshot), basename($dir))
                ->and($lock['source']['fingerprint'])->toBe($structure['source']['fingerprint'], basename($dir));
        }
    });
});
