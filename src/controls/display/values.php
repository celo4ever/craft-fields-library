<?php

// Editor display of registry values (P4-CONTRACTS §3.1): the labels and icon names a person chooses.
// Provenance, swatches, px, CSS variables and previews are derived from the classes by DisplayBuilder.
// Icons name the editor icon set (agent A): align-left|center|right|stretch, direction-row|column,
// justify-start|center|end|between|around|evenly and transparent.
// Start/end share the left/right align icons; border widths are labelled in px and button widths
// Auto/Full.

$align = [
    'left' => ['label' => 'Start', 'icon' => 'align-left'],
    'center' => ['label' => 'Center', 'icon' => 'align-center'],
    'right' => ['label' => 'End', 'icon' => 'align-right'],
];

// The colours that follow the background (resources/css/grounds.css), shown in the colour each takes on the page: the
// Brand's page tone (BrandGrounds), whose variables the CP loads with the Brand's, unlike the site's CSS where the ink
// tokens themselves live.
$ink = [
    'ink-strong' => ['label' => 'Text strong', 'swatch' => 'var(--fl-ground-page-ink-strong)'],
    'ink' => ['label' => 'Text', 'swatch' => 'var(--fl-ground-page-ink)'],
    'ink-body' => ['label' => 'Text body', 'swatch' => 'var(--fl-ground-page-ink-body)'],
    'ink-soft' => ['label' => 'Text soft', 'swatch' => 'var(--fl-ground-page-ink-soft)'],
    'ink-muted' => ['label' => 'Text muted', 'swatch' => 'var(--fl-ground-page-ink-muted)'],
    'ink-accent' => ['label' => 'Accent', 'swatch' => 'var(--fl-ground-page-ink-accent)'],
    'ink-accent-strong' => ['label' => 'Accent strong', 'swatch' => 'var(--fl-ground-page-ink-accent-strong)'],
];

// The names of the colours that follow the background, without the swatch, for the groups whose classes set them into a
// variable (a form theme's colours, an SVG's paint, a hover fill): the display derives their swatch from the class.
$inkNames = array_map(static fn (array $value): array => ['label' => $value['label']], $ink);
$surfaceNames = ['ink-surface' => ['label' => 'Surface'], 'ink-surface-accent' => ['label' => 'Surface accent']];

// The item alignments add CSS's default, stretch, after the three positions.
$alignItems = $align + ['stretch' => ['label' => 'Stretch', 'icon' => 'align-stretch']];

// Every border width group, the whole box and each axis and side, labels its widths in px.
$borderWidths = [
    'none' => ['label' => 'None'],
    'thin' => ['label' => '1px'],
    'medium' => ['label' => '2px'],
    'thick' => ['label' => '4px'],
];

$radius = [
    'none' => ['label' => 'None'],
    'sm' => ['label' => 'Small'],
    'md' => ['label' => 'Medium'],
    'lg' => ['label' => 'Large'],
    'xl' => ['label' => 'XL'],
    '2xl' => ['label' => '2XL'],
    '3xl' => ['label' => '3XL'],
    'full' => ['label' => 'Full'],
    'inherit' => ['label' => 'As its parent'],
];

// The edge fade widths, steps of the spacing scale, labelled in px.
$fades = [];
foreach (['4', '8', '12', '16', '20', '24', '32', '40', '48', '64'] as $step) {
    $fades[$step] = ['label' => ((int) $step * 4) . 'px'];
}

$blur = [
    'none' => ['label' => 'None'],
    'xs' => ['label' => '4px'],
    'sm' => ['label' => '8px'],
    'md' => ['label' => '12px'],
    'lg' => ['label' => '16px'],
    'xl' => ['label' => '24px'],
    '2xl' => ['label' => '40px'],
    '3xl' => ['label' => '64px'],
];

// Pre:  $keys are value keys; $format turns one into its label
// Post: returns value key => ['label' => label] for every key
$labels = static fn (array $keys, callable $format): array => array_combine(
    $keys,
    array_map(static fn (string $key): array => ['label' => $format($key)], $keys),
);

// Pre:  $key is a translate value key: a Tailwind spacing step, px, a fraction or full, '-' for negatives
// Post: returns its length as the editor shows it (-4 → −16px, 1/2 → 50%)
$length = static function (string $key): string {
    $negative = str_starts_with($key, '-');
    $step = $negative ? substr($key, 1) : $key;
    $text = match (true) {
        $step === 'px' => '1px',
        $step === 'full' => '100%',
        $step === '1/2' => '50%',
        default => (string) ((float) $step * 4) . 'px',
    };

    return ($negative ? '−' : '') . $text;
};

$translate = ['-full', '-1/2', '-16', '-12', '-8', '-6', '-4', '-3', '-2', '-1', '-0.5', '-px', '0', 'px', '0.5', '1', '2', '3', '4', '6', '8', '12', '16', '1/2', 'full'];

