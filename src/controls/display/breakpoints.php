<?php

// Editor display of the registry breakpoints (P4-CONTRACTS §3.1, REG4): the CSS min-width each prefix
// applies from, and the width the preview frame renders the breakpoint's tab at (scaled to fit the pane).
// A preview width lies in its own range, below the next breakpoint's min-width, so a tab shows only what
// applies at that breakpoint (lg at 1024 px: at 1280 px the xl values would apply).

return [
    'base' => ['minWidth' => 0,    'previewWidth' => 390],
    'sm'   => ['minWidth' => 640,  'previewWidth' => 640],
    'md'   => ['minWidth' => 768,  'previewWidth' => 768],
    'lg'   => ['minWidth' => 1024, 'previewWidth' => 1024],
    'xl'   => ['minWidth' => 1280, 'previewWidth' => 1440],
];
