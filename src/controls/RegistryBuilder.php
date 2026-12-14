<?php

namespace celo4ever\fieldslibrary\controls;

// Turns the registry source files (docs/specs/P1-CONTRACTS.md §1) into a Registry: loads them in the
// fixed domain order, fills optional group keys, expands `@tokens` / `@scale` value entries and hands
// the §2 shape to Registry::fromArray() for validation. Source errors throw \UnexpectedValueException.
//
// The optional display/ directory holds the editor display data (P4-CONTRACTS §3.1). DisplayBuilder
// completes it with what the expansion knows (each value's provenance) and what the classes say
// (swatches, px, CSS variables); it travels with the registry but stays out of its hash.
/** @internal */
final class RegistryBuilder
{
    // Compile order of the group files (§1), not the alphabetical or the domain-list order.
    public const DOMAINS = ['typography', 'color', 'spacing', 'layout', 'position', 'flex', 'border', 'image', 'effects', 'button', 'link', 'interaction', 'form'];

    public const SOURCE_FILES = ['sections', 'breakpoints', 'states', 'profiles', 'system'];

    // Files of the optional display/ directory (P4-CONTRACTS §3.1), each returning an array.
    public const DISPLAY_FILES = ['breakpoints', 'groups', 'values', 'sectionOverrides', 'bgSlots', 'stateSections', 'stateTriggers', 'sectionLayout'];

    // Provenance of an expanded value (REG3): a token set, the brand section padding, the Tailwind
    // spacing scale, or a literal source entry.
    public const PROVENANCE_TOKEN = 'token';
    public const PROVENANCE_SECTION = 'section';
    public const PROVENANCE_SCALE = 'scale';
    public const PROVENANCE_LITERAL = 'literal';

    // A token the Brand names (a colour of its Figma foundations, $tokenLabels): the design's own, which the editor
    // offers first. Display only: the registry's values and hash are the same.
    public const PROVENANCE_DESIGN = 'design';

    public const SCALES = [
        // Every Tailwind 4 spacing step from 0 to 96 (4 px apart, halves below 4): Tailwind 4 generates any
        // of them, and a Figma import measures to the pixel (docs/internal/figma/PLAN.md D6).
        'tailwind-spacing' => [
            '0', 'px', '0.5', '1', '1.5', '2', '2.5', '3', '3.5', '4', '5', '6', '7', '8', '9', '10', '11', '12',
            '13', '14', '15', '16', '17', '18', '19', '20', '21', '22', '23', '24', '25', '26', '27', '28', '29', '30',
            '31', '32', '33', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44', '45', '46', '47', '48',
            '49', '50', '51', '52', '53', '54', '55', '56', '57', '58', '59', '60', '61', '62', '63', '64', '65', '66',
            '67', '68', '69', '70', '71', '72', '73', '74', '75', '76', '77', '78', '79', '80', '81', '82', '83', '84',
            '85', '86', '87', '88', '89', '90', '91', '92', '93', '94', '95', '96',
        ],
    ];

    private const GROUP_REQUIRED = ['label', 'section', 'widget', 'values'];

    private const GROUP_DEFAULTS = [
        'responsive' => false,
        'ranges' => false,
        'states' => [],
        'appearance' => false,
        'universal' => false,
        'boxModel' => null,
        'match' => null,
        'visibleWhen' => null,
        'aliases' => [],
        'animates' => null,
        'animatesIn' => null,
    ];

