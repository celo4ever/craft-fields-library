<?php

namespace celo4ever\fieldslibrary\controls;

// Builds the conformance fixture of docs/specs/P1-CONTRACTS.md §5 (tests/fixtures/compile-vocabulary.json)
// from a Registry. Every case is chosen from the registry itself, so the same generator serves the real
// registry and small test registries; a case kind the registry cannot express is left out. Expected
// strings and maps come from the PHP Compiler and Normalizer, which are the reference implementation.
// A consumer resolves refs as `uid => case.refs[uid] ?? null` and calls compileNode without a resolver
// when a case has no 'refs'.
/** @internal */
final class FixtureGenerator
{
    public const PREFERRED_BREAKPOINT = 'md';

    private const UNKNOWN_GROUP = 'notAGroup';

    private const UNKNOWN_VALUE = 'not-a-value';

    // Per custom kind (Registry::CUSTOM_KINDS): a canonical value, a spelling of another value that
    // canonicalizes (its whole part's leading zero, its fraction's trailing zeros), a zero (negative where the
    // kind is signed), and a malformed value.
    private const CUSTOM_SAMPLES = [
        'length' => ['value' => '547px', 'spelling' => '0547.50px', 'zero' => '0.0px', 'malformed' => '547'],
        'ratio' => ['value' => '1.1', 'spelling' => '01.250', 'zero' => '0.00', 'malformed' => '1.1px'],
        'em' => ['value' => '-0.02em', 'spelling' => '-0.020em', 'zero' => '-0.0em', 'malformed' => '+0.02em'],
        'cqw' => ['value' => '22.08cqw', 'spelling' => '022.080cqw', 'zero' => '0.0cqw', 'malformed' => '22.08'],
        'gradient' => [
            'value' => 'linear-gradient(135deg,var(--fl-navy)_16.67%,color-mix(in_srgb,var(--fl-navy)_50%,transparent)_50%,transparent_83.33%),radial-gradient(circle_at_92%_8%,var(--fl-navy)_0%,transparent_60%)',
            'spelling' => 'radial-gradient(050.0%_50%_at_25.50%_-0.0%,var(--fl-navy)_0.0%,transparent_0120.0px)',
            'zero' => 'conic-gradient(from_-0deg_at_50%_50%,var(--fl-navy)_-0.0%,var(--fl-navy)_100%)',
            'malformed' => 'linear-gradient(135deg,#051b1d_0%,transparent_100%)',
        ],
        'shadow' => [
            'value' => '0px_-4px_20px_0px_#0000001a,inset_0px_2px_4px_0px_color-mix(in_srgb,var(--fl-navy)_50%,transparent)',
            'spelling' => '00px_-04.0px_20.50px_0px_var(--fl-navy)',
            'zero' => '-0px_-0.0px_0px_-0px_#000000',
            'malformed' => '0px_4px_-6px_0px_#0000001a',
        ],
        'stroke' => [
            'value' => '0px_1px_0px_0px_var(--fl-navy),0px_-0.5px_0px_0px_var(--fl-navy)',
            'spelling' => '00.50px_0px_0px_0px_color-mix(in_srgb,var(--fl-navy)_50.0%,transparent),0px_01px_0px_0px_color-mix(in_srgb,var(--fl-navy)_50.0%,transparent)',
            'zero' => '-0.0px_-2px_0px_0px_var(--fl-navy)',
            'malformed' => '0px_1px_0px_0px_var(--fl-navy),0px_2px_0px_0px_var(--fl-navy)',
        ],
        'percent' => ['value' => '15%', 'spelling' => '072.20%', 'zero' => '0.0%', 'malformed' => '15'],
        'ms' => ['value' => '400ms', 'spelling' => '0450.0ms', 'zero' => '0.0ms', 'malformed' => '400'],
        's' => ['value' => '24s', 'spelling' => '028.0s', 'zero' => '0.0s', 'malformed' => '24'],
        'offset' => ['value' => '-7px', 'spelling' => '-007.50px', 'zero' => '-0.0px', 'malformed' => '-7'],
        'place' => ['value' => '-1.5%', 'spelling' => '-01.50%', 'zero' => '-0.0%', 'malformed' => '-1.5'],
    ];

    private readonly Compiler $compiler;

    private readonly Normalizer $normalizer;

    // Pre:  none
    // Post: the generator draws its cases from $registry
    public function __construct(private readonly Registry $registry)
    {
        $this->compiler = new Compiler($registry);
        $this->normalizer = new Normalizer($registry);
    }

    // Pre:  none
    // Post: returns the fixture as a JSON value: ['registry' => Registry::toJsonValue() without the editor
    //       display (the compiler never reads it), 'cases' => list, 'normalize' => list]; node, refs,
    //       input and expected maps are \stdClass in insertion order;
    //       throws \LogicException if two cases share a name or an error case does not fail as designed
    public function generate(): array
    {
        $cases = array_merge(
            $this->valueCases(),
            $this->mdHoverCases(),
            $this->compositeCases(),
            $this->stateRefCases(),
            $this->rangeCases(),
            $this->customCases(),
        );
        $normalize = [...$this->normalizeCases(), ...$this->rangeNormalizeCases(), ...$this->customNormalizeCases()];
        self::assertUniqueNames($cases, 'cases');
        self::assertUniqueNames($normalize, 'normalize');

        return [
            'registry' => $this->registry->toJsonValue(false),
            'cases' => $cases,
            'normalize' => $normalize,
        ];
    }

