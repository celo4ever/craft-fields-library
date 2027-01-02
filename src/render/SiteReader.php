<?php

namespace celo4ever\fieldslibrary\render;

use Craft;
use craft\base\Element;
use craft\elements\ContentBlock as ContentBlockElement;
use craft\elements\db\EagerLoadPlan;
use craft\fields\ContentBlock;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\render\views\BackgroundView;
use celo4ever\fieldslibrary\render\views\LinkView;
use celo4ever\fieldslibrary\richtext\RichTextFields;
use Twig\Markup;

// Reads site content for the renderer (P3-CONTRACTS §3.1, RI §7). It is duck-typed over Craft's APIs, so
// real elements, field values and queries work, and so do the plain objects and arrays of the tests:
// - a dot path walks arrays by key and objects by property (custom fields of Craft elements, through
//   their magic getters) or get<Name>() getter;
// - '@global:<set>.<field...>' starts from a global set, looked up through $globals;
// - a list value is an element query (all()/one()), an eager-loaded collection, or an array;
// - an entry's type is its global entry type, never the alias a Matrix field may give it (Craft 5.6+), so a block
//   renders by the handle its component names and a 'type.handle' path reads that handle too.
//
// The BG_* constants are the field handles inside the background ContentBlock (RI §4.1).
/** @internal */
final class SiteReader
{
    public const BG_ASSET = 'fl_image_video';

    // The key Craft's ContentBlock field reads a block handed to it already loaded under
    // (fields\ContentBlock::_normalizeValueInternal(): content-block:<the field's original handle>).
    public const CONTENT_BLOCK_KEY = 'content-block:%s';

    private const GLOBAL_PREFIX = '@global:';
    private const ICON_NAME = '/^[A-Za-z0-9_-]+\.svg$/';

    // Pre:  $globals maps a global set handle to the set (or null); $svgLoader maps an SVG asset to its
    //       sanitized inline markup; $bgSystemClasses is the registry's system bgImage bundle; $iconLoader
    //       maps a file name of the site's assets/icons/ to its sanitized inline markup; $imageTransforms maps an
    //       image asset and a width to the URL of its transform, and $videoSources a video asset to its size and
    //       sources (AssetView::fromElement())
    // Post: the reader is ready
    public function __construct(
        private readonly ?\Closure $globals = null,
        private readonly ?\Closure $svgLoader = null,
        private readonly string $bgSystemClasses = '',
        private readonly ?\Closure $iconLoader = null,
        private readonly ?\Closure $imageTransforms = null,
        private readonly ?\Closure $addresses = null,
        private readonly ?\Closure $videoSources = null,
    ) {
    }

    // Pre:  none
    // Post: returns the inline markup of the site icon assets/icons/<$name>;
    //       '' when $name is not a plain .svg file name or there is no icon loader
    public function icon(string $name): string
    {
        if ($this->iconLoader === null || preg_match(self::ICON_NAME, $name) !== 1) {
            return '';
        }

        return (string) ($this->iconLoader)($name);
    }

    // Pre:  $path is a manifest source: a dot path, or '@global:<set>.<field...>'
    // Post: returns the value at $path from $source (or from the global set), or null when any step is
    //       missing; a query in the middle of a path is not entered (list items are read relative to one item)
    public function read(?object $source, string $path): mixed
    {
        $segments = explode('.', $path);
        if (str_starts_with($path, self::GLOBAL_PREFIX)) {
            $segments = explode('.', substr($path, strlen(self::GLOBAL_PREFIX)));
            $current = $this->globalSet((string) array_shift($segments));
        } else {
            $current = $source;
        }
        foreach ($segments as $segment) {
            if ($current === null) {
                return null;
            }
            $current = $this->attribute($current, $segment);
        }

        return $current;
    }

