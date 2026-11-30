<?php

namespace celo4ever\fieldslibrary\customise;

/**
 * The originals the site's copies were made from (P2-CONTRACTS §1.6): fields-library/originals/<component>/ holds each
 * file components/eject or components/fork copied, as it was then, at its path in the component's folder, and
 * original.json, the record: {schema, component, kind (eject|fork), variants (an eject's), from, pluginVersion,
 * schemaVersion, copiedAt}. components/check compares them with the originals as they are now. The folder is no
 * template root and no Tailwind source, so nothing renders from it.
 *
 * @internal
 */
final class Originals
{
    public const SCHEMA = 'fields-library-original@1';

    public const RECORD = 'original.json';

    public const EJECT = 'eject';

    public const FORK = 'fork';

    // Pre:  $root is the originals folder
    // Post: returns component => {record, files: relative path => text} for every readable record under $root,
    //       sorted by component; a folder without a readable record is left out
    public static function read(string $root): array
    {
        $out = [];
        foreach (glob(rtrim($root, '/') . '/*/' . self::RECORD) ?: [] as $file) {
            $record = json_decode((string) file_get_contents($file), true);
            if (!is_array($record) || ($record['schema'] ?? null) !== self::SCHEMA || !is_string($record['component'] ?? null)) {
                continue;
            }
            $dir = dirname($file);
            $files = [];
            foreach (self::filesIn($dir) as $path) {
                if ($path !== self::RECORD) {
                    $files[$path] = (string) file_get_contents("{$dir}/{$path}");
                }
            }
            $out[$record['component']] = ['record' => $record, 'files' => $files];
        }
        ksort($out);

        return $out;
    }

    // Pre:  $root is the originals folder; $files are relative path => text of the originals copied now; $meta holds
    //       from, pluginVersion, schemaVersion and copiedAt
    // Post: originals/<component>/ holds $files and the record of kind $kind; an eject's variants join the ones an
    //       earlier eject of the same component recorded
    public static function write(string $root, string $component, string $kind, array $files, array $variants, array $meta): void
    {
        $dir = rtrim($root, '/') . "/{$component}";
        $previous = self::read($root)[$component]['record'] ?? null;
        $variants = $kind === self::EJECT ? array_values(array_unique([...($previous['variants'] ?? []), ...$variants])) : [];
        foreach ($files as $path => $text) {
            if (!is_dir(dirname("{$dir}/{$path}"))) {
                mkdir(dirname("{$dir}/{$path}"), 0775, true);
            }
            file_put_contents("{$dir}/{$path}", $text);
        }
        $record = ['schema' => self::SCHEMA, 'component' => $component, 'kind' => $kind, 'variants' => $variants] + $meta;
        file_put_contents("{$dir}/" . self::RECORD, json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
    }

    // Pre:  none
    // Post: returns the paths, relative to $dir and sorted, of every file under it ([] when it does not exist)
    public static function filesIn(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $item) {
            if ($item->isFile()) {
                $files[] = substr($item->getPathname(), strlen(rtrim($dir, '/')) + 1);
            }
        }
        sort($files);

        return $files;
    }
}
