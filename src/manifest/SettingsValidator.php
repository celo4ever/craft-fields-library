<?php

namespace celo4ever\fieldslibrary\manifest;

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\InvalidValueException;
use celo4ever\fieldslibrary\controls\Normalizer;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\render\StyleIcons;

// Validates preset settings (docs/specs/P2-CONTRACTS.md §2) against a component variant and brings them into
// the stored canonical form. Pure PHP; both methods are static, so calling them on an instance works too.
// Every write goes through it. Settings read back from Project Config, where nothing may throw, go through
// presets\SettingsCanonicalizer instead, which gives settings that validate this same form. The lists of the
// shape (sections, node fields, background slots) are SettingsForm's.
//
// Canonical form:
// - the five sections nodes, toggles, options, refs, samples, always present and in that order;
// - nodes in the variant's tree pre-order, each holding only what is set, keys in the order style,
//   extra, ref, stateRefs, bg, tag; a node with nothing set is omitted;
// - style normalized by the P1 Normalizer (groups in registry order, map keys canonical, base collapse);
// - extra with its tokens separated by single spaces ('' omitted), as the compiler splits them anyway;
// - stateRefs (P10) holding only the keys that name a uid, in Registry::stateRefKeys() order;
// - bg as ['image', 'hover'] with both slots present, omitted when both are null;
// - tag (P12) only where it differs from the manifest's: the manifest's tag is no choice, so it is omitted;
// - every toggle and option present, a missing or null one taking its manifest default;
// - refs and samples holding only the set ones; everything in manifest order.
//
// Error codes: unknown_variant, unknown_key, invalid_type, invalid_value, unknown_node, unknown_group,
// disallowed_group, ref_not_allowed, bg_not_allowed, tag_not_allowed (a tag on a node whose tag is fixed,
// P12), unknown_toggle, unknown_option, unknown_ref, unknown_sample, state_not_allowed (the component hover
// outside Registry::COMPONENT_HOVER_CATEGORIES, P9; the style hover outside Registry::STYLE_HOVER_CATEGORIES,
// P13; the item hover on a node inside no item, P10; the active
// look outside a tabs component, J6).
// Style value errors keep the Normalizer path under the node ('nodes.<id>.style.<g>.<key>').
/** @internal */
final class SettingsValidator
{
    // Preset and asset uids: any RFC 4122 layout, since a reference only has to be uid-shaped (RefChecker warns
    // when it names no preset). The plugin's own preset uids are version-4 shaped, its name-based ones too
    // (StableUid::forComponentPreset()).
    public const UID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    // Pre:  $registry is the registry $component was loaded against
    // Post: returns every error of $settings for $component/$variant and, when there is none, the
    //       canonical settings; apart from the errors, the value the registry lacks wherever a group failed on one
    public static function validate(ComponentDefinition $component, string $variant, array $settings, Registry $registry): ValidationResult
    {
        if (!$component->hasVariant($variant)) {
            $known = implode(', ', $component->variantNames());

            return new ValidationResult([self::error('variant', 'unknown_variant', "Component '{$component->handle()}' has no variant '{$variant}'; known: {$known}.")], null);
        }

        $errors = [];
        foreach (array_keys($settings) as $key) {
            if (!in_array((string) $key, SettingsForm::SECTIONS, true)) {
                $errors[] = self::error((string) $key, 'unknown_key', "Unknown key '{$key}'; allowed: " . implode(', ', SettingsForm::SECTIONS) . '.');
            }
        }

        $normalized = [
            'nodes' => self::nodes($component, $variant, $settings['nodes'] ?? [], $registry, $errors),
            'toggles' => self::toggles($component, $settings['toggles'] ?? [], $errors),
            'options' => self::options($component, $settings['options'] ?? [], $errors),
            'refs' => self::uidMap($settings['refs'] ?? [], 'refs', $component->refs(), 'unknown_ref', $errors),
            'samples' => self::uidMap($settings['samples'] ?? [], 'samples', $component->samples(), 'unknown_sample', $errors),
        ];

        $unknown = [];
        foreach ($errors as $i => $error) {
            if (isset($error['value'])) {
                $unknown[$error['path']] = $error['value'];
                unset($errors[$i]['value']);
            }
        }

        return new ValidationResult($errors, $errors === [] ? $normalized : null, $unknown);
    }

