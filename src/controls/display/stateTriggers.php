<?php

// States that share another state's tab (docs/specs/P9-COMPONENT-HOVER.md): state key => {tab, label}, the tab
// that edits it and the label of its choice there ("Activates on: This element | The item | The component",
// P10; "The {root}" is the style's root, lower case: "The button", P13). A state
// without an entry is a tab of its own.

return [
    'hover' => ['tab' => 'hover', 'label' => 'This element'],
    'itemHover' => ['tab' => 'hover', 'label' => 'The item'],
    'groupHover' => ['tab' => 'hover', 'label' => 'The component'],
    // Inside a button or link style (P13): the button or link it dresses, named after the style's root.
    'styleHover' => ['tab' => 'hover', 'label' => 'The {root}'],
    // The active look (docs/figma/J6-TABS.md): the active tab or panel itself, or what lies inside the active tab.
    'active' => ['tab' => 'active', 'label' => 'This element'],
    'activeTab' => ['tab' => 'active', 'label' => 'Its tab'],
    // A form's look (docs/integrations/FORMS-PRESET-LOOK.md): a control's own focus, error or disabled look, or, for a
    // part inside a form field, its field's focus or errors.
    'focus' => ['tab' => 'focus', 'label' => 'This element'],
    // The keyboard's twins of the item and style hovers: the item around the node, or the button or link a style dresses;
    // and of a box's own hover where the box takes no focus: something inside it.
    'itemFocus' => ['tab' => 'focus', 'label' => 'The item'],
    'styleFocus' => ['tab' => 'focus', 'label' => 'The {root}'],
    'focusInside' => ['tab' => 'focus', 'label' => 'Something inside'],
    'fieldFocus' => ['tab' => 'focus', 'label' => 'Its field'],
    // A form option, while its own control has the keyboard focus (Option focus).
    'optionFocus' => ['tab' => 'focus', 'label' => 'Its control'],
    // A control's focus while it sits over a picture or a video, where a style draws its ring in two tones.
    'mediaFocus' => ['tab' => 'focus', 'label' => 'Over an image'],
    'invalid' => ['tab' => 'invalid', 'label' => 'This element'],
    'fieldInvalid' => ['tab' => 'invalid', 'label' => 'Its field'],
    'disabled' => ['tab' => 'disabled', 'label' => 'This element'],
    'pressed' => ['tab' => 'pressed', 'label' => 'This element'],
    'expanded' => ['tab' => 'expanded', 'label' => 'This element'],
    'inExpanded' => ['tab' => 'expanded', 'label' => 'Its toggle'],
    'paused' => ['tab' => 'paused', 'label' => 'This element'],
    'inPaused' => ['tab' => 'paused', 'label' => 'Its control'],
    // A nav once the page has scrolled, or what it holds.
    'scrolled' => ['tab' => 'scrolled', 'label' => 'This element'],
    'inScrolled' => ['tab' => 'scrolled', 'label' => 'Its header'],
    'stuck' => ['tab' => 'stuck', 'label' => 'This element'],
    'inStuck' => ['tab' => 'stuck', 'label' => 'Its sticky container'],
    // A countdown's look once it has reached zero (docs/specs/COUNTDOWN.md), or what it holds.
    'ended' => ['tab' => 'ended', 'label' => 'This element'],
    'inEnded' => ['tab' => 'ended', 'label' => 'Its countdown'],
    // An alternating list (docs/specs/TIMELINE.md): an item's own look on even positions, or what an even item holds.
    'even' => ['tab' => 'even', 'label' => 'This element'],
    'inEven' => ['tab' => 'even', 'label' => 'Its item'],
];
