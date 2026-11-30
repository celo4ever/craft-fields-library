<?php

use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SubProps;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The sub-prop convention (P3-CONTRACTS §3.3) and the loader rule it changes: a list prop's placeholder
// objects satisfy its sub-props' placeholder requirement.

// Pre:  $props is a manifest props map
// Post: returns the 'path code' errors of loading fl_mf_manifest() with $props
function fl_rd_prop_errors(array $props): array
{
    return fl_mf_error_keys(fn () => (new ManifestLoader())->fromArray(fl_mf_manifest(['props' => $props]), RenderHarness::registry()));
}

describe('loader rule for sub-props', function () {
    it('accepts a sub-prop whose list placeholder objects carry its name', function () {
        expect(fl_rd_prop_errors([
            'items' => ['type' => 'blocks', 'source' => 'fl_faqs', 'placeholder' => [['question' => 'Q?', 'answer' => 'A.'], ['question' => 'Q2?']]],
            'items.question' => ['type' => 'text', 'source' => 'fl_simpleLabel'],
            'items.answer' => ['type' => 'richText', 'source' => 'fl_simple_rich_text'],
        ]))->toBe([]);
    });

    it('accepts nested lists and dotted local names', function () {
        expect(fl_rd_prop_errors([
            'items' => ['type' => 'blocks', 'source' => 'fl_nav', 'placeholder' => [['label' => 'Home', 'heading' => ['title' => 'T'], 'children' => [['label' => 'Sub', 'url' => '#']]]]],
            'items.label' => ['type' => 'text', 'source' => 'fl_simpleLabel'],
            'items.heading.title' => ['type' => 'text', 'source' => 'fl_title'],
            'items.children' => ['type' => 'links', 'source' => 'fl_link_collection'],
            'items.children.url' => ['type' => 'text', 'source' => 'fl_url'],
        ]))->toBe([]);
    });

    it('still requires a placeholder when no list object carries the name, or the list comes later', function () {
        expect(fl_rd_prop_errors([
            'items' => ['type' => 'blocks', 'source' => 'fl_faqs', 'placeholder' => [['question' => 'Q?']]],
            'items.answer' => ['type' => 'richText', 'source' => 'fl_simple_rich_text'],
            'later.title' => ['type' => 'text', 'source' => 'x'],
            'later' => ['type' => 'blocks', 'source' => 'y', 'placeholder' => [['title' => 'T']]],
            'heading.title' => ['type' => 'text', 'source' => 'z'],
        ]))->toBe([
            'props.items.answer missing_placeholder',
            'props.later.title missing_placeholder',
            'props.heading.title missing_placeholder',
        ]);
    });

    it('keeps an explicit sub-prop placeholder or sample valid', function () {
        expect(fl_rd_prop_errors([
            'items' => ['type' => 'blocks', 'source' => 'fl_faqs', 'placeholder' => [['question' => 'Q?']]],
            'items.answer' => ['type' => 'richText', 'source' => 'fl_simple_rich_text', 'placeholder' => 'A.'],
        ]))->toBe([]);
    });
});

describe('SubProps', function () {
    it('finds the nearest list parent, the children and the item objects', function () {
        $props = [
            'heading.title' => ['type' => 'text', 'placeholder' => 'x'],
            'items' => ['type' => 'blocks', 'placeholder' => [['children' => [['label' => 'a']]], ['children' => [['label' => 'b']]]]],
            'items.children' => ['type' => 'links', 'placeholder' => null],
            'items.children.label' => ['type' => 'text', 'placeholder' => null],
        ];

        expect(SubProps::listParent('heading.title', $props))->toBeNull()
            ->and(SubProps::listParent('items.children', $props))->toBe('items')
            ->and(SubProps::listParent('items.children.label', $props))->toBe('items.children')
            ->and(SubProps::children('items', $props))->toBe(['items.children'])
            ->and(SubProps::localName('items.children.label', $props))->toBe('label')
            ->and(SubProps::itemPlaceholders('items.children', $props))->toBe([['label' => 'a'], ['label' => 'b']]);
    });
});
