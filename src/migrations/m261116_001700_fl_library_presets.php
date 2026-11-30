<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use celo4ever\fieldslibrary\presets\AddedNodesUpgrade;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\RemovedNodesUpgrade;

/**
 * The 2.14.0 library presets (owner, 2026-11-16): Content's 'card' variant, the 'standard' structure without the
 * aspect box, is folded into 'standard', so every stored Content preset of that variant moves to it with its settings,
 * whose nodes 'standard' has too (an unmodified one keeps its hash, so presets/install then gives it the shipped Card).
 * Then every stored preset is rewritten in Project Config through ConfigRewrite by RemovedNodesUpgrade and
 * AddedNodesUpgrade: it loses the settings of the nodes its variant no longer has (the Entries pagination, the form of
 * a footer without form), and hides the nodes its variant gained (the footer's image panel and contact).
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-library-presets.
 *
 * @internal
 */
class m261116_001700_fl_library_presets extends Migration
{
    public const SCHEMA_VERSION = '2.14.0';

    private const CONTENT = 'content';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset holding a removed node or lacking an added one is rewritten, or
    //       nothing is written and false is returned when an upgraded preset does not validate; then, while the project
    //       config files are below SCHEMA_VERSION, each stored Content preset of the card variant is stored as standard
    //       (one line printed each). The card presets are in neither upgrade's table, so the rewrite leaves them be
    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $pending = self::configPending($projectConfig->get('plugins.fields-library.schemaVersion', true));
        $rewritten = ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.14.0: the removed and added nodes',
            static fn (Preset $preset): ?array => self::upgrade($preset->component, $preset->variant, $preset->settings),
        );
        if (!$rewritten || !$pending) {
            return $rewritten;
        }
        foreach (self::foldedCards($projectConfig->get(Preset::CONFIG_ROOT . '.' . self::CONTENT)) as $uid => $config) {
            $projectConfig->set(Preset::configPath(self::CONTENT, (string) $uid), $config, "Fields Library 2.14.0: Content's card variant folded into standard for content/{$config['handle']}");
            echo "    > content/{$config['handle']} is a standard preset\n";
        }

        return true;
    }

    // Pre:  $settings is a stored preset settings object of $component's $variant
    // Post: returns the settings without the nodes its variant no longer has (RemovedNodesUpgrade) and with the nodes it
    //       gained hidden (AddedNodesUpgrade, applied here only); null when neither changes them
    public static function upgrade(string $component, string $variant, array $settings): ?array
    {
        $removed = RemovedNodesUpgrade::upgradeSettings($component, $variant, $settings);

        return AddedNodesUpgrade::upgradeSettings($component, $variant, $removed ?? $settings) ?? $removed;
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261116_001700_fl_library_presets cannot be reverted: Content has no card variant and the removed nodes are gone from their variants. Restore the DDEV snapshot pre-library-presets with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  $presets is the fieldsLibrary.componentPresets.content value (uid => payload), or null
    // Post: returns uid => payload, the variant set to standard, for each payload of the card variant, in stored order;
    //       an image hidden on some breakpoint hides its column instead, since standard guards the column, not the image
    public static function foldedCards(mixed $presets): array
    {
        $folded = [];
        foreach (is_array($presets) ? $presets : [] as $uid => $config) {
            if (!is_array($config) || ($config['variant'] ?? null) !== 'card') {
                continue;
            }
            $nodes = $config['settings']['nodes'] ?? null;
            $visibility = is_array($nodes) ? ($nodes['image']['style']['visibility'] ?? null) : null;
            if ($visibility !== null) {
                unset($nodes['image']['style']['visibility']);
                if ($nodes['image']['style'] === []) {
                    unset($nodes['image']['style']);
                }
                if ($nodes['image'] === []) {
                    unset($nodes['image']);
                }
                $nodes['imageCol']['style']['visibility'] = $visibility;
                $config['settings']['nodes'] = $nodes;
            }
            $folded[$uid] = ['variant' => 'standard'] + $config;
        }

        return $folded;
    }

    // Pre:  $schemaVersion is plugins.fields-library.schemaVersion from the project config files (or null)
    // Post: returns whether the Project Config rewrite is still to make: no schema version, or one below
    //       SCHEMA_VERSION
    public static function configPending(mixed $schemaVersion): bool
    {
        return ConfigRewrite::pending($schemaVersion, self::SCHEMA_VERSION);
    }
}
