<?php

namespace celo4ever\fieldslibrary\packages;

use celo4ever\fieldslibrary\packages\structure\StructureDocument;
use celo4ever\fieldslibrary\packages\structure\StructureException;
use celo4ever\fieldslibrary\packages\structure\StructurePackage;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ManifestException;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\presets\ShippedPresets;

/**
 * Checks a component package against its contracts (docs/specs/P2-CONTRACTS.md §1.5): its manifest loads; its
 * content-model.json is a content model of the kit's fields that the manifest's Craft binding and every prop's source
 * name; each variant has its template; each preset validates and renders in the editor's preview. Each problem is
 * {code, path, message}, its path the file and the place in it. Pure: what only the site can tell (its kit fields,
 * the handles the package's objects take, the migration) is components/validate's.
 *
 * @internal
 */
final class PackageValidator
{
    /** A Craft handle, as Craft's HandleValidator takes it. */
    private const CRAFT_HANDLE = '/^[a-zA-Z][a-zA-Z0-9_]*$/D';

    private const ENGINES = ['modules', 'sections', 'globals'];

    /** @var array<string, string> Each preset file of the last check() that waits for its Brand => why. */
    private array $waiting = [];

    // Pre:  $render, when given, renders a preset of the package in preview mode (its variant, its settings) and
    //       throws when it cannot; $brandWaiting, when given, is the Brand's rule (SavedBrands::waiting()):
    //       (component, errors, unknown values) => why a preset waits for its Brand, or null
    // Post: the validator checks against $registry, loading manifests with $loader
    public function __construct(
        private readonly Registry $registry,
        private readonly ManifestLoader $loader,
        private readonly ?\Closure $render = null,
        private readonly ?\Closure $brandWaiting = null,
    ) {
    }

    // Pre:  $dir is a package directory, named after its handle
    // Post: returns every problem of the package, [] when it meets every contract, its presets checked only when
    //       $presets and its content model only when $contentModel (a fork's Craft objects are the component's it
    //       replaced, not a content model of its own); when its manifest does not load, its content model is checked on
    //       its own and nothing else
    public function check(string $dir, bool $presets = true, bool $contentModel = true): array
    {
        $this->waiting = [];
        $dir = rtrim($dir, '/');
        $handle = basename($dir);
        $problems = [];
        $definition = null;
        try {
            $definition = $this->loader->load($dir, $this->registry);
        } catch (ManifestException $e) {
            foreach ($e->errors() as $error) {
                $problems[] = self::problem("manifest.{$error['code']}", 'component.php', $error['path'] === 'component.php' ? '' : $error['path'], $error['message']);
            }
        } catch (\Throwable $e) {
            $problems[] = self::problem('manifest.load_failed', 'component.php', '', $e->getMessage());
        }

        $model = null;
        if ($contentModel && !is_file("{$dir}/content-model.json")) {
            $problems[] = self::problem('model.missing', 'content-model.json', '', 'The package has no content model.');
        } elseif ($contentModel) {
            try {
                $model = PackageModel::decode((string) file_get_contents("{$dir}/content-model.json"));
            } catch (\InvalidArgumentException $e) {
                $problems[] = self::problem('model.schema', 'content-model.json', '', $e->getMessage());
            }
        }
        if ($model !== null) {
            $problems = [...$problems, ...self::modelProblems($handle, $model, $definition)];
        }
        if ($definition === null) {
            return $problems;
        }
        foreach ($definition->variantNames() as $variant) {
            if (!is_file("{$dir}/templates/{$variant}.twig")) {
                $problems[] = self::problem('template.missing', "templates/{$variant}.twig", '', "Variant '{$variant}' has no template.");
            }
        }
        $problems = [...$problems, ...$this->structureProblems($dir)];

        return $presets ? [...$problems, ...$this->presetProblems($dir, $definition)] : $problems;
    }

