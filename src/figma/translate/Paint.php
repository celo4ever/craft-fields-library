<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Numbers;

/**
 * A node's paint as registry values (docs/figma/CONTRACTS.md §4, Paint rules; I4c): its fills (a colour by its
 * variable, a gradient as its exact CSS, a stack of them as one layered value, an image fill as its fit), its first
 * solid stroke as a border, its corner radii, its first shadow and its blurs, and its opacity. A colour or a radius
 * without its declaration (Declarations) is the error contract.token and decides no value; what the registry cannot
 * draw (a blend mode, a text's stroke, a diamond gradient) is a warning. One per translation: it records into that
 * translation's issues. A button's paint is its style preset's, so Translate asks for no button's. Pure.
 *
 * @internal
 */
final class Paint
{
    // Figma's image scale mode (lower case) => the objectFit value that draws an image the same way.
    private const OBJECT_FIT = ['fill' => 'cover', 'crop' => 'cover', 'fit' => 'contain', 'tile' => 'none'];

    // The corner groups, in Figma's rectangleCornerRadii order [tl, tr, br, bl].
    private const CORNERS = ['borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft'];

    // The border width groups of the sides, in Figma's strokeWidths order [top, right, bottom, left], and of the
    // axes (S4, docs/figma/J8-STYLES.md).
    private const BORDER_SIDES = ['borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft'];

    public const BORDER_WIDTHS = ['borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft'];

    // A shadow colour this close to black (OKLab ×100, where about 2 is a just noticeable difference) draws as the
    // registry's black shadows: a shadow is a faint, blurred colour, so its tint is told only beyond this.
    private const SHADOW_BLACK = 5.0;

    // Figma's Glass as the rim it paints, since the REST API gives none of its settings: a 1 px white inner edge
    // lit from the top left and a fainter far edge, with no blur, the nearest of the looks measured against Glass's
    // own render (a background blur never brought them closer). Figma's order: the last is on top.
    private const GLASS_RIM = [
        ['type' => 'innerShadow', 'x' => 1.0, 'y' => 1.0, 'blur' => 0.0, 'spread' => 0.0, 'hex' => '#ffffff', 'opacity' => 0.3, 'variable' => null],
        ['type' => 'innerShadow', 'x' => -1.0, 'y' => -1.0, 'blur' => 0.0, 'spread' => 0.0, 'hex' => '#ffffff', 'opacity' => 0.2, 'variable' => null],
    ];

    // Pre:  $vocabulary measures the registry the values come from, $lengths decides its numbers, $declarations are
    //       the file's foundations; $issues are the translation's
    // Post: the paint is decided against them, its issues recorded in $issues
    public function __construct(private readonly Vocabulary $vocabulary, private readonly Lengths $lengths, private readonly Declarations $declarations, private readonly Issues $issues)
    {
    }

    // Pre:  $node has a paint at $bp
    // Post: the background, border, radius, effect and opacity groups at $bp are decided through $set;
    //       what the registry cannot draw is reported
    public function decide(array $node, string $bp, \Closure $set): void
    {
        $paint = $node['paint'][$bp];
        // A text's fill is its glyphs' colour, opaque as a token: its alpha fades the text, as the layer's opacity does.
        $alpha = $node['role'] === 'text' ? self::textAlpha($node, $bp) : $this->fills($node, $bp, $set);
        $this->stroke($node, $bp, $set);
        $this->radius($node, $bp, $set);
        $this->effects($node, $bp, $set);
        $opacity = round($paint['opacity'] * $alpha, 3);
        if ($opacity < Numbers::OPAQUE) {
            // Exactly: the step of that percentage, else the exact percentage (review A7).
            $value = $this->lengths->stepOrExact('opacity', Numbers::format($opacity * 100), $opacity * 100);
            if ($value !== null) {
                $set('opacity', $value, $alpha < 1.0 ? 'paint.fill_alpha' : 'paint.opacity', $opacity, $opacity, 0.0);
            }
        }
    }

    // Pre:  $node exists at the breakpoints $present
    // Post: a layer, a fill or a stroke of its paint that blends with what is under it (Normalize's blend) is the
    //       warning translate.blend.unsupported, once for the node, naming each blend mode and what it is on: the
    //       registry has no blend mode, so it draws as normal
    public function blends(array $node, array $present): void
    {
        $blends = [];
        foreach ($present as $bp) {
            $paint = $node['paint'][$bp] ?? [];
            if (isset($paint['blend'])) {
                $blends["the layer with {$paint['blend']}"] = $paint['blend'];
            }
            foreach (['fills' => 'a fill', 'strokes' => 'a stroke', 'effects' => 'a shadow'] as $key => $what) {
                foreach ($paint[$key] ?? [] as $layer) {
                    if (isset($layer['blend'])) {
                        $blends["{$what} with {$layer['blend']}"] = $layer['blend'];
                    }
                }
            }
        }
        if ($blends === []) {
            return;
        }
        $parts = array_keys($blends);
        $last = array_pop($parts);
        $this->issues->add('translate.blend.unsupported', Issues::WARNING, $node['id'], sprintf('“%s” blends %s in Figma: the registry has no blend mode, so it draws as normal.', $node['label'], $parts === [] ? $last : implode(', ', $parts) . " and {$last}"), ['property' => 'blendMode', 'value' => array_values(array_unique($blends))]);
    }

