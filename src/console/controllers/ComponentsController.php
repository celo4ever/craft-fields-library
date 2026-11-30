<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\customise\CraftCustomisations;
use celo4ever\fieldslibrary\customise\Originals;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\packages\ContentModelApplier;
use celo4ever\fieldslibrary\packages\MigrationWriter;
use celo4ever\fieldslibrary\packages\PackageInstaller;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\packages\PackageUpgrade;
use celo4ever\fieldslibrary\packages\PackageValidator;
use celo4ever\fieldslibrary\packages\Scaffold;
use celo4ever\fieldslibrary\render\CraftCollaborators;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\Renderer;
use yii\console\ExitCode;

/**
 * A component of the site's own (docs/specs/P2-CONTRACTS.md §1.5): a package in the site's components folder
 * (`componentsPath`), with presets and the editor like a library component, installed by its one migration
 * (packages\MigrationWriter) as an import is. create writes a starting package and its migration, validate checks a
 * package against its contracts and the site, migration writes the migration of its current content model, and
 * remove takes it out of Craft and deletes its files. An import is figma/*'s: these commands refuse it, validate
 * aside.
 *
 * Customising another component in code (P2-CONTRACTS §1.6), from the lightest to the heaviest: wrap writes a site
 * template that extends a variant's original through _fl-original and fills its declared blocks; eject copies the
 * variant's template into the site's templates; fork copies the whole component into the site's components folder.
 * eject and fork keep the original they copied (customise\Originals), and check says what changed in each
 * original since, and what a customisation no longer meets.
 *
 *   craft fields-library/components/create <handle> [--name=<name>] [--engine=modules|sections]
 *   craft fields-library/components/validate <handle>
 *   craft fields-library/components/migration <handle>
 *   craft fields-library/components/remove <handle>
 *   craft fields-library/components/wrap <component> [<variant>]
 *   craft fields-library/components/eject <component> [<variant>]
 *   craft fields-library/components/fork <component>
 *   craft fields-library/components/check [<component>]
 *   craft fields-library/components/upgrade [<handle>] [--dry-run]
 *
 * @internal
 */
class ComponentsController extends Controller
{
    use InertOutput;

    /** @var string The component's name, the block type's in the «New» menu (by default the handle's words). */
    public string $name = '';

    /** @var string The pages' Matrix field the block type joins: modules (inside a Section block) or sections. */
    public string $engine = 'modules';

    /** @var bool upgrade: say which preset files would change, writing nothing. */
    public bool $dryRun = false;

