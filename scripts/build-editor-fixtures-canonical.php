<?php
// Generates resources/editor/tests/core/fixtures/canonical-presets.json, the settings form as PHP SettingsValidator
// decides it (the editor's canonicalize() and changeProblem() must agree):
// - form: SettingsForm's lists (sections, node fields, background slots), which the editor's constants copy;
// - cases: for every shipped preset, the input settings (as shipped and perturbed) and the canonical settings;
// - synthetic: settings no shipped preset holds, one case per rule of the form after P8 (the component hover,
//   the item hover, stateRefs, the container size, the tag, the active looks), with their canonical settings;
// - refusals: settings the validator refuses, each with its one error, the rules the editor must refuse too.
// A synthetic case or refusal names a shipped component, or carries the manifest (GET api/components/<c>) of a
// demo one (tests/Editor/Support/ParityManifests).
// Usage: php scripts/build-editor-fixtures-canonical.php <plugin root> <out file>

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\SettingsForm;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\presets\ManifestCatalog;
use celo4ever\fieldslibrary\presets\SettingsCanonicalizer;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\tests\Editor\Support\ParityManifests;

$root = rtrim($argv[1], '/');
$out = $argv[2];
require $root . '/vendor/autoload.php';

$controls = json_decode(file_get_contents($root . '/schemas/controls.json'), true);
unset($controls['display']);
$registry = Registry::fromArray($controls);
$library = new ComponentLibrary($registry, ComponentLibrary::discover($root . '/src/components'));

function reverseMaps(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }
    if ($value !== [] && array_is_list($value)) {
        return array_map('reverseMaps', $value);
    }
    $result = [];
    foreach (array_reverse($value, true) as $k => $v) {
        $result[$k] = reverseMaps($v);
    }

    return $result;
}

function noisy(array $settings, array $nodeIds): array
{
    $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
    foreach ($nodes as $id => $node) {
        if (!is_array($node)) {
            continue;
        }
        if (isset($node['extra'])) {
            $node['extra'] = "\t " . str_replace(' ', "  \n", $node['extra']) . ' ';
        } else {
            $node['extra'] = '';
        }
        if (!array_key_exists('ref', $node)) {
            $node['ref'] = null;
        }
        if (isset($node['style']) && is_array($node['style'])) {
            foreach ($node['style'] as $group => $value) {
                if (is_string($value)) {
                    $node['style'][$group] = ['base' => $value];
                    break;
                }
            }
        }
        $nodes[$id] = $node;
    }
    foreach ($nodeIds as $id) {
        if (!array_key_exists($id, $nodes)) {
            $nodes[$id] = ['extra' => ' ', 'ref' => '', 'bg' => ['image' => null, 'hover' => '']];
            break;
        }
    }
    $settings['nodes'] = $nodes;
    unset($settings['options']);
    $toggles = is_array($settings['toggles'] ?? null) ? $settings['toggles'] : [];
    array_pop($toggles);
    $settings['toggles'] = $toggles;

    return $settings;
}

$cases = [];
$uids = [];
foreach (ShippedPresets::load($root . '/src/components') as $entry) {
    if ($entry['errors'] !== []) {
        fwrite(STDERR, "skip {$entry['file']}\n");
        continue;
    }
    $uids["{$entry['component']}/{$entry['handle']}"] = $entry['uid'];
    $definition = $library->get($entry['component']);
    $variant = $entry['variant'];
    $settings = $entry['settings'];
    $inputs = [
        'shipped' => $settings,
        'reversed' => reverseMaps($settings),
        'noisy' => noisy($settings, $definition->nodeIds($variant)),
    ];
    foreach ($inputs as $kind => $input) {
        $expected = SettingsValidator::canonicalize($definition, $variant, $input, $registry);
        $cases[] = [
            'name' => "{$entry['file']} ({$kind})",
            'component' => $entry['component'],
            'variant' => $variant,
            'input' => SettingsCanonicalizer::jsonValue($input),
            'expected' => SettingsCanonicalizer::jsonValue($expected),
        ];
    }
}

