<?php

// Button style: a library preset that other components' button nodes reference (node ref, styleRef
// 'button-style'), and that nodes with defaultStyle fall back to when the preset is flagged isDefault
// (contract §6.3: preset metadata, not a toggle). It renders no content: the 'label' prop is the
// preview label.
//
// Controls: the curated list, with each hover twin (bgColorHover, textColorHover, borderColorHover)
// folded into its base group's hover state, plus paddingX/paddingY for the px-10 py-4 of the Ilumnia
// presets (P1 curated gap, contract §1.1), which also draw its size since 2.19.0 (BundlesUpgrade). P7
// (docs/specs/P7-EDITOR-UX.md) appends the border style and corners, the effects and transforms that take a
// hover value, and the transition groups that time them. J8 (docs/figma/J8-STYLES.md S5) appends what a
// Figma button set declares: its minimum width and where its label sits in it, the label's text style, line
// height, tracking and case, and the border width's sides and axes.
//
// Its icon is an element of its own (docs/specs/P13-STYLE-ICON.md): «Icon», a child of the button, hidden in a new
// style; the option «Icon» is its drawing.
return [
    'handle' => 'button-style',
    'name' => 'Button style',
    'description' => 'A button\'s look, shared by every button that uses it.',
    'category' => 'styles',
    'icon' => 'button-style',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'hand-pointer',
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
            'placeholder' => 'Get started',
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
            'label' => 'Button style',
            'nodes' => [
                [
                    // The button fragment always draws it as an inline flex row (P13): its gap spaces the label and the icon.
                    'id' => 'button', 'label' => 'Button', 'tag' => 'a', 'profile' => 'button', 'display' => 'inline',
                    // The Brand's running text, which its own size and weight override (2.20.0).
                    'initial' => ['style' => ['textStyle' => 'body-md'], 'focusRing' => 'outside'],
                    'controls' => [
                        'bgColor', 'textColor', 'borderColor', 'borderWidth', 'borderRadius', 'gap',
                        'textSize', 'fontWeight', 'cursor', 'hoverEffect', 'fxFill', 'fxOrigin', 'fxDistance', 'fxGap', 'fxDuration', 'fxEase',
                        'paddingX', 'paddingY',
                        'borderStyle', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft',
                        'boxShadow', 'opacity', 'backdropBlur', 'scale', 'rotate', 'translateX', 'translateY',
                        'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
                        'minWidth', 'containerDisplay', 'alignItems', 'contentAlign', '?textStyle', 'lineHeight', 'letterSpacing', 'textTransform', 'textWrap',
                        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
                    ],
                    'children' => [
                        // Its icon (P13), an element of the style as a layer of Figma's auto layout: beside the
                        // label in the button's flex row, its place before or after it its order, the space between
                        // them the button's gap. Hidden in a new style: a style with no icon hides it.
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
