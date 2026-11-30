<?php

// two-titles: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the
// preset editor's Structure mode, never by hand: every Apply writes it again.
return [
    'handle' => 'two-titles',
    'name' => 'Two titles',
    'category' => 'modules',
    'cpIcon' => 'cube',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'twoTitles',
        'engine' => 'modules',
        'presetField' => 'twoTitlesPreset',
        'global' => null,
    ],
    'heading' => 'headline',
    'props' => [
        'headline' => [
            'type' => 'richText',
            'label' => 'Title',
            'source' => 'headline',
            'placeholder' => 'Title',
        ],
        'subhead' => [
            'type' => 'richText',
            'label' => 'Subtitle',
            'source' => 'subhead',
            'placeholder' => 'Subtitle',
        ],
    ],
    'variants' => [
        'default' => [
            'label' => 'Default',
            'nodes' => [
                [
                    'id' => 'root',
                    'label' => 'Section',
                    'tag' => 'div',
                    'profile' => 'tag:div',
                    'initial' => [
                        'style' => [
                            'containerDisplay' => 'flex',
                            'flexDirection' => 'column',
                            'gap' => 'lg',
                            'paddingX' => 'section',
                            'maxWidth' => 'section',
                            'centerX' => 'auto',
                        ],
                    ],
                    'children' => [
                        [
                            'id' => 'headline',
                            'label' => 'Title',
                            'tag' => 'h1',
                            'initial' => [
                                'style' => [
                                    'textStyle' => 'h2',
                                    'textColor' => 'ink',
                                ],
                            ],
                        ],
                        [
                            'id' => 'subhead',
                            'label' => 'Subtitle',
                            'tag' => 'h3',
                            'initial' => [
                                'style' => [
                                    'textStyle' => 'h2',
                                    'textColor' => 'ink',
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
        'repeat' => null,
    ],
];
