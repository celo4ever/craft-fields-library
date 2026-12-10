<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\InvalidValueException;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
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
/** @internal */
final class NodeClasses
{
    // The visibility group of every node (P8) and its value that hides the node.
    private const VISIBILITY = 'visibility';
    private const HIDDEN = 'hidden';

    // The id of a button or link style's icon element (P13) and of the option that names its drawing.
    public const STYLE_ICON = 'icon';

    /** @var array<string, string> node id => compiled class string */
    private array $classes = [];

    /** @var array<string, string> node id => compile error message */
    private array $errors = [];

    /** @var array<string, string> node id => its unknown value key, for the nodes that failed on one */
    private array $unknown = [];

    /** @var array<string, string> node id => the tag a block gives it (withTags(), P12) */
    private array $blockTags = [];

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
            if ($this->usesStyleHover($id, $allowed, $settings['ref'])) {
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
    //       styleRef, whether a node of its effective ref's preset uses the style hover; for the root of a
    //       component that may use the style hover (Registry::STYLE_HOVER_CATEGORIES), whether a node of the
    //       settings does (usesState())
    private function usesStyleHover(string $id, array $allowed, ?string $ref): bool
    {
        if ($allowed !== []) {
            $nodes = $ref === null ? [] : $this->refs->nodes($ref, $allowed);
        } elseif (in_array($this->definition->category(), Registry::STYLE_HOVER_CATEGORIES, true) && $id === $this->rootId()) {
            $nodes = is_array($this->settings['nodes'] ?? null) ? $this->settings['nodes'] : [];
        } else {
            return false;
        }
        foreach ($nodes as $node) {
            if (is_array($node) && $this->usesState($node, Registry::STYLE_HOVER)) {
                return true;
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

    // Pre:  $node is one node's settings; $state is a container state (Registry::CONTAINER_STATES) or the style
    //       hover (Registry::STYLE_HOVER)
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
