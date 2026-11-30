<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\packages\MigrationWriter;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

/**
 * The Structure mode API (docs/specs/STRUCTURE-MODE.md §4.4, §4.5, §7): the draft preview and a component made from a
 * blank canvas, each behind the gate (an admin, in devMode; an elevated session to write files) and each answering the
 * plugin's envelope {status, body}. It writes only inside its components and migrations folders, through
 * StructurePackage and MigrationWriter. Pure over its site and folders.
 *
 * @internal
 */
final class StructureApi
{
    public const E_DEV_ONLY = 'dev_only';

    public const E_ELEVATED = 'elevated_session';

    public const E_HANDLE_TAKEN = 'handle_taken';

    public const E_CONFLICTS = 'conflicts';

    public const E_NOT_STRUCTURE = 'not_structure';

    public const E_INVALID_PACKAGE = 'invalid_package';

    public const E_WRITE_FAILED = 'write_failed';

    public const E_PRESET = 'preset_not_saved';

    public const E_BUSY = 'busy';

    public const E_UNSAFE = 'unsafe_path';

    public const E_TOO_LARGE = 'too_large';

    // A draft of the largest component (120 elements) is a few dozen KB; anything far above is refused before it is read.
    public const MAX_BODY = 262144;

    // Pre:  $componentsDir is the site's components folder and $migrationsDir its migrations folder; $now gives the
    //       migration's time; $write(path, bytes) writes a file and says whether it did (AtomicFile::write() by default)
    // Post: the API writes packages into $componentsDir and their migrations into $migrationsDir
    public function __construct(
        private readonly StructureSite $site,
        private readonly StructurePreview $preview,
        private readonly Registry $registry,
        private readonly string $componentsDir,
        private readonly string $migrationsDir,
        private readonly \Closure $now,
        private readonly ?\Closure $write = null,
    ) {
    }

    // Pre:  $body is the decoded request: {component?, document, settings?, states?, repeat?}, settings the edited
    //       preset's
    // Post: returns 200 {html, notes} of the draft rendered in preview mode, its settings merged as an Apply would
    //       leave them (StructurePresets against component's applied document, when it is a structure package of the
    //       draft's handle): a new element on its starting look, a dropped one gone; 400 with the document's code and
    //       path for an invalid one; the gate's refusal first; nothing is written but the draft's scratch folder
    public function preview(mixed $body): array
    {
        $refusal = $this->gate(false);
        if ($refusal !== null) {
            return $refusal;
        }
        $body = is_array($body) ? $body : [];
        $tooLarge = self::tooLarge($body);
        if ($tooLarge !== null) {
            return $tooLarge;
        }
        $options = ['states' => is_array($body['states'] ?? null) ? array_values(array_filter($body['states'], 'is_string')) : []];
        if (is_int($body['repeat'] ?? null)) {
            $options['repeat'] = $body['repeat'];
        }
        $settings = is_array($body['settings'] ?? null) ? $body['settings'] : [];
        try {
            $document = StructureDocument::read(is_array($body['document'] ?? null) ? $body['document'] : []);
            $applied = $this->applied(is_string($body['component'] ?? null) ? $body['component'] : '');
            if ($applied !== null && $applied['handle'] === $document['handle']) {
                $loader = new ManifestLoader();
                $settings = StructurePresets::upgrade($settings, $loader->fromArray(ManifestWriter::manifest($applied), $this->registry), $loader->fromArray(ManifestWriter::manifest($document), $this->registry));
            }
            $result = $this->preview->render($document, $settings, $options);
        } catch (StructureException $e) {
            return ApiEnvelope::error(400, $e->code(), $e->getMessage(), $e->path());
        }

        return ['status' => 200, 'body' => ApiEnvelope::success($result)];
    }

