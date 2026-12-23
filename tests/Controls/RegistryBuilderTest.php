<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;

// RegistryBuilder and Registry (docs/specs/P1-CONTRACTS.md §1, §2) against small inline sources; independent
// of the real registry data in src/controls/.

// Every Tailwind 4 spacing step from 0 to 96 (docs/internal/figma/PLAN.md D6).
const FL_RBT_SCALE = ['0', 'px', '0.5', '1', '1.5', '2', '2.5', '3', '3.5', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16', '17', '18', '19', '20', '21', '22', '23', '24', '25', '26', '27', '28', '29', '30', '31', '32', '33', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44', '45', '46', '47', '48', '49', '50', '51', '52', '53', '54', '55', '56', '57', '58', '59', '60', '61', '62', '63', '64', '65', '66', '67', '68', '69', '70', '71', '72', '73', '74', '75', '76', '77', '78', '79', '80', '81', '82', '83', '84', '85', '86', '87', '88', '89', '90', '91', '92', '93', '94', '95', '96'];

// The syntax of a gradient value (Registry::GRADIENT_PATTERN), as resources/editor/tests/core/custom.test.ts pins it.
const FL_RBT_GRADIENT_PATTERN = '^(?:linear-gradient\\((?:-?\\d+(?:\\.\\d+)?deg|to_(?:top|bottom)(?:_(?:left|right))?|to_(?:left|right))(?:_in_oklab)?|radial-gradient\\((?:\\d+(?:\\.\\d+)?(?:px|%)_\\d+(?:\\.\\d+)?(?:px|%)|circle)_at_-?\\d+(?:\\.\\d+)?%_-?\\d+(?:\\.\\d+)?%|conic-gradient\\(from_-?\\d+(?:\\.\\d+)?deg_at_-?\\d+(?:\\.\\d+)?%_-?\\d+(?:\\.\\d+)?%)(?:,(?:transparent|var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_(?:srgb|oklab),var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\))_-?\\d+(?:\\.\\d+)?(?:%|px)){2,}\\)(?:,(?:linear-gradient\\((?:-?\\d+(?:\\.\\d+)?deg|to_(?:top|bottom)(?:_(?:left|right))?|to_(?:left|right))(?:_in_oklab)?|radial-gradient\\((?:\\d+(?:\\.\\d+)?(?:px|%)_\\d+(?:\\.\\d+)?(?:px|%)|circle)_at_-?\\d+(?:\\.\\d+)?%_-?\\d+(?:\\.\\d+)?%|conic-gradient\\(from_-?\\d+(?:\\.\\d+)?deg_at_-?\\d+(?:\\.\\d+)?%_-?\\d+(?:\\.\\d+)?%)(?:,(?:transparent|var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_(?:srgb|oklab),var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\))_-?\\d+(?:\\.\\d+)?(?:%|px)){2,}\\))*$';

const FL_RBT_SHADOW_PATTERN = '^(?:inset_)?-?\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_(?:#[0-9a-f]{6}(?:[0-9a-f]{2})?|var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_srgb,var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\))(?:,(?:inset_)?-?\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_(?:#[0-9a-f]{6}(?:[0-9a-f]{2})?|var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_srgb,var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\)))*$';

// One side or more of a Figma stroke (P14), pinned beside its TS twin in custom.test.ts.
const FL_RBT_STROKE_PATTERN = '^-?\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_0px_0px_(?:var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_srgb,var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\))(?:,-?\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_0px_0px_(?:var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_srgb,var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\)))*$';

// Pre:  none
// Post: returns a minimal valid sources array (the shape RegistryBuilder::loadSources() returns)
function fl_rbt_sources(): array
{
    return [
        'groups' => [
            'size' => [
                'label' => 'Größe',
                'section' => 'type',
                'widget' => 'textSizeList',
                'responsive' => true,
                'match' => '^text-(?:sm|lg)$|^\[font-size:[^\]]+\]$',
                'aliases' => ['small' => 'sm'],
                'values' => [
                    ['@tokens' => 'text', 'class' => '[font-size:var(--fl-text-{token})]'],
                    ['value' => 'sm', 'class' => 'text-sm', 'label' => 'Small'],
                ],
            ],
            'fill' => [
                'label' => 'Fill',
                'section' => 'background',
                'widget' => 'colorDots',
                'states' => ['hover'],
                'appearance' => true,
                'visibleWhen' => ['any' => [['self' => ['size' => ['h1', null]]], ['parent' => ['fill' => ['white']]]]],
                'values' => [
                    ['value' => 'white', 'class' => 'bg-white'],
                    ['value' => 'gradient', 'class' => "  bg-linear-to-br\tfrom-[var(--fl-a)]\n to-[var(--fl-b)] "],
                ],
            ],
            'pad' => [
                'label' => 'Padding',
                'section' => 'spacing',
                'widget' => 'boxModel',
                'responsive' => true,
                'boxModel' => ['domain' => 'padding', 'slot' => 'all'],
                'values' => [
                    ['@tokens' => 'spacing', 'class' => 'p-[var(--fl-spacing-{token})]'],
                    ['value' => 'section', 'class' => 'p-[var(--fl-section-py)]'],
                    ['@scale' => 'tailwind-spacing', 'class' => 'p-{n}'],
                    ['value' => 'auto', 'class' => 'p-auto'],
                ],
            ],
        ],
        'sections' => [
            ['id' => 'type', 'label' => 'Typography', 'icon' => '<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>'],
            ['id' => 'background', 'label' => 'Background', 'icon' => '<svg/>'],
            ['id' => 'spacing', 'label' => 'Spacing', 'icon' => '<svg/>'],
        ],
        'breakpoints' => [
            ['key' => 'base', 'prefix' => '', 'label' => 'Mobile'],
            ['key' => 'md', 'prefix' => 'md:', 'label' => 'Tablet'],
        ],
        'states' => [['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover']],
        'profiles' => ['tag:p' => ['size', 'fill'], 'link' => ['fill']],
        'system' => ['bgImage' => 'bg-[image:var(--fl-bg)]  bg-cover', 'bgHoverImage' => 'hover:bg-[image:var(--fl-bg-hover)]', 'componentGroup' => 'group/fl', 'itemGroup' => 'group/item', 'styleGroup' => 'group/style', 'fieldGroup' => 'group/field', 'sizeContainer' => '@container'],
    ];
}

