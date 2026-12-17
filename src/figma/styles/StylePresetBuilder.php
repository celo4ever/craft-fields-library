<?php

namespace celo4ever\fieldslibrary\figma\styles;

use celo4ever\fieldslibrary\brand\TextTokens;
use celo4ever\fieldslibrary\controls\KeyboardLooks;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\build\Icons;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\toolkit\Numbers;
use celo4ever\fieldslibrary\figma\translate\Mapping;
use celo4ever\fieldslibrary\figma\translate\Lengths;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\figma\translate\Vocabulary;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\render\StyleIcons;

/**
 * Style presets from a Figma set (docs/figma/J8-STYLES.md, CONTRACTS.md §10): each Style option of a button or link
 * component set becomes one preset of the library's button-style or link-style component, and one map.json entry
 * that points its instances at it. Each option runs through the importer's own Interpret (its versions and hover)
 * and Translate (the foundations' declarations), then onto the style component's one node by the set's declared
 * anatomy (DESIGN-CONTRACT F2), every value Translate's:
 * - the root's box groups and the text «Label»'s text groups, the label's component hover becoming the node's
 *   hover;
 * - a text style's size at each mode's breakpoint, so the style follows the page as Figma's instances follow
 *   their version's mode; and without a Tablet version the set's Desktop applies from md, since a host's
 *   Tablet is built from its Desktop and keeps its Desktop instances (the Footer's Tablet links);
 * - a link's rectangle «Underline» as a bottom border of its height (Translate's exact length) in its colour
 *   variable, plus a bottom padding of the root's gap (its spacing variable), on an inline block: Figma's label,
 *   gap and bar exactly.
 * - an icon (C15: an instance of a component that declares `CMS: icon`) beside the «Label» in the root's row: the
 *   style's «Icon» element (docs/specs/P13-STYLE-ICON.md), its drawing the style's own icon option at the instance's
 *   size, its own style Translate's (its size, its colour), first in the row when it comes before the label, the
 *   root's gap the space between them; and, when the set's hover is a Smart animate that moves the icon's layers
 *   (another variant of its icon set, the same layers moved by one distance), that move under the button's hover,
 *   timed by the prototype. A style without an icon hides its «Icon».
 * - the library's keyboard looks, which a design draws none of (DESIGN-CONTRACT; KeyboardLooks): each hover's
 *   keyboard twin, the Brand's focus ring and, for a button, its press.
 * A link's line drawn any other way, or an «Underline» out of its anatomy, is the error contract.button (C5 · F2);
 * a layer the anatomy does not declare otherwise is left out with a warning, and the groups the style node does
 * not allow are left out and reported. The caller checks the foundations (Pipeline::styles()). Pure.
 *
 * @internal
 */
final class StylePresetBuilder
{
    public const SCHEMA = 'figma-styles-presets@1';

    // Style component handle => its root node.
    public const COMPONENTS = ['button-style' => 'button', 'link-style' => 'link'];

    // The node of a style's icon element (P13).
    public const ICON = 'icon';

    // The Smart animate transition: Figma interpolates the layers of the same name between two looks.
    private const SMART_ANIMATE = 'SMART_ANIMATE';

    // The style component of each role a set's description declares (C5).
    private const ROLE_COMPONENTS = [CmsDeclaration::BUTTON => 'button-style', CmsDeclaration::LINK => 'link-style'];

    // The variant property that names the styles.
    private const STYLE_PROPERTY = '/^(style|variant|type)$/i';

    // The anatomy a style set declares (DESIGN-CONTRACT F2): its label is the text layer «Label», and a link's line
    // the rectangle layer «Underline».
    public const LABEL = 'Label';

    public const UNDERLINE = 'Underline';

    // The rule and step a style set's anatomy cites.
    private const RULE = 'C5';

    private const STEP = 'F2';

