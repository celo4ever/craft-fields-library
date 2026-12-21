<?php

// Host CLI: writes the user guide's component pages, docs/guide/components/ (docs/guide/OUTLINE.md, Components):
// overview.md, the library's components by category, and one <handle>.md per component: what it shows (its
// manifest's description), its shipped presets, the fields an editor fills in (the bundled content model), and how
// to use it and change its look.
// Usage: php scripts/build-guide-components.php [--check]
//   --check writes nothing and exits 1 when a page differs from what would be written, or is not one of them.
//
// GitHub shows the pages as they are. The docs website turns each <!-- fl:preview <component>/<preset> --> into
// the preset rendered live (a style's marked 'specimen': one width, centred), and the list after <!-- fl:cards -->
// into cards (the styles' marked 'specimen' too).

use celo4ever\fieldslibrary\install\ContentModel;
use celo4ever\fieldslibrary\presets\ShippedPresets;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

const CATEGORIES = [
    'modules' => ['Modules', "Blocks that go in a section's **Modules**."],
    'sections' => ['Sections', 'The bands a page is made of, in its **Sections**.'],
    'globals' => ['Globals', 'What every page shows, from **Globals**.'],
    'styles' => ['Styles', 'Looks that buttons, links, cards and long texts share.'],
];
const CONTENT_BLOCK = 'craft\\fields\\ContentBlock';
const MATRIX = 'craft\\fields\\Matrix';

$check = in_array('--check', array_slice($argv, 1), true);
$dir = $root . '/docs/guide/components';

