<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\figma\build\ImportCatalog;

/**
 * An import's preset follows its Figma style option when the option is renamed: the importer keeps the preset's
 * handle and uid (the lock knows the option's variants) and writes the new name in its file, and the lock keeps the
 * names it had before (docs/figma/CONTRACTS.md, figma.lock.json names). The install keeps a stored preset's name
 * (InstallPlanner), so a renamed option reaches the site here.
 *
 * @internal
 */
final class ImportRenames
{
    public const RENAME = 'rename';

    // Pre:  $dir is the directory of the component $component; $report is its presets' install report
    // Post: when $dir holds an import's lock with names {<preset>: [earlier names]}, each stored preset whose name is
    //       one of its earlier names takes its file's name (saved unless $report is a dry run), and $report gets the
    //       item 'rename' with both names, or 'error' when the save is refused; a stored name outside that list is the
    //       one the site gave it in the CP, which stays. Nothing for a component with no lock or no names
    public static function follow(PresetManager $manager, string $dir, string $component, BatchReport $report): void
    {
        $lock = is_file("{$dir}/" . ImportCatalog::LOCK) ? json_decode((string) file_get_contents("{$dir}/" . ImportCatalog::LOCK), true) : null;
        foreach (is_array($lock['names'] ?? null) ? $lock['names'] : [] as $preset => $earlier) {
            $file = is_file("{$dir}/presets/{$preset}.json") ? json_decode((string) file_get_contents("{$dir}/presets/{$preset}.json"), true) : null;
            $stored = is_array($file) && is_string($file['uid'] ?? null) && is_string($file['name'] ?? null) ? $manager->byUid($file['uid']) : null;
            if ($stored === null || $stored->name === $file['name'] || !in_array($stored->name, (array) $earlier, true)) {
                continue;
            }
            $item = ['component' => $component, 'handle' => (string) $preset, 'uid' => $stored->uid, 'reason' => "«{$stored->name}» → «{$file['name']}», as in Figma"];
            $result = $report->dryRun ? null : $manager->save($stored->with(['name' => $file['name']]), "Fields Library: {$component}/{$preset} renamed in Figma");
            $report->add($result === null || $result->ok ? ['action' => self::RENAME] + $item : ['action' => 'error', 'errors' => $result->errors] + $item);
        }
    }
}
