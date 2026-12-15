<?php

// Link style: a library preset that other components' link and button nodes reference (node ref, styleRef
// 'link-style'). Unlike button-style it has no default preset: a link style applies only when one is
// picked. It renders no content: the 'label' prop is the preview label.
//
// Controls: the curated list, with the textColorHover twin folded into textColor's hover state. P7
// (docs/specs/P7-EDITOR-UX.md) appends the effects and transforms that take a hover value and the transition
// groups that time them. J8 (docs/figma/J8-STYLES.md S5) appends what a Figma text link set declares: its
// label's text style, line height, tracking and case, and its underline drawn as a bottom border under a
// bottom padding on an inline block, with the whole border width domain, its style and its colour.
//
// Its icon is an element of its own (docs/specs/P13-STYLE-ICON.md): «Icon», a child of the link, hidden in a new
// style; the option «Icon» is its drawing.
return [
    'handle' => 'link-style',
    'name' => 'Link style',
    'description' => 'A text link\'s look, shared by every link that uses it.',
    'category' => 'styles',
    'icon' => 'link-style',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'link',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => null,
        'engine' => null,
        'presetField' => null,
        'global' => null,
    ],
    'props' => [
        'label' => [
            'type' => 'text',
            'label' => 'Label',
            'source' => null,
            'placeholder' => 'Learn more',
        ],
    ],
    'options' => [
        // The icon element's drawing (P13): one of the library's, or a drawing of its own kept in the preset, as
        // the Figma importer reads a button's icon (C15).
        'icon' => [
            'label' => 'Icon',
            'values' => [
                ['value' => 'arrow-right', 'label' => 'Arrow →'],
                ['value' => 'arrow-up-right', 'label' => 'Arrow ↗'],
                ['value' => 'chevron-right', 'label' => 'Chevron ›'],
            ],
            'default' => 'arrow-right',
            'section' => 'icon',
            'node' => 'icon',
            'custom' => 'svg',
        ],
    ],
    'variants' => [
        'default' => [
            'label' => 'Link style',
            'nodes' => [
                [
                    'id' => 'link', 'label' => 'Link', 'tag' => 'a', 'profile' => 'link',
                    // The Brand's running text, which its own size and weight override (2.20.0).
                    'initial' => ['style' => ['textStyle' => 'body-md'], 'focusRing' => 'outside'],
                    'controls' => [
                        'textColor', 'textDecoration', 'textDecorationThickness', 'textUnderlineOffset', 'textDecorationColor', 'gap', 'alignItems',
                        'textSize', 'fontWeight', 'linkHoverEffect', 'fxOrigin', 'fxDistance', 'fxGap', 'fxDuration', 'fxEase',
                        'underlineThickness', 'underlineColor', 'underlinePosition', 'underlineOpacity',
                        'opacity', 'scale', 'translateX', 'translateY',
                        'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
                        '?textStyle', 'lineHeight', 'letterSpacing', 'textTransform', 'textWrap', 'containerDisplay', 'paddingBottom',
                        'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
                        'borderStyle', 'borderColor',
                    ],
                    'children' => [
                        // Its icon (P13), an element of the style as a layer of Figma's auto layout: beside the
                        // label in the link's flex row, its place before or after it its order, the space between
                        // them the link's gap. Hidden in a new style: a style with no icon hides it.
                        [
                            // Drawn as the <svg> of its drawing; it takes a span's groups.
                            'id' => 'icon', 'label' => 'Icon', 'tag' => 'svg', 'profile' => 'tag:span', 'hidden' => true,
                            // A flex item of the button's row that keeps its size.
                            'initial' => ['style' => ['flexShrink' => 'shrink-0']],
                            'controls' => [
                                'imageWidth', 'imageHeight', 'textColor', 'opacity', 'order', 'alignSelf', 'flexShrink',
                                'translateX', 'translateY', 'scale', 'rotate',
                                'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => null],
];
