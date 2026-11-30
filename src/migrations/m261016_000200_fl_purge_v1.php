<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use craft\db\Query;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\services\ProjectConfig;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\editor\BrandVars;
use yii\db\Expression;

/**
 * The P6 v1 purge (docs/internal/records/P6-PURGE.md). plan() reads what is there; safeUp() checks the plan, then, in order:
 * 1. moves the Brand from the v1 paths (fieldsLibrary.presets.brand.<uid>, fieldsLibrary.brandColors.<uid>) to
 *    Brand::CONFIG_PATH, unless a Brand is stored there already. The CSS of the new map must declare every
 *    value the _fl-brand.css on disk declares (changedDeclarations()), or nothing is written; the export after
 *    the move must give the planned bytes;
 * 2. removes fieldsLibrary.presets (every v1 preset entry, the Brand entry included) and fieldsLibrary.brandColors
 *    through the Project Config API;
 * 3. drops the V1_TABLES that information_schema lists, fieldslibrary_fields last (the foreign key parent of the
 *    preset tables); KEPT_TABLES and any other fieldslibrary_* table stay;
 * 4. removes legacyUid from every fieldsLibrary.componentPresets.<component>.<uid> entry, then drops the
 *    fieldslibrary_presets.legacyUid column and its index.
 *
 * The Project Config steps (1, 2 and the entries of 4) run only while the plugin schema version in the project
 * config files is below SCHEMA_VERSION: an environment whose files already hold them gets them from
 * project-config/apply. Each step changes only what is still there, so a second run finishes a partial one.
 * MySQL commits DDL implicitly and Craft writes Project Config at the end of the request, so the transaction
 * cannot undo a failure after step 2; the rollback is the DDEV snapshot v2-p6-pre-purge. down: irreversible.
 *
 * @internal
 */
class m261016_000200_fl_purge_v1 extends Migration
{
    public const SCHEMA_VERSION = '2.1.0';

    public const V1_PRESETS_PATH = 'fieldsLibrary.presets';

    public const V1_BRAND_PATH = 'fieldsLibrary.presets.brand';

    public const V1_COLORS_PATH = 'fieldsLibrary.brandColors';

    // The v1 tables, children first: the 17 preset tables, the Brand tables, the Figma import log, then
    // fieldslibrary_fields, which every preset table references.
    public const V1_TABLES = [
        'fieldslibrary_brands',
        'fieldslibrary_button_style',
        'fieldslibrary_carousel',
        'fieldslibrary_columns',
        'fieldslibrary_content',
        'fieldslibrary_cta',
        'fieldslibrary_entries',
        'fieldslibrary_faqs',
        'fieldslibrary_feature',
        'fieldslibrary_footer',
        'fieldslibrary_hero',
        'fieldslibrary_hero_carousel',
        'fieldslibrary_link_style',
        'fieldslibrary_nav',
        'fieldslibrary_section',
        'fieldslibrary_testimonials_card',
        'fieldslibrary_testimonials_layout',
        'fieldslibrary_brand',
        'fieldslibrary_brand_color',
        'fieldslibrary_figma_import',
        'fieldslibrary_fields',
    ];

    public const KEPT_TABLES = ['fieldslibrary_presets', 'fieldslibrary_preset_reviews'];

    public const LEGACY_UID = 'legacyUid';

    private const PRESETS_TABLE = '{{%fieldslibrary_presets}}';

