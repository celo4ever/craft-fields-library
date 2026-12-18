<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\CardLinkUpgrade;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.28.0 card link (docs/specs/CARD-LINK.md): each Entries card gained its link as a whole, an empty link over the
 * card that a preset shows or hides. Every stored Entries preset of Cards, Portfolio and Featured is rewritten in
 * Project Config through ConfigRewrite by CardLinkUpgrade, applied here only: one that lacks the link takes it hidden
 * with its starting look, and its card a place for it where it sets none, so it draws as before.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-entries-card-link.
 *
 * @internal
 */
class m261218_003200_fl_entries_card_link extends Migration
{
    public const SCHEMA_VERSION = '2.28.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored Entries preset of a variant with a card link that lacks it is
    //       rewritten with it, or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.28.0: the card link',
            static fn (Preset $preset): ?array => CardLinkUpgrade::upgradeSettings($preset->component, $preset->variant, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261218_003200_fl_entries_card_link cannot be reverted: the presets hold their card links. Restore the DDEV snapshot pre-entries-card-link with the plugin and site code it was taken from.\n";

        return false;
    }
}
