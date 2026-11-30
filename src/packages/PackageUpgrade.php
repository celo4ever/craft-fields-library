<?php

namespace celo4ever\fieldslibrary\packages;

use Craft;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\SettingsHasher;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

/**
 * The settings upgrades a stored preset gets (SettingsUpgrades), given to the preset files of a site's packages
 * (docs/specs/BRAND-TOKENS.md §7): an import's or a component of the site's own, whose files presets/install installs
 * from. Each file keeps everything but its settings as it was, its {} included. A stored preset of the file whose
 * settings are then the file's is unmodified: its shippedHash becomes the file's, as presets/install hashes it, so the
 * next install sees it unchanged. The 2.16.0 migration runs it, and components/upgrade on request.
 *
 * @internal
 */
final class PackageUpgrade
{
    // Pre:  Craft is running with the plugin installed; $root is the site's components folder; $handle one package of
    //       it, or null for every one; $brand the Brand model the settings are read under; Project Config is writable
    //       unless $dryRun
    // Post: returns ['files' => [{file, applied, unmapped, restamped}] for every preset file an upgrade applies to or
    //       that keeps an old token, 'errors' => a file that is no preset]; unless $dryRun each such file is rewritten
    //       and each stored preset that now equals it restamped; nothing is written when a file is no preset
    public static function run(string $root, ?string $handle, array $brand, bool $dryRun): array
    {
        $dirs = $handle === null ? (glob("{$root}/*", GLOB_ONLYDIR) ?: []) : (is_dir("{$root}/{$handle}") ? ["{$root}/{$handle}"] : []);
        $plans = [];
        foreach ($dirs as $dir) {
            foreach (glob("{$dir}/presets/*.json") ?: [] as $file) {
                $document = json_decode((string) file_get_contents($file));
                if (!$document instanceof \stdClass || !isset($document->settings, $document->variant, $document->handle)) {
                    return ['files' => [], 'errors' => ["{$file} is no preset file."]];
                }
                // A package's preset file names its component only when an import wrote it: the folder is its handle.
                $component = (string) ($document->component ?? basename($dir));
                $upgrade = SettingsUpgrades::apply($component, (string) $document->variant, json_decode((string) json_encode($document->settings), true), $brand);
                if ($upgrade['applied'] !== [] || $upgrade['unmapped'] !== []) {
                    $plans[] = [$file, $document, $component, $upgrade];
                }
            }
        }
        $files = [];
        foreach ($plans as [$file, $document, $component, $upgrade]) {
            $restamped = false;
            if (!$dryRun && $upgrade['applied'] !== []) {
                $document->settings = self::objects($upgrade['settings'], $document->settings);
                file_put_contents($file, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
                $uid = is_string($document->uid ?? null) ? $document->uid : StableUid::forComponentPreset($component, (string) $document->handle);
                $restamped = self::restamp($component, $uid, (string) $document->variant, $upgrade['settings']);
            }
            $files[] = ['file' => $file, 'applied' => $upgrade['applied'], 'unmapped' => $upgrade['unmapped'], 'restamped' => $restamped];
        }

        return ['files' => $files, 'errors' => []];
    }

    // Pre:  $settings are a package preset file's upgraded settings, of $component's $variant
    // Post: returns whether the stored preset $uid, whose settings are those settings as presets/install normalizes
    //       them, had another shippedHash, now the file's; a preset that differs from the file, or none stored, stays
    private static function restamp(string $component, string $uid, string $variant, array $settings): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $config = $projectConfig->get(Preset::configPath($component, $uid));
        if (!is_array($config)) {
            return false;
        }
        try {
            $hash = SettingsHasher::hash(BaseFields::componentsService()->canonicalizeSettings($component, $variant, $settings));
        } catch (\Throwable) {
            return false;
        }
        $preset = Preset::fromConfig($component, $uid, $config);
        if ($preset->settingsHash() !== $hash || $preset->shippedHash === $hash) {
            return false;
        }
        $projectConfig->set($preset->path(), $preset->with(['shippedHash' => $hash])->toConfig(), "Fields Library: {$component}/{$preset->handle} is its package file's");

        return true;
    }

    // Pre:  $value is a decoded value; $was the same place in the file before (objects as \stdClass)
    // Post: returns $value with each map as an object, and each empty array that was an object an empty object, so
    //       the file keeps its {} where it had them
    private static function objects(mixed $value, mixed $was): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if ($value === []) {
            return $was instanceof \stdClass || $was === null ? new \stdClass() : [];
        }
        if (array_is_list($value)) {
            return array_map(static fn (mixed $item, int $i): mixed => self::objects($item, is_array($was) ? ($was[$i] ?? null) : null), $value, array_keys($value));
        }
        $object = new \stdClass();
        foreach ($value as $key => $item) {
            $object->{$key} = self::objects($item, $was instanceof \stdClass ? ($was->{$key} ?? null) : null);
        }

        return $object;
    }
}