    // The groups a text gives the style node (the label's), the rest coming from the root. An auto-width label does
    // not wrap (textWrap nowrap), which the root's text then keeps.
    private const TEXT_GROUPS = ['textColor', 'textSize', 'textStyle', 'textScale', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform', 'textAlign', 'textWrap'];

    // The registry sections whose groups a «Label» or an «Underline» paints with (opacity is a visibility group):
    // what they set there and the style does not take is reported (styles.group.dropped). Their layout, sizing and
    // per-breakpoint visibility are the fragment's.
    private const LOOK_SECTIONS = ['background', 'border', 'effects', 'typography', 'visibility'];

    // The root's layout groups the button and link fragments draw themselves.
    private const FRAGMENT_GROUPS = ['containerDisplay', 'flexDirection', 'alignItems', 'justifyContent', 'gap', 'gapX', 'gapY', 'flexWrap', 'visibility'];

    // Pre:  $snapshot is a figma-snapshot@1 of a component set with style properties (every variant property
    //       but its roles, Versions::styleProperties()), from the file of $foundations (the Brand's Figma foundations, as
    //       FoundationsCheck::reads() checks); $component a COMPONENTS key; $allowed the groups each node of the style
    //       takes (node id => ComponentDefinition::allowedGroups(): its root's, its «Icon»'s); $options the
    //       component's default options
    // Post: returns {schema, component, set, specimens [{preset, variant}: the variant each preset was read from, which
    //       figma-verify measures it against], presets [import payload entries], map {<key>: {component, preset,
    //       name, status}}, issues}: one preset per combination of style options the set's variants hold
    //       (Style × Size), named after its main property's option (the one named as STYLE_PROPERTY, else the
    //       first) and every other option that is not its property's first, the default ('Button · Primary',
    //       'Button · Primary · Small'), after $system when given ('Area · Button · Primary': another design
    //       system's styles keep their own presets); its handle the name's kebab case and its uid
    //       StableUid::forFigmaImport(<component>, <handle>); its map key Mapping::styleKey() in the snapshot's file
    //       (Mapping::scoped()), its entry naming the set's node; the error styles.set.duplicate when $mapping holds
    //       an entry of the set's name in the file from another set (Mapping::setNodes()), whatever its styles; the issues are Translate's
    //       warnings and errors and the anatomy's, each named after its preset; $read reads the set's workspace files (Extract's icons/, for a declared icon's drawing);
    //       writes nothing
    public static function build(array $snapshot, string $component, array $allowed, array $options, Vocabulary $vocabulary, array $foundations, ?Mapping $mapping = null, ?string $system = null, ?\Closure $read = null): array
    {
        $fileKey = isset($snapshot['source']['fileKey']) && is_string($snapshot['source']['fileKey']) ? $snapshot['source']['fileKey'] : null;
        $prefix = $system === null || trim($system) === '' ? [] : [trim($system)];
        $issues = new Issues();
        $node = self::COMPONENTS[$component] ?? throw new \InvalidArgumentException("No style component {$component}.");
        $set = (string) $snapshot['root']['name'];
        $properties = Versions::styleProperties($snapshot['root']['properties'] ?? []);
        $main = self::styleProperty($properties) ?? array_key_first($properties);
        $interpreter = new Interpreter(self::versions($snapshot, $mapping), $mapping);
        $translator = new Translator($vocabulary, $foundations, $mapping);
        $allowedSet = array_flip($allowed[$node] ?? []);
        $iconSet = isset($allowed[self::ICON]) ? array_flip($allowed[self::ICON]) : null;
        $presets = [];
        $map = [];
        $specimens = [];
        $setNode = (string) $snapshot['root']['id'];
        foreach (self::combinations($snapshot, $properties) as $rank => [$variantId, $combination]) {
            $parts = $combination === [] ? [] : [$combination[$main]];
            foreach ($combination as $property => $option) {
                if ($property !== $main && $option !== ($properties[$property][0] ?? null)) {
                    $parts[] = $option;
                }
            }
            $name = implode(' · ', [...$prefix, $set, ...$parts]);
            $handle = Naming::kebab(implode(' ', [...$prefix, $set, ...$parts]), $variantId);
            $structure = $interpreter->interpret($snapshot, $handle, $name, [], $combination);
            $specimens[] = ['preset' => $handle, 'variant' => self::variantOf($snapshot, $structure)];
            $styles = $translator->translate($structure, false);
            foreach ($styles['issues'] as $issue) {
                if ($issue['severity'] !== Issues::INFO) {
                    $issues->add($issue['code'], $issue['severity'], $issue['node'], "{$name}: {$issue['message']}", $issue['data']);
                }
            }
            ['style' => $style, 'label' => $label, 'icon' => $icon, 'dropped' => $dropped] = self::merge($structure, $styles, $foundations, new Lengths($vocabulary), $component, $name, $issues);
            foreach ($dropped as [$layer, $group]) {
                $issues->add('styles.group.dropped', Issues::INFO, null, "{$name}: the «{$layer}» sets {$group}, which the style has no place for, so it is left out.", ['group' => $group, 'preset' => $handle, 'layer' => $layer]);
            }
            $own = $icon === null || $iconSet === null ? null : self::icon($icon, $label, $structure, $styles, $snapshot, $read, new Lengths($vocabulary), $name, $issues, $style);
            foreach (array_keys(array_diff_key($style, $allowedSet)) as $group) {
                $issues->add('styles.group.dropped', Issues::INFO, null, "{$name}: the {$component} node takes no {$group}, so it is left out.", ['group' => $group, 'preset' => $handle]);
            }
            $nodes = [$node => ['style' => array_intersect_key($style, $allowedSet)]];
            if ($iconSet !== null) {
                // The «Icon» element (P13): the set's icon, else hidden.
                $iconStyle = $own === null ? ['visibility' => 'hidden'] : $own['style'];
                foreach (array_keys(array_diff_key($iconStyle, $iconSet + ['visibility' => true])) as $group) {
                    $issues->add('styles.group.dropped', Issues::INFO, null, "{$name}: the icon takes no {$group}, so it is left out.", ['group' => $group, 'preset' => $handle]);
                }
                $nodes[self::ICON] = ['style' => $iconStyle];
            }
            $nodes = self::keyboardLooks($vocabulary->registry(), $component, $nodes, $allowed);
            $uid = StableUid::forFigmaImport($component, $handle);
            $presets[] = [
                'component' => $component,
                'variant' => 'default',
                'handle' => $handle,
                'name' => $name,
                'uid' => $uid,
                'sortOrder' => 100 + $rank,
                'isDefault' => false,
                'settings' => ['nodes' => $nodes, 'toggles' => [], 'options' => ($own['options'] ?? []) + $options, 'refs' => [], 'samples' => []],
            ];
            $map[Mapping::scoped($fileKey, Mapping::styleKey($set, $combination))] = ['component' => $component, 'preset' => $uid, 'name' => $name, 'status' => 'proposed', 'node' => $setNode];
        }
        // Another set of this name, whatever its styles: shared ones it would take, the others withStyles() drops.
        $other = array_values(array_diff($mapping?->setNodes($set) ?? [], [$setNode]))[0] ?? null;
        if ($other !== null) {
            $issues->add('styles.set.duplicate', Issues::ERROR, null, "Another component set named “{$set}” in this Figma file (node {$other}) was imported already: its map.json entries and style presets would be this set's, so it would lose them. Rename one of the two sets in Figma.", ['set' => $set, 'node' => $other]);
        }

        return ['schema' => self::SCHEMA, 'component' => $component, 'set' => $set, 'presets' => $presets, 'map' => $map, 'specimens' => $specimens, 'issues' => $issues->all()];
    }

    // Pre:  $nodes are a $component style preset's nodes (node id => ['style' => registry style]): its root
    //       (COMPONENTS[$component]) and its ICON when it has one; $allowed the groups each node takes (node id => groups)
    // Post: returns $nodes with the library's keyboard looks (KeyboardLooks::apply()), each node keeping only the
    //       groups it takes, the icon its visibility too: the root, the button or link a visitor focuses, its hover
    //       twins and focus rings (the Brand's, and the media ring over an image), and a button style's press; the icon
    //       its hover twins. A design draws no keyboard-focus look (DESIGN-CONTRACT), so a style takes the library's,
    //       as a shipped style has it, with no report, as no design value is lost; the one rule for a style made from
    //       Figma, the bench's frozen ones included
    public static function keyboardLooks(Registry $registry, string $component, array $nodes, array $allowed): array
    {
        $root = self::COMPONENTS[$component] ?? throw new \InvalidArgumentException("No style component {$component}.");
        foreach ($nodes as $id => $node) {
            [$style] = KeyboardLooks::apply($registry, $node['style'] ?? [], [], $id === $root ? ['focusable' => true, 'press' => $component === 'button-style', 'styleRoot' => true] : []);
            $nodes[$id]['style'] = array_intersect_key($style, array_flip($allowed[$id] ?? []) + ($id === self::ICON ? ['visibility' => true] : []));
        }

        return $nodes;
    }

    // Pre:  $structure is the Interpret document of one style option of $snapshot's set
    // Post: returns the id of the variant it was read from (the option's, in its default state), by its image
    private static function variantOf(array $snapshot, array $structure): ?string
    {
        foreach ($snapshot['variants'] as $variant) {
            if (($variant['image'] ?? null) === ($structure['source']['image'] ?? false)) {
                return (string) $variant['nodeId'];
            }
        }

        return null;
    }

    // Pre:  $snapshot is a figma-snapshot@1 of a component set (or a standalone component)
    // Post: returns the style component its presets belong to, by what its description declares (C5,
    //       CmsDeclaration): CMS: button is button-style, CMS: link is link-style; null when it declares neither
    public static function componentFor(array $snapshot): ?string
    {
        $role = CmsDeclaration::buttonRole($snapshot['root']['description'] ?? null);

        return $role === null ? null : (self::ROLE_COMPONENTS[$role] ?? null);
    }

    // Pre:  $properties are the set's style properties (name => options), in the set's order
    // Post: returns each combination of their options that a variant holds, once, in the variants' order
    //       (property => option, in $properties' order), each [the node id of the first variant that holds it, it];
    //       [[the set's id, []]] for a set without variants
    private static function combinations(array $snapshot, array $properties): array
    {
        $out = [];
        foreach ($snapshot['variants'] as $variant) {
            $combination = [];
            foreach (array_keys($properties) as $property) {
                $combination[$property] = (string) ($variant['properties'][$property] ?? $properties[$property][0]);
            }
            if (!in_array($combination, array_column($out, 1), true)) {
                $out[] = [(string) $variant['nodeId'], $combination];
            }
        }

        return $out === [] ? [[(string) $snapshot['root']['id'], []]] : $out;
    }

    // Pre:  $properties is a snapshot root's variant properties (name => options)
    // Post: returns the name of its style property, or null when the set has none
    public static function styleProperty(array $properties): ?string
    {
        foreach (array_keys($properties) as $property) {
            if (preg_match(self::STYLE_PROPERTY, (string) $property) === 1) {
                return (string) $property;
            }
        }

        return null;
    }

    // Pre:  $structure and $styles are one style option's Interpret and Translate documents; $lengths decides
    //       numbers as Translate does; $name the option's preset name
    // Post: returns {style, label, icon, dropped}: the style node's style: the root's groups but the ones the
    //       fragments draw (a row as an inline flex row with its alignments, the main one as contentAlign, space
    //       between included), the «Label»'s text groups (its component hover as hover, its text style's sizes per mode
    //       without versions; a «Label» hidden in Figma drawn at size 0 with no gap, the info styles.label.hidden), and
    //       a link's «Underline» (underline()); the «Label» node and the icon node (anatomy(),
    //       null without one); dropped, [layer, group] of what the «Label» or the «Underline» paints with that the
    //       style takes no place for. The anatomy's issues are added to $issues, and a root the fragment cannot draw
    //       (a column, an alignment that changes per breakpoint) is the warning styles.layout.unsupported
    private static function merge(array $structure, array $styles, array $foundations, Lengths $lengths, string $component, string $name, Issues $issues): array
    {
        $root = $styles['nodes'][$structure['root']]['style'] ?? [];
        $style = array_diff_key($root, array_flip(self::FRAGMENT_GROUPS));
        // A button is Figma's row of label and icon: an inline flex row, its label placed in a box wider than it
        // (a minimum width) by the row's alignments, the cross one as alignItems and the main one as the
        // fragment's content alignment.
        if (($root['containerDisplay'] ?? null) === 'flex' && ($root['flexDirection'] ?? 'row') === 'row') {
            $style['containerDisplay'] = 'inline';
            if (isset($root['alignItems'])) {
                $style['alignItems'] = $root['alignItems'];
            }
            $justify = $root['justifyContent'] ?? null;
            if (is_array($justify) && count(array_unique($justify)) > 1) {
                $issues->add('styles.layout.unsupported', Issues::WARNING, $structure['root'], "{$name}: its content aligns otherwise per version in Figma, and a style has one alignment: it takes the narrowest version's.", ['group' => 'justifyContent', 'value' => $justify]);
            }
            $justify = is_array($justify) ? ($justify['base'] ?? null) : $justify;
            if (in_array($justify, ['center', 'end', 'between'], true)) {
                $style['contentAlign'] = $justify;
            }
        } elseif (($root['containerDisplay'] ?? null) === 'flex') {
            $issues->add('styles.layout.unsupported', Issues::WARNING, $structure['root'], "{$name}: its label and icon stack in a column in Figma, and the button and link fragments draw one row: they sit side by side.", ['group' => 'flexDirection', 'value' => $root['flexDirection'] ?? null]);
        }
        $dropped = [];
        [$label, $underline, $icon] = self::anatomy($structure, $component, $name, $issues);
        if ($label !== null) {
            $own = $styles['nodes'][$label['id']]['style'] ?? [];
            $text = array_intersect_key($own, array_flip(self::TEXT_GROUPS));
            $dropped = [...$dropped, ...self::lost('Label', array_diff_key($own, $text), $lengths)];
            foreach ($text as $group => $value) {
                $style[$group] = self::asOwnHover($value);
            }
            $sizes = self::modeSizes($text, $foundations);
            if ($sizes !== null) {
                $style['textSize'] = $sizes;
            }
            // The label's text values in the Brand's tokens, as Translate writes a text's (TextTokens).
            $style = TextTokens::convert($style, TextTokens::sectionModel($foundations))['style'] ?? $style;
            if (($label['shown'] ?? true) === false) {
                // An icon-only style (GitHub's mark): the label stays the link's name for screen readers, drawn at
                // size 0 with no space beside the icon, since a style has no label element to hide on its own.
                $style['textSize'] = '0px';
                $style['gap'] = '0';
                $issues->add('styles.label.hidden', Issues::INFO, $label['id'], "{$name}: its «Label» is hidden in Figma, so the style draws it at size 0, with no gap: the link keeps its name for screen readers.", ['layer' => $label['label']]);
            }
        }
        if ($underline !== null) {
            $own = $styles['nodes'][$underline['id']]['style'] ?? [];
            $style += self::underline($underline, $own, $styles['nodes'][$structure['root']]['decisions'] ?? [], $structure, $lengths);
            // The underline draws as a bottom border in its colour (underline()): its other paint has no place.
            $dropped = [...$dropped, ...self::lost('Underline', array_diff_key($own, ['bgColor' => true]), $lengths)];
        }

        return ['style' => $style, 'label' => $label, 'icon' => $icon, 'dropped' => $dropped];
    }

    // Pre:  $style is part of an anatomy layer's style; $lengths knows the registry
    // Post: returns [$layer, group] for each of its groups in LOOK_SECTIONS, the ones it paints with
    private static function lost(string $layer, array $style, Lengths $lengths): array
    {
        $out = [];
        foreach (array_keys($style) as $group) {
            if ($group !== 'visibility' && in_array($lengths->registry()->group($group)['section'] ?? null, self::LOOK_SECTIONS, true)) {
                $out[] = [$layer, $group];
            }
        }

        return $out;
    }

    // Pre:  $icon is the option's icon node and $label its «Label» node or null (anatomy()); $structure and $styles
    //       the option's documents; $snapshot the set's; $read reads its workspace files, or null; $lengths decides
    //       numbers as Translate does; $name the preset's name; $style the style root's style
    // Post: returns ['options' => ['icon' => drawing], 'style' => the «Icon» element's style] (P13): its drawing its
    //       component's (Extract's icons/) at the instance's size in its widest version, its colours currentColor
    //       (Icons::normalize()), canonical (StyleIcons::custom()); its style Translate's (its size, its colour, its
    //       look on the component's hover as the style hover), order 'first' when it comes before the «Label», and,
    //       when the set's hover is a Smart animate that moves it (moved()), translateX and translateY under the style
    //       hover, timed as the root's transition; and sets $style's gap to the root's (the space between label and
    //       icon). Null when it has no drawing (styles.icon.missing: the style hides its icon). Adds styles.icon.hover
    //       when the icon changes on hover in another way (another drawing, or a move without Smart animate)
    private static function icon(array $icon, ?array $label, array $structure, array $styles, array $snapshot, ?\Closure $read, Lengths $lengths, string $name, Issues $issues, array &$style): ?array
    {
        $path = $snapshot['icons'][$icon['icon'] ?? ''] ?? null;
        $svg = is_string($path) && $read !== null ? $read($path) : null;
        $size = [];
        foreach (Versions::BREAKPOINT_ORDER as $bp) {
            $size = $icon['size'][$bp]['box'] ?? $size;
        }
        $drawing = is_string($svg) && $size !== [] ? self::drawing($svg, (float) $size['w'], (float) $size['h']) : null;
        if ($drawing === null) {
            $issues->add('styles.icon.missing', Issues::WARNING, $icon['id'], "{$name}: the icon “{$icon['label']}” has no drawing: pull the set again, so Extract keeps its icon component's SVG. The style hides its icon.", ['layer' => $icon['label']]);

            return null;
        }
        $own = array_map(self::asStyleHover(...), $styles['nodes'][$icon['id']]['style'] ?? []);
        $byId = array_column($structure['nodes'], null, 'id');
        $order = array_flip($byId[$structure['root']]['children']);
        if ($label !== null && ($order[$icon['id']] ?? 0) < ($order[$label['id']] ?? 0)) {
            $own['order'] = 'first';
        }
        $root = $styles['nodes'][$structure['root']]['style'] ?? [];
        if (isset($root['gap'])) {
            $style['gap'] = $root['gap'];
        }
        $move = isset($icon['hover']) && !($icon['hover']['gone'] ?? false) ? self::moved($icon, $snapshot) : [0.0, 0.0];
        // A hover that leaves the drawing in place changes only its colour, which Translate gives as its textColor.
        if ($move === null || abs($move[0]) >= 0.005 || abs($move[1]) >= 0.005) {
            if ($move !== null && ($structure['hover']['transition']['type'] ?? null) === self::SMART_ANIMATE) {
                foreach (['translateX' => $move[0], 'translateY' => $move[1]] as $group => $px) {
                    $value = abs($px) < 0.005 ? null : $lengths->exactValue($group, $px);
                    if ($value !== null) {
                        $own[$group] = [Registry::STYLE_HOVER => $value];
                    }
                }
                // The move takes as long as the button's hover: the set's prototype animation, the root's transition;
                // a colour that changes with it moves as one, and Only what changes animates both.
                $own['transition'] = 'auto';
                foreach (['transitionDuration', 'transitionEase'] as $group) {
                    if (isset($root[$group])) {
                        $own[$group] = $root[$group];
                    }
                }
            } else {
                $issues->add('styles.icon.hover', Issues::WARNING, $icon['id'], "{$name}: the icon “{$icon['label']}” changes on hover in Figma other than by a Smart animate move of its layers (another drawing, or a move without Smart animate), which the style does not draw: it keeps its drawing at rest.", ['layer' => $icon['label']]);
            }
        }

        return ['options' => [self::ICON => $drawing], 'style' => $own];
    }

    // Pre:  $icon is an icon node with a hover look (Interpret's 'hover': another variant of its icon set, its
    //       figmaId in the hover variant); $snapshot the set's
    // Post: returns the distance [dx, dy] in px its drawing moves by on hover: the hover instance's offset in its
    //       variant root plus the one distance every layer of its drawing moves by inside it, when the hover
    //       instance holds the same layers (by name, in order) at the same sizes; null when they differ, a layer
    //       moves by another distance, or either instance is not in the snapshot
    private static function moved(array $icon, array $snapshot): ?array
    {
        $bp = $icon['hover']['breakpoint'];
        $rest = self::layer($snapshot, (string) ($icon['figmaId'][$bp] ?? ''));
        $hover = self::layer($snapshot, (string) $icon['hover']['figmaId']);
        if ($rest === null || $hover === null) {
            return null;
        }
        $restChildren = array_values(array_filter($rest['node']['children'] ?? [], 'is_array'));
        $hoverChildren = array_values(array_filter($hover['node']['children'] ?? [], 'is_array'));
        if (array_column($restChildren, 'name') !== array_column($hoverChildren, 'name')) {
            return null;
        }
        $box = static fn (array $node): array => $node['absoluteBoundingBox'] ?? ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 0];
        $at = static fn (array $node, array $origin): array => [(float) $box($node)['x'] - (float) $box($origin)['x'], (float) $box($node)['y'] - (float) $box($origin)['y']];
        [$ix, $iy] = $at($hover['node'], $hover['root']);
        [$rx, $ry] = $at($rest['node'], $rest['root']);
        $move = null;
        foreach ($restChildren as $k => $child) {
            $other = $hoverChildren[$k];
            if (abs((float) $box($child)['width'] - (float) $box($other)['width']) > 0.01 || abs((float) $box($child)['height'] - (float) $box($other)['height']) > 0.01) {
                return null;
            }
            [$cx, $cy] = $at($child, $rest['node']);
            [$hx, $hy] = $at($other, $hover['node']);
            $delta = [$hx - $cx, $hy - $cy];
            if ($move !== null && (abs($delta[0] - $move[0]) > 0.01 || abs($delta[1] - $move[1]) > 0.01)) {
                return null;
            }
            $move = $delta;
        }

        return [round(($move[0] ?? 0.0) + $ix - $rx, 2), round(($move[1] ?? 0.0) + $iy - $ry, 2)];
    }