    // Pre:  $actionID is one of this controller's action ids
    // Post: returns the console options accepted by that action
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'create') {
            array_push($options, 'name', 'engine');
        }
        if ($actionID === 'upgrade') {
            $options[] = 'dryRun';
        }

        return $options;
    }

    // Pre:  the plugin is installed
    // Post: the package of $handle is written into the components folder, with its migration in the site's
    //       migrations, and the files and the next steps printed; returns DATAERR, writing nothing, when the handle is
    //       not a component handle or any source has it, --engine is unknown, the folder exists, or a handle its Craft
    //       objects take is another object's
    public function actionCreate(string $handle): int
    {
        if (preg_match(ManifestLoader::HANDLE, $handle) !== 1) {
            return $this->refuse("'{$handle}' is not a component handle: lower-case words joined by hyphens ('key-figures').");
        }
        if (!in_array($this->engine, Scaffold::ENGINES, true)) {
            return $this->refuse('--engine is ' . implode(' or ', Scaffold::ENGINES) . '.');
        }
        $library = BaseFields::componentsService()->getLibrary();
        if ($library->has($handle)) {
            return $this->refuse("A component '{$handle}' exists in " . $library->dirs()[$handle] . ': pick another handle.');
        }
        $dir = PackageInstaller::dir($handle);
        if (file_exists($dir)) {
            return $this->refuse("{$dir} exists.");
        }
        $files = Scaffold::files($handle, $this->name !== '' ? $this->name : Scaffold::name($handle), $this->engine);
        $conflicts = (new ContentModelApplier())->conflicts(PackageModel::complete($handle, PackageModel::decode($files['content-model.json'])));
        if ($conflicts !== []) {
            return $this->refuse(implode("\n", $conflicts));
        }

        foreach ($files as $path => $body) {
            if (!is_dir(dirname("{$dir}/{$path}"))) {
                mkdir(dirname("{$dir}/{$path}"), 0775, true);
            }
            file_put_contents("{$dir}/{$path}", $body);
            $this->stdout("  new {$path}\n");
        }
        $this->writeMigration($handle, $dir);
        $this->stdout("Created the component '{$handle}' in {$dir}.\n", Console::FG_GREEN);
        $this->stdout("Next: edit it and check it with `php craft fields-library/components/validate {$handle}`; to install it, back the database up, run `php craft up`, then `php craft fields-library/css/export` and the site's CSS build.\n");

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed
    // Post: prints every problem of the package $handle, [<code>] <place>: <message>, as packages\PackageValidator and
    //       the site find them (its kit fields exist, no other object holds a handle its objects take, a migration
    //       installs its content model; for a fork, the Craft objects its manifest binds exist), its presets left
    //       unchecked, with a note, for an import whose Brand is not active; returns OK when there is none, DATAERR
    //       otherwise or when there is no package
    public function actionValidate(string $handle): int
    {
        $dir = PackageInstaller::dir($handle);
        if (!is_dir($dir)) {
            return $this->refuse("No package '{$handle}' in " . dirname($dir) . '.');
        }
        $components = BaseFields::componentsService();
        $library = $components->getLibrary();
        // A console request cannot render a forms plugin's form (Formie needs a web request's CSRF token), so the
        // check renders as the editor previews a form without one: the neutral form.
        $engine = new RenderEngine(
            $library,
            CraftCollaborators::presets(BaseFields::presetsService()),
            CraftCollaborators::assets(),
            CraftCollaborators::templates(),
            CraftCollaborators::reader($library->registry()->system()['bgImage'] ?? ''),
            CraftCollaborators::listResolvers(),
        );
        $render = static function (string $variant, array $settings) use ($engine, $handle): void {
            $engine->renderPreset($handle, null, ['mode' => RenderEngine::MODE_PREVIEW, 'variant' => $variant, 'settings' => $settings]);
        };
        // An import's presets use its own Brand's tokens, which only that Brand has (Brand files).
        $waiting = $components->getImports()->brandInactive($handle, Brand::service()->sourceFileKey());
        if ($waiting !== null) {
            $this->stdout("  presets not checked: {$waiting}\n", Console::FG_YELLOW);
        }
        $fork = $this->replaced($handle) !== null;
        $problems = (new PackageValidator($components->getRegistry(), $library->loader(), $render))->check($dir, $waiting === null, !$fork);
        if ($problems === []) {
            $problems = $fork ? $this->bindingProblems($handle) : $this->siteProblems($handle, $dir);
        }

        foreach ($problems as $problem) {
            $this->stderr("  [{$problem['code']}] {$problem['path']}: {$problem['message']}\n", Console::FG_RED);
        }
        if ($problems !== []) {
            $this->stderr("{$handle}: " . count($problems) . " problem(s).\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $this->stdout("{$handle}: valid.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed
    // Post: the package's one migration installs its current content model and sample images: an existing one is
    //       kept, else a new one is written, and every other migration of the package is deleted, each printed;
    //       returns DATAERR when there is no package, it is an import, or its content model does not read
    public function actionMigration(string $handle): int
    {
        $dir = PackageInstaller::dir($handle);
        $refusal = $this->ownPackageRefusal($handle, $dir);
        if ($refusal !== null) {
            return $this->refuse($refusal);
        }
        try {
            PackageModel::read($dir);
        } catch (\InvalidArgumentException $e) {
            return $this->refuse($e->getMessage());
        }
        if ($this->writeMigration($handle, $dir)) {
            $this->stdout("Next: back the database up and run `php craft up`.\n");
        }

        return ExitCode::OK;
    }

    // Pre:  Project Config is writable
    // Post: after confirmation the package's presets, sample images and content model are removed
    //       (PackageInstaller::remove(), which checks first and logs each step), then its migrations and its folder;
    //       returns OK, DATAERR when there is no package or it is an import, or UNSPECIFIED_ERROR when a preset is in
    //       use or a step fails, the files then kept so the command can run again
    public function actionRemove(string $handle): int
    {
        $dir = PackageInstaller::dir($handle);
        $refusal = $this->ownPackageRefusal($handle, $dir);
        if ($refusal !== null) {
            return $this->refuse($refusal);
        }
        if (!$this->confirm("Remove the component '{$handle}': its presets, sample images, content model, package folder and migrations?")) {
            return ExitCode::OK;
        }
        $log = fn (string $line) => $this->stdout("  {$line}\n");
        if (!PackageInstaller::remove($handle, $log)) {
            return ExitCode::UNSPECIFIED_ERROR;
        }
        PackageInstaller::deleteFiles($handle, (string) Craft::getAlias('@root/migrations'), $log);

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed; Craft is running
    // Post: the site template of $component's $variant is a wrap of its original (it extends
    //       _fl-original/<component>/templates/<variant>.twig and fills each declared block with the original's own
    //       content, so it renders the same until edited), and its path printed; returns DATAERR, writing nothing, for
    //       an unknown component or variant, a variant that declares no blocks, or a site template already there
    public function actionWrap(string $component, string $variant = ''): int
    {
        $definition = $this->definition($component);
        $variant = $definition === null ? null : $this->variantOf($definition, $variant);
        if ($definition === null || $variant === null) {
            return ExitCode::DATAERR;
        }
        $blocks = $definition->blocks($variant);
        if ($blocks === []) {
            return $this->refuse("{$component} · {$variant} declares no blocks: eject its template (components/eject) to change its markup.");
        }
        $file = CraftCustomisations::overridesRoot() . "/{$component}/templates/{$variant}.twig";
        if (file_exists($file)) {
            return $this->refuse("{$file} exists: the site already replaces this template.");
        }
        $lines = [
            "{#- A wrap of {$component} · {$variant} (php craft fields-library/components/wrap): its original renders through",
            "  _fl-original, with the blocks below filled by the site. Declared blocks: " . implode(', ', $blocks) . '. A block receives the',
            "  original's context (c, p, t, o, r, s, fl, meta, and in item the loop's item and loop), and {{ parent() }} renders",
            "  the original's own content there. php craft fields-library/components/check says when a block stops being declared. -#}",
            "{% extends '" . Renderer::ORIGINAL_ROOT . "/{$component}/templates/{$variant}.twig' %}",
            '',
            ...array_map(static fn (string $block): string => "{% block {$block} %}{{ parent() }}{% endblock %}", $blocks),
        ];
        $this->writeFile($file, implode("\n", $lines) . "\n");
        $this->stdout("Wrapped {$component} · {$variant}: {$file}\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed; Craft is running
    // Post: the template of $component's $variant is copied to the site's templates/_fl/, under a header saying where
    //       it came from, and the original kept (customise\Originals); returns DATAERR, writing nothing, for an unknown
    //       component or variant, a site template already there, or a component of the site's own or a fork (whose
    //       templates are the site's to edit)
    public function actionEject(string $component, string $variant = ''): int
    {
        $definition = $this->definition($component);
        $variant = $definition === null ? null : $this->variantOf($definition, $variant);
        if ($definition === null || $variant === null) {
            return ExitCode::DATAERR;
        }
        $info = $this->info($component);
        if ($info['site'] && !$info['import']) {
            return $this->refuse("{$component} is the site's own" . ($info['replaced'] !== null ? ' (a fork)' : '') . ": edit {$info['dir']}/templates/{$variant}.twig.");
        }
        $file = CraftCustomisations::overridesRoot() . "/{$component}/templates/{$variant}.twig";
        if (file_exists($file)) {
            return $this->refuse("{$file} exists: the site already replaces this template.");
        }
        $original = (string) file_get_contents("{$info['dir']}/templates/{$variant}.twig");
        $from = $this->sourceLabel($info);
        $header = "{#- Ejected from {$from} on " . date('Y-m-d') . " (php craft fields-library/components/eject {$component} {$variant}): php craft fields-library/components/check compares it with its original, kept in " . $this->relative(CraftCustomisations::originalsRoot()) . "/{$component}. -#}\n";
        $this->writeFile($file, $header . $original);
        Originals::write(CraftCustomisations::originalsRoot(), $component, Originals::EJECT, ["templates/{$variant}.twig" => $original], [$variant], $this->meta($from));
        $this->stdout("Ejected {$component} · {$variant}: {$file}\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed; Craft is running
    // Post: the folder of $component (its manifest, templates and presets, each preset keeping its uid) is copied to
    //       the site's components folder, where it wins the handle, and the originals kept (customise\Originals); the
    //       content and the stored presets keep working, the same handle and Craft objects; returns DATAERR, writing
    //       nothing, for an unknown component, one the site has already (its own, an import, a fork), one whose
    //       templates the site replaces under templates/_fl/, or a folder already there
    public function actionFork(string $component): int
    {
        if ($this->definition($component) === null) {
            return ExitCode::DATAERR;
        }
        $info = $this->info($component);
        if ($info['site']) {
            return $this->refuse($info['import'] ? "{$component} is imported from Figma: figma/detach makes it the site's own." : "{$component} is the site's own already: edit {$info['dir']}.");
        }
        if (is_dir(CraftCustomisations::overridesRoot() . "/{$component}")) {
            return $this->refuse('The site replaces templates of ' . $component . ' in ' . CraftCustomisations::overridesRoot() . "/{$component}: move those changes into the fork's templates and delete that folder first.");
        }
        $dir = PackageInstaller::dir($component);
        if (file_exists($dir)) {
            return $this->refuse("{$dir} exists.");
        }
        $files = [];
        foreach (Originals::filesIn($info['dir']) as $path) {
            $files[$path] = (string) file_get_contents("{$info['dir']}/{$path}");
            $this->writeFile("{$dir}/{$path}", $files[$path]);
            $this->stdout("  new {$path}\n");
        }
        Originals::write(CraftCustomisations::originalsRoot(), $component, Originals::FORK, $files, [], $this->meta($this->sourceLabel($info)));
        $this->stdout("Forked {$component} into {$dir}.\n", Console::FG_GREEN);
        $this->stdout("Next: `php craft fields-library/presets/install --dry-run` lists its presets unchanged; after editing its templates, `php craft fields-library/css/export` and the site's CSS build. `php craft fields-library/components/check` says when the original changes.\n");

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed; Craft is running
    // Post: prints every customised component (or $component alone) with its marks, then what changed in its originals
    //       since the copies (each with the diff -u that shows it) and what a customisation no longer meets; returns
    //       OK when nothing needs looking at, DATAERR otherwise
    public function actionCheck(string $component = ''): int
    {
        $all = CraftCustomisations::current();
        $customisations = $component === '' ? $all : array_intersect_key($all, [$component => true]);
        $findings = 0;
        foreach ($customisations as $handle => $customisation) {
            $marks = array_map(static fn (string $mark): string => $mark . (isset($customisation['variants'][$mark]) ? ' (' . implode(', ', $customisation['variants'][$mark]) . ')' : ''), $customisation['marks']);
            $this->stdout("{$handle}: " . implode(', ', $marks) . "\n");
            foreach ($customisation['findings'] as $finding) {
                $findings++;
                $this->stdout("  {$finding['message']}\n", $finding['kind'] === 'changed' ? Console::FG_YELLOW : Console::FG_RED);
                if ($finding['diff'] !== null) {
                    $this->stdout('    diff -u ' . $this->relative($finding['diff'][0]) . ' ' . $this->relative($finding['diff'][1]) . "\n");
                }
            }
        }
        if ($customisations === []) {
            $this->stdout($component === '' ? "No component is customised.\n" : "{$component} is not customised.\n");
        }
        if ($findings > 0) {
            $this->stderr("{$findings} thing(s) to look at.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $this->stdout(count($customisations) . " customised component(s), nothing to look at.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed; Craft is running
    // Post: every preset file of the site's packages (of $handle alone when given) gets the settings upgrades a stored
    //       preset gets (PackageUpgrade, under the stored Brand: the 2.16.0 Brand tokens among them), and a stored
    //       preset that then equals its file takes its shippedHash; a line per file, and each old token the Brand
    //       cannot give; nothing is written with --dry-run; returns OK, NOPERM while admin changes are off (but for a
    //       dry run), or DATAERR for a $handle no package has or a file that is no preset
    public function actionUpgrade(string $handle = ''): int
    {
        $root = rtrim((string) Craft::getAlias(BaseFields::componentsService()->siteComponentsPath), '/');
        if ($handle !== '' && !is_dir("{$root}/{$handle}")) {
            return $this->refuse("No package {$handle} in {$root}.");
        }
        if (!$this->dryRun && !Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            $this->stderr("Admin changes are off here (allowAdminChanges): the package files and Project Config come from the environment that upgraded them.\n", Console::FG_RED);

            return ExitCode::NOPERM;
        }
        $result = PackageUpgrade::run($root, $handle === '' ? null : $handle, Brand::service()->current(), $this->dryRun);
        foreach ($result['errors'] as $error) {
            return $this->refuse($error);
        }
        $upgraded = 0;
        foreach ($result['files'] as $file) {
            foreach ($file['unmapped'] as $what) {
                $this->stdout('  ' . $this->relative($file['file']) . " keeps an old token: {$what}\n", Console::FG_YELLOW);
            }
            if ($file['applied'] !== []) {
                $upgraded++;
                $this->stdout(($this->dryRun ? 'would upgrade ' : 'upgraded ') . $this->relative($file['file']) . ' (' . implode(', ', $file['applied']) . ')' . ($file['restamped'] ? ', its stored preset unmodified' : '') . "\n");
            }
        }
        $this->stdout("{$upgraded} preset file(s) " . ($this->dryRun ? 'to upgrade' : 'upgraded') . ($upgraded > 0 && !$this->dryRun ? '; then the site build' : '') . ".\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed
    // Post: returns the definition of $component, or null after printing why there is none (unknown, or a manifest
    //       that does not load)
    private function definition(string $component): ?ComponentDefinition
    {
        try {
            $definition = BaseFields::componentsService()->get($component);
        } catch (\RuntimeException $e) {
            $this->refuse("The manifest of {$component} does not load: {$e->getMessage()}");

            return null;
        }
        if ($definition === null) {
            $this->refuse("No component '{$component}'.");
        }

        return $definition;
    }

    // Pre:  none
    // Post: returns $variant when $definition has it, else, when $variant is '', its only variant; null after
    //       printing the variants to choose from
    private function variantOf(ComponentDefinition $definition, string $variant): ?string
    {
        $names = $definition->variantNames();
        if ($variant === '' && count($names) === 1) {
            return $names[0];
        }
        if ($variant !== '' && in_array($variant, $names, true)) {
            return $variant;
        }
        $this->refuse(($variant === '' ? 'Name a variant' : "No variant '{$variant}'") . " of {$definition->handle()}: " . implode(', ', $names) . '.');

        return null;
    }

    // Pre:  $component is a component of the library
    // Post: returns CraftCustomisations::components()'s entry for it: its winning folder, the folder it replaced,
    //       whether it is a site package and whether an import
    private function info(string $component): array
    {
        $components = BaseFields::componentsService();
        $imports = $components->getImports();

        return CraftCustomisations::components($components->getLibrary(), rtrim((string) Craft::getAlias($components->siteComponentsPath), '/'), static fn (string $h): bool => $imports->importOf($h) !== null, static fn (string $h): bool => ($imports->originOf($h)['detached'] ?? false) === true)[$component];
    }

    // Pre:  $info is info()'s
    // Post: returns where a copy comes from, for its header and record: the plugin, an import or a package folder
    private function sourceLabel(array $info): string
    {
        if ($info['import']) {
            return 'the import ' . basename($info['dir']);
        }

        return dirname($info['dir']) === BaseFields::componentsService()->pluginComponentsDir() ? 'the Fields Library plugin' : 'the package in ' . $this->relative($info['dir']);
    }

    // Pre:  $from is sourceLabel()'s
    // Post: returns a copy's record metadata: its source, the plugin's version and schema version, today
    private function meta(string $from): array
    {
        $plugin = BaseFields::instance();

        return ['from' => $from, 'pluginVersion' => $plugin->getVersion(), 'schemaVersion' => $plugin->schemaVersion, 'copiedAt' => date('Y-m-d')];
    }

    // Pre:  none
    // Post: $path holds $text, its folder created when missing
    private function writeFile(string $path, string $text): void
    {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $text);
    }

    // Pre:  none
    // Post: returns $path relative to the site's root when it is inside it, else $path
    private function relative(string $path): string
    {
        $root = rtrim((string) Craft::getAlias('@root'), '/') . '/';

        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }

    // Pre:  the package in $dir passes PackageValidator
    // Post: returns what only the site tells: a kit field missing, a handle an object of another uid holds, no
    //       migration installing the content model
    private function siteProblems(string $handle, string $dir): array
    {
        $model = PackageModel::read($dir);
        $problems = [];
        $fields = Craft::$app->getFields();
        foreach ([...$model['fields'], ...array_merge([], ...array_column($model['lists'] ?? [], 'fields'))] as $spec) {
            if ($spec['kit'] !== PackageModel::LIST && $fields->getFieldByHandle($spec['field']) === null) {
                $problems[] = ['code' => 'site.field', 'path' => 'content-model.json', 'message' => "The kit field {$spec['field']} is not on this site: run `php craft fields-library/install`."];
            }
        }
        foreach ((new ContentModelApplier())->conflicts($model) as $conflict) {
            $problems[] = ['code' => 'site.conflict', 'path' => 'content-model.json', 'message' => $conflict];
        }
        $migrations = (string) Craft::getAlias('@root/migrations');
        if (MigrationWriter::installing($migrations, $handle, MigrationWriter::identity(MigrationWriter::packageFiles($dir))) === null) {
            $writer = is_file("{$dir}/figma.lock.json") ? "php craft fields-library/figma/build {$handle}" : "php craft fields-library/components/migration {$handle}";
            $problems[] = ['code' => 'site.migration', 'path' => 'content-model.json', 'message' => "No migration installs this content model: run `{$writer}`."];
        }

        return $problems;
    }

    // Pre:  $dir is the package directory of $handle
    // Post: the package's one migration is the one MigrationWriter keeps for its files, written when new, and every
    //       other migration of the package deleted, each printed; returns whether a migration was written
    private function writeMigration(string $handle, string $dir): bool
    {
        $migrations = (string) Craft::getAlias('@root/migrations');
        $plan = MigrationWriter::plan($migrations, $handle, MigrationWriter::packageFiles($dir), new \DateTimeImmutable(), MigrationWriter::COMPONENT);
        MigrationWriter::apply($migrations, $plan);
        $this->stdout($plan['source'] === null ? "  unchanged migrations/{$plan['migration']}\n" : "  new migrations/{$plan['migration']}\n");
        foreach ($plan['remove'] as $file) {
            $this->stdout("  removed migrations/{$file}\n");
        }

        return $plan['source'] !== null;
    }

    // Pre:  $dir is the package directory of $handle
    // Post: returns why the commands that change a developer's package refuse $handle (no package, an import, a fork,
    //       whose Craft objects are the component's it replaced), or null
    private function ownPackageRefusal(string $handle, string $dir): ?string
    {
        if (!is_dir($dir)) {
            return "No package '{$handle}' in " . dirname($dir) . '.';
        }
        if ($this->replaced($handle) !== null) {
            return "'{$handle}' is a fork of the component in " . $this->replaced($handle) . ": its Craft objects are that component's. To go back to it, delete {$dir} and " . CraftCustomisations::originalsRoot() . "/{$handle}.";
        }

        return is_file("{$dir}/figma.lock.json") ? "'{$handle}' is imported from Figma: figma/build and figma/remove look after it." : null;
    }

    // Pre:  the plugin is installed
    // Post: returns the folder of the component the site's package $handle replaced (a fork's original), or null when
    //       no other source has $handle or the winning one is not a site package
    private function replaced(string $handle): ?string
    {
        return BaseFields::componentsService()->getLibrary()->has($handle) && $this->info($handle)['site'] ? $this->info($handle)['replaced'] : null;
    }

    // Pre:  $handle is a fork that passes PackageValidator
    // Post: returns a 'site.binding' problem for each Craft object its manifest binds that is not on this site
    private function bindingProblems(string $handle): array
    {
        $craft = BaseFields::componentsService()->get($handle)?->craft() ?? [];
        [$set, $setField] = array_pad(explode('.', (string) ($craft['global'] ?? ''), 2), 2, null);
        $bound = [
            ['entry type', $craft['entryType'] ?? null, static fn (string $h): mixed => Craft::$app->getEntries()->getEntryTypeByHandle($h)],
            ['field', $craft['presetField'] ?? $setField, static fn (string $h): mixed => Craft::$app->getFields()->getFieldByHandle($h)],
            ['global set', $set, static fn (string $h): mixed => Craft::$app->getGlobals()->getSetByHandle($h)],
        ];
        $problems = [];
        foreach ($bound as [$what, $name, $find]) {
            if (is_string($name) && $name !== '' && $find($name) === null) {
                $problems[] = ['code' => 'site.binding', 'path' => 'component.php', 'message' => "The manifest binds the {$what} {$name}, which is not on this site."];
            }
        }

        return $problems;
    }

    // Pre:  none
    // Post: prints $message as an error and returns DATAERR
    private function refuse(string $message): int
    {
        $this->stderr("{$message}\n", Console::FG_RED);

        return ExitCode::DATAERR;
    }
}