    // Pre:  $dir is the source root (src/controls) holding groups/<domain>.php for every DOMAINS entry
    //       and <name>.php for every SOURCE_FILES entry, each file returning an array; an optional
    //       display/ directory holds display/<name>.php for every DISPLAY_FILES entry
    // Post: returns ['groups' => name => GroupDef in compile order, 'sections', 'breakpoints', 'states',
    //       'profiles', 'system'], plus 'display' => name => array when display/ exists; throws
    //       \UnexpectedValueException naming the file if a source is missing, unexpected, not an array,
    //       or a group name repeats across files
    public static function loadSources(string $dir): array
    {
        $dir = rtrim($dir, '/');
        $groupsDir = $dir . '/groups';
        if (!is_dir($groupsDir)) {
            throw new \UnexpectedValueException("Control sources not found: {$groupsDir} does not exist.");
        }

        $expected = array_map(static fn (string $domain) => $domain . '.php', self::DOMAINS);
        $present = array_map('basename', glob($groupsDir . '/*.php') ?: []);
        $missing = array_values(array_diff($expected, $present));
        $unexpected = array_values(array_diff($present, $expected));
        if ($missing !== []) {
            throw new \UnexpectedValueException("Control sources incomplete: missing groups/" . implode(', groups/', $missing) . " in {$dir}.");
        }
        if ($unexpected !== []) {
            throw new \UnexpectedValueException("Unexpected group file(s) groups/" . implode(', groups/', $unexpected) . ' (allowed domains: ' . implode(', ', self::DOMAINS) . ').');
        }

        $groups = [];
        $origin = [];
        foreach (self::DOMAINS as $domain) {
            $file = "groups/{$domain}.php";
            foreach (self::requireArray("{$dir}/{$file}") as $name => $def) {
                if (!is_string($name)) {
                    throw new \UnexpectedValueException("{$file}: group keys must be group names, got index {$name}.");
                }
                if (isset($origin[$name])) {
                    throw new \UnexpectedValueException("Group '{$name}' is defined in both {$origin[$name]} and {$file}.");
                }
                $origin[$name] = $file;
                $groups[$name] = $def;
            }
        }

        $sources = ['groups' => $groups];
        foreach (self::SOURCE_FILES as $name) {
            $sources[$name] = self::requireArray("{$dir}/{$name}.php");
        }
        if (is_dir("{$dir}/display")) {
            $sources['display'] = [];
            foreach (self::DISPLAY_FILES as $name) {
                $sources['display'][$name] = self::requireArray("{$dir}/display/{$name}.php");
            }
        }

        return $sources;
    }

    // Pre:  $sources has the keys loadSources() returns ('display' optional); $tokenSets maps set name =>
    //       list of token strings (TokenSets::defaults() for deterministic output); $tokenLabels maps a token
    //       to the name the Brand gives it (CraftTokenSets::labels())
    // Post: returns the validated Registry whose order is the source group order and whose values are
    //       expanded (§1.1), carrying the DisplayBuilder display when $sources has 'display' (its hash
    //       is the same either way, $tokenLabels reaching the display only); throws \UnexpectedValueException
    //       on any source or registry error
    public static function build(array $sources, array $tokenSets, array $tokenLabels = []): Registry
    {
        $required = array_merge(['groups'], self::SOURCE_FILES);
        $keys = array_map('strval', array_keys($sources));
        $missing = array_values(array_diff($required, $keys));
        $unknown = array_values(array_diff($keys, [...$required, 'display']));
        if ($missing !== [] || $unknown !== []) {
            throw new \UnexpectedValueException('sources: missing keys [' . implode(', ', $missing) . '], unknown keys [' . implode(', ', $unknown) . '].');
        }
        self::checkTokenSets($tokenSets);
        if (!is_array($sources['groups'])) {
            throw new \UnexpectedValueException('sources.groups: must be a map of group name => definition.');
        }

        $groups = [];
        $provenance = [];
        $absent = [];
        foreach ($sources['groups'] as $name => $def) {
            if (!is_string($name)) {
                throw new \UnexpectedValueException("sources.groups: group keys must be group names, got index {$name}.");
            }
            // A group whose values all come from token sets has no values while its sets are empty: it is left out, and
            // out of the profiles.
            if (self::onlyTokens($def) && self::expandsToNothing($def, $tokenSets)) {
                $absent[] = $name;
                continue;
            }
            [$groups[$name], $provenance[$name]] = self::buildGroup($name, $def, $tokenSets);
        }
        $profiles = $sources['profiles'];
        if ($absent !== [] && is_array($profiles)) {
            $profiles = array_map(static fn (mixed $list): mixed => is_array($list) ? array_values(array_diff($list, $absent)) : $list, $profiles);
        }

        $system = $sources['system'];
        if (is_array($system)) {
            $system = array_map(static fn (mixed $classes) => is_string($classes) ? self::normalizeClass($classes) : $classes, $system);
        }

        $data = [
            'version' => Registry::VERSION,
            'breakpoints' => $sources['breakpoints'],
            'states' => $sources['states'],
            'sections' => $sources['sections'],
            'profiles' => $profiles,
            'order' => array_keys($groups),
            'groups' => $groups,
            'system' => $system,
        ];
        if (array_key_exists('display', $sources)) {
            if (!is_array($sources['display'])) {
                throw new \UnexpectedValueException('sources.display: must be a map of display file => array.');
            }
            $data['display'] = DisplayBuilder::build($sources['display'], $groups, $provenance, $tokenLabels);
        }

        return Registry::fromArray($data);
    }

