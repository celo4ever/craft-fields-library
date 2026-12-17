<?php
// What bin/upgrade-replay holds the upgrade commands to, read in the site's container after they ran, one tab-separated
// line each:
// - `ring <side> <tokens>`: the media ring's class tokens, as this checkout's Compiler writes Registry::MEDIA_RING;
// - `values <side> <group>=<value>…`: the same ring as the commands print its looks;
// - `media <component> <variant> <node>`: each control over media the site's components declare, a node whose
//   manifest names a media ring (Registry::MEDIA_RING_NAMES), and each video's pause and play, a video being a node
//   the editor puts in the loop state, as it does in a package built before its controls declared the ring;
// - `preset <uid> <component> <variant> <handle>`: each stored preset;
// - `unringed <uid> <node>`: each of a preset's controls over media with no focus outline or box shadow look.
// The ring comes from the registry itself, so no preset's or page's value stands in for it. It boots the site's Craft
// through the site's bootstrap, which loads this checkout (bin/upgrade-replay refuses a site that does not), and
// writes nothing.
//
// Usage: php upgrade-replay-media-ring.php

use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;

$site = dirname(__DIR__, 3);
require $site . '/bootstrap.php';
require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

$registry = Registry::fromArray(json_decode((string) file_get_contents(dirname(__DIR__) . '/schemas/controls.json'), true, flags: JSON_THROW_ON_ERROR));
$compiler = new Compiler($registry);
foreach (Registry::MEDIA_RING as $side => $ring) {
    echo "ring\t", $side, "\t", $compiler->compileNode(['style' => array_map(static fn (string $value): array => ['focus' => $value], $ring)]), "\n";
    echo "values\t", $side, "\t", implode(' ', array_map(static fn (string $group, string $value): string => "{$group}={$value}", array_keys($ring), $ring)), "\n";
}

$manager = BaseFields::presetsService()->getManager();
$catalog = $manager->catalog();
$media = [];
foreach ($catalog->handles() as $component) {
    $definition = $catalog->component($component)?->definition();
    if ($definition === null) {
        continue;
    }
    foreach ($definition->variantNames() as $variant) {
        foreach ($definition->nodes($variant) as $node) {
            if (isset(Registry::MEDIA_RING_NAMES[$node['initial']['focusRing'] ?? ''])) {
                $media[$component][$variant][$node['id']] = true;
            }
        }
        foreach ($definition->editor()['states']['loop'] ?? [] as $video) {
            foreach (['pause', 'play'] as $control) {
                if ($definition->node($variant, "{$video}.{$control}") !== null) {
                    $media[$component][$variant]["{$video}.{$control}"] = true;
                }
            }
        }
    }
}
foreach ($media as $component => $variants) {
    foreach ($variants as $variant => $nodes) {
        foreach (array_keys($nodes) as $node) {
            echo "media\t{$component}\t{$variant}\t{$node}\n";
        }
    }
}

foreach ($manager->all() as $preset) {
    echo "preset\t{$preset->uid}\t{$preset->component}\t{$preset->variant}\t{$preset->handle}\n";
    foreach (array_keys($media[$preset->component][$preset->variant] ?? []) as $node) {
        $style = $preset->settings['nodes'][$node]['style'] ?? [];
        $ringed = false;
        foreach ([...Registry::FOCUS_RING_GROUPS, 'boxShadow'] as $group) {
            $values = $style[$group] ?? [];
            foreach (array_keys(is_array($values) ? $values : ['base' => $values]) as $key) {
                $ringed = $ringed || $registry->stateOf((string) $key) === 'focus';
            }
        }
        if (!$ringed) {
            echo "unringed\t{$preset->uid}\t{$node}\n";
        }
    }
}
