<?php

// Editor sections in display order: [id, label, icon]. 'shape' holds a Section divider's shape and its repeat, first,
// since only a divider takes it (docs/specs/DIVIDERS.md). 'position' holds how an element is placed: its position scheme,
// its insets, its stack order and isolation (P15). 'flex-child' holds how an element sits in its flex or
// grid parent (grow, shrink, align, order; P11): the panel shows it while the parent lays out as flex or grid,
// by its settings or as the preview renders it. 'hover-effect' and 'transition' show only in the panel's Hover
// tab (display/stateSections.php).

return [
    [
        'id'    => 'shape',
        'label' => 'Shape',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M1 7c1.7-2 3.3-2 5 0s3.3 2 5 0v3.5H1Z" fill="currentColor" opacity=".6"/><path d="M1 7c1.7-2 3.3-2 5 0s3.3 2 5 0" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>',
    ],
    [
        'id'    => 'typography',
        'label' => 'Typography',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M1 2.5h10M6 2.5v7M3.5 9.5h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
    ],
    [
        'id'    => 'spacing',
        'label' => 'Spacing',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1.5" y="1.5" width="9" height="9" rx="1" stroke="currentColor" stroke-width="1.3"/><path d="M4 6h4M6 4v4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>',
    ],
    [
        'id'    => 'flex-grid',
        'label' => 'Flex / Grid',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="1" width="4.5" height="9" rx=".8" stroke="currentColor" stroke-width="1.3"/><rect x="6.5" y="1" width="4.5" height="4" rx=".8" stroke="currentColor" stroke-width="1.3"/><rect x="6.5" y="6" width="4.5" height="4" rx=".8" stroke="currentColor" stroke-width="1.3"/></svg>',
    ],
    [
        'id'    => 'flex-child',
        'label' => 'Flex child',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="1" width="10" height="10" rx="1.2" stroke="currentColor" stroke-width="1.1" stroke-dasharray="2 1.5"/><rect x="3.5" y="3.5" width="5" height="5" rx=".8" fill="currentColor" opacity=".6"/></svg>',
    ],
    [
        'id'    => 'layout',
        'label' => 'Layout',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="1" width="4.5" height="4.5" rx=".8" stroke="currentColor" stroke-width="1.3"/><rect x="6.5" y="1" width="4.5" height="4.5" rx=".8" stroke="currentColor" stroke-width="1.3"/><rect x="1" y="6.5" width="4.5" height="4.5" rx=".8" stroke="currentColor" stroke-width="1.3"/><rect x="6.5" y="6.5" width="4.5" height="4.5" rx=".8" stroke="currentColor" stroke-width="1.3"/></svg>',
    ],
    [
        'id'    => 'position',
        'label' => 'Position',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="1" width="10" height="10" rx="1.2" stroke="currentColor" stroke-width="1.1" stroke-dasharray="2 1.5"/><rect x="5.5" y="1.5" width="5" height="4" rx=".8" fill="currentColor" opacity=".6"/></svg>',
    ],
    [
        'id'    => 'background',
        'label' => 'Background',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="1" width="10" height="10" rx="1.5" stroke="currentColor" stroke-width="1.3"/><rect x="1" y="1" width="5.5" height="10" rx="1.5" fill="currentColor" opacity=".5"/></svg>',
    ],
    [
        'id'    => 'image',
        'label' => 'Image',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="1.5" width="10" height="9" rx="1.2" stroke="currentColor" stroke-width="1.3"/><path d="M1 8l2.5-2.5L6 8l2-1.5L11 9.5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/><circle cx="8.5" cy="4" r="1" fill="currentColor"/></svg>',
    ],
    [
        'id'    => 'border',
        'label' => 'Border',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1.5" y="1.5" width="9" height="9" rx="1.5" stroke="currentColor" stroke-width="1.5"/></svg>',
    ],
    [
        'id'    => 'effects',
        'label' => 'Effects',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><circle cx="6" cy="6" r="4.5" stroke="currentColor" stroke-width="1.3"/><path d="M6 1.5a4.5 4.5 0 0 1 0 9Z" fill="currentColor" opacity=".5"/></svg>',
    ],
    [
        'id'    => 'transform',
        'label' => 'Transform',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="3" y="3" width="6" height="6" rx=".8" stroke="currentColor" stroke-width="1.3" transform="rotate(15 6 6)"/><path d="M1 1.5h2M1.5 1v2M9 10.5h2M10.5 9v2" stroke="currentColor" stroke-width="1.1" stroke-linecap="round"/></svg>',
    ],
    [
        'id'    => 'heading',
        'label' => 'Heading',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M2 2v8M2 6h4M9 2v8" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><path d="M8.5 4.5c.3-.7 1-1 1.6-1 .8 0 1.4.6 1.4 1.3 0 1.4-3 1.6-3 3.2h3" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    ],
    [
        'id'    => 'visibility',
        'label' => 'Visibility',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M1 6s1.8-3.2 5-3.2S11 6 11 6s-1.8 3.2-5 3.2S1 6 1 6Z" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/><circle cx="6" cy="6" r="1.4" stroke="currentColor" stroke-width="1.2"/></svg>',
    ],
    [
        'id'    => 'button',
        'label' => 'Button',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="3.5" width="10" height="5" rx="1.5" stroke="currentColor" stroke-width="1.3"/><path d="M3.5 6h5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>',
    ],
    [
        'id'    => 'icon',
        'label' => 'Icon',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M3 9 9 3M4.5 3H9v4.5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    ],
    [
        'id'    => 'interactions',
        'label' => 'Interactions',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M6.5 1 2.5 6.5H5L4.5 11 9.5 5H6.5L6.5 1Z" stroke="currentColor" stroke-width="1.1" stroke-linejoin="round" stroke-linecap="round"/></svg>',
    ],
    [
        'id'    => 'carousel',
        'label' => 'Carousel',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="3" y="2" width="6" height="8" rx="1" stroke="currentColor" stroke-width="1.2"/><path d="M1 6h1M10 6h1" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>',
    ],
    [
        'id'    => 'popup',
        'label' => 'Popup',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="1.5" width="10" height="9" rx="1.2" stroke="currentColor" stroke-width="1.2"/><rect x="3" y="4" width="6" height="4" rx=".6" stroke="currentColor" stroke-width="1.1"/></svg>',
    ],
    [
        'id'    => 'hover-effect',
        'label' => 'Hover animation',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M6 1v3M6 8v3M1 6h3M8 6h3" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><circle cx="6" cy="6" r="1.6" stroke="currentColor" stroke-width="1.3"/></svg>',
    ],
    [
        'id'    => 'motion',
        'label' => 'Motion',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M1.5 9.5c2-4 3.5-6 5-6s2 3 4 3" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><circle cx="10.5" cy="6.5" r="1" fill="currentColor"/></svg>',
    ],
    [
        'id'    => 'transition',
        'label' => 'Transition',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M1 9.5C3.5 9.5 4 2.5 6.5 2.5S9 6 11 6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>',
    ],
    [
        'id'    => 'form-theme',
        'label' => 'Form theme',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1.5" y="2" width="9" height="3" rx="1" stroke="currentColor" stroke-width="1.2"/><rect x="1.5" y="7" width="5" height="3" rx="1" stroke="currentColor" stroke-width="1.2"/></svg>',
    ],
    [
        'id'    => 'card-style',
        'label' => 'Card Style',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><rect x="1" y="2.5" width="10" height="7" rx="1.2" stroke="currentColor" stroke-width="1.3"/><path d="M1 5h10" stroke="currentColor" stroke-width="1.3"/></svg>',
    ],
    [
        'id'    => 'default',
        'label' => 'Default',
        'icon'  => '<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M6 1.3l1.4 2.9 3.2.5-2.3 2.3.5 3.2L6 8.7 3.2 10.2l.5-3.2L1.4 4.7l3.2-.5L6 1.3Z" stroke="currentColor" stroke-width="1.1" stroke-linejoin="round"/></svg>',
    ],
];
