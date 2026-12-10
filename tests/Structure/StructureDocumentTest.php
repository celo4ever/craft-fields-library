<?php

use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\packages\structure\StructureDocument;
use celo4ever\fieldslibrary\packages\structure\StructureException;

// The structure document (docs/specs/STRUCTURE-MODE.md §4.1): the source of a component Structure mode makes. Every read
// validates it, and each refusal names its code and where.

require_once __DIR__ . '/support.php';

// Pre:  $document is a structure document; $code one of StructureDocument::CODES
// Post: asserts reading it throws that code, at $path when given
function fl_sd_refuses(array $document, string $code, ?string $path = null): void
{
    try {
        StructureDocument::read($document);
    } catch (StructureException $e) {
        expect($e->code())->toBe($code);
        if ($path !== null) {
            expect($e->path())->toBe($path);
        }

        return;
    }
    test()->fail("{$code} expected");
}

// Pre:  $children are the root's children
// Post: returns a valid document holding them
function fl_sd_doc(array $children = []): array
{
    return [
        'schema' => StructureDocument::SCHEMA,
        'handle' => 'test-block',
        'name' => 'Test block',
        'engine' => 'modules',
        'root' => ['id' => 'root', 'kind' => 'box', 'tag' => 'div', 'label' => 'Section', 'children' => $children],
        'retired' => [],
    ];
}

it('reads every fixture as it is written', function (string $case) {
    $document = fl_sd_fixture($case);

    expect(StructureDocument::read($document))->toBe($document);
})->with(fl_sd_cases());

it('fills what a document may leave out: no retired lists, a list previewing three items', function () {
    $document = fl_sd_doc([['id' => 'plans', 'kind' => 'list', 'label' => 'Plans', 'item' => ['id' => 'plan', 'kind' => 'box', 'tag' => 'div', 'label' => 'Plan', 'children' => []]]]);
    unset($document['retired']);
    $read = StructureDocument::read($document);

    expect($read['retired'])->toBe([])
        ->and($read['root']['children'][0]['preview'])->toBe(3);
});

