<?php

namespace celo4ever\fieldslibrary\templates;

use celo4ever\fieldslibrary\presets\BatchReport;
use celo4ever\fieldslibrary\presets\ConfigStore;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

/**
 * The page templates' write path (docs/specs/PAGE-TEMPLATES.md §4.1). Templates are few and small, so they are read
 * straight from Project Config, as the Brand is, with no cache table. Every write sets the one map at
 * Template::CONFIG_ROOT, from which Craft writes a file per template. A write refuses while admin changes are off,
 * and a stale expectedVersion is a version_conflict carrying the current template, as preset writes do.
 *
 * @internal
 */
final class TemplateManager
{
    public const READ_ONLY_REASON = 'Administrative changes are disabled on this environment (allowAdminChanges is false), so templates are read-only.';

    // Pre:  $canEdit() says whether admin changes are allowed; $presetByUid and $engineOf are TemplateValidator's;
    //       $uidFactory() returns a fresh uuid; $linkedPages(uid), when given, returns the titles of the pages that
    //       follow template uid (PAGE-TEMPLATES.md §4.6; none without it); $changeRefusal(old, new), when given, returns
    //       why the pages that follow a template cannot take its new version's slots (a draft, or content in a slot that
    //       goes), or null (B2; none without it)
    // Post: the manager is ready; nothing is read until a method is called
    public function __construct(
        private readonly ConfigStore $config,
        private readonly \Closure $canEdit,
        private readonly \Closure $presetByUid,
        private readonly \Closure $engineOf,
        private readonly \Closure $uidFactory,
        private readonly ?\Closure $linkedPages = null,
        private readonly ?\Closure $changeRefusal = null,
        private readonly ?\Closure $changeWarnings = null,
    ) {
    }

    // Pre:  none
    // Post: returns every stored template, by sortOrder, then name
    public function all(): array
    {
        $map = $this->config->get(Template::CONFIG_ROOT);
        $templates = [];
        foreach (is_array($map) ? $map : [] as $uid => $config) {
            if (is_array($config)) {
                $templates[] = Template::fromConfig((string) $uid, $config);
            }
        }
        usort($templates, static fn (Template $a, Template $b): int => [$a->sortOrder, $a->name] <=> [$b->sortOrder, $b->name]);

        return $templates;
    }

    // Pre:  none
    // Post: returns the stored template holding $uid, or null
    public function byUid(string $uid): ?Template
    {
        $config = $this->config->get(Template::CONFIG_ROOT)[$uid] ?? null;

        return is_array($config) ? Template::fromConfig($uid, $config) : null;
    }

    // Pre:  none
    // Post: returns TemplateValidator's outcome for $body against the stored presets and templates, writing nothing
    public function validate(mixed $body): ValidationOutcome
    {
        return (new TemplateValidator($this->presetByUid, $this->engineOf, $this->all(), $this->uidFactory))->validate($body);
    }

    // Pre:  none
    // Post: returns TemplateValidator's outcome for $body's Sections and blocks alone, its name and handle unchecked (a
    //       draft previewed before it is named, PAGE-TEMPLATES.md §4.2), writing nothing
    public function validateSections(mixed $body): ValidationOutcome
    {
        return (new TemplateValidator($this->presetByUid, $this->engineOf, [], $this->uidFactory))->validate($body, false);
    }

