<?php

namespace celo4ever\fieldslibrary\presets;

use Craft;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\services\Components;

/**
 * The stored-preset rewrite the settings migrations share (P7 hover model, P8 node visibility, 2.4.0
 * Content subtitle, 2.5.0 border sides, 2.6.0 template values, 2.8.0 style icon, 2.9.0 stroke): every preset in
 * Project Config whose settings an upgrade changes is rewritten there, so the DB cache follows through the preset handlers. The upgraded settings then take every
 * SettingsUpgrades upgrade, since they are canonicalized (and so validated) against the current manifests;
 * when a preset of one of the plugin's own components does not validate, nothing is written. A preset of the
 * site's own component (a package, an import, a replacement of a shipped one) that does not validate is left as
 * it was, for its developer to fix, so a site's component never blocks a plugin upgrade. A preset of the plugin's own
 * component unmodified since install keeps that state: its shippedHash becomes the hash of the upgraded settings, which
 * is the hash of the upgraded shipped file, so presets/install reports it unchanged. Any other preset keeps its
 * shippedHash: a site package's files are not upgraded with the plugin, so its upgraded preset reads as changed since
 * install, and presets/install never writes the package's older settings back over it.
 *
 * The rewrite runs only while the plugin schema version in the project config files is below the
 * migration's: an environment whose files already hold the upgraded presets gets them from
 * project-config/apply.
 *
 * @internal
 */
final class ConfigRewrite
{
    /** An upgraded preset to write. */
    public const WRITE = 'write';

    /** A preset left as it was: its component is the site's, and its upgraded settings do not validate. */
    public const KEEP = 'keep';

    /** A preset that stops the rewrite: its component is the plugin's, and its upgraded settings do not validate. */
    public const BLOCK = 'block';

    // Pre:  $schemaVersion is plugins.fields-library.schemaVersion from the project config files (or null);
    //       $target is the schema version of the migration
    // Post: returns whether the rewrite is still to make: no schema version, or one below $target
    public static function pending(mixed $schemaVersion, string $target): bool
    {
        return !is_string($schemaVersion) || version_compare($schemaVersion, $target, '<');
    }

    // Pre:  the plugin is installed; Project Config is writable; $upgrade maps a Preset to its upgraded raw
    //       settings, or null when it needs none
    // Post: every stored preset that $upgrade changes is rewritten with message "<$message> for
    //       <component>/<handle>" (one line printed each), and true is returned; a preset of the site's own
    //       component that does not validate upgraded is left as it was, with a line saying so; nothing is written
    //       and false is returned when an upgraded preset of the plugin's own component does not validate; nothing
    //       is done while the project config files are at $target or above
    public static function run(string $target, string $message, callable $upgrade): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.fields-library.schemaVersion', true);
        if (!self::pending($schemaVersion, $target)) {
            echo "    > skipped: the project config files are at schema {$schemaVersion}\n";

            return true;
        }

        $components = BaseFields::componentsService();
        $writes = [];
        foreach (self::entries($projectConfig->get(Preset::CONFIG_ROOT)) as [$component, $uid, $config]) {
            $preset = Preset::fromConfig($component, $uid, $config);
            $settings = $upgrade($preset);
            if ($settings === null) {
                continue;
            }
            $pluginOwned = $components->isPluginComponent($component);
            $next = self::upgraded($components, $preset, $settings, $pluginOwned);
            $outcome = self::outcome($next, $pluginOwned);
            if ($outcome === self::BLOCK) {
                echo "    > blocked: {$component}/{$preset->handle} ({$uid}) does not validate after the upgrade\n";
                echo "    > nothing was written\n";

                return false;
            }
            if ($next === null) {
                echo "    > left as it was: {$component}/{$preset->handle} ({$uid}), a component of the site, does not validate after the upgrade; fix it in the preset editor\n";
                continue;
            }
            $writes[] = $next;
        }

