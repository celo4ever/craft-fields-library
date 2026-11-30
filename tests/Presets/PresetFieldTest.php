<?php

use craft\base\ElementInterface;
use celo4ever\fieldslibrary\fields\presetfield\PresetValue;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\tests\Presets\Support\ArrayPresetLookup;

// PresetField (docs/specs/P3-CONTRACTS.md §6.1): a preset uid string or null (a row id, an integer or a digit
// string, is no value); serializes the uid; a select grouped by variant with a blank choice and no 'custom'.

// Pre:  none
// Post: returns a lookup over the shipped presets, with the content manifest labels
function fl_pf_lookup(): ArrayPresetLookup
{
    return ArrayPresetLookup::shipped(['content' => ['standard' => 'Standard', 'card' => 'Card']]);
}

// Pre:  a shipped preset of $component with $handle exists
// Post: returns its uid
function fl_pf_uid(string $component, string $handle): string
{
    return fl_pf_lookup()->uid($component, $handle);
}

// Pre:  none
// Post: returns a PresetField of $component over $lookup (fl_pf_lookup() by default)
function fl_pf_field(?string $component, ?ArrayPresetLookup $lookup = null): PresetField
{
    $field = new PresetField(['handle' => 'fl_hero_dropdown', 'name' => 'Hero', 'component' => $component]);
    $field->setPresetLookup($lookup ?? fl_pf_lookup());

    return $field;
}

describe('PresetField::normalizeValue', function () {
    it('keeps a uid string, trimmed', function () {
        $uid = fl_pf_uid('hero', 'split');

        expect(fl_pf_field('hero')->normalizeValue($uid, null))->toBe($uid)
            ->and(fl_pf_field('hero')->normalizeValue(' ' . $uid . ' ', null))->toBe($uid)
            ->and(fl_pf_field(null)->normalizeValue($uid, null))->toBe($uid);
    });

    it('turns v1 row ids, 0, \'\', null and every other value into null', function (mixed $value) {
        expect(fl_pf_field('hero')->normalizeValue($value, null))->toBeNull();
    })->with([
        'v1 id' => [216],
        'v1 id string' => ['216'],
        'zero' => [0],
        'zero string' => ['0'],
        'empty string' => [''],
        'null' => [null],
        'negative' => [-216],
        'custom' => ['custom'],
        'non-uid string' => ['88dd1d99'],
        'float' => [216.0],
        'array' => [[216]],
        'bool' => [true],
    ]);
});

describe('PresetField::serializeValue', function () {
    it('always writes the uid string, or null', function () {
        $field = fl_pf_field('hero');
        $uid = fl_pf_uid('hero', 'centered');

        expect($field->serializeValue($uid, null))->toBe($uid)
            ->and($field->serializeValue(216, null))->toBeNull()
            ->and($field->serializeValue(null, null))->toBeNull()
            ->and($field->serializeValue('', null))->toBeNull()
            ->and($field->serializeValue(0, null))->toBeNull();
    });

    it('round-trips: serialize(normalize(x)) is a fixed point', function () {
        $field = fl_pf_field('section');
        $uid = fl_pf_uid('section', 'vertical-none');
        $once = $field->serializeValue($field->normalizeValue(" {$uid} ", null), null);

        expect($field->serializeValue($field->normalizeValue($once, null), null))->toBe($once)
            ->and($once)->toBe($uid);
    });
});

describe('PresetField settings and type', function () {
    it('stores only the component as settings and declares a string value', function () {
        expect(fl_pf_field('hero')->getSettings())->toBe(['component' => 'hero'])
            ->and(PresetField::phpType())->toBe('string|null')
            ->and(PresetField::dbType())->toBe('string');
    });
});

describe('PresetValue::invalidReason (the element validation rule)', function () {
    it('accepts a preset of the field\'s component and rejects others', function () {
        $lookup = fl_pf_lookup();

        expect(PresetValue::invalidReason(fl_pf_uid('hero', 'split'), 'hero', $lookup))->toBeNull()
            ->and(PresetValue::invalidReason(null, 'hero', $lookup))->toBeNull()
            ->and(PresetValue::invalidReason(fl_pf_uid('cta', 'text-left'), 'hero', $lookup))->toBe('cta')
            ->and(PresetValue::invalidReason('11111111-1111-4111-8111-111111111111', 'hero', $lookup))->toBe('unknown');
    });

    it('lets an entry save a uid of no preset, deleted on another environment, and refuses only another component\'s (launch bug P4)', function () {
        $lookup = fl_pf_lookup();

        expect(PresetValue::refusal('11111111-1111-4111-8111-111111111111', 'hero', $lookup))->toBeNull()
            ->and(PresetValue::refusal(fl_pf_uid('cta', 'text-left'), 'hero', $lookup))->toBe('cta')
            ->and(PresetValue::refusal(fl_pf_uid('hero', 'split'), 'hero', $lookup))->toBeNull()
            ->and(PresetValue::refusal(null, 'hero', $lookup))->toBeNull();
    });
});

