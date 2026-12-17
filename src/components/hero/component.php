<?php

// Hero: a text column (h1 heading and buttons) beside an optional image column, from the block's content
// fields.
//
// Samples: the site renders the entry's own fl_assets_content background and fl_image_video asset, so
// both are CP-preview samples standing in for those props, and no node takes a preset background image.
//
// Node ids are camelCase (titlesCol); the heading parts live under the 'heading' fragment
// ('heading.title', …).
return [
    'handle' => 'hero',
    'name' => 'Hero',
    'description' => 'The opening block of a page: a title, a short text, buttons and an image or video.',
    'category' => 'modules',
    'icon' => 'hero',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'image',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_hero_module',
        'engine' => 'modules',
        'presetField' => 'fl_hero_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_titles',
            'placeholders' => [
                'title' => 'The platform modern teams build on',
                'subtitle' => 'Plan, ship, and scale — all in one place',
                'description' => 'Bring your team, your tools, and your roadmap together in a single workspace built to move as fast as you do.',
            ],
        ],
        'buttons' => [
            'type' => 'links',
            'label' => 'Buttons',
            'source' => 'fl_titles.fl_link_collection',
            'placeholder' => [
                ['label' => 'Get started', 'url' => '#'],
                ['label' => 'Watch demo', 'url' => '#'],
            ],
            'node' => 'buttonsRow',
        ],
        'visual' => [
            'type' => 'asset',
            'label' => 'Visual',
            'source' => 'fl_image_video',
            'placeholder' => ['picture' => 1],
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
            'label' => 'Hero',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div', 'sample' => 'background',
                    // The block's own background covers it, and its video plays in its stacking context.
                    'initial' => ['style' => ['bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat', 'position' => 'relative', 'isolation' => 'isolate']],
                    'children' => [
                        ['use' => 'backgroundVideo', 'id' => 'bgVideo'],
                        [
                            'id' => 'content', 'label' => 'Container', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'titlesCol', 'label' => 'Text column', 'tag' => 'div',
                                    'children' => [
                                        ['use' => 'heading', 'id' => 'heading', 'wrapper' => false, 'titleTag' => 'h1'],
                                        [
                                            'id' => 'buttonsRow', 'label' => 'Buttons row', 'tag' => 'div',
                                            'children' => [
                                                ['use' => 'button', 'id' => 'button', 'item' => true, 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']]],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'id' => 'imageCol', 'label' => 'Image column', 'tag' => 'div',
                                    'children' => [
                                        ['use' => 'image', 'id' => 'image', 'sample' => 'visual', 'video' => true, 'animation' => true],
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
