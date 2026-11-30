<?php

// Panel section overrides (P4-CONTRACTS §0.2.13, EI E21): on button-shaped nodes (the profiles button, tag:a and
// tag:button) the border groups render in the Button section, under its quick picks, instead of in Border. The per-side
// widths and
// borderStyle move with borderWidth so a button never shows a side or a style without its width, and the
// corner radii with borderRadius.

$overrides = [];
foreach (['button', 'tag:a', 'tag:button'] as $profile) {
    foreach (['borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft', 'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'borderStyle', 'borderColor', 'outlineWidth', 'outlineInset', 'outlineColor', 'outlineStyle', 'stroke'] as $group) {
        $overrides[] = ['profile' => $profile, 'group' => $group, 'section' => 'button'];
    }
}

return $overrides;
