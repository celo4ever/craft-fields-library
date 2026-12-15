<?php
// Generates resources/editor/tests/core/fixtures/node-classes.json, the classes PHP NodeClasses gives a node
// (the editor's compileNodeClasses() must give the same):
// - cases: for every node of every shipped preset, the effective ref (PHP StyleRefs) and the class string, once
//   as shipped and once with every node ref removed (so defaultStyle falls back to the default);
// - synthetic: settings no shipped preset holds, one case per rule of the system classes (the component group
//   from a style value, an Advanced class or a stateRefs preset, P9; the item group the same three ways, P10;
//   the size container from a fluid size or a container unit, J4b; the component group outside the modules
//   and globals; the style group of a button style whose icon moves on its hover, P13; a chosen tag, P12, which
//   changes no class), each with the classes and the tag of every node of
//   its variant. A case names a shipped component, or carries the manifest (GET api/components/<c>) of a demo
//   one (tests/Editor/Support/ParityManifests);
// - tags: for every variant of every shipped and demo component, the nodes whose tag a preset may choose (P12).
// Usage: php scripts/build-editor-fixtures-node-classes.php <plugin root> <out file>

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\ManifestCatalog;
use celo4ever\fieldslibrary\presets\SettingsCanonicalizer;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\tests\Editor\Support\ParityManifests;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

$root = rtrim($argv[1], '/');
$out = $argv[2];
require $root . '/vendor/autoload.php';

$controls = json_decode(file_get_contents($root . '/schemas/controls.json'), true);
unset($controls['display']);
$registry = Registry::fromArray($controls);
$library = new ComponentLibrary($registry, ComponentLibrary::discover($root . '/src/components'));
$source = ShippedPresetSource::shipped();
$refs = new StyleRefs($library, $source);
$compiler = new Compiler($registry);

// Pre:  $settings are canonical settings of $definition's $variant
// Post: returns the site-mode NodeClasses of those settings
$classesOf = static fn (ComponentDefinition $definition, string $variant, array $settings): NodeClasses => new NodeClasses($definition, $variant, $settings, $compiler, $refs, [], false);

$cases = [];
foreach ($source->all() as $preset) {
    $definition = $library->get($preset->component);
    foreach (['shipped', 'unref'] as $kind) {
        $settings = $preset->settings;
        if ($kind === 'unref') {
            foreach ($settings['nodes'] ?? [] as $id => $node) {
                unset($settings['nodes'][$id]['ref']);
            }
        }
        $classes = $classesOf($definition, $preset->variant, $settings);
        foreach ($definition->nodes($preset->variant) as $node) {
            $id = $node['id'];
            if ($kind === 'unref' && ($node['styleRef'] === null || !isset($preset->settings['nodes'][$id]['ref']))) {
                continue;
            }
            $own = $settings['nodes'][$id] ?? [];
            $cases[] = [
                'preset' => $preset->uid,
                'component' => $preset->component,
                'variant' => $preset->variant,
                'kind' => $kind,
                'node' => $id,
                'ref' => $refs->effectiveRef($node, is_array($own) ? $own : []),
                'classes' => $classes->get($id),
            ];
        }
    }
}

// The button styles the synthetic cases use: a base preset and the one a container's hover turns it to.
$base = $source->byHandle('button-style', 'primary')->uid;
$hovered = $source->byHandle('button-style', 'secondary')->uid;

$cards = ParityManifests::cards($registry);
$cta = $source->byHandle('cta', 'text-center');
$section = $source->byHandle('section', 'vertical-default');
$hero = $source->byHandle('hero', 'split');

// Pre:  $settings are settings of a shipped preset; $nodes maps node ids to settings merged over theirs
// Post: returns the settings with those nodes' own settings replaced key by key
$with = static function (array $settings, array $nodes): array {
    foreach ($nodes as $id => $node) {
        $settings['nodes'][$id] = $node + (is_array($settings['nodes'][$id] ?? null) ? $settings['nodes'][$id] : []);
    }

    return $settings;
};
$empty = ['toggles' => [], 'options' => [], 'refs' => [], 'samples' => []];
$title = static fn (array $own): array => ['heading.title' => $own];

