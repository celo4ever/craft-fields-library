<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Normalizer;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\ManifestException;

// Shared helpers of the manifest tests (tests/Manifest/**, including wave-2 Components/<Handle>Test.php).
// Every test file loads it with require_once; the 'fl_mf_' prefix keeps the global names unique.

// Structural utilities: position, inset and side offsets, vertical overflow, isolation and pointer-events. R2 kept them
// in the templates; P15 (docs/specs/P15-EVERY-VALUE.md) makes them preset values, and until its phase 3 the nav test pins
// the ones its templates still write.
const FL_MF_STRUCTURAL = '/^(?:absolute|relative|fixed|sticky|isolate|-?(?:inset(?:-[xy])?|top|left|right|bottom)-.+|overflow-y-.+|pointer-events-.+)$/';

// The 19 component handles of docs/specs/P2-CONTRACTS.md §0 (the Form module joined on 2026-10-30, Tabs on 2026-11-03).
const FL_MF_HANDLES = [
    'hero', 'hero-carousel', 'cta', 'columns', 'content', 'entries', 'feature', 'carousel', 'faqs', 'brands',
    'testimonials', 'testimonials-card', 'section', 'nav', 'footer', 'button-style', 'link-style', 'form', 'tabs', 'pricing',
    'rich-text-style', 'timeline', 'countdown', 'toc',
];

// Pre:  none
// Post: returns the plugin root directory
function fl_mf_root(): string
{
    return dirname(__DIR__, 2);
}

// Pre:  none
// Post: returns the real control registry (src/controls, default token sets), built once
function fl_mf_registry(): Registry
{
    static $registry = null;

    return $registry ??= RegistryBuilder::build(RegistryBuilder::loadSources(fl_mf_root() . '/src/controls'), TokenSets::defaults());
}

// Pre:  none
// Post: returns the library of the plugin's shipped components over the real registry, built once
function fl_mf_library(): ComponentLibrary
{
    static $library = null;

    return $library ??= new ComponentLibrary(fl_mf_registry(), ComponentLibrary::discover(fl_mf_root() . '/src/components'));
}

// Pre:  none
// Post: returns prop key => [type, source] of $component, in declaration order
function fl_mf_prop_shape(ComponentDefinition $component): array
{
    return array_map(static fn (array $prop): array => [$prop['type'], $prop['source']], $component->props());
}

// Pre:  none
// Post: returns prop key => placeholder for every prop of $component that has one, in declaration order
function fl_mf_placeholders(ComponentDefinition $component): array
{
    $placeholders = array_map(static fn (array $prop): mixed => $prop['placeholder'], $component->props());

    return array_filter($placeholders, static fn (mixed $p): bool => $p !== null);
}

// Pre:  $value is a manifest value
// Post: returns every string leaf of $value
function fl_mf_strings(mixed $value): array
{
    if (is_string($value)) {
        return [$value];
    }

    return is_array($value) ? array_merge([], ...array_map('fl_mf_strings', array_values($value))) : [];
}

// Pre:  none
// Post: returns true if $token, after at most one registry breakpoint prefix and then at most one registry state
//       prefix, carries no other variant and its rest is a structural utility (FL_MF_STRUCTURAL)
function fl_mf_is_structural(string $token): bool
{
    $registry = fl_mf_registry();
    foreach ([array_filter(array_column($registry->breakpoints(), 'prefix')), array_column($registry->states(), 'prefix')] as $prefixes) {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($token, $prefix) && strlen($token) > strlen($prefix)) {
                $token = substr($token, strlen($prefix));
                break;
            }
        }
    }

    return Registry::variants($token) === [] && preg_match(FL_MF_STRUCTURAL, $token) === 1;
}

// Pre:  $id is the image node of a slot whose field also takes a video (ImageFragment 'video')
// Post: returns the initial settings of its nodes for a video: the box, the video filling it, its pause control at the
//       bottom-right corner with the media ring (Registry::MEDIA_RING) and the control's icons (P15)
function fl_mf_video_slot(string $id): array
{
    $icon = ['size' => '4', 'svgFill' => 'current'];

    return [
        $id => ['style' => ['position' => 'relative']],
        "{$id}.video" => ['style' => ['containerDisplay' => 'block', 'size' => 'full', 'borderRadius' => 'inherit']],
        "{$id}.video.pause" => ['style' => [
            'position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center',
            'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white',
        ] + fl_mf_ring('media')],
        "{$id}.video.pauseIcon" => ['style' => $icon + ['containerDisplay' => ['inPaused' => 'none']]],
        "{$id}.video.resumeIcon" => ['style' => $icon + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]],
    ];
}

