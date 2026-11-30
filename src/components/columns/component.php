<?php

// Columns: an optional section heading above a grid of repeated column items (icon, h3 title,
// description, button). The shipped Feature Grid / Feature Row presets are class-only differences of one
// 'default' variant.
//
// Props: 'items' is the fl_columns Matrix, one block per column. The 'items.*' props are the fields of
// each block, with sources relative to one block (fl_column_content.<field>; P3-CONTRACTS §3.3). The
// repeated preview list is the 'items' placeholder: four columns, each with its button.
//
// Samples: the site renders each block's fl_column_content.fl_image, so the 'icon' sample stands in for it
// in the CP preview, as the sample of 'items.icon'.
//
// The heading block (chip, title, subtitle, description) is the heading fragment 'heading'
// ('heading.title', …), whose chip is a span: the site renders it so. The item's own title and
// description keep the plain ids.
return [
    'handle' => 'columns',
    'name' => 'Columns',
    'description' => 'Columns of items, each with an icon, a title, a text and a button.',
    'category' => 'modules',
    'icon' => 'columns',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'table-columns',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_columns_module',
        'engine' => 'modules',
        'presetField' => 'fl_columns_dropdown',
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
                'title' => 'Everything you need',
                'subtitle' => 'Made for the way you work',
                'description' => 'A short description introducing this set of columns.',
            ],
        ],
        'items' => [
            'type' => 'blocks',
            'label' => 'Columns',
            'source' => 'fl_columns',
            'placeholder' => [
                ['title' => 'Performance', 'description' => 'Lightning-fast results optimized for every device and connection speed.', 'button' => ['label' => 'Learn more', 'url' => '#'], 'icon' => ['glyph' => 'bolt']],
                ['title' => 'Security', 'description' => 'Enterprise-grade protection keeping your data safe at all times.', 'button' => ['label' => 'Learn more', 'url' => '#'], 'icon' => ['glyph' => 'shield']],
                ['title' => 'Scalability', 'description' => 'Grows with your business from startup to enterprise without limits.', 'button' => ['label' => 'Learn more', 'url' => '#'], 'icon' => ['glyph' => 'chart']],
                ['title' => 'Support', 'description' => '24/7 dedicated support team ready to help whenever you need it.', 'button' => ['label' => 'Learn more', 'url' => '#'], 'icon' => ['glyph' => 'chat']],
            ],
            'node' => 'item',
        ],
        'items.title' => [
            'type' => 'text',
            'label' => 'Column title',
            'source' => 'fl_column_content.fl_simpleLabel',
        ],
        'items.description' => [
            'type' => 'richText',
            'label' => 'Column description',
            'source' => 'fl_column_content.fl_simple_rich_text',
        ],
        'items.button' => [
            'type' => 'link',
            'label' => 'Column button',
            'source' => 'fl_column_content.fl_link',
        ],
        'items.icon' => [
            'type' => 'asset',
            'label' => 'Column icon',
            'source' => 'fl_column_content.fl_image',
            'sample' => 'icon',
        ],
    ],
    'samples' => [
        'icon' => ['label' => 'Icon'],
    ],
    'variants' => [
        'default' => [
            'label' => 'Columns',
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
                                    'id' => 'item', 'label' => 'Column', 'tag' => 'div',
                                    'children' => [
                                        ['use' => 'image', 'id' => 'icon', 'label' => 'Icon', 'sample' => 'icon'],
                                        ['id' => 'title', 'label' => 'Title', 'tag' => 'h3', 'initial' => ['style' => ['textColor' => 'ink']]],
                                        ['id' => 'description', 'label' => 'Description', 'tag' => 'div', 'profile' => 'tag:p'],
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
    'editor' => ['previewStates' => [], 'repeat' => ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8]],
];
