<?php

namespace celo4ever\fieldslibrary\figma\build;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\Focusable;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\packages\SampleAssets;

/**
 * Build's pure half (docs/figma/CONTRACTS.md §6): the structure, styles and content documents → the files
 * of the component package, fields-library/components/<handle>/ in the site (docs/internal/figma/PLAN.md D4):
 * - component.php, the manifest: craft binding, props (sources: the kit instances' handles), the node tree;
 * - templates/default.twig: the structure as markup, every node through fl.attrs and guarded by c.visible;
 * - presets/default.json, the styles as the default preset;
 * - content-model.json, the entry type, its PresetField, the kit instances and each list's Matrix field and
 *   item entry type, applied by PackageInstaller;
 * - figma.lock.json, where the package came from and which Figma layer each node (and list item) is.
 * A list's template node renders once per item: a loop over its 'blocks' prop, its content read from `item`.
 * The same input gives the same bytes, so a rebuild with no design change writes nothing new.
 *
 * @internal
 */
final class PackageBuilder
{
    public const LOCK_SCHEMA = 'figma-lock@1';

    public const VARIANT = 'default';

    public const PRESET = 'default';

    // A nav (isNav()): how far the page scrolls before it takes its Scrolled look and, scrolling down, its Hidden on
    // scroll look, as the library's nav offers them (its scrolledAfter and hideAfter); the runtime reads them from the
    // root's hooks (resources/runtime/HOOKS.md §1.1).
    private const SCROLL_OPTIONS = [
        'scrolledAfter' => [
            'label' => 'Scrolled after',
            'values' => [['value' => '0', 'label' => '0 px'], ['value' => '20', 'label' => '20 px'], ['value' => '50', 'label' => '50 px'], ['value' => '100', 'label' => '100 px'], ['value' => '200', 'label' => '200 px']],
            'default' => '20',
            'section' => 'interactions',
        ],
        'hideAfter' => [
            'label' => 'Hide on scroll after',
            'values' => [['value' => '80', 'label' => '80 px'], ['value' => '160', 'label' => '160 px'], ['value' => '320', 'label' => '320 px'], ['value' => '640', 'label' => '640 px']],
            'default' => '80',
            'section' => 'interactions',
        ],
    ];

    // The import's corrections (docs/figma/CONTRACTS.md §7): they live in the package beside what Build writes,
    // and only a person writes them.
    public const OVERRIDES = 'overrides.json';

    // The editor's preview repeat shows up to this many items of a list, or the design's own count when it has more:
    // enough to see a list wrap or scroll, few enough to keep a preview light.
    private const REPEAT_MAX = 8;

    // The list look of a rich text with list lines (J8): Tailwind's preflight drops the markers and the indent
    // of ul and ol, while Figma draws a list line with its marker and its text 1.5em in (Ilumnia's 08: 30 px at
    // 20 px, 27 px at 18 px). Both kinds get it, since the rich text field can hold either.

    private const HEADINGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    // A look that swaps an icon's drawing (Icons::of()) => the prefix of its state (src/controls/states.php): the
    // component's hover, the item's hover, inside the active tab.
    // The looks a drawing may swap under, in the order Translator::drawings() takes the first that has one.
    private const LOOK_ICONS = ['hover', 'itemHover', 'active'];

