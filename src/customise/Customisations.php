<?php

namespace celo4ever\fieldslibrary\customise;

/**
 * How the site customises each component (P2-CONTRACTS §1.6), the one reading components/check prints and the CP marks:
 * - own: a site package no other source has (made by components/create);
 * - detached: an import figma/detach made the site's own (its origin record, figma\build\ImportCatalog::originOf());
 * - fork: a site package that takes the handle of another source's component (components/fork);
 * - wrapped, ejected, override: a variant's template replaced by a site file under templates/_fl/: one that extends
 *   its original through _fl-original, one components/eject copied, one with no record of its original.
 * A site copy of a shared fragment (_fl/_fragments) is an override every component that includes it renders.
 * A finding is 'changed' (the original moved on since the copy, with the two files to diff) or 'problem' (something
 * to fix: an undeclared block, an element the copy no longer renders, a copy with no record). Pure: files are read
 * through the closures given.
 *
 * @internal
 */
final class Customisations
{
    public const MARKS = ['own', 'detached', 'fork', 'ejected', 'wrapped', 'override'];

    /** The overrides key of the shared fragments (templates/_fl/_fragments/*.twig), which every component includes. */
    public const FRAGMENTS = '_fragments';

    // Pre:  $components maps each handle to {dir (its winning folder), replaced (the folder of the source it replaced,
    //       or null), site (its winning folder is a site package), import (it is an import), detached (it is an import
    //       figma/detach made the site's own), blocks (variant => declared blocks)}; $overrides maps handle => variant => {path, text} of the site's templates/_fl files;
    //       $records is Originals::read() of $originalsRoot; $read returns a file's text or null; $list returns the
    //       relative paths of the files under a folder
    // Post: returns handle => {marks, variants (mark => variants), originalChanged, findings: [{kind, message, diff}]}
    //       for every customised handle, sorted by handle; diff is [the original as copied, the original now] or null
    public static function of(array $components, array $overrides, array $records, string $originalsRoot, \Closure $read, \Closure $list): array
    {
        $handles = array_unique([
            ...array_keys(array_filter($components, static fn (array $c): bool => $c['site'] && !$c['import'])),
            ...array_map('strval', array_keys($overrides)),
            ...array_map('strval', array_keys($records)),
        ]);
        sort($handles);
        $out = [];
        foreach ($handles as $handle) {
            $out[$handle] = self::one($handle, $components[$handle] ?? null, $overrides[$handle] ?? [], $records[$handle] ?? null, rtrim($originalsRoot, '/') . "/{$handle}", $read, $list);
        }

        return $out;
    }

    // Pre:  as of(), for one handle; $originals is its folder of originals
    // Post: returns of()'s entry for $handle
    private static function one(string $handle, ?array $component, array $overrides, ?array $stored, string $originals, \Closure $read, \Closure $list): array
    {
        $marks = [];
        $findings = [];
        $changed = false;
        $record = $stored['record'] ?? null;
        $copied = $stored['files'] ?? [];
        $problem = static function (string $message) use (&$findings): void {
            $findings[] = ['kind' => 'problem', 'message' => $message, 'diff' => null];
        };
        if ($handle === self::FRAGMENTS) {
            foreach ($overrides as $name => $override) {
                $marks['override'][] = (string) $name;
                $problem("{$override['path']} replaces a shared fragment every component that includes it renders, with no record of its original: nothing tells when the plugin's changes.");
            }
            $overrides = [];
        } elseif ($component === null) {
            $problem("No component '{$handle}' is installed: its site files render nothing.");
        } elseif ($component['site'] && !$component['import'] && ($component['detached'] ?? false)) {
            $marks['detached'] = [];
        } elseif ($component['site'] && !$component['import']) {
            // A package Structure mode made (its structure.json) is own, its files written from that document.
            $marks['own'] = ($component['structure'] ?? false) ? ['structure'] : [];
            if ($component['replaced'] !== null) {
                unset($marks['own']);
                $marks['fork'] = [];
                if (($record['kind'] ?? null) !== Originals::FORK) {
                    $problem("The site package takes the handle of the component in {$component['replaced']}, with no original recorded: nothing can tell what changed in it since.");
                } else {
                    foreach (self::forkChanges($copied, $component['replaced'], $originals, $read, $list) as $finding) {
                        $findings[] = $finding;
                        $changed = true;
                    }
                }
            }
        }
        foreach ($overrides as $variant => $override) {
            $variant = (string) $variant;
            $original = $component === null ? null : rtrim($component['dir'], '/') . "/templates/{$variant}.twig";
            if (TemplateText::extends($override['text']) === "_fl-original/{$handle}/templates/{$variant}.twig") {
                $marks['wrapped'][] = $variant;
                $declared = $component['blocks'][$variant] ?? [];
                $undeclared = array_values(array_diff(TemplateText::blocks($override['text']), $declared));
                if ($undeclared !== []) {
                    $problem("{$override['path']} fills blocks its original does not declare: " . implode(', ', $undeclared) . ' (declared: ' . ($declared === [] ? 'none' : implode(', ', $declared)) . ').');
                }
            } elseif (($record['kind'] ?? null) === Originals::EJECT && in_array($variant, $record['variants'] ?? [], true)) {
                $marks['ejected'][] = $variant;
                $now = $original === null ? null : $read($original);
                if ($now === null) {
                    $problem("{$override['path']}: its original {$original} is gone.");
                    continue;
                }
                if (($copied["templates/{$variant}.twig"] ?? null) !== $now) {
                    $changed = true;
                    $findings[] = ['kind' => 'changed', 'message' => "The original of {$override['path']} changed since it was ejected.", 'diff' => ["{$originals}/templates/{$variant}.twig", $original]];
                }
                $missing = array_values(array_diff(TemplateText::nodeIds($now), TemplateText::nodeIds($override['text'])));
                if ($missing !== []) {
                    $problem("{$override['path']} renders no " . implode(', ', $missing) . ' of its original: the editor cannot select them.');
                }
            } else {
                $marks['override'][] = $variant;
                $problem("{$override['path']} has no record of its original: make it a wrap (components/wrap) or eject the original again.");
            }
        }
        if (($record['kind'] ?? null) === Originals::EJECT) {
            foreach (array_diff($record['variants'] ?? [], array_map('strval', array_keys($overrides))) as $variant) {
                $problem("The ejected copy of {$handle} · {$variant} is gone: delete its original under {$originals}.");
            }
        }

        $ordered = array_values(array_filter(self::MARKS, static fn (string $mark): bool => array_key_exists($mark, $marks)));

        return [
            'marks' => $ordered,
            'variants' => array_filter($marks, static fn (array $variants): bool => $variants !== []),
            'originalChanged' => $changed,
            'findings' => $findings,
        ];
    }

