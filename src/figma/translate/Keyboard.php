<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\controls\KeyboardLooks;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\toolkit\Box;
use celo4ever\fieldslibrary\figma\toolkit\Focusable;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Numbers;
use celo4ever\fieldslibrary\helpers\Contrast;

/**
 * A translation's keyboard looks (docs/figma/CONTRACTS.md §4, DESIGN-CONTRACT.md): a design draws no keyboard-focus
 * look, so every node takes the library's, the shipped presets' rule (KeyboardLooks). Each node is described from the
 * structure and its translation:
 * - focusable: an element a visitor can focus, by its profile or its element (a button, a video's controls), or one
 *   Build renders as such (Focusable: a text's hyperlink, a link box, a play control, a menu toggle, a tab, a scroll area);
 * - holder: a box that holds one;
 * - inside: within or on a scroller, or reaching an edge of a box that clips, either of which would cut a ring drawn
 *   outside it, or a dialog;
 * - styled: a button a style preset dresses, whose ring is the preset's;
 * - media: a control over a video (C17) or a picture no style preset dresses: the play control the design draws over
 *   its slot, the pause and play controls a video's parts draw on it, a part whose owner is a video slot, an image or
 *   a box with background media (the pause control of its loop), and a focusable whose ring sits on a picture
 *   (over()). It draws the two-tone media ring (Registry::MEDIA_RING),
 *   since no single ink reads on every pixel of a photo or a video;
 * - pictured: the node that draws the picture the buttons inside it sit on, every one of them (over()). It records
 *   'media' for Build, which declares it in its manifest node, so fl.attrs marks its element data-fl-media and each
 *   button's style draws its ring there under Focus over an image (mediaFocus), the media ring a style's root takes;
 * - corners: the radius of the rounded box a focusable node fills, where at rest it draws no pixel (corners()), so the
 *   ring follows the box's corners.
 * Each node it rings records that ring as its 'focusRing' for Build: its side, 'outside' or 'inside'
 * (Registry::FOCUS_RING), or a control over a video its media ring's name (Registry::MEDIA_RING_NAMES), so the package
 * declares the side and the keyboard-looks commands read it rather than deduce it. Each value it adds is a decision of
 * its rule (keyboard.twin, keyboard.ring), so the import's review shows what the library added. grounds() then
 * checks, before any browser, that each ring reads on the solid colours it sits on (DESIGN-CONTRACT C22). Pure.
 *
 * @internal
 */
final class Keyboard
{
    // The contrast a ring needs on what it sits on (WCAG 2.2 SC 1.4.11), Verify's RING_CONTRAST ratio (fidelity.js).
    public const RING_RATIO = 3.0;

    // The ink a keyboard ring takes (Registry's keyboard looks): it follows the tone in force.
    private const RING_INK = 'ink-accent';