$manifests = json_decode((string) file_get_contents($root . '/schemas/manifests.json'), true, flags: JSON_THROW_ON_ERROR)['components'];
uasort($manifests, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
$presets = [];
foreach (ShippedPresets::load($root . '/src/components') as $preset) {
    $presets[$preset['component']][] = $preset;
}
foreach ($presets as &$list) {
    usort($list, static fn (array $a, array $b): int => [$a['sortOrder'], $a['handle']] <=> [$b['sortOrder'], $b['handle']]);
}
unset($list);
$model = ContentModel::load();
$byEntryType = [];
foreach ($manifests as $handle => $manifest) {
    if (($manifest['craft']['entryType'] ?? null) !== null) {
        $byEntryType[$manifest['craft']['entryType']] = $handle;
    }
}

// Pre:  $n >= 0
// Post: returns "<n> preset" or "<n> presets"
$count = static fn (int $n): string => $n . ($n === 1 ? ' preset' : ' presets');

// Pre:  none
// Post: returns $items as prose: «A», «A and B», «A, B and C» (with «or» for $last = 'or')
$prose = static fn (array $items, string $last = 'and'): string => count($items) < 2 ? implode('', $items) : implode(', ', array_slice($items, 0, -1)) . " {$last} " . end($items);

// Pre:  $text is plain text for a Markdown table cell
// Post: returns it with its pipes escaped
$cell = static fn (string $text): string => str_replace('|', '\\|', $text);

// Pre:  $field is one of ContentModel::editorFields(); $component the page's component handle
// Post: returns what the field holds, in an editor's words (a list or a group with its own fields)
$holds = static function (array $field, string $component) use (&$holds, &$inline, $manifests, $byEntryType, $prose): string {
    $settings = $field['settings'];
    if (str_ends_with($field['type'], '\\PresetField')) {
        $target = (string) ($settings['component'] ?? '');

        return $target === $component ? 'one of the presets above' : 'a ' . ($manifests[$target]['name'] ?? $target) . ' preset';
    }
    if ($field['type'] === MATRIX) {
        $items = $field['items'];
        $names = array_map(static fn (array $item): string => $item['name'], $items);
        $blocks = array_filter(array_map(static fn (array $item): ?string => $byEntryType[$item['handle']] ?? null, $items));
        if (count($blocks) === count($items)) {
            return 'the blocks ' . $prose(array_values(array_map(static fn (string $handle): string => "[{$manifests[$handle]['name']}]({$handle}.md)", $blocks)));
        }
        if (count($items) === 1) {
            return "a list of {$names[0]} items, each with " . $inline($items[0]['fields'], $component);
        }

        return 'a list of ' . $prose($names, 'or') . ' items, in which ' . implode('; ', array_map(
            static fn (array $item): string => "a {$item['name']} has " . $inline($item['fields'], $component),
            $items,
        ));
    }
    if ($field['type'] === CONTENT_BLOCK) {
        return $inline($field['fields'], $component);
    }
    $assets = static function () use ($settings): string {
        $what = in_array('video', $settings['allowedKinds'] ?? [], true) ? 'image or video' : 'image';

        return ($settings['maxRelations'] ?? null) === 1 ? "an {$what}" : ($what === 'image' ? 'images' : 'images or videos');
    };

    return match ($field['type']) {
        'craft\\fields\\PlainText' => 'a plain text',
        'craft\\ckeditor\\Field' => 'a formatted text',
        'craft\\fields\\Link' => 'a link',
        'craft\\fields\\Assets' => $assets(),
        'craft\\fields\\Lightswitch' => 'a switch, on or off',
        'craft\\fields\\Dropdown' => 'one of ' . $prose(array_column($settings['options'] ?? [], 'label'), 'or'),
        'craft\\fields\\Number' => 'a number',
        'craft\\fields\\Date' => ($settings['showTime'] ?? false) ? 'a date and a time' : 'a date',
        'craft\\fields\\Entries' => 'entries you choose',
        'craft\\fields\\Addresses' => 'addresses',
        'celo4ever\\fieldslibrary\\fields\\FormField' => 'a form of the forms plugin',
        'celo4ever\\fieldslibrary\\fields\\AnchorField' => 'a word a link jumps to, as #word',
        'celo4ever\\fieldslibrary\\fields\\AnimationField' => 'HTML and CSS',
        'celo4ever\\fieldslibrary\\fields\\EntriesSourceDropdownField' => 'the section whose entries it lists',
        default => strtolower(substr((string) strrchr($field['type'], '\\'), 1)),
    };
};

// Pre:  $fields are a list item's or a group's ContentModel::editorFields()
// Post: returns them on one line: "Label (what it holds, required), …"; a field the layout leaves unnamed is its
//       content alone
$inline = static function (array $fields, string $component) use ($holds): string {
    return implode(', ', array_map(static function (array $field) use ($holds, $component): string {
        $what = $holds($field, $component) . ($field['required'] ? ', required' : '');

        return $field['label'] === null ? $what : "{$field['label']} ({$what})";
    }, $fields));
};

// Pre:  $fields are an entry type's or a global set's ContentModel::editorFields()
// Post: returns the table rows [field, tab, what it holds]: a group the layout leaves unnamed gives its own fields,
//       a group of one unnamed field is that field under the group's label, and a group of several gives each of
//       them as "Group › Field"
$rows = static function (array $fields, string $component, string $prefix = '', ?string $tab = null) use (&$rows, $holds, $cell): array {
    $out = [];
    foreach ($fields as $field) {
        $where = $tab ?? $field['tab'];
        if ($field['type'] === CONTENT_BLOCK) {
            $children = $field['fields'];
            if ($field['label'] === null) {
                $out = [...$out, ...$rows($children, $component, $prefix, $where)];
            } elseif (count($children) === 1 && $children[0]['label'] === null) {
                $out = [...$out, ...$rows([['label' => $field['label']] + $children[0]], $component, $prefix, $where)];
            } else {
                $out = [...$out, ...$rows($children, $component, $prefix . $field['label'] . ' › ', $where)];
            }
            continue;
        }
        $what = ucfirst($holds($field, $component)) . '.';
        if ($field['required']) {
            $what .= ' Required.';
        }
        if ($field['instructions'] !== null) {
            // The CP shows a label in guillemets; the guide writes a label in bold.
            $what .= ' ' . preg_replace('/«([^»]+)»/u', '**$1**', $field['instructions']);
        }
        $out[] = [$cell($prefix . ($field['label'] ?? '')), $cell($where), $cell($what)];
    }

    return $out;
};

// Pre:  $manifest is a component of schemas/manifests.json
// Post: returns the content model kind and uid of what an editor fills in for it (its entry type, else its global
//       set), or null for a style
$source = static function (array $manifest) use ($model): ?array {
    $entryType = $manifest['craft']['entryType'] ?? null;
    if ($entryType !== null && ($uid = $model->uidOf(ContentModel::ENTRY_TYPES, $entryType)) !== null) {
        return [ContentModel::ENTRY_TYPES, $uid];
    }
    $global = $manifest['craft']['global'] ?? null;
    if ($global !== null && ($uid = $model->uidOf(ContentModel::GLOBAL_SETS, explode('.', $global)[0])) !== null) {
        return [ContentModel::GLOBAL_SETS, $uid];
    }

    return null;
};

// Pre:  $nodes is a variant's node tree from schemas/manifests.json
// Post: returns whether it holds a pause control, the marqueeControl fragment's (resources/runtime/HOOKS.md §14)
$moves = static function (array $nodes) use (&$moves): bool {
    foreach ($nodes as $node) {
        if (($node['fragment'] ?? null) === 'marqueeControl' || $moves($node['children'] ?? [])) {
            return true;
        }
    }

    return false;
};

// Pre:  $handle is a component of schemas/manifests.json
// Post: returns whether another component's manifest names it: a style the presets of that one use, not one a site
//       template renders (the Rich text a post's body is shown in)
$used = static fn (string $handle): bool => array_filter($manifests, static fn (array $other, string $h): bool => $h !== $handle && str_contains(json_encode($other, JSON_THROW_ON_ERROR), '"' . $handle . '"'), ARRAY_FILTER_USE_BOTH) !== [];

// Pre:  $manifest is a component of schemas/manifests.json, $list its shipped presets in order
// Post: returns its page's Markdown
$page = static function (string $handle, array $manifest, array $list) use ($model, $count, $rows, $source, $moves, $used): string {
    $name = $manifest['name'];
    $category = $manifest['category'];
    $template = $category === 'styles' && !$used($handle);
    $from = $source($manifest);
    $set = $from !== null && $from[0] === ContentModel::GLOBAL_SETS ? (string) $model->item(ContentModel::GLOBAL_SETS, $from[1])['name'] : null;
    $where = match ($category) {
        'modules' => "It's a module, so editors add it inside a section, in the section's **Modules**. The library ships it with {$count(count($list))}.",
        'sections' => "It's a section, a band of the page that holds its modules, so editors add it to a page's **Sections**. The library ships it with {$count(count($list))}.",
        'globals' => "It's a global, so every page shows it, and editors fill it in under **Globals › {$set}**. The library ships it with {$count(count($list))}.",
        default => $template
            ? "It's a style, a look a template of the site shows its content in. The library ships it with {$count(count($list))}."
            : "It's a style, a look that the presets of other components use. The library ships it with {$count(count($list))}.",
    };

    $md = ["# {$name}", '', (string) ($manifest['description'] ?? ''), '', $where];
    $others = [];
    // What another global set holds: a field of its own, never an attribute read through it (the site's name).
    foreach ($manifest['props'] as $prop) {
        if (preg_match('/^@global:(\w+)\.(\w+)/', (string) ($prop['source'] ?? ''), $m) !== 1) {
            continue;
        }
        $other = (string) $model->uidOf(ContentModel::GLOBAL_SETS, $m[1]);
        $fields = array_column($model->layoutFields(ContentModel::GLOBAL_SETS, $other), 'handle');
        if (($from === null || $other !== $from[1]) && in_array($m[2], $fields, true)) {
            $others[(string) $model->item(ContentModel::GLOBAL_SETS, $other)['name']][] = strtolower((string) $prop['label']);
        }
    }
    foreach ($others as $other => $labels) {
        $last = array_pop($labels);
        $md = [...$md, '', "It also shows what **Globals › {$other}** holds: its " . ($labels === [] ? $last : implode(', ', $labels) . " and {$last}") . '.'];
    }
    $md = [...$md, '', '## Presets', ''];
    $md[] = 'These are the presets the plugin ships. On the docs website each one is drawn live, with the plugin\'s default Brand and sample content.';
    foreach ($list as $preset) {
        $md = [...$md, '', "### {$preset['name']}", ''];
        if ($preset['isDefault']) {
            $md = [...$md, "{$preset['name']} is the default preset. " . match ($category) {
                'globals' => "The {$name} uses it until an editor picks another, and its **Preset** field reads **Default · {$preset['name']}**.",
                'styles' => $template ? "A template that names no {$name} preset of its own shows its content in it." : "A preset that names no {$name} of its own uses it.",
                default => "A new {$name} block uses it until an editor picks another, and its **Preset** field reads **Default · {$preset['name']}**.",
            }, ''];
        }
        if ($handle === 'countdown') {
            $md = [...$md, 'It counts down on its own, with a pause control a visitor presses to stop it and to start it again.', ''];
        } elseif ($moves($manifest['variants'][$preset['variant']]['nodes'] ?? [])) {
            $md = [...$md, 'It moves on its own, with a pause control a visitor presses to stop it. It also stands still while the pointer is over it, and for a visitor who asks for reduced motion, until they press play.', ''];
        }
        if ($manifest['variants'][$preset['variant']]['layer'] ?? false) {
            // Each of the Section's layers is placed and shown its own way: a popup opens over the page, the cursor
            // label follows the mouse.
            $md = [...$md, match ($preset['variant']) {
                'cursor' => 'It draws the label that follows the mouse over a carousel whose **Viewport** has a **Cursor label**. Add one Section on it to **Library · Popups**: [A cursor label](../presets/motion.md#a-cursor-label) shows how.',
                default => 'It opens over the page as a popup, from a link to its section\'s anchor or by its own trigger: after a delay, at a scroll depth or when the visitor leaves the page. [Add a popup](../presets/content-editors.md#add-a-popup) shows how.',
            }, ''];
        }
        $root = (string) ($manifest['variants'][$preset['variant']]['nodes'][0]['id'] ?? '');
        if ($category === 'sections' && ($preset['settings']['nodes'][$root]['style']['position'] ?? null) === 'sticky') {
            // A sticky band shows its modules alone, so its preview, which has none, would be empty.
            $md[] = 'It sticks under the header as the page scrolls, with a shadow while it is stuck, and shows only its modules: it is where a [Table of contents](toc.md) on **Bar** goes. It draws nothing until a module is in it, so it has no preview here.';
            continue;
        }
        $md[] = "<!-- fl:preview {$handle}/{$preset['handle']}" . ($category === 'styles' ? ' specimen' : '') . ' -->';
    }

    if ($from !== null) {
        $md = [...$md, '', '## Fields', '', '| Field | Tab | What it holds |', '| --- | --- | --- |'];
        foreach ($rows($model->editorFields($from[0], $from[1]), $handle) as $row) {
            $md[] = '| ' . implode(' | ', $row) . ' |';
        }
    }

    $md = [...$md, '', '## Use it on a page', ''];
    $md = [...$md, ...match ($category) {
        'modules' => [
            '1. Open the page in **Entries** and, under **Sections**, add a section or open one.',
            "2. In the section's **Modules** tab, click **New entry**, or **Library** on a site with blocks of its own or imports, and choose **{$name}**.",
            '3. Fill in its fields, and choose its look in **Preset**.',
        ],
        'sections' => [
            '1. Open the page in **Entries** and, under **Sections**, click **New section**.',
            "2. Write its heading in the **Content** tab if it has one, and add its blocks in **Modules**.",
            '3. Choose its spacing and look in **Preset**.',
        ],
        'globals' => [
            "1. Open **Globals › {$set}**.",
            '2. Fill in its fields, and choose its look in **Preset**.',
        ],
        default => $template ? [
            'A style isn\'t added to a page. A template of the site renders it with the entry it reads its content from, as the starter\'s post template shows a post\'s body:',
            '',
            '```twig',
            "{{ fl.renderPreset('{$handle}', null, {source: entry}) }}",
            '```',
            '',
            'Without a preset it takes the default one. Pass a preset\'s uid to show another.',
        ] : ['A style isn\'t added to a page. Buttons, links and cards take it in their own presets instead, and [Style presets](../presets/style-presets.md) shows how.'],
    }];

    $md = [...$md, '', '## Change how it looks', ''];
    $follows = match (true) {
        $category === 'styles' && $template => 'Every text a template shows in a preset follows it.',
        $category === 'styles' => 'Every element that takes a preset follows it.',
        default => 'Every block that uses a preset follows it.',
    };
    $layers = array_values(array_filter($manifest['variants'], static fn (array $variant): bool => $variant['layer'] ?? false));
    $md[] = "To change a look, open **Fields Library › Presets › {$name}** and edit one of its presets, or duplicate one to make a look of your own. {$follows} [The presets grid](../presets/grid.md) shows how to duplicate a preset, and [The editor](../presets/editor.md) how to change one.";
    $labels = array_column($layers, 'label');
    $and = static fn (array $words): string => count($words) > 1 ? implode(', ', array_slice($words, 0, -1)) . ' and ' . end($words) : (string) reset($words);
    if (count($labels) === 1) {
        $md = [...$md, '', "Its {$labels[0]} presets have a grid of their own, **{$labels[0]}**, listed right after {$name} in the sidebar."];
    } elseif ($labels !== []) {
        $grids = $and(array_map(static fn (string $label): string => "**{$label}**", $labels));
        $md = [...$md, '', "Its {$and($labels)} presets each have a grid of their own, {$grids}, listed after {$name} in the sidebar."];
    }

    return implode("\n", $md) . "\n";
};

$pages = [];
$overview = ['# All components', '', 'Every block the library ships, with its presets. Open one to see each preset and the fields an editor fills in.'];
foreach (CATEGORIES as $category => [$title, $intro]) {
    $overview = [...$overview, '', "## {$title}", '', $intro, '', '<!-- fl:cards' . ($category === 'styles' ? ' specimen' : '') . ' -->', ''];
    foreach ($manifests as $handle => $manifest) {
        if ($manifest['category'] !== $category) {
            continue;
        }
        $list = $presets[$handle] ?? [];
        $pages["{$handle}.md"] = $page($handle, $manifest, $list);
        $overview[] = "- [{$manifest['name']}]({$handle}.md) — {$count(count($list))}. " . ($manifest['description'] ?? '');
    }
}
$pages['overview.md'] = implode("\n", $overview) . "\n";

$stale = [];
foreach ($pages as $file => $content) {
    if (!is_file("{$dir}/{$file}") || file_get_contents("{$dir}/{$file}") !== $content) {
        $stale[] = $file;
    }
}
$extra = array_values(array_diff(array_map('basename', glob($dir . '/*.md') ?: []), array_keys($pages)));

if ($check) {
    if ($stale !== [] || $extra !== []) {
        fwrite(STDERR, 'The component pages are out of date (' . implode(', ', [...$stale, ...$extra]) . "): run php scripts/build-guide-components.php\n");
        exit(1);
    }
    echo "The component pages are up to date.\n";
    exit(0);
}

if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}
foreach ($pages as $file => $content) {
    file_put_contents("{$dir}/{$file}", $content);
}
foreach ($extra as $file) {
    unlink("{$dir}/{$file}");
}
echo 'Wrote ' . count($pages) . " component pages in docs/guide/components/.\n";