    // Pre:  $node is no text and has a paint at $bp
    // Post: its fills at $bp are decided through $set, and the alpha a shape's one translucent fill gives the layer's
    //       opacity is returned (1 otherwise). REST lists a node's paints bottom first:
    //       - an image node's image fill is its content, whose scale mode is how it fits (objectFit), and the
    //         element draws its pixels over its background, so a paint above the image is the warning
    //         translate.fill.over_image and is left out; a container's is its background media, which Build draws
    //         as a layer over the node's own background (J6), so a paint above it is the warning
    //         translate.fill.over_media and is left out;
    //       - the solid colours and gradients under it (or all of them) are the node's background (background());
    //       - any other paint is the warning translate.fill.unsupported
    private function fills(array $node, string $bp, \Closure $set): float
    {
        $fills = $node['paint'][$bp]['fills'];
        $media = null;
        $image = null;
        foreach ($fills as $i => $fill) {
            if ($fill['type'] === 'image' && $node['role'] === 'container') {
                $media = $i;
            } elseif ($fill['type'] === 'image' && $node['role'] === 'image') {
                $image ??= $i;
            }
        }
        $layers = [];
        $imageAlpha = 1.0;
        $drawn = null;
        foreach ($fills as $i => $fill) {
            if ($fill['type'] === 'image' && ($fill['adjusted'] ?? []) !== []) {
                $this->issues->add('translate.image.crop', Issues::WARNING, $node['id'], sprintf('The image of “%s” sets %s in Figma, which no group draws: it covers its box, centred.', $node['label'], implode(', ', $fill['adjusted'])), ['adjusted' => $fill['adjusted'], 'breakpoint' => $bp]);
            }
            if ($fill['type'] === 'image' && $node['role'] === 'image' && $drawn !== null) {
                $this->issues->add('translate.fill.unsupported', Issues::WARNING, $node['id'], "A second image fill on “{$node['label']}” is left out: an image layer draws its first image.", ['fill' => $fill, 'breakpoint' => $bp]);
                continue;
            }
            if ($fill['type'] === 'image' && $node['role'] === 'image') {
                $drawn = $i;
                if (count($fills) > 1 && (float) ($fill['opacity'] ?? 1.0) < Numbers::OPAQUE) {
                    $this->issues->add('translate.fill.unsupported', Issues::WARNING, $node['id'], "The image of “{$node['label']}” is translucent over another fill, which a layer's opacity cannot draw apart: it draws opaque.", ['fill' => $fill, 'breakpoint' => $bp]);
                }
                $fit = self::OBJECT_FIT[strtolower((string) ($fill['scaleMode'] ?? 'fill'))] ?? null;
                if ($fit !== null) {
                    $set('objectFit', $fit, 'paint.image_fit', $fill['scaleMode'] ?? null);
                }
                // An image that is the layer's one fill fades as the element: its opacity is the layer's.
                if (count($fills) === 1) {
                    $imageAlpha = (float) ($fill['opacity'] ?? 1.0);
                }
            } elseif ($fill['type'] === 'image' && $node['role'] === 'container') {
                continue;
            } elseif (!in_array($fill['type'], ['solid', 'gradient'], true)) {
                $this->issues->add('translate.fill.unsupported', Issues::WARNING, $node['id'], "A {$fill['type']} fill on “{$node['label']}” is left out: only an image layer, or a frame's background, shows an image.", ['fill' => $fill, 'breakpoint' => $bp]);
            } elseif ($image !== null && $i > $image) {
                $this->issues->add('translate.fill.over_image', Issues::WARNING, $node['id'], "A {$fill['type']} fill is painted over the image of “{$node['label']}”, which the CMS draws over its element's own background: it is left out. Put it in a layer of its own over the image (C8: an Absolute position child, an overlay).", ['fill' => $fill, 'breakpoint' => $bp]);
            } elseif ($media !== null && $i > $media) {
                $this->issues->add('translate.fill.over_media', Issues::WARNING, $node['id'], "A {$fill['type']} fill is painted over the background image, which the CMS draws over the element's own background: it is left out. Put it in a layer of its own over the image (C8: an Absolute position child, an overlay).", ['fill' => $fill, 'breakpoint' => $bp]);
            } else {
                $layers[] = $fill;
            }
        }

        return $this->background($node, $bp, $layers, count($fills), $set) * $imageAlpha;
    }

    // Pre:  $layers are $node's solid and gradient paints at $bp that make its background, bottom first; $count the
    //       number of its fills
    // Post: the background is decided through $set and the alpha a shape's one translucent fill gives the layer's
    //       opacity is returned (1 otherwise):
    //       - one opaque solid, or an opaque solid on top (which hides the others), is its colour variable's token;
    //       - a shape's only fill, translucent, is the opaque colour at that alpha, which the layer's opacity takes:
    //         with no children and nothing else painted, it fades nothing else;
    //       - one gradient is its exact gradient (gradient());
    //       - a stack with a gradient or a translucent colour is one exact value of every layer down to the first
    //         opaque colour, the top first as CSS stacks background images, a colour as a gradient of one colour
    //         (paint.fill_layers); a layer without its declaration decides no value (contract.token);
    //       - a translucent colour alone on another node is the warning translate.fill.unsupported
    private function background(array $node, string $bp, array $layers, int $count, \Closure $set): float
    {
        $id = $node['id'];
        if ($layers === []) {
            return 1.0;
        }
        $top = $layers[count($layers) - 1];
        if ($top['type'] === 'solid' && $top['opacity'] >= Numbers::OPAQUE) {
            $this->color('bgColor', $top, $id, $set);

            return 1.0;
        }
        if (count($layers) === 1 && $top['type'] === 'solid' && $node['role'] === 'shape' && $count === 1) {
            $this->color('bgColor', ['opacity' => 1.0] + $top, $id, $set);

            return (float) $top['opacity'];
        }
        if (count($layers) === 1 && $top['type'] === 'gradient') {
            $this->gradient($top, $node, $bp, $set);

            return 1.0;
        }
        if (count($layers) === 1) {
            $this->issues->add('translate.fill.unsupported', Issues::WARNING, $id, sprintf('A solid fill at %s %% opacity on “%s” is left out: a background colour is opaque, and only a shape whose one fill it is takes its alpha as its opacity. Bind an opaque colour, or draw the tint as a shape of its own.', Numbers::format($top['opacity'] * 100), $node['label']), ['fill' => $top, 'breakpoint' => $bp]);

            return 1.0;
        }
        $css = [];
        $shown = [];
        foreach (array_reverse($layers) as $layer) {
            $css[] = $layer['type'] === 'gradient' ? ($this->gradientLayer($layer, $node, $bp)['css'] ?? null) : $this->solidLayer($layer, $id, $bp);
            $shown[] = $layer;
            if ($layer['type'] === 'solid' && $layer['opacity'] >= Numbers::OPAQUE) {
                break;
            }
        }
        $value = in_array(null, $css, true) ? null : Registry::canonicalCustom('gradient', implode(',', $css));
        if ($value !== null && $this->vocabulary->registry()->customKind('bgColor') === 'gradient') {
            $set('bgColor', $value, 'paint.fill_layers', array_map(static fn (array $l): string => $l['type'], $shown), count($shown), 0.0);
        }

        return 1.0;
    }