    // Pre:  $registry gives each group's states; $nodes are a translation's nodes {<id>: {profile, style, ref, controls,
    //       decisions, stateRefs?}}, a part (an icon's drawing, a video's controls) carrying its own parent and tag, or
    //       named '<node>.<part>' after its owner; $byId is the structure's nodes by id
    // Post: returns $nodes with each node's keyboard looks in its style and stateRefs, and each value added as a
    //       decision after its others ({breakpoint: the state key, group, value, rule}); each node it rings also names
    //       that ring, 'focusRing': 'outside' or 'inside' as its ring is, or for a control over a video or a picture
    //       the Registry::MEDIA_RING_NAMES name of that side; each node that draws the picture its buttons sit on
    //       records 'media' true
    public static function apply(Registry $registry, array $nodes, array $byId): array
    {
        [$parent, $order, $focusable, $holders, $inside, $media, $pictured] = self::facts($registry, $nodes, $byId);
        foreach ($nodes as $id => $node) {
            $id = (string) $id;
            [$style, $refs, $added] = KeyboardLooks::apply($registry, $node['style'], $node['stateRefs'] ?? [], [
                'focusable' => isset($focusable[$id]),
                'holder' => isset($holders[$id]),
                'inside' => $inside[$id],
                'styled' => ($byId[$id]['role'] ?? null) === 'button',
                'media' => isset($media[$id]),
                'corners' => isset($focusable[$id]) ? self::corners($id, $nodes, $byId, $parent, $order) : [],
            ]);
            $nodes[$id]['style'] = $style;
            if (isset($pictured[$id])) {
                $nodes[$id]['media'] = true;
            }
            if (isset($focusable[$id]) && ($byId[$id]['role'] ?? null) !== 'button') {
                $side = $inside[$id] ? 'inside' : 'outside';
                $nodes[$id]['focusRing'] = isset($media[$id]) ? (string) array_search($side, Registry::MEDIA_RING_NAMES, true) : $side;
            }
            if (isset($focusable[$id])) {
                $parentId = $parent($id);
                $parentStyle = $parentId !== null ? ($nodes[$parentId]['style'] ?? []) : [];
                $overlapsSiblings = in_array('-px', (array) ($parentStyle['spaceX'] ?? []), true) || in_array('-px', (array) ($parentStyle['spaceY'] ?? []), true);
                if (isset($byId[$id]['tab']['trigger']) || $overlapsSiblings) {
                    $z = $nodes[$id]['style']['zIndex'] ?? null;
                    $zMap = is_array($z) ? $z : ($z === null ? [] : ['base' => $z]);
                    if (!isset($zMap['focus'])) {
                        $zMap['focus'] = '10';
                        $nodes[$id]['style']['zIndex'] = $zMap;
                        $nodes[$id]['decisions'][] = ['breakpoint' => 'focus', 'group' => 'zIndex', 'value' => '10', 'rule' => 'keyboard.ring', 'figma' => null, 'measure' => null, 'delta' => null];
                    }
                }
            }
            if ($refs !== []) {
                $nodes[$id]['stateRefs'] = $refs;
            }
            foreach ($added as [$key, $group, $value, $rule]) {
                $nodes[$id]['decisions'][] = ['breakpoint' => $key, 'group' => $group, 'value' => $value, 'rule' => $rule, 'figma' => null, 'measure' => null, 'delta' => null];
            }
        }

        return $nodes;
    }

