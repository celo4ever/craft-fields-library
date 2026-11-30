<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use craft\db\Table;

/**
 * The 2.7.0 import assembly line (docs/figma/ASSEMBLY-LINE.md §5): the tables of its items, their problems
 * and their history, on a site installed before them; Install creates the same tables on a fresh install.
 * The definitions are this migration's own copy, so it keeps creating what 2.7.0 shipped whatever Install
 * becomes. DB-only workflow state, never Project Config, so the line works where admin changes are off.
 *
 * down: drops the three tables, which hold only the line's state (no preset, content or config).
 *
 * @internal
 */
class m261023_000800_fl_import_line extends Migration
{
    public const SCHEMA_VERSION = '2.7.0';

    public const ITEMS = '{{%fieldslibrary_import_items}}';

    public const PROBLEMS = '{{%fieldslibrary_import_problems}}';

    public const EVENTS = '{{%fieldslibrary_import_events}}';

    // Pre:  the plugin is installed
    // Post: the three line tables exist, with their indexes and foreign keys (a table that exists is left as
    //       it is, so a site whose Install already created them is unchanged)
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(self::ITEMS)) {
            $this->createTable(self::ITEMS, [
                'id' => $this->primaryKey(),
                'fileKey' => $this->string(64)->notNull(),
                'nodeId' => $this->string(64)->notNull(),
                'name' => $this->string()->null(),
                'figmaStatus' => $this->string(16)->notNull()->defaultValue('unknown'),
                'figmaHash' => $this->string(64)->null(),
                'figmaSyncedAt' => $this->dateTime()->null(),
                'verdict' => $this->string(16)->null(),
                'verdictHash' => $this->string(64)->null(),
                'verdictBy' => $this->integer()->null(),
                'verdictAt' => $this->dateTime()->null(),
                'note' => $this->text()->null(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, self::ITEMS, ['fileKey', 'nodeId'], true);
            $this->createIndex(null, self::ITEMS, ['fileKey'], false);
            $this->addForeignKey(null, self::ITEMS, ['verdictBy'], Table::USERS, ['id'], 'SET NULL', null);
        }

        if (!$this->db->tableExists(self::PROBLEMS)) {
            $this->createTable(self::PROBLEMS, [
                'id' => $this->primaryKey(),
                'itemId' => $this->integer()->notNull(),
                'source' => $this->string(16)->notNull(),
                'code' => $this->string(128)->null(),
                'severity' => $this->string(16)->null(),
                'message' => $this->text()->notNull(),
                'fix' => $this->text()->null(),
                'target' => $this->string(16)->notNull(),
                'figmaNodeId' => $this->string(64)->null(),
                'cmsNode' => $this->string(128)->null(),
                'presetUid' => $this->char(36)->null(),
                'breakpoint' => $this->string(16)->null(),
                'key' => $this->char(40)->null(),
                'status' => $this->string(16)->notNull()->defaultValue('open'),
                'channelRef' => $this->string(64)->null(),
                'createdBy' => $this->integer()->null(),
                'resolvedBy' => $this->integer()->null(),
                'resolvedAt' => $this->dateTime()->null(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, self::PROBLEMS, ['itemId', 'status'], false);
            $this->createIndex(null, self::PROBLEMS, ['itemId', 'key'], false);
            $this->addForeignKey(null, self::PROBLEMS, ['itemId'], self::ITEMS, ['id'], 'CASCADE', null);
            $this->addForeignKey(null, self::PROBLEMS, ['createdBy'], Table::USERS, ['id'], 'SET NULL', null);
            $this->addForeignKey(null, self::PROBLEMS, ['resolvedBy'], Table::USERS, ['id'], 'SET NULL', null);
        }

        if (!$this->db->tableExists(self::EVENTS)) {
            $this->createTable(self::EVENTS, [
                'id' => $this->primaryKey(),
                'itemId' => $this->integer()->notNull(),
                'type' => $this->string(16)->notNull(),
                'data' => $this->json()->null(),
                'userId' => $this->integer()->null(),
                'dateCreated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, self::EVENTS, ['itemId', 'dateCreated'], false);
            $this->addForeignKey(null, self::EVENTS, ['itemId'], self::ITEMS, ['id'], 'CASCADE', null);
            $this->addForeignKey(null, self::EVENTS, ['userId'], Table::USERS, ['id'], 'SET NULL', null);
        }

        return true;
    }

    // Pre:  none
    // Post: the three line tables no longer exist, the problems and events before the items they reference
    public function safeDown(): bool
    {
        $this->dropTableIfExists(self::EVENTS);
        $this->dropTableIfExists(self::PROBLEMS);
        $this->dropTableIfExists(self::ITEMS);

        return true;
    }
}
