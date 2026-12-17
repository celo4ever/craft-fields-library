<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\Fragment;
use celo4ever\fieldslibrary\manifest\ManifestException;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// ManifestLoader + ComponentDefinition (docs/specs/P2-CONTRACTS.md §1, §1.1, §1.4) against the small inline
// registry of support.php, so allowed-group arithmetic is easy to read. Fragment expansion has its own
// file (FragmentsTest.php).

// Pre:  none
// Post: returns the definition of $manifest over the mini registry
function fl_mlt_load(array $manifest, array $fragments = []): ComponentDefinition
{
    return (new ManifestLoader($fragments))->fromArray($manifest, fl_mf_mini_registry());
}

// Pre:  none
// Post: returns the 'path code' error keys of loading $manifest over the mini registry
function fl_mlt_errors(array $manifest, array $fragments = []): array
{
    return fl_mf_error_keys(fn () => fl_mlt_load($manifest, $fragments));
}

// Pre:  none
// Post: returns the allowed groups of node 'n' (a div unless $node overrides tag) after loading it alone
function fl_mlt_groups(array $node): array
{
    return fl_mlt_load(fl_mf_with_nodes([$node + ['id' => 'n', 'label' => 'N', 'tag' => 'div']]))->allowedGroups('default', 'n');
}

final class FlMltWrongNamespaceFragment implements Fragment
{
    // Pre:  none
    // Post: returns 'wrongNs'
    public static function name(): string
    {
        return 'wrongNs';
    }

    // Pre:  none
    // Post: returns no parameters
    public static function params(): array
    {
        return [];
    }

    // Pre:  as Fragment::expand()
    // Post: returns a node and a prop outside $id's namespace, a nested use and a bad toggle name
    public static function expand(string $id, array $params): array
    {
        return [
            'nodes' => [
                ['id' => 'elsewhere', 'label' => 'X', 'tag' => 'div'],
                ['use' => 'heading', 'id' => "{$id}.inner"],
            ],
            'toggles' => ['bad-name' => ['label' => 'X']],
            'props' => ['elsewhere' => ['type' => 'text', 'placeholder' => 'x']],
        ];
    }
}

final class FlMltStrayNodeFragment implements Fragment
{
    // Pre:  none
    // Post: returns 'strayNode'
    public static function name(): string
    {
        return 'strayNode';
    }

    // Pre:  none
    // Post: returns no parameters
    public static function params(): array
    {
        return [];
    }

    // Pre:  as Fragment::expand()
    // Post: returns one prop whose node lies outside $id's namespace
    public static function expand(string $id, array $params): array
    {
        return ['props' => [$id => ['type' => 'asset', 'placeholder' => ['glyph' => 'sparkle'], 'node' => 'elsewhere']]];
    }
}

final class FlMltBrokenFragment implements Fragment
{
    // Pre:  none
    // Post: returns 'broken'
    public static function name(): string
    {
        return 'broken';
    }

    // Pre:  none
    // Post: returns no parameters
    public static function params(): array
    {
        return [];
    }

    // Pre:  as Fragment::expand()
    // Post: returns nodes that are not a list and no toggles or props
    public static function expand(string $id, array $params): array
    {
        return ['nodes' => 'nope'];
    }
}

final class FlMltBadgeFragment implements Fragment
{
    // Pre:  none
    // Post: returns 'heading', to replace the built-in
    public static function name(): string
    {
        return 'heading';
    }

    // Pre:  none
    // Post: returns the 'text' parameter default
    public static function params(): array
    {
        return ['text' => 'Badge'];
    }

    // Pre:  as Fragment::expand()
    // Post: returns one span node '$id' and one text prop '$id'
    public static function expand(string $id, array $params): array
    {
        return [
            'nodes' => [['id' => $id, 'label' => $params['text'], 'tag' => 'span']],
            'toggles' => [],
            'props' => [$id => ['type' => 'text', 'placeholder' => $params['text']]],
        ];
    }
}

describe('load()', function () {
    it('loads a component directory and records it on the definition', function () {
        $dir = fl_mf_root() . '/src/components/hero';
        $definition = (new ManifestLoader())->load($dir, fl_mf_registry());

        expect($definition->handle())->toBe('hero')
            ->and($definition->dir())->toBe($dir);
    });

    it('fails with load_failed when component.php is missing', function () {
        expect(fl_mf_error_keys(fn () => (new ManifestLoader())->load(fl_mf_tmp_dir('empty'), fl_mf_mini_registry())))
            ->toBe(['component.php load_failed']);
    });

    it('fails with load_failed when component.php returns no array', function () {
        $dir = fl_mf_tmp_dir('scalar');
        file_put_contents("{$dir}/component.php", "<?php\nreturn 'hero';\n");

        expect(fl_mf_error_keys(fn () => (new ManifestLoader())->load($dir, fl_mf_mini_registry())))
            ->toBe(['component.php load_failed']);
    });

    it('requires the handle to equal the directory name', function () {
        $dir = fl_mf_tmp_dir('other');
        file_put_contents("{$dir}/component.php", '<?php return ' . var_export(fl_mf_manifest(), true) . ';');

        expect(fl_mf_error_keys(fn () => (new ManifestLoader())->load($dir, fl_mf_mini_registry())))
            ->toBe(['handle handle_mismatch']);
    });
});

