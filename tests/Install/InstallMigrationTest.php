<?php

use craft\db\Migration;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineStore;
use celo4ever\fieldslibrary\line\Problem;
use celo4ever\fieldslibrary\migrations\Install;
use celo4ever\fieldslibrary\migrations\m261023_000800_fl_import_line as ImportLine;
use celo4ever\fieldslibrary\migrations\m261023_000900_fl_import_events_data as EventsData;
use celo4ever\fieldslibrary\migrations\m261127_002800_fl_problem_subject as ProblemSubject;
use celo4ever\fieldslibrary\records\PresetRecord;
use celo4ever\fieldslibrary\services\Reviews;

// The install migration (docs/specs/P5-INSTALL.md §1). Craft runs it only from Plugin::install() and
// Plugin::uninstall(): MigrationManager::getNewMigrations() lists only files matching FL_INM_MIGRATION_NAME,
// so migrate/up never runs it on a site where the plugin is installed.

// The pattern of vendor/craftcms/cms/src/db/MigrationManager.php getNewMigrations().
const FL_INM_MIGRATION_NAME = '/^(m\d{6}_\d{6}_.*?)\.php$/';

describe('the Install migration', function () {
    $dir = dirname(__DIR__, 2) . '/src/migrations';

    it('is a migration that migrate/up never lists', function () use ($dir) {
        expect(is_subclass_of(Install::class, Migration::class))->toBeTrue()
            ->and(preg_match(FL_INM_MIGRATION_NAME, 'Install.php'))->toBe(0);

        foreach (array_map('basename', glob($dir . '/*.php') ?: []) as $file) {
            if ($file !== 'Install.php') {
                expect(preg_match(FL_INM_MIGRATION_NAME, $file))->toBe(1, $file);
            }
        }
    });

    it('creates the six plugin tables, and only them, under the names the record and the services read', function () use ($dir) {
        $source = (string) file_get_contents($dir . '/Install.php');

        expect(substr_count($source, '$this->createTable('))->toBe(6)
            ->and($source)->toContain('$this->createTable(self::PRESETS, [')
            ->and($source)->toContain('$this->createTable(self::REVIEWS, [')
            ->and($source)->toContain('$this->createTable(self::IMPORT_ITEMS, [')
            ->and($source)->toContain('$this->createTable(self::IMPORT_PROBLEMS, [')
            ->and($source)->toContain('$this->createTable(self::IMPORT_EVENTS, [')
            ->and($source)->toContain('$this->createTable(self::PRESET_REFS, [')
            ->and($source)->not->toMatch('/new m\d{6}_\d{6}_/')
            ->and(Install::PRESETS)->toBe(PresetRecord::tableName())
            ->and(Install::REVIEWS)->toBe(Reviews::TABLE)
            ->and(Install::PRESET_REFS)->toBe(\celo4ever\fieldslibrary\services\PresetRefIndex::TABLE)
            ->and([Install::IMPORT_ITEMS, Install::IMPORT_PROBLEMS, Install::IMPORT_EVENTS])->toBe([LineStore::ITEMS, LineStore::PROBLEMS, LineStore::EVENTS]);
    });

    it('drops every table it creates on uninstall, the line\'s problems and events before their items', function () use ($dir) {
        $source = (string) file_get_contents($dir . '/Install.php');
        $down = substr($source, (int) strpos($source, 'public function safeDown(): bool'), 600);

        expect($down)->toContain("\$this->dropTableIfExists(self::PRESET_REFS);\n        \$this->dropTableIfExists(self::IMPORT_EVENTS);\n        \$this->dropTableIfExists(self::IMPORT_PROBLEMS);\n        \$this->dropTableIfExists(self::IMPORT_ITEMS);\n        \$this->dropTableIfExists(self::REVIEWS);\n        \$this->dropTableIfExists(self::PRESETS);");
    });

    it('creates the presets columns and indexes of contract §3 and §6.3', function () use ($dir) {
        $source = (string) file_get_contents($dir . '/Install.php');

        foreach ([
            "'component' => \$this->string(64)->notNull()",
            "'variant' => \$this->string(64)->notNull()",
            "'handle' => \$this->string(64)->notNull()",
            "'name' => \$this->string()->notNull()",
            "'settingsVersion' => \$this->integer()->notNull()->defaultValue(1)",
            "'settings' => \$this->json()->notNull()",
            "'source' => \$this->string(16)->notNull()->defaultValue('user')",
            "'shippedHash' => \$this->char(40)->null()",
            "'isDefault' => \$this->boolean()->notNull()->defaultValue(false)",
            "'sortOrder' => \$this->integer()->notNull()->defaultValue(0)",
            "\$this->createIndex(null, self::PRESETS, ['uid'], true)",
            "\$this->createIndex(null, self::PRESETS, ['component', 'handle'], false)",
            "\$this->createIndex(null, self::PRESETS, ['component', 'isDefault'], false)",
            "\$this->createIndex(null, self::PRESETS, ['component'], false)",
        ] as $line) {
            expect($source)->toContain($line);
        }
        expect($source)->not->toContain('legacyUid');
    });
});

