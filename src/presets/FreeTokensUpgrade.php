<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * P15 (docs/specs/P15-EVERY-VALUE.md): the free tokens the shipped presets held in their nodes' `extra` are values of the
 * groups that draw them, so the preset editor shows and edits them. A stored preset that predates it takes each token
 * of LIFTS as its values, and drops the markers nothing reads (DROPPED); a token the table does not name, a site's own,
 * stays in its `extra`, which still draws it.
 *
 * A token that applied below a breakpoint (`max-lg:`) becomes the node's base value, the node's own value moving to that
 * breakpoint (MAX_LG), so each width draws as before. A token that sized a node's children (`[&>div]:`) becomes the
 * values of the node that now holds each child (a key '@<node>').
 *
 * A token becomes the values that draw it, so a preset draws the same whoever made it: every rewrite and import applies
 * it, as RemovedNodesUpgrade (SettingsUpgrades::apply()).
 *
 * @internal
 */
final class FreeTokensUpgrade
{
    // component => variant ('*': every one) => node => free token => the values it becomes, each set where the node holds
    // none at that key
    public const LIFTS = [
        'brands' => [
            '*' => ['section' => ['min-w-0' => ['minWidth' => '0']]],
            'scroll' => [
                'wrapper' => ['min-w-0' => ['minWidth' => '0'], 'select-none' => ['userSelect' => 'none']],
                'track' => ['animate-logos' => ['animation' => 'logos'], 'will-change-transform' => ['willChange' => 'transform']],
            ],
        ],
        'cta' => ['*' => [
            'imageCol' => ['lg:col-span-3' => ['colSpan' => ['lg' => '3']]],
            'content' => ['lg:col-span-2' => ['colSpan' => ['lg' => '2']]],
        ]],
        'entries' => ['portfolio' => ['image' => ['opacity-80' => ['opacity' => ['base' => '80']], 'group-hover:opacity-60' => ['opacity' => ['itemHover' => '60']]]]],
        'faqs' => ['*' => ['question' => [
            'outline-none' => ['outlineStyle' => 'none'],
            'focus-visible:ring-2' => [],
            'focus-visible:ring-[var(--fl-primary-500)]' => ['boxShadow' => ['focus' => '0px_0px_0px_2px_var(--fl-primary-500)']],
        ]]],
        'feature' => ['list' => [
            'item' => ['last:border-0' => ['borderWidthBottom' => ['last' => 'none']], 'last:pb-0' => ['paddingBottom' => ['last' => '0']]],
            'number' => ['tabular-nums' => ['fontVariantNumeric' => 'tabular']],
        ]],
        'hero' => ['*' => ['section' => ['-translate-x-1/2' => ['translateX' => '-1/2']]]],
        'link-style' => ['*' => ['link' => ['underline-offset-4' => ['textUnderlineOffset' => '4']]]],
        'testimonials' => [
            'scroll' => [
                // The cards the tracks' [&>div]: tokens sized are each in a slot of their own, cardSlot.
                'track' => [
                    'animate-testimonials' => ['animation' => 'testimonials'], 'will-change-transform' => ['willChange' => 'transform'],
                    '[&>div]:w-80' => ['@cardSlot' => ['imageWidth' => '80']], '[&>div]:shrink-0' => ['@cardSlot' => ['flexShrink' => 'shrink-0']],
                ],
                'trackReverse' => [
                    'animate-testimonials-reverse' => ['animation' => 'testimonials-reverse'], 'will-change-transform' => ['willChange' => 'transform'],
                    '[&>div]:w-80' => ['@cardSlot' => ['imageWidth' => '80']], '[&>div]:shrink-0' => ['@cardSlot' => ['flexShrink' => 'shrink-0']],
                ],
            ],
            'vertical' => [
                'col1' => ['animate-scroll-up-1' => ['animation' => 'scroll-up-1']],
                'col2' => ['animate-scroll-up-2' => ['animation' => 'scroll-up-2']],
                'col3' => ['animate-scroll-up-3' => ['animation' => 'scroll-up-3']],
            ],
        ],
    ];