    // Pre:  $body is the decoded request: {handle, name, engine}
    // Post: returns 200 {handle, files, migration, apply} with a component of the site's own made from a blank canvas
    //       (a root box) written to <components>/<handle>/ and its migration to the migrations folder; 400 with the
    //       document's code for a bad handle, name or engine; 409 'handle_taken' when a component, a folder or migration
    //       files hold the handle, 409 'conflicts' when another uid holds one of its Craft objects' handles, 409 'busy'
    //       while another write of it runs, 409 'unsafe_path' for a folder that is a link, writing nothing; the gate's
    //       refusal first
    public function create(mixed $body): array
    {
        $refusal = $this->gate(true);
        if ($refusal !== null) {
            return $refusal;
        }
        $body = is_array($body) ? $body : [];
        $engine = $body['engine'] ?? 'modules';
        try {
            $document = StructureDocument::read([
                'schema' => StructureDocument::SCHEMA,
                'handle' => $body['handle'] ?? null,
                'name' => $body['name'] ?? null,
                'engine' => $engine,
                'root' => ['id' => 'root', 'kind' => 'box', 'tag' => $engine === 'sections' ? 'section' : 'div', 'label' => 'Section', 'children' => []],
            ]);
        } catch (StructureException $e) {
            return ApiEnvelope::error(400, $e->code(), $e->getMessage(), $e->path());
        }
        $handle = $document['handle'];

        return $this->locked($handle, fn (): array => $this->createLocked($document));
    }

    // Pre:  $document is a blank canvas read by StructureDocument; the component's lock is held
    // Post: as create(), from the handle's checks on
    private function createLocked(array $document): array
    {
        $handle = $document['handle'];
        $dir = "{$this->componentsDir}/{$handle}";
        if ($this->site->has($handle) || file_exists($dir) || is_link($dir)) {
            return ApiEnvelope::error(409, self::E_HANDLE_TAKEN, "A component or a folder already holds the handle '{$handle}'.", 'handle');
        }
        // Writing its migration would remove them (MigrationWriter keeps one per package), so a used handle is refused.
        $left = MigrationWriter::files($this->migrationsDir, $handle);
        if ($left !== []) {
            return ApiEnvelope::error(409, self::E_HANDLE_TAKEN, "Migration files of '{$handle}' remain in the migrations folder (" . implode(', ', $left) . '): choose another handle, or deal with those files first.', 'handle');
        }
        $conflicts = $this->site->conflicts(PackageModel::complete($handle, ContentModelWriter::model($document)));
        if ($conflicts !== []) {
            return ['status' => 409, 'body' => ApiEnvelope::failure(array_map(static fn (string $message): array => ValidationOutcome::error('handle', self::E_CONFLICTS, $message), $conflicts))];
        }
        $files = StructurePackage::files($document, $this->registry);
        mkdir($dir, 0775, true);
        $unsafe = $this->unsafe($dir, $files);
        if ($unsafe !== null) {
            return ApiEnvelope::error(409, self::E_UNSAFE, $unsafe, 'component');
        }
        if ($this->overwrite($dir, $files)['failed'] !== null) {
            return ApiEnvelope::error(500, self::E_WRITE_FAILED, "The package of '{$handle}' could not be written whole: check the components folder, then try again.", 'component');
        }
        $plan = MigrationWriter::plan($this->migrationsDir, $handle, MigrationWriter::packageFiles($dir), ($this->now)(), MigrationWriter::COMPONENT);
        MigrationWriter::apply($this->migrationsDir, $plan);
        $errors = $this->site->installPresets($handle);
        $warnings = $errors === [] ? [] : [ValidationOutcome::warning('presets', self::E_PRESET, 'The default preset was not installed: ' . implode(' ', $errors))];

        return ['status' => 200, 'body' => ApiEnvelope::success([
            'handle' => $handle,
            'files' => array_keys($files),
            'migration' => $plan['source'] === null ? null : $plan['migration'],
            'preset' => StableUid::forComponentPreset($handle, 'default'),
            'apply' => true,
        ], $warnings)];
    }

