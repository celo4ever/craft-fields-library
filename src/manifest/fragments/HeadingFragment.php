<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\Fragment;
use celo4ever\fieldslibrary\manifest\InvalidParamException;

// The chip / title / subtitle / description block that every library component with a heading opens with: each
// part the content model offers is drawn. The shapes it takes through params:
// - Columns, Feature, Brands, Entries, FAQs, Carousel, Testimonials, Pricing, Tabs, Section: a wrapper div
//   holding chip, h2 title, subtitle and description.
// - CTA: a wrapper with chip, h2 title and description ('subtitle' => false: fl_cta_content has none).
// - Hero, Hero carousel, Content: chip, h1 or h2 title, subtitle and description inside a text column that also
//   holds the buttons ('wrapper' => false, the manifest declares the column itself).
// - Form: title and description ('chip' => false, 'subtitle' => false: fl_form_content has neither).
//
// The chip holds its icon (P13's «Icon» pattern, from content): Chip › Icon, drawn before the text inline when it
// is an SVG (so it takes the chip's colour), and moved after it by its order.
//
// The wrapper and every part show or hide through their own visibility (P8); the fragment declares no
// toggle.
//
// Node ids: the wrapper is '<id>', the parts '<id>.chip' (holding '<id>.chipIcon'), '<id>.title',
// '<id>.subtitle', '<id>.description' (present even without a wrapper, so a heading reads the same in every
// component). The icon's prop is '<id>.chipIcon', a sibling of the chip's text: props nest by key, so
// '<id>.chip.icon' would replace the text.
// Props: one per included part, labelled '<label> <part>' ('Heading title'), with the field paths of the
// Craft titles ContentBlocks fl_titles and fl_section_titles. fl_cta_content holds its description directly ('fl_simple_rich_text'), which the
// 'sources' param expresses.
/** @internal */
final class HeadingFragment implements Fragment
{
    private const PART_LABELS = ['chip' => 'Chip', 'title' => 'Title', 'subtitle' => 'Subtitle', 'description' => 'Description'];

    // A dot path of Craft field handles, joined by the loader onto the prop use's 'source'.
    private const RELATIVE_SOURCE = '/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*$/D';

    // Relative to the titles ContentBlock. The title and the subtitle are inline texts, whose words an editor may
    // mark (docs/figma/TEXT-MARKS.md).
    private const PART_PROPS = [
        'chip' => ['type' => 'text', 'source' => 'fl_chip_field.fl_simpleLabel'],
        'title' => ['type' => 'richText', 'source' => 'fl_title_field.fl_inline_text'],
        'subtitle' => ['type' => 'richText', 'source' => 'fl_subtitle_field.fl_inline_text'],
        'description' => ['type' => 'richText', 'source' => 'fl_description_field.fl_simple_rich_text'],
    ];

    // The chip's icon, relative to the titles ContentBlock like the chip; its preview is the plugin's own glyph.
    private const CHIP_ICON_PROP = ['type' => 'asset', 'source' => 'fl_chip_field.fl_image', 'placeholder' => ['glyph' => 'sparkle']];

    // The style «Icon»'s controls (P13): its size, its colour (an SVG draws in currentColor), its place in the chip
    // and its moves.
    // The size a new preset, or a block with no preset, gives the icon: an image drawn at its own size would not fit a
    // chip. The shipped presets set the same.
    private const CHIP_ICON_INITIAL = ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']];

