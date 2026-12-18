<?php

// Hero carousel: a full-bleed carousel of slides under an overlay tint, with the Hero text column (h1
// heading and buttons) on top, from the block's content fields.
//
// Toggles: wrapAround and autoPlay are the carousel's behaviour flags that the template writes into the
// data-fl-carousel hook (HOOKS.md §3), so they sit in the 'carousel' section of the root, which holds the
// slide stack (P8: a setting belongs to the node it acts on).
//
// Controls: the 'carouselControls' fragment's elements ('controls.rotation', 'controls.prev', 'controls.next',
// 'controls.dots', 'controls.dotButton', 'controls.dot' and the controls' icons, docs/specs/CAROUSEL.md), which a preset
// styles; the arrows and the dots render where they are visible, the rotation control with autoPlay.
//
// Samples: the site renders the entry's fl_image_multiple assets, so the 'slide' sample stands in for them
// in the CP preview, as the sample of the 'slides' prop.
//
// Node ids are camelCase (titlesCol); the heading parts live under the 'heading' fragment
// ('heading.title', …). The carousel's cells (w-screen h-screen) and the slide-stack wrappers have no node:
// they are structural and the template hard-codes them.
return [
    'handle' => 'hero-carousel',
    'name' => 'Hero carousel',
    'description' => 'An opening block whose images or videos slide behind a title, a short text and buttons.',
    'category' => 'modules',
    'icon' => 'hero-carousel',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'images',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_hero_carousel_module',
        'engine' => 'modules',
        'presetField' => 'fl_hero_carousel_style',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_titles',
            'placeholders' => [
                'title' => 'Where great ideas take shape',
                'subtitle' => 'Built for teams who ship often',
                'description' => 'See how fast-moving teams use our platform to turn plans into products, one sprint at a time.',
            ],
        ],
        'buttons' => [
            'type' => 'links',
            'label' => 'Buttons',
            'source' => 'fl_titles.fl_link_collection',
            'placeholder' => [
                ['label' => 'Get started', 'url' => '#'],
                ['label' => 'See it in action', 'url' => '#'],
            ],
            'node' => 'buttonsRow',
        ],
        'slides' => [
            'type' => 'assets',
            'label' => 'Slides',
            'source' => 'fl_image_multiple',
            'placeholder' => [
                ['picture' => 6, 'alt' => 'Slide 1'],
                ['picture' => 7, 'alt' => 'Slide 2'],
                ['picture' => 8, 'alt' => 'Slide 3'],
                ['picture' => 9, 'alt' => 'Slide 4'],
            ],
            'sample' => 'slide',
        ],
    ],
    'toggles' => [
        'wrapAround' => ['label' => 'Wrap around', 'default' => true, 'section' => 'carousel'],
        'autoPlay' => ['label' => 'Auto play', 'default' => false, 'section' => 'carousel'],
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
        ],
    ],
    'samples' => [
        'slide' => ['label' => 'Slide'],
    ],
    'variants' => [
        'default' => [
            'label' => 'Hero carousel',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    // Its slides are pictures under its content, so a button there takes its style's Focus over an image.
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div', 'media' => true, 'initial' => ['style' => ['position' => 'relative', 'overflow' => 'hidden']],
                    'children' => [
                        [
                            // The slides fill the block behind its overlay and its content.
                            'id' => 'slides', 'label' => 'Slides layer', 'tag' => 'div', 'initial' => ['style' => ['position' => 'absolute', 'insetAll' => '0']],
                            'children' => [
                                [
                                    // The region the runtime drives (data-fl-carousel), which places its controls.
                                    'id' => 'stage', 'label' => 'Slider', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative', 'imageHeight' => 'full']],
                                    'children' => [
                                        ['use' => 'carouselControls', 'id' => 'controls', 'fill' => true, 'layer' => '20'],
                                        [
                                            'id' => 'viewport', 'label' => 'Viewport', 'tag' => 'div', 'profile' => 'carousel:viewport',
                                            'initial' => ['style' => ['imageHeight' => 'full', 'overflow' => 'hidden', 'cursor' => ['base' => 'grab', 'pressed' => 'grabbing']]],
                                            'children' => [
                                                [
                                                    'id' => 'track', 'label' => 'Track', 'tag' => 'div', 'initial' => ['style' => ['containerDisplay' => 'flex', 'imageHeight' => 'full', 'touchAction' => 'pan-y-zoom']],
                                                    'children' => [
                                                        [
                                                            'id' => 'cell', 'label' => 'Slide frame', 'tag' => 'div', 'initial' => ['style' => ['imageWidth' => 'screen', 'imageHeight' => 'screen', 'flexShrink' => 'shrink-0']],
                                                            'children' => [
                                                                ['use' => 'image', 'id' => 'slide', 'label' => 'Slide', 'sample' => 'slide'],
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
                        // A tint over the slides: it lets the pointer through, so a drag or a swipe on a slide reaches the carousel's
                        // viewport and its grab cursor shows.
                        ['id' => 'overlay', 'label' => 'Overlay', 'tag' => 'div', 'initial' => ['style' => ['position' => 'absolute', 'insetAll' => '0', 'zIndex' => '5', 'pointerEvents' => 'none']]],
                        [
                            'id' => 'content', 'label' => 'Content', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative', 'zIndex' => '10']],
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
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => null],
];
