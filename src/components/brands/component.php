<?php

// Brands: an optional heading over a strip of brand logos, from the block's content fields.
//
// Variants: scroll / row / grid. Only scroll has its own node set (the animated 'track' between wrapper
// and item); row and grid share the base tree and differ only in their classes.
//
// Samples: the site renders the block's fl_image_multiple assets, so the 'logo' sample stands in for
// them in the CP preview, as the sample of the 'logos' prop and of the 'image' node; no node takes a
// preset background image.
//
// Scroll: the wrapper fades the logos out toward both edges with the edge fade groups (fadeLeft, fadeRight:
// a CSS mask, so the fade shows over any background), each its own width per breakpoint. The doubled logo
// list is template structure; the track's preset moves it with Effects › Animation's sideways marquee at its Loop
// duration and Direction (2.25.0). The strip moves on its own, so it has a pause control, the marqueeControl fragment's 'marquee.pause'
// (resources/runtime/HOOKS.md §14, WCAG 2.2.2), at its right end, outside the wrapper, whose mask would fade it. The logos
// pass under it, so a logo of any colour is its ground: it draws the media ring (Registry::MEDIA_RING).
return [
    'handle' => 'brands',
    'name' => 'Brands',
    'description' => 'A row or grid of logos, such as clients or partners.',
    'category' => 'modules',
    'icon' => 'brands',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'building',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_brands_module',
        'engine' => 'modules',
        'presetField' => 'fl_brands_dropdown',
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
                'title' => 'Trusted by teams everywhere',
                'subtitle' => 'Join thousands of companies',
                'description' => 'A short description introducing this set of brand logos.',
            ],
        ],
        'logos' => [
            'type' => 'assets',
            'label' => 'Logos',
            'source' => 'fl_image_multiple',
            'sample' => 'logo',
            'node' => 'item',
        ],
    ],
    'samples' => [
        'logo' => ['label' => 'Brand logo'],
    ],
    'variants' => [
        'scroll' => [
            'label' => 'Scroll',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'strip', 'label' => 'Strip', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative', 'imageWidth' => 'full', 'minWidth' => '0']],
                            'children' => [
                                ['use' => 'marqueeControl', 'id' => 'marquee', 'place' => ['insetY' => '0', 'right' => '2', 'marginY' => 'auto'], 'focusRing' => 'media'],
                                [
                                    'id' => 'wrapper', 'label' => 'Brands wrapper', 'tag' => 'div',
                                    'controls' => ['+fadeLeft', '+fadeRight'],
                                    'initial' => ['style' => ['overflow' => 'hidden', 'fadeLeft' => '20', 'fadeRight' => ['base' => '20', 'md' => '40']]],
                                    'children' => [
                                        [
                                            'id' => 'track', 'label' => 'Brands track', 'tag' => 'div',
                                            'children' => [
                                                [
                                                    'id' => 'item', 'label' => 'Brand item', 'tag' => 'div',
                                                    'children' => [
                                                        ['use' => 'image', 'id' => 'image', 'label' => 'Brand image', 'sample' => 'logo'],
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
        'row' => [
            'label' => 'Row',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'wrapper', 'label' => 'Brands wrapper', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'item', 'label' => 'Brand item', 'tag' => 'div',
                                    'children' => [
                                        ['use' => 'image', 'id' => 'image', 'label' => 'Brand image', 'sample' => 'logo'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'grid' => [
            'label' => 'Grid',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'wrapper', 'label' => 'Brands wrapper', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'item', 'label' => 'Brand item', 'tag' => 'div',
                                    'children' => [
                                        ['use' => 'image', 'id' => 'image', 'label' => 'Brand image', 'sample' => 'logo'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => ['prop' => 'logos', 'default' => 6, 'min' => 1, 'max' => 16]],
];