    // Pre:  as apply()'s, $nodes with their keyboard looks; $issues the translation's
    // Post: for each focusable node whose ring the Brand draws in a solid colour, the ink-accent of the tone in force
    //       (the nearest ground of it or its ancestors, else page; Vocabulary::groundInk()), the ring's backdrop is
    //       found (backdrop()): what paints under it, from the node itself for a ring drawn inside, else from its
    //       parent (a button's ring is its style preset's, drawn outside). Where that paints an opaque solid colour or
    //       gradient stop, at a breakpoint the focusable shows, on which the ring reads under RING_RATIO, the backdrop
    //       gets the warning contract.ground (C22 · S2), once, naming its lowest colour, the focusables, and the tones
    //       whose ring reads on every colour it paints. An image, a translucent fill or the page is left to Verify's
    //       pixels (CONTRACTS §8), and a control over a video or a picture draws the media ring, one of whose two
    //       tones reads 4.5:1 on any colour (WCAG technique C40)
    public static function grounds(Vocabulary $vocabulary, array $nodes, array $byId, Issues $issues): void
    {
        [$parent, , $focusable, , $inside, $media] = self::facts($vocabulary->registry(), $nodes, $byId);
        $found = [];
        foreach (array_keys(array_diff_key($focusable, $media)) as $id) {
            $id = (string) $id;
            $tone = 'page';
            for ($up = $id; $up !== null; $up = $parent($up)) {
                if (is_string($nodes[$up]['style']['ground'] ?? null)) {
                    $tone = $nodes[$up]['style']['ground'];
                    break;
                }
            }
            $ring = $vocabulary->groundInk($tone, self::RING_INK);
            $backdrop = $ring === null ? null : self::backdrop($id, $inside[$id] && ($byId[$id]['role'] ?? null) !== 'button', $byId, $parent);
            if ($backdrop === null) {
                continue;
            }
            [$under, $colours] = $backdrop;
            $worst = null;
            foreach ($colours as [$hex, $bp]) {
                $ratio = Contrast::ratio($ring, $hex);
                $worst = $worst === null || $ratio < $worst[0] ? [$ratio, $hex, $bp] : $worst;
            }
            if ($worst !== null && $worst[0] < self::RING_RATIO) {
                $hit = $found[$under] ?? null;
                if ($hit === null || $worst[0] < $hit['ratio']) {
                    $hit = ['ratio' => $worst[0], 'colour' => $worst[1], 'breakpoint' => $worst[2], 'tone' => $tone, 'ring' => $ring, 'colours' => array_column($colours, 0), 'focusables' => $hit['focusables'] ?? []];
                }
                $hit['focusables'][] = $id;
                $found[$under] = $hit;
            }
        }
        foreach ($found as $id => $hit) {
            $label = (string) ($byId[$id]['label'] ?? $id);
            $reads = array_values(array_filter(BrandGrounds::TONES, static function (string $tone) use ($vocabulary, $hit): bool {
                $ink = $vocabulary->groundInk($tone, self::RING_INK);

                return $ink !== null && array_filter($hit['colours'], static fn (string $hex): bool => Contrast::ratio($ink, $hex) < self::RING_RATIO) === [];
            }));
            $named = array_map(static fn (string $tone): string => ucfirst($tone), $reads);
            $fix = $reads === []
                ? "No Background tone's ring reads on {$hit['colour']}: paint “{$label}” a colour one of them reads on, or draw its focusable elements on their own fill."
                : "Set the «Ground» mode of “{$label}” to the tone of its fill (" . implode(' or ', $named) . '), in every version.';
            // Floored, so the ratio a message names never reads as passing when it does not.
            $floored = floor($hit['ratio'] * 100) / 100;
            $ratio = Numbers::format($floored);
            $issues->add('contract.ground', Issues::WARNING, $id, "C22 · S2: “{$label}” paints {$hit['colour']}, on which the keyboard ring ({$hit['tone']}'s ink-accent, {$hit['ring']}) reads {$ratio}:1, under " . Numbers::format(self::RING_RATIO) . ':1. ' . $fix, [
                'colour' => $hit['colour'], 'ring' => $hit['ring'], 'tone' => $hit['tone'], 'ratio' => $floored, 'breakpoint' => $hit['breakpoint'], 'focusables' => $hit['focusables'], 'tones' => $reads,
            ] + Declarations::cite('C22', 'S2', $fix));
        }
    }

