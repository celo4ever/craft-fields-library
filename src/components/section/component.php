<?php

// Section: the wrapper of the sections engine (fl_sections_engine). It holds an optional
// chip/title/subtitle/description heading and the nested module blocks (fl_modules_engine); the modules
// prop previews the "Modules render here" stand-in.
//
// The anchor (fl_anchor, an AnchorField) is the section's id on the site, so a link to #contact jumps to it; its
// placeholder is empty, so the preview renders no id.
//
// Samples: the site renders the entry's own fl_assets_content background, so 'background' is a sample.
// The content node takes a preset background image pair (its 'background' flag).
//
// The popup variant (docs/specs/POPUPS.md) is the same Section drawn as a native dialog, a layer above the page out of its
// flow: its id the anchor a link opens it by, its options when else it opens and how often (popup.js, HOOKS.md §18).
// The cursor variant (docs/specs/MOTION.md) is the page's cursor label, a layer too, placed once in Library · Popups.
//
// The heading parts live under the 'heading' fragment ('heading', 'heading.chip', …). The chip is a span:
// the site renders it so.
// A divider's starting look: across the band at its edge, over the background video (which comes before it at the same
// layer) and behind the content, letting clicks through; 40 px tall, 64 px from md; a white wave, the colour of a page
// section beside a band. presets\DividersUpgrade gives the presets stored before 2.21.0 the same, frozen.
$divider = [
    'position' => 'absolute', 'insetX' => '0', 'zIndex' => '-10', 'pointerEvents' => 'none',
    'imageHeight' => ['base' => '10', 'md' => '16'], 'bgColor' => 'white', 'shape' => 'wave',
];
// A popup option belongs to the popup's layer alone, so the editor offers it there.
$popupOption = static fn (string $label, array $values, string $default, ?array $visibleWhen = null): array => [
    'label' => $label, 'values' => $values, 'default' => $default, 'section' => 'popup', 'node' => 'popup',
] + ($visibleWhen === null ? [] : ['visibleWhen' => $visibleWhen]);
// A popup's starting look: the dialog is a layer over the whole screen, its own values replacing the browser's modal
// ones, shown only while open (the runtime's data-fl-open), the overlay its background; the panel sits at its centre,
// safe from clipping when taller than the screen. Both fade, the layer keeping its display until its fade has run.
$fade = ['opacity' => ['closed' => '0', 'starting' => '0'], 'transition' => 'auto', 'transitionDuration' => ['base' => 'base', 'closed' => 'fast'], 'transitionEase' => 'brand-out'];