    // Pre:  $element's field $name is a ContentBlock field
    // Post: returns its value read for $element alone: every ContentBlock field of $element is loaded first in
    //       one query (preloadContentBlocks()), and its query result's other elements are set aside while it is
    //       read, then restored. Craft 5.11 reads the ContentBlocks of a query's elements in one query by owner
    //       id, and each block it builds that way looks for its owner while it is built (its field layout is its
    //       owner's), six queries a block, before Craft gives it the owner; read with its owner, one query
    private static function contentBlock(Element $element, string $name): mixed
    {
        self::preloadContentBlocks($element);
        $siblings = $element->elementQueryResult;
        $element->elementQueryResult = null;
        try {
            return $element->getFieldValue($name);
        } finally {
            $element->elementQueryResult = $siblings;
        }
    }

    // Pre:  $element may have ContentBlock fields
    // Post: the blocks of every ContentBlock field of $element that Craft has not loaded yet are read in one query,
    //       built with $element as their owner, and handed to Craft as each field's loaded value (CONTENT_BLOCK_KEY;
    //       none for a field without a block, which Craft then gives as an empty block without a query). Blocks nest
    //       (a section's titles hold four), so one query an element replaces one a field. Nothing is preloaded for
    //       an unsaved element, a draft, a revision or a preview request, which Craft reads its own way
    private static function preloadContentBlocks(Element $element): void
    {
        if ($element->id === null || $element->getIsDraft() || $element->getIsRevision() || Craft::$app->getRequest()->getIsPreview()) {
            return;
        }
        $keys = [];
        foreach ($element->getFieldLayout()?->getCustomFields() ?? [] as $field) {
            if (!$field instanceof ContentBlock) {
                continue;
            }
            $key = sprintf(self::CONTENT_BLOCK_KEY, $field->layoutElement?->getOriginalHandle() ?? $field->handle);
            if (!$element->hasEagerLoadedElements($key)) {
                $keys[(int) $field->id] = $key;
            }
        }
        if ($keys === []) {
            return;
        }

        $blocks = ContentBlockElement::find()->owner($element)->fieldId(array_keys($keys))->siteId($element->siteId)->indexBy('fieldId')->all();
        foreach ($keys as $fieldId => $key) {
            $block = $blocks[$fieldId] ?? null;
            if ($block instanceof ContentBlockElement) {
                $block->setOwner($element);
                if ($block->getPrimaryOwnerId() === $element->id) {
                    $block->setPrimaryOwner($element);
                }
            }
            $element->setEagerLoadedElements($key, $block instanceof ContentBlockElement ? [$block] : [], new EagerLoadPlan(['handle' => $key]));
        }
    }

    // Pre:  none
    // Post: returns the global set with $handle, or null (also when no globals lookup is configured)
    public function globalSet(string $handle): ?object
    {
        return $this->globals === null ? null : ($this->globals)($handle);
    }

    // Pre:  none
    // Post: returns $value[$name] for an array; for an element whose field layout has a custom field $name,
    //       that field's value (a ContentBlock's read alone, contentBlock()), ahead of an element attribute of
    //       the same name (a global set's own `name` is not its «Name» field); else the public (or magic)
    //       property of an object, else its get<Name>() getter; null when none applies
    public function attribute(mixed $value, string $name): mixed
    {
        $found = $this->property($value, $name);

        return $name === 'type' ? self::originalType($found) : $found;
    }

    // Pre:  none
    // Post: returns $value's attribute $name as attribute() describes it, before an entry type's alias is resolved
    private function property(mixed $value, string $name): mixed
    {
        if (is_array($value)) {
            return $value[$name] ?? null;
        }
        if (!is_object($value)) {
            return null;
        }
        if (method_exists($value, 'getFieldValue') && method_exists($value, 'getFieldLayout')) {
            $layout = $value->getFieldLayout();
            $field = is_object($layout) && method_exists($layout, 'getFieldByHandle') ? $layout->getFieldByHandle($name) : null;
            if ($field !== null) {
                return $field instanceof ContentBlock && $value instanceof Element ? self::contentBlock($value, $name) : $value->getFieldValue($name);
            }
        }
        if ($value instanceof \ArrayAccess && !method_exists($value, 'getFieldValue') && $value->offsetExists($name)) {
            return $value[$name];
        }
        if (isset($value->$name) || array_key_exists($name, get_object_vars($value))) {
            return $value->$name;
        }
        $getter = 'get' . ucfirst($name);

        return method_exists($value, $getter) ? $value->$getter() : null;
    }

