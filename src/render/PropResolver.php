<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\animation\BrandColors;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SubProps;
use celo4ever\fieldslibrary\render\views\AnimationView;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\render\views\BackgroundView;
use celo4ever\fieldslibrary\render\views\DateView;
use celo4ever\fieldslibrary\render\views\EmbedView;
use celo4ever\fieldslibrary\render\views\FormView;
use celo4ever\fieldslibrary\render\views\ItemView;
use celo4ever\fieldslibrary\render\views\LinkView;
use Twig\Markup;

// Resolves a component's props into the 'p' of its template (P3-CONTRACTS §3). Both modes give the same
// view types (§3.2), so a template never branches on the mode:
// - site: each prop's 'source' read from the block (or '@global:'), list items read relative to one item;
// - preview: each prop's placeholder, assets from the preset's samples; the editor.repeat prop takes the
//   requested length and cycles its placeholder objects. The variant's editor overrides (MAN1:
//   editor.variants.<variant>.repeat and .placeholders) apply over the component's. An asset prop that
//   declares a sample but has neither the sample asset nor a placeholder previews AssetView::neutral()
//   (MAN5), so the layout keeps its shape; site mode never does. A form prop previews its form sample, else the forms
//   plugin's first form (FormView::preview(), the neutral sample without one, or outside the CP and the console:
//   $previewForms), and on the site is the block's form through the site's forms plugin ($forms), or nothing.
//
// 'p' is nested by key: 'heading.title' is p.heading.title. Sub-props of a list (§3.3) live on its items
// instead. A 'links' list takes each item's link from its sub-prop '<list>.link' when declared, else from
// the item's fl_link field (the entries of a link collection), or the item itself when it is a link.
//
// Option 'item' (an ItemView of another component, e.g. testimonials → testimonials-card) makes the
// component's item list (editor.repeat.prop, else its first list prop) that single item, re-resolved
// against this component's own sub-props.
/** @internal */
final class PropResolver
{
    public const MODE_SITE = 'site';
    public const MODE_PREVIEW = 'preview';

    private const DEFAULT_LINK_FIELD = 'fl_link';

    // The eager-loadable prop types: their first source segment is a relation or nested-entry field.
    private const EAGER_TYPES = ['asset', 'assets', 'blocks', 'entries', 'links'];

    // Pre:  $listResolvers maps resolver name => ListResolver; $forms is the site's forms plugin, if any;
    //       $previewForms says whether a preview shows its real forms: a preview a public page renders shows the
    //       neutral form instead, so no visitor gets a form that sends
    // Post: the resolver is ready
    public function __construct(
        private readonly SiteReader $reader,
        private readonly AssetSource $assets,
        private readonly array $listResolvers = [],
        private readonly ?FormProvider $forms = null,
        private readonly bool $previewForms = true,
        private readonly ?\Closure $clock = null,
        private readonly ?\Closure $brandColor = null,
    ) {
    }

    // Pre:  none
    // Post: returns what an animation's colour reads its Brand colour's CSS variable from: $brandColor, else the stored
    //       Brand's (BrandColors::variable()), read once, when a scene first asks
    private function brandColor(): \Closure
    {
        if ($this->brandColor !== null) {
            return $this->brandColor;
        }
        $brand = null;

        return static function (string $slug) use (&$brand): ?string {
            $brand ??= Brand::service()->current();

            return BrandColors::variable($brand, $slug);
        };
    }

    // Pre:  none
    // Post: returns the render time a date prop counts from: $clock's, else the current time
    private function now(): \DateTimeImmutable
    {
        return $this->clock === null ? new \DateTimeImmutable('now', new \DateTimeZone('UTC')) : ($this->clock)();
    }