// Pre:  none
// Post: returns the token sets the inline sources expand against
function fl_rbt_tokens(): array
{
    return ['text' => ['h1', 'h2'], 'spacing' => ['xs', 'sm']];
}

// Pre:  none
// Post: returns the registry built from fl_rbt_sources() with $patch merged over its groups
function fl_rbt_build(array $patch = []): Registry
{
    $sources = fl_rbt_sources();
    $sources['groups'] = array_replace($sources['groups'], $patch);

    return RegistryBuilder::build($sources, fl_rbt_tokens());
}

// Pre:  $fn throws
// Post: returns the message of the exception $fn throws, or null if it throws nothing
function fl_rbt_error(callable $fn): ?string
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return $e->getMessage();
    }

    return null;
}

// Pre:  $groupsByDomain maps a domain file name to the array it returns; $omit lists files to leave out
// Post: returns a fresh temporary source directory holding groups/<domain>.php for every RegistryBuilder
//       domain plus the five source files, each returning the given or a minimal array
function fl_rbt_source_dir(array $groupsByDomain, array $omit = [], array $extraFiles = []): string
{
    $dir = sys_get_temp_dir() . '/fl-rbt-' . bin2hex(random_bytes(6));
    mkdir($dir . '/groups', 0775, true);
    $sources = fl_rbt_sources();
    $files = [];
    foreach (RegistryBuilder::DOMAINS as $domain) {
        $files["groups/{$domain}.php"] = '<?php return ' . var_export($groupsByDomain[$domain] ?? [], true) . ';';
    }
    foreach (RegistryBuilder::SOURCE_FILES as $name) {
        $files["{$name}.php"] = '<?php return ' . var_export($sources[$name], true) . ';';
    }
    foreach (array_merge($files, $extraFiles) as $path => $code) {
        if (!in_array($path, $omit, true)) {
            file_put_contents("{$dir}/{$path}", $code);
        }
    }
    fl_rbt_cleanup($dir);

    return $dir;
}

// Pre:  $dir is null or a directory created by fl_rbt_source_dir()
// Post: with a path, remembers it; with null, deletes every remembered directory and forgets them
function fl_rbt_cleanup(?string $dir = null): void
{
    static $dirs = [];
    if ($dir !== null) {
        $dirs[] = $dir;

        return;
    }
    foreach ($dirs as $path) {
        foreach (array_merge(glob("{$path}/groups/*") ?: [], glob("{$path}/*.php") ?: []) as $file) {
            unlink($file);
        }
        @rmdir("{$path}/groups");
        @rmdir($path);
    }
    $dirs = [];
}

afterEach(fn () => fl_rbt_cleanup());

describe('loadSources', function () {
    it('merges group files in the contract domain order, keeping key order inside each file', function () {
        $dir = fl_rbt_source_dir([
            'interaction' => ['zeta' => ['label' => 'Z']],
            'typography' => ['beta' => ['label' => 'B'], 'alpha' => ['label' => 'A']],
            'color' => ['gamma' => ['label' => 'G']],
            'spacing' => ['delta' => ['label' => 'D']],
        ]);

        $sources = RegistryBuilder::loadSources($dir);

        expect(array_keys($sources['groups']))->toBe(['beta', 'alpha', 'gamma', 'delta', 'zeta'])
            ->and(array_keys($sources))->toBe(['groups', 'sections', 'breakpoints', 'states', 'profiles', 'system'])
            ->and($sources['profiles'])->toBe(fl_rbt_sources()['profiles']);
    });

    it('loads files in the fixed list order', function () {
        expect(RegistryBuilder::DOMAINS)->toBe(['typography', 'color', 'spacing', 'layout', 'position', 'flex', 'border', 'image', 'effects', 'button', 'link', 'interaction', 'form']);
    });

    it('rejects a group defined in two files', function () {
        $dir = fl_rbt_source_dir(['color' => ['same' => []], 'link' => ['same' => []]]);

        expect(fl_rbt_error(fn () => RegistryBuilder::loadSources($dir)))->toContain("'same' is defined in both groups/color.php and groups/link.php");
    });

    it('rejects a missing domain file, an unexpected group file and a missing source file', function () {
        $missingDomain = fl_rbt_source_dir([], ['groups/flex.php']);
        $unexpected = fl_rbt_source_dir([], [], ['groups/extra.php' => '<?php return [];']);
        $missingSource = fl_rbt_source_dir([], ['states.php']);

        expect(fl_rbt_error(fn () => RegistryBuilder::loadSources($missingDomain)))->toContain('missing groups/flex.php')
            ->and(fl_rbt_error(fn () => RegistryBuilder::loadSources($unexpected)))->toContain('groups/extra.php')
            ->and(fl_rbt_error(fn () => RegistryBuilder::loadSources($missingSource)))->toContain('states.php');
    });

    it('rejects a source file that does not return an array', function () {
        $dir = fl_rbt_source_dir([], [], ['system.php' => '<?php return "nope";']);

        expect(fl_rbt_error(fn () => RegistryBuilder::loadSources($dir)))->toContain('must return an array');
    });

    it('feeds build() unchanged', function () {
        $sources = fl_rbt_sources();
        $byDomain = ['typography' => ['size' => $sources['groups']['size']], 'color' => ['fill' => $sources['groups']['fill']], 'spacing' => ['pad' => $sources['groups']['pad']]];
        $fromDisk = RegistryBuilder::build(RegistryBuilder::loadSources(fl_rbt_source_dir($byDomain)), fl_rbt_tokens());

        expect($fromDisk->toJson())->toBe(fl_rbt_build()->toJson());
    });
});