    // Pre:  none
    // Post: returns generate() encoded as pretty-printed JSON (JSON_UNESCAPED_SLASHES |
    //       JSON_UNESCAPED_UNICODE) followed by "\n" — the exact contents of the fixture file
    public function toJson(): string
    {
        return json_encode($this->generate(), Registry::JSON_FLAGS | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
    }

    // Pre:  none
    // Post: returns, in registry order, one case per group × value at 'base'; then one per responsive
    //       group × value at the fixture breakpoint; then one per group × state × value at that state
    private function valueCases(): array
    {
        $base = [];
        $breakpoint = [];
        $states = [];
        $bp = $this->fixtureBreakpoint();
        foreach ($this->registry->order() as $group) {
            $def = $this->registry->group($group);
            if ($def === null) {
                continue;
            }
            foreach ($this->valueKeys($group) as $value) {
                $base[] = $this->compileCase("{$group}={$value}@base", ['style' => [$group => $value]]);
                if ($bp !== null && $def['responsive']) {
                    $breakpoint[] = $this->compileCase("{$group}={$value}@{$bp}", ['style' => [$group => [$bp => $value]]]);
                }
            }
            foreach ($this->groupStates($group) as $state) {
                foreach ($this->valueKeys($group) as $value) {
                    $states[] = $this->compileCase("{$group}={$value}@{$state}", ['style' => [$group => [$state => $value]]]);
                }
            }
        }

        return array_merge($base, $breakpoint, $states);
    }

    // Pre:  none
    // Post: returns one '<bp>:<state>' case (first value, first state) per responsive group with states,
    //       in registry order; non-responsive state groups get a normalize error case instead
    private function mdHoverCases(): array
    {
        $bp = $this->fixtureBreakpoint();
        $cases = [];
        foreach ($this->registry->order() as $group) {
            $states = $this->groupStates($group);
            if ($bp === null || $states === [] || !($this->registry->group($group)['responsive'] ?? false)) {
                continue;
            }
            $key = "{$bp}:{$states[0]}";
            $value = $this->valueKeys($group)[0];
            $cases[] = $this->compileCase("{$group}={$value}@{$key}", ['style' => [$group => [$key => $value]]]);
        }

        return $cases;
    }

    // Pre:  none
    // Post: returns the composite cases of §5 item 4 that the registry can express
    private function compositeCases(): array
    {
        $responsive = $this->firstGroup(fn (array $def) => $def['responsive']);
        $stateful = $this->firstGroup(fn (array $def) => $def['states'] !== []);
        $appearance = $this->firstGroup(fn (array $def) => $def['appearance'] && count($def['values']) > 1);
        $appearance2 = $this->firstGroup(fn (array $def, string $name) => $def['appearance'] && $name !== $appearance);
        $local = $this->firstGroup(fn (array $def) => !$def['appearance']);
        $placement = $this->firstGroup(fn (array $def) => !$def['appearance'] && $def['responsive'] && ($def['boxModel']['domain'] ?? null) === 'margin')
            ?? $this->firstGroup(fn (array $def) => !$def['appearance']);
        $bp = $this->fixtureBreakpoint();
        $bps = $this->nonBaseBreakpoints();
        $others = $this->otherGroups([$responsive, $stateful]);
        $first = $others[0] ?? $this->registry->order()[0];
        $last = $others[count($others) - 1] ?? $first;
        $cases = [];

        $style = [$first => $this->valueAt($first, 0), $last => $this->valueAt($last, 0)];
        if ($responsive !== null && $bps !== []) {
            $style[$responsive] = [$bps[count($bps) - 1] => $this->valueAt($responsive, 1), Registry::BASE => $this->valueAt($responsive, 0)];
        }
        if ($stateful !== null) {
            $style[$stateful] = [$this->groupStates($stateful)[0] => $this->valueAt($stateful, 1), Registry::BASE => $this->valueAt($stateful, 0)];
        }
        $cases[] = $this->compileCase('composite: groups compile in registry order, map keys in canonical order', ['style' => $this->reverseOrder($style)]);

        $pair = $this->sharedTokenPair();
        if ($pair !== null) {
            [[$g1, $v1], [$g2, $v2]] = $pair;
            $cases[] = $this->compileCase(
                "composite: a token shared by {$g1}={$v1} and {$g2}={$v2} is kept once",
                ['style' => [$g2 => $v2, $g1 => $v1]],
            );
        }

        if ($appearance !== null && $local !== null) {
            $cases[] = $this->compileCase(
                'ref: local appearance groups are skipped, local non-appearance groups follow the ref tokens',
                ['ref' => 'ref-style', 'style' => [$appearance => $this->valueAt($appearance, 1), $local => $this->valueAt($local, 0)]],
                ['ref-style' => ['style' => [$appearance => $this->valueAt($appearance, 0)]]],
            );
            $cases[] = $this->compileCase(
                'ref: an unresolved uid keeps the local appearance groups',
                ['ref' => 'ref-missing', 'style' => [$appearance => $this->valueAt($appearance, 1), $local => $this->valueAt($local, 0)]],
                [],
            );
        }

        if ($appearance !== null && $placement !== null) {
            $refStyle = [$appearance => $this->valueAt($appearance, 0)];
            if ($appearance2 !== null) {
                $refStyle[$appearance2] = $this->valueAt($appearance2, 0);
            }
            $localStyle = ($this->registry->group($placement)['responsive'] ?? false) && $bp !== null
                ? [$placement => [Registry::BASE => $this->valueAt($placement, 0), $bp => $this->valueAt($placement, 1)]]
                : [$placement => $this->valueAt($placement, 0)];
            $cases[] = $this->compileCase(
                "ref: local placement group {$placement} is added after the ref's appearance",
                ['ref' => 'ref-style', 'style' => $localStyle + [$appearance => $this->valueAt($appearance, 1)], 'extra' => 'local-extra'],
                ['ref-style' => ['style' => $refStyle, 'extra' => 'ref-extra']],
            );
        }

        if ($appearance !== null && $local !== null && $placement !== null) {
            $cases[] = $this->compileCase(
                'ref: a chained ref resolves recursively and skips appearance at every level',
                ['ref' => 'ref-outer', 'style' => [$placement => $this->valueAt($placement, 0), $appearance => $this->valueAt($appearance, 1)]],
                [
                    'ref-outer' => ['ref' => 'ref-inner', 'style' => [$appearance => $this->valueAt($appearance, 1), $local => $this->valueAt($local, 0)]],
                    'ref-inner' => ['style' => [$appearance => $this->valueAt($appearance, 0)]],
                ],
            );
        }

        $bgStyle = $appearance !== null ? [$appearance => $this->valueAt($appearance, 0)] : [];
        $cases[] = $this->compileCase('bg: image and hover append the system classes after the style', ['style' => $bgStyle, 'bg' => ['image' => 'asset-image', 'hover' => 'asset-hover']]);
        $cases[] = $this->compileCase('bg: hover only', ['bg' => ['image' => null, 'hover' => 'asset-hover']]);
        $cases[] = $this->compileCase('bg: empty and null uids add nothing', ['bg' => ['image' => '', 'hover' => null]]);

        $bgTokens = Compiler::splitTokens($this->registry->system()['bgImage']);
        $replacing = $this->firstGroup(static fn (array $def): bool => $def['match'] !== null && array_filter($bgTokens, static fn (string $token): bool => preg_match('/' . $def['match'] . '/', $token) === 1) !== []);
        if ($replacing !== null) {
            $last = count($this->valueKeys($replacing)) - 1;
            $cases[] = $this->compileCase('bg: a set group replaces the bgImage defaults its match accepts', ['style' => [$replacing => $this->valueAt($replacing, $last)], 'bg' => ['image' => 'asset-image', 'hover' => null]]);
            $cases[] = $this->compileCase('bg: the same group set without an image adds no system class', ['style' => [$replacing => $this->valueAt($replacing, $last)]]);
        }

        $localFirstToken = Compiler::splitTokens((string) $this->registry->classFor($first, $this->valueAt($first, 0)))[0];
        $cases[] = $this->compileCase(
            'extra: appended unprefixed after the style, whitespace runs split, duplicates dropped',
            ['style' => [$first => $this->valueAt($first, 0)], 'extra' => "\tcustom-a  {$localFirstToken}\ncustom-a\r\ncustom-b \f"],
        );

        foreach ($this->registry->order() as $group) {
            foreach ($this->registry->group($group)['aliases'] ?? [] as $from => $to) {
                $cases[] = $this->compileCase("alias: {$group}={$from} compiles as {$to}", ['style' => [$group => (string) $from]]);
            }
        }

        $multi = $this->multiTokenUnderPrefix();
        if ($multi !== null) {
            [$group, $value, $key] = $multi;
            $cases[] = $this->compileCase("multi-token value under a prefix: every token of {$group}={$value} gets '{$key}'", ['style' => [$group => [$key => $value]]]);
        }

        if ($appearance !== null && $local !== null) {
            $cases[] = $this->compileCase(
                'composite: ref, style, bg and extra together, deduped across all sources',
                [
                    'ref' => 'ref-style',
                    'style' => [$local => $this->valueAt($local, 0), $appearance => $this->valueAt($appearance, 1)],
                    'bg' => ['image' => 'asset-image', 'hover' => null],
                    'extra' => 'custom-a ' . $this->registry->system()['bgImage'],
                ],
                ['ref-style' => ['style' => [$appearance => $this->valueAt($appearance, 0)], 'extra' => 'custom-a']],
            );
        }

        $nullStyle = [$first => null];
        if ($responsive !== null && $bp !== null) {
            $nullStyle[$responsive] = [$bp => null, Registry::BASE => ''];
        }
        $cases[] = $this->compileCase('null and empty style entries compile to nothing', ['style' => $nullStyle]);
        $cases[] = $this->compileCase('an empty node compiles to an empty string', []);

        return $cases;
    }

    // Pre:  none
    // Post: returns the stateRefs cases (docs/specs/P10-ITEM-HOVER.md) the registry can express, on a node whose ref
    //       resolves: per container state, its key alone and under the fixture breakpoint, each giving the
    //       state's preset's appearance tokens under the key's prefix and leaving its other groups out; the base
    //       preset's own state value taking the state's preset's base value; two keys in their map order; a key
    //       under the fixture breakpoint on the node's own ref, overriding the preset its state's base key gives; an
    //       unresolved uid adding nothing; and nothing at all when the node's own ref does not resolve. [] when
    //       the registry has no container state or no appearance group with states and three values
    private function stateRefCases(): array
    {
        $keys = $this->registry->stateRefKeys();
        $appearance = $this->firstGroup(fn (array $def, string $name): bool => $def['appearance'] && $def['states'] !== [] && count($this->valueKeys($name)) > 2);
        if ($keys === [] || $appearance === null) {
            return [];
        }
        $local = $this->firstGroup(fn (array $def): bool => !$def['appearance']);
        $state = $this->groupStates($appearance)[0];
        $bp = $this->fixtureBreakpoint();
        $refs = [
            'ref-style' => ['style' => [$appearance => $this->valueAt($appearance, 0)]],
            'ref-hovered' => ['style' => [$appearance => $this->valueAt($appearance, 1)] + ($local === null ? [] : [$local => $this->valueAt($local, 0)])],
            'ref-stateful' => ['style' => [$appearance => [Registry::BASE => $this->valueAt($appearance, 0), $state => $this->valueAt($appearance, 2)]]],
        ];

        $cases = [];
        foreach (Registry::REF_STATES as $container) {
            if (in_array($container, $keys, true)) {
                $cases[] = $this->compileCase("stateRefs: {$container} gives the preset's appearance under its prefix, without its other groups", ['ref' => 'ref-style', 'stateRefs' => [$container => 'ref-hovered']], $refs);
            }
            if ($bp !== null && in_array("{$bp}:{$container}", $keys, true)) {
                $cases[] = $this->compileCase("stateRefs: {$bp}:{$container} puts the breakpoint before the state", ['ref' => 'ref-style', 'stateRefs' => ["{$bp}:{$container}" => 'ref-hovered']], $refs);
            }
        }
        $cases[] = $this->compileCase("stateRefs: the base preset's own {$state} value takes the state's preset's base value", ['ref' => 'ref-stateful', 'stateRefs' => [$keys[0] => 'ref-hovered']], $refs);
        if (count($keys) > 1) {
            $cases[] = $this->compileCase('stateRefs: two keys compile in their map order', ['ref' => 'ref-style', 'stateRefs' => [$keys[1] => 'ref-stateful', $keys[0] => 'ref-hovered']], $refs);
        }
        if ($bp !== null && in_array("{$bp}:{$keys[0]}", $keys, true)) {
            $cases[] = $this->compileCase("stateRefs: {$bp}:{$keys[0]} on the node's own ref overrides the preset {$keys[0]} gives", ['ref' => 'ref-style', 'stateRefs' => [$keys[0] => 'ref-hovered', "{$bp}:{$keys[0]}" => 'ref-style']], $refs);
        }
        $cases[] = $this->compileCase('stateRefs: an unresolved uid adds nothing', ['ref' => 'ref-style', 'stateRefs' => [$keys[0] => 'ref-missing']], $refs);
        $cases[] = $this->compileCase('stateRefs: nothing without a resolved ref of the node', ['ref' => 'ref-missing', 'stateRefs' => [$keys[0] => 'ref-hovered'], 'style' => [$appearance => $this->valueAt($appearance, 1)]], $refs);

        return $cases;
    }

    // Pre:  none
    // Post: returns, per range group (P8) in registry order, one case per subset of the breakpoints holding
    //       its first non-neutral value, every breakpoint written out (the others neutral), so the cases pin
    //       the change-point reduction and every run, prefix and max prefix
    private function rangeCases(): array
    {
        $keys = array_column($this->registry->breakpoints(), 'key');
        $cases = [];
        foreach ($this->registry->order() as $group) {
            $neutral = $this->registry->neutralValue($group);
            if ($neutral === null) {
                continue;
            }
            $other = array_values(array_diff($this->valueKeys($group), [$neutral]))[0];
            for ($mask = 0; $mask < 2 ** count($keys); $mask++) {
                $map = [];
                $set = [];
                foreach ($keys as $i => $key) {
                    $on = ($mask >> $i & 1) === 1;
                    $map[$key] = $on ? $other : $neutral;
                    if ($on) {
                        $set[] = $key;
                    }
                }
                $cases[] = $this->compileCase("range: {$group}={$other} at [" . implode(', ', $set) . ']', ['style' => [$group => $map]]);
            }
        }

        return $cases;
    }

    // Pre:  none
    // Post: returns, per range group, the normalize cases of its change-point reduction: a repeated value
    //       dropped, the neutral value dropped below its first change, a neutral scalar dropped
    private function rangeNormalizeCases(): array
    {
        $bps = $this->nonBaseBreakpoints();
        $cases = [];
        foreach ($this->registry->order() as $group) {
            $neutral = $this->registry->neutralValue($group);
            if ($neutral === null || count($bps) < 2) {
                continue;
            }
            $other = array_values(array_diff($this->valueKeys($group), [$neutral]))[0];
            $cases[] = $this->normalizeCase("range: {$group} keeps only the keys where the value changes", [$group => [
                Registry::BASE => $neutral,
                $bps[0] => $other,
                $bps[1] => $other,
                $bps[count($bps) - 1] => $neutral,
            ]]);
            $cases[] = $this->normalizeCase("range: {$group} drops a neutral scalar", [$group => $neutral]);
            $cases[] = $this->normalizeCase("range: {$group} collapses to base when the value never changes back", [$group => [Registry::BASE => $other, $bps[0] => $other]]);
        }

        return $cases;
    }

    // Pre:  none
    // Post: returns, per group taking custom values in registry order, the compile cases of its exact values
    //       (docs/figma/I3B-EXACT-VALUES.md): its kind's value at base, at the fixture breakpoint when the group
    //       is responsive, at each of its states and at '<bp>:<state>' when it has both; a spelling that
    //       compiles as its canonical form; and, when the group has a value key of its kind's syntax, that
    //       key spelled otherwise, which compiles as the enumerated value
    private function customCases(): array
    {
        $bp = $this->fixtureBreakpoint();
        $cases = [];
        foreach ($this->customGroups() as $group => $sample) {
            $value = $sample['value'];
            $def = $this->registry->group($group);
            if ($def === null) {
                continue;
            }
            $keys = [Registry::BASE];
            if ($bp !== null && $def['responsive']) {
                $keys[] = $bp;
            }
            array_push($keys, ...$this->groupStates($group));
            if ($bp !== null && $def['responsive'] && $this->groupStates($group) !== []) {
                $keys[] = "{$bp}:{$this->groupStates($group)[0]}";
            }
            foreach ($keys as $key) {
                $style = $key === Registry::BASE ? [$group => $value] : [$group => [$key => $value]];
                $cases[] = $this->compileCase("custom: {$group}={$value}@{$key}", ['style' => $style]);
            }
            $cases[] = $this->compileCase("custom: {$group}={$sample['spelling']} compiles as its canonical form", ['style' => [$group => $sample['spelling']]]);
            $enumerated = $this->enumeratedOfKind($group);
            if ($enumerated !== null) {
                $cases[] = $this->compileCase("custom: {$group}={$enumerated[1]} compiles as the value {$enumerated[0]}", ['style' => [$group => $enumerated[1]]]);
            }
        }

        return $cases;
    }

    // Pre:  none
    // Post: returns, per group taking custom values, the normalize cases of its exact values: the canonical
    //       form stored (a spelling and a zero, under base and the fixture breakpoint, then the zero alone), an enumerated
    //       value winning over the custom one with the same text, and the errors of a malformed value as a
    //       scalar and under base; then one error case for an exact value on the first group taking none
    private function customNormalizeCases(): array
    {
        $bp = $this->fixtureBreakpoint();
        $cases = [];
        $samples = [];
        foreach ($this->customGroups() as $group => $sample) {
            $samples[] = $sample['value'];
            $def = $this->registry->group($group);
            if ($def === null) {
                continue;
            }
            $input = $bp !== null && $def['responsive']
                ? [$group => [$bp => $sample['zero'], Registry::BASE => $sample['spelling']]]
                : [$group => $sample['spelling']];
            $cases[] = $this->normalizeCase("custom: {$group} stores the canonical form", $input);
            $cases[] = $this->normalizeCase("custom: {$group}={$sample['zero']} stores " . $this->registry->resolveValue($group, $sample['zero']), [$group => $sample['zero']]);
            $enumerated = $this->enumeratedOfKind($group);
            if ($enumerated !== null) {
                $cases[] = $this->normalizeCase("custom: {$group}={$enumerated[1]} resolves to the value {$enumerated[0]}", [$group => $enumerated[1]]);
            }
            $cases[] = $this->errorCase("error: malformed custom value for {$group}", [$group => $sample['malformed']], "style.{$group}");
            $cases[] = $this->errorCase("error: malformed custom value for {$group} under base", [$group => [Registry::BASE => $sample['malformed']]], "style.{$group}." . Registry::BASE);
        }
        $plain = $this->firstGroup(fn (array $def, string $name): bool => $def['custom'] === null && !$def['ranges'] && array_intersect($samples, $this->valueKeys($name)) === []);
        if ($plain !== null && $samples !== []) {
            $cases[] = $this->errorCase("error: exact value {$samples[0]} for {$plain}, which takes none", [$plain => $samples[0]], "style.{$plain}");
        }

        return $cases;
    }

    // Pre:  none
    // Post: returns group => its kind's CUSTOM_SAMPLES entry for every group taking custom values whose sample
    //       value is a custom value of it (not one of its value keys), in registry order
    private function customGroups(): array
    {
        $groups = [];
        foreach ($this->registry->order() as $group) {
            $kind = $this->registry->customKind($group);
            if ($kind !== null && $this->registry->isCustomValue($group, self::CUSTOM_SAMPLES[$kind]['value'])) {
                $groups[$group] = self::CUSTOM_SAMPLES[$kind];
            }
        }

        return $groups;
    }

    // Pre:  $group takes custom values
    // Post: returns [value key, another spelling of it] for the group's first value key that has the syntax
    //       of its custom kind (the spelling with a trailing fractional zero), or null when it has none (a
    //       gradient kind has no number to spell)
    private function enumeratedOfKind(string $group): ?array
    {
        $kind = (string) $this->registry->customKind($group);
        $unit = Registry::CUSTOM_KINDS[$kind]['unit'];
        if ($unit === null) {
            return null;
        }
        foreach ($this->valueKeys($group) as $value) {
            if (Registry::canonicalCustom($kind, $value) === $value) {
                $number = substr($value, 0, strlen($value) - strlen($unit));

                return [$value, $number . (str_contains($number, '.') ? '0' : '.0') . $unit];
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the §5 item 5 normalize cases the registry can express: canonical ordering, base
    //       collapse, null/'' drop, alias resolution, then one case per error path
    private function normalizeCases(): array
    {
        $responsive = $this->firstGroup(fn (array $def) => $def['responsive']);
        $stateful = $this->firstGroup(fn (array $def) => $def['states'] !== []);
        $responsiveStateful = $this->firstGroup(fn (array $def) => $def['responsive'] && $def['states'] !== []);
        $fixed = $this->firstGroup(fn (array $def) => !$def['responsive']);
        $stateless = $this->firstGroup(fn (array $def) => $def['states'] === []);
        $bp = $this->fixtureBreakpoint();
        $bps = $this->nonBaseBreakpoints();
        $others = $this->otherGroups([$responsive, $stateful]);
        $first = $others[0] ?? $this->registry->order()[0];
        $last = $others[count($others) - 1] ?? $first;
        $cases = [];

        $input = [$last => $this->valueAt($last, 0)];
        if ($responsive !== null) {
            $map = [];
            foreach (array_reverse($bps) as $i => $key) {
                $map[$key] = $this->valueAt($responsive, $i + 1);
            }
            $map[Registry::BASE] = $this->valueAt($responsive, 0);
            $input[$responsive] = $map;
        }
        if ($stateful !== null) {
            $input[$stateful] = [$this->groupStates($stateful)[0] => $this->valueAt($stateful, 1), Registry::BASE => $this->valueAt($stateful, 0)];
        }
        $input[$first] = $this->valueAt($first, 0);
        $cases[] = $this->normalizeCase('order: groups by registry order; map keys base, breakpoints, states', $input);

        if ($responsiveStateful !== null && $bp !== null) {
            $states = $this->groupStates($responsiveStateful);
            $cases[] = $this->normalizeCase('order: bp:state keys come last, bp-major', [$responsiveStateful => [
                "{$bp}:{$states[0]}" => $this->valueAt($responsiveStateful, 0),
                $states[0] => $this->valueAt($responsiveStateful, 1),
                $bps[count($bps) - 1] => $this->valueAt($responsiveStateful, 2),
                Registry::BASE => $this->valueAt($responsiveStateful, 0),
            ]]);
        }

        if ($responsive !== null && $bp !== null) {
            $cases[] = $this->normalizeCase('collapse: a map holding only base becomes a scalar', [$responsive => [Registry::BASE => $this->valueAt($responsive, 0)]]);
            $cases[] = $this->normalizeCase('collapse: base is the only entry left after dropping null and empty', [$responsive => [
                $bp => null,
                Registry::BASE => $this->valueAt($responsive, 0),
                $bps[count($bps) - 1] => '',
            ]]);
            $drop = [$first => null, $last => '', $responsive => [$bp => null]];
            if ($stateful !== null) {
                $drop[$stateful] = [];
            }
            $cases[] = $this->normalizeCase('drop: null, empty and emptied groups disappear', $drop);
        }
        $cases[] = $this->normalizeCase('drop: an empty style stays empty', []);

        foreach ($this->registry->order() as $group) {
            $aliases = $this->registry->group($group)['aliases'] ?? [];
            if ($aliases === []) {
                continue;
            }
            $from = (string) array_key_first($aliases);
            $cases[] = $this->normalizeCase("alias: {$group}={$from} resolves to its target", [$group => $from]);
            if (($this->registry->group($group)['responsive'] ?? false) && $bp !== null) {
                $cases[] = $this->normalizeCase("alias: {$group} map entries resolve before ordering", [$group => [$bp => $from, Registry::BASE => $from]]);
            }
        }

        $cases[] = $this->normalizeCase('idempotent: canonical input is returned unchanged', $this->normalizer->normalizeStyle($input));

        $unknown = self::UNKNOWN_GROUP;
        $cases[] = $this->errorCase('error: unknown group', [$first => $this->valueAt($first, 0), $unknown => 'x'], "style.{$unknown}");
        $cases[] = $this->errorCase('error: unknown group is reported even when its value is null', [$unknown => null], "style.{$unknown}");
        $cases[] = $this->errorCase('error: unknown scalar value', [$first => self::UNKNOWN_VALUE], "style.{$first}");
        $cases[] = $this->errorCase('error: unknown value under base', [$first => [Registry::BASE => self::UNKNOWN_VALUE]], "style.{$first}." . Registry::BASE);
        if ($responsive !== null && $bp !== null) {
            $cases[] = $this->errorCase('error: unknown value under a breakpoint', [$responsive => [Registry::BASE => $this->valueAt($responsive, 0), $bp => self::UNKNOWN_VALUE]], "style.{$responsive}.{$bp}");
            $cases[] = $this->errorCase('error: unknown map key', [$responsive => ['default' => $this->valueAt($responsive, 0)]], "style.{$responsive}.default");
            if (count($bps) > 1) {
                $other = $bps[0] === $bp ? $bps[1] : $bps[0];
                $cases[] = $this->errorCase('error: two breakpoints in one key', [$responsive => ["{$bp}:{$other}" => $this->valueAt($responsive, 0)]], "style.{$responsive}.{$bp}:{$other}");
            }
        }
        if ($fixed !== null && $bp !== null) {
            $cases[] = $this->errorCase('error: breakpoint on a non-responsive group', [$fixed => [$bp => $this->valueAt($fixed, 0)]], "style.{$fixed}.{$bp}");
            $cases[] = $this->errorCase('error: a disallowed key is reported even when its value is null', [$fixed => [$bp => null]], "style.{$fixed}.{$bp}");
        }
        $anyState = $this->registry->states()[0]['key'] ?? null;
        if ($stateless !== null && $anyState !== null) {
            $cases[] = $this->errorCase('error: state on a group without that state', [$stateless => [$anyState => $this->valueAt($stateless, 0)]], "style.{$stateless}.{$anyState}");
        }
        if ($stateful !== null) {
            $state = $this->groupStates($stateful)[0];
            $baseState = Registry::BASE . ":{$state}";
            $cases[] = $this->errorCase('error: base combined with a state', [$stateful => [$baseState => $this->valueAt($stateful, 0)]], "style.{$stateful}.{$baseState}");
            if ($bp !== null) {
                $cases[] = $this->errorCase('error: state before breakpoint', [$stateful => ["{$state}:{$bp}" => $this->valueAt($stateful, 0)]], "style.{$stateful}.{$state}:{$bp}");
            }
        }
        foreach ($this->registry->order() as $group) {
            $states = $this->groupStates($group);
            if ($bp === null || $states === [] || ($this->registry->group($group)['responsive'] ?? false)) {
                continue;
            }
            $key = "{$bp}:{$states[0]}";
            $cases[] = $this->errorCase("error: {$key} on non-responsive {$group}", [$group => [$key => $this->valueAt($group, 0)]], "style.{$group}.{$key}");
        }

        return $cases;
    }

    // Pre:  $refs is null (the case has no 'refs') or a map uid => node
    // Post: returns ['name', 'node', 'refs'?, 'expected'] with maps as \stdClass and 'expected' compiled
    //       by the PHP Compiler with resolver uid => $refs[uid] ?? null
    private function compileCase(string $name, array $node, ?array $refs = null): array
    {
        $resolve = $refs === null ? null : static fn (string $uid): ?array => $refs[$uid] ?? null;
        $case = ['name' => $name, 'node' => self::jsonObject($node)];
        if ($refs !== null) {
            $case['refs'] = self::jsonObject($refs);
        }
        $case['expected'] = $this->compiler->compileNode($node, $resolve);

        return $case;
    }

    // Pre:  $input normalizes without error
    // Post: returns ['name', 'input', 'expected'] with maps as \stdClass in their own key order
    private function normalizeCase(string $name, array $input): array
    {
        return [
            'name' => $name,
            'input' => self::jsonObject($input),
            'expected' => self::jsonObject($this->normalizer->normalizeStyle($input)),
        ];
    }

    // Pre:  none
    // Post: returns ['name', 'input', 'expected' => null, 'errorPath' => $path]; throws \LogicException
    //       unless normalizing $input throws InvalidValueException with exactly $path
    private function errorCase(string $name, array $input, string $path): array
    {
        try {
            $this->normalizer->normalizeStyle($input);
        } catch (InvalidValueException $e) {
            if ($e->path !== $path) {
                throw new \LogicException("Fixture case '{$name}' failed at '{$e->path}', expected '{$path}'.");
            }

            return ['name' => $name, 'input' => self::jsonObject($input), 'expected' => null, 'errorPath' => $path];
        }

        throw new \LogicException("Fixture case '{$name}' normalized without the expected error at '{$path}'.");
    }

    // Pre:  none
    // Post: returns PREFERRED_BREAKPOINT if the registry has it, else the first non-base breakpoint, else null
    private function fixtureBreakpoint(): ?string
    {
        $bps = $this->nonBaseBreakpoints();

        return in_array(self::PREFERRED_BREAKPOINT, $bps, true) ? self::PREFERRED_BREAKPOINT : ($bps[0] ?? null);
    }

    // Pre:  none
    // Post: returns the non-base breakpoint keys in registry order
    private function nonBaseBreakpoints(): array
    {
        return array_slice(array_column($this->registry->breakpoints(), 'key'), 1);
    }

    // Pre:  $group is a known group
    // Post: returns the group's state keys in registry state order
    private function groupStates(string $group): array
    {
        $own = $this->registry->group($group)['states'] ?? [];

        return array_values(array_filter(array_column($this->registry->states(), 'key'), static fn (string $state) => in_array($state, $own, true)));
    }

    // Pre:  $group is a known group
    // Post: returns the group's value keys in registry order
    /** @return list<string> */
    private function valueKeys(string $group): array
    {
        return array_map('strval', array_column($this->registry->group($group)['values'] ?? [], 'value'));
    }

    // Pre:  $group is a known group (every group has at least one value)
    // Post: returns the value key at position $index modulo the value count
    private function valueAt(string $group, int $index): string
    {
        $values = $this->valueKeys($group);

        return $values[$index % count($values)];
    }

    // Pre:  $test takes (group definition, group name) and returns bool
    // Post: returns the first group name in registry order for which $test is true, or null
    private function firstGroup(callable $test): ?string
    {
        foreach ($this->registry->order() as $group) {
            if ($test($this->registry->group($group), $group)) {
                return $group;
            }
        }

        return null;
    }

    // Pre:  $exclude lists group names or nulls
    // Post: returns the registry's group names in order, without those in $exclude
    private function otherGroups(array $exclude): array
    {
        return array_values(array_filter($this->registry->order(), static fn (string $group) => !in_array($group, $exclude, true)));
    }

    // Pre:  $style maps known group names to values
    // Post: returns $style with its groups reordered to reverse registry order
    private function reverseOrder(array $style): array
    {
        $reversed = [];
        foreach (array_reverse($this->registry->order()) as $group) {
            if (array_key_exists($group, $style)) {
                $reversed[$group] = $style[$group];
            }
        }

        return $reversed;
    }

    // Pre:  none
    // Post: returns [[g1, v1], [g2, v2]] where g1 precedes g2 in registry order and the two different
    //       classes share a token — the pair whose second member comes earliest in (group, value, token)
    //       order, then whose first member comes earliest — or null
    private function sharedTokenPair(): ?array
    {
        $holders = [];
        foreach ($this->registry->order() as $group) {
            $own = [];
            foreach ($this->valueKeys($group) as $value) {
                $class = (string) $this->registry->classFor($group, $value);
                foreach (Compiler::splitTokens($class) as $token) {
                    foreach ($holders[$token] ?? [] as [$otherGroup, $otherValue, $otherClass]) {
                        if ($otherClass !== $class) {
                            return [[$otherGroup, $otherValue], [$group, $value]];
                        }
                    }
                    $own[$token][] = [$group, $value, $class];
                }
            }
            foreach ($own as $token => $entries) {
                $holders[$token] = array_merge($holders[$token] ?? [], $entries);
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns [group, value, key] for the first multi-token value of a responsive group under the
    //       fixture breakpoint, else of a group with states under its first state; null if neither exists
    private function multiTokenUnderPrefix(): ?array
    {
        $bp = $this->fixtureBreakpoint();
        $candidates = [];
        foreach ($this->registry->order() as $group) {
            $def = $this->registry->group($group);
            if ($def === null) {
                continue;
            }
            $states = $this->groupStates($group);
            foreach ($def['values'] as $entry) {
                if (count(Compiler::splitTokens($entry['class'])) < 2) {
                    continue;
                }
                if ($bp !== null && $def['responsive']) {
                    return [$group, (string) $entry['value'], $bp];
                }
                if ($states !== []) {
                    $candidates[] = [$group, (string) $entry['value'], $states[0]];
                }
            }
        }

        return $candidates[0] ?? null;
    }

    // Pre:  $cases is a list of cases with a 'name'
    // Post: returns normally if every name is unique; throws \LogicException naming a repeat otherwise
    private static function assertUniqueNames(array $cases, string $list): void
    {
        $names = array_column($cases, 'name');
        $repeated = array_diff_key($names, array_unique($names));
        if ($repeated !== []) {
            throw new \LogicException("Fixture {$list} repeat the name '" . reset($repeated) . "'.");
        }
    }

    // Pre:  $map contains only strings, null and nested maps (node, refs and style data hold no lists)
    // Post: returns $map as a \stdClass in its own key order, every nested array also a \stdClass, so an
    //       empty map encodes as {}
    private static function jsonObject(array $map): \stdClass
    {
        $object = new \stdClass();
        foreach ($map as $key => $value) {
            $object->{(string) $key} = is_array($value) ? self::jsonObject($value) : $value;
        }

        return $object;
    }
}