    // Pre:  as apply()'s
    // Post: returns [parent (a node's parent id, or null), the breakpoint keys narrowest first, focusable {<id>: true},
    //       holders {<id>: true} (a box that holds a focusable), inside {<id>: bool}: whether a node is within or on a
    //       scroller, or a dialog, or is a focusable a clipping box would cut (cut()), media {<id>: true}: a focusable
    //       no style preset dresses that is a play control (C17), a part whose owner, its nearest structure node up
    //       its name, is a video slot, an image or a box with background media (Placement::hasMedia()), or one whose
    //       ring sits on a picture (over()), pictured {<id>:
    //       true}: a node that draws the picture a button inside it sits on, when every button inside it sits on one]
    private static function facts(Registry $registry, array $nodes, array $byId): array
    {
        // A part a fragment declares (the image fragment's video nodes) carries no parent: its owner is the node its
        // name extends, '<node>.<part>' (CONTRACTS §4).
        $parent = static fn (string $id): ?string => $nodes[$id]['parent'] ?? $byId[$id]['parent'] ?? (str_contains($id, '.') ? substr($id, 0, (int) strrpos($id, '.')) : null);
        $tag = static fn (string $id): string => (string) ($nodes[$id]['tag'] ?? $byId[$id]['tag'] ?? '');
        $order = array_column($registry->breakpoints(), 'key');
        $focusable = [];
        $holders = [];
        $scrollers = [];
        foreach ($nodes as $id => $node) {
            $id = (string) $id;
            if (Registry::takesControlState('focus', (string) $node['profile'], $tag($id), isset($byId[$id]) && Focusable::declared($byId[$id]))) {
                $focusable[$id] = true;
                for ($up = $parent($id); $up !== null; $up = $parent($up)) {
                    $holders[$up] = true;
                }
            }
            if (self::scrolls($node['style'])) {
                $scrollers[$id] = true;
            }
        }
        $inside = [];
        foreach (array_keys($nodes) as $id) {
            $id = (string) $id;
            $in = isset($scrollers[$id]) || $tag($id) === 'dialog';
            for ($up = $parent($id); $up !== null && !$in; $up = $parent($up)) {
                $in = isset($scrollers[$up]);
            }
            $inside[$id] = $in || (isset($focusable[$id]) && self::cut($id, $nodes, $byId, $parent, $order));
        }
        $media = [];
        foreach (array_keys($focusable) as $id) {
            $id = (string) $id;
            // Up the name, not the parent: a layer's pause control sits in the layer's parent (Translator::background()).
            $owner = $id;
            while (!isset($byId[$owner]) && str_contains($owner, '.')) {
                $owner = substr($owner, 0, (int) strrpos($owner, '.'));
            }
            $part = $owner !== $id && (isset($byId[$owner]['video']) || ($byId[$owner]['role'] ?? null) === 'image' || (isset($byId[$owner]) && Placement::hasMedia($byId[$owner])));
            if (($byId[$id]['role'] ?? null) !== 'button' && (isset($byId[$id]['play']) || $part)) {
                $media[$id] = true;
            }
        }
        // A ring on a photo or a video: one no style preset dresses draws the media ring itself; a button's is its
        // style's, which draws it under Focus over an image inside the element its picture's node marks. That mark
        // reaches every button inside, so it is made only where each of them sits on a picture.
        $over = [];
        foreach (array_keys(array_diff_key($focusable, $media)) as $id) {
            $id = (string) $id;
            $button = ($byId[$id]['role'] ?? null) === 'button';
            $holder = self::over($id, $inside[$id] && !$button, $byId, $parent);
            if ($holder !== null && $button) {
                $over[$id] = $holder;
            } elseif ($holder !== null) {
                $media[$id] = true;
            }
        }
        $within = static function (string $id, string $holder) use ($parent): bool {
            for ($up = $parent($id); $up !== null; $up = $parent($up)) {
                if ($up === $holder) {
                    return true;
                }
            }

            return false;
        };
        $buttons = array_filter(array_keys($focusable), static fn (string|int $id): bool => ($byId[(string) $id]['role'] ?? null) === 'button');
        $pictured = [];
        foreach (array_unique($over) as $holder) {
            $inHolder = array_filter($buttons, static fn (string|int $id): bool => $within((string) $id, $holder));
            if (array_diff($inHolder, array_keys($over)) === []) {
                $pictured[$holder] = true;
            }
        }

        return [$parent, $order, $focusable, $holders, $inside, $media, $pictured];
    }

    // Pre:  $id is a focusable structure node, or a part (its owner's boxes stand for its own); $self whether its
    //       ring is drawn inside it; $byId the structure's nodes by id in document order; $parent gives a node's parent
    // Post: returns [the id of what paints under the ring, its painted() colours], or null when nothing in the
    //       component does (the page): the first layer under it (under()) that paints, or a sibling laid under it
    //       that paints nothing itself but holds what does, which is left to the pixels ([])
    private static function backdrop(string $id, bool $self, array $byId, \Closure $parent): ?array
    {
        foreach (self::under($id, $self, self::boxes($id, $byId, $parent), $byId, $parent) as [$at, $bps, $in]) {
            if (($colours = self::painted($byId[$at] ?? [], $bps)) !== null) {
                return [$at, $colours];
            }
            if ($in !== null && self::holds($at, $bps, $byId)) {
                return [$at, []];
            }
        }

        return null;
    }

