<?php

namespace celo4ever\fieldslibrary\install;

use Craft;
use craft\console\Application as ConsoleApplication;
use craft\elements\Asset;
use craft\elements\Entry;
use craft\enums\PropagationMethod;
use craft\fieldlayoutelements\assets\AssetTitleField;
use craft\fs\Local;
use craft\helpers\App;
use craft\models\FieldLayout;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use craft\models\Volume;
use DateTime;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\richtext\RichTextFields;

/**
 * Sets a site up for Fields Library v2 (docs/specs/P5-INSTALL.md): the prerequisites (the CKEditor plugin when the site
 * has its package, which is optional: without it the kit's rich text fields are plain text, richtext\RichTextFields;
 * the 'localAssets' filesystem, the 'global' volume), the bundled content model (ContentModel, planned by
 * ContentModelPlanner and written to Project Config the way project-config/apply writes it), the home page
 * (published, so '/' renders it), pages and posts sections, and the shipped presets. Every step is idempotent: what
 * the site already has is kept, so a second run, or a run on the reference site, changes nothing. Used by
 * `fields-library/install` and by BaseFields::afterInstall().
 *
 * @internal
 */
final class SiteInstaller
{
    public const FS_HANDLE = 'localAssets';

    public const CKEDITOR = 'ckeditor';

    public const OK = 'ok';

    public const CREATE = 'create';

    public const EXISTS = 'exists';

    public const SKIP = 'skip';

    public const ERROR = 'error';

    /** @var list<array{action: string, what: string, detail: ?string}> */
    private array $rows = [];

    private bool $failed = false;

    // Whether the kit's rich text fields are CKEditor's (ensureCkeditor()).
    private bool $ckeditor = false;

    // Pre:  $model is the content model to install; $dryRun writes nothing; $installPlugins lets the run
    //       install the CKEditor plugin when it is missing (false inside another plugin's installation)
    // Post: holds them
    public function __construct(
        private readonly ContentModel $model,
        private readonly bool $dryRun = false,
        private readonly bool $installPlugins = true,
    ) {
    }

    // Pre:  Craft is initialized and the plugin's tables exist (its Install migration ran)
    // Post: runs the steps in order and stops at the first error; returns ['ok' => no error,
    //       'dryRun' => bool, 'rows' => list of ['action', 'what', 'detail']]; with $dryRun nothing is written
    //       and CREATE rows say what would be created
    public function run(bool $presets = true): array
    {
        $steps = [
            $this->checkWritable(...),
            $this->ensureCkeditor(...),
            $this->ensureFilesystem(...),
            $this->ensureVolume(...),
            $this->installContentModel(...),
            $this->installSections(...),
        ];
        if ($presets) {
            $steps[] = $this->installPresets(...);
        }
        foreach ($steps as $step) {
            $step();
            if ($this->failed) {
                break;
            }
        }

        return ['ok' => !$this->failed, 'dryRun' => $this->dryRun, 'rows' => $this->rows];
    }

    // Pre:  called from BaseFields::afterInstall()
    // Post: unless the project's YAML already lists the plugin (craft install or project-config/apply of an
    //       existing project: that YAML brings its own content model, sections and presets), runs the
    //       installer without installing other plugins; logs every row, prints them on the console, and
    //       logs an error naming `fields-library/install` when the run did not finish. Never throws: the
    //       plugin stays installed either way.
    public static function afterPluginInstall(): void
    {
        if (self::isProjectInstall()) {
            Craft::info('Fields Library install: the project config lists the plugin; the content model comes with it.', __METHOD__);

            return;
        }

        try {
            $result = (new self(ContentModel::load(), false, false))->run();
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'dryRun' => false, 'rows' => [['action' => self::ERROR, 'what' => 'install', 'detail' => $e->getMessage()]]];
        }

