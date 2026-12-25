<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\InvalidValueException;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\fragments\BackgroundVideoFragment;
use celo4ever\fieldslibrary\render\views\BackgroundView;

// The 'c' of a component template (P3-CONTRACTS §2.2, §2.3): the class string of every node of one
// variant under one preset's settings, computed once per node with the P1 compiler.
// - A ref, or the default style of a node with defaultStyle, is resolved through StyleRefs; the
//   referenced preset's appearance groups replace the node's own.
// - bg.image / bg.hover add the registry's system classes (the compiler) and, through bgStyle(), the
//   --fl-bg / --fl-bg-hover variables; a uid that no longer resolves sets the variable to none, so a
//   child never shows an ancestor's image (fix N1).
// - A node whose stored style no longer compiles renders without classes; errors() lists it.
// - visible() tells a template to leave out a node its visibility hides on every breakpoint (P8).
// - The variant root takes system.componentGroup when a node uses the component hover (P9), so the
//   nodes' group-hover/fl: values follow the pointer on the component, and then system.sizeContainer when a
//   node sizes by the component's width (J4b, cqw values). Only then: size containment would collapse a root
//   that shrinks to its content, and it holds the fixed descendants of a nav overlay.
// - A node the manifest marks 'item' takes system.itemGroup when a node inside it uses the item hover (P10),
//   so their group-hover/item: values follow the pointer on that item; a node it marks 'field' (a form field)
//   takes system.fieldGroup when a node inside it uses a field state (Registry::FIELD_STATES), so their values
//   follow the field's focus and its errors.
// - A node uses a container state through a style value, an Advanced class or a stateRefs preset (P10).
// - styleIcon() is the icon element of the button or link style that dresses a node (P13): the style's «Icon»
//   node, its drawing the style's icon option; the button or link takes system.styleGroup when a node of its style
//   uses the style hover, so the icon's group-hover/style: values follow the pointer on that button.
// - tag() is the tag a template writes a text with (P12): the block's, the preset's or the manifest's. The tag
//   is semantics only: the classes are the same whatever it is.
// - bgLayer() is the layer that draws a node's own background image (the entry's, BackgroundView) as an <img>, and the
//   classes that <img> takes from the node's background values (docs/specs/PERFORMANCE.md §4).
/** @internal */
final class NodeClasses
{
    // The part a node a Link or Button style dresses plays in the Brand's motion system, and the group of that style
    // whose own hover animation overrides it.
    private const DRESSED = ['link-style' => ['link', 'linkHoverEffect'], 'button-style' => ['button', 'hoverEffect']];

    // The visibility group of every node (P8) and its value that hides the node.
    private const VISIBILITY = 'visibility';
    private const HIDDEN = 'hidden';

    // The id of a button or link style's icon element (P13) and of the option that names its drawing.
    public const STYLE_ICON = 'icon';

    // What a node's values give on every breakpoint where its background layer draws its background image (bgLayer()):
    // one image over its whole box, and the layer's containing block and stacking context.
    private const BG_LAYER_HOLDER = [
        'bgSize' => ['cover', 'contain'],
        'bgRepeat' => ['no-repeat'],
        'position' => ['relative', 'absolute', 'fixed', 'sticky'],
        'isolation' => ['isolate'],
    ];

    // What the layer's own values give on every breakpoint where it draws its holder's background image: a box over the
    // holder's whole padding box, as the background is, under the holder's content.
    private const BG_LAYER_SELF = [
        'position' => ['absolute'],
        'insetAll' => ['0'],
        'size' => ['full'],
        'zIndex' => ['-10'],
    ];

    // The layer's own values that its holder's background replaces on the <img>: its fit, its position and its corners.
    private const BG_LAYER_OWN = ['objectFit', 'objectPosition', 'borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft'];

    // A CSS background's position where none is given (0% 0%), as an <img>'s.
    private const BG_POSITION_INITIAL = 'top-left';

    // A box's corners, each with its radius group, which overrides borderRadius on its corner.
    private const CORNERS = ['tl' => 'borderRadiusTopLeft', 'tr' => 'borderRadiusTopRight', 'br' => 'borderRadiusBottomRight', 'bl' => 'borderRadiusBottomLeft'];

    // The width groups that set one axis or one side of a box's border, beside borderWidth's every side.
    private const SIDE_BORDERS = ['borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft'];

    /** @var array<string, string> node id => compiled class string */
    private array $classes = [];

    /** @var array<string, string> node id => compile error message */
    private array $errors = [];

    /** @var array<string, string> node id => its unknown value key, for the nodes that failed on one */
    private array $unknown = [];

    /** @var array<string, string> node id => the tag a block gives it (withTags(), P12) */
    private array $blockTags = [];

    /** @var array<string, ?array> node id => its bgLayer() */
    private array $bgLayers = [];

