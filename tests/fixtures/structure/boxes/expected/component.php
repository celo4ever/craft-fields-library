<?php

// nested-boxes: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the
// preset editor's Structure mode, never by hand: every Apply writes it again.
return [
    'handle' => 'nested-boxes',
    'name' => 'Nested boxes',
    'category' => 'sections',
    'cpIcon' => 'layer-group',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'nestedBoxes',
        'engine' => 'sections',
        'presetField' => 'nestedBoxesPreset',
        'global' => null,
    ],
    'props' => [
        'kicker' => [
            'type' => 'text',
            'label' => 'Kicker',
            'source' => 'kicker',
            'placeholder' => 'Kicker',
        ],
        'copy' => [
            'type' => 'text',
            'label' => 'Copy',
            'source' => 'copy',
            'placeholder' => 'Copy',
        ],
    ],
    'variants' => [
        'default' => [
            'label' => 'Default',
            'nodes' => [
                [
                    'id' => 'root',
                    'label' => 'Section',
                    'tag' => 'section',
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
                            'id' => 'top',
                            'label' => 'Top',
                            'tag' => 'header',
                            'profile' => 'tag:div',
                            'initial' => [
                                'style' => [
                                    'containerDisplay' => 'flex',
                                    'flexDirection' => 'column',
                                    'gap' => 'md',
                                ],
                            ],
                            'children' => [
                                [
                                    'id' => 'kicker',
                                    'label' => 'Kicker',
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
                        [
                            'id' => 'middle',
                            'label' => 'Middle',
                            'tag' => 'article',
                            'profile' => 'tag:div',
                            'initial' => [
                                'style' => [
                                    'containerDisplay' => 'flex',
                                    'flexDirection' => 'column',
                                    'gap' => 'md',
                                ],
                            ],
                            'children' => [
                                [
                                    'id' => 'inner',
                                    'label' => 'Inner',
                                    'tag' => 'div',
                                    'profile' => 'tag:div',
                                    'initial' => [
                                        'style' => [
                                            'containerDisplay' => 'flex',
                                            'flexDirection' => 'column',
                                            'gap' => 'md',
                                        ],
                                    ],
                                    'children' => [
                                        [
                                            'id' => 'copy',
                                            'label' => 'Copy',
                                            'tag' => 'p',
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
                        [
                            'id' => 'bottom',
                            'label' => 'Bottom',
                            'tag' => 'footer',
                            'profile' => 'tag:div',
                            'initial' => [
                                'style' => [
                                    'containerDisplay' => 'flex',
                                    'flexDirection' => 'column',
                                    'gap' => 'md',
                                ],
                            ],
                            'children' => [],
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
