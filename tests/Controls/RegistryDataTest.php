<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\presets\BorderSidesUpgrade;
use celo4ever\fieldslibrary\presets\HoverModelUpgrade;

// Pure, DB-free checks of the v2 control registry source data (src/controls/) against the contract
// (docs/specs/P1-CONTRACTS.md §1): the shape of every group, the rules the profiles and the spacing groups are
// composed by, the metadata of every group, and what each later phase defined. The registry's whole content is
// pinned by schemas/controls.json, which Pest requires to be current, so these checks state rules and the
// decisions behind them rather than repeat the lists.

const FL_RDT_DOMAINS = ['typography', 'color', 'spacing', 'layout', 'position', 'flex', 'border', 'image', 'effects', 'button', 'link', 'interaction', 'form'];

const FL_RDT_GROUP_KEYS = ['label', 'section', 'widget', 'responsive', 'ranges', 'states', 'appearance', 'universal', 'boxModel', 'match', 'visibleWhen', 'aliases', 'animates', 'animatesIn', 'custom', 'values'];

// The groups that take an exact value besides their values (docs/figma/I3B-EXACT-VALUES.md), with its kind and
// class template.
const FL_RDT_CUSTOM = [
    'textSize'                => ['kind' => 'length', 'class' => '[font-size:{v}]'],
    'lineHeight'              => ['kind' => 'ratio', 'class' => 'leading-[{v}]'],
    'letterSpacing'           => ['kind' => 'em', 'class' => 'tracking-[{v}]'],
    'maxWidth'                => ['kind' => 'length', 'class' => 'max-w-[{v}]'],
    'imageWidth'              => ['kind' => 'length', 'class' => 'w-[{v}]'],
    'imageHeight'             => ['kind' => 'length', 'class' => 'h-[{v}]'],
    'minHeight'               => ['kind' => 'length', 'class' => 'min-h-[{v}]'],
    'minWidth'                => ['kind' => 'length', 'class' => 'min-w-[{v}]'],
    'maxHeight'               => ['kind' => 'length', 'class' => 'max-h-[{v}]'],
    'borderRadius'            => ['kind' => 'length', 'class' => 'rounded-[{v}]'],
    'borderRadiusTopLeft'     => ['kind' => 'length', 'class' => 'rounded-tl-[{v}]'],
    'borderRadiusTopRight'    => ['kind' => 'length', 'class' => 'rounded-tr-[{v}]'],
    'borderRadiusBottomRight' => ['kind' => 'length', 'class' => 'rounded-br-[{v}]'],
    'borderRadiusBottomLeft'  => ['kind' => 'length', 'class' => 'rounded-bl-[{v}]'],
    // J4b: a Figma spacing variable's exact value, beyond the scale's 384 px.
    'paddingAll'              => ['kind' => 'length', 'class' => 'p-[{v}]'],
    'paddingY'                => ['kind' => 'length', 'class' => 'py-[{v}]'],
    'paddingX'                => ['kind' => 'length', 'class' => 'px-[{v}]'],
    'paddingTop'              => ['kind' => 'length', 'class' => 'pt-[{v}]'],
    'paddingRight'            => ['kind' => 'length', 'class' => 'pr-[{v}]'],
    'paddingBottom'           => ['kind' => 'length', 'class' => 'pb-[{v}]'],
    'paddingLeft'             => ['kind' => 'length', 'class' => 'pl-[{v}]'],
    'gap'                     => ['kind' => 'length', 'class' => 'gap-[{v}]'],
    'gapX'                    => ['kind' => 'length', 'class' => 'gap-x-[{v}]'],
    'gapY'                    => ['kind' => 'length', 'class' => 'gap-y-[{v}]'],
    // J4b: a Figma locked aspect ratio no registry value draws, and a Scale text's share of the component's width.
    'aspectRatio'             => ['kind' => 'ratio', 'class' => 'aspect-[{v}]'],
    'textScale'               => ['kind' => 'cqw', 'class' => '[font-size:{v}]'],
    // J8 S4: a Figma stroke's exact width, on every side or one axis or side.
    'borderWidth'             => ['kind' => 'length', 'class' => 'border-[{v}]'],
    'borderWidthY'            => ['kind' => 'length', 'class' => 'border-y-[{v}]'],
    'borderWidthX'            => ['kind' => 'length', 'class' => 'border-x-[{v}]'],
    'borderWidthTop'          => ['kind' => 'length', 'class' => 'border-t-[{v}]'],
    'borderWidthRight'        => ['kind' => 'length', 'class' => 'border-r-[{v}]'],
    'borderWidthBottom'       => ['kind' => 'length', 'class' => 'border-b-[{v}]'],
    'borderWidthLeft'         => ['kind' => 'length', 'class' => 'border-l-[{v}]'],
    // A Figma gradient fill, exact (PLAN §27): a background image Tailwind reads from the gradient function.
    'bgColor'                 => ['kind' => 'gradient', 'class' => 'bg-[{v}]'],
    // Line problem #22 (2026-10-24): a Figma drop or inner shadow, exact.
    'boxShadow'               => ['kind' => 'shadow', 'class' => 'shadow-[{v}]'],
    // P14: a Figma stroke on some sides or under a pixel, its widths per side and its colour.
    'stroke'                  => ['kind' => 'stroke', 'class' => 'inset-shadow-[{v}]'],
    // Review A7: a Figma layer's opacity, its blur radii and a prototype's duration, exact.
    'opacity'                 => ['kind' => 'percent', 'class' => 'opacity-[{v}]'],
    'outlineWidth'            => ['kind' => 'length', 'class' => 'outline-[{v}]'],
    'outlineInset'            => ['kind' => 'length', 'class' => '-outline-offset-[{v}]'],
    // P13: a style icon's move on its button's hover, exact and either way.
    'translateX'              => ['kind' => 'offset', 'class' => 'translate-x-[{v}]'],
    'translateY'              => ['kind' => 'offset', 'class' => 'translate-y-[{v}]'],
    'blur'                    => ['kind' => 'length', 'class' => 'blur-[{v}]'],
    'backdropBlur'            => ['kind' => 'length', 'class' => 'backdrop-blur-[{v}]'],
    // 1.15.0: a glass surface's saturation of what shows through it, exact (140%).
    'backdropSaturate'        => ['kind' => 'percent', 'class' => 'backdrop-saturate-[{v}]'],
    'scale'                   => ['kind' => 'percent', 'class' => 'scale-[{v}]'],
    // A background's square tile, its width and height: a texture a small gradient draws, such as a grid of dots.
    'bgSize'                  => ['kind' => 'length', 'class' => 'bg-size-[{v}_{v}]'],
    'transitionDuration'      => ['kind' => 'ms', 'class' => 'motion-safe:duration-[{v}]'],
    'transitionDelay'         => ['kind' => 'ms', 'class' => 'motion-safe:delay-[{v}]'],
    'motionDuration'          => ['kind' => 'ms', 'class' => '[--fl-motion-duration:{v}]'],
    'motionDelay'             => ['kind' => 'ms', 'class' => '[--fl-motion-delay:{v}]'],
    // 2.6.0: an edge fade's exact width.
    'fadeLeft'                => ['kind' => 'length', 'class' => 'mask-l-from-[calc(100%-{v})]'],
    'fadeRight'               => ['kind' => 'length', 'class' => 'mask-r-from-[calc(100%-{v})]'],
    // P15: an inset's exact place either way, in px or in % of the parent.
    'insetAll'                => ['kind' => 'place', 'class' => 'inset-[{v}]'],
    'insetY'                  => ['kind' => 'place', 'class' => 'inset-y-[{v}]'],
    'insetX'                  => ['kind' => 'place', 'class' => 'inset-x-[{v}]'],
    'top'                     => ['kind' => 'place', 'class' => 'top-[{v}]'],
    'right'                   => ['kind' => 'place', 'class' => 'right-[{v}]'],
    'bottom'                  => ['kind' => 'place', 'class' => 'bottom-[{v}]'],
    'left'                    => ['kind' => 'place', 'class' => 'left-[{v}]'],
    // P15: a list's indent, in em of its text; the space between children either way.
    'indent'                  => ['kind' => 'em', 'class' => 'ps-[{v}]'],
    'spaceY'                  => ['kind' => 'offset', 'class' => 'space-y-[{v}]'],
    'spaceX'                  => ['kind' => 'offset', 'class' => 'space-x-[{v}]'],
    // P15: a size, a flex basis, an animation's pace and an SVG stroke's exact width.
    'size'                    => ['kind' => 'length', 'class' => 'size-[{v}]'],
    'flexBasis'               => ['kind' => 'length', 'class' => 'basis-[{v}]'],
    'animationDuration'       => ['kind' => 's', 'class' => '[animation-duration:{v}]'],
    'svgStrokeWidth'          => ['kind' => 'ratio', 'class' => 'stroke-[{v}]'],
    // P15: a hover animation's pace, the distance its icon moves and the gap in its layers.
    'fxDuration'              => ['kind' => 'ms', 'class' => '[--fl-fx-duration:{v}]'],
    'fxDistance'              => ['kind' => 'offset', 'class' => '[--fl-fx-distance:{v}]'],
    'fxGap'                   => ['kind' => 'length', 'class' => '[--fl-fx-gap:{v}]'],
    // P15: an underline's offset in em, which follows the text's size (a rich text's links).
    'textUnderlineOffset'     => ['kind' => 'em', 'class' => 'underline-offset-[{v}]'],
];

const FL_RDT_WIDGETS = ['colorDots', 'alignButtons', 'textSizeList', 'focalGrid', 'toggle', 'sized', 'segmented', 'pills', 'boxModel', 'visibility', 'stroke'];

// Every Tailwind 4 spacing step from 0 to 96 (docs/internal/figma/PLAN.md D6).
const FL_RDT_TAILWIND_SPACING = ['0', 'px', '0.5', '1', '1.5', '2', '2.5', '3', '3.5', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16', '17', '18', '19', '20', '21', '22', '23', '24', '25', '26', '27', '28', '29', '30', '31', '32', '33', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44', '45', '46', '47', '48', '49', '50', '51', '52', '53', '54', '55', '56', '57', '58', '59', '60', '61', '62', '63', '64', '65', '66', '67', '68', '69', '70', '71', '72', '73', '74', '75', '76', '77', '78', '79', '80', '81', '82', '83', '84', '85', '86', '87', '88', '89', '90', '91', '92', '93', '94', '95', '96'];

// The v1 hover twins, folded into the hover state of their base group.
const FL_RDT_HOVER_TWINS = ['textColorHover' => 'textColor', 'bgColorHover' => 'bgColor', 'borderColorHover' => 'borderColor'];

// The appearance groups: the ones a style reference overrides (P1-CONTRACTS §4).
const FL_RDT_APPEARANCE = [
    'textColor', 'bgColor', 'borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft',
    'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'borderStyle',
    'borderColor', 'outlineWidth', 'outlineInset', 'outlineColor', 'stroke', 'linkHoverEffect', 'underlineThickness',
    'underlineColor', 'underlinePosition', 'underlineOpacity', 'placeholderColor', 'caretColor', 'ground', 'shape', 'shapeRepeat',
    'fxFill', 'fxOrigin', 'fxDistance', 'fxGap', 'fxDuration', 'fxEase',
];

