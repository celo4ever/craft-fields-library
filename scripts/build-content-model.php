<?php

// Host CLI: writes src/install/content-model.json, the content model a fresh install creates
// (docs/specs/P5-INSTALL.md §2), from the reference site's config/project YAML.
// Usage: php scripts/build-content-model.php [<config/project dir>] [--check]
//   <config/project dir> defaults to the site that holds this plugin under plugins/fields-library.
//   --check writes nothing and exits 1 when the bundled file differs from what would be written.
//
// The model is the closure of ROOT_ENTRY_TYPES and ROOT_GLOBAL_SETS (each layout's fields, each
// ContentBlock's fields, each Matrix field's entry types), without the v1 leftovers of
// docs/internal/records/P5-INVENTORY.md D14 (owner answer Q5: deleted from the reference site by a C2 migration),
// without the fields of other plugins and without layout elements whose field no longer exists.
//
// A fresh install can create only the field types the plugin requires: Craft's own (CKEditor's included) and its
// own. A field of another plugin the reference site added to the model's layouts (SEOmatic's SEO Settings, which a
// site builder puts on the page types) stays the site's: its element leaves the layout. So does a field of the site's
// own, which the kit's naming tells apart: every kit field's handle starts with KIT_FIELD_PREFIX (the reference site's
// Header field on its pages, headerPreset, is its own). A tab with no element left leaves too, so a fresh install
// never shows an empty tab.

use celo4ever\fieldslibrary\install\ContentModel;
use celo4ever\fieldslibrary\packages\PackageModel;
use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

const ROOT_ENTRY_TYPES = ['fl_engine_module', 'fl_post'];
const ROOT_GLOBAL_SETS = ['fl_global_nav', 'fl_footer', 'fl_company', 'fl_popups'];
const VOLUME_HANDLE = 'global';
const EXCLUDED_FIELDS = ['fl_brands_versions', 'fl_date', 'fl_footer_versions', 'fl_footer_privacy_style', 'fl_nav_alignment'];
const EXCLUDED_ENTRY_TYPES = ['fl_brands_one_column', 'fl_brands_two_column', 'fl_brands_three_column', 'fl_feature_1', 'home'];
const EXCLUDED_ELEMENTS = ['fl_footer' => ['fl_show_social', 'fl_show_column', 'fl_show_social_privacy']];
const BUNDLED_TYPE_PREFIXES = ['craft\\', 'celo4ever\\fieldslibrary\\'];
const KIT_FIELD_PREFIX = 'fl_';
// Editorial kit fields translate per site on fresh multi-site installs; structural fields keep 'none'.
const EDITORIAL_SITE_FIELDS = ['fl_category', 'fl_excerpt', 'fl_form', 'fl_inline_text', 'fl_link', 'fl_simpleLabel', 'fl_simple_rich_text', 'fl_simple_url'];

// Pre:  $message describes why the build stops
// Post: prints it to stderr and exits with status 1
$fail = static function (string $message): never {
    fwrite(STDERR, $message . "\n");
    exit(1);
};

$args = array_slice($argv, 1);
$check = in_array('--check', $args, true);
$args = array_values(array_filter($args, static fn (string $a): bool => $a !== '--check'));
$configDir = rtrim($args[0] ?? dirname($root, 2) . '/config/project', '/');
if (!is_dir($configDir)) {
    $fail("No config/project directory at {$configDir}.");
}

// Pre:  $dir is a config/project sub-directory of <handle>--<uid>.yaml files
// Post: returns uid => parsed item, sorted by handle
$load = static function (string $dir) use ($fail): array {
    $items = [];
    foreach (glob($dir . '/*.yaml') ?: [] as $file) {
        if (preg_match('/--([0-9a-f-]{36})\.yaml$/', $file, $m) !== 1) {
            $fail("Unexpected file name {$file}.");
        }
        $items[$m[1]] = Yaml::parseFile($file);
    }
    uasort($items, static fn (array $a, array $b): int => strcmp((string) $a['handle'], (string) $b['handle']));

    return $items;
};

$fields = $load($configDir . '/fields');
$entryTypes = $load($configDir . '/entryTypes');
$globalSets = $load($configDir . '/globalSets');
$volumes = $load($configDir . '/volumes');

