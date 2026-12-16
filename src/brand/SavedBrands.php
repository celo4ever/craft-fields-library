<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\controls\TokenSets;

/**
 * The Brands a site keeps aside in fields-library/brands/ (docs/specs/P4-BRAND.md §9), read for what they declare: the
 * tokens of each one loaded from a Figma file. While another Brand is active, a preset whose values are those tokens is
 * «Brand not active», not wrong: the style presets made from that system's button and link sets, and every import of
 * it, compile again once its Brand is loaded. Pure but read().
 *
 * @internal
 */
final class SavedBrands
{
    public const DIR = '@root/fields-library/brands';

    // Pre:  $dir is a directory path
    // Post: returns file name => decoded content of every *.json file in $dir, by name; a file that does not decode
    //       is left out; [] when $dir does not exist
    public static function read(string $dir): array
    {
        $files = [];
        foreach (is_dir($dir) ? (glob(rtrim($dir, '/') . '/*.json') ?: []) : [] as $path) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $files[basename($path)] = $decoded;
            }
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    // Pre:  $files maps a Brand file's name to its decoded content (read()); $activeFileKey is the Figma file the
    //       active Brand was loaded from, or null
    // Post: returns token => {file, fileName, fileKey} for every registry token (TokenSets::fromBrand()) of each Brand
    //       file loaded from another Figma file than $activeFileKey; the first file by name naming a token keeps it; a
    //       file that is no Brand file, or was loaded from no Figma file, adds none
    public static function inactiveTokens(array $files, ?string $activeFileKey): array
    {
        $tokens = [];
        foreach ($files as $name => $file) {
            $model = BrandFile::read($file)['model'];
            $source = $model['source'] ?? null;
            if ($source === null || $source['fileKey'] === $activeFileKey) {
                continue;
            }
            $from = ['file' => (string) $name, 'fileName' => $source['fileName'], 'fileKey' => $source['fileKey']];
            foreach (TokenSets::fromBrand($model) as $list) {
                foreach ($list as $token) {
                    $tokens[$token] ??= $from;
                }
            }
        }

        return $tokens;
    }

    // Pre:  $importInactive(component) returns why an import's Brand is not active (ImportCatalog::brandInactive()), or
    //       null; $inactive is inactiveTokens()'s
    // Post: returns the one rule every place that meets a preset's failures asks (css/export, the Brand page,
    //       presets/install, components/validate, the editor), (component, errors, unknown) => why the preset waits for
    //       its Brand, or null: its component's import first, whatever failed, then reason()
    public static function waiting(\Closure $importInactive, array $inactive): \Closure
    {
        return static fn (string $component, array $errors, array $unknown): ?string => $importInactive($component) ?? self::reason($errors, $unknown, $inactive);
    }

    // Pre:  $errors are a preset's failures => message, keyed by where each failed: a node (NodeClasses::errors()) or a
    //       settings path (ValidationOutcome::errors()); $unknown, keyed the same, the value the registry lacks where
    //       one failed on an unknown value (NodeClasses::unknownValues(), ValidationOutcome::unknownValues());
    //       $inactive is inactiveTokens()'s
    // Post: returns why the preset's Brand is not active, naming the saved Brand files, when every failure is a token
    //       of a saved Brand that is not active; null when one failed otherwise, or none failed
    public static function reason(array $errors, array $unknown, array $inactive): ?string
    {
        $files = [];
        foreach (array_keys($errors) as $id) {
            $value = $unknown[$id] ?? null;
            if ($value === null || !isset($inactive[$value])) {
                return null;
            }
            $files[$inactive[$value]['file']] = $inactive[$value];
        }
        if ($files === []) {
            return null;
        }
        $named = implode(', ', array_map(static fn (array $from): string => "{$from['file']} (“{$from['fileName']}”, {$from['fileKey']})", array_values($files)));

        return "its values are tokens of the Brand saved in {$named}, whose Figma file is not the active Brand's.";
    }
}