        $console = Craft::$app instanceof ConsoleApplication;
        foreach ($result['rows'] as $row) {
            $line = self::formatRow($row);
            Craft::info("Fields Library install: {$line}", __METHOD__);
            if ($console) {
                echo "    > {$line}\n";
            }
        }
        if (!$result['ok']) {
            $message = 'Fields Library: the site setup did not finish. Fix the error above, then run `php craft fields-library/install`.';
            Craft::error($message, __METHOD__);
            if ($console) {
                echo "    > {$message}\n";
            }
        }
    }

    // Pre:  called while the plugin is being installed
    // Post: returns whether the installation comes from existing project config: Project Config is applying
    //       external changes, or its YAML already holds plugins.<handle> (Plugins::installPlugin() adds that
    //       key only after afterInstall(), so a first install never has it)
    public static function isProjectInstall(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();

        return $projectConfig->getIsApplyingExternalChanges()
            || $projectConfig->get('plugins.' . BaseFields::instance()->id, true) !== null;
    }

    // Pre:  $row is a run() row
    // Post: returns "<action> <what>[ (<detail>)]"
    public static function formatRow(array $row): string
    {
        return sprintf('%-8s %s%s', $row['action'], $row['what'], $row['detail'] !== null && $row['detail'] !== '' ? " ({$row['detail']})" : '');
    }

    // Pre:  none
    // Post: an ERROR row when admin changes are not allowed (Project Config is read-only)
    private function checkWritable(): void
    {
        if (!Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            $this->add(self::ERROR, 'project config', 'allowAdminChanges is false; install on an environment that allows admin changes');
        }
    }

    // Pre:  none
    // Post: $this->ckeditor tells whether the kit's rich text fields are CKEditor's: the CKEditor plugin is installed,
    //       or is installed now, its package being there and $installPlugins true (a dry run counts it installed);
    //       otherwise a SKIP row says they are plain text and how to give them CKEditor, which the site may never want
    private function ensureCkeditor(): void
    {
        $plugins = Craft::$app->getPlugins();
        if ($plugins->isPluginInstalled(self::CKEDITOR)) {
            $this->ckeditor = true;
            $this->add(self::EXISTS, 'plugin ckeditor', null);

            return;
        }
        $plain = '«Rich text» and «Inline text» are plain text; for CKEditor\'s formatting, links and text marks';
        if ($plugins->getComposerPluginInfo(self::CKEDITOR) === null) {
            $this->add(self::SKIP, 'plugin ckeditor', "not in the project: {$plain}, run `composer require craftcms/ckeditor`, then `php craft fields-library/install`");

            return;
        }
        if (!$this->installPlugins) {
            $this->add(self::SKIP, 'plugin ckeditor', "not installed: {$plain}, run `php craft plugin/install ckeditor`, then `php craft fields-library/install`");

            return;
        }
        if (!$this->dryRun) {
            $plugins->installPlugin(self::CKEDITOR);
        }
        $this->ckeditor = true;
        $this->add(self::CREATE, 'plugin ckeditor', 'installed');
    }

    // Pre:  none
    // Post: a filesystem with handle FS_HANDLE exists (created as a local filesystem on $LOCAL_ASSETS_URL and
    //       $LOCAL_ASSETS_PATH unless dry run); an ERROR row when it is missing and those variables are not
    //       set, since Craft cannot save a local filesystem without a path
    private function ensureFilesystem(): void
    {
        $service = Craft::$app->getFs();
        if ($service->getFilesystemByHandle(self::FS_HANDLE) !== null) {
            $this->add(self::EXISTS, 'filesystem ' . self::FS_HANDLE, null);

            return;
        }
        if (App::env('LOCAL_ASSETS_URL') === null || App::env('LOCAL_ASSETS_PATH') === null) {
            $this->add(self::ERROR, 'filesystem ' . self::FS_HANDLE, 'set LOCAL_ASSETS_URL and LOCAL_ASSETS_PATH in .env, e.g. "@web/uploads" and "@webroot/uploads"');

            return;
        }
        if (!$this->dryRun) {
            $fs = Craft::createObject([
                'class' => Local::class,
                'name' => 'Local Assets',
                'handle' => self::FS_HANDLE,
                'hasUrls' => true,
                'url' => '$LOCAL_ASSETS_URL',
                'path' => '$LOCAL_ASSETS_PATH',
            ]);
            if (!$service->saveFilesystem($fs)) {
                $this->add(self::ERROR, 'filesystem ' . self::FS_HANDLE, implode(' ', $fs->getFirstErrors()));

                return;
            }
        }
        $this->add(self::CREATE, 'filesystem ' . self::FS_HANDLE, null);
    }

    // Pre:  the filesystem step ran
    // Post: a volume with the model's volume handle exists (created on the filesystem under the bundled uid,
    //       with the asset title field in its layout, unless dry run)
    private function ensureVolume(): void
    {
        $spec = $this->model->volume;
        $volumes = Craft::$app->getVolumes();
        $volume = $volumes->getVolumeByHandle($spec['handle']);
        if ($volume !== null) {
            $notes = [];
            if ($volume->uid !== $spec['uid']) {
                $notes[] = "uid {$volume->uid}";
            }
            if (count(Craft::$app->getSites()->getAllSites()) > 1 && $volume->propagationMethod !== PropagationMethod::All) {
                $notes[] = "propagationMethod is {$volume->propagationMethod->value}; set to all for multi-site assets";
            }
            $this->add(self::EXISTS, "volume {$spec['handle']}", $notes === [] ? null : implode('; ', $notes));

            return;
        }
        if (!$this->dryRun) {
            $layout = FieldLayout::createFromConfig(['tabs' => [['name' => 'Content', 'elements' => [['type' => AssetTitleField::class]]]]]);
            $layout->type = Asset::class;
            $volume = new Volume([
                'name' => $spec['name'],
                'handle' => $spec['handle'],
                'fsHandle' => $spec['fs'],
                'titleTranslationMethod' => 'site',
                'propagationMethod' => PropagationMethod::All,
                'uid' => $volumes->getVolumeByUid($spec['uid']) === null ? $spec['uid'] : null,
            ]);
            $volume->setFieldLayout($layout);
            if (!$volumes->saveVolume($volume)) {
                $this->add(self::ERROR, "volume {$spec['handle']}", implode(' ', $volume->getFirstErrors()));

                return;
            }
        }
        $this->add(self::CREATE, "volume {$spec['handle']}", null);
    }

    // Pre:  the CKEditor and volume steps ran
    // Post: every item of the model the site lacks is written to Project Config in dependency order (its
    //       handler creates it), the kit's rich text fields as plain text without CKEditor; a kit rich text field the
    //       site has as plain text while CKEditor is installed is reported, not changed (ContentModelPlanner::UPGRADE);
    //       nothing is written when the plan has a conflict (ERROR rows)
    private function installContentModel(): void
    {
        $model = $this->ckeditor ? $this->model : RichTextFields::plainModel($this->model);
        $plan = ContentModelPlanner::plan($model, $this->existingItems(), Craft::$app->getVolumes()->getVolumeByHandle($model->volume['handle'])?->uid);
        if ($plan['conflicts'] !== []) {
            foreach ($plan['conflicts'] as $conflict) {
                $this->add(self::ERROR, 'content model', $conflict);
            }

            return;
        }

        $projectConfig = Craft::$app->getProjectConfig();
        $created = 0;
        foreach ($plan['steps'] as $step) {
            $label = self::kindLabel($step['kind']) . ' ' . $step['handle'];
            if ($step['action'] === ContentModelPlanner::UPGRADE) {
                $this->add(self::SKIP, $label, $step['reason']);
                continue;
            }
            if ($step['action'] !== ContentModelPlanner::CREATE) {
                $this->add(self::EXISTS, $label, $step['reason'] === 'same uid' ? null : $step['reason']);
                continue;
            }
            if (!$this->dryRun) {
                $projectConfig->set("{$step['kind']}.{$step['targetUid']}", $step['config'], "Fields Library install: {$label}");
            }
            $this->add(self::CREATE, $label, null);
            $created++;
        }
        if (!$this->dryRun && $created > 0) {
            Craft::$app->getFields()->refreshFields();
        }
    }

    // Pre:  the content model step ran
    // Post: the home page (a single on '__home__' rendering _page.twig, its entry has no sections), the pages
    //       (a structure on '{parent.uri}/{slug}' rendering _page.twig) and the posts channel exist on every
    //       site, unless a section already holds that role (EXISTS) or the handle is taken (SKIP); the entry of
    //       the section holding the home role is published (publishHome())
    private function installSections(): void
    {
        $entries = Craft::$app->getEntries();
        $existing = [];
        foreach ($entries->getAllSections() as $section) {
            $existing[] = [
                'handle' => $section->handle,
                'entryTypes' => array_map(static fn ($type): string => (string) ($type->original ?? $type)->handle, $section->getEntryTypes()),
                'uriFormats' => array_values(array_filter(array_map(static fn (Section_SiteSettings $s): ?string => $s->uriFormat, $section->getSiteSettings()))),
            ];
        }

        foreach (ContentModelPlanner::planSections($existing) as $step) {
            $definition = $step['section'];
            $created = $step['action'] === ContentModelPlanner::CREATE;
            if (!$created) {
                $this->add($step['action'] === ContentModelPlanner::EXISTS ? self::EXISTS : self::SKIP, "{$step['role']} section", $step['reason']);
            } elseif (!$this->dryRun && !$this->createSection($definition)) {
                return;
            } else {
                $this->add(self::CREATE, "section {$definition['handle']}", "{$definition['type']}, {$definition['uriFormat']}, {$definition['template']}");
            }
            if ($step['role'] === 'home' && $step['holder'] !== null) {
                $this->publishHome($step['holder'], $created);
                if ($this->failed) {
                    return;
                }
            }
        }
    }

    // Pre:  $handle is the section holding the home role; $created says this run creates it
    // Post: per ContentModelPlanner::planHomeEntry(), the section's single entry gets a post date (now) and
    //       is saved unless dry run (CREATE row), or an EXISTS or SKIP row is added; a section that is not a
    //       single has no entry of its own (SKIP); an ERROR row when the section or its entry is missing or
    //       the save fails
    private function publishHome(string $handle, bool $created): void
    {
        $what = 'post date on home entry';
        if ($this->dryRun && $created) {
            $this->add(self::CREATE, $what, ContentModelPlanner::planHomeEntry(null)['reason']);

            return;
        }

        $section = Craft::$app->getEntries()->getSectionByHandle($handle);
        if ($section === null) {
            $this->add(self::ERROR, $what, "no section '{$handle}'");

            return;
        }
        if ($section->type !== Section::TYPE_SINGLE) {
            $this->add(self::SKIP, $what, "section '{$handle}' is a {$section->type}, not a single");

            return;
        }
        $entry = Entry::find()->sectionId($section->id)->site('*')->unique()->status(null)->one();
        if (!$entry instanceof Entry) {
            $this->add(self::ERROR, $what, "the single '{$handle}' has no entry");

            return;
        }

        $decision = ContentModelPlanner::planHomeEntry([
            'id' => (int) $entry->id,
            'type' => ($entry->getType()->original ?? $entry->getType())->handle,
            'enabled' => (bool) $entry->enabled,
            'hasPostDate' => $entry->postDate !== null,
        ]);
        if ($decision['action'] !== ContentModelPlanner::PUBLISH) {
            $this->add($decision['action'] === ContentModelPlanner::EXISTS ? self::EXISTS : self::SKIP, $what, $decision['reason']);

            return;
        }
        if (!$this->dryRun) {
            $entry->postDate = new DateTime();
            if (!Craft::$app->getElements()->saveElement($entry)) {
                $this->add(self::ERROR, $what, implode(' ', $entry->getFirstErrors()));

                return;
            }
        }
        $this->add(self::CREATE, $what, $decision['reason']);
    }

    // Pre:  $definition is a ContentModelPlanner::SECTIONS entry; its entry type exists
    // Post: the section exists with URLs on every site; returns false after adding an ERROR row
    private function createSection(array $definition): bool
    {
        $label = "section {$definition['handle']}";
        $entryType = Craft::$app->getEntries()->getEntryTypeByHandle($definition['entryType']);
        if ($entryType === null) {
            $this->add(self::ERROR, $label, "no entry type '{$definition['entryType']}'");

            return false;
        }

        $siteSettings = [];
        foreach (Craft::$app->getSites()->getAllSites(true) as $site) {
            $siteSettings[$site->id] = new Section_SiteSettings([
                'siteId' => $site->id,
                'enabledByDefault' => true,
                'hasUrls' => true,
                'uriFormat' => $definition['uriFormat'],
                'template' => $definition['template'],
            ]);
        }
        $section = new Section([
            'name' => $definition['name'],
            'handle' => $definition['handle'],
            'type' => $definition['type'],
            'enableVersioning' => true,
            'propagationMethod' => PropagationMethod::All,
        ]);
        $section->setEntryTypes([$entryType]);
        $section->setSiteSettings($siteSettings);
        if (!Craft::$app->getEntries()->saveSection($section)) {
            $this->add(self::ERROR, $label, implode(' ', $section->getFirstErrors()));

            return false;
        }

        return true;
    }

    // Pre:  the plugin's presets table exists
    // Post: the shipped presets are installed (presets/install: add missing, update unmodified, skip
    //       modified); one row with the counts, an ERROR row when a shipped preset is invalid
    private function installPresets(): void
    {
        $presets = BaseFields::presetsService();
        $report = $presets->install($this->dryRun);
        $counts = [];
        foreach ($report->counts() as $action => $count) {
            $counts[] = "{$action}: {$count}";
        }
        $this->add($report->ok() ? self::OK : self::ERROR, 'shipped presets', $counts === [] ? 'nothing to do' : implode(', ', $counts));
        foreach ($report->allErrors() as $error) {
            $this->add(self::ERROR, 'shipped presets', trim("{$error['path']}: {$error['message']}", ': '));
        }
    }

    // Pre:  none
    // Post: returns the site's global fields, entry types and global sets in ContentModelPlanner::plan()'s
    //       $existing shape
    private function existingItems(): array
    {
        $existing = [ContentModel::FIELDS => [], ContentModel::ENTRY_TYPES => [], ContentModel::GLOBAL_SETS => []];
        foreach (Craft::$app->getFields()->getAllFields('global') as $field) {
            $existing[ContentModel::FIELDS][$field->uid] = ['handle' => $field->handle, 'type' => get_class($field)];
        }
        foreach (Craft::$app->getEntries()->getAllEntryTypes() as $entryType) {
            $existing[ContentModel::ENTRY_TYPES][$entryType->uid] = ['handle' => $entryType->handle];
        }
        foreach (Craft::$app->getGlobals()->getAllSets() as $set) {
            $existing[ContentModel::GLOBAL_SETS][$set->uid] = ['handle' => $set->handle];
        }

        return $existing;
    }

    // Pre:  $kind is a ContentModel kind
    // Post: returns its singular label
    private static function kindLabel(string $kind): string
    {
        return match ($kind) {
            ContentModel::FIELDS => 'field',
            ContentModel::ENTRY_TYPES => 'entry type',
            default => 'global set',
        };
    }

    // Pre:  $action is one of the row actions
    // Post: a row is appended; an ERROR row marks the run failed
    private function add(string $action, string $what, ?string $detail): void
    {
        $this->rows[] = ['action' => $action, 'what' => $what, 'detail' => $detail];
        if ($action === self::ERROR) {
            $this->failed = true;
        }
    }
}