    // Pre:  $id is a Figma layer id
    // Post: returns ['node' => the layer, 'root' => the variant root holding it] from the snapshot's variants' trees,
    //       or null when no variant holds it
    private static function layer(array $snapshot, string $id): ?array
    {
        $find = static function (array $node) use (&$find, $id): ?array {
            if ((string) ($node['id'] ?? '') === $id) {
                return $node;
            }
            foreach ($node['children'] ?? [] as $child) {
                $found = is_array($child) ? $find($child) : null;
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        };
        foreach ($snapshot['variants'] as $variant) {
            $found = $find($variant['tree']);
            if ($found !== null) {
                return ['node' => $found, 'root' => $variant['tree']];
            }
        }

        return null;
    }

    // Pre:  $value is a style value Translate decided for a node below a style set's root
    // Post: returns it with its component hover (Registry::COMPONENT_HOVER, alone or after a breakpoint) as the style
    //       hover: inside a style, the component is the button or link (P13)
    private static function asStyleHover(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $key => $entry) {
            $key = (string) $key;
            $out[preg_replace('/(^|:)' . Registry::COMPONENT_HOVER . '$/', '$1' . Registry::STYLE_HOVER, $key)] = $entry;
        }

        return $out;
    }

    // Pre:  $svg is an icon component's SVG as Figma exports it; $width and $height the instance's size in px
    // Post: returns it as a style's own icon: its colours currentColor, its size the instance's, canonical
    //       (StyleIcons::custom()); null when it is no SVG a style may draw
    private static function drawing(string $svg, float $width, float $height): ?string
    {
        $inline = Icons::normalize($svg);
        if ($inline === null) {
            return null;
        }
        $inline = (string) preg_replace('/\sclass="[^"]*"/', '', $inline, 1);
        $inline = (string) preg_replace('/^<svg\b/', '<svg width="' . Numbers::format($width) . '" height="' . Numbers::format($height) . '"', $inline);

        return StyleIcons::custom($inline);
    }

