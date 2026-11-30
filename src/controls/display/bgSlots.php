<?php

// Editor display of a node's background-image slots (P4-CONTRACTS §3.1, EI E57): the panel section each
// slot's asset picker renders in, and the panel tab it belongs to ('state': null for Base, a registry
// state key for that state's tab). Both slots render in Background: the image in the Base tab, the hover
// image in the Hover tab. The slots are the keys of a node's 'bg' settings; the registry system classes
// bgImage and bgHoverImage paint them.

return [
    'image' => ['section' => 'background', 'state' => null],
    'hover' => ['section' => 'background', 'state' => 'hover'],
];