describe('PresetValue::options (the CP input)', function () {
    $missing = static fn (string $uid) => "Missing preset ({$uid})";

    it('groups a multi-variant component by variant, in manifest order, after a blank "None" choice', function () use ($missing) {
        expect(PresetValue::options('entries', null, fl_pf_lookup(), 'None', $missing))->toBe([
            ['label' => 'None', 'value' => ''],
            ['optgroup' => 'Cards'],
            ['label' => 'Blog Cards', 'value' => fl_pf_uid('entries', 'blog-cards')],
            ['optgroup' => 'Portfolio'],
            ['label' => 'Portfolio Grid', 'value' => fl_pf_uid('entries', 'portfolio-grid')],
            ['optgroup' => 'Featured'],
            ['label' => 'Featured + Grid', 'value' => fl_pf_uid('entries', 'featured-grid')],
        ]);
    });

    it('lists a single-variant component flat, with no custom option', function () use ($missing) {
        $options = PresetValue::options('hero', null, fl_pf_lookup(), 'None', $missing);

        expect(array_column($options, 'label'))->toBe(['None', 'Split', 'Centered', 'Full Screen'])
            ->and(array_column($options, 'value'))->not->toContain('custom')
            ->and(array_filter($options, static fn (array $o) => isset($o['optgroup'])))->toBe([]);
    });

    it('labels unknown variants by name and keeps the current value selectable when it is not a preset of the component', function () use ($missing) {
        $foreign = fl_pf_uid('cta', 'text-left');
        $options = PresetValue::options('nav', $foreign, fl_pf_lookup(), 'None', $missing);

        expect($options[1])->toBe(['label' => "Missing preset ({$foreign})", 'value' => $foreign])
            ->and(array_column(array_filter($options, static fn (array $o) => isset($o['optgroup'])), 'optgroup'))->toBe(['Center', 'End', 'Start']);
    });
});

describe('PresetField element index, search and GraphQL', function () {
    it('shows the preset name, the raw uid when no preset has it, and for no value what it draws, as the picker names it (a Section card)', function () {
        $element = $this->createMock(ElementInterface::class);
        $field = fl_pf_field('hero');
        $default = PresetField::fallbackPreset('hero', fl_pf_lookup());

        expect($field->getPreviewHtml(fl_pf_uid('hero', 'full-screen'), $element))->toBe('Full Screen')
            ->and($field->getPreviewHtml('11111111-1111-4111-8111-111111111111', $element))->toBe('11111111-1111-4111-8111-111111111111')
            ->and($field->getPreviewHtml(null, $element))->toBe($default === null ? 'Default' : htmlspecialchars("Default · {$default->name}"));
    });

    it('names, searches and answers in GraphQL a linked block\'s slot preset, the one it draws (PAGE-TEMPLATES.md §4.6)', function () {
        $slot = 'template:77777777-7777-4777-8777-777777777777:bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';
        $lookup = ArrayPresetLookup::shipped([], [$slot => fl_pf_uid('hero', 'centered')]);
        $field = fl_pf_field('hero', $lookup);
        $element = $this->createMock(ElementInterface::class);
        $element->method('getFieldValue')->willReturn($slot);
        $definition = $field->getContentGqlType();

        expect($field->normalizeValue($slot, null))->toBe($slot)
            ->and(PresetValue::invalidReason($slot, 'hero', $lookup))->toBeNull()
            ->and($field->getPreviewHtml($slot, $element))->toBe('Centered')
            ->and(($definition['resolve'])($element, []))->toBe(fl_pf_uid('hero', 'centered'))
            ->and(($definition['resolve'])($element, ['label' => true]))->toBe('Centered');
    });

    it('resolves the uid in GraphQL, or the preset name with label: true', function () {
        $field = fl_pf_field('hero');
        $element = $this->createMock(ElementInterface::class);
        $element->method('getFieldValue')->willReturn(fl_pf_uid('hero', 'split'));
        $definition = $field->getContentGqlType();

        expect($definition['name'])->toBe('fl_hero_dropdown')
            ->and(($definition['resolve'])($element, []))->toBe(fl_pf_uid('hero', 'split'))
            ->and(($definition['resolve'])($element, ['label' => true]))->toBe('Split');
    });
});