    // Pre:  the three documents are the figma-structure@1, figma-styles@1 and figma-content@1 of one import;
    //       $snapshotHash is Artifact::hash() of its snapshot; $samples is image node id => {ext, bytes}, its
    //       sample images (SampleImages::of()); $icons is icon node id => its inline SVG (Icons::of())
    // Post: returns relative path => file contents for the package; each sample image is
    //       samples/<node>.<ext>, and every preset's sample <node> is its asset's uid (PackageInstaller
    //       creates the asset); each icon is drawn inline in the template (C15). Throws \InvalidArgumentException
    //       for an icon node without its SVG, which would draw nothing. $earlier are the names each preset of the package
    //       had before (preset handle => names, Rebuild::earlierNames()): the lock keeps those its preset no longer has
    //       as names {<preset>: [names]}, so the preset install renames a stored preset that still has one
    //       (presets\ImportRenames); a lock with none has no names. $before is the lock of the build before (Rebuild::
    //       earlierLock()), or null: the lock keeps its parts and which build each node or part came in, and the
    //       manifest's settingsVersion is its version (NodeHistory), so the preset install gives a stored preset the
    //       nodes and parts that came after its last save (presets\ImportNewParts)
    public static function build(array $structure, array $styles, array $content, string $snapshotHash, array $samples = [], array $icons = [], array $earlier = [], ?array $before = null): array
    {
        $handle = $structure['handle'];
        foreach ($structure['nodes'] as $k => $node) {
            if ($node['role'] !== 'icon') {
                continue;
            }
            if (!isset($icons[$node['id']])) {
                throw new \InvalidArgumentException("The icon “{$node['label']}” has no SVG it may draw: pull the component again, so Extract keeps its icon component's drawing, which holds shapes only (C15).");
            }
            $structure['nodes'][$k]['svg'] = $icons[$node['id']];
            if (isset($icons["{$node['id']}@open"])) {
                $structure['nodes'][$k]['openSvg'] = $icons["{$node['id']}@open"];
            }
            foreach (array_keys($node['icons'] ?? []) as $bp) {
                if (isset($icons["{$node['id']}@{$bp}"])) {
                    $structure['nodes'][$k]['svgs'][$bp] = $icons["{$node['id']}@{$bp}"];
                }
            }
            foreach (self::LOOK_ICONS as $look) {
                if (isset($icons["{$node['id']}@{$look}"]) && !isset($structure['nodes'][$k]['lookSvg'])) {
                    $structure['nodes'][$k]['lookSvg'] = $icons["{$node['id']}@{$look}"];
                }
            }
        }

        $parts = NodeHistory::parts($structure, $styles);
        $history = NodeHistory::next($before, [...array_column($structure['nodes'], 'id'), ...$parts]);
        $lock = [
            'schema' => self::LOCK_SCHEMA,
            'handle' => $handle,
            'source' => $structure['source'],
            'snapshot' => $snapshotHash,
            'nodes' => array_column(array_map(static fn (array $n): array => ['id' => $n['id'], 'figma' => $n['figmaId']], $structure['nodes']), 'figma', 'id'),
            'parts' => $parts,
        ] + NodeHistory::lock($history);
        foreach ($structure['nodes'] as $node) {
            if (is_array($node['list'] ?? null)) {
                $lock['lists'][$node['list']['id']] = array_column($node['list']['items'], 'figmaId');
            }
        }
        $variantKeys = [];
        foreach ($styles['presets'] ?? [] as $preset => $spec) {
            foreach (array_keys($spec['images'] ?? []) as $nodeId) {
                $variantKeys["{$nodeId}--{$preset}"] = true;
            }
        }
        $sampleFiles = [];
        $defaultSampleUids = [];
        foreach ($samples as $node => $sample) {
            $sampleFiles["samples/{$node}.{$sample['ext']}"] = $sample['bytes'];
            if (!isset($variantKeys[(string) $node])) {
                $defaultSampleUids[$node] = SampleAssets::uid($handle, (string) $node);
            }
        }
        $presets = [];
        $sortOrder = 2;
        $current = [self::PRESET => $structure['style']['name'] ?? 'Default'];
        foreach ($styles['presets'] ?? [] as $preset => $spec) {
            $lock['presets'][$preset] = $spec['versions'];
            $current[$preset] = $spec['name'];
            $presetSampleUids = $defaultSampleUids;
            foreach (array_keys($spec['images'] ?? []) as $nodeId) {
                $variantKey = "{$nodeId}--{$preset}";
                if (isset($samples[$variantKey])) {
                    $presetSampleUids[$nodeId] = SampleAssets::uid($handle, $variantKey);
                }
            }
            $presets["presets/{$preset}.json"] = self::preset($structure['handle'], $preset, $spec['name'], $spec['nodes'], $sortOrder++, false, $presetSampleUids, self::optionDefaults($structure));
        }
        foreach ($current as $preset => $name) {
            $names = array_values(array_unique(array_diff(array_map('strval', (array) ($earlier[$preset] ?? [])), [$name])));
            if ($names !== []) {
                $lock['names'][$preset] = $names;
            }
        }

        return [
            'component.php' => self::manifest($structure, $styles, $content, $samples, $history['version']),
            'templates/' . self::VARIANT . '.twig' => self::template($structure, $content, $styles),
            'presets/' . self::PRESET . '.json' => self::preset($structure['handle'], self::PRESET, $current[self::PRESET], $styles['nodes'], 1, true, $defaultSampleUids, self::optionDefaults($structure)),
            ...$presets,
            ...$sampleFiles,
            'content-model.json' => Artifact::encode(self::contentModel($content)),
            'figma.lock.json' => Artifact::encode($lock),
        ];
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns the menu's panel on phones (C16), or null without a menu
    private static function menuPanel(array $structure): ?array
    {
        foreach ($structure['nodes'] as $node) {
            if (($node['menu']['panel'] ?? false) === true) {
                return $node;
            }
        }

        return null;
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns the manifest's editor.previewStates: for a menu on phones (C16), 'menuOpen' revealing its panel
    private static function menuStates(array $structure): array
    {
        $panel = self::menuPanel($structure);

        return $panel === null ? [] : [['key' => 'menuOpen', 'label' => 'Menu open', 'reveals' => [$panel['id']]]];
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns the manifest's editor.states: a menu's panel takes its Closed and Appearing looks (the runtime marks
    //       it open, resources/runtime/HOOKS.md §1.3), and a nav's root (isNav()) its Scrolled and Hidden on scroll looks
    //       (§1.1), as the library nav's; none without them
    private static function runtimeStates(array $structure, array $styles = []): array
    {
        $panel = self::menuPanel($structure);
        $states = $panel === null ? [] : ['closed' => [$panel['id']], 'starting' => [$panel['id']]];
        // Every node a style value styles under a state the runtime marks (a fading tab panel's Appearing look, a
        // menu toggle's drawings while it is expanded, P15).
        foreach ($styles['nodes'] ?? [] as $id => $node) {
            foreach ($node['style'] ?? [] as $value) {
                foreach (is_array($value) ? array_keys($value) : [] as $key) {
                    $state = (string) preg_replace('/^.*:/', '', (string) $key);
                    if (in_array($state, Registry::RUNTIME_STATES, true) && !in_array((string) $id, $states[$state] ?? [], true)) {
                        $states[$state][] = (string) $id;
                    }
                }
            }
        }

        if (self::isNav($structure)) {
            foreach (['scrolled', 'scrollHidden'] as $state) {
                if (!in_array($structure['root'], $states[$state] ?? [], true)) {
                    $states[$state][] = $structure['root'];
                }
            }
        }
        foreach ($structure['nodes'] as $node) {
            if (is_string($node['languageSwitcher']['link'] ?? null)) {
                $linkId = $node['languageSwitcher']['link'];
                if (!in_array($linkId, $states['current'] ?? [], true)) {
                    $states['current'][] = $linkId;
                }
            }
        }

        return $states;
    }

    // Pre:  $documents are the plan's figma-structure@1, figma-styles@1 and figma-content@1 documents
    // Post: returns their errors, in order: a plan with one is not built (docs/figma/CONTRACTS.md §6), since a
    //       module that could not do its job, or a contract the design misses, would ship as a broken package
    public static function errors(array ...$documents): array
    {
        return array_values(array_filter(array_merge(...array_column($documents, 'issues')), static fn (array $issue): bool => $issue['severity'] === Issues::ERROR));
    }

    // Pre:  $files is build()'s path => contents; $existing lists the paths, relative to the package directory,
    //       of the files it holds
    // Post: returns, sorted, the paths of $existing that $files lacks, but OVERRIDES at the package's root.
    //       Build owns the package directory: the plugin installs whatever it finds there (every presets/*.json,
    //       every samples/* file), so a file a rebuild no longer writes, a dropped style variant's preset or a
    //       sample whose type changed, would keep installing
    public static function stale(array $files, array $existing): array
    {
        $stale = array_values(array_filter($existing, static fn (string $path): bool => $path !== self::OVERRIDES && !array_key_exists($path, $files)));
        sort($stale);

        return $stale;
    }

    // Pre:  $content is a figma-content@1 document
    // Post: returns the figma-content-model@1 document: the entry type (a global's global set), the PresetField,
    //       the kit instances and, when there are lists, each list's Matrix field and item entry type with their
    //       instances, each with its stable uid (packages\PackageModel::complete())
    public static function contentModel(array $content): array
    {
        $model = $content['contentModel'];
        $keys = [isset($model['globalSet']) ? 'globalSet' : 'entryType', 'presetField', 'fields', 'lists'];

        return PackageModel::complete($content['handle'], ['schema' => PackageModel::IMPORT_SCHEMA, 'engine' => $model['engine']] + array_intersect_key($model, array_flip($keys)));
    }

    // Pre:  as build(); $files are its sample images; $settingsVersion is its node history's version (NodeHistory)
    // Post: returns the manifest's PHP source
    private static function manifest(array $structure, array $styles, array $content, array $files = [], int $settingsVersion = 1): string
    {
        $model = $content['contentModel'];
        $props = [];
        $samples = [];
        $repeat = null;
        $items = ['keys' => ItemSamples::keys($structure), 'files' => $files, 'byId' => array_column($structure['nodes'], null, 'id')];
        foreach ($content['props'] as $key => $prop) {
            if ($prop['kind'] !== 'list') {
                $props[$key] = self::prop($key, $prop, false, self::isButton($structure, $prop));
                if ($prop['kind'] === 'image') {
                    $samples[$key] = ['label' => $prop['label']];
                } elseif ($prop['kind'] === 'form') {
                    $samples[$key] = ['label' => $prop['label'], 'kind' => 'form'];
                }
                continue;
            }
            $props += self::listProps($key, $prop, $structure, $samples, true, $items);
            $count = count($prop['placeholder']);
            $repeat ??= ['prop' => $key, 'default' => $count, 'min' => 1, 'max' => max(self::REPEAT_MAX, $count)];
        }
        $byId = array_column($structure['nodes'], null, 'id');
        $manifest = [
            'handle' => $structure['handle'],
            'name' => $structure['name'],
            'category' => isset($model['globalSet']) ? 'globals' : 'modules',
            'settingsVersion' => $settingsVersion,
            // A global renders from its global set through fl.renderGlobal(), as the library's nav and footer do.
            'craft' => isset($model['globalSet']) ? [
                'entryType' => null,
                'engine' => null,
                'presetField' => null,
                'global' => "{$model['globalSet']['handle']}.{$model['presetField']['handle']}",
            ] : [
                'entryType' => $model['entryType']['handle'],
                'engine' => $model['engine'],
                'presetField' => $model['presetField']['handle'],
                'global' => null,
            ],
            'props' => $props,
            'samples' => $samples,
        ] + (self::isNav($structure) ? ['options' => array_map(static fn (array $option): array => $option + ['node' => $structure['root']], self::SCROLL_OPTIONS)] : []) + [
            'variants' => [
                self::VARIANT => ['label' => 'Default', 'nodes' => [self::manifestNode($byId[$structure['root']], $byId, $styles, $content['form'] ?? null)]],
            ],
            // A menu's panel previews open while one of its nodes is selected (C16, the nav's mobileMenuOpen).
            'editor' => ['previewStates' => self::menuStates($structure), 'repeat' => $repeat] + (isset($structure['tabs']) ? ['tabs' => true] : []) + (self::runtimeStates($structure, $styles) === [] ? [] : ['states' => self::runtimeStates($structure, $styles)]),
        ];
        // A module's main heading, whose tag each of its blocks may choose (P12); a global has no block.
        $heading = isset($model['globalSet']) ? null : Interpreter::mainHeading($structure);
        if ($heading !== null) {
            $manifest['heading'] = $heading;
        }
        $source = $structure['source'];
        $handle = PhpArray::inert($structure['handle']);
        $header = sprintf(
            '%s: imported from Figma by the Fields Library importer (docs/figma/CONTRACTS.md), from file %s node %s; its figma.lock.json holds the source. Generated by `php craft fields-library/figma/build %s`: correct it through the import\'s overrides.json and rebuild, rather than by hand.',
            $handle, PhpArray::inert($source['fileKey']), PhpArray::inert($source['nodeId']), $handle,
        );
        $comment = implode("\n", array_map(static fn (string $line): string => '// ' . $line, explode("\n", wordwrap($header, 104, "\n", true))));

        return "<?php\n\n{$comment}\nreturn " . PhpArray::export($manifest) . ";\n";
    }

    // Pre:  $prop is a figma-content@1 list prop under manifest key $key; $samples collects the samples; $items is
    //       manifest()'s {keys (ItemSamples::keys()), files (the sample images), byId (the structure's nodes)}
    // Post: returns its manifest props: the 'blocks' prop (with its placeholder objects when $top; an inner
    //       list takes them from its outer list's objects), then its sub-props '<key>.<node>', an inner list
    //       recursively; its images' samples are added to $samples
    private static function listProps(string $key, array $prop, array $structure, array &$samples, bool $top, array $items = ['keys' => [], 'files' => [], 'byId' => []]): array
    {
        $placeholder = $top ? self::itemImages($prop, $prop['placeholder'], ItemSamples::items($items['byId'], $prop['node']), $items) : null;
        $out = [$key => ['type' => 'blocks', 'label' => $prop['label'], 'source' => $prop['handle']] + ($top ? ['placeholder' => $placeholder] : [])];
        foreach ($prop['items'] as $local => $sub) {
            if ($sub['kind'] === 'list') {
                $out += self::listProps("{$key}.{$local}", $sub, $structure, $samples, false, $items);
                continue;
            }
            $out["{$key}.{$local}"] = self::prop((string) $local, $sub, true, self::isButton($structure, $sub));
            if ($sub['kind'] === 'image') {
                $samples[$local] = ['label' => $sub['label']];
                // The other images its items show, each a sample of its own.
                foreach ($items['keys'][$sub['node']] ?? [] as $image) {
                    if ($image['key'] !== $sub['node'] && isset($items['files'][$image['key']])) {
                        $samples[$image['key']] = ['label' => "{$sub['label']} · item {$image['item']}"];
                    }
                }
            }
        }

        return $out;
    }

    // Pre:  $prop is a figma-content@1 list prop; $objects are its placeholder objects, one per Figma item, and
    //       $listItems the structure's items they stand for (ItemSamples::items()); $items as listProps()
    // Post: returns $objects with every item image that is a sample of its own (ItemSamples, its file shipped) as
    //       {sample: <key>} under its sub-prop's key, an inner list's objects likewise; an item showing the
    //       template's image keeps none, so it previews the sub-prop's own sample
    private static function itemImages(array $prop, array $objects, array $listItems, array $items): array
    {
        foreach ($objects as $n => $object) {
            $item = $listItems[$n] ?? null;
            if (!is_array($object) || $item === null) {
                continue;
            }
            $changed = false;
            foreach ($prop['items'] as $local => $sub) {
                if ($sub['kind'] === 'image') {
                    $key = $items['keys'][$sub['node']][$item['images'][$sub['node']] ?? '']['key'] ?? null;
                    if ($key !== null && $key !== $sub['node'] && isset($items['files'][$key])) {
                        $object[$local] = ['sample' => $key];
                        $changed = true;
                    }
                } elseif ($sub['kind'] === 'list' && is_array($object[$local] ?? null)) {
                    $object[$local] = self::itemImages($sub, $object[$local], $item['lists'][$sub['node']] ?? [], $items);
                    $changed = true;
                }
            }
            if ($changed) {
                ksort($object);
                $objects[$n] = $object;
            }
        }

        return $objects;
    }

    // Pre:  $prop is a figma-content@1 prop
    // Post: returns whether its node is a button (a link of a text node is not)
    private static function isButton(array $structure, array $prop): bool
    {
        foreach ($structure['nodes'] as $node) {
            if ($node['id'] === $prop['node']) {
                return $node['role'] === 'button';
            }
        }

        return false;
    }

    // Pre:  $prop is a figma-content@1 prop that is not a list, under key $key; $inList when it is a list's
    //       sub-prop (its preview values come from the list's item objects); $button when its node is a button
    // Post: returns its manifest prop: a top-level button's link uses the button fragment, any other link is
    //       a plain 'link' prop; an image or a form takes the sample named after its key
    private static function prop(string $key, array $prop, bool $inList, bool $button = false): array
    {
        $own = $inList ? [] : ['placeholder' => $prop['placeholder']];

        return match ($prop['kind']) {
            'link' => $button && !$inList ? ['use' => 'button', 'source' => $prop['handle'], 'label' => $prop['label'], 'placeholder' => $prop['placeholder']] : ['type' => 'link', 'label' => $prop['label'], 'source' => $prop['handle']] + $own,
            'image' => ['type' => 'asset', 'label' => $prop['label'], 'source' => $prop['handle'], 'sample' => $key],
            'richText', 'inlineText' => ['type' => 'richText', 'label' => $prop['label'], 'source' => $prop['handle']] + $own,
            // A light switch's value is its own (J5): the template reads it as a condition.
            'switch' => ['type' => 'custom', 'label' => $prop['label'], 'source' => $prop['handle']] + $own,
            // A video slot's poster and captions (C17) preview none: the slot previews its video's sample.
            'poster', 'captions' => ['type' => 'asset', 'label' => $prop['label'], 'source' => $prop['handle'], 'placeholder' => ''],
            // Its «Plays as» is empty in a preview, so the design's mode shows.
            'videoMode' => ['type' => 'text', 'label' => $prop['label'], 'source' => $prop['handle'], 'placeholder' => ''],
            // Its YouTube or Vimeo link: none in a preview, which never loads a provider.
            'videoLink' => ['type' => 'embed', 'label' => $prop['label'], 'source' => $prop['handle'], 'placeholder' => ''],
            // A form of the site's forms plugin, placed after the import (Modeler::formSlot()), previewing the form
            // sample named after its key.
            'form' => ['type' => 'form', 'label' => $prop['label'], 'source' => $prop['handle']] + $own + ['sample' => $key],
            default => ['type' => 'text', 'label' => $prop['label'], 'source' => $prop['handle']] + $own,
        };
    }

    // Pre:  $node is a structure node; $form is the content's form slot ({in, place, id}) or null
    // Post: returns its manifest node with its children, an item (Interpret's 'item', P10) marked 'item', an element the
    //       keyboard reaches though its tag is no control's (Focusable) 'focusable', a node Translate rings its ring's
    //       name as its initial 'focusRing' (focusRing()), a node that draws the picture its buttons sit on
    //       (Translate's 'media', Keyboard) 'media'; the form
    //       slot's container holds the form node first or last, a div of no Figma layer the editor styles
    private static function manifestNode(array $node, array $byId, array $styles, ?array $form = null): array
    {
        // A node declares the groups any of the component's presets sets that its profile lacks.
        $controls = array_values(array_unique(array_merge($styles['nodes'][$node['id']]['controls'] ?? [], ...array_map(static fn (array $preset): array => $preset['nodes'][$node['id']]['controls'] ?? [], array_values($styles['presets'] ?? [])))));
        $out = match ($node['role']) {
            'button' => ['use' => 'button', 'id' => $node['id'], 'label' => $node['label']],
            // Its field takes a video too (fl_image_video), which plays in the box with its pause control.
            'image' => ['use' => 'image', 'id' => $node['id'], 'label' => $node['label'], 'sample' => $node['id'], 'video' => true],
            default => ['id' => $node['id'], 'label' => $node['label'], 'tag' => $node['tag']],
        };
        // A node whose profile is not its tag's (a global's landmark root, which takes a div's controls) names it.
        $profile = $styles['nodes'][$node['id']]['profile'] ?? null;
        if (is_string($profile) && !in_array($node['role'], ['button', 'image'], true) && $profile !== "tag:{$node['tag']}") {
            $out['profile'] = $profile;
        }
        if ($controls !== [] && !in_array($node['role'], ['button', 'image'], true)) {
            $out['controls'] = $controls;
        }
        // A card with its own hover (P10), or a wrapped list template using oddLast: the nodes may use item/position states.
        $usesOddLast = false;
        foreach ($styles['nodes'][$node['id']]['style'] ?? [] as $val) {
            if (is_array($val)) {
                foreach (array_keys($val) as $k) {
                    if (str_ends_with((string) $k, 'oddLast')) {
                        $usesOddLast = true;
                        break 2;
                    }
                }
            }
        }
        if ((isset($node['item']) || (is_array($node['list'] ?? null) && $usesOddLast)) && !in_array($node['role'], ['button', 'image'], true)) {
            $out['item'] = true;
        }
        // An element the keyboard reaches though its tag is no control's takes the focus look (its ring, Translate's).
        if (Focusable::declared($node) && !in_array($node['role'], ['button', 'image'], true)) {
            $out['focusable'] = true;
        }
        // A node under whose picture its buttons sit: fl.attrs marks it data-fl-media, so their styles' Focus over an
        // image applies there, as under a hero carousel's slides.
        if (($styles['nodes'][$node['id']]['media'] ?? false) === true && !in_array($node['role'], ['button', 'image'], true)) {
            $out['media'] = true;
        }
        if (!in_array($node['role'], ['button', 'image'], true)) {
            $out += self::focusRing($styles['nodes'][$node['id']] ?? []);
        }
        $children = array_map(static fn (string $id): array => self::manifestNode($byId[$id], $byId, $styles, $form), $node['children']);
        array_push($children, ...self::parts($node['id'], $styles));
        if ($form !== null && $form['in'] === $node['id']) {
            // The form fragment gives the form's parts as elements a preset styles (FormFragment).
            $slot = ['use' => 'form', 'id' => $form['id'], 'label' => 'Form', 'sample' => $form['id']];
            $children = $form['place'] === 'start' ? [$slot, ...$children] : [...$children, $slot];
        }
        if ($children !== []) {
            $out['children'] = $children;
        }

        return $out;
    }

    // Pre:  $parent is a node id; $styles the import's figma-styles@1 document
    // Post: returns the manifest nodes of the elements Translate gives a node of their own inside $parent (P15): a text's
    //       lists, an icon's drawings, a video slot's video and its controls (each control its ring's name,
    //       focusRing()), each with its own such children
    private static function parts(string $parent, array $styles): array
    {
        $out = [];
        foreach ($styles['nodes'] ?? [] as $id => $part) {
            if (($part['parent'] ?? null) !== $parent) {
                continue;
            }
            $node = ['id' => (string) $id, 'label' => $part['label'], 'tag' => $part['tag'], 'profile' => $part['profile']] + self::focusRing($part);
            if (($part['controls'] ?? []) !== []) {
                $node['controls'] = $part['controls'];
            }
            $children = self::parts((string) $id, $styles);
            if ($children !== []) {
                $node['children'] = $children;
            }
            $out[] = $node;
        }

        return $out;
    }

    // Pre:  $translated is a translation node, or []
    // Post: returns ['initial' => ['focusRing' => its name]] for a node whose ring Translate names (Keyboard): its side,
    //       or a control over a video its media ring, the declaration a shipped manifest makes for its own, which
    //       presets/keyboard-looks and figma/keyboard-looks read; else []
    private static function focusRing(array $translated): array
    {
        return isset($translated['focusRing']) ? ['initial' => ['focusRing' => $translated['focusRing']]] : [];
    }

    // Pre:  as build()
    // Post: returns the variant template
    private static function template(array $structure, array $content, array $styles = []): string
    {
        $byId = array_column($structure['nodes'], null, 'id');
        if (self::isNav($structure)) {
            $byId[$structure['root']]['scrollHooks'] = true;
        }
        // A text whose lists Translate styles prints its elements through their nodes (Translator::lists()), and an
        // icon draws each drawing Translate gives a node of its own (Translator::drawings()).
        foreach ($styles['nodes'] ?? [] as $id => $part) {
            $parent = $part['parent'] ?? null;
            if (is_string($parent) && isset($byId[$parent])) {
                if ($part['tag'] === 'svg') {
                    $byId[$parent]['drawings'][(string) $id] = $part;
                } else {
                    $byId[$parent]['lists'] = true;
                }
            }
        }
        // Each node learns the kind and key of the prop it shows (every layer of a shared property reads the
        // one prop) and the switch that shows it (J5).
        $kinds = static function (array $props) use (&$kinds, &$byId): void {
            foreach ($props as $key => $prop) {
                if ($prop['kind'] === 'form') {
                    // The form node is no structure node: its container includes it (container()).
                    continue;
                }
                if ($prop['kind'] === 'list') {
                    $kinds($prop['items']);
                } elseif ($prop['kind'] === 'switch') {
                    $byId[$prop['node']]['switch'] = (string) $key;
                } elseif (in_array($prop['kind'], ['poster', 'captions', 'videoMode', 'videoLink'], true)) {
                    // A video slot's other parts: its media prop names them (Modeler::videoParts()).
                    continue;
                } elseif ($prop['box'] ?? false) {
                    // A link box (C20): its container is the link around its content (container()).
                    $byId[$prop['node']]['href'] = (string) $key;
                } elseif (isset($prop['background'])) {
                    $byId[$prop['node']]['background'] = ['key' => (string) $key, 'fit' => $prop['background']];
                } else {
                    foreach ($prop['nodes'] ?? [$prop['node']] as $node) {
                        $byId[$node]['kind'] = $prop['kind'];
                        $byId[$node]['value'] = (string) $key;
                    }
                }
                if (isset($prop['video'])) {
                    // A video slot (C17): its video is this prop, its other parts the ones it names.
                    $byId[$prop['node']]['video'] = $prop['video'] + ['key' => (string) $key];
                }
            }
        };
        $kinds($content['props']);
        // A layer's background loop has its pause control in the layer's parent, beside the content drawn over the
        // layer (Translator::background()): the layer draws its video alone, the parent the control after its content.
        foreach ($byId as $id => $node) {
            $pause = $styles['nodes']["{$id}.background.pause"]['parent'] ?? $id;
            if (isset($node['background']) && !isset($node['video']) && $pause !== $id && isset($byId[$pause])) {
                $byId[$id]['pauseApart'] = true;
                $byId[$pause]['pauses'][] = (string) $id;
            }
        }
        // A play control's layers render inside its <button>, as phrasing content (spans).
        $inPlay = static function (string $id) use (&$inPlay, &$byId): void {
            foreach ($byId[$id]['children'] as $child) {
                $byId[$child]['inPlay'] = true;
                $inPlay($child);
            }
        };
        foreach (array_keys(array_filter($byId, static fn (array $node): bool => isset($node['play']))) as $id) {
            $inPlay((string) $id);
            // The slot it plays draws no play control of its own while it plays as a player (C17).
            $byId[$byId[$id]['play']]['video']['control'] = true;
        }
        if (isset($content['form'])) {
            $byId[$content['form']['in']]['form'] = $content['form'];
        }
        // A menu panel's mirror (C16) reads the content of the node it mirrors: a list loops over that one's list,
        // and each node of its subtree reads what the node at the same place of the mirrored subtree reads.
        $subtree = static function (string $id) use (&$subtree, &$byId): array {
            return [$id, ...array_merge([], ...array_map($subtree, $byId[$id]['children']))];
        };
        foreach ($byId as $id => $node) {
            if (!isset($node['mirror'])) {
                continue;
            }
            $source = $byId[$node['mirror']];
            if (is_array($source['list'] ?? null)) {
                $byId[$id]['loop'] = $source['loop'] ?? $source['list']['id'];
            }
            foreach (array_map(null, $subtree((string) $id), $subtree($node['mirror'])) as [$mine, $theirs]) {
                foreach (['kind', 'value', 'switch'] as $key) {
                    if ($mine !== null && $theirs !== null && isset($byId[$theirs][$key])) {
                        $byId[$mine][$key] = $byId[$theirs][$key];
                    }
                }
            }
        }
        // A tabs component (J6 T6): a merged list's panel loops over the tabs list, and the group root is the
        // closest node holding every trigger and panel.
        $tabbed = [];
        $loops = static function (array $props) use (&$loops, &$byId): void {
            foreach ($props as $key => $prop) {
                if ($prop['kind'] === 'list') {
                    if (isset($prop['tabs']['panel'])) {
                        $byId[$prop['tabs']['panel']]['loop'] = (string) $key;
                    }
                    $loops($prop['items']);
                }
            }
        };
        $loops($content['props']);
        foreach ($byId as $id => $node) {
            if (isset($node['tab'])) {
                $tabbed[] = $id;
            }
        }
        if ($tabbed !== []) {
            $byId[self::commonAncestor($tabbed, $byId)]['tabsRoot'] = (string) ($structure['tabs']['activation'] ?? 'click');
        }
        $source = $structure['source'];
        $root = $byId[$structure['root']]['tag'];
        $handle = PhpArray::inert($structure['handle']);
        $head = "{#-\n  {$handle} · " . self::VARIANT . '. Imported from Figma (file ' . PhpArray::inert($source['fileKey']) . ' node ' . PhpArray::inert($source['nodeId']) . ") by the Fields Library\n"
            . "  importer; `php craft fields-library/figma/build {$handle}` rewrites it.\n\n"
            . "  Context: c (node classes), p (props), t, o, r, s, fl, meta. " . match (true) {
                !($structure['global'] ?? false) => "The root renders as a div: the section\n  engine wraps every module in its own section.\n",
                $root === 'div' => "The root renders as a div: the global's set\n  declares no landmark (DESIGN-CONTRACT C11). The site layout renders the global.\n",
                default => "The root renders as a <{$root}>, the\n  landmark the global's set declares. The site layout renders the global.\n",
            } . "-#}\n";

        // A menu on phones (C16): its panel's id, one per rendered block, and whether the editor previews it open.
        $menu = isset($structure['menu'])
            ? "{%- set menuId = 'fl-{$structure['handle']}-' ~ meta.blockId ~ '-menu' -%}\n{%- set menuOpen = 'menuOpen' in s -%}\n"
            : '';

        return $head . $menu . self::markup($byId[$structure['root']], $byId, 0, 'p') . "\n";
    }

    // Pre:  $node is a structure node at $depth; $scope is where its content is read: 'p', or 'item' inside
    //       a list's loop
    // Post: returns its markup, its children nested; below the root each node is guarded by c.visible()
    //       (P8: a node hidden on every breakpoint is left out) and a content node also by its value; a list
    //       template renders once per item of its list prop
    private static function markup(array $node, array $byId, int $depth, string $scope): string
    {
        if (is_array($node['languageSwitcher'] ?? null)) {
            $pad = str_repeat("\t", $depth);
            $linkId = (string) $node['languageSwitcher']['link'];
            $labels = implode(', ', array_map(static fn (string $l): string => "'" . addcslashes($l, "\\'") . "'", $node['languageSwitcher']['labels'] ?? []));
            $attrs = "fl.attrs(c, '{$node['id']}')";
            $loop = "{$pad}\t{% for langLink in fl.languageLinks(entry ?? null, 'code', [{$labels}]) %}\n"
                . "{$pad}\t\t<a {{ fl.attrs(c, '{$linkId}', langLink.attrs()) }}>{{ langLink.label }}</a>\n"
                . "{$pad}\t{% endfor %}\n";
            $inner = "<div {{ {$attrs} }}>\n{$loop}{$pad}</div>";

            return $node['parent'] !== null ? "{$pad}{% if c.visible('{$node['id']}') %}\n{$pad}{$inner}\n{$pad}{% endif %}" : "{$pad}{$inner}";
        }
        if (!is_array($node['list'] ?? null)) {
            return self::element($node, $byId, $depth, $scope, $node['parent'] !== null);
        }
        $pad = str_repeat("\t", $depth);
        // A list inside a list item loops over that item's own list, under the next loop variable.
        $item = $scope === 'p' ? 'item' : 'item' . ((int) substr($scope, 4) + ($scope === 'item' ? 2 : 1));

        $source = $node['loop'] ?? $node['list']['id'];

        return "{$pad}{% if c.visible('{$node['id']}') %}\n{$pad}\t{% for {$item} in {$scope}.{$source} %}\n"
            . self::element($node, $byId, $depth + 2, $item, false)
            . "\n{$pad}\t{% endfor %}\n{$pad}{% endif %}";
    }

    // Pre:  as markup(); $guard when the element is guarded by its own c.visible()
    // Post: returns the node's element, wrapped in the conditions it renders under (its switch's value too),
    //       with a scaled text's parent's size
    //       container (@container), and a fading panel's start (motion-safe:starting:opacity-0: its opacity
    //       transition runs as the runtime shows it, and a visitor who asks for reduced motion sees it at once)
    private static function element(array $node, array $byId, int $depth, string $scope, bool $guard): string
    {
        $pad = str_repeat("\t", $depth);
        $id = $node['id'];
        $value = "{$scope}." . ($node['value'] ?? $id);
        $switch = isset($node['switch']) ? ["{$scope}.{$node['switch']}"] : [];
        $hash = [...self::tabHooks($node, $scope), ...self::scrollable($node)];
        if (($node['menu']['panel'] ?? false) === true) {
            // The panel is open while the runtime marks it (data-fl-open), or the editor previews it open; closed, it
            // takes its preset's Closed look (Translate's menuPanel()).
            $hash = ['id: menuId', "'data-fl-open': menuOpen ?: null", "'data-fl-pinned': menuOpen ? 'menuOpen' : false"];
        }
        if ($node['scrollHooks'] ?? false) {
            // A header that scrolls (C19) carries the nav's hooks (resources/runtime/HOOKS.md §1.1): the runtime marks
            // it Scrolled and Hidden on scroll past its preset's distances.
            $hash = [...$hash, "'data-fl-nav': true", "'data-fl-nav-scrolled-after': o.scrolledAfter", "'data-fl-nav-hide-after': o.hideAfter"];
        }
        if (isset($node['play'])) {
            // A video slot's play control (C17, resources/runtime/HOOKS.md §video): it starts its video.
            $hash = [...$hash, "'data-fl-video-play': true", "'aria-controls': 'fl-' ~ meta.component ~ '-' ~ meta.blockId ~ '-" . self::videoKey($byId[$node['play']]) . "'", "'aria-label': 'Play video'|t('fields-library')"];
        }
        $attrs = $hash === [] ? "fl.attrs(c, '{$id}')" : "fl.attrs(c, '{$id}', {" . implode(', ', $hash) . '})';
        if (isset($node['href'])) {
            // A link box (C20) takes its link's href, target and rel besides its own hooks.
            $link = "{$scope}.{$node['href']}.attrs()";
            $node['linkAttrs'] = "fl.attrs(c, '{$id}', " . ($hash === [] ? $link : '{' . implode(', ', $hash) . "}|merge({$link})") . ')';
        }
        $plays = isset($node['play']) ? [self::playCondition($byId[$node['play']], $scope)] : [];
        $when = static function (string ...$conditions) use ($guard, $id, $switch): string {
            $all = array_merge($guard ? ["c.visible('{$id}')"] : [], $switch, $conditions);

            return implode(' and ', $all);
        };
        $wrap = static fn (string $condition, string $markup): string => $condition === '' ? $markup : "{% if {$condition} %}{$markup}{% endif %}";

        if (($node['menu']['toggle'] ?? false) === true && $node['role'] === 'icon') {
            // The toggle (C16) is a button that opens the panel (resources/runtime/HOOKS.md §1.3, data-fl-toggle):
            // its drawing at rest, and the open one while the runtime marks it expanded (its drawings' Inside an open
            // toggle looks, Translator::drawings()).
            $button = "fl.attrs(c, '{$id}', {'data-fl-toggle': menuId, 'aria-controls': menuId, 'aria-expanded': menuOpen ? 'true' : 'false', 'aria-label': 'Menu'|t('fields-library')})";

            return $pad . $wrap($when(), "<button type=\"button\" {{ {$button} }}>" . self::drawings($node) . '</button>');
        }

        // In a list every item renders the element: the image fragment names each item's video by its key.
        $key = self::itemKey($scope);

        return match ($node['role']) {
            'text' => ($node['kind'] ?? null) === 'link'
                ? $pad . $wrap($when($value), "{% include '_fl/_fragments/link.twig' with {c: c, fl: fl, meta: meta, id: '{$id}', link: {$value}} only %}")
                : $pad . $wrap($when("{$value} is not empty"), '<' . self::tagOf($node) . " {{ {$attrs} }}>{{ " . self::print($node, $value) . ' }}</' . self::tagOf($node) . '>'),
            'button' => $pad . $wrap($when($value), "{% include '_fl/_fragments/button.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: '{$id}', link: {$value}} only %}"),
            // A video slot on an image layer is its box, holding the video and its pause control as the nodes
            // Translator::imageVideo() writes (<id>.video, .video.pause), as the image fragment draws a video asset:
            // given the box's own id, the fragment finds no pause control and plays a loop as a player.
            'image' => $pad . $wrap($when(), isset($node['video'])
                ? "<div {{ {$attrs} }}>" . self::videoInclude($node, $scope, "id: '{$id}.video', name: '" . self::videoKey($node) . "'") . '</div>'
                : "{% include '_fl/_fragments/image.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: '{$id}'" . ($key === null ? '' : ", key: {$key}") . ", asset: {$value}} only %}"),
            'shape' => $pad . $wrap($when(), ($node['inPlay'] ?? false) ? "<span {{ {$attrs} }} aria-hidden=\"true\"></span>" : "<div {{ {$attrs} }} aria-hidden=\"true\"></div>"),
            // An icon is the design's own drawing (C15): inline, the same in every entry, in the element's colour.
            // Icons::normalize() keeps it to shapes whose values hold no brace, so it holds no Twig delimiter.
            'icon' => $pad . $wrap($when(), "<span {{ {$attrs} }} aria-hidden=\"true\">" . self::drawings($node) . '</span>'),
            default => $guard || $switch !== [] || $plays !== []
                ? "{$pad}{% if " . $when(...$plays) . " %}\n" . self::container($node, $byId, $depth + 1, $scope, $attrs) . "\n{$pad}{% endif %}"
                : self::container($node, $byId, $depth, $scope, $attrs),
        };
    }

    // Pre:  $node is an icon node with its 'svg' (build()) and the drawings Translate gives nodes of their own
    // Post: returns its drawings' <svg>s, each with its node's attributes (Translator::drawings()): the SVG it draws, a
    //       version's, its look's or its open one, the icon's own where the design gives it none of that kind; the
    //       icon's own drawing alone when Translate gives it no node
    private static function drawings(array $node): string
    {
        $markup = '';
        foreach ($node['drawings'] ?? [] as $id => $part) {
            $svg = match (true) {
                isset($part['shownAt']) => $node['svgs'][$part['shownAt'][0]] ?? $node['svg'],
                isset($part['look']) => $node['lookSvg'] ?? $node['svg'],
                ($part['open'] ?? false) === true => $node['openSvg'] ?? $node['svg'],
                default => $node['svg'],
            };
            $markup .= "<svg {{ fl.attrs(c, '{$id}', {'aria-hidden': 'true'}) }}" . substr($svg, 4);
        }

        return $markup === '' ? $node['svg'] : $markup;
    }

    // Pre:  $node is a structure node
    // Post: returns ['tabindex: 0'] when it scrolls in some version (its layout's scroll, Normalize): a keyboard then
    //       reaches it and scrolls it, as a pointer does (WCAG 2.1.1); [] otherwise
    private static function scrollable(array $node): array
    {
        foreach ($node['layout'] ?? [] as $layout) {
            if (in_array($layout['scroll'] ?? null, ['x', 'y', 'both'], true)) {
                return ['tabindex: 0'];
            }
        }

        return [];
    }

    // Pre:  $node is a structure node rendered in $scope ('p', or a list's loop)
    // Post: returns its tabs runtime hooks as Twig hash entries (resources/runtime/HOOKS.md §9, J6 T6): the
    //       group root's data-fl-tabs, with data-fl-tabs-activate hover when the prototype activates a tab on
    //       the pointer's entering it (J6 T7); a trigger's data-fl-tab and a panel's data-fl-tab-panel, keyed by its
    //       list item (loop.index) or, outside a list, by its tab; the start state rendered: the first key's
    //       trigger and panels data-active, every other panel hidden
    private static function tabHooks(array $node, string $scope): array
    {
        $hooks = isset($node['tabsRoot']) ? ["'data-fl-tabs': true", ...($node['tabsRoot'] === 'hover' ? ["'data-fl-tabs-activate': 'hover'"] : [])] : [];
        $role = isset($node['tab']['trigger']) ? 'trigger' : (isset($node['tab']['panel']) ? 'panel' : null);
        if ($role === null) {
            return $hooks;
        }
        $inList = is_array($node['list'] ?? null);
        $raw = $node['tab'][$role];
        if (is_array($raw)) {
            $keys = array_map('intval', $raw);
            $key = "'" . implode(' ', $keys) . "'";
            $first = in_array(1, $keys, true) ? 'true' : 'false';
        } else {
            $key = $inList ? 'loop.index' : (string) (int) $raw;
            $first = $inList ? 'loop.first' : ((int) $raw === 1 ? 'true' : 'false');
        }
        $hooks[] = ($role === 'trigger' ? "'data-fl-tab'" : "'data-fl-tab-panel'") . ": {$key}";
        $hooks[] = "'data-active': {$first}";
        if ($role === 'panel') {
            $hooks[] = "hidden: not {$first}";
        }

        return $hooks;
    }

    // Pre:  $ids are structure node ids
    // Post: returns the deepest node that is each of them or an ancestor of each
    private static function commonAncestor(array $ids, array $byId): string
    {
        $chain = static function (string $id) use ($byId): array {
            $out = [];
            for ($at = $id; $at !== null; $at = $byId[$at]['parent']) {
                $out[] = $at;
            }

            return array_reverse($out);
        };
        $common = $chain(array_shift($ids));
        foreach ($ids as $id) {
            $other = $chain($id);
            $n = 0;
            while ($n < count($common) && $n < count($other) && $common[$n] === $other[$n]) {
                $n++;
            }
            $common = array_slice($common, 0, $n);
        }

        return (string) end($common);
    }

    // Pre:  $node is a text node
    // Post: returns the Twig of its tag: c.tag() for a text whose tag can be chosen (P12: a heading level or a
    //       paragraph), which renders the block's, the preset's or this tag; the tag itself otherwise (a rich
    //       text's div)
    private static function tagOf(array $node): string
    {
        // A text inside a play control is phrasing content of its button (C17).
        if ($node['inPlay'] ?? false) {
            return 'span';
        }

        return in_array($node['tag'], ComponentDefinition::TEXT_TAGS, true) ? "{{ c.tag('{$node['id']}') }}" : $node['tag'];
    }

    // Pre:  $node is a text node with its prop's kind; $value the Twig expression of its value
    // Post: returns how the template prints it: rich text as its markup, inline in a heading and an inline text
    //       (fl.inline: no paragraphs inside an h1–h6 or a p), plain text with its line breaks; plain and inline text
    //       through fl.inlineIn with its node, which splits a node a preset makes the page's headline for the Brand's
    //       Headline entrance (docs/specs/MOTION-SYSTEM.md §6) and prints any other as fl.inline does
    private static function print(array $node, string $value): string
    {
        $kind = $node['kind'] ?? null;
        if ($kind !== 'richText' && $kind !== 'inlineText') {
            return "fl.inlineIn({$value}|nl2br, c, '{$node['id']}')";
        }

        return match (true) {
            $kind === 'inlineText' || in_array($node['tag'], self::HEADINGS, true) => "fl.inlineIn({$value}, c, '{$node['id']}')",
            ($node['lists'] ?? false) === true => "fl.richText({$value}, c, '{$node['id']}')",
            default => $value,
        };
    }

    // Pre:  $node is a container, a link box with its 'href' prop key and 'linkAttrs' (element()); $scope as markup();
    //       $attrs its fl.attrs() call
    // Post: returns its element with its children's markup
    private static function container(array $node, array $byId, int $depth, string $scope, string $attrs): string
    {
        $pad = str_repeat("\t", $depth);
        // A play control is a button (C17), and what it holds phrasing content inside it.
        $tag = isset($node['play']) ? 'button' : (($node['inPlay'] ?? false) ? 'span' : $node['tag']);
        $open = isset($node['play']) ? 'button type="button"' : $tag;
        $inner = array_map(static fn (string $child): string => self::markup($byId[$child], $byId, $depth + 1, $scope), $node['children']);
        if (isset($node['background'])) {
            // The background media (J6): an image or a video covering the box behind the content, decorative, drawn by
            // the video fragment as the library's block background is: an image through the image fragment, a video
            // as a loop whose pause control is the box's child beside the layer, above the content in the box's
            // stacking context, or, for a layer under its parent's content, the parent's, after that content (template());
            // each item's video an id of its own. A video slot's video (C17), a layer under its
            // play control, played as its «Plays as» says, first in the box and so under its content without a
            // stacking context of its own (placement()).
            // Each is a node of its own whose values Translate gives (Translator::background(), video()).
            array_unshift($inner, $pad . "\t" . (isset($node['video'])
                ? self::videoInclude($node, $scope, "id: '{$node['id']}.video', name: '" . self::videoKey($node) . "'", 'layer: true, dims: false')
                : self::backgroundInclude($node, $scope, ($node['pauseApart'] ?? false) ? 'video' : null)));
        }
        if (isset($node['form'])) {
            // The form placed after the import (Modeler::formSlot()); the fragment guards its node's visibility.
            $include = "{$pad}\t{% include '_fl/_fragments/form.twig' with {c: c, fl: fl, meta: meta, s: s, id: '{$node['form']['id']}', form: {$scope}.{$node['form']['id']}} only %}";
            if ($node['form']['place'] === 'start') {
                array_splice($inner, isset($node['background']) ? 1 : 0, 0, [$include]);
            } else {
                $inner[] = $include;
            }
        }
        foreach ($node['pauses'] ?? [] as $layer) {
            // A layer's loop control, after the content that paints over the layer, under the layer's own conditions.
            $when = ["c.visible('{$layer}')", ...(isset($byId[$layer]['switch']) ? ["{$scope}.{$byId[$layer]['switch']}"] : [])];
            $inner[] = "{$pad}\t{% if " . implode(' and ', $when) . ' %}' . self::backgroundInclude($byId[$layer], $scope, 'pause') . '{% endif %}';
        }

        $start = "<{$open} {{ {$attrs} }}>";
        $end = "</{$tag}>";
        if (isset($node['href'])) {
            // A link box (C20) is one link around its content while its link has a URL, else the box it is.
            $linked = "{$scope}.{$node['href']} and {$scope}.{$node['href']}.url";
            $start = "{% if {$linked} %}<a {{ {$node['linkAttrs']} }}>{% else %}{$start}{% endif %}";
            $end = "{% if {$linked} %}</a>{% else %}{$end}{% endif %}";
        }

        return $pad . $start . ($inner === [] ? '' : "\n" . implode("\n", $inner) . "\n{$pad}") . $end;
    }

    // Pre:  $scope is markup()'s: 'p' outside a list, 'item' in one, 'item<n>' n lists deep
    // Post: returns the Twig expression of the list item an element is in, each enclosing list's loop.index,
    //       outermost first, joined by '-'; null outside a list
    private static function itemKey(string $scope): ?string
    {
        $depth = $scope === 'p' ? 0 : max(1, (int) substr($scope, 4));
        $keys = [];
        for ($level = 1; $level <= $depth; $level++) {
            $keys[] = str_repeat('loop.parent.', $depth - $level) . 'loop.index';
        }

        return $keys === [] ? null : implode(" ~ '-' ~ ", $keys);
    }

    // Pre:  $name is an element's id after 'fl-{component}-{blockId}-', with no quote; $scope as markup()
    // Post: returns it as Twig code: in a list followed by '-' and its item's key (itemKey()), since every item
    //       renders the element and each copy's id must be its own for the control that names it
    private static function itemId(string $name, string $scope): string
    {
        $key = self::itemKey($scope);

        return $key === null ? "'{$name}'" : "'{$name}-' ~ {$key}";
    }

    // Pre:  $slot is a video slot node, its 'video' set by build()
    // Post: returns the id its <video> takes after 'fl-{component}-{blockId}-' (resources/runtime/HOOKS.md §video):
    //       a shape's node id, or for a container, whose video is a layer and no node, its own id and '-video'
    private static function videoKey(array $slot): string
    {
        return $slot['role'] === 'image' ? str_replace('.', '-', (string) $slot['id']) : "{$slot['id']}-video";
    }

    // Pre:  $slot is a video slot node, its 'video' set by build(); $scope as markup()
    // Post: returns the condition its play control renders under: the slot plays as a player, and there is a video
    //       or a YouTube or Vimeo link to play or the render is a preview, which draws the design
    private static function playCondition(array $slot, string $scope): string
    {
        $video = "{$scope}.{$slot['video']['key']}";

        return "({$scope}.{$slot['video']['modeKey']} ?: '{$slot['video']['mode']}') == 'player' and (meta.mode == 'preview' or ({$video} and {$video}.isVideo()) or {$scope}.{$slot['video']['link']})";
    }

    // Pre:  $slot is a video slot node, its 'video' set by build(); $scope as markup(); $id and $extra the include's
    //       other entries, Twig hash code
    // Post: returns the video fragment's include: its video, its link, poster, captions and mode, the block's «Plays
    //       as» over the design's, and 'control' when the design draws its play control
    private static function videoInclude(array $slot, string $scope, string $id, string $extra = ''): string
    {
        $parts = $slot['video'];

        return "{% include '_fl/_fragments/video.twig' with {c: c, fl: fl, meta: meta, {$id}, video: {$scope}.{$parts['key']}, link: {$scope}.{$parts['link']}, poster: {$scope}.{$parts['poster']}, captions: {$scope}.{$parts['captions']}, mode: {$scope}.{$parts['modeKey']} ?: '{$parts['mode']}'" . (($parts['control'] ?? false) ? ', control: true' : '') . ($extra === '' ? '' : ", {$extra}") . '} only %}';
    }



    // Pre:  $node is a box with background media and no video slot, its 'background' set by template(); $scope as
    //       markup(); $part the video fragment's part to draw ('video', 'pause'), or null for both
    // Post: returns the video fragment's include that draws its background (J6): decorative, a loop, its id its node
    //       id's, each list item's its own (itemId())
    private static function backgroundInclude(array $node, string $scope, ?string $part): string
    {
        return "{% include '_fl/_fragments/video.twig' with {c: c, fl: fl, meta: meta, id: '{$node['id']}.background', name: " . self::itemId("{$node['id']}-background", $scope) . ", video: {$scope}.{$node['background']['key']}, mode: 'loop', layer: true, decorative: true, dims: false" . ($part === null ? '' : ", part: '{$part}'") . '} only %}';
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns its presets' options: a nav (isNav()) takes the defaults of SCROLL_OPTIONS; [] otherwise
    private static function optionDefaults(array $structure): array
    {
        return self::isNav($structure) ? array_map(static fn (array $option): string => $option['default'], self::SCROLL_OPTIONS) : [];
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns whether it is a nav: a global whose root is a nav or a header landmark (C11), or a header that scrolls
    //       (C19). A nav has the library nav's scroll behaviours wherever it comes from: its root carries the runtime's
    //       hooks, its presets the Scrolled after and Hide on scroll after options, and the editor its Scrolled and
    //       Hidden on scroll looks, which the design gives (C19) or the editor sets
    private static function isNav(array $structure): bool
    {
        if (isset($structure['scroll'])) {
            return true;
        }
        $root = array_column($structure['nodes'], null, 'id')[$structure['root']] ?? null;

        return ($structure['global'] ?? false) === true && in_array($root['tag'] ?? null, ['nav', 'header'], true);
    }

    // Pre:  $nodes are styles nodes ({style, ref, stateRefs?}) of component $component; $samples is node => sample uid;
    //       $options option => value
    // Post: returns the preset file $handle (ShippedPresets' shape): the default one is 'default' and the
    //       default preset; a style variant's is named after its options (I4i)
    private static function preset(string $component, string $handle, string $name, array $nodes, int $sortOrder, bool $isDefault, array $samples = [], array $options = []): string
    {
        $settingsNodes = [];
        foreach ($nodes as $id => $node) {
            $settings = $node['style'] === [] ? [] : ['style' => $node['style']];
            if (is_string($node['ref'] ?? null)) {
                $settings['ref'] = $node['ref'];
            }
            if (($node['stateRefs'] ?? []) !== []) {
                $settings['stateRefs'] = $node['stateRefs'];
            }
            if ($settings !== []) {
                $settingsNodes[$id] = $settings;
            }
        }

        return json_encode([
            'component' => $component,
            'handle' => $handle,
            'name' => $name,
            'variant' => self::VARIANT,
            'uid' => StableUid::forComponentPreset($component, $handle),
            'sortOrder' => $sortOrder,
            'isDefault' => $isDefault,
            'settings' => ['nodes' => $settingsNodes ?: new \stdClass(), 'toggles' => new \stdClass(), 'options' => $options ?: new \stdClass(), 'refs' => new \stdClass(), 'samples' => $samples ?: new \stdClass()],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }
}
