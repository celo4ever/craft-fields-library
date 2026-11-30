<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\services\ContentMove;
use celo4ever\fieldslibrary\services\Usage;

/**
 * The 2.10.0 footers (docs/specs/LAYOUT.md): the four «Spacious — Horizontal» presets were Spacious with a side gutter
 * of their own and a fixed top padding. Inside the layout contract the gutter is the Brand's, so they fold into
 * Spacious: the content that uses them moves to it, and they are deleted.
 *
 * A preset folds only as it was shipped: unmodified since install and not the footer's default. Any other is the
 * site's work, kept as the site's own preset (source user, no shippedHash), its content where it is.
 *
 * The content is the database's, so it moves in every environment. Project Config is written only while the
 * project config files are below 2.10.0; an environment whose files hold the fold gets it from project-config/apply,
 * and moves the content of the presets those files no longer hold.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-horizontal-footers.
 *
 * @internal
 */
class m261111_001300_fl_horizontal_footers extends Migration
{
    public const SCHEMA_VERSION = '2.10.0';

    public const COMPONENT = 'footer';

    /** Spacious, the footer's shipped default. */
    public const INTO = '74885068-be7b-4a79-91a9-014f0e7f2935';

    /** Spacious — Horizontal: None, Compact, Default and Wide. */
    public const FOLDED = [
        'c266116a-0c77-4de4-929c-88d3026d5a9f',
        '5b1914aa-708e-4996-828c-ea90cd7a77e7',
        '1c054342-432b-4310-9e37-82cce1976d50',
        '6c700e6e-737a-4c19-b2bf-23523eee07f4',
    ];

    // Pre:  the plugin is installed; Project Config is writable
    // Post: while the project config files are below 2.10.0: the content of each folded preset (folded()) names
    //       Spacious, the folded presets are removed and the kept ones are the site's own, one line printed each; or
    //       nothing is written and false is returned when a folded preset is still in use (Usage::blocking()).
    //       Otherwise: the content of each Horizontal preset the files no longer hold names Spacious, when they hold
    //       Spacious
    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.fields-library.schemaVersion', true);
        if (!self::configPending($schemaVersion)) {
            $held = static fn (string $uid): bool => $projectConfig->get(Preset::configPath(self::COMPONENT, $uid), true) !== null;
            $gone = $held(self::INTO) ? array_values(array_filter(self::FOLDED, static fn (string $uid): bool => !$held($uid))) : [];
            $moved = ContentMove::run(self::COMPONENT, self::map($gone));
            echo "    > the project config files are at schema {$schemaVersion}: {$moved} content value(s) moved to Spacious\n";

            return true;
        }

        $stored = static function (string $uid) use ($projectConfig): ?Preset {
            $config = $projectConfig->get(Preset::configPath(self::COMPONENT, $uid));

            return is_array($config) ? Preset::fromConfig(self::COMPONENT, $uid, $config) : null;
        };
        $into = $stored(self::INTO);
        ['fold' => $fold, 'keep' => $keep] = self::folded($into, array_values(array_filter(array_map($stored, self::FOLDED))));

        $moved = ContentMove::run(self::COMPONENT, self::map(array_map(static fn (Preset $preset): string => $preset->uid, $fold)));
        $usage = Usage::craft();
        foreach ($fold as $preset) {
            $users = $usage->of($preset);
            if (Usage::blocking($users)) {
                echo '    > blocked: ' . Usage::inUseMessage($preset, $users) . "\n";
                echo "    > nothing was written\n";

                return false;
            }
        }

        foreach ($fold as $preset) {
            $projectConfig->remove($preset->path(), "Fields Library 2.10.0: fold “{$preset->name}” into Spacious");
            echo "    > folded {$preset->handle} into Spacious\n";
        }
        foreach ($keep as $preset) {
            $projectConfig->set($preset->path(), $preset->with(['source' => Preset::SOURCE_USER, 'shippedHash' => null])->toConfig(), "Fields Library 2.10.0: keep “{$preset->name}” as the site's own");
            $why = $into === null ? 'Spacious is not stored' : ($preset->isDefault ? "it is the footer's default" : 'modified since install');
            echo "    > kept {$preset->handle} as the site's own: {$why}\n";
        }
        echo "    > {$moved} content value(s) moved to Spacious\n";

        return true;
    }

    // Pre:  none
    // Post: prints why the fold cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261111_001300_fl_horizontal_footers cannot be reverted: the Spacious — Horizontal footers were deleted and their content moved to Spacious. Restore the DDEV snapshot pre-horizontal-footers with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  $into is the stored Spacious, or null; $horizontal are the stored Horizontal presets
    // Post: returns {fold, keep}: with Spacious stored, fold holds each of $horizontal unmodified since install
    //       (Preset::isModified() false) and not the footer's default, and keep the rest; without it, every one is kept
    public static function folded(?Preset $into, array $horizontal): array
    {
        $fold = $keep = [];
        foreach ($horizontal as $preset) {
            if ($into !== null && $preset->isModified() === false && !$preset->isDefault) {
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

    // Pre:  $uids are preset uids
    // Post: returns lowercase uid => INTO for each, ContentMove's map
    private static function map(array $uids): array
    {
        return array_fill_keys(array_map('strtolower', $uids), self::INTO);
    }
}
