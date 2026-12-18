<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.28.0 card link (docs/specs/CARD-LINK.md): each Entries card gained its link as a whole, an empty link over the
 * card that a preset shows or hides: 'link' on the cards of Cards, Portfolio and Featured's grid, 'featuredLink' on
 * Featured's card. A stored preset of those variants that predates it takes it hidden with its starting look (VALUES,
 * frozen: the manifest's on 2026-12-18), and its card a place for it (position relative) where it sets none, so it draws
 * as before and showing the link is one switch, as in a new preset.
 *
 * Only the 2.28.0 migration applies it, once, as 2.24.0's AnimationSlotsUpgrade: it acts on a node the settings do not
 * hold, and the canonical form drops a node a preset leaves with no value, so a later settings rewrite or import would
 * give back a look a site cleared.
 *
 * @internal
 */
final class CardLinkUpgrade
{
    /** Entries variant => each card link's node id => the node id of the card it lies over */
    public const LINKS = [
        'cards' => ['link' => 'item'],
        'portfolio' => ['link' => 'item'],
        'featured' => ['featuredLink' => 'featuredWrapper', 'link' => 'item'],
    ];

    /** The settings a card link takes in a preset stored before 2.28.0: laid over its card, its corners the card's, the
     *  two-tone ring inside its edge (Registry::MEDIA_RING), hidden. */
    public const VALUES = ['style' => [
        'position' => 'absolute',
        'insetAll' => '0',
        'borderRadius' => 'inherit',
        'outlineWidth' => ['focus' => 'medium'],
        'outlineInset' => ['focus' => 'medium'],
        'outlineColor' => ['focus' => 'black'],
        'boxShadow' => ['focus' => 'inset_0px_0px_0px_4px_#ffffff'],
        'outlineStyle' => ['focus' => 'solid'],
        'visibility' => 'hidden',
    ]];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with each LINKS link they do not hold set to VALUES, after their other nodes, and its
    //       card placed (position relative) where it sets no position, when $component is Entries and $variant one of
    //       LINKS'; null when they hold them all, or for another component or variant
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        if ($component !== 'entries') {
            return null;
        }
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $before = $nodes;
        foreach (self::LINKS[$variant] ?? [] as $link => $card) {
            if (array_key_exists($link, $nodes)) {
                continue;
            }
            $box = is_array($nodes[$card] ?? null) ? $nodes[$card] : [];
            if (!isset($box['style']['position'])) {
                $box['style'] = ['position' => 'relative'] + (is_array($box['style'] ?? null) ? $box['style'] : []);
                $nodes[$card] = $box;
            }
            $nodes[$link] = self::VALUES;
        }
        if ($nodes === $before) {
            return null;
        }
        $settings['nodes'] = $nodes;

        return $settings;
    }
}
