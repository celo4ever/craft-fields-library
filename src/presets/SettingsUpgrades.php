<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The settings upgrades that bring a stored or exported preset to the current manifests, in the order
 * they were introduced: the P7 hover model (HoverModelUpgrade, plugin schema 2.2.0), the P8 node visibility
 * (VisibilityUpgrade, 2.3.0), the 2.5.0 border sides (BorderSidesUpgrade), the 2.6.0 template values (TemplateValuesUpgrade), the 2.8.0 style
 * icon (StyleIconUpgrade), the 2.9.0 stroke (StrokeUpgrade), the 2.11.0 container (InnerContainerUpgrade), the 2.12.0
 * carousel controls (CarouselControlsUpgrade), the 2.14.0 node removals (RemovedNodesUpgrade), the 2.19.0 retired
 * choices, free tokens and bundles (RetiredChoicesUpgrade, FreeTokensUpgrade, BundlesUpgrade) and the 2.16.0 Brand tokens (BrandTokensUpgrade,
 * which reads the Brand the settings are read under, last since it reads the values the others write). Each one is idempotent and returns
 * null when it has nothing to change, and each reads the settings as the ones before it leave them. The 2.4.0 Content
 * subtitle removal (ContentSubtitleUpgrade) left the list in 2.17.0, when Content drew its subtitle again: it is the
 * 2.4.0 migration's alone.
 *
 * Every settings rewrite validates against the current manifests, so ConfigRewrite applies the whole list
 * to whatever an older migration writes, and import applies it to every payload. A new upgrade is added
 * here once instead of to each migration.
 *
 * Some upgrades only their migration runs, because the settings alone can't tell a preset made before them from one
 * a site changed since (SINCE). A preset file says its plugin schema (PresetExport), so import applies to it those
 * that came after that schema (sinceSchema()). A later upgrade that only its migration applies is added to SINCE
 * with its schema version.
 *
 * @internal
 */
final class SettingsUpgrades
{
    public const HOVER_MODEL = 'hover_model';

    public const VISIBILITY = 'visibility';

    public const BORDER_SIDES = 'border_sides';

    public const TEMPLATE_VALUES = 'template_values';

    public const STYLE_ICON = 'style_icon';

    public const STROKE = 'stroke';

    public const INNER_CONTAINER = 'inner_container';

    public const CAROUSEL_CONTROLS = 'carousel_controls';

    public const REMOVED_NODES = 'removed_nodes';

    public const BRAND_TOKENS = 'brand_tokens';

    public const CONTENT_SUBTITLE = 'content_subtitle';

    public const ADDED_NODES = 'added_nodes';

    public const HEADING_CHIP = 'heading_chip';

    public const CONTACT_LINES = 'contact_lines';

    public const MARQUEE_CONTROL = 'marquee_control';

    public const TEMPLATE_LOOKS = 'template_looks';

    public const RETIRED_CHOICES = 'retired_choices';

    public const FREE_TOKENS = 'free_tokens';

    public const BUNDLES = 'bundles';

    public const RUNNING_TEXT = 'running_text';
    public const DIVIDERS = 'dividers';
    public const ANIMATION_SLOTS = 'animation_slots';
    public const MARQUEE_LOOPS = 'marquee_loops';
    public const CARD_LINK = 'card_link';

    // plugin schema => the upgrades only its migration runs, in the order the migration runs them
    public const SINCE = [
        '2.4.0' => [self::CONTENT_SUBTITLE],
        '2.14.0' => [self::ADDED_NODES],
        '2.17.0' => [self::HEADING_CHIP, self::CONTACT_LINES],
        '2.18.0' => [self::MARQUEE_CONTROL],
        '2.19.0' => [self::TEMPLATE_LOOKS],
        '2.20.0' => [self::RUNNING_TEXT],
        '2.21.0' => [self::DIVIDERS],
        '2.24.0' => [self::ANIMATION_SLOTS],
        '2.28.0' => [self::CARD_LINK],
    ];

    // component => removed variant => the variant it was folded into, whose nodes it has (2.14.0: Content's card)
    public const FOLDED_VARIANTS = ['content' => ['card' => 'standard']];

    // Pre:  none
    // Post: returns the variant $component's $variant was folded into (FOLDED_VARIANTS), else $variant
    public static function variant(string $component, string $variant): string
    {
        return self::FOLDED_VARIANTS[$component][$variant] ?? $variant;
    }