    // Pre:  none
    // Post: returns the handle of $element's global entry type (getType() or type, its alias resolved), or null
    public function entryTypeHandle(object $element): ?string
    {
        $type = method_exists($element, 'getType') ? self::originalType($element->getType()) : $this->attribute($element, 'type');
        $handle = is_object($type) ? $this->attribute($type, 'handle') : null;

        return is_string($handle) && $handle !== '' ? $handle : null;
    }

    // Pre:  none
    // Post: returns the global entry type an aliased one was cloned from (EntryType::$original), else $type unchanged
    public static function originalType(mixed $type): mixed
    {
        return is_object($type) && isset($type->original) && is_object($type->original) ? $type->original : $type;
    }

    // Pre:  none
    // Post: returns $element's id, or null when it has none
    public function elementId(?object $element): int|string|null
    {
        $id = $element === null ? null : $this->attribute($element, 'id');

        return is_int($id) || (is_string($id) && $id !== '') ? $id : null;
    }

    // Pre:  $with lists eager-loading paths, applied to a cloned query (the field's own query is not changed)
    // Post: returns the items of $value as a list: all() of a query, the items of a collection, the values
    //       of an array, [$value] for a single non-list object, [] for null
    public function all(mixed $value, array $with = []): array
    {
        if ($value === null) {
            return [];
        }
        if (is_array($value)) {
            return array_values($value);
        }
        if (!is_object($value)) {
            return [];
        }
        if (method_exists($value, 'all')) {
            $query = $with !== [] && method_exists($value, 'with') && method_exists($value, 'one')
                ? (clone $value)->with($with)
                : $value;
            $items = $query->all();
            if ((!is_array($items) || $items === []) && self::canFallbackAssetSite($value)) {
                $fallback = self::fallbackAssetQuery($value, $with);
                $items = method_exists($fallback, 'all') ? $fallback->all() : [];
            }

            return is_array($items) ? array_values($items) : [];
        }
        if ($value instanceof \Traversable) {
            return iterator_to_array($value, false);
        }

        return [$value];
    }

    // Pre:  none
    // Post: returns one item of $value: one() of a query, first() of a collection, the first value of an
    //       array, $value itself for any other object; null for null or an empty list
    public function one(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value === [] ? null : $value[array_key_first($value)];
        }
        if (!is_object($value)) {
            return null;
        }
        if (method_exists($value, 'one')) {
            $found = $value->one();
            if ($found === null && self::canFallbackAssetSite($value)) {
                $fallback = self::fallbackAssetQuery($value);
                $found = method_exists($fallback, 'one') ? $fallback->one() : null;
            }

            return $found;
        }
        if (method_exists($value, 'first') && method_exists($value, 'all')) {
            return $value->first();
        }

