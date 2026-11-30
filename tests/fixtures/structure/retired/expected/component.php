<?php

// retired-list: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the
// preset editor's Structure mode, never by hand: every Apply writes it again.
return [
    'handle' => 'retired-list',
    'name' => 'Retired list',
    'category' => 'modules',
    'cpIcon' => 'cube',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'retiredList',
        'engine' => 'modules',
        'presetField' => 'retiredListPreset',
        'global' => null,
    ],
    'props' => [
        'steps' => [
            'type' => 'blocks',
            'label' => 'Steps',
            'source' => 'retiredListSteps',
            'placeholder' => [
                [
                    'stepText' => 'Step text',
                ],
                [
                    'stepText' => 'Step text',
                ],
            ],
        ],
        'steps.stepText' => [
            'type' => 'text',
            'label' => 'Step text',
            'source' => 'stepText',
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
                            'id' => 'steps',
                            'label' => 'Steps',
                            'tag' => 'div',
                            'initial' => [
                                'style' => [
                                    'containerDisplay' => 'grid',
                                    'gridCols' => [
                                        'base' => '1',
                                        'md' => '3',
                                    ],
                                    'gap' => 'lg',
                                ],
                            ],
                            'children' => [
                                [
                                    'id' => 'step',
                                    'label' => 'Step',
                                    'tag' => 'div',
                                    'profile' => 'tag:div',
                                    'item' => true,
                                    'initial' => [
                                        'style' => [
                                            'containerDisplay' => 'flex',
                                            'flexDirection' => 'column',
                                            'gap' => 'sm',
                                        ],
                                    ],
                                    'children' => [
                                        [
                                            'id' => 'stepText',
                                            'label' => 'Step text',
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
                    ],
                ],
            ],
        ],
    ],
    'editor' => [
        'previewStates' => [],
        'repeat' => [
            'prop' => 'steps',
            'default' => 2,
            'min' => 1,
            'max' => 8,
        ],
    ],
];