    // Pre:  $structure is one style option's Interpret document; $component a COMPONENTS key; $name its preset name
    // Post: returns [the «Label» node, the «Underline» node to draw, the icon node] (DESIGN-CONTRACT F2; the icon an
    //       instance of a component that declares CMS: icon, C15, in the root's row), each null when the option has
    //       none to read, and adds to $issues, each named after $name:
    //       - no text «Label»: the error contract.button (C5 · F2);
    //       - in a link, a shape other than the «Underline», or a label underlined as a text decoration: the error
    //         contract.button, since a link's line is its «Underline» and the importer does not guess one;
    //       - an «Underline» that is not a rectangle filling the width of the root's column right under the
    //         «Label» (no layer in the flow between them), with one solid fill, in a root without padding (CSS draws
    //         the border under the padding), or that shows only on hover: the error contract.button, and it is not
    //         drawn;
    //       - any other layer the anatomy does not declare (an icon frame, a second text): the warning
    //         styles.layer.dropped, and it is left out
    private static function anatomy(array $structure, string $component, string $name, Issues $issues): array
    {
        $link = $component === 'link-style';
        $rootId = $structure['root'];
        $label = null;
        $underline = null;
        $icon = null;
        foreach ($structure['nodes'] as $node) {
            if ($label === null && $node['role'] === 'text' && $node['label'] === self::LABEL) {
                $label = $node;
            } elseif ($link && $underline === null && $node['label'] === self::UNDERLINE) {
                $underline = $node;
            } elseif ($icon === null && $node['role'] === 'icon' && $node['parent'] === $rootId) {
                $icon = $node;
            }
        }
        if ($label === null) {
            self::contract($issues, null, "{$name}: C5 · F2: the set has no text layer «" . self::LABEL . '», which a button or link style takes its text from.', 'Name the label text layer «' . self::LABEL . '» (connected to the text property «' . self::LABEL . '») in every variant.');
        }
        foreach ($structure['nodes'] as $node) {
            if ($node['id'] === $rootId || $node['id'] === ($label['id'] ?? null) || $node['id'] === ($underline['id'] ?? null) || $node['id'] === ($icon['id'] ?? null)) {
                continue;
            }
            if ($link && $node['role'] === 'shape') {
                self::contract($issues, $node, "{$name}: C5 · F2: “{$node['label']}” is a shape in a link, whose line is the rectangle «" . self::UNDERLINE . '» alone: it is not drawn.', '“' . $node['label'] . '”: name the link\'s line «' . self::UNDERLINE . '» (a rectangle that fills the width under the «' . self::LABEL . '», its colour a variable), or remove the layer.');
            } else {
                $issues->add('styles.layer.dropped', Issues::WARNING, $node['id'], "{$name}: “{$node['label']}” is no part of a " . ($link ? 'link' : 'button') . '\'s anatomy (its «' . self::LABEL . '»' . ($link ? ' and «' . self::UNDERLINE . '»' : '') . '), so the style leaves it out.', ['layer' => $node['label']]);
            }
        }
        if ($link && $label !== null && in_array('underline', array_column($label['text'] ?? [], 'decoration'), true)) {
            self::contract($issues, $label, "{$name}: C5 · F2: the «" . self::LABEL . '» is underlined as a text decoration, whose offset is the font\'s: a link\'s line is the rectangle «' . self::UNDERLINE . '».', 'Remove the text decoration of the «' . self::LABEL . '» and draw the line as a rectangle «' . self::UNDERLINE . '» under it.');
        }
        if ($underline === null) {
            return [$label, null, $icon];
        }
        $byId = array_column($structure['nodes'], null, 'id');
        $root = $byId[$rootId];
        $wrong = [];
        if ($underline['role'] !== 'shape' || ($underline['shape'] ?? null) !== 'rectangle') {
            $wrong[] = 'is not a rectangle';
        }
        // The root's gap lies between the label and the underline only when nothing in the flow lies between them.
        $children = array_values(array_filter($root['children'], static fn (string $id): bool => !isset($byId[$id]['position'])));
        $at = array_search($underline['id'], $children, true);
        if ($label === null || $underline['parent'] !== $rootId || $at === false || $at === 0 || $children[$at - 1] !== $label['id']) {
            $wrong[] = 'is not the root\'s layer right after the «' . self::LABEL . '»';
        }
        foreach ($underline['size'] as $bp => $size) {
            $layout = $root['layout'][$bp] ?? [];
            if (($layout['mode'] ?? null) !== 'flex' || ($layout['direction'] ?? null) !== 'column') {
                $wrong[] = "is not in a vertical auto layout at {$bp}";
            }
            if (array_filter($layout['padding'] ?? [], static fn (float|int $p): bool => $p > 0) !== []) {
                $wrong[] = "has a root with padding at {$bp}, which CSS would draw the line under";
            }
            if ($size['h']['sizing'] !== 'fill' && $size['alignSelf'] !== 'stretch') {
                $wrong[] = "does not fill the width at {$bp}";
            }
            $fills = $underline['paint'][$bp]['fills'] ?? [];
            if (count($fills) !== 1 || $fills[0]['type'] !== 'solid') {
                $wrong[] = "is not painted with one solid colour at {$bp}";
            }
        }
        if ($underline['hoverOnly'] ?? false) {
            $wrong[] = 'shows only on hover, which a border does not';
        }
        if ($wrong === []) {
            return [$label, $underline, $icon];
        }
        $wrong = array_values(array_unique($wrong));
        self::contract($issues, $underline, "{$name}: C5 · F2: the «" . self::UNDERLINE . '» ' . implode(', ', $wrong) . ': it is not drawn.', 'Make the «' . self::UNDERLINE . '» a rectangle that fills the width right under the «' . self::LABEL . '» in the link\'s vertical auto layout, without padding, painted with one colour variable, its height the line\'s thickness and the gap its offset.');

        return [$label, null, $icon];
    }