    // Pre:  as validate()
    // Post: returns the canonical settings; throws InvalidSettingsException carrying validate()'s errors
    //       when $settings do not validate
    public static function canonicalize(ComponentDefinition $component, string $variant, array $settings, Registry $registry): array
    {
        $result = self::validate($component, $variant, $settings, $registry);
        if (!$result->ok()) {
            throw new InvalidSettingsException($result->errors(), $component->handle(), $variant);
        }

        return $result->normalized();
    }

    // Pre:  $variant is a variant of $component
    // Post: returns the canonical nodes map in tree pre-order; appends errors
    private static function nodes(ComponentDefinition $component, string $variant, mixed $nodes, Registry $registry, array &$errors): array
    {
        if (!self::isMap($nodes)) {
            $errors[] = self::error('nodes', 'invalid_type', 'Expected a map of node id => node settings.');

            return [];
        }
        $normalizer = new Normalizer($registry);
        $byId = [];
        foreach ($nodes as $id => $node) {
            $id = (string) $id;
            $definition = $component->node($variant, $id);
            if ($definition === null) {
                $errors[] = self::error("nodes.{$id}", 'unknown_node', "Variant '{$variant}' has no node '{$id}'.");
                continue;
            }
            $canonical = self::node($definition, $node, "nodes.{$id}", $normalizer, $registry, $errors);
            if (!in_array($component->category(), Registry::COMPONENT_HOVER_CATEGORIES, true)) {
                foreach (Registry::stateValues($canonical['style'] ?? [], Registry::COMPONENT_HOVER) as $where) {
                    $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "The component hover is for modules and globals: a {$component->category()} component cannot use it.");
                }
            }
            if (!in_array($component->category(), Registry::STYLE_HOVER_CATEGORIES, true)) {
                foreach (Registry::STYLE_STATES as $state) {
                    $look = $state === Registry::STYLE_HOVER ? 'The style hover' : 'The style focus';
                    foreach (Registry::stateValues($canonical['style'] ?? [], $state) as $where) {
                        $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "{$look} is for the elements of a button or link style: a {$component->category()} component cannot use it.");
                    }
                }
            }
            if ($component->itemOf($variant, $id) === null) {
                foreach (Registry::ITEM_STATES as $state) {
                    foreach (Registry::stateValues($canonical['style'] ?? [], $state) as $where) {
                        $look = match ($state) {
                            Registry::ITEM_HOVER => 'The item hover',
                            Registry::ITEM_FOCUS => 'The item focus',
                            default => "The even item's look",
                        };
                        $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "{$look} is for nodes inside an item (a node the manifest marks item): this node is in none.");
                    }
                }
            }
            if (!$component->isItem($variant, $id)) {
                foreach (Registry::POSITION_STATES as $state) {
                    foreach (Registry::stateValues($canonical['style'] ?? [], $state) as $where) {
                        $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "The first, last and even item looks are for a list item (a node the manifest marks item): node '{$id}' is none.");
                    }
                }
                foreach (Registry::stateValues($canonical['style'] ?? [], Registry::SIBLING_HOVER) as $where) {
                    $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "The look while another item is hovered is for a list item (a node the manifest marks item): node '{$id}' is none.");
                }
            }
            foreach (array_keys($canonical['stateRefs'] ?? []) as $key) {
                $state = $registry->stateOf((string) $key);
                if (in_array($state, [Registry::ITEM_HOVER, Registry::ITEM_FOCUS], true) && $component->itemOf($variant, $id) === null) {
                    $look = $state === Registry::ITEM_HOVER ? 'The item hover' : 'The item focus';
                    $errors[] = self::error("nodes.{$id}.stateRefs.{$key}", 'state_not_allowed', "{$look} is for nodes inside an item (a node the manifest marks item): this node is in none.");
                } elseif ($state === Registry::NOT_FIRST && !$component->isItem($variant, $id)) {
                    $errors[] = self::error("nodes.{$id}.stateRefs.{$key}", 'state_not_allowed', "A style after the first is for a list item (a node the manifest marks item): node '{$id}' is none.");
                } elseif ($state === Registry::STYLE_HOVER && !in_array($component->category(), Registry::STYLE_HOVER_CATEGORIES, true)) {
                    $errors[] = self::error("nodes.{$id}.stateRefs.{$key}", 'state_not_allowed', "The style hover is for the elements of a button or link style: a {$component->category()} component cannot use it.");
                } elseif ($state === Registry::COMPONENT_HOVER && !in_array($component->category(), Registry::COMPONENT_HOVER_CATEGORIES, true)) {
                    $errors[] = self::error("nodes.{$id}.stateRefs.{$key}", 'state_not_allowed', "The component hover is for modules and globals: a {$component->category()} component cannot use it.");
                }
            }
            foreach (Registry::TABS_STATES as $state) {
                if ($component->takesActiveState($state, $id)) {
                    continue;
                }
                foreach (Registry::stateValues($canonical['style'] ?? [], $state) as $where) {
                    $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', $state === Registry::ACTIVE
                        ? "The active look is for an element the component marks active: node '{$id}' is none."
                        : 'The active tab\'s look is for tabs components: this component has no tabs.');
                }
            }
            foreach (Registry::RUNTIME_STATES as $state) {
                if ($component->takesRuntimeState($state, $id)) {
                    continue;
                }
                foreach (Registry::stateValues($canonical['style'] ?? [], $state) as $where) {
                    $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "The {$state} look is for an element the component's runtime marks, or one inside it: node '{$id}' is none.");
                }
            }
            if (!Registry::sticks($canonical['style'] ?? [])) {
                foreach (Registry::stateValues($canonical['style'] ?? [], Registry::STUCK) as $where) {
                    $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "The stuck look is for an element whose position is sticky: node '{$id}' is not sticky.");
                }
            }
            $inSticky = array_filter($component->ancestorsOf($variant, $id), static fn (string $above): bool => Registry::sticks(is_array($nodes[$above]['style'] ?? null) ? $nodes[$above]['style'] : []));
            if ($inSticky === []) {
                foreach (Registry::stateValues($canonical['style'] ?? [], Registry::IN_STUCK) as $where) {
                    $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "The look inside a stuck element is for an element inside a sticky one: node '{$id}' is in none.");
                }
            }
            $inScrolled = array_filter($component->ancestorsOf($variant, $id), static fn (string $above): bool => $component->takesRuntimeState(Registry::SCROLLED, $above));
            if ($inScrolled === []) {
                foreach (Registry::stateValues($canonical['style'] ?? [], Registry::IN_SCROLLED) as $where) {
                    $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "The look inside a scrolled header is for an element inside one the runtime marks scrolled: node '{$id}' is in none.");
                }
            }
            foreach (Registry::CONTROL_STATES as $state => $profiles) {
                if (!Registry::takesControlState($state, (string) $definition['profile'], (string) $definition['tag'], (bool) ($definition['focusable'] ?? false))) {
                    $elements = isset(Registry::CONTROL_TAGS[$state]) ? ' or the elements ' . implode(', ', Registry::CONTROL_TAGS[$state]) : '';
                    foreach (Registry::stateValues($canonical['style'] ?? [], $state) as $where) {
                        $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', "The {$state} look is for the elements of profile " . implode(', ', $profiles) . "{$elements}: node '{$id}' is none.");
                    }
                }
            }
            if ($component->fieldOf($variant, $id) === null) {
                foreach (Registry::FIELD_STATES as $state) {
                    foreach (Registry::stateValues($canonical['style'] ?? [], $state) as $where) {
                        $errors[] = self::error("nodes.{$id}.style.{$where}", 'state_not_allowed', 'The field states are for the parts inside a form field: this node is in none.');
                    }
                }
            }
            // A text's tag (P12): kept only where it differs from the manifest's, the canonical form; '' is no
            // tag, as for the other node fields.
            $tag = self::isMap($node) ? ($node['tag'] ?? null) : null;
            if ($tag !== null && $tag !== '') {
                $choices = $component->tagChoices($variant, $id);
                if ($choices === []) {
                    $errors[] = self::error("nodes.{$id}.tag", 'tag_not_allowed', "Node '{$id}' keeps its tag ({$definition['tag']}): only a text whose tag is " . implode(', ', ComponentDefinition::TEXT_TAGS) . ' may take another.');
                } elseif (!is_string($tag) || !in_array($tag, $choices, true)) {
                    $errors[] = self::error("nodes.{$id}.tag", 'invalid_value', 'Expected one of ' . implode(', ', $choices) . '.');
                } elseif ($tag !== $definition['tag']) {
                    $canonical['tag'] = $tag;
                }
            }
            if ($canonical !== []) {
                $byId[$id] = $canonical;
            }
        }

        $ordered = [];
        foreach ($component->nodeIds($variant) as $id) {
            if (array_key_exists($id, $byId)) {
                $ordered[$id] = $byId[$id];
            }
        }

        return $ordered;
    }

    // Pre:  $definition is the manifest node (with allowedGroups, styleRef, background); $path is
    //       'nodes.<id>'
    // Post: returns the canonical node settings ([] when nothing is set); appends errors
    private static function node(array $definition, mixed $node, string $path, Normalizer $normalizer, Registry $registry, array &$errors): array
    {
        if (!self::isMap($node)) {
            $errors[] = self::error($path, 'invalid_type', 'Expected a map with style, extra, ref, stateRefs, bg and/or tag.');

            return [];
        }
        foreach (array_keys($node) as $key) {
            if (!in_array((string) $key, SettingsForm::NODE_KEYS, true)) {
                $errors[] = self::error("{$path}.{$key}", 'unknown_key', "Unknown key '{$key}'; allowed: " . implode(', ', SettingsForm::NODE_KEYS) . '.');
            }
        }

        $result = [];
        $style = self::style($definition, $node['style'] ?? null, $path, $normalizer, $registry, $errors);
        if ($style !== []) {
            $result['style'] = $style;
        }
        $extra = self::extra($node['extra'] ?? null, "{$path}.extra", $errors);
        if ($extra !== '') {
            $result['extra'] = $extra;
        }
        $ref = self::uid($node['ref'] ?? null, "{$path}.ref", $errors);
        if ($ref !== null && $definition['styleRef'] === null) {
            $errors[] = self::error("{$path}.ref", 'ref_not_allowed', "Node '{$definition['id']}' cannot reference a style preset.");
        } elseif ($ref !== null) {
            $result['ref'] = $ref;
        }
        $stateRefs = self::stateRefs($node['stateRefs'] ?? null, "{$path}.stateRefs", $registry, $errors);
        if ($stateRefs !== [] && $definition['styleRef'] === null) {
            $errors[] = self::error("{$path}.stateRefs", 'ref_not_allowed', "Node '{$definition['id']}' cannot reference a style preset.");
        } elseif ($stateRefs !== []) {
            $result['stateRefs'] = $stateRefs;
        }
        $bg = self::bg($node['bg'] ?? null, "{$path}.bg", $errors);
        if ($bg !== null && !$definition['background']) {
            $errors[] = self::error("{$path}.bg", 'bg_not_allowed', "Node '{$definition['id']}' takes no background image.");
        } elseif ($bg !== null) {
            $result['bg'] = $bg;
        }

        return $result;
    }

    // Pre:  $path is 'nodes.<id>.stateRefs'
    // Post: returns the node's stateRefs (P10) in canonical key order (Registry::stateRefKeys()), a key per
    //       container state, alone or with a breakpoint, naming a preset uid; null or [] is none; appends errors
    //       for a non-map, a key no container state has and a value that is no uid
    private static function stateRefs(mixed $stateRefs, string $path, Registry $registry, array &$errors): array
    {
        if ($stateRefs === null || $stateRefs === []) {
            return [];
        }
        if (!self::isMap($stateRefs)) {
            $errors[] = self::error($path, 'invalid_type', 'Expected a map of state key => preset uid.');

            return [];
        }
        $keys = $registry->stateRefKeys();
        $out = [];
        foreach ($stateRefs as $key => $uid) {
            $key = (string) $key;
            if (!in_array($key, $keys, true)) {
                $errors[] = self::error("{$path}.{$key}", 'unknown_key', "'{$key}' is no state a style preset applies under; allowed: the item hover, the component hover and after the first, alone or with a breakpoint.");
                continue;
            }
            $uid = self::uid($uid, "{$path}.{$key}", $errors);
            if ($uid !== null) {
                $out[$key] = $uid;
            }
        }

        $ordered = [];
        foreach ($keys as $key) {
            if (isset($out[$key])) {
                $ordered[$key] = $out[$key];
            }
        }

        return $ordered;
    }

    // Pre:  $nodePath is 'nodes.<id>'
    // Post: returns the canonical style of the node; every group is checked against the registry and the
    //       node's allowed groups (even with a null value, as the Normalizer does) and normalized on its
    //       own, so one load reports every offending group; appends errors
    private static function style(array $definition, mixed $style, string $nodePath, Normalizer $normalizer, Registry $registry, array &$errors): array
    {
        if ($style === null) {
            return [];
        }
        if (!self::isMap($style)) {
            $errors[] = self::error("{$nodePath}.style", 'invalid_type', 'Expected a map of group => value.');

            return [];
        }
        $normalized = [];
        foreach ($style as $group => $value) {
            $group = (string) $group;
            $at = "{$nodePath}.style.{$group}";
            if ($registry->group($group) === null) {
                $errors[] = self::error($at, 'unknown_group', "Unknown control group '{$group}'.");
                continue;
            }
            if (!in_array($group, $definition['allowedGroups'], true)) {
                $errors[] = self::error($at, 'disallowed_group', "Node '{$definition['id']}' does not allow group '{$group}'.");
                continue;
            }
            try {
                $normalized += $normalizer->normalizeStyle([$group => $value]);
            } catch (InvalidValueException $e) {
                $errors[] = self::error("{$nodePath}.{$e->path}", 'invalid_value', $e->getMessage(), $e->value);
            }
        }

        $ordered = [];
        foreach ($registry->order() as $group) {
            if (array_key_exists($group, $normalized)) {
                $ordered[$group] = $normalized[$group];
            }
        }

        return $ordered;
    }

    // Pre:  none
    // Post: returns $extra's tokens joined by single spaces ('' for null); appends invalid_type for a
    //       non-string, and invalid_value for a token that names a file (the site build would resolve its url(),
    //       image-set() or src() on the build host and publish the file it names), holds a CSS escape, or writes an
    //       at-rule (`[@…]`, which Tailwind writes into the site CSS as it stands: an @import or an @font-face)
    private static function extra(mixed $extra, string $path, array &$errors): string
    {
        if ($extra === null) {
            return '';
        }
        if (!is_string($extra)) {
            $errors[] = self::error($path, 'invalid_type', 'Expected a string of class tokens.');

            return '';
        }
        $tokens = Compiler::splitTokens($extra);
        foreach ($tokens as $token) {
            if (preg_match('/url\(|image-set\(|src\(/i', $token) === 1) {
                $errors[] = self::error($path, 'invalid_value', "'{$token}' names a file: a class token takes no url() or image-set(); a node's background image is its preset's image.");
            } elseif (str_contains($token, '\\')) {
                // The site's CSS toolchain decodes an escape before Vite resolves url()s, so \75rl( is url(.
                $errors[] = self::error($path, 'invalid_value', "'{$token}' holds a CSS escape: a class token takes none, as the build would decode it into a url().");
            } elseif (str_contains($token, '[@')) {
                // Preset files may come from another site (presets/import), so a class never writes a rule of its own.
                $errors[] = self::error($path, 'invalid_value', "'{$token}' writes an at-rule into the site CSS: a class token takes none; a breakpoint or a state is its group's.");
            }
        }

        return implode(' ', $tokens);
    }

    // Pre:  none
    // Post: returns null when $bg is null or both slots are unset, else ['image' => uid|null, 'hover' =>
    //       uid|null]; appends errors
    private static function bg(mixed $bg, string $path, array &$errors): ?array
    {
        if ($bg === null) {
            return null;
        }
        if (!self::isMap($bg)) {
            $errors[] = self::error($path, 'invalid_type', 'Expected a map with image and/or hover.');

            return null;
        }
        foreach (array_keys($bg) as $slot) {
            if (!in_array((string) $slot, SettingsForm::BG_SLOTS, true)) {
                $errors[] = self::error("{$path}.{$slot}", 'unknown_key', "Unknown key '{$slot}'; allowed: " . implode(', ', SettingsForm::BG_SLOTS) . '.');
            }
        }
        $result = [];
        foreach (SettingsForm::BG_SLOTS as $slot) {
            $result[$slot] = self::uid($bg[$slot] ?? null, "{$path}.{$slot}", $errors);
        }

        return $result['image'] === null && $result['hover'] === null ? null : $result;
    }

    // Pre:  none
    // Post: returns every toggle of $component in manifest order, given value or default; appends errors
    private static function toggles(ComponentDefinition $component, mixed $toggles, array &$errors): array
    {
        $given = [];
        if (!self::isMap($toggles)) {
            $errors[] = self::error('toggles', 'invalid_type', 'Expected a map of toggle name => boolean.');
            $toggles = [];
        }
        $defaults = $component->toggleDefaults();
        foreach ($toggles as $name => $value) {
            $name = (string) $name;
            if (!array_key_exists($name, $defaults)) {
                $errors[] = self::error("toggles.{$name}", 'unknown_toggle', "No toggle '{$name}'.");
            } elseif ($value !== null && !is_bool($value)) {
                $errors[] = self::error("toggles.{$name}", 'invalid_type', 'Expected a boolean.');
            } elseif ($value !== null) {
                $given[$name] = $value;
            }
        }

        return array_replace($defaults, $given);
    }

    // Pre:  none
    // Post: returns every option of $component in manifest order, given value or default; appends errors
    private static function options(ComponentDefinition $component, mixed $options, array &$errors): array
    {
        if (!self::isMap($options)) {
            $errors[] = self::error('options', 'invalid_type', 'Expected a map of option name => value.');
            $options = [];
        }
        $result = array_map(static fn (array $option): string => $option['default'], $component->options());
        foreach ($options as $name => $value) {
            $name = (string) $name;
            $definition = $component->options()[$name] ?? null;
            if ($definition === null) {
                $errors[] = self::error("options.{$name}", 'unknown_option', "No option '{$name}'.");
                continue;
            }
            if ($value === null) {
                continue;
            }
            $values = array_column($definition['values'], 'value');
            // An option that takes a drawing of its own (custom 'svg') keeps it in canonical, sanitized form.
            $custom = ($definition['custom'] ?? null) === 'svg' && !in_array($value, $values, true) ? StyleIcons::custom($value) : null;
            if ($custom !== null) {
                $result[$name] = $custom;
                continue;
            }
            if (!in_array($value, $values, true)) {
                $errors[] = self::error("options.{$name}", 'invalid_value', 'Expected one of: ' . implode(', ', $values) . (($definition['custom'] ?? null) === 'svg' ? ', or an SVG icon of shapes only.' : '.'));
                continue;
            }
            $result[$name] = $value;
        }

        return $result;
    }

    // Pre:  $section is 'refs' or 'samples'; $declared is the component's map of that kind
    // Post: returns name => uid for the set entries, in manifest order, a form sample's value a form handle
    //       (ManifestLoader::SAMPLE_FORM); appends $unknownCode for an undeclared name and the value errors
    private static function uidMap(mixed $map, string $section, array $declared, string $unknownCode, array &$errors): array
    {
        if (!self::isMap($map)) {
            $errors[] = self::error($section, 'invalid_type', 'Expected a map of name => uid.');

            return [];
        }
        $given = [];
        foreach ($map as $name => $value) {
            $name = (string) $name;
            if (!array_key_exists($name, $declared)) {
                $errors[] = self::error("{$section}.{$name}", $unknownCode, 'No ' . rtrim($section, 's') . " '{$name}'.");
                continue;
            }
            $uid = ($declared[$name]['kind'] ?? null) === ManifestLoader::SAMPLE_FORM ? self::handle($value, "{$section}.{$name}", $errors) : self::uid($value, "{$section}.{$name}", $errors);
            if ($uid !== null) {
                $given[$name] = $uid;
            }
        }

        $ordered = [];
        foreach (array_keys($declared) as $name) {
            if (array_key_exists($name, $given)) {
                $ordered[$name] = $given[$name];
            }
        }

        return $ordered;
    }

    // Pre:  none
    // Post: returns null for null or '', $value for a string matching UID; appends invalid_type /
    //       invalid_value and returns null otherwise
    private static function uid(mixed $value, string $path, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            $errors[] = self::error($path, 'invalid_type', 'Expected null or a uid string.');

            return null;
        }
        if (preg_match(self::UID, $value) !== 1) {
            $errors[] = self::error($path, 'invalid_value', "'{$value}' is not a uid.");

            return null;
        }

        return $value;
    }

    // Pre:  none
    // Post: returns null for null or '', $value for a string matching FormProvider::HANDLE_PATTERN; appends
    //       invalid_type / invalid_value and returns null otherwise
    private static function handle(mixed $value, string $path, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            $errors[] = self::error($path, 'invalid_type', 'Expected null or a form handle string.');

            return null;
        }
        if (preg_match('/^' . FormProvider::HANDLE_PATTERN . '$/D', $value) !== 1) {
            $errors[] = self::error($path, 'invalid_value', "'{$value}' is not a form handle.");

            return null;
        }

        return $value;
    }

    // Pre:  none
    // Post: returns true for a non-list array; an empty array counts as a (decoded empty JSON) map
    private static function isMap(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    // Pre:  $value, when given, is the value key the registry lacks (InvalidValueException::$value)
    // Post: returns one error entry ['path', 'code', 'message'], with 'value' when $value is given, which validate()
    //       takes out into the result's unknown values
    private static function error(string $path, string $code, string $message, ?string $value = null): array
    {
        return ['path' => $path, 'code' => $code, 'message' => $message] + ($value === null ? [] : ['value' => $value]);
    }
}
