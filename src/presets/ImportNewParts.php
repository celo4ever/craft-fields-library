<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\figma\build\ImportCatalog;

/**
 * An import's preset the site edited takes the parts a rebuild added since it was saved (docs/figma/CONTRACTS.md §6).
 * The install skips an edited preset whole (InstallPlanner), so a part its import gained later would render with no
 * look. The lock's since names the build each later part came in, and a stored preset's settingsVersion the build its
 * last save stamped (figma\build\NodeHistory): a part above it is one the preset never saw, so it takes that part's
 * values from its own preset file and keeps every value it holds.
 *
 * A node absent from the settings alone cannot tell a new part: the canonical form drops a node a site cleared. A
 * preset with no file of its own (one the CP duplicated) records none to take the part from: it is listed, never
 * written.
 *
 * @internal
 */
final class ImportNewParts
{
    public const COMPLETE = 'complete';
    public const INCOMPLETE = 'incomplete';

    // Pre:  $stored is a stored preset's settings, saved at settings version $from; $since is its import lock's since
    //       (node id => the version it came in)
    // Post: returns the ids of $since above $from that $stored's nodes lack, in $since's order
    public static function unseen(array $stored, int $from, array $since): array
    {
        $nodes = is_array($stored['nodes'] ?? null) ? $stored['nodes'] : [];
        $unseen = [];
        foreach ($since as $id => $at) {
            if (is_int($at) && $at > $from && !array_key_exists($id, $nodes)) {
                $unseen[] = (string) $id;
            }
        }

        return $unseen;
    }

    // Pre:  as unseen(); $file is the settings of the preset file $stored was installed from
    // Post: returns ['settings' => $stored with each unseen() node $file's nodes hold taken from $file, its nodes entry
    //       and its samples entry when it has one, 'nodes' => those ids]; null when $file holds none of them. Nothing
    //       else of $stored changes
    public static function settings(array $stored, int $from, array $since, array $file): ?array
    {
        $added = [];
        foreach (self::unseen($stored, $from, $since) as $id) {
            if (!is_array($file['nodes'][$id] ?? null)) {
                continue;
            }
            $stored['nodes'][$id] = $file['nodes'][$id];
            if (isset($file['samples'][$id])) {
                $stored['samples'][$id] = $file['samples'][$id];
            }
            $added[] = $id;
        }

        return $added === [] ? null : ['settings' => $stored, 'nodes' => $added];
    }

    // Pre:  $dir is the directory of the component $component; $report is its presets' install report, the run's
    //       items already in it
    // Post: when $dir holds an import's lock with since, each stored preset of $component saved before the component's
    //       settings version, other than one the run adds, updates or cannot install (its file does not validate, or
    //       waits for its Brand): one installed from a file of the package takes its unseen() parts from that file
    //       (saved unless $report is a dry run, keeping its name, handle, order, default and shippedHash), and $report
    //       gets the item 'complete' naming them, or 'error' when the save is refused; one with no file of its own
    //       lacking unseen() parts gets the item 'incomplete' naming them and is not written. Nothing for a component
    //       with no lock or no since
    public static function follow(PresetManager $manager, string $dir, string $component, BatchReport $report): void
    {
        $lock = is_file("{$dir}/" . ImportCatalog::LOCK) ? json_decode((string) file_get_contents("{$dir}/" . ImportCatalog::LOCK), true) : null;
        $since = is_array($lock['since'] ?? null) ? $lock['since'] : [];
        $version = $manager->catalog()->component($component)?->settingsVersion;
        if ($since === [] || $version === null) {
            return;
        }
        $files = [];
        foreach (glob("{$dir}/presets/*.json") ?: [] as $path) {
            $file = json_decode((string) file_get_contents($path), true);
            if (is_array($file) && is_string($file['uid'] ?? null)) {
                $files[$file['uid']] = is_array($file['settings'] ?? null) ? $file['settings'] : [];
            }
        }
        $actions = [];
        foreach ($report->items() as $item) {
            if (($item['component'] ?? null) === $component && is_string($item['uid'] ?? null)) {
                $actions[$item['uid']] = $item['action'];
            }
        }
        $settled = [InstallPlanner::ADD, InstallPlanner::UPDATE, 'invalid', 'error', PresetManager::BRAND_INACTIVE];
        foreach ($manager->all($component) as $stored) {
            if ($stored->settingsVersion >= $version || in_array($actions[$stored->uid] ?? null, $settled, true)) {
                continue;
            }
            $item = ['component' => $component, 'handle' => $stored->handle, 'uid' => $stored->uid];
            if (!array_key_exists($stored->uid, $files)) {
                $unseen = self::unseen($stored->settings, $stored->settingsVersion, $since);
                if ($unseen !== []) {
                    $report->add(['action' => self::INCOMPLETE] + $item + ['reason' => 'new since it was saved: ' . implode(', ', $unseen) . '; it has no preset file to take them from: give them a look in the editor']);
                }
                continue;
            }
            $completed = self::settings($stored->settings, $stored->settingsVersion, $since, $files[$stored->uid]);
            if ($completed === null) {
                continue;
            }
            $item['reason'] = 'new since it was saved: ' . implode(', ', $completed['nodes']);
            $result = $report->dryRun ? null : $manager->save($stored->with(['settings' => $completed['settings']]), "Fields Library: {$component}/{$stored->handle} takes the parts its import added");
            $report->add($result === null || $result->ok ? ['action' => self::COMPLETE] + $item : ['action' => 'error', 'errors' => $result->errors] + $item);
        }
    }
}