    // Pre:  none
    // Post: returns each preset file of the last check() whose settings failed only as the Brand's rule lets a preset
    //       wait for its Brand => why, by file; those are no problems
    public function waiting(): array
    {
        return $this->waiting;
    }

    // Pre:  $dir is a package folder
    // Post: returns, for a package Structure mode made (its structure.json), a problem per file that differs from what
    //       the document writes (StructurePackage::files()), or one for a document that does not read; [] otherwise
    private function structureProblems(string $dir): array
    {
        if (!is_file("{$dir}/structure.json")) {
            return [];
        }
        try {
            $document = StructureDocument::read(json_decode((string) file_get_contents("{$dir}/structure.json"), true, 512, JSON_THROW_ON_ERROR));
        } catch (StructureException | \JsonException | \TypeError $e) {
            return [self::problem('structure.document', 'structure.json', '', "structure.json does not read: {$e->getMessage()}")];
        }
        $problems = [];
        foreach (StructurePackage::files($document, $this->registry) as $path => $bytes) {
            if (!is_file("{$dir}/{$path}") || (string) file_get_contents("{$dir}/{$path}") !== $bytes) {
                $problems[] = self::problem('structure.drift', $path, '', "{$path} differs from what structure.json writes: change the component in Structure mode, or restore the file from version control.");
            }
        }

        return $problems;
    }