return [
    'handle' => 'section',
    'name' => 'Section',
    'description' => 'A band of the page that holds blocks, with an optional heading and background, and the space above it.',
    'category' => 'sections',
    'icon' => 'section',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'layer-group',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_section_module',
        'engine' => 'sections',
        'presetField' => 'fl_section_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_section_titles',
            'placeholders' => [
                'chip' => 'New',
                'title' => 'Section Title',
                'subtitle' => 'Section subtitle goes here',
                'description' => 'A short description of what this section is about.',
            ],
        ],
        'modules' => [
            'type' => 'blocks',
            'label' => 'Modules',
            'source' => 'fl_modules_engine',
            'placeholder' => 'Modules render here',
        ],
        'background' => [
            'type' => 'contentBackground',
            'label' => 'Background',
            'source' => 'fl_assets_content.fl_background_content',
            'sample' => 'background',
        ],
        'anchor' => [
            'type' => 'text',
            'label' => 'Anchor',
            'source' => 'fl_anchor',
            'placeholder' => '',
        ],
    ],
    'options' => [
        'opens' => $popupOption('Opens', [
            ['value' => 'link', 'label' => 'From a link only'],
            ['value' => 'delay', 'label' => 'After a delay'],
            ['value' => 'scroll', 'label' => 'At a scroll depth'],
            ['value' => 'exit', 'label' => 'When leaving the page'],
        ], 'link'),
        // Each timing shows only with the choice it times (2026-11-28).
        'delay' => $popupOption('Delay', array_map(static fn (string $s): array => ['value' => $s, 'label' => "{$s} s"], ['3', '5', '10', '20', '30']), '5', ['option' => ['opens' => ['delay']]]),
        'depth' => $popupOption('Scroll depth', array_map(static fn (string $p): array => ['value' => $p, 'label' => "{$p} %"], ['25', '50', '75']), '50', ['option' => ['opens' => ['scroll']]]),
        'shows' => $popupOption('Shows', [
            ['value' => 'always', 'label' => 'Every page view'],
            ['value' => 'session', 'label' => 'Once per session'],
            ['value' => 'days', 'label' => 'Once every few days'],
        ], 'always'),
        'days' => $popupOption('Days between', [
            ['value' => '1', 'label' => '1 day'],
            ['value' => '7', 'label' => '7 days'],
            ['value' => '30', 'label' => '30 days'],
            ['value' => '90', 'label' => '90 days'],
        ], '7', ['option' => ['shows' => ['days']]]),
    ],
    'samples' => [
        'background' => ['label' => 'Background'],
    ],
    'variants' => [
        'default' => [
            'label' => 'Section',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'section', 'sample' => 'background',
                    // Its colours may come from the Section before as it enters (render\HandOff): a page's band alone.
                    'controls' => ['+handOff'],
                    // The block's own background covers it, and its video plays in its stacking context.
                    'initial' => ['style' => ['bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat', 'position' => 'relative', 'isolation' => 'isolate']],
                    'children' => [
                        ['use' => 'backgroundVideo', 'id' => 'bgVideo'],
                        // The shape dividers (docs/specs/DIVIDERS.md): a decorative layer at each edge, over the video and
                        // behind the content, which a preset shows; the top one hangs from the top edge.
                        ['id' => 'dividerTop', 'label' => 'Divider top', 'tag' => 'div', 'profile' => 'section:divider', 'hidden' => true, 'initial' => ['style' => $divider + ['top' => '0', 'scaleY' => 'mirrored']]],
                        [
                            'id' => 'content', 'label' => 'Container', 'tag' => 'div', 'background' => true,
                            'children' => [
                                ['use' => 'heading', 'id' => 'heading', 'label' => 'Titles'],
                                ['id' => 'modules', 'label' => 'Modules', 'tag' => 'div'],
                            ],
                        ],
                        ['id' => 'dividerBottom', 'label' => 'Divider bottom', 'tag' => 'div', 'profile' => 'section:divider', 'hidden' => true, 'initial' => ['style' => $divider + ['bottom' => '0']]],
                    ],
                ],
            ],
        ],
        'popup' => [
            'label' => 'Popup',
            'layer' => true,
            // Listed apart from the Section in the CP, with a skeleton and a Craft icon of its own.
            'icon' => 'popup',
            'cpIcon' => 'window-maximize',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'popup', 'label' => 'Popup', 'tag' => 'dialog', 'profile' => 'tag:div',
                    'initial' => ['style' => $fade + [
                        'position' => 'fixed', 'insetAll' => '0', 'imageWidth' => 'full', 'imageHeight' => 'full', 'maxWidth' => 'none', 'maxHeight' => 'none',
                        'overflowY' => 'auto', 'zIndex' => '50', 'containerDisplay' => ['base' => 'flex', 'closed' => 'none'], 'paddingAll' => '4',
                        'bgColor' => 'black/40', 'textColor' => 'ink-body', 'transitionBehavior' => 'discrete',
                    ], 'focusRing' => 'inside'],
                    'children' => [
                        [
                            'id' => 'panel', 'label' => 'Panel', 'tag' => 'div', 'background' => true,
                            // The block's own background covers it, and its video plays in its stacking context.
                            'initial' => ['style' => $fade + [
                                'position' => 'relative', 'isolation' => 'isolate', 'marginAll' => 'auto', 'imageWidth' => 'full', 'maxWidth' => 'lg',
                                'paddingAll' => '8', 'ground' => 'page', 'bgColor' => 'white', 'borderRadius' => 'xl', 'boxShadow' => 'xl',
                                'bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat',
                            ]],
                            'children' => [
                                [
                                    'id' => 'close', 'label' => 'Close', 'tag' => 'button', 'profile' => 'button',
                                    'controls' => [
                                        'bgColor', 'textColor', 'imageWidth', 'imageHeight', 'borderRadius', 'borderWidth', 'borderStyle', 'borderColor',
                                        'boxShadow', 'outlineStyle', 'opacity', 'scale', 'containerDisplay', 'alignItems', 'justifyContent',
                                        'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
                                    ],
                                    'initial' => ['style' => [
                                        'position' => 'absolute', 'top' => '3', 'right' => '3', 'zIndex' => '10', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center',
                                        'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'textColor' => 'ink-soft', 'bgColor' => ['hover' => 'ink-surface'],
                                        'transition' => 'auto', 'transitionDuration' => 'fast', 'transitionEase' => 'brand-out',
                                    ], 'focusRing' => 'inside'],
                                    'children' => [
                                        ['id' => 'closeIcon', 'label' => 'Close icon', 'tag' => 'svg', 'controls' => ['containerDisplay', 'textColor', 'opacity', 'size', 'svgFill'], 'initial' => ['style' => ['size' => '4', 'svgFill' => 'current']]],
                                    ],
                                ],
                                ['use' => 'backgroundVideo', 'id' => 'bgVideo', 'focusRing' => 'media-inside'],
                                ['use' => 'heading', 'id' => 'heading', 'label' => 'Titles'],
                                ['id' => 'modules', 'label' => 'Modules', 'tag' => 'div'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        // The page's cursor label (docs/specs/MOTION.md, #369 4A): a layer above the page out of its flow, at the top
        // left of the screen, letting every click through, its label at the pointer while a mouse is over an element a
        // preset gives a Cursor label; the runtime places it (cursor.js, HOOKS.md §23). The label fades in and out with
        // the runtime's data-fl-open; its offset from the pointer is its margin. Only the layer's place and stacking are
        // offered on its root, since the stylesheet moves it (resources/css/motion.css).
        'cursor' => [
            'label' => 'Cursor label',
            'layer' => true,
            'icon' => 'cursor',
            'cpIcon' => 'arrow-pointer',
            'nodes' => [
                [
                    'id' => 'cursor', 'label' => 'Cursor label', 'tag' => 'div',
                    'controls' => ['position', 'top', 'left', 'zIndex', 'pointerEvents'],
                    'initial' => ['style' => ['position' => 'fixed', 'top' => '0', 'left' => '0', 'zIndex' => '50', 'pointerEvents' => 'none']],
                    'children' => [
                        [
                            'id' => 'cursorLabel', 'label' => 'Label', 'tag' => 'span', 'profile' => 'tag:span',
                            'initial' => ['style' => [
                                'containerDisplay' => 'block', 'marginLeft' => '3', 'marginTop' => '3', 'paddingX' => '3.5', 'paddingY' => '1.5',
                                'bgColor' => 'primary-500', 'textColor' => 'white', 'borderRadius' => 'full', 'textStyle' => 'body-md', 'textSize' => 'text-sm', 'fontWeight' => 'semibold',
                                'textWrap' => 'nowrap', 'opacity' => ['closed' => '0'], 'transition' => 'auto', 'transitionDuration' => 'fast', 'transitionEase' => 'brand-out',
                            ]],
                        ],
                    ],
                ],
            ],
        ],
    ],
    // A popup's layer and panel fade in as it opens and out as it closes (the runtime's data-fl-open on both), and a cursor
    // label's label as it shows.
    // With a background video: the node the block's background video fills (a popup's panel), whose content keeps clear
    // of its pause control.
    'editor' => ['previewStates' => [], 'repeat' => null, 'states' => ['closed' => ['popup', 'panel', 'cursorLabel'], 'starting' => ['popup', 'panel'], 'backgroundVideo' => ['section', 'panel']]],
];
