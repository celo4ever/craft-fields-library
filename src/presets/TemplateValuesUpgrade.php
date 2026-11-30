<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.6.0 template values (docs/specs/TEMPLATE-VALUES.md): the shipped components lost the parts that could not
 * be real and the visual values their templates hard-coded.
 * - Dropped: the footer newsletter (a form with neither fields nor a backend) and the featured entries' link
 *   row (the same link as its section CTA). A preset loses those nodes' settings; every shipped and stored
 *   preset hid them, so the HTML is unchanged.
 * - Moved into the presets: what a template drew on its own (the brands scroll edge fades, now a mask; the
 *   nav link list's display, alignment and gap; the entries link row's margin and alignment; the footer
 *   social rows' layout, gap and margin and its description's type; the FAQ icon's size; the featured
 *   section CTA's pill). A preset that does not set one of those groups on its node takes the value the
 *   template drew, so no preset changes look: a group it sets keeps its values, and takes the template's at
 *   each breakpoint where it sets none (the template's class applied there; base is the breakpoint of a
 *   class with no prefix). A node that references a style preset takes nothing, its look being that
 *   preset's.
 *
 * @internal
 */
final class TemplateValuesUpgrade
{
    // component => variant ('*' for every variant) => node ids whose settings the 2.6.0 manifests dropped.
    public const DROPPED = [
        'footer' => ['*' => ['newsletterCol', 'newsletterTitle', 'newsletterDescription', 'newsletterForm', 'newsletterInput', 'newsletterButton']],
        'entries' => ['featured' => ['loadMoreRow', 'loadMore']],
    ];

    // component => variant ('*' for every variant) => node => group => the value the template drew (its
    // classes before 2.6.0, compiled again by these values).
    public const VALUES = [
        'brands' => ['scroll' => [
            // The two edge layers: w-20 on the left, w-20 md:w-40 on the right.
            'wrapper' => ['fadeLeft' => '20', 'fadeRight' => ['base' => '20', 'md' => '40']],
        ]],
        'nav' => ['*' => [
            // <ul class="md:flex hidden items-center gap-10">; the hidden below md stays the template's.
            'linkList' => ['containerDisplay' => ['md' => 'flex'], 'alignItems' => 'center', 'gap' => '10'],
        ]],
        'entries' => [
            // The link row's mt-10 text-center.
            'cards' => ['loadMoreRow' => ['marginTop' => '10', 'textAlign' => 'center']],
            'portfolio' => ['loadMoreRow' => ['marginTop' => '10', 'textAlign' => 'center']],
            // The section CTA link's inline-block px-8 py-3 bg-[var(--fl-primary-500)] text-white rounded-full
            // text-sm font-semibold.
            'featured' => ['sectionCtaButton' => [
                'paddingX' => '8', 'paddingY' => '3', 'bgColor' => 'primary-500', 'textColor' => 'white',
                'borderRadius' => 'full', 'textSize' => 'text-sm', 'fontWeight' => 'semibold',
            ]],
        ],
        'footer' => ['*' => [
            // text-sm/6 max-w-96: 14px on a 24px line, at most 384px wide. Its colour is the Brand's neutral-600,
            // not the Tailwind neutral the template drew (the owner's decision, docs/specs/TEMPLATE-VALUES.md).
            'description' => ['textSize' => 'text-sm', 'lineHeight' => '1.7143', 'maxWidth' => '384px', 'textColor' => 'neutral-600'],
            // flex items-center gap-3 mt-4, and flex items-center gap-3 in the bottom bar.
            'socialRow' => ['containerDisplay' => 'flex', 'alignItems' => 'center', 'gap' => '3', 'marginTop' => '4'],
            'socialRowBottom' => ['containerDisplay' => 'flex', 'alignItems' => 'center', 'gap' => '3'],
        ]],
        'faqs' => ['*' => [
            // size-3.5.
            'questionIcon' => ['imageWidth' => '3.5', 'imageHeight' => '3.5'],
        ]],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings without the dropped nodes and with every template value a node does not
    //       set (class comment), other nodes and keys kept in place; null when nothing changes
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $next = $nodes;
        foreach (self::dropped($component, $variant) as $id) {
            unset($next[$id]);
        }
        foreach (self::forVariant(self::VALUES, $component, $variant) as $id => $values) {
            $node = is_array($next[$id] ?? null) ? $next[$id] : [];
            if (!self::referencesStyle($node)) {
                $next[$id] = self::withValues($node, $values);
            }
        }
        if ($next === $nodes) {
            return null;
        }
        $settings['nodes'] = $next;

        return $settings;
    }

    // Pre:  none
    // Post: returns the ids of the nodes of $component's $variant whose settings 2.6.0 drops
    public static function dropped(string $component, string $variant): array
    {
        return self::forVariant(self::DROPPED, $component, $variant);
    }

    // Pre:  $table is DROPPED or VALUES
    // Post: returns $table's entry for $component and $variant: its '*' entry merged with its variant's
    private static function forVariant(array $table, string $component, string $variant): array
    {
        $entries = $table[$component] ?? [];

        return ($entries['*'] ?? []) + ($entries[$variant] ?? []);
    }

    // Pre:  $node is a node's settings
    // Post: returns true when the node references a style preset (a non-empty ref)
    private static function referencesStyle(array $node): bool
    {
        return is_string($node['ref'] ?? null) && $node['ref'] !== '';
    }

    // Pre:  $node is a node's settings; $values maps groups to the template's values (a value at base, or a
    //       map of style keys)
    // Post: returns $node with each group of $values taking the template's value at every style key the node
    //       does not set for it (all of them for a group it does not set), its own values kept; a value only at
    //       base stays a plain value
    private static function withValues(array $node, array $values): array
    {
        $style = is_array($node['style'] ?? null) ? $node['style'] : [];
        foreach ($values as $group => $value) {
            $template = is_array($value) ? $value : ['base' => $value];
            $own = array_key_exists($group, $style) ? (is_array($style[$group]) ? $style[$group] : ['base' => $style[$group]]) : [];
            $merged = $own + $template;
            $style[$group] = array_keys($merged) === ['base'] ? $merged['base'] : $merged;
        }
        $node['style'] = $style;

        return $node;
    }
}
