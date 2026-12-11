<?php

// The surfaces and corners standard as it reached the shipped presets (docs/specs/LAYOUT.md § Surfaces and corners,
// 2026-11-29): a shipped design change presets/install brings, which no upgrade makes. The tests that replay how a
// stored preset reaches today's shipped one apply it last.

const FL_SC_CARD = ['bgColor' => 'white', 'borderWidth' => 'thin', 'borderColor' => 'neutral-200', 'borderRadius' => 'lg', 'ground' => 'page'];

// Component => handle => node => [groups set at rest, groups removed]
const FL_SC_EDITS = [
    'button-style' => [
        'outline-dark' => ['button' => [['borderRadius' => 'full'], []]],
        'outline' => ['button' => [['borderRadius' => 'full'], []]],
        'solid-dark' => ['button' => [['borderRadius' => 'full'], []]],
        'solid' => ['button' => [['borderRadius' => 'full'], []]],
    ],
    'carousel' => ['minimal' => ['image' => [['borderRadius' => 'lg'], []]]],
    'content' => [
        'card' => ['grid' => [[], ['boxShadow']]],
        'image-left' => ['image' => [['borderRadius' => 'lg'], []]],
        'image-right' => ['image' => [['borderRadius' => 'lg'], []]],
    ],
    'countdown' => ['boxes' => [
        'daysUnit' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []],
        'hoursUnit' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []],
        'minutesUnit' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []],
        'secondsUnit' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []],
    ]],
    'cta' => [
        'media-left' => ['card' => [['bgColor' => 'white', 'ground' => 'page'], []], 'image' => [['borderRadius' => 'lg'], []]],
        'media-top' => ['card' => [['bgColor' => 'white', 'ground' => 'page'], []], 'image' => [['borderRadius' => 'lg'], []]],
        'text-center' => ['card' => [['bgColor' => 'white', 'ground' => 'page'], []], 'image' => [['borderRadius' => 'lg'], []]],
        'text-left' => ['card' => [['bgColor' => 'white', 'ground' => 'page'], []], 'image' => [['borderRadius' => 'lg'], []]],
    ],
    'entries' => [
        'blog-cards' => ['item' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'featured-grid' => ['item' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'portfolio-grid' => ['item' => [['borderRadius' => 'lg'], []]],
    ],
    'faqs' => [
        'accordion' => ['item' => [FL_SC_CARD, []]],
        'two-columns' => ['card' => [['borderRadius' => 'lg'], []]],
    ],
    'feature' => [
        'feature-grid' => ['item' => [['borderColor' => 'neutral-200'], []]],
        'illustrated-cards' => ['item' => [['borderColor' => 'neutral-200'], []], 'image' => [['borderRadius' => 'lg'], []]],
        'numbered-list' => ['item' => [FL_SC_CARD + ['paddingAll' => 'lg'], ['paddingBottom', 'borderWidthBottom']]],
    ],
    'footer' => [
        'newsletter-band' => ['formBox' => [['bgColor' => 'white', 'borderWidth' => 'thin', 'borderColor' => 'neutral-200', 'ground' => 'page'], []]],
        'newsletter-column' => ['formBox' => [['bgColor' => 'white', 'ground' => 'page'], []]],
    ],
    'nav' => [
        'links-center' => ['dropdownPanel' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'links-left' => ['dropdownPanel' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'links-right' => ['dropdownPanel' => [['borderRadius' => 'lg', 'borderColor' => 'neutral-200'], []]],
        'links-right-dark' => ['dropdownPanel' => [['borderRadius' => 'lg'], []]],
        'links-right-light' => ['dropdownPanel' => [['borderRadius' => 'lg'], []]],
    ],
    'pricing' => [
        'detailed' => ['card' => [['borderRadius' => 'lg'], []], 'featuredCard' => [['borderRadius' => 'lg'], []]],
        'featured' => ['card' => [['borderRadius' => 'lg'], []], 'featuredCard' => [['borderRadius' => 'lg'], []]],
        'monthly-yearly' => ['card' => [['borderRadius' => 'lg'], []], 'featuredCard' => [['borderRadius' => 'lg'], []]],
    ],
    'section' => ['popup-centered' => ['panel' => [['borderRadius' => 'lg', 'borderWidth' => 'thin', 'borderColor' => 'neutral-200', 'boxShadow' => 'lg'], []]]],
    'toc' => ['card' => ['nav' => [['bgColor' => 'white', 'borderColor' => 'neutral-200', 'ground' => 'page'], []]]],
];

// The button style Secondary, which every button after the first takes in the CTA and Hero presets (decision 3)
const FL_SC_SECONDARY = '37497ec2-6f0e-43d0-b78e-70eadd088944';

// The visual review of 2026-11-30 (docs/internal/roadmap/QA-2026-11-30.md) and its decision 3: shipped design fixes of the same
// kind. A map value replaces its group whole; 'ref' among the removed takes the node's style reference away; a null
// node goes; a node's 'stateRefs' key sets its stateRefs.
const FL_SC_REVIEW = [
    'brands' => ['row' => ['wrapper' => [['gap' => 'lg'], []], 'item' => [['imageWidth' => ['base' => '32', 'md' => '44']], []]]],
    'feature' => ['split-showcase' => ['imageCol' => [['containerDisplay' => 'grid'], []]]],
    'nav' => [
        'links-center' => [
            'link' => [['textColor' => ['hover' => 'neutral-500/80'], 'transition' => 'default'], ['ref']],
            'dropdown' => [[], ['ref']],
            'dropdownHeaderLink' => null,
        ],
        'links-right-dark' => ['barTop' => [['bgColor' => 'white'], []], 'barMiddle' => [['bgColor' => 'white'], []], 'barBottom' => [['bgColor' => 'white'], []]],
    ],
    'cta' => [
        'media-left' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]]],
        'media-top' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]]],
        'text-center' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]]],
        'text-left' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]]],
    ],
    'hero' => [
        'centered' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]], 'buttonsRow' => [[], ['alignItems']]],
        'full-screen' => ['button' => [[], [], ['notFirst' => FL_SC_SECONDARY]], 'buttonsRow' => [[], ['alignItems']]],
    ],
];

