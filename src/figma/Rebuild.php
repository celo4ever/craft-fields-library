<?php

namespace celo4ever\fieldslibrary\figma;

use Craft;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\model\FormSlot;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\toolkit\Workspace;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\figma\translate\Vocabulary;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\packages\ContentModelApplier;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\packages\MigrationWriter;

// An import's plan and build as figma/plan and figma/build run them, and a form's place marked on it (figma/form, the
// CP's «Form» section): each returns a report, which the console prints and the CP's API answers with
// (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2). The build writes the site package (<packages>/<handle>/) and
// the import's migration in <migrations>; nothing runs the migration.
/** @internal */
final class Rebuild
{
    // Pre:  $packages is the site components directory, $migrations the site's content migrations directory,
    //       $workspaces the import workspaces' directory; $conflicts maps a content model to the site's own objects
    //       under a handle it derives (ContentModelApplier::conflicts()); $library says whether a handle is a library
    //       component's
    // Post: the rebuild is ready; nothing is read or written yet
    public function __construct(
        private readonly Pipeline $pipeline,
        private readonly string $packages,
        private readonly string $migrations,
        private readonly string $workspaces,
        private readonly \Closure $conflicts,
        private readonly \Closure $library,
    ) {
    }

    // Pre:  the Craft application is bootstrapped with the plugin installed
    // Post: returns a rebuild over the site's directories with $pipeline, else the site's own: its registry, its
    //       Brand's variables and the Figma file it was loaded from (FoundationsMerge::baseline()), and the shared mapping (fields-library/figma/map.json)
    public static function craft(?Pipeline $pipeline = null): self
    {
        $components = BaseFields::componentsService();
        if ($pipeline === null) {
            $brand = Brand::service()->current();
            $pipeline = new Pipeline(new Vocabulary($components->getRegistry(), BrandCss::vars($brand)), Pipeline::mapping(self::mapPath()), FoundationsMerge::baseline($brand));
        }

        return new self(
            $pipeline,
            rtrim((string) Craft::getAlias($components->siteComponentsPath), '/'),
            (string) Craft::getAlias('@root/migrations'),
            Craft::getAlias('@storage') . '/fields-library/figma',
            static fn (array $model): array => self::siteRefusals($model),
            static fn (string $handle): bool => is_dir($components->pluginComponentsDir() . '/' . $handle),
        );
    }

    // Pre:  Craft is running; $model is a package's content-model.json document; $applier checks the site (one over
    //       Craft's services by default)
    // Post: returns why the site refuses the package, each message with its way out: one per object of the site under a
    //       handle it derives (ContentModelApplier::conflicts()), pulled again under another handle, and one naming the
    //       places where content is stored in what it takes off an installed layout or moves to another field
    //       (removedHolders()), so a rebuild that would lose content stops at the plan and the build, before anything
    //       is written; [] when none
    public static function siteRefusals(array $model, ?ContentModelApplier $applier = null): array
    {
        $applier ??= new ContentModelApplier();
        $complete = is_string($model['component'] ?? null) ? PackageModel::complete($model['component'], $model) : $model;
        $places = $applier->removedHolders($complete);
        $names = implode(', ', array_map(static fn (array $place): string => (string) ($place['title'] ?? $place['elementId'] ?? ''), $places));

        return [
            ...array_map(static fn (string $conflict): string => "{$conflict} Pull it again under another handle: php craft fields-library/figma/pull <url> --handle=<handle>.", $applier->conflicts($complete)),
            ...($places === [] ? [] : ["content is stored in what this rebuild takes off the block, or moves to another kind of field ({$names}). Keep those layers in Figma and hide them in a preset instead, or move the content first."]),
        ];
    }

    // Pre:  none
    // Post: returns the path of the shared mapping, fields-library/figma/map.json in the site
    public static function mapPath(): string
    {
        return Craft::getAlias('@root/fields-library/figma/map.json');
    }

    // Pre:  none
    // Post: returns the site package directory of $handle
    public function dir(string $handle): string
    {
        return "{$this->packages}/{$handle}";
    }

    // Pre:  none
    // Post: returns the workspace of $handle
    public function workspace(string $handle): Workspace
    {
        return new Workspace("{$this->workspaces}/{$handle}");
    }