    // Pre:  $body is the decoded request: {document, expectedHash}, the draft and the sha1 of the structure.json the
    //       editor read
    // Post: returns 200 {files (those whose bytes changed), migration (its file, or null when the content model is
    //       unchanged), presets (the stored presets saved), retired, apply (whether craft up is needed), removed (the
    //       package's earlier migration files the new one replaced)} once the draft is
    //       written over component $handle's package, in this order: the document and its hash checked, the content
    //       guard, the generated package validated in a scratch folder, the files overwritten in place, the stored
    //       presets kept valid (StructurePresets), the migration (MigrationWriter, which keeps one per package). Refusals,
    //       each writing nothing: 404 'not_found'; 409 'not_structure' for a package Structure mode did not make; 409
    //       'version_conflict' for a stale hash; 400 with the document's code, or 'structure.field' for a change of
    //       handle or engine; 409 'in_use' with data.places where a dropped field or list holds content; 400
    //       'invalid_package' with the validator's problems; 409 'not_structure' for a structure.json of another
    //       component; 409 'busy' while another write of it runs; 409 'unsafe_path' for a package folder or subfolder
    //       that is a link. A failed write answers 500 'write_failed' with every file written back as it was. The gate's
    //       refusal first.
    public function apply(string $handle, mixed $body): array
    {
        $refusal = $this->gate(true);
        if ($refusal !== null) {
            return $refusal;
        }
        $dir = "{$this->componentsDir}/{$handle}";
        if (preg_match(ManifestLoader::HANDLE, $handle) !== 1 || !is_dir($dir)) {
            return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "No component '{$handle}'.", 'component');
        }
        if (!is_file("{$dir}/structure.json")) {
            return ApiEnvelope::error(409, self::E_NOT_STRUCTURE, "'{$handle}' was not made in Structure mode: change it in code (components/wrap, eject or fork).", 'component');
        }
        $body = is_array($body) ? $body : [];
        $tooLarge = self::tooLarge($body);
        if ($tooLarge !== null) {
            return $tooLarge;
        }