    // Pre:  none
    // Post: creates or updates the template $body describes and returns it as stored. Its uid is the body's (a new
    //       one when it gives none); its sortOrder the body's, else the stored one's, else after the last. Fails,
    //       writing nothing: 'read_only'; 'version_conflict' with the current template when the body's
    //       expectedVersion is not the stored version; the validator's errors; 'in_use' at 'sections' when the body changes
    //       the slots the pages that follow the template fill (TemplateDiff) and they cannot take them ($changeRefusal: a
    //       draft, or content in a slot that goes). Stored, a new version's slots reach those pages through the Project
    //       Config handler (services\PageLinks::onTemplatesChanged()); presets alone always may change
    public function save(mixed $body): Outcome
    {
        if (!($this->canEdit)()) {
            return self::readOnly();
        }
        $uid = is_array($body) && is_string($body['uid'] ?? null) && $body['uid'] !== '' ? $body['uid'] : null;
        $existing = $uid === null ? null : $this->byUid($uid);
        $expected = is_array($body) ? ($body[PresetVersion::FIELD] ?? null) : null;
        if ($existing !== null && is_string($expected) && $expected !== '' && $expected !== $existing->version()) {
            return self::conflict($existing);
        }
        $outcome = $this->validate($body);
        if (!$outcome->ok()) {
            return Outcome::failure($outcome->errors(), $outcome->warnings());
        }
        $normalized = (array) $outcome->normalized();
        $uid ??= ($this->uidFactory)();
        $template = new Template($uid, $normalized['handle'], $normalized['name'], $normalized['sortOrder'] ?? $existing->sortOrder ?? ($this->maxSortOrder() + 1), $normalized['sections']);
        $refusal = $existing !== null && $this->changeRefusal !== null && TemplateDiff::of($existing, $template)['changes'] ? ($this->changeRefusal)($existing, $template) : null;
        if (is_string($refusal)) {
            return Outcome::failure([ValidationOutcome::error('sections', PresetManager::E_IN_USE, $refusal)]);
        }

        // One template's own path, so its Project Config handler sees the change (services\PageLinks::HANDLER_PATH).
        $warnings = $existing !== null && $this->changeWarnings !== null && TemplateDiff::of($existing, $template)['changes'] ? ($this->changeWarnings)($existing, $template) : [];
        $this->config->set($template->path(), $template->toConfig(), ($existing === null ? 'Create' : 'Save') . " the “{$template->name}” page template");

        return Outcome::success($this->byUid($uid), [...$outcome->warnings(), ...$warnings]);
    }

    // Pre:  none
    // Post: removes the template $uid names and returns it. Fails, writing nothing: 'read_only'; 'not_found' at 'uid';
    //       'version_conflict' with the current template when $expectedVersion is given and not its version; 'in_use' at
    //       'uid', naming them, while pages follow it. The map itself goes with its last template, so Project Config keeps
    //       no empty file
    public function delete(string $uid, ?string $expectedVersion = null): Outcome
    {
        if (!($this->canEdit)()) {
            return self::readOnly();
        }
        $template = $this->byUid($uid);
        if ($template === null) {
            return Outcome::failure([ValidationOutcome::error('uid', PresetManager::E_NOT_FOUND, "There is no template {$uid}.")]);
        }
        if ($expectedVersion !== null && $expectedVersion !== '' && $expectedVersion !== $template->version()) {
            return self::conflict($template);
        }
        $pages = $this->linked($uid);
        if ($pages !== []) {
            return Outcome::failure([ValidationOutcome::error('uid', PresetManager::E_IN_USE, sprintf('Pages follow this template (%s): detach them before deleting it.', implode(', ', $pages)))]);
        }
        $this->config->remove($template->path(), "Delete the “{$template->name}” page template");
        if ($this->config->get(Template::CONFIG_ROOT) === []) {
            $this->config->remove(Template::CONFIG_ROOT, 'Delete the empty page template map');
        }

        return Outcome::success($template);
    }

    // Pre:  $presetExport(uids) returns presets\PresetExport::of() over the stored presets those uids name, stamped by
    //       the caller
    // Post: returns TemplateExport::of() over the template $uid names, else every template, with the presets they use,
    //       each uid once in the order the templates name them; null when $uid names no template
    public function export(?string $uid, \Closure $presetExport): ?array
    {
        $templates = $uid === null ? $this->all() : array_filter([$this->byUid($uid)]);
        if ($uid !== null && $templates === []) {
            return null;
        }
        $uids = [];
        foreach ($templates as $template) {
            foreach ($template->presetUids() as $reference) {
                $uids[strtolower($reference['uid'])] ??= $reference['uid'];
            }
        }

        return TemplateExport::of($templates, $presetExport(array_values($uids)));
    }

