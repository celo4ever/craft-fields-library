<?php

// CTA: a card holding an optional image column beside a text column (h2 title, description and buttons).
// The shipped Text Left / Text Center / Media Left / Media Top presets are class-only differences of one
// 'default' variant.
//
// Heading: fl_cta_content holds the description directly (fl_simple_rich_text), not wrapped in
// fl_description_field, hence the fragment's 'sources' (contract §7.8). Its chip is drawn, as in every library
// heading; it has no subtitle field.
//
// Backgrounds:
// - 'card' takes the preset's own background image and hover image (its 'background' pair).
// - The entry's fl_assets_content background also renders on the card (K8). Every shipped preset leaves
//   the root unstyled and draws the card as the visible surface, so the 'background' sample previews on
//   'card' too.
// - The 'background' and 'visual' samples stand in for the 'background' and 'visual' props in the CP
//   preview.
//
// Node ids are camelCase (imageCol); the heading fragment's wrapper is 'heading' ('heading.title', …).
return [
    'handle' => 'cta',
    'name' => 'CTA',
    'description' => 'A call to action: a title, a short text and buttons, with an optional image.',
    'category' => 'modules',
    'icon' => 'cta',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'bullhorn',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_cta_module',
        'engine' => 'modules',
        'presetField' => 'fl_cta_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_cta_content',
            'subtitle' => false,
            'sources' => ['description' => 'fl_simple_rich_text'],
            'placeholders' => [
                'title' => 'Put your next idea to work',
                'description' => 'A short line that tells visitors what they get when they act, beside the buttons that take them there.',
            ],
        ],
        'buttons' => [
            'type' => 'links',
            'label' => 'Buttons',
            'source' => 'fl_cta_content.fl_link_collection',
            'placeholder' => [
                ['label' => 'Get started', 'url' => '#'],
                ['label' => 'Learn more', 'url' => '#'],
            ],
            'node' => 'buttonsRow',
        ],
        'visual' => [
            'type' => 'asset',
            'label' => 'Visual',
            'source' => 'fl_image_video',
            'placeholder' => ['picture' => 3],
            'sample' => 'visual',
            'node' => 'imageCol',
        ],
        'visualAnimation' => [
            'type' => 'animation',
            'label' => 'Animation',
            'source' => 'fl_animation',
        ],
        'background' => [
            'type' => 'contentBackground',
            'label' => 'Background',
            'source' => 'fl_assets_content.fl_background_content',
            'sample' => 'background',
        ],
    ],
    'samples' => [
        'background' => ['label' => 'Background'],
        'visual' => ['label' => 'Visual'],
    ],
    'variants' => [
        'default' => [
            'label' => 'CTA',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        [
                            'id' => 'card', 'label' => 'Card', 'tag' => 'div', 'background' => true, 'sample' => 'background',
                            // The block's own background covers it, and its video plays in its stacking context.
                            'initial' => ['style' => ['bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat', 'position' => 'relative', 'isolation' => 'isolate']],
                            'children' => [
                                ['use' => 'backgroundVideo', 'id' => 'bgVideo'],
                                [
                                    'id' => 'layout', 'label' => 'Layout', 'tag' => 'div',
                                    'children' => [
                                        [
                                            'id' => 'imageCol', 'label' => 'Image column', 'tag' => 'div',
                                            'children' => [
                                                ['use' => 'image', 'id' => 'image', 'sample' => 'visual', 'video' => true, 'animation' => true],
                                            ],
                                        ],
                                        [
                                            'id' => 'content', 'label' => 'Content', 'tag' => 'div',
                                            'children' => [
                                                ['use' => 'heading', 'id' => 'heading', 'label' => 'Titles', 'subtitle' => false],
                                                [
                                                    'id' => 'buttonsRow', 'label' => 'Buttons row', 'tag' => 'div',
                                                    'children' => [
                                                        ['use' => 'button', 'id' => 'button', 'item' => true, 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']]],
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
            ],
        ],
    ],
    // With a background video: the node the block's background video fills, whose content keeps clear of its pause control.
    'editor' => ['previewStates' => [], 'repeat' => null, 'states' => ['backgroundVideo' => ['card']]],
];