    // Pre:  none
    // Post: returns true when $def's values are a non-empty list of `@tokens` entries only
    private static function onlyTokens(mixed $def): bool
    {
        $values = is_array($def) ? ($def['values'] ?? null) : null;
        if (!is_array($values) || $values === []) {
            return false;
        }
        foreach ($values as $entry) {
            if (!is_array($entry) || !array_key_exists('@tokens', $entry)) {
                return false;
            }
        }

        return true;
    }

    // Pre:  $def passed onlyTokens(); $tokenSets is as for build()
    // Post: returns true when every set its entries name is a known, empty set (an unknown set is left to
    //       buildGroup(), which refuses it)
    private static function expandsToNothing(array $def, array $tokenSets): bool
    {
        foreach ($def['values'] as $entry) {
            $set = $entry['@tokens'];
            if (!is_string($set) || !array_key_exists($set, $tokenSets) || $tokenSets[$set] !== []) {
                return false;
            }
        }

        return true;
    }

    // Pre:  $tokenSets is as for build()
    // Post: returns normally if every set is a list of non-empty, whitespace-free strings; throws otherwise
    private static function checkTokenSets(array $tokenSets): void
    {
        foreach ($tokenSets as $set => $tokens) {
            if (!is_array($tokens) || !array_is_list($tokens)) {
                throw new \UnexpectedValueException("tokenSets.{$set}: must be a list of tokens.");
            }
            foreach ($tokens as $token) {
                if (!is_string($token) || preg_match(Registry::VALUE_KEY, $token) !== 1) {
                    throw new \UnexpectedValueException("tokenSets.{$set}: invalid token " . json_encode($token) . '.');
                }
            }
        }
    }

    // Pre:  $tokenSets has passed checkTokenSets()
    // Post: returns [group in §2 shape: every GROUP_KEYS key present (optional ones defaulted), values
    //       expanded; value key => provenance]; throws on an unknown or missing source key
    private static function buildGroup(string $name, mixed $def, array $tokenSets): array
    {
        $at = "groups.{$name}";
        if (!is_array($def)) {
            throw new \UnexpectedValueException("{$at}: must be a map.");
        }
        $keys = array_map('strval', array_keys($def));
        $unknown = array_values(array_diff($keys, Registry::GROUP_KEYS));
        $missing = array_values(array_diff(self::GROUP_REQUIRED, $keys));
        if ($unknown !== [] || $missing !== []) {
            throw new \UnexpectedValueException("{$at}: unknown keys [" . implode(', ', $unknown) . '], missing keys [' . implode(', ', $missing) . '].');
        }

        $group = [];
        foreach (Registry::GROUP_KEYS as $key) {
            $group[$key] = array_key_exists($key, $def) ? $def[$key] : (self::GROUP_DEFAULTS[$key] ?? null);
        }
        [$group['values'], $provenance] = self::expandValues($group['values'], "{$at}.values", $tokenSets);

        return [$group, $provenance];
    }

    // Pre:  $tokenSets has passed checkTokenSets()
    // Post: returns [the literal value list in source order: literals kept, `@tokens` / `@scale` entries
    //       expanded in place, classes whitespace-normalized; value key => provenance]; throws if any
    //       value key repeats after expansion
    private static function expandValues(mixed $entries, string $at, array $tokenSets): array
    {
        if (!is_array($entries) || !array_is_list($entries) || $entries === []) {
            throw new \UnexpectedValueException("{$at}: must be a non-empty list.");
        }

        $values = [];
        $origin = [];
        $provenance = [];
        foreach ($entries as $i => $entry) {
            $where = "{$at}[{$i}]";
            foreach (self::expandEntry($entry, $where, $tokenSets) as $value) {
                $key = $value['value'];
                if (isset($origin[$key])) {
                    throw new \UnexpectedValueException("{$where}: value key '{$key}' repeats (first produced by {$origin[$key]}).");
                }
                $origin[$key] = $where;
                $provenance[$key] = self::provenance($entry, $value['class']);
                $values[] = $value;
            }
        }

        return [$values, $provenance];
    }

    // Pre:  $entry is the source entry that produced a value with class $class
    // Post: returns PROVENANCE_TOKEN for an `@tokens` entry, PROVENANCE_SCALE for an `@scale` entry, and
    //       for a literal entry PROVENANCE_SECTION when its class reads a --fl-section-* variable, else
    //       PROVENANCE_LITERAL
    private static function provenance(array $entry, string $class): string
    {
        return match (true) {
            array_key_exists('@tokens', $entry) => self::PROVENANCE_TOKEN,
            array_key_exists('@scale', $entry) => self::PROVENANCE_SCALE,
            str_contains($class, 'var(--fl-section-') => self::PROVENANCE_SECTION,
            default => self::PROVENANCE_LITERAL,
        };
    }

