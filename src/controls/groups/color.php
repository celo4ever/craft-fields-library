<?php

// Color domain: background fill. Source format: docs/specs/P1-CONTRACTS.md §1.
// Hover background is the 'hover' state of bgColor, not a group of its own. Values after
// gradient-neutral are owner decision R1 (docs/internal/records/P1-RESIDUE-DECISIONS.md): fills the shipped presets
// use, including the hero-carousel bottom-up image overlay. The fill is responsive (J4b): a Figma version may
// paint its own. Its exact values are gradients (the custom kind 'gradient'), a Figma gradient fill translated
// one to one: bg-[linear-gradient(…)] is a background image, since Tailwind 4 reads an arbitrary value that
// starts with a gradient function as an image.

return [
    // The tone of an element's background for the colours inside it (resources/css/grounds.css): every ink token a
    // text, border or hover surface takes there, and the colour its texts without one inherit. It goes with the
    // element's own background (a Section's dark band, an image), never paints one, and holds for every breakpoint.
    'ground' => [
        'label'       => 'Background tone',
        'section'     => 'background',
        'widget'      => 'pills',
        'responsive'  => false,
        'ranges'      => false,
        'states'      => [],
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^fl-ground-(?:page|tinted|dark|brand)$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => null,
        'animatesIn'  => null,
        'custom'      => null,
        'values'      => [
            ['value' => 'page', 'class' => 'fl-ground-page'],
            ['value' => 'tinted', 'class' => 'fl-ground-tinted'],
            ['value' => 'dark', 'class' => 'fl-ground-dark'],
            ['value' => 'brand', 'class' => 'fl-ground-brand'],
        ],
    ],
    'bgColor' => [
        'label'       => 'Background color',
        'section'     => 'background',
        'widget'      => 'colorDots',
        'responsive'  => true,
        'ranges'      => false,
        'states'      => ['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'currentSlide', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current'],
        'appearance'  => true,
        'universal'   => false,
        'boxModel'    => null,
        'match'       => '^bg-(?:inherit|current|transparent|black|white|[a-z]+-(?:50|[1-9]00|950)|\[(?:color:[^\]]+|var\(--[\w-]+\)|#[0-9a-fA-F]{3,8}|(?:rgba?|hsla?|oklch|oklab)\([^\]]*\)|(?:linear|radial|conic)-gradient\([^\]]*\))\])(?:\/(?:\d{1,3}|\[[^\]]+\]))?$|^bg-(?:linear|gradient)-to-(?:t|tr|r|br|b|bl|l|tl)$|^bg-(?:linear|radial|conic)(?:-\d+|-\[[^\]]+\])?$|^(?:from|via|to)-(?:inherit|current|transparent|black|white|[a-z]+-(?:50|[1-9]00|950)|\[[^\]]+\])(?:\/(?:\d{1,3}|\[[^\]]+\]))?$',
        'visibleWhen' => null,
        'aliases'     => [],
        'animates'    => ['background-color'],
        'animatesIn'  => null,
        'custom'      => ['kind' => 'gradient', 'class' => 'bg-[{v}]'],
        'values'      => [
            ['value' => 'white', 'class' => 'bg-white'],
            ['@tokens' => 'bgColors', 'class' => 'bg-[var(--fl-{token})]'],
            ['@tokens' => 'namedColors', 'class' => 'bg-[var(--fl-c-{token})]'],
            ['value' => 'transparent', 'class' => 'bg-transparent'],
            ['value' => 'black', 'class' => 'bg-black'],
            ['value' => 'black/40', 'class' => 'bg-black/40'],
            // A control over a picture, a carousel's arrows: white the picture shows through.
            ['value' => 'white/75', 'class' => 'bg-white/75'],
            // A bar the page scrolls under, a nav's scrolled look: white the page shows through, blurred.
            ['value' => 'white/90', 'class' => 'bg-white/90'],
            ['value' => 'primary-500/10', 'class' => 'bg-[var(--fl-primary-500)]/10'],
        ],
    ],
];
