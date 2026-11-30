<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\services\ContentMove;
use celo4ever\fieldslibrary\services\Usage;

/**
 * The 2.23.0 Section presets (docs/specs/DIVIDERS.md, the owner's grouping of 2026-11-26): two groups, Default (None, Space
 * above, Space above wide, Sticky bar) and Band (Wave band and Slant band, each with its divider at the bottom only).
 * Space above: Compact folds into Space above, and the four colour bands into the shape band of their tone: Light and
 * Grey into Slant band, Dark and Brand into Wave band; the presets kept take the names that say their look.
 *
 * A preset folds only as it was shipped: unmodified since install and not the Section's default. Any other is the
 * site's work, kept as the site's own preset (source user, no shippedHash), its content where it is. A kept preset is
 * renamed only while it still carries its shipped name.
 *
 * The content is the database's, so it moves in every environment. Project Config is written only while the project
 * config files are below 2.23.0; an environment whose files hold the fold gets it from project-config/apply, and moves
 * the content of the presets those files no longer hold.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-section-presets.
 *
 * @internal
 */
class m261126_002600_fl_section_presets extends Migration
{
    public const SCHEMA_VERSION = '2.23.0';

    public const COMPONENT = 'section';

    public const SPACE_ABOVE = '37cb81f5-75cf-4e79-bcba-de3aba76ec3f';
    public const WAVE_BAND = 'ec327190-ced9-4343-9a4d-4c031b20a18a';
    public const SLANT_BAND = 'a3e1c7d2-5b8f-4e61-9c0a-7d2f4b6e8a15';

    /** Each folded preset => the preset its content moves to: Compact, Light, Grey, Dark, Brand. */
    public const FOLDED = [
        '322fe3e8-d018-43ff-934b-4bfec5def0cc' => self::SPACE_ABOVE,
        'e887bcf7-c760-412e-9ceb-883a4ae95fdb' => self::SLANT_BAND,
        'be8daddd-357a-459d-bfc1-846e39301209' => self::SLANT_BAND,
        'd445352b-9349-4d03-83a9-8e4d293f1377' => self::WAVE_BAND,
        '14ec4301-02f4-4bca-a53c-7f18b51a0587' => self::WAVE_BAND,
    ];

    /** Each kept preset => [its shipped name until 2.23.0, its name since]. */
    public const RENAMED = [
        'd7051dff-9322-42c1-bd3e-67191b4c36d1' => ['Space above: None', 'None'],
        self::SPACE_ABOVE => ['Space above: Default', 'Space above'],
        '7eb5039c-c732-4a51-b42e-8f2111e22b9a' => ['Space above: Wide', 'Space above wide'],
        self::WAVE_BAND => ['Band: Dark, Wave', 'Wave band'],
    ];

    // Pre:  the plugin is installed; Project Config is writable
    // Post: while the project config files are below 2.23.0: the Section's shipped presets are installed (Slant band
    //       added, the unmodified ones updated), the content of each folded preset (folded()) names its target, the
    //       folded presets are removed, the kept ones are the site's own, and the kept shipped presets with their old
    //       names take their new ones, one line printed each; or nothing is removed and false is returned when the
    //       install fails or a folded preset is still in use (Usage::blocking()). Otherwise: the content of each
    //       folded preset the files no longer hold names its target, when the files hold that target
    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.fields-library.schemaVersion', true);
        $held = static fn (string $uid): bool => $projectConfig->get(Preset::configPath(self::COMPONENT, $uid), true) !== null;
        if (!self::configPending($schemaVersion)) {
            $gone = array_filter(self::FOLDED, static fn (string $into, string $uid): bool => !$held($uid) && $held($into), ARRAY_FILTER_USE_BOTH);
            $moved = ContentMove::run(self::COMPONENT, self::map($gone));
            echo "    > the project config files are at schema {$schemaVersion}: {$moved} content value(s) moved\n";

            return true;
        }

