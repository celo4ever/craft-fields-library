<?php

// Feature: an optional section heading above a repeated list of fl_features blocks, laid out as a grid
// of cards, a numbered list, or a check-marked list beside a showcase image. Each variant (grid / list /
// split) has its own node tree. Placeholders and the repeat config are those of the default variant
// (grid).
//
// Items: one fl_feature block per item. The 'items.*' props are its fields, with sources relative to one
// block (fl_simpleLabel, fl_simple_rich_text, fl_link, fl_image; P3-CONTRACTS §3.3). The preview list is
// keyed by sub-prop name; the grid button's label ('Learn more') is the item's fl_link, so it is written
// as a link placeholder.
//
// Showcase (split): the block's fl_image_video, the shared single-asset visual field of hero, cta and
// content (P2-CONTRACTS §6.4, K1).
//
// Samples: 'itemImage' and 'showcase' stand in for the item image ('items.image') and the showcase in the
// CP preview.
//
// List link: its presets style it as underlined text, so it takes no default style.
//
// Node ids are camelCase (featureTitle); the heading parts live under the 'heading' fragment
// ('heading.title', …), whose chip is a span: the site renders it so.
return [
    'handle' => 'feature',
    'name' => 'Features',
    'description' => 'A list of features, each with an image or icon, a title, a text and a link.',
    'category' => 'modules',
    'icon' => 'feature',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'list-check',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_features_module',
        'engine' => 'modules',
        'presetField' => 'fl_feature_style',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_section_titles',
            'placeholders' => [
                'chip' => 'New',
                'title' => 'Why choose us',
                'subtitle' => 'Built for scale',
                'description' => 'A short description introducing this set of features.',
            ],
        ],
        'items' => [
            'type' => 'blocks',
            'label' => 'Features',
            'source' => 'fl_features',
            'placeholder' => [
                ['title' => 'Fast & Reliable', 'description' => 'Built for speed. Our infrastructure handles millions of requests without breaking a sweat.', 'link' => ['label' => 'Learn more', 'url' => '#'], 'image' => ['glyph' => 'bolt']],
                ['title' => 'Secure by Default', 'description' => 'End-to-end encryption and zero-trust architecture keep your data safe at every layer.', 'link' => ['label' => 'Learn more', 'url' => '#'], 'image' => ['glyph' => 'shield']],
                ['title' => 'Easy to Integrate', 'description' => 'Connect with your existing stack in minutes. REST API, webhooks, and native SDKs for every platform.', 'link' => ['label' => 'Learn more', 'url' => '#'], 'image' => ['glyph' => 'link']],
                ['title' => 'Always Available', 'description' => '99.99% uptime SLA backed by a global network of redundant nodes across 20+ data centers.', 'link' => ['label' => 'Learn more', 'url' => '#'], 'image' => ['glyph' => 'clock']],
            ],
            'node' => 'item',
        ],
        'items.title' => [
            'type' => 'text',
            'label' => 'Feature title',
            'source' => 'fl_simpleLabel',
        ],
        'items.description' => [
            'type' => 'richText',
            'label' => 'Feature description',
            'source' => 'fl_simple_rich_text',
        ],
        'items.link' => [
            'type' => 'link',
            'label' => 'Feature link',
            'source' => 'fl_link',
        ],
        'items.image' => [
            'type' => 'asset',
            'label' => 'Feature image',
            'source' => 'fl_image',
            'sample' => 'itemImage',
        ],
        'items.animation' => [
            'type' => 'animation',
            'label' => 'Feature animation',
            'source' => 'fl_animation',
        ],
        'showcase' => [
            'type' => 'asset',
            'label' => 'Showcase image',
            'source' => 'fl_image_video',
            'placeholder' => ['picture' => 4],
            'sample' => 'showcase',
            'node' => 'imageCol',
        ],
        'showcaseAnimation' => [
            'type' => 'animation',
            'label' => 'Showcase animation',
            'source' => 'fl_animation',
        ],
    ],
    'samples' => [
        'itemImage' => ['label' => 'Preview image'],
        'showcase' => ['label' => 'Showcase image'],
    ],
    'variants' => [
        'grid' => [
            'label' => 'Grid',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'grid', 'label' => 'Grid', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'item', 'label' => 'Item', 'tag' => 'div', 'item' => true,
                                    'children' => [
                                        ['use' => 'image', 'id' => 'image', 'sample' => 'itemImage', 'animation' => true],
                                        ['id' => 'featureTitle', 'label' => 'Title', 'tag' => 'h3'],
                                        ['id' => 'featureDescription', 'label' => 'Description', 'tag' => 'div', 'profile' => 'tag:p'],
                                        ['use' => 'button', 'id' => 'button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'list' => [
            'label' => 'List',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'list', 'label' => 'List', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'item', 'label' => 'Item', 'tag' => 'div', 'item' => true,
                                    'children' => [
                                        ['id' => 'number', 'label' => 'Number', 'tag' => 'span'],
                                        [
                                            'id' => 'text', 'label' => 'Text', 'tag' => 'div',
                                            'children' => [
                                                ['id' => 'featureTitle', 'label' => 'Title', 'tag' => 'h3'],
                                                ['id' => 'featureDescription', 'label' => 'Description', 'tag' => 'div', 'profile' => 'tag:p'],
                                                ['use' => 'button', 'id' => 'link', 'label' => 'Link', 'defaultStyle' => false, 'initial' => ['style' => ['textStyle' => 'body-md', 'containerDisplay' => 'inline', 'alignItems' => 'center']]],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'split' => [
            'label' => 'Split',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'row', 'label' => 'Row', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'contentCol', 'label' => 'Content column', 'tag' => 'div',
                                    'children' => [
                                        [
                                            'id' => 'item', 'label' => 'Item', 'tag' => 'div', 'item' => true,
                                            'children' => [
                                                [
                                                    'id' => 'check', 'label' => 'Check', 'tag' => 'span',
                                                    'children' => [
                                                        ['id' => 'checkIcon', 'label' => 'Check icon', 'tag' => 'svg', 'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity'], 'initial' => ['style' => ['imageWidth' => '3', 'imageHeight' => '3']]],
                                                    ],
                                                ],
                                                [
                                                    'id' => 'text', 'label' => 'Text', 'tag' => 'div',
                                                    'children' => [
                                                        ['id' => 'featureTitle', 'label' => 'Title', 'tag' => 'h3'],
                                                        ['id' => 'featureDescription', 'label' => 'Description', 'tag' => 'div', 'profile' => 'tag:p'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'id' => 'imageCol', 'label' => 'Image column', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative', 'overflow' => 'hidden']],
                                    'children' => [
                                        ['use' => 'image', 'id' => 'image', 'sample' => 'showcase', 'video' => true, 'animation' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => [
        'previewStates' => [],
        'repeat' => ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8],
        // P2 §10.6: the numbered list previews with 6 items.
        'variants' => ['list' => ['repeat' => ['default' => 6]]],
    ],
];