describe('build: value expansion', function () {
    it('expands @tokens in place, substituting every {token}', function () {
        $values = fl_rbt_build()->group('size')['values'];

        expect($values)->toBe([
            ['value' => 'h1', 'class' => '[font-size:var(--fl-text-h1)]'],
            ['value' => 'h2', 'class' => '[font-size:var(--fl-text-h2)]'],
            ['value' => 'sm', 'class' => 'text-sm', 'label' => 'Small'],
        ]);
    });

    it('expands @scale tailwind-spacing to the 35 contract keys, in order and in place', function () {
        $values = fl_rbt_build()->group('pad')['values'];
        $keys = array_column($values, 'value');

        expect($keys)->toBe(array_merge(['xs', 'sm', 'section'], FL_RBT_SCALE, ['auto']))
            ->and(count(FL_RBT_SCALE))->toBe(102)
            ->and($values[3])->toBe(['value' => '0', 'class' => 'p-0'])
            ->and($values[5])->toBe(['value' => '0.5', 'class' => 'p-0.5']);
    });

    it('collapses whitespace runs inside classes and system bundles', function () {
        $registry = fl_rbt_build();

        expect($registry->classFor('fill', 'gradient'))->toBe('bg-linear-to-br from-[var(--fl-a)] to-[var(--fl-b)]')
            ->and($registry->system()['bgImage'])->toBe('bg-[image:var(--fl-bg)] bg-cover');
    });

    it('rejects a value key that repeats after expansion, even with the same class', function () {
        $repeat = ['values' => [['@tokens' => 'spacing', 'class' => 'p-{token}'], ['value' => 'sm', 'class' => 'p-sm']]];
        $scaleRepeat = ['values' => [['@scale' => 'tailwind-spacing', 'class' => 'p-{n}'], ['value' => '4', 'class' => 'p-4']]];

        expect(fl_rbt_error(fn () => fl_rbt_build(['pad' => $repeat + fl_rbt_sources()['groups']['pad']])))->toContain("value key 'sm' repeats")
            ->and(fl_rbt_error(fn () => fl_rbt_build(['pad' => $scaleRepeat + fl_rbt_sources()['groups']['pad']])))->toContain("value key '4' repeats");
    });

    it('rejects unknown token sets and scales, missing placeholders and extra entry keys', function () {
        $pad = fl_rbt_sources()['groups']['pad'];
        // Pre:  $entry is one source value entry
        // Post: returns a thunk building the registry with pad's values replaced by [$entry]
        $with = fn (array $entry) => fn () => fl_rbt_build(['pad' => ['values' => [$entry]] + $pad]);

        expect(fl_rbt_error($with(['@tokens' => 'nope', 'class' => 'p-{token}'])))->toContain('unknown token set')
            ->and(fl_rbt_error($with(['@scale' => 'nope', 'class' => 'p-{n}'])))->toContain('unknown scale')
            ->and(fl_rbt_error($with(['@tokens' => 'spacing', 'class' => 'p-4'])))->toContain('{token}')
            ->and(fl_rbt_error($with(['@scale' => 'tailwind-spacing', 'class' => 'p-{token}'])))->toContain('{n}')
            ->and(fl_rbt_error($with(['@tokens' => 'spacing', 'class' => 'p-{token}', 'label' => 'x'])))->toContain('unknown keys [label]')
            ->and(fl_rbt_error($with(['value' => 'x'])))->toContain('missing keys [class]');
    });

    it('rejects token sets holding blank or whitespace tokens', function () {
        expect(fl_rbt_error(fn () => RegistryBuilder::build(fl_rbt_sources(), ['text' => ['h1', "h2\n"], 'spacing' => ['xs']])))->toContain('tokenSets.text')
            ->and(fl_rbt_error(fn () => RegistryBuilder::build(fl_rbt_sources(), ['text' => ['h1'], 'spacing' => ['']])))->toContain('tokenSets.spacing');
    });

    it('defaults omitted optional group keys', function () {
        $group = fl_rbt_build()->group('pad');

        expect(array_keys($group))->toBe(Registry::GROUP_KEYS)
            ->and($group['states'])->toBe([])
            ->and($group['appearance'])->toBeFalse()
            ->and($group['match'])->toBeNull()
            ->and($group['visibleWhen'])->toBeNull()
            ->and($group['aliases'])->toBe([]);
    });

    it('rejects unknown and missing group keys', function () {
        $pad = fl_rbt_sources()['groups']['pad'];
        $noLabel = $pad;
        unset($noLabel['label']);

        expect(fl_rbt_error(fn () => fl_rbt_build(['pad' => $pad + ['colour' => 'x']])))->toContain('unknown keys [colour]')
            ->and(fl_rbt_error(fn () => fl_rbt_build(['pad' => $noLabel])))->toContain('missing keys [label]');
    });
});