        foreach ($writes as $next) {
            $projectConfig->set($next->path(), $next->toConfig(), "{$message} for {$next->component}/{$next->handle}");
            echo "    > upgraded {$next->component}/{$next->handle}" . ($next->isModified() === false ? ' (still unmodified)' : '') . "\n";
        }
        echo '    > ' . count($writes) . " preset(s) upgraded\n";

        return true;
    }

    // Pre:  $next is a preset's upgrade (upgraded()), null when its upgraded settings do not validate; $pluginOwned
    //       tells whether its component is one of the plugin's own (Components::isPluginComponent())
    // Post: returns WRITE when there is an upgrade to write; else BLOCK for a plugin's own component, whose shipped
    //       upgrade is wrong, and KEEP for the site's own (or one no longer there), which its developer fixes
    public static function outcome(?Preset $next, bool $pluginOwned): string
    {
        if ($next !== null) {
            return self::WRITE;
        }

        return $pluginOwned ? self::BLOCK : self::KEEP;
    }

    // Pre:  $settings are $preset's upgraded settings; $pluginOwned tells whether its component is the plugin's own
    // Post: returns the preset with the canonical upgraded settings (after SettingsUpgrades, under the stored Brand) and
    //       its shippedHash as
    //       tracked() sets it; null when they do not validate for its component and variant, unless the stored settings
    //       already did not (keptBroken())
    private static function upgraded(Components $components, Preset $preset, array $settings, bool $pluginOwned): ?Preset
    {
        $settings = SettingsUpgrades::apply($preset->component, $preset->variant, $settings, Brand::service()->current())['settings'];
        try {
            $canonical = $components->canonicalizeSettings($preset->component, $preset->variant, $settings);
        } catch (\Throwable) {
            if (!self::keptBroken($components, $preset, $settings)) {
                return null;
            }
            $canonical = $settings;
        }

        return self::tracked($preset, $preset->with(['settings' => $canonical]), $pluginOwned);
    }

    // Pre:  $next is $preset with its upgraded settings; $pluginOwned tells whether its component is the plugin's own
    // Post: returns $next with the shippedHash of its settings when $preset was unmodified and its component is the
    //       plugin's own (its shipped file is upgraded the same way); else $next keeping $preset's shippedHash
    public static function tracked(Preset $preset, Preset $next, bool $pluginOwned): Preset
    {
        return $pluginOwned && $preset->isModified() === false ? $next->with(['shippedHash' => $next->settingsHash()]) : $next;
    }

    // Pre:  $settings are $preset's upgraded settings, which do not validate
    // Post: returns whether an upgrade keeps a preset that already did not validate as it was, broken the same way:
    //       its stored settings fail too, and the upgraded ones on no path and with no code they do not (a preset of
    //       another design system, whose Brand is not active, P4-BRAND §9: its colours and texts are the other
    //       Brand's). Such a preset is written upgraded as the upgrade left it, since it cannot be canonicalized
    private static function keptBroken(Components $components, Preset $preset, array $settings): bool
    {
        $definition = $components->get($preset->component);
        if ($definition === null) {
            return false;
        }
        $registry = $components->getRegistry();
        $errors = static fn (array $of): array => array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", SettingsValidator::validate($definition, $preset->variant, $of, $registry)->errors());
        $before = $errors($preset->settings);

        return $before !== [] && array_diff($errors($settings), $before) === [];
    }

    // Pre:  $root is the fieldsLibrary.componentPresets value (component => uid => payload), or null
    // Post: returns [component, uid, payload] for every payload that is a map, in stored order
    private static function entries(mixed $root): array
    {
        $entries = [];
        foreach (is_array($root) ? $root : [] as $component => $presets) {
            foreach (is_array($presets) ? $presets : [] as $uid => $payload) {
                if (is_array($payload)) {
                    $entries[] = [(string) $component, (string) $uid, $payload];
                }
            }
        }

        return $entries;
    }
}