// The groups that take no breakpoint: the text decoration, the hover animations and their timing, the transforms,
// the underline bundle and a few fixed layout values. Every other group is responsive (the Figma
// importer's versions need the layout, typography, paint and effect groups per breakpoint, PLAN I2, D6).
const FL_RDT_FIXED = ['sceneTrigger', 'cursorLabel', 'entranceRole', 'hoverRole', 'motionTrigger', 'motionDuration', 'motionDelay', 'motionEase', 'motionIterations', 'motionStagger', 'handOff', 
    'textDecoration', 'textDecorationThickness', 'textDecorationColor', 'centerX', 'containerType', 'bgRepeat',
    'hoverEffect', 'linkHoverEffect', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay', 'transitionBehavior', 'scale', 'rotate',
    'buttonWidth', 'contentAlign', 'underlineThickness', 'underlineColor', 'underlinePosition', 'underlineOpacity', 'cursor',
    'resize', 'ground', 'shape', 'userSelect', 'touchAction', 'fontVariantNumeric', 'textUnderlineOffset', 'willChange',
    'fxFill', 'fxOrigin', 'fxDistance', 'fxGap', 'fxDuration', 'fxEase',
    'formAccent', 'formAccentHover', 'formEdge', 'formFocus', 'formHeading', 'formText', 'formMuted', 'formLink', 'formLinkHover',
    'formButtonText', 'formRadius', 'formTextStyle',
];

// P15: a list item's spacing and border widths take its first and last looks, and only those; the bottom padding also
// takes the room a block makes for its background video's pause control (With a background video).
const FL_RDT_POSITION_STATEFUL = [
    'paddingAll', 'paddingY', 'paddingX', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
    'marginAll', 'marginY', 'marginX', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft',
    'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
];

// The groups that take the interaction states (P7 hover, P10 item hover, P9 component hover, P13 style hover, J6
// active looks).
const FL_RDT_STATEFUL = ['motion', 'textColor', 'textDecorationColor', 'placeholderColor', 'bgColor', 'borderColor', 'outlineColor', 'outlineWidth', 'outlineInset', 'outlineStyle', 'stroke', 'boxShadow', 'opacity', 'blur', 'backdropBlur', 'backdropSaturate', 'scale', 'rotate', 'translateX', 'translateY', 'skewX', 'skewY', 'svgFill', 'svgStroke', 'containerDisplay', 'cssVisibility', 'gridRows', 'pointerEvents', 'cursor', ...FL_RDT_POSITION_STATEFUL, 'flexDirection', 'justifyContent', 'alignItems', 'alignSelf', 'order', 'colStart', 'textAlign', 'insetAll', 'insetY', 'insetX', 'top', 'right', 'bottom', 'left'];

// An alternating list (docs/specs/TIMELINE.md): the groups that lay a list out take an even item's look and an even item's
// inside, besides the position states' spacing and borders (and translateX, beside its hover and runtime states).
const FL_RDT_EVEN_STATEFUL = ['flexDirection', 'justifyContent', 'alignItems', 'alignSelf', 'order', 'colStart', 'textAlign', 'insetAll', 'insetY', 'insetX', 'top', 'right', 'bottom', 'left'];

// P15: a control's pointer events are off while it is disabled, and a carousel's viewport takes its pressed cursor. A
// button shrinks while pressed, and a control's icon may move on its keyboard focus as on its hover (the motion
// standard's press and focus): the transforms take Focus and Pressed, and a link's underline colour takes Focus as it
// takes Hover.
const FL_RDT_OWN_STATES = ['pointerEvents' => ['disabled'], 'cursor' => ['pressed'], 'scale' => ['focus', 'pressed'], 'rotate' => ['focus', 'pressed'], 'translateX' => ['focus', 'pressed'], 'translateY' => ['focus', 'pressed'], 'textDecorationColor' => ['focus']];

// The runtime states (P15): every group that takes the hover, and the display, CSS visibility, grid rows and pointer
// events a panel closes or appears with.
const FL_RDT_RUNTIME_STATES = ['expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current'];
// A layer video lets clicks through while it plays as a loop: the loop state is the pointer events' only.
const FL_RDT_RUNTIME_ONLY = ['containerDisplay', 'cssVisibility', 'gridRows', 'pointerEvents'];

// The timing a node takes of its own while closed (a popup that closes faster than it opens).
const FL_RDT_CLOSED_STATEFUL = ['transitionDuration', 'transitionEase'];

// docs/integrations/FORMS-PRESET-LOOK.md: the form states, on the colours, the outline, the shadow and the opacity a
// control's focus, error or disabled look takes; the outline's width and inset take only them. A button's or a link's
// pressed look takes the same groups (P15).
const FL_RDT_FORM_STATES = ['focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled'];

// A form option's own focus (Option focus): the focus ring's four groups take it beside the form states, and a control's
// focus over a picture (Focus over an image), where a style draws the media ring.
const FL_RDT_RING_STATES = ['focus', 'fieldFocus', 'optionFocus', 'mediaFocus', 'invalid', 'fieldInvalid', 'disabled'];

// The box shadow takes Focus over an image too, the media ring's band.
const FL_RDT_BAND_STATES = ['focus', 'fieldFocus', 'mediaFocus', 'invalid', 'fieldInvalid', 'disabled'];

const FL_RDT_FORM_STATEFUL = ['textColor', 'placeholderColor', 'bgColor', 'borderColor', 'outlineColor', 'boxShadow', 'opacity', 'outlineWidth', 'outlineInset', 'outlineStyle'];

// docs/specs/CAROUSEL.md: the current slide, on what a carousel's dot paints and its scale.
const FL_RDT_CURRENT_SLIDE_STATEFUL = ['bgColor', 'borderColor', 'boxShadow', 'opacity', 'scale'];

const FL_RDT_SECTION_IDS = ['shape', 'typography', 'spacing', 'flex-grid', 'flex-child', 'layout', 'position', 'background', 'image', 'border', 'effects', 'transform', 'heading', 'visibility', 'button', 'icon', 'interactions', 'carousel', 'popup', 'hover-effect', 'motion', 'transition', 'form-theme', 'card-style', 'default'];

// P8 (docs/specs/P8-VISIBILITY.md): the per-breakpoint visibility of every node, the one range and universal group.
const FL_RDT_P8_GROUPS = ['visibility'];

// J8 S4 (docs/figma/J8-STYLES.md): the border width's axes and sides, borderWidth's box-model domain, which
// replaced R3's borderSide in plugin schema 2.5.0 (BorderSidesUpgrade).
const FL_RDT_BORDER_SIDES = [
    'borderWidthY' => ['border-y', 'y'], 'borderWidthX' => ['border-x', 'x'],
    'borderWidthTop' => ['border-t', 'top'], 'borderWidthRight' => ['border-r', 'right'], 'borderWidthBottom' => ['border-b', 'bottom'], 'borderWidthLeft' => ['border-l', 'left'],
];

const FL_RDT_BORDER_SIDE_GROUPS = ['borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft'];

const FL_RDT_P7_CORNERS = ['borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft'];

// Owner decision R3 (docs/internal/records/P1-RESIDUE-DECISIONS.md): groups new in v2, with their metadata. P7 moved
// transition and transitionDuration to the Transition section and gave transition its 'none'.
const FL_RDT_R3_GROUPS = [
    'transition'         => ['section' => 'transition', 'widget' => 'segmented', 'responsive' => false, 'appearance' => false, 'values' => ['none' => 'transition-none', 'auto' => 'motion-safe:transition-[{animated}]', 'default' => 'motion-safe:transition', 'colors' => 'motion-safe:transition-colors', 'opacity' => 'motion-safe:transition-opacity', 'shadow' => 'motion-safe:transition-shadow', 'transform' => 'motion-safe:transition-transform', 'all' => 'motion-safe:transition-all']],
    'transitionDuration' => ['section' => 'transition', 'widget' => 'pills', 'responsive' => false, 'appearance' => false, 'values' => ['fast' => 'motion-safe:duration-[var(--fl-duration-fast)]', 'base' => 'motion-safe:duration-[var(--fl-duration-base)]', 'slow' => 'motion-safe:duration-[var(--fl-duration-slow)]', '75' => 'motion-safe:duration-75', '100' => 'motion-safe:duration-100', '150' => 'motion-safe:duration-150', '200' => 'motion-safe:duration-200', '300' => 'motion-safe:duration-300', '500' => 'motion-safe:duration-500', '700' => 'motion-safe:duration-700', '1000' => 'motion-safe:duration-1000']],
    'aspectRatio'        => ['section' => 'layout', 'widget' => 'pills', 'responsive' => true, 'appearance' => false, 'values' => ['auto' => 'aspect-auto', 'square' => 'aspect-square', 'video' => 'aspect-video', '4/3' => 'aspect-[4/3]', '18/12' => 'aspect-[18/12]']],
    'spaceY'             => ['section' => 'spacing', 'widget' => 'segmented', 'responsive' => true, 'appearance' => false, 'values' => null],
    'spaceX'             => ['section' => 'spacing', 'widget' => 'segmented', 'responsive' => true, 'appearance' => false, 'values' => null],
    'minHeight'          => ['section' => 'layout', 'widget' => 'sized', 'responsive' => true, 'appearance' => false, 'values' => ['auto' => 'min-h-auto', '0' => 'min-h-0', 'full' => 'min-h-full', 'screen' => 'min-h-screen', 'dvh' => 'min-h-dvh', 'svh' => 'min-h-svh', 'fit' => 'min-h-fit', '32' => 'min-h-32', '40' => 'min-h-40', '48' => 'min-h-48', '64' => 'min-h-64', '80' => 'min-h-80', '96' => 'min-h-96', '300px' => 'min-h-[300px]']],
];

// Owner decision R1: every scale-candidate row of the first residue report, as [group, value key, class]; its dark
// overlay is an exact gradient since 2.19.0 (BundlesUpgrade::GRADIENTS).
const FL_RDT_R1_VALUES = [
    ['bgColor', 'primary-600', 'bg-[var(--fl-primary-600)]'], ['bgColor', 'black', 'bg-black'], ['bgColor', 'neutral-600', 'bg-[var(--fl-neutral-600)]'],
    ['bgColor', 'black/40', 'bg-black/40'], ['bgColor', 'primary-50', 'bg-[var(--fl-primary-50)]'], ['bgColor', 'primary-500/10', 'bg-[var(--fl-primary-500)]/10'],
    ['bgColor', 'secondary-100', 'bg-[var(--fl-secondary-100)]'], ['bgColor', 'secondary-50', 'bg-[var(--fl-secondary-50)]'],
    ['textColor', 'white/80', 'text-white/80'], ['textColor', 'primary-600', 'text-[var(--fl-primary-600)]'], ['textColor', 'neutral-500/80', 'text-[var(--fl-neutral-500)]/80'],
    ['textColor', 'white/70', 'text-white/70'], ['textColor', 'amber-400', 'text-amber-400'], ['textColor', 'black', 'text-black'],
    ['textColor', 'primary-300', 'text-[var(--fl-primary-300)]'], ['textColor', 'secondary-200', 'text-[var(--fl-secondary-200)]'], ['textColor', 'secondary-600', 'text-[var(--fl-secondary-600)]'],
    ['textColor', 'white/60', 'text-white/60'], ['textColor', 'white/75', 'text-white/75'], ['textColor', 'white/90', 'text-white/90'],
    ['borderColor', 'neutral-400/30', 'border-[var(--fl-neutral-400)]/30'], ['borderColor', 'neutral-100', 'border-[var(--fl-neutral-100)]'], ['borderColor', 'primary-600', 'border-[var(--fl-primary-600)]'],
    ['textDecorationColor', 'neutral-300', 'decoration-[var(--fl-neutral-300)]'],
    ['imageWidth', '45%', 'w-[45%]'], ['imageWidth', '1/5', 'w-1/5'], ['imageWidth', '100px', 'w-[100px]'], ['imageWidth', '22%', 'w-[22%]'],
    ['imageHeight', '125px', 'h-[125px]'], ['imageHeight', '100px', 'h-[100px]'], ['imageHeight', '600px', 'h-[600px]'], ['imageHeight', '70vh', 'h-[70vh]'],
    ['marginY', '26px', 'my-[26px]'], ['marginLeft', '50%', 'ml-[50%]'], ['gridCols', '5', 'grid-cols-5'],
    ['containerDisplay', 'inline-block', 'inline-block'], ['textSize', 'text-base', 'text-base'], ['flexShrink', 'shrink-0', 'shrink-0'],
];