// Pre:  $source is a migration's PHP source; $table the class constant of a table it creates ('ITEMS')
// Post: returns the lines of that table's definition: its columns (from its createTable call up to the call's
//       end) and every createIndex and addForeignKey on it, trimmed, the constant written TABLE, so two
//       migrations that name the table by other constants compare equal
function fl_inm_definition(string $source, string $table): array
{
    $start = strpos($source, "\$this->createTable(self::{$table}, [");
    if ($start === false) {
        return [];
    }
    $end = strpos($source, ']);', $start);
    $lines = array_map('trim', explode("\n", substr($source, $start, $end - $start)));
    preg_match_all('/\$this->(?:createIndex|addForeignKey)\(null, self::' . $table . ',[^;]*;/', $source, $m);
    $lines = array_filter([...array_slice($lines, 1), ...$m[0]], static fn (string $l): bool => $l !== '');

    return array_values(array_map(static fn (string $l): string => str_replace("self::{$table}", 'TABLE', $l), $lines));
}

// The problems' measured subject, which schema 2.24.1 adds (m261127_002800_fl_problem_subject).
const FL_INM_PROBLEM_SUBJECT = "'subject' => \$this->string(16)->null(),";

describe('the import line tables (schema 2.7.0, docs/figma/ASSEMBLY-LINE.md §5)', function () {
    $dir = dirname(__DIR__, 2) . '/src/migrations';
    $install = (string) file_get_contents($dir . '/Install.php');
    $migration = (string) file_get_contents($dir . '/m261023_000800_fl_import_line.php');

    it('are created by the migration as Install creates them on a fresh install, but the columns later schemas add', function () use ($install, $migration) {
        // A later schema's column, which its own migration adds to a site installed before it.
        $later = [FL_INM_PROBLEM_SUBJECT];
        foreach (['ITEMS' => 'IMPORT_ITEMS', 'PROBLEMS' => 'IMPORT_PROBLEMS', 'EVENTS' => 'IMPORT_EVENTS'] as $own => $installs) {
            $theirs = array_values(array_diff(fl_inm_definition($install, $installs), $later));
            $mine = fl_inm_definition($migration, $own);
            // Install names the items table IMPORT_ITEMS where the migration's foreign keys say ITEMS.
            $theirs = array_map(static fn (string $l): string => str_replace('self::IMPORT_ITEMS', 'self::ITEMS', $l), $theirs);

            expect($mine)->not->toBe([])
                ->and($mine)->toBe($theirs, $own);
        }
        expect([ImportLine::ITEMS, ImportLine::PROBLEMS, ImportLine::EVENTS])->toBe([Install::IMPORT_ITEMS, Install::IMPORT_PROBLEMS, Install::IMPORT_EVENTS]);
    });

    it('hold the columns of §5, keyed and linked as the reviews are', function () use ($migration) {
        foreach ([
            "'fileKey' => \$this->string(64)->notNull()",
            "'nodeId' => \$this->string(64)->notNull()",
            "'figmaStatus' => \$this->string(16)->notNull()->defaultValue('unknown')",
            "'figmaHash' => \$this->string(64)->null()",
            "'figmaSyncedAt' => \$this->dateTime()->null()",
            "'verdict' => \$this->string(16)->null()",
            "'verdictHash' => \$this->string(64)->null()",
            "'verdictBy' => \$this->integer()->null()",
            "'verdictAt' => \$this->dateTime()->null()",
            "'note' => \$this->text()->null()",
            "\$this->createIndex(null, self::ITEMS, ['fileKey', 'nodeId'], true);",
            "'itemId' => \$this->integer()->notNull()",
            "'source' => \$this->string(16)->notNull()",
            "'message' => \$this->text()->notNull()",
            "'fix' => \$this->text()->null()",
            "'target' => \$this->string(16)->notNull()",
            "'figmaNodeId' => \$this->string(64)->null()",
            "'cmsNode' => \$this->string(128)->null()",
            "'presetUid' => \$this->char(36)->null()",
            "'breakpoint' => \$this->string(16)->null()",
            "'key' => \$this->char(40)->null()",
            "'status' => \$this->string(16)->notNull()->defaultValue('open')",
            "'channelRef' => \$this->string(64)->null()",
            "'resolvedAt' => \$this->dateTime()->null()",
            "\$this->createIndex(null, self::PROBLEMS, ['itemId', 'key'], false);",
            "\$this->addForeignKey(null, self::PROBLEMS, ['itemId'], self::ITEMS, ['id'], 'CASCADE', null);",
            "'type' => \$this->string(16)->notNull()",
            "'data' => \$this->json()->null()",
            "\$this->addForeignKey(null, self::EVENTS, ['itemId'], self::ITEMS, ['id'], 'CASCADE', null);",
            "\$this->addForeignKey(null, self::EVENTS, ['userId'], Table::USERS, ['id'], 'SET NULL', null);",
        ] as $line) {
            expect($migration)->toContain($line);
        }
    });

    it('hold every event type, status, source and target the line writes in their columns', function () use ($install, $migration) {
        $tables = [[$install, 'IMPORT_EVENTS', 'IMPORT_PROBLEMS'], [$migration, 'EVENTS', 'PROBLEMS']];
        $columns = [['events', 'type', Line::EVENTS], ['problems', 'status', Problem::STATUSES], ['problems', 'source', array_keys(Problem::SOURCES)], ['problems', 'target', array_keys(Problem::TARGETS)]];
        foreach ($tables as [$source, $events, $problems]) {
            foreach ($columns as [$table, $column, $values]) {
                $definition = implode("\n", fl_inm_definition($source, $table === 'events' ? $events : $problems));
                preg_match("/'{$column}' => \\\$this->string\\((\\d+)\\)/", $definition, $width);

                expect($width)->not->toBe([], $column)
                    ->and(max(array_map('strlen', $values)))->toBeLessThanOrEqual((int) $width[1], $column);
            }
        }
    });

    it('are a new schema, 2.7.0, and the migration\'s down drops them', function () use ($migration) {
        $down = substr($migration, (int) strpos($migration, 'public function safeDown(): bool'), 400);

        expect(ImportLine::SCHEMA_VERSION)->toBe('2.7.0')
            ->and(is_subclass_of(ImportLine::class, Migration::class))->toBeTrue()
            ->and($down)->toContain("\$this->dropTableIfExists(self::EVENTS);\n        \$this->dropTableIfExists(self::PROBLEMS);\n        \$this->dropTableIfExists(self::ITEMS);\n\n        return true;");
    });
});

