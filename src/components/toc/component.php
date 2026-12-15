<?php

// Table of contents (docs/specs/TOC.md): the Sections of the page that have an Anchor, in their order, each a link to it
// labelled with its title; the link to the section in view is marked aria-current="true" by the runtime
// (resources/runtime/HOOKS.md §17), which its Current look styles. The 'sections' resolver reads the page the block
// sits on (render\resolvers\SectionsResolver); the preview shows four placeholder Sections.
//
// One variant: a framed list, a row of pills or a numbered list are the presets' layout. A Bar kept in view under the
// header is a Section on the Sticky bar preset holding it, since a module sticks only within its own Section.
return [
    'handle' => 'toc',
    'name' => 'Table of contents',
    'description' => 'Links to the page\'s Sections that have an anchor, the one in view marked as the page scrolls.',
    'category' => 'modules',
    'icon' => 'toc',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'list-ol',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_toc_module',
        'engine' => 'modules',
        'presetField' => 'fl_toc_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_section_titles',
            'placeholders' => [
                'chip' => 'Contents',
                'title' => 'On this page',
                'subtitle' => 'Jump to any part of the page',
                'description' => 'A short description introducing this table of contents.',
            ],
        ],
        'sections' => [
            'type' => 'entries',
            'label' => 'Sections',
            'resolver' => 'sections',
            'placeholder' => [
                ['anchor' => 'overview', 'label' => 'Overview'],
                ['anchor' => 'features', 'label' => 'Features'],
                ['anchor' => 'pricing', 'label' => 'Pricing'],
                ['anchor' => 'questions', 'label' => 'Questions'],
            ],
            // The whole block renders only when the page has an anchored Section.
            'node' => 'section',
        ],
        'sections.anchor' => [
            'type' => 'text',
            'label' => 'Anchor',
            'source' => 'fl_anchor',
        ],
        // The Section heading's title, as its own heading reads it (section's 'heading.title').
        'sections.label' => [
            'type' => 'richText',
            'label' => 'Title',
            'source' => 'fl_section_titles.fl_title_field.fl_inline_text',
        ],
    ],
    'variants' => [
        'default' => [
            'label' => 'Table of contents',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'nav', 'label' => 'Navigation', 'tag' => 'nav', 'profile' => 'tag:div',
                            'children' => [
                                [
                                    'id' => 'list', 'label' => 'List', 'tag' => 'ol', 'profile' => 'tag:div',
                                    'children' => [
                                        [
                                            'id' => 'item', 'label' => 'Item', 'tag' => 'li', 'profile' => 'tag:div', 'item' => true,
                                            'children' => [
                                                // A text link with a box of its own (padding, a rule, a pill's
                                                // background), so it takes an inline text's groups.
                                                ['id' => 'link', 'label' => 'Link', 'tag' => 'a', 'profile' => 'tag:span', 'initial' => ['focusRing' => 'outside']],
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
        'repeat' => ['prop' => 'sections', 'default' => 4, 'min' => 1, 'max' => 12],
        // The link to the section in view (aria-current, HOOKS.md §17).
        'states' => ['current' => ['link']],
    ],
];