        return $this->locked($handle, fn (): array => $this->applyLocked($handle, $dir, $body));
    }

    // Pre:  $body is a decoded request
    // Post: returns 413 'too_large' when its document is larger than MAX_BODY as JSON, else null
    private static function tooLarge(array $body): ?array
    {
        return strlen((string) json_encode($body['document'] ?? null)) > self::MAX_BODY
            ? ApiEnvelope::error(413, self::E_TOO_LARGE, 'The structure document is too large: a component holds 120 elements at most.', 'document')
            : null;
    }

    // Pre:  $dir is the package of $handle, made by Structure mode; $body the decoded request; the component's lock is
    //       held, from the hash check to the migration
    // Post: as apply(), from the hash check on
    private function applyLocked(string $handle, string $dir, array $body): array
    {
        $current = (string) file_get_contents("{$dir}/structure.json");
        if (($body['expectedHash'] ?? null) !== sha1($current)) {
            return ApiEnvelope::error(409, PresetVersion::E_CONFLICT, "The component's structure changed since the editor read it: reload the editor.", 'expectedHash');
        }
        try {
            $old = StructureDocument::read(json_decode($current, true, 512, JSON_THROW_ON_ERROR));
        } catch (StructureException | \JsonException | \TypeError) {
            return ApiEnvelope::error(409, self::E_NOT_STRUCTURE, "The structure.json of '{$handle}' does not read: restore it from version control.", 'component');
        }
        if ($old['handle'] !== $handle) {
            return ApiEnvelope::error(409, self::E_NOT_STRUCTURE, "The structure.json in '{$handle}' belongs to '{$old['handle']}': restore it from version control.", 'component');
        }
        try {
            $new = StructureDocument::read(is_array($body['document'] ?? null) ? $body['document'] : []);
        } catch (StructureException $e) {
            return ApiEnvelope::error(400, $e->code(), $e->getMessage(), $e->path());
        }
        foreach (['handle', 'engine'] as $key) {
            if ($new[$key] !== $old[$key]) {
                return ApiEnvelope::error(400, 'structure.field', "A component's {$key} cannot change.", $key);
            }
        }
        $diff = StructureDiff::between($old, $new);
        $new = StructureDocument::read(['retired' => $diff['retired']] + $new);
        // What the document lost since the file on disk, and what Craft's installed layouts would lose: a reverted
        // structure.json, or the Title tag field, shows only in the second.
        $places = $this->site->holders(array_column($diff['fields'], 'uid'), array_column($diff['lists'], 'uid'), array_column($diff['lists'], 'entryType'));
        foreach ($this->site->removedHolders(PackageModel::complete($handle, ContentModelWriter::model($new))) as $place) {
            if (!in_array($place['elementId'] ?? null, array_column($places, 'elementId'), true)) {
                $places[] = $place;
            }
        }
        if ($places !== []) {
            return ['status' => 409, 'body' => ApiEnvelope::failure([ValidationOutcome::error('document', PresetManager::E_IN_USE, 'Content is stored in what this change removes: hide it in a preset instead.')], [], ['places' => $places])];
        }
        $problems = $this->site->check($this->preview->folder($new));
        if ($problems !== []) {
            return ['status' => 400, 'body' => ApiEnvelope::failure(array_map(static fn (array $problem): array => ValidationOutcome::error((string) ($problem['path'] ?? ''), self::E_INVALID_PACKAGE, (string) ($problem['message'] ?? '')), $problems))];
        }
        $files = StructurePackage::files($new, $this->registry);
        $unsafe = $this->unsafe($dir, $files);
        if ($unsafe !== null) {
            return ApiEnvelope::error(409, self::E_UNSAFE, $unsafe, 'component');
        }
        ['failed' => $failed, 'changed' => $changed] = $this->overwrite($dir, $files);
        if ($failed !== null) {
            return ApiEnvelope::error(500, self::E_WRITE_FAILED, "The file {$failed} could not be written; every file was written back as it was.", $failed);
        }
        [$saved, $warnings] = $this->savePresets($handle, $old, $new);
        $plan = MigrationWriter::plan($this->migrationsDir, $handle, MigrationWriter::packageFiles($dir), ($this->now)(), MigrationWriter::COMPONENT);
        MigrationWriter::apply($this->migrationsDir, $plan);

        return ['status' => 200, 'body' => ApiEnvelope::success([
            'files' => $changed,
            'migration' => $plan['source'] === null ? null : $plan['migration'],
            'presets' => $saved,
            'retired' => $new['retired'],
            'apply' => $plan['source'] !== null,
            'removed' => $plan['remove'],
        ], $warnings)];
    }

    // Pre:  $dir is a package folder, unsafe() found nothing; $files its new files, relative path => bytes
    // Post: writes over each file whose bytes differ and returns {failed: null, changed: those paths}; on a failed or
    //       throwing write, writes every file it had changed back as it was, the failing one included, and returns
    //       {failed: that path, changed: []}. Nothing is removed: a package's files are a fixed set.
    private function overwrite(string $dir, array $files): array
    {
        $write = $this->write ?? static fn (string $path, string $bytes): bool => AtomicFile::write($path, $bytes);
        $previous = [];
        foreach ($files as $path => $bytes) {
            $previous[$path] = is_file("{$dir}/{$path}") ? (string) file_get_contents("{$dir}/{$path}") : null;
        }
        $changed = [];
        foreach ($files as $path => $bytes) {
            if ($previous[$path] === $bytes) {
                continue;
            }
            try {
                if (!is_dir(dirname("{$dir}/{$path}"))) {
                    mkdir(dirname("{$dir}/{$path}"), 0775, true);
                }
                $written = $write("{$dir}/{$path}", $bytes);
            } catch (\Throwable) {
                $written = false;
            }
            if (!$written) {
                foreach ([...$changed, $path] as $done) {
                    if ($previous[$done] !== null) {
                        AtomicFile::write("{$dir}/{$done}", $previous[$done]);
                    }
                }

                return ['failed' => $path, 'changed' => []];
            }
            $changed[] = $path;
        }

        return ['failed' => null, 'changed' => $changed];
    }

    // Pre:  $dir is a package folder under the components folder; $files the files to write into it
    // Post: returns why writing them would leave the real folders Structure mode writes in (the package folder, a
    //       subfolder of it or the migrations folder being a link, or the package resolving outside the components
    //       folder), or null when it would not
    private function unsafe(string $dir, array $files): ?string
    {
        $root = realpath($this->componentsDir);
        $real = realpath($dir);
        if ($root === false || $real === false || is_link($dir) || dirname($real) !== $root) {
            return "The folder of '" . basename($dir) . "' is a link or lies outside the components folder: Structure mode writes only into real package folders.";
        }
        foreach (array_unique(array_map(static fn (string $path): string => dirname($path), array_keys($files))) as $folder) {
            if ($folder !== '.' && is_link("{$dir}/{$folder}")) {
                return "The folder {$folder} of '" . basename($dir) . "' is a link: Structure mode writes only into real package folders.";
            }
        }

        return is_link($this->migrationsDir) ? 'The migrations folder is a link: Structure mode writes only into a real migrations folder.' : null;
    }

    // Pre:  $work is a write to component $handle's package or migration
    // Post: returns $work()'s answer, run while the component's lock is held (so two writes never interleave), the lock
    //       released after; 409 'busy' when another write holds it
    private function locked(string $handle, \Closure $work): array
    {
        $name = "fields-library:structure:{$handle}";
        if (!$this->site->lock($name)) {
            return ApiEnvelope::error(409, self::E_BUSY, "Another change to '{$handle}' is being written: try again in a moment.", 'component');
        }
        try {
            return $work();
        } finally {
            $this->site->unlock($name);
        }
    }

    // Pre:  the package of $handle holds $new's files; $old is the document it held before
    // Post: returns [the handles of the stored presets saved, a warning per preset that did not save]: each stored
    //       preset of the default variant upgraded by StructurePresets and saved when its settings change, the site's
    //       components read again first
    private function savePresets(string $handle, array $old, array $new): array
    {
        $loader = new ManifestLoader();
        $before = $loader->fromArray(ManifestWriter::manifest($old), $this->registry);
        $after = $loader->fromArray(ManifestWriter::manifest($new), $this->registry);
        $this->site->reload();
        $saved = [];
        $warnings = [];
        foreach ($this->site->presets($handle) as $preset) {
            if ($preset->variant !== 'default') {
                continue;
            }
            $settings = StructurePresets::upgrade($preset->settings, $before, $after);
            if ($settings === $preset->settings) {
                continue;
            }
            $errors = $this->site->savePreset($preset->with(['settings' => $settings]));
            if ($errors === []) {
                $saved[] = $preset->handle;
            } else {
                $warnings[] = ValidationOutcome::warning('presets', self::E_PRESET, "The preset {$preset->name} was not saved: " . implode(' ', $errors));
            }
        }

        return [$saved, $warnings];
    }

    // Pre:  none
    // Post: returns component $handle's applied structure document, or null when it is no structure package or its
    //       structure.json does not read
    private function applied(string $handle): ?array
    {
        $path = "{$this->componentsDir}/{$handle}/structure.json";
        if (preg_match(ManifestLoader::HANDLE, $handle) !== 1 || !is_file($path)) {
            return null;
        }
        try {
            return StructureDocument::read(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
        } catch (StructureException | \JsonException | \TypeError) {
            return null;
        }
    }

    // Pre:  $writes for an endpoint that writes files
    // Post: returns null when the request may proceed, else the refusal: 403 'forbidden' for someone who is not an
    //       admin, 403 'dev_only' outside devMode, 403 'elevated_session' for a write without an elevated session
    private function gate(bool $writes): ?array
    {
        if (!$this->site->isAdmin()) {
            return ApiEnvelope::error(403, PresetManager::E_FORBIDDEN, "Structure mode writes a component's files: an admin's action.");
        }
        if (!$this->site->devMode()) {
            return ApiEnvelope::error(403, self::E_DEV_ONLY, 'Structure mode works only in a development environment (devMode).');
        }
        if ($writes && !$this->site->elevated()) {
            return ApiEnvelope::error(403, self::E_ELEVATED, "Confirm your password to change a component's files.");
        }

        return null;
    }
}
