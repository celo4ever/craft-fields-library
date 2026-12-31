<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use craft\db\Table;

/**
 * The plugin schema (docs/specs/P5-INSTALL.md §1), its tables:
 * - fieldslibrary_presets: one row per component preset, the DB cache of
 *   fieldsLibrary.componentPresets.<component>.<uid> (docs/specs/P2-CONTRACTS.md §3). Rows are written only by
 *   services\Presets::handleChanged()/handleDeleted(). Handle uniqueness per component is enforced by
 *   services\Presets on save, not by an index: Project Config applies incoming changes in no guaranteed
 *   order, so two presets swapping handles would violate a unique index between the two handler calls.
 * - fieldslibrary_preset_reviews: one row per preset holding its current review (status 'open' or
 *   'resolved', a note, the user, the dates; docs/specs/P4-CONTRACTS.md §0.2.3, §7.4). DB-only workflow state,
 *   so it works where Project Config is read-only.
 * - fieldslibrary_import_items, fieldslibrary_import_problems and fieldslibrary_import_events: the import
 *   assembly line (docs/figma/ASSEMBLY-LINE.md §5): an item per Figma component set with its Figma status and
 *   verdict, its problems and its history. DB-only workflow state, like the reviews; schema 2.7.0
 *   (m261023_000800_fl_import_line, which creates the same tables on a site installed before it).
 *
 * Craft runs this class only from Plugin::install() (a site where the plugin is not installed yet) and
 * Plugin::uninstall(); migrate/up never picks it, because MigrationManager only lists m<date>_<time>_*
 * files. Plugin::install() then marks every m* migration as applied.
 *
 * @internal
 */
class Install extends Migration
{
    public const PRESETS = '{{%fieldslibrary_presets}}';

    public const REVIEWS = '{{%fieldslibrary_preset_reviews}}';

    public const IMPORT_ITEMS = '{{%fieldslibrary_import_items}}';

    public const IMPORT_PROBLEMS = '{{%fieldslibrary_import_problems}}';

    public const IMPORT_EVENTS = '{{%fieldslibrary_import_events}}';

    public const PRESET_REFS = '{{%fieldslibrary_preset_refs}}';