    // Pre:  $schema is a plugin schema version ('2.13.0'); $settings is a preset settings object of $component's
    //       $variant, after apply()
    // Post: returns ['settings' => the settings after each SINCE upgrade of a schema newer than $schema, in schema
    //       order, 'applied' => the names of those that changed them]
    public static function sinceSchema(string $schema, string $component, string $variant, array $settings): array
    {
        $applied = [];
        foreach (self::SINCE as $version => $names) {
            if (version_compare($version, $schema, '<=')) {
                continue;
            }
            foreach ($names as $name) {
                $upgraded = match ($name) {
                    self::CONTENT_SUBTITLE => ContentSubtitleUpgrade::upgradeSettings($component, $settings),
                    self::ADDED_NODES => AddedNodesUpgrade::upgradeSettings($component, $variant, $settings),
                    self::HEADING_CHIP => HeadingChipUpgrade::upgradeSettings($component, $settings),
                    self::CONTACT_LINES => ContactLinesUpgrade::upgradeSettings($component, $variant, $settings),
                    self::MARQUEE_CONTROL => MarqueeControlUpgrade::upgradeSettings($component, $variant, $settings),
                    self::TEMPLATE_LOOKS => TemplateLooksUpgrade::upgradeSettings($component, $variant, $settings),
                    self::RUNNING_TEXT => RunningTextUpgrade::upgradeSettings($component, $variant, $settings),
                    self::DIVIDERS => DividersUpgrade::upgradeSettings($component, $variant, $settings),
                    self::ANIMATION_SLOTS => AnimationSlotsUpgrade::upgradeSettings($component, $variant, $settings),
                    self::CARD_LINK => CardLinkUpgrade::upgradeSettings($component, $variant, $settings),
                };
                if ($upgraded !== null) {
                    $settings = $upgraded;
                    $applied[] = $name;
                }
            }
        }

        return ['settings' => $settings, 'applied' => $applied];
    }

    // Pre:  $settings is a preset settings object of $component's $variant; $brand the Brand model it is read under,
    //       or null to leave its Brand tokens as they are
    // Post: returns ['settings' => the settings after every upgrade that applies, 'applied' => the names of
    //       those upgrades (HOVER_MODEL, VISIBILITY, BORDER_SIDES, TEMPLATE_VALUES, STYLE_ICON,
    //       STROKE, INNER_CONTAINER, CAROUSEL_CONTROLS, REMOVED_NODES, RETIRED_CHOICES, FREE_TOKENS, BUNDLES, MARQUEE_LOOPS, BRAND_TOKENS) in order, 'unmapped' => the old
    //       Brand tokens the Brand cannot give (BrandTokensUpgrade, which then leaves them)]; the settings are
    //       unchanged and 'applied' is empty when none applies
    public static function apply(string $component, string $variant, array $settings, ?array $brand = null): array
    {
        $applied = [];
        $hover = HoverModelUpgrade::upgradeSettings($settings);
        if ($hover !== null) {
            $settings = $hover;
            $applied[] = self::HOVER_MODEL;
        }
        $visibility = VisibilityUpgrade::upgradeSettings($component, $variant, $settings);
        if ($visibility !== null) {
            $settings = $visibility;
            $applied[] = self::VISIBILITY;
        }
        $sides = BorderSidesUpgrade::upgradeSettings($settings);
        if ($sides !== null) {
            $settings = $sides;
            $applied[] = self::BORDER_SIDES;
        }
        $values = TemplateValuesUpgrade::upgradeSettings($component, $variant, $settings);
        if ($values !== null) {
            $settings = $values;
            $applied[] = self::TEMPLATE_VALUES;
        }
        $icon = StyleIconUpgrade::upgradeSettings($component, $settings);
        if ($icon !== null) {
            $settings = $icon;
            $applied[] = self::STYLE_ICON;
        }
        $stroke = StrokeUpgrade::upgradeSettings($settings);
        if ($stroke !== null) {
            $settings = $stroke;
            $applied[] = self::STROKE;
        }
        $container = InnerContainerUpgrade::upgradeSettings($component, $settings);
        if ($container !== null) {
            $settings = $container;
            $applied[] = self::INNER_CONTAINER;
        }
        $controls = CarouselControlsUpgrade::upgradeSettings($component, $settings);
        if ($controls !== null) {
            $settings = $controls;
            $applied[] = self::CAROUSEL_CONTROLS;
        }
        $removed = RemovedNodesUpgrade::upgradeSettings($component, $variant, $settings);
        if ($removed !== null) {
            $settings = $removed;
            $applied[] = self::REMOVED_NODES;
        }
        $choices = RetiredChoicesUpgrade::upgradeSettings($component, $settings);
        if ($choices !== null) {
            $settings = $choices;
            $applied[] = self::RETIRED_CHOICES;
        }
        $tokens = FreeTokensUpgrade::upgradeSettings($component, $variant, $settings);
        if ($tokens !== null) {
            $settings = $tokens;
            $applied[] = self::FREE_TOKENS;
        }
        $bundles = BundlesUpgrade::upgradeSettings($settings);
        if ($bundles !== null) {
            $settings = $bundles;
            $applied[] = self::BUNDLES;
        }
        $loops = MarqueeLoopUpgrade::upgradeSettings($settings);
        if ($loops !== null) {
            $settings = $loops;
            $applied[] = self::MARQUEE_LOOPS;
        }
        $tokens = $brand === null ? ['settings' => null, 'unmapped' => []] : BrandTokensUpgrade::upgradeSettings($settings, $brand);
        if ($tokens['settings'] !== null) {
            $settings = $tokens['settings'];
            $applied[] = self::BRAND_TOKENS;
        }

        return ['settings' => $settings, 'applied' => $applied, 'unmapped' => $tokens['unmapped']];
    }
}