    // Pre:  $model is a decoded content model of package $handle; $definition its manifest, when it loads
    // Post: returns the content model's problems: its keys, every field spec's kit, field, handle and label, every
    //       list declared once, and, with $definition, its Craft binding and every prop's source
    public static function modelProblems(string $handle, array $model, ?ComponentDefinition $definition): array
    {
        $problems = [];
        $add = static function (string $code, string $path, string $message) use (&$problems): void {
            $problems[] = self::problem("model.{$code}", 'content-model.json', $path, $message);
        };
        if (isset($model['component']) && $model['component'] !== $handle) {
            $add('component', 'component', "It names the component '{$model['component']}'; its directory names it '{$handle}'.");
        }
        $engine = $model['engine'] ?? null;
        if (!in_array($engine, self::ENGINES, true)) {
            $add('engine', 'engine', 'The engine is one of ' . implode(', ', self::ENGINES) . '.');
        }
        $owner = ($engine === 'globals') ? 'globalSet' : 'entryType';
        foreach ([$owner, 'presetField'] as $key) {
            self::object($model[$key] ?? null, $key, $add);
        }
        if (array_key_exists('group', $model) && (!is_string($model['group']) || trim($model['group']) === '')) {
            $add('group', 'group', 'The group of the «New» menu is a name.');
        }

        $lists = [];
        foreach (is_array($model['lists'] ?? null) ? $model['lists'] : [] as $i => $list) {
            self::object($list['field'] ?? null, "lists[{$i}].field", $add);
            self::object($list['entryType'] ?? null, "lists[{$i}].entryType", $add);
            if (!is_string($list['prop'] ?? null) || $list['prop'] === '') {
                $add('key', "lists[{$i}].prop", 'A list names its prop.');
            }
            $lists[(string) ($list['field']['handle'] ?? '')] = $i;
        }
        $layouts = ['fields' => is_array($model['fields'] ?? null) ? $model['fields'] : null];
        foreach (is_array($model['lists'] ?? null) ? $model['lists'] : [] as $i => $list) {
            $layouts["lists[{$i}].fields"] = is_array($list['fields'] ?? null) ? $list['fields'] : null;
        }
        $used = [];
        foreach ($layouts as $path => $specs) {
            if ($specs === null) {
                $add('key', $path, 'A layout is a list of field specs.');
                continue;
            }
            $handles = [];
            foreach ($specs as $j => $spec) {
                $at = "{$path}[{$j}]";
                $kit = $spec['kit'] ?? null;
                $field = $spec['field'] ?? null;
                if ($kit === PackageModel::LIST) {
                    if (!isset($lists[(string) $field])) {
                        $add('list', "{$at}.field", "No list in 'lists' has the field '" . (string) $field . "'.");
                    } else {
                        $used[(string) $field] = true;
                    }
                } elseif (!is_string($kit) || !isset(PackageModel::KIT[$kit])) {
                    $add('kit', "{$at}.kit", 'The kit is one of ' . implode(', ', [...array_keys(PackageModel::KIT), PackageModel::LIST]) . '.');
                } elseif ($field !== PackageModel::KIT[$kit]) {
                    $add('kit', "{$at}.field", "A {$kit} is an instance of " . PackageModel::KIT[$kit] . '.');
                }
                $own = $kit === PackageModel::LIST ? $field : ($spec['handle'] ?? null);
                if (!is_string($own) || preg_match(self::CRAFT_HANDLE, $own) !== 1) {
                    $add('handle', $kit === PackageModel::LIST ? "{$at}.field" : "{$at}.handle", 'A field is named by a Craft handle (a letter, then letters, digits or _).');
                } elseif (isset($handles[$own])) {
                    $add('handle', "{$at}.handle", "The handle '{$own}' is taken by another field of the layout.");
                } else {
                    $handles[$own] = true;
                }
                if (!is_string($spec['label'] ?? null) || trim($spec['label']) === '') {
                    $add('key', "{$at}.label", 'A field has a label.');
                }
            }
        }
        foreach ($lists as $field => $i) {
            if (!isset($used[$field])) {
                $add('list', "lists[{$i}]", "The list '{$field}' is in no layout: a field spec of kit 'list' places it.");
            }
        }
        if (array_key_exists('retired', $model)) {
            $live = array_map(static fn (mixed $list): mixed => is_array($list) ? ($list['prop'] ?? null) : null, is_array($model['lists'] ?? null) ? $model['lists'] : []);
            if (!is_array($model['retired']) || !array_is_list($model['retired'])) {
                $add('retired', 'retired', 'The retired lists are a list of {prop} (Structure mode).');
            } else {
                foreach ($model['retired'] as $i => $entry) {
                    $prop = is_array($entry) ? ($entry['prop'] ?? null) : null;
                    if (!is_array($entry) || array_keys($entry) !== ['prop'] || !is_string($prop) || preg_match('/^[a-z][a-zA-Z0-9]*$/D', $prop) !== 1) {
                        $add('retired', "retired[{$i}]", 'A retired list is {prop}, its prop an element id.');
                    } elseif (in_array($prop, $live, true)) {
                        $add('retired', "retired[{$i}].prop", "The list '{$prop}' is live: a live list cannot be retired.");
                    }
                }
            }
        }

        return $definition === null ? $problems : [...$problems, ...self::bindingProblems($model, $definition, $layouts, $lists)];
    }

