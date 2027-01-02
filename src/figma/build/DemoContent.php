<?php

namespace celo4ever\fieldslibrary\figma\build;

use celo4ever\fieldslibrary\figma\toolkit\Links;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\richtext\RichTextFields;

/**
 * Demo content for an imported component (docs/internal/figma/PLAN.md, J8): the Figma content its preview shows, as the
 * value of the page's Matrix fields, so the import can be tested in site mode on a real page. Each prop's
 * placeholder becomes its field's value: a text as it is, a rich text's HTML (its text where the kit's rich text fields
 * are plain text, on a site without CKEditor: RichTextFields::toPlain()), a link as a URL link with its
 * label, a switch as on or off, an image as the asset its sample was uploaded to, and a list as one entry per
 * Figma item, each item's fields from that item's content. Pure: the command saves what it returns.
 *
 * @internal
 */
final class DemoContent
{
    // The page's sections field, its section block and the block's fields (the site's content model,
    // docs/internal/records/P5-INVENTORY.md §4.3).
    public const PAGE_FIELD = 'fl_sections_engine';

    public const SECTION_TYPE = 'fl_section_module';

    public const SECTION_PRESET_FIELD = 'fl_section_dropdown';

    public const MODULES_FIELD = 'fl_modules_engine';

    // Pre:  $blocks are entry arrays (module(), section())
    // Post: returns them as a Matrix field value: new entries keyed new1, new2, … in order
    public static function matrix(array $blocks): array
    {
        $entries = [];
        foreach (array_values($blocks) as $i => $block) {
            $entries['new' . ($i + 1)] = $block;
        }

        return ['sortOrder' => array_keys($entries), 'entries' => $entries];
    }

    // Pre:  $blocks are entry arrays; $existingIds are the existing block element IDs in order for the target site
    // Post: returns a multi-site safe Matrix field value that updates existing blocks in place (keyed by their ID)
    //       and uses 'new<N>' only for genuinely new trailing blocks, avoiding cross-site overwrites
    /**
     * @param list<array<string, mixed>> $blocks
     * @param list<int|string> $existingIds
     * @return array{sortOrder: list<int|string>, entries: array<int|string, array<string, mixed>>}
     */
    public static function matrixForSite(array $blocks, array $existingIds = []): array
    {
        $entries = [];
        $newIndex = 1;
        foreach ($blocks as $i => $block) {
            $id = $existingIds[$i] ?? null;
            if ((is_int($id) && $id > 0) || (is_string($id) && ctype_digit($id) && (int) $id > 0)) {
                $key = (int) $id;
            } else {
                $key = 'new' . $newIndex++;
            }
            $entries[$key] = $block;
        }

        return ['sortOrder' => array_keys($entries), 'entries' => $entries];
    }

    // Pre:  $fields maps a ContentBlock's subfield handles to their values
    // Post: returns the typed ContentBlock field value shape (never Matrix-shaped entries/sortOrder)
    /**
     * @param array<string, mixed> $fields
     * @return array{fields: array<string, mixed>}
     */
    public static function contentBlock(array $fields): array
    {
        return ['fields' => $fields];
    }

    // Pre:  $sectionPreset is a section preset uid; $modules are module() entries
    // Post: returns a section block holding the modules, in that preset's spacing
    public static function section(string $sectionPreset, array $modules): array
    {
        return ['type' => self::SECTION_TYPE, 'enabled' => true, 'fields' => [self::SECTION_PRESET_FIELD => $sectionPreset, self::MODULES_FIELD => self::matrix($modules)]];
    }

    // Pre:  $definition is a component with a Craft entry type and PresetField (craft.entryType, craft.presetField);
    //       $preset is one of its presets' uid (or null for its default); $lists maps each list field handle to its
    //       item entry type handle (the package's content-model.json); $assets maps a sample key to an asset id;
    //       $siteUrl is the site's absolute URL, which a link to the page itself ('#') points to; $html tells whether the
    //       kit's rich text fields hold HTML (RichTextFields::holdsHtml())
    // Post: returns the module block of the component, every top-level prop filled from its placeholder
    public static function module(ComponentDefinition $definition, ?string $preset, array $lists, array $assets, string $siteUrl = '/', bool $html = true): array
    {
        $craft = $definition->craft();

        return ['type' => (string) $craft['entryType'], 'enabled' => true, 'fields' => self::fields($definition, $craft['presetField'], $preset, $lists, $assets, $siteUrl, $html)];
    }

    // Pre:  as module(); $presetField is the handle of the component's PresetField where its content lives (a
    //       module's entry type, a global's global set), or null
    // Post: returns the field values of the component's content: its preset, then every top-level prop filled
    //       from its placeholder (a global's content, which its global set holds)
    public static function fields(ComponentDefinition $definition, ?string $presetField, ?string $preset, array $lists, array $assets, string $siteUrl = '/', bool $html = true): array
    {
        $fields = $preset === null || $presetField === null ? [] : [$presetField => $preset];
        $props = $definition->props();
        foreach ($props as $key => $prop) {
            if (str_contains((string) $key, '.') || !is_string($prop['source'] ?? null) || str_starts_with($prop['source'], '@')) {
                continue;
            }
            $value = self::value((string) $key, $prop, $prop['placeholder'] ?? null, $props, $lists, $assets, $siteUrl, $html);
            if ($value !== null) {
                $fields[self::fieldOf($prop['source'])] = $value;
            }
        }

        return $fields;
    }

