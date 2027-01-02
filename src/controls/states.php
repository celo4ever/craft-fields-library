<?php

// Interaction states a group may declare in its `states` list, in canonical order (contract §3). The item
// hover (docs/specs/P10-ITEM-HOVER.md) applies while the pointer is on the item the node is in (a card of a
// list, a manifest node marked 'item'): its prefix names the group system.itemGroup puts on that item. The
// component hover (docs/specs/P9-COMPONENT-HOVER.md) applies while the pointer is on the node's component: its
// prefix names the group system.componentGroup puts on the component's root. The style hover
// (docs/specs/P13-STYLE-ICON.md) applies, inside a button or link style, while the pointer is on the button or link
// the style dresses: its prefix names the group system.styleGroup puts on that element. The active states
// (docs/figma/J6-TABS.md) apply while the tabs runtime marks the node, or a node around it, data-active. The form
// states (docs/integrations/FORMS-PRESET-LOOK.md) use the browser's own marks, which a forms plugin keeps: a control's
// keyboard focus, its aria-invalid, its disabled attribute; the field states apply to what lies inside a form field
// (a manifest node marked 'field') while a control of it has the focus or is invalid: their prefixes name the group
// system.fieldGroup puts on that field. The current slide applies to a carousel's dot (docs/specs/CAROUSEL.md) while the
// runtime marks its button aria-current, so the dot of the slide in view: it applies inside the element so marked.
//
// Pressed is a button's or a link's look while the pointer holds it down (:active), such as a carousel control's.
//
// Option focus is a form option's look while the keyboard focus is on its own control, which a forms plugin may draw on
// the option and hide (Formie's checkbox and radio), or on a link inside its text: the adapter marks that control
// (FormProvider::CHOICE_MARK) and renders it just before the option, so the option can show the focus the control cannot.
// Like Focus, it follows the keyboard alone (:focus-visible).
//
// Item focus and Style focus are the keyboard's twins of Item hover and Style hover (the motion standard: every hover look
// has a focus look of the same care): Item focus applies while the item around the node, or anything inside it, has the
// keyboard focus (the plugin's variant fl-focus-visible-within, resources/css/variants.css: :focus-visible on the item or
// inside it, so a card whose link the keyboard reaches shows its hover look, and an item that is itself the button too;
// the focus a click gives a link or a button in Chromium and Firefox would keep the look after the pointer has left);
// Style focus while the button or link a style dresses has the keyboard focus (:focus-visible).
//
// Focus inside is the keyboard's twin of a hover look on a box no visitor focuses, such as a FAQ's item around its
// question: it applies while something inside the box has the keyboard focus (:has(:focus-visible)). The focus a click
// gives a button in Chromium and Firefox would keep the hover look on the box after the pointer has left it.
//
// First item and Last item are a list item's look while it is the first or the last of its list (:first-child,
// :last-child), such as the last one drawing no divider: a node the manifest marks item takes them, on its spacing and
// its border widths (Registry::POSITION_STATES). Even item is its look on even positions (:nth-child(even)), and In an
// even item the look of a node inside an even item (group-even/item:, which a node takes as it takes the item hover,
// Registry::ITEM_STATES), so a list alternates its items, such as a timeline's two sides (docs/specs/TIMELINE.md): they
// join the groups that lay a list out, its spacing and borders, its flex placement, its text alignment and its insets.
//
// The runtime states (docs/specs/P15-EVERY-VALUE.md) are the marks the front-end runtime sets, which presets style: a
// disclosure's aria-expanded (open: the toggle itself, or a node inside it, such as a chevron or a hamburger's bars),
// a panel the runtime opens, which carries data-fl-open while open (closed: the look it takes without it, so its own
// look is the open one the editor shows), a control whose motion the visitor paused (data-fl-paused: a carousel's
// rotation control, a video's or a strip's pause button, or a node inside it, such as its icons), and a nav while the
// page is scrolled (data-fl-scrolled) or while it hides on scrolling down (data-fl-scroll-hidden), and, once scrolled, what
// it holds (Inside a scrolled header: a node inside one its manifest names for scrolled, Registry::IN_SCROLLED). Stuck is a sticky
// element's look while it sticks (data-fl-stuck, docs/specs/STICKY.md), and Inside a stuck element its children's; a node
// takes them by its settings, not its manifest (Registry::STICKY_STATES): Stuck where its position is sticky, Inside a
// stuck element where a node around it is. Appearing is the
// look an element starts from as it appears (@starting-style), so its transition fades or slides it in: only with
// motion, so a visitor who asks for reduced motion sees it at once. The nodes that take each are the ones the
// manifest's editor.states names (ComponentDefinition::takesRuntimeState()).
//
// Focus over an image is an element's focus look while it sits over a picture or a video: the renderer marks the
// element that draws one under its content data-fl-media (a block's own background, a node's own background image, or a
// node its manifest declares 'media', such as a hero carousel's slides), and a button or link style draws its ring there
// in two tones (Registry::MEDIA_RING), since no single ink holds on every pixel of a photo. Its variant names that mark
// twice, so its rule outranks by specificity the element's own focus look and a style after the first's (not-first:,
// whose :first-child counts as much as one mark), whatever order the CSS writes them in: over a picture, a button
// after the first keeps the media ring its first style draws there unless its own style draws one of its own.

return [
    ['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover'],
    ['key' => 'itemHover', 'prefix' => 'group-hover/item:', 'label' => 'Item hover'],
    ['key' => 'groupHover', 'prefix' => 'group-hover/fl:', 'label' => 'Component hover'],
    ['key' => 'styleHover', 'prefix' => 'group-hover/style:', 'label' => 'Style hover'],
    // A list item while the pointer is on another item of its list (resources/css/variants.css), such as the others
    // dimming around the one pointed at: a node the manifest marks item takes it, on its opacity.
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
    // What a nav holds once the page has scrolled (data-fl-scrolled around it), such as a bar inside it that turns solid.
    ['key' => 'inScrolled', 'prefix' => 'in-data-fl-scrolled:', 'label' => 'Inside a scrolled header'],
    ['key' => 'stuck', 'prefix' => 'data-fl-stuck:', 'label' => 'Stuck'],
    ['key' => 'inStuck', 'prefix' => 'in-data-fl-stuck:', 'label' => 'Inside a stuck element'],
    // A countdown that has reached zero (data-fl-ended, docs/specs/COUNTDOWN.md), and what it holds.
    ['key' => 'ended', 'prefix' => 'data-fl-ended:', 'label' => 'Ended'],
    ['key' => 'inEnded', 'prefix' => 'in-data-fl-ended:', 'label' => 'Inside an ended countdown'],
    // A table of contents' link to the section in view (aria-current, docs/specs/TOC.md).
    ['key' => 'current', 'prefix' => 'aria-[current=true]:', 'label' => 'Current'],
    // A video slot playing as a loop (the video fragment's data-fl-video, the block's «Plays as» or the design's).
    ['key' => 'loop', 'prefix' => 'data-[fl-video=loop]:', 'label' => 'Playing as a loop'],
    // A block drawing a background video under its content (data-fl-media="video" on the node the video fills): its own
    // content keeps clear of that video's pause control at its bottom-right (docs/specs/A11Y.md).
    ['key' => 'backgroundVideo', 'prefix' => 'data-[fl-media=video]:', 'label' => 'With a background video'],
];
