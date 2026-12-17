<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMotionReport;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\presets\PresetManager;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * Brand v2 CSS and Brand files (docs/specs/P4-BRAND.md §5, §9).
 *
 * - `fields-library/brand/export [--out=<path>] [--dry-run]` writes `_fl-brand.css` (default
 *   `@root/src/css/_fl-brand.css`, which the site's `app.css` imports) from the Brand in Project Config. The
 *   output is deterministic: the same config gives the same bytes. The site build runs it before
 *   `fields-library/css/export`.
 * - `fields-library/brand/save <file> [--defaults]` writes the whole Brand, its Figma foundations included, to a Brand file
 *   (`fields-library-brand@2`, brand\BrandFile), so it can be set aside and loaded back.
 * - `fields-library/brand/load <file> [--dry-run]` prints what loading a Brand file changes and, without
 *   --dry-run, makes it the Brand (Project Config) and exports its CSS; `npm run build` then compiles it.
 * - `fields-library/brand/motion` prints the Brand's motion as JSON (brand\BrandMotionReport, format
 *   fields-library-brand-motion@1) for a script that checks a site against the motion standard; it only reads.
 * - `fields-library/brand/grounds` prints the colour each ink takes on each Background tone as JSON
 *   (brand\BrandGrounds::colours()), the values figma-prepare's Ground collection copies; it only reads.
 *
 * @internal
 */
class BrandController extends Controller
{
    use InertOutput;

    /** @var string|null File to write instead of Brand::CSS_FILE (alias allowed). */
    public ?string $out = null;

    /** @var bool Report what export would write, writing nothing. */
    public bool $dryRun = false;

    /** @var bool save: write the default Brand (BrandModel::defaults()), the one a new site starts with, instead of the stored one. */
    public bool $defaults = false;

    // Pre:  none
    // Post: returns the options of $actionID
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'export') {
            array_push($options, 'out', 'dryRun');
        }
        if ($actionID === 'load') {
            $options[] = 'dryRun';
        }
        if ($actionID === 'save') {
            $options[] = 'defaults';
        }

        return $options;
    }

    // Pre:  Project Config is loaded
    // Post: writes the brand CSS (unless --dry-run or it is unchanged) and prints the path, the size and
    //       whether it changed; exits 1 when the file cannot be written
    public function actionExport(): int
    {
        $path = (string) Craft::getAlias($this->out ?? Brand::CSS_FILE);
        try {
            $result = Brand::service()->exportCss(null, $path, $this->dryRun);
        } catch (\RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout(sprintf("Brand CSS: %d bytes, %d custom properties\n", strlen($result['css']), preg_match_all('/^\s+--fl-[\w-]+:/m', $result['css'])));
        if ($this->dryRun) {
            $this->stdout(($result['changed'] ? "{$path} would change" : "{$path} is up to date") . ". Dry run: nothing written.\n");
        } elseif ($result['written']) {
            $this->stdout("Wrote {$path}\n", Console::FG_GREEN);
        } else {
            $this->stdout("{$path} is up to date\n");
        }

        return ExitCode::OK;
    }

    // Pre:  Project Config is loaded
    // Post: prints the stored Brand's motion report (BrandMotionReport::of()) as pretty JSON; writes nothing
    public function actionMotion(): int
    {
        $report = BrandMotionReport::of(Brand::service()->current(), BaseFields::instance()->getVersion());
        $this->stdout(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");

        return ExitCode::OK;
    }

    // Pre:  Project Config is loaded
    // Post: prints the stored Brand's Background tones as pretty JSON, {<tone>: {<ink>: '#rrggbb' or '#rrggbbaa'}}
    //       (BrandGrounds::colours()), the values figma-prepare's Ground collection takes; writes nothing
    public function actionGrounds(): int
    {
        $this->stdout(json_encode(BrandGrounds::colours(Brand::service()->current()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

        return ExitCode::OK;
    }

    // Pre:  Project Config is loaded; $file is a writable path (alias allowed)
    // Post: writes the Brand file of the stored Brand there (Brand::file(), pretty JSON), or with --defaults of the default
    //       Brand (BrandFile::of(BrandModel::defaults())), and prints its path and what it holds; exits 1 when the file
    //       cannot be written
    public function actionSave(string $file): int
    {
        $path = (string) Craft::getAlias($file);
        $savedAt = gmdate('Y-m-d\\TH:i:s\\Z');
        $brand = $this->defaults
            ? BrandFile::of(BrandModel::defaults(), $savedAt, Craft::$app->getSystemName())
            : Brand::service()->file(Craft::$app->getSystemName(), $savedAt);
        $json = json_encode($brand, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        if ((!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true)) || @file_put_contents($path, $json) === false) {
            $this->stderr("Could not write {$path}.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout("Wrote {$path}\n", Console::FG_GREEN);
        $this->stdout(self::summary(BrandModel::fromConfig($brand['brand'])) . "\n");

        return ExitCode::OK;
    }

    // Pre:  Project Config is loaded; $file is a Brand file's path (alias allowed)
    // Post: prints what loading it changes (Brand::loadFile()) and its warnings; without --dry-run the Brand is the
    //       file's, its CSS exported, and it says to build the site's CSS. Exits 0 when it loaded or would load,
    //       DATAERR for a file that does not read or a Brand that does not validate, UNAVAILABLE while read-only
    public function actionLoad(string $file): int
    {
        $path = (string) Craft::getAlias($file);
        $raw = is_file($path) ? file_get_contents($path) : false;
        if ($raw === false) {
            $this->stderr("No file {$path}.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->stderr("{$path} is not JSON: {$e->getMessage()}\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $outcome = Brand::service()->loadFile(['file' => $decoded, 'dryRun' => $this->dryRun]);
        if (!$outcome->ok) {
            foreach ($outcome->errors as $error) {
                $this->stderr(($error['path'] === '' ? '' : "{$error['path']}: ") . "{$error['message']}\n", Console::FG_RED);
            }

            return ($outcome->errors[0]['code'] ?? null) === PresetManager::E_READ_ONLY ? ExitCode::UNAVAILABLE : ExitCode::DATAERR;
        }
        $changes = $outcome->data['changes'];
        $this->stdout(($changes === [] ? 'The Brand is already the one in ' : ($this->dryRun ? 'Loading ' : 'Loaded ')) . "{$path}" . ($changes === [] ? '.' : ($this->dryRun ? ' would change:' : ', which changed:')) . "\n");
        foreach ($changes as $line) {
            $this->stdout("  {$line}\n");
        }
        foreach ($outcome->warnings as $warning) {
            $this->stderr("Warning: {$warning['message']}\n", Console::FG_YELLOW);
        }
        if ($this->dryRun) {
            $this->stdout("Dry run: nothing written.\n");
        } elseif ($changes !== []) {
            $this->stdout("Build the site's CSS next: npm run build\n");
        }

        return ExitCode::OK;
    }

    // Pre:  $model is a Brand file's Brand model
    // Post: returns a line saying what it holds: the primary colour, the colour groups beyond the library's, the fonts
    //       and the Figma file
    private static function summary(array $model): string
    {
        $source = $model['source'] ?? null;

        return sprintf(
            'Primary %s, %d extra colour(s), fonts %s; Figma file: %s',
            BrandModel::entry($model, 'colors', 'primary-500')['hex'] ?? '?',
            count(array_diff(array_column($model['colorGroups'], 'slug'), BrandNames::COLOR_GROUPS)),
            implode(' and ', array_column($model['fonts'], 'family')),
            $source === null ? 'none' : sprintf('“%s” (%s)', $source['fileName'], $source['fileKey']),
        );
    }
}
