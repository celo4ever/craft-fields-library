<?php

// pricing-cards: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the
// preset editor's Structure mode, never by hand: every Apply writes it again.
return [
    'handle' => 'pricing-cards',
    'name' => 'Pricing cards',
    'category' => 'modules',
    'cpIcon' => 'cube',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'pricingCards',
        'engine' => 'modules',
        'presetField' => 'pricingCardsPreset',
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
        'plans' => [
            'type' => 'blocks',
            'label' => 'Plans',
            'source' => 'pricingCardsPlans',
            'placeholder' => [
                [
                    'planName' => 'Plan name',
                    'planButton' => [
                        'label' => 'Button',
                        'url' => '#',
                    ],
                ],
                [
                    'planName' => 'Plan name',
                    'planButton' => [
                        'label' => 'Button',
                        'url' => '#',
                    ],
                ],
                [
                    'planName' => 'Plan name',
                    'planButton' => [
                        'label' => 'Button',
                        'url' => '#',
                    ],
                ],
            ],
        ],
        'plans.planName' => [
            'type' => 'text',
            'label' => 'Plan name',
            'source' => 'planName',
        ],
        'plans.planButton' => [
            'use' => 'button',
            'source' => 'planButton',
            'label' => 'Button',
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
                            'id' => 'plans',
                            'label' => 'Plans',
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
                                    'id' => 'plan',
                                    'label' => 'Plan',
                                    'tag' => 'article',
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
                                            'id' => 'planName',
                                            'label' => 'Plan name',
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
                                            'id' => 'planButton',
                                            'label' => 'Button',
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
            'prop' => 'plans',
            'default' => 3,
            'min' => 1,
            'max' => 8,
        ],
    ],
];