// Pre:  none
// Post: returns the initial settings of an image slot's animation nodes (ImageFragment 'animation', docs/specs/ANIMATIONS.md):
//       the capsule that fills the slot's box, its pause control (the marqueeControl fragment's, at the box's corner, with
//       the media ring) and the control's icons
function fl_mf_animation_slot(string $id): array
{
    $icon = ['position' => 'absolute', 'top' => '1/4', 'left' => '1/4', 'size' => '1/2', 'svgFill' => 'current'];

    return [
        "{$id}.animation" => ['style' => ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'justifyContent' => 'center', 'size' => 'full', 'borderRadius' => 'inherit']],
        "{$id}.animation.pause" => ['style' => [
            'position' => 'absolute', 'zIndex' => '10', 'cursor' => 'pointer',
            'bgColor' => ['base' => 'ink-surface', 'hover' => 'ink-surface-accent'], 'textColor' => 'ink-strong',
            'imageWidth' => '32px', 'imageHeight' => '32px', 'borderRadius' => 'full', 'borderWidth' => 'thin', 'borderColor' => 'ink-muted',
            'transition' => 'auto', 'transitionDuration' => 'fast', 'transitionEase' => 'brand-out', 'bottom' => '3', 'right' => '3',
        ] + fl_mf_ring('media')],
        "{$id}.animation.pauseIcon" => ['style' => $icon + ['containerDisplay' => ['inPaused' => 'none']]],
        "{$id}.animation.playIcon" => ['style' => $icon + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]],
    ];
}

// Pre:  $ring is a ring a manifest names (Registry::focusRing())
// Post: returns the initial settings of a block's own background video nodes (BackgroundVideoFragment 'bgVideo'): the
//       layer behind the content, its pause control with that focus ring and the control's icons (P15)
function fl_mf_background_video(string $ring = 'media'): array
{
    $icon = ['size' => '4', 'svgFill' => 'current'];

    return [
        'bgVideo' => ['style' => ['position' => 'absolute', 'insetAll' => '0', 'zIndex' => '-10', 'size' => 'full', 'objectFit' => 'cover', 'pointerEvents' => 'none']],
        'bgVideo.pause' => ['style' => [
            'position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center',
            'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white',
        ] + fl_mf_ring($ring)],
        'bgVideo.pauseIcon' => ['style' => $icon + ['containerDisplay' => ['inPaused' => 'none']]],
        'bgVideo.resumeIcon' => ['style' => $icon + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]],
    ];
}

// Pre:  $groups are a node's own groups: its profile's, or its manifest's controls
// Post: returns them followed by the registry's universal groups they lack, as ManifestLoader appends them (P8, P15)
function fl_mf_with_universal(array $groups): array
{
    return array_values(array_unique([...$groups, ...fl_mf_registry()->universalGroups()]));
}

// Pre:  $groups are the own groups of a node a visitor can focus (Registry::takesControlState())
// Post: returns them with the focus ring's groups after them, then the universal groups, as the manifest loader appends them
function fl_mf_focusable(array $groups): array
{
    return fl_mf_with_universal([...$groups, ...Registry::FOCUS_RING_GROUPS]);
}

// Pre:  $ring is a ring a manifest names (Registry::focusRing()); $state is the state the node's ring answers (focus,
//       or optionFocus for a form option)
// Post: returns that focus ring as a node's initial style holds it: each of its values in $state, in the registry's
//       order as ManifestLoader normalizes it
function fl_mf_ring(string $ring = 'outside', string $state = 'focus'): array
{
    return (new Normalizer(fl_mf_registry()))->normalizeStyle(array_map(static fn (string $value): array => [$state => $value], Registry::focusRing($ring)));
}

