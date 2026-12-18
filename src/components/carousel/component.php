<?php

// Carousel: an optional section heading above a carousel of images, from the block's content fields.
//
// One 'default' variant (docs/specs/P2-CONTRACTS.md §6.1).
//
// Toggles: wrapAround and autoPlay are the carousel's options (data-fl-carousel, resources/runtime/HOOKS.md §3)
// of the slider the 'wrapper' node holds, so they belong to that node, in its 'carousel' panel section (P8).
//
// Controls: the 'carouselControls' fragment's elements ('controls.rotation', 'controls.prev', 'controls.next',
// 'controls.dots', 'controls.dotButton', 'controls.dot' and the controls' icons, docs/specs/CAROUSEL.md), which a preset
// styles; the arrows and the dots render where they are visible, the rotation control with autoPlay.
//
// Samples: the site renders the block's fl_image_multiple, so the 'slide' sample stands in for it in the
// CP preview, as the sample of the 'slides' prop.
//
// The heading parts live under the 'heading' fragment ('heading', 'heading.title', …). Its chip is a span:
// the site renders it so.
return [
    'handle' => 'carousel',
    'name' => 'Carousel',
    'description' => 'A slider of images or videos.',
    'category' => 'modules',
    'icon' => 'carousel',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'film',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_carousel_module',
        'engine' => 'modules',
        'presetField' => 'fl_carousel_style',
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
                'title' => 'See it in action',
                'subtitle' => 'A closer look',
                'description' => 'A short description introducing this set of images.',
            ],
        ],
        'slides' => [
            'type' => 'assets',
            'label' => 'Slides',
            'source' => 'fl_image_multiple',
            'placeholder' => [
                ['picture' => 1, 'alt' => 'Slide 1'],
                ['picture' => 2, 'alt' => 'Slide 2'],
                ['picture' => 3, 'alt' => 'Slide 3'],
                ['picture' => 4, 'alt' => 'Slide 4'],
                ['picture' => 5, 'alt' => 'Slide 5'],
            ],
            'sample' => 'slide',
            'node' => ['cell', 'controls.dots', 'controls.prev', 'controls.next', 'controls.rotation'],
        ],
    ],
    'toggles' => [
        'wrapAround' => ['label' => 'Wrap around', 'default' => true, 'section' => 'carousel', 'node' => 'wrapper'],
        'autoPlay' => ['label' => 'Auto play', 'default' => false, 'section' => 'carousel', 'node' => 'wrapper'],
    ],
    // How the slides line up in the viewport and how long each shows while it rotates (P15): the runtime reads them from
    // the carousel's hooks (resources/runtime/HOOKS.md §3).
    'options' => [
        'slideAlign' => [
            'label' => 'Slide alignment',
            'values' => [
                ['value' => 'start', 'label' => 'Start'],
                ['value' => 'center', 'label' => 'Center'],
                ['value' => 'end', 'label' => 'End'],
            ],
            'default' => 'center',
            'section' => 'carousel',
            'node' => 'wrapper',
        ],
        'rotationDelay' => [
            'label' => 'Each slide shows for',
            'visibleWhen' => ['toggle' => ['autoPlay' => [true]]],
            'values' => [
                ['value' => '3000', 'label' => '3 s'],
                ['value' => '5000', 'label' => '5 s'],
                ['value' => '8000', 'label' => '8 s'],
            ],
            'default' => '3000',
            'section' => 'carousel',
            'node' => 'wrapper',
        ],
    ],
    'samples' => [
        'slide' => ['label' => 'Sample slide'],
    ],
    'variants' => [
        'default' => [
            'label' => 'Carousel',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            // The stage hangs its row of dots below itself (the controls' top-full): the Carousel's
                            // Bottom padding holds one row of dots and its focus ring inside the block, so a Section
                            // that follows does not cover them. The stage, not this node, places the controls.
                            'id' => 'wrapper', 'label' => 'Carousel', 'tag' => 'div', 'initial' => ['style' => ['paddingBottom' => '9']],
                            'children' => [
                                [
                                    // The region the runtime drives (data-fl-carousel), which places its controls.
                                    'id' => 'stage', 'label' => 'Slider', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative']],
                                    'children' => [
                                        ['use' => 'carouselControls', 'id' => 'controls'],
                                        [
                                            'id' => 'viewport', 'label' => 'Viewport', 'tag' => 'div', 'profile' => 'carousel:viewport',
                                            'initial' => ['style' => ['overflow' => 'hidden', 'cursor' => ['base' => 'grab', 'pressed' => 'grabbing']]],
                                            'children' => [
                                                [
                                                    'id' => 'track', 'label' => 'Track', 'tag' => 'div', 'initial' => ['style' => ['containerDisplay' => 'flex', 'touchAction' => 'pan-y-zoom']],
                                                    'children' => [
                                                        [
                                                            'id' => 'cell', 'label' => 'Slide', 'tag' => 'div', 'initial' => ['style' => ['minWidth' => '0', 'flexShrink' => 'shrink-0']],
                                                            'children' => [
                                                                ['use' => 'image', 'id' => 'image', 'sample' => 'slide'],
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
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => null],
];
