<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\brand\BrandMotions;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\render\views\AssetView;

// The `sizes` of an <img> (docs/specs/PERFORMANCE.md §4): on each breakpoint's range, a bound of the width the image is
// drawn at, read from the preset values of its node and the nodes around it, from the component's root down, as the
// manifest nests them. Every bound is an upper bound, and a range it cannot bound is 100vw, the value every image had
// before. A srcset image takes its natural width from `sizes`, so a bound must also leave the layout as 100vw left it:
// where a node's width follows its content, the image's bound gives that content at least the node's width (an image
// with no width of its own never does), and a range where it might not stays 100vw.
//
// A bound narrows only through what the presets state:
// - a width, a size or a flex basis, in px or rem or as a fraction of the space it sits in; a max width, the Brand's
//   content width included when the Brand gives it in px or rem; grid columns and a column span; a padding;
// - a block in the flow fills its parent, a flex item stretches across a column, a grid item across its area unless
//   it has an aspect ratio: normal alignment puts it at the start, as it does an image;
// - a box its column or its area does not stretch (its auto margins, its alignment) is as wide as its content, at most
//   that slot, nothing in it being wider: its images' bounds give its content that width again, so it stays as wide as
//   100vw left it, unless a fraction narrows them (a width or a flex basis below it), which leaves them unread; an
//   image or a box with an aspect ratio may be wider, its width following its file or its height;
// - an absolute node is measured against its containing block: the widest of the nodes up to the first positioned one,
//   or the viewport;
// - an image that covers its box is drawn as wide as its height times its file's ratio when that is wider: its height
//   in px or rem, in vh (a range of its own below the matching aspect ratio), from its aspect ratio, from its absolute
//   box, or, unknown, the viewport's height and never less than 100vw, the value every image had, since such a box may
//   be taller than the viewport;
// - a box's height is held within its min and max heights as CSS clamps it: a max height caps it, a stretched or
//   unknown one too, and a min height raises it, a min height that cannot be weighed against it leaving it unknown;
// - a flex item of a column with a height of its own keeps a natural width of at least that height times its ratio, so
//   the flex layout never squeezes it below that height (Area's hero image);
// - a background layer's image fits its box as its holder's background (NodeClasses::bgLayer()): covering it, or
//   contained;
// - a scale (a hover zoom) widens what is drawn, as does a parallax motion played With the scroll, which draws its
//   picture larger to hide its travel (BrandMotions::PARALLAX).
// The component's root is taken to sit in a column that stretches it, as the Section's modules do. Free classes, a
// style reference or a style that no longer compiles leave every range at 100vw; any other node sized by its content
// (an item of a row, an inline block), a state that changes a width, or anything else these rules do not read leaves
// the ranges it applies to at 100vw, unless the image's own width is a fixed length, which no node around it changes.
// On such a range an image that covers its box still takes its box's height times its file's ratio where that is
// wider, its height read up its containing blocks with no box wider than the viewport, else the viewport's (unread());
// an image that contains its picture in a height of its own takes that height times its file's ratio, the widest it
// draws, and the natural width that keeps a box sized by its content as wide as the picture in Safari 18 (contained()).
/** @internal */
final class SlotWidths
{
    // An image is delivered up to this many pixels for each pixel of its slot: a 2x screen's.
    public const DENSITY = 2;

    // The narrowest viewport a bound is compared on, the width WCAG's reflow asks a page to work at (1.4.10): below it a
    // slot less its padding nears 0 px, where no image is drawn.
    private const NARROWEST = 320;

