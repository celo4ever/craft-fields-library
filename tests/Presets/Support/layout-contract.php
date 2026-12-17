<?php

// The layout contract of the shipped presets (docs/specs/LAYOUT.md), shared by the tests that check it and the tests that
// replay how a stored preset reaches the current shipped one.

const FL_LC_CONTAINER = ['paddingX' => 'section', 'maxWidth' => 'section', 'centerX' => 'auto'];

// Component => preset handle (or '*') => how it meets the contract: ['root'] its outer element is the frame and the
// container; ['inner', node] its outer element spans the screen bare (a full-width background, a track that runs edge
// to edge) and node is the frame and the container; ['section', paddingTop] a Section's rhythm, its heading contained;
// ['skip', reason] a declared exception.
const FL_LC_PLAN = [
    'brands' => ['scroll' => ['inner', 'heading'], '*' => ['root']],
    'carousel' => ['film-strip' => ['inner', 'heading'], 'hero-slide' => ['inner', 'heading'], '*' => ['root']],
    'columns' => ['*' => ['root']],
    'content' => ['*' => ['root']],
    'cta' => ['*' => ['root']],
    'entries' => ['*' => ['root']],
    'faqs' => ['*' => ['root']],
    'feature' => ['*' => ['root']],
    'form' => ['*' => ['root']],
    'tabs' => ['*' => ['root']],
    'pricing' => ['*' => ['root']],
    'timeline' => ['*' => ['root']],
    'countdown' => ['*' => ['root']],
    'toc' => ['*' => ['root']],
    'testimonials' => ['scroll' => ['inner', 'heading'], '*' => ['root']],
    'hero' => ['*' => ['inner', 'content']],
    'hero-carousel' => ['*' => ['inner', 'content']],
    // Both the current handle (LayoutContractTest, over today's shipped files) and the historical
    // 'ilumnia-*' handle (TemplateValuesUpgradeTest's fl_tv_since(), called with the 2.5.0 fixture's
    // frozen handle, never the renamed one) need a 'skip' entry here — same rule, two lookups.
    'nav' => [
        'links-right-dark' => ['skip', 'pre-layout-contract, kept as a legacy variant'], 'links-right-light' => ['skip', 'pre-layout-contract, kept as a legacy variant'],
        'ilumnia-dark' => ['skip', 'pre-layout-contract, kept as a legacy variant'], 'ilumnia-light' => ['skip', 'pre-layout-contract, kept as a legacy variant'],
        '*' => ['inner', 'container'],
    ],
    'footer' => ['*' => ['inner', 'container']],
    'section' => [
        'vertical-none' => ['section', null],
        'vertical-default' => ['section', 'section'],
        'vertical-wide' => ['section', '2xl'],
        'band-dark-wave' => ['section', 'section'], 'band-slant' => ['section', 'section'], 'sticky-bar' => ['section', 'sm'],
        // Folded in plugin schema 2.23.0, kept for the older shipped sets the upgrade tests replay.
        'vertical-compact' => ['section', 'lg'],
        'band-light' => ['section', 'section'], 'band-grey' => ['section', 'section'], 'band-dark' => ['section', 'section'], 'band-brand' => ['section', 'section'],
        // A popup is a layer out of the page's flow, with no rhythm above it; its heading keeps the content width.
        'popup-centered' => ['inner', 'heading'], 'popup-side' => ['inner', 'heading'], 'popup-full' => ['inner', 'heading'],
        'cursor-label' => ['skip', 'a label placed at the pointer, out of the page\'s flow, with no content to frame'],
    ],
];

// Pre:  none
// Post: returns how $component's preset $handle meets the contract (FL_LC_PLAN), or null when its component declares
//       none (a style component)
function fl_lc_rule(string $component, string $handle): ?array
{
    return FL_LC_PLAN[$component][$handle] ?? FL_LC_PLAN[$component]['*'] ?? null;
}

// Pre:  none
// Post: returns the outer element of $component's variants
function fl_lc_root(string $component): string
{
    return ['nav' => 'nav', 'footer' => 'footer'][$component] ?? 'section';
}

// Pre:  $settings are $component's preset $handle settings
// Post: returns them with the contract's values: the gutters and caps of FL_LC_PLAN set, every other outer side
//       gutter dropped and a paddingAll of the frame turned into its paddingY
function fl_lc_apply(string $component, string $handle, array $settings): array
{
    $rule = fl_lc_rule($component, $handle);
    if ($rule === null || $rule[0] === 'skip') {
        return $settings;
    }
    $ungutter = static function (array $style): array {
        if (isset($style['paddingAll'])) {
            $style['paddingY'] = $style['paddingAll'];
        }
        unset($style['paddingAll'], $style['paddingX'], $style['paddingLeft'], $style['paddingRight']);

        return $style;
    };
    $style = static fn (string $id): array => $settings['nodes'][$id]['style'] ?? [];
    $set = static function (array &$settings, string $id, array $style): void {
        $settings['nodes'][$id]['style'] = $style;
    };
    $root = fl_lc_root($component);
    match ($rule[0]) {
        'root' => $set($settings, $root, FL_LC_CONTAINER + $ungutter($style($root))),
        'inner' => [
            $set($settings, $root, $ungutter($style($root))),
            $set($settings, $rule[1], FL_LC_CONTAINER + $ungutter($style($rule[1]))),
        ],
        'section' => [
            $set($settings, $root, array_filter(['paddingTop' => $rule[1]] + $ungutter($style($root)), static fn ($value): bool => $value !== null)),
            $set($settings, 'heading', FL_LC_CONTAINER + $ungutter($style('heading'))),
        ],
    };
    foreach ($settings['nodes'] as $id => $node) {
        if ($node === ['style' => []]) {
            unset($settings['nodes'][$id]);
        }
    }

    return $settings;
}