    // Whether the elements carry the editor's hooks (hooks()).
    private bool $hooks;

    // Pre:  $settings are $variant's canonical settings (nodes, toggles, …); $bgUrls maps every bg uid of
    //       $settings to its URL, or null when it no longer resolves; $presetUid is the uid of the stored
    //       preset these settings belong to (null for an unsaved one)
    // Post: nothing is compiled until asked
    public function __construct(
        private readonly ComponentDefinition $definition,
        private readonly string $variant,
        private readonly array $settings,
        private readonly Compiler $compiler,
        private readonly StyleRefs $refs,
        private readonly array $bgUrls,
        private readonly bool $preview,
        private readonly ?string $presetUid = null,
    ) {
        $this->hooks = $preview;
    }

    // Pre:  none
    // Post: returns the component handle
    public function component(): string
    {
        return $this->definition->handle();
    }

    // Pre:  none
    // Post: returns the variant these classes belong to
    public function variant(): string
    {
        return $this->variant;
    }

    // Pre:  none
    // Post: returns true when rendering for the CP preview
    public function preview(): bool
    {
        return $this->preview;
    }

    // Pre:  none
    // Post: returns whether the elements carry the editor's hooks (data-fl-node…): in preview mode, unless a render turns
    //       them off, and in site mode where a render turns them on (a real page's live block, PAGE-TEMPLATES.md §4.4)
    public function hooks(): bool
    {
        return $this->hooks;
    }

    // Pre:  none
    // Post: returns a copy whose elements carry the editor's hooks when $on; this instance, which a request shares
    //       between the blocks of one preset, is unchanged
    public function withHooks(bool $on): self
    {
        $copy = clone $this;
        $copy->hooks = $on;

        return $copy;
    }

    // Pre:  none
    // Post: returns the uid of the stored preset being rendered, or null for unsaved settings
    public function presetUid(): ?string
    {
        return $this->presetUid;
    }

    // Pre:  none
    // Post: returns true if $id is a top-level node of the variant (the root a template renders first)
    public function isRoot(string $id): bool
    {
        $node = $this->definition->node($this->variant, $id);

        return $node !== null && $node['parent'] === null;
    }

    // Pre:  none
    // Post: returns true if the manifest lists $id in editor.serverNodes: its markup depends on its own
    //       classes, so the editor re-renders it on the server instead of patching its class
    public function isServerNode(string $id): bool
    {
        return $this->definition->isServerNode($id);
    }

    // Pre:  none
    // Post: returns true if $id is a node of the variant
    public function has(string $id): bool
    {
        return $this->definition->node($this->variant, $id) !== null;
    }

    // Pre:  none
    // Post: returns the tag node $id renders with (P12): for a text whose tag can be chosen, the block's
    //       (withTags()), else the preset's (settings.nodes.<id>.tag), else the manifest's; the manifest's for
    //       any other node; null for an unknown node
    public function tag(string $id): ?string
    {
        $manifest = $this->definition->node($this->variant, $id)['tag'] ?? null;
        $choices = $this->definition->tagChoices($this->variant, $id);
        foreach ([$this->blockTags[$id] ?? null, $this->settings['nodes'][$id]['tag'] ?? null] as $tag) {
            if (is_string($tag) && in_array($tag, $choices, true)) {
                return $tag;
            }
        }

        return $manifest;
    }

    // Pre:  $tags maps node ids to tags: a block's choice (fl_heading_tag) for its component's main heading
    // Post: returns a copy whose tag() gives those nodes those tags where they may take them, with the same
    //       classes; this instance, which a request shares between the blocks of one preset, is unchanged
    public function withTags(array $tags): self
    {
        $copy = clone $this;
        $copy->blockTags = $tags;

        return $copy;
    }

    // Pre:  none
    // Post: returns whether node $id's position is sticky at some breakpoint (Registry::sticks()), so its element takes
    //       the runtime's hook and is marked while it sticks (docs/specs/STICKY.md)
    public function isSticky(string $id): bool
    {
        $node = $this->settings['nodes'][$id] ?? [];

        return is_array($node) && is_array($node['style'] ?? null) && Registry::sticks($node['style']);
    }

    // Pre:  none
    // Post: returns whether node $id's motion plays when it scrolls into view (its Plays set to When in view,
    //       docs/specs/MOTION.md), so its element takes the runtime's hook
    public function playsInView(string $id): bool
    {
        $node = $this->settings['nodes'][$id] ?? [];

        return is_array($node) && ($node['style']['motionTrigger'] ?? null) === 'view';
    }

    // Pre:  none
    // Post: returns whether node $id is the root and takes its colours from the Section before as it enters (its Color
    //       from the Section before, render\HandOff), so its element takes what the renderer carries
    public function handsOff(string $id): bool
    {
        $node = $this->settings['nodes'][$id] ?? [];

        return is_array($node) && ($node['style']['handOff'] ?? null) === 'on' && $this->isRoot($id);
    }