// Two button styles: the one a node takes, and the one its container's hover turns it to (P10).
$base = $uids['button-style/primary'];
$hovered = $uids['button-style/secondary'];
$image = '11111111-1111-4111-8111-111111111111';
$cards = ParityManifests::cards($registry);
$tabs = ParityManifests::tabs($registry);
$band = ParityManifests::band($registry);
$shipped = static fn (string $handle): ComponentDefinition => $library->get($handle);

// Each input is written out of canonical order, with the empty values the form drops.
$synthetic = [
    ['name' => 'component hover (P9): style values, an Advanced class and a stateRefs preset, keys in canonical order', 'definition' => $shipped('cta'), 'input' => ['nodes' => [
        'button' => ['stateRefs' => ['md:groupHover' => $hovered, 'groupHover' => $hovered], 'ref' => $base],
        'heading.title' => ['extra' => "  group-hover/fl:underline \n", 'style' => ['textColor' => ['md:groupHover' => 'white', 'groupHover' => 'neutral-50', 'hover' => 'black', 'base' => 'neutral-800']]],
    ]]],
    ['name' => 'item hover (P10): a style value inside the item, keys in canonical order', 'definition' => $cards, 'input' => ['nodes' => [
        'title' => ['style' => ['textColor' => ['lg:itemHover' => 'white', 'itemHover' => 'neutral-50', 'base' => 'neutral-800'], 'opacity' => ['itemHover' => '80']]],
    ]]],
    ['name' => 'stateRefs (P10): container state keys in canonical order, empty ones dropped', 'definition' => $cards, 'input' => ['nodes' => [
        'button' => ['stateRefs' => ['lg:itemHover' => $hovered, 'md:itemHover' => null, 'groupHover' => $hovered, 'itemHover' => ''], 'ref' => $base],
    ]]],
    ['name' => 'every node field (P2 §2): style, extra, ref, stateRefs, bg and tag in that order', 'definition' => $cards, 'input' => ['nodes' => [
        'badge' => ['tag' => 'h4', 'bg' => ['hover' => null, 'image' => $image], 'stateRefs' => ['itemHover' => $hovered], 'ref' => $base, 'extra' => 'tracking-wide', 'style' => ['paddingX' => 'md']],
    ]]],
    ['name' => 'tag (P12): a chosen tag kept, the manifest\'s and an empty one dropped', 'definition' => $shipped('hero'), 'input' => ['nodes' => [
        'heading.subtitle' => ['tag' => 'h3'],
        'heading.title' => ['tag' => 'h1', 'extra' => 'italic'],
        'heading.description' => ['tag' => ''],
    ]]],
    ['name' => 'container size (J4b): a fluid size in its canonical form', 'definition' => $shipped('cta'), 'input' => ['nodes' => [
        'heading.title' => ['style' => ['textScale' => ['md' => '022.080cqw', 'base' => '5cqw']]],
    ]]],
    ['name' => 'active looks (J6): the tab states of a tabs component, keys in canonical order', 'definition' => $tabs, 'input' => ['nodes' => [
        'tab' => ['style' => ['textColor' => ['activeTab' => 'white', 'active' => 'black', 'base' => 'neutral-800']]],
    ]]],
    ['name' => 'another item hovered: an item\'s look while another item of its list is pointed at', 'definition' => $cards, 'input' => ['nodes' => [
        'card' => ['style' => ['opacity' => ['siblingHover' => '60', 'base' => '100']]],
    ]]],
    ['name' => 'the look inside a scrolled header: a value of a node inside the nav the runtime marks scrolled', 'definition' => $shipped('nav'), 'input' => ['nodes' => [
        'link' => ['style' => ['opacity' => ['lg:inScrolled' => '90', 'inScrolled' => '80', 'base' => '100']]],
    ]]],
];