    private const CHIP_ICON_CONTROLS = ['imageWidth', 'imageHeight', 'textColor', 'opacity', 'order', 'alignSelf', 'translateX', 'translateY', 'scale', 'rotate', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay'];

    // The Section placeholders, the most generic heading copy: the preview text of a use that sets none.
    private const PLACEHOLDERS = [
        'chip' => 'New',
        'title' => 'Section Title',
        'subtitle' => 'Section subtitle goes here',
        'description' => 'A short description of what this section is about.',
    ];

    // Pre:  none
    // Post: returns 'heading'
    public static function name(): string
    {
        return 'heading';
    }

    // Pre:  none
    // Post: returns the parameter defaults: the wrapped chip/h2/subtitle/description shape of most
    //       components. chipTag defaults to 'span' because the site renders the chip as a span; tag:span
    //       allows every group tag:p does.
    public static function params(): array
    {
        return [
            'label' => 'Heading',       // editor label of the wrapper
            'wrapper' => true,          // emit the wrapper node '<id>'
            'wrapperTag' => 'div',
            'background' => false,      // the wrapper accepts bg.image / bg.hover (FAQs renders its pair)
            'chip' => true,
            'chipTag' => 'span',
            'title' => true,
            'titleTag' => 'h2',
            'subtitle' => true,
            'description' => true,
            'hidden' => [],             // parts a new preset starts hidden (the node key 'hidden'), e.g. ['subtitle']
            'placeholders' => [],       // part => preview text replacing the generic default
            'sources' => [],            // part => field path (relative to the use's source) replacing the default
            'initial' => [],            // part => the values a new preset starts with ({style: …}), e.g. a title's ink
        ];
    }

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(), with no toggles; throws InvalidParamException('background') for a
    //       background without a wrapper
    public static function expand(string $id, array $params): array
    {
        $parts = array_values(array_filter(array_keys(self::PART_LABELS), static fn (string $part): bool => $params[$part] === true));
        if ($parts === []) {
            throw new InvalidParamException('title', 'A heading needs at least one of chip, title, subtitle or description.');
        }
        if ($params['background'] && !$params['wrapper']) {
            throw new InvalidParamException('background', 'Only the wrapper can take a background; set wrapper to true.');
        }
        $hidden = self::hiddenParts($params['hidden'], $parts);
        $placeholders = self::placeholders($params['placeholders'], $parts);
        $sources = self::sources($params['sources'], $parts);
        $initial = self::initial($params['initial'], $parts);
        // The description is rich text, which the template renders in a div (its paragraphs cannot sit in a p):
        // its tag says so, and it keeps a paragraph's controls (P12).
        $tags = ['chip' => $params['chipTag'], 'title' => $params['titleTag'], 'subtitle' => 'p', 'description' => 'div'];

        $children = [];
        $props = [];
        foreach ($parts as $part) {
            $children[] = [
                'id' => "{$id}.{$part}",
                'label' => self::PART_LABELS[$part],
                'tag' => $tags[$part],
                'hidden' => in_array($part, $hidden, true),
            ] + ($part === 'description' ? ['profile' => 'tag:p'] : [])
                + (isset($initial[$part]) ? ['initial' => $initial[$part]] : [])
                + ($part === 'chip' ? ['children' => [['id' => "{$id}.chipIcon", 'label' => 'Chip icon', 'tag' => 'img', 'controls' => self::CHIP_ICON_CONTROLS, 'initial' => self::CHIP_ICON_INITIAL]]] : []);
            $props["{$id}.{$part}"] = [
                'type' => self::PART_PROPS[$part]['type'],
                'label' => $params['label'] . ' ' . strtolower(self::PART_LABELS[$part]),
                'source' => $sources[$part],
                'placeholder' => $placeholders[$part],
            ];
            if ($part === 'chip') {
                $props["{$id}.chipIcon"] = [
                    'type' => self::CHIP_ICON_PROP['type'],
                    'label' => $params['label'] . ' chip icon',
                    'source' => self::CHIP_ICON_PROP['source'],
                    'placeholder' => self::CHIP_ICON_PROP['placeholder'],
                    'node' => "{$id}.chipIcon",
                ];
            }
        }

        $nodes = $params['wrapper']
            ? [['id' => $id, 'label' => $params['label'], 'tag' => $params['wrapperTag'], 'background' => $params['background'], 'children' => $children]]
            : $children;

        return ['nodes' => $nodes, 'toggles' => [], 'props' => $props];
    }

    // Pre:  $parts lists the included parts
    // Post: returns $value when it is a list of included parts; throws InvalidParamException('hidden')
    //       otherwise
    private static function hiddenParts(array $value, array $parts): array
    {
        if (!array_is_list($value) || array_filter($value, 'is_string') !== $value || array_diff($value, $parts) !== []) {
            throw new InvalidParamException('hidden', 'Expected a list of included heading parts.');
        }

        return $value;
    }

    // Pre:  $parts lists the included parts
    // Post: returns $value (part => a node's initial settings); throws InvalidParamException('initial') for a key that
    //       is not an included part or a value that is no settings object
    private static function initial(array $value, array $parts): array
    {
        foreach ($value as $part => $settings) {
            if (!in_array($part, $parts, true) || !is_array($settings)) {
                throw new InvalidParamException('initial', "Expected a node's initial settings for an included part, got key '{$part}'.");
            }
        }

        return $value;
    }

    // Pre:  $parts lists the included parts
    // Post: returns part => placeholder text for every included part; throws
    //       InvalidParamException('placeholders') for a key that is not an included part or a non-string value
    private static function placeholders(array $value, array $parts): array
    {
        foreach ($value as $part => $text) {
            if (!in_array($part, $parts, true) || !is_string($text) || $text === '') {
                throw new InvalidParamException('placeholders', "Expected non-empty text for an included part, got key '{$part}'.");
            }
        }
        $result = [];
        foreach ($parts as $part) {
            $result[$part] = $value[$part] ?? self::PLACEHOLDERS[$part];
        }

        return $result;
    }

    // Pre:  $parts lists the included parts
    // Post: returns part => relative field path for every included part, the default where $value has
    //       none; throws InvalidParamException('sources') for a key that is not an included part or a
    //       value that is not a dot path of field handles
    private static function sources(array $value, array $parts): array
    {
        foreach ($value as $part => $source) {
            if (!in_array($part, $parts, true) || !is_string($source) || preg_match(self::RELATIVE_SOURCE, $source) !== 1) {
                throw new InvalidParamException('sources', "Expected a field path for an included part, got key '{$part}'.");
            }
        }
        $result = [];
        foreach ($parts as $part) {
            $result[$part] = $value[$part] ?? self::PART_PROPS[$part]['source'];
        }

        return $result;
    }
}
