<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\manifest\ComponentLibrary;

// Resolves the style presets a node references (P3-CONTRACTS §2.2):
// - 'ref': the uid of a preset of one of the node's styleRef components (button-style, link-style); the
//   referenced preset's single node is what the compiler merges in;
// - no ref (or one that no longer resolves) with defaultStyle: the default preset of styleRef[0], so a
//   button with no style picked still takes the site's default button style.
// The referenced preset's options (its icon's drawing, P7) and its other elements (its icon, P13) are read the same
// way.
//
// Results are memoized per request (fix N21).
/** @internal */
final class StyleRefs
{
    /** @var array<string, ?array> uid => ['component', 'node', 'nodes', 'options', 'defaults'] */
    private array $nodes = [];

    // Pre:  $presets is the request's (memoizing) preset source
    // Post: the resolver is ready
    public function __construct(private readonly ComponentLibrary $library, private readonly PresetSource $presets)
    {
    }

    // Pre:  $allowed lists the component handles the referencing node may point at (its styleRef)
    // Post: returns the referenced preset's single node (its first variant node's settings, [] when it
    //       sets nothing), or null when $uid resolves to no preset of an allowed component
    public function node(string $uid, array $allowed): ?array
    {
        return $this->entry($uid, $allowed)['node'] ?? null;
    }

    // Pre:  $allowed lists the component handles the referencing node may point at (its styleRef)
    // Post: returns the referenced preset's options map ([] when it sets none or $uid resolves to no preset
    //       of an allowed component)
    public function options(string $uid, array $allowed): array
    {
        return $this->entry($uid, $allowed)['options'] ?? [];
    }

    // Pre:  as options()
    // Post: returns the referenced preset's component handle, or null when $uid resolves to no preset of an allowed
    //       component
    public function component(string $uid, array $allowed): ?string
    {
        return $this->entry($uid, $allowed)['component'] ?? null;
    }

    // Pre:  as options()
    // Post: returns the default value of every option the referenced preset's component declares (name => value),
    //       [] when $uid resolves to no preset of an allowed component
    public function optionDefaults(string $uid, array $allowed): array
    {
        return $this->entry($uid, $allowed)['defaults'] ?? [];
    }

    // Pre:  as options(); $id is a node id
    // Post: returns the settings of the referenced preset's node $id ([] when it sets none), or null when $uid
    //       resolves to no preset of an allowed component or its variant has no node $id (P13: a style's icon)
    public function child(string $uid, array $allowed, string $id): ?array
    {
        $entry = $this->entry($uid, $allowed);

        return $entry === null || !array_key_exists($id, $entry['nodes']) ? null : $entry['nodes'][$id];
    }

    // Pre:  as options()
    // Post: returns the settings of every node of the referenced preset's variant (id => settings, [] for a node
    //       that sets none), [] when $uid resolves to no preset of an allowed component
    public function nodes(string $uid, array $allowed): array
    {
        return $this->entry($uid, $allowed)['nodes'] ?? [];
    }

    // Pre:  none
    // Post: returns the uid of the default preset of $component, or null when it has none
    public function defaultUid(string $component): ?string
    {
        return $this->presets->defaultFor($component)?->uid;
    }

    // Pre:  $node is a manifest node (styleRef, defaultStyle); $settings its stored settings (ref may be set)
    // Post: returns the ref uid to compile with: ownRef() when the stored ref resolves to an allowed preset,
    //       else the default preset of defaultComponent(), else null
    public function effectiveRef(array $node, array $settings): ?string
    {
        $resolves = fn (string $uid, array $allowed): bool => $this->node($uid, $allowed) !== null;
        $own = self::ownRef($node, $settings, $resolves);
        if ($own !== null) {
            return $own;
        }
        $component = self::defaultComponent($node, $settings, $resolves);

        return $component === null ? null : $this->defaultUid($component);
    }

    // Pre:  $node is a manifest node (styleRef); $settings its stored settings; $resolves(uid, allowed) says
    //       whether uid names a preset of one of the allowed components, against whichever presets the
    //       caller reads (the request's, or a write's)
    // Post: returns the stored ref when the node has a styleRef and the ref resolves, else null
    public static function ownRef(array $node, array $settings, \Closure $resolves): ?string
    {
        $allowed = self::allowed($node);
        $ref = $settings['ref'] ?? null;

        return $allowed !== [] && is_string($ref) && $ref !== '' && $resolves($ref, $allowed) ? $ref : null;
    }

    // Pre:  as ownRef()
    // Post: returns the component whose default preset the node renders with: styleRef[0] when the node has
    //       defaultStyle and no ownRef(), else null. The one fallback rule: the renderer compiles with it
    //       (effectiveRef()) and services\Usage counts the presets that rely on a default with it
    public static function defaultComponent(array $node, array $settings, \Closure $resolves): ?string
    {
        $allowed = self::allowed($node);
        if ($allowed === [] || ($node['defaultStyle'] ?? false) !== true || self::ownRef($node, $settings, $resolves) !== null) {
            return null;
        }

        return $allowed[0];
    }

    // Pre:  $allowed lists the components a ref may point at
    // Post: returns the Compiler ref resolver for one node: uid => style node or null
    public function resolver(array $allowed): \Closure
    {
        return fn (string $uid): ?array => $this->node($uid, $allowed);
    }

    // Pre:  $node is a manifest node
    // Post: returns its styleRef components as a list, [] when it has none
    private static function allowed(array $node): array
    {
        return is_array($node['styleRef'] ?? null) ? array_values($node['styleRef']) : [];
    }

    // Pre:  none
    // Post: returns the memoized load($uid), or null when its component is not in $allowed
    private function entry(string $uid, array $allowed): ?array
    {
        if (!array_key_exists($uid, $this->nodes)) {
            $this->nodes[$uid] = $this->load($uid);
        }
        $entry = $this->nodes[$uid];

        return $entry === null || !in_array($entry['component'], $allowed, true) ? null : $entry;
    }

    // Pre:  none
    // Post: returns ['component', 'node', 'nodes', 'options', 'defaults'] for the preset $uid: its first node's
    //       settings, every node's of its variant (id => settings), its options and its component's option
    //       defaults; null when it does not exist or its component is unknown
    private function load(string $uid): ?array
    {
        $preset = $this->presets->byUid($uid);
        $definition = $preset === null ? null : $this->library->get($preset->component);
        if ($preset === null || $definition === null) {
            return null;
        }
        $variant = $definition->hasVariant($preset->variant) ? $preset->variant : ($definition->variantNames()[0] ?? '');
        $ids = $definition->nodeIds($variant);
        $stored = is_array($preset->settings['nodes'] ?? null) ? $preset->settings['nodes'] : [];
        $nodes = [];
        foreach ($ids as $id) {
            $nodes[$id] = is_array($stored[$id] ?? null) ? $stored[$id] : [];
        }
        $first = $ids[0] ?? null;

        $options = $preset->settings['options'] ?? [];
        $defaults = [];
        foreach ($definition->options() as $name => $option) {
            $defaults[$name] = $option['default'] ?? null;
        }

        return ['component' => $preset->component, 'node' => $first === null ? [] : $nodes[$first], 'nodes' => $nodes, 'options' => is_array($options) ? $options : [], 'defaults' => $defaults];
    }
}