    // Pre:  the workspace (by default $handle's) holds snapshot.json
    // Post: runs the plan's pipeline (Pipeline::plan()), which writes the workspace's structure.json, styles.json and
    //       content.json, with the package's overrides.json, or with $workspace the workspace's own, and the name
    //       $name, else the installed package's (not with $workspace), else the name the last plan of the same Figma
    //       set was given (lastPlanName()), else the Figma component's; with $replan (a re-run of the last plan,
    //       figma/prepare), the name the last plan was given comes before the installed one, so a new --name
    //       reaches the build; returns ['plan',
    //       'workspace', 'issues' (every module's), 'conflicts' (the site's own objects under a handle the import
    //       derives, checked only without an error), 'failed' (an error or a conflict)]; throws
    //       \InvalidArgumentException when an artifact is missing
    public function plan(string $handle, ?Workspace $workspace = null, ?string $name = null, bool $replan = false): array
    {
        $own = $workspace === null;
        $workspace ??= $this->workspace($handle);
        $snapshot = Artifact::read($workspace->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA);
        $overrides = $own ? $this->dir($handle) . '/overrides.json' : $workspace->path('overrides.json');
        $last = self::lastPlanName($workspace, $snapshot);
        $name ??= ($replan ? $last : null) ?? ($own ? $this->packageName($handle) : null) ?? $last ?? self::defaultName($snapshot);
        $plan = $this->pipeline->plan($workspace, $handle, $name, $overrides);
        $issues = [...$plan['structure']['issues'], ...$plan['styles']['issues'], ...$plan['content']['issues']];
        $errors = array_filter($issues, static fn (array $i): bool => $i['severity'] === 'error') !== [];
        try {
            $conflicts = $errors ? [] : $this->conflictsOf(Pipeline::package($workspace));
        } catch (\InvalidArgumentException) {
            // The package cannot be built yet (an icon without its drawing): the build says why.
            $conflicts = [];
        }

        return ['plan' => $plan, 'workspace' => $workspace, 'issues' => $issues, 'conflicts' => $conflicts, 'failed' => $errors || $conflicts !== []];
    }

