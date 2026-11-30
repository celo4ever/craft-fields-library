<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * The names the library's presets reference, so every Brand has them (docs/specs/BRAND-TOKENS.md §4): its colour groups
 * and their stops, its text styles, its spacing and its radius. A Brand may add names; it never deletes these. Pure.
 *
 * @internal
 */
final class BrandNames
{
    // The library's colour groups, in display order; secondary may be off.
    public const COLOR_GROUPS = ['primary', 'secondary', 'neutral'];

    // The ten stops of a colour group (ColorScale), in display order.
    public const STOPS = ['50', '100', '200', '300', '400', '500', '600', '700', '800', '900'];

    public const TEXT_STYLES = ['display', 'h1', 'h2', 'h3', 'body-lg', 'body-md', 'body-sm', 'caption'];

    // Each library text style's name, as the controls display labels it (controls/display/values.php textSize).
    public const TEXT_STYLE_NAMES = [
        'display' => 'Display', 'h1' => 'Heading 1', 'h2' => 'Heading 2', 'h3' => 'Heading 3',
        'body-lg' => 'Body large', 'body-md' => 'Body', 'body-sm' => 'Body small', 'caption' => 'Caption',
    ];

    // base is the spacing unit; the others are the spacing tokens a preset references.
    public const SPACING = ['base', 'xs', 'sm', 'md', 'lg', 'xl', '2xl'];

    public const SPACING_TOKENS = ['xs', 'sm', 'md', 'lg', 'xl', '2xl'];

    public const RADIUS = ['sm', 'md', 'lg', 'full'];

    // Variables no Brand token may write: the colour keywords the registry offers beside the Brand's (BrandCss writes
    // --fl-white and --fl-black), the text colours that follow the background (resources/css/grounds.css) and
    // --fl-text-family, which the ts-* utilities of plugin schemas below 2.16.0 set.
    public const RESERVED_VARIABLES = [
        '--fl-white', '--fl-black', '--fl-transparent', '--fl-current',
        '--fl-ink-strong', '--fl-ink', '--fl-ink-body', '--fl-ink-soft', '--fl-ink-muted', '--fl-ink-accent',
        '--fl-ink-accent-strong', '--fl-ink-surface', '--fl-ink-surface-accent', '--fl-text-family',
    ];

    // The colours the controls offer beside the Brand's (the literal colour values of controls/groups/*.php whose key is
    // a slug, and the colours that follow the background, controls\TokenSets::INK and INK_SURFACES), and the two named
    // gradients a preset of 2.18.0 or older may hold (BundlesUpgrade turns them into their gradients), which no Brand
    // colour may be named, so a preset's value names one colour.
    public const RESERVED_COLORS = [
        'white', 'black', 'transparent', 'current', 'none', 'amber-400', 'gradient-neutral', 'gradient-overlay',
        'ink-strong', 'ink', 'ink-body', 'ink-soft', 'ink-muted', 'ink-accent', 'ink-accent-strong', 'ink-surface', 'ink-surface-accent',
    ];

    // The names a motion may not take: the motion group's own value (controls/groups/effects.php, `none`) and the classes
    // resources/css/motion.css gives meaning to (`fl-motion-on-view`, `fl-motion-stagger-*`), so a site's motion never
    // repeats a value key nor plays where those classes are set. reservedMotion() adds the stagger- prefix.
    public const RESERVED_MOTIONS = ['none', 'on-view'];

    // The sizes the controls offer beside the Brand's text styles (controls/groups/typography.php textSize), which no text
    // style may be named, so a library preset's textSize value is never read as a style.
    public const RESERVED_TEXT_STYLES = ['text-sm', 'text-base'];

    // The spacing values the controls offer of their own (controls/groups/spacing.php, flex.php, layout.php and, since P15,
    // position.php: Tailwind's scale, whose keys are whole numbers, px, section, auto, full, fit, min, max and 26px, and the
    // top inset's header, below the sticky header), which no spacing token may be named, so a preset's value names one
    // length (BRAND-TOKENS.md phase 6). reservedSpacing() adds every whole number.
    public const RESERVED_SPACING = ['px', 'section', 'auto', 'full', 'fit', 'min', 'max', '26px', 'header'];

    // The radius the controls offer of their own (controls/groups/border.php), which no radius token may be named: none,
    // and inherit, a parent's own radius. A Brand radius named xl, 2xl or 3xl takes the fixed one's place instead
    // (`yields`), and `full` is the library's own pill.
    public const RESERVED_RADIUS = ['none', 'inherit'];

    // The fixed radii a Brand radius of the same name takes the place of (controls/groups/border.php `yields`): what a
    // preset or an import stores under these names draws the Brand's radius while the Brand has one.
    public const YIELDING_RADIUS = ['xl', '2xl', '3xl'];

    // The font every text style falls back to.
    public const PRINCIPAL_FONT = 'principal';

    // Pre:  none
    // Post: returns '<group>-<stop>' for every stop of each group, group by group
    public static function stops(array $groups): array
    {
        $slugs = [];
        foreach ($groups as $group) {
            foreach (self::STOPS as $stop) {
                $slugs[] = "{$group}-{$stop}";
            }
        }

        return $slugs;
    }

    // Pre:  none
    // Post: returns true when $slug is a spacing value the controls offer of their own: a whole number (Tailwind's
    //       scale) or one of RESERVED_SPACING
    public static function reservedSpacing(string $slug): bool
    {
        return ctype_digit($slug) || in_array($slug, self::RESERVED_SPACING, true);
    }

    // Pre:  none
    // Post: returns whether $slug is a name no motion may take (RESERVED_MOTIONS, or one starting with stagger-)
    public static function reservedMotion(string $slug): bool
    {
        return in_array($slug, self::RESERVED_MOTIONS, true) || str_starts_with($slug, 'stagger-');
    }
}