    // Pre:  as backdrop()'s
    // Post: returns the node that draws the picture its ring sits on at every breakpoint it shows, or null. At each,
    //       the first layer under it (under()) that paints, past those that paint only translucent colours, is a
    //       picture (picture()), and the same node draws it at each: the parent a picture layer is laid in under the
    //       branch (S7), or the node whose own image fill it is (J6), the element Build draws it in. An opaque colour,
    //       a sibling laid under it that paints nothing itself but holds what does (left to the pixels, as backdrop()
    //       leaves it) or the page is none
    private static function over(string $id, bool $self, array $byId, \Closure $parent): ?string
    {
        $drawn = [];
        foreach (self::boxes($id, $byId, $parent) as $bp => $box) {
            $bp = (string) $bp;
            $holder = null;
            foreach (self::under($id, $self, [$bp => $box], $byId, $parent) as [$at, , $in]) {
                if (self::picture($byId[$at] ?? [], $bp)) {
                    $holder = $in ?? $at;
                    break;
                }
                $colours = self::painted($byId[$at] ?? [], [$bp]);
                if ($colours === []) {
                    // Translucent: the picture shows through it.
                    continue;
                }
                if ($colours !== null || ($in !== null && self::holds($at, [$bp], $byId))) {
                    break;
                }
            }
            if ($holder === null) {
                return null;
            }
            $drawn[$holder] = true;
        }

        return count($drawn) === 1 ? (string) array_key_first($drawn) : null;
    }

    // Pre:  $id is a structure node, or a part; $byId the structure's nodes by id; $parent gives a node's parent
    // Post: returns its boxes {breakpoint: box} at the breakpoints it shows, a part its owner's (the nearest node up
    //       with a size)
    private static function boxes(string $id, array $byId, \Closure $parent): array
    {
        $own = $id;
        while (!isset($byId[$own]['size']) && $parent($own) !== null) {
            $own = (string) $parent($own);
        }

        return array_filter(array_map(static fn (array $size): ?array => $size['box'] ?? null, $byId[$own]['size'] ?? []));
    }

    // Pre:  as backdrop()'s; $boxes the focusable's boxes it is read at (boxes())
    // Post: returns the layers under its ring, nearest first, each [a node, the breakpoints of $boxes it lies under it
    //       at, the parent it is laid in under the branch, or null for the node itself or a parent]: the node itself
    //       when $self, then at each level up the earlier siblings of the branch that lie under it (absolute,
    //       overlapping its box at a breakpoint it shows: a background or decoration outside the flow,
    //       DESIGN-CONTRACT S7), the topmost first, then the parent
    private static function under(string $id, bool $self, array $boxes, array $byId, \Closure $parent): array
    {
        $shown = array_keys($boxes);
        $layers = $self ? [[$id, $shown, null]] : [];
        for ($branch = $id, $up = $parent($id); $up !== null; $branch = $up, $up = $parent($up)) {
            $siblings = array_keys(array_filter($byId, static fn (array $node): bool => ($node['parent'] ?? null) === $up));
            $earlier = array_slice($siblings, 0, max(0, (int) array_search($branch, $siblings, true)));
            foreach (array_reverse($earlier) as $sibling) {
                $node = $byId[$sibling];
                $lies = array_keys(array_filter($boxes, static fn (array $box, string|int $bp): bool => ($node['size'][$bp]['absolute'] ?? false) && isset($node['size'][$bp]['box']) && self::overlaps($box, $node['size'][$bp]['box']), ARRAY_FILTER_USE_BOTH));
                if ($lies !== []) {
                    $layers[] = [(string) $sibling, $lies, $up];
                }
            }
            $layers[] = [$up, $shown, null];
        }

        return $layers;
    }