describe('normalization', function () {
    it('fills every default of a minimal manifest', function () {
        $data = fl_mlt_load(fl_mf_manifest())->toArray();

        expect(array_keys($data))->toBe(['handle', 'name', 'description', 'category', 'icon', 'cpIcon', 'settingsVersion', 'craft', 'props', 'toggles', 'options', 'refs', 'samples', 'variants', 'editor', 'heading'])
            ->and($data['description'])->toBeNull()
            ->and($data['icon'])->toBe('demo')
            ->and($data['craft'])->toBe(['entryType' => null, 'engine' => null, 'presetField' => null, 'global' => null])
            ->and($data['editor'])->toBe(['previewStates' => [], 'repeat' => null, 'variants' => [], 'serverNodes' => [], 'tabs' => false, 'active' => [], 'states' => []])
            ->and($data['variants']['default']['nodes'][0])->toBe([
                'id' => 'root', 'label' => 'Root', 'tag' => 'div', 'profile' => 'tag:div', 'controls' => null, 'hidden' => false,
                'initial' => null, 'background' => false, 'item' => false, 'field' => false, 'focusable' => false, 'media' => false, 'styleRef' => null, 'defaultStyle' => false, 'sample' => null, 'viewport' => null,
                'display' => null, 'fragment' => null, 'allowedGroups' => ['gap', 'paddingX', 'bgColor', 'alignSelf'],
                'children' => $data['variants']['default']['nodes'][0]['children'],
            ]);
    });

    it('defaults toggles to true and options to their first value, both in the default section and owned by the variant roots', function () {
        $definition = fl_mlt_load(fl_mf_manifest([
            'toggles' => ['badge' => ['label' => 'Show badge'], 'loop' => ['label' => 'Loop', 'node' => 'text']],
            'options' => ['mode' => ['label' => 'Mode', 'values' => [['value' => 'hover', 'label' => 'Hover'], ['value' => 'click', 'label' => 'Click']], 'node' => ['root', 'text']]],
        ]));

        expect($definition->toggles())->toBe([
            'badge' => ['label' => 'Show badge', 'default' => true, 'section' => 'default', 'node' => ['root']],
            'loop' => ['label' => 'Loop', 'default' => true, 'section' => 'default', 'node' => ['text']],
        ])
            ->and($definition->toggleDefaults())->toBe(['badge' => true, 'loop' => true])
            ->and($definition->options()['mode']['default'])->toBe('hover')
            ->and($definition->options()['mode']['section'])->toBe('default')
            ->and($definition->options()['mode']['node'])->toBe(['root', 'text']);
    });

    it('marks the nodes a new preset starts hidden and seeds their visibility in the initial settings (P8)', function () {
        $definition = fl_mlt_load(fl_mf_with_nodes([['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
            ['id' => 'shown', 'label' => 'Shown', 'tag' => 'p'],
            ['id' => 'later', 'label' => 'Later', 'tag' => 'p', 'hidden' => true],
        ]]]));

        expect(array_column($definition->nodes('default'), 'hidden', 'id'))->toBe(['root' => false, 'shown' => false, 'later' => true])
            ->and($definition->initialSettings('default'))->toBe(['nodes' => ['later' => ['style' => ['visibility' => 'hidden']]]])
            ->and($definition->initialSettings('nope'))->toBe([]);
    });

    it('normalizes props, refs, samples and the editor repeat', function () {
        $definition = fl_mlt_load(fl_mf_manifest([
            'props' => [
                'items' => ['type' => 'entries', 'source' => 'fl_entries_source', 'resolver' => 'entries', 'placeholder' => [['title' => 'One']]],
                'card' => ['type' => 'custom', 'source' => 'fl_card_dropdown', 'placeholder' => null, 'sample' => 'photo'],
                'logo' => ['type' => 'asset', 'source' => '@global:siteInfo.fl_logo', 'sample' => 'photo'],
            ],
            'refs' => ['card' => ['label' => 'Card style', 'component' => 'testimonials-card', 'overridableBy' => 'card']],
            'samples' => ['photo' => ['label' => 'Photo']],
            'editor' => ['previewStates' => ['open'], 'repeat' => ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8]],
        ]));

        expect($definition->props()['items'])->toBe(['type' => 'entries', 'label' => null, 'source' => 'fl_entries_source', 'placeholder' => [['title' => 'One']], 'sample' => null, 'resolver' => 'entries', 'fragment' => null, 'node' => null])
            ->and($definition->props()['logo']['source'])->toBe('@global:siteInfo.fl_logo')
            ->and($definition->refs())->toBe(['card' => ['label' => 'Card style', 'component' => 'testimonials-card', 'overridableBy' => 'card', 'node' => ['root']]])
            ->and($definition->samples())->toBe(['photo' => ['label' => 'Photo', 'kind' => 'asset']])
            ->and($definition->editor())->toBe(['previewStates' => [['key' => 'open', 'label' => 'Open', 'reveals' => [], 'states' => []]], 'repeat' => ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8], 'variants' => [], 'serverNodes' => [], 'tabs' => false, 'active' => [], 'states' => []]);
    });

    it('encodes empty name-keyed maps as JSON objects in toJsonValue()', function () {
        $json = json_encode(fl_mlt_load(fl_mf_manifest())->toJsonValue());

        expect($json)->toContain('"props":{}')
            ->and($json)->toContain('"toggles":{}')
            ->and($json)->toContain('"samples":{}')
            ->and($json)->toContain('"children":[]');
    });
});