$refusals = [
    ['name' => 'the component hover in a section (P9)', 'definition' => $shipped('section'), 'input' => ['nodes' => ['heading.title' => ['style' => ['textColor' => ['groupHover' => 'white']]]]]],
    ['name' => 'the component hover in a style preset (P9)', 'definition' => $shipped('button-style'), 'input' => ['nodes' => ['button' => ['style' => ['textColor' => ['groupHover' => 'white']]]]]],
    ['name' => 'a component hover stateRefs preset in a section (P9)', 'definition' => $band, 'input' => ['nodes' => ['button' => ['ref' => $base, 'stateRefs' => ['groupHover' => $hovered]]]]],
    ['name' => 'the item hover on a node inside no item (P10)', 'definition' => $shipped('cta'), 'input' => ['nodes' => ['heading.title' => ['style' => ['textColor' => ['md:itemHover' => 'white']]]]]],
    ['name' => 'an item hover stateRefs preset on a node inside no item (P10)', 'definition' => $shipped('cta'), 'input' => ['nodes' => ['button' => ['ref' => $base, 'stateRefs' => ['itemHover' => $hovered]]]]],
    ['name' => 'a stateRefs preset on a node that takes no style preset (P10)', 'definition' => $cards, 'input' => ['nodes' => ['title' => ['stateRefs' => ['itemHover' => $hovered]]]]],
    ['name' => 'a stateRefs key of the element hover (P10)', 'definition' => $cards, 'input' => ['nodes' => ['button' => ['ref' => $base, 'stateRefs' => ['hover' => $hovered]]]]],
    ['name' => 'a stateRefs key of an active look (P10, J6)', 'definition' => $cards, 'input' => ['nodes' => ['button' => ['ref' => $base, 'stateRefs' => ['active' => $hovered]]]]],
    ['name' => 'a tag on a node whose tag is fixed (P12)', 'definition' => $shipped('hero'), 'input' => ['nodes' => ['heading.description' => ['tag' => 'h3']]]],
    ['name' => 'a tag outside the choices (P12)', 'definition' => $shipped('hero'), 'input' => ['nodes' => ['heading.title' => ['tag' => 'span']]]],
    ['name' => 'an active look outside a tabs component (J6)', 'definition' => $shipped('cta'), 'input' => ['nodes' => ['heading.title' => ['style' => ['textColor' => ['activeTab' => 'white']]]]]],
    ['name' => 'the look while another item is hovered on a node that is no item', 'definition' => $cards, 'input' => ['nodes' => ['title' => ['style' => ['opacity' => ['siblingHover' => '60']]]]]],
    ['name' => 'the look inside a scrolled header outside one', 'definition' => $shipped('cta'), 'input' => ['nodes' => ['heading.title' => ['style' => ['textColor' => ['inScrolled' => 'white']]]]]],
];
// Pre:  $definition is a shipped component or a demo one
// Post: returns the case fields naming it: component, variant (its first), and its manifest when it is a demo
$about = static function (ComponentDefinition $definition) use ($library): array {
    $demo = !in_array($definition->handle(), $library->handles(), true);

    return [
        'component' => $definition->handle(),
        'variant' => $definition->variantNames()[0],
        'manifest' => $demo ? ManifestCatalog::viewOf($definition)->manifestJson() : null,
    ];
};

$syntheticCases = [];
foreach ($synthetic as $case) {
    $meta = $about($case['definition']);
    $expected = SettingsValidator::canonicalize($case['definition'], $meta['variant'], $case['input'], $registry);
    $syntheticCases[] = ['name' => $case['name'], ...$meta, 'input' => SettingsCanonicalizer::jsonValue($case['input']), 'expected' => SettingsCanonicalizer::jsonValue($expected)];
}

$refusalCases = [];
foreach ($refusals as $case) {
    $meta = $about($case['definition']);
    $errors = SettingsValidator::validate($case['definition'], $meta['variant'], $case['input'], $registry)->errors();
    if (count($errors) !== 1) {
        fwrite(STDERR, "The refusal '{$case['name']}' has " . count($errors) . " errors, not one.\n");
        exit(1);
    }
    $refusalCases[] = ['name' => $case['name'], ...$meta, 'input' => SettingsCanonicalizer::jsonValue($case['input']), 'error' => $errors[0]];
}

$form = ['sections' => SettingsForm::SECTIONS, 'nodeKeys' => SettingsForm::NODE_KEYS, 'bgSlots' => SettingsForm::BG_SLOTS];
file_put_contents($out, json_encode(['form' => $form, 'cases' => $cases, 'synthetic' => $syntheticCases, 'refusals' => $refusalCases], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
fwrite(STDOUT, count($cases) . ' cases, ' . count($syntheticCases) . ' synthetic, ' . count($refusalCases) . " refusals\n");