    // Pre:  none
    // Post: fieldslibrary_presets, fieldslibrary_preset_reviews and the three import line tables exist (a table
    //       that exists is left as it is)
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(self::PRESETS)) {
            $this->createPresetsTable();
        }
        if (!$this->db->tableExists(self::REVIEWS)) {
            $this->createReviewsTable();
        }
        if (!$this->db->tableExists(self::IMPORT_ITEMS)) {
            $this->createImportItemsTable();
        }
        if (!$this->db->tableExists(self::IMPORT_PROBLEMS)) {
            $this->createImportProblemsTable();
        }
        if (!$this->db->tableExists(self::IMPORT_EVENTS)) {
            $this->createImportEventsTable();
        }
        if (!$this->db->tableExists(self::PRESET_REFS)) {
            $this->createPresetRefsTable();
        }

        return true;
    }

    // Pre:  the plugin is being uninstalled
    // Post: every plugin table no longer exists (their indexes and foreign keys go with them); the line's
    //       problems and events go before the items they reference
    public function safeDown(): bool
    {
        $this->dropTableIfExists(self::PRESET_REFS);
        $this->dropTableIfExists(self::IMPORT_EVENTS);
        $this->dropTableIfExists(self::IMPORT_PROBLEMS);
        $this->dropTableIfExists(self::IMPORT_ITEMS);
        $this->dropTableIfExists(self::REVIEWS);
        $this->dropTableIfExists(self::PRESETS);

        return true;
    }

    // Pre:  fieldslibrary_presets does not exist
    // Post: fieldslibrary_presets exists with the §3 columns plus isDefault (§6.3), a unique index on uid
    //       and plain indexes on (component, handle), (component, isDefault) and component
    private function createPresetsTable(): void
    {
        $this->createTable(self::PRESETS, [
            'id' => $this->primaryKey(),
            'component' => $this->string(64)->notNull(),
            'variant' => $this->string(64)->notNull(),
            'handle' => $this->string(64)->notNull(),
            'name' => $this->string()->notNull(),
            'settingsVersion' => $this->integer()->notNull()->defaultValue(1),
            'settings' => $this->json()->notNull(),
            'source' => $this->string(16)->notNull()->defaultValue('user'),
            'shippedHash' => $this->char(40)->null(),
            'isDefault' => $this->boolean()->notNull()->defaultValue(false),
            'sortOrder' => $this->integer()->notNull()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        $this->createIndex(null, self::PRESETS, ['uid'], true);
        $this->createIndex(null, self::PRESETS, ['component', 'handle'], false);
        $this->createIndex(null, self::PRESETS, ['component', 'isDefault'], false);
        $this->createIndex(null, self::PRESETS, ['component'], false);
    }

    // Pre:  fieldslibrary_preset_reviews does not exist
    // Post: fieldslibrary_preset_reviews exists with id, presetUid (indexed), status (indexed), note, userId
    //       (foreign key to users, set null on delete), dateCreated, dateUpdated and uid
    private function createReviewsTable(): void
    {
        $this->createTable(self::REVIEWS, [
            'id' => $this->primaryKey(),
            'presetUid' => $this->char(36)->notNull(),
            'status' => $this->string(16)->notNull()->defaultValue('open'),
            'note' => $this->text()->null(),
            'userId' => $this->integer()->null(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        $this->createIndex(null, self::REVIEWS, ['presetUid'], false);
        $this->createIndex(null, self::REVIEWS, ['status'], false);
        $this->addForeignKey(null, self::REVIEWS, ['userId'], Table::USERS, ['id'], 'SET NULL', null);
    }

    // Pre:  fieldslibrary_import_items does not exist
    // Post: fieldslibrary_import_items exists (ASSEMBLY-LINE §5): one row per Figma component set the line has
    //       touched, unique on (fileKey, nodeId); its Figma status ('unknown' until a sync reads it) and
    //       fingerprint at the last sync, and the verdict with the import fingerprint it was given on;
    //       verdictBy is a foreign key to users, set null on delete
    private function createImportItemsTable(): void
    {
        $this->createTable(self::IMPORT_ITEMS, [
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

        $this->createIndex(null, self::IMPORT_ITEMS, ['fileKey', 'nodeId'], true);
        $this->createIndex(null, self::IMPORT_ITEMS, ['fileKey'], false);
        $this->addForeignKey(null, self::IMPORT_ITEMS, ['verdictBy'], Table::USERS, ['id'], 'SET NULL', null);
    }

    // Pre:  fieldslibrary_import_items exists; fieldslibrary_import_problems does not
    // Post: fieldslibrary_import_problems exists (ASSEMBLY-LINE §2, §5): an item's problems, deleted with it;
    //       indexed by (itemId, status) and (itemId, key), the stable key a check matches its findings by;
    //       createdBy and resolvedBy are foreign keys to users, set null on delete
    private function createImportProblemsTable(): void
    {
        $this->createTable(self::IMPORT_PROBLEMS, [
            'id' => $this->primaryKey(),
            'itemId' => $this->integer()->notNull(),
            'source' => $this->string(16)->notNull(),
            'subject' => $this->string(16)->null(),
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

        $this->createIndex(null, self::IMPORT_PROBLEMS, ['itemId', 'status'], false);
        $this->createIndex(null, self::IMPORT_PROBLEMS, ['itemId', 'key'], false);
        $this->addForeignKey(null, self::IMPORT_PROBLEMS, ['itemId'], self::IMPORT_ITEMS, ['id'], 'CASCADE', null);
        $this->addForeignKey(null, self::IMPORT_PROBLEMS, ['createdBy'], Table::USERS, ['id'], 'SET NULL', null);
        $this->addForeignKey(null, self::IMPORT_PROBLEMS, ['resolvedBy'], Table::USERS, ['id'], 'SET NULL', null);
    }

    // Pre:  fieldslibrary_import_items exists; fieldslibrary_import_events does not
    // Post: fieldslibrary_import_events exists (ASSEMBLY-LINE §5): an item's history, deleted with it, indexed
    //       by (itemId, dateCreated); its data is JSON; userId is a foreign key to users, set null on delete
    private function createImportEventsTable(): void
    {
        $this->createTable(self::IMPORT_EVENTS, [
            'id' => $this->primaryKey(),
            'itemId' => $this->integer()->notNull(),
            'type' => $this->string(16)->notNull(),
            'data' => $this->json()->null(),
            'userId' => $this->integer()->null(),
            'dateCreated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        $this->createIndex(null, self::IMPORT_EVENTS, ['itemId', 'dateCreated'], false);
        $this->addForeignKey(null, self::IMPORT_EVENTS, ['itemId'], self::IMPORT_ITEMS, ['id'], 'CASCADE', null);
        $this->addForeignKey(null, self::IMPORT_EVENTS, ['userId'], Table::USERS, ['id'], 'SET NULL', null);
    }

    // Pre:  fieldslibrary_preset_refs does not exist
    // Post: fieldslibrary_preset_refs exists (schema 2.29.0): indexed PresetField references per element, site and
    //       layout element uid, deleted automatically with their element
    private function createPresetRefsTable(): void
    {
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
}