describe('the import line events\' data (schema 2.7.1)', function () {
    it('is stored as the array, which the DB layer encodes once into the JSON column', function () {
        $store = (string) file_get_contents(dirname(__DIR__, 2) . '/src/line/LineStore.php');
        $insert = substr($store, (int) strpos($store, 'public function insertEvent('), 600);

        expect($insert)->toContain("'data' => \$data,")
            ->and($insert)->not->toContain('json_encode');
    });

    it('repairs a row 2.7.0 stored as a JSON string, leaving every other row as it is', function () {
        $data = ['action' => 'resolved', 'problem' => 12, 'from' => 'open', 'note' => 'résolu'];
        $twice = json_encode(json_encode($data, JSON_UNESCAPED_UNICODE), JSON_UNESCAPED_UNICODE);

        expect(EventsData::repaired($twice))->toBe($data)
            ->and(EventsData::repaired(json_encode(json_encode([]))))->toBe([])
            ->and(EventsData::repaired(json_encode($data)))->toBeNull()
            ->and(EventsData::repaired(null))->toBeNull()
            ->and(EventsData::repaired('"not json inside"'))->toBeNull()
            ->and(EventsData::repaired('{broken'))->toBeNull();
    });

    it('is schema 2.7.1, which the plugin has reached, and its down changes nothing', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261023_000900_fl_import_events_data.php');
        preg_match("/public string \\\$schemaVersion = '([\\d.]+)';/", $plugin, $declared);

        expect(EventsData::SCHEMA_VERSION)->toBe('2.7.1')
            ->and(version_compare($declared[1] ?? '0', '2.7.1', '>='))->toBeTrue()
            ->and(is_subclass_of(EventsData::class, Migration::class))->toBeTrue()
            ->and(substr($migration, (int) strpos($migration, 'public function safeDown(): bool'), 80))->toContain('return true;');
    });
});

describe('the import line problems\' measured subject (schema 2.24.1)', function () {
    $dir = dirname(__DIR__, 2) . '/src/migrations';

    it('is a column Install creates on a fresh install and the migration adds to a site installed before it, wide enough for every subject', function () use ($dir) {
        $migration = (string) file_get_contents($dir . '/m261127_002800_fl_problem_subject.php');
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        preg_match("/public string \\\$schemaVersion = '([\\d.]+)';/", $plugin, $declared);

        expect(fl_inm_definition((string) file_get_contents($dir . '/Install.php'), 'IMPORT_PROBLEMS'))->toContain(FL_INM_PROBLEM_SUBJECT)
            ->and($migration)->toContain("\$this->addColumn(self::PROBLEMS, 'subject', \$this->string(16)->null());")
            ->and($migration)->toContain("\$this->dropColumn(self::PROBLEMS, 'subject');")
            ->and(ProblemSubject::PROBLEMS)->toBe(Install::IMPORT_PROBLEMS)
            ->and(ProblemSubject::SCHEMA_VERSION)->toBe('2.24.1')
            ->and(version_compare($declared[1] ?? '0', '2.24.1', '>='))->toBeTrue()
            ->and(max(array_map('strlen', Problem::SUBJECTS)))->toBeLessThanOrEqual(16);
    });
});
