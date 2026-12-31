<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use craft\db\Table;
use celo4ever\fieldslibrary\services\PresetRefIndex;

/**
 * Schema 2.29.0: creates {{%fieldslibrary_preset_refs}}, the indexed lookup table of PresetField references used by
 * services\Usage to replace full-table JSON scans on elements_sites.content, and backfills existing rows.
 *
 * down: drops the index table (derived data only; no content, preset or Project Config is lost).
 *
 * @internal
 */
class m261231_003300_fl_preset_refs extends Migration
{
    public const SCHEMA_VERSION = '2.29.0';

    public const PRESET_REFS = '{{%fieldslibrary_preset_refs}}';

    // Pre:  the plugin is installed
    // Post: fieldslibrary_preset_refs exists with its indexes and foreign key and is backfilled from elements_sites
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(self::PRESET_REFS)) {
            $this->createTable(self::PRESET_REFS, [
                'id' => $this->primaryKey(),
                'elementId' => $this->integer()->notNull(),
                'siteId' => $this->integer()->notNull(),
                'layoutElementUid' => $this->char(36)->notNull(),
                'component' => $this->string(64)->notNull(),
                'presetUid' => $this->char(36)->null(),
                'rawValue' => $this->string(255)->null(),
            ]);
            $this->createIndex(null, self::PRESET_REFS, ['elementId', 'siteId', 'layoutElementUid'], true);
            $this->createIndex(null, self::PRESET_REFS, ['component', 'presetUid'], false);
            $this->createIndex(null, self::PRESET_REFS, ['presetUid'], false);
            $this->createIndex(null, self::PRESET_REFS, ['layoutElementUid'], false);
            $this->addForeignKey(null, self::PRESET_REFS, ['elementId'], Table::ELEMENTS, ['id'], 'CASCADE', null);
        }
        PresetRefIndex::resetCache();
        PresetRefIndex::rebuildAll();

        return true;
    }

    // Pre:  none
    // Post: fieldslibrary_preset_refs no longer exists
    public function safeDown(): bool
    {
        $this->dropTableIfExists(self::PRESET_REFS);
        PresetRefIndex::resetCache();

        return true;
    }
}