// The image frames of 2026-12-11 (CHANGELOG, Split Showcase and Featured + Grid frame their image at 3:2): a box that
// declared only a minimum height took its file's height, which no image size could bound. A shipped design change of
// the same kind.
const FL_SC_FRAMES = [
    'entries' => ['featured-grid' => ['featuredImageCol' => [[
        'aspectRatio' => ['base' => '18/12', 'md' => 'auto'],
        'maxHeight' => ['md' => '640px'],
        'alignSelf' => ['base' => 'left', 'md' => 'stretch'],
    ], []]]],
    'feature' => ['split-showcase' => ['imageCol' => [['aspectRatio' => '18/12'], []]]],
];

// Pre:  $settings are a preset's settings; $handle its current shipped handle
// Post: returns them with the standard's, the review's and the frames' edits for that preset: each group set at rest
//       (another breakpoint's or state's value kept, unless the value is a map), each removed group or reference gone
function fl_sc_apply(string $component, string $handle, array $settings): array
{
    foreach ([FL_SC_EDITS, FL_SC_REVIEW, FL_SC_FRAMES] as $edits) {
        foreach ($edits[$component][$handle] ?? [] as $node => $edit) {
            if ($edit === null) {
                unset($settings['nodes'][$node]);
                continue;
            }
            [$set, $remove] = $edit;
            if (isset($edit[2])) {
                $settings['nodes'][$node]['stateRefs'] = $edit[2];
            }
            $style = $settings['nodes'][$node]['style'] ?? [];
            foreach ($set as $group => $value) {
                $style[$group] = is_array($value) ? $value : (is_array($style[$group] ?? null) ? ['base' => $value] + $style[$group] : $value);
            }
            foreach ($remove as $group) {
                if ($group === 'ref') {
                    unset($settings['nodes'][$node]['ref']);
                } else {
                    unset($style[$group]);
                }
            }
            $settings['nodes'][$node]['style'] = $style;
        }
    }

    return $settings;
}
