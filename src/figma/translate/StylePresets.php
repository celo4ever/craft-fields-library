<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Naming;

/**
 * The presets of a component's style variants (I4i, docs/figma/CONTRACTS.md §4 Presets): a Figma property that
 * names neither the versions nor a state (Theme = Light | Dark) gives one preset per option of one
 * component. Each style combination is interpreted and translated like the default one; this keeps its
 * translation of the default's tree, whose node ids it shares when its layers are the same. Pure.
 *
 * @internal
 */
final class StylePresets
{
    // Pre:  $default is the default structure (figma-structure@1) and $defaultStyles its translation; $variant
    //       a style variant {handle, name, properties} of Interpreter::styleVariants(); $structure and $styles
    //       are that variant's structure and its translation
    // Post: returns {preset {name, properties, versions, nodes}, issues}: the variant's styles of every node of
    //       the default translation, the parts Translate adds included (an icon's drawings, a video's nodes, a
    //       background image), in its order; a node it lacks hidden at every breakpoint ('preset.missing', with an
    //       info for a node of the tree; a part it draws none of is hidden quietly); a
    //       node only the variant has is reported, since a preset styles the component's nodes and adds none;
    //       the variant's issues the default translation does not have, named after it (their message, and the
    //       instruction a contract issue's data holds for prepare.md), and the error translate.preset.handle when the
    //       variant's handle is longer than a preset handle may be (Naming::HANDLE_MAX)
    public static function preset(array $default, array $defaultStyles, array $variant, array $structure, array $styles): array
    {
        $issues = new Issues();
        if (strlen($variant['handle']) > Naming::HANDLE_MAX) {
            $issues->add('translate.preset.handle', Issues::ERROR, null, "The preset of the style variant “{$variant['name']}” would be the handle “{$variant['handle']}”, " . strlen($variant['handle']) . ' characters, more than the ' . Naming::HANDLE_MAX . ' a preset handle takes: give its options shorter names in Figma.', ['preset' => $variant['handle']]);
        }
        $nodes = [];
        $tree = array_column($default['nodes'], null, 'id');
        foreach (array_keys($defaultStyles['nodes']) as $key) {
            // A node id of digits only is an integer key once in an array.
            $id = (string) $key;
            if (isset($styles['nodes'][$id])) {
                $nodes[$id] = $styles['nodes'][$id];
                continue;
            }
            $nodes[$id] = ['profile' => null, 'style' => ['visibility' => 'hidden'], 'ref' => null, 'controls' => [], 'decisions' => [
                ['breakpoint' => null, 'group' => 'visibility', 'value' => 'hidden', 'rule' => 'preset.missing', 'figma' => null, 'measure' => null, 'delta' => null],
            ]];
            if (isset($tree[$id])) {
                $issues->add('translate.preset.missing', Issues::INFO, $id, "“{$tree[$id]['label']}” is not in {$variant['name']}: the {$variant['name']} preset hides it.", ['preset' => $variant['handle']]);
            }
        }
        $known = array_flip(array_column($default['nodes'], 'id'));
        foreach ($structure['nodes'] as $node) {
            if (!isset($known[$node['id']])) {
                $issues->add('translate.preset.extra', Issues::WARNING, null, "“{$node['label']}” is only in {$variant['name']}: a preset cannot add a node to the component, so it is left out.", ['preset' => $variant['handle'], 'figmaId' => $node['figmaId']]);
            }
        }
        $seen = array_flip(array_map(static fn (array $i): string => "{$i['code']}\0{$i['node']}\0{$i['message']}", $defaultStyles['issues']));
        foreach ($styles['issues'] as $issue) {
            if (!isset($seen["{$issue['code']}\0{$issue['node']}\0{$issue['message']}"])) {
                $data = $issue['data'];
                // A contract issue's instruction (prepare.md's) names the variant it is in, as its message does.
                if (is_string($data['fix'] ?? null)) {
                    $data['fix'] = "In the “{$variant['name']}” variant: " . mb_strtolower(mb_substr($data['fix'], 0, 1)) . mb_substr($data['fix'], 1);
                }
                $issues->add($issue['code'], $issue['severity'], $issue['node'], "{$variant['name']}: {$issue['message']}", $data + ['preset' => $variant['handle']]);
            }
        }

        $defaultRefs = self::imageRefs($default);
        $variantImages = [];
        foreach (self::imageRefs($structure) as $id => $ref) {
            if ($ref !== ($defaultRefs[$id] ?? null)) {
                $variantImages[$id] = $ref;
            }
        }

        $preset = ['name' => $variant['name'], 'properties' => $variant['properties'], 'versions' => $structure['versions'], 'nodes' => $nodes];
        if ($variantImages !== []) {
            $preset['images'] = $variantImages;
        }

        return [
            'preset' => $preset,
            'issues' => $issues->all(),
        ];
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns node id => imageRef of the first image fill in the widest version, for every image node and
    //       every container with background media
    private static function imageRefs(array $structure): array
    {
        $refs = [];
        foreach ($structure['nodes'] as $node) {
            if ($node['role'] !== 'image' && Modeler::backgroundOf($node) === null) {
                continue;
            }
            $paint = [];
            foreach (Versions::BREAKPOINT_ORDER as $bp) {
                $paint = $node['paint'][$bp] ?? $paint;
            }
            foreach ($paint['fills'] ?? [] as $fill) {
                if (($fill['type'] ?? null) === 'image' && is_string($fill['imageRef'] ?? null)) {
                    $refs[(string) $node['id']] = $fill['imageRef'];
                    break;
                }
            }
        }

        return $refs;
    }
}
