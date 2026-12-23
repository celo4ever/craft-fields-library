<?php

// Border domain: radius, width, style, color and shadow. Source format: docs/specs/P1-CONTRACTS.md §1.
// Hover border color is the 'hover' state of borderColor, not a group of its own. borderColor's
// neutral-400/30 is decision R1.
//
// The width is a box-model domain, as padding is (docs/figma/J8-STYLES.md S4): borderWidth sets every side,
// and six groups set one axis or one side, which CSS lets beat it. That is owner decision R3's per-side width
// that coexists with borderWidth (docs/internal/records/P1-RESIDUE-DECISIONS.md), which the 1 px borderSide group drew
// until 2.5.0 (BorderSidesUpgrade). Every width group takes none, thin, medium and thick and an exact length,
// since a Figma stroke may be any width (Ilumnia's 3 px outlines).
//
// The radius is a box-model domain (docs/specs/P7-EDITOR-UX.md): borderRadius rounds every corner and the
// four corner groups override one corner each, edited together by the editor's corner widget. Every radius
// group also takes an exact pixel radius (docs/figma/I3B-EXACT-VALUES.md). The shadow renders in the Effects
// section and takes a hover value. Every group here is responsive (J4b): a Figma version may draw its own
// border, radius or shadow, and a hover value can then be set per breakpoint (md:hover). Its exact values are
// shadows (the custom kind 'shadow'), a Figma drop or inner shadow translated as Figma draws it.
//
// The outline is a stroke that takes no room: CSS draws it over the box's content, outlineInset pulling it inside
// the box by a length. A Figma frame's stroke is one, inside by its width, where the padding is narrower than the
// stroke: Figma draws it over the children, while a border would move them in by its width (docs/figma/CONTRACTS.md
// §4, Stroke → border).
//
// A focus ring shows at once, at its full size and in its colour (the motion standard): the outline's width and offset
// change at once in every state, as a border's width does, and its colour fades only between two looks of a state the
// keyboard focus does not set (Registry::FOCUS_STATES). Set only under the focus, it would fade from the text colour.

$radius = static fn (string $utility): array => [
    ['value' => 'none', 'class' => "{$utility}-none"],
    ['@tokens' => 'radius', 'class' => "{$utility}-[var(--fl-radius-{token})]"],
    // A Brand radius of the same name takes the fixed one's place (owner, 2026-11-21): a design's scale names its own.
    ['value' => 'xl',   'class' => "{$utility}-xl", 'yields' => 'radius'],
    ['value' => '2xl',  'class' => "{$utility}-2xl", 'yields' => 'radius'],
    ['value' => '3xl',  'class' => "{$utility}-3xl", 'yields' => 'radius'],
    ['value' => 'full', 'class' => "{$utility}-full"],
    // The parent's own radius: a video clips its picture at the corners of the box that holds it.
    ['value' => 'inherit', 'class' => "{$utility}-[inherit]"],
];

$corner = static fn (string $label, string $utility, string $slot): array => [
    'label'       => $label,
    'section'     => 'border',
    'widget'      => 'boxModel',
    'responsive'  => true,
    'ranges'      => false,
    'states'      => [],
    'appearance'  => true,
    'universal'   => false,
    'boxModel'    => ['domain' => 'radius', 'slot' => $slot],
    'match'       => '^' . $utility . '(?:-(?:none|xs|sm|md|lg|xl|2xl|3xl|4xl|full|\\[[^\\]]+\\]))?$',
    'visibleWhen' => null,
    'aliases'     => [],
    'animates'    => null,
    'animatesIn'  => null,
    'custom'      => ['kind' => 'length', 'class' => "{$utility}-[{v}]"],
    'values'      => $radius($utility),
];

$width = static fn (string $label, string $utility, string $slot): array => [
    'label'       => $label,
    'section'     => 'border',
    'widget'      => 'boxModel',
    'responsive'  => true,
    'ranges'      => false,
    'states'      => ['first', 'last', 'even', 'inEven'],
    'appearance'  => true,
    'universal'   => false,
    'boxModel'    => ['domain' => 'border', 'slot' => $slot],
    'match'       => '^' . $utility . '(?:-(?:0|2|4|8|\\[(?:length:[^\\]]+|\\d+(?:\\.\\d+)?(?:px|rem|em))\\]))?$',
    'visibleWhen' => null,
    'aliases'     => [],
    'animates'    => null,
    'animatesIn'  => null,
    'custom'      => ['kind' => 'length', 'class' => "{$utility}-[{v}]"],
    'values'      => [
        ['value' => 'none',   'class' => "{$utility}-0"],
        ['value' => 'thin',   'class' => $utility],
        ['value' => 'medium', 'class' => "{$utility}-2"],
        ['value' => 'thick',  'class' => "{$utility}-4"],
    ],
];

