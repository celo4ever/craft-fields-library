<?php

namespace celo4ever\fieldslibrary\figma\build;

use celo4ever\fieldslibrary\figma\toolkit\Artifact;

/**
 * An import made the site's own (figma/detach): the headers Build wrote over its manifest and templates, which tell
 * to correct it through overrides.json and rebuild, say instead where it came from and that its files are now the
 * site's to edit. A header someone already rewrote is left as it is. Its lock goes, so the importer stops rebuilding
 * it, and a record of the Figma file it came from takes its place (ImportCatalog::ORIGIN, figma-origin@1), so the CP
 * still lists it as imported. manifest(), template() and origin() are pure; apply() writes them.
 *
 * @internal
 */
final class Detach
{
    public const ORIGIN_SCHEMA = 'figma-origin@1';

    // Pre:  $php is the manifest of import $handle; $source is its lock's source (fileKey, nodeId); $date is today
    // Post: returns $php with its leading comment saying it was imported from Figma and detached on $date; $php as it
    //       is when it does not open with Build's comment
    public static function manifest(string $php, string $handle, array $source, string $date): string
    {
        $header = sprintf(
            '%s: a component of this site, imported from Figma (file %s node %s) and detached from its import on %s with `php craft fields-library/figma/detach %s`: its files are the site\'s to edit, and the importer no longer rebuilds it. Check it with `php craft fields-library/components/validate %s`; after a change to content-model.json, write its migration with `php craft fields-library/components/migration %s`.',
            $handle, $source['fileKey'] ?? '?', $source['nodeId'] ?? '?', $date, $handle, $handle, $handle,
        );
        $comment = implode("\n", array_map(static fn (string $line): string => '// ' . $line, explode("\n", wordwrap($header, 104, "\n", true))));
        if (preg_match('/\A<\?php\n\n((?:\/\/[^\n]*\n)+)/', $php, $m) !== 1 || !str_contains((string) preg_replace('/\n\/\/ ?/', ' ', $m[1]), 'imported from Figma by the Fields Library importer')) {
            return $php;
        }

        return "<?php\n\n{$comment}\n" . substr($php, strlen($m[0]));
    }

    // Pre:  $twig is a template of import $handle; $source and $date as manifest()'s
    // Post: returns $twig with the first paragraph of its header saying it was imported from Figma and detached on
    //       $date; $twig as it is when its header is not Build's
    public static function template(string $twig, string $handle, array $source, string $date): string
    {
        if (preg_match('/\A\{#-\n  \S+ · ([a-z0-9-]+)\. Imported from Figma \(file [^\n]*\n(?:  [^\n]+\n)*\n/', $twig, $m) !== 1) {
            return $twig;
        }
        $text = "{$handle} · {$m[1]}. Imported from Figma (file " . ($source['fileKey'] ?? '?') . ' node ' . ($source['nodeId'] ?? '?') . ") and detached from its import on {$date}: the site's to edit; the importer no longer rebuilds it.";
        $paragraph = implode("\n", array_map(static fn (string $line): string => '  ' . $line, explode("\n", wordwrap($text, 110, "\n", true))));

        return "{#-\n{$paragraph}\n\n" . substr($twig, strlen($m[0]));
    }

    // Pre:  $source is the lock's source of import $handle (fileKey, fileName, nodeId); $date is the day it is detached
    // Post: returns its figma-origin@1 record: the Figma file and node it came from, and $date
    public static function origin(string $handle, array $source, string $date): array
    {
        return [
            'schema' => self::ORIGIN_SCHEMA,
            'handle' => $handle,
            'source' => ['fileKey' => (string) ($source['fileKey'] ?? ''), 'fileName' => (string) ($source['fileName'] ?? ''), 'nodeId' => (string) ($source['nodeId'] ?? '')],
            'detachedAt' => $date,
        ];
    }

    // Pre:  $dir is the package directory of import $handle, holding its component.php and templates; $source and $date
    //       as origin()'s, $source read from its lock (ImportCatalog::sourceOf()), so the record names the file
    // Post: its manifest and templates carry the detached headers (manifest(), template()), ImportCatalog::ORIGIN holds
    //       origin(), and its lock and overrides.json are gone; returns the files it deleted, in that order
    public static function apply(string $dir, string $handle, array $source, string $date): array
    {
        file_put_contents("{$dir}/component.php", self::manifest((string) file_get_contents("{$dir}/component.php"), $handle, $source, $date));
        foreach (glob("{$dir}/templates/*.twig") ?: [] as $template) {
            file_put_contents($template, self::template((string) file_get_contents($template), $handle, $source, $date));
        }
        Artifact::write("{$dir}/" . ImportCatalog::ORIGIN, self::origin($handle, $source, $date));
        $deleted = [];
        foreach ([ImportCatalog::LOCK, 'overrides.json'] as $file) {
            if (is_file("{$dir}/{$file}")) {
                unlink("{$dir}/{$file}");
                $deleted[] = $file;
            }
        }

        return $deleted;
    }
}