describe('Registry validation', function () {
    it('rejects definitions that break cross references or the regex subset', function (array $patch, string $message) {
        expect(fl_rbt_error(fn () => fl_rbt_build($patch)))->toContain($message);
    })->with([
        'unknown section' => [['pad' => ['section' => 'nope'] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.section'],
        'unknown widget' => [['pad' => ['widget' => 'slider'] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.widget'],
        'unknown state' => [['pad' => ['states' => ['focus']] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.states'],
        'bad box model' => [['pad' => ['boxModel' => ['domain' => 'outline', 'slot' => 'all']] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.boxModel'],
        'alias to unknown value' => [['pad' => ['aliases' => ['big' => 'huge']] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.aliases.big'],
        'alias shadowing a value' => [['pad' => ['aliases' => ['xs' => 'sm']] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.aliases.xs'],
        'lookbehind in match' => [['pad' => ['match' => '(?<=p-)\d+'] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.match'],
        'named group in match' => [['pad' => ['match' => '(?P<n>\d+)'] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.match'],
        'uncompilable match' => [['pad' => ['match' => '^p-(\d+$'] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.match'],
        'visibleWhen unknown group' => [['pad' => ['visibleWhen' => ['self' => ['nope' => ['x']]]] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.visibleWhen.self.nope'],
        'visibleWhen unknown value' => [['pad' => ['visibleWhen' => ['parent' => ['size' => ['huge']]]] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.visibleWhen.parent.size'],
        'visibleWhen unknown kind' => [['pad' => ['visibleWhen' => ['none' => []]] + fl_rbt_sources()['groups']['pad']], 'registry.groups.pad.visibleWhen'],
        'group name with a newline' => [["pad\n" => fl_rbt_sources()['groups']['pad']], 'registry.order'],
    ]);

    it('rejects a profile naming an unknown group', function () {
        $sources = fl_rbt_sources();
        $sources['profiles']['tag:h1'] = ['size', 'nope'];

        expect(fl_rbt_error(fn () => RegistryBuilder::build($sources, fl_rbt_tokens())))->toContain('registry.profiles.tag:h1');
    });

    it('requires base first and unique breakpoint and state keys', function () {
        $noBase = fl_rbt_sources();
        $noBase['breakpoints'] = array_slice($noBase['breakpoints'], 1);
        $clash = fl_rbt_sources();
        $clash['states'][] = ['key' => 'md', 'prefix' => 'md:', 'label' => 'Clash'];

        expect(fl_rbt_error(fn () => RegistryBuilder::build($noBase, fl_rbt_tokens())))->toContain('registry.breakpoints')
            ->and(fl_rbt_error(fn () => RegistryBuilder::build($clash, fl_rbt_tokens())))->toContain('registry.states[1]');
    });

    it('rejects all-digit breakpoint and state keys in build() and fromArray()', function () {
        $bp = fl_rbt_sources();
        $bp['breakpoints'][] = ['key' => '2', 'prefix' => '2:', 'label' => 'Two'];
        $zeroLed = fl_rbt_sources();
        $zeroLed['breakpoints'][] = ['key' => '01', 'prefix' => '01:', 'label' => 'Zero one'];
        $state = fl_rbt_sources();
        $state['states'] = [['key' => '1', 'prefix' => 'one:', 'label' => 'One']];
        $data = json_decode(fl_rbt_build()->toJson(), true);
        unset($data['hash']);
        $bpData = $data;
        $bpData['breakpoints'][1]['key'] = '768';
        $stateData = $data;
        $stateData['states'][0]['key'] = '0';

        expect(fl_rbt_error(fn () => RegistryBuilder::build($bp, fl_rbt_tokens())))->toContain('registry.breakpoints[2].key')
            ->and(fl_rbt_error(fn () => RegistryBuilder::build($zeroLed, fl_rbt_tokens())))->toContain('registry.breakpoints[2].key')
            ->and(fl_rbt_error(fn () => RegistryBuilder::build($state, fl_rbt_tokens())))->toContain('registry.states[0].key')
            ->and(fl_rbt_error(fn () => Registry::fromArray($bpData)))->toContain('registry.breakpoints[1].key')
            ->and(fl_rbt_error(fn () => Registry::fromArray($stateData)))->toContain('registry.states[0].key');
    });

    it('rejects all-digit group names in loadSources(), build() and fromArray()', function () {
        $pad = fl_rbt_sources()['groups']['pad'];
        $data = json_decode(fl_rbt_build()->toJson(), true);
        unset($data['hash']);
        $data['order'][2] = '5';
        $data['groups']['5'] = $data['groups']['pad'];
        unset($data['groups']['pad']);

        expect(fl_rbt_error(fn () => RegistryBuilder::loadSources(fl_rbt_source_dir(['spacing' => ['7' => $pad]]))))->toContain('got index 7')
            ->and(fl_rbt_error(fn () => fl_rbt_build(['5' => $pad])))->toContain('got index 5')
            ->and(fl_rbt_error(fn () => fl_rbt_build(['05' => $pad])))->toContain('registry.order[3]')
            ->and(fl_rbt_error(fn () => Registry::fromArray($data)))->toContain('registry.order[2]');
    });

    it('accepts digit-led keys that are not all digits, and numeric value keys', function () {
        $sources = fl_rbt_sources();
        $sources['breakpoints'][] = ['key' => '2xl', 'prefix' => '2xl:', 'label' => 'Wide'];
        $registry = RegistryBuilder::build($sources, fl_rbt_tokens());

        expect($registry->styleKeys('size'))->toBe(['base', 'md', '2xl'])
            ->and($registry->prefixFor('2xl:hover'))->toBe('2xl:hover:')
            ->and($registry->classFor('pad', '4'))->toBe('p-4')
            ->and($registry->classFor('pad', '0.5'))->toBe('p-0.5');
    });

    it('rejects match syntax outside the PCRE / JS RegExp common subset', function (string $match, string $message) {
        $error = fl_rbt_error(fn () => fl_rbt_build(['pad' => ['match' => $match] + fl_rbt_sources()['groups']['pad']]));

        expect($error)->toStartWith('registry.groups.pad.match: ')
            ->and($error)->toContain($message);
    })->with([
        'possessive *+' => ['^p-\d*+$', "possessive quantifier '*+'"],
        'possessive ++' => ['^p-\d++$', "possessive quantifier '++'"],
        'possessive ?+' => ['^-?+p-\d$', "possessive quantifier '?+'"],
        'possessive {n}+' => ['^p-\d{2}+$', "possessive quantifier '{2}+'"],
        'possessive {n,}+' => ['^p-\d{1,}+$', "possessive quantifier '{1,}+'"],
        'possessive {n,m}+' => ['^p-\d{1,3}+$', "possessive quantifier '{1,3}+'"],
        'start anchor \A' => ['\Ap-\d+$', "escape '\\A'"],
        'end anchor \z' => ['^p-\d+\z', "escape '\\z'"],
        'end anchor \Z' => ['^p-\d+\Z', "escape '\\Z'"],
        'match reset \K' => ['^p-\K\d+$', "escape '\\K'"],
        'quoting \Q…\E' => ['^p-\Q[x]\E$', "escape '\\Q'"],
        'atomic group' => ['^p-(?>\d+)$', "atomic group '(?>'"],
        'inline flags' => ['(?i)^p-\d+$', "inline flags '(?i'"],
        'scoped inline flags' => ['^(?i:p)-\d+$', "inline flags '(?i'"],
        'negative inline flags' => ['^(?-i:p)-\d+$', "inline flags '(?-'"],
        'positive lookbehind' => ['(?<=p-)\d+$', "lookbehind '(?<='"],
        'negative lookbehind' => ['(?<!m)p-\d+$', "lookbehind '(?<!'"],
        'named group (?<n>' => ['^p-(?<n>\d+)$', "named group or reference '(?<'"],
        'named group (?P<n>' => ['^p-(?P<n>\d+)$', "named group or reference '(?P'"],
        "named group (?'n'" => ["^p-(?'n'\\d+)$", "named group or reference '(?''"],
        'horizontal space \h' => ['^p-\h$', "escape '\\h'"],
        'newline sequence \R' => ['^p-\R$', "escape '\\R'"],
        'whitespace \s (Unicode in JS, ASCII in PCRE)' => ['^p-\s$', "escape '\\s'"],
        'vertical space \v' => ['^p-\v$', "escape '\\v'"],
        'code point \x{…}' => ['^p-\x{41}$', "escape '\\x'"],
        'unicode property \p' => ['^p-\p{L}$', "escape '\\p'"],
        'verb (*' => ['(*UCP)^p-\d+$', "'(*' verb"],
        'brace {,n}' => ['^p-\d{,3}$', "unescaped '{'"],
        'spaced brace { n }' => ['^p-\d{ 2 }$', "unescaped '{'"],
        'literal {' => ['^p-{x$', "unescaped '{'"],
        'literal }' => ['^p-x}$', "unescaped '}'"],
        'class starting with ]' => ['^p-[]x]$', "unescaped ']'"],
        'negated class starting with ]' => ['^p-[^]x]$', "unescaped ']'"],
        'POSIX class' => ['^p-[[:digit:]]+$', "POSIX bracket expression '[:'"],
        'non-ASCII character' => ["^p-\u{00E9}$", 'printable ASCII'],
    ]);

    it('accepts the common subset, including lazy quantifiers, lookahead and escaped punctuation', function (string $match) {
        expect(fl_rbt_build(['pad' => ['match' => $match] + fl_rbt_sources()['groups']['pad']])->group('pad')['match'])->toBe($match);
    })->with([
        'lazy quantifiers' => ['^p-\d+?x*?y??z{2}?$'],
        'quantified escaped plus' => ['^p-\++$'],
        'quantified class holding +' => ['^p-[+]+$'],
        'escaped braces' => ['^p-\{\d\}$'],
        'braces inside a class' => ['^p-[{}]$'],
        'strict {n} {n,} {n,m}' => ['^p-\d{2}x{1,}y{1,3}$'],
        'lookahead' => ['^(?=p-)(?!p-x)p-\w+$'],
        'escaped ] in a class' => ['^p-\[[^\]]+\]$'],
        'escaped slash and dot' => ['^p-\d+\/\d+\.\d$'],
        'shorthand classes and boundaries' => ['^\bp-[\w-]+\d\D\W\B$'],
        'tab, newline, form feed and return escapes' => ['^p-[\t\n\f\r]$'],
    ]);
});

describe('export (contract §2)', function () {
    it('returns the documented top-level shape from toArray()', function () {
        $data = fl_rbt_build()->toArray();

        expect(array_keys($data))->toBe(['version', 'hash', 'breakpoints', 'states', 'sections', 'profiles', 'order', 'groups', 'system'])
            ->and($data['version'])->toBe(1)
            ->and($data['order'])->toBe(['size', 'fill', 'pad'])
            ->and(array_keys($data['groups']))->toBe(['size', 'fill', 'pad'])
            ->and($data['groups']['size']['aliases'])->toBe(['small' => 'sm'])
            ->and($data['hash'])->toMatch('/^[0-9a-f]{40}$/');
    });

    it('hashes the compact canonical JSON of the object without its hash', function () {
        $registry = fl_rbt_build();
        $object = json_decode($registry->toJson());
        unset($object->hash);

        expect(sha1(json_encode($object, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))->toBe($registry->hash());
    });

    it('writes pretty canonical JSON: sorted keys at every level, {} for empty maps, unescaped slashes and unicode, trailing newline', function () {
        $json = fl_rbt_build(['pad' => ['aliases' => []] + fl_rbt_sources()['groups']['pad']])->toJson();
        // Pre:  $node is a json_decode() value decoded without the associative flag
        // Post: returns true iff every \stdClass in $node, at any depth, has its keys in byte order
        $sorted = function (mixed $node) use (&$sorted): bool {
            if ($node instanceof \stdClass) {
                $keys = array_keys(get_object_vars($node));
                $copy = $keys;
                sort($copy, SORT_STRING);

                return $keys === $copy && array_reduce(get_object_vars($node), fn (bool $ok, mixed $child) => $ok && $sorted($child), true);
            }

            return !is_array($node) || array_reduce($node, fn (bool $ok, mixed $child) => $ok && $sorted($child), true);
        };

        expect($sorted(json_decode($json)))->toBeTrue()
            ->and($json)->toEndWith("}\n")
            ->and($json)->toContain("\n    \"breakpoints\": [")
            ->and($json)->toContain('"aliases": {}')
            ->and($json)->toContain('"Größe"')
            ->and($json)->toContain('<path d=\\"M0 0\\"/></svg>')
            ->and($json)->toContain('"visibleWhen": {')
            ->and($json)->toContain('"boxModel": null');
    });

    it('keeps the order list and value lists in source order while sorting object keys', function () {
        $data = json_decode(fl_rbt_build()->toJson(), true);

        expect($data['order'])->toBe(['size', 'fill', 'pad'])
            ->and(array_keys($data['groups']))->toBe(['fill', 'pad', 'size'])
            ->and(array_column($data['groups']['size']['values'], 'value'))->toBe(['h1', 'h2', 'sm'])
            ->and(array_keys($data['groups']['size']['values'][2]))->toBe(['class', 'label', 'value']);
    });

    it('gives the same hash whatever the key order of the source definitions', function () {
        $sources = fl_rbt_sources();
        $reordered = $sources;
        foreach ($reordered['groups'] as $name => $def) {
            $reordered['groups'][$name] = array_reverse($def, true);
        }
        $reordered['system'] = array_reverse($reordered['system'], true);
        $reordered['profiles'] = array_reverse($reordered['profiles'], true);

        expect(RegistryBuilder::build($reordered, fl_rbt_tokens())->hash())->toBe(RegistryBuilder::build($sources, fl_rbt_tokens())->hash());
    });

    it('changes the hash when a class, the group order or a token set changes', function () {
        $hash = fl_rbt_build()->hash();
        $sources = fl_rbt_sources();
        $sources['groups'] = array_reverse($sources['groups'], true);

        expect(fl_rbt_build(['fill' => ['values' => [['value' => 'white', 'class' => 'bg-white/90']]] + fl_rbt_sources()['groups']['fill']])->hash())->not->toBe($hash)
            ->and(RegistryBuilder::build($sources, fl_rbt_tokens())->hash())->not->toBe($hash)
            ->and(RegistryBuilder::build(fl_rbt_sources(), ['text' => ['h1', 'h3'], 'spacing' => ['xs', 'sm']])->hash())->not->toBe($hash);
    });

    it('round-trips through fromArray() with the same hash and JSON', function () {
        $registry = fl_rbt_build();
        $loaded = Registry::fromArray(json_decode($registry->toJson(), true));

        expect($loaded->hash())->toBe($registry->hash())
            ->and($loaded->toJson())->toBe($registry->toJson())
            ->and($loaded->order())->toBe(['size', 'fill', 'pad']);
    });

    it('rejects a stale hash and unknown top-level keys in fromArray()', function () {
        $data = json_decode(fl_rbt_build()->toJson(), true);

        expect(fl_rbt_error(fn () => Registry::fromArray(['hash' => str_repeat('0', 40)] + $data)))->toContain('registry.hash')
            ->and(fl_rbt_error(fn () => Registry::fromArray($data + ['extra' => 1])))->toContain('unknown keys: extra');
    });
});

describe('Registry lookups', function () {
    it('answers group, class, alias, style-key and prefix queries', function () {
        $registry = fl_rbt_build();

        expect($registry->group('nope'))->toBeNull()
            ->and($registry->classFor('size', 'h2'))->toBe('[font-size:var(--fl-text-h2)]')
            ->and($registry->classFor('size', 'small'))->toBe('text-sm')
            ->and($registry->classFor('size', 'huge'))->toBeNull()
            ->and($registry->classFor('nope', 'h2'))->toBeNull()
            ->and($registry->resolveValue('size', 'small'))->toBe('sm')
            ->and($registry->styleKeys('size'))->toBe(['base', 'md'])
            ->and($registry->styleKeys('fill'))->toBe(['base', 'hover'])
            ->and($registry->styleKeys('pad'))->toBe(['base', 'md'])
            ->and($registry->prefixFor('base'))->toBe('')
            ->and($registry->prefixFor('md:hover'))->toBe('md:hover:')
            ->and($registry->prefixFor('lg'))->toBeNull()
            ->and($registry->profile('tag:p'))->toBe(['size', 'fill'])
            ->and($registry->profile('tag:h1'))->toBeNull()
            ->and(array_column($registry->breakpoints(), 'key'))->toBe(['base', 'md'])
            ->and(array_column($registry->states(), 'key'))->toBe(['hover']);
    });
});

// Pre:  $custom is the 'custom' key of the group; $extra is merged over the group definition
// Post: returns the registry of fl_rbt_sources() plus 'width': responsive, with a hover state, an alias wide →
//       full, the values full and 100px, and $custom (by default exact lengths as w-[{v}])
function fl_rbt_custom(?array $custom = ['kind' => 'length', 'class' => 'w-[{v}]'], array $extra = []): Registry
{
    return fl_rbt_build(['width' => $extra + [
        'label' => 'Width', 'section' => 'spacing', 'widget' => 'sized', 'responsive' => true, 'states' => ['hover'],
        'match' => '^w-(?:full|\[[^\]]+\])$',
        'aliases' => ['wide' => 'full'],
        'custom' => $custom,
        'values' => [['value' => 'full', 'class' => 'w-full'], ['value' => '100px', 'class' => 'w-[100px]']],
    ]]);
}

describe('custom values (docs/figma/I3B-EXACT-VALUES.md)', function () {
    it('defaults custom to null and exports a custom definition as {kind, class}', function () {
        $data = json_decode(fl_rbt_custom()->toJson(), true);

        expect(fl_rbt_build()->group('pad')['custom'])->toBeNull()
            ->and($data['groups']['pad']['custom'])->toBeNull()
            ->and($data['groups']['width']['custom'])->toBe(['class' => 'w-[{v}]', 'kind' => 'length'])
            ->and(Registry::fromArray($data)->group('width')['custom'])->toBe(['kind' => 'length', 'class' => 'w-[{v}]']);
    });

    it('changes the hash when a group takes custom values or changes its template', function () {
        $none = fl_rbt_custom(null)->hash();

        expect(fl_rbt_custom()->hash())->not->toBe($none)
            ->and(fl_rbt_custom(['kind' => 'length', 'class' => 'w-[{v}]!'], ['match' => null])->hash())->not->toBe(fl_rbt_custom()->hash());
    });

    it('writes each kind in canonical form and refuses any other syntax', function (string $kind, string $value, ?string $canonical) {
        expect(Registry::canonicalCustom($kind, $value))->toBe($canonical);
    })->with([
        'length' => ['length', '547px', '547px'],
        'length, trailing zero' => ['length', '547.0px', '547px'],
        'length, fraction kept' => ['length', '547.50px', '547.5px'],
        'length, leading zeros' => ['length', '0547px', '547px'],
        'length, zero' => ['length', '0.00px', '0px'],
        'length, below one' => ['length', '0.5px', '0.5px'],
        'length without unit' => ['length', '547', null],
        'length in rem' => ['length', '2rem', null],
        'negative length' => ['length', '-4px', null],
        'length with a plus' => ['length', '+4px', null],
        'length without whole part' => ['length', '.5px', null],
        'length with a trailing point' => ['length', '5.px', null],
        'length followed by a newline' => ['length', "5px\n", null],
        'ratio' => ['ratio', '1.1', '1.1'],
        'ratio, trailing zeros' => ['ratio', '1.10', '1.1'],
        'ratio, whole' => ['ratio', '2.0', '2'],
        'ratio with a unit' => ['ratio', '1.1px', null],
        'ratio, percent' => ['ratio', '110%', null],
        'em' => ['em', '-0.02em', '-0.02em'],
        'em, trailing zero' => ['em', '-0.020em', '-0.02em'],
        'em, negative zero' => ['em', '-0.0em', '0em'],
        'em, positive' => ['em', '0.1em', '0.1em'],
        'em with a plus' => ['em', '+0.1em', null],
        'em without unit' => ['em', '0.1', null],
        'gradient, linear' => ['gradient', 'linear-gradient(135deg,var(--fl-c-navy)_16.67%,transparent_83.33%)', 'linear-gradient(135deg,var(--fl-c-navy)_16.67%,transparent_83.33%)'],
        'gradient, every number canonical' => ['gradient', 'linear-gradient(0135.50deg,var(--fl-c-navy)_-0.0%,transparent_100.00%)', 'linear-gradient(135.5deg,var(--fl-c-navy)_0%,transparent_100%)'],
        'gradient, a variable\'s digits kept' => ['gradient', 'linear-gradient(90deg,var(--fl-c-primary-050)_0%,var(--fl-c-0)_100%)', 'linear-gradient(90deg,var(--fl-c-primary-050)_0%,var(--fl-c-0)_100%)'],
        'gradient, alpha and past the line' => ['gradient', 'linear-gradient(90deg,color-mix(in_srgb,var(--fl-c-navy)_050%,transparent)_-12.5%,transparent_112.50%)', 'linear-gradient(90deg,color-mix(in_srgb,var(--fl-c-navy)_50%,transparent)_-12.5%,transparent_112.5%)'],
        'gradient, radial' => ['gradient', 'radial-gradient(50%_120px_at_25%_75%,var(--fl-c-a)_0%,var(--fl-c-b)_50%,transparent_100%)', 'radial-gradient(50%_120px_at_25%_75%,var(--fl-c-a)_0%,var(--fl-c-b)_50%,transparent_100%)'],
        'gradient, a circle at a point' => ['gradient', 'radial-gradient(circle_at_092%_8.0%,var(--fl-c-a)_0%,transparent_60%)', 'radial-gradient(circle_at_92%_8%,var(--fl-c-a)_0%,transparent_60%)'],
        'gradient, a circle of its own size' => ['gradient', 'radial-gradient(circle_10px_at_50%_50%,var(--fl-c-a)_0%,transparent_100%)', null],
        'gradient, an ellipse by its keyword' => ['gradient', 'radial-gradient(ellipse_at_50%_50%,var(--fl-c-a)_0%,transparent_100%)', null],
        'gradient, a circle without its centre' => ['gradient', 'radial-gradient(circle,var(--fl-c-a)_0%,transparent_100%)', null],
        'gradient, stops in px' => ['gradient', 'radial-gradient(circle_at_50%_50%,var(--fl-c-a)_01.0px,transparent_1.00px)', 'radial-gradient(circle_at_50%_50%,var(--fl-c-a)_1px,transparent_1px)'],
        'gradient, a stop in em' => ['gradient', 'linear-gradient(to_right,var(--fl-c-a)_1em,transparent_1em)', null],
        'gradient, conic' => ['gradient', 'conic-gradient(from_-90deg_at_50%_50%,var(--fl-c-a)_0%,var(--fl-c-a)_100%)', 'conic-gradient(from_-90deg_at_50%_50%,var(--fl-c-a)_0%,var(--fl-c-a)_100%)'],
        'gradient, one stop' => ['gradient', 'linear-gradient(90deg,var(--fl-c-a)_0%)', null],
        'gradient, a raw colour' => ['gradient', 'linear-gradient(90deg,#051b1d_0%,transparent_100%)', null],
        'gradient, a named colour' => ['gradient', 'linear-gradient(90deg,red_0%,transparent_100%)', null],
        'gradient, a stop without position' => ['gradient', 'linear-gradient(90deg,var(--fl-c-a),transparent_100%)', null],
        'gradient, a space' => ['gradient', 'linear-gradient(90deg, var(--fl-c-a)_0%,transparent_100%)', null],
        'gradient, to a side' => ['gradient', 'linear-gradient(to_right,var(--fl-c-a)_0%,transparent_100%)', 'linear-gradient(to_right,var(--fl-c-a)_0%,transparent_100%)'],
        'gradient, to a corner in oklab, its alpha mixed in oklab' => ['gradient', 'linear-gradient(to_bottom_right_in_oklab,color-mix(in_oklab,var(--fl-black)_80%,transparent)_0%,transparent_100%)', 'linear-gradient(to_bottom_right_in_oklab,color-mix(in_oklab,var(--fl-black)_80%,transparent)_0%,transparent_100%)'],
        'gradient, a keyword that is no side' => ['gradient', 'linear-gradient(to_middle,var(--fl-c-a)_0%,transparent_100%)', null],
        'gradient, a corner both ways' => ['gradient', 'linear-gradient(to_left_right,var(--fl-c-a)_0%,transparent_100%)', null],
        'gradient, a variable not of the brand' => ['gradient', 'linear-gradient(90deg,var(--tw-a)_0%,transparent_100%)', null],
        'gradient, a negative radius' => ['gradient', 'radial-gradient(-50%_50%_at_50%_50%,var(--fl-c-a)_0%,transparent_100%)', null],
        'gradient, a diamond' => ['gradient', 'diamond-gradient(var(--fl-c-a)_0%,transparent_100%)', null],
        'gradient followed by a newline' => ['gradient', "linear-gradient(90deg,var(--fl-c-a)_0%,transparent_100%)\n", null],
        'shadow, own colour' => ['shadow', '0px_-4px_20px_0px_#0000001a', '0px_-4px_20px_0px_#0000001a'],
        'shadow spelt otherwise' => ['shadow', '00px_-04.0px_20.50px_0px_var(--fl-c-navy)', '0px_-4px_20.5px_0px_var(--fl-c-navy)'],
        'shadow zero' => ['shadow', '-0px_-0.0px_0px_-0px_#000000', '0px_0px_0px_0px_#000000'],
        'shadows stacked, inset and at an alpha' => ['shadow', 'inset_0px_2px_4px_0px_#0000000d,0px_1px_2px_0px_color-mix(in_srgb,var(--fl-c-navy)_050%,transparent)', 'inset_0px_2px_4px_0px_#0000000d,0px_1px_2px_0px_color-mix(in_srgb,var(--fl-c-navy)_50%,transparent)'],
        'shadow with a negative blur' => ['shadow', '0px_4px_-6px_0px_#0000001a', null],
        'shadow with an upper-case hex' => ['shadow', '0px_4px_6px_0px_#0000001A', null],
        'shadow without its spread' => ['shadow', '0px_4px_6px_#0000001a', null],
        'shadow with a named colour' => ['shadow', '0px_4px_6px_0px_red', null],
        'shadow with an rgb() colour' => ['shadow', '0px_4px_6px_0px_rgb(0_0_0/0.1)', null],
        'stroke at the bottom' => ['stroke', '0px_-0.5px_0px_0px_var(--fl-c-navy)', '0px_-0.5px_0px_0px_var(--fl-c-navy)'],
        'stroke sides ordered and spelt otherwise' => ['stroke', '00.50px_0px_0px_0px_var(--fl-c-a),-0.0px_01px_0px_0px_var(--fl-c-a)', '0px_1px_0px_0px_var(--fl-c-a),0.5px_0px_0px_0px_var(--fl-c-a)'],
        'stroke at an alpha' => ['stroke', '-2px_0px_0px_0px_color-mix(in_srgb,var(--fl-c-a)_050%,transparent)', '-2px_0px_0px_0px_color-mix(in_srgb,var(--fl-c-a)_50%,transparent)'],
        'stroke with a side twice' => ['stroke', '0px_1px_0px_0px_var(--fl-c-a),0px_2px_0px_0px_var(--fl-c-a)', null],
        'stroke in two colours' => ['stroke', '0px_1px_0px_0px_var(--fl-c-a),1px_0px_0px_0px_var(--fl-c-b)', null],
        'stroke with both offsets' => ['stroke', '1px_1px_0px_0px_var(--fl-c-a)', null],
        'stroke with no offset' => ['stroke', '0px_0px_0px_0px_var(--fl-c-a)', null],
        'stroke with a blur' => ['stroke', '0px_1px_2px_0px_var(--fl-c-a)', null],
        'stroke of a raw colour' => ['stroke', '0px_1px_0px_0px_#000000', null],
        'stroke written inset' => ['stroke', 'inset_0px_1px_0px_0px_var(--fl-c-a)', null],
    ]);

    it('gives the pattern of each kind in the match subset', function () {
        expect(Registry::customPattern('length'))->toBe('^\d+(?:\.\d+)?px$')
            ->and(Registry::customPattern('ratio'))->toBe('^\d+(?:\.\d+)?$')
            ->and(Registry::customPattern('em'))->toBe('^-?\d+(?:\.\d+)?em$')
            // The TS twin (core/normalize.ts GRADIENT_PATTERN) is pinned to the same string in custom.test.ts.
            ->and(Registry::customPattern('gradient'))->toBe(FL_RBT_GRADIENT_PATTERN)
            ->and(Registry::customPattern('shadow'))->toBe(FL_RBT_SHADOW_PATTERN)
            ->and(Registry::customPattern('stroke'))->toBe(FL_RBT_STROKE_PATTERN);
    });

    it('resolves a custom value to its canonical form and its class to the filled template', function () {
        $registry = fl_rbt_custom();

        expect($registry->customKind('width'))->toBe('length')
            ->and($registry->customKind('pad'))->toBeNull()
            ->and($registry->customKind('nope'))->toBeNull()
            ->and($registry->resolveValue('width', '547.0px'))->toBe('547px')
            ->and($registry->classFor('width', '547px'))->toBe('w-[547px]')
            ->and($registry->classFor('width', '0547.50px'))->toBe('w-[547.5px]')
            ->and($registry->customValue('width', '547.0px'))->toBe('547px')
            ->and($registry->isCustomValue('width', '547px'))->toBeTrue()
            ->and($registry->isCustomValue('width', '547.0px'))->toBeFalse()
            ->and($registry->classFor('width', '547'))->toBeNull()
            ->and($registry->resolveValue('pad', '547px'))->toBeNull()
            ->and($registry->classFor('pad', '547px'))->toBeNull();
    });

    it('lets a value key or alias win over a custom value with the same text', function () {
        $registry = fl_rbt_custom();

        expect($registry->resolveValue('width', '100px'))->toBe('100px')
            ->and($registry->resolveValue('width', '100.0px'))->toBe('100px')
            ->and($registry->customValue('width', '100.0px'))->toBeNull()
            ->and($registry->isCustomValue('width', '100px'))->toBeFalse()
            ->and($registry->resolveValue('width', 'wide'))->toBe('full')
            ->and($registry->customValue('width', 'full'))->toBeNull();
    });

    it('rejects a malformed custom definition', function (?array $custom, array $extra, string $message) {
        expect(fl_rbt_error(fn () => fl_rbt_custom($custom, $extra)))->toContain($message);
    })->with([
        'unknown kind' => [['kind' => 'rem', 'class' => 'w-[{v}]'], [], 'registry.groups.width.custom.kind'],
        'missing class' => [['kind' => 'length'], [], 'missing keys [class]'],
        'unknown key' => [['kind' => 'length', 'class' => 'w-[{v}]', 'unit' => 'px'], [], 'unknown keys [unit]'],
        'no placeholder' => [['kind' => 'length', 'class' => 'w-[1px]'], [], 'registry.groups.width.custom.class'],
        'two tokens' => [['kind' => 'length', 'class' => 'w-[{v}] h-[{v}]'], ['match' => null], 'registry.groups.width.custom.class'],
        'a class the match rejects' => [['kind' => 'length', 'class' => 'max-w-[{v}]'], [], "match does not accept 'max-w-[1.5px]'"],
    ]);

    it('fills every placeholder of a template that names the value twice, as a square tile names its width and height', function () {
        $registry = fl_rbt_custom(['kind' => 'length', 'class' => 'w-[{v}_{v}]'], ['match' => null]);

        expect($registry->classFor('width', '2.50px'))->toBe('w-[2.5px_2.5px]');
    });

    it('refuses a custom value on a range group', function () {
        $error = fl_rbt_error(fn () => fl_rbt_build(['seen' => [
            'label' => 'Seen', 'section' => 'spacing', 'widget' => 'visibility', 'responsive' => true, 'ranges' => true,
            'custom' => ['kind' => 'length', 'class' => 'w-[{v}]'],
            'values' => [['value' => 'visible', 'class' => ''], ['value' => 'hidden', 'class' => 'hidden!']],
        ]]));

        expect($error)->toContain('registry.groups.seen.custom: a range group takes no custom value');
    });
});
