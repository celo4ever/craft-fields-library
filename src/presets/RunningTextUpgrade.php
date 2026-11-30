<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * Plugin schema 2.20.0 (docs/specs/P15-EVERY-VALUE.md, follow-ups): no preset depends on the site's body rule. Some texts
 * of the library set their size and weight but took their font family, letter spacing and line height from the
 * site's body (the Brand's running text, body-md), and three took its colour. Each takes the Brand's running-text style
 * and an ink of its own, where neither it nor a node around it sets one; its own size and weight still win, so it draws
 * as it did. Filling what a preset leaves out runs once, in its migration (docs/internal/patterns/UPGRADE-PATTERNS.md §10).
 *
 * @internal
 */
final class RunningTextUpgrade
{
    // The Brand's running text, which the site's body rule draws in.
    private const STYLE = 'body-md';

    // component => variant ('*' for every variant) => text node => ['around' => the nodes above it, outermost first]:
    // a text inherits a text style from the nearest of them that sets one. A module's buttons and Features' link take
    // their look from the button and link styles, but for the buttons that draw their own (defaultStyle false).
    public const TEXTS = [
        'button-style' => ['*' => ['button' => ['around' => []]]],
        'link-style' => ['*' => ['link' => ['around' => []]]],
        'nav' => [
            'start' => [
                'link' => ['around' => ['nav', 'container', 'logoGroup', 'links', 'linkList', 'linkItem']],
                'dropdown' => ['around' => ['nav', 'container', 'logoGroup', 'links', 'linkList', 'dropdownItem']],
                'mobileLink' => ['around' => ['nav', 'mobileMenu']],
                'mobileDropdown' => ['around' => ['nav', 'mobileMenu']],
                'mobileDropdownLink' => ['around' => ['nav', 'mobileMenu', 'mobileDropdownList']],
            ],
            'center' => [
                'link' => ['around' => ['nav', 'container', 'links', 'linkList', 'linkItem']],
                'dropdown' => ['around' => ['nav', 'container', 'links', 'linkList', 'dropdownItem']],
                'mobileLink' => ['around' => ['nav', 'mobileMenu']],
                'mobileDropdown' => ['around' => ['nav', 'mobileMenu']],
                'mobileDropdownLink' => ['around' => ['nav', 'mobileMenu', 'mobileDropdownList']],
            ],
            'end' => [
                'link' => ['around' => ['nav', 'container', 'links', 'linkList', 'linkItem']],
                'dropdown' => ['around' => ['nav', 'container', 'links', 'linkList', 'dropdownItem']],
                'mobileLink' => ['around' => ['nav', 'mobileMenu']],
                'mobileDropdown' => ['around' => ['nav', 'mobileMenu']],
                'mobileDropdownLink' => ['around' => ['nav', 'mobileMenu', 'mobileDropdownList']],
            ],
        ],
        'footer' => ['*' => [
            'description' => ['around' => ['footer', 'container', 'grid', 'logoCol']],
            'socialLabel' => ['around' => ['footer', 'container', 'grid', 'logoCol', 'socialRow', 'socialIcon']],
        ]],
        'rich-text-style' => ['*' => ['text' => ['around' => []]]],
        'entries' => ['featured' => ['sectionCtaButton' => ['around' => ['section', 'sectionCta']]]],
        'feature' => ['list' => ['link' => ['around' => ['section', 'list', 'item', 'text']]]],
        'pricing' => ['table' => ['caption' => ['around' => ['section', 'scroller', 'table']]]],
    ];

    // component => variant => text node => ['ink' => the ink its siblings use, 'around' => the nodes above it]: a text
    // inherits a colour from the nearest of them that sets one or a Background tone other than the page's
    public const INKS = [
        'columns' => ['*' => ['title' => ['ink' => 'ink', 'around' => ['section', 'grid', 'item']]]],
        'content' => ['*' => ['heading.title' => ['ink' => 'ink', 'around' => ['section', 'grid', 'col']]]],
        'pricing' => ['table' => ['caption' => ['ink' => 'ink-soft', 'around' => ['section', 'scroller', 'table']]]],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with each listed text's running-text style and ink where neither it nor a node around
    //       it sets one at the base (a value set only at a wider breakpoint keeps it there), or null when none is missing
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $changed = false;
        foreach (self::listed(self::TEXTS, $component, $variant) as $id => $text) {
            if (!self::setAtBase($nodes, [$id, ...$text['around']], 'textStyle')) {
                $nodes[$id] = NodeValues::with($nodes[$id] ?? [], ['textStyle' => self::STYLE], false);
                $changed = true;
            }
        }
        foreach (self::listed(self::INKS, $component, $variant) as $id => $text) {
            if (!self::setAtBase($nodes, [$id, ...$text['around']], 'textColor') && !self::toned($nodes, $text['around'])) {
                $nodes[$id] = NodeValues::with($nodes[$id] ?? [], ['textColor' => $text['ink']], false);
                $changed = true;
            }
        }
        if (!$changed) {
            return null;
        }
        $settings['nodes'] = $nodes;

        return $settings;
    }

    // Pre:  $map is TEXTS or INKS
    // Post: returns the texts $map lists for $component's $variant: those of every variant, then the variant's own
    private static function listed(array $map, string $component, string $variant): array
    {
        return ($map[$component]['*'] ?? []) + ($map[$component][$variant] ?? []);
    }

    // Pre:  $nodes are a preset's node settings
    // Post: returns whether one of the nodes $ids sets $group at the base, bare or at its 'base' key
    private static function setAtBase(array $nodes, array $ids, string $group): bool
    {
        foreach ($ids as $id) {
            $value = $nodes[$id]['style'][$group] ?? null;
            if (is_string($value) || (is_array($value) && isset($value['base']))) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $nodes are a preset's node settings
    // Post: returns whether one of the nodes $ids sets a Background tone other than the page's, which sets the colour
    //       of the texts it holds
    private static function toned(array $nodes, array $ids): bool
    {
        foreach ($ids as $id) {
            if (!in_array($nodes[$id]['style']['ground'] ?? 'page', ['page', null], true)) {
                return true;
            }
        }

        return false;
    }
}
