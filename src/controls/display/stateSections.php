<?php

// Panel sections that belong to a state tab (docs/specs/P7-EDITOR-UX.md): state key => section ids. Such a
// section shows only while the panel edits that state, and its groups edit the base value there (the
// animation and the transition apply to the element whatever its state). Every other section shows in
// the Base tab, and in a state tab with the groups that take the state.

return [
    'hover' => ['hover-effect', 'transition'],
    // The hover animations are the element's own (their classes hold hover:), so the component hover only
    // times its values with the transition.
    'itemHover' => ['transition'],
    'groupHover' => ['transition'],
    'styleHover' => ['transition'],
    'siblingHover' => ['transition'],
    // A tab's change of look is timed like a hover's.
    'active' => ['transition'],
    'activeTab' => ['transition'],
    // A control's focus is timed like a hover; an error or a disabled look shows at once.
    'focus' => ['transition'],
    'itemFocus' => ['transition'],
    'styleFocus' => ['transition'],
    'focusInside' => ['transition'],
    'fieldFocus' => ['transition'],
    // A press is timed like a hover.
    'pressed' => ['transition'],
    'expanded' => ['transition'],
    'inExpanded' => ['transition'],
    'closed' => ['transition'],
    'starting' => ['transition'],
    'paused' => ['transition'],
    'inPaused' => ['transition'],
    'scrolled' => ['transition'],
    'scrollHidden' => ['transition'],
    'inScrolled' => ['transition'],
    'stuck' => ['transition'],
    'inStuck' => ['transition'],
    'ended' => ['transition'],
    'inEnded' => ['transition'],
    'current' => ['transition'],
];