    // v1 entry key => [section, key] (or [section, role, key]) of the fieldsLibrary.brand map.
    private const V1_BRAND_KEYS = [
        'color_primary' => ['colors', 'primary', 'hex'],
        'color_primary_role' => ['colors', 'primary', 'role'],
        'use_secondary_accent' => ['colors', 'secondary', 'enabled'],
        'color_secondary' => ['colors', 'secondary', 'hex'],
        'color_secondary_role' => ['colors', 'secondary', 'role'],
        'color_neutral' => ['colors', 'neutral', 'hex'],
        'gradient_enabled' => ['gradient', 'enabled'],
        'gradient_from' => ['gradient', 'from'],
        'gradient_to' => ['gradient', 'to'],
        'font_principal' => ['fonts', 'principal', 'family'],
        'font_principal_source' => ['fonts', 'principal', 'source'],
        'font_principal_url' => ['fonts', 'principal', 'url'],
        'font_principal_tracking' => ['fonts', 'principal', 'tracking'],
        'fontPrincipalAssetId' => ['fonts', 'principal', 'assetUid'],
        'use_secondary_font' => ['fonts', 'secondary', 'enabled'],
        'font_secondary' => ['fonts', 'secondary', 'family'],
        'font_secondary_source' => ['fonts', 'secondary', 'source'],
        'font_secondary_url' => ['fonts', 'secondary', 'url'],
        'font_secondary_tracking' => ['fonts', 'secondary', 'tracking'],
        'fontSecondaryAssetId' => ['fonts', 'secondary', 'assetUid'],
        'spacing_base' => ['spacing', 'base'],
        'spacing_xs' => ['spacing', 'xs'],
        'spacing_sm' => ['spacing', 'sm'],
        'spacing_md' => ['spacing', 'md'],
        'spacing_lg' => ['spacing', 'lg'],
        'spacing_xl' => ['spacing', 'xl'],
        'spacing_2xl' => ['spacing', '2xl'],
        'layout_section_py' => ['layout', 'sectionPy'],
        'layout_section_px' => ['layout', 'sectionPx'],
        'radius_sm' => ['radius', 'sm'],
        'radius_md' => ['radius', 'md'],
        'radius_lg' => ['radius', 'lg'],
        'radius_full' => ['radius', 'full'],
    ];

    // The v1 type_roles family of the secondary font.
    private const V1_SECONDARY_FAMILY = 'secundaria';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: the four steps above ran (each printing what it did), or nothing was written and false is
    //       returned when the plan is blocked (a Brand CSS that would change, a foreign key from a kept table
    //       to a v1 table)
    public function safeUp(): bool
    {
        $plan = $this->plan();
        $blockers = self::blockers($plan);
        if ($blockers !== []) {
            foreach ($blockers as $blocker) {
                echo "    > blocked: {$blocker}\n";
            }
            echo "    > nothing was written\n";

            return false;
        }

        $projectConfig = Craft::$app->getProjectConfig();
        if ($plan['configPending']) {
            $this->moveBrand($projectConfig, $plan['brand']);
            $this->removeV1Config($projectConfig);
        } else {
            echo "    > Project Config steps skipped: the project config files are at schema {$plan['schemaVersion']}\n";
        }
        $this->dropV1Tables($plan['tables']);
        if ($plan['configPending']) {
            $this->stripLegacyUidConfig($projectConfig);
        }
        $this->dropLegacyUidColumn();

        return true;
    }

    // Pre:  none
    // Post: prints why the purge cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261016_000200_fl_purge_v1 cannot be reverted: it deletes the v1 data. Restore the DDEV snapshot v2-p6-pre-purge with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  the Craft application is bootstrapped
    // Post: returns, writing nothing: configPending and schemaVersion (configPending()); brand (brandPlan());
    //       v1Config: presets (v1 key => entry count), presetEntries, brandColors; tables (tablePlan());
    //       legacyUid: config (componentPresets entries holding the key), column (whether it exists), rows
    //       (rows with a value)
    public function plan(): array
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.fields-library.schemaVersion', true);
        $presets = $projectConfig->get(self::V1_PRESETS_PATH);
        $counts = [];
        foreach (is_array($presets) ? $presets : [] as $key => $entries) {
            $counts[(string) $key] = is_array($entries) ? count(array_filter($entries, 'is_array')) : 0;
        }
        ksort($counts);
        $colors = $projectConfig->get(self::V1_COLORS_PATH);

        $legacyEntries = 0;
        foreach (self::componentPresetEntries($projectConfig->get(Preset::CONFIG_ROOT)) as $payload) {
            $legacyEntries += array_key_exists(self::LEGACY_UID, $payload) ? 1 : 0;
        }
        $column = $this->db->columnExists(self::PRESETS_TABLE, self::LEGACY_UID, true);