    // component => variant => node => token applied below lg => [group, value below lg, the node's value from lg on when
    // it sets none]
    public const MAX_LG = [
        'cta' => ['*' => [
            'content' => ['max-lg:items-center' => ['alignItems', 'center', 'left'], 'max-lg:text-center' => ['textAlign', 'center', 'left']],
            'buttonsRow' => ['max-lg:justify-center' => ['justifyContent', 'center', 'start']],
        ]],
        'hero' => ['*' => [
            'content' => ['max-lg:text-center' => ['textAlign', 'center', 'left']],
            'buttonsRow' => ['max-lg:justify-center' => ['justifyContent', 'center', 'start']],
        ]],
    ];

    // component => variant => node => markers nothing reads, dropped: the item hover's group is the renderer's, and the
    // FAQ item's marker no CSS or script uses
    public const DROPPED = [
        'entries' => ['portfolio' => ['item' => ['group']]],
        'faqs' => ['*' => ['item' => ['faq-item']]],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with each LIFTS and MAX_LG token of its nodes' extra as its values (or another node's,
    //       for a key '@<node>') and each DROPPED one gone, an extra left empty removed; null when its nodes hold none
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        if (!isset(self::LIFTS[$component]) && !isset(self::MAX_LG[$component]) && !isset(self::DROPPED[$component])) {
            return null;
        }
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $lifts = array_merge_recursive(self::LIFTS[$component]['*'] ?? [], self::LIFTS[$component][$variant] ?? []);
        $maxLg = array_merge_recursive(self::MAX_LG[$component]['*'] ?? [], self::MAX_LG[$component][$variant] ?? []);
        $dropped = array_merge_recursive(self::DROPPED[$component]['*'] ?? [], self::DROPPED[$component][$variant] ?? []);
        $changed = false;
        foreach (array_unique([...array_keys($lifts), ...array_keys($maxLg), ...array_keys($dropped)]) as $id) {
            if (!is_array($nodes[$id] ?? null) || !isset($nodes[$id]['extra'])) {
                continue;
            }
            $node = $nodes[$id];
            $kept = [];
            foreach (preg_split('/\s+/', trim((string) $node['extra']), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                if (isset($lifts[$id][$token])) {
                    foreach ($lifts[$id][$token] as $group => $values) {
                        if (str_starts_with((string) $group, '@')) {
                            $other = substr((string) $group, 1);
                            $nodes[$other] = NodeValues::with(is_array($nodes[$other] ?? null) ? $nodes[$other] : [], $values, false);
                        } else {
                            $node = NodeValues::with($node, [$group => $values], false);
                        }
                    }
                } elseif (isset($maxLg[$id][$token])) {
                    [$group, $below, $default] = $maxLg[$id][$token];
                    $node = self::belowLg($node, $group, $below, $default);
                } elseif (!in_array($token, $dropped[$id] ?? [], true)) {
                    $kept[] = $token;
                }
            }
            if ($kept === []) {
                unset($node['extra']);
            } else {
                $node['extra'] = implode(' ', $kept);
            }
            $changed = $changed || $node !== $nodes[$id];
            $nodes[$id] = $node;
        }
        if (!$changed) {
            return null;
        }
        $settings['nodes'] = $nodes;

        return $settings;
    }

    // Pre:  $node is a node's settings
    // Post: returns $node with $group at $below on its base and, from lg on, at the value it drew there before: its own
    //       lg value, else its base value, else $default
    private static function belowLg(array $node, string $group, string $below, string $default): array
    {
        $current = $node['style'][$group] ?? null;
        $byKey = is_array($current) ? $current : ($current === null ? [] : ['base' => $current]);
        $byKey['lg'] ??= $byKey['base'] ?? $default;
        $byKey['base'] = $below;
        $node['style'][$group] = $byKey;

        return $node;
    }
}