$synthetic = [
    // The component's only component hover is a title's style value, its Advanced class or its button's stateRefs preset.
    ['name' => 'component hover from a style value', 'definition' => $library->get('cta'), 'variant' => $cta->variant, 'settings' => $with($cta->settings, $title(['style' => ['textColor' => ['base' => 'neutral-800', 'groupHover' => 'white']]]))],
    ['name' => 'component hover from an Advanced class', 'definition' => $library->get('cta'), 'variant' => $cta->variant, 'settings' => $with($cta->settings, $title(['extra' => 'md:group-hover/fl:underline']))],
    ['name' => 'stateRefs-only component hover', 'definition' => $library->get('cta'), 'variant' => $cta->variant, 'settings' => $with($cta->settings, ['button' => ['ref' => $base, 'stateRefs' => ['groupHover' => $hovered]]])],
    // A section may not use the component hover: its root takes no group whatever its nodes hold.
    ['name' => 'component hover outside the modules and globals', 'definition' => $library->get('section'), 'variant' => $section->variant, 'settings' => $with($section->settings, $title(['style' => ['textColor' => ['groupHover' => 'white']], 'extra' => 'group-hover/fl:underline']))],
    // The item's only item hover is its title's style value, its Advanced class or its button's stateRefs preset.
    ['name' => 'item hover from a style value', 'definition' => $cards, 'variant' => 'default', 'settings' => ['nodes' => ['title' => ['style' => ['textColor' => ['base' => 'neutral-800', 'lg:itemHover' => 'white']]]]] + $empty],
    ['name' => 'item hover from an Advanced class', 'definition' => $cards, 'variant' => 'default', 'settings' => ['nodes' => ['title' => ['extra' => 'group-hover/item:underline']]] + $empty],
    ['name' => 'stateRefs-only item hover', 'definition' => $cards, 'variant' => 'default', 'settings' => ['nodes' => ['button' => ['ref' => $base, 'stateRefs' => ['lg:itemHover' => $hovered]]]] + $empty],
    // A node that sizes by the component's width makes the root the size container, after the component group.
    ['name' => 'size container from a fluid size', 'definition' => $library->get('cta'), 'variant' => $cta->variant, 'settings' => $with($cta->settings, $title(['style' => ['textScale' => ['base' => '5cqw', 'md' => '22.08cqw']]]))],
    ['name' => 'size container from a container unit in an Advanced class', 'definition' => $library->get('cta'), 'variant' => $cta->variant, 'settings' => $with($cta->settings, $title(['extra' => 'w-[50cqw]']))],
    ['name' => 'component hover and size container together', 'definition' => $library->get('cta'), 'variant' => $cta->variant, 'settings' => $with($cta->settings, $title(['style' => ['textColor' => ['groupHover' => 'white'], 'textScale' => '10cqw']]))],
    // A button style whose icon moves on the button's hover gives its button the style group (P13).
    ['name' => 'style hover from the icon of a button style', 'definition' => $library->get('button-style'), 'variant' => 'default', 'settings' => $with($source->byHandle('button-style', 'primary')->settings, ['icon' => ['style' => ['translateX' => ['styleHover' => '1']]]])],
    // A transition «Only what changes» times nothing while the node's states change nothing, and its timing over a style
    // preset that transitions stays.
    ['name' => 'timing with nothing to transition', 'definition' => $library->get('cta'), 'variant' => $cta->variant, 'settings' => $with($cta->settings, $title(['style' => ['transition' => 'auto', 'transitionDuration' => 'base', 'transitionEase' => 'brand-out', 'transitionDelay' => '75'] + $cta->settings['nodes']['heading.title']['style']]))],
    ['name' => 'own timing over a style preset that transitions', 'definition' => $library->get('cta'), 'variant' => $cta->variant, 'settings' => $with($cta->settings, ['button' => ['ref' => $base, 'style' => ['transitionDuration' => 'slow']]])],
    // A chosen tag is semantics only: the classes are the shipped preset's.
    ['name' => 'a chosen tag', 'definition' => $library->get('hero'), 'variant' => $hero->variant, 'settings' => $with($hero->settings, ['heading.title' => ['tag' => 'h2'], 'heading.subtitle' => ['tag' => 'h3']])],
];
$syntheticCases = [];
foreach ($synthetic as $case) {
    $definition = $case['definition'];
    $classes = $classesOf($definition, $case['variant'], $case['settings']);
    $nodes = [];
    foreach ($definition->nodes($case['variant']) as $node) {
        $own = $case['settings']['nodes'][$node['id']] ?? [];
        $nodes[] = [
            'node' => $node['id'],
            'ref' => $refs->effectiveRef($node, is_array($own) ? $own : []),
            'classes' => $classes->get($node['id']),
            'tag' => $classes->tag($node['id']),
        ];
    }
    $demo = !in_array($definition->handle(), $library->handles(), true);
    $syntheticCases[] = [
        'name' => $case['name'],
        'component' => $definition->handle(),
        'variant' => $case['variant'],
        'manifest' => $demo ? ManifestCatalog::viewOf($definition)->manifestJson() : null,
        'settings' => SettingsCanonicalizer::jsonValue($case['settings']),
        'nodes' => $nodes,
    ];
}

$tags = [];
foreach ([...array_map($library->get(...), $library->handles()), $cards, ParityManifests::tabs($registry), ParityManifests::band($registry)] as $definition) {
    foreach ($definition->variantNames() as $variant) {
        $choosable = array_values(array_filter($definition->nodeIds($variant), static fn (string $id): bool => $definition->tagChoices($variant, $id) !== []));
        $tags[] = ['component' => $definition->handle(), 'variant' => $variant, 'choosable' => $choosable];
    }
}

file_put_contents($out, json_encode(['cases' => $cases, 'synthetic' => $syntheticCases, 'tags' => $tags], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
fwrite(STDOUT, count($cases) . ' cases, ' . count($syntheticCases) . ' synthetic, ' . count($tags) . " tag variants\n");
