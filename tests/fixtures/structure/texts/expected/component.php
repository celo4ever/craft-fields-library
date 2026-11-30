<?php

// text-kinds: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the
// preset editor's Structure mode, never by hand: every Apply writes it again.
return [
    'handle' => 'text-kinds',
    'name' => 'Text kinds',
    'category' => 'modules',
    'cpIcon' => 'cube',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'textKinds',
        'engine' => 'modules',
        'presetField' => 'textKindsPreset',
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
        'intro' => [
            'type' => 'text',
            'label' => 'Intro',
            'source' => 'intro',
            'placeholder' => 'Intro',
        ],
        'summary' => [
            'type' => 'text',
            'label' => 'Summary',
            'source' => 'summary',
            'placeholder' => 'Summary',
        ],
        'body' => [
            'type' => 'richText',
            'label' => 'Body',
            'source' => 'body',
            'placeholder' => 'Body',
        ],
        'note' => [
            'type' => 'richText',
            'label' => 'Note',
            'source' => 'note',
            'placeholder' => 'Note',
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
                            'tag' => 'h2',
                            'initial' => [
                                'style' => [
                                    'textStyle' => 'h2',
                                    'textColor' => 'ink',
                                ],
                            ],
                        ],
                        [
                            'id' => 'intro',
                            'label' => 'Intro',
                            'tag' => 'p',
                            'initial' => [
                                'style' => [
                                    'textStyle' => 'body-md',
                                    'textColor' => 'ink-body',
                                ],
                            ],
                        ],
                        [
                            'id' => 'summary',
                            'label' => 'Summary',
                            'tag' => 'p',
                            'initial' => [
                                'style' => [
                                    'textStyle' => 'body-md',
                                    'textColor' => 'ink-body',
                                ],
                            ],
                        ],
                        [
                            'id' => 'body',
                            'label' => 'Body',
                            'tag' => 'div',
                            'initial' => [
                                'style' => [
                                    'textStyle' => 'body-md',
                                    'textColor' => 'ink-body',
                                ],
                            ],
                        ],
                        [
                            'id' => 'note',
                            'label' => 'Note',
                            'tag' => 'span',
                            'initial' => [
                                'style' => [
                                    'textStyle' => 'body-md',
                                    'textColor' => 'ink-body',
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