        return $value;
    }

    // Pre:  $query passes canFallbackAssetSite()
    // Post: returns a clone of $query targeting all sites with unique(), preserving eager-loading paths
    private static function fallbackAssetQuery(object $query, array $with = []): \craft\elements\db\AssetQuery|object
    {
        /** @var object $clone */
        $clone = clone $query;
        if (method_exists($clone, 'siteId')) {
            $clone = $clone->siteId('*');
        }
        if (is_object($clone) && method_exists($clone, 'unique')) {
            $clone = $clone->unique();
        }
        if ($with !== [] && is_object($clone) && method_exists($clone, 'with')) {
            $clone = $clone->with($with);
        }

        return is_object($clone) ? $clone : $query;
    }

    // Pre:  $query is an element-query-like object
    // Post: returns true only for an AssetQuery pinned to a concrete non-wildcard siteId, so empty secondary
    //       sites fall back to primary-site assets without overriding translated assets that exist on that site
    private static function canFallbackAssetSite(object $query): bool
    {
        if (!method_exists($query, 'siteId') || !method_exists($query, 'unique')) {
            return false;
        }
        if (!$query instanceof \craft\elements\db\AssetQuery && !property_exists($query, 'isAssetQuery')) {
            return false;
        }
        $siteId = property_exists($query, 'siteId') ? $query->siteId : null;

        return is_int($siteId) || (is_string($siteId) && $siteId !== '' && $siteId !== '*');
    }

    // Pre:  none
    // Post: returns $value as a string when it is a scalar or Stringable whose text is not blank, else
    //       null (fix N25: templates skip null text)
    public function text(mixed $value): ?string
    {
        if (is_bool($value) || !(is_scalar($value) || $value instanceof \Stringable)) {
            return null;
        }
        $text = (string) $value;

        return trim($text) === '' ? null : $text;
    }

    // Pre:  none
    // Post: returns $value as Markup: an HTML field's (CKEditor field data or other Markup) as it is, printed raw; any
    //       other string as the HTML a CKEditor field would hold for it (RichTextFields::toHtml(): escaped, its
    //       paragraphs and line breaks kept), so a rich text prop whose source is a plain text (the kit's rich text
    //       fields without CKEditor) prints its text, never markup; null when it is empty or whitespace
    public static function richText(mixed $value): ?Markup
    {
        if (!(is_string($value) || $value instanceof \Stringable)) {
            return null;
        }
        $html = $value instanceof Markup ? (string) $value : RichTextFields::toHtml((string) $value);

        return trim($html) === '' ? null : new TrustedHtml($html, 'UTF-8');
    }

    // Pre:  none
    // Post: returns the LinkView of a LinkData-like value, or of a URL string; null when empty, and for an element
    //       (an object with getFieldValue()) or any other value: an element's text is its title, not a URL
    public function link(mixed $value): ?LinkView
    {
        if (is_object($value) && method_exists($value, 'getUrl') && !method_exists($value, 'getFieldValue')) {
            return LinkView::fromLinkData($value);
        }
        if (is_string($value) || ($value instanceof \Stringable && !method_exists($value, 'getFieldValue'))) {
            return LinkView::fromUrl((string) $value);
        }

        return null;
    }

    // Pre:  none
    // Post: returns the AssetView of an asset, or of the first asset of a query/collection/array; null when
    //       there is none
    public function asset(mixed $value): ?AssetView
    {
        if (is_array($value) || (is_object($value) && (method_exists($value, 'one') || method_exists($value, 'first')))) {
            $value = $this->one($value);
        }
        if ($value instanceof AssetView) {
            return $value;
        }
        if (!is_object($value) || !method_exists($value, 'getUrl')) {
            return null;
        }

        return AssetView::fromElement($value, $this->svgLoader, $this->imageTransforms, $this->videoSources);
    }

    // Pre:  $value is an Addresses field value (a query or a list of Address elements), or null
    // Post: returns the first address as the lines the address formatter gives it, blank lines left out; null without
    //       an address, a formatter or a line
    public function address(mixed $value): ?array
    {
        $address = $this->all($value)[0] ?? null;
        if (!is_object($address) || $this->addresses === null) {
            return null;
        }

        return self::lines(($this->addresses)($address));
    }

    // Pre:  none
    // Post: returns the non-blank strings of $value, a list of address lines, trimmed and in order; null when there is none
    public static function lines(mixed $value): ?array
    {
        $lines = is_array($value) ? array_values(array_filter(array_map(static fn (mixed $line): string => is_string($line) ? trim($line) : '', $value), static fn (string $line): bool => $line !== '')) : [];

        return $lines === [] ? null : $lines;
    }

    // Pre:  $value is the fl_background_content ContentBlock (or null)
    // Post: returns its BackgroundView: the first asset of fl_image_video
    public function background(mixed $value): BackgroundView
    {
        if (!is_object($value) && !is_array($value)) {
            return new BackgroundView(null, $this->bgSystemClasses);
        }

        return new BackgroundView($this->asset($this->attribute($value, self::BG_ASSET)), $this->bgSystemClasses);
    }

    // Pre:  none
    // Post: returns the registry's system bgImage bundle this reader puts on background views
    public function bgSystemClasses(): string
    {
        return $this->bgSystemClasses;
    }
}
