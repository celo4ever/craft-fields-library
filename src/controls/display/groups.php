<?php

// Editor display of the registry groups (P4-CONTRACTS §3.1): what the group's own definition cannot say.
// Every group gets {widget, label} from its registry definition unless an entry here overrides them;
// 'help' is a short hint under the label; 'grid' places the focal-grid cells;
// 'clearsDependents' makes the panel's clear of the group at a breakpoint also clear, at that breakpoint
// only, every group whose visibleWhen tests it on the node itself (EI E41, Q12);
// 'requiresBg' shows the group only on a node that has a background image (the image's own settings), or a gradient
// in its background colour, which they lay out the same way;
// 'tags' shows a universal group only on a node of one of these tags, or one that stores a value in it (the panel review,
// 2026-11-28): what the property styles, as CSS applies it, so an h1 lists no list marker and a div no SVG paint.
// 'fallback' names the value the plugin draws while a preset sets none, 'buttons' the values kept as buttons beside a
// list, 'advanced' a developer's property, which the panel folds under «More», 'crossAxis' whose cross axis an alignment
// follows ('self', the element's, or 'parent', its parent's), so its icons turn with it.

// The tags a list's, an SVG's, a table's and an inline element's own properties style.
$listTags = ['ul', 'ol', 'li'];
$svgTags = ['svg', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'g'];
$inlineTags = ['span', 'a', 'img', 'svg', 'video', 'input', 'select', 'textarea', 'button', 'label', 'time', 'strong', 'em', 'b', 'i', 'small', 'sub', 'sup', 'code', 'mark', 'td', 'th'];