    // Pre:  $fill is a solid paint of node $id at $bp in a stack of paints
    // Post: returns it as one flat layer (a gradient of its colour), by its declaration (C4): its colour variable,
    //       at its alpha through color-mix(); null with the error contract.token when it has none
    private function solidLayer(array $fill, string $id, string $bp): ?string
    {
        $color = $this->stopColor(['opacity' => (float) $fill['opacity'], 'variable' => $fill['variable'] ?? null, 'hex' => $fill['hex'], 'position' => 0.0], 1, $id, $bp, sprintf('fill %s at %s %% opacity, in a stack of paints,', $fill['hex'], Numbers::format($fill['opacity'] * 100)));

        return $color === null ? null : "linear-gradient(0deg,{$color}_0%,{$color}_100%)";
    }

    // Pre:  $fill is a gradient paint of $node at $bp (Normalize: its stops and handles)
    // Post: returns true when the gradient is decided through $set as bgColor's exact gradient (paint.fill_gradient):
    //       a linear one as linear-gradient() at the angle and stop positions Figma draws in the node's box at
    //       $bp (GradientGeometry::linear()), a radial one as radial-gradient() of its ellipse (GradientGeometry::radial()), an angular
    //       one as conic-gradient() (GradientGeometry::conic()); each stop's colour by its declaration (stopColor()). Else
    //       false: a diamond, a gradient without handles, a radial ellipse CSS cannot turn and a registry whose
    //       bgColor takes no gradient are the warning translate.fill.gradient; a visible stop without its colour
    //       variable is the error contract.token (C4), so the gradient decides no value
    private function gradient(array $fill, array $node, string $bp, \Closure $set): bool
    {
        $layer = $this->gradientLayer($fill, $node, $bp);
        $value = $layer === null ? null : Registry::canonicalCustom('gradient', $layer['css']);
        if ($layer === null) {
            return false;
        }
        if ($value === null) {
            $this->issues->add('translate.fill.gradient', Issues::WARNING, $node['id'], "A {$fill['kind']} gradient gives no valid gradient value: it is left out.", ['kind' => $fill['kind'], 'stops' => $fill['stops'], 'breakpoint' => $bp]);

            return false;
        }
        $set('bgColor', $value, 'paint.fill_gradient', ['kind' => $fill['kind'], 'handles' => $fill['handles'], 'stops' => $layer['stops']], $layer['measure'], 0.0);

        return true;
    }