describe('refusals, each with its code', function () {
    it('refuses another schema', function () {
        fl_sd_refuses(['schema' => 'other@1'] + fl_sd_doc(), 'structure.schema', 'schema');
    });

    it('refuses a missing, unknown or mistyped property', function () {
        fl_sd_refuses(array_diff_key(fl_sd_doc(), ['name' => true]), 'structure.field', 'name');
        fl_sd_refuses(fl_sd_doc() + ['extra' => 1], 'structure.field', 'extra');
        fl_sd_refuses(fl_sd_doc([['id' => 'intro', 'kind' => 'text', 'tag' => 'p', 'label' => 'Intro', 'class' => 'x']]), 'structure.field', 'root.children.0.class');
        fl_sd_refuses(['engine' => 'globals'] + fl_sd_doc(), 'structure.field', 'engine');
        fl_sd_refuses(['retired' => [['prop' => 'old', 'more' => 1]]] + fl_sd_doc(), 'structure.field', 'retired.0.more');
    });

    it('refuses a handle that is no component handle', function () {
        fl_sd_refuses(['handle' => '../evil'] + fl_sd_doc(), 'structure.handle', 'handle');
        fl_sd_refuses(['handle' => 'Pricing'] + fl_sd_doc(), 'structure.handle', 'handle');
    });

    it('refuses a root that is no box', function () {
        fl_sd_refuses(['root' => ['id' => 'root', 'kind' => 'text', 'tag' => 'p', 'label' => 'Root']] + fl_sd_doc(), 'structure.root', 'root');
    });

    it('refuses a kind outside the palette', function () {
        fl_sd_refuses(fl_sd_doc([['id' => 'map', 'kind' => 'embed', 'label' => 'Map']]), 'structure.kind', 'root.children.0.kind');
    });

    it('refuses a tag its kind does not take', function () {
        fl_sd_refuses(fl_sd_doc([['id' => 'intro', 'kind' => 'text', 'tag' => 'script', 'label' => 'Intro']]), 'structure.tag', 'root.children.0.tag');
        fl_sd_refuses(fl_sd_doc([['id' => 'box', 'kind' => 'box', 'tag' => 'h2', 'label' => 'Box', 'children' => []]]), 'structure.tag', 'root.children.0.tag');
    });

    it('refuses an id that is no flat camelCase word, or a handle Craft reserves', function () {
        fl_sd_refuses(fl_sd_doc([['id' => 'intro.text', 'kind' => 'text', 'tag' => 'p', 'label' => 'Intro']]), 'structure.id', 'root.children.0.id');
        fl_sd_refuses(fl_sd_doc([['id' => 'Intro', 'kind' => 'text', 'tag' => 'p', 'label' => 'Intro']]), 'structure.id', 'root.children.0.id');
        fl_sd_refuses(fl_sd_doc([['id' => 'title', 'kind' => 'title', 'tag' => 'h2', 'label' => 'Title']]), 'structure.id', 'root.children.0.id');
    });

    it('refuses an id used twice, a retired list included', function () {
        fl_sd_refuses(fl_sd_doc([['id' => 'intro', 'kind' => 'text', 'tag' => 'p', 'label' => 'Intro'], ['id' => 'intro', 'kind' => 'text', 'tag' => 'p', 'label' => 'Again']]), 'structure.duplicate_id', 'root.children.1.id');
        fl_sd_refuses(['retired' => [['prop' => 'intro']]] + fl_sd_doc([['id' => 'intro', 'kind' => 'text', 'tag' => 'p', 'label' => 'Intro']]), 'structure.duplicate_id', 'retired.0.prop');
    });

    it('refuses a label that is empty, too long or holds markup', function () {
        fl_sd_refuses(fl_sd_doc([['id' => 'intro', 'kind' => 'text', 'tag' => 'p', 'label' => '']]), 'structure.label', 'root.children.0.label');
        fl_sd_refuses(fl_sd_doc([['id' => 'intro', 'kind' => 'text', 'tag' => 'p', 'label' => str_repeat('a', 61)]]), 'structure.label', 'root.children.0.label');
        fl_sd_refuses(fl_sd_doc([['id' => 'intro', 'kind' => 'text', 'tag' => 'p', 'label' => '<b>Intro</b>']]), 'structure.label', 'root.children.0.label');
        fl_sd_refuses(['name' => "Pricing {{ x }}"] + fl_sd_doc(), 'structure.label', 'name');
    });

    it('refuses more than eight levels', function () {
        $box = ['id' => 'level8', 'kind' => 'box', 'tag' => 'div', 'label' => 'Level 8', 'children' => [['id' => 'deep', 'kind' => 'text', 'tag' => 'p', 'label' => 'Deep']]];
        for ($level = 7; $level >= 2; $level--) {
            $box = ['id' => "level{$level}", 'kind' => 'box', 'tag' => 'div', 'label' => "Level {$level}", 'children' => [$box]];
        }

        fl_sd_refuses(fl_sd_doc([$box]), 'structure.depth');
    });

    it('refuses more than 120 elements', function () {
        $texts = array_map(static fn (int $i): array => ['id' => "text{$i}", 'kind' => 'text', 'tag' => 'p', 'label' => "Text {$i}"], range(1, 120));

        fl_sd_refuses(fl_sd_doc($texts), 'structure.size', 'root.children.119');
    });

    it('refuses a huge document at its 121st element, without reading the rest', function () {
        $images = array_map(static fn (int $i): array => ['id' => "image{$i}", 'kind' => 'image', 'label' => "Image {$i}"], range(1, 16000));
        $started = microtime(true);

        fl_sd_refuses(fl_sd_doc($images), 'structure.size', 'root.children.119');
        expect(microtime(true) - $started)->toBeLessThan(0.25);
    });

    it('refuses more retired lists than a component can hold elements', function () {
        $retired = array_map(static fn (int $i): array => ['prop' => "old{$i}"], range(1, 121));

        fl_sd_refuses(['retired' => $retired] + fl_sd_doc(), 'structure.size', 'retired');
    });

    it('refuses a handle or an id too long for the Craft handles they become', function () {
        fl_sd_refuses(['handle' => str_repeat('a', 33)] + fl_sd_doc(), 'structure.handle', 'handle');
        fl_sd_refuses(fl_sd_doc([['id' => 'a' . str_repeat('b', 24), 'kind' => 'text', 'tag' => 'p', 'label' => 'Intro']]), 'structure.id', 'root.children.0.id');
        expect(StructureDocument::read(['handle' => str_repeat('a', 32)] + fl_sd_doc([['id' => 'a' . str_repeat('b', 23), 'kind' => 'text', 'tag' => 'p', 'label' => 'Intro']]))['handle'])->toBe(str_repeat('a', 32));
    });

    it('refuses a list inside a list\'s item', function () {
        $inner = ['id' => 'tags', 'kind' => 'list', 'label' => 'Tags', 'item' => ['id' => 'tag', 'kind' => 'box', 'tag' => 'div', 'label' => 'Tag', 'children' => []]];

        fl_sd_refuses(fl_sd_doc([['id' => 'plans', 'kind' => 'list', 'label' => 'Plans', 'item' => ['id' => 'plan', 'kind' => 'box', 'tag' => 'div', 'label' => 'Plan', 'children' => [$inner]]]]), 'structure.nested_list', 'root.children.0.item.children.0');
    });

    it('refuses a list previewing fewer than one or more than eight items', function () {
        $list = static fn (int $preview): array => fl_sd_doc([['id' => 'plans', 'kind' => 'list', 'label' => 'Plans', 'preview' => $preview, 'item' => ['id' => 'plan', 'kind' => 'box', 'tag' => 'div', 'label' => 'Plan', 'children' => []]]]);

        fl_sd_refuses($list(0), 'structure.field', 'root.children.0.preview');
        fl_sd_refuses($list(9), 'structure.field', 'root.children.0.preview');
    });

    it('lists its codes, each with a sentence', function () {
        expect(StructureDocument::CODES)->toBe(['structure.schema', 'structure.field', 'structure.handle', 'structure.root', 'structure.kind', 'structure.tag', 'structure.id', 'structure.duplicate_id', 'structure.label', 'structure.depth', 'structure.size', 'structure.nested_list'])
            ->and(array_map(static fn (string $code): string => StructureDocument::sentence($code), StructureDocument::CODES))->each->not->toBe('');
    });
});