    // The tags a browser draws as a block, which fills the width it is given; any other tag but INLINE_TAGS draws as an
    // inline block, as wide as its content.
    private const BLOCK_TAGS = ['address', 'article', 'aside', 'blockquote', 'dd', 'details', 'div', 'dl', 'dt', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup', 'li', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'summary', 'ul'];

    // The tags a browser draws inline: in the flow, an image inside one is laid out in the block around it.
    private const INLINE_TAGS = ['a', 'abbr', 'b', 'cite', 'code', 'em', 'i', 'label', 'mark', 'picture', 'q', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u'];

    // containerDisplay's classes as [how the node is sized in the flow: block | fit | inline, how it lays out its children].
    private const DISPLAYS = [
        'block' => ['block', 'flow'], 'flow-root' => ['block', 'flow'], 'list-item' => ['block', 'flow'], 'flex' => ['block', 'flex'],
        'grid' => ['block', 'grid'], 'inline' => ['inline', 'flow'], 'inline-block' => ['fit', 'flow'], 'inline-flex' => ['fit', 'flex'],
        'inline-grid' => ['fit', 'grid'],
    ];

    // The context of a node below one that could not be read: only a width of its own that no node changes reads.
    private const UNREAD = ['inner' => null, 'content' => null, 'height' => null, 'fit' => false];

    // Tailwind's container widths (max-w-*), in rem.
    private const CONTAINERS = ['xs' => 20, 'sm' => 24, 'md' => 28, 'lg' => 32, 'xl' => 36, '2xl' => 42, '3xl' => 48, '4xl' => 56, '5xl' => 64, '6xl' => 72, '7xl' => 80];

    // The width and height groups: a node sets one of each, or none.
    private const WIDTHS = ['imageWidth' => 'w', 'size' => 'size', 'buttonWidth' => 'w'];
    private const HEIGHTS = ['imageHeight' => 'h', 'size' => 'size'];

    /** @var list<array{key: string, from: float, to: float}> each breakpoint's range, in px at the default root */
    private array $ranges = [];

    /** @var array<string, int> breakpoint key => its range */
    private array $order = [];

    private ?array $model = null;

    // Pre:  $brand() returns the Brand model (BrandModel's shape: 'layout', 'spacing' and 'motions' are read), asked
    //       once, when a value reads a Brand variable or a node plays a Brand motion With the scroll
    // Post: the ranges are the registry's breakpoints, each from its min width to the next one's
    public function __construct(private readonly Registry $registry, private readonly \Closure $brand)
    {
        $widths = $registry->display()['breakpoints'] ?? [];
        foreach ($registry->breakpoints() as $i => $breakpoint) {
            $this->order[$breakpoint['key']] = $i;
            $this->ranges[] = ['key' => $breakpoint['key'], 'from' => (float) ($widths[$breakpoint['key']]['minWidth'] ?? 0), 'to' => INF];
            if ($i > 0) {
                $this->ranges[$i - 1]['to'] = $this->ranges[$i]['from'];
            }
        }
    }

    // Pre:  $id is a node of $classes' variant that $classes' template writes, nested as its manifest nests it; $dims
    //       whether the <img> carries the asset's width and height
    // Post: returns ['sizes' => the <img>'s sizes, widest range first, 100vw where a range has no bound, 'widest' => the
    //       widest slot of every range in px, null when a range has none or grows with the viewport, 'cover' => its
    //       file's width over its height, rounded to 4 places, where on some range it covers a box whose height is read
    //       as a share of the viewport's (a height in vh, a fixed box, or one whose height nothing states), else null]
    public function of(NodeClasses $classes, string $id, AssetView $asset, bool $dims): array
    {
        $nodes = [];
        foreach (array_reverse([$id, ...$classes->ancestors($id)]) as $node) {
            $settings = $classes->settingsOf($node);
            if ($settings === null || ($settings['ref'] ?? null) !== null || trim((string) ($settings['extra'] ?? '')) !== '') {
                return ['sizes' => '100vw', 'widest' => null, 'cover' => null];
            }
            $nodes[] = ['tag' => (string) $classes->tag($node), 'style' => is_array($settings['style'] ?? null) ? $settings['style'] : []];
        }
        // A background layer's image fits as its holder's background would, whatever the layer's own fit.
        $holder = $classes->ancestors($id)[0] ?? null;
        $layer = $holder === null ? null : $classes->bgLayer($holder);
        if ($layer !== null && $layer['id'] === $id) {
            $nodes[count($nodes) - 1]['style'] = $layer['style'] + $nodes[count($nodes) - 1]['style'];
        }
        $ratio = $asset->width !== null && $asset->height !== null ? $asset->width / $asset->height : null;
        $bounds = [];
        $unread = false;
        foreach (array_keys($this->ranges) as $range) {
            try {
                $bounds[] = $this->bound($nodes, $range, $ratio, $dims);
            } catch (\UnexpectedValueException) {
                $bounds[] = $this->unread(array_column($nodes, 'style'), $range, $ratio);
                $unread = true;
            }
        }

        // A box whose height is the viewport's share bounds its drawing only while the box is no taller than that: a
        // Section of long text over a photo is taller on a phone. Its ratio lets the runtime raise `sizes` from the box
        // once it is laid out (resources/runtime/HOOKS.md §24).
        $cover = $ratio !== null && array_filter($bounds, static fn (array $bound): bool => $bound[1] > 0) !== [] ? round($ratio, 4) : null;

        return ['sizes' => $this->sizes($bounds), 'widest' => $unread ? null : $this->widest($bounds), 'cover' => $cover];
    }

    // Pre:  $nodes are the image's node and the nodes around it, the root first, each ['tag', 'style']
    // Post: returns the bound at $range as [w, vh]: the image is drawn at most max(w, vh·1vh) wide; throws
    //       UnexpectedValueException when there is none
    private function bound(array $nodes, int $range, ?float $ratio, bool $dims): array
    {
        $ctx = ['inner' => 'flex', 'direction' => 'column', 'wrap' => false, 'align' => [], 'justify' => [], 'cols' => null, 'flow' => null, 'gap' => new SlotLength(), 'content' => new SlotLength(vw: 100), 'height' => null, 'fit' => false];
        $boxes = [];
        $scale = 1.0;
        $image = array_pop($nodes);
        foreach ($nodes as $node) {
            $scale *= $this->scale($node['style']);
            try {
                [$box, $ctx] = $this->box($node, $ctx, $boxes, $range);
                if ($box !== null) {
                    $boxes[] = $box;
                }
            } catch (\UnexpectedValueException) {
                // Below a node it cannot read, only a node of a fixed width, which nothing around it changes, is read again.
                [$ctx, $boxes] = [self::UNREAD, []];
            }
        }
        [$w, $vh] = $this->image($image['style'], $ctx, $boxes, $range, $ratio, $dims);
        $scale *= $this->scale($image['style']);

        return [$w->times($scale), $vh * $scale];
    }

    // Pre:  $node is a node above the image, $ctx its parent's context, $boxes the boxes above it, outermost first
    // Post: returns [its box ['width', 'height', 'positioned'], or null for an inline node the flow sees through, the
    //       context of its children]
    private function box(array $node, array $ctx, array $boxes, int $range): array
    {
        $style = $node['style'];
        [$outer, $inner] = $this->display($node, $range);
        $position = $this->one($style, 'position', $range) ?? 'static';
        if (in_array($ctx['inner'], ['flow', null], true) && $outer === 'inline' && !in_array($position, ['absolute', 'fixed'], true)) {
            // An inline node takes no width of its own: the flow sees through it, and an unread parent could be the flow.
            return $position === 'static' && $ctx['inner'] === 'flow' ? [null, $ctx] : self::unknown();
        }
        [$width, $height, $fit] = $this->measure($style, $ctx, $boxes, $range, $outer, $position);
        $content = $width->minus($this->padding($style, $range));
        $child = ['inner' => $inner, 'direction' => 'row', 'wrap' => false, 'align' => [], 'justify' => [], 'cols' => null, 'flow' => null, 'gap' => new SlotLength(), 'content' => $content, 'height' => $height, 'fit' => $fit];
        if ($inner !== 'flow') {
            $place = $this->candidates($style, 'placeItems', $range);
            $child['align'] = [...$this->candidates($style, 'alignItems', $range), ...$place];
            $child['justify'] = [...$this->candidates($style, 'justifyItems', $range), ...$place];
            $child['direction'] = $this->one($style, 'flexDirection', $range) === 'flex-col' ? 'column' : 'row';
            $child['wrap'] = $this->one($style, 'flexWrap', $range) === 'flex-wrap';
            $cols = $this->one($style, 'gridCols', $range);
            $child['cols'] = $cols === null ? null : (int) substr($cols, strlen('grid-cols-'));
            $child['flow'] = $this->one($style, 'gridFlow', $range);
            $gap = $this->one($style, 'gapX', $range) ?? $this->one($style, 'gap', $range);
            $child['gap'] = $gap === null ? new SlotLength() : $this->positive($gap, str_starts_with($gap, 'gap-x-') ? 'gap-x' : 'gap');
        }

        return [['width' => $width, 'height' => $height, 'positioned' => $position !== 'static'], $child];
    }

    // Pre:  $styles are the styles of the image's nodes, the root first, the image last, on a range where its slot could
    //       not be read
    // Post: returns its bound [w, vh] at $range: 100vw, the value every image had; for an image that covers its box at
    //       least that box's height (height(), else the viewport's) times its file's ratio (atLeast()); for one that
    //       contains its picture in a height of its own, that picture's width (contained()); 100vw alone where neither
    //       can be bounded
    private function unread(array $styles, int $range, ?float $ratio): array
    {
        $bound = [new SlotLength(vw: 100), 0.0];
        try {
            $image = count($styles) - 1;
            $fit = $this->one($styles[$image], 'objectFit', $range);
            if ($fit === 'object-contain') {
                return $this->contained($styles, $range, $ratio) ?? $bound;
            }
            if ($fit !== 'object-cover') {
                return $bound;
            }

            return $this->atLeast($bound, $this->height($styles, $image, $range) ?? new SlotLength(vh: 100), $ratio, $range);
        } catch (\UnexpectedValueException) {
            return $bound;
        }
    }

    // Pre:  $styles as unread()'s, the image's fit contain at $range; $ratio its file's width over its height
    // Post: returns [its height × $ratio × every scale around it, 0.0] where its height is a length of its own in px or
    //       rem, within its min and max heights: a contained picture is never drawn wider, whatever its box. As its
    //       natural width it also keeps a box sized by its content as wide as the picture, as Chromium lays it out from
    //       the height, where Safari 18 sizes that box by the natural width 100vw gives (the box grows to the window's
    //       width). Null when its height or ratio is unknown
    private function contained(array $styles, int $range, ?float $ratio): ?array
    {
        $style = $styles[count($styles) - 1];
        $height = $this->length($this->dimension($style, self::HEIGHTS, $range), null);
        $height = $height === null ? null : $this->clamped($style, $height, null, $range);
        if ($ratio === null || $height === null || $height->vw != 0 || $height->vh != 0) {
            return null;
        }
        $scale = array_product(array_map(fn (array $node): float => $this->scale($node), $styles));

        return [$height->times($ratio * $scale), 0.0];
    }

    // Pre:  $styles as unread()'s; $i a node's index in them
    // Post: returns a bound of the node's height at $range with no box wider than the viewport, as an unread range
    //       leaves 100vw: a length of its own, a fraction of its containing block's (its parent's, or for an absolute
    //       node the first positioned node above it, else the viewport's), its containing block's between its top and
    //       bottom insets, or its width over its aspect ratio; null when none of these states it
    private function height(array $styles, int $i, int $range): ?SlotLength
    {
        $style = $styles[$i];
        $position = $this->one($style, 'position', $range) ?? 'static';
        $h = $this->dimension($style, self::HEIGHTS, $range);
        $autoH = $h === null || $h === ['word', 'auto'];
        $block = function () use ($styles, $i, $position, $range): ?SlotLength {
            if ($position === 'fixed') {
                return new SlotLength(vh: 100);
            }
            for ($j = $i - 1; $j >= 0; $j--) {
                if ($position !== 'absolute' || ($this->one($styles[$j], 'position', $range) ?? 'static') !== 'static') {
                    return $this->height($styles, $j, $range);
                }
            }

            return $position === 'absolute' ? new SlotLength(vh: 100) : null;
        };
        $aspect = $this->aspect($style, $range);
        $height = match (true) {
            ($h[0] ?? null) === 'len' => $this->length($h, null),
            ($h[0] ?? null) === 'part' => $block()?->times($h[1]),
            $autoH && in_array($position, ['absolute', 'fixed'], true) && $this->insets($style, $range)[1] => $block(),
            $autoH && $aspect !== null => new SlotLength(vw: 100 / $aspect),
            default => null,
        };
        if ($this->one($style, 'maxHeight', $range) === null && $this->one($style, 'minHeight', $range) === null) {
            return $height;
        }
        try {
            return $this->clamped($style, $height, $block(), $range);
        } catch (\UnexpectedValueException) {
            return null;
        }
    }

    // Pre:  $style is the image's style, $ctx its parent's context
    // Post: returns its bound [w, vh] at $range (before any scale)
    private function image(array $style, array $ctx, array $boxes, int $range, ?float $ratio, bool $dims): array
    {
        $fit = $this->one($style, 'objectFit', $range);
        if ($fit === 'object-none') {
            self::unknown();
        }
        $position = $this->one($style, 'position', $range) ?? 'static';
        [$width, $height] = $this->measure($style, $ctx, $boxes, $range, 'image', $position, $ratio, $dims);
        $bound = [$width, 0.0];
        if ($fit === 'object-cover') {
            $bound = $this->atLeast($bound, $height ?? new SlotLength(vh: 100), $ratio, $range);
            if ($height === null) {
                // A box of unknown height may be taller than the viewport: never less than the value every image had.
                $bound[0] = $this->max($bound[0], new SlotLength(vw: 100), $range);
            }
        }
        $declared = $this->dimension($style, self::HEIGHTS, $range);
        if ($ctx['inner'] === 'flex' && $ctx['direction'] === 'column' && $declared !== null && $declared !== ['word', 'auto'] && $position !== 'absolute' && $position !== 'fixed') {
            $aspect = $this->aspect($style, $range);
            $bound = $this->atLeast($bound, $height ?? self::unknown(), $ratio === null ? null : max($ratio, $aspect ?? 0), $range);
        }

        return $bound;
    }

    // Pre:  $bound is [w, vh]; $height a box's height; $ratio the file's width over its height (null when unknown)
    // Post: returns $bound raised to $height × $ratio; throws when that cannot be bounded
    private function atLeast(array $bound, SlotLength $height, ?float $ratio, int $range): array
    {
        if ($ratio === null) {
            self::unknown();
        }
        if ($height->vh == 0) {
            return [$this->max($bound[0], $height->times($ratio), $range), $bound[1]];
        }
        if ($height->vw != 0 || $height->px != 0 || $height->rem != 0) {
            self::unknown();
        }

        return [$bound[0], max($bound[1], $height->vh * $ratio)];
    }

    // Pre:  $style is a node's style in its parent's context $ctx ('inner' null: unknown, so only a fixed width reads);
    //       $outer how a node is sized in the flow, 'image' for the <img> (a replaced element, $ratio its file's width
    //       over its height, $dims whether it carries width and height attributes)
    // Post: returns [its border-box width, its height or null when its content or the page sets it, whether its width
    //       follows its content's: it or a box around it is sized to its content, and no length of its own sets it] at
    //       $range; throws when the width could follow its content where no bound would hold it
    private function measure(array $style, array $ctx, array $boxes, int $range, string $outer, string $position, ?float $ratio = null, bool $dims = false): array
    {
        $image = $outer === 'image';
        $w = $this->dimension($style, self::WIDTHS, $range);
        $h = $this->dimension($style, self::HEIGHTS, $range);
        $autoW = $w === null || $w === ['word', 'auto'];
        $autoH = $h === null || $h === ['word', 'auto'];
        $aspect = $this->aspect($style, $range);
        $natural = $image ? ($aspect ?? $ratio) : null;
        foreach ($this->candidates($style, 'minWidth', $range) as $class) {
            if (!in_array($class, ['min-w-0', 'min-w-auto'], true)) {
                self::unknown();
            }
        }
        $absolute = in_array($position, ['absolute', 'fixed'], true);
        if ($absolute && $ctx['inner'] !== null) {
            ['width' => $basis, 'height' => $against] = $this->containing($boxes, $position === 'fixed', $range);
            [$x, $y] = $this->insets($style, $range);
            [$auto, $stretched] = [!$image && $x ? 'fill' : null, false];
            $height = !$image && $y && $autoH ? $against : $this->length($h, $against);
        } else {
            [$basis, $auto, $stretched] = $absolute ? [null, null, true] : $this->slot($style, $ctx, $range, $outer);
            $against = $ctx['height'];
            $height = $stretched && $autoH ? null : $this->length($h, $against);
        }
        if ($height !== null) {
            $height = $this->clamped($style, $height, $against, $range);
        }
        if ($aspect !== null && !$autoH && $autoW && !$image) {
            // A width its aspect ratio takes from its height.
            self::unknown();
        }
        $flexBasis = $this->one($style, 'flexBasis', $range);
        $fraction = static fn (?array $size): bool => ($size[0] ?? null) === 'part' && $size[1] < 1;
        if ($ctx['fit'] && !$absolute && ($fraction($w) || ($flexBasis !== null && $fraction($this->size($flexBasis, 'basis', 'w'))))) {
            // A fraction of a width its content gives: bounded, its images would give that content less than the box.
            self::unknown();
        }
        $own = function () use ($w, $autoW, $image, $dims, $basis, $height, $natural, $auto): SlotLength {
            return match (true) {
                $w !== null && $w[0] !== 'word' => $this->length($w, $basis) ?? self::unknown(),
                // Its width attribute, held to its slot by Tailwind's max-width: 100%.
                $image && $w === null && $dims && $basis !== null => $basis,
                $image && $height !== null && $height->vh == 0 && $natural !== null && ($autoW || in_array($w[1], ['fit', 'min', 'max'], true)) => $height->times($natural),
                $autoW && $auto !== null && $basis !== null => $basis,
                default => self::unknown(),
            };
        };
        if ($ctx['inner'] === null && ($this->one($style, 'flexGrow', $range) !== null || $flexBasis !== null)) {
            self::unknown();
        }
        $width = $ctx['inner'] === 'flex' && $ctx['direction'] === 'row' && !$absolute ? $this->flexItem($style, $own, $ctx['content'], $range) : $own();
        $cap = $this->maxWidth($style, $range) ?? ($image ? ['part', 1.0] : null);
        if ($cap !== null && $cap[0] === 'len') {
            $width = $this->min($width, $cap[1], $range);
        } elseif ($cap !== null && $basis !== null) {
            $width = $this->min($width, $basis->times($cap[1]), $range);
        }
        if ($height === null && $autoH && !$stretched) {
            $height = $aspect !== null ? $width->times(1 / $aspect) : ($natural !== null ? $width->times(1 / $natural) : null);
        }

        $fit = !$absolute && ($w[0] ?? null) !== 'len' && ($ctx['fit'] || ($autoW && $auto === 'fit'));

        return [$width, $this->clamped($style, $height, $against, $range), $fit];
    }

    // Pre:  $height is a node's height at $range as its height, its slot or its aspect ratio give it, null where its
    //       content or the page sets it; $against the height its percentages are of (null when unknown)
    // Post: returns that height within the node's max and min heights, as CSS clamps it, the min height winning: a max
    //       height caps any height, an unknown one too; a min height raises a known one. Throws when the min height
    //       cannot be weighed against the height (a length beside a vh, its content's, a percentage of an unknown
    //       height), since no length bounds the larger of the two
    private function clamped(array $style, ?SlotLength $height, ?SlotLength $against, int $range): ?SlotLength
    {
        $max = $this->one($style, 'maxHeight', $range);
        $cap = $max === null ? null : $this->length($this->size($max, 'max-h', 'h'), $against);
        if ($cap !== null) {
            $height = $height === null ? $cap : $this->lower($height, $cap, $range);
        }
        $min = $this->one($style, 'minHeight', $range);
        $floor = $min === null ? ['word', 'auto'] : $this->size($min, 'min-h', 'h');
        if ($height === null || $floor === ['word', 'auto']) {
            return $height;
        }

        return $this->maxHeight($height, $this->length($floor, $against) ?? self::unknown(), $range) ?? self::unknown();
    }

    // Pre:  none
    // Post: returns the smaller of a height and its cap at $range where both are lengths or both in vh alone; the height
    //       where they cannot be weighed, since a cap only lowers it
    private function lower(SlotLength $height, SlotLength $cap, int $range): SlotLength
    {
        return match (true) {
            $height->vh == 0 && $cap->vh == 0 => $this->min($height, $cap, $range),
            $height == new SlotLength(vh: $height->vh) && $cap == new SlotLength(vh: $cap->vh) => new SlotLength(vh: min($height->vh, $cap->vh)),
            default => $height,
        };
    }

    // Pre:  $style is an in-flow node's style in its parent's context $ctx, $outer as measure()'s
    // Post: returns [the width its percentages and an auto width read (null in an unknown context), how an auto width
    //       takes it: 'fill', 'fit' (as wide as its content, at most that width) or null (unknown), whether its height
    //       may be set by something else: stretched across a row, grown along a column, or in an unknown context];
    //       throws for a flex column that wraps, whose columns are as wide as their content
    private function slot(array $style, array $ctx, int $range, string $outer): array
    {
        $image = $outer === 'image';
        $self = [...$this->candidates($style, 'alignSelf', $range), ...$this->candidates($style, 'placeSelf', $range)];
        $margins = $this->margins($style, $range);
        $free = !$margins['auto'] && !$margins['negative'];
        // Neither an image, whose width follows its file, nor a box whose aspect ratio may carry its height into it.
        $plain = !$image && $this->aspect($style, $range) === null;
        $auto = static fn (bool $fills): ?string => $fills ? 'fill' : ($plain && !$margins['negative'] ? 'fit' : null);

        return match ($ctx['inner']) {
            'flow' => [$ctx['content'], $outer === 'block' && !$margins['negative'] ? 'fill' : null, false],
            'flex' => match (true) {
                $ctx['direction'] === 'row' => [$ctx['content'], null, self::stretches($self, $ctx['align'], true)],
                $ctx['wrap'] => self::unknown(),
                default => [$ctx['content'], $auto(self::stretches($self, $ctx['align'], true) && $free), !in_array($this->one($style, 'flexGrow', $range) ?? 'flex-initial', ['flex-initial', 'flex-none'], true)],
            },
            'grid' => [
                $this->area($style, $ctx, $range),
                $auto(self::stretches([...$this->candidates($style, 'justifySelf', $range), ...$this->candidates($style, 'placeSelf', $range)], $ctx['justify'], $plain) && $free),
                self::stretches($self, $ctx['align'], $plain),
            ],
            default => [null, null, true],
        };
    }

    // Pre:  $self are a grid or flex item's own alignment classes, $parent its container's; $normal whether the default
    //       alignment stretches it
    // Post: returns whether every alignment that may apply stretches it
    private static function stretches(array $self, array $parent, bool $normal): bool
    {
        $parentStretches = $parent === [] ? $normal : array_filter($parent, static fn (string $c): bool => !str_ends_with($c, '-stretch')) === [];
        foreach ($self as $class) {
            if (str_ends_with($class, '-auto') ? !$parentStretches : !str_ends_with($class, '-stretch')) {
                return false;
            }
        }

        return $self !== [] || $parentStretches;
    }

    // Pre:  $style is a grid item's, $ctx its grid's context
    // Post: returns the width of its area: its span of the grid's equal columns less the gaps it does not span, or the
    //       grid's width with one implicit column; throws where its columns are sized by their content
    private function area(array $style, array $ctx, int $range): SlotLength
    {
        if (in_array($ctx['flow'], ['grid-flow-col', 'grid-flow-col-dense'], true)) {
            self::unknown();
        }
        $span = $this->one($style, 'colSpan', $range) ?? 'col-auto';
        $start = $this->one($style, 'colStart', $range) ?? 'col-start-auto';
        $n = $ctx['cols'];
        $k = $span === 'col-auto' ? 1 : ($span === 'col-span-full' ? $n : (int) substr($span, strlen('col-span-')));
        $from = $start === 'col-start-auto' ? 1 : (int) substr($start, strlen('col-start-'));
        if ($n === null) {
            return $k === 1 && $from === 1 ? $ctx['content'] : self::unknown();
        }
        if ($k === null || $k > $n || $from + $k - 1 > $n) {
            self::unknown();
        }

        return $ctx['content']->times($k / $n)->minus($ctx['gap']->times(($n - $k) / $n));
    }

    // Pre:  $style is a flex row's item; $own() returns the width its own size gives; $row is the row's width
    // Post: returns its width: its flex basis, else its own width, and the row's when it grows; throws for a basis its
    //       content sets (a basis of 0 that does not grow)
    private function flexItem(array $style, \Closure $own, SlotLength $row, int $range): SlotLength
    {
        $grow = $this->one($style, 'flexGrow', $range);
        $basis = $this->one($style, 'flexBasis', $range);
        if ($grow !== null && $grow !== 'grow' && $basis !== null) {
            self::unknown();
        }
        $grows = in_array($grow, ['grow', 'flex-1', 'flex-auto'], true);
        $base = match (true) {
            $grow === 'flex-1' => new SlotLength(),
            $basis === null || $basis === 'basis-auto' => $own(),
            default => $this->length($this->size($basis, 'basis', 'w'), $row) ?? self::unknown(),
        };
        if ($grows) {
            return $this->max($base, $row, $range);
        }

        return $base->vw == 0 && $base->at(0) <= 0 ? self::unknown() : $base;
    }

    // Pre:  $boxes are the boxes above an absolute node, outermost first; $fixed whether it is fixed
    // Post: returns the widest ['width', 'height'] its containing block can be: of the boxes up to the first positioned
    //       one, or of all of them and the viewport
    private function containing(array $boxes, bool $fixed, int $range): array
    {
        $candidates = [];
        foreach (array_reverse($boxes) as $box) {
            $candidates[] = $box;
            if (!$fixed && $box['positioned']) {
                break;
            }
        }
        if ($fixed || $candidates === [] || !$candidates[array_key_last($candidates)]['positioned']) {
            $candidates[] = ['width' => new SlotLength(vw: 100), 'height' => new SlotLength(vh: 100)];
        }
        $width = $candidates[0]['width'];
        $height = $candidates[0]['height'];
        foreach (array_slice($candidates, 1) as $box) {
            $width = $this->max($width, $box['width'], $range);
            $height = $height === null || $box['height'] === null ? null : $this->maxHeight($height, $box['height'], $range);
        }

        return ['width' => $width, 'height' => $height];
    }

    // Pre:  none
    // Post: returns the larger of two heights at $range: a length, or vh alone; null when one is in vh and the other not
    private function maxHeight(SlotLength $a, SlotLength $b, int $range): ?SlotLength
    {
        if ($a->vh == 0 && $b->vh == 0) {
            return $this->max($a, $b, $range);
        }

        return $a == new SlotLength(vh: $a->vh) && $b == new SlotLength(vh: $b->vh) ? new SlotLength(vh: max($a->vh, $b->vh)) : null;
    }

    // Pre:  $a and $b have no vh part
    // Post: returns a length at least $a and $b across $range: the one larger at both ends; where they cross, the line
    //       between the larger values at the range's ends (the larger of two lines is convex, so that line lies above
    //       it), or on the last range, which has no end, the steeper one raised to meet the other at its start
    private function max(SlotLength $a, SlotLength $b, int $range): SlotLength
    {
        $from = max($this->ranges[$range]['from'], self::NARROWEST);
        $to = $this->ranges[$range]['to'];
        $start = $a->at($from) - $b->at($from);
        $end = is_finite($to) ? $a->at($to) - $b->at($to) : ($a->vw - $b->vw ?: $start);
        if ($start >= 0 && $end >= 0) {
            return $a;
        }
        if ($start <= 0 && $end <= 0) {
            return $b;
        }
        if (is_finite($to)) {
            [$low, $high] = [max($a->at($from), $b->at($from)), max($a->at($to), $b->at($to))];
            $slope = ($high - $low) / ($to - $from);

            return new SlotLength(vw: $slope * 100, px: $low - $slope * $from);
        }
        [$steep, $flat] = $a->vw > $b->vw ? [$a, $b] : [$b, $a];

        return $steep->plus(new SlotLength(px: $flat->at($from) - $steep->at($from)));
    }

    // Pre:  none
    // Post: returns whichever of $a and $b is smaller at the end of $range (both bound their minimum)
    private function min(SlotLength $a, SlotLength $b, int $range): SlotLength
    {
        $to = $this->ranges[$range]['to'];
        $end = is_finite($to) ? $a->at($to) - $b->at($to) : ($a->vw - $b->vw ?: $a->at(0) - $b->at(0));

        return $end <= 0 ? $a : $b;
    }

    // Pre:  $node is ['tag', 'style']
    // Post: returns [how it is sized in the flow, how it lays out its children] at $range: its display's, else its
    //       tag's; a display that hides it is left out, since nothing in it is drawn
    private function display(array $node, int $range): array
    {
        $classes = array_values(array_diff($this->candidates($node['style'], 'containerDisplay', $range), ['hidden']));
        if (count($classes) > 1) {
            self::unknown();
        }
        if ($classes !== []) {
            return self::DISPLAYS[$classes[0]] ?? self::unknown();
        }

        return in_array($node['tag'], self::BLOCK_TAGS, true) ? ['block', 'flow'] : (in_array($node['tag'], self::INLINE_TAGS, true) ? ['inline', 'flow'] : ['fit', 'flow']);
    }

    // Pre:  $groups maps the groups of one dimension to their class prefix
    // Post: returns the one size those groups give at $range (size()), or null when none is set; throws when several
    //       may apply
    private function dimension(array $style, array $groups, int $range): ?array
    {
        $found = [];
        foreach ($groups as $group => $prefix) {
            foreach ($this->candidates($style, $group, $range) as $class) {
                $found[] = $this->size($class, $prefix, $prefix === 'h' ? 'h' : ($prefix === 'size' ? 'size' : 'w'));
            }
        }
        if (count($found) > 1) {
            self::unknown();
        }

        return $found[0] ?? null;
    }

    // Pre:  $size is a size() or null; $against the length its fraction is of (null when unknown)
    // Post: returns its length, or null for none, a keyword or a fraction of an unknown length
    private function length(?array $size, ?SlotLength $against): ?SlotLength
    {
        return match ($size[0] ?? null) {
            'len' => $size[1]->at(0) < 0 && $size[1]->vw == 0 && $size[1]->vh == 0 ? self::unknown() : $size[1],
            'part' => $against?->times($size[1]),
            default => null,
        };
    }

    // Pre:  $class is one class of a group whose classes start with $prefix-; $axis 'w', 'h' or 'size' (a screen is the
    //       viewport's width, its height, or unknown for both)
    // Post: returns ['len', SlotLength] for a length, ['part', fraction] for a percentage, or ['word', keyword]
    private function size(string $class, string $prefix, string $axis): array
    {
        $negative = str_starts_with($class, '-');
        $value = substr($negative ? substr($class, 1) : $class, strlen($prefix) + 1);
        $size = match (true) {
            $value === 'full' => ['part', 1.0],
            $value === 'px' => ['len', new SlotLength(px: 1)],
            in_array($value, ['screen', 'dvw', 'svw', 'lvw', 'dvh', 'svh', 'lvh'], true) => match (true) {
                $axis === 'w' && !str_ends_with($value, 'h') => ['len', new SlotLength(vw: 100)],
                $axis === 'h' && !str_ends_with($value, 'w') => ['len', new SlotLength(vh: 100)],
                default => ['word', $value],
            },
            preg_match('/^\d+(?:\.\d+)?$/D', $value) === 1 => ['len', new SlotLength(rem: (float) $value / 4)],
            preg_match('/^(\d+)\/(\d+)$/D', $value, $m) === 1 => ['part', (int) $m[1] / max(1, (int) $m[2])],
            preg_match('/^\[(.+)\]$/D', $value, $m) === 1 => $this->arbitrary($m[1]),
            default => ['word', $value],
        };

        return $negative && $size[0] !== 'word' ? [$size[0], $size[0] === 'len' ? $size[1]->times(-1) : -$size[1]] : $size;
    }

    // Pre:  $value is the inside of an arbitrary value's brackets
    // Post: returns it as size() does: a number in px, rem, a viewport unit or %, a Brand variable (brand()), else a word
    private function arbitrary(string $value): array
    {
        if (preg_match('/^(-?\d*\.?\d+)(px|rem|vw|dvw|svw|lvw|vh|dvh|svh|lvh|%)$/D', $value, $m) === 1) {
            $n = (float) $m[1];

            return match ($m[2]) {
                'px' => ['len', new SlotLength(px: $n)],
                'rem' => ['len', new SlotLength(rem: $n)],
                '%' => ['part', $n / 100],
                default => ['len', str_ends_with($m[2], 'w') ? new SlotLength(vw: $n) : new SlotLength(vh: $n)],
            };
        }
        if (preg_match('/^var\(--fl-(section-px|section-max|section-py|spacing-[a-z0-9-]+)\)$/D', $value, $m) === 1) {
            return $this->brand($m[1]);
        }

        return ['word', 'unknown'];
    }

    // Pre:  $name is a Brand layout variable (section-px, section-max, section-py) or a spacing token's (spacing-<slug>)
    // Post: returns its Brand value as size() does: a length in px or rem, ['word', 'none'] when the Brand leaves it
    //       empty (the variable is then not written), ['word', 'unknown'] for any other unit
    private function brand(string $name): array
    {
        $model = $this->model ??= ($this->brand)();
        $layout = ['section-px' => 'sectionPx', 'section-max' => 'sectionMax', 'section-py' => 'sectionPy'];
        if (isset($layout[$name])) {
            $value = (string) ($model['layout'][$layout[$name]] ?? '');
        } else {
            $tokens = array_column(is_array($model['spacing'] ?? null) ? $model['spacing'] : [], 'value', 'slug');
            $value = (string) ($tokens[substr($name, strlen('spacing-'))] ?? '');
        }

        return match (true) {
            $value === '' => ['word', 'none'],
            $value === '0' => ['len', new SlotLength()],
            preg_match('/^(\d*\.?\d+)(px|rem)$/D', $value, $m) === 1 => ['len', $m[2] === 'px' ? new SlotLength(px: (float) $m[1]) : new SlotLength(rem: (float) $m[1])],
            default => ['word', 'unknown'],
        };
    }

    // Pre:  $class is a gap or padding class with $prefix
    // Post: returns its length, 0 for a value in another unit (leaving it out only widens the bound)
    private function positive(string $class, string $prefix): SlotLength
    {
        $size = $this->size($class, $prefix, 'w');

        return $size[0] === 'len' && $size[1]->vw == 0 && $size[1]->vh == 0 && $size[1]->at(0) > 0 ? $size[1] : new SlotLength();
    }

    // Pre:  none
    // Post: returns the horizontal padding of a node at $range: each side's most specific group, when one value applies
    private function padding(array $style, int $range): SlotLength
    {
        $total = new SlotLength();
        foreach (['paddingLeft' => 'pl', 'paddingRight' => 'pr'] as $side => $prefix) {
            foreach ([$side => $prefix, 'paddingX' => 'px', 'paddingAll' => 'p'] as $group => $groupPrefix) {
                $classes = $this->candidates($style, $group, $range);
                if ($classes !== []) {
                    $total = count($classes) === 1 ? $total->plus($this->positive($classes[0], $groupPrefix)) : $total;
                    break;
                }
            }
        }

        return $total;
    }

    // Pre:  none
    // Post: returns ['negative' => whether a horizontal margin may be negative, 'auto' => whether one may be auto] at
    //       $range
    private function margins(array $style, int $range): array
    {
        $classes = [];
        foreach (['marginAll', 'marginX', 'marginLeft', 'marginRight', 'centerX'] as $group) {
            array_push($classes, ...$this->candidates($style, $group, $range));
        }

        return [
            'negative' => array_filter($classes, static fn (string $c): bool => str_starts_with($c, '-') || str_contains($c, '[-')) !== [],
            'auto' => array_filter($classes, static fn (string $c): bool => str_ends_with($c, '-auto')) !== [],
        ];
    }

    // Pre:  none
    // Post: returns the node's max width at $range: ['len', SlotLength] or ['part', fraction]; null when none caps it
    //       (none set, none, or a cap in a unit this does not read); throws for a cap its content sets
    private function maxWidth(array $style, int $range): ?array
    {
        $class = $this->one($style, 'maxWidth', $range);
        if ($class === null || $class === 'max-w-none') {
            return null;
        }
        $key = substr($class, strlen('max-w-'));
        if (isset(self::CONTAINERS[$key])) {
            return ['len', new SlotLength(rem: self::CONTAINERS[$key])];
        }
        if (in_array($key, ['min', 'max', 'fit'], true)) {
            self::unknown();
        }
        $size = $this->size($class, 'max-w', 'w');

        return $size[0] === 'word' ? null : $size;
    }

    // Pre:  none
    // Post: returns the node's aspect ratio (width over height) at $range, or null for none
    private function aspect(array $style, int $range): ?float
    {
        $class = $this->one($style, 'aspectRatio', $range);
        if ($class === null || $class === 'aspect-auto') {
            return null;
        }
        if (preg_match('/^aspect-\[(\d+(?:\.\d+)?)\/(\d+(?:\.\d+)?)\]$/D', $class, $m) === 1 && (float) $m[2] > 0) {
            return (float) $m[1] / (float) $m[2];
        }

        return match ($class) {
            'aspect-square' => 1.0,
            'aspect-video' => 16 / 9,
            default => preg_match('/^aspect-\[(\d+(?:\.\d+)?)\]$/D', $class, $m) === 1 && (float) $m[1] > 0 ? (float) $m[1] : self::unknown(),
        };
    }

    // Pre:  none
    // Post: returns [whether both its left and right insets are set, whether both its top and bottom are] at $range;
    //       throws for a negative inset, which draws the node wider than its containing block
    private function insets(array $style, int $range): array
    {
        $set = [];
        foreach (['left' => 'insetX', 'right' => 'insetX', 'top' => 'insetY', 'bottom' => 'insetY'] as $side => $axis) {
            $class = $this->one($style, $side, $range) ?? $this->one($style, $axis, $range) ?? $this->one($style, 'insetAll', $range);
            if ($class !== null && (str_starts_with($class, '-') || str_contains($class, '[-'))) {
                self::unknown();
            }
            $set[$side] = $class !== null && !str_ends_with($class, '-auto');
        }

        return [$set['left'] && $set['right'], $set['top'] && $set['bottom']];
    }

    // Pre:  none
    // Post: returns the largest scale the node may take in any state or breakpoint, at least 1: its scale's (a hover
    //       zoom) times the largest its motion draws it at when it plays With the scroll (BrandMotions::parallaxScale())
    private function scale(array $style): float
    {
        $values = is_array($style['scale'] ?? null) ? $style['scale'] : (isset($style['scale']) ? [$style['scale']] : []);
        $scale = 1.0;
        foreach ($values as $value) {
            $class = $this->registry->classFor('scale', (string) $value) ?? self::unknown();
            // A step (scale-105) or an exact percentage (scale-[101.8%]).
            $scale = max($scale, (float) trim(substr($class, strlen('scale-')), '[%]') / 100);
        }
        if (($style['motionTrigger'] ?? null) !== 'scroll') {
            return $scale;
        }
        $parallax = 1.0;
        foreach (is_array($style['motion'] ?? null) ? $style['motion'] : [$style['motion'] ?? 'none'] as $slug) {
            $parallax = max($parallax, BrandMotions::parallaxScale($this->model ??= ($this->brand)(), (string) $slug) ?? 1.0);
        }

        return $scale * $parallax;
    }

    // Pre:  none
    // Post: returns the one class of $group that may apply at $range, null for none; throws when several may
    private function one(array $style, string $group, int $range): ?string
    {
        $classes = $this->candidates($style, $group, $range);

        return count($classes) > 1 ? self::unknown() : ($classes[0] ?? null);
    }

    // Pre:  none
    // Post: returns the distinct classes of $group that may apply at $range: its value at the widest breakpoint up to
    //       $range, and each state's value from a breakpoint up to it; throws for a value or key the registry does not
    //       know
    private function candidates(array $style, string $group, int $range): array
    {
        $entries = $style[$group] ?? null;
        if ($entries === null) {
            return [];
        }
        $plain = null;
        $at = -1;
        $states = [];
        foreach (is_array($entries) ? $entries : [Registry::BASE => $entries] as $key => $value) {
            $key = (string) $key;
            [$breakpoint, $state] = str_contains($key, ':') ? explode(':', $key, 2) : (isset($this->order[$key]) ? [$key, null] : [Registry::BASE, $key]);
            $from = $this->order[$breakpoint] ?? self::unknown();
            $class = $this->registry->classFor($group, is_bool($value) ? ($value ? 'true' : 'false') : (string) $value) ?? self::unknown();
            if ($from > $range) {
                continue;
            }
            if ($state !== null) {
                $states[] = $class;
            } elseif ($from > $at) {
                [$plain, $at] = [$class, $from];
            }
        }

        return array_values(array_unique(array_filter([$plain, ...$states], static fn (?string $c): bool => $c !== null)));
    }

    // Pre:  $bound is [w, vh]
    // Post: returns its `sizes` entries as [media condition beyond the range's, length], the last unconditioned: w alone;
    //       with vh, the vh value below the aspect ratio (or height) where it is the wider one, w's above
    private static function entries(array $bound): array
    {
        [$w, $vh] = $bound;
        if ($vh == 0) {
            return [['', $w->css()]];
        }
        $vh = ceil(round($vh * 100, 6)) / 100;
        $rest = $w->constant();
        $keep = $rest->at(0) > 0 ? $rest : new SlotLength();
        if ($w->vw > 0) {
            $vw = ceil(round($w->vw * 100, 6)) / 100;
            [$x, $y] = [(int) round($vh * 100), (int) round($vw * 100)];
            for ([$m, $n] = [$x, $y]; $n !== 0; [$m, $n] = [$n, $m % $n]);

            return [
                ['(max-aspect-ratio: ' . intdiv($x, $m) . '/' . intdiv($y, $m) . ')', (new SlotLength(vh: $vh))->plus($keep)->css()],
                ['', (new SlotLength(vw: $vw))->plus($keep)->css()],
            ];
        }
        if ($keep->at(0) <= 0) {
            return [['', (new SlotLength(vh: $vh))->css()]];
        }

        return [
            ['(max-height: ' . (int) floor($keep->at(0) * 100 / $vh) . 'px)', $keep->css()],
            ['', (new SlotLength(vh: $vh))->css()],
        ];
    }

    // Pre:  $bounds holds each range's bound
    // Post: returns the `sizes` attribute: each range's entries, widest range first, a range left out when it equals the
    //       one below it, and an entry left out before the last when it gives the last's length
    private function sizes(array $bounds): string
    {
        $entries = array_map(self::entries(...), $bounds);
        $parts = [];
        for ($range = count($entries) - 1; $range >= 0; $range--) {
            if ($range > 0 && $entries[$range] === $entries[$range - 1]) {
                continue;
            }
            $from = $range === 0 ? '' : '(min-width: ' . rtrim(rtrim(number_format($this->ranges[$range]['from'] / SlotLength::REM, 3, '.', ''), '0'), '.') . 'rem)';
            foreach ($entries[$range] as [$condition, $length]) {
                $parts[] = [implode(' and ', array_filter([$from, $condition])), $length];
            }
        }
        // Where an entry before the last gives the last's length, what it matches falls to the last unchanged.
        while (count($parts) > 1 && $parts[count($parts) - 2][1] === $parts[count($parts) - 1][1]) {
            array_splice($parts, -2, 1);
        }

        return implode(', ', array_map(static fn (array $part): string => $part[0] === '' ? $part[1] : "{$part[0]} {$part[1]}", $parts));
    }

    // Pre:  $bounds as sizes(), every one read from the image's slot
    // Post: returns the widest the image is drawn at on any range, in px at the default root; null when a range has a
    //       vh bound, or one that grows with the viewport on the widest range
    private function widest(array $bounds): ?float
    {
        $widest = 0.0;
        foreach ($bounds as $range => $bound) {
            if ($bound[1] != 0) {
                return null;
            }
            $to = $this->ranges[$range]['to'];
            if (!is_finite($to) && $bound[0]->vw != 0) {
                return null;
            }
            $widest = max($widest, $bound[0]->at(is_finite($to) ? $to : $this->ranges[$range]['from']));
        }

        return $widest > 0 ? $widest : null;
    }

    // Pre:  none
    // Post: never returns: a range without a bound
    private static function unknown(): never
    {
        throw new \UnexpectedValueException('The image\'s slot has no bound on this range.');
    }
}