    // Pre:  $prop is the prop $key of $props; $placeholder its Figma content (an item's, inside a list); $siteUrl
    //       and $html as fields()
    // Post: returns its field value, or null when it has none to give (an image without an uploaded sample)
    private static function value(string $key, array $prop, mixed $placeholder, array $props, array $lists, array $assets, string $siteUrl, bool $html): mixed
    {
        return match ($prop['type']) {
            'text' => is_scalar($placeholder) ? (string) $placeholder : null,
            'richText' => self::richText(is_array($placeholder) ? (string) ($placeholder['html'] ?? '') : (is_string($placeholder) ? $placeholder : null), $html),
            'link' => is_array($placeholder) ? ['type' => 'url', 'value' => self::url((string) ($placeholder['url'] ?? '#'), $siteUrl), 'label' => (string) ($placeholder['label'] ?? '')] : null,
            'custom' => is_bool($placeholder) ? $placeholder : null,
            // An item's own image names its sample ({sample: <key>}); any other takes the prop's.
            'asset' => isset($assets[self::sampleOf($placeholder) ?? $prop['sample'] ?? $key]) ? [$assets[self::sampleOf($placeholder) ?? $prop['sample'] ?? $key]] : null,
            'blocks' => self::items($key, $prop, is_array($placeholder) ? $placeholder : [], $props, $lists, $assets, $siteUrl, $html),
            default => null,
        };
    }

    // Pre:  $prop is the list prop $key; $items its Figma items' content objects (item prop key => content); $siteUrl
    //       and $html as fields()
    // Post: returns the list's Matrix value: one entry of its item type per item, each sub-prop's field filled
    //       from the item's content (a nested list from its own items) and each image's from its sample; null
    //       when the list's type is unknown
    private static function items(string $key, array $prop, array $items, array $props, array $lists, array $assets, string $siteUrl, bool $html): ?array
    {
        $type = $lists[self::fieldOf((string) $prop['source'])] ?? null;
        if ($type === null) {
            return null;
        }
        // An item takes each image sub-prop's uploaded sample, unless its object names its own image's sample.
        $images = [];
        foreach ($props as $subKey => $subProp) {
            $sub = substr((string) $subKey, strlen($key) + 1);
            if (str_starts_with((string) $subKey, "{$key}.") && !str_contains($sub, '.') && ($subProp['type'] ?? null) === 'asset') {
                $images[$sub] = $subProp;
            }
        }
        $entries = [];
        foreach ($items as $item) {
            $fields = [];
            foreach ($images as $sub => $subProp) {
                $value = self::value("{$key}.{$sub}", $subProp, null, $props, $lists, $assets, $siteUrl, $html);
                if ($value !== null) {
                    $fields[self::fieldOf($subProp['source'])] = $value;
                }
            }
            foreach (is_array($item) ? $item : [] as $sub => $content) {
                $subProp = $props["{$key}.{$sub}"] ?? null;
                if (!is_array($subProp) || !is_string($subProp['source'] ?? null)) {
                    continue;
                }
                $value = self::value("{$key}.{$sub}", $subProp, $content, $props, $lists, $assets, $siteUrl, $html);
                if ($value !== null) {
                    $fields[self::fieldOf($subProp['source'])] = $value;
                }
            }
            $entries[] = ['type' => $type, 'enabled' => true, 'fields' => $fields];
        }

        return self::matrix($entries);
    }

    // Pre:  $placeholder is an asset prop's placeholder, or anything
    // Post: returns the sample it names ({sample: <key>}, a list item's own image), or null
    private static function sampleOf(mixed $placeholder): ?string
    {
        return is_array($placeholder) && is_string($placeholder['sample'] ?? null) ? $placeholder['sample'] : null;
    }

    // Pre:  $source is a prop source: a field handle, or a path through fields ('handle.subfield')
    // Post: returns the field the value goes into: the path's first handle
    private static function fieldOf(string $source): string
    {
        return explode('.', $source, 2)[0];
    }

    // Pre:  $url is a placeholder link's URL; $siteUrl the site's absolute URL
    // Post: returns it, a page anchor ('#') or a link of no safe scheme (Links::safe()) as $siteUrl, since a URL link
    //       takes only an absolute one
    private static function url(string $url, string $siteUrl): string
    {
        $url = Links::safe($url) ?? '';

        return $url === '' || $url === '#' ? $siteUrl : $url;
    }

    // Pre:  $value is a rich text placeholder's HTML, or null; $html as fields()
    // Post: returns it for the kit's rich text field: as it is where the field holds HTML, its text otherwise; null for
    //       null
    private static function richText(?string $value, bool $html): ?string
    {
        return $value === null || $html ? $value : RichTextFields::toPlain($value);
    }
}
