<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * Seven shipped presets of button-style, link-style and nav were named after Ilumnia (the Figma file
 * used to test the importer), leaking that identity into the user guide's component catalogue. The
 * owner wants Ilumnia kept only as importer test material, never as shippable/documented product
 * content — so these become ordinary varieties, same content and uid, new handle and name only.
 *
 * presets/install matches shipped to stored by uid, never by handle (PresetManager::install()), so
 * renaming the shipped file alone never creates a duplicate — but install()'s own UPDATE path
 * deliberately keeps a stored preset's existing handle/name (PresetManager.php, install() doc comment:
 * "update: variant, settings, settingsVersion and shippedHash replaced, user's name/handle/sortOrder/
 * isDefault kept"). Without this migration, the stored copy on every site that already installed one
 * of these would stay named "Ilumnia Solid" forever, even once the shipped file says "Solid".
 *
 * Settings/variant/sortOrder/source/isDefault are left exactly as stored — only handle and name change.
 *
 * @internal
 */
class m261105_001200_fl_ilumnia_presets_renamed extends Migration
{
    private const RENAMES = [
        'button-style' => [
            '418958e3-0b03-46a1-a878-91881c3e4d55' => ['ilumnia-solid', 'Ilumnia Solid', 'solid', 'Solid'],
            'fde0c0b4-0782-4176-aa71-337355b8853e' => ['ilumnia-solid-dark', 'Ilumnia Solid Dark', 'solid-dark', 'Solid Dark'],
            '95b1352b-8884-45b0-8eb6-26ca1e9feecd' => ['ilumnia-outline', 'Ilumnia Outline', 'outline', 'Outline'],
            '233974cc-c3f4-41dc-b782-8c821c1c52cc' => ['ilumnia-outline-dark', 'Ilumnia Outline Dark', 'outline-dark', 'Outline Dark'],
        ],
        'link-style' => [
            '26dfea0b-d164-4081-9b55-eac8e5db3b36' => ['ilumnia', 'Ilumnia', 'bold', 'Bold'],
        ],
        'nav' => [
            '14bde9de-38bb-441e-b4ba-de3a6855587a' => ['ilumnia-light', 'Ilumnia Light', 'links-right-light', 'Links Right Light'],
            '3b77c581-d2b8-47ab-a3a3-d0e83725a17d' => ['ilumnia-dark', 'Ilumnia Dark', 'links-right-dark', 'Links Right Dark'],
        ],
    ];

    // Pre:  the plugin is installed; Project Config is writable
    // Post: every preset in Project Config matching a uid above, still at its old handle, is rewritten
    //       with the new handle/name only (one line printed each); one already renamed, or absent
    //       (never installed here), is skipped silently
    public function safeUp(): bool
    {
        return $this->rename(toNew: true);
    }

    // Pre:  none
    // Post: reverts the same presets back to their Ilumnia handle/name
    public function safeDown(): bool
    {
        return $this->rename(toNew: false);
    }

    private function rename(bool $toNew): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        foreach (self::RENAMES as $component => $uids) {
            foreach ($uids as $uid => [$oldHandle, $oldName, $newHandle, $newName]) {
                $path = Preset::configPath($component, $uid);
                $config = $projectConfig->get($path);
                if ($config === null) {
                    continue;
                }
                $preset = Preset::fromConfig($component, $uid, $config);
                [$fromHandle, $fromName, $handle, $name] = $toNew ? [$oldHandle, $oldName, $newHandle, $newName] : [$newHandle, $newName, $oldHandle, $oldName];
                if ($preset->handle !== $fromHandle) {
                    echo "    > skipped {$component}/{$uid}: handle is '{$preset->handle}', not '{$fromHandle}'\n";
                    continue;
                }
                $projectConfig->set($path, $preset->with(['handle' => $handle, 'name' => $name])->toConfig(), "Rename \"{$fromName}\" to \"{$name}\"");
                echo "    > {$component}/{$uid}: \"{$fromName}\" -> \"{$name}\"\n";
            }
        }

        return true;
    }
}
