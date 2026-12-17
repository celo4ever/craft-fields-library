<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.17.0 heading chip: every library heading draws the parts its content model offers, so the chip holds its icon
 * (Chip › Icon), Hero, Hero carousel, Content and CTA draw their chip, and Content its subtitle. A stored preset that
 * predates them takes what the 2.17.0 shipped presets give: the icon's size and the gap that sets it from the chip's
 * text, the library's chip look where the heading drew no chip, and Hero's subtitle look in Content. A part shows only
 * with content, so a page draws as before until an editor fills one. Only the 2.17.0 migration applies it, once: it
 * acts on nodes the settings do not hold, and the canonical form drops a node a preset shows with no other value. The
 * tables are frozen.
 *
 * @internal
 */
final class HeadingChipUpgrade
{
    // The components whose every variant's heading (node 'heading') holds a chip from 2.17.0. The Section's cursor label,
    // a variant without a heading, came after 2.17.0, so no preset of it is old enough to meet this upgrade.
    public const COMPONENTS = ['brands', 'carousel', 'columns', 'content', 'cta', 'entries', 'faqs', 'feature', 'hero', 'hero-carousel', 'pricing', 'section', 'tabs', 'testimonials'];

    public const ICON = ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']];

    public const GAP = '1.5';

    // The library's chip look (the Section's), spaced from the title its heading puts after it.
    private const LOOK = ['textStyle' => 'caption', 'fontWeight' => 'semibold', 'textTransform' => 'uppercase', 'letterSpacing' => 'widest', 'textColor' => 'ink-accent', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'gap' => self::GAP];

    // component => the chip a preset gains where its heading drew none; Hero carousel's texts sit on its slides.
    public const CHIPS = [
        'hero' => ['style' => self::LOOK + ['marginBottom' => '3']],
        'hero-carousel' => ['style' => ['textColor' => 'white'] + self::LOOK + ['marginBottom' => 'sm']],
        'content' => ['style' => self::LOOK + ['marginBottom' => 'sm']],
        'cta' => ['style' => self::LOOK + ['marginBottom' => 'sm']],
    ];

    // component => the subtitle a preset gains where its heading drew none: Hero's.
    public const SUBTITLES = [
        'content' => ['style' => ['textStyle' => 'body-lg', 'fontWeight' => 'medium', 'textColor' => 'ink-muted', 'marginBottom' => 'md']],
    ];

    // A heading whose description takes a neutral of the palette, not an ink token (Content's Card, a light card that
    // keeps its own texts in any band), takes its accent from the palette too. Any other colour (white on a photo, a
    // Brand's named colour) keeps the ink tokens, which follow the ground the heading sits on.
    private const PALETTE_ACCENT = 'primary-600';

    private const PALETTE_NEUTRAL = 'neutral-';

    // Pre:  $settings is a preset settings object of $component
    // Post: returns the settings with the chip, its gap, its icon and the subtitle the tables give where it does not set
    //       them, in the palette when the preset's own description takes a neutral of it at its base breakpoint (the
    //       description's colour for the subtitle, PALETTE_ACCENT for the chip); null when it sets them all, or
    //       $component is none of COMPONENTS
    public static function upgradeSettings(string $component, array $settings): ?array
    {
        if (!in_array($component, self::COMPONENTS, true)) {
            return null;
        }
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $before = $nodes;
        $description = $nodes['heading.description']['style']['textColor'] ?? null;
        $description = is_array($description) ? ($description['base'] ?? null) : $description;
        $palette = is_string($description) && str_starts_with($description, self::PALETTE_NEUTRAL);
        if (!isset($nodes['heading.chip']) && isset(self::CHIPS[$component])) {
            $nodes['heading.chip'] = self::CHIPS[$component];
            if ($palette && $nodes['heading.chip']['style']['textColor'] === 'ink-accent') {
                $nodes['heading.chip']['style']['textColor'] = self::PALETTE_ACCENT;
            }
        }
        $nodes['heading.chip']['style']['gap'] ??= self::GAP;
        $nodes['heading.chipIcon'] ??= self::ICON;
        if (isset(self::SUBTITLES[$component]) && !isset($nodes['heading.subtitle'])) {
            $nodes['heading.subtitle'] = self::SUBTITLES[$component];
            if ($palette) {
                $nodes['heading.subtitle']['style']['textColor'] = $description;
            }
        }
        if ($nodes === $before) {
            return null;
        }
        $settings['nodes'] = $nodes;

        return $settings;
    }
}