    // Pre:  none
    // Post: returns the label the page's cursor layer shows by a mouse pointer over node $id (its Cursor label,
    //       docs/specs/MOTION.md): 'drag' or 'view'; null when it shows none
    public function cursorLabel(string $id): ?string
    {
        $label = $this->settings['nodes'][$id]['style']['cursorLabel'] ?? null;

        return $label === 'drag' || $label === 'view' ? $label : null;
    }

    // Pre:  none
    // Post: returns the parts of the Brand's motion system node $id plays (its Enters as and Answers the pointer as,
    //       docs/specs/MOTION-SYSTEM.md §4): {entrance: 'headline', 'media', 'block' or null, hover: 'item', 'nav-link',
    //       'link', 'button' or null}. The hover is the node's own; without one, a node a Link or Button style dresses
    //       plays 'link' or 'button' (dressedAs()), so the Brand's link and button hovers reach every such node
    public function role(string $id): array
    {
        $style = $this->settings['nodes'][$id]['style'] ?? [];
        $entrance = is_array($style) ? ($style['entranceRole'] ?? null) : null;
        $hover = is_array($style) ? ($style['hoverRole'] ?? null) : null;

        return [
            'entrance' => in_array($entrance, ['headline', 'media', 'block'], true) ? $entrance : null,
            'hover' => in_array($hover, ['item', 'nav-link'], true) ? $hover : $this->dressedAs($id),
        ];
    }

    // Pre:  none
    // Post: returns 'link' or 'button' when a Link or Button style dresses node $id (its effective ref) and neither
    //       the style's root nor the node sets a hover animation of its own: an animation, or None, overrides the
    //       Brand's choice (docs/specs/MOTION-SYSTEM.md §4); else null. A style preset's own root, drawn alone only in
    //       the CP's preview, plays none
    private function dressedAs(string $id): ?string
    {
        $node = $this->definition->node($this->variant, $id);
        if ($node === null) {
            return null;
        }
        $allowed = is_array($node['styleRef']) ? $node['styleRef'] : [];
        $settings = $this->settings['nodes'][$id] ?? [];
        $settings = is_array($settings) ? $settings : [];
        $uid = $allowed === [] ? null : $this->refs->effectiveRef($node, $settings);
        if ($uid === null) {
            return null;
        }
        $component = $this->refs->component($uid, $allowed);
        $style = $this->refs->node($uid, $allowed) ?? [];
        if ($component === null || !isset(self::DRESSED[$component])) {
            return null;
        }
        [$role, $group] = self::DRESSED[$component];
        foreach ([$style, $settings] as $holder) {
            $own = is_array($holder['style'] ?? null) ? ($holder['style'][$group] ?? null) : null;
            if ($own !== null && $own !== '') {
                return null;
            }
        }

        return $role;
    }

    // Pre:  none
    // Post: returns whether node $id lies over the node around it (a card's link as a whole, docs/specs/CARD-LINK.md):
    //       its position is absolute and that node's is not static, at base and at every breakpoint either sets.
    //       A card left static would let its link cover the next positioned box around it, the whole Section, and a
    //       link in the flow would be an empty one: a template draws the link only where this holds
    public function covers(string $id): bool
    {
        $parent = $this->definition->node($this->variant, $id)['parent'] ?? null;
        if (!is_string($parent)) {
            return false;
        }
        $own = $this->positions($id);
        $around = $this->positions($parent);

        return $own !== [] && array_unique($own) === ['absolute'] && $around !== [] && !in_array('static', $around, true);
    }

    // Pre:  none
    // Post: returns node $id's position values by breakpoint key, base first where it sets one; [] when it sets none
    //       at base, where its element is static
    private function positions(string $id): array
    {
        $value = $this->settings['nodes'][$id]['style']['position'] ?? null;
        $values = is_array($value) ? $value : ($value === null ? [] : ['base' => $value]);

        return isset($values['base']) ? array_values(array_map('strval', $values)) : [];
    }

    // Pre:  none
    // Post: returns when node $id's animated scene plays (its Animation plays, sceneTrigger, docs/specs/ANIMATIONS.md):
    //       'hover', while the pointer or the focus is on its box, or 'item', on its item; null when it always plays
    public function sceneTrigger(string $id): ?string
    {
        $trigger = $this->settings['nodes'][$id]['style']['sceneTrigger'] ?? null;

        return $trigger === 'hover' || $trigger === 'item' ? $trigger : null;
    }

