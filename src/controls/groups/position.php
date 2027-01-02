<?php

// Position domain (P15, docs/specs/P15-EVERY-VALUE.md): how an element is placed — its position scheme, its insets and
// whether it starts a stacking context. Every node takes them (universal), since any element may be laid over
// another; a template places nothing itself.
//
// The insets are a box-model domain (inset: all sides, the two axes and each side), read and edited as one widget like
// padding. Their values are Tailwind's: the spacing scale, the Brand's spacing tokens, auto, full and the fractions,
// half and full the other way, and an exact inset either way in px or in % of the containing block (place), which a
// Figma constraint gives.

// Pre:  $label names the group, $slot its box-model slot, $prefix its Tailwind utility ('top', 'inset-x')
// Post: returns the inset group of that slot
$inset = static fn (string $label, string $slot, string $prefix): array => [
    'label'       => $label,
    'section'     => 'position',
    'widget'      => 'boxModel',
    'responsive'  => true,
    'ranges'      => false,
    'states'      => ['even', 'inEven'],
    'appearance'  => false,
    'universal'   => true,
    'boxModel'    => ['domain' => 'inset', 'slot' => $slot],
    'match'       => '^-?' . $prefix . '-(?:\d+(?:\.\d+)?|px|auto|full|\d+\/\d+|\[[^\]]+\])$',
    'visibleWhen' => null,
    'aliases'     => [],
    'animates'    => null,
    'animatesIn'  => null,
    'custom'      => ['kind' => 'place', 'class' => $prefix . '-[{v}]'],
    'values'      => [
        ['value' => 'auto', 'class' => "{$prefix}-auto"],
        ['value' => 'full', 'class' => "{$prefix}-full"],
        ['value' => '1/2', 'class' => "{$prefix}-1/2"],
        ['value' => '1/3', 'class' => "{$prefix}-1/3"],
        ['value' => '2/3', 'class' => "{$prefix}-2/3"],
        ['value' => '1/4', 'class' => "{$prefix}-1/4"],
        ['value' => '3/4', 'class' => "{$prefix}-3/4"],
        ['value' => '1/5', 'class' => "{$prefix}-1/5"],
        ['value' => '2/5', 'class' => "{$prefix}-2/5"],
        ['value' => '3/5', 'class' => "{$prefix}-3/5"],
        ['value' => '4/5', 'class' => "{$prefix}-4/5"],
        ['value' => '-1/2', 'class' => "-{$prefix}-1/2"],
        ['value' => '-full', 'class' => "-{$prefix}-full"],
        ['@tokens' => 'spacing', 'class' => $prefix . '-[var(--fl-spacing-{token})]'],
        ['@scale' => 'tailwind-spacing', 'class' => $prefix . '-{n}'],
    ],
];

return [
    'position' => [
        'label'       => 'Position',
        'section'     => 'position',
        'widget'      => 'segmented',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => false,
        'universal'   => true,
        'boxModel'    => null,
        'match'       => '^(?:static|relative|absolute|fixed|sticky)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'static', 'class' => 'static'],
            ['value' => 'relative', 'class' => 'relative'],
            ['value' => 'absolute', 'class' => 'absolute'],
            ['value' => 'fixed', 'class' => 'fixed'],
            ['value' => 'sticky', 'class' => 'sticky'],
        ],
    ],
    'insetAll' => $inset('Inset', 'all', 'inset'),
    'insetY' => $inset('Vertical inset', 'y', 'inset-y'),
    'insetX' => $inset('Horizontal inset', 'x', 'inset-x'),
    // Below the header: the sticky header's height, which the nav runtime keeps (--fl-header-offset, 0 while it hides),
    // so a sticky element stops under the header instead of behind it (docs/specs/STICKY.md).
    'top' => (static function (array $group): array {
        $group['values'][] = ['value' => 'header', 'class' => 'top-[var(--fl-header-offset,0px)]'];

        return $group;
    })($inset('Top', 'top', 'top')),
    'right' => $inset('Right', 'right', 'right'),
    'bottom' => $inset('Bottom', 'bottom', 'bottom'),
    'left' => $inset('Left', 'left', 'left'),
    'zIndex' => [
        'label'       => 'Stack order',
        'section'     => 'position',
        'widget'      => 'pills',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => ['focus'],
        'appearance'  => false,
        'universal'   => true,
        'boxModel'    => null,
        'match'       => '^-?z-(?:\d+|auto|\[[^\]]+\])$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => [],
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => '-10', 'class' => '-z-10'],
            ['value' => '0',  'class' => 'z-0'],
            ['value' => '5',  'class' => 'z-[5]'],
            ['value' => '10', 'class' => 'z-10'],
            ['value' => '20', 'class' => 'z-20'],
            ['value' => '30', 'class' => 'z-30'],
            ['value' => '40', 'class' => 'z-40'],
            ['value' => '50', 'class' => 'z-50'],
            ['value' => 'auto', 'class' => 'z-auto'],
        ],
    ],
    // A stacking context of its own, so a layer drawn behind (a negative z-index) stays inside the element.
    'isolation' => [
        'label'       => 'Isolation',
        'section'     => 'position',
        'widget'      => 'segmented',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => false,
        'universal'   => true,
        'boxModel'    => null,
        'match'       => '^(?:isolate|isolation-auto)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'isolate', 'class' => 'isolate'],
            ['value' => 'auto', 'class' => 'isolation-auto'],
        ],
    ],
];
