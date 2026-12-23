<?php

// Allowed groups per node profile, the base of a manifest node's allowedGroups (docs/specs/P2-CONTRACTS.md §1.1).
// The panel shows a node's groups in registry order, so a list's order carries no meaning.
//
// Each tag:*, button and link list starts with the controls its node type had in v1 (each hover twin replaced by
// its base group, whose hover state it was). tag:h5 and tag:h6 take tag:h4's (P12), and tag:hr, which v1 lacked, is
// a divider drawn with a border or a sized background, plus margins. The P1 residue decisions
// (docs/internal/records/P1-RESIDUE-DECISIONS.md) follow, marked inline:
// - R4: an existing group a profile lacked, each justified by the per-node dry-run rows noted inline.
// - R3: the new groups join the profiles where their companion group already is:
//   - the per-side border widths (borderSide until 2.5.0) join every profile with borderWidth;
//   - minHeight joins the box profiles with imageHeight, except tag:img and tag:hr;
//   - aspectRatio joins the box profiles with imageHeight, except tag:nav and tag:hr;
//   - spaceY joins every profile with gapY: the block containers that stack children;
//   - transition and transitionDuration join every profile with a hover effect.
//
// The loop below the lists then joins the later groups by the same kind of rule. P7 (docs/specs/P7-EDITOR-UX.md),
// which also removed imageHoverEffect from tag:img:
// - borderStyle joins every profile with borderWidth; borderRadius joins the ones of them that lack it;
//   the four corner radii join every profile with borderRadius.
// - boxShadow, blur, backdropBlur, backdropSaturate and the transforms join every profile except tag:hr; opacity joins all.
// - transitionEase and transitionDelay join every profile with transition.
// - imageWidth and imageHeight join every profile that lacks them; maxWidth every one that lacks it except
//   the button and link profiles, which size with buttonWidth; minWidth and maxHeight join every profile
//   except tag:hr.
// - overflow and the background image groups join the box containers.
// J3, J4b, J8 and the Figma importer add theirs the same way, each with its reason beside it. RegistryDataTest
// checks every rule.

