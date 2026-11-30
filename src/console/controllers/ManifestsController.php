<?php

namespace celo4ever\fieldslibrary\console\controllers;

use craft\console\Controller;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\render\editor\ManifestExporter;
use yii\console\ExitCode;

/**
 * The static manifest export (docs/specs/P4-CONTRACTS.md §2, MAN4).
 *
 *   craft fields-library/manifests/export [--out=<file>]
 *
 * Writes every shipped manifest, in the shape GET api/components/<c> returns, to the plugin's
 * schemas/manifests.json (or --out). The output depends only on the plugin's sources, so it is
 * deterministic and a Pest test checks the committed file is current.
 *
 * @internal
 */
class ManifestsController extends Controller
{
    use InertOutput;

    public $defaultAction = 'export';

    /** @var string|null File to write instead of the plugin's schemas/manifests.json. */
    public ?string $out = null;

    // Pre:  $actionID is one of this controller's action ids
    // Post: returns the console options accepted by that action
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'export') {
            $options[] = 'out';
        }

        return $options;
    }

    // Pre:  every shipped manifest loads
    // Post: the target file holds ManifestExporter::json() of the plugin's components; prints the path,
    //       the component count and the registry hash; returns ExitCode::OK, or IOERR when writing fails
    public function actionExport(): int
    {
        $root = dirname(__DIR__, 3);
        $library = ManifestExporter::library($root);
        $json = ManifestExporter::json($library);
        $path = $this->out ?? $root . '/' . ManifestExporter::FILE;
        if (file_put_contents($path, $json) !== strlen($json)) {
            $this->stderr("Cannot write {$path}\n");

            return ExitCode::IOERR;
        }
        $this->stdout(sprintf("%s: %d components, %d bytes, registry %s\n", $path, count($library->handles()), strlen($json), $library->registry()->hash()));

        return ExitCode::OK;
    }
}