describe('ComponentDefinition', function () {
    it('flattens nodes in tree pre-order with their parent', function () {
        $definition = fl_mlt_load(fl_mf_with_nodes([
            ['id' => 'a', 'label' => 'A', 'tag' => 'div', 'children' => [
                ['id' => 'b', 'label' => 'B', 'tag' => 'div', 'children' => [['id' => 'c', 'label' => 'C', 'tag' => 'p']]],
                ['id' => 'd', 'label' => 'D', 'tag' => 'p'],
            ]],
            ['id' => 'e', 'label' => 'E', 'tag' => 'p'],
        ]));

        expect($definition->nodeIds('default'))->toBe(['a', 'b', 'c', 'd', 'e'])
            ->and(array_column($definition->nodes('default'), 'parent', 'id'))->toBe(['a' => null, 'b' => 'a', 'c' => 'b', 'd' => 'a', 'e' => null])
            ->and($definition->node('default', 'c'))->not->toHaveKey('children')
            ->and($definition->variant('default')['nodes'][0]['children'][0]['id'])->toBe('b');
    });

    it('answers null or [] for an unknown variant or node', function () {
        $definition = fl_mlt_load(fl_mf_manifest());

        expect($definition->hasVariant('nope'))->toBeFalse()
            ->and($definition->variant('nope'))->toBeNull()
            ->and($definition->nodes('nope'))->toBe([])
            ->and($definition->nodeIds('nope'))->toBe([])
            ->and($definition->node('default', 'nope'))->toBeNull()
            ->and($definition->allowedGroups('default', 'nope'))->toBeNull()
            ->and($definition->allowedGroups('nope', 'root'))->toBeNull();
    });

    it('keeps variants and node ids per variant', function () {
        $definition = fl_mlt_load(fl_mf_manifest(['variants' => [
            'grid' => ['label' => 'Grid', 'nodes' => [['id' => 'root', 'label' => 'Root', 'tag' => 'div']]],
            'two-columns' => ['label' => 'Two columns', 'nodes' => [['id' => 'root', 'label' => 'Root', 'tag' => 'section']]],
        ]]));

        expect($definition->variantNames())->toBe(['grid', 'two-columns'])
            ->and($definition->node('two-columns', 'root')['tag'])->toBe('section');
    });
});

describe('allowed groups (§1.1)', function () {
    it('takes the tag profile by default', function () {
        expect(fl_mlt_groups(['tag' => 'p']))->toBe(['textSize', 'textColor', 'paddingX']);
    });

    it('takes an explicit profile over the tag', function () {
        $definition = fl_mlt_load(fl_mf_with_nodes([['id' => 'n', 'label' => 'N', 'tag' => 'a', 'profile' => 'button']]));

        expect($definition->node('default', 'n')['profile'])->toBe('button')
            ->and($definition->allowedGroups('default', 'n'))->toBe(['buttonVariant', 'textColor', 'paddingX']);
    });

    it('applies +/- adjustments in order', function () {
        expect(fl_mlt_groups(['controls' => ['+zIndex', '-bgColor']]))->toBe(['gap', 'paddingX', 'alignSelf', 'zIndex'])
            ->and(fl_mlt_groups(['controls' => ['+zIndex', '-zIndex']]))->toBe(['gap', 'paddingX', 'bgColor', 'alignSelf'])
            ->and(fl_mlt_groups(['controls' => ['-gap', '+gap']]))->toBe(['paddingX', 'bgColor', 'alignSelf', 'gap'])
            ->and(fl_mlt_groups(['controls' => ['+gap', '-textSize']]))->toBe(['gap', 'paddingX', 'bgColor', 'alignSelf']);
    });

    it('replaces the profile with an explicit list, keeping its order', function () {
        expect(fl_mlt_groups(['controls' => ['zIndex', 'gap']]))->toBe(['zIndex', 'gap']);
    });

    it('accepts an explicit list on a tag the registry has no profile for', function () {
        $definition = fl_mlt_load(fl_mf_with_nodes([['id' => 'n', 'label' => 'N', 'tag' => 'hr', 'controls' => ['bgColor']]]));

        expect($definition->node('default', 'n')['profile'])->toBeNull()
            ->and($definition->allowedGroups('default', 'n'))->toBe(['bgColor']);
    });

    it('leaves out a group marked ? that the registry lacks, and keeps one it has (J8 S5)', function () {
        expect(fl_mlt_groups(['controls' => ['zIndex', '?textStyle', 'gap']]))->toBe(['zIndex', 'gap'])
            ->and(fl_mlt_groups(['controls' => ['zIndex', '?gap']]))->toBe(['zIndex', 'gap'])
            ->and(fl_mlt_groups(['controls' => ['+?textStyle', '+?zIndex']]))->toBe(['gap', 'paddingX', 'bgColor', 'alignSelf', 'zIndex'])
            ->and(fl_mlt_errors(fl_mf_with_nodes([['id' => 'n', 'label' => 'N', 'tag' => 'div', 'controls' => ['zIndex', 'textStyle']]])))->toBe(['variants.default.nodes[0].controls[1] unknown_group'])
            ->and(fl_mlt_errors(fl_mf_with_nodes([['id' => 'n', 'label' => 'N', 'tag' => 'div', 'controls' => ['zIndex', '?']]])))->toBe(['variants.default.nodes[0].controls[1] unknown_group']);
    });

    it('reports unknown profiles, groups and malformed lists at the node path', function () {
        $node = fn (array $extra): array => fl_mf_with_nodes([['id' => 'root', 'label' => 'R', 'tag' => 'div', 'children' => [$extra + ['id' => 'n', 'label' => 'N', 'tag' => 'div']]]]);
        $at = 'variants.default.nodes[0].children[0]';

        expect(fl_mlt_errors($node(['tag' => 'hr'])))->toBe(["{$at}.tag unknown_profile"])
            ->and(fl_mlt_errors($node(['profile' => 'card'])))->toBe(["{$at}.profile unknown_profile"])
            ->and(fl_mlt_errors($node(['profile' => 'card', 'controls' => ['gap']])))->toBe(["{$at}.profile unknown_profile"])
            ->and(fl_mlt_errors($node(['controls' => ['+shadow']])))->toBe(["{$at}.controls[0] unknown_group"])
            ->and(fl_mlt_errors($node(['controls' => ['gap', '+zIndex']])))->toBe(["{$at}.controls mixed_controls"])
            ->and(fl_mlt_errors($node(['controls' => ['gap', 'gap']])))->toBe(["{$at}.controls[1] duplicate_group"])
            ->and(fl_mlt_errors($node(['controls' => []])))->toBe(["{$at}.controls invalid_type"])
            ->and(fl_mlt_errors($node(['controls' => ['gap', 3]])))->toBe(["{$at}.controls[1] invalid_type"])
            ->and(fl_mlt_errors($node(['tag' => 'ul', 'controls' => ['-gap']])))->toBe(["{$at}.controls empty_groups"]);
    });

    it("gives the box shadow, a two-tone ring's band, to a node whose ring is a media ring and to a style's root, beside the outline groups", function () {
        $node = fn (array $extra): array => fl_mf_with_nodes([['id' => 'root', 'label' => 'R', 'tag' => 'div', 'children' => [$extra + ['id' => 'n', 'label' => 'N', 'tag' => 'button', 'controls' => ['textColor']]]]]);
        $groups = static fn (array $manifest): array => (new ManifestLoader())->fromArray($manifest, fl_mf_registry())->allowedGroups('default', 'n') ?? [];
        $link = RenderHarness::library()->get('link-style');

        expect($groups($node(['initial' => ['focusRing' => 'media']])))->toContain('boxShadow', ...Registry::FOCUS_RING_GROUPS)
            ->and($groups($node(['initial' => ['focusRing' => 'outside']])))->not->toContain('boxShadow')
            ->and($groups($node([])))->toContain(...Registry::FOCUS_RING_GROUPS)
            ->and($link->allowedGroups('default', Registry::STYLE_ROOTS['link-style']))->toContain('boxShadow')
            ->and($link->allowedGroups('default', 'icon'))->not->toContain('boxShadow');
    });

    it('takes a node that draws a picture under its content as media, true or false only', function () {
        $node = fn (array $extra): array => fl_mf_with_nodes([['id' => 'root', 'label' => 'R', 'tag' => 'div', 'children' => [$extra + ['id' => 'n', 'label' => 'N', 'tag' => 'div']]]]);
        $loaded = (new ManifestLoader())->fromArray($node(['media' => true]), fl_mf_registry());

        expect($loaded->node('default', 'n')['media'])->toBeTrue()
            ->and($loaded->node('default', 'root')['media'])->toBeFalse()
            ->and(fl_mlt_errors($node(['media' => 'yes'])))->toBe(['variants.default.nodes[0].children[0].media invalid_type']);
    });
});

