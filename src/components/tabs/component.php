<?php

// Tabs (docs/specs/TABS.md): an optional section heading above a tab list and one panel per fl_tabs block, each
// with an image or video, a title, a text and a button. Each block is one tab: its label names the tab, and the
// fields fill its panel (fixed fields per tab, the model the Figma imports share, J6).
//
// One variant: tabs above, beside or as pills are the presets' layout and colours (flex direction, wrap,
// horizontal overflow and the Active looks), not structure. A panel's header ('header', hidden in a new preset)
// turns the tabs into an accordion wherever the preset hides the tab list and shows the headers (P8 visibility);
// the runtime reads the mode from what renders (resources/runtime/HOOKS.md §9).
//
// Items: one fl_tab block per tab. The 'tabs.*' props are its fields, with sources relative to one block: two
// instances of fl_simpleLabel (label, headline), fl_simple_rich_text, fl_image_video and fl_link
// (P3-CONTRACTS §3.3).
//
// Samples: 'tabImage' stands in for each tab's image in the CP preview.
return [
    'handle' => 'tabs',
    'name' => 'Tabs',
    'description' => 'Content in tabs, each with a title, a text, an image and a button; an accordion on phones if the preset says so.',
    'category' => 'modules',
    'icon' => 'tabs',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'folder-open',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_tabs_module',
        'engine' => 'modules',
        'presetField' => 'fl_tabs_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_section_titles',
            'placeholders' => [
                'chip' => 'How we work',
                'title' => 'Three steps, no surprises',
                'subtitle' => 'From the first call to launch',
                'description' => 'A short description introducing these tabs.',
            ],
        ],
        'tabs' => [
            'type' => 'blocks',
            'label' => 'Tabs',
            'source' => 'fl_tabs',
            'placeholder' => [
                ['label' => 'Discovery', 'headline' => 'We get to know your customers', 'text' => 'Two working sessions to learn about your customers, your goals and what already works.', 'button' => ['label' => 'See the process', 'url' => '#'], 'image' => ['picture' => 1]],
                ['label' => 'Design', 'headline' => 'We design every screen', 'text' => 'Wireframes first, then the visual design, reviewed with you at every step.', 'button' => ['label' => 'See our work', 'url' => '#'], 'image' => ['picture' => 2]],
                ['label' => 'Launch', 'headline' => 'We publish and measure', 'text' => 'The site goes live with analytics in place, and we review the first month together.', 'button' => ['label' => 'Start a project', 'url' => '#'], 'image' => ['picture' => 3]],
            ],
            'node' => 'tabs',
        ],
        'tabs.label' => [
            'type' => 'text',
            'label' => 'Tab label',
            'source' => 'label',
        ],
        'tabs.headline' => [
            'type' => 'text',
            'label' => 'Title',
            'source' => 'headline',
        ],
        'tabs.text' => [
            'type' => 'richText',
            'label' => 'Text',
            'source' => 'fl_simple_rich_text',
        ],
        'tabs.image' => [
            'type' => 'asset',
            'label' => 'Image',
            'source' => 'fl_image_video',
            'sample' => 'tabImage',
        ],
        'tabs.animation' => [
            'type' => 'animation',
            'label' => 'Animation',
            'source' => 'fl_animation',
        ],
        'tabs.button' => [
            'type' => 'link',
            'label' => 'Button',
            'source' => 'fl_link',
        ],
    ],
    'samples' => [
        'tabImage' => ['label' => 'Preview image'],
    ],
    'variants' => [
        'default' => [
            'label' => 'Tabs',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'tabs', 'label' => 'Tabs', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'tabList', 'label' => 'Tab list', 'tag' => 'div',
                                    'children' => [
                                        ['id' => 'tab', 'label' => 'Tab', 'tag' => 'button', 'profile' => 'tag:span', 'initial' => ['style' => ['cursor' => 'pointer'], 'focusRing' => 'outside']],
                                    ],
                                ],
                                [
                                    'id' => 'panels', 'label' => 'Panels', 'tag' => 'div',
                                    'children' => [
                                        [
                                            'id' => 'tabItem', 'label' => 'Tab item', 'tag' => 'div',
                                            'children' => [
                                                [
                                                    'id' => 'header', 'label' => 'Accordion header', 'tag' => 'h3', 'hidden' => true,
                                                    'children' => [
                                                        [
                                                            'id' => 'headerButton', 'label' => 'Header button', 'tag' => 'button', 'profile' => 'tag:div', 'initial' => ['style' => ['cursor' => 'pointer'], 'focusRing' => 'outside'],
                                                            'children' => [
                                                                ['id' => 'headerLabel', 'label' => 'Header text', 'tag' => 'span'],
                                                                // The chevron, drawn in currentColor; the preset turns it on its tab's Active look.
                                                                ['id' => 'headerIcon', 'label' => 'Icon', 'tag' => 'svg', 'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity', 'rotate', 'transition', 'transitionDuration', 'transitionEase', 'flexShrink'], 'initial' => ['style' => ['imageWidth' => '4', 'imageHeight' => '4', 'flexShrink' => 'shrink-0']]],
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                                [
                                                    'id' => 'panel', 'label' => 'Panel', 'tag' => 'div', 'focusable' => true, 'initial' => ['style' => ['opacity' => ['starting' => '0']], 'focusRing' => 'outside'],
                                                    'children' => [
                                                        ['use' => 'image', 'id' => 'media', 'label' => 'Image', 'sample' => 'tabImage', 'video' => true, 'animation' => true],
                                                        [
                                                            'id' => 'body', 'label' => 'Body', 'tag' => 'div',
                                                            'children' => [
                                                                ['id' => 'title', 'label' => 'Title', 'tag' => 'h3'],
                                                                ['id' => 'text', 'label' => 'Text', 'tag' => 'div', 'profile' => 'tag:p'],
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
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => [
        'previewStates' => [],
        'repeat' => ['prop' => 'tabs', 'default' => 3, 'min' => 1, 'max' => 8],
        'tabs' => true,
        // A panel fades in as its tab shows it (Appearing), with motion only.
        'states' => ['starting' => ['panel']],
    ],
];
