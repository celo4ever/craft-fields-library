<?php

// Form theme (P15, docs/specs/P15-EVERY-VALUE.md; docs/integrations/FORMS-PRESET-LOOK.md): the colours, corners and type a
// forms plugin draws its own controls with where a preset styles no part of the form (a check's tick, a focus ring, an
// inner control of an enhanced select), on the form fragment's wrapper. Each sets a neutral variable, --fl-form-*, which
// every element inside inherits; a forms plugin's adapter reads it (forms\FormieTheme::cssVars()), its fallback the Brand
// value the adapter used before 2.19.0. Core names no forms plugin here.

// Pre:  $variable is the --fl-form-* variable; $tokens the token set of its colours
// Post: returns the values of a colour of the theme: white, black, the Brand's colours, the ink tokens among them
$colors = static fn (string $variable, string $tokens): array => [
    ['value' => 'white', 'class' => "[{$variable}:var(--fl-white)]"],
    ['value' => 'black', 'class' => "[{$variable}:var(--fl-black)]"],
    ['@tokens' => $tokens, 'class' => "[{$variable}:var(--fl-{token})]"],
    ['@tokens' => 'namedColors', 'class' => "[{$variable}:var(--fl-c-{token})]"],
];

// Pre:  $label, $widget and $values as a group's; $variable the variable it sets
// Post: returns a group of the theme: no breakpoint, no state, on the form's wrapper
$theme = static fn (string $label, string $widget, string $variable, array $values): array => [
    'label'       => $label,
    'section'     => 'form-theme',
    'widget'      => $widget,
    'responsive'  => false,
    'ranges'      => false,
    'states'      => [],
    'appearance'  => false,
    'universal'   => false,
    'boxModel'    => null,
    'match'       => '^\[' . $variable . ':[^\]]+\]$',
    'visibleWhen' => null,
    'aliases'     => [],
    'animates'    => null,
    'animatesIn'  => null,
    'custom'      => null,
    'values'      => $values,
];

return [
    'formAccent' => $theme('Accent', 'colorDots', '--fl-form-accent', $colors('--fl-form-accent', 'bgColors')),
    'formAccentHover' => $theme('Accent on hover', 'colorDots', '--fl-form-accent-hover', $colors('--fl-form-accent-hover', 'bgColors')),
    'formEdge' => $theme('Field edge', 'colorDots', '--fl-form-edge', $colors('--fl-form-edge', 'bgColors')),
    'formFocus' => $theme('Focus ring', 'colorDots', '--fl-form-focus', $colors('--fl-form-focus', 'bgColors')),
    'formHeading' => $theme('Headings', 'colorDots', '--fl-form-heading', $colors('--fl-form-heading', 'textColors')),
    'formText' => $theme('Text', 'colorDots', '--fl-form-text', $colors('--fl-form-text', 'textColors')),
    'formMuted' => $theme('Muted text', 'colorDots', '--fl-form-muted', $colors('--fl-form-muted', 'textColors')),
    'formLink' => $theme('Links', 'colorDots', '--fl-form-link', $colors('--fl-form-link', 'textColors')),
    'formLinkHover' => $theme('Links on hover', 'colorDots', '--fl-form-link-hover', $colors('--fl-form-link-hover', 'textColors')),
    'formButtonText' => $theme('Button text', 'colorDots', '--fl-form-button-text', $colors('--fl-form-button-text', 'textColors')),
    'formRadius' => $theme('Corners', 'segmented', '--fl-form-radius', [
        ['value' => 'none', 'class' => '[--fl-form-radius:0px]'],
        ['@tokens' => 'radius', 'class' => '[--fl-form-radius:var(--fl-radius-{token})]'],
        ['value' => 'full', 'class' => '[--fl-form-radius:9999px]'],
    ]),
    // A text style's family and size, the text of the controls the plugin draws.
    'formTextStyle' => $theme('Text style', 'pills', '--fl-form-font', [
        ['@tokens' => 'textStyles', 'class' => '[--fl-form-font:var(--fl-text-{token}-family)] [--fl-form-size:var(--fl-text-{token})]'],
    ]),
];