describe('validation errors', function () {
    it('reports missing and unknown top-level keys', function () {
        expect(fl_mlt_errors(['handle' => 'demo', 'colour' => 'red']))->toBe([
            'colour unknown_key', 'name missing_key', 'category missing_key', 'settingsVersion missing_key', 'variants missing_key',
        ]);
    });

    it('reports invalid top-level values', function () {
        expect(fl_mlt_errors(fl_mf_manifest(['handle' => 'Demo', 'name' => '', 'description' => '', 'category' => 'widgets', 'settingsVersion' => 0])))->toBe([
            'handle invalid_id', 'name invalid_type', 'description invalid_type', 'category invalid_value', 'settingsVersion invalid_type',
        ]);
    });

    it('reports invalid craft settings', function () {
        expect(fl_mlt_errors(fl_mf_manifest(['craft' => ['entryType' => 'fl hero', 'engine' => 'pages', 'presetField' => null, 'global' => 'siteInfo', 'site' => 1]])))->toBe([
            'craft.site unknown_key', 'craft.entryType invalid_value', 'craft.engine invalid_value', 'craft.global invalid_value',
        ]);
    });

    it('reports invalid toggles, options and their sections', function () {
        expect(fl_mlt_errors(fl_mf_manifest([
            'toggles' => ['show_x' => ['label' => 'X'], 'badge' => ['label' => 'Badge', 'default' => 1, 'section' => 'nowhere'], 'chip' => ['default' => true]],
            'options' => [
                'mode' => ['label' => 'Mode', 'values' => [['value' => 'a', 'label' => 'A'], ['value' => 'a', 'label' => 'Again']], 'default' => 'b'],
                'size' => ['label' => 'Size', 'values' => []],
            ],
        ])))->toBe([
            'toggles.show_x invalid_id',
            'toggles.badge.default invalid_type',
            'toggles.badge.section unknown_section',
            'toggles.chip.label missing_key',
            'options.mode.values[1].value invalid_value',
            'options.mode.default invalid_value',
            'options.size.values invalid_type',
        ]);
    });

    it('takes an option shown only with another option\'s values or a toggle\'s state, and reports a condition it cannot read', function () {
        $values = [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']];
        $loaded = fl_mlt_load(fl_mf_manifest([
            'toggles' => ['auto' => ['label' => 'Auto']],
            'options' => [
                'mode' => ['label' => 'Mode', 'values' => $values],
                'pace' => ['label' => 'Pace', 'values' => $values, 'visibleWhen' => ['option' => ['mode' => ['b']]]],
                'step' => ['label' => 'Step', 'values' => $values, 'visibleWhen' => ['toggle' => ['auto' => [true]]]],
            ],
        ]));

        expect($loaded->options()['pace']['visibleWhen'])->toBe(['option' => ['mode' => ['b']]])
            ->and($loaded->options()['step']['visibleWhen'])->toBe(['toggle' => ['auto' => [true]]])
            ->and($loaded->options()['mode'])->not->toHaveKey('visibleWhen')
            ->and(fl_mlt_errors(fl_mf_manifest([
                'toggles' => ['auto' => ['label' => 'Auto']],
                'options' => [
                    'mode' => ['label' => 'Mode', 'values' => $values],
                    'self' => ['label' => 'Self', 'values' => $values, 'visibleWhen' => ['option' => ['self' => ['a']]]],
                    'ghost' => ['label' => 'Ghost', 'values' => $values, 'visibleWhen' => ['toggle' => ['nowhere' => [true]]]],
                    'wrong' => ['label' => 'Wrong', 'values' => $values, 'visibleWhen' => ['option' => ['mode' => ['z']]]],
                    'shape' => ['label' => 'Shape', 'values' => $values, 'visibleWhen' => ['mode' => ['a']]],
                ],
            ])))->toBe([
                'options.self.visibleWhen.option.self unknown_option',
                'options.ghost.visibleWhen.toggle.nowhere unknown_toggle',
                'options.wrong.visibleWhen.option.mode invalid_value',
                'options.shape.visibleWhen invalid_type',
            ]);
    });

    it('reports owner nodes that no variant has, malformed ids, empty lists and repeats (P8)', function () {
        expect(fl_mlt_errors(fl_mf_manifest([
            'toggles' => ['a' => ['label' => 'A', 'node' => 'ghost'], 'b' => ['label' => 'B', 'node' => []], 'c' => ['label' => 'C', 'node' => ['text', 'text']]],
            'options' => ['mode' => ['label' => 'Mode', 'values' => [['value' => 'x', 'label' => 'X']], 'node' => ['Bad id']]],
            'refs' => ['card' => ['label' => 'Card', 'component' => 'testimonials-card', 'node' => 'nowhere']],
        ])))->toBe([
            'toggles.b.node invalid_type',
            'toggles.c.node[1] invalid_value',
            'options.mode.node[0] invalid_id',
            'toggles.a.node unknown_node',
            'refs.card.node unknown_node',
        ]);
    });

    it('reads the nodes that draw a prop as node ids of some variant: one id or a list, none by default', function () {
        $definition = fl_mlt_load(fl_mf_manifest(['props' => [
            'one' => ['type' => 'asset', 'source' => 'fl_image', 'placeholder' => ['glyph' => 'sparkle'], 'node' => 'text'],
            'two' => ['type' => 'assets', 'source' => 'fl_images', 'placeholder' => [], 'node' => ['root', 'text']],
            'always' => ['type' => 'text', 'source' => 'title', 'placeholder' => 'Title'],
        ]]));

        expect(array_column($definition->props(), 'node'))->toBe([['text'], ['root', 'text'], null]);
    });

    it('reports a prop\'s nodes that no variant has, malformed ones, and nodes on a list\'s sub-prop, read with its list', function () {
        expect(fl_mlt_errors(fl_mf_manifest(['props' => [
            'ghost' => ['type' => 'asset', 'source' => 'fl_image', 'placeholder' => ['glyph' => 'sparkle'], 'node' => 'nowhere'],
            'empty' => ['type' => 'asset', 'source' => 'fl_image', 'placeholder' => ['glyph' => 'sparkle'], 'node' => []],
            'items' => ['type' => 'blocks', 'source' => 'fl_items', 'placeholder' => [['image' => null]]],
            'items.image' => ['type' => 'asset', 'source' => 'fl_image', 'node' => 'text'],
        ]])))->toBe([
            'props.empty.node invalid_type',
            'props.items.image.node invalid_value',
            'props.ghost.node unknown_node',
        ]);
    });

    it('leaves a fragment\'s prop nodes off a list\'s sub-prop, where its list reads it, and loads the manifest', function () {
        $definition = fl_mlt_load(fl_mf_manifest(['props' => [
            'items' => ['type' => 'blocks', 'source' => 'fl_items', 'placeholder' => [['heading' => ['title' => 'One']]]],
            'items.heading' => ['use' => 'heading', 'source' => 'titles'],
        ]]));

        expect($definition->props()['items.heading.chipIcon']['node'])->toBeNull();
    });

    it('reports a fragment\'s prop node outside the fragment\'s own nodes', function () {
        expect(fl_mlt_errors(fl_mf_manifest(['props' => ['badge' => ['use' => 'strayNode']]]), [FlMltStrayNodeFragment::class]))
            ->toBe(['props.badge.node unknown_node']);
    });

    it('reads the nodes a runtime marks active as node ids of some variant (editor.active)', function () {
        expect(fl_mlt_errors(fl_mf_manifest(['editor' => ['active' => ['text', 'ghost', 'Bad id']]])))->toBe([
            'editor.active[1] unknown_node',
            'editor.active[2] invalid_id',
        ])
            ->and(fl_mlt_errors(fl_mf_manifest(['editor' => ['active' => true]])))->toBe(['editor.active invalid_type']);
    });

    it('reports invalid variants and node lists', function () {
        expect(fl_mlt_errors(fl_mf_manifest(['variants' => []])))->toBe(['variants invalid_type'])
            ->and(fl_mlt_errors(fl_mf_manifest(['variants' => ['Default' => ['label' => 'X', 'nodes' => []]]])))->toBe(['variants.Default invalid_id'])
            ->and(fl_mlt_errors(fl_mf_manifest(['variants' => ['default' => ['label' => 'X', 'nodes' => []]]])))->toBe(['variants.default.nodes invalid_type'])
            ->and(fl_mlt_errors(fl_mf_with_nodes([['id' => 'a', 'label' => 'A', 'tag' => 'div', 'children' => ['x' => []]]])))->toBe(['variants.default.nodes[0].children invalid_type'])
            ->and(fl_mlt_errors(fl_mf_with_nodes(['div'])))->toBe(['variants.default.nodes[0] invalid_type']);
    });

    it('reports invalid node fields at their path', function () {
        expect(fl_mlt_errors(fl_mf_with_nodes([
            ['id' => 'titles-col', 'label' => 'A', 'tag' => 'div'],
            ['id' => 'b', 'tag' => 'H1', 'colour' => 'x', 'background' => 'yes', 'viewport' => 'tablet'],
            ['id' => 'c', 'label' => 'C', 'tag' => 'div', 'gate' => 'missing', 'hidden' => 'yes', 'sample' => 'missing', 'styleRef' => ['link-style'], 'defaultStyle' => true],
            ['id' => 'd', 'label' => 'D', 'tag' => 'div', 'styleRef' => ['button-style', 'button-style', 'Bad']],
        ])))->toBe([
            'variants.default.nodes[0].id invalid_id',
            'variants.default.nodes[1].colour unknown_key',
            'variants.default.nodes[1].label missing_key',
            'variants.default.nodes[1].tag invalid_value',
            'variants.default.nodes[1].background invalid_type',
            'variants.default.nodes[1].viewport invalid_value',
            'variants.default.nodes[2].gate unknown_key',
            'variants.default.nodes[2].sample unknown_sample',
            'variants.default.nodes[2].defaultStyle invalid_value',
            'variants.default.nodes[2].hidden invalid_type',
            'variants.default.nodes[3].styleRef[1] invalid_value',
            'variants.default.nodes[3].styleRef[2] invalid_value',
        ]);
    });

    it('reports a node id used twice in a variant, also across fragment output', function () {
        expect(fl_mlt_errors(fl_mf_with_nodes([
            ['id' => 'a', 'label' => 'A', 'tag' => 'div', 'children' => [['id' => 'a', 'label' => 'A', 'tag' => 'p']]],
            ['id' => 'heading.title', 'label' => 'T', 'tag' => 'h2'],
            ['use' => 'heading', 'id' => 'heading', 'chip' => false],
        ])))->toBe([
            'variants.default.nodes[0].children[0].id duplicate_id',
            'variants.default.nodes[2](heading.title).id duplicate_id',
        ]);
    });

    it('reports invalid props, refs and the editor', function () {
        expect(fl_mlt_errors(fl_mf_manifest([
            'props' => [
                'a-b' => ['type' => 'text', 'placeholder' => 'x'],
                'title' => ['type' => 'markdown', 'source' => 'fl titles', 'placeholder' => 'x', 'colour' => 1],
                'image' => ['type' => 'asset', 'source' => 'fl_image'],
                'photo' => ['type' => 'asset', 'sample' => 'nope'],
                'heading' => ['use' => 'heading', 'source' => 'fl_titles'],
                'heading.title' => ['type' => 'text', 'placeholder' => 'x'],
            ],
            'refs' => ['card' => ['label' => 'Card', 'component' => 'Testimonials Card', 'overridableBy' => 'cardField']],
            'editor' => ['previewStates' => ['Open'], 'repeat' => ['prop' => 'items', 'default' => 9, 'min' => 1, 'max' => 8]],
        ])))->toBe([
            'props.a-b invalid_id',
            'props.title.colour unknown_key',
            'props.title.type invalid_value',
            'props.title.source invalid_value',
            'props.image missing_placeholder',
            'props.photo.sample unknown_sample',
            'props.heading.title duplicate_id',
            'refs.card.overridableBy unknown_prop',
            'refs.card.component invalid_value',
            'editor.previewStates[0] invalid_value',
            'editor.repeat.prop unknown_prop',
            'editor.repeat invalid_value',
        ]);
    });

    it('reads a sample\'s kind, an asset unless it says form, and gives a form prop a form sample and no other prop one', function () {
        expect(fl_mlt_errors(fl_mf_manifest([
            'props' => [
                'enquiry' => ['type' => 'form', 'placeholder' => '', 'sample' => 'photo'],
                'photo' => ['type' => 'asset', 'sample' => 'form'],
                'form' => ['type' => 'form', 'placeholder' => '', 'sample' => 'form'],
            ],
            'samples' => ['photo' => ['label' => 'Photo'], 'form' => ['label' => 'Form', 'kind' => 'form'], 'clip' => ['label' => 'Clip', 'kind' => 'video']],
        ])))->toBe([
            'samples.clip.kind invalid_value',
            'props.enquiry.sample invalid_value',
            'props.photo.sample invalid_value',
        ]);
    });

    it('collects every error of one load and names the component in the message', function () {
        try {
            fl_mlt_load(fl_mf_manifest(['category' => 'x', 'toggles' => ['a' => []]]));
            $this->fail('Expected a ManifestException.');
        } catch (ManifestException $e) {
            expect($e->errors())->toHaveCount(2)
                ->and($e->getMessage())->toContain("Component manifest 'demo' is invalid")
                ->and($e->getMessage())->toContain('- category: ')
                ->and($e->errors()[0])->toHaveKeys(['path', 'code', 'message']);
        }
    });
});

describe('fragment plumbing', function () {
    it('reports an unknown fragment and a use without a valid id', function () {
        expect(fl_mlt_errors(fl_mf_with_nodes([['use' => 'hero'], ['use' => 'heading'], ['use' => 'heading', 'id' => 'Heading']])))->toBe([
            'variants.default.nodes[0].use unknown_fragment',
            'variants.default.nodes[1].id missing_key',
            'variants.default.nodes[2].id invalid_id',
        ]);
    });

    it('reports unknown parameters and parameters of the wrong type', function () {
        expect(fl_mlt_errors(fl_mf_with_nodes([['use' => 'heading', 'id' => 'heading', 'kicker' => true, 'chip' => 'yes']])))->toBe([
            'variants.default.nodes[0].kicker unknown_param',
            'variants.default.nodes[0].chip invalid_param',
        ]);
    });

    it('reports fragment output outside its namespace, nested uses and bad toggle names', function () {
        expect(fl_mlt_errors(fl_mf_manifest([
            'variants' => ['default' => ['label' => 'D', 'nodes' => [['use' => 'wrongNs', 'id' => 'w']]]],
            'props' => ['w' => ['use' => 'wrongNs']],
        ]), [FlMltWrongNamespaceFragment::class]))->toBe([
            'variants.default.nodes[0](toggles.bad-name) fragment_output',
            'variants.default.nodes[0](elsewhere) fragment_output',
            'variants.default.nodes[0](w.inner) fragment_output',
            'props.w(elsewhere) fragment_output',
        ]);
    });

    it('reports malformed fragment output', function () {
        expect(fl_mlt_errors(fl_mf_manifest([
            'variants' => ['default' => ['label' => 'D', 'nodes' => [['use' => 'broken', 'id' => 'b']]]],
            'props' => ['b' => ['use' => 'broken']],
        ]), [FlMltBrokenFragment::class]))->toBe([
            'variants.default.nodes[0] fragment_output',
            'variants.default.nodes[0] fragment_output',
            'props.b fragment_output',
        ]);
    });

    it('lets an extra fragment replace a built-in of the same name', function () {
        $definition = fl_mlt_load(fl_mf_manifest([
            'variants' => ['default' => ['label' => 'D', 'nodes' => [['use' => 'heading', 'id' => 'badge', 'text' => 'Sale']]]],
            'props' => ['badge' => ['use' => 'heading']],
        ]), [FlMltBadgeFragment::class]);

        expect($definition->node('default', 'badge'))->toMatchArray(['label' => 'Sale', 'tag' => 'span', 'fragment' => 'heading'])
            ->and($definition->props()['badge']['placeholder'])->toBe('Badge');
    });

    it('rejects a fragment class that does not implement Fragment', function () {
        expect(fn () => new ManifestLoader([\stdClass::class]))->toThrow(\InvalidArgumentException::class);
    });

    it('lists the built-in fragments', function () {
        expect(array_keys((new ManifestLoader())->fragments()))->toBe(['heading', 'button', 'image', 'links', 'form', 'video', 'backgroundVideo', 'carouselControls', 'marqueeControl']);
    });
});

describe('the main heading (P12)', function () {
    it('names a text whose tag a block may choose, and rejects a wrapper, a fixed tag or an unknown node', function () {
        $fixed = fl_mf_manifest(['variants' => ['default' => ['label' => 'Demo', 'nodes' => [
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [['id' => 'rich', 'label' => 'Rich', 'tag' => 'div']]],
        ]]]]);

        expect(fl_mlt_load(fl_mf_manifest(['heading' => 'text']))->heading())->toBe('text')
            ->and(fl_mlt_load(fl_mf_manifest())->heading())->toBeNull()
            ->and(fl_mlt_errors(fl_mf_manifest(['heading' => 'root'])))->toBe(['heading invalid_heading'])
            ->and(fl_mlt_errors(fl_mf_manifest(['heading' => 'ghost'])))->toBe(['heading invalid_heading'])
            ->and(fl_mlt_errors(fl_mf_manifest(['heading' => 'Not an id'])))->toBe(['heading invalid_id'])
            ->and(fl_mlt_errors(array_replace($fixed, ['heading' => 'rich'])))->toBe(['heading invalid_heading']);
    });
});