$percent = static fn (string $key): string => "{$key}%";

$degrees = static fn (string $key): string => str_replace('-', '−', $key) . '°';

$ms = static fn (string $key): string => "{$key} ms";

// A size's keywords and shares as a person reads them (2026-11-28, the panel review): a share as its percentage.
$sizes = [
    'auto' => ['label' => 'Auto'],
    'full' => ['label' => 'Full'],
    'screen' => ['label' => 'Screen'],
    'dvh' => ['label' => 'Screen (dynamic)'],
    'svh' => ['label' => 'Screen (small)'],
    'fit' => ['label' => 'Fit content'],
    'min' => ['label' => 'Min content'],
    'max' => ['label' => 'Max content'],
    'none' => ['label' => 'None'],
    '1/5' => ['label' => '20%'],
    '1/4' => ['label' => '25%'],
    '1/3' => ['label' => '33%'],
    '2/5' => ['label' => '40%'],
    '1/2' => ['label' => '50%'],
    '3/5' => ['label' => '60%'],
    '2/3' => ['label' => '67%'],
    '3/4' => ['label' => '75%'],
    '4/5' => ['label' => '80%'],
];
// Pre:  $keys are a size group's keyword and share value keys
// Post: returns $sizes' labels for those keys
$sizesOf = static fn (array $keys): array => array_intersect_key($sizes, array_flip($keys));

// The library's text styles by name: the text style's own and the form theme's.
$styleNames = [
    'display' => ['label' => 'Display'],
    'h1' => ['label' => 'Heading 1'],
    'h2' => ['label' => 'Heading 2'],
    'h3' => ['label' => 'Heading 3'],
    'body-lg' => ['label' => 'Body large'],
    'body-md' => ['label' => 'Body'],
    'body-sm' => ['label' => 'Body small'],
    'caption' => ['label' => 'Caption'],
];