    // Pre:  the workspace of $handle holds a plan
    // Post: unless $dryRun, the package directory holds the built files and no other but its overrides.json
    //       (PackageBuilder::stale()), and the migrations directory one import migration of it (MigrationWriter::plan():
    //       the newest that installs it, else a new one, every other of the handle removed). Returns ['refused' => null
    //       | ['reason' => 'own' (a package of the site's own, ownProblem()), 'plan' (its errors), 'missing' (no plan),
    //       'handle' (handleProblem(), or a package of another Figma set under it, setProblem()) or 'conflicts',
    //       'messages'], 'dir', 'files' (path => new, changed or unchanged), 'removed' (paths),
    //       'dropped' (a preset file's path => its uid), 'migration' (its file), 'written' (whether it is new),
    //       'removedMigrations', 'presetsChanged' (whether a preset file is new or changed), 'added' (the node ids this
    //       build adds to the package's earlier build, NodeHistory), 'settingsVersion' (its manifest's)]; nothing is
    //       written when it refuses, which it checks before building
    public function build(string $handle, bool $dryRun = false): array
    {
        if (($own = $this->ownProblem($handle)) !== null) {
            return self::refusal('own', [$own]);
        }
        $workspace = $this->workspace($handle);
        $before = self::earlierLock($this->dir($handle));
        try {
            $structure = Artifact::read($workspace->path(Workspace::STRUCTURE), Interpreter::SCHEMA);
            $errors = PackageBuilder::errors(
                $structure,
                Artifact::read($workspace->path(Workspace::STYLES), Translator::SCHEMA),
                Artifact::read($workspace->path(Workspace::CONTENT), Modeler::SCHEMA),
            );
            if ($errors !== []) {
                return self::refusal('plan', array_map(static fn (array $i): string => "{$i['code']}" . ($i['node'] === null ? '' : " [{$i['node']}]") . " {$i['message']}", $errors));
            }
            $files = Pipeline::package($workspace, self::earlierNames($this->dir($handle)), $before);
        } catch (\InvalidArgumentException $e) {
            return self::refusal('missing', [$e->getMessage()]);
        }
        $problem = self::handleProblem($handle, ($this->library)($handle)) ?? $this->setProblem($handle, (string) ($structure['source']['fileKey'] ?? ''), (string) ($structure['source']['nodeId'] ?? ''));
        if ($problem !== null) {
            return self::refusal('handle', [$problem]);
        }
        $conflicts = $this->conflictsOf($files);
        if ($conflicts !== []) {
            return self::refusal('conflicts', $conflicts);
        }

        $dir = $this->dir($handle);
        $states = [];
        $presetsChanged = false;
        foreach ($files as $path => $body) {
            $file = "{$dir}/{$path}";
            $state = !is_file($file) ? 'new' : ((string) file_get_contents($file) === $body ? 'unchanged' : 'changed');
            $presetsChanged = $presetsChanged || ($state !== 'unchanged' && str_starts_with($path, 'presets/'));
            $states[$path] = $state;
            if (!$dryRun && $state !== 'unchanged') {
                if (!is_dir(dirname($file))) {
                    mkdir(dirname($file), 0775, true);
                }
                file_put_contents($file, $body);
            }
        }
        $removed = [];
        $dropped = [];
        foreach (PackageBuilder::stale($files, self::filesIn($dir)) as $path) {
            $removed[] = $path;
            // A preset file no longer shipped leaves its stored preset in Project Config: presets/install only adds
            // and updates.
            $uid = str_starts_with($path, 'presets/') ? (json_decode((string) file_get_contents("{$dir}/{$path}"), true)['uid'] ?? null) : null;
            if (is_string($uid)) {
                $dropped[$path] = $uid;
            }
            if (!$dryRun) {
                self::removeFile($dir, $path);
            }
        }
        // The report reads the lock the build wrote, so the parts it names are those the preset install gives.
        $lock = json_decode($files[ImportCatalog::LOCK], true);
        $version = is_int($lock['version'] ?? null) ? $lock['version'] : 1;
        $grew = $before !== null && $version > (is_int($before['version'] ?? null) ? $before['version'] : 1);
        $plan = MigrationWriter::plan($this->migrations, $handle, $files, new \DateTimeImmutable());
        if (!$dryRun) {
            MigrationWriter::apply($this->migrations, $plan);
        }

        return [
            'refused' => null,
            'dir' => $dir,
            'files' => $states,
            'removed' => $removed,
            'dropped' => $dropped,
            'migration' => $plan['migration'],
            'written' => $plan['source'] !== null,
            'removedMigrations' => $plan['remove'],
            'presetsChanged' => $presetsChanged,
            'added' => $grew ? array_keys(array_filter($lock['since'], static fn (int $at): bool => $at === $version)) : [],
            'settingsVersion' => $version,
        ];
    }

    // Pre:  the package of $handle is built and its workspace holds its plan
    // Post: marks the form's place (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2): overrides.json's model.form
    //       names container $node at $place (the start or end of its children), or for null takes the form out; then
    //       plans and builds the import again, so its template, manifest, content model and migration hold it.
    //       Returns ['refused' => null | ['reason', 'messages', 'places'?], 'form' => ['node', 'place'] | null, 'file'
    //       (overrides.json), 'plan', 'build']: refused 'own' for a package of the site's own (ownProblem()),
    //       'snapshot' while the workspace holds a pull the package was not built from (pulledSince()), which the
    //       rebuild would install unreviewed, 'node' for a node that is no container of it outside its lists, 'place'
    //       for a place that is neither start nor end, 'missing' without a plan, and the plan's or the build's
    //       refusal, after which overrides.json and the plan are back as they were and nothing is built
    public function placeForm(string $handle, ?string $node, string $place = 'end'): array
    {
        $file = $this->dir($handle) . '/overrides.json';
        $untouched = ['form' => null, 'file' => $file, 'plan' => null, 'build' => null];
        if (($own = $this->ownProblem($handle)) !== null) {
            return self::refusal('own', [$own]) + $untouched;
        }
        try {
            $structure = Artifact::read($this->workspace($handle)->path(Workspace::STRUCTURE), Interpreter::SCHEMA);
            $pulled = $this->pulledSince($handle);
        } catch (\InvalidArgumentException $e) {
            return self::refusal('missing', [$e->getMessage()]) + $untouched;
        }
        if ($pulled) {
            return self::refusal('snapshot', ["The workspace of {$handle} holds a pull its package was not built from, so placing the form would build that pull unreviewed: plan and build it first (" . ImportSteps::CRAFT . " fields-library/figma/plan {$handle}, then " . ImportSteps::CRAFT . " fields-library/figma/build {$handle}), then place the form."]) + $untouched;
        }
        if ($node !== null) {
            $places = FormSlot::places($structure['nodes']);
            if (!in_array($node, $places, true)) {
                return ['refused' => ['reason' => 'node', 'messages' => ["Name a container of {$handle} for the form: " . implode(', ', $places)], 'places' => $places]] + $untouched;
            }
            if (!in_array($place, FormSlot::PLACES, true)) {
                return self::refusal('place', ["--place takes start or end, not “{$place}”."]) + $untouched;
            }
        }
        $overrides = is_file($file) ? Artifact::read($file, Pipeline::OVERRIDES_SCHEMA) : [];

        return ['form' => $node === null ? null : ['node' => $node, 'place' => $place]] + $this->rebuildWith($handle, FormSlot::override($overrides, $node, $place));
    }