    // Pre:  none
    // Post: returns whether node $id is the item (ComponentDefinition::itemOf()) of a scene that plays on its item's
    //       hover, so the runtime finds the element whose hover plays it
    public function triggersScenes(string $id): bool
    {
        foreach ($this->settings['nodes'] ?? [] as $node => $settings) {
            if (is_array($settings) && ($settings['style']['sceneTrigger'] ?? null) === 'item' && $this->definition->itemOf($this->variant, (string) $node) === $id) {
                return true;
            }
        }

        return false;
    }

    // Pre:  none
    // Post: returns true if $id is a node of the variant that its visibility (P8) does not hide on every
    //       breakpoint: no value, or a value that is not 'hidden' at base or turns 'visible' at some
    //       breakpoint. A node hidden only on some breakpoints is visible here: its range classes hide it.
    public function visible(string $id): bool
    {
        if ($this->definition->node($this->variant, $id) === null) {
            return false;
        }
        $node = $this->settings['nodes'][$id] ?? [];

        return self::shows(is_array($node) ? $node : []);
    }

    // Pre:  none
    // Post: returns true if $id is a node of the variant that it and every node around it show on some breakpoint
    //       (visible() looks at the node alone); false when one of them is hidden on every breakpoint, so what the
    //       node draws never shows. A hidden node whose own free classes (extra) could show it again, or whose style
    //       does not compile (it renders without classes), counts as shown
    public function shown(string $id): bool
    {
        $node = $this->definition->node($this->variant, $id);
        if ($node === null) {
            return false;
        }
        for (; $node !== null; $node = is_string($node['parent'] ?? null) ? $this->definition->node($this->variant, $node['parent']) : null) {
            $settings = $this->settings['nodes'][$node['id']] ?? [];
            $settings = is_array($settings) ? $settings : [];
            if (!self::shows($settings) && trim((string) ($settings['extra'] ?? '')) === '' && $this->get($node['id']) !== '') {
                return false;
            }
        }

        return true;
    }

