<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use craft\helpers\StringHelper;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\brand\CraftBrandAssets;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\packages\PackageUpgrade;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

/**
 * The 2.16.0 Brand tokens (docs/specs/BRAND-TOKENS.md §5, §7): the Brand's Figma section is poured into the Brand, as a
 * first load with every row's default choice (FoundationsMerge::firstLoad()), the file kept as the Brand's source; then
 * every stored preset names the Brand's tokens (BrandTokensUpgrade, through ConfigRewrite): c-<slug> is <slug>, a
 * text's Figma style and sizes its Brand text style with the overrides it needs, a library style in textSize its
 * textStyle; and so does every preset file of the site's packages (PackageUpgrade), a stored preset that then equals
 * its file taking the file's shippedHash.
 *
 * Project Config is written only while the project config files are below 2.16.0; an environment whose files hold
 * the change gets it from project-config/apply.
 *
 * down: irreversible; the rollback is the DDEV snapshot taken before it (pre-brand-tokens).
 *
 * @internal
 */
class m261118_001900_fl_brand_tokens extends Migration
{
    public const SCHEMA_VERSION = '2.16.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: while the project config files are below 2.16.0: a stored Brand with a figma section is written loaded
    //       from it (one line per row that changed the Brand), and every stored preset with old Brand tokens is
    //       rewritten (ConfigRewrite::run()), then the site's package files (PackageUpgrade::run()); returns false,
    //       writing nothing, when the Brand the load makes does not validate (BrandValidator), or when a preset of the
    //       plugin's own does not validate after the upgrade (the Brand written back as it was), or a package file is no
    //       preset; otherwise nothing is written
    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.fields-library.schemaVersion', true);
        if (!ConfigRewrite::pending($schemaVersion, self::SCHEMA_VERSION)) {
            echo "    > the project config files are at schema {$schemaVersion}: the Brand and the presets come with them\n";

            return true;
        }
        $stored = $projectConfig->get(Brand::CONFIG_PATH);
        $section = is_array($stored) ? FigmaFoundations::fromConfig($stored['figma'] ?? null) : null;
        if ($section !== null) {
            $before = BrandModel::fromConfig(array_diff_key($stored, ['figma' => true]));
            $model = BrandModel::fromConfig($stored);
            foreach (self::report($before, $section) as $line) {
                echo "    > {$line}\n";
            }
            // The Brand the load makes is checked as a save checks one before anything is written.
            $check = (new BrandValidator($model, new CraftBrandAssets(), static fn (): string => StringHelper::UUID()))->validate($model);
            if ($check['model'] === null) {
                foreach ($check['errors'] as $error) {
                    echo "    > refused: {$error['path']}: {$error['message']}\n";
                }
                echo "    > nothing was written: fix the Figma file (or the Brand) and run the migration again\n";

                return false;
            }
            $projectConfig->set(Brand::CONFIG_PATH, BrandModel::toConfig($model), 'Fields Library 2.16.0: the Figma foundations poured into the Brand');
        } else {
            echo "    > the stored Brand has no Figma section\n";
        }
        // The registry is built from the Brand: the presets are checked against the one just written.
        BaseFields::componentsService()->reset();

        $brand = Brand::service()->current();
        $rewritten = ConfigRewrite::run(self::SCHEMA_VERSION, 'Fields Library 2.16.0: the Brand\'s tokens', static function (Preset $preset) use ($brand): ?array {
            $upgrade = SettingsUpgrades::apply($preset->component, $preset->variant, $preset->settings, $brand);
            foreach ($upgrade['unmapped'] as $what) {
                echo "    > {$preset->component}/{$preset->handle} keeps an old token: {$what}\n";
            }

            return in_array(SettingsUpgrades::BRAND_TOKENS, $upgrade['applied'], true) ? $upgrade['settings'] : null;
        });
        if (!$rewritten) {
            // A preset of the plugin's own the Brand's tokens do not validate: the Brand goes back as it was stored.
            if ($section !== null) {
                $projectConfig->set(Brand::CONFIG_PATH, $stored, 'Fields Library 2.16.0: the Brand back as it was');
                BaseFields::componentsService()->reset();
            }

            return false;
        }
        // The site's package files take the same upgrade, so presets/install finds their stored presets unchanged.
        $packages = PackageUpgrade::run(rtrim((string) Craft::getAlias(BaseFields::componentsService()->siteComponentsPath), '/'), null, $brand, false);
        foreach ([...$packages['errors'], ...array_map(static fn (array $f): string => 'package file ' . basename(dirname($f['file'], 2)) . '/' . basename($f['file']) . ' upgraded' . ($f['restamped'] ? ', its stored preset unmodified' : ''), array_filter($packages['files'], static fn (array $f): bool => $f['applied'] !== []))] as $line) {
            echo "    > {$line}\n";
        }

        return $packages['errors'] === [];
    }

    // Pre:  none
    // Post: prints why the change cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261118_001900_fl_brand_tokens cannot be reverted: restore the DDEV snapshot pre-brand-tokens with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  $before is the stored Brand without its Figma section; $section the section
    // Post: returns what the first load did, a line per row that is not the same (key, status, Figma's value over the
    //       Brand's), then the library names the file does not fill
    public static function report(array $before, array $section): array
    {
        $show = static fn (mixed $value): string => $value === null ? '—' : (is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $lines = [];
        foreach (FoundationsMerge::rows($before, $section) as $row) {
            if ($row['status'] !== FoundationsMerge::SAME) {
                $lines[] = sprintf('%s (%s, %s): %s → %s', $row['key'], $row['status'], $row['default'] ?? FoundationsMerge::KEEP, $show($row['brand']), $show($row['default'] === FoundationsMerge::TAKE ? $row['figma'] : $row['brand']));
            }
        }
        $unfilled = FoundationsMerge::unfilled($before, $section);
        if ($unfilled !== []) {
            $lines[] = 'library names the file does not fill (the Brand keeps its own): ' . implode(', ', $unfilled);
        }

        return $lines;
    }
}