    // Pre:  $id is a structure node; $bps breakpoint keys; $byId the structure's nodes by id
    // Post: returns whether a node within it paints at one of $bps (painted())
    private static function holds(string $id, array $bps, array $byId): bool
    {
        foreach ($byId as $below) {
            for ($at = $below['parent'] ?? null; $at !== null; $at = $byId[$at]['parent'] ?? null) {
                if ($at === $id && self::painted($below, $bps) !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $node is a structure node, or []; $bp a breakpoint key
    // Post: returns whether it draws a picture at $bp, a layer Build draws behind what lies over it: an image, a video
    //       slot, or an image fill (a container's background media, J6)
    private static function picture(array $node, string $bp): bool
    {
        return ($node['role'] ?? null) === 'image' || isset($node['video'])
            || array_filter($node['paint'][$bp]['fills'] ?? [], static fn (array $fill): bool => ($fill['type'] ?? null) === 'image' && (float) ($fill['opacity'] ?? 1) > 0) !== [];
    }

    // Pre:  $a and $b are boxes {x, y, w, h}
    // Post: returns whether they share more than Box::SLACK of area along both axes
    private static function overlaps(array $a, array $b): bool
    {
        return min($a['x'] + $a['w'], $b['x'] + $b['w']) - max($a['x'], $b['x']) > Box::SLACK
            && min($a['y'] + $a['h'], $b['y'] + $b['h']) - max($a['y'], $b['y']) > Box::SLACK;
    }

    // Pre:  $node is a structure node, or []; $shown the breakpoints a focusable shows at
    // Post: returns null when it paints nothing at any of $shown; else [[hex, breakpoint]] of its opaque solid fills and
    //       gradient stops at each of them where it paints no image, [] when it paints only an image (an image layer,
    //       or a fill above its colours) or translucent colours, which the pixels judge
    private static function painted(array $node, array $shown): ?array
    {
        $colours = [];
        $paints = ($node['role'] ?? null) === 'image' && array_intersect($shown, array_keys($node['size'] ?? [])) !== [];
        foreach (array_intersect_key($node['paint'] ?? [], array_flip($shown)) as $bp => $paint) {
            $fills = array_values(array_filter($paint['fills'] ?? [], static fn (array $fill): bool => (float) ($fill['opacity'] ?? 1) > 0));
            $paints = $paints || $fills !== [];
            if (($node['role'] ?? null) === 'image' || array_filter($fills, static fn (array $fill): bool => ($fill['type'] ?? null) === 'image') !== []) {
                continue;
            }
            foreach ($fills as $fill) {
                $stops = match ($fill['type'] ?? null) {
                    'solid' => [$fill],
                    'gradient' => $fill['stops'] ?? [],
                    default => [],
                };
                foreach ($stops as $stop) {
                    if ((float) ($stop['opacity'] ?? 1) >= Numbers::OPAQUE && is_string($stop['hex'] ?? null)) {
                        $colours[] = [strtolower(substr($stop['hex'], 0, 7)), (string) $bp];
                    }
                }
            }
        }

        return $paints ? $colours : null;
    }

    // Pre:  $id is a node of $nodes; $byId the structure's nodes by id; $parent gives a node's parent; $order the
    //       breakpoint keys, narrowest first
    // Post: returns whether, at a breakpoint it shows, its structure box reaches within Box::SLACK of an edge of an
    //       ancestor that clips along that edge's axis there (clipsAt()): that box would cut a ring drawn outside it. A
    //       part has no structure box and keeps the side its fragment declares
    private static function cut(string $id, array $nodes, array $byId, \Closure $parent, array $order): bool
    {
        foreach ($byId[$id]['size'] ?? [] as $bp => $size) {
            $box = $size['box'] ?? null;
            for ($up = $parent($id); $box !== null && $up !== null; $up = $parent($up)) {
                $frame = $byId[$up]['size'][$bp]['box'] ?? null;
                if ($frame === null || !isset($nodes[$up])) {
                    continue;
                }
                [$top, $right, $bottom, $left] = Box::gaps($box, $frame);
                if ((self::clipsAt($nodes[$up]['style'], 'overflowX', (string) $bp, $order) && min($left, $right) <= Box::SLACK)
                    || (self::clipsAt($nodes[$up]['style'], 'overflowY', (string) $bp, $order) && min($top, $bottom) <= Box::SLACK)) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  as cut()'s
    // Post: returns the radius groups of the nearest ancestor that sets one (a borderRadius group other than none or
    //       0), when at every breakpoint both show, at least one, $id's structure box equals that ancestor's within
    //       Box::SLACK on every side, and it clips along no axis the ancestor does not; and $id paints nothing
    //       (paints()). Its radius then draws no pixel at rest, and its ring follows the box's corners instead of
    //       drawing square ones past them or cut by them. Else [], and always for a part, which has no structure box
    private static function corners(string $id, array $nodes, array $byId, \Closure $parent, array $order): array
    {
        if (!isset($byId[$id]['size']) || self::paints($byId[$id])) {
            return [];
        }
        for ($up = $parent($id); $up !== null; $up = $parent($up)) {
            $around = $nodes[$up]['style'] ?? [];
            $radius = array_filter($around, static fn (mixed $value, string|int $group): bool => str_starts_with((string) $group, 'borderRadius') && array_diff((array) $value, ['none', '0']) !== [], ARRAY_FILTER_USE_BOTH);
            if ($radius === []) {
                continue;
            }
            $compared = false;
            foreach ($byId[$id]['size'] as $bp => $size) {
                $box = $size['box'] ?? null;
                $frame = $byId[$up]['size'][$bp]['box'] ?? null;
                if ($box === null || $frame === null) {
                    continue;
                }
                [$top, $right, $bottom, $left] = Box::gaps($box, $frame);
                if (max(abs($top), abs($right), abs($bottom), abs($left)) > Box::SLACK) {
                    return [];
                }
                foreach (['overflowX', 'overflowY'] as $axis) {
                    if (self::clipsAt($nodes[$id]['style'], $axis, (string) $bp, $order) && !self::clipsAt($around, $axis, (string) $bp, $order)) {
                        return [];
                    }
                }
                $compared = true;
            }

            return $compared ? $radius : [];
        }

        return [];
    }

    // Pre:  $node is a structure node
    // Post: returns whether it paints at some breakpoint, where a radius would show: a fill or a stroke that is not
    //       transparent, an effect, or an image, as Verify reads a node that paints (fidelity.js edgeChecks())
    private static function paints(array $node): bool
    {
        if (($node['role'] ?? null) === 'image') {
            return true;
        }
        $shown = static fn (array $paint): bool => (float) ($paint['opacity'] ?? 1) > 0;
        foreach ($node['paint'] ?? [] as $paint) {
            if (array_filter($paint['fills'] ?? [], $shown) !== [] || array_filter($paint['strokes'] ?? [], $shown) !== [] || ($paint['effects'] ?? []) !== []) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $style is a node's style; $axis is overflowX or overflowY; $bp one of $order, the breakpoint keys narrowest
    //       first
    // Post: returns whether it clips along that axis at $bp (hidden or clip): the axis's own group where it sets one
    //       there, else overflow, as the axis's class overrides the shorthand's
    private static function clipsAt(array $style, string $axis, string $bp, array $order): bool
    {
        return in_array(self::valueAt($style[$axis] ?? null, $bp, $order) ?? self::valueAt($style['overflow'] ?? null, $bp, $order), ['hidden', 'clip'], true);
    }

    // Pre:  $value is a group's value (a value, a responsive map or null); $bp one of $order
    // Post: returns its value at $bp, mobile-first: a map's at the widest of its breakpoints up to $bp, null if none
    private static function valueAt(string|array|null $value, string $bp, array $order): ?string
    {
        if (!is_array($value)) {
            return $value;
        }
        $at = null;
        foreach ($order as $key) {
            $at = isset($value[$key]) ? (string) $value[$key] : $at;
            if ($key === $bp) {
                break;
            }
        }

        return $at;
    }

    // Pre:  $style is a node's style
    // Post: returns whether it scrolls at some breakpoint (overflow, overflowX or overflowY auto or scroll)
    private static function scrolls(array $style): bool
    {
        foreach (['overflow', 'overflowX', 'overflowY'] as $group) {
            if (array_intersect((array) ($style[$group] ?? []), ['auto', 'scroll']) !== []) {
                return true;
            }
        }

        return false;
    }
}