    // Pre:  none
    // Post: returns true if $id or a node around it is hidden on some breakpoint (P8 visibility): an element a
    //       design shows on some sizes only, as a hero's image for phones beside its image for desktops
    public function partlyHidden(string $id): bool
    {
        for ($node = $this->definition->node($this->variant, $id); $node !== null; $node = is_string($node['parent'] ?? null) ? $this->definition->node($this->variant, $node['parent']) : null) {
            $value = $this->settings['nodes'][$node['id']]['style'][self::VISIBILITY] ?? null;
            if (in_array(self::HIDDEN, is_array($value) ? $value : [$value], true)) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $node is one node's settings
    // Post: returns whether its visibility (P8) leaves it shown on some breakpoint
    private static function shows(array $node): bool
    {
        $value = $node['style'][self::VISIBILITY] ?? null;
        $entries = is_array($value) ? $value : ($value === null ? [] : ['base' => $value]);
        if (($entries['base'] ?? null) !== self::HIDDEN) {
            return true;
        }

        return array_filter($entries, static fn (mixed $entry): bool => $entry !== self::HIDDEN) !== [];
    }

    // Pre:  none
    // Post: returns the ids of the nodes around node $id, its parent first, as the manifest nests them
    public function ancestors(string $id): array
    {
        return $this->definition->ancestorsOf($this->variant, $id);
    }

    // Pre:  none
    // Post: returns node $id's settings as its classes are compiled from them: the stored ones ('style', 'extra', …)
    //       with 'ref' its effective style reference (StyleRefs::effectiveRef(), null for none); null for an unknown
    //       node or one whose style does not compile, which renders without classes
    public function settingsOf(string $id): ?array
    {
        $node = $this->definition->node($this->variant, $id);
        if ($node === null || ($this->get($id) === '' && isset($this->errors[$id]))) {
            return null;
        }
        $settings = $this->settings['nodes'][$id] ?? [];
        $settings = is_array($settings) ? $settings : [];

        return ['ref' => $this->refs->effectiveRef($node, $settings)] + $settings;
    }

    // Pre:  none
    // Post: returns the compiled class string of node $id ('' for an unknown node or one that does not
    //       compile), computed once
    public function get(string $id): string
    {
        if (!array_key_exists($id, $this->classes)) {
            $this->classes[$id] = $this->compile($id);
        }

        return $this->classes[$id];
    }

    // Pre:  none
    // Post: returns the icon element of the style that dresses node $id (P13): for a node with styleRef, its
    //       effective ref's «Icon» node; for the root of a button or link style itself, its own «Icon» node. As
    //       ['svg' => its drawing (StyleIcons::markup() of the style's icon option, else that option's default),
    //       'classes' => its compiled classes, 'own' => whether it is a node of this component, whose template
    //       then writes it with its own attributes (the editor's hooks)]; null when the style has no icon
    //       element, hides it on every breakpoint, names no drawing or its settings do not compile
    public function styleIcon(string $id): ?array
    {
        $node = $this->definition->node($this->variant, $id);
        if ($node === null) {
            return null;
        }
        $allowed = is_array($node['styleRef']) ? $node['styleRef'] : [];
        if ($allowed !== []) {
            $settings = $this->settings['nodes'][$id] ?? [];
            $uid = $this->refs->effectiveRef($node, is_array($settings) ? $settings : []);
            $icon = $uid === null ? null : $this->refs->child($uid, $allowed, self::STYLE_ICON);
            if ($uid === null || $icon === null) {
                return null;
            }
            $options = $this->refs->options($uid, $allowed) + $this->refs->optionDefaults($uid, $allowed);
        } elseif ($this->definition->category() === 'styles' && $this->isRoot($id) && $this->definition->node($this->variant, self::STYLE_ICON) !== null) {
            $icon = $this->settings['nodes'][self::STYLE_ICON] ?? [];
            $icon = is_array($icon) ? $icon : [];
            $options = (is_array($this->settings['options'] ?? null) ? $this->settings['options'] : []) + array_map(static fn (array $option): mixed => $option['default'] ?? null, $this->definition->options());
        } else {
            return null;
        }
        $svg = StyleIcons::markup($options[self::STYLE_ICON] ?? null);
        if (!self::shows($icon) || $svg === '') {
            return null;
        }
        $own = $allowed === [];
        if ($own) {
            $classes = $this->get(self::STYLE_ICON);

            return isset($this->errors[self::STYLE_ICON]) ? null : ['svg' => $svg, 'classes' => $classes, 'own' => true];
        }
        try {
            return ['svg' => $svg, 'classes' => $this->compiler->compileNode($icon, null), 'own' => false];
        } catch (InvalidValueException) {
            return null;
        }
    }

    // Pre:  none
    // Post: returns whether node $id draws a picture under what it holds: its manifest declares it ('media', as a hero
    //       carousel's slides are) or its background image resolves to an asset; false for an unknown node
    public function drawsMedia(string $id): bool
    {
        $node = $this->definition->node($this->variant, $id);
        if ($node === null) {
            return false;
        }
        $uid = $this->settings['nodes'][$id]['bg']['image'] ?? null;

        return ($node['media'] ?? false) === true || (is_string($uid) && ($this->bgUrls[$uid] ?? '') !== '');
    }

    // Pre:  none
    // Post: returns the inline custom properties of node $id's background slots, e.g.
    //       "--fl-bg:url('…');--fl-bg-hover:none", or '' when the node sets none
    public function bgStyle(string $id): string
    {
        $bg = $this->settings['nodes'][$id]['bg'] ?? null;
        if (!is_array($bg) || !$this->has($id)) {
            return '';
        }
        $parts = [];
        foreach (['image' => '--fl-bg', 'hover' => '--fl-bg-hover'] as $slot => $property) {
            $uid = $bg[$slot] ?? null;
            if (!is_string($uid) || $uid === '') {
                continue;
            }
            $url = $this->bgUrls[$uid] ?? null;
            $parts[] = $property . ':' . ($url === null || $url === '' ? 'none' : BackgroundView::cssUrl($url));
        }

        return implode(';', $parts);
    }

    // Pre:  none
    // Post: returns the layer that draws node $holder's own background image (an entry's, BackgroundView) as an <img>
    //       (docs/specs/PERFORMANCE.md §4): ['id' => the backgroundVideo fragment's layer, a child of $holder, 'style' =>
    //       the values the <img> takes from $holder in place of the layer's own (BG_LAYER_OWN): its Image size as Image
    //       fit and its Image position as Focal position on each breakpoint (a CSS background's top-left where it gives
    //       none), and its corners (Radius inherit), 'class' => their classes, 'without' => the classes of the layer's own
    //       values they replace]; null where $holder paints the image as its CSS background: its values do not give
    //       BG_LAYER_HOLDER or the layer's BG_LAYER_SELF on every breakpoint, it has a background image of its own, either
    //       node has free classes, a style reference or a style that does not compile, or the layer is hidden on some
    //       breakpoint
    public function bgLayer(string $holder): ?array
    {
        if (!array_key_exists($holder, $this->bgLayers)) {
            $this->bgLayers[$holder] = $this->findBgLayer($holder);
        }

        return $this->bgLayers[$holder];
    }

    // Pre:  none
    // Post: returns the variant's node tree: list of ['id', 'tag', 'label', 'children']
    public function tree(): array
    {
        return self::simplify($this->definition->variant($this->variant)['nodes'] ?? []);
    }

    // Pre:  none
    // Post: returns the variant's node ids in tree pre-order
    public function ids(): array
    {
        return $this->definition->nodeIds($this->variant);
    }

    // Pre:  none
    // Post: returns node id => message for every node compiled so far that failed to compile
    public function errors(): array
    {
        return $this->errors;
    }

    // Pre:  none
    // Post: returns node id => the value key the registry does not have, for every node in errors() that failed on
    //       an unknown value (its first one): a token of a Brand that is not active (docs/specs/P4-BRAND.md §9), or
    //       a value that is wrong
    public function unknownValues(): array
    {
        return $this->unknown;
    }

    // Pre:  none
    // Post: returns node $id's class string: its settings compiled with the effective ref (stored, or
    //       the default style); '' and an errors() entry when the compiler rejects the settings
    private function compile(string $id): string
    {
        $node = $this->definition->node($this->variant, $id);
        if ($node === null) {
            return '';
        }
        $settings = $this->settings['nodes'][$id] ?? [];
        $settings = is_array($settings) ? $settings : [];
        $allowed = is_array($node['styleRef']) ? $node['styleRef'] : [];
        $settings['ref'] = $this->refs->effectiveRef($node, $settings);
        try {
            $classes = $this->compiler->compileNode($settings, $allowed === [] ? null : $this->refs->resolver($allowed));
            if ($this->usesStyleState($id, $allowed, $settings['ref'])) {
                $classes = self::append($classes, $this->compiler->registry()->system()['styleGroup']);
            }
            if (($node['item'] ?? false) && $this->usesItemState($id)) {
                $classes = self::append($classes, $this->compiler->registry()->system()['itemGroup']);
            }
            if (($node['field'] ?? false) && $this->usesFieldState($id)) {
                $classes = self::append($classes, $this->compiler->registry()->system()['fieldGroup']);
            }
            if ($id !== $this->rootId()) {
                return $classes;
            }
            $system = $this->compiler->registry()->system();
            $classes = $this->usesComponentHover() ? self::append($classes, $system['componentGroup']) : $classes;

            return $this->usesContainerSize() ? self::append($classes, $system['sizeContainer']) : $classes;
        } catch (InvalidValueException $e) {
            $this->errors[$id] = $e->path . ': ' . $e->getMessage();
            if ($e->value !== null) {
                $this->unknown[$id] = $e->value;
            }

            return '';
        }
    }

    // Pre:  none
    // Post: returns bgLayer($holder), computed
    private function findBgLayer(string $holder): ?array
    {
        $own = $this->settingsOf($holder);
        $style = is_array($own['style'] ?? null) ? $own['style'] : [];
        foreach (self::BG_LAYER_HOLDER as $group => $allowed) {
            if (!self::everywhere($style[$group] ?? null, $allowed)) {
                return null;
            }
        }
        $layer = null;
        foreach ($this->definition->nodes($this->variant) as $node) {
            if ($node['parent'] === $holder && ($node['fragment'] ?? null) === BackgroundVideoFragment::name() && ($node['tag'] ?? null) === BackgroundVideoFragment::LAYER_TAG) {
                $layer = (string) $node['id'];
                break;
            }
        }
        $settings = $layer === null ? null : $this->settingsOf($layer);
        if ($own === null || $settings === null || !self::plain($own) || !self::plain($settings) || array_filter((array) ($own['bg'] ?? [])) !== []) {
            return null;
        }
        $layerStyle = is_array($settings['style'] ?? null) ? $settings['style'] : [];
        foreach (self::BG_LAYER_SELF as $group => $allowed) {
            if (!self::everywhere($layerStyle[$group] ?? null, $allowed)) {
                return null;
            }
        }
        if (in_array(self::HIDDEN, (array) ($layerStyle[self::VISIBILITY] ?? []), true)) {
            return null;
        }
        $position = $style['bgPosition'] ?? null;
        $fit = [
            'objectFit' => $style['bgSize'],
            'objectPosition' => (is_array($position) ? $position : ($position === null ? [] : [Registry::BASE => $position])) + [Registry::BASE => self::BG_POSITION_INITIAL],
        ];
        try {
            $corners = $this->bgLayerCorners($style);
            if ($corners === null) {
                return null;
            }

            return [
                'id' => $layer,
                'style' => $fit,
                'class' => trim($corners . ' ' . $this->compiler->compileNode(['style' => $fit])),
                'without' => $this->compiler->compileNode(['style' => array_intersect_key($layerStyle, array_flip(self::BG_LAYER_OWN))]),
            ];
        } catch (InvalidValueException) {
            return null;
        }
    }

    // Pre:  $style is a background layer's holder's style values
    // Post: returns the classes that round the layer's <img> as the holder's padding box, which it fills: the holder's
    //       own corners (rounded-[inherit]) without a border, and with one even on every side each corner's radius
    //       less the border's width on each breakpoint where either changes, since corners as the border box's would
    //       leave the holder's fill showing inside the border; null where the border differs by side or state or a
    //       corner is its parent's, which the holder's CSS background keeps drawing
    private function bgLayerCorners(array $style): ?string
    {
        $registry = $this->compiler->registry();
        $width = self::byBreakpoint($style['borderWidth'] ?? null, $registry);
        if ($width === null || array_filter(self::SIDE_BORDERS, static fn (string $group): bool => ($style[$group] ?? null) !== null) !== []) {
            return null;
        }
        if (array_diff($width, ['none']) === []) {
            return $this->compiler->compileNode(['style' => ['borderRadius' => 'inherit']]);
        }
        $all = self::byBreakpoint($style['borderRadius'] ?? null, $registry);
        $own = array_map(static fn (string $group): ?array => self::byBreakpoint($style[$group] ?? null, $registry), self::CORNERS);
        if ($all === null || in_array(null, $own, true)) {
            return null;
        }
        $radius = array_fill_keys(array_keys(self::CORNERS), 'none');
        $border = 'none';
        $classes = [];
        foreach ($registry->breakpoints() as $breakpoint) {
            $key = $breakpoint['key'];
            if (!isset($width[$key]) && !isset($all[$key]) && array_filter($own, static fn (array $values): bool => isset($values[$key])) === []) {
                continue;
            }
            $border = $width[$key] ?? $border;
            foreach ($radius as $corner => $value) {
                $radius[$corner] = $own[$corner][$key] ?? $all[$key] ?? $value;
                $inner = $this->innerCorner($corner, $radius[$corner], $border);
                if ($inner === null) {
                    return null;
                }
                $classes[] = $breakpoint['prefix'] . $inner;
            }
        }

        return implode(' ', $classes);
    }

    // Pre:  $corner is a CORNERS key, $radius a borderRadius value key and $border a borderWidth value key
    // Post: returns the class that gives the corner $radius less the width $border, as a box's padding edge is rounded
    //       inside its border; null for a radius its parent gives, which no width can be taken from
    private function innerCorner(string $corner, string $radius, string $border): ?string
    {
        $registry = $this->compiler->registry();
        if (preg_match('/^rounded-(?:\[(.+)\]|([a-z0-9]+))$/D', (string) $registry->classFor('borderRadius', $radius), $r) !== 1 || $r[1] === 'inherit') {
            return null;
        }
        if (in_array($r[2] ?? '', ['none', 'full'], true)) {
            return "rounded-{$corner}-{$r[2]}";
        }
        $length = $r[1] !== '' ? $r[1] : "var(--radius-{$r[2]})";
        preg_match('/^border(?:-(\d+)|-\[(?:length:)?([^\]]+)\])?$/D', (string) $registry->classFor('borderWidth', $border), $b);
        $width = match (true) {
            isset($b[2]) => $b[2],
            isset($b[1]) => $b[1] . 'px',
            default => '1px',
        };

        return $width === '0px' ? "rounded-{$corner}-[{$length}]" : "rounded-{$corner}-[calc({$length}_-_{$width})]";
    }

    // Pre:  $value is a style group's value: one value key, a map of style key => value key, or null
    // Post: returns its value keys by breakpoint key; null when it names a state, which no breakpoint holds
    private static function byBreakpoint(mixed $value, Registry $registry): ?array
    {
        $entries = is_array($value) ? $value : ($value === null ? [] : [Registry::BASE => $value]);
        $keys = array_column($registry->breakpoints(), 'key');
        foreach ($entries as $key => $entry) {
            if (!in_array((string) $key, $keys, true) || !is_scalar($entry)) {
                return null;
            }
        }

        return array_map('strval', $entries);
    }

    // Pre:  $value is a style group's value: one value key, a map of style key => value key, or null
    // Post: returns whether it gives one of $allowed at base and on every breakpoint and state it names
    private static function everywhere(mixed $value, array $allowed): bool
    {
        $entries = is_array($value) ? $value : ($value === null ? [] : [Registry::BASE => $value]);
        foreach ($entries as $entry) {
            if (!is_scalar($entry) || !in_array((string) $entry, $allowed, true)) {
                return false;
            }
        }

        return isset($entries[Registry::BASE]);
    }

    // Pre:  $settings are a node's settings as settingsOf() gives them
    // Post: returns whether its classes are its style's alone: no free classes and no style reference
    private static function plain(array $settings): bool
    {
        return ($settings['ref'] ?? null) === null && trim((string) ($settings['extra'] ?? '')) === '';
    }

    // Pre:  none
    // Post: returns the id of the variant's root node, or null for a variant without nodes
    private function rootId(): ?string
    {
        return $this->definition->variant($this->variant)['nodes'][0]['id'] ?? null;
    }

    // Pre:  none
    // Post: returns whether a node of the settings sizes by the component's width: it sets a
    //       Registry::CONTAINER_SIZE_GROUPS group, or holds an extra token in a container query unit
    private function usesContainerSize(): bool
    {
        foreach ($this->settings['nodes'] ?? [] as $node) {
            if (!is_array($node)) {
                continue;
            }
            if (is_array($node['style'] ?? null) && array_intersect_key($node['style'], array_flip(Registry::CONTAINER_SIZE_GROUPS)) !== []) {
                return true;
            }
            if (preg_match(Registry::CONTAINER_UNIT, is_string($node['extra'] ?? null) ? $node['extra'] : '') === 1) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $item is a node id of the variant
    // Post: returns whether a node whose item is $item (ComponentDefinition::itemOf()) uses a state of its item, its
    //       hover or its even position (Registry::ITEM_STATES, usesState())
    private function usesItemState(string $item): bool
    {
        foreach ($this->settings['nodes'] ?? [] as $id => $node) {
            if (!is_array($node) || $this->definition->itemOf($this->variant, (string) $id) !== $item) {
                continue;
            }
            foreach (Registry::ITEM_STATES as $state) {
                if ($this->usesState($node, $state)) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $field is a node id of the variant
    // Post: returns whether a node whose form field is $field (ComponentDefinition::fieldOf()) uses a field state
    //       (Registry::FIELD_STATES, usesState())
    private function usesFieldState(string $field): bool
    {
        foreach ($this->settings['nodes'] ?? [] as $id => $node) {
            if (!is_array($node) || $this->definition->fieldOf($this->variant, (string) $id) !== $field) {
                continue;
            }
            foreach (Registry::FIELD_STATES as $state) {
                if ($this->usesState($node, $state)) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $id is a node of the variant; $allowed its styleRef components; $ref its effective ref, or null
    // Post: returns whether the button or link node $id is dresses takes system.styleGroup (P13): for a node with
    //       styleRef, whether a node of its effective ref's preset uses the style hover or the style focus
    //       (Registry::STYLE_STATES); for the root of a component that may use them (Registry::STYLE_HOVER_CATEGORIES),
    //       whether a node of the settings does (usesState())
    private function usesStyleState(string $id, array $allowed, ?string $ref): bool
    {
        if ($allowed !== []) {
            $nodes = $ref === null ? [] : $this->refs->nodes($ref, $allowed);
        } elseif (in_array($this->definition->category(), Registry::STYLE_HOVER_CATEGORIES, true) && $id === $this->rootId()) {
            $nodes = is_array($this->settings['nodes'] ?? null) ? $this->settings['nodes'] : [];
        } else {
            return false;
        }
        foreach ($nodes as $node) {
            foreach (Registry::STYLE_STATES as $state) {
                if (is_array($node) && $this->usesState($node, $state)) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  none
    // Post: returns whether a node of the settings uses the component hover (usesState()), in a component that
    //       may use it (Registry::COMPONENT_HOVER_CATEGORIES)
    private function usesComponentHover(): bool
    {
        if (!in_array($this->definition->category(), Registry::COMPONENT_HOVER_CATEGORIES, true)) {
            return false;
        }
        foreach ($this->settings['nodes'] ?? [] as $node) {
            if (is_array($node) && $this->usesState($node, Registry::COMPONENT_HOVER)) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $node is one node's settings; $state is a container state (Registry::CONTAINER_STATES), an item state
    //       (Registry::ITEM_STATES), a field state or a style state (Registry::STYLE_STATES)
    // Post: returns whether the node takes a look under $state: a style value under it, at any breakpoint; an
    //       extra token carrying the state's variant (an Advanced class); or a stateRefs key whose state
    //       (Registry::stateOf()) it is, since the compiler writes that preset's look under the state's prefix
    private function usesState(array $node, string $state): bool
    {
        $registry = $this->compiler->registry();
        if (is_array($node['style'] ?? null) && Registry::stateValues($node['style'], $state) !== []) {
            return true;
        }
        $variant = rtrim((string) $registry->prefixFor($state), ':');
        foreach (Compiler::splitTokens(is_string($node['extra'] ?? null) ? $node['extra'] : '') as $token) {
            if (in_array($variant, Registry::variants($token), true)) {
                return true;
            }
        }
        foreach (array_keys(is_array($node['stateRefs'] ?? null) ? $node['stateRefs'] : []) as $key) {
            if ($registry->stateOf((string) $key) === $state) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $classes is a class string
    // Post: returns it with $token at its end, unless it holds it already
    private static function append(string $classes, string $token): string
    {
        return in_array($token, Compiler::splitTokens($classes), true) ? $classes : trim("{$classes} {$token}");
    }

    // Pre:  $nodes is a normalized manifest node list
    // Post: returns the list reduced to id, tag, label and children
    private static function simplify(array $nodes): array
    {
        return array_map(static fn (array $node): array => [
            'id' => $node['id'],
            'tag' => $node['tag'],
            'label' => $node['label'],
            'children' => self::simplify($node['children'] ?? []),
        ], $nodes);
    }
}