    // Pre:  $node is the structure node the issue names, or null for the set
    // Post: the error contract.button (C5 · F2) is added to $issues with $message, its data the rule, the step,
    //       $fix (the instruction prepare.md gives) and the node's layer, in the widest version that has it
    private static function contract(Issues $issues, ?array $node, string $message, string $fix): void
    {
        $layers = $node['figmaId'] ?? [];
        $widest = array_values(array_intersect(array_reverse(Versions::BREAKPOINT_ORDER), array_keys($layers)))[0] ?? null;
        $issues->add('contract.button', Issues::ERROR, $node['id'] ?? null, $message, ['rule' => self::RULE, 'step' => self::STEP, 'fix' => $fix, 'figmaId' => $widest === null ? null : $layers[$widest]]);
    }

    // Pre:  $value is a style value
    // Post: returns it with its component hover keys as the node's own hover keys (groupHover → hover,
    //       md:groupHover → md:hover): in a style preset the node is the button the pointer is on
    private static function asOwnHover(string|array $value): string|array
    {
        if (!is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $key => $v) {
            $out[str_replace('groupHover', 'hover', (string) $key)] = $v;
        }

        return $out;
    }

    // Pre:  $snapshot is a style set's snapshot
    // Post: returns the Interpreter's version names (map.json's), with Desktop on md when the set has a Mobile
    //       and a Desktop version but no Tablet
    private static function versions(array $snapshot, ?Mapping $mapping): array
    {
        $versions = $mapping?->versions() ?? [];
        $property = Versions::roles($snapshot['root']['properties'] ?? [])['breakpoint'];
        $names = $property === null ? [] : array_map('strtolower', $snapshot['root']['properties'][$property]);
        if (in_array('mobile', $names, true) && in_array('desktop', $names, true) && !in_array('tablet', $names, true)) {
            $versions += ['desktop' => 'md'];
        }

        return $versions;
    }