$outlineColorStates = ['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'optionFocus', 'mediaFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current'];
// A box shadow under the focus is a ring's band (Registry::MEDIA_RING), so it shows at once there as the outline does.
$boxShadowStates = ['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'mediaFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'currentSlide', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current'];

return [
    'borderRadius' => [
        'label'       => 'Radius',
        'section'     => 'border',
        'widget'      => 'boxModel',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => ['domain' => 'radius', 'slot' => 'all'],
        'match'       => '^rounded(?:-(?:none|xs|sm|md|lg|xl|2xl|3xl|4xl|full|\[[^\]]+\]))?$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => ['kind' => 'length', 'class' => 'rounded-[{v}]'],
        'values'      => $radius('rounded'),
    ],
    'borderRadiusTopLeft'     => $corner('Top left radius', 'rounded-tl', 'tl'),
    'borderRadiusTopRight'    => $corner('Top right radius', 'rounded-tr', 'tr'),
    'borderRadiusBottomRight' => $corner('Bottom right radius', 'rounded-br', 'br'),
    'borderRadiusBottomLeft'  => $corner('Bottom left radius', 'rounded-bl', 'bl'),
    'borderWidth'       => $width('Border width', 'border', 'all'),
    'borderWidthY'      => $width('Vertical border width', 'border-y', 'y'),
    'borderWidthX'      => $width('Horizontal border width', 'border-x', 'x'),
    'borderWidthTop'    => $width('Top border width', 'border-t', 'top'),
    'borderWidthRight'  => $width('Right border width', 'border-r', 'right'),
    'borderWidthBottom' => $width('Bottom border width', 'border-b', 'bottom'),
    'borderWidthLeft'   => $width('Left border width', 'border-l', 'left'),
    'borderStyle' => [
        'label'       => 'Border style',
        'section'     => 'border',
        'widget'      => 'segmented',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^border-(?:solid|dashed|dotted|double|hidden|none)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'solid',  'class' => 'border-solid'],
            ['value' => 'dashed', 'class' => 'border-dashed'],
            ['value' => 'dotted', 'class' => 'border-dotted'],
            ['value' => 'double', 'class' => 'border-double'],
        ],
    ],
    'borderColor' => [
        'label'       => 'Border color',
        'section'     => 'border',
        'widget'      => 'colorDots',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => ['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'currentSlide', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current'],
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^border-(?:inherit|current|transparent|black|white|[a-z]+-(?:50|[1-9]00|950)|\[(?:color:[^\]]+|var\(--[\w-]+\)|#[0-9a-fA-F]{3,8}|(?:rgba?|hsla?|oklch|oklab)\([^\]]*\))\])(?:\/(?:\d{1,3}|\[[^\]]+\]))?$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => ['border-color'],
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            // White and black are keywords beside the Brand's colours: a Figma file's white and black are them
            // (brand\FoundationsMerge).
            ['value' => 'white', 'class' => 'border-white'],
            ['value' => 'black', 'class' => 'border-black'],
            ['@tokens' => 'textColors', 'class' => 'border-[var(--fl-{token})]'],
            ['@tokens' => 'namedColors', 'class' => 'border-[var(--fl-c-{token})]'],
            ['value' => 'transparent', 'class' => 'border-transparent'],
            ['value' => 'neutral-400/30', 'class' => 'border-[var(--fl-neutral-400)]/30'],
        ],
    ],
    'outlineWidth' => [
        'label'       => 'Outline width',
        'section'     => 'border',
        'widget'      => 'pills',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => ['focus', 'fieldFocus', 'optionFocus', 'mediaFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed'],
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^outline(?:-(?:0|1|2|4|8|\\[(?:length:[^\\]]+|\\d+(?:\\.\\d+)?(?:px|rem|em))\\]))?$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => [],
        'animatesIn'  => null,
        'custom'      => ['kind' => 'length', 'class' => 'outline-[{v}]'],
        'values'      => [
            ['value' => 'none',   'class' => 'outline-0'],
            ['value' => 'thin',   'class' => 'outline-1'],
            ['value' => 'medium', 'class' => 'outline-2'],
            ['value' => 'thick',  'class' => 'outline-4'],
        ],
    ],
    'outlineInset' => [
        'label'       => 'Outline offset',
        'section'     => 'border',
        'widget'      => 'pills',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => ['focus', 'fieldFocus', 'optionFocus', 'mediaFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed'],
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^-?outline-offset-(?:0|1|2|4|8|\\[[^\\]]+\\])$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => [],
        'animatesIn'  => null,
        'custom'      => ['kind' => 'length', 'class' => '-outline-offset-[{v}]'],
        'values'      => [
            ['value' => 'none',   'class' => 'outline-offset-0'],
            ['value' => 'thin',   'class' => '-outline-offset-1'],
            ['value' => 'medium', 'class' => '-outline-offset-2'],
            ['value' => 'thick',  'class' => '-outline-offset-4'],
            // Outside the box, the gap a focus ring keeps from the element it rings.
            ['value' => 'out-thin',   'class' => 'outline-offset-1'],
            ['value' => 'out-medium', 'class' => 'outline-offset-2'],
            ['value' => 'out-thick',  'class' => 'outline-offset-4'],
        ],
    ],
    'outlineColor' => [
        'label'       => 'Outline color',
        'section'     => 'border',
        'widget'      => 'colorDots',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => $outlineColorStates,
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^outline-(?:inherit|current|transparent|black|white|[a-z]+-(?:50|[1-9]00|950)|\\[(?:color:[^\\]]+|var\\(--[\\w-]+\\)|#[0-9a-fA-F]{3,8}|(?:rgba?|hsla?|oklch|oklab)\\([^\\]]*\\))\\])(?:\\/(?:\\d{1,3}|\\[[^\\]]+\\]))?$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => ['outline-color'],
        'animatesIn'  => array_values(array_diff($outlineColorStates, \celo4ever\fieldslibrary\controls\Registry::FOCUS_STATES)),
        'custom'      => null,
        'values'      => [
            ['value' => 'white', 'class' => 'outline-white'],
            ['value' => 'black', 'class' => 'outline-black'],
            ['@tokens' => 'textColors', 'class' => 'outline-[var(--fl-{token})]'],
            ['@tokens' => 'namedColors', 'class' => 'outline-[var(--fl-c-{token})]'],
            ['value' => 'transparent', 'class' => 'outline-transparent'],
        ],
    ],
    // A Figma stroke on some sides or under a pixel, drawn inside the box and taking no room (P14): one width per
    // side and one colour, an exact value of the kind 'stroke'. Tailwind composes its inset shadow over the node's
    // own shadow, so the two never replace each other.
    'stroke' => [
        'label'       => 'Stroke',
        'section'     => 'border',
        'widget'      => 'stroke',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => ['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current'],
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^inset-shadow-(?:none|\\[[^\\]]+\\])$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => ['box-shadow'],
        'animatesIn'  => null,
        'custom'      => ['kind' => 'stroke', 'class' => 'inset-shadow-[{v}]'],
        'values'      => [
            ['value' => 'none', 'class' => 'inset-shadow-none'],
        ],
    ],
    'boxShadow' => [
        'label'       => 'Shadow',
        'section'     => 'effects',
        'widget'      => 'pills',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => $boxShadowStates,
        'appearance'  => false,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^shadow(?:-(?:2xs|xs|sm|md|lg|xl|2xl|inner|none|\[[^\]]+\]))?$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => ['box-shadow'],
        'animatesIn'  => array_values(array_diff($boxShadowStates, \celo4ever\fieldslibrary\controls\Registry::FOCUS_STATES)),
        'custom'      => ['kind' => 'shadow', 'class' => 'shadow-[{v}]'],
        'values'      => [
            ['value' => 'none', 'class' => 'shadow-none'],
            ['value' => 'sm',   'class' => 'shadow-sm'],
            ['value' => 'md',   'class' => 'shadow-md'],
            ['value' => 'lg',   'class' => 'shadow-lg'],
            ['value' => 'xl',    'class' => 'shadow-xl'],
            ['value' => '2xl',   'class' => 'shadow-2xl'],
            ['value' => 'inner', 'class' => 'shadow-inner'],
        ],
    ],
    'outlineStyle' => [
        'label'       => 'Outline style',
        'section'     => 'border',
        'widget'      => 'segmented',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => ['focus', 'fieldFocus', 'optionFocus', 'mediaFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed'],
        'appearance'  => false,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^outline-(?:none|hidden|solid|dashed|dotted|double)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => [],
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'solid', 'class' => 'outline-solid'],
            ['value' => 'dashed', 'class' => 'outline-dashed'],
            ['value' => 'dotted', 'class' => 'outline-dotted'],
            ['value' => 'hidden', 'class' => 'outline-hidden'],
            ['value' => 'none', 'class' => 'outline-none'],
        ],
    ],
    'borderCollapse' => [
        'label'       => 'Table borders',
        'section'     => 'layout',
        'widget'      => 'segmented',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => false,
        'universal'   => true,
        'boxModel'    => null,
        'match'       => '^border-(?:collapse|separate)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'collapse', 'class' => 'border-collapse'],
            ['value' => 'separate', 'class' => 'border-separate'],
        ],
    ],
    'tableLayout' => [
        'label'       => 'Table layout',
        'section'     => 'layout',
        'widget'      => 'segmented',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => false,
        'universal'   => true,
        'boxModel'    => null,
        'match'       => '^table-(?:auto|fixed)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'auto', 'class' => 'table-auto'],
            ['value' => 'fixed', 'class' => 'table-fixed'],
        ],
    ],
];