    // Pre:  as gradient()
    // Post: returns {css, measure, stops}: the gradient's CSS function, as gradient() decides it, its geometry and its
    //       stops in order; null with gradient()'s issues when it cannot be drawn
    private function gradientLayer(array $fill, array $node, string $bp): ?array
    {
        $id = $node['id'];
        $kind = $fill['kind'];
        $leftOut = function (string $why) use ($fill, $id, $bp, $kind): ?array {
            $this->issues->add('translate.fill.gradient', Issues::WARNING, $id, "A {$kind} gradient {$why}: it is left out.", ['kind' => $kind, 'stops' => $fill['stops'], 'breakpoint' => $bp]);

            return null;
        };
        if (!in_array($kind, ['linear', 'radial', 'angular'], true)) {
            return $leftOut('has no CSS equivalent (CSS draws linear, radial and conic gradients)');
        }
        if (($fill['handles'] ?? null) === null || count($fill['stops']) < 2) {
            return $leftOut(($fill['handles'] ?? null) === null ? 'has no handle positions in the snapshot' : 'has fewer than two stops');
        }
        if ($this->vocabulary->registry()->customKind('bgColor') !== 'gradient') {
            return $leftOut('needs a registry whose bgColor takes exact gradients');
        }
        // CSS needs its stops in order; Figma keeps them so, and a stable sort keeps two at one position as they are.
        $stops = $fill['stops'];
        usort($stops, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
        $colors = [];
        foreach ($stops as $i => $stop) {
            $colors[] = $this->stopColor($stop, $i + 1, $id, $bp);
        }
        if (in_array(null, $colors, true)) {
            return null;
        }
        $box = $node['size'][$bp]['box'];
        $positions = array_column($stops, 'position');
        $geometry = match ($kind) {
            'linear' => GradientGeometry::linear($fill['handles'], (float) $box['w'], (float) $box['h'], $positions),
            'radial' => GradientGeometry::radial($fill['handles'], (float) $box['w'], (float) $box['h'], $positions),
            'angular' => GradientGeometry::conic($fill['handles'], (float) $box['w'], (float) $box['h'], $positions),
        };
        if ($geometry === null) {
            return $leftOut($kind === 'radial' ? 'draws a turned or skewed ellipse, which CSS cannot turn' : 'has handles that draw no direction in its box');
        }
        if (($geometry['stretched'] ?? false) === true) {
            $this->issues->add('translate.fill.gradient_stretched', Issues::INFO, $id, 'The angular gradient is stretched in its box: each stop keeps the angle Figma draws it at, and CSS blends the colours between them by angle.', ['breakpoint' => $bp]);
        }
        $order = $geometry['order'] ?? array_keys($stops);
        $parts = array_map(static fn (int $i): string => $colors[$i] . '_' . Numbers::format($geometry['positions'][$i]) . '%', $order);

        return ['css' => $geometry['head'] . ',' . implode(',', $parts) . ')', 'measure' => array_diff_key($geometry, ['order' => true, 'stretched' => true]), 'stops' => $stops];
    }

    // Pre:  $stop is a normalized gradient stop of node $id at $bp, the $n-th in position order; $subject names it in
    //       the error (a gradient's stop by default)
    // Post: returns its CSS colour, by declaration (C4): transparent when its alpha is 0, which needs no variable;
    //       else the CSS variable of the foundations' colour variable it is bound to, as color-mix() with
    //       transparent at its alpha when that is below 1; null, with the error contract.token, for a visible stop
    //       bound to no variable or to one the registry has no token of
    private function stopColor(array $stop, int $n, string $id, string $bp, ?string $subject = null): ?string
    {
        if ($stop['opacity'] <= 0.0) {
            return 'transparent';
        }
        $variable = $this->declarations->color($stop['variable'] ?? null);
        $token = $variable === null ? null : $variable['slug'];
        if ($token !== null && $this->vocabulary->colorOf('bgColor', $token) !== null) {
            $css = 'var(' . $this->vocabulary->colorVar('bgColor', $token) . ')';

            return $stop['opacity'] >= Numbers::OPAQUE ? $css : "color-mix(in_srgb,{$css}_" . Numbers::format($stop['opacity'] * 100) . '%,transparent)';
        }
        $what = $subject ?? sprintf("gradient's stop %d (%s at %s %% opacity, at %s %%)", $n, $stop['hex'], Numbers::format($stop['opacity'] * 100), Numbers::format($stop['position'] * 100));
        $this->issues->add('contract.token', Issues::ERROR, $id, $variable === null
            ? "C4 · S2: the {$what} is bound to no colour variable of the Brand's Figma foundations: bind it in Figma (a stop at 0 opacity needs none)."
            : "The {$what} is bound to the colour variable “{$variable['name']}”, which has no bgColor token: run php craft fields-library/figma/foundations and the site build.", ['group' => 'bgColor', 'stop' => $n, 'figma' => $stop['hex'], 'opacity' => $stop['opacity'], 'position' => $stop['position'], 'variable' => $stop['variable'] ?? null, 'breakpoint' => $bp] + ($variable === null
                ? Declarations::cite('C4', 'S2', "Bind the {$what} to a colour variable of the Brand's Figma foundations (a stop at 0 opacity needs none).")
                : Declarations::cite('C4', 'F1', "Run php craft fields-library/figma/foundations and the site build, so the colour variable “{$variable['name']}” gets its bgColor token.")));

        return null;
    }

    // Pre:  $node is a structure node
    // Post: returns how its stroke draws (Stroke → border): Figma keeps a stroke out of the layout, its default, so it
    //       never takes room. A border takes room, which the padding gives back ('border'), unless at some version a
    //       side's padding is narrower than its stroke, which Figma draws over the children, or a width is no whole
    //       pixel, which a browser draws a whole pixel wide; then a stroke the same on every side is an outline inside
    //       the box ('outline'), and any other the group stroke, an inset shadow per side ('shadow'), neither taking
    //       room. A stroke in the layout, outside or centred, or dashed, and a text's, a button's or an icon's, stays a
    //       border. A look's probe (Translator::look()) carries its node's mode as 'strokeMode', since its paint is the
    //       look's alone and has no layout to measure against
    public static function strokeMode(array $node): string
    {
        if (isset($node['strokeMode'])) {
            return $node['strokeMode'];
        }
        if (in_array($node['role'], ['text', 'button', 'icon'], true)) {
            return 'border';
        }
        [$any, $uniform, $misplaced] = [false, true, false];
        foreach ($node['paint'] ?? [] as $bp => $paint) {
            $widths = array_map('floatval', $paint['strokeWidths'] ?? [0, 0, 0, 0]);
            $solid = array_filter($paint['strokes'] ?? [], static fn (array $s): bool => $s['type'] === 'solid') !== [];
            if (!$solid || max(0.0, ...$widths) <= 0) {
                continue;
            }
            if (($paint['strokeAlign'] ?? 'inside') !== 'inside' || ($paint['strokesInLayout'] ?? false) || ($paint['dashes'] ?? []) !== []) {
                return 'border';
            }
            $any = true;
            $uniform = $uniform && count(array_unique($widths)) === 1;
            $layout = $node['layout'][$bp] ?? null;
            $padding = in_array($layout['mode'] ?? 'none', ['flex', 'grid'], true) ? $layout['padding'] : null;
            foreach ($widths as $i => $width) {
                if ($width > 0 && (floor($width) !== $width || ($padding !== null && $padding[$i] < $width))) {
                    $misplaced = true;
                }
            }
        }

        return !$any || !$misplaced ? 'border' : ($uniform ? 'outline' : 'shadow');
    }

    // Pre:  $node has a paint at $bp
    // Post: the first solid stroke is decided as a border through $set (S4, docs/figma/J8-STYLES.md):
    //       borderWidth when every side draws the same width, else borderWidthY and borderWidthX when the
    //       opposite sides match, else one group per side drawn; each width is the registry's (none, thin,
    //       medium, thick) when it is exact, else the exact px. Then borderColor, by its variable. Dashed
    //       strokes (Normalize's dashes) are borderStyle dashed, with the warning translate.stroke.dashes: CSS
    //       draws its dashes at the browser's own length. An opacity the colours cannot draw is a warning; a
    //       text's stroke and a stroke paint that is not solid are warnings too, and left out. An outline
    //       (strokeMode()) is outlineWidth and outlineInset, both its width, and outlineColor instead; any other stroke
    //       that takes no room is stroke (P14): its width on each side drawn and its colour (strokeColour())
    private function stroke(array $node, string $bp, \Closure $set): void
    {
        $paint = $node['paint'][$bp];
        $widths = $paint['strokeWidths'];
        if ($paint['strokes'] === [] || max($widths) <= 0) {
            return;
        }
        $id = $node['id'];
        if ($node['role'] === 'text') {
            $this->issues->add('translate.stroke.text', Issues::WARNING, $id, 'A text stroke outlines the glyphs, which no registry group draws: it is left out.', ['breakpoint' => $bp]);

            return;
        }
        // Figma paints the last stroke on top (REST lists paints bottom first): the top solid one is the border.
        $solid = null;
        $under = 0;
        foreach (array_reverse($paint['strokes']) as $stroke) {
            if ($solid !== null) {
                $under++;
            } elseif ($stroke['type'] === 'solid') {
                $solid = $stroke;
            } else {
                $this->issues->add('translate.stroke.paint', Issues::WARNING, $id, "A {$stroke['type']} stroke has no registry value: it is left out.", ['stroke' => $stroke, 'breakpoint' => $bp]);
            }
        }
        if ($solid === null) {
            return;
        }
        if ($under > 0) {
            $this->issues->add('translate.stroke.layers', Issues::WARNING, $id, sprintf('“%s” has %d strokes, and a border is one: it takes the top one, and the %s under it %s left out.', $node['label'], $under + 1, $under === 1 ? 'stroke' : "{$under} strokes", $under === 1 ? 'is' : 'are'), ['strokes' => $under + 1, 'breakpoint' => $bp]);
        }
        [$top, $right, $bottom, $left] = array_map('floatval', $widths);
        $mode = self::strokeMode($node);
        if ($mode === 'shadow' && $this->vocabulary->registry()->customKind('stroke') === 'stroke') {
            $colour = $this->strokeColour($solid, $id, $bp);
            $offsets = [[0, $top], [-$right, 0], [0, -$bottom], [$left, 0]];
            $sides = [];
            foreach ([$top, $right, $bottom, $left] as $i => $width) {
                if ($width > 0 && $colour !== null) {
                    $sides[] = Numbers::format($offsets[$i][0]) . 'px_' . Numbers::format($offsets[$i][1]) . "px_0px_0px_{$colour}";
                }
            }
            $value = $sides === [] ? null : Registry::canonicalCustom('stroke', implode(',', $sides));
            if ($value !== null) {
                $set('stroke', $value, 'paint.stroke_shadow', $widths, $value, 0.0);
            }

            return;
        }
        if ($mode === 'outline') {
            foreach (['outlineWidth', 'outlineInset'] as $group) {
                $value = $this->borderWidth($group, $top, $id);
                if ($value !== null) {
                    $set($group, $value, 'paint.stroke_outline', $widths, $top, 0.0);
                }
            }
            $this->color('outlineColor', $solid, $id, $set);
            if ($solid['opacity'] < Numbers::OPAQUE) {
                $this->issues->add('translate.stroke.opacity', Issues::WARNING, $id, sprintf('The stroke\'s %d %% opacity is lost: the registry\'s outline colours are opaque.', round($solid['opacity'] * 100)), ['figma' => $solid['hex'], 'opacity' => $solid['opacity'], 'breakpoint' => $bp]);
            }

            return;
        }
        if ($top === $right && $right === $bottom && $bottom === $left) {
            $groups = ['borderWidth' => $top];
            $rule = 'paint.stroke';
        } elseif ($top === $bottom && $left === $right) {
            $groups = array_filter(['borderWidthY' => $top, 'borderWidthX' => $left], static fn (float $w): bool => $w > 0);
            $rule = 'paint.stroke_sides';
        } else {
            $groups = array_filter(array_combine(self::BORDER_SIDES, [$top, $right, $bottom, $left]), static fn (float $w): bool => $w > 0);
            $rule = 'paint.stroke_sides';
        }
        foreach ($groups as $group => $px) {
            $value = $this->borderWidth($group, $px, $id);
            if ($value !== null) {
                $set($group, $value, $rule, $widths, $px, 0.0);
            }
        }
        $dashes = $paint['dashes'] ?? [];
        if ($dashes !== [] && $groups !== []) {
            $set('borderStyle', 'dashed', 'paint.stroke_dashes', $dashes);
            $this->issues->add('translate.stroke.dashes', Issues::WARNING, $id, sprintf('“%s” has a dashed border in Figma (dashes and gaps of %s px): border-dashed draws its dashes at the browser\'s own length.', $node['label'], implode(', ', array_map(Numbers::format(...), $dashes))), ['property' => 'strokeDashes', 'value' => $dashes]);
        }
        $align = $paint['strokeAlign'] ?? 'inside';
        if ($align !== 'inside' && !($paint['strokesInLayout'] ?? false)) {
            $this->issues->add('translate.stroke.align', Issues::INFO, $id, sprintf('Its %s stroke draws inside the box in CSS, so the box keeps Figma\'s size and the stroke sits %s further in.', $align, $align === 'center' ? 'half its width' : 'its width'), ['align' => $align, 'breakpoint' => $bp]);
        }
        $this->color('borderColor', $solid, $id, $set);
        if ($solid['opacity'] < Numbers::OPAQUE) {
            $this->issues->add('translate.stroke.opacity', Issues::WARNING, $id, sprintf('The stroke\'s %d %% opacity is lost: the registry\'s border colours are opaque.', round($solid['opacity'] * 100)), ['figma' => $solid['hex'], 'opacity' => $solid['opacity'], 'breakpoint' => $bp]);
        }
    }

    // Pre:  $solid is a solid stroke paint of the node $id at $bp
    // Post: returns its CSS colour for the group stroke: the foundations' colour variable it is bound to (C4), at its
    //       opacity through color-mix() when that is below 1; null, with the error contract.token (color()), when it
    //       is bound to none the registry has a token of
    private function strokeColour(array $solid, string $id, string $bp): ?string
    {
        $variable = $this->declarations->color($solid['variable'] ?? null);
        $token = $variable === null ? null : $variable['slug'];
        if ($token !== null && $this->vocabulary->colorOf('borderColor', $token) !== null) {
            $css = 'var(' . $this->vocabulary->colorVar('borderColor', $token) . ')';

            return $solid['opacity'] >= Numbers::OPAQUE ? $css : "color-mix(in_srgb,{$css}_" . Numbers::format($solid['opacity'] * 100) . '%,transparent)';
        }
        $this->color('borderColor', $solid, $id, static function (): void {
        });

        return null;
    }

    // Pre:  $group is a border width group; $px a stroke width over 0
    // Post: returns the group's value that draws exactly $px (thin 1, medium 2, thick 4), else its exact
    //       length (an info naming the nearest); null, with an error, when the registry measures no width
    private function borderWidth(string $group, float $px, string $id): ?string
    {
        $match = $this->vocabulary->nearest($group, $px);
        if ($match === null) {
            $this->issues->add('translate.vocabulary.missing', Issues::ERROR, $id, "The registry group {$group} measures no length.", ['group' => $group]);

            return null;
        }
        if ($match['delta'] <= Lengths::EXACT_PX) {
            return $match['value'];
        }
        $value = $this->lengths->exactValue($group, $px);
        if ($value === null) {
            $this->issues->add('translate.stroke.width', Issues::WARNING, $id, sprintf('A %s px stroke has no registry width: %s draws %s px.', $px, $match['value'], $match['measure']), ['width' => $px, 'value' => $match['value']]);

            return $match['value'];
        }
        $this->issues->add('translate.value.exact', Issues::INFO, $id, sprintf('%s: no registry width is %s px (nearest %s), so it takes the exact %s.', $group, $px, $match['value'], $value), ['group' => $group, 'value' => $value, 'nearest' => $match['value']]);

        return $value;
    }

    // Pre:  $node has a paint at $bp
    // Post: the corner radii at $bp are decided through $set, each as Figma draws it, at most half the box's
    //       smaller side. An ellipse, or equal corners at that half, is full: a shape, which needs no variable.
    //       Otherwise each rounded corner takes the number variable it is bound to (cornerRadius()): corners equal in
    //       length and variable as borderRadius, different ones one corner group each (a square corner none). A single
    //       corner is never full: CSS shrinks every corner by one factor when two overflow a side, so a full
    //       corner would square its neighbours
    private function radius(array $node, string $bp, \Closure $set): void
    {
        if (($node['shape'] ?? null) === 'ellipse') {
            $set('borderRadius', 'full', 'paint.ellipse', 'ellipse');

            return;
        }
        $paint = $node['paint'][$bp];
        $radius = $paint['radius'];
        if (max($radius) <= 0) {
            return;
        }
        $box = $node['size'][$bp]['box'];
        $half = round(min($box['w'], $box['h']) / 2, 2);
        $drawn = $half > 0 ? array_map(static fn (float $r): float => min($r, $half), $radius) : $radius;
        $variables = $paint['variables']['radius'] ?? [null, null, null, null];
        $keys = array_map(static fn (float $r, ?string $variable): string => Numbers::format($r) . '|' . ($variable ?? ''), $drawn, $variables);
        if (count(array_unique($drawn)) === 1 && ($half > 0 && $drawn[0] >= $half || count(array_unique($keys)) === 1)) {
            if ($half > 0 && $drawn[0] >= $half) {
                $set('borderRadius', 'full', 'paint.radius_full', $radius[0], $half, 0.0);
            } else {
                $this->cornerRadius('borderRadius', $drawn[0], $variables, $half, $node['id'], $set);
            }

            return;
        }
        foreach (self::CORNERS as $i => $group) {
            if ($drawn[$i] > 0) {
                $this->cornerRadius($group, $drawn[$i], [$variables[$i]], $half, $node['id'], $set);
            }
        }
    }

    // Pre:  $drawn > 0 is the radius Figma draws for the corners $group covers on node $id, at most $half (half
    //       the box's smaller side, 0 when the box has none); $variables the ids of the variables those corners
    //       are bound to (null where one is not)
    // Post: when every corner is bound to one of the foundations' number variables: one radius variable whose
    //       length Figma draws whole (at most $half) is its Brand token, so the import follows the Brand
    //       (figma.radius_token, BRAND-TOKENS.md phase 6), or the error contract.token (C4 · F1) when the registry has
    //       no such token; else (a variable named full too) the variable's length, as Figma draws
    //       it at most $half, is decided (figma.radius): the registry value that measures it exactly (never a Brand
    //       token), else the exact length, a spacing variable's the info translate.radius.spacing and a radius more than
    //       $half translate.radius.clamped. Otherwise the error
    //       contract.token (C4, 0 needs none), and no value
    private function cornerRadius(string $group, float $drawn, array $variables, float $half, string $id, \Closure $set): void
    {
        $declared = array_map(fn (?string $variable): ?array => $variable === null ? null : $this->declarations->number($variable), $variables);
        if (!in_array(null, $declared, true)) {
            $radius = $this->declarations->radius((string) $variables[0]);
            $whole = $half <= 0 || (float) $declared[0]['px'] <= $half;
            // A variable named full is the registry's own pill, which only equal corners at half the box draw (radius()).
            if ($radius !== null && $whole && count(array_unique($variables)) === 1 && $radius['slug'] !== 'full') {
                $slug = (string) $radius['slug'];
                if ($this->vocabulary->lengthToken($group, $slug, 'radius')) {
                    $set($group, $slug, 'figma.radius_token', $drawn, (float) $radius['px'], round(abs((float) $radius['px'] - $drawn), 2));

                    return;
                }
                $this->issues->add('contract.token', Issues::ERROR, $id, sprintf('C4 · F1: the %s is bound to the radius variable «%s», which the Brand has no token of.', $group, $radius['name']), ['group' => $group, 'figma' => $drawn, 'variables' => $variables] + Declarations::cite('C4', 'F1', sprintf('Take the radius «%s» into the Brand (the Brand page\'s Figma tab, or figma/foundations), then build the site\'s CSS.', $radius['name'])));

                return;
            }
            if ($radius === null) {
                $this->issues->add('translate.radius.spacing', Issues::INFO, $id, sprintf('Its %s is bound to the spacing variable «%s», not a radius one: a length, which follows no Brand radius.', $group, $declared[0]['name']), ['group' => $group, 'variable' => $declared[0]['name']]);
            } elseif (!$whole) {
                $this->issues->add('translate.radius.clamped', Issues::INFO, $id, sprintf('Its %s is the radius variable «%s» (%s px), more than half the box, which Figma draws at %s px: that length, which follows no Brand radius.', $group, $radius['name'], Numbers::format((float) $radius['px']), Numbers::format($half)), ['group' => $group, 'variable' => $radius['name'], 'half' => $half]);
            }
            $length = $half > 0 ? min((float) $declared[0]['px'], $half) : (float) $declared[0]['px'];
            $value = $this->lengths->exactLength($group, $length);
            if ($value !== null) {
                $set($group, $value, 'figma.radius', $drawn, $length, round(abs($length - $drawn), 2));

                return;
            }
        }
        $this->issues->add('contract.token', Issues::ERROR, $id, in_array(null, $variables, true)
            ? sprintf('C4 · S2: the %s of %s px is bound to no number variable of the Brand\'s Figma foundations: bind one in Figma (0 needs none).', $group, Numbers::format($drawn))
            : sprintf('C4 · S2: the %s of %s px is bound to a variable that is not one of the foundations\' number variables.', $group, Numbers::format($drawn)), ['group' => $group, 'figma' => $drawn, 'variables' => $variables] + Declarations::cite('C4', 'S2', in_array(null, $variables, true)
                ? sprintf('Bind its %s (%s px) to a radius variable of the Brand\'s Figma foundations (0 needs none).', $group, Numbers::format($drawn))
                : sprintf('Bind its %s (%s px) to one of the foundations\' number variables.', $group, Numbers::format($drawn))));
    }

    // Pre:  $node has a paint at $bp
    // Post: the shadows are decided as boxShadow through $set, exactly (shadows()), or, on a registry whose
    //       boxShadow takes no exact shadow, the first as the nearest one (shadow()), a further one reported; a
    //       Glass as its rim (GLASS_RIM) over them, on a registry that takes exact shadows and a layer that is no
    //       text, with the info translate.effect.glass, else reported; the first layer blur as blur and the first
    //       background blur as backdropBlur; a text's shadow, which boxShadow would draw around its box instead of
    //       its glyphs, is reported
    private function effects(array $node, string $bp, \Closure $set): void
    {
        $id = $node['id'];
        $effects = $node['paint'][$bp]['effects'];
        $shadows = array_values(array_filter($effects, static fn (array $e): bool => $e['type'] === 'shadow' || $e['type'] === 'innerShadow'));
        $glass = in_array('glass', array_column($effects, 'type'), true) && $node['role'] !== 'text' && $this->vocabulary->registry()->customKind('boxShadow') === 'shadow';
        if ($glass) {
            $shadows = [...$shadows, ...self::GLASS_RIM];
            $this->issues->add('translate.effect.glass', Issues::INFO, $id, sprintf('“%s” has Figma\'s Glass: drawn as its lit 1 px rim, without its frost or refraction.', $node['label']), ['breakpoint' => $bp]);
        }
        if ($shadows !== [] && $node['role'] === 'text') {
            $this->issues->add('translate.shadow.text', Issues::WARNING, $id, 'A text shadow follows the glyphs, which boxShadow does not: it is left out.', ['breakpoint' => $bp]);
        } elseif ($shadows !== [] && $this->vocabulary->registry()->customKind('boxShadow') === 'shadow') {
            $this->shadows($shadows, $id, $bp, $set);
        } elseif ($shadows !== []) {
            $this->shadow($shadows[0], $id, $bp, $set);
            if (count($shadows) > 1) {
                $this->issues->add('translate.shadow.extra', Issues::INFO, $id, sprintf('%d shadows: boxShadow takes the first, and the others are left out.', count($shadows)), ['shadows' => count($shadows), 'breakpoint' => $bp]);
            }
        }
        // Figma's blur radius is twice the CSS blur() radius (Figma support, 2024: "a value of 30px in Figma is
        // equivalent to 15px in CSS"), so the registry is measured against half of it.
        $blurs = ['blur' => ['blur', 'paint.blur'], 'backgroundBlur' => ['backdropBlur', 'paint.backdrop_blur']];
        $seen = [];
        $left = [];
        foreach ($effects as $effect) {
            if ($effect['type'] === 'other' || ($effect['type'] === 'glass' && !$glass)) {
                $left[] = 'a ' . ($effect['kind'] ?? 'glass') . ' effect';
                $glass = $glass || $effect['type'] === 'glass';
                continue;
            }
            if (!isset($blurs[$effect['type']]) || $effect['radius'] <= 0) {
                continue;
            }
            if (isset($seen[$effect['type']])) {
                $left[] = 'a second ' . ($effect['type'] === 'blur' ? 'layer blur' : 'background blur');
                continue;
            }
            if ($effect['progressive'] ?? false) {
                $left[] = 'a progressive blur, drawn uniform';
            }
            $seen[$effect['type']] = true;
            [$group, $rule] = $blurs[$effect['type']];
            $css = round($effect['radius'] / 2, 2);
            $value = $this->lengths->exactLength($group, $css);
            if ($value !== null) {
                $set($group, $value, $rule, ['radius' => $effect['radius'], 'css' => $css], $css, 0.0);
            }
        }
        if ($left !== []) {
            $this->issues->add('translate.effect.unsupported', Issues::WARNING, $id, sprintf('“%s” has %s in Figma, which no group draws: left out.', $node['label'], implode(', ', $left)), ['effects' => $left, 'breakpoint' => $bp]);
        }
    }

    // Pre:  $shadows are the shadow and innerShadow effects of the node $id at $bp, in Figma's order (the last on
    //       top, as its fills)
    // Post: boxShadow takes them as Figma draws them (paint.shadow): each its x and y offsets, blur radius and spread
    //       in px (Figma's shadow blur is CSS's blur radius) and its colour (shadowColor()), an inner one inset, the
    //       top one first as CSS stacks box shadows; nothing is decided when a colour is not declared as it must be
    private function shadows(array $shadows, string $id, string $bp, \Closure $set): void
    {
        $layers = [];
        foreach (array_reverse($shadows) as $effect) {
            $colour = $this->shadowColor($effect, $id, $bp);
            if ($colour === null) {
                return;
            }
            $numbers = array_map(static fn (float $n): string => Numbers::format($n) . 'px', [$effect['x'], $effect['y'], $effect['blur'], $effect['spread']]);
            $layers[] = ($effect['type'] === 'innerShadow' ? 'inset_' : '') . implode('_', $numbers) . "_{$colour}";
        }
        $value = $layers === [] ? null : Registry::canonicalCustom('shadow', implode(',', $layers));
        if ($value !== null) {
            $set('boxShadow', $value, 'paint.shadow', count($shadows) === 1 ? $shadows[0] : $shadows, $value, 0.0);
        }
    }

    // Pre:  $effect is a shadow or innerShadow effect of the node $id at $bp
    // Post: returns its CSS colour: the foundations' colour variable it is bound to (C4), at its alpha through
    //       color-mix() when that is below 1; unbound, its own colour as lowercase hex, two more digits for its alpha
    //       when it is not opaque, since Figma binds a variable to an effect with the variable's alpha, so a
    //       translucent shadow (black at 10 %) is rarely bound; null, with the error contract.token, when it is bound
    //       to a variable the registry has no token of
    private function shadowColor(array $effect, string $id, string $bp): ?string
    {
        if (($effect['variable'] ?? null) === null) {
            $alpha = (int) round($effect['opacity'] * 255);

            return strtolower($effect['hex']) . ($alpha >= 255 ? '' : sprintf('%02x', $alpha));
        }
        $variable = $this->declarations->color($effect['variable']);
        $token = $variable === null ? null : $variable['slug'];
        if ($token !== null && $this->vocabulary->colorOf('bgColor', $token) !== null) {
            $css = 'var(' . $this->vocabulary->colorVar('bgColor', $token) . ')';

            return $effect['opacity'] >= Numbers::OPAQUE ? $css : "color-mix(in_srgb,{$css}_" . Numbers::format($effect['opacity'] * 100) . '%,transparent)';
        }
        $this->issues->add('contract.token', Issues::ERROR, $id, $variable === null
            ? "The shadow's colour {$effect['hex']} is bound to a variable that is not one of the Brand's Figma foundations' colours."
            : "The shadow's colour is bound to the colour variable “{$variable['name']}”, which has no token: run php craft fields-library/figma/foundations and the site build.", ['group' => 'boxShadow', 'figma' => $effect['hex'], 'variable' => $effect['variable'], 'breakpoint' => $bp] + ($variable === null
                ? Declarations::cite('C4', 'S2', "Bind the shadow's colour to a colour variable of the Brand's Figma foundations, or unbind it.")
                : Declarations::cite('C4', 'F1', "Run php craft fields-library/figma/foundations and the site build, so the colour variable “{$variable['name']}” gets its token.")));

        return null;
    }

    // Pre:  $effect is a shadow or innerShadow effect of the node $id at $bp, on a registry whose boxShadow takes
    //       no exact shadow
    // Post: the boxShadow nearest it by offsets and blur radius (an inset one for an inner shadow) is decided
    //       through $set; a warning is recorded when it is further than the tolerance of the blur radius, and an
    //       info when its colour is not the registry shadows' black
    private function shadow(array $effect, string $id, string $bp, \Closure $set): void
    {
        $inner = $effect['type'] === 'innerShadow';
        $match = $this->vocabulary->nearestShadow('boxShadow', $inner, $effect['x'], $effect['y'], $effect['blur']);
        if ($match === null) {
            $this->issues->add('translate.shadow.unsupported', Issues::WARNING, $id, 'The registry has no ' . ($inner ? 'inner' : 'drop') . ' shadow: it is left out.', ['breakpoint' => $bp]);

            return;
        }
        $set('boxShadow', $match['value'], $inner ? 'paint.inner_shadow' : 'paint.shadow', $effect, $match['measure'], $match['delta']);
        if ($match['delta'] > max(Lengths::TOLERANCE_PX, Lengths::TOLERANCE_RATIO * $effect['blur'])) {
            $this->issues->add('translate.shadow.far', Issues::WARNING, $id, sprintf('A shadow at %s/%s px with a %s px blur has no close registry value (nearest %s at %s/%s px, %s px blur; %.2f px off).', $effect['x'], $effect['y'], $effect['blur'], $match['value'], $match['measure']['x'], $match['measure']['y'], $match['measure']['blur'], $match['delta']), ['figma' => $effect, 'value' => $match['value'], 'breakpoint' => $bp]);
        }
        if (Vocabulary::colorDistance($effect['hex'], '#000000') > self::SHADOW_BLACK) {
            $this->issues->add('translate.shadow.color', Issues::INFO, $id, "The registry's shadows are black: the shadow's {$effect['hex']} is not kept.", ['figma' => $effect['hex'], 'breakpoint' => $bp]);
        }
    }

    // Pre:  $node is an icon (C15) with a paint at $bp, its drawing's
    // Post: the drawing's first solid fill, else its first solid stroke (an outline icon), is decided as textColor
    //       through color(), the colour Build's inline SVG paints both with (currentColor), and its alpha as the
    //       icon's opacity (paint.fill_alpha); an icon with neither decides none
    public function iconColor(array $node, string $bp, \Closure $set): void
    {
        foreach ([...$node['paint'][$bp]['fills'] ?? [], ...$node['paint'][$bp]['strokes'] ?? []] as $paint) {
            if ($paint['type'] === 'solid') {
                $this->color('textColor', $paint, $node['id'], $set);
                $this->alpha((float) $paint['opacity'], $set);

                return;
            }
        }
    }

    // Pre:  $node is a text with a text at $bp
    // Post: returns the alpha of its top fill when it is solid, else 1
    private static function textAlpha(array $node, string $bp): float
    {
        $color = $node['text'][$bp]['color'] ?? null;

        return is_array($color) && ($color['type'] ?? null) === 'solid' ? (float) $color['opacity'] : 1.0;
    }

    // Pre:  $alpha is a paint's alpha, 0 to 1
    // Post: an alpha below Numbers::OPAQUE is decided as opacity through $set (paint.fill_alpha): the step of that
    //       percentage, else the exact percentage
    private function alpha(float $alpha, \Closure $set): void
    {
        if ($alpha < Numbers::OPAQUE) {
            $value = $this->lengths->stepOrExact('opacity', Numbers::format($alpha * 100), $alpha * 100);
            if ($value !== null) {
                $set('opacity', $value, 'paint.fill_alpha', $alpha, $alpha, 0.0);
            }
        }
    }

    // Pre:  $paint is a solid paint
    // Post: the token of the foundations' colour variable it is bound to is decided through $set
    //       (figma.variable); a colour bound to none, or to one the registry has no token of, is the error
    //       contract.token (C4), and decides no value. A colour Figma paints other than its variable's value in the
    //       foundations (the collection's default mode) is the warning translate.color.mode: the layer is in another
    //       mode of the collection, or the foundations are older than the file, and the token draws the Brand's. A
    //       Ground ink (C22) takes its ink token, which follows the tone in force as Figma's mode does, so it paints
    //       other than its default mode's value without a warning
    public function color(string $group, array $paint, string $id, \Closure $set): void
    {
        $variable = $this->declarations->color($paint['variable'] ?? null);
        $token = $variable === null ? null : $variable['slug'];
        if ($token !== null && $this->vocabulary->colorOf($group, $token) !== null) {
            $set($group, $token, 'figma.variable', $paint['hex'], $variable['hex'], Vocabulary::colorDistance($paint['hex'], $variable['hex']));
            if (strtolower($paint['hex']) !== strtolower($variable['hex']) && !($variable['ink'] ?? false)) {
                $this->issues->add('translate.color.mode', Issues::WARNING, $id, "Figma paints {$paint['hex']} with the colour variable “{$variable['name']}”, whose value in the Brand's foundations (its collection's default mode) is {$variable['hex']}: the CMS draws {$variable['hex']}.", ['group' => $group, 'figma' => $paint['hex'], 'variable' => $paint['variable'], 'brand' => $variable['hex']]);
            }

            return;
        }
        $this->issues->add('contract.token', Issues::ERROR, $id, $variable === null
            ? "C4 · S2: the colour {$paint['hex']} is bound to no colour variable of the Brand's Figma foundations: bind it in Figma."
            : "The colour variable “{$variable['name']}” has no {$group} token: run php craft fields-library/figma/foundations and the site build.", ['figma' => $paint['hex'], 'variable' => $paint['variable'], 'group' => $group] + ($variable === null
                ? Declarations::cite('C4', 'S2', "Bind the colour {$paint['hex']} to a colour variable of the Brand's Figma foundations.")
                : Declarations::cite('C4', 'F1', "Run php craft fields-library/figma/foundations and the site build, so the colour variable “{$variable['name']}” gets its {$group} token.")));
    }
}