    // Pre:  $settings are canonical settings of $definition; $mode is MODE_SITE or MODE_PREVIEW; $options
    //       may hold 'variant' (the rendered variant; default the first), 'repeat' (int), 'item'
    //       (ItemView|object) and 'shown' (\Closure(string $nodeId): bool, NodeClasses::shown())
    // Post: returns the nested props array of §2.3; in preview, the variant's placeholder overrides
    //       replace the props' own placeholders. On the site, a prop whose 'node' names no node 'shown' reports
    //       shown is not read: it takes the view an empty field gives
    public function resolve(ComponentDefinition $definition, array $settings, string $mode, ?object $source, array $options = []): array
    {
        $variant = self::variantOf($definition, $options['variant'] ?? null);
        $editor = $definition->editorFor($variant);
        $props = $definition->props();
        if ($mode === self::MODE_PREVIEW) {
            foreach ($editor['placeholders'] as $key => $placeholder) {
                if (isset($props[$key])) {
                    $props[$key]['placeholder'] = $placeholder;
                }
            }
        }
        $samples = $mode === self::MODE_PREVIEW ? $this->samples($settings, $definition->samples()) : [];
        $itemList = array_key_exists('item', $options) && $options['item'] !== null ? $this->itemList($definition, $variant) : null;

        $out = [];
        foreach ($props as $key => $prop) {
            $key = (string) $key;
            if (SubProps::listParent($key, $props) !== null) {
                continue;
            }
            if ($key === $itemList) {
                $value = [$this->reItem($options['item'], $key, $props, $mode, $samples)];
            } elseif ($mode === self::MODE_PREVIEW) {
                $value = $this->previewValue($key, $props, $samples, $editor['repeat'], $options);
            } elseif (self::unseen($props[$key]['node'], $options['shown'] ?? null)) {
                $value = $props[$key]['resolver'] !== null ? [] : $this->convertSite($key, $props, null);
            } else {
                $value = $this->siteValue($key, $props, $source);
            }
            self::setPath($out, $key, $value);
        }

        return $out;
    }

    // Pre:  $nodes is a prop's 'node' (null: read always); $shown is NodeClasses::shown() or null
    // Post: returns whether none of $nodes shows, so what they draw never does
    private static function unseen(?array $nodes, mixed $shown): bool
    {
        if ($nodes === null || !$shown instanceof \Closure) {
            return false;
        }
        foreach ($nodes as $node) {
            if ($shown($node)) {
                return false;
            }
        }

        return true;
    }

    // Pre:  $definition's props; $variant is the rendered variant (null: the first)
    // Post: returns the prop that option 'item' fills: the variant's editor repeat prop when it is a list,
    //       else the first top-level list prop, else null
    public function itemList(ComponentDefinition $definition, ?string $variant = null): ?string
    {
        $props = $definition->props();
        $repeat = $definition->editorFor(self::variantOf($definition, $variant))['repeat']['prop'] ?? null;
        if (is_string($repeat) && isset($props[$repeat]) && SubProps::isList($props[$repeat])) {
            return $repeat;
        }
        foreach ($props as $key => $prop) {
            if (SubProps::isList($prop) && SubProps::listParent((string) $key, $props) === null) {
                return (string) $key;
            }
        }

        return null;
    }

    // Pre:  $key is a top-level prop of $props
    // Post: returns the site view of prop $key read from $source
    private function siteValue(string $key, array $props, ?object $source): mixed
    {
        $prop = $props[$key];
        if ($prop['resolver'] !== null && $source !== null) {
            return $this->resolverItems($key, $props, $source);
        }
        $raw = $prop['source'] === null ? null : $this->reader->read($source, $prop['source']);

        return $this->convertSite($key, $props, $raw);
    }

    // Pre:  $prop names a resolver
    // Post: returns the ItemViews of the elements the named resolver returns ([] when the resolver is unknown)
    private function resolverItems(string $key, array $props, object $source): array
    {
        $resolver = $this->listResolvers[$props[$key]['resolver']] ?? null;
        if (!$resolver instanceof ListResolver) {
            return [];
        }
        $elements = $resolver->resolve($this->reader, $source, $props[$key], $this->eagerPaths($key, $props));

        return array_map(fn (mixed $element): ItemView => $this->siteItem($element, $key, $props), $elements);
    }

    // Pre:  $key is a prop of $props; $raw its site value
    // Post: returns the view of $raw for the prop's type
    private function convertSite(string $key, array $props, mixed $raw): mixed
    {
        return match ($props[$key]['type']) {
            'text', 'color' => $this->reader->text($raw),
            'richText' => SiteReader::richText($raw),
            'link' => $this->reader->link($raw),
            'links' => $this->siteLinks($key, $props, $raw),
            'asset' => $this->reader->asset($raw),
            'assets' => array_values(array_filter(array_map(fn (mixed $a): ?AssetView => $this->reader->asset($a), $this->reader->all($raw)))),
            'blocks', 'entries' => array_map(fn (mixed $element): ItemView => $this->siteItem($element, $key, $props), $this->reader->all($raw, $this->eagerPaths($key, $props))),
            'contentBackground' => $this->reader->background($raw),
            'form' => FormView::site($this->reader->text($raw), $this->forms),
            'embed' => EmbedView::fromUrl($this->reader->text($raw)),
            'address' => $this->reader->address($raw),
            'date' => DateView::site($raw, $this->now()),
            'animation' => AnimationView::site($raw, $this->brandColor()),
            default => $raw,
        };
    }