    // Pre:  the package of $handle is built and its workspace holds its plan
    // Post: the style preset $preset leaves the import for good: overrides.json's interpret.presets.<preset> drops it,
    //       and the import is planned and built again, so its preset file and its lock entry go (the build's 'dropped'
    //       names the file and its uid; the stored preset is the preset domain's to delete). Returns ['refused' => null
    //       | ['reason', 'messages'], 'preset', 'uid' (its file's), 'file', 'plan', 'build']: refused 'own' for a
    //       package of the site's own, 'default' for the default preset (the import itself: remove the import),
    //       'not_found' for a preset the package does not hold, 'snapshot' while the workspace holds a pull the package
    //       was not built from, 'missing' without a plan, and the plan's or the build's refusal, after which
    //       overrides.json and the plan are back as they were and nothing is built
    public function dropPreset(string $handle, string $preset): array
    {
        $file = $this->dir($handle) . '/overrides.json';
        $untouched = ['preset' => $preset, 'uid' => null, 'file' => $file, 'plan' => null, 'build' => null];
        if (($own = $this->ownProblem($handle)) !== null) {
            return self::refusal('own', [$own]) + $untouched;
        }
        if ($preset === PackageBuilder::PRESET) {
            return self::refusal('default', ["The default preset of {$handle} is the import itself: remove the import to remove it."]) + $untouched;
        }
        $uid = $this->presetUid($handle, $preset);
        if ($uid === null) {
            return self::refusal('not_found', ["{$handle} has no preset “{$preset}”."]) + $untouched;
        }
        try {
            $pulled = $this->pulledSince($handle);
        } catch (\InvalidArgumentException $e) {
            return self::refusal('missing', [$e->getMessage()]) + $untouched;
        }
        if ($pulled) {
            return self::refusal('snapshot', ["The workspace of {$handle} holds a pull its package was not built from, so dropping a preset would build that pull unreviewed: plan and build it first (" . ImportSteps::CRAFT . " fields-library/figma/plan {$handle}, then figma/build)."]) + $untouched;
        }
        $overrides = is_file($file) ? Artifact::read($file, Pipeline::OVERRIDES_SCHEMA) : [];
        $overrides = ['schema' => Pipeline::OVERRIDES_SCHEMA] + $overrides;
        $overrides['interpret']['presets'][$preset] = ['drop' => true];

        return ['preset' => $preset, 'uid' => $uid] + $this->rebuildWith($handle, $overrides);
    }

    // Pre:  none
    // Post: returns the uid of the preset $preset the package of $handle holds (presets/<preset>.json), or null
    public function presetUid(string $handle, string $preset): ?string
    {
        $file = $this->dir($handle) . "/presets/{$preset}.json";
        if (preg_match('/^[a-z0-9-]+$/D', $preset) !== 1 || !is_file($file)) {
            return null;
        }
        $uid = json_decode((string) file_get_contents($file), true)['uid'] ?? null;

        return is_string($uid) ? $uid : null;
    }