        $report = BaseFields::presetsService()->installComponent(self::COMPONENT);
        if (!$report->ok()) {
            echo '    > the Section\'s shipped presets did not install: ' . json_encode($report->allErrors()) . "\n";
            echo "    > nothing was removed\n";

            return false;
        }
        echo '    > the Section\'s shipped presets installed: ' . json_encode($report->counts()) . "\n";

        $stored = static function (string $uid) use ($projectConfig): ?Preset {
            $config = $projectConfig->get(Preset::configPath(self::COMPONENT, $uid));

            return is_array($config) ? Preset::fromConfig(self::COMPONENT, $uid, $config) : null;
        };
        ['fold' => $fold, 'keep' => $keep] = self::folded(array_values(array_filter(array_map($stored, array_keys(self::FOLDED)))), $held);

        $moved = ContentMove::run(self::COMPONENT, self::map(array_intersect_key(self::FOLDED, array_flip(array_map(static fn (Preset $preset): string => $preset->uid, $fold)))));
        $usage = Usage::craft();
        foreach ($fold as $preset) {
            $users = $usage->of($preset);
            if (Usage::blocking($users)) {
                echo '    > blocked: ' . Usage::inUseMessage($preset, $users) . "\n";
                echo "    > nothing was removed\n";

                return false;
            }
        }

        foreach ($fold as $preset) {
            $projectConfig->remove($preset->path(), "Fields Library 2.23.0: fold “{$preset->name}”");
            echo "    > folded {$preset->handle}\n";
        }
        foreach ($keep as $preset) {
            $projectConfig->set($preset->path(), $preset->with(['source' => Preset::SOURCE_USER, 'shippedHash' => null])->toConfig(), "Fields Library 2.23.0: keep “{$preset->name}” as the site's own");
            $why = $preset->isDefault ? "it is the Section's default" : 'modified since install';
            echo "    > kept {$preset->handle} as the site's own: {$why}\n";
        }
        foreach (self::RENAMED as $uid => [$old, $new]) {
            $preset = $stored($uid);
            if ($preset !== null && $preset->name === $old) {
                $projectConfig->set($preset->path(), $preset->with(['name' => $new])->toConfig(), "Fields Library 2.23.0: “{$old}” is “{$new}”");
                echo "    > renamed {$preset->handle}: {$new}\n";
            }
        }
        echo "    > {$moved} content value(s) moved\n";

        return true;
    }

    // Pre:  none
    // Post: prints why the fold cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261126_002600_fl_section_presets cannot be reverted: Compact and the four colour bands were deleted and their content moved. Restore the DDEV snapshot pre-section-presets with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  $presets are stored presets of FOLDED; $held(uid) says whether a Section preset with uid is stored
    // Post: returns {fold, keep}: fold holds each of $presets unmodified since install (Preset::isModified() false),
    //       not the Section's default and whose target is stored, and keep the rest
    public static function folded(array $presets, \Closure $held): array
    {
        $fold = $keep = [];
        foreach ($presets as $preset) {
            if ($preset->isModified() === false && !$preset->isDefault && $held(self::FOLDED[$preset->uid])) {
                $fold[] = $preset;
            } else {
                $keep[] = $preset;
            }
        }

        return ['fold' => $fold, 'keep' => $keep];
    }

    // Pre:  $schemaVersion is plugins.fields-library.schemaVersion from the project config files (or null)
    // Post: returns whether the Project Config writes are still to make: no schema version, or one below
    //       SCHEMA_VERSION
    public static function configPending(mixed $schemaVersion): bool
    {
        return ConfigRewrite::pending($schemaVersion, self::SCHEMA_VERSION);
    }

    // Pre:  $moves maps preset uids to the uid their content moves to
    // Post: returns them lowercase, ContentMove's map
    private static function map(array $moves): array
    {
        return array_combine(array_map('strtolower', array_keys($moves)), array_values($moves));
    }
}