    // Pre:  $tokenSets has passed checkTokenSets()
    // Post: returns the literal entries ['value', 'class'(, 'label')] one source entry stands for, in
    //       token/scale order (none for a literal that `yields` to a token set holding its key); throws on an unknown
    //       set or scale, a missing placeholder or a bad key
    private static function expandEntry(mixed $entry, string $where, array $tokenSets): array
    {
        if (!is_array($entry)) {
            throw new \UnexpectedValueException("{$where}: must be a map.");
        }

        if (array_key_exists('@tokens', $entry)) {
            self::checkEntryKeys($entry, ['@tokens', 'class'], ['@tokens', 'class'], $where);
            $set = $entry['@tokens'];
            if (!is_string($set) || !array_key_exists($set, $tokenSets)) {
                throw new \UnexpectedValueException("{$where}: unknown token set " . json_encode($set) . '.');
            }

            return self::substitute($tokenSets[$set], $entry['class'], '{token}', $where);
        }

        if (array_key_exists('@scale', $entry)) {
            self::checkEntryKeys($entry, ['@scale', 'class'], ['@scale', 'class'], $where);
            $scale = $entry['@scale'];
            if (!is_string($scale) || !array_key_exists($scale, self::SCALES)) {
                throw new \UnexpectedValueException("{$where}: unknown scale " . json_encode($scale) . '.');
            }

            return self::substitute(self::SCALES[$scale], $entry['class'], '{n}', $where);
        }

        self::checkEntryKeys($entry, ['value', 'class', 'label', 'yields'], ['value', 'class'], $where);
        $key = $entry['value'];
        if (is_int($key)) {
            $key = (string) $key;
        }
        if (!is_string($key) || !is_string($entry['class'])) {
            throw new \UnexpectedValueException("{$where}: 'value' and 'class' must be strings.");
        }
        if (array_key_exists('yields', $entry)) {
            $set = $entry['yields'];
            if (!is_string($set) || !array_key_exists($set, $tokenSets)) {
                throw new \UnexpectedValueException("{$where}: unknown token set " . json_encode($set) . ' to yield to.');
            }
            // A literal that yields stands down when its token set holds a token of its key.
            if (in_array($key, $tokenSets[$set], true)) {
                return [];
            }
        }
        $value = ['value' => $key, 'class' => self::normalizeClass($entry['class'])];
        if (array_key_exists('label', $entry)) {
            $value['label'] = $entry['label'];
        }

        return [$value];
    }

    // Pre:  $keys is a list of value keys; $placeholder is '{token}' or '{n}'
    // Post: returns one ['value' => key, 'class' => $class with $placeholder replaced by key] per key;
    //       throws if $class is not a string containing $placeholder
    private static function substitute(array $keys, mixed $class, string $placeholder, string $where): array
    {
        if (!is_string($class) || !str_contains($class, $placeholder)) {
            throw new \UnexpectedValueException("{$where}: 'class' must be a string containing {$placeholder}.");
        }

        return array_map(
            static fn (string $key) => ['value' => $key, 'class' => self::normalizeClass(str_replace($placeholder, $key, $class))],
            $keys,
        );
    }

    // Pre:  none
    // Post: returns normally if $entry's keys are a subset of $allowed and a superset of $required; throws otherwise
    private static function checkEntryKeys(array $entry, array $allowed, array $required, string $where): void
    {
        $keys = array_map('strval', array_keys($entry));
        $unknown = array_values(array_diff($keys, $allowed));
        $missing = array_values(array_diff($required, $keys));
        if ($unknown !== [] || $missing !== []) {
            throw new \UnexpectedValueException("{$where}: unknown keys [" . implode(', ', $unknown) . '], missing keys [' . implode(', ', $missing) . '].');
        }
    }

    // Pre:  none
    // Post: returns $classes with every run of ASCII whitespace collapsed to one space and no leading or
    //       trailing whitespace
    private static function normalizeClass(string $classes): string
    {
        return implode(' ', Compiler::splitTokens($classes));
    }

    // Pre:  none
    // Post: returns the array $file returns, required in an isolated scope; throws if the file is missing
    //       or does not return an array
    private static function requireArray(string $file): array
    {
        if (!is_file($file)) {
            throw new \UnexpectedValueException("Control source missing: {$file}.");
        }
        $data = (static fn (string $path) => require $path)($file);
        if (!is_array($data)) {
            throw new \UnexpectedValueException("Control source {$file} must return an array.");
        }

        return $data;
    }
}