$fields = array_filter($fields, static fn (array $f): bool => !in_array($f['handle'], EXCLUDED_FIELDS, true));
foreach ($fields as $uid => $field) {
    $type = (string) ($field['type'] ?? '');
    if (array_filter(BUNDLED_TYPE_PREFIXES, static fn (string $prefix): bool => str_starts_with($type, $prefix)) === []) {
        fwrite(STDOUT, sprintf("  leave %s: another plugin's field (%s)\n", $field['handle'], $type));
        unset($fields[$uid]);
    } elseif (!str_starts_with((string) $field['handle'], KIT_FIELD_PREFIX)) {
        fwrite(STDOUT, sprintf("  leave %s: the site's own field\n", $field['handle']));
        unset($fields[$uid]);
    } elseif (in_array((string) $field['handle'], EDITORIAL_SITE_FIELDS, true)) {
        $fields[$uid]['translationMethod'] = 'site';
    }
}
$entryTypes = array_filter($entryTypes, static fn (array $e): bool => !in_array($e['handle'], EXCLUDED_ENTRY_TYPES, true));

// The site's component packages, its imports and its own components, ship their entry type (a global's global set),
// PresetField and list fields (each list's Matrix and item entry type) in their own package (fields-library/
// components/<handle>/content-model.json, docs/specs/P2-CONTRACTS.md §1.5), not in the plugin's bundled model: they leave
// it, and so does their place in a Matrix field. A package's uids are the ones its content model gives or derives
// (PackageModel::read()).
$packagedTypes = [];
$packagedFields = [];
$packagedSets = [];
foreach (glob(dirname($configDir, 2) . '/fields-library/components/*/content-model.json') ?: [] as $file) {
    try {
        $package = PackageModel::read(dirname($file));
    } catch (InvalidArgumentException $e) {
        $fail("Unreadable component package content model {$file}: {$e->getMessage()}");
    }
    $owner = $package['entryType']['uid'] ?? $package['globalSet']['uid'] ?? null;
    if (!is_string($owner)) {
        $fail("Component package content model {$file} has no entry type or global set.");
    }
    if (isset($package['globalSet'])) {
        $packagedSets[] = $owner;
    } else {
        $packagedTypes[] = $owner;
    }
    $packagedFields[] = $package['presetField']['uid'];
    foreach ($package['lists'] ?? [] as $list) {
        $packagedTypes[] = $list['entryType']['uid'];
        $packagedFields[] = $list['field']['uid'];
    }
}
$entryTypes = array_diff_key($entryTypes, array_flip($packagedTypes));
$fields = array_diff_key($fields, array_flip($packagedFields));
$globalSets = array_diff_key($globalSets, array_flip($packagedSets));
foreach ($fields as $uid => $field) {
    if (is_array($field['settings']['entryTypes'] ?? null)) {
        $fields[$uid]['settings']['entryTypes'] = array_values(array_filter(
            $field['settings']['entryTypes'],
            static fn (mixed $ref): bool => !in_array(ContentModel::unpack($ref)['uid'] ?? $ref, $packagedTypes, true),
        ));
    }
}

// Pre:  $item has unpacked fieldLayouts (an entry type or a global set); $dropHandles are handle overrides
// Post: returns $item without the layout elements whose field is missing from $fields or whose handle
//       override is in $dropHandles, and without a tab that holds no element; prints each removal
$strip = static function (array $item, array $dropHandles) use ($fields): array {
    foreach ($item['fieldLayouts'] ?? [] as $layoutUid => $layout) {
        foreach ($layout['tabs'] ?? [] as $t => $tab) {
            $kept = [];
            foreach ($tab['elements'] ?? [] as $element) {
                $fieldUid = $element['fieldUid'] ?? null;
                if (is_string($fieldUid) && (!isset($fields[$fieldUid]) || in_array($element['handle'] ?? null, $dropHandles, true))) {
                    fwrite(STDOUT, sprintf("  drop %s: element %s (field %s)\n", $item['handle'], $element['handle'] ?? '-', $fieldUid));
                    continue;
                }
                $kept[] = $element;
            }
            if ($kept === []) {
                fwrite(STDOUT, sprintf("  drop %s: tab %s, empty\n", $item['handle'], $tab['name'] ?? '-'));
                unset($item['fieldLayouts'][$layoutUid]['tabs'][$t]);
                continue;
            }
            $item['fieldLayouts'][$layoutUid]['tabs'][$t]['elements'] = $kept;
        }
        if (isset($item['fieldLayouts'][$layoutUid]['tabs'])) {
            $item['fieldLayouts'][$layoutUid]['tabs'] = array_values($item['fieldLayouts'][$layoutUid]['tabs']);
        }
    }

    return $item;
};
foreach ($entryTypes as $uid => $entryType) {
    $entryTypes[$uid] = $strip($entryType, []);
}
foreach ($globalSets as $uid => $globalSet) {
    $globalSets[$uid] = $strip($globalSet, EXCLUDED_ELEMENTS[$globalSet['handle']] ?? []);
}

