<?php

// Content: an image beside a text column (h2 title, description and one button per link): the image in an image
// column and an aspect box. One variant: its presets lay it out (the image left or right, stacked above the text, or
// the block in a card). The 'card' variant, the same structure without the aspect box, was folded into it in plugin
// schema 2.14.0.
//
// Heading: no wrapper (the text column also holds the button); the chip and the subtitle fl_titles offers are
// drawn, as in every library heading (plugin schema 2.17.0).
//
// Visibility (P8): the image column holds the aspect box and the image, so hiding the column hides all of it (K7).
//
// Buttons: the site renders every link of fl_titles.fl_link_collection as a button, with no row wrapper
// and no toggle, so the single 'button' node styles each of them.
//
// Samples: the site renders fl_image_video, so the 'visual' sample stands in for it in the CP preview, as
// the sample of the 'visual' prop. The entry's fl_assets_content background renders on the root; the
// 'background' sample gives it the same preview stand-in as Hero and CTA.
//
// Node ids are camelCase (imageCol); the heading parts live under the 'heading' fragment ('heading.title', …).
return [
    'handle' => 'content',
    'name' => 'Content',
    'description' => 'A text with a title and buttons beside an image or video.',
    'category' => 'modules',
    'icon' => 'content',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'newspaper',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_content_module',
        'engine' => 'modules',
        'presetField' => 'fl_content_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_titles',
            'placeholders' => [
                'title' => 'Powerful tools for modern teams',
                'subtitle' => 'Everything your team needs, in one place',
                'description' => 'Build, ship, and scale with confidence. Our platform gives your team everything they need to move faster.',
            ],
        ],
        'buttons' => [
            'type' => 'links',
            'label' => 'Buttons',
            'source' => 'fl_titles.fl_link_collection',
            'placeholder' => [
                ['label' => 'Get started', 'url' => '#'],
            ],
            'node' => 'button',
        ],
        'visual' => [
            'type' => 'asset',
            'label' => 'Visual',
            'source' => 'fl_image_video',
            'placeholder' => ['picture' => 2],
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
        'standard' => [
            'label' => 'Standard',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div', 'sample' => 'background',
                    // The block's own background covers it, and its video plays in its stacking context.
                    'initial' => ['style' => ['bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat', 'position' => 'relative', 'isolation' => 'isolate']],
                    'children' => [
                        ['use' => 'backgroundVideo', 'id' => 'bgVideo'],
                        [
                            'id' => 'grid', 'label' => 'Grid', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'imageCol', 'label' => 'Image column', 'tag' => 'div',
                                    'children' => [
                                        [
                                            'id' => 'aspect', 'label' => 'Aspect', 'tag' => 'div',
                                            'children' => [
                                                ['use' => 'image', 'id' => 'image', 'sample' => 'visual', 'video' => true, 'animation' => true],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'id' => 'col', 'label' => 'Text column', 'tag' => 'div',
                                    'children' => [
                                        ['use' => 'heading', 'id' => 'heading', 'wrapper' => false, 'initial' => ['title' => ['style' => ['textColor' => 'ink']]]],
                                        ['use' => 'button', 'id' => 'button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']]],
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
    'editor' => ['previewStates' => [], 'repeat' => null, 'states' => ['backgroundVideo' => ['section']]],
];