$profiles = [
    'tag:h1' => [
        'textSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing', 'textAlign', 'textColor', 'bgColor',
        'borderWidth', 'borderColor', 'hoverEffect', 'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
        'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'marginX',
        'marginY', 'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'transition', 'transitionDuration',
    ],
    'tag:h2' => [
        'textSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing', 'textAlign', 'textColor', 'bgColor',
        'borderWidth', 'borderColor', 'hoverEffect', 'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
        'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'marginX',
        'marginY', 'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'transition', 'transitionDuration',
    ],
    'tag:h3' => [
        'textSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing', 'textAlign', 'textColor', 'bgColor',
        'borderWidth', 'borderColor', 'hoverEffect', 'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
        'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'marginX',
        'marginY', 'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'transition', 'transitionDuration',
    ],
    'tag:h4' => [
        'textSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing', 'textAlign', 'textColor', 'bgColor',
        'borderWidth', 'borderColor', 'hoverEffect', 'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
        'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'marginX',
        'marginY', 'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'transition', 'transitionDuration',
    ],
    'tag:p' => [
        'textSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing', 'textAlign', 'textColor', 'alignItems',
        'containerDisplay', 'centerX', 'bgColor', 'borderWidth', 'borderColor', 'hoverEffect', 'paddingAll', 'paddingTop',
        'paddingRight', 'paddingBottom', 'paddingLeft', 'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight',
        'marginBottom', 'marginLeft', 'marginX', 'marginY', 'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'transition', 'transitionDuration',
    ],
    'tag:a' => [
        'borderRadius', 'borderWidth', 'borderColor', 'bgColor', 'textColor', 'hoverEffect',
        'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'transition', 'transitionDuration',
    ],
    'tag:section' => [
        'maxWidth', 'centerX', 'imageWidth', 'imageHeight', 'alignItems', 'containerDisplay', 'flexDirection', 'justifyContent',
        'flexWrap', 'gridCols', 'bgColor', 'borderWidth', 'borderColor', 'textSize', 'fontWeight', 'lineHeight',
        'textTransform', 'letterSpacing', 'textAlign', 'textColor', 'hoverEffect', 'paddingAll', 'paddingTop', 'paddingRight',
        'paddingBottom', 'paddingLeft', 'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight', 'marginBottom',
        'marginLeft', 'marginX', 'marginY', 'gap', 'gapX', 'gapY', 'alignSelf', 'order',
        'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'minHeight', 'aspectRatio', 'spaceY', 'spaceX', 'transition', 'transitionDuration',
    ],
    'tag:div' => [
        'maxWidth', 'centerX', 'alignItems', 'containerDisplay', 'flexDirection', 'justifyContent', 'flexWrap', 'gridCols',
        'imageWidth', 'imageHeight', 'bgColor', 'textSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing',
        'textColor', 'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'paddingX', 'paddingY',
        'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'marginX', 'marginY', 'textAlign',
        'borderRadius', 'borderWidth', 'borderColor', 'hoverEffect', 'gap', 'gapX', 'gapY', 'alignSelf',
        'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'minHeight', 'aspectRatio', 'spaceY', 'spaceX', 'transition', 'transitionDuration',
    ],
    'tag:article' => [
        'maxWidth', 'centerX', 'alignItems', 'containerDisplay', 'flexDirection', 'justifyContent', 'flexWrap', 'gridCols',
        'imageWidth', 'imageHeight', 'bgColor', 'textSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing',
        'textColor', 'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'paddingX', 'paddingY',
        'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'marginX', 'marginY', 'textAlign',
        'borderRadius', 'borderWidth', 'borderColor', 'hoverEffect', 'gap', 'gapX', 'gapY', 'alignSelf',
        'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'minHeight', 'aspectRatio', 'spaceY', 'spaceX', 'transition', 'transitionDuration',
    ],
    'tag:span' => [
        'maxWidth', 'centerX', 'alignItems', 'justifyContent', 'containerDisplay', 'imageWidth', 'imageHeight', 'bgColor',
        'textSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing', 'textColor', 'paddingAll', 'paddingTop',
        'paddingRight', 'paddingBottom', 'paddingLeft', 'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight',
        'marginBottom', 'marginLeft', 'marginX', 'marginY', 'textAlign', 'borderRadius', 'borderWidth', 'borderColor',
        'hoverEffect', 'gap', 'alignSelf', 'order', 'flexShrink',
        // P2: flexGrow, the one item group the v1 list lacked; chips render as span (heading fragment default).
        'flexGrow',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'minHeight', 'aspectRatio', 'transition', 'transitionDuration',
    ],
    'tag:img' => [
        'imageHeight', 'imageWidth', 'objectFit', 'objectPosition', 'borderRadius', 'bgColor', 'borderWidth', 'borderColor',
        'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R4: marginBottom, centerX (columns.icon mb-[--fl-spacing-md] mx-auto; feature.feature_image).
        'marginBottom', 'centerX',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'aspectRatio', 'transition', 'transitionDuration',
    ],
    'tag:footer' => [
        'bgColor', 'borderWidth', 'borderColor', 'hoverEffect', 'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom',
        'paddingLeft', 'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft',
        'marginX', 'marginY', 'gap', 'gapX', 'gapY', 'alignSelf', 'order', 'flexGrow',
        'flexShrink',
        // The root lays out what sits beside its container: the footer's image panel (Footer › Split with image).
        'containerDisplay', 'flexDirection', 'alignItems', 'justifyContent',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'spaceY', 'spaceX', 'transition', 'transitionDuration',
    ],
    'tag:nav' => [
        'containerDisplay', 'alignItems', 'justifyContent', 'bgColor', 'textColor', 'borderWidth', 'borderColor', 'hoverEffect',
        'imageWidth', 'imageHeight', 'zIndex', 'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
        'paddingX', 'paddingY', 'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'marginX',
        'marginY', 'gap', 'gapX', 'gapY', 'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'minHeight', 'spaceY', 'spaceX', 'transition', 'transitionDuration',
    ],
    'tag:button' => [
        'borderRadius', 'borderWidth', 'borderColor', 'bgColor', 'textColor', 'hoverEffect',
        'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'transition', 'transitionDuration',
    ],
    'tag:hr' => [
        'borderWidth', 'borderColor', 'bgColor', 'imageWidth', 'imageHeight', 'maxWidth', 'centerX',
        'marginAll', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'marginX', 'marginY',
        'alignSelf', 'order', 'flexGrow', 'flexShrink',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
    ],
    'button' => [
        'borderRadius', 'borderWidth', 'borderColor', 'buttonWidth', 'contentAlign', 'marginAll',
        'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'alignSelf', 'order', 'flexGrow', 'flexShrink',
        'alignItems', 'textColor', 'textSize', 'fontWeight', 'gap', 'cursor', 'containerDisplay', 'bgColor',
        'imageWidth', 'imageHeight', 'hoverEffect', 'textDecoration', 'textDecorationThickness', 'textDecorationColor',
        // R4: padding (content.content_button px-10 py-4; entries.entries_load_more, hero_carousel.buttons).
        'paddingX', 'paddingY', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
        // R3 groups.
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'minHeight', 'aspectRatio', 'transition', 'transitionDuration',
    ],
    'link' => [
        'textColor', 'bgColor', 'borderRadius', 'linkHoverEffect', 'underlineThickness', 'underlineColor', 'underlinePosition', 'underlineOpacity',
        'paddingAll', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'textSize', 'fontWeight', 'cursor',
        'containerDisplay', 'alignItems', 'paddingX', 'paddingY',
        // R4: textDecoration (footer.column_link hover:underline); textAlign, imageWidth (faqs.faq_question text-left w-full).
        'textDecoration', 'textAlign', 'imageWidth',
        // P15: the outline a focus ring replaces (the FAQ question).
        'outlineStyle',
        // R3 groups.
        'transition', 'transitionDuration',
    ],
];

