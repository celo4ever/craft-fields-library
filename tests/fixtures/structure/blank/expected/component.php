<?php

// blank-canvas: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the
// preset editor's Structure mode, never by hand: every Apply writes it again.
return [
    'handle' => 'blank-canvas',
    'name' => 'Blank canvas',
    'category' => 'modules',
    'cpIcon' => 'cube',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'blankCanvas',
        'engine' => 'modules',
        'presetField' => 'blankCanvasPreset',
        'global' => null,
    ],
    'props' => [],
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
                    'children' => [],
                ],
            ],
        ],
    ],
    'editor' => [
        'previewStates' => [],
        'repeat' => null,
    ],
];