return [
    'textStyle' => $styleNames,
    'formTextStyle' => $styleNames,
    'motion' => [
        'none' => ['label' => 'None'],
        'fade-in' => ['label' => 'Fade in'],
        'rise' => ['label' => 'Rise'],
        'drop' => ['label' => 'Drop'],
        'slide-in-left' => ['label' => 'Slide in from the left'],
        'slide-in-right' => ['label' => 'Slide in from the right'],
        'pop' => ['label' => 'Pop'],
        'zoom-out' => ['label' => 'Zoom out'],
        'blur-in' => ['label' => 'Blur in'],
        'reveal-up' => ['label' => 'Reveal upward'],
        'typing' => ['label' => 'Typing'],
        'wiggle' => ['label' => 'Wiggle'],
        'shake' => ['label' => 'Shake'],
        'bounce' => ['label' => 'Bounce'],
        'pulse' => ['label' => 'Pulse'],
        'float' => ['label' => 'Float'],
        'spin' => ['label' => 'Spin'],
        'blink' => ['label' => 'Blink'],
        'parallax-5' => ['label' => 'Parallax 5%'],
        'parallax-10' => ['label' => 'Parallax 10%'],
        'parallax-15' => ['label' => 'Parallax 15%'],
    ],
    'motionTrigger' => ['view' => ['label' => 'When in view'], 'scroll' => ['label' => 'With the scroll']],
    'handOff' => ['on' => ['label' => 'On']],
    'cursorLabel' => ['drag' => ['label' => 'Drag'], 'view' => ['label' => 'View']],
    'entranceRole' => ['headline' => ['label' => 'Headline'], 'media' => ['label' => 'Picture'], 'block' => ['label' => 'Block']],
    'hoverRole' => ['item' => ['label' => 'List item'], 'nav-link' => ['label' => 'Menu link']],
    'motionDuration' => ['150' => ['label' => '150 ms'], '300' => ['label' => '300 ms'], '500' => ['label' => '500 ms'], '700' => ['label' => '700 ms'], '1000' => ['label' => '1000 ms'], '1500' => ['label' => '1500 ms'], '2000' => ['label' => '2000 ms'], '3000' => ['label' => '3000 ms']],
    'motionDelay' => ['0' => ['label' => '0 ms'], '100' => ['label' => '100 ms'], '200' => ['label' => '200 ms'], '300' => ['label' => '300 ms'], '500' => ['label' => '500 ms'], '700' => ['label' => '700 ms'], '1000' => ['label' => '1000 ms'], '1500' => ['label' => '1500 ms']],
    'motionEase' => ['brand-out' => ['label' => 'Brand ease out'], 'brand-in-out' => ['label' => 'Brand ease in and out'], 'linear' => ['label' => 'Linear'], 'out' => ['label' => 'Ease out'], 'in-out' => ['label' => 'Ease in and out'], 'spring' => ['label' => 'Spring'], 'overshoot' => ['label' => 'Overshoot']],
    'motionIterations' => ['1' => ['label' => 'Once'], '2' => ['label' => 'Twice'], '3' => ['label' => '3 times'], 'infinite' => ['label' => 'Forever']],
    'animation' => ['none' => ['label' => 'None'], 'marquee-x' => ['label' => 'Scroll sideways'], 'marquee-y' => ['label' => 'Scroll up'], 'spin' => ['label' => 'Spin'], 'pulse' => ['label' => 'Pulse']],
    'animationDuration' => ['10s' => ['label' => '10 s'], '15s' => ['label' => '15 s'], '20s' => ['label' => '20 s'], '25s' => ['label' => '25 s'], '30s' => ['label' => '30 s'], '40s' => ['label' => '40 s'], '60s' => ['label' => '60 s']],
    'animationDirection' => ['normal' => ['label' => 'Normal'], 'reverse' => ['label' => 'Reverse'], 'alternate' => ['label' => 'Back and forth']],
    'motionStagger' => ['brand' => ['label' => 'Brand'], '50' => ['label' => '50 ms'], '60' => ['label' => '60 ms'], '80' => ['label' => '80 ms'], '100' => ['label' => '100 ms'], '150' => ['label' => '150 ms'], '200' => ['label' => '200 ms'], '300' => ['label' => '300 ms']],
    'textSize' => [
        'text-sm' => ['label' => 'Small'],
        'text-base' => ['label' => 'Base'],
    ],
    'fontWeight' => [
        'normal' => ['label' => 'Regular'],
        'medium' => ['label' => 'Medium'],
        'semibold' => ['label' => 'Semibold'],
        'bold' => ['label' => 'Bold'],
    ],
    'lineHeight' => [
        'none' => ['label' => 'Solid'],
        'tight' => ['label' => 'Tight'],
        'relaxed' => ['label' => 'Relaxed'],
    ],
    'textTransform' => [
        'none' => ['label' => 'As typed'],
        'uppercase' => ['label' => 'Uppercase'],
    ],
    'letterSpacing' => [
        'normal' => ['label' => 'Normal'],
        'widest' => ['label' => 'Widest'],
    ],
    'textAlign' => [
        'left' => ['label' => 'Left', 'icon' => 'align-left'],
        'center' => ['label' => 'Center', 'icon' => 'align-center'],
        'right' => ['label' => 'Right', 'icon' => 'align-right'],
        'justify' => ['label' => 'Justify', 'icon' => 'align-stretch'],
    ],
    'textAlignY' => [
        'top' => ['label' => 'Top'],
        'center' => ['label' => 'Center'],
        'bottom' => ['label' => 'Bottom'],
    ],
    'textWrap' => [
        'wrap' => ['label' => 'Wrap'],
        'nowrap' => ['label' => 'No wrap'],
        'pre' => ['label' => 'Keep spaces and lines'],
        'pre-line' => ['label' => 'Keep lines'],
        'pre-wrap' => ['label' => 'Keep spaces, wrap'],
    ],
    'resize' => [
        'none' => ['label' => 'None'],
        'vertical' => ['label' => 'Vertical'],
        'horizontal' => ['label' => 'Horizontal'],
        'both' => ['label' => 'Both'],
    ],
    'textDecoration' => [
        'none' => ['label' => 'None'],
        'always' => ['label' => 'Always'],
        'hover' => ['label' => 'On hover'],
    ],
    'textDecorationThickness' => [
        'thin' => ['label' => 'Thin'],
        'medium' => ['label' => 'Medium'],
        'thick' => ['label' => 'Thick'],
    ],
    'bgColor' => [
        'transparent' => ['label' => 'Transparent', 'icon' => 'transparent'],
    ] + $ink + [
        'ink-surface' => ['label' => 'Surface', 'swatch' => 'var(--fl-ground-page-ink-surface)'],
        'ink-surface-accent' => ['label' => 'Surface accent', 'swatch' => 'var(--fl-ground-page-ink-surface-accent)'],
    ],
    'ground' => [
        'page' => ['label' => 'Page'],
        'tinted' => ['label' => 'Tinted'],
        'dark' => ['label' => 'Dark'],
        'brand' => ['label' => 'Brand'],
    ],
    'shape' => array_map(static fn (array $shape): array => ['label' => $shape['label']], \celo4ever\fieldslibrary\controls\Shapes::SHAPES),
    'shapeRepeat' => array_combine(array_map('strval', range(1, 6)), array_map(static fn (int $n): array => ['label' => (string) $n], range(1, 6))),
    'textColor' => $ink,
    'placeholderColor' => $ink,
    'caretColor' => $ink,
    'textDecorationColor' => $ink,
    'underlineColor' => $ink,
    'borderColor' => [
        'transparent' => ['label' => 'Transparent', 'icon' => 'transparent'],
    ] + $ink,
    'outlineColor' => [
        'transparent' => ['label' => 'Transparent', 'icon' => 'transparent'],
    ] + $ink,
    'stroke' => [
        'none' => ['label' => 'None'],
    ],
    'centerX' => [
        'auto' => ['label' => 'Center'],
    ],
    'aspectRatio' => [
        'auto' => ['label' => 'Auto'],
        'square' => ['label' => '1:1'],
        'video' => ['label' => '16:9'],
        '4/3' => ['label' => '4:3'],
        '18/12' => ['label' => '3:2'],
    ],
    'containerDisplay' => [
        'block' => ['label' => 'Block'],
        'inline-block' => ['label' => 'Inline block'],
        'inline' => ['label' => 'Inline flex'],
        'flex' => ['label' => 'Flex'],
        'grid' => ['label' => 'Grid'],
        'none' => ['label' => 'Hidden'],
        'inline-text' => ['label' => 'Inline'],
        'inline-grid' => ['label' => 'Inline grid'],
        'contents' => ['label' => 'Contents only'],
        'flow-root' => ['label' => 'Flow root'],
        'table' => ['label' => 'Table'],
        'table-row' => ['label' => 'Table row'],
        'table-cell' => ['label' => 'Table cell'],
        'list-item' => ['label' => 'List item'],
    ],
    'flexDirection' => [
        'row' => ['label' => 'Row', 'icon' => 'direction-row'],
        'column' => ['label' => 'Column', 'icon' => 'direction-column'],
    ],
    'justifyContent' => [
        'start' => ['label' => 'Start', 'icon' => 'justify-start'],
        'center' => ['label' => 'Center', 'icon' => 'justify-center'],
        'end' => ['label' => 'End', 'icon' => 'justify-end'],
        'between' => ['label' => 'Space between', 'icon' => 'justify-between'],
        'around' => ['label' => 'Space around', 'icon' => 'justify-around'],
        'evenly' => ['label' => 'Space evenly', 'icon' => 'justify-evenly'],
    ],
    'alignItems' => $alignItems,
    'flexWrap' => [
        'nowrap' => ['label' => 'No wrap'],
        'wrap' => ['label' => 'Wrap'],
    ],
    'textScale' => [
        '5cqw' => ['label' => '5%'],
        '10cqw' => ['label' => '10%'],
        '15cqw' => ['label' => '15%'],
        '20cqw' => ['label' => '20%'],
        '25cqw' => ['label' => '25%'],
    ],
    'overflowX' => [
        'visible' => ['label' => 'Visible'],
        'auto' => ['label' => 'Scroll'],
        'hidden' => ['label' => 'Hidden'],
        'scroll' => ['label' => 'Always scroll'],
        'clip' => ['label' => 'Clip'],
    ],
    'spaceX' => ['-px' => ['label' => 'Overlap 1 px']],
    'spaceY' => ['-px' => ['label' => 'Overlap 1 px']],
    'alignSelf' => $alignItems + ['auto' => ['label' => 'Auto']],
    'order' => [
        'first' => ['label' => 'First'],
        'last' => ['label' => 'Last'],
        'none' => ['label' => 'As placed'],
        '1' => ['label' => '1'],
        '2' => ['label' => '2'],
        '3' => ['label' => '3'],
        '4' => ['label' => '4'],
        '5' => ['label' => '5'],
        '6' => ['label' => '6'],
        '7' => ['label' => '7'],
        '8' => ['label' => '8'],
        '9' => ['label' => '9'],
        '10' => ['label' => '10'],
        '11' => ['label' => '11'],
        '12' => ['label' => '12'],
    ],
    'flexGrow' => [
        'grow' => ['label' => 'Grow'],
        'fill' => ['label' => 'Fill'],
        'none' => ['label' => 'None'],
        'auto' => ['label' => 'Auto'],
        'fixed' => ['label' => 'Fixed'],
    ],
    'flexShrink' => [
        'shrink-0' => ['label' => 'Don’t shrink'],
        'shrink' => ['label' => 'Shrink'],
    ],
    'borderRadius' => $radius,
    'borderRadiusTopLeft' => $radius,
    'borderRadiusTopRight' => $radius,
    'borderRadiusBottomRight' => $radius,
    'borderRadiusBottomLeft' => $radius,
    'formRadius' => array_intersect_key($radius, array_flip(['none', 'sm', 'md', 'lg', 'full'])),
    'borderWidth' => $borderWidths,
    'borderWidthY' => $borderWidths,
    'borderWidthX' => $borderWidths,
    'borderWidthTop' => $borderWidths,
    'borderWidthRight' => $borderWidths,
    'borderWidthBottom' => $borderWidths,
    'borderWidthLeft' => $borderWidths,
    'outlineWidth' => $borderWidths,
    'outlineInset' => [
        'none' => ['label' => 'None'],
        'thin' => ['label' => 'Inside 1px'],
        'medium' => ['label' => 'Inside 2px'],
        'thick' => ['label' => 'Inside 4px'],
        'out-thin' => ['label' => 'Outside 1px'],
        'out-medium' => ['label' => 'Outside 2px'],
        'out-thick' => ['label' => 'Outside 4px'],
    ],
    'borderStyle' => [
        'solid' => ['label' => 'Solid'],
        'dashed' => ['label' => 'Dashed'],
        'dotted' => ['label' => 'Dotted'],
        'double' => ['label' => 'Double'],
    ],
    'boxShadow' => [
        'none' => ['label' => 'None'],
        'sm' => ['label' => 'Small'],
        'md' => ['label' => 'Medium'],
        'lg' => ['label' => 'Large'],
        'xl' => ['label' => 'XL'],
        '2xl' => ['label' => '2XL'],
        'inner' => ['label' => 'Inner'],
    ],
    'objectFit' => [
        'cover' => ['label' => 'Cover'],
        'contain' => ['label' => 'Contain'],
        'fill' => ['label' => 'Stretch'],
        'none' => ['label' => 'Original size'],
    ],
    'objectPosition' => [
        'center' => ['label' => 'Center'],
        'top' => ['label' => 'Top'],
        'bottom' => ['label' => 'Bottom'],
        'left' => ['label' => 'Left'],
        'right' => ['label' => 'Right'],
        'top-left' => ['label' => 'Top left'],
        'top-right' => ['label' => 'Top right'],
        'bottom-left' => ['label' => 'Bottom left'],
        'bottom-right' => ['label' => 'Bottom right'],
    ],
    'transformOrigin' => [
        'center' => ['label' => 'Center'],
        'top' => ['label' => 'Top'],
        'bottom' => ['label' => 'Bottom'],
        'left' => ['label' => 'Left'],
        'right' => ['label' => 'Right'],
        'top-left' => ['label' => 'Top left'],
        'top-right' => ['label' => 'Top right'],
        'bottom-left' => ['label' => 'Bottom left'],
        'bottom-right' => ['label' => 'Bottom right'],
    ],
    'bgSize' => [
        'cover' => ['label' => 'Cover'],
        'contain' => ['label' => 'Contain'],
        'auto' => ['label' => 'Original size'],
    ],
    'bgPosition' => [
        'top-left' => ['label' => 'Top left'],
        'top' => ['label' => 'Top'],
        'top-right' => ['label' => 'Top right'],
        'left' => ['label' => 'Left'],
        'center' => ['label' => 'Center'],
        'right' => ['label' => 'Right'],
        'bottom-left' => ['label' => 'Bottom left'],
        'bottom' => ['label' => 'Bottom'],
        'bottom-right' => ['label' => 'Bottom right'],
    ],
    'bgRepeat' => [
        'no-repeat' => ['label' => 'No repeat'],
        'repeat' => ['label' => 'Repeat'],
        'repeat-x' => ['label' => 'Repeat X'],
        'repeat-y' => ['label' => 'Repeat Y'],
    ],
    'hoverEffect' => [
        'fill-slide' => ['label' => 'Fill slide'],
        'icon-slide' => ['label' => 'Icon slide'],
        'text-swap' => ['label' => 'Text swap'],
        'still' => ['label' => 'None'],
    ],
    'linkHoverEffect' => [
        'underline-slide' => ['label' => 'Underline slide'],
        'underline-rise' => ['label' => 'Underline rise'],
        'icon-slide' => ['label' => 'Icon slide'],
        'text-swap' => ['label' => 'Text swap'],
        'still' => ['label' => 'None'],
    ],
    'containerType' => [
        'normal' => ['label' => 'No'],
        'width' => ['label' => 'By its width'],
    ],
    'scaleX' => [
        'normal' => ['label' => 'As drawn'],
        'mirrored' => ['label' => 'Mirrored'],
    ],
    'scaleY' => [
        'normal' => ['label' => 'As drawn'],
        'mirrored' => ['label' => 'Mirrored'],
    ],
    'fxOrigin' => [
        'left' => ['label' => 'Left'],
        'center' => ['label' => 'Center'],
        'right' => ['label' => 'Right'],
        'top' => ['label' => 'Top'],
        'bottom' => ['label' => 'Bottom'],
    ],
    'fxDistance' => $labels(['-2', '-1', '-0.5', '0.5', '1', '1.5', '2', '3', '4'], $length),
    'fxGap' => $labels(['0', '0.5', '1', '1.5', '2', '3', '4'], $length),
    'fxDuration' => $labels(['75', '100', '150', '200', '300', '350', '500', '700', '1000'], $ms),
    'fxEase' => [
        'linear' => ['label' => 'Linear'],
        'in' => ['label' => 'Ease in'],
        'out' => ['label' => 'Ease out'],
        'in-out' => ['label' => 'Ease in and out'],
        'swift' => ['label' => 'Swift'],
    ],
    'transition' => [
        'none' => ['label' => 'None'],
        'auto' => ['label' => 'Only what changes'],
        'default' => ['label' => 'Default'],
        'colors' => ['label' => 'Colors'],
        'opacity' => ['label' => 'Opacity'],
        'shadow' => ['label' => 'Shadow'],
        'transform' => ['label' => 'Transform'],
        'all' => ['label' => 'All'],
    ],
    'transitionDuration' => ['fast' => ['label' => 'Brand fast'], 'base' => ['label' => 'Brand base'], 'slow' => ['label' => 'Brand slow']] + $labels(['75', '100', '150', '200', '300', '500', '700', '1000'], $ms),
    'transitionEase' => [
        'brand-out' => ['label' => 'Brand ease out'],
        'brand-in-out' => ['label' => 'Brand ease in and out'],
        'linear' => ['label' => 'Linear'],
        'in' => ['label' => 'Ease in'],
        'out' => ['label' => 'Ease out'],
        'in-out' => ['label' => 'Ease in and out'],
        'overshoot' => ['label' => 'Overshoot'],
    ],
    'transitionDelay' => $labels(['0', '75', '100', '150', '200', '300', '500', '700', '1000'], $ms),
    'opacity' => $labels(['0', '5', '10', '20', '25', '30', '40', '50', '60', '70', '75', '80', '90', '95', '100'], $percent),
    'blur' => $blur,
    'backdropBlur' => $blur,
    'backdropSaturate' => $labels(['0', '50', '100', '150', '200'], $percent),
    'fadeLeft' => $fades,
    'fadeRight' => $fades,
    'scale' => $labels(['0', '50', '75', '90', '95', '97', '100', '105', '110', '125', '150'], $percent),
    'rotate' => $labels(['-180', '-90', '-45', '-12', '-6', '-3', '-2', '-1', '0', '1', '2', '3', '6', '12', '45', '90', '180'], $degrees),
    'translateX' => $labels($translate, $length),
    'translateY' => $labels($translate, $length),
    'overflow' => [
        'visible' => ['label' => 'Visible'],
        'hidden' => ['label' => 'Hidden'],
        'auto' => ['label' => 'Auto'],
        'scroll' => ['label' => 'Scroll'],
        'clip' => ['label' => 'Clip'],
    ],
    'overflowY' => [
        'visible' => ['label' => 'Visible'],
        'auto' => ['label' => 'Auto'],
        'hidden' => ['label' => 'Hidden'],
        'scroll' => ['label' => 'Scroll'],
        'clip' => ['label' => 'Clip'],
    ],
    'position' => [
        'static' => ['label' => 'Static'],
        'relative' => ['label' => 'Relative'],
        'absolute' => ['label' => 'Absolute'],
        'fixed' => ['label' => 'Fixed'],
        'sticky' => ['label' => 'Sticky'],
    ],
    'top' => [
        'header' => ['label' => 'Below the header'],
    ],
    'isolation' => [
        'isolate' => ['label' => 'Isolate'],
        'auto' => ['label' => 'Auto'],
    ],
    'zIndex' => [
        '-10' => ['label' => 'Behind'],
        'auto' => ['label' => 'Auto'],
    ],
    'cssVisibility' => [
        'visible' => ['label' => 'Visible'],
        'invisible' => ['label' => 'Invisible, keeps its space'],
        'screen-reader' => ['label' => 'Screen readers only'],
    ],
    'pointerEvents' => [
        'auto' => ['label' => 'Auto'],
        'none' => ['label' => 'None, lets the pointer through'],
    ],
    'userSelect' => [
        'auto' => ['label' => 'Auto'],
        'none' => ['label' => 'None'],
        'text' => ['label' => 'Text'],
        'all' => ['label' => 'All at once'],
    ],
    'touchAction' => [
        'auto' => ['label' => 'Auto'],
        'none' => ['label' => 'None'],
        'manipulation' => ['label' => 'Pan and zoom'],
        'pan-x' => ['label' => 'Pan sideways'],
        'pan-y' => ['label' => 'Pan up and down'],
        'pan-y-zoom' => ['label' => 'Pan up and down, zoom'],
    ],
    'buttonWidth' => [
        'auto' => ['label' => 'Auto'],
        'full' => ['label' => 'Full'],
    ],
    'contentAlign' => [
        'start' => ['label' => 'Start', 'icon' => 'align-left'],
        'center' => ['label' => 'Center', 'icon' => 'align-center'],
        'end' => ['label' => 'End', 'icon' => 'align-right'],
        'between' => ['label' => 'Between', 'icon' => 'justify-between'],
    ],
    'underlineThickness' => [
        'thin' => ['label' => 'Thin'],
        'medium' => ['label' => 'Medium'],
        'thick' => ['label' => 'Thick'],
    ],
    'underlinePosition' => [
        'below' => ['label' => 'Below'],
        'baseline' => ['label' => 'Baseline'],
        'through' => ['label' => 'Through'],
    ],
    'underlineOpacity' => [
        'solid' => ['label' => '100%'],
        'medium' => ['label' => '70%'],
        'light' => ['label' => '50%'],
        'faint' => ['label' => '30%'],
    ],
    'placeItems' => ['start' => ['label' => 'Start'], 'center' => ['label' => 'Center'], 'end' => ['label' => 'End'], 'stretch' => ['label' => 'Stretch']],
    'justifyItems' => ['start' => ['label' => 'Start'], 'center' => ['label' => 'Center'], 'end' => ['label' => 'End'], 'stretch' => ['label' => 'Stretch']],
    'placeSelf' => ['auto' => ['label' => 'Auto'], 'start' => ['label' => 'Start'], 'center' => ['label' => 'Center'], 'end' => ['label' => 'End'], 'stretch' => ['label' => 'Stretch']],
    'justifySelf' => ['auto' => ['label' => 'Auto'], 'start' => ['label' => 'Start'], 'center' => ['label' => 'Center'], 'end' => ['label' => 'End'], 'stretch' => ['label' => 'Stretch']],
    'gridRows' => ['1fr' => ['label' => 'Fill (1fr)'], '0fr' => ['label' => 'Collapsed (0fr)']],
    'transitionBehavior' => ['normal' => ['label' => 'At once'], 'discrete' => ['label' => 'Transition']],
    'gridFlow' => ['row' => ['label' => 'Rows'], 'col' => ['label' => 'Columns'], 'dense' => ['label' => 'Dense'], 'row-dense' => ['label' => 'Rows, dense'], 'col-dense' => ['label' => 'Columns, dense']],
    'fontStyle' => ['italic' => ['label' => 'Italic'], 'normal' => ['label' => 'Normal']],
    'fontVariantNumeric' => [
        'normal' => ['label' => 'Normal'], 'tabular' => ['label' => 'Same width'], 'proportional' => ['label' => 'Proportional'],
        'lining' => ['label' => 'Lining'], 'oldstyle' => ['label' => 'Old style'], 'slashed-zero' => ['label' => 'Slashed zero'], 'ordinal' => ['label' => 'Ordinal'],
    ],
    'textUnderlineOffset' => ['auto' => ['label' => 'Auto'], '1' => ['label' => '1 px'], '2' => ['label' => '2 px'], '4' => ['label' => '4 px'], '8' => ['label' => '8 px']],
    'willChange' => ['auto' => ['label' => 'Auto'], 'scroll' => ['label' => 'Scroll'], 'contents' => ['label' => 'Contents'], 'transform' => ['label' => 'Transform']],
    'textOverflow' => ['truncate' => ['label' => 'Truncate'], 'ellipsis' => ['label' => 'Ellipsis'], 'clip' => ['label' => 'Clip']],
    'textBalance' => ['wrap' => ['label' => 'Wrap'], 'balance' => ['label' => 'Balance'], 'pretty' => ['label' => 'Pretty']],
    'sceneTrigger' => ['hover' => ['label' => 'On hover'], 'item' => ['label' => 'On its item\'s hover']],
    'svgFill' => ['current' => ['label' => 'Text color'], 'none' => ['label' => 'None']] + $inkNames,
    'svgStroke' => ['current' => ['label' => 'Text color'], 'none' => ['label' => 'None']] + $inkNames,
    'fxFill' => $inkNames + $surfaceNames,
    'formAccent' => $inkNames + $surfaceNames,
    'formAccentHover' => $inkNames + $surfaceNames,
    'formEdge' => $inkNames + $surfaceNames,
    'formFocus' => $inkNames + $surfaceNames,
    'formButtonText' => $inkNames,
    'formHeading' => $inkNames,
    'formText' => $inkNames,
    'formMuted' => $inkNames,
    'formLink' => $inkNames,
    'formLinkHover' => $inkNames,
    'cursor' => [
        'default' => ['label' => 'Default'],
        'pointer' => ['label' => 'Pointer'],
        'not-allowed' => ['label' => 'Not allowed'],
        'auto' => ['label' => 'Auto'],
        'text' => ['label' => 'Text'],
        'move' => ['label' => 'Move'],
        'grab' => ['label' => 'Grab'],
        'grabbing' => ['label' => 'Grabbing'],
    ],
    // The panel review (2026-11-28): every value a person reads by its name, every number with its unit.
    'imageWidth' => $sizesOf(['auto', 'full', 'screen', 'fit', 'min', 'max', '1/5', '1/4', '1/3', '2/5', '1/2', '2/3', '3/4', '4/5']),
    'imageHeight' => $sizesOf(['auto', 'full', 'screen', 'dvh', 'svh', 'fit', 'min', 'max', '1/2', '1/3', '2/3', '3/4']),
    'minWidth' => $sizesOf(['auto', 'full', 'fit', 'min', 'max', '1/4', '1/3', '1/2']),
    'minHeight' => $sizesOf(['auto', 'full', 'screen', 'dvh', 'svh', 'fit']),
    'maxHeight' => $sizesOf(['none', 'full', 'screen', 'dvh', 'svh', 'fit', '1/2']),
    'maxWidth' => ['section' => ['label' => 'Content width'], 'full' => ['label' => 'Full'], 'none' => ['label' => 'None']],
    'size' => $sizesOf(['auto', 'full', 'fit', 'min', 'max', '1/2', '1/3', '2/3', '1/4', '3/4', '3/5']),
    'flexBasis' => $sizesOf(['auto', 'full', '1/2', '1/3', '2/3', '1/4', '3/4']),
    'wordBreak' => [
        'normal' => ['label' => 'Normal'],
        'words' => ['label' => 'Break long words'],
        'anywhere' => ['label' => 'Break anywhere'],
        'all' => ['label' => 'Break all'],
        'keep' => ['label' => 'Keep words'],
    ],
    'verticalAlign' => [
        'baseline' => ['label' => 'Baseline'],
        'top' => ['label' => 'Top'],
        'middle' => ['label' => 'Middle'],
        'bottom' => ['label' => 'Bottom'],
        'text-top' => ['label' => 'Text top'],
        'text-bottom' => ['label' => 'Text bottom'],
    ],
    'listStyleType' => ['none' => ['label' => 'None'], 'disc' => ['label' => 'Bullets'], 'decimal' => ['label' => 'Numbers']],
    'listStylePosition' => ['outside' => ['label' => 'Outside'], 'inside' => ['label' => 'Inside']],
    'outlineStyle' => [
        'solid' => ['label' => 'Solid'],
        'dashed' => ['label' => 'Dashed'],
        'dotted' => ['label' => 'Dotted'],
        'hidden' => ['label' => 'Hidden'],
        'none' => ['label' => 'None'],
    ],
    'placeContent' => [
        'start' => ['label' => 'Start'],
        'center' => ['label' => 'Center'],
        'end' => ['label' => 'End'],
        'between' => ['label' => 'Space between'],
        'around' => ['label' => 'Space around'],
        'evenly' => ['label' => 'Space evenly'],
        'stretch' => ['label' => 'Stretch'],
    ],
    'contain' => [
        'none' => ['label' => 'None'],
        'inline-size' => ['label' => 'Inline size'],
        'layout' => ['label' => 'Layout'],
        'paint' => ['label' => 'Paint'],
        'content' => ['label' => 'Content'],
    ],
    'tableLayout' => ['auto' => ['label' => 'Auto'], 'fixed' => ['label' => 'Fixed']],
    'borderCollapse' => ['collapse' => ['label' => 'Shared'], 'separate' => ['label' => 'Separate']],
    'skewX' => $labels(['-12', '-6', '-3', '0', '3', '6', '12'], $degrees),
    'skewY' => $labels(['-12', '-6', '-3', '0', '3', '6', '12'], $degrees),
    'svgStrokeWidth' => ['0' => ['label' => 'None'], '1' => ['label' => '1 px'], '1.5' => ['label' => '1.5 px'], '2' => ['label' => '2 px'], '3' => ['label' => '3 px']],
    'lineClamp' => ['1' => ['label' => '1 line']] + $labels(['2', '3', '4', '5', '6'], static fn (string $key): string => "{$key} lines") + ['none' => ['label' => 'None']],
    'gridCols' => ['1' => ['label' => '1 column']] + $labels(['2', '3', '4', '5'], static fn (string $key): string => "{$key} columns"),
    'colSpan' => ['full' => ['label' => 'Full row'], 'auto' => ['label' => 'Auto']],
    'colStart' => ['auto' => ['label' => 'Auto']],
    'rowSpan' => ['full' => ['label' => 'Full column'], 'auto' => ['label' => 'Auto']],
    'rowStart' => ['auto' => ['label' => 'Auto']],
    'indent' => $labels(['1em', '1.5em', '2em'], static fn (string $key): string => str_replace('em', ' em', $key)),
];