    // Pre:  $importPresets(file, dryRun) imports a preset file as presets\PresetManager::import() does and returns its
    //       report
    // Post: returns the 'import' report of a TemplateExport file: its templates are validated first, against the file's
    //       presets and the stored ones, and one that does not validate is 'invalid' and nothing is imported; then the
    //       file's presets are imported ($importPresets, its items and errors in the report; not called for a file with
    //       none, whose templates use the site's own), and the templates only when they all imported; then each
    //       template is created or updated with its uid ('create' or 'update', its
    //       errors on 'error'). Nothing is written with $dryRun, while read-only (a batch error) or for a file of
    //       another schema (a batch error 'invalid_type')
    public function import(mixed $file, \Closure $importPresets, bool $dryRun = false): BatchReport
    {
        $report = new BatchReport('import', $dryRun);
        if (!is_array($file) || ($file['schema'] ?? null) !== TemplateExport::SCHEMA || !is_array($file['templates'] ?? null) || !array_is_list($file['templates'])) {
            $report->addError(ValidationOutcome::error('schema', PresetManager::E_INVALID_TYPE, 'This is no template file (' . TemplateExport::SCHEMA . ') with a list of templates.'));

            return $report;
        }
        if (!$dryRun && !($this->canEdit)()) {
            $report->addError(ValidationOutcome::error('', PresetManager::E_READ_ONLY, self::READ_ONLY_REASON));

            return $report;
        }

        $incoming = [];
        foreach (is_array($file['presets'] ?? null) ? $file['presets'] : [] as $entry) {
            if (is_array($entry) && is_string($entry['uid'] ?? null) && is_string($entry['component'] ?? null)) {
                $incoming[strtolower($entry['uid'])] = Preset::fromConfig($entry['component'], $entry['uid'], $entry);
            }
        }
        $lookup = fn (string $uid): ?Preset => $incoming[strtolower($uid)] ?? ($this->presetByUid)($uid);
        $validator = new TemplateValidator($lookup, $this->engineOf, $this->all(), $this->uidFactory);
        $items = [];
        $valid = true;
        foreach ($file['templates'] as $n => $body) {
            $uid = is_array($body) && is_string($body['uid'] ?? null) ? $body['uid'] : null;
            $errors = $validator->validate($body)->errors();
            $valid = $valid && $errors === [];
            $items[] = array_filter([
                'action' => $errors !== [] ? 'invalid' : ($uid !== null && $this->byUid($uid) !== null ? 'update' : 'create'),
                'component' => 'template',
                'handle' => is_array($body) ? (string) ($body['handle'] ?? '') : '',
                'uid' => $uid,
                'path' => "templates[{$n}]",
                'errors' => $errors,
            ], static fn (mixed $value): bool => $value !== null && $value !== []);
        }
        if (!$valid) {
            array_map($report->add(...), $items);

            return $report;
        }

        $presets = ($file['presets'] ?? []) === [] ? new BatchReport('import', $dryRun) : $importPresets($file, $dryRun);
        array_map($report->addError(...), $presets->errors());
        array_map($report->add(...), $presets->items());
        if (!$presets->ok() || $dryRun) {
            if ($presets->ok()) {
                array_map($report->add(...), $items);
            }

            return $report;
        }
        foreach ($file['templates'] as $n => $body) {
            $saved = $this->save($body);
            $item = $items[$n];
            if ($saved->ok) {
                $item['uid'] = $saved->data->uid;
            } else {
                $item['action'] = 'error';
                $item['errors'] = $saved->errors;
            }
            $report->add($item);
        }

        return $report;
    }

    // Pre:  none
    // Post: returns the highest stored sortOrder, 0 when there is no template
    private function maxSortOrder(): int
    {
        return array_reduce($this->all(), static fn (int $max, Template $t): int => max($max, $t->sortOrder), 0);
    }

    // Pre:  none
    // Post: returns the read-only failure
    private static function readOnly(): Outcome
    {
        return Outcome::failure([ValidationOutcome::error('', PresetManager::E_READ_ONLY, self::READ_ONLY_REASON)]);
    }

    // Pre:  none
    // Post: returns the version conflict, the current template as data
    private static function conflict(Template $current): Outcome
    {
        return Outcome::failure([ValidationOutcome::error(PresetVersion::FIELD, PresetVersion::E_CONFLICT, "The template “{$current->name}” was changed elsewhere since it was read.")], [], $current);
    }

    // Pre:  none
    // Post: returns the titles of the pages that follow template $uid ($linkedPages), none without it
    private function linked(string $uid): array
    {
        return $this->linkedPages === null ? [] : ($this->linkedPages)($uid);
    }
}