        return [
            'configPending' => self::configPending($schemaVersion),
            'schemaVersion' => is_scalar($schemaVersion) ? (string) $schemaVersion : null,
            'brand' => $this->brandPlan($projectConfig),
            'v1Config' => [
                'presets' => $counts,
                'presetEntries' => array_sum($counts),
                'brandColors' => is_array($colors) ? count(array_filter($colors, 'is_array')) : 0,
            ],
            'tables' => $this->tablePlan(),
            'legacyUid' => [
                'config' => $legacyEntries,
                'column' => $column,
                'rows' => $column ? (int) (new Query())->from(self::PRESETS_TABLE)->where(['not', [self::LEGACY_UID => null]])->count('*', $this->db) : 0,
            ],
        ];
    }

    // Pre:  $schemaVersion is plugins.fields-library.schemaVersion from the project config files (or null)
    // Post: returns whether the Project Config steps are still to make: no schema version, or one below
    //       SCHEMA_VERSION
    public static function configPending(mixed $schemaVersion): bool
    {
        return !is_string($schemaVersion) || version_compare($schemaVersion, self::SCHEMA_VERSION, '<');
    }

    // Pre:  $plan is plan()'s result
    // Post: returns why safeUp() must not write anything: the Brand CSS would change on the move, or a table
    //       that stays references a table that is dropped; [] when nothing blocks
    public static function blockers(array $plan): array
    {
        $blockers = [];
        $brand = $plan['brand'];
        if ($plan['configPending'] && $brand['action'] === 'move' && $brand['changed'] !== []) {
            $changes = [];
            foreach ($brand['changed'] as $name => [$before, $after]) {
                $changes[] = "{$name} {$before} → " . ($after ?? 'none');
            }
            $blockers[] = sprintf(
                'the moved Brand would change what %s declares (%s); restore the file the v1 Brand was exported to',
                $brand['cssPath'],
                implode(', ', $changes),
            );
        }
        foreach ($plan['tables']['blockingForeignKeys'] as $fk) {
            $blockers[] = "{$fk['table']}.{$fk['name']} references {$fk['references']}, which is dropped";
        }

        return $blockers;
    }

    // Pre:  $uid is the v1 Brand entry's uid; $entry the fieldsLibrary.presets.brand.<uid> value (null when
    //       there is none); $colors the fieldsLibrary.brandColors map (uid => {name, slug, hex, sort_order})
    // Post: returns the Brand model of the v1 entry: each present v1 key mapped to its place in the
    //       fieldsLibrary.brand map (type_roles decoded, keyed by slot, the family 'secundaria' as 'secondary';
    //       sort_order as sortOrder), then read by BrandModel::fromConfig(), so a missing key takes the
    //       BrandModel::defaults() value
    public static function brandFromV1(string $uid, ?array $entry, array $colors): array
    {
        $entry ??= [];
        $config = ['uid' => $uid];
        foreach (self::V1_BRAND_KEYS as $key => $path) {
            if (array_key_exists($key, $entry)) {
                $node = &$config;
                foreach ($path as $segment) {
                    $node = &$node[$segment];
                }
                $node = $entry[$key];
                unset($node);
            }
        }

        if (array_key_exists('type_roles', $entry)) {
            $roles = is_array($entry['type_roles']) ? $entry['type_roles'] : json_decode((string) $entry['type_roles'], true);
            $config['typeScale'] = [];
            foreach (is_array($roles) ? $roles : [] as $role) {
                if (is_array($role) && is_string($role['slot'] ?? null)) {
                    if (($role['family'] ?? null) === self::V1_SECONDARY_FAMILY) {
                        $role['family'] = 'secondary';
                    }
                    $config['typeScale'][$role['slot']] = $role;
                }
            }
        }

        foreach ($colors as $colorUid => $color) {
            if (is_array($color)) {
                $config['colors']['extra'][(string) $colorUid] = [
                    'hex' => $color['hex'] ?? null,
                    'name' => $color['name'] ?? '',
                    'slug' => $color['slug'] ?? '',
                    'sortOrder' => $color['sort_order'] ?? 0,
                ];
            }
        }

        return BrandModel::fromConfig($config);
    }

    // Pre:  $css is the CSS of the moved Brand; $onDisk the _fl-brand.css it replaces
    // Post: returns name => [value on disk, value in $css or null] for every --fl-* declaration of $onDisk that
    //       $css drops or gives another value; a declaration only $css has, a @font-face, a fallback face in a
    //       font stack (FontFallback) and a dropped font letter spacing (a text style's since schema 2) are no
    //       change, since they are what a later CSS writer gives the same Brand
    public static function changedDeclarations(string $css, string $onDisk): array
    {
        $planned = BrandVars::parseCss($css);
        $changed = [];
        foreach (BrandVars::parseCss($onDisk) as $name => $value) {
            $after = $planned[$name] ?? null;
            // Since schema 2 (2.15.0) a font's letter spacing is each text style's (--fl-text-<style>-tracking), which
            // the comparison holds; the font's own variable is gone.
            if ($after === null && preg_match('/^--fl-font-[a-z0-9-]+-tracking$/D', (string) $name) === 1) {
                continue;
            }
            if ($after === null || self::withoutFallbackFaces($after) !== self::withoutFallbackFaces($value)) {
                $changed[$name] = [$value, $after];
            }
        }

        return $changed;
    }

    // Pre:  $payload is a fieldsLibrary.componentPresets.<component>.<uid> value
    // Post: returns it without its legacyUid key
    public static function withoutLegacyUid(array $payload): array
    {
        unset($payload[self::LEGACY_UID]);

        return $payload;
    }

    // Pre:  $projectConfig is loaded
    // Post: returns the Brand step: action 'kept' (a Brand is at Brand::CONFIG_PATH already), 'move' (a v1
    //       entry or v1 colour exists) or 'none' (nothing anywhere: the defaults apply); v1Uid (the lowest uid
    //       under V1_BRAND_PATH, else the default uid), v1Entries, v1Colors; for 'move': model and config (the
    //       map to store), css (the CSS of that map read back as Project Config stores it), cssPath, cssOnDisk
    //       (null when the file is missing) and changed (changedDeclarations() against cssOnDisk; [] without a
    //       file); for 'kept': css, cssPath, cssOnDisk, identical (css === cssOnDisk) of the stored Brand
    private function brandPlan(ProjectConfig $projectConfig): array
    {
        $entries = $projectConfig->get(self::V1_BRAND_PATH);
        $entries = is_array($entries) ? array_filter($entries, 'is_array') : [];
        ksort($entries);
        $uid = array_key_first($entries);
        $colors = $projectConfig->get(self::V1_COLORS_PATH);
        $colors = is_array($colors) ? array_filter($colors, 'is_array') : [];
        $stored = $projectConfig->get(Brand::CONFIG_PATH);
        $cssPath = (string) Craft::getAlias(Brand::CSS_FILE);
        $cssOnDisk = is_file($cssPath) ? (string) file_get_contents($cssPath) : null;
        $plan = [
            'action' => 'none',
            'v1Uid' => $uid !== null ? (string) $uid : BrandModel::defaultUid(),
            'v1Entries' => count($entries),
            'v1Colors' => count($colors),
            'cssPath' => $cssPath,
            'cssOnDisk' => $cssOnDisk,
        ];

        if (is_array($stored)) {
            $css = Brand::service()->css(BrandModel::fromConfig($stored));

            return ['action' => 'kept', 'css' => $css, 'identical' => $css === $cssOnDisk] + $plan;
        }
        if ($entries === [] && $colors === []) {
            return $plan;
        }

        $model = self::brandFromV1($plan['v1Uid'], $uid !== null ? $entries[$uid] : null, $colors);
        $config = BrandModel::toConfig($model);
        $css = Brand::service()->css(BrandModel::fromConfig(ProjectConfigHelper::cleanupConfig($config)));

        $changed = $cssOnDisk === null ? [] : self::changedDeclarations($css, $cssOnDisk);

        return ['action' => 'move', 'model' => $model, 'config' => $config, 'css' => $css, 'changed' => $changed] + $plan;
    }

    // Pre:  none
    // Post: returns the table step: drop (V1_TABLES present, in V1_TABLES order, name => rows), kept
    //       (KEPT_TABLES present, name => rows), other (any other fieldslibrary_* table, left as it is),
    //       blockingForeignKeys ([{table, name, references}] for a foreign key from a table that stays to one
    //       that is dropped); names without the table prefix, listed from information_schema
    private function tablePlan(): array
    {
        $prefix = $this->db->tablePrefix;
        $schema = $this->db->getIsPgsql() ? new Expression('current_schema()') : new Expression('DATABASE()');
        $names = (new Query())
            ->select(['name' => 'table_name'])
            ->from('information_schema.tables')
            ->where(['table_schema' => $schema, 'table_type' => 'BASE TABLE'])
            ->andWhere(['like', 'table_name', $prefix . 'fieldslibrary%', false])
            ->column($this->db);
        $present = [];
        foreach ($names as $name) {
            if (str_starts_with((string) $name, $prefix . 'fieldslibrary_')) {
                $present[] = substr((string) $name, strlen($prefix));
            }
        }

        $rows = fn (string $table): int => (int) (new Query())->from("{{%{$table}}}")->count('*', $this->db);
        $drop = [];
        foreach (self::V1_TABLES as $table) {
            if (in_array($table, $present, true)) {
                $drop[$table] = $rows($table);
            }
        }
        $kept = [];
        foreach (self::KEPT_TABLES as $table) {
            if (in_array($table, $present, true)) {
                $kept[$table] = $rows($table);
            }
        }
        $other = array_values(array_diff($present, self::V1_TABLES, self::KEPT_TABLES));
        sort($other);

        $dropped = array_map(static fn (string $t): string => $prefix . $t, array_keys($drop));
        $blocking = [];
        foreach ($this->db->getSchema()->getTableSchemas('', true) as $tableSchema) {
            if (in_array($tableSchema->name, $dropped, true)) {
                continue;
            }
            foreach ($tableSchema->foreignKeys as $fkName => $fk) {
                if (in_array($fk[0], $dropped, true)) {
                    $blocking[] = ['table' => $tableSchema->name, 'name' => (string) $fkName, 'references' => $fk[0]];
                }
            }
        }

        return ['drop' => $drop, 'kept' => $kept, 'other' => $other, 'blockingForeignKeys' => $blocking];
    }

    // Pre:  $brand is plan()'s brand step and not blocked
    // Post: for 'move', Brand::CONFIG_PATH holds $brand['config'] and _fl-brand.css holds $brand['css']
    //       (throws \RuntimeException when the export gives other bytes); prints the outcome and the sha1 of the
    //       CSS file before and after
    private function moveBrand(ProjectConfig $projectConfig, array $brand): void
    {
        if ($brand['action'] === 'kept') {
            echo '    > Brand already at ' . Brand::CONFIG_PATH . ' (kept); its CSS ' . ($brand['identical'] ? 'equals' : 'differs from') . " {$brand['cssPath']}\n";

            return;
        }
        if ($brand['action'] === 'none') {
            echo "    > no v1 Brand to move; the Brand defaults apply\n";

            return;
        }

        $before = $brand['cssOnDisk'];
        $projectConfig->set(Brand::CONFIG_PATH, $brand['config'], 'Move the Brand to ' . Brand::CONFIG_PATH);
        $export = Brand::service()->exportCss();
        if ($export['css'] !== $brand['css']) {
            throw new \RuntimeException('The Brand export after the move does not match the planned CSS.');
        }
        $after = is_file($export['path']) ? (string) file_get_contents($export['path']) : null;
        printf(
            "    > Brand %s moved to %s (%d v1 entr%s, %d extra colour%s); %s %s (sha1 before %s, after %s)\n",
            $brand['v1Uid'],
            Brand::CONFIG_PATH,
            $brand['v1Entries'],
            $brand['v1Entries'] === 1 ? 'y' : 'ies',
            $brand['v1Colors'],
            $brand['v1Colors'] === 1 ? '' : 's',
            $export['path'],
            $export['written'] ? 'rewritten' : 'unchanged',
            $before !== null ? sha1($before) : 'none',
            $after !== null ? sha1($after) : 'none',
        );
    }

    // Pre:  none
    // Post: no entry under V1_PRESETS_PATH or V1_COLORS_PATH is left: each v1 entry is removed, then each path
    //       itself; prints the counts
    private function removeV1Config(ProjectConfig $projectConfig): void
    {
        $removed = 0;
        $presets = $projectConfig->get(self::V1_PRESETS_PATH);
        foreach (is_array($presets) ? $presets : [] as $key => $entries) {
            foreach (is_array($entries) ? $entries : [] as $uid => $entry) {
                if (is_array($entry)) {
                    $projectConfig->remove(self::V1_PRESETS_PATH . ".{$key}.{$uid}", "Remove the v1 {$key} preset {$uid}");
                    $removed++;
                }
            }
        }
        $colors = 0;
        $entries = $projectConfig->get(self::V1_COLORS_PATH);
        foreach (is_array($entries) ? $entries : [] as $uid => $entry) {
            if (is_array($entry)) {
                $projectConfig->remove(self::V1_COLORS_PATH . ".{$uid}", "Remove the v1 brand colour {$uid}");
                $colors++;
            }
        }
        foreach ([self::V1_PRESETS_PATH, self::V1_COLORS_PATH] as $path) {
            if ($projectConfig->get($path) !== null) {
                $projectConfig->remove($path, "Remove {$path}");
            }
        }

        echo "    > removed {$removed} entr" . ($removed === 1 ? 'y' : 'ies') . ' under ' . self::V1_PRESETS_PATH . " and {$colors} under " . self::V1_COLORS_PATH . "\n";
    }

    // Pre:  $tables is plan()'s table step
    // Post: every table of $tables['drop'] that still exists is dropped, in that order; prints each with its
    //       rows, and the other fieldslibrary_* tables left in place
    private function dropV1Tables(array $tables): void
    {
        foreach ($tables['drop'] as $table => $rows) {
            if ($this->db->tableExists("{{%{$table}}}")) {
                $this->dropTable("{{%{$table}}}");
                echo "    > dropped {$table} ({$rows} row" . ($rows === 1 ? '' : 's') . ")\n";
            }
        }
        foreach ($tables['other'] as $table) {
            echo "    > left {$table} in place: it is neither a v1 nor a v2 table\n";
        }
    }

    // Pre:  none
    // Post: no fieldsLibrary.componentPresets.<component>.<uid> entry holds legacyUid (each one that did is set
    //       again without it, so the preset handler rewrites its row); prints the count
    private function stripLegacyUidConfig(ProjectConfig $projectConfig): void
    {
        $stripped = 0;
        $components = $projectConfig->get(Preset::CONFIG_ROOT);
        foreach (is_array($components) ? $components : [] as $component => $presets) {
            foreach (is_array($presets) ? $presets : [] as $uid => $payload) {
                if (is_array($payload) && array_key_exists(self::LEGACY_UID, $payload)) {
                    $name = is_string($payload['name'] ?? null) ? $payload['name'] : (string) $uid;
                    $projectConfig->set(Preset::configPath((string) $component, (string) $uid), self::withoutLegacyUid($payload), "Remove legacyUid from the “{$name}” {$component} preset");
                    $stripped++;
                }
            }
        }

        echo "    > removed legacyUid from {$stripped} component preset" . ($stripped === 1 ? '' : 's') . "\n";
    }

    // Pre:  none
    // Post: fieldslibrary_presets has no legacyUid column and no index on it
    private function dropLegacyUidColumn(): void
    {
        if (!$this->db->columnExists(self::PRESETS_TABLE, self::LEGACY_UID, true)) {
            return;
        }
        $this->dropIndexIfExists(self::PRESETS_TABLE, [self::LEGACY_UID]);
        $this->dropColumn(self::PRESETS_TABLE, self::LEGACY_UID);
    }

    // Pre:  $value is a declaration value
    // Post: returns $value without the fallback faces of its font stack ("'Inter', 'Inter Fallback', sans-serif"
    //       gives "'Inter', sans-serif"); any other value as it is
    private static function withoutFallbackFaces(string $value): string
    {
        return (string) preg_replace("/,\\s*'[^']+ Fallback'/", '', $value);
    }

    // Pre:  $components is the fieldsLibrary.componentPresets value (component => uid => payload), or null
    // Post: returns every payload that is a map
    private static function componentPresetEntries(mixed $components): array
    {
        $payloads = [];
        foreach (is_array($components) ? $components : [] as $presets) {
            foreach (is_array($presets) ? $presets : [] as $payload) {
                if (is_array($payload)) {
                    $payloads[] = $payload;
                }
            }
        }

        return $payloads;
    }
}
