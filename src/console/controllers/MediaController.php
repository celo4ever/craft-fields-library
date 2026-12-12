<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use craft\elements\Asset;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\media\VideoCheck;
use celo4ever\fieldslibrary\render\CraftCollaborators;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * The site's media against the plugin's contracts (docs/guide/reference/videos.md).
 *
 * - `fields-library/media/check [--volume=<handle>]` lists each video with the renditions beside it
 *   (`<name>.<av1|h264>-<width>.mp4`) and reports every rendition that breaks the contract (media\VideoCheck): no video
 *   beside it, a file that is not an MP4 or does not start at once, another codec or width than its name says, another
 *   duration or shape than its video's; exits 1 when it finds one. Reading each file's header, it leaves it cached for the pages.
 *
 * @internal
 */
class MediaController extends Controller
{
    use InertOutput;

    /** @var string|null The handle of the one volume to check; every volume when null. */
    public ?string $volume = null;

    // Pre:  none
    // Post: returns the options of $actionID
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'check') {
            $options[] = 'volume';
        }

        return $options;
    }

    // Pre:  Craft is installed
    // Post: prints each video with renditions and each problem, then a summary; exits 1 on a problem or an unknown volume
    public function actionCheck(): int
    {
        if ($this->volume !== null && Craft::$app->getVolumes()->getVolumeByHandle($this->volume) === null) {
            $this->stderr("No volume {$this->volume}.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $query = Asset::find()->kind(Asset::KIND_VIDEO)->orderBy(['volumeId' => SORT_ASC, 'folderId' => SORT_ASC, 'filename' => SORT_ASC]);
        if ($this->volume !== null) {
            $query->volume($this->volume);
        }
        $files = array_map(CraftCollaborators::videoFile(...), $query->all());
        $report = VideoCheck::check($files);
        foreach ($report['videos'] as $video) {
            $this->stdout("{$video['file']}\n");
            foreach ($video['renditions'] as $rendition) {
                $this->stdout("  {$rendition}\n");
            }
        }
        foreach ($report['problems'] as $problem) {
            $this->stdout("[{$problem['code']}] {$problem['file']}: {$problem['message']}\n", Console::FG_RED);
        }
        $renditions = array_sum(array_map(static fn (array $video): int => count($video['renditions']), $report['videos']));
        $this->stdout(sprintf("%d videos, %d with renditions, %d renditions: %d problems\n", count($files), count($report['videos']), $renditions, count($report['problems'])));

        return $report['problems'] === [] ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }
}