return [
    // A developer's properties, folded under «More» at their section's end (the panel review, 2026-11-28).
    'willChange' => ['advanced' => true],
    'contain' => ['advanced' => true],
    'containerType' => ['advanced' => true],
    'userSelect' => ['advanced' => true],
    'touchAction' => ['advanced' => true],
    'placeItems' => ['advanced' => true],
    'justifyItems' => ['advanced' => true],
    'placeContent' => ['advanced' => true],
    'listStyleType' => ['tags' => $listTags],
    'listStylePosition' => ['tags' => $listTags],
    'indent' => ['tags' => [...$listTags, 'blockquote']],
    'svgFill' => ['tags' => $svgTags],
    'svgStroke' => ['tags' => $svgTags],
    'svgStrokeWidth' => ['tags' => $svgTags],
    'tableLayout' => ['tags' => ['table']],
    'borderCollapse' => ['tags' => ['table']],
    'objectPosition' => [
        'grid' => [
            ['top-left', 'top', 'top-right'],
            ['left', 'center', 'right'],
            ['bottom-left', 'bottom', 'bottom-right'],
        ],
    ],
    'transformOrigin' => [
        'grid' => [
            ['top-left', 'top', 'top-right'],
            ['left', 'center', 'right'],
            ['bottom-left', 'bottom', 'bottom-right'],
        ],
        'help' => 'The point the element scales and turns around.',
    ],
    'position' => ['help' => 'Absolute and fixed take the element out of the flow and place it by its insets: absolute inside the nearest positioned element around it, fixed on the screen. Sticky keeps it in view while its parent scrolls.'],
    'pointerEvents' => ['help' => 'None lets clicks and the pointer go through the element to what lies under it, as a layer over a picture needs.'],
    'isolation' => ['advanced' => true, 'help' => 'Keeps a layer placed behind (a negative stack order) inside the element instead of behind the page.'],
    'spaceY' => ['help' => 'Vertical space between stacked children; Overlap 1 px draws the borders they share once. Flex and grid containers use Gap otherwise.'],
    'spaceX' => ['help' => 'Horizontal space between the children of a row; Overlap 1 px draws the borders they share once. Flex and grid containers use Gap otherwise.'],
    'shape' => ['help' => 'Cuts this element’s background colour to the shape. Give it the colour of the section next to it, so the edge takes the shape.'],
    'shapeRepeat' => ['help' => 'How many times the shape repeats across the width.'],
    'ground' => ['help' => 'Makes the Text and Accent colours inside readable on this element’s background: Dark or Brand lighten them, Tinted darkens them on a light grey, Page brings them back inside a band.'],
    'placeholderColor' => ['help' => 'The colour of the hint a field shows while it is empty.'],
    'caretColor' => ['help' => 'The colour of the text cursor while the field is being typed in.'],
    'centerX' => ['help' => 'Centers the element with automatic left and right margins.'],
    'containerDisplay' => ['help' => 'Flex and grid unlock the layout controls below.', 'clearsDependents' => true],
    'gridCols' => ['help' => 'Equal-width columns of the grid.'],
    // A text size and a weight are overrides of the element's text style: a short list keeps the section compact, the
    // Brand's sizes grouped by their style (DisplayBuilder::styleParts()).
    'textSize' => ['widget' => 'select'],
    'fontWeight' => ['widget' => 'segmented'],
    'textScale' => ['help' => 'The text size as a share of the component’s width, so the text grows and shrinks with it. It replaces Text size.'],
    'textAlignY' => ['help' => 'Where the lines sit when the text box is taller than them, such as a fixed height.'],
    'textWrap' => ['help' => 'No wrap keeps each line whole, however narrow the box; a line break still starts a new one.'],
    'overflowX' => ['help' => 'Auto lets the content scroll sideways when it is wider than the element, such as a row of cards on phones.'],
    'outlineWidth' => ['help' => 'A line drawn over the edge of the content, taking no room, like a Figma stroke inside a frame.'],
    'outlineInset' => ['help' => 'Where the outline is drawn: inside the box, its own width putting it just inside the edge, or outside it with a gap, as a focus ring.'],
    'stroke' => ['help' => 'A line inside the edge on the sides you choose, taking no room, like a Figma stroke on some sides or under a pixel. It is drawn under the content, over the background.'],
    'flexGrow' => ['help' => 'Grow takes the free space; Fill shares it evenly with siblings.'],
    'flexShrink' => ['help' => 'Keeps the element at its own size when space runs out.'],
    // Their icons are drawn along a column's cross axis, and turn a quarter where it runs top to bottom.
    'alignItems' => ['crossAxis' => 'self'],
    'alignSelf' => ['crossAxis' => 'parent', 'help' => 'Overrides the parent’s Align items for this element only.'],
    'order' => ['help' => 'Moves the element first, last or to a numbered place inside its flex or grid parent.'],
    'transition' => ['help' => 'Which properties animate when they change. Only what changes animates the colours, opacity, shadow and movement the element\'s states set, and the height an accordion opens to, never another size or spacing. None turns animation off. A visitor who asks for reduced motion sees the change at once.'],
    'transitionDuration' => ['help' => 'Length of the transition, in milliseconds.'],
    'transitionEase' => ['help' => 'How the speed changes during the transition.'],
    'transitionDelay' => ['help' => 'Wait before the transition starts, in milliseconds.'],
    'transitionBehavior' => ['help' => 'Whether an element that closes stays on screen until its transition has run (Transition), or goes at once.'],
    'hoverEffect' => ['help' => 'Effects beyond a property change. Hover colours, shadow and movement are set in the sections above. Unset, the button plays the Brand\'s Button hover (Brand › Motion) once the Brand picks one; an animation here, or None for no animation, keeps this style\'s own instead.'],
    'linkHoverEffect' => ['help' => 'Underline slide and rise use the animated underline settings. Unset, the link plays the Brand\'s Navigation and link hover (Brand › Motion) once the Brand picks one; an animation here, or None for no animation, keeps this style\'s own instead.'],
    'fxFill' => ['help' => 'The colour that slides in behind the label.'],
    'formAccent' => ['fallback' => 'primary-500', 'help' => 'What the form plugin draws in the accent: its buttons, a checked box, the selected option.'],
    'formEdge' => ['fallback' => 'neutral-500', 'help' => 'The edge of its fields. Keep 3:1 against the background (WCAG 1.4.11).'],
    'formFocus' => ['fallback' => 'primary-500', 'help' => 'The ring a field or button takes with the keyboard\'s focus. Keep 3:1 against the background (WCAG 2.4.11).'],
    'formButtonText' => ['fallback' => 'neutral-900', 'help' => 'The text of the form plugin\'s default and secondary buttons, on their light surface.'],
    // The form's text style lists as the element's does: the one in use, the others behind «Show all» (2026-11-28).
    'formTextStyle' => ['widget' => 'textSizeList', 'fallback' => 'body-md', 'help' => 'The family and size of the form plugin\'s own text.'],
    // What the form plugin draws while the preset sets none (forms\FormieTheme::cssVars()): the Brand's, shown as showing through.
    'formAccentHover' => ['fallback' => 'primary-600'],
    'formHeading' => ['fallback' => 'ink-strong'],
    'formText' => ['fallback' => 'ink-body'],
    'formMuted' => ['fallback' => 'ink-soft'],
    'formLink' => ['fallback' => 'ink-accent'],
    'formLinkHover' => ['fallback' => 'ink-accent-strong'],
    'formRadius' => ['widget' => 'select', 'fallback' => 'md'],
    'fxOrigin' => ['help' => 'The side the fill or the underline grows from.'],
    'fxDistance' => ['help' => 'How far the icon moves on hover.'],
    'fxGap' => ['help' => 'The space between the label and its icon in the sliding layers.'],
    'fxDuration' => ['help' => 'Length of the animation, in milliseconds.'],
    'fxEase' => ['help' => 'How the animation speeds up and slows down.'],
    // Typography's own Vertical alignment places the lines in a taller box; this one places an inline element on its line.
    'verticalAlign' => ['tags' => $inlineTags, 'help' => 'Where an inline element, an image or a table cell sits on its line.'],
    // The quarters as buttons, the other steps in the select.
    'opacity' => ['buttons' => ['0', '25', '50', '75', '100']],
    // A flex basis is a size: its keywords and shares as chips, the scale in a select with px (2026-11-28).
    'flexBasis' => ['widget' => 'sized'],
    'overflow' => ['help' => 'Hidden clips the content to the box, like “Clip content” in Figma.'],
    'backdropBlur' => ['help' => 'Blurs what is behind a translucent background (glass effect).'],
    'backdropSaturate' => ['help' => 'Saturates what shows through a translucent background, beside its blur. 100% leaves it as it is.'],
    'fadeLeft' => ['help' => 'Fades the content out toward the left edge over this width, over any background.'],
    'fadeRight' => ['help' => 'Fades the content out toward the right edge over this width, over any background.'],
    'bgSize' => ['requiresBg' => true],
    'bgPosition' => [
        'requiresBg' => true,
        'grid' => [
            ['top-left', 'top', 'top-right'],
            ['left', 'center', 'right'],
            ['bottom-left', 'bottom', 'bottom-right'],
        ],
    ],
    'bgRepeat' => ['requiresBg' => true],
    'zIndex' => ['help' => 'Higher values sit on top of lower ones.'],
    'motion' => ['widget' => 'select', 'help' => 'A motion of the Brand\'s (Brand › Motion). It plays as the page loads, once the element scrolls into view, or with the scroll; a visitor who asks for reduced motion sees none. A Parallax motion moves a picture inside its frame: give it to a picture whose frame clips with Overflow Clip, and play it With the scroll.'],
    'sceneTrigger' => ['help' => 'Unset, the animation always plays. On hover, while the pointer or the focus is on it; on its item\'s hover, while they are on its card. On a phone or a tablet, and for a visitor who asks for reduced motion, it plays as when unset, with its pause button.'],
    'handOff' => ['help' => 'The Section shows the background and text colours of the Section before it until its top crosses the middle of the screen, then changes to its own over the Brand\'s Page duration, its texts switching where both read best, and back on the way up. A Section whose own background is a picture, a video or a gradient, one after such a Section, the page\'s first Section and a popup show their own colours; with reduced motion the change is instant. It reads the Section\'s own Background color and Background tone.'],
    'entranceRole' => ['help' => 'The part of the Brand\'s motion system it plays (Brand › Motion): the page\'s headline enters as the Headline entrance says, letter by letter, word by word or whole; a picture and a block appear on scroll as the Reveal on scroll says. Unset, or while the Brand leaves that choice on Auto, it moves only as its own Motion says. In the page\'s first block a picture and a block show at once, and the headline still enters; a visitor who asks for reduced motion sees it still.'],
    'hoverRole' => ['help' => 'The part of the Brand\'s motion system it plays (Brand › Motion): a list item answers the pointer as the List interaction says (the others dim, it tints or it shifts), a menu link as the Navigation and link hover says (a line, a dot, a block, the other links dimming, or its text rolling up). Unset, or while the Brand leaves that choice on Auto, it answers only as its own hover says, which wins where both set the same property. A link or a button a Link or Button style dresses needs no role here: it plays the Brand\'s Navigation and link hover or Button hover unless its style sets a hover animation of its own.'],
    'cursorLabel' => ['help' => 'While a mouse is over it, and not over a text, a form field or a control inside it, the page\'s Cursor label shows this label by the pointer, in the look of its preset (a Section on a Cursor label preset in Library · Popups). Drag where a drag moves the slides; View on a card\'s link, where a click anywhere on the card opens it. Not on a touch screen, nor with reduced motion; the system cursor stays.'],
    'motionTrigger' => ['help' => 'Unset, the motion plays as the page loads. When in view, once the element first scrolls into view. With the scroll, the scroll drives it instead of a clock: it moves as the element crosses the screen, and back as the visitor scrolls up; a browser that cannot shows the element still. The boxes around it clip with Overflow Clip, not Hidden, Auto or Scroll, which it would follow instead of the page. The page\'s first block plays none of these, so it shows at once.'],
    'animation' => ['help' => 'A loop the element plays without end. Scroll sideways and Scroll up move a strip whose items repeat, such as a row of logos; it pauses from its pause control, under the pointer and for a visitor who asks for reduced motion.'],
    'animationDuration' => ['help' => 'How long one loop takes: longer is slower.'],
    'motionDuration' => ['help' => 'How long one run lasts, unset the motion\'s own.'],
    'motionDelay' => ['help' => 'Wait before the motion starts.'],
    'motionEase' => ['help' => 'How the motion speeds up and slows down, unset the motion\'s own.'],
    'motionIterations' => ['help' => 'Forever keeps it moving: WCAG 2.2.2 asks for a way to pause motion that runs over five seconds beside other content, so give Forever to a Hover look or to a block with a pause control.'],
    'motionStagger' => ['help' => 'On a list\'s items: each starts this much after the one before it, among those that come into view together when it plays When in view, else by its place in the list; none waits longer than the Brand\'s stagger span. Brand follows the Brand\'s stagger step.'],
];
