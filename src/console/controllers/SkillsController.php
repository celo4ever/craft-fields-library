<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\skills\SkillCopy;
use yii\console\ExitCode;

/**
 * The plugin's Claude Code skills in the project (skills\SkillCopy): copied into .claude/skills, where Claude Code finds
 * them for every developer of the project once committed. A file that differs from the plugin's is kept, whoever
 * changed it (the project, or the plugin in an update): --dry-run lists them, --force replaces them with the plugin's.
 *
 *   craft fields-library/skills/install [--dry-run] [--force]
 *
 * @internal
 */
class SkillsController extends Controller
{
    use InertOutput;

    public $defaultAction = 'install';

    /** @var bool Report what would change without writing. */
    public bool $dryRun = false;

    /** @var bool Replace a skill's file that differs from the plugin's with the plugin's. */
    public bool $force = false;

    // Pre:  $actionID is one of this controller's action ids
    // Post: returns the console options accepted by that action
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'install') {
            array_push($options, 'dryRun', 'force');
        }

        return $options;
    }

    // Pre:  the plugin is installed
    // Post: every skill of SkillCopy::SKILLS is in <project>/.claude/skills/<name>/ as the plugin ships it, each file
    //       printed new, unchanged, updated or skipped (it differs from the plugin's, whoever changed it, and --force
    //       is not given); with --dry-run nothing is written; returns OK
    public function actionInstall(): int
    {
        $plugin = dirname(__DIR__, 3);
        $root = rtrim((string) Craft::getAlias('@root'), '/') . '/.claude/skills';
        $skipped = 0;
        foreach (SkillCopy::SKILLS as $name => $folder) {
            $source = SkillCopy::files("{$plugin}/{$folder}");
            $target = "{$root}/{$name}";
            $this->stdout("{$name}\n");
            foreach (SkillCopy::plan($source, SkillCopy::files($target), $this->force) as $path => $action) {
                $this->stdout(sprintf("  %-9s %s\n", $action, $path), $action === SkillCopy::SKIPPED ? Console::FG_YELLOW : Console::RESET);
                $skipped += $action === SkillCopy::SKIPPED ? 1 : 0;
                if (!$this->dryRun && in_array($action, [SkillCopy::NEW, SkillCopy::UPDATED], true)) {
                    if (!is_dir(dirname("{$target}/{$path}"))) {
                        mkdir(dirname("{$target}/{$path}"), 0775, true);
                    }
                    file_put_contents("{$target}/{$path}", $source[$path]);
                }
            }
        }
        if ($skipped > 0) {
            $this->stdout("{$skipped} file(s) that differ from the plugin's were kept, whoever changed them: --force replaces them with the plugin's.\n", Console::FG_YELLOW);
        }
        $this->stdout($this->dryRun ? "Dry run: nothing written.\n" : "The skills are in the project's .claude/skills: commit it so every developer of the project has them.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }
}