$volume = null;
foreach ($volumes as $uid => $item) {
    if ($item['handle'] === VOLUME_HANDLE) {
        $volume = ['uid' => $uid, 'handle' => $item['handle'], 'name' => $item['name'], 'fs' => $item['fs']];
    }
}
if ($volume === null) {
    $fail("No '" . VOLUME_HANDLE . "' volume in {$configDir}/volumes.");
}

try {
    $everything = ContentModel::fromArray(['volume' => $volume, 'fields' => $fields, 'entryTypes' => $entryTypes, 'globalSets' => $globalSets]);
} catch (\InvalidArgumentException $e) {
    $fail('The reference content model is inconsistent: ' . $e->getMessage());
}

$deps = $everything->dependencies();
$keep = [];
$queue = [];
foreach (ROOT_ENTRY_TYPES as $handle) {
    $uid = $everything->uidOf(ContentModel::ENTRY_TYPES, $handle) ?? $fail("No root entry type {$handle}.");
    $queue[] = ContentModel::ENTRY_TYPES . ':' . $uid;
}
foreach (ROOT_GLOBAL_SETS as $handle) {
    $uid = $everything->uidOf(ContentModel::GLOBAL_SETS, $handle) ?? $fail("No root global set {$handle}.");
    $queue[] = ContentModel::GLOBAL_SETS . ':' . $uid;
}
// Every kit field ships, whether or not a bundled layout uses it: a package's content model names them, and a new
// site must have each one (PackageModel::KIT).
foreach (array_unique(array_values(PackageModel::KIT)) as $handle) {
    $uid = $everything->uidOf(ContentModel::FIELDS, $handle) ?? $fail("No kit field {$handle}.");
    $queue[] = ContentModel::FIELDS . ':' . $uid;
}
while ($queue !== []) {
    $key = array_shift($queue);
    if (isset($keep[$key])) {
        continue;
    }
    $keep[$key] = true;
    array_push($queue, ...$deps[$key]);
}

$model = ['volume' => $volume];
foreach (ContentModel::KINDS as $kind) {
    $model[$kind] = [];
    foreach ($everything->items($kind) as $uid => $item) {
        if (isset($keep["{$kind}:{$uid}"])) {
            $model[$kind][$uid] = $item;
        }
    }
}

try {
    $built = ContentModel::fromArray($model);
} catch (\InvalidArgumentException $e) {
    $fail('The built content model is inconsistent: ' . $e->getMessage());
}

$json = json_encode($model, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) . "\n";
foreach (ContentModel::KINDS as $kind) {
    $handles = array_map(static fn (array $item): string => $item['handle'], $built->items($kind));
    fwrite(STDOUT, sprintf("%s (%d): %s\n", $kind, count($handles), implode(' ', $handles)));
}

if ($check) {
    $current = is_file(ContentModel::FILE) ? file_get_contents(ContentModel::FILE) : '';
    if ($current !== $json) {
        $fail(ContentModel::FILE . ' is out of date.');
    }
    fwrite(STDOUT, ContentModel::FILE . " is up to date.\n");
    exit(0);
}
if (file_put_contents(ContentModel::FILE, $json) !== strlen($json)) {
    $fail('Cannot write ' . ContentModel::FILE . '.');
}
fwrite(STDOUT, 'Wrote ' . ContentModel::FILE . "\n");