    // Pre:  $key is a 'links' prop
    // Post: returns the LinkViews of its items (empty links dropped)
    private function siteLinks(string $key, array $props, mixed $raw): array
    {
        $linkSource = $props["{$key}.link"]['source'] ?? self::DEFAULT_LINK_FIELD;
        $links = [];
        foreach ($this->reader->all($raw) as $item) {
            $isLink = is_object($item) && method_exists($item, 'getUrl') && !method_exists($item, 'getFieldValue');
            $view = $this->reader->link($isLink || is_string($item) ? $item : $this->reader->read(is_object($item) ? $item : null, $linkSource));
            if ($view !== null) {
                $links[] = $view;
            }
        }

        return $links;
    }

    // Pre:  $listKey is a 'blocks' or 'entries' prop of $props; $element one of its items
    // Post: returns the ItemView of $element: its id and every sub-prop read relative to it
    private function siteItem(mixed $element, string $listKey, array $props): ItemView
    {
        $item = is_object($element) ? $element : null;
        $values = [];
        foreach (SubProps::children($listKey, $props) as $childKey) {
            $child = $props[$childKey];
            if ($child['resolver'] !== null && $item !== null) {
                $value = $this->resolverItems($childKey, $props, $item);
            } else {
                $raw = $child['source'] === null || $item === null ? null : $this->reader->read($item, $child['source']);
                $value = $this->convertSite($childKey, $props, $raw);
            }
            self::setPath($values, substr($childKey, strlen($listKey) + 1), $value);
        }

        return new ItemView($this->reader->elementId($item), $item, $values);
    }

    // Pre:  $listKey is a list prop of $props
    // Post: returns the eager-loading paths of its items: the source of every sub-prop that loads elements
    //       (assets, nested blocks, entries, links) and reads a field of the item itself (a single segment;
    //       deeper paths cross ContentBlocks, which are not eager-loaded), deduplicated
    private function eagerPaths(string $listKey, array $props): array
    {
        $paths = [];
        foreach (SubProps::children($listKey, $props) as $childKey) {
            $source = $props[$childKey]['source'];
            if (in_array($props[$childKey]['type'], self::EAGER_TYPES, true) && is_string($source) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $source) === 1) {
                $paths[$source] = true;
            }
        }