    // Pre:  the package of $handle is built; $overrides is its new figma-overrides@1 document
    // Post: overrides.json holds $overrides and the import is planned and built again. Returns ['refused' => null |
    //       ['reason', 'messages'], 'file', 'plan', 'build']: refused 'missing' without a plan, and the plan's or the
    //       build's refusal, after which overrides.json and the plan are back as they were and nothing is built
    private function rebuildWith(string $handle, array $overrides): array
    {
        $file = $this->dir($handle) . '/overrides.json';
        $before = is_file($file) ? (string) file_get_contents($file) : null;
        file_put_contents($file, json_encode($overrides, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");

        $report = ['refused' => null, 'file' => $file, 'plan' => null, 'build' => null];
        try {
            $report['plan'] = $this->plan($handle);
        } catch (\InvalidArgumentException $e) {
            $this->restore($handle, $file, $before);

            return ['refused' => ['reason' => 'missing', 'messages' => [$e->getMessage()]]] + $report;
        }
        if ($report['plan']['failed']) {
            $this->restore($handle, $file, $before);

            return ['refused' => ['reason' => 'plan', 'messages' => self::planMessages($report['plan'])]] + $report;
        }
        $report['build'] = $this->build($handle);
        if ($report['build']['refused'] !== null) {
            $this->restore($handle, $file, $before);

            return ['refused' => $report['build']['refused']] + $report;
        }

        return $report;
    }

    // Pre:  the package of $handle has its lock; its workspace holds snapshot.json
    // Post: returns whether the workspace's snapshot is not the one the package was built from (its hash is not the
    //       lock's snapshot): a later pull, which only its own plan and build may install; throws
    //       \InvalidArgumentException when the snapshot or the lock cannot be read
    private function pulledSince(string $handle): bool
    {
        $lock = Artifact::read($this->dir($handle) . '/' . ImportCatalog::LOCK, PackageBuilder::LOCK_SCHEMA);
        $snapshot = Artifact::read($this->workspace($handle)->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA);

        return ($lock['snapshot'] ?? null) !== Artifact::hash($snapshot);
    }

    // Pre:  $handle names an imported component
    // Post: returns its form's place, ['node', 'place'] from its overrides.json, or null
    public function formOf(string $handle): ?array
    {
        $file = $this->dir($handle) . '/overrides.json';
        $form = is_file($file) ? (Artifact::read($file, Pipeline::OVERRIDES_SCHEMA)['model']['form'] ?? null) : null;

        return is_array($form) && is_string($form['node'] ?? null) ? ['node' => $form['node'], 'place' => (string) ($form['place'] ?? 'end')] : null;
    }

    // Pre:  none
    // Post: returns the containers of $handle that may hold the form (FormSlot::places()), from its plan; [] without one
    public function formPlaces(string $handle): array
    {
        try {
            return FormSlot::places(Artifact::read($this->workspace($handle)->path(Workspace::STRUCTURE), Interpreter::SCHEMA)['nodes']);
        } catch (\InvalidArgumentException) {
            return [];
        }
    }

    // Pre:  $plan is plan()'s
    // Post: returns its errors and conflicts as messages
    public static function planMessages(array $plan): array
    {
        $errors = array_filter($plan['issues'], static fn (array $i): bool => $i['severity'] === 'error');

        return [
            ...array_map(static fn (array $i): string => "{$i['code']}" . ($i['node'] === null ? '' : " [{$i['node']}]") . " {$i['message']}", array_values($errors)),
            ...$plan['conflicts'],
        ];
    }

    // Pre:  $before is overrides.json's text before the change, or null when there was none
    // Post: overrides.json is back as it was, and so is the plan it gives (a failed plan is replanned)
    private function restore(string $handle, string $file, ?string $before): void
    {
        $before === null ? unlink($file) : file_put_contents($file, $before);
        try {
            $this->plan($handle);
        } catch (\InvalidArgumentException) {
            // No plan to put back: there was none before either.
        }
    }

    // Pre:  none
    // Post: returns a refusal report
    private static function refusal(string $reason, array $messages): array
    {
        return ['refused' => ['reason' => $reason, 'messages' => $messages]];
    }

    // Pre:  $snapshot is a figma-snapshot@1 document
    // Post: returns the name an import takes when none is given: its Figma component's; a global's (CMS: global) with
    //       the prefix «Figma ·» when it has no design system's own («Acme · Header»), so in Craft's Globals it reads
    //       apart from the library's header and footer
    public static function defaultName(array $snapshot): string
    {
        $name = Naming::componentName((string) $snapshot['root']['name']);

        return Interpreter::isGlobal($snapshot) && !str_contains($name, ' · ') ? "Figma · {$name}" : $name;
    }

    // Pre:  $snapshot is the figma-snapshot@1 document the workspace now holds
    // Post: returns the name the workspace's last plan was given, when it planned the same Figma set (its
    //       structure.json's source names the snapshot's file and node) under a name someone chose; null for another
    //       set, no plan, or a name that was only its set's own then (its source's rootName, as defaultName() makes it),
    //       which a set renamed in Figma since must not keep
    public static function lastPlanName(Workspace $workspace, array $snapshot): ?string
    {
        $file = $workspace->path(Workspace::STRUCTURE);
        $structure = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($structure) || !is_string($structure['name'] ?? null)
            || ($structure['source']['fileKey'] ?? null) !== ($snapshot['source']['fileKey'] ?? null)
            || ($structure['source']['nodeId'] ?? null) !== ($snapshot['source']['nodeId'] ?? null)) {
            return null;
        }
        $own = Naming::componentName((string) ($structure['source']['rootName'] ?? ''));

        return in_array($structure['name'], [$own, "Figma · {$own}"], true) ? null : $structure['name'];
    }

    // Pre:  none
    // Post: returns the display name of the site package $handle (its content model's entry type or global set name,
    //       which is the import's name), or null when there is no package
    private function packageName(string $handle): ?string
    {
        $file = $this->dir($handle) . '/content-model.json';
        $model = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $name = $model['entryType']['name'] ?? $model['globalSet']['name'] ?? null;

        return is_string($name) ? $name : null;
    }

    // Pre:  none
    // Post: returns why the importer leaves the package $handle alone, when its folder holds a package with no
    //       figma.lock.json: a component of the site's own, made by hand or detached from its import (figma/detach);
    //       else null
    public function ownProblem(string $handle): ?string
    {
        $dir = $this->dir($handle);

        return is_file("{$dir}/component.php") && !is_file("{$dir}/" . ImportCatalog::LOCK)
            ? "'{$handle}' is a component of the site's own (made by hand or detached from its import), which the importer does not overwrite: pull it under another handle."
            : null;
    }

    // Pre:  $library says whether $handle is a library component's
    // Post: returns why $handle cannot name an imported component (not kebab-case, so long that its PresetField's
    //       handle, the longest it gives, would pass Naming::HANDLE_MAX, or a library component's handle), or null
    public static function handleProblem(string $handle, bool $library): ?string
    {
        if (preg_match(ManifestLoader::HANDLE, $handle) !== 1) {
            return "'{$handle}' is not a component handle (kebab-case): pass --handle.";
        }
        $presetField = 'fl_' . Naming::snake($handle) . '_dropdown';
        if (strlen($presetField) > Naming::HANDLE_MAX) {
            return "'{$handle}' is " . strlen($handle) . " characters: its PresetField, {$presetField}, would be longer than the " . Naming::HANDLE_MAX . ' characters a Craft handle takes. Pass a shorter --handle.';
        }

        return $library ? "'{$handle}' is a library component: pass another --handle." : null;
    }

    // Pre:  none
    // Post: returns why $handle cannot take Figma node $nodeId of file $fileKey: its package's lock names another set
    //       or file, whose import a pull or a build under it would replace (its uids, its migration, its entry type);
    //       null for a handle no import holds, or the same set's, which is a re-import
    public function setProblem(string $handle, string $fileKey, string $nodeId): ?string
    {
        $source = ImportCatalog::build([['handle' => $handle, 'category' => '', 'dir' => $this->dir($handle)]])->sourceOf($handle);
        if ($source === null || ($source['fileKey'] === $fileKey && $source['nodeId'] === $nodeId)) {
            return null;
        }
        $address = "{$source['fileKey']}/{$source['nodeId']}";
        $set = $source['rootName'] === '' ? $address : "“{$source['rootName']}” ({$address})";

        return "'{$handle}' is the import of another Figma set, {$set}: importing {$fileKey}/{$nodeId} under it would replace that import. Choose another --handle.";
    }

    // Pre:  none
    // Post: returns the handles of the site's packages that import Figma node $nodeId of file $fileKey, but $handle, by
    //       handle: importing the set under $handle makes one more component of it, which shares their item on the
    //       import line (ImportCatalog::sharing())
    public function importedAs(string $fileKey, string $nodeId, string $handle): array
    {
        return array_values(array_diff(ImportCatalog::onDisk($this->packages)->importsOf($fileKey, $nodeId), [$handle]));
    }

    // Pre:  $dir is a package's directory (it may not exist yet)
    // Post: returns preset handle => the names it has had: the earlier names its figma.lock.json keeps (names) and the
    //       name its preset file has now, so a build that renames a preset keeps where its name came from
    //       (PackageBuilder::build()); [] for a new package
    public static function earlierNames(string $dir): array
    {
        $lock = is_file("{$dir}/" . ImportCatalog::LOCK) ? json_decode((string) file_get_contents("{$dir}/" . ImportCatalog::LOCK), true) : null;
        $names = is_array($lock['names'] ?? null) ? array_map(static fn (mixed $earlier): array => array_map('strval', (array) $earlier), $lock['names']) : [];
        foreach (glob("{$dir}/presets/*.json") ?: [] as $file) {
            $preset = json_decode((string) file_get_contents($file), true);
            if (is_array($preset) && is_string($preset['name'] ?? null)) {
                $handle = basename($file, '.json');
                $names[$handle] = array_values(array_unique([...($names[$handle] ?? []), $preset['name']]));
            }
        }

        return $names;
    }

    // Pre:  $dir is a package's directory (it may not exist yet)
    // Post: returns its figma.lock.json as the build before this one wrote it, for the node history
    //       (PackageBuilder::build(), NodeHistory); null for a package with no lock, or one that is no JSON object. A
    //       lock written before it kept its parts gets as parts the nodes its preset files style that its nodes lack
    public static function earlierLock(string $dir): ?array
    {
        $lock = is_file("{$dir}/" . ImportCatalog::LOCK) ? json_decode((string) file_get_contents("{$dir}/" . ImportCatalog::LOCK), true) : null;
        if (!is_array($lock)) {
            return null;
        }
        // The parts the package shipped are none of a rebuild's new ones: the store drops a node whose values were
        // cleared, so a preset that cleared one would get it back.
        if (!array_key_exists('parts', $lock)) {
            $styled = [];
            foreach (glob("{$dir}/presets/*.json") ?: [] as $file) {
                $preset = json_decode((string) file_get_contents($file), true);
                $styled = [...$styled, ...array_keys(is_array($preset['settings']['nodes'] ?? null) ? $preset['settings']['nodes'] : [])];
            }
            $lock['parts'] = array_values(array_diff(array_unique(array_map('strval', $styled)), array_map('strval', array_keys(is_array($lock['nodes'] ?? null) ? $lock['nodes'] : []))));
        }

        return $lock;
    }

    // Pre:  $files are a package's files (Pipeline::package())
    // Post: returns the site's own objects under a handle the import derives
    private function conflictsOf(array $files): array
    {
        return ($this->conflicts)(json_decode($files['content-model.json'], true, 512, JSON_THROW_ON_ERROR));
    }

    // Pre:  none
    // Post: returns the paths, relative to $dir and sorted, of every file under it ([] when it does not exist)
    public static function filesIn(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $paths = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $item) {
            if ($item->isFile()) {
                $paths[] = substr($item->getPathname(), strlen($dir) + 1);
            }
        }
        sort($paths);

        return $paths;
    }

    // Pre:  $path is the relative path of a file under the package directory $dir
    // Post: the file is deleted, and each directory between it and $dir that it leaves empty
    public static function removeFile(string $dir, string $path): void
    {
        unlink("{$dir}/{$path}");
        for ($at = dirname($path); $at !== '.' && (scandir("{$dir}/{$at}") ?: []) === ['.', '..']; $at = dirname($at)) {
            rmdir("{$dir}/{$at}");
        }
    }
}