describe('a node\'s initial values (2.6.0)', function () {
    it('starts a new preset with each node\'s initial style and extra tokens, in canonical form, beside its hidden visibility', function () {
        $definition = fl_mlt_load(fl_mf_with_nodes([['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
            ['id' => 'row', 'label' => 'Row', 'tag' => 'div', 'hidden' => true, 'initial' => ['style' => ['paddingX' => ['base' => '2', 'md' => '4'], 'gap' => '4'], 'extra' => "  ring-1\tshadow "]],
            ['id' => 'text', 'label' => 'Text', 'tag' => 'p', 'initial' => ['style' => ['textSize' => ['base' => 'sm']]]],
        ]]]));

        expect($definition->node('default', 'row')['initial'])->toBe(['style' => ['paddingX' => ['base' => '2', 'md' => '4'], 'gap' => '4'], 'extra' => 'ring-1 shadow'])
            ->and($definition->initialSettings('default'))->toBe(['nodes' => [
                'row' => ['style' => ['paddingX' => ['base' => '2', 'md' => '4'], 'gap' => '4', 'visibility' => 'hidden'], 'extra' => 'ring-1 shadow'],
                'text' => ['style' => ['textSize' => 'sm']],
            ]])
            ->and($definition->node('default', 'root')['initial'])->toBeNull();
    });

    it('refuses a group the node does not allow, a value the registry rejects, an unknown key and an extra that is no string', function () {
        $errors = static fn (array $initial): array => fl_mlt_errors(fl_mf_with_nodes([['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'initial' => $initial]]));
        $at = 'variants.default.nodes[0].initial';

        expect($errors(['style' => ['textSize' => 'sm']]))->toBe(["{$at}.style.textSize disallowed_group"])
            ->and($errors(['style' => ['gap' => '9']]))->toBe(["{$at}.style.gap invalid_value"])
            ->and($errors(['styles' => []]))->toBe(["{$at}.styles unknown_key"])
            ->and($errors(['extra' => 3]))->toBe(["{$at}.extra invalid_type"]);
    });

    it('sets the shared focus ring, outside or inside, in the focus state of a node a visitor can focus, beside its own values', function () {
        $load = static fn (array $nodes): ComponentDefinition => (new ManifestLoader())->fromArray(fl_mf_with_nodes($nodes), fl_mf_registry());
        $definition = $load([['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
            ['id' => 'more', 'label' => 'More', 'tag' => 'a', 'initial' => ['focusRing' => 'outside', 'style' => ['outlineStyle' => 'none']]],
            ['id' => 'close', 'label' => 'Close', 'tag' => 'button', 'initial' => ['focusRing' => 'inside']],
        ]]]);
        $errors = static fn (array $initial, string $tag): array => fl_mf_error_keys(fn () => $load([['id' => 'root', 'label' => 'Root', 'tag' => $tag, 'initial' => $initial]]));
        $at = 'variants.default.nodes[0].initial';

        expect($definition->node('default', 'more')['initial']['style'])->toBe([
            'outlineWidth' => ['focus' => 'medium'], 'outlineInset' => ['focus' => 'out-medium'], 'outlineColor' => ['focus' => 'ink-accent'], 'outlineStyle' => ['base' => 'none', 'focus' => 'solid'],
        ])
            ->and($definition->node('default', 'close')['initial']['style'])->toBe([
                'outlineWidth' => ['focus' => 'medium'], 'outlineInset' => ['focus' => 'medium'], 'outlineColor' => ['focus' => 'ink-accent'], 'outlineStyle' => ['focus' => 'solid'],
            ])
            ->and($errors(['focusRing' => 'sideways'], 'button'))->toBe(["{$at}.focusRing invalid_value"])
            ->and($errors(['focusRing' => 'outside'], 'div'))->toBe(["{$at}.focusRing invalid_value"]);
    });

    it("sets the media ring, outside or inside, on a control over media, keeps the ring's name, and gives its band the shadow group", function () {
        $load = static fn (array $nodes): ComponentDefinition => (new ManifestLoader())->fromArray(fl_mf_with_nodes($nodes), fl_mf_registry());
        $definition = $load([['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
            ['id' => 'next', 'label' => 'Next', 'tag' => 'button', 'controls' => ['boxShadow', 'outlineStyle'], 'initial' => ['focusRing' => 'media']],
            ['id' => 'pause', 'label' => 'Pause', 'tag' => 'button', 'controls' => ['boxShadow', 'outlineStyle'], 'initial' => ['focusRing' => 'media-inside']],
            ['id' => 'more', 'label' => 'More', 'tag' => 'a', 'initial' => ['focusRing' => 'outside']],
        ]]]);
        $errors = static fn (array $node): array => fl_mf_error_keys(fn () => $load([['id' => 'root', 'label' => 'Root', 'tag' => 'button'] + $node]));

        expect($definition->node('default', 'next')['initial']['style'])->toBe(fl_mf_ring('media'))
            ->and($definition->node('default', 'pause')['initial']['style'])->toBe(fl_mf_ring('media-inside'))
            ->and($definition->node('default', 'next')['initial']['focusRing'])->toBe('media')
            ->and($definition->node('default', 'pause')['initial']['focusRing'])->toBe('media-inside')
            ->and($definition->node('default', 'more')['initial']['focusRing'])->toBe('outside')
            ->and($errors(['controls' => ['boxShadow'], 'initial' => ['focusRing' => 'media']]))->toBe([])
            ->and($errors(['controls' => ['bgColor'], 'initial' => ['focusRing' => 'media']]))->toBe([]);
    });

    it('lets a button use pass the initial values of its node, beside the focus ring of a button with no style preset', function () {
        $definition = (new ManifestLoader())->fromArray(fl_mf_with_nodes([['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
            ['use' => 'button', 'id' => 'cta', 'defaultStyle' => false, 'initial' => ['style' => ['paddingX' => '8']]],
        ]]]), fl_mf_registry());

        expect($definition->initialSettings('default'))->toBe(['nodes' => ['cta' => ['style' => [
            'paddingX' => '8', 'outlineWidth' => ['focus' => 'medium'], 'outlineInset' => ['focus' => 'out-medium'], 'outlineColor' => ['focus' => 'ink-accent'], 'outlineStyle' => ['focus' => 'solid'],
        ]]]]);
    });
});