    // Pre:  $entry is of()'s entry of a component, or null when it is not customised
    // Post: returns the CP's summary of it, {marks, variants, originalChanged}, or null
    public static function summary(?array $entry): ?array
    {
        return $entry === null ? null : ['marks' => $entry['marks'], 'variants' => $entry['variants'], 'originalChanged' => $entry['originalChanged']];
    }

    // Pre:  $entry is of()'s entry of a component, or null; $variant is the variant a preset of it renders
    // Post: returns the sentence the preset editor shows about what renders the preset instead of, or around, the
    //       component's own template ($variant's site template, a fork), and whether its original changed since; null
    //       when the component's own template renders it (own components included: their template is the site's)
    public static function notice(?array $entry, string $variant): ?string
    {
        $marks = $entry['variants'] ?? [];
        $sentence = match (true) {
            in_array($variant, $marks['ejected'] ?? [], true) => "The site's copy of this template renders it (templates/_fl, ejected): edit the markup there.",
            in_array($variant, $marks['wrapped'] ?? [], true) => 'A site template wraps this template (templates/_fl): the preview shows what it adds.',
            in_array($variant, $marks['override'] ?? [], true) => 'A site template replaces this template (templates/_fl), with no record of its original.',
            in_array('fork', $entry['marks'] ?? [], true) => "This component is the site's fork of the library's: its templates and presets are the site's to edit.",
            default => null,
        };
        if ($sentence === null) {
            return null;
        }

        return ($entry['originalChanged'] ?? false) ? "{$sentence} Its original changed since: run php craft fields-library/components/check." : $sentence;
    }

    // Pre:  $copied are a fork's originals as copied (relative path => text); $replaced is the folder of the component
    //       it replaced; $originals the fork's folder of originals
    // Post: returns a 'changed' finding per file of the original that changed, was added or was removed since the fork
    private static function forkChanges(array $copied, string $replaced, string $originals, \Closure $read, \Closure $list): array
    {
        $findings = [];
        $now = $list($replaced);
        foreach (array_unique([...array_keys($copied), ...$now]) as $path) {
            $path = (string) $path;
            $current = in_array($path, $now, true) ? $read(rtrim($replaced, '/') . "/{$path}") : null;
            $base = $copied[$path] ?? null;
            if ($base === $current) {
                continue;
            }
            $what = $base === null ? 'was added to' : ($current === null ? 'was removed from' : 'changed in');
            $findings[] = ['kind' => 'changed', 'message' => "{$path} {$what} the original since the fork.", 'diff' => $base !== null && $current !== null ? ["{$originals}/{$path}", rtrim($replaced, '/') . "/{$path}"] : null];
        }

        return $findings;
    }
}