        return array_keys($paths);
    }

    // Pre:  $key is a top-level prop of $props; $repeat is the variant's editor repeat (or null)
    // Post: returns the preview view of prop $key from its placeholder or sample; the repeat prop takes
    //       options.repeat (clamped to min..max, default its default) items
    private function previewValue(string $key, array $props, array $samples, ?array $repeat, array $options): mixed
    {
        $prop = $props[$key];
        $count = null;
        if ($repeat !== null && $repeat['prop'] === $key) {
            $requested = is_numeric($options['repeat'] ?? null) ? (int) $options['repeat'] : $repeat['default'];
            $count = max($repeat['min'], min($repeat['max'], $requested));
        }
        if (SubProps::isList($prop)) {
            return $this->previewList($key, $props, SubProps::itemPlaceholders($key, $props), $samples, $count);
        }

        return $this->convertPreview($key, $props, $prop['placeholder'], $samples);
    }

    // Pre:  $key is a list prop; $objects its preview item values; $count the wanted length (null = as many
    //       as $objects)
    // Post: returns the list views, cycling $objects to $count; an 'assets' list with a sample is the
    //       sample asset $count times (or once per object, at least once), and without objects and without
    //       the sample asset, AssetView::neutral() $count times (at least once) (MAN5)
    private function previewList(string $key, array $props, array $objects, array $samples, ?int $count): array
    {
        $prop = $props[$key];
        $sample = $prop['sample'] !== null ? ($samples[$prop['sample']] ?? null) : null;
        if ($prop['type'] === 'assets' && $sample !== null) {
            return array_fill(0, $count ?? max(1, count($objects)), $sample);
        }
        $objects = array_values($objects);
        if ($objects === [] && $prop['type'] === 'assets' && $prop['sample'] !== null) {
            return array_fill(0, max(1, $count ?? 1), AssetView::neutral());
        }
        if ($objects === []) {
            return [];
        }
        $count ??= count($objects);
        $views = [];
        for ($i = 0; $i < $count; $i++) {
            $object = $objects[$i % count($objects)];
            $view = match ($prop['type']) {
                'links' => LinkView::fromPlaceholder($object),
                'assets' => AssetView::fromPlaceholder($object),
                default => $this->previewItem($object, $key, $props, $samples),
            };
            if ($view !== null) {
                $views[] = $view;
            }
        }

        return $views;
    }

    // Pre:  $listKey is a 'blocks' or 'entries' prop; $object one preview item object
    // Post: returns its ItemView: every sub-prop from the object's key of the same local name, else from
    //       the sub-prop's own placeholder or sample; an item's own value wins over the preset's sample, but for the
    //       plugin's own picture or icon (['picture'] or ['glyph']), which stands in only until a sample is picked;
    //       id and element null
    private function previewItem(mixed $object, string $listKey, array $props, array $samples): ItemView
    {
        $values = [];
        foreach (SubProps::children($listKey, $props) as $childKey) {
            $local = substr($childKey, strlen($listKey) + 1);
            [$found, $raw] = SubProps::lookup($object, $local);
            $child = $props[$childKey];
            if (SubProps::isList($child)) {
                $value = $this->previewList($childKey, $props, $found && is_array($raw) && array_is_list($raw) ? $raw : [], $samples, null);
            } elseif ($found) {
                $value = $this->convertPreview($childKey, $props, $raw, $samples, self::isStandIn($raw));
            } else {
                $value = $this->convertPreview($childKey, $props, $child['placeholder'], $samples);
            }
            self::setPath($values, $local, $value);
        }

        return new ItemView(null, null, $values, $object);
    }

    // Pre:  none
    // Post: returns whether $raw is a placeholder of the plugin's own picture or icon (AssetView::picture(), glyph())
    private static function isStandIn(mixed $raw): bool
    {
        return is_array($raw) && (is_int($raw['picture'] ?? null) || is_string($raw['glyph'] ?? null));
    }

    // Pre:  $key is a non-list prop of $props; $raw its placeholder value
    // Post: returns the preview view of $raw for the prop's type; an asset, background or form prop uses the
    //       preset's sample first when $useSample; an asset prop with neither its sample asset nor a
    //       placeholder is AssetView::neutral() when $useSample and the prop declares a sample (MAN5). An asset
    //       placeholder that names one of the preset's asset samples ({sample: <name>}: a list item's own image, as
    //       the Figma importer writes it) previews that sample, else the prop's own, else AssetView::neutral(). A
    //       neutral placeholder takes the placeholder's alt ({sample, alt}), so a link it fills is named
    private function convertPreview(string $key, array $props, mixed $raw, array $samples, bool $useSample = true): mixed
    {
        $prop = $props[$key];
        $alt = is_array($raw) && is_string($raw['alt'] ?? null) ? $raw['alt'] : null;
        if ($prop['type'] === 'asset' && is_array($raw) && is_string($raw['sample'] ?? null)) {
            $named = $samples[$raw['sample']] ?? null;

            return ($named instanceof AssetView ? $named : null) ?? ($prop['sample'] !== null ? ($samples[$prop['sample']] ?? null) : null) ?? AssetView::neutral($alt);
        }
        $sample = $useSample && $prop['sample'] !== null ? ($samples[$prop['sample']] ?? null) : null;

        return match ($prop['type']) {
            'text', 'color' => $this->reader->text($raw),
            'richText' => self::previewRichText($raw),
            'link' => LinkView::fromPlaceholder($raw),
            'links' => $this->previewList($key, $props, is_array($raw) && array_is_list($raw) ? $raw : [], $samples, null),
            'asset' => $sample ?? AssetView::fromPlaceholder($raw) ?? ($useSample && $prop['sample'] !== null ? AssetView::neutral($alt) : null),
            'assets' => $this->previewList($key, $props, is_array($raw) && array_is_list($raw) ? $raw : [], $samples, null),
            'blocks', 'entries' => $this->previewList($key, $props, is_array($raw) && array_is_list($raw) ? $raw : [], $samples, null),
            'contentBackground' => $this->previewBackground($raw, $sample),
            'form' => $sample ?? FormView::preview($this->previewForms ? $this->forms : null),
            'embed' => null,
            'address' => SiteReader::lines($raw),
            'date' => DateView::fromPlaceholder($raw, $this->now()),
            // A scene is a block's content, which no preset previews: the slot shows its sample.
            'animation' => null,
            default => $raw,
        };
    }

    // Pre:  $raw is a richText placeholder: plain text, {html} (HTML from the manifest, trusted as the template
    //       that prints it is: the Figma importer's rich text) or Markup
    // Post: returns it as TrustedHtml (so a template can pass it to fl.richText()), plain text escaped and the html as
    //       it is; null when it is empty
    private static function previewRichText(mixed $raw): ?Markup
    {
        if ($raw instanceof Markup) {
            return $raw instanceof TrustedHtml ? $raw : new TrustedHtml((string) $raw, 'UTF-8');
        }
        $html = is_array($raw) && is_string($raw['html'] ?? null) ? $raw['html'] : null;
        if ($html !== null) {
            return trim($html) === '' ? null : new TrustedHtml($html, 'UTF-8');
        }

        return is_string($raw) && trim($raw) !== '' ? new TrustedHtml(HtmlAttributes::escape($raw), 'UTF-8') : null;
    }

    // Pre:  $raw is a background placeholder (['image' => an asset placeholder] or null); $sample the sample asset
    // Post: returns the sample as the background when there is one, else the placeholder's image, else none
    private function previewBackground(mixed $raw, ?AssetView $sample): BackgroundView
    {
        $image = $sample ?? (is_array($raw) ? AssetView::fromPlaceholder($raw['image'] ?? null) : null);

        return new BackgroundView($image, $this->reader->bgSystemClasses());
    }

    // Pre:  $item is another component's ItemView (or a bare element / placeholder object)
    // Post: returns it re-resolved against list $key's sub-props: from its element on the site, from its
    //       placeholder object in preview
    private function reItem(mixed $item, string $key, array $props, string $mode, array $samples): ItemView
    {
        if ($mode === self::MODE_PREVIEW) {
            $object = $item instanceof ItemView ? $item->placeholder() : $item;

            return $this->previewItem($object, $key, $props, $samples);
        }
        $element = $item instanceof ItemView ? $item->element : $item;

        return $this->siteItem($element, $key, $props);
    }

    // Pre:  $settings are canonical settings; $declared is the component's samples
    // Post: returns sample name => AssetView for every asset sample of $settings that resolves, and => FormView for
    //       every form sample (FormView::preview(): the plugin's first form when the handle names none of its forms)
    private function samples(array $settings, array $declared): array
    {
        $given = array_filter(is_array($settings['samples'] ?? null) ? $settings['samples'] : [], static fn (mixed $value): bool => is_string($value) && $value !== '');
        $views = [];
        $uids = [];
        foreach ($given as $name => $value) {
            if (($declared[$name]['kind'] ?? null) === ManifestLoader::SAMPLE_FORM) {
                $views[(string) $name] = FormView::preview($this->previewForms ? $this->forms : null, $value);
            } else {
                $uids[(string) $name] = $value;
            }
        }
        $found = $uids === [] ? [] : $this->assets->find(array_values($uids));
        foreach ($uids as $name => $uid) {
            if (($found[$uid] ?? null) !== null) {
                $views[$name] = $found[$uid];
            }
        }

        return $views;
    }

    // Pre:  none
    // Post: returns $variant when it is a variant of $definition, else its first variant
    private static function variantOf(ComponentDefinition $definition, mixed $variant): string
    {
        return is_string($variant) && $definition->hasVariant($variant) ? $variant : $definition->variantNames()[0];
    }

    // Pre:  $path is a dot path
    // Post: $target holds $value at $path, creating nested arrays as needed
    private static function setPath(array &$target, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $last = array_pop($segments);
        $node = &$target;
        foreach ($segments as $segment) {
            if (!isset($node[$segment]) || !is_array($node[$segment])) {
                $node[$segment] = [];
            }
            $node = &$node[$segment];
        }
        $node[$last] = $value;
    }
}