// Pre:  src/components/<component>/presets/<handle>.json exists
// Post: returns that shipped preset's settings, as the file holds them
function fl_mf_shipped_settings(string $component, string $handle): array
{
    return json_decode(file_get_contents(fl_mf_root() . "/src/components/{$component}/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR)['settings'];
}

// Pre:  none
// Post: returns the tokens of $classes sorted, for an order-free comparison
function fl_mf_token_set(string $classes): array
{
    $tokens = Compiler::splitTokens($classes);
    sort($tokens);

    return $tokens;
}

// Pre:  none
// Post: returns the errors of the ManifestException $fn throws, or [] if it throws none
function fl_mf_errors(callable $fn): array
{
    try {
        $fn();
    } catch (ManifestException $e) {
        return $e->errors();
    }

    return [];
}

// Pre:  none
// Post: returns the errors of $fn as 'path code' strings, for compact assertions
function fl_mf_error_keys(callable $fn): array
{
    return array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", fl_mf_errors($fn));
}

// Pre:  none
// Post: returns a small registry for engine tests: sections typography/color/spacing/visibility/heading/
//       default, breakpoints base/md, state hover, groups textSize (responsive), textColor (hover,
//       appearance), bgColor (appearance), paddingX (responsive), gap, objectFit, buttonVariant
//       (appearance), alignSelf, zIndex, and profiles tag:div/section/h1/h2/p/span/img/a/ul,
//       button, link
function fl_mf_mini_registry(): Registry
{
    static $registry = null;
    $group = static fn (string $label, string $section, string $widget, array $values, array $extra = []): array
        => ['label' => $label, 'section' => $section, 'widget' => $widget, 'values' => $values] + $extra;
    $pair = static fn (string $prefix, array $keys): array => array_map(static fn (string $k): array => ['value' => $k, 'class' => "{$prefix}-{$k}"], $keys);

    return $registry ??= RegistryBuilder::build([
        'groups' => [
            'textSize' => $group('Text size', 'typography', 'textSizeList', $pair('text', ['sm', 'lg', 'xl']), ['responsive' => true]),
            'textColor' => $group('Text color', 'color', 'colorDots', $pair('text', ['white', 'black']), ['states' => ['hover'], 'appearance' => true]),
            'bgColor' => $group('Background', 'color', 'colorDots', $pair('bg', ['white', 'black']), ['appearance' => true]),
            'paddingX' => $group('Padding X', 'spacing', 'segmented', $pair('px', ['2', '4']), ['responsive' => true]),
            'gap' => $group('Gap', 'spacing', 'segmented', $pair('gap', ['2', '4'])),
            'objectFit' => $group('Object fit', 'default', 'pills', $pair('object', ['cover', 'contain'])),
            'buttonVariant' => $group('Variant', 'default', 'pills', [['value' => 'primary', 'class' => 'bg-black text-white'], ['value' => 'ghost', 'class' => 'bg-transparent']], ['appearance' => true]),
            'alignSelf' => $group('Align self', 'default', 'pills', $pair('self', ['start', 'end'])),
            'zIndex' => $group('Z index', 'default', 'pills', $pair('z', ['10', '20'])),
        ],
        'sections' => array_map(static fn (string $id): array => ['id' => $id, 'label' => ucfirst($id), 'icon' => ''], ['typography', 'color', 'spacing', 'visibility', 'heading', 'default']),
        'breakpoints' => [['key' => 'base', 'prefix' => '', 'label' => 'Mobile'], ['key' => 'md', 'prefix' => 'md:', 'label' => 'Tablet']],
        'states' => [['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover']],
        'profiles' => [
            'tag:div' => ['gap', 'paddingX', 'bgColor', 'alignSelf'],
            'tag:section' => ['gap', 'paddingX', 'bgColor'],
            'tag:h1' => ['textSize', 'textColor'],
            'tag:h2' => ['textSize', 'textColor'],
            'tag:p' => ['textSize', 'textColor', 'paddingX'],
            'tag:span' => ['textSize', 'textColor'],
            'tag:img' => ['objectFit', 'alignSelf'],
            'tag:a' => ['textColor'],
            'tag:ul' => ['gap'],
            'button' => ['buttonVariant', 'textColor', 'paddingX'],
            'link' => ['textColor', 'textSize'],
        ],
        'system' => ['bgImage' => 'bg-[image:var(--fl-bg)]', 'bgHoverImage' => 'hover:bg-[image:var(--fl-bg-hover)]', 'componentGroup' => 'group/fl', 'itemGroup' => 'group/item', 'styleGroup' => 'group/style', 'fieldGroup' => 'group/field', 'sizeContainer' => '@container'],
    ], []);
}

// Pre:  none
// Post: returns a minimal valid manifest (handle 'demo', one variant 'default' with a div 'root' holding a
//       p 'text'), with $overrides replacing top-level keys
function fl_mf_manifest(array $overrides = []): array
{
    return array_replace([
        'handle' => 'demo',
        'name' => 'Demo',
        'category' => 'modules',
        'settingsVersion' => 1,
        'variants' => [
            'default' => ['label' => 'Demo', 'nodes' => [
                ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
                    ['id' => 'text', 'label' => 'Text', 'tag' => 'p'],
                ]],
            ]],
        ],
    ], $overrides);
}

// Pre:  $nodes is a node list
// Post: returns fl_mf_manifest() whose 'default' variant holds $nodes, with $overrides replacing top-level keys
function fl_mf_with_nodes(array $nodes, array $overrides = []): array
{
    return fl_mf_manifest(['variants' => ['default' => ['label' => 'Demo', 'nodes' => $nodes]]] + $overrides);
}

// Pre:  none
// Post: returns a fresh empty directory under the system temp dir, named $name (a component handle);
//       its parent is removed with everything in it when the test process ends
function fl_mf_tmp_dir(string $name): string
{
    $root = sys_get_temp_dir() . '/fl-manifest-' . bin2hex(random_bytes(6));
    mkdir("{$root}/{$name}", 0777, true);
    register_shutdown_function('fl_mf_remove_tree', $root);

    return "{$root}/{$name}";
}

// Pre:  $path is a directory created by fl_mf_tmp_dir() or a file inside one
// Post: $path no longer exists
function fl_mf_remove_tree(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            fl_mf_remove_tree("{$path}/{$entry}");
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}