    // Pre:  $text is the label's text groups; $foundations the Brand's Figma foundations
    // Post: returns textSize as the size token, at each breakpoint of the type collection's modes, of the text
    //       style in force there ({base: 'heading-h5-base', md: 'heading-h4-md', lg: 'heading-h4-lg'}), when
    //       the label has text styles with size variables; null otherwise
    private static function modeSizes(array $text, array $foundations): ?array
    {
        $own = $text['textStyle'] ?? null;
        if ($own === null) {
            return null;
        }
        $byBreakpoint = is_array($own) ? $own : ['base' => $own];
        $styles = array_column($foundations['textStyles'], null, 'slug');
        $sizes = array_column($foundations['sizes'], null, 'slug');
        $modes = array_values(array_unique(array_column($foundations['modes'], 'breakpoint')));
        $order = array_flip(Versions::BREAKPOINT_ORDER);
        usort($modes, static fn (string $a, string $b): int => $order[$a] <=> $order[$b]);
        $out = [];
        foreach ($modes as $bp) {
            $style = null;
            foreach ($byBreakpoint as $at => $slug) {
                if ($order[$at] <= $order[$bp]) {
                    $style = $slug;
                }
            }
            $size = $styles[$style]['size'] ?? null;
            if ($size === null || !isset($sizes[$size]['values'][$bp])) {
                return null;
            }
            $out[$bp] = "{$size}-{$bp}";
        }

        return $out === [] ? null : $out;
    }

