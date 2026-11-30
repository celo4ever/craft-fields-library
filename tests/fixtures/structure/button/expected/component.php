<?php

// button-block: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the
// preset editor's Structure mode, never by hand: every Apply writes it again.
return [
    'handle' => 'button-block',
    'name' => 'Button block',
    'category' => 'modules',
    'cpIcon' => 'cube',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'buttonBlock',
        'engine' => 'modules',
        'presetField' => 'buttonBlockPreset',
        'global' => null,
    ],
    'props' => [
        'intro' => [
            'type' => 'text',
            'label' => 'Intro',
            'source' => 'intro',
            'placeholder' => 'Intro',
        ],
        'cta' => [
            'use' => 'button',
            'source' => 'cta',
            'label' => 'Call to action',
            'placeholder' => [
                'label' => 'Call to action',
                'url' => '#',
            ],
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
                            'use' => 'button',
                            'id' => 'cta',
                            'label' => 'Call to action',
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
