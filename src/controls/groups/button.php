<?php

// Button domain: width and content alignment. Source format: docs/specs/P1-CONTRACTS.md §1. A button's variant and size
// were bundles of colours, borders and paddings until 2.19.0; they are those groups' values now (BundlesUpgrade), and
// the editor's quick picks. buttonWidth and contentAlign are not appearance groups: they survive a library style ref. iconGap is the space between a button's or link's label and
// the icon its style adds (the label fragment reads it as --fl-icon-gap, 0.5em without one); its exact value is a
// Figma button's gap between its label and its icon.

return [
    'buttonWidth' => [
        'label'       => 'Button width',
        'section'     => 'button',
        'widget'      => 'segmented',
        'responsive'  => false,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => false,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^w-(?:fit|full)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'auto', 'class' => 'w-fit'],
            ['value' => 'full', 'class' => 'w-full'],
        ],
    ],
    'contentAlign' => [
        'label'       => 'Content align',
        'section'     => 'button',
        'widget'      => 'alignButtons',
        'responsive'  => false,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => false,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^justify-(?:start|center|end|between)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'start',  'class' => 'justify-start'],
            ['value' => 'center', 'class' => 'justify-center'],
            ['value' => 'end',    'class' => 'justify-end'],
            ['value' => 'between', 'class' => 'justify-between'],
        ],
    ],
];