// P12 (docs/specs/P12-HEADING-TAGS.md): every heading level takes the same groups, so a text whose tag is chosen
// keeps its controls whatever level it takes.
$profiles['tag:h5'] = $profiles['tag:h4'];
$profiles['tag:h6'] = $profiles['tag:h4'];
// A video slot's media (the video fragment) is sized, fitted and framed as an image is, so it takes tag:img's groups.
$profiles['tag:video'] = $profiles['tag:img'];

$boxes = ['tag:section', 'tag:div', 'tag:article', 'tag:span', 'tag:footer', 'tag:nav'];
$sized = ['tag:a', 'tag:button', 'button', 'link'];

// Pre:  $list is a profile's group list
// Post: returns $list with $group appended when it is not there yet
$add = static fn (array $list, string $group): array => in_array($group, $list, true) ? $list : [...$list, $group];

foreach ($profiles as $name => $list) {
    $hasBorder = in_array('borderWidth', $list, true);
    if ($hasBorder) {
        $list = $add($list, 'borderStyle');
        $list = $add($list, 'borderRadius');
    }
    if (in_array('borderRadius', $list, true)) {
        foreach (['borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft'] as $corner) {
            $list = $add($list, $corner);
        }
    }
    foreach ($name === 'tag:hr' ? ['opacity'] : ['boxShadow', 'opacity', 'blur', 'backdropBlur', 'backdropSaturate', 'scale', 'rotate', 'translateX', 'translateY'] as $group) {
        $list = $add($list, $group);
    }
    if (in_array('transition', $list, true)) {
        $list = $add($list, 'transitionEase');
        $list = $add($list, 'transitionDelay');
        $list = $add($list, 'transitionBehavior');
    }
    $list = $add($list, 'imageWidth');
    $list = $add($list, 'imageHeight');
    if (!in_array($name, $sized, true)) {
        $list = $add($list, 'maxWidth');
    }
    if ($name !== 'tag:hr') {
        $list = $add($list, 'minWidth');
        $list = $add($list, 'maxHeight');
    }
    // Every box may be capped and centred (maxWidth, centerX): a global's root holds the page's container too
    // (docs/specs/LAYOUT.md). It may also set its background's tone for the colours inside it (ground,
    // resources/css/grounds.css).
    if (in_array($name, $boxes, true)) {
        foreach (['overflow', 'bgSize', 'bgPosition', 'bgRepeat', 'centerX', 'ground'] as $group) {
            $list = $add($list, $group);
        }
    }
    // The Brand text style (docs/specs/BRAND-TOKENS.md §3) joins every profile with textSize, whose values are its overrides.
    if (in_array('textSize', $list, true)) {
        $list = $add($list, 'textStyle');
    }
    // J4b (docs/figma/J4B-LAYOUT.md §6): the fluid text size joins every profile with textSize but the button
    // and link ones: a style preset's root is the button, which a size container would collapse. J8
    // (docs/internal/figma/J8-FIDELITY.md §5): so do a text box's vertical alignment and its wrapping, since a button's
    // label belongs to its style preset.
    if (in_array('textSize', $list, true) && !in_array($name, ['button', 'link'], true)) {
        $list = $add($list, 'textScale');
        $list = $add($list, 'textAlignY');
        $list = $add($list, 'textWrap');
    }
    // J4b (docs/figma/J4B-LAYOUT.md): the space between children joins every profile with gap, the flex
    // containers, and the horizontal overflow every profile with overflow, the box containers.
    if (in_array('gap', $list, true)) {
        $list = $add($list, 'spaceX');
        $list = $add($list, 'spaceY');
    }
    if (in_array('overflow', $list, true)) {
        $list = $add($list, 'overflowX');
    }
    // The Figma importer (docs/figma/CONTRACTS.md §4, 2026-10-24): the outline joins every profile with a border
    // colour, since a Figma stroke over the content draws as one, and so does the stroke on some sides (P14).
    if (in_array('borderColor', $list, true)) {
        foreach (['outlineWidth', 'outlineInset', 'outlineColor', 'stroke'] as $group) {
            $list = $add($list, $group);
        }
    }
    // P15 (docs/specs/P15-EVERY-VALUE.md): every value a component renders is a preset value, so each new group joins the
    // profiles of its companion: an item's place in a flex or grid parent where it grows, a grid's own rows, flow and
    // alignment where it has columns, a text's style, truncation, line balance and figures where it has a size, the
    // underline's offset where it has an underline, the outline's style where it has a width, the slant and origin
    // where it rotates, and a hover animation's parts where it takes the animation.
    $companions = [
        'flexGrow' => ['flexBasis', 'placeSelf', 'justifySelf', 'colSpan', 'colStart', 'rowSpan', 'rowStart'],
        'gridCols' => ['placeItems', 'justifyItems', 'placeContent', 'gridRows', 'gridFlow'],
        'textSize' => ['fontStyle', 'textOverflow', 'lineClamp', 'wordBreak', 'textBalance', 'fontVariantNumeric'],
        'textDecoration' => ['textUnderlineOffset'],
        'underlineThickness' => ['textUnderlineOffset'],
        'outlineWidth' => ['outlineStyle'],
        'rotate' => ['skewX', 'skewY', 'transformOrigin', 'scaleX', 'scaleY'],
        'hoverEffect' => ['fxFill', 'fxOrigin', 'fxDistance', 'fxGap', 'fxDuration', 'fxEase'],
        'linkHoverEffect' => ['fxOrigin', 'fxDistance', 'fxGap', 'fxDuration', 'fxEase'],
    ];
    foreach ($companions as $companion => $groups) {
        if (in_array($companion, $list, true)) {
            foreach ($groups as $group) {
                $list = $add($list, $group);
            }
        }
    }
    $profiles[$name] = $list;
}

