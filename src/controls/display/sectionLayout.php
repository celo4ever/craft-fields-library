<?php

// The order of a section's rows by what a person looks for, and the headings that split a long section into runs (the
// panel review, 2026-11-28): section id => {order, subheadings}. 'order' lists every group the registry places in the
// section, its 'advanced' ones aside (they close it, under «More»); 'subheadings' maps the group that opens a run to the
// run's heading, which holds until the next one, so a run keeps its heading when the group that opens it does not show.
// A section without an entry keeps the registry's order.

return [
    'typography' => [
        'order' => [
            'textStyle', 'textSize', 'textScale', 'fontWeight', 'fontStyle', 'textColor', 'placeholderColor', 'caretColor',
            'textAlign', 'textAlignY', 'verticalAlign', 'lineHeight', 'letterSpacing', 'textTransform', 'fontVariantNumeric',
            'textDecoration', 'textDecorationColor', 'textDecorationThickness', 'textUnderlineOffset',
            'textWrap', 'textBalance', 'textOverflow', 'lineClamp', 'wordBreak',
            'listStyleType', 'listStylePosition', 'indent',
        ],
        'subheadings' => ['textDecoration' => 'Underline', 'textWrap' => 'Text flow', 'listStyleType' => 'Lists'],
    ],
    'border' => [
        'order' => [
            'borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft',
            'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
            'borderStyle', 'borderColor',
            'outlineWidth', 'outlineStyle', 'outlineColor', 'outlineInset',
            'stroke',
        ],
        'subheadings' => ['outlineWidth' => 'Outline', 'stroke' => 'Stroke'],
    ],
    'effects' => [
        'order' => [
            'boxShadow', 'blur', 'backdropBlur', 'backdropSaturate', 'fadeLeft', 'fadeRight',
            'animation', 'animationDuration', 'animationDirection',
            'svgFill', 'svgStroke', 'svgStrokeWidth',
        ],
        'subheadings' => ['animation' => 'Loop', 'svgFill' => 'SVG paint'],
    ],
];