    // Pre:  $underline is the link's «Underline», in its anatomy (anatomy()), and $style its translated style;
    //       $decisions Translate's decisions of the set's root; $lengths decides numbers as Translate does
    // Post: returns the groups that draw it as Figma does, per breakpoint: an inline block whose bottom border is
    //       the underline's height (Translate's exact length of the border width) in its colour variable (its
    //       bgColor, the component hover as the node's own), and whose bottom padding is the root's gap as Translate
    //       decided it by its spacing variable (none at 0); at a breakpoint the underline is missing from, after one
    //       it shows at, the border is none and the padding 0
    private static function underline(array $underline, array $style, array $decisions, array $structure, Lengths $lengths): array
    {
        $gaps = [];
        foreach ($decisions as $decision) {
            if (in_array($decision['group'], ['gap', 'gapY'], true) && is_string($decision['breakpoint']) && is_numeric($decision['measure'])) {
                $gaps[$decision['breakpoint']] = (float) $decision['measure'];
            }
        }
        $widths = [];
        $offsets = [];
        $shown = false;
        foreach (array_intersect(Versions::BREAKPOINT_ORDER, array_keys($structure['versions'])) as $bp) {
            if (!isset($underline['size'][$bp])) {
                if ($shown) {
                    $widths[$bp] = 'none';
                    $offsets[$bp] = '0';
                }
                continue;
            }
            $shown = true;
            $widths[$bp] = $lengths->exactLength('borderWidthBottom', (float) $underline['size'][$bp]['box']['h']);
            $gap = $gaps[$bp] ?? 0.0;
            $offsets[$bp] = $gap > 0 ? $lengths->spacingValue('paddingBottom', $gap) : '0';
        }
        $out = ['containerDisplay' => 'inline-block'];
        $widths = array_filter($widths, 'is_string');
        if ($widths !== []) {
            $out['borderWidthBottom'] = self::collapse($widths);
        }
        $color = $style['bgColor'] ?? null;
        if ($color !== null) {
            $out['borderColor'] = self::asOwnHover($color);
        }
        $offsets = array_filter($offsets, 'is_string');
        if (array_diff($offsets, ['0']) !== []) {
            $out['paddingBottom'] = self::collapse(self::fromFirst($offsets, '0'));
        }

        return $out;
    }

    // Pre:  $values is breakpoint => value, in breakpoint order
    // Post: returns $values from the first breakpoint whose value is not $neutral on: a neutral value before it
    //       sets nothing
    private static function fromFirst(array $values, string $neutral): array
    {
        $out = [];
        foreach ($values as $bp => $value) {
            if ($out !== [] || $value !== $neutral) {
                $out[$bp] = $value;
            }
        }

        return $out;
    }

    // Pre:  $values is breakpoint => value, in breakpoint order
    // Post: returns the value alone when every breakpoint has the same one, else the map of its changes
    private static function collapse(array $values): string|array
    {
        $changes = [];
        $last = null;
        foreach ($values as $bp => $value) {
            if ($value !== $last) {
                $changes[$bp] = $value;
                $last = $value;
            }
        }

        return count($changes) === 1 ? reset($changes) : $changes;
    }
}