// The parts of a form (docs/integrations/FORMS-PRESET-LOOK.md, manifest\fragments\FormFragment), joined after the rules
// above: a forms plugin draws their markup, so each lists exactly what its part can take, with no transform or blur:
// the layout parts their gaps, the buttons' row its place, a text its type, a control or a message its box (a
// control's placeholder and caret colours too; a text area adds its resize handle in the fragment).
$sides = ['borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'borderStyle', 'borderColor', 'borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft'];
$padding = ['paddingAll', 'paddingX', 'paddingY', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft'];
$profiles['form:layout'] = ['gap', 'gapX', 'gapY'];
$profiles['form:buttons'] = ['alignSelf', 'justifyContent', 'paddingTop', 'marginTop'];
$profiles['form:text'] = ['textStyle', 'textSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform', 'textColor'];
// An option is a text whose own control the forms plugin may hide: it takes the control's focus ring (Option focus).
$profiles['form:option'] = $profiles['form:text'];
$profiles['form:control'] = [
    'textStyle', 'textSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textColor', 'placeholderColor', 'caretColor', 'bgColor', ...$padding, ...$sides,
    'boxShadow', 'outlineWidth', 'outlineInset', 'outlineColor', 'minHeight', 'opacity', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
];
$profiles['form:box'] = ['textStyle', 'textSize', 'fontWeight', 'textColor', 'bgColor', ...$padding, ...$sides, 'marginBottom'];

// A carousel's dot (docs/specs/CAROUSEL.md, manifest\fragments\CarouselControlsFragment): the mark inside the dot's button,
// whose 24 px target is a node of its own, so it takes its paint, its size and its shape, and the current slide's look.
$profiles['carousel:dot'] = ['bgColor', 'opacity', 'imageWidth', 'imageHeight', ...$sides, 'boxShadow', 'scale', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay'];

// A Section's divider (docs/specs/DIVIDERS.md): a shape at an edge, the background colour its mask cuts, its height, its
// flip and its opacity; the universal groups place it and set its layer. No other element takes a shape.
$profiles['section:divider'] = ['shape', 'shapeRepeat', 'bgColor', 'opacity', 'imageHeight', 'scaleX', 'scaleY'];

// A carousel's viewport, which the visitor drags: a box, which also takes the pressed look (its cursor while dragging),
// and the label a mouse pointer shows over it (cursorLabel).
$profiles['carousel:viewport'] = [...$profiles['tag:div'], 'cursorLabel'];

// A card's link as a whole (docs/specs/CARD-LINK.md): an empty link laid over its card, which a click anywhere on the
// card follows: a link's groups, the universal ones placing it, and the label a mouse pointer shows over it.
$profiles['card:link'] = [...$profiles['tag:a'], 'cursorLabel'];

return $profiles;
