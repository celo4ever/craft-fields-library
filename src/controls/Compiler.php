<?php

namespace celo4ever\fieldslibrary\controls;

// Compiles a node (docs/specs/P1-CONTRACTS.md §3) into its class string with the algorithm of §4. The TS
// twin in resources/editor/src/core/compile.ts must produce the same string token for token.
/** @internal */
final class Compiler
{
    private const WHITESPACE = '/[\t\n\f\r ]+/';

    // The groups that time a transition. A node whose transition is «Only what changes» while its states change nothing
    // takes none of them: a duration alone transitions every property (transition-property's initial value is all).
    private const TIMING_GROUPS = ['transitionDuration', 'transitionEase', 'transitionDelay'];

    private readonly Normalizer $normalizer;

    // Pre:  none
    // Post: the compiler resolves styles, classes and prefixes against $registry
    public function __construct(private readonly Registry $registry)
    {
        $this->normalizer = new Normalizer($registry);
    }

    // Pre:  none
    // Post: returns the registry the compiler compiles with
    public function registry(): Registry
    {
        return $this->registry;
    }

    // Pre:  none
    // Post: returns the tokens of $classes split on runs of ASCII whitespace (tab, LF, FF, CR, space),
    //       in order, with empty strings dropped
    public static function splitTokens(string $classes): array
    {
        return preg_split(self::WHITESPACE, $classes, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    // Pre:  $node may hold 'style' (map), 'extra' (string|null), 'ref' (string|null) and 'bg'
    //       (null or ['image' => string|null, 'hover' => string|null]); $resolveRef, when given, maps a
    //       ref uid to a node array or null
    // Post: returns the §4 class string: ref tokens, then each stateRefs preset's appearance tokens under its
    //       key's prefix (stateRefTokens(), P10), then style tokens in registry order (appearance groups skipped
    //       when a ref resolved; a range group as rangeTokens(); the TIMING_GROUPS skipped while the transition is
    //       «Only what changes», changesOnly(), and the node's states change nothing), then bg tokens (a bgImage token left out when the match of a group
    //       the node emitted accepts it, so bgSize, bgPosition and bgRepeat replace the bundle's defaults),
    //       then extra tokens, joined by one space with the
    //       first occurrence of each token kept; throws InvalidValueException for a style the registry
    //       rejects, a malformed 'style'/'ref'/'bg'/'extra' field, or a ref that resolves back to itself
    public function compileNode(array $node, ?callable $resolveRef = null): string
    {
        return $this->compile($node, $resolveRef, []);
    }

    // Pre:  as compileNode(); $chain lists the ref uids already being compiled above this node
    // Post: as compileNode(); throws InvalidValueException('ref') if this node's ref is already in $chain
    private function compile(array $node, ?callable $resolveRef, array $chain): string
    {
        $tokens = [];
        $skipAppearance = false;

        $ref = self::optionalString($node['ref'] ?? null, 'ref');
        if ($ref !== '' && $resolveRef !== null) {
            if (in_array($ref, $chain, true)) {
                throw new InvalidValueException('ref', "Reference cycle through '{$ref}'.");
            }
            $refNode = $resolveRef($ref);
            if ($refNode !== null) {
                if (!is_array($refNode)) {
                    throw new InvalidValueException('ref', "The resolver returned neither a node nor null for '{$ref}'.");
                }
                array_push($tokens, ...self::splitTokens($this->compile($refNode, $resolveRef, [...$chain, $ref])));
                $skipAppearance = true;
                array_push($tokens, ...$this->stateRefTokens($node['stateRefs'] ?? null, $refNode, $resolveRef));
            }
        }

        $style = $node['style'] ?? [];
        if (!is_array($style)) {
            throw new InvalidValueException('style', 'The style must be a map of group => value.');
        }
        $emitted = [];
        $animated = null;
        $untimed = null;
        foreach ($this->normalizer->normalizeStyle($style) as $group => $value) {
            if ($skipAppearance && ($this->registry->group($group)['appearance'] ?? false)) {
                continue;
            }
            if (in_array($group, self::TIMING_GROUPS, true)) {
                $untimed ??= $this->changesOnly($node, $resolveRef, $chain) && ($animated ??= $this->animated($node, $resolveRef, $chain)) === [];
                if ($untimed) {
                    continue;
                }
            }
            $emitted[] = $group;
            $entries = is_array($value) ? $value : [Registry::BASE => $value];
            if ($this->registry->group($group)['ranges'] ?? false) {
                array_push($tokens, ...$this->rangeTokens($group, $entries));
                continue;
            }
            foreach ($entries as $key => $valueKey) {
                $class = $this->registry->classFor($group, $valueKey);
                if ($class === null) {
                    throw new InvalidValueException("style.{$group}.{$key}", "Unknown value '{$valueKey}' for group '{$group}'.", (string) $valueKey);
                }
                if (str_contains($class, Registry::ANIMATED)) {
                    $animated ??= $this->animated($node, $resolveRef, $chain);
                    if ($animated === []) {
                        continue;
                    }
                    $class = str_replace(Registry::ANIMATED, implode(',', $animated), $class);
                }
                $prefix = $this->registry->prefixFor((string) $key);
                foreach (self::splitTokens($class) as $token) {
                    $tokens[] = $prefix . $token;
                }
            }
        }

        $bg = $node['bg'] ?? null;
        if ($bg !== null && !is_array($bg)) {
            throw new InvalidValueException('bg', "The bg field must be null or a map with 'image' and 'hover'.");
        }
        $system = $this->registry->system();
        if (self::optionalString($bg['image'] ?? null, 'bg.image') !== '') {
            foreach (self::splitTokens($system['bgImage']) as $token) {
                if (!$this->replaced($token, $emitted)) {
                    $tokens[] = $token;
                }
            }
        }
        if (self::optionalString($bg['hover'] ?? null, 'bg.hover') !== '') {
            array_push($tokens, ...self::splitTokens($system['bgHoverImage']));
        }

        array_push($tokens, ...self::splitTokens(self::optionalString($node['extra'] ?? null, 'extra')));

        return implode(' ', array_unique($tokens, SORT_STRING));
    }

    // Pre:  $node is the node being compiled, its ref and style well formed (compile() checked them); $resolveRef and
    //       $chain as compile()
    // Post: returns whether the node's transition is «Only what changes» (Registry::ANIMATED): its own value, else the
    //       one its resolved ref draws with; false when neither sets one
    private function changesOnly(array $node, ?callable $resolveRef, array $chain): bool
    {
        $own = $this->normalizer->normalizeStyle(is_array($node['style'] ?? null) ? $node['style'] : [])['transition'] ?? null;
        if ($own !== null) {
            foreach (is_array($own) ? $own : [$own] as $valueKey) {
                if (str_contains((string) $this->registry->classFor('transition', $valueKey), Registry::ANIMATED)) {
                    return true;
                }
            }

            return false;
        }
        $ref = $node['ref'] ?? null;
        $refNode = is_string($ref) && $ref !== '' && $resolveRef !== null && !in_array($ref, $chain, true) ? $resolveRef($ref) : null;

        return is_array($refNode) && $this->changesOnly($refNode, $resolveRef, [...$chain, $ref]);
    }

    // Pre:  $node is the node being compiled, its ref and stateRefs well formed (compile() checked them); $resolveRef and
    //       $chain as compile()
    // Post: returns the CSS properties the node's states change, in registry order, each once: the 'animates' of every
    //       group a state value of the node sets (Registry::animatedBy()), its resolved ref's own, and each stateRefs
    //       preset's appearance groups under its key; the node's own appearance groups count only while no ref
    //       resolves, as compile() emits them
    private function animated(array $node, ?callable $resolveRef, array $chain): array
    {
        $properties = [];
        $groups = $this->animatedGroups($node, $resolveRef, $chain);
        foreach ($this->registry->order() as $group) {
            if (isset($groups[$group])) {
                array_push($properties, ...($this->registry->group($group)['animates'] ?? []));
            }
        }

        return array_values(array_unique($properties));
    }

    // Pre:  as animated()
    // Post: returns group => true for each group whose values animate under a state the node or its ref sets
    private function animatedGroups(array $node, ?callable $resolveRef, array $chain): array
    {
        $groups = [];
        $mark = function (string $group, string $key) use (&$groups): void {
            if ($this->registry->animatedBy($group, $key) !== []) {
                $groups[$group] = true;
            }
        };
        $ref = $node['ref'] ?? null;
        $refNode = is_string($ref) && $ref !== '' && $resolveRef !== null && !in_array($ref, $chain, true) ? $resolveRef($ref) : null;
        if (is_array($refNode)) {
            $groups = $this->animatedGroups($refNode, $resolveRef, [...$chain, $ref]);
            foreach (is_array($node['stateRefs'] ?? null) ? $node['stateRefs'] : [] as $key => $uid) {
                $preset = is_string($uid) && $uid !== '' ? $resolveRef($uid) : null;
                foreach (is_array($preset) && is_array($preset['style'] ?? null) ? $this->normalizer->normalizeStyle($preset['style']) : [] as $group => $value) {
                    if ($this->registry->group($group)['appearance'] ?? false) {
                        $mark($group, (string) $key);
                    }
                }
            }
        }
        foreach ($this->normalizer->normalizeStyle(is_array($node['style'] ?? null) ? $node['style'] : []) as $group => $value) {
            if (is_array($refNode) && ($this->registry->group($group)['appearance'] ?? false)) {
                continue;
            }
            foreach (is_array($value) ? array_keys($value) : [] as $key) {
                $mark($group, (string) $key);
            }
        }

        return $groups;
    }

    // Pre:  $stateRefs is a node's stateRefs (style key of a container state => preset uid) or null; $base is
    //       the style node of the node's resolved ref; $resolveRef as compileNode()
    // Post: returns, for each key whose uid resolves, that preset's appearance tokens (its values in every state
    //       of the groups Registry marks appearance) under the key's prefix ('lg:group-hover/item:bg-white');
    //       where $base sets a group in a state that preset leaves unset, the preset's own base value of the
    //       group is given that state too, so the base style's own hover never shows through; throws
    //       InvalidValueException for a malformed map or a key no container state has
    private function stateRefTokens(mixed $stateRefs, array $base, callable $resolveRef): array
    {
        if ($stateRefs === null) {
            return [];
        }
        if (!is_array($stateRefs)) {
            throw new InvalidValueException('stateRefs', 'The stateRefs must be a map of state key => preset uid.');
        }
        $tokens = [];
        $baseStyle = $this->normalizer->normalizeStyle(is_array($base['style'] ?? null) ? $base['style'] : []);
        foreach ($stateRefs as $key => $uid) {
            $key = (string) $key;
            if (!in_array($key, $this->registry->stateRefKeys(), true)) {
                throw new InvalidValueException("stateRefs.{$key}", "'{$key}' is no state of the node's container.");
            }
            $preset = is_string($uid) && $uid !== '' ? $resolveRef($uid) : null;
            if (!is_array($preset)) {
                continue;
            }
            $prefix = (string) $this->registry->prefixFor($key);
            $style = $this->normalizer->normalizeStyle(is_array($preset['style'] ?? null) ? $preset['style'] : []);
            foreach ($this->registry->order() as $group) {
                if ((!isset($style[$group]) && !isset($baseStyle[$group])) || !($this->registry->group($group)['appearance'] ?? false)) {
                    continue;
                }
                $value = $style[$group] ?? null;
                $entries = $value === null ? [] : (is_array($value) ? $value : [Registry::BASE => $value]);
                foreach (is_array($baseStyle[$group] ?? null) ? array_keys($baseStyle[$group]) : [] as $state) {
                    if ($this->registry->stateOf((string) $state) !== null && !isset($entries[$state]) && isset($entries[Registry::BASE])) {
                        $entries[$state] = $entries[Registry::BASE];
                    }
                }
                foreach ($entries as $entryKey => $valueKey) {
                    $class = $this->registry->classFor($group, $valueKey);
                    if ($class === null) {
                        continue;
                    }
                    foreach (self::splitTokens($class) as $token) {
                        $tokens[] = $prefix . $this->registry->prefixFor((string) $entryKey) . $token;
                    }
                }
            }
        }

        return $tokens;
    }

    // Pre:  $group is a range group; $entries is its canonical value as breakpoint key => value key
    // Post: returns, for each run of consecutive breakpoints sharing a value other than the neutral one
    //       (each breakpoint taking the value set at it or below it, the neutral value below base), that
    //       value's tokens under the run's range: the first breakpoint's prefix unless the run starts at
    //       base, then the max prefix of the breakpoint after the run unless the run reaches the last
    //       ('md:max-lg:hidden!')
    private function rangeTokens(string $group, array $entries): array
    {
        $keys = array_column($this->registry->breakpoints(), 'key');
        $effective = [];
        $current = $this->registry->neutralValue($group);
        foreach ($keys as $key) {
            $current = $entries[$key] ?? $current;
            $effective[] = $current;
        }

        $tokens = [];
        $last = count($keys) - 1;
        for ($start = 0; $start <= $last; $start = $end + 1) {
            $end = $start;
            while ($end < $last && $effective[$end + 1] === $effective[$start]) {
                $end++;
            }
            $prefix = $this->registry->prefixFor($keys[$start]) . ($end < $last ? $this->registry->maxPrefixFor($keys[$end + 1]) : '');
            foreach (self::splitTokens($this->registry->classFor($group, $effective[$start]) ?? '') as $token) {
                $tokens[] = $prefix . $token;
            }
        }

        return $tokens;
    }

    // Pre:  $groups are registry groups the node emitted tokens for
    // Post: returns true when the match pattern of one of $groups accepts $token
    private function replaced(string $token, array $groups): bool
    {
        foreach ($groups as $group) {
            $match = $this->registry->group($group)['match'] ?? null;
            if ($match !== null && preg_match('/' . $match . '/', $token) === 1) {
                return true;
            }
        }

        return false;
    }

    // Pre:  none
    // Post: returns '' for null and $value itself for a string; throws InvalidValueException at $path otherwise
    private static function optionalString(mixed $value, string $path): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value)) {
            throw new InvalidValueException($path, "The {$path} field must be a string or null.");
        }

        return $value;
    }
}
