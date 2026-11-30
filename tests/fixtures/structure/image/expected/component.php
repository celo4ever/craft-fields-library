<?php

// image-block: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the
// preset editor's Structure mode, never by hand: every Apply writes it again.
return [
    'handle' => 'image-block',
    'name' => 'Image block',
    'category' => 'modules',
    'cpIcon' => 'cube',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'imageBlock',
        'engine' => 'modules',
        'presetField' => 'imageBlockPreset',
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
        'visual' => [
            'type' => 'asset',
            'label' => 'Visual',
            'source' => 'visual',
            'placeholder' => [
                'picture' => 1,
            ],
            'sample' => 'visual',
        ],
        'visualAnimation' => [
            'type' => 'animation',
            'label' => 'Visual animation',
            'source' => 'visualAnimation',
        ],
    ],
    'samples' => [
        'visual' => [
            'label' => 'Visual',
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
                            'use' => 'image',
                            'id' => 'visual',
                            'label' => 'Visual',
                            'sample' => 'visual',
                            'video' => true,
                            'animation' => true,
                            'initial' => [
                                'style' => [
                                    'imageWidth' => 'full',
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
