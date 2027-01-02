<?php

use craft\fields\ContentBlock;
use craft\fields\Matrix;
use celo4ever\fieldslibrary\fields\AnchorField;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\figma\build\DemoContent;
use celo4ever\fieldslibrary\services\BlockWriter;

describe('DemoContent multi-site helpers', function () {
    it('builds typed ContentBlock payloads with fields key only', function () {
        expect(DemoContent::contentBlock(['title' => 'Hola']))->toBe(['fields' => ['title' => 'Hola']]);
    });

    it('preserves existing block IDs in matrixForSite and appends newN only for trailing blocks', function () {
        $result = DemoContent::matrixForSite([
            ['type' => 'fl_hero_module', 'fields' => ['title' => 'One']],
            ['type' => 'fl_cta_module', 'fields' => ['title' => 'Two']],
            ['type' => 'fl_faqs_module', 'fields' => ['title' => 'Three']],
        ], [101, 202]);

        expect($result['sortOrder'])->toBe([101, 202, 'new1'])
            ->and(array_keys($result['entries']))->toBe([101, 202, 'new1'])
            ->and($result['entries'][101]['type'])->toBe('fl_hero_module')
            ->and($result['entries'][202]['type'])->toBe('fl_cta_module')
            ->and($result['entries']['new1']['type'])->toBe('fl_faqs_module');
    });
});

describe('BlockWriter::validateFieldValue', function () {
    it('fails loud when Matrix-shaped payloads are passed to a ContentBlock field', function (array $payload) {
        expect(fn () => BlockWriter::validateFieldValue('fl_titles', ContentBlock::class, $payload))
            ->toThrow(InvalidArgumentException::class, 'ContentBlock');
    })->with([
        'entries key' => [['entries' => ['new1' => ['type' => 'a']]]],
        'sortOrder key' => [['sortOrder' => ['new1']]],
        'new1 key' => [['new1' => ['type' => 'a', 'fields' => []]]],
    ]);

    it('fails loud when ContentBlock-shaped payloads are passed to a Matrix field', function () {
        expect(fn () => BlockWriter::validateFieldValue('fl_modules_engine', Matrix::class, ['fields' => ['a' => 1]]))
            ->toThrow(InvalidArgumentException::class, 'Matrix');
    });

    it('accepts valid ContentBlock and Matrix payloads', function () {
        BlockWriter::validateFieldValue('fl_titles', ContentBlock::class, DemoContent::contentBlock(['fl_title_field' => 'Hello']));
        BlockWriter::validateFieldValue('fl_modules_engine', Matrix::class, DemoContent::matrix([]));

        expect(true)->toBeTrue();
    });

    it('validates PresetField UUIDs, template slot tokens, and known presets', function () {
        $uid = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
        $slot = 'template:f61ec7c8-5b30-4b15-bd56-df0406665017:380deb0e-54c3-4f25-aec6-e6145959658e';
        $lookup = static fn (string $value, ?string $component): bool => $value === $uid && $component === 'hero';

        BlockWriter::validateFieldValue('fl_hero_dropdown', PresetField::class, $uid, 'hero', $lookup);
        BlockWriter::validateFieldValue('fl_hero_dropdown', PresetField::class, $slot, 'hero', $lookup);
        BlockWriter::validateFieldValue('fl_hero_dropdown', PresetField::class, null, 'hero', $lookup);

        expect(fn () => BlockWriter::validateFieldValue('fl_hero_dropdown', PresetField::class, 'not-a-uid', 'hero', $lookup))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn () => BlockWriter::validateFieldValue('fl_hero_dropdown', PresetField::class, '11111111-2222-4333-8444-555555555555', 'hero', $lookup))
            ->toThrow(InvalidArgumentException::class, 'unknown preset');
    });

    it('validates AnchorField slugs strictly', function () {
        BlockWriter::validateFieldValue('fl_anchor', AnchorField::class, 'pricing');
        BlockWriter::validateFieldValue('fl_anchor', AnchorField::class, 'our-benefits-2');
        BlockWriter::validateFieldValue('fl_anchor', AnchorField::class, '');

        expect(fn () => BlockWriter::validateFieldValue('fl_anchor', AnchorField::class, '#pricing'))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn () => BlockWriter::validateFieldValue('fl_anchor', AnchorField::class, 'two words'))
            ->toThrow(InvalidArgumentException::class);
    });
});