// Owner decision R4: groups added to a profile, each justified by a per-node dry-run row. tag:span's flexGrow is
// the P2 addition for heading chips (docs/specs/P1-CONTRACTS.md §8.13).
const FL_RDT_R4_PROFILE_ADDITIONS = [
    'button'  => ['paddingX', 'paddingY', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft'],
    'link'    => ['textDecoration', 'textAlign', 'imageWidth'],
    'tag:img' => ['marginBottom', 'centerX'],
    'tag:span' => ['flexGrow'],
];

// Contract §1.3 samples per group: [tokens the match must accept (off-vocabulary values seen in real
// presets and --fl arbitrary forms), tokens of neighbouring groups it must reject].
const FL_RDT_MATCH_SAMPLES = [
    'textStyle'           => [['fl-text-h1', 'fl-text-body-md', 'fl-text-heading-1'], ['text-lg', '[font-size:var(--fl-text-h1--base)]', 'fl-text-', 'fl-text-h1--md', 'fl-mark-accent', 'text-white']],
    'textSize'            => [['text-lg', '[font-size:var(--fl-text-h1--base)]', '[font-size:var(--fl-text-heading-h1-base)]', 'text-[length:var(--fl-text-h2)]', 'text-[18px]'], ['text-white', 'text-center', 'text-[var(--fl-neutral-500)]', 'fl-text-h1', 'fl-text-body-md', 'fl-mark-accent']],
    'fontWeight'          => [['font-black', 'font-[650]'], ['font-sans']],
    'lineHeight'          => [['leading-snug', 'leading-[1.1]', 'leading-6'], ['tracking-wide']],
    'letterSpacing'       => [['tracking-wide', 'tracking-[0.2em]'], ['leading-tight']],
    'textAlign'           => [['text-justify', 'text-start'], ['text-sm', 'text-white']],
    'textColor'           => [['text-white/80', 'text-[var(--fl-neutral-500)]/80', 'text-red-500', 'text-[#0a0a0a]', 'text-[var(--fl-accent-500)]'], ['text-center', 'text-lg', 'text-[length:2rem]', 'text-[18px]']],
    'textDecoration'      => [['line-through', 'overline'], ['underline-offset-4', 'decoration-2']],
    'textDecorationThickness' => [['decoration-8', 'decoration-from-font'], ['decoration-[var(--fl-primary-500)]', 'decoration-white']],
    'textDecorationColor' => [['decoration-[var(--fl-primary-500)]', 'decoration-red-500/50'], ['decoration-2', 'decoration-from-font']],
    'bgColor'             => [['bg-black/40', 'bg-[var(--fl-primary-500)]/10', 'from-black/80', 'via-black/20', 'to-[var(--fl-neutral-800)]', 'bg-linear-to-r', 'bg-red-50'], ['bg-[image:var(--fl-bg)]', 'bg-cover', 'bg-center', 'bg-no-repeat', 'top-4']],
    'paddingAll'          => [['p-7', 'p-[var(--fl-spacing-md)]', 'p-[13px]'], ['pt-4', 'px-4', 'py-[var(--fl-section-py)]']],
    'paddingY'            => [['py-7', 'py-[var(--fl-section-py)]'], ['px-4', 'pt-4']],
    'paddingTop'          => [['pt-[var(--fl-section-py)]', 'pt-13', 'pt-[5px]'], ['pb-4', 'p-4']],
    'marginTop'           => [['-mt-4', 'mt-[var(--fl-spacing-xs)]', 'mt-[5px]'], ['mb-4', 'm-4']],
    'marginX'             => [['mx-[var(--fl-section-px)]', '-mx-4', 'mx-7'], ['mx-auto', 'my-4']],
    'centerX'             => [['mx-auto'], ['mx-4', 'my-auto']],
    'gap'                 => [['gap-7', 'gap-[var(--fl-spacing-md)]'], ['gap-x-4', 'gap-y-[var(--fl-spacing-sm)]']],
    'gapX'                => [['gap-x-7', 'gap-x-[var(--fl-spacing-md)]'], ['gap-4', 'gap-y-4']],
    'maxWidth'            => [['max-w-prose', 'max-w-[90%]', 'max-w-screen-xl'], ['min-w-0', 'w-full']],
    'imageWidth'          => [['w-7', 'w-[70px]', 'w-dvw'], ['min-w-0', 'max-w-full']],
    'imageHeight'         => [['h-lvh', 'h-[300px]', 'h-7'], ['min-h-screen', 'min-h-0']],
    'zIndex'              => [['z-30', '-z-10', 'z-[60]'], ['order-1']],
    'containerDisplay'    => [['inline-grid', 'inline-block', 'contents'], ['flex-col', 'flex-wrap', 'flex-1', 'invisible']],
    'flexDirection'       => [['flex-row-reverse', 'flex-col-reverse'], ['flex-wrap', 'flex-1', 'flex']],
    'flexWrap'            => [['flex-wrap-reverse'], ['flex-col', 'flex-1']],
    'justifyContent'      => [['justify-stretch', 'justify-normal'], ['items-center', 'justify-items-center']],
    'alignItems'          => [['items-baseline', 'items-stretch'], ['self-center', 'justify-center']],
    'gridCols'            => [['grid-cols-6', 'grid-cols-[1fr_2fr]'], ['grid-rows-2', 'col-span-2', 'grid-flow-col']],
    'flexGrow'            => [['grow-0', 'flex-grow', 'flex-auto'], ['shrink-0', 'flex-shrink-0', 'flex-col']],
    'flexShrink'          => [['shrink', 'flex-shrink-0'], ['grow', 'flex-1']],
    'borderRadius'        => [['rounded-xl', 'rounded', 'rounded-[12px]'], ['border', 'rounded-t-lg']],
    'borderWidth'         => [['border-8', 'border-[3px]'], ['border-b', 'border-t', 'border-[var(--fl-neutral-200)]', 'border-white']],
    'borderColor'         => [['border-[var(--fl-neutral-400)]/30', 'border-gray-300', 'border-black'], ['border-2', 'border-b', 'border-[3px]']],
    'boxShadow'           => [['shadow-xl', 'shadow'], ['shadow-black/10']],
    'objectFit'           => [['object-scale-down'], ['object-center']],
    'objectPosition'      => [['object-left-top', 'object-[25%_75%]'], ['object-cover']],
    'underlineThickness'  => [['after:border-b-8'], ['after:border-[var(--fl-primary-500)]', 'border-b-2']],
    'underlineColor'      => [['after:border-[var(--fl-primary-500)]', 'after:border-white/50'], ['after:border-b-2', 'border-white']],
    'underlinePosition'   => [['after:bottom-2', 'after:-bottom-1'], ['bottom-0']],
    'underlineOpacity'    => [['after:opacity-80'], ['opacity-80']],
    'buttonWidth'         => [['w-fit', 'w-full'], ['w-auto']],
    'contentAlign'        => [['justify-center', 'justify-between'], ['justify-around']],
    'cursor'              => [['cursor-wait', 'cursor-not-allowed'], ['pointer-events-none']],
    'transition'          => [['transition', 'transition-colors', 'transition-none', 'transition-[height]', 'motion-safe:transition-all', 'motion-safe:transition-[color,background-color]'], ['duration-200', 'transition-discrete', 'transition-behavior']],
    'transitionDuration'  => [['duration-300', 'duration-1000', 'duration-[250ms]', 'motion-safe:duration-300', 'motion-safe:duration-[var(--fl-duration-fast)]'], ['delay-200', 'transition']],
    'aspectRatio'         => [['aspect-square', 'aspect-video', 'aspect-3/2', 'aspect-[18/12]'], ['aspect']],
    'borderWidthTop'      => [['border-t', 'border-t-2', 'border-t-[3px]', 'border-t-[length:var(--x)]'], ['border', 'border-2', 'border-b', 'border-t-[var(--fl-neutral-200)]', 'border-white']],
    'borderWidthX'        => [['border-x', 'border-x-4', 'border-x-[1.5px]'], ['border-s', 'border-y', 'border-x-[var(--fl-neutral-200)]']],
    'spaceY'              => [['space-y-1', 'space-y-[var(--fl-spacing-md)]', '-space-y-2', '-space-y-px'], ['space-x-2', 'space-y-reverse', 'gap-y-2']],
    'spaceX'              => [['space-x-1', 'space-x-[var(--fl-spacing-md)]', '-space-x-px'], ['space-y-2', 'space-x-reverse', 'gap-x-2']],
    'minHeight'           => [['min-h-0', 'min-h-screen', 'min-h-[300px]', 'min-h-dvh'], ['h-screen', 'max-h-full', 'min-w-0']],
    // P7 groups.
    'borderRadiusTopLeft' => [['rounded-tl-xl', 'rounded-tl', 'rounded-tl-[12px]', 'rounded-tl-[var(--fl-radius-sm)]'], ['rounded-xl', 'rounded-t-lg', 'rounded-tr-lg']],
    'borderStyle'         => [['border-dashed', 'border-hidden'], ['border', 'border-2', 'border-b', 'border-white']],
    'transitionEase'      => [['ease-in-out', 'ease-[cubic-bezier(0.4,0,0.2,1)]'], ['duration-200', 'delay-100']],
    'transitionDelay'     => [['delay-150', 'delay-[250ms]', 'motion-safe:delay-[250ms]'], ['duration-150', 'ease-in']],
    'opacity'             => [['opacity-35', 'opacity-[0.15]'], ['after:opacity-50', 'bg-black/40']],
    'blur'                => [['blur', 'blur-md', 'blur-[2px]'], ['backdrop-blur-md', 'blur-none-x']],
    'backdropBlur'        => [['backdrop-blur', 'backdrop-blur-xl', 'backdrop-blur-[6px]'], ['blur-md']],
    'backdropSaturate'    => [['backdrop-saturate-150', 'backdrop-saturate-[140%]'], ['saturate-150', 'backdrop-blur-md']],
    'scale'               => [['scale-105', '-scale-100', 'scale-[1.02]'], ['scale-x-0', 'before:scale-x-100']],
    'rotate'              => [['rotate-45', '-rotate-12', 'rotate-[17deg]'], ['rotate-x-45']],
    'translateX'          => [['translate-x-4', '-translate-x-1/2', 'translate-x-px', 'translate-x-[3px]'], ['translate-y-4', 'translate-x']],
    'translateY'          => [['-translate-y-0.5', 'translate-y-full', 'translate-y-[3px]'], ['translate-x-4']],
    'minWidth'            => [['min-w-0', 'min-w-72', 'min-w-[200px]', 'min-w-sm'], ['w-full', 'max-w-full', 'min-h-0']],
    'maxHeight'           => [['max-h-72', 'max-h-[50vh]', 'max-h-screen'], ['h-full', 'min-h-0', 'max-w-full']],
    'overflow'            => [['overflow-hidden', 'overflow-clip', 'overflow-auto'], ['overflow-x-hidden', 'overflow-y-auto', 'text-ellipsis']],
    'bgSize'              => [['bg-cover', 'bg-contain', 'bg-auto'], ['bg-center', 'bg-no-repeat', 'bg-white']],
    'bgPosition'          => [['bg-center', 'bg-top-left', 'bg-right', 'bg-position-[25%_75%]'], ['bg-cover', 'bg-white', 'bg-repeat']],
    'bgRepeat'            => [['bg-no-repeat', 'bg-repeat-x', 'bg-repeat-space'], ['bg-cover', 'bg-center']],
];

// Pre:  none
// Post: returns the absolute path of src/controls/
function fl_rdt_dir(): string
{
    return dirname(__DIR__, 2) . '/src/controls';
}

// Pre:  src/controls/ holds the source files listed in contract §1
// Post: returns ['groups' => merged GroupDefs in contract load order, 'byDomain' => [domain => GroupDefs],
//       'sections', 'profiles', 'breakpoints', 'states', 'system'] as loaded from disk
// Pre:  $slugs are colour group slugs beyond the library's
// Post: returns the default Brand with one group per slug (its ten stops), in order
function fl_rdt_brand(array $slugs): array
{
    $extra = [];
    foreach ($slugs as $i => $slug) {
        $extra["u{$i}"] = ['slug' => $slug, 'name' => $slug, 'hex' => '#336699', 'sortOrder' => $i];
    }

    return BrandModel::fromConfig(['colors' => ['extra' => $extra]]);
}

function fl_rdt_sources(): array
{
    $dir = fl_rdt_dir();
    $byDomain = [];
    foreach (FL_RDT_DOMAINS as $domain) {
        $byDomain[$domain] = require "{$dir}/groups/{$domain}.php";
    }

    return [
        'groups'      => array_merge(...array_values($byDomain)),
        'byDomain'    => $byDomain,
        'sections'    => require "{$dir}/sections.php",
        'profiles'    => require "{$dir}/profiles.php",
        'breakpoints' => require "{$dir}/breakpoints.php",
        'states'      => require "{$dir}/states.php",
        'system'      => require "{$dir}/system.php",
    ];
}

// Pre:  $values is a GroupDef 'values' list; $tokenSets maps set name => list of tokens
// Post: returns the literal list [['value' => string, 'class' => string, ...], ...] with every
//       `@tokens` / `@scale` entry expanded in place, duplicates kept so callers can detect them
function fl_rdt_expand(array $values, array $tokenSets): array
{
    $out = [];
    foreach ($values as $entry) {
        if (isset($entry['@tokens'])) {
            foreach ($tokenSets[$entry['@tokens']] as $token) {
                $out[] = ['value' => (string) $token, 'class' => str_replace('{token}', $token, $entry['class'])];
            }
        } elseif (isset($entry['@scale'])) {
            foreach (FL_RDT_TAILWIND_SPACING as $n) {
                $out[] = ['value' => $n, 'class' => str_replace('{n}', $n, $entry['class'])];
            }
        } else {
            $out[] = $entry;
        }
    }

    return $out;
}

// Pre:  $groups maps group name => GroupDef; $tokenSets maps set name => list of tokens
// Post: returns [group => [valueKey(string) => class]] keeping the first occurrence of each key
function fl_rdt_value_maps(array $groups, array $tokenSets): array
{
    $maps = [];
    foreach ($groups as $name => $def) {
        $maps[$name] = [];
        foreach (fl_rdt_expand($def['values'], $tokenSets) as $entry) {
            $key = 'k:' . $entry['value'];
            $maps[$name][$key] ??= $entry['class'];
        }
    }

    return $maps;
}

// Pre:  $cond is a visibleWhen value; $maps is fl_rdt_value_maps() output
// Post: returns a list of human-readable problems (empty when $cond follows contract §1.4 and only
//       references existing groups and value keys)
function fl_rdt_condition_errors(mixed $cond, array $maps, string $path): array
{
    if ($cond === null) {
        return [];
    }
    if (!is_array($cond) || count($cond) !== 1) {
        return ["{$path}: must be null or a single-key array"];
    }
    $op = array_key_first($cond);
    $arg = $cond[$op];
    if ($op === 'any' || $op === 'all') {
        if (!is_array($arg) || $arg === [] || !array_is_list($arg)) {
            return ["{$path}.{$op}: must be a non-empty list"];
        }
        $errors = [];
        foreach ($arg as $i => $sub) {
            $errors = array_merge($errors, fl_rdt_condition_errors($sub, $maps, "{$path}.{$op}[{$i}]"));
        }

        return $errors;
    }
    if ($op !== 'self' && $op !== 'parent') {
        return ["{$path}: unknown operator '{$op}'"];
    }
    if (!is_array($arg) || $arg === []) {
        return ["{$path}.{$op}: must map groups to value lists"];
    }
    $errors = [];
    foreach ($arg as $group => $values) {
        if (!isset($maps[$group])) {
            $errors[] = "{$path}.{$op}: unknown group '{$group}'";
            continue;
        }
        if (!is_array($values) || $values === [] || !array_is_list($values)) {
            $errors[] = "{$path}.{$op}.{$group}: must be a non-empty list";
            continue;
        }
        foreach ($values as $value) {
            if ($value !== null && $value !== '*' && !isset($maps[$group]['k:' . $value])) {
                $errors[] = "{$path}.{$op}.{$group}: unknown value '{$value}'";
            }
        }
    }

    return $errors;
}

// Pre:  none
// Post: returns the paths (relative to src/controls/) of the files agent A owns
function fl_rdt_owned_files(): array
{
    $files = array_map(fn (string $d) => "groups/{$d}.php", FL_RDT_DOMAINS);

    return array_merge($files, ['sections.php', 'profiles.php', 'breakpoints.php', 'states.php', 'system.php', 'TokenSets.php', 'CraftTokenSets.php']);
}

// Pre:  $value is any data loaded from a source file
// Post: returns true when $value is built only from arrays and scalars/null (no closures or objects)
function fl_rdt_is_plain(mixed $value): bool
{
    if (is_array($value)) {
        foreach ($value as $item) {
            if (!fl_rdt_is_plain($item)) {
                return false;
            }
        }

        return true;
    }

    return $value === null || is_scalar($value);
}

it('loads the eleven domain files as plain arrays with no group defined twice', function () {
    $src = fl_rdt_sources();

    $total = 0;
    foreach ($src['byDomain'] as $domain => $groups) {
        expect($groups)->toBeArray()->not->toBeEmpty("groups/{$domain}.php returned no groups");
        $total += count($groups);
    }
    expect(count($src['groups']))->toBe($total, 'a group name is defined in more than one domain file');

    foreach (['groups', 'sections', 'profiles', 'breakpoints', 'states', 'system'] as $key) {
        expect(fl_rdt_is_plain($src[$key]))->toBeTrue("{$key} holds something other than arrays and scalars");
    }
});

it('gives every group the full GroupDef shape', function () {
    $src = fl_rdt_sources();
    $stateKeys = array_column($src['states'], 'key');
    $boxSlots = ['padding' => ['top', 'right', 'bottom', 'left', 'x', 'y', 'all'], 'margin' => ['top', 'right', 'bottom', 'left', 'x', 'y', 'all'], 'border' => ['top', 'right', 'bottom', 'left', 'x', 'y', 'all'], 'radius' => ['all', 'tl', 'tr', 'br', 'bl'], 'inset' => ['top', 'right', 'bottom', 'left', 'x', 'y', 'all']];

    foreach ($src['groups'] as $name => $def) {
        expect(array_keys($def))->toBe(FL_RDT_GROUP_KEYS, "{$name}: keys differ from contract §1");
        expect($def['label'])->toBeString()->not->toBe('', "{$name}: empty label");
        expect($def['widget'])->toBeIn(FL_RDT_WIDGETS, "{$name}: unknown widget");
        expect($def['responsive'])->toBeBool();
        expect($def['appearance'])->toBeBool();
        expect($def['aliases'])->toBeArray();
        expect(array_diff($def['states'], $stateKeys))->toBe([], "{$name}: unknown state");
        expect($def['match'] === null || is_string($def['match']))->toBeTrue("{$name}: match must be string|null");
        expect($def['values'])->not->toBeEmpty("{$name}: no values");

        if ($def['boxModel'] !== null) {
            expect(array_keys($def['boxModel']))->toBe(['domain', 'slot'], "{$name}: boxModel shape");
            expect($def['boxModel']['domain'])->toBeIn(array_keys($boxSlots));
            expect($def['boxModel']['slot'])->toBeIn($boxSlots[$def['boxModel']['domain']]);
            expect($def['widget'])->toBe('boxModel', "{$name}: box group must use the boxModel widget");
        }

        foreach ($def['values'] as $i => $entry) {
            $kind = isset($entry['@tokens']) ? '@tokens' : (isset($entry['@scale']) ? '@scale' : 'value');
            expect(isset($entry['class']) && is_string($entry['class']))->toBeTrue("{$name}.values[{$i}]: missing class");
            if ($kind === '@tokens') {
                expect(array_key_exists($entry['@tokens'], TokenSets::defaults()))->toBeTrue("{$name}.values[{$i}]: unknown token set");
                expect($entry['class'])->toContain('{token}');
            } elseif ($kind === '@scale') {
                expect($entry['@scale'])->toBe('tailwind-spacing');
                expect($entry['class'])->toContain('{n}');
            } else {
                expect($entry['value'])->toBeString("{$name}.values[{$i}]: value keys are strings");
                expect(array_diff(array_keys($entry), ['value', 'class', 'label', 'yields']))->toBe([], "{$name}.values[{$i}]: unknown key");
                if (array_key_exists('yields', $entry)) {
                    expect(array_key_exists($entry['yields'], \celo4ever\fieldslibrary\controls\TokenSets::defaults()))->toBeTrue("{$name}.values[{$i}]: yields to a token set");
                }
            }
        }
    }

    $boxSlotsSeen = [];
    foreach ($src['groups'] as $name => $def) {
        if ($def['boxModel'] !== null) {
            $boxSlotsSeen[] = $def['boxModel']['domain'] . '.' . $def['boxModel']['slot'];
        }
    }
    sort($boxSlotsSeen);
    $expected = [];
    foreach ($boxSlots as $domain => $slots) {
        foreach ($slots as $slot) {
            $expected[] = "{$domain}.{$slot}";
        }
    }
    sort($expected);
    expect($boxSlotsSeen)->toBe($expected, 'each padding, margin and radius slot must belong to exactly one group');
});

it('folds the hover twins into hover states and keeps out every group and value an upgrade replaces', function () {
    $groups = fl_rdt_sources()['groups'];

    foreach (FL_RDT_HOVER_TWINS as $twin => $base) {
        expect($groups)->not->toHaveKey($twin)
            ->and($groups[$base]['states'])->toContain('hover');
    }
    // A pre-P7 or pre-2.5.0 export then fails validation until SettingsUpgrades upgrades it.
    foreach (HoverModelUpgrade::REPLACED as $group => $values) {
        foreach ($values as $value => $additions) {
            $kept = ($additions[$group] ?? null) === $value;
            $present = isset($groups[$group]) && in_array((string) $value, array_column($groups[$group]['values'], 'value'), true);
            expect($present)->toBe($kept, "{$group}.{$value}");
        }
    }
    expect($groups)->not->toHaveKey('imageHoverEffect')
        ->and($groups)->not->toHaveKey(BorderSidesUpgrade::GROUP);
});

it('makes visibility the only range group, and gives every node its placement, overflow, visibility and interaction groups (P8, P15)', function () {
    $groups = fl_rdt_sources()['groups'];

    expect(array_keys(array_filter($groups, fn (array $d) => $d['ranges'])))->toBe(FL_RDT_P8_GROUPS)
        ->and(array_keys(array_filter($groups, fn (array $d) => $d['universal'])))->toBe(['listStyleType', 'listStylePosition', 'indent', 'verticalAlign', 'overflow', 'overflowX', 'overflowY', 'size', 'contain', 'containerType', 'position', 'insetAll', 'insetY', 'insetX', 'top', 'right', 'bottom', 'left', 'zIndex', 'isolation', 'borderCollapse', 'tableLayout', 'visibility', 'cssVisibility', 'willChange', 'animation', 'animationDuration', 'animationDirection', 'svgFill', 'svgStroke', 'svgStrokeWidth', 'motion', 'motionTrigger', 'entranceRole', 'hoverRole', 'motionDuration', 'motionDelay', 'motionEase', 'motionIterations', 'motionStagger', 'cursor', 'pointerEvents', 'userSelect', 'touchAction'])
        ->and($groups['visibility']['values'])->toBe([['value' => 'visible', 'class' => ''], ['value' => 'hidden', 'class' => 'hidden!']])
        ->and([$groups['visibility']['section'], $groups['visibility']['widget'], $groups['visibility']['responsive'], $groups['visibility']['states']])->toBe(['visibility', 'visibility', true, []])
        ->and($groups['opacity']['section'])->toBe('visibility')
        ->and($groups['opacity']['states'])->toBe(['hover', 'itemHover', 'groupHover', 'styleHover', 'siblingHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'currentSlide', ...FL_RDT_RUNTIME_STATES]);
});

it('makes the border width a box-model domain: borderWidth on every side, a group per axis and side (J8 S4)', function () {
    $groups = fl_rdt_sources()['groups'];

    expect($groups)->not->toHaveKey('borderSide')
        ->and($groups['borderWidth']['boxModel'])->toBe(['domain' => 'border', 'slot' => 'all'])
        ->and(array_column($groups['borderWidth']['values'], 'class', 'value'))->toBe(['none' => 'border-0', 'thin' => 'border', 'medium' => 'border-2', 'thick' => 'border-4']);
    foreach (FL_RDT_BORDER_SIDES as $name => [$utility, $slot]) {
        $def = $groups[$name];
        // P15: a list item's first and last looks, its last drawing no divider.
        expect([$def['section'], $def['widget'], $def['responsive'], $def['appearance'], $def['states']])->toBe(['border', 'boxModel', true, true, ['first', 'last', 'even', 'inEven']], $name)
            ->and($def['boxModel'])->toBe(['domain' => 'border', 'slot' => $slot], $name)
            ->and($def['custom'])->toBe(['kind' => 'length', 'class' => "{$utility}-[{v}]"], $name)
            ->and(array_column($def['values'], 'class', 'value'))->toBe(['none' => "{$utility}-0", 'thin' => $utility, 'medium' => "{$utility}-2", 'thick' => "{$utility}-4"], $name);
    }
});

it('defines the R3 groups with their section, widget, flags, match and values', function () {
    $groups = fl_rdt_sources()['groups'];

    foreach (FL_RDT_R3_GROUPS as $name => $spec) {
        $def = $groups[$name];
        foreach (['section', 'widget', 'responsive', 'appearance'] as $key) {
            expect($def[$key])->toBe($spec[$key], "{$name}.{$key}");
        }
        expect($def['states'])->toBe(in_array($name, FL_RDT_CLOSED_STATEFUL, true) ? ['closed'] : [], "{$name}.states");
        expect($def['boxModel'])->toBeNull("{$name}.boxModel");
        expect($def['match'])->toBeString("{$name}: needs a match");
        if ($spec['values'] !== null) {
            $values = [];
            foreach (fl_rdt_expand($def['values'], TokenSets::defaults()) as $entry) {
                $values[$entry['value']] = $entry['class'];
            }
            expect($values)->toBe($spec['values'], "{$name}: values");
        }
    }

    expect($groups['spaceY']['values'])->toBe([
        ['@tokens' => 'spacing', 'class' => 'space-y-[var(--fl-spacing-{token})]'],
        ['@scale' => 'tailwind-spacing', 'class' => 'space-y-{n}'],
        // The 1 px overlap of shared borders (J4b).
        ['value' => '-px', 'class' => '-space-y-px'],
    ]);
    expect(array_column($groups['transition']['values'], 'value')[0])->toBe('none');
});

it('adds every R1 value: the colors, sizes and display values v1 presets use', function () {
    $maps = fl_rdt_value_maps(fl_rdt_sources()['groups'], TokenSets::defaults());

    $missing = [];
    foreach (FL_RDT_R1_VALUES as [$group, $key, $class]) {
        if (($maps[$group]['k:' . $key] ?? null) !== $class) {
            $missing[] = "{$group}.{$key} => {$class}";
        }
    }

    expect(count(FL_RDT_R1_VALUES))->toBe(38)
        ->and($missing)->toBe([]);
});

it('holds every stop of every core palette in the default color token sets, keeping every v1 and R1 token', function () {
    $sets = TokenSets::defaults();
    $v1Text = ['primary-50', 'primary-500', 'neutral-50', 'neutral-200', 'neutral-400', 'neutral-500', 'neutral-600', 'neutral-800'];
    $v1Bg = ['primary-500', 'neutral-50', 'neutral-100', 'neutral-800'];
    $r1Text = ['primary-300', 'primary-600', 'secondary-200', 'secondary-600', 'neutral-100', 'neutral-300'];
    $r1Bg = ['primary-50', 'primary-600', 'secondary-50', 'secondary-100', 'neutral-600'];

    expect($sets['textColors'])->toBe([...BrandNames::stops(['primary', 'secondary', 'neutral']), ...TokenSets::INK])
        ->and($sets['bgColors'])->toBe([...BrandNames::stops(['primary', 'secondary', 'neutral']), ...TokenSets::INK, ...TokenSets::INK_SURFACES])
        ->and(count($sets['textColors']))->toBe(37)
        ->and(array_diff([...$v1Text, ...$r1Text], $sets['textColors']))->toBe([])
        ->and(array_diff([...$v1Bg, ...$r1Bg], $sets['bgColors']))->toBe([]);
});

it('keeps value keys unique per group, with default and with brand-extra token sets', function () {
    $src = fl_rdt_sources();
    $sets = [
        'defaults'     => TokenSets::defaults(),
        'brand extras' => TokenSets::fromBrand(fl_rdt_brand(['accent', 'brand-2'])),
    ];

    foreach ($sets as $label => $tokenSets) {
        foreach ($src['groups'] as $name => $def) {
            $keys = array_map(fn (array $e) => 'k:' . $e['value'], fl_rdt_expand($def['values'], $tokenSets));
            $dupes = array_keys(array_filter(array_count_values($keys), fn (int $n) => $n > 1));
            expect($dupes)->toBe([], "{$name} ({$label}): duplicate value keys");
        }
    }
});

it('marks the appearance, fixed and stateful groups', function () {
    $groups = fl_rdt_sources()['groups'];
    $pick = fn (callable $test) => array_keys(array_filter($groups, $test));
    $sorted = function (array $list): array {
        sort($list);

        return $list;
    };

    expect($sorted($pick(fn (array $d) => $d['appearance'])))->toBe($sorted(FL_RDT_APPEARANCE))
        ->and($sorted($pick(fn (array $d) => !$d['responsive'])))->toBe($sorted(FL_RDT_FIXED))
        ->and($sorted($pick(fn (array $d) => $d['states'] !== [])))->toBe($sorted([...FL_RDT_STATEFUL, ...FL_RDT_CLOSED_STATEFUL, 'zIndex', 'colSpan']));
    expect($groups['zIndex']['states'])->toBe(['focus'], 'zIndex')
        ->and($groups['colSpan']['states'])->toBe(['oddLast'], 'colSpan');
    foreach (FL_RDT_CLOSED_STATEFUL as $name) {
        expect($groups[$name]['states'])->toBe(['closed'], $name);
    }
    foreach (FL_RDT_STATEFUL as $name) {
        if (in_array($name, FL_RDT_POSITION_STATEFUL, true)) {
            expect($groups[$name]['states'])->toBe(['first', 'last', 'even', 'inEven', ...($name === 'paddingBottom' ? ['backgroundVideo'] : [])], $name);
            continue;
        }
        if (in_array($name, FL_RDT_EVEN_STATEFUL, true)) {
            expect($groups[$name]['states'])->toBe(['even', 'inEven'], $name);
            continue;
        }
        $hover = in_array($name, ['outlineWidth', 'outlineInset', 'outlineStyle', 'placeholderColor', 'cursor', ...FL_RDT_RUNTIME_ONLY], true) ? [] : ['hover', 'itemHover', 'groupHover', 'styleHover', ...($name === 'opacity' ? ['siblingHover'] : []), 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab'];
        $runtime = $hover !== [] || in_array($name, FL_RDT_RUNTIME_ONLY, true) ? FL_RDT_RUNTIME_STATES : [];
        expect($groups[$name]['states'])->toBe([...$hover, ...(FL_RDT_OWN_STATES[$name] ?? []), ...(in_array($name, FL_RDT_FORM_STATEFUL, true) ? [...(in_array($name, Registry::FOCUS_RING_GROUPS, true) ? FL_RDT_RING_STATES : ($name === 'boxShadow' ? FL_RDT_BAND_STATES : FL_RDT_FORM_STATES)), ...($name === 'placeholderColor' ? [] : ['pressed'])] : []), ...(in_array($name, FL_RDT_CURRENT_SLIDE_STATEFUL, true) ? ['currentSlide'] : []), ...$runtime, ...($name === 'pointerEvents' ? ['loop'] : []), ...($name === 'translateX' ? ['even', 'inEven'] : [])], $name);
    }
});

it('assigns every group to a section that exists in sections.php', function () {
    $src = fl_rdt_sources();
    $ids = array_column($src['sections'], 'id');

    expect($ids)->toBe(FL_RDT_SECTION_IDS);
    foreach ($src['sections'] as $section) {
        expect(array_keys($section))->toBe(['id', 'label', 'icon']);
        expect($section['icon'])->toStartWith('<svg');
    }
    foreach ($src['groups'] as $name => $def) {
        expect($def['section'])->toBeIn($ids, "{$name}: unknown section");
    }
});

it('references only existing groups in profiles, without repeats', function () {
    $src = fl_rdt_sources();

    foreach ($src['profiles'] as $profile => $groups) {
        expect(array_is_list($groups))->toBeTrue("{$profile}: must be a list");
        expect(array_diff($groups, array_keys($src['groups'])))->toBe([], "{$profile}: unknown groups");
        expect(array_unique($groups))->toBe($groups, "{$profile}: repeated group");
    }
});

it('gives tag:h5 and tag:h6 the groups of tag:h4, so a text keeps its controls whatever heading level it takes (P12)', function () {
    $profiles = fl_rdt_sources()['profiles'];

    expect($profiles['tag:h5'])->toBe($profiles['tag:h4'])
        ->and($profiles['tag:h6'])->toBe($profiles['tag:h4']);
});

it('joins each group to the profiles of its companion, by the rules of profiles.php', function () {
    $boxes = ['tag:section', 'tag:div', 'tag:article', 'tag:span', 'tag:footer', 'tag:nav'];
    // A card's link as a whole takes a link's groups (profiles.php).
    $sized = ['tag:a', 'tag:button', 'button', 'link', 'card:link'];
    // companion => the groups every profile holding it holds too
    $companions = [
        // R3 and J8 S4: the width of every side and axis; P7: the border style, the radius and its corners.
        'borderWidth' => [...FL_RDT_BORDER_SIDE_GROUPS, 'borderStyle', 'borderRadius'],
        'borderRadius' => FL_RDT_P7_CORNERS,
        // R3: the stack spacing of the block containers; the transition of every hover animation, timed (P7).
        'gapY' => ['spaceY'],
        'hoverEffect' => ['transition'],
        'linkHoverEffect' => ['transition'],
        'transition' => ['transitionDuration', 'transitionEase', 'transitionDelay'],
        // The Brand text style beside the size overrides (docs/specs/BRAND-TOKENS.md §3); J4b: the space between
        // children, the horizontal overflow.
        'textSize' => ['textStyle'],
        'gap' => ['spaceX', 'spaceY'],
        'overflow' => ['overflowX'],
        // The Figma importer: an outline wherever a border colour is (a Figma stroke over the content).
        'borderColor' => ['outlineWidth', 'outlineInset', 'outlineColor'],
    ];

    // The form parts', the carousel dot's and the Section divider's profiles join after these rules, each listing exactly
    // what its part takes (pinned below; the divider's in ShapesTest).
    foreach (array_filter(fl_rdt_sources()['profiles'], static fn (string $name): bool => !str_starts_with($name, 'form:') && !str_starts_with($name, 'carousel:') && !str_starts_with($name, 'section:'), ARRAY_FILTER_USE_KEY) as $name => $groups) {
        $has = static fn (string $group): bool => in_array($group, $groups, true);
        foreach ($companions as $companion => $joined) {
            foreach ($has($companion) ? $joined : [] as $group) {
                expect($has($group))->toBeTrue("{$name}: {$companion} without {$group}");
            }
        }
        // P7: the effects and sizes of every element, the divider taking only opacity and the sizes it draws with.
        foreach (['opacity', 'imageWidth', 'imageHeight'] as $group) {
            expect($has($group))->toBeTrue("{$name}: {$group}");
        }
        foreach (['boxShadow', 'blur', 'backdropBlur', 'backdropSaturate', 'scale', 'rotate', 'translateX', 'translateY', 'minWidth', 'maxHeight'] as $group) {
            expect($has($group))->toBe($name !== 'tag:hr', "{$name}: {$group}");
        }
        // P7: the button and link profiles size with buttonWidth; the box containers clip and take the background image.
        expect($has('maxWidth'))->toBe(!in_array($name, $sized, true), "{$name}: maxWidth");
        foreach (['overflow', 'bgSize', 'bgPosition', 'bgRepeat'] as $group) {
            expect($has($group))->toBe(in_array($name, $boxes, true), "{$name}: {$group}");
        }
        // J4b and J8: the fluid size, vertical alignment and wrapping of a text, which a style preset's root never takes.
        foreach ($has('textSize') ? ['textScale', 'textAlignY', 'textWrap'] : [] as $group) {
            expect($has($group))->toBe(!in_array($name, ['button', 'link'], true), "{$name}: {$group}");
        }
        // R3: neither a minimum height on an image or a divider, nor a ratio on the nav or a divider.
        if (in_array($name, ['tag:img', 'tag:hr'], true)) {
            expect($has('minHeight'))->toBeFalse("{$name}: minHeight");
        }
        if (in_array($name, ['tag:nav', 'tag:hr'], true)) {
            expect($has('aspectRatio'))->toBeFalse("{$name}: aspectRatio");
        }
        foreach (FL_RDT_R4_PROFILE_ADDITIONS[$name] ?? [] as $group) {
            expect($has($group))->toBeTrue("{$name}: R4 {$group}");
        }
    }
});

it('gives each form part only what it can take: gaps, a place, a type, a box (FormFragment)', function () {
    $profiles = array_filter(fl_rdt_sources()['profiles'], static fn (string $name): bool => str_starts_with($name, 'form:'), ARRAY_FILTER_USE_KEY);
    $box = ['bgColor', 'paddingAll', 'paddingX', 'paddingY', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'borderWidth', ...FL_RDT_BORDER_SIDE_GROUPS, 'borderStyle', 'borderColor', 'borderRadius', ...FL_RDT_P7_CORNERS];

    expect(array_keys($profiles))->toBe(['form:layout', 'form:buttons', 'form:text', 'form:option', 'form:control', 'form:box'])
        ->and($profiles['form:layout'])->toBe(['gap', 'gapX', 'gapY'])
        ->and($profiles['form:buttons'])->toBe(['alignSelf', 'justifyContent', 'paddingTop', 'marginTop'])
        ->and($profiles['form:text'])->toBe(['textStyle', 'textSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform', 'textColor'])
        ->and(array_diff($box, $profiles['form:control']))->toBe([])
        ->and(array_diff($box, $profiles['form:box']))->toBe([])
        ->and(array_intersect(['scale', 'rotate', 'translateX', 'translateY', 'blur', 'backdropBlur', 'backdropSaturate'], array_merge(...array_values($profiles))))->toBe([]);
});

it('gives a carousel dot its paint, its size and shape, its scale and its transition (CarouselControlsFragment)', function () {
    expect(fl_rdt_sources()['profiles']['carousel:dot'])->toBe([
        'bgColor', 'opacity', 'imageWidth', 'imageHeight', 'borderWidth', ...FL_RDT_BORDER_SIDE_GROUPS, 'borderStyle', 'borderColor', 'borderRadius', ...FL_RDT_P7_CORNERS,
        'boxShadow', 'scale', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
    ]);
});

it('compiles every match as a PCRE regex inside the PCRE/JS-compatible subset', function () {
    $groups = fl_rdt_sources()['groups'];

    foreach ($groups as $name => $def) {
        if ($def['match'] === null) {
            continue;
        }
        $pattern = $def['match'];
        expect(@preg_match('/' . $pattern . '/', '') !== false)->toBeTrue("{$name}: match does not compile: " . preg_last_error_msg());
        expect(preg_match('/\(\?<|\(\?P|\(\?[a-zA-Z]|[*+?}]\+/', $pattern))->toBe(0, "{$name}: uses lookbehind, named groups, inline flags or possessive quantifiers");
    }
});

it('lets every single-token value class match its own group pattern', function () {
    $src = fl_rdt_sources();
    $stateKeys = array_column($src['states'], 'prefix');

    foreach ($src['groups'] as $name => $def) {
        if ($def['match'] === null) {
            continue;
        }
        foreach (fl_rdt_expand($def['values'], TokenSets::defaults()) as $entry) {
            $class = $entry['class'];
            if ($class === '' || preg_match('/\s/', $class)) {
                continue;
            }
            foreach ($stateKeys as $prefix) {
                if (str_starts_with($class, $prefix)) {
                    $class = substr($class, strlen($prefix));
                }
            }
            expect(preg_match('/' . $def['match'] . '/', $class))->toBe(1, "{$name}.{$entry['value']}: '{$class}' does not match its own pattern");
        }
    }
});

it('matches off-vocabulary and --fl arbitrary tokens of its own group only, and never a prefixed token', function () {
    $groups = fl_rdt_sources()['groups'];

    foreach (FL_RDT_MATCH_SAMPLES as $name => [$positives, $negatives]) {
        expect($groups[$name]['match'])->toBeString("{$name}: has no match");
        $pattern = '/' . $groups[$name]['match'] . '/';
        foreach ($positives as $token) {
            expect(preg_match($pattern, $token))->toBe(1, "{$name}: should match '{$token}'");
            foreach (['md:', 'hover:', 'md:hover:'] as $prefix) {
                expect(preg_match($pattern, $prefix . $token))->toBe(0, "{$name}: should not match prefixed '{$prefix}{$token}'");
            }
        }
        foreach ($negatives as $token) {
            expect(preg_match($pattern, $token))->toBe(0, "{$name}: should not match '{$token}'");
        }
    }
});

it('builds every spacing group from the spacing tokens, the section padding of its axis, the Tailwind scale and its own extras, all in its utility', function () {
    $groups = fl_rdt_sources()['groups'];
    $spacingGroups = array_keys(array_filter($groups, fn (array $d, string $n) => in_array($d['boxModel']['domain'] ?? null, ['padding', 'margin'], true) || in_array($n, ['gap', 'gapX', 'gapY'], true), ARRAY_FILTER_USE_BOTH));

    expect(count($spacingGroups))->toBe(17);
    foreach ($spacingGroups as $name) {
        $values = $groups[$name]['values'];
        $utility = strstr($values[0]['class'], '-[var(--fl-spacing-{token})]', true);
        expect($values[0])->toBe(['@tokens' => 'spacing', 'class' => "{$utility}-[var(--fl-spacing-{token})]"], $name);
        $rest = array_slice($values, 1);
        // A side or axis takes the section padding of its axis (--fl-section-py or -px); the whole box and the gaps none.
        $slot = $groups[$name]['boxModel']['slot'] ?? 'all';
        if ($slot !== 'all') {
            $axis = in_array($slot, ['top', 'bottom', 'y'], true) ? 'py' : 'px';
            expect(array_shift($rest))->toBe(['value' => 'section', 'class' => "{$utility}-[var(--fl-section-{$axis})]"], $name);
        }
        expect(array_shift($rest))->toBe(['@scale' => 'tailwind-spacing', 'class' => "{$utility}-{n}"], $name);
        foreach ($rest as $entry) {
            expect($entry['class'])->toStartWith("{$utility}-", "{$name}.{$entry['value']}");
        }
    }
    expect(array_column(array_slice($groups['marginTop']['values'], 3), 'value'))->toBe(['auto'])
        ->and(array_column(array_slice($groups['marginY']['values'], 3), 'value'))->toBe(['26px', 'auto'])
        ->and(array_column(array_slice($groups['marginLeft']['values'], 3), 'value'))->toBe(['50%', 'auto']);
});

it('gives every non-bundle group a match', function () {
    $groups = fl_rdt_sources()['groups'];
    $withoutMatch = array_keys(array_filter($groups, fn (array $d) => $d['match'] === null));
    sort($withoutMatch);

    expect($withoutMatch)->toBe(['hoverEffect', 'linkHoverEffect']);
});

it('encodes visibleWhen with valid conditions for the seven v1 visibility rules and the transition timing', function () {
    $groups = fl_rdt_sources()['groups'];
    $maps = fl_rdt_value_maps($groups, TokenSets::defaults());

    $errors = [];
    foreach ($groups as $name => $def) {
        $errors = array_merge($errors, fl_rdt_condition_errors($def['visibleWhen'], $maps, $name));
    }
    expect($errors)->toBe([]);

    $flex = ['flex', 'inline'];
    $any = ['flex', 'inline', 'grid'];
    $underline = ['self' => ['linkHoverEffect' => ['underline-slide', 'underline-rise']]];
    $decoration = ['self' => ['textDecoration' => ['always', 'hover']]];
    $expected = [
        'underlineThickness'      => $underline,
        'underlineColor'          => $underline,
        'underlinePosition'       => $underline,
        'underlineOpacity'        => $underline,
        'textDecorationThickness' => $decoration,
        'textDecorationColor'     => $decoration,
        'alignSelf'               => ['parent' => ['containerDisplay' => $any]],
        'order'                   => ['parent' => ['containerDisplay' => $any]],
        'flexGrow'                => ['parent' => ['containerDisplay' => $flex]],
        'flexShrink'              => ['parent' => ['containerDisplay' => $flex]],
        'flexDirection'           => ['self' => ['containerDisplay' => $flex]],
        'flexWrap'                => ['self' => ['containerDisplay' => $flex]],
        'gridCols'                => ['self' => ['containerDisplay' => ['grid']]],
        'gapX'                    => ['any' => [
            ['self' => ['containerDisplay' => ['grid']]],
            ['self' => ['containerDisplay' => $flex, 'flexWrap' => ['wrap']]],
            ['self' => ['containerDisplay' => $flex, 'flexDirection' => ['row', null]]],
        ]],
        'gapY'                    => ['any' => [
            ['self' => ['containerDisplay' => ['grid']]],
            ['self' => ['containerDisplay' => $flex, 'flexWrap' => ['wrap']]],
            ['self' => ['containerDisplay' => $flex, 'flexDirection' => ['column']]],
        ]],
        'alignItems'              => ['self' => ['containerDisplay' => $any]],
        'justifyContent'          => ['self' => ['containerDisplay' => $any]],
        'gap'                     => ['self' => ['containerDisplay' => $any]],
        // P15: a grid's own alignment, rows and flow, and an item's place in a flex or grid parent.
        'placeItems'              => ['self' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'justifyItems'            => ['self' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'placeContent'            => ['self' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'gridRows'                => ['self' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'gridFlow'                => ['self' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'flexBasis'               => ['parent' => ['containerDisplay' => $flex]],
        'placeSelf'               => ['parent' => ['containerDisplay' => ['flex', 'inline', 'grid', 'inline-grid']]],
        'justifySelf'             => ['parent' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'colSpan'                 => ['parent' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'colStart'                => ['parent' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'rowSpan'                 => ['parent' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'rowStart'                => ['parent' => ['containerDisplay' => ['grid', 'inline-grid']]],
        'transitionDuration'      => ['self' => ['transition' => ['auto', 'default', 'colors', 'opacity', 'shadow', 'transform', 'all']]],
        'transitionEase'          => ['self' => ['transition' => ['auto', 'default', 'colors', 'opacity', 'shadow', 'transform', 'all']]],
        'transitionDelay'         => ['self' => ['transition' => ['auto', 'default', 'colors', 'opacity', 'shadow', 'transform', 'all']]],
        'transitionBehavior'      => ['self' => ['transition' => ['auto', 'default', 'colors', 'opacity', 'shadow', 'transform', 'all']]],
        // P15: a hover animation's parts show while an animation that draws with them is chosen.
        'fxFill'                  => ['any' => [['self' => ['hoverEffect' => ['fill-slide']]]]],
        'fxOrigin'                => ['any' => [['self' => ['hoverEffect' => ['fill-slide']]], ['self' => ['linkHoverEffect' => ['underline-slide', 'underline-rise']]]]],
        'fxDistance'              => ['any' => [['self' => ['hoverEffect' => ['icon-slide']]], ['self' => ['linkHoverEffect' => ['icon-slide']]]]],
        'fxGap'                   => ['any' => [['self' => ['hoverEffect' => ['text-swap']]], ['self' => ['linkHoverEffect' => ['text-swap']]]]],
        'fxDuration'              => ['any' => [['self' => ['hoverEffect' => ['fill-slide', 'icon-slide', 'text-swap']]], ['self' => ['linkHoverEffect' => ['underline-slide', 'underline-rise', 'icon-slide', 'text-swap']]]]],
        // 2026-11-28: a motion's timing shows while the element plays one, whatever motion (Registry::CONDITION_ANY).
        'motionTrigger'           => ['self' => ['motion' => ['*']]],
        // #369 2A: its clock shows only while it plays on one, not With the scroll, which the scroll drives.
        'motionDuration'          => ['self' => ['motion' => ['*'], 'motionTrigger' => [null, 'view']]],
        'motionDelay'             => ['self' => ['motion' => ['*'], 'motionTrigger' => [null, 'view']]],
        'motionEase'              => ['self' => ['motion' => ['*'], 'motionTrigger' => [null, 'view']]],
        'motionIterations'        => ['self' => ['motion' => ['*'], 'motionTrigger' => [null, 'view']]],
        'motionStagger'           => ['self' => ['motion' => ['*'], 'motionTrigger' => [null, 'view']]],
        // 2.25.0: a loop's duration and direction show while the element plays one.
        'animationDuration'       => ['self' => ['animation' => ['marquee-x', 'marquee-y', 'spin', 'pulse']]],
        'animationDirection'      => ['self' => ['animation' => ['marquee-x', 'marquee-y', 'spin', 'pulse']]],
        'fxEase'                  => ['any' => [['self' => ['hoverEffect' => ['fill-slide', 'icon-slide', 'text-swap']]], ['self' => ['linkHoverEffect' => ['underline-slide', 'underline-rise', 'icon-slide', 'text-swap']]]]],
    ];

    $actual = array_filter(array_map(fn (array $d) => $d['visibleWhen'], $groups), fn ($c) => $c !== null);
    ksort($actual);
    ksort($expected);
    expect($actual)->toBe($expected);
});

it('declares breakpoints, states and system bundles as the contract specifies', function () {
    $src = fl_rdt_sources();

    expect(array_column($src['breakpoints'], 'key'))->toBe(['base', 'sm', 'md', 'lg', 'xl']);
    expect(array_column($src['breakpoints'], 'prefix'))->toBe(['', 'sm:', 'md:', 'lg:', 'xl:']);
    expect($src['breakpoints'][0]['label'])->toBe('Mobile');
    foreach ($src['breakpoints'] as $bp) {
        expect(array_keys($bp))->toBe(['key', 'prefix', 'label']);
    }

    expect($src['states'])->toBe([
        ['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover'],
        ['key' => 'itemHover', 'prefix' => 'group-hover/item:', 'label' => 'Item hover'],
        ['key' => 'groupHover', 'prefix' => 'group-hover/fl:', 'label' => 'Component hover'],
        ['key' => 'styleHover', 'prefix' => 'group-hover/style:', 'label' => 'Style hover'],
        ['key' => 'siblingHover', 'prefix' => 'fl-sibling-hover:', 'label' => 'Another item hovered'],
        ['key' => 'active', 'prefix' => 'data-active:', 'label' => 'Active'],
        ['key' => 'activeTab', 'prefix' => 'in-data-active:', 'label' => 'Inside the active tab'],
        ['key' => 'focus', 'prefix' => 'focus-visible:', 'label' => 'Focus'],
        ['key' => 'itemFocus', 'prefix' => 'group-fl-focus-visible-within/item:', 'label' => 'Item focus'],
        ['key' => 'styleFocus', 'prefix' => 'group-focus-visible/style:', 'label' => 'Style focus'],
        ['key' => 'focusInside', 'prefix' => 'has-focus-visible:', 'label' => 'Focus inside'],
        ['key' => 'fieldFocus', 'prefix' => 'group-focus-within/field:', 'label' => 'Field focus'],
        ['key' => 'optionFocus', 'prefix' => '[[data-fl-choice]:focus-visible+&,&_:focus-visible]:', 'label' => 'Option focus'],
        ['key' => 'mediaFocus', 'prefix' => '[[data-fl-media][data-fl-media]_&]:focus-visible:', 'label' => 'Focus over an image'],
        ['key' => 'invalid', 'prefix' => 'aria-[invalid=true]:', 'label' => 'Error'],
        ['key' => 'fieldInvalid', 'prefix' => 'group-has-[[aria-invalid=true]]/field:', 'label' => 'Field error'],
        ['key' => 'disabled', 'prefix' => 'disabled:', 'label' => 'Disabled'],
        ['key' => 'pressed', 'prefix' => 'active:', 'label' => 'Pressed'],
        ['key' => 'first', 'prefix' => 'first:', 'label' => 'First item'],
        ['key' => 'last', 'prefix' => 'last:', 'label' => 'Last item'],
        ['key' => 'oddLast', 'prefix' => 'odd:last:', 'label' => 'Last odd item'],
        ['key' => 'notFirst', 'prefix' => 'not-first:', 'label' => 'After the first'],
        ['key' => 'even', 'prefix' => 'even:', 'label' => 'Even item'],
        ['key' => 'inEven', 'prefix' => 'group-even/item:', 'label' => 'In an even item'],
        ['key' => 'currentSlide', 'prefix' => 'in-aria-[current=true]:', 'label' => 'Current slide'],
        ['key' => 'expanded', 'prefix' => 'aria-expanded:', 'label' => 'Open'],
        ['key' => 'inExpanded', 'prefix' => 'in-aria-expanded:', 'label' => 'Inside an open toggle'],
        ['key' => 'closed', 'prefix' => 'not-data-fl-open:', 'label' => 'Closed'],
        ['key' => 'starting', 'prefix' => 'motion-safe:starting:', 'label' => 'Appearing'],
        ['key' => 'paused', 'prefix' => 'data-fl-paused:', 'label' => 'Paused'],
        ['key' => 'inPaused', 'prefix' => 'in-data-fl-paused:', 'label' => 'Inside a paused control'],
        ['key' => 'scrolled', 'prefix' => 'data-fl-scrolled:', 'label' => 'Scrolled'],
        ['key' => 'scrollHidden', 'prefix' => 'data-fl-scroll-hidden:', 'label' => 'Hidden on scroll'],
        ['key' => 'inScrolled', 'prefix' => 'in-data-fl-scrolled:', 'label' => 'Inside a scrolled header'],
        ['key' => 'stuck', 'prefix' => 'data-fl-stuck:', 'label' => 'Stuck'],
        ['key' => 'inStuck', 'prefix' => 'in-data-fl-stuck:', 'label' => 'Inside a stuck element'],
        ['key' => 'ended', 'prefix' => 'data-fl-ended:', 'label' => 'Ended'],
        ['key' => 'inEnded', 'prefix' => 'in-data-fl-ended:', 'label' => 'Inside an ended countdown'],
        ['key' => 'current', 'prefix' => 'aria-[current=true]:', 'label' => 'Current'],
        ['key' => 'loop', 'prefix' => 'data-[fl-video=loop]:', 'label' => 'Playing as a loop'],
        ['key' => 'backgroundVideo', 'prefix' => 'data-[fl-media=video]:', 'label' => 'With a background video'],
    ]);
    expect($src['system'])->toBe([
        'bgImage'      => 'bg-[image:var(--fl-bg)]',
        'bgHoverImage' => 'hover:bg-[image:var(--fl-bg-hover)]', 'componentGroup' => 'group/fl', 'itemGroup' => 'group/item', 'styleGroup' => 'group/style', 'fieldGroup' => 'group/field', 'sizeContainer' => '@container',
    ]);
});

it('appends every colour of the Brand beyond the library to the token sets, in the Brand\'s order', function () {
    $defaults = TokenSets::defaults();
    $sets = TokenSets::fromBrand(fl_rdt_brand(['accent', 'brand-2']));

    expect($sets['textColors'])->toBe(array_merge($defaults['textColors'], BrandNames::stops(['accent', 'brand-2'])));
    expect($sets['bgColors'])->toBe(array_merge($defaults['bgColors'], BrandNames::stops(['accent', 'brand-2'])));
    expect($sets['text'])->toBe($defaults['text']);
    expect(TokenSets::fromBrand(BrandModel::defaults()))->toBe($defaults);
    $off = fl_rdt_brand(['accent', 'brand-2']);
    $off['colorGroups'][3]['enabled'] = false;
    expect(TokenSets::fromBrand($off)['bgColors'])->toBe(array_merge($defaults['bgColors'], BrandNames::stops(['brand-2'])));

    $maps = fl_rdt_value_maps(fl_rdt_sources()['groups'], $sets);
    expect($maps['textColor']['k:accent-50'])->toBe('text-[var(--fl-accent-50)]');
    expect($maps['bgColor']['k:accent-500'])->toBe('bg-[var(--fl-accent-500)]');
    expect($maps['borderColor']['k:accent-50'])->toBe('border-[var(--fl-accent-50)]');
    expect($maps['textDecorationColor']['k:accent-500'])->toBe('decoration-[var(--fl-accent-500)]');
    expect($maps['underlineColor']['k:accent-500'])->toBe('after:border-[var(--fl-accent-500)]');
    expect($maps['bgColor']['k:accent-50'])->toBe('bg-[var(--fl-accent-50)]');
});

it('rejects a brand slug that is not CSS-variable safe', function () {
    $model = BrandModel::defaults();
    $model['colors'][] = ['slug' => 'bad slug]', 'group' => null, 'hex' => '#336699'];
    TokenSets::fromBrand($model);
})->throws(InvalidArgumentException::class);

it('keeps Craft out of every owned src/controls file except CraftTokenSets.php', function () {
    foreach (fl_rdt_owned_files() as $file) {
        $path = fl_rdt_dir() . '/' . $file;
        expect(is_file($path))->toBeTrue("{$file} is missing");
        if ($file === 'CraftTokenSets.php') {
            continue;
        }
        $code = file_get_contents($path);
        expect(str_contains($code, 'Craft::'))->toBeFalse("{$file} references Craft::");
        expect(preg_match('/\bcraft\\\\/', $code))->toBe(0, "{$file} references the craft\\ namespace");
        expect(str_contains($code, 'BrandColorRecord'))->toBeFalse("{$file} reads brand colors directly");
    }
});

it('gives exactly the I3b, J4b, J8, gradient, A7, edge fade, shadow, outline, move and stroke groups a custom value, each template in its own utility, whose match accepts it', function () {
    $groups = fl_rdt_sources()['groups'];
    $custom = array_filter(array_map(fn (array $d) => $d['custom'], $groups), fn (?array $c) => $c !== null);
    $samples = ['length' => '547px', 'ratio' => '1.1', 'em' => '-0.02em', 'cqw' => '22.08cqw', 'gradient' => 'radial-gradient(50%_50%_at_50%_50%,var(--fl-c-navy)_0%,transparent_100%)', 'shadow' => '0px_-4px_20px_0px_#0000001a', 'stroke' => '0px_1px_0px_0px_var(--fl-c-navy)', 'percent' => '15%', 'ms' => '400ms', 's' => '24s', 'offset' => '-7px', 'place' => '-1.5%'];

    $expected = FL_RDT_CUSTOM;
    ksort($custom);
    ksort($expected);

    expect($custom)->toBe($expected);
    foreach ($custom as $name => $def) {
        $class = str_replace('{v}', $samples[$def['kind']], $def['class']);
        expect(preg_match('/' . $groups[$name]['match'] . '/', $class))->toBe(1, "{$name}: match rejects {$class}");
        $prefix = strstr($def['class'], '[', true);
        // Tailwind writes an exact background size with bg-size-[…], beside its bg-cover and bg-contain.
        if ($prefix !== '' && $prefix !== 'bg-size-') {
            expect(array_filter(array_column($groups[$name]['values'], 'class'), fn ($c) => is_string($c) && str_starts_with($c, $prefix)))->not->toBeEmpty("{$name}: {$prefix} is not the group's utility");
        }
    }
});

it('ends alignItems and alignSelf with stretch, keeping the order of the other values (I3c)', function () {
    $groups = fl_rdt_sources()['groups'];

    expect($groups['alignItems']['values'])->toBe([
        ['value' => 'left', 'class' => 'items-start'],
        ['value' => 'center', 'class' => 'items-center'],
        ['value' => 'right', 'class' => 'items-end'],
        ['value' => 'stretch', 'class' => 'items-stretch'],
    ])->and($groups['alignSelf']['values'])->toBe([
        ['value' => 'left', 'class' => 'self-start'],
        ['value' => 'center', 'class' => 'self-center'],
        ['value' => 'right', 'class' => 'self-end'],
        ['value' => 'auto', 'class' => 'self-auto'],
        ['value' => 'stretch', 'class' => 'self-stretch'],
    ]);
});

it('builds through RegistryBuilder with the same order, metadata and expanded values', function () {
    $src = fl_rdt_sources();
    $registry = RegistryBuilder::build(RegistryBuilder::loadSources(fl_rdt_dir()), TokenSets::defaults())->toArray();
    $local = fl_rdt_value_maps($src['groups'], TokenSets::defaults());

    expect($registry['order'])->toBe(array_keys($local));
    foreach (['profiles', 'sections', 'breakpoints', 'states', 'system'] as $key) {
        expect($registry[$key])->toBe($src[$key], "{$key} changed through RegistryBuilder");
    }
    foreach ($local as $name => $map) {
        foreach (array_diff(FL_RDT_GROUP_KEYS, ['values']) as $key) {
            expect($registry['groups'][$name][$key])->toBe($src['groups'][$name][$key], "{$name}.{$key} changed through RegistryBuilder");
        }
        $built = [];
        foreach ($registry['groups'][$name]['values'] as $entry) {
            $built['k:' . $entry['value']] = $entry['class'];
        }
        expect($built)->toBe($map, "{$name}: RegistryBuilder expansion differs");
    }
});

it('compiles the text box and width groups (textAlignY, textWrap, minHeight) to the classes the browser needs, per breakpoint', function () {
    $compiler = new Compiler(RegistryBuilder::build(RegistryBuilder::loadSources(fl_rdt_dir()), TokenSets::defaults()));

    expect($compiler->compileNode(['style' => ['textAlignY' => ['lg' => 'center'], 'textWrap' => 'nowrap', 'minHeight' => ['lg' => '85px']]]))->toBe('lg:content-center whitespace-nowrap lg:min-h-[85px]')
        ->and($compiler->compileNode(['style' => ['textAlignY' => ['base' => 'bottom', 'md' => 'top'], 'textWrap' => ['base' => 'nowrap', 'lg' => 'wrap']]]))->toBe('content-end md:content-start whitespace-nowrap lg:whitespace-normal');
});

it('lets a button shrink to 97 % while pressed and an outline sit outside the box, as a focus ring does (the motion standard)', function () {
    $groups = fl_rdt_sources()['groups'];
    $classes = static fn (string $name): array => array_column($groups[$name]['values'], 'class', 'value');

    expect($classes('scale')['97'])->toBe('scale-97')
        ->and(array_slice($classes('outlineInset'), 4, null, true))->toBe(['out-thin' => 'outline-offset-1', 'out-medium' => 'outline-offset-2', 'out-thick' => 'outline-offset-4'])
        ->and($groups['outlineInset']['label'])->toBe('Outline offset');
});

it('plays every hover animation on the keyboard focus too (WCAG 2.4.7, the motion standard)', function () {
    $groups = fl_rdt_sources()['groups'];

    foreach (['hoverEffect', 'linkHoverEffect'] as $name) {
        foreach ($groups[$name]['values'] as $entry) {
            $tokens = preg_split('/\s+/', $entry['class'], -1, PREG_SPLIT_NO_EMPTY);
            foreach ($tokens as $token) {
                if (str_starts_with($token, 'hover:')) {
                    expect(in_array('focus-visible:' . substr($token, strlen('hover:')), $tokens, true))->toBeTrue("{$name}.{$entry['value']}: {$token}");
                }
            }
        }
    }
});

it('rings a form option while the control the forms plugin renders before it, or a link inside it, has the keyboard focus (Option focus)', function () {
    $src = fl_rdt_sources();
    $ring = array_keys(array_filter($src['groups'], fn (array $d): bool => in_array('optionFocus', $d['states'], true)));
    sort($ring);
    $expected = Registry::FOCUS_RING_GROUPS;
    sort($expected);

    expect(array_column($src['states'], 'prefix', 'key')['optionFocus'])->toBe('[[data-fl-choice]:focus-visible+&,&_:focus-visible]:')
        ->and(Registry::CONTROL_STATES['optionFocus'])->toBe(['form:option'])
        ->and(Registry::STATE_TIMING['optionFocus'])->toBe(['fast', 'brand-out'])
        ->and($ring)->toBe($expected)
        ->and($src['profiles']['form:option'])->toBe($src['profiles']['form:text'])
        ->and(Registry::takesControlState('optionFocus', 'form:option', 'label'))->toBeTrue()
        ->and(Registry::takesControlState('optionFocus', 'form:text', 'label'))->toBeFalse()
        ->and(Registry::takesControlState('optionFocus', 'form:control', 'input'))->toBeFalse();
});

it('gives every item hover its keyboard twin: Item focus, while the item itself or something inside it has the keyboard focus', function () {
    $src = fl_rdt_sources();
    $groups = $src['groups'];
    $itemHover = array_keys(array_filter($groups, fn (array $d): bool => in_array('itemHover', $d['states'], true)));

    expect(Registry::ITEM_FOCUS)->toBe('itemFocus')
        ->and(array_column($src['states'], 'prefix', 'key')['itemFocus'])->toBe('group-fl-focus-visible-within/item:')
        ->and(Registry::STATE_TIMING['itemFocus'])->toBe(['fast', 'brand-out'])
        ->and(array_keys(array_filter($groups, fn (array $d): bool => in_array('itemFocus', $d['states'], true))))->toBe($itemHover);
});

it('gives every hover look its keyboard twin on a box that takes no focus: Focus inside, while something inside it has the keyboard focus', function () {
    $src = fl_rdt_sources();
    $groups = $src['groups'];
    $hover = array_keys(array_filter($groups, fn (array $d): bool => in_array('hover', $d['states'], true)));

    expect(Registry::FOCUS_INSIDE)->toBe('focusInside')
        ->and(array_column($src['states'], 'prefix', 'key')['focusInside'])->toBe('has-focus-visible:')
        ->and(Registry::STATE_TIMING['focusInside'])->toBe(['fast', 'brand-out'])
        ->and(array_keys(array_filter($groups, fn (array $d): bool => in_array('focusInside', $d['states'], true))))->toBe($hover);
});