describe('ids from labels', function () {
    it('makes a camelCase id from a label, plain ASCII', function () {
        expect(StructureDocument::id('Plan name', []))->toBe('planName')
            ->and(StructureDocument::id('Título del plan', []))->toBe('tituloDelPlan')
            ->and(StructureDocument::id('2 columns', []))->toBe('element2Columns');
    });

    it('takes the next number when the id is taken', function () {
        expect(StructureDocument::id('Plan name', ['planName']))->toBe('planName2')
            ->and(StructureDocument::id('Plan name', ['planName', 'planName2']))->toBe('planName3');
    });

    it('renames a handle Craft reserves, as the importer does', function () {
        expect(StructureDocument::id('Title', []))->toBe('headline')
            ->and(StructureDocument::id('Link', []))->toBe('linkField');
    });

    it('renames the handles Craft 5.12.6 reserves on every Craft 5, so an id it gives stays valid when the site updates Craft', function () {
        expect(StructureDocument::id('Select', []))->toBe('selectField')
            ->and(StructureDocument::id('From', []))->toBe('fromField')
            ->and(StructureDocument::id('Group by', []))->toBe('groupByField')
            ->and(array_values(array_diff(['from', 'groupby', 'having', 'indexby', 'join', 'params', 'select', 'selectoption', 'union', 'withqueries'], StructureDocument::reservedHandles())))->toBe([]);
    });

    // The editor makes a new element's id with the same rule (resources/editor/src/structure/document.ts idFor()),
    // from the reserved handles and renames this file pins; its Vitest suite reads the same cases.
    it('answers the cases the editor shares, from the reserved handles and renames the boot gives it', function () {
        $shared = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/structure/ids.json'), true);

        expect($shared['maxId'])->toBe(StructureDocument::MAX_ID)
            ->and($shared['reserved'])->toBe(StructureDocument::reservedHandles())
            ->and($shared['renames'])->toBe(Modeler::RENAMES)
            ->and(array_map(static fn (array $case): string => StructureDocument::id($case['label'], $case['taken']), $shared['cases']))->toBe(array_column($shared['cases'], 'id'));
    });

    it('cuts a long id to fit, its number included', function () {
        $long = 'A very long element name that goes on and on';

        expect(StructureDocument::id($long, []))->toBe('aVeryLongElementNameThat')
            ->and(StructureDocument::id($long, ['aVeryLongElementNameThat']))->toBe('aVeryLongElementNameTha2')
            ->and(strlen(StructureDocument::id($long, [])))->toBe(StructureDocument::MAX_ID);
    });

    it('never gives an empty id', function () {
        expect(StructureDocument::id('¡¿?!', []))->toBe('element')
            ->and(StructureDocument::id('', ['element']))->toBe('element2');
    });
});
