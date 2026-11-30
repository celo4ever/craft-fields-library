<?php

// Countdown (docs/specs/COUNTDOWN.md): an optional section heading above the days, hours, minutes and seconds left until
// the block's «Ends at», a pause control (WCAG 2.2.2, the marqueeControl fragment, resources/runtime/HOOKS.md §16), the
// block's message once it has ended and a button. The server draws the time left at render time and marks a countdown
// already ended; the runtime counts down every second and marks it ended at zero (data-fl-ended), which its Ended look
// and its children's Inside an ended countdown look style.
//
// One variant: boxes, a row or a band are the presets' layout. Each unit is a node of its own, so a preset may hide the
// seconds; the runtime updates the units that show.
return [
    'handle' => 'countdown',
    'name' => 'Countdown',
    'description' => 'The days, hours, minutes and seconds left until a moment, with a pause control, and a message once it has ended.',
    'category' => 'modules',
    'icon' => 'countdown',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'hourglass-half',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_countdown_module',
        'engine' => 'modules',
        'presetField' => 'fl_countdown_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_section_titles',
            'placeholders' => [
                'chip' => 'Winter sale',
                'title' => 'Thirty per cent off, for three days',
                'subtitle' => 'Every plan, paid monthly or yearly',
                'description' => 'A short description introducing this countdown.',
            ],
        ],
        // The moment it reaches zero; the preview counts down to a time from now.
        'ends' => [
            'type' => 'date',
            'label' => 'Ends at',
            'source' => 'fl_date_time',
            'placeholder' => '+3 days 7 hours 25 minutes',
            'node' => 'section',
        ],
        'endedText' => [
            'type' => 'text',
            'label' => 'Message when it ends',
            'source' => 'endedText',
            'placeholder' => 'The sale has ended. Thank you for coming.',
            'node' => 'message',
        ],
        'button' => [
            'type' => 'link',
            'label' => 'Button',
            'source' => 'fl_link',
            'placeholder' => ['label' => 'See the plans', 'url' => '#'],
            'node' => 'button',
        ],
    ],
    'variants' => [
        'default' => [
            'label' => 'Countdown',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            // The units and their pause control.
                            'id' => 'clock', 'label' => 'Clock', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'units', 'label' => 'Units', 'tag' => 'div',
                                    'children' => [
                                        ['id' => 'daysUnit', 'label' => 'Days', 'tag' => 'div', 'children' => [
                                            ['id' => 'daysValue', 'label' => 'Days number', 'tag' => 'span'],
                                            ['id' => 'daysLabel', 'label' => 'Days label', 'tag' => 'span'],
                                        ]],
                                        ['id' => 'hoursUnit', 'label' => 'Hours', 'tag' => 'div', 'children' => [
                                            ['id' => 'hoursValue', 'label' => 'Hours number', 'tag' => 'span'],
                                            ['id' => 'hoursLabel', 'label' => 'Hours label', 'tag' => 'span'],
                                        ]],
                                        ['id' => 'minutesUnit', 'label' => 'Minutes', 'tag' => 'div', 'children' => [
                                            ['id' => 'minutesValue', 'label' => 'Minutes number', 'tag' => 'span'],
                                            ['id' => 'minutesLabel', 'label' => 'Minutes label', 'tag' => 'span'],
                                        ]],
                                        ['id' => 'secondsUnit', 'label' => 'Seconds', 'tag' => 'div', 'children' => [
                                            ['id' => 'secondsValue', 'label' => 'Seconds number', 'tag' => 'span'],
                                            ['id' => 'secondsLabel', 'label' => 'Seconds label', 'tag' => 'span'],
                                        ]],
                                    ],
                                ],
                                ['use' => 'marqueeControl', 'id' => 'countdown', 'place' => ['position' => 'relative']],
                            ],
                        ],
                        ['id' => 'message', 'label' => 'Message', 'tag' => 'p'],
                        ['use' => 'button', 'id' => 'button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']]],
                    ],
                ],
            ],
        ],
    ],
    'editor' => [
        'previewStates' => [],
        'repeat' => null,
        // The countdown's Ended look, and its children's (data-fl-ended, HOOKS.md §16).
        'states' => ['ended' => ['section'], 'inEnded' => ['heading', 'clock', 'units', 'message', 'button']],
    ],
];