    // Pre:  as modelProblems(), $definition given; $layouts and $lists are its layouts and lists
    // Post: returns the problems of the manifest's Craft binding against the content model, and of every prop
    //       whose source's first field is no field of its layout (a list's sub-prop reads its nearest list's item)
    private static function bindingProblems(array $model, ComponentDefinition $definition, array $layouts, array $lists): array
    {
        $problems = [];
        $craft = $definition->craft();
        $preset = $model['presetField']['handle'] ?? null;
        if (($model['engine'] ?? null) === 'globals') {
            $expected = ($model['globalSet']['handle'] ?? '') . '.' . $preset;
            if (($craft['global'] ?? null) !== $expected) {
                $problems[] = self::problem('binding.global', 'component.php', 'craft.global', "The content model makes the global '{$expected}'.");
            }
        } else {
            foreach (['entryType' => $model['entryType']['handle'] ?? null, 'presetField' => $preset, 'engine' => $model['engine'] ?? null] as $key => $value) {
                if (($craft[$key] ?? null) !== $value) {
                    $problems[] = self::problem("binding.{$key}", 'component.php', "craft.{$key}", 'The content model says ' . json_encode($value) . '.');
                }
            }
        }

        $fieldsOf = static fn (?array $specs): array => array_map(static fn (array $spec): string => (string) (($spec['kit'] ?? null) === PackageModel::LIST ? $spec['field'] : ($spec['handle'] ?? '')), $specs ?? []);
        $top = $fieldsOf($layouts['fields']);
        $props = $definition->props();
        foreach ($props as $key => $prop) {
            $source = $prop['source'] ?? null;
            if (!is_string($source) || $source === '') {
                continue;
            }
            $parts = explode('.', (string) $key);
            $item = null;
            for ($n = count($parts) - 1; $n >= 1; $n--) {
                $parent = $props[implode('.', array_slice($parts, 0, $n))] ?? null;
                if (($parent['type'] ?? null) === 'blocks') {
                    $item = $lists[(string) ($parent['source'] ?? '')] ?? null;
                    break;
                }
            }
            $available = $item === null ? $top : $fieldsOf($layouts["lists[{$item}].fields"]);
            $field = explode('.', $source, 2)[0];
            if (!in_array($field, $available, true)) {
                $problems[] = self::problem('prop.source', 'component.php', "props.{$key}.source", "No field '{$field}' in the content model" . ($item === null ? '' : " of the list's item") . '.');
            }
        }

        return $problems;
    }

    // Pre:  $definition is the package's manifest
    // Post: returns the problems of its presets: a file that does not read, settings that do not validate unless the
    //       Brand's rule says the preset waits for its Brand (recorded in waiting() instead), a preset that does not
    //       render in the preview
    private function presetProblems(string $dir, ComponentDefinition $definition): array
    {
        $problems = [];
        foreach (ShippedPresets::loadDirs([$dir]) as $entry) {
            $file = 'presets/' . basename($entry['file']);
            if ($entry['errors'] !== []) {
                foreach ($entry['errors'] as $error) {
                    $problems[] = self::problem('preset.file', $file, (string) ($error['path'] ?? ''), (string) $error['message']);
                }
                continue;
            }
            $result = SettingsValidator::validate($definition, (string) $entry['variant'], $entry['settings'], $this->registry);
            $reason = $result->ok() || $this->brandWaiting === null ? null : ($this->brandWaiting)($definition->handle(), array_column($result->errors(), 'message', 'path'), $result->unknownValues());
            if ($reason !== null) {
                $this->waiting[$file] = $reason;
                continue;
            }
            if (!$result->ok()) {
                foreach ($result->errors() as $error) {
                    $problems[] = self::problem("preset.{$error['code']}", $file, "settings.{$error['path']}", $error['message']);
                }
                continue;
            }
            if ($this->render === null) {
                continue;
            }
            try {
                ($this->render)((string) $entry['variant'], $entry['settings']);
            } catch (\Throwable $e) {
                $problems[] = self::problem('render', $file, '', $e->getMessage());
            }
        }

        return $problems;
    }

    // Pre:  $add records a problem
    // Post: a problem is recorded unless $value is {handle, name} with a Craft handle and a name
    private static function object(mixed $value, string $path, \Closure $add): void
    {
        if (!is_array($value) || !is_string($value['handle'] ?? null) || preg_match(self::CRAFT_HANDLE, $value['handle']) !== 1) {
            $add('key', "{$path}.handle", 'It is named by a Craft handle (a letter, then letters, digits or _).');
        }
        if (!is_array($value) || !is_string($value['name'] ?? null) || trim($value['name']) === '') {
            $add('key', "{$path}.name", 'It has a name.');
        }
    }

    // Pre:  none
    // Post: returns the problem {code, path, message}, its path '<file>' or '<file>: <place>'
    private static function problem(string $code, string $file, string $place, string $message): array
    {
        return ['code' => $code, 'path' => $place === '' ? $file : "{$file}: {$place}", 'message' => $message];
    }
}