describe('icons', function () {
    it('takes a Craft icon for the CP\'s sidebar, and a layer variant\'s own skeleton and Craft icon, each optional', function () {
        $layer = ['label' => 'Popup', 'layer' => true, 'icon' => 'popup', 'cpIcon' => 'window-maximize', 'nodes' => [['id' => 'panel', 'label' => 'Panel', 'tag' => 'div']]];
        $definition = fl_mlt_load(fl_mf_manifest(['cpIcon' => 'layer-group', 'variants' => fl_mf_manifest()['variants'] + ['popup' => $layer]]));
        $plain = fl_mlt_load(fl_mf_manifest());

        expect($definition->cpIcon())->toBe('layer-group')
            ->and($definition->variant('popup'))->toMatchArray(['layer' => true, 'icon' => 'popup', 'cpIcon' => 'window-maximize'])
            ->and($definition->variant('default'))->toMatchArray(['layer' => false, 'icon' => null, 'cpIcon' => null])
            ->and($plain->cpIcon())->toBeNull();
    });

    it('refuses a Craft icon that is no kebab-case name', function () {
        expect(fl_mlt_errors(fl_mf_manifest(['cpIcon' => 'Layer Group'])))->toBe(['cpIcon invalid_type'])
            ->and(fl_mlt_errors(fl_mf_manifest(['cpIcon' => 12])))->toBe(['cpIcon invalid_type']);
    });
});
