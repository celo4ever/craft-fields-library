<?php

// Fixed class bundles: the binding of a node's background-image slot to its variable, which the compiler appends
// for the slot (contract §4; its size, position and repeat are the node's own values, P15),
// the named group the renderer puts on a component's root when a node uses the component hover (P9), the
// one it puts on an item when a node inside uses the item hover (P10), the one it puts on a button or link a
// style dresses when a node of the style uses the style hover (P13), the one it puts on a form field when a part
// inside uses a field state (docs/integrations/FORMS-PRESET-LOOK.md), and the size container it puts on the root
// when a node sizes by the component's width (J4b, cqw values).

return [
    'bgImage'        => 'bg-[image:var(--fl-bg)]',
    'bgHoverImage'   => 'hover:bg-[image:var(--fl-bg-hover)]',
    'componentGroup' => 'group/fl',
    'itemGroup'      => 'group/item',
    'styleGroup'     => 'group/style',
    'fieldGroup'     => 'group/field',
    'sizeContainer'  => '@container',
];
