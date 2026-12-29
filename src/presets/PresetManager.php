<?php

namespace celo4ever\fieldslibrary\presets;

use craft\helpers\StringHelper;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\services\Usage;

/**
 * The preset logic behind services\Presets, free of Craft globals so it runs against fakes
 * (docs/specs/P2-CONTRACTS.md §3). Writes go validate → ConfigStore::set(), the validator's output being the
 * canonical form, and the Project Config handlers (applyConfig()/removeConfig()) are the only callers of the
 * repository's write methods. What is read back (the handlers' payloads, the repository's rows) is brought
 * into the same form by SettingsCanonicalizer, which never throws.
 * Write methods refuse with code 'read_only' while canEdit() is false.
 *
 * The in-use guards live here, so every caller (the API, the console, the importer's package removal)
 * gets the same answer: a delete is refused while the preset is in use, and a write that takes the default
 * away from its component is refused while content or presets rely on that default (docs/specs/P4-CONTRACTS.md
 * §0.1.4 and the API5 notes). Who uses a preset comes from the UsageSource port; a refusal is an 'in_use'
 * failure that carries the usage, for each caller to render.
 *
 * @internal
 */
final class PresetManager
{
    public const NAME_MAX = 255;

    // The install action of a shipped preset that waits for its Brand (install()'s $inactive).
    public const BRAND_INACTIVE = 'inactive';

    // Error codes, snake_case like the manifest engine's, so one API response never mixes styles.
    public const E_READ_ONLY = 'read_only';
    public const E_REQUIRED = 'required';
    public const E_INVALID = 'invalid_value';
    public const E_INVALID_TYPE = 'invalid_type';
    public const E_UNIQUE = 'handle_taken';
    public const E_UNKNOWN_COMPONENT = 'unknown_component';
    public const E_UNKNOWN_VARIANT = 'unknown_variant';
    public const E_NOT_FOUND = 'not_found';
    public const E_IMMUTABLE = 'immutable';
    public const E_DUPLICATE = 'duplicate';
    public const E_FORBIDDEN = 'forbidden';
    public const E_IN_USE = 'in_use';
    public const E_LAYER_DEFAULT = 'layer_default';

    // A preset file from a newer plugin schema than the site's, whose settings this version may not know.
    public const E_NEWER_SCHEMA = 'newer_schema';

    // Warning codes. Warnings share the error shape {path, code, message} and never block a write.
    public const W_REF_WRONG_COMPONENT = 'ref_wrong_component';
    public const W_DANGLING_REF = 'dangling_ref';
    public const W_DEFAULT_REPLACED = 'default_replaced';
    public const W_DEFAULT_EXISTS = 'default_exists';
    public const W_SETTINGS_VERSION = 'settings_version_restamped';
    public const W_COMPONENT_UNAVAILABLE = 'component_unavailable';
    public const W_HOVER_MODEL_UPGRADED = 'hover_model_upgraded';
    public const W_VISIBILITY_UPGRADED = 'visibility_upgraded';
    public const W_BORDER_SIDES_UPGRADED = 'border_sides_upgraded';
    public const W_TEMPLATE_VALUES_UPGRADED = 'template_values_upgraded';

    public const W_STYLE_ICON_UPGRADED = 'style_icon_upgraded';

    public const W_STROKE_UPGRADED = 'stroke_upgraded';

    public const W_INNER_CONTAINER_UPGRADED = 'inner_container_upgraded';

    // An entry of a payload that keeps edits (a figma/styles file) whose stored preset the site changed since its import.
    public const W_EDITED_KEPT = 'edited_kept';

    public const W_CAROUSEL_CONTROLS_UPGRADED = 'carousel_controls_upgraded';

    public const W_NODES_REMOVED = 'nodes_removed';

    public const W_VARIANT_FOLDED = 'variant_folded';

    public const W_BRAND_TOKENS_UPGRADED = 'brand_tokens_upgraded';

    public const W_SUBTITLE_REMOVED = 'subtitle_removed';

    public const W_NODES_ADDED = 'nodes_added';

    public const W_HEADING_CHIP_UPGRADED = 'heading_chip_upgraded';

    public const W_CONTACT_LINES_ADDED = 'contact_lines_added';

    public const W_MARQUEE_CONTROL_ADDED = 'marquee_control_added';

    public const W_TEMPLATE_LOOKS_ADDED = 'template_looks_added';

    public const W_RUNNING_TEXT_ADDED = 'running_text_added';

    public const W_CHOICES_RETIRED = 'choices_retired';

    public const W_FREE_TOKENS_LIFTED = 'free_tokens_lifted';

    public const W_BUNDLES_EXPANDED = 'bundles_expanded';

    public const W_DIVIDERS_ADDED = 'dividers_added';

    public const W_ANIMATION_SLOTS_ADDED = 'animation_slots_added';

    public const W_MARQUEE_LOOPS_UPGRADED = 'marquee_loops_upgraded';

    public const W_CARD_LINK_ADDED = 'card_link_added';

    // The import warning of each SettingsUpgrades upgrade: [path, code, message].
    private const UPGRADE_WARNINGS = [
        SettingsUpgrades::HOVER_MODEL => ['settings.nodes', self::W_HOVER_MODEL_UPGRADED, 'Exported before plugin schema 2.2.0: its hover animations became the hover values of their properties and a transition.'],
        SettingsUpgrades::VISIBILITY => ['settings.toggles', self::W_VISIBILITY_UPGRADED, 'Exported before P8: its show/hide toggles became the visibility of their nodes.'],
        SettingsUpgrades::BORDER_SIDES => ['settings.nodes', self::W_BORDER_SIDES_UPGRADED, 'Exported before plugin schema 2.5.0: its one-side borders became the width of that side.'],
        SettingsUpgrades::TEMPLATE_VALUES => ['settings.nodes', self::W_TEMPLATE_VALUES_UPGRADED, 'Exported before plugin schema 2.6.0: the footer newsletter and the featured entries link row were dropped, and the values their templates drew became node values, so it looks the same.'],
        SettingsUpgrades::STYLE_ICON => ['settings.options', self::W_STYLE_ICON_UPGRADED, 'Exported before plugin schema 2.8.0: its icon options became its Icon element (hidden when it had no icon, first in the row when it was on the left), and its icon spacing the gap of its button or link.'],
        SettingsUpgrades::STROKE => ['settings.nodes', self::W_STROKE_UPGRADED, 'Exported before plugin schema 2.9.0: the strokes drawn in its shadows became their own Stroke, which paints the same.'],
        SettingsUpgrades::INNER_CONTAINER => ['settings.nodes', self::W_INNER_CONTAINER_UPGRADED, 'Exported before plugin schema 2.11.0: the padding, width, layout and height of its outer element moved to its Container, so its background spans the screen and its content draws as before.'],
        SettingsUpgrades::CAROUSEL_CONTROLS => ['settings.toggles', self::W_CAROUSEL_CONTROLS_UPGRADED, 'Exported before plugin schema 2.12.0: its rotation control, arrows and dots became elements it styles, drawn as before, and its Page dots and Prev/Next toggles their visibility.'],
        SettingsUpgrades::REMOVED_NODES => ['settings.nodes', self::W_NODES_REMOVED, 'Exported before plugin schema 2.14.0: the settings of the elements its variant no longer has (the Entries pagination, the form of a footer without form) were dropped.'],
        SettingsUpgrades::CONTENT_SUBTITLE => ['settings.nodes', self::W_SUBTITLE_REMOVED, 'Exported before plugin schema 2.4.0: the settings of Content\'s subtitle were dropped, as that version dropped them.'],
        SettingsUpgrades::ADDED_NODES => ['settings.nodes', self::W_NODES_ADDED, 'Exported before plugin schema 2.14.0: the elements its variant gained since (the image panel and contact of a footer without form) are hidden, so it looks as it did.'],
        SettingsUpgrades::HEADING_CHIP => ['settings.nodes', self::W_HEADING_CHIP_UPGRADED, 'Exported before plugin schema 2.17.0: its heading took the look of the chip, its icon and the subtitle the library\'s headings show since.'],
        SettingsUpgrades::CONTACT_LINES => ['settings.nodes', self::W_CONTACT_LINES_ADDED, 'Exported before plugin schema 2.17.0: its contact took the look of the email and address lines a footer without form shows since.'],
        SettingsUpgrades::MARQUEE_CONTROL => ['settings.nodes', self::W_MARQUEE_CONTROL_ADDED, 'Exported before plugin schema 2.18.0: its moving strip took the look of its pause control.'],
        SettingsUpgrades::RETIRED_CHOICES => ['settings.toggles', self::W_CHOICES_RETIRED, 'Exported before plugin schema 2.19.0: the toggles and options that only chose a look (the nav\'s Sticky nav, Hide on scroll down, Background on scroll and Open animation) are its values now.'],
        SettingsUpgrades::BUNDLES => ['settings.nodes', self::W_BUNDLES_EXPANDED, 'Exported before plugin schema 2.19.0: its buttons\' variant and size and its named gradients are the colours, borders, paddings and gradients they drew.'],
        SettingsUpgrades::FREE_TOKENS => ['settings.nodes', self::W_FREE_TOKENS_LIFTED, 'Exported before plugin schema 2.19.0: the classes its elements held in their Advanced box that a control now gives are those controls\' values.'],
        SettingsUpgrades::TEMPLATE_LOOKS => ['settings.nodes', self::W_TEMPLATE_LOOKS_ADDED, 'Exported before plugin schema 2.19.0: the looks its component drew itself are its values now, on nodes of their own.'],
        SettingsUpgrades::RUNNING_TEXT => ['settings.nodes', self::W_RUNNING_TEXT_ADDED, 'Exported before plugin schema 2.20.0: its texts that took their type or ink from the site\'s body take the Brand\'s running-text style and an ink of their own, so they look the same.'],
        SettingsUpgrades::DIVIDERS => ['settings.nodes', self::W_DIVIDERS_ADDED, 'Exported before plugin schema 2.21.0: its top and bottom dividers were added hidden with their starting values, so it looks as it did.'],
        SettingsUpgrades::ANIMATION_SLOTS => ['settings.nodes', self::W_ANIMATION_SLOTS_ADDED, 'Exported before plugin schema 2.24.0: its image animation slots and pause controls were added and their boxes placed, so an animation draws in them as in a new preset.'],
        SettingsUpgrades::MARQUEE_LOOPS => ['settings.nodes', self::W_MARQUEE_LOOPS_UPGRADED, 'Exported before plugin schema 2.25.0: its retired marquee animations became marquee-x or marquee-y loops with their duration and direction.'],
        SettingsUpgrades::CARD_LINK => ['settings.nodes', self::W_CARD_LINK_ADDED, 'Exported before plugin schema 2.28.0: its card links were added hidden with their starting look and their cards placed, so it looks as it did.'],
        SettingsUpgrades::BRAND_TOKENS => ['settings.nodes', self::W_BRAND_TOKENS_UPGRADED, 'Exported before plugin schema 2.16.0: its Figma colours and text styles now name the Brand\'s tokens, and a text keeps only the sizes, line heights and letter spacings its text style does not give, so it looks the same.'],
    ];

    public const READ_ONLY_REASON = 'Administrative changes are disabled on this environment (allowAdminChanges is false), so presets are read-only.';

    private ?SettingsCanonicalizer $canonicalizer = null;

    // Pre:  $canEdit returns whether admin changes are allowed; $usage answers who uses a preset;
    //       $uidFactory returns a fresh UUID matching StringHelper::UUID_PATTERN (defaults to
    //       StringHelper::UUID()); $removed(uid), when given, runs after the row of a removed preset is
    //       deleted, for the environment-local state kept beside it (services\Presets drops its review); $brand, when
    //       given, returns the Brand model imports are read under, so an older payload's Brand tokens are upgraded
    //       (SettingsUpgrades); $schemaVersion, when given, is the site's plugin schema, so a preset file from a newer
    //       one is refused
    // Post: the manager is ready; nothing is read until a method is called
    public function __construct(
        private readonly ComponentCatalog $catalog,
        private readonly PresetRepository $repository,
        private readonly ConfigStore $config,
        private readonly \Closure $canEdit,
        private readonly UsageSource $usage,
        private readonly ?\Closure $uidFactory = null,
        private readonly ?\Closure $removed = null,
        private readonly ?\Closure $brand = null,
        private readonly ?string $schemaVersion = null,
    ) {
    }

    // Pre:  none
    // Post: returns whether preset writes are allowed (allowAdminChanges)
    public function canEdit(): bool
    {
        return (bool) ($this->canEdit)();
    }

    // Pre:  none
    // Post: returns the catalog this manager validates against
    public function catalog(): ComponentCatalog
    {
        return $this->catalog;
    }

    // ---------------------------------------------------------------------------------------------
    // Reads
    // ---------------------------------------------------------------------------------------------

    // Pre:  none
    // Post: returns the stored presets of $component (all when null), settings in canonical order
    public function all(?string $component = null): array
    {
        return array_map($this->present(...), $this->repository->findAll($component));
    }

    // Pre:  none
    // Post: returns the stored preset with $uid (settings in canonical order), or null
    public function byUid(string $uid): ?Preset
    {
        $preset = $this->repository->findByUid($uid);

        return $preset === null ? null : $this->present($preset);
    }

    // Pre:  none
    // Post: returns the stored preset of $component with $handle (settings in canonical order), or null
    public function byHandle(string $component, string $handle): ?Preset
    {
        $preset = $this->repository->findByHandle($component, $handle);

        return $preset === null ? null : $this->present($preset);
    }

    // Pre:  none
    // Post: returns the default preset of $component (§6.3; settings in canonical order), the first by
    //       sortOrder should Project Config hold several, or null when it has none
    public function defaultFor(string $component): ?Preset
    {
        $defaults = $this->repository->findDefaults($component);

        return $defaults === [] ? null : $this->present($defaults[0]);
    }

    // Pre:  $preset is a stored preset
    // Post: returns its usage {content, presets} (UsageSource::of()), the users a delete is refused on
    public function usage(Preset $preset): array
    {
        return $this->usage->of($preset);
    }

    // ---------------------------------------------------------------------------------------------
    // Validation
    // ---------------------------------------------------------------------------------------------

    // Pre:  none
    // Post: returns the validation outcome of $settings for $component/$variant: an error at 'component'
    //       or 'variant' when unknown, the catalog's errors (paths relative to settings) when invalid,
    //       else the canonical settings as normalized() with the reference warnings (RefChecker, resolved
    //       against the stored presets; paths relative to settings, like the errors)
    public function validateSettings(string $component, string $variant, array $settings): ValidationOutcome
    {
        $outcome = $this->checkSettings($component, $variant, $settings);
        $view = $this->catalog->component($component);
        if (!$outcome->ok() || $view === null) {
            return $outcome;
        }
        $normalized = $outcome->normalized();
        $refWarnings = $this->refWarnings($normalized, $view, $variant, '', []);

        return ValidationOutcome::valid($normalized, [...$outcome->warnings(), ...$refWarnings]);
    }

    // Pre:  $batch maps lowercase uid => ['component' => string, 'handle' => string] for presets the same
    //       batch (import or install) stores alongside this one; [] for a single write
    // Post: returns success with the preset as it would be stored — uid generated when empty, sortOrder
    //       resolved, settingsVersion stamped from the manifest, settings canonical — or failure with every
    //       meta error (uid, component, variant, handle, name, source, and 'layer_default' at isDefault for a default
    //       of a layer variant) and the settings errors under
    //       'settings.'; whenever the settings validate, either result carries the reference warnings
    //       under 'settings.' (refs resolved against $batch, then the stored presets); nothing is written
    public function prepare(Preset $preset, array $batch = []): WriteResult
    {
        $errors = [];
        $uid = $preset->uid !== '' ? $preset->uid : $this->newUid();
        if (preg_match('/^' . StringHelper::UUID_PATTERN . '$/D', $uid) !== 1) {
            $errors[] = ValidationOutcome::error('uid', self::E_INVALID, "'{$uid}' is not a version-4 UUID.");
        }

        $view = $this->catalog->component($preset->component);
        if ($view === null) {
            $errors[] = ValidationOutcome::error('component', self::E_UNKNOWN_COMPONENT, "Unknown component '{$preset->component}'.");
        }

        $handle = $preset->handle;
        array_push($errors, ...PresetHandle::errors($handle));

        $name = trim($preset->name);
        if ($name === '') {
            $errors[] = ValidationOutcome::error('name', self::E_REQUIRED, 'A name is required.');
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors[] = ValidationOutcome::error('name', self::E_INVALID, 'The name must be at most ' . self::NAME_MAX . ' characters.');
        }

        if (!in_array($preset->source, Preset::SOURCES, true)) {
            $errors[] = ValidationOutcome::error('source', self::E_INVALID, "Unknown source '{$preset->source}'.");
        }

        $existing = $this->repository->findByUid($uid);
        if ($existing !== null && $existing->component !== $preset->component) {
            $errors[] = ValidationOutcome::error('component', self::E_IMMUTABLE, "Preset {$uid} belongs to '{$existing->component}'; a preset cannot move to another component.");
        }
        if ($handle !== '') {
            $holder = $this->repository->findByHandle($preset->component, $handle);
            if ($holder !== null && $holder->uid !== $uid) {
                $errors[] = ValidationOutcome::error('handle', self::E_UNIQUE, "The handle '{$handle}' is already used by another '{$preset->component}' preset.");
            }
        }

        $settings = $preset->settings;
        $warnings = [];
        if ($view !== null) {
            if (!$view->hasVariant($preset->variant)) {
                $errors[] = ValidationOutcome::error('variant', self::E_UNKNOWN_VARIANT, "Component '{$preset->component}' has no variant '{$preset->variant}'.");
            } else {
                // A layer default would turn every block without a preset into one (a hidden popup).
                if ($preset->isDefault && $view->isLayer($preset->variant)) {
                    $errors[] = ValidationOutcome::error('isDefault', self::E_LAYER_DEFAULT, "A preset of the '{$preset->variant}' variant is drawn above the page, so it cannot be the component's default.");
                }
                $outcome = $this->catalog->validate($preset->component, $preset->variant, $preset->settings)->withPathPrefix('settings');
                $warnings = $outcome->warnings();
                if ($outcome->ok()) {
                    $settings = $outcome->normalized();
                    array_push($warnings, ...$this->refWarnings($settings, $view, $preset->variant, 'settings', $batch));
                } else {
                    array_push($errors, ...$outcome->errors());
                }
            }
        }

        if ($errors !== [] || $view === null) {
            return WriteResult::failure($errors, $warnings);
        }

        $sortOrder = $preset->sortOrder ?? $existing->sortOrder ?? ($this->repository->maxSortOrder($preset->component) + 1);

        return WriteResult::success($preset->with([
            'uid' => $uid,
            'name' => $name,
            'settings' => $settings,
            'settingsVersion' => $view->settingsVersion,
            'sortOrder' => $sortOrder,
        ]), $warnings);
    }

    // ---------------------------------------------------------------------------------------------
    // Writes
    // ---------------------------------------------------------------------------------------------

    // Pre:  $batch is as for prepare(): the other presets the same import/install stores, [] otherwise
    // Post: on success the preset's Project Config entry holds prepare()'s result and its handler has
    //       written the DB row; when it is saved as the default, every other default of its component
    //       had its Project Config entry rewritten with isDefault false first (a 'default_replaced'
    //       warning names each), so the component keeps at most one default (§6.3); returns the stored
    //       preset with prepare()'s warnings; returns failure without writing when read-only or invalid,
    //       or 'in_use' at 'isDefault' (Usage::defaultInUseMessage(), with the usage) when it stores the
    //       component's default with isDefault false while content or presets rely on that default
    //       (lostDefaultUsage()). Making another preset the default is a save of that preset, so it is never
    //       refused: the users follow the new default; a preset of a layer variant (a popup) is never one
    //       (prepare()'s 'layer_default')
    public function save(Preset $preset, ?string $message = null, array $batch = []): WriteResult
    {
        return $this->write($preset, $message, $batch, true);
    }

    // Pre:  $guardDefault is false only for a write whose default change was already checked over its whole
    //       batch (import(), through defaultRefusals())
    // Post: save()'s result; the 'in_use' refusal only when $guardDefault
    private function write(Preset $preset, ?string $message, array $batch, bool $guardDefault): WriteResult
    {
        if (!$this->canEdit()) {
            return self::readOnlyResult();
        }

        $prepared = $this->prepare($preset, $batch);
        $stored = $prepared->preset;
        if ($stored === null) {
            return $prepared;
        }

        $default =$guardDefault && !$stored->isDefault ? $this->defaultFor($stored->component) : null;
        if ($default !== null && $default->uid === $stored->uid) {
            $usage = $this->lostDefaultUsage($stored, $this->storedAfter([$stored]));
            if ($usage !== null) {
                return WriteResult::inUse(ValidationOutcome::error('isDefault', self::E_IN_USE, Usage::defaultInUseMessage($default, $usage)), $usage);
            }
        }

        $path = $stored->path();
        $payload = $stored->toConfig();
        $message ??= "Save the “{$stored->name}” {$stored->component} preset";
        $warnings = $prepared->warnings;
        if ($stored->isDefault) {
            array_push($warnings, ...$this->clearOtherDefaults($stored));
        }

        if (!$this->config->set($path, $payload, $message) && $this->repository->findByUid($stored->uid) === null) {
            $this->config->set($path, $payload, $message, true);
        }

        return WriteResult::success($this->byUid($stored->uid) ?? $stored, $warnings);
    }

    // Pre:  none
    // Post: returns the failure delete($uid) returns, without writing anything: 'read_only'; 'not_found' at
    //       'uid'; or 'in_use' at 'uid' (Usage::inUseMessage(), with the usage) while Usage::blocking() holds
    //       for its usage (UsageSource::of()): content other than revisions selects it, or relies on it as
    //       its component's default, or another preset references it or falls back to it as the default
    //       style. Returns null when delete($uid) goes ahead
    public function deleteRefusal(string $uid): ?WriteResult
    {
        if (!$this->canEdit()) {
            return self::readOnlyResult();
        }

        $preset = $this->repository->findByUid($uid);
        if ($preset === null) {
            return self::notFound($uid);
        }

        $usage = $this->usage->of($preset);
        if (Usage::blocking($usage)) {
            return WriteResult::inUse(ValidationOutcome::error('uid', self::E_IN_USE, Usage::inUseMessage($preset, $usage)), $usage);
        }

        return null;
    }

    // Pre:  none
    // Post: returns why the component $component cannot be removed as a whole, writing nothing: 'read_only'; or
    //       'in_use' at 'component' (Usage::componentInUseMessage(), with the usage) while content other than
    //       revisions holds one of its PresetFields (UsageSource::ofComponent()), whatever the field holds, since its
    //       entry types and global sets go with it. Returns null when nothing in the content holds it; its presets
    //       are then checked one by one (deleteRefusal())
    public function componentRefusal(string $component): ?WriteResult
    {
        if (!$this->canEdit()) {
            return self::readOnlyResult();
        }

        $usage = ['content' => $this->usage->ofComponent($component), 'presets' => []];
        if (Usage::blocking($usage)) {
            return WriteResult::inUse(ValidationOutcome::error('component', self::E_IN_USE, Usage::componentInUseMessage($component, $usage['content'])), $usage);
        }

        return null;
    }

    // Pre:  none
    // Post: deleteRefusal()'s failure, writing nothing; else the preset's Project Config entry is removed
    //       and its handler has deleted the DB row (a row with no config entry is removed through the same
    //       handler code), and the removed preset is returned
    public function delete(string $uid): WriteResult
    {
        $refusal = $this->deleteRefusal($uid);
        if ($refusal !== null) {
            return $refusal;
        }

        $preset = $this->repository->findByUid($uid);
        if ($preset === null) {
            return self::notFound($uid);
        }
        if ($this->config->get($preset->path()) !== null) {
            $this->config->remove($preset->path(), "Delete the “{$preset->name}” {$preset->component} preset");
            // Project Config keeps a component's map once its last preset is gone, and writes it out as a
            // stray componentPresets.yaml.
            $component = Preset::CONFIG_ROOT . '.' . $preset->component;
            if ($this->config->get($component) === []) {
                $this->config->remove($component, "Delete the empty {$preset->component} preset map");
            }
        } else {
            $this->removeConfig($uid);
        }

        return WriteResult::success($preset);
    }

    // Pre:  none
    // Post: saves a copy of preset $uid with a new uid, source 'user', no shippedHash, appended
    //       sortOrder, handle $handle (default: the first free '<handle>-copy[-n]') and name $name (default:
    //       '<name> (copy)'); returns save()'s result, or failure 'not_found'/'read_only'
    public function duplicate(string $uid, ?string $handle = null, ?string $name = null): WriteResult
    {
        if (!$this->canEdit()) {
            return self::readOnlyResult();
        }

        $original = $this->repository->findByUid($uid);
        if ($original === null) {
            return WriteResult::failure([ValidationOutcome::error('uid', self::E_NOT_FOUND, "No preset with uid {$uid}.")]);
        }

        $copy = new Preset(
            '',
            $original->component,
            $original->variant,
            $handle ?? PresetHandle::free($original->handle . '-copy', fn (string $candidate): bool => $this->repository->findByHandle($original->component, $candidate) !== null),
            $name ?? $original->name . ' (copy)',
            $original->settingsVersion,
            $original->settings,
            null,
            Preset::SOURCE_USER,
        );

        return $this->save($copy, "Duplicate the “{$original->name}” {$original->component} preset");
    }

    // Pre:  $payload is a decoded import payload (see PresetPayload)
    // Post: returns the report. Every entry is validated first; an entry matching an existing preset by uid,
    //       or by component + handle when it has no uid, is an 'update' (keeping that preset's uid, source
    //       and shippedHash), any other entry a 'create' with source 'import'. Items carry their warnings;
    //       a ref to another entry of the payload resolves to that entry, so it is never dangling. Nothing
    //       is written when $dryRun, when any entry is invalid, or when read-only (a batch error
    //       'read_only'). A payload marked keepEdited (a figma/styles file) records each preset it writes as imported
    //       (its shippedHash, the hash of the settings written) and, unless $overwrite, skips a stored preset whose
    //       settings are no longer the ones it recorded, or were never recorded: the action 'skip' with the warning
    //       'edited_kept', so a style the site changed in the editor keeps its changes
    public function import(mixed $payload, bool $dryRun = false, bool $overwrite = false): BatchReport
    {
        $report = new BatchReport('import', $dryRun);
        if (!$dryRun && !$this->canEdit()) {
            $report->addError(ValidationOutcome::error('', self::E_READ_ONLY, self::READ_ONLY_REASON));

            return $report;
        }

        $planned = $this->planImport($payload, $report, $overwrite);
        if ($dryRun || !$report->ok()) {
            return $report;
        }

        $batch = [];
        foreach ($planned as $preset) {
            $batch += self::batchEntry($preset->uid, $preset->component, $preset->handle);
        }

        $items = $report->items();
        $final = new BatchReport('import', false);
        foreach ($items as $n => $item) {
            if (!isset($planned[$n])) {
                $final->add($item);
                continue;
            }
            $preset = $planned[$n];
            $result = $this->write($preset, "Import the “{$preset->name}” {$preset->component} preset", $batch, false);
            if ($result->ok) {
                $item = self::withWarnings($item, $result->warnings);
            } else {
                $item['action'] = 'error';
                $item['errors'] = $result->errors;
            }
            $final->add($item);
        }

        return $final;
    }

    // Pre:  the manager was given the site's plugin schema
    // Post: returns PresetExport::of() over the preset $uid names, else $component's presets, else every stored
    //       preset, with $site, $savedAt and the site's schema; null when $uid names no preset
    public function export(?string $component, ?string $uid, string $site, string $savedAt): ?array
    {
        if ($this->schemaVersion === null) {
            throw new \LogicException('A preset export needs the site\'s plugin schema.');
        }
        $presets = $uid !== null ? array_filter([$this->byUid($uid)]) : $this->all($component);
        if ($uid !== null && $presets === []) {
            return null;
        }

        return PresetExport::of(array_values($presets), fn (string $ref): ?Preset => $this->byUid($ref), $site, $savedAt, $this->schemaVersion);
    }

    // Pre:  $payload is a decoded import payload
    // Post: returns the 'validate' report: the same per-entry plan import() would make (create, update or
    //       invalid with errors), regardless of read-only mode; never writes
    public function validatePayload(mixed $payload): BatchReport
    {
        $report = new BatchReport('validate', true);
        $this->planImport($payload, $report);

        return $report;
    }

    // Pre:  $shipped is ShippedPresets::load()'s result
    // Post: returns the install report with one item per shipped preset: 'invalid' for an unreadable file,
    //       unknown component or invalid settings, else InstallPlanner's decision; 'add' and 'update' are
    //       saved unless $dryRun (add: source 'default'; update: variant, settings, settingsVersion and
    //       shippedHash replaced, user's name/handle/sortOrder/isDefault kept). A shipped isDefault is
    //       honoured on add only while its component has no default yet (else it is added as a non-default
    //       and the item carries a 'default_exists' warning). Every entry whose settings validate carries
    //       the reference warnings of its shipped settings, resolved against the stored presets plus the
    //       presets this run adds, so shipped presets may reference each other in any file order. A preset
    //       whose settings do not validate while $inactive(component, errors, unknown) gives why it waits for its
    //       Brand (SavedBrands::waiting(), docs/specs/P4-BRAND.md §9: its errors path => message, the values the
    //       registry lacks path => value) waits for it: the action 'inactive' with that reason, not a failure, and
    //       nothing written for it.
    //       Read-only without $dryRun is a batch error 'read_only' and writes nothing
    public function install(array $shipped, bool $dryRun = false, ?\Closure $inactive = null): BatchReport
    {
        $report = new BatchReport('install', $dryRun);
        if (!$dryRun && !$this->canEdit()) {
            $report->addError(ValidationOutcome::error('', self::E_READ_ONLY, self::READ_ONLY_REASON));

            return $report;
        }

        $hasDefault = [];
        $plans = [];
        foreach ($shipped as $entry) {
            $plan = $this->planInstall($entry, $hasDefault);
            $plans[] = $inactive === null ? $plan : self::waitingForBrand($plan, $inactive);
        }

        // The whole run is planned before any write: a forward ref must already resolve to the preset a
        // later file adds, and a dry run never stores anything to resolve against.
        $batch = [];
        foreach ($plans as $plan) {
            if ($plan['item']['action'] === InstallPlanner::ADD) {
                $batch += self::batchEntry($plan['item']['uid'], $plan['item']['component'], $plan['item']['handle']);
            }
        }

        foreach ($plans as $plan) {
            $item = $plan['item'];
            $view = $plan['settings'] === null ? null : $this->catalog->component($item['component']);
            if ($plan['settings'] !== null && $view !== null) {
                $item = self::withWarnings($item, $this->refWarnings($plan['settings'], $view, $plan['variant'], 'settings', $batch));
            }

            if ($plan['preset'] !== null && !$dryRun) {
                $result = $this->save($plan['preset'], $plan['message'], $batch);
                if ($result->ok) {
                    $item = self::withWarnings($item, $result->warnings);
                } else {
                    $item['action'] = 'error';
                    $item['errors'] = $result->errors;
                }
            }

            $report->add($item);
        }

        return $report;
    }

    // ---------------------------------------------------------------------------------------------
    // Project Config handler side (the only DB writers)
    // ---------------------------------------------------------------------------------------------

    // Pre:  $componentPresets is Project Config's 'fieldsLibrary.componentPresets': component => uid => payload
    // Post: the cache holds a row per preset, as applyConfig() writes it (what the Project Config handlers would have
    //       written: after the plugin is installed again, its table is new while Project Config kept the presets);
    //       returns how many presets it applied
    public function rebuildCache(array $componentPresets): int
    {
        $count = 0;
        foreach ($componentPresets as $component => $presets) {
            foreach (is_array($presets) ? $presets : [] as $uid => $payload) {
                if (is_array($payload)) {
                    $this->applyConfig((string) $component, (string) $uid, $payload);
                    $count++;
                }
            }
        }

        return $count;
    }

    // Pre:  $component and $uid are the tokens of 'fieldsLibrary.componentPresets.{uid}.{uid}';
    //       $newValue is the payload as Craft hands it to the handler
    // Post: when $newValue is an array, the DB row for $uid holds it with settings re-canonicalized in
    //       manifest/registry order (input order for an unknown component); otherwise a no-op
    public function applyConfig(string $component, string $uid, mixed $newValue): void
    {
        if (!is_array($newValue)) {
            return;
        }

        $preset = Preset::fromConfig($component, $uid, $newValue);
        $this->repository->upsert($this->present($preset));
    }

    // Pre:  none
    // Post: no DB row with $uid exists, and the $removed hook ran for $uid
    public function removeConfig(string $uid): void
    {
        $this->repository->deleteByUid($uid);
        if ($this->removed !== null) {
            ($this->removed)($uid);
        }
    }

    // ---------------------------------------------------------------------------------------------
    // Internals
    // ---------------------------------------------------------------------------------------------

    // Pre:  $plan is planInstall()'s; $inactive is as install()'s
    // Post: a plan whose settings do not validate (an 'invalid' item with a uid) while $inactive says why it waits for
    //       its Brand becomes the action BRAND_INACTIVE with that reason and without the errors, which are its Brand's
    //       tokens; any other plan is returned unchanged
    private static function waitingForBrand(array $plan, \Closure $inactive): array
    {
        $item = $plan['item'];
        if ($item['action'] !== 'invalid' || $item['uid'] === null) {
            return $plan;
        }
        $errors = array_column($item['errors'] ?? [], 'message', 'path');
        if (($reason = $inactive((string) $item['component'], $errors, $plan['unknown'])) === null) {
            return $plan;
        }
        unset($item['errors']);
        $plan['item'] = ['action' => self::BRAND_INACTIVE, 'reason' => "Brand not active: {$reason}"] + $item;

        return $plan;
    }

    // Pre:  $entry is one ShippedPresets::load() entry; $hasDefault maps component => whether it has (or
    //       this run already gave it) a default, filled lazily
    // Post: returns ['item' => report item, 'settings' => canonical shipped settings or null when the entry
    //       is invalid, 'variant' => shipped variant, 'preset' => the preset to save for 'add'/'update'
    //       else null, 'message' => Project Config message, 'unknown' => the values the registry lacks, by the
    //       item's error paths, when its settings do not validate]; $hasDefault records a default this entry
    //       takes; nothing is written
    private function planInstall(array $entry, array &$hasDefault): array
    {
        $item = [
            'action' => 'invalid',
            'path' => $entry['file'],
            'file' => $entry['file'],
            'component' => $entry['component'],
            'handle' => $entry['handle'],
            'uid' => null,
        ];
        $plan = ['item' => $item, 'settings' => null, 'variant' => $entry['variant'], 'preset' => null, 'message' => "Install the shipped “{$entry['name']}” {$entry['component']} preset", 'unknown' => []];

        $errors = $entry['errors'] !== [] ? $entry['errors'] : PresetHandle::errors((string) $entry['handle']);
        if ($errors !== []) {
            $plan['item'] += ['errors' => $errors];

            return $plan;
        }

        $uid = $entry['uid'] ?? StableUid::forComponentPreset($entry['component'], $entry['handle']);
        $item['uid'] = $uid;

        $outcome = $this->checkSettings($entry['component'], $entry['variant'], $entry['settings']);
        $view = $this->catalog->component($entry['component']);
        if (!$outcome->ok() || $view === null) {
            $outcome = $outcome->withPathPrefix('settings', ['component', 'variant']);
            $plan['item'] = $item + ['errors' => $outcome->errors()];
            $plan['unknown'] = $outcome->unknownValues();

            return $plan;
        }

        $settings = $outcome->normalized();
        $shippedHash = SettingsHasher::hash($settings);
        $settingsVersion = $view->settingsVersion;
        $existing = $this->repository->findByUid($uid);
        $holder = $existing === null ? $this->repository->findByHandle($entry['component'], $entry['handle']) : null;

        $decision = InstallPlanner::decide($entry['component'], $existing, $holder, $shippedHash, $entry['variant'], $settingsVersion);
        $item['action'] = $decision['action'];
        if ($decision['reason'] !== null) {
            $item['reason'] = $decision['reason'];
        }

        $isDefault = false;
        if ($decision['action'] === InstallPlanner::ADD && ($entry['isDefault'] ?? false)) {
            $hasDefault[$entry['component']] ??= $this->repository->findDefaults($entry['component']) !== [];
            if ($hasDefault[$entry['component']]) {
                $item['warnings'] = [ValidationOutcome::warning('isDefault', self::W_DEFAULT_EXISTS, "'{$entry['component']}' already has a default preset; added as a non-default.")];
            } else {
                $isDefault = $hasDefault[$entry['component']] = true;
            }
        }

        $plan['item'] = $item;
        $plan['settings'] = $settings;
        $plan['preset'] = match ($decision['action']) {
            InstallPlanner::ADD => new Preset(
                $uid,
                $entry['component'],
                $entry['variant'],
                $entry['handle'],
                $entry['name'],
                $settingsVersion,
                $settings,
                $entry['sortOrder'],
                Preset::SOURCE_DEFAULT,
                $shippedHash,
                isDefault: $isDefault,
            ),
            InstallPlanner::UPDATE => $existing?->with([
                'variant' => $entry['variant'],
                'settings' => $settings,
                'settingsVersion' => $settingsVersion,
                'shippedHash' => $shippedHash,
            ]),
            default => null,
        };

        return $plan;
    }

    // Pre:  none
    // Post: returns the outcome of validating $settings for $component/$variant: an error at 'component' or
    //       'variant' when unknown, the catalog's errors (paths relative to settings) when invalid, else
    //       the canonical settings as normalized(); no reference checks
    private function checkSettings(string $component, string $variant, array $settings): ValidationOutcome
    {
        $view = $this->catalog->component($component);
        if ($view === null) {
            return ValidationOutcome::invalid([ValidationOutcome::error('component', self::E_UNKNOWN_COMPONENT, "Unknown component '{$component}'.")]);
        }
        if (!$view->hasVariant($variant)) {
            return ValidationOutcome::invalid([ValidationOutcome::error('variant', self::E_UNKNOWN_VARIANT, "Component '{$component}' has no variant '{$variant}'.")]);
        }

        return $this->catalog->validate($component, $variant, $settings);
    }

    // Pre:  $settings are canonical settings that validated for $view/$variant; $batch is as for prepare()
    // Post: returns RefChecker's warnings at '<prefix>.…', each uid resolved against $batch first and then
    //       the stored presets
    private function refWarnings(array $settings, ComponentView $view, string $variant, string $prefix, array $batch): array
    {
        $resolve = function (string $uid) use ($batch): ?array {
            $pending = $batch[strtolower($uid)] ?? null;
            if ($pending !== null) {
                return $pending;
            }
            $stored = $this->repository->findByUid($uid);

            return $stored === null ? null : ['component' => $stored->component, 'handle' => $stored->handle];
        };

        return RefChecker::warnings($settings, $view, $variant, $resolve, $prefix);
    }

    // Pre:  $uid is a preset uid
    // Post: returns the one-entry batch map [lowercase uid => ['component', 'handle']] prepare() accepts
    private static function batchEntry(string $uid, string $component, string $handle): array
    {
        return [strtolower($uid) => ['component' => $component, 'handle' => $handle]];
    }

    // Pre:  $item is a report item; $warnings is a list of warning entries
    // Post: returns $item with each of $warnings appended to its 'warnings' unless an equal one is already
    //       there; 'warnings' stays absent when both are empty
    private static function withWarnings(array $item, array $warnings): array
    {
        foreach ($warnings as $warning) {
            if (!in_array($warning, $item['warnings'] ?? [], true)) {
                $item['warnings'][] = $warning;
            }
        }

        return $item;
    }

    // Pre:  $payload is a decoded import payload; $report is empty
    // Post: fills $report with one item per entry (create, update or invalid, with errors, and the
    //       warnings of prepare() plus a settingsVersion restamp and one per SettingsUpgrades upgrade the
    //       settings took: the P7 hover model, the P8 visibility, the 2.4.0 Content subtitle, the 2.5.0 border
    //       sides, the 2.6.0 template values, the 2.8.0 style icon and the 2.9.0 stroke) and returns the prepared presets keyed by item index, for the valid entries only. Refs resolve against the
    //       payload's entries that give a uid before the stored presets: only those uids are known before
    //       saving, and an import that writes anything writes every entry. An entry that removes isDefault from its component's
    //       default while content or presets rely on it is invalid (defaultRefusals())
    private function planImport(mixed $payload, BatchReport $report, bool $overwrite = false): array
    {
        $parsed = PresetPayload::parse($payload);
        $keepEdited = ($parsed['keepEdited'] ?? false) === true;
        foreach ($parsed['errors'] as $error) {
            $report->addError($error);
        }
        $schema = $parsed['schemaVersion'];
        if ($schema !== null && $this->schemaVersion !== null && version_compare($schema, $this->schemaVersion, '>')) {
            $report->addError(ValidationOutcome::error('schemaVersion', self::E_NEWER_SCHEMA, "The file comes from plugin schema {$schema}, newer than this site's {$this->schemaVersion}; update Fields Library to import it."));

            return [];
        }

        $batch = [];
        foreach ($parsed['entries'] as $entry) {
            if ($entry['errors'] === [] && isset($entry['data']['uid'])) {
                $batch += self::batchEntry($entry['data']['uid'], $entry['data']['component'], $entry['data']['handle']);
            }
        }

        $planned = [];
        $items = [];
        $seenUids = [];
        $seenHandles = [];
        $seenDefaults = [];
        foreach ($parsed['entries'] as $n => $entry) {
            $item = self::itemFor($entry);
            $errors = $entry['errors'];
            $data = $entry['data'];

            if ($errors === [] && is_array($data['settings'] ?? null)) {
                $variant = SettingsUpgrades::variant($data['component'], $data['variant']);
                if ($variant !== $data['variant']) {
                    $item = self::withWarnings($item, [ValidationOutcome::warning('variant', self::W_VARIANT_FOLDED, "Exported before plugin schema 2.14.0: its variant '{$data['variant']}' was folded into '{$variant}', which has all its elements.")]);
                    $data['variant'] = $variant;
                }
                $upgrade = SettingsUpgrades::apply($data['component'], $data['variant'], $data['settings'], $this->brand === null ? null : ($this->brand)());
                $since = $schema === null ? ['settings' => $upgrade['settings'], 'applied' => []] : SettingsUpgrades::sinceSchema($schema, $data['component'], $data['variant'], $upgrade['settings']);
                $data['settings'] = $since['settings'];
                $warnings = array_map(static fn (string $name): array => ValidationOutcome::warning(...self::UPGRADE_WARNINGS[$name]), [...$upgrade['applied'], ...$since['applied']]);
                if ($warnings !== []) {
                    $item = self::withWarnings($item, $warnings);
                }
            }

            if ($errors === []) {
                $existing = isset($data['uid'])
                    ? $this->repository->findByUid($data['uid'])
                    : $this->repository->findByHandle($data['component'], $data['handle']);
                if ($keepEdited && !$overwrite && $existing !== null && ($existing->shippedHash === null || $existing->settingsHash() !== $existing->shippedHash)) {
                    $item['action'] = 'skip';
                    $item['uid'] = $existing->uid;
                    $item = self::withWarnings($item, [ValidationOutcome::warning('settings', self::W_EDITED_KEPT, "“{$existing->name}” was changed in the editor since it was imported, or was imported before imports were recorded: kept as it is. Import again with --overwrite to replace it with the file's.")]);
                    $items[$n] = $item;
                    continue;
                }
                $prepared = $this->prepare($this->presetFromPayload($data, $existing), $batch);
                if ($keepEdited && $prepared->preset !== null) {
                    // Recorded as imported, so a later import of the same file can tell the site's edits.
                    $prepared = new WriteResult($prepared->ok, $prepared->preset->with(['shippedHash' => $prepared->preset->settingsHash()]), $prepared->errors, $prepared->warnings, $prepared->usage);
                }
                $errors = $prepared->errors;
                $item['action'] = $existing === null ? 'create' : 'update';
                $item = self::withWarnings($item, $prepared->warnings);

                $preset = $prepared->preset;
                if ($preset !== null) {
                    $item['uid'] = $preset->uid;
                    $handleKey = $preset->component . '/' . $preset->handle;
                    if (isset($seenUids[$preset->uid])) {
                        $errors[] = ValidationOutcome::error('uid', self::E_DUPLICATE, "The payload holds uid {$preset->uid} more than once.");
                    }
                    if (isset($seenHandles[$handleKey])) {
                        $errors[] = ValidationOutcome::error('handle', self::E_DUPLICATE, "The payload holds the '{$preset->component}' handle '{$preset->handle}' more than once.");
                    }
                    if ($preset->isDefault && isset($seenDefaults[$preset->component])) {
                        $errors[] = ValidationOutcome::error('isDefault', self::E_DUPLICATE, "The payload marks more than one '{$preset->component}' preset as the default.");
                    }
                    $seenUids[$preset->uid] = true;
                    $seenHandles[$handleKey] = true;
                    if ($preset->isDefault) {
                        $seenDefaults[$preset->component] = true;
                    }
                    if ($errors === []) {
                        $planned[$n] = $preset;
                    }
                    if (isset($data['settingsVersion']) && $data['settingsVersion'] !== $preset->settingsVersion) {
                        $item = self::withWarnings($item, [ValidationOutcome::warning('settingsVersion', self::W_SETTINGS_VERSION, "settingsVersion {$data['settingsVersion']} in the payload; stored as {$preset->settingsVersion}.")]);
                    }
                }
            }

            if ($errors !== []) {
                $item['action'] = 'invalid';
                $item['errors'] = $errors;
            }
            $items[$n] = $item;
        }

        foreach ($this->defaultRefusals($planned) as $n => $error) {
            $items[$n]['action'] = 'invalid';
            $items[$n]['errors'] = [$error];
            unset($planned[$n]);
        }
        foreach ($items as $item) {
            $report->add($item);
        }

        return $planned;
    }

    // Pre:  $planned are an import's prepared presets keyed by entry index
    // Post: returns entry index => an 'in_use' error at 'isDefault' (Usage::defaultInUseMessage()) for
    //       each planned preset whose lostDefaultUsage() is not null, over the stored presets with the
    //       planned ones applied: it removes isDefault from its component's default while no entry makes
    //       another preset of the component the default and content or presets rely on that default
    private function defaultRefusals(array $planned): array
    {
        $after = $this->storedAfter($planned);
        $errors = [];
        foreach ($planned as $n => $preset) {
            $usage = $this->lostDefaultUsage($preset, $after);
            if ($usage !== null) {
                $errors[$n] = ValidationOutcome::error('isDefault', self::E_IN_USE, Usage::defaultInUseMessage($this->defaultFor($preset->component) ?? $preset, $usage));
            }
        }

        return $errors;
    }

    // Pre:  $presets are presets about to be stored
    // Post: returns uid => preset: the stored presets with $presets applied over them by uid, in stored order
    //       and then the new ones
    private function storedAfter(array $presets): array
    {
        $after = [];
        foreach ($this->repository->findAll() as $stored) {
            $after[$stored->uid] = $stored;
        }
        foreach ($presets as $preset) {
            $after[$preset->uid] = $preset;
        }

        return $after;
    }

    // Pre:  $preset is about to be stored; $after is storedAfter() of the write that stores it
    // Post: returns the blocking (Usage::blocking()) UsageSource::ofDefault() usage of its component's
    //       default when storing $preset takes that default away: the default is $preset's uid, $preset has
    //       isDefault false and no other preset of $after in the component is flagged isDefault; else null
    private function lostDefaultUsage(Preset $preset, array $after): ?array
    {
        if ($preset->isDefault) {
            return null;
        }
        $default = $this->defaultFor($preset->component);
        if ($default === null || $default->uid !== $preset->uid) {
            return null;
        }
        foreach ($after as $other) {
            if ($other->isDefault && $other->component === $preset->component && $other->uid !== $preset->uid) {
                return null;
            }
        }
        $usage = $this->usage->ofDefault($default, array_values($after));

        return Usage::blocking($usage) ? $usage : null;
    }

    // Pre:  $data holds PresetPayload's checked fields; $existing is the preset it updates, or null
    // Post: returns the preset to prepare: $existing with the payload's fields applied (uid, source and
    //       shippedHash kept; isDefault only when the payload gives it), or a new 'import' preset
    private function presetFromPayload(array $data, ?Preset $existing): Preset
    {
        if ($existing !== null) {
            return $existing->with([
                'variant' => $data['variant'],
                'handle' => $data['handle'],
                'name' => $data['name'],
                'settings' => $data['settings'],
                'sortOrder' => $data['sortOrder'] ?? $existing->sortOrder,
                'component' => $data['component'],
                'isDefault' => $data['isDefault'] ?? $existing->isDefault,
            ]);
        }

        return new Preset(
            $data['uid'] ?? '',
            $data['component'],
            $data['variant'],
            $data['handle'],
            $data['name'],
            (int) ($data['settingsVersion'] ?? 1),
            $data['settings'],
            $data['sortOrder'] ?? null,
            Preset::SOURCE_IMPORT,
            null,
            isDefault: $data['isDefault'] ?? false,
        );
    }

    // Pre:  $entry is a PresetPayload entry
    // Post: returns the report item skeleton: path, component, handle, uid
    private static function itemFor(array $entry): array
    {
        return [
            'action' => 'invalid',
            'path' => $entry['path'],
            'component' => $entry['data']['component'] ?? null,
            'handle' => $entry['data']['handle'] ?? null,
            'uid' => $entry['data']['uid'] ?? null,
        ];
    }

    // Pre:  none
    // Post: returns $preset with its settings re-canonicalized against its component and the registry;
    //       when the component is unknown, or the catalog cannot load it or the registry, the input order
    //       is kept for what cannot be ordered. Never throws, so a Project Config handler using it cannot
    //       fail on a broken manifest
    private function present(Preset $preset): Preset
    {
        try {
            $view = $this->catalog->component($preset->component);
            $canonicalizer = $this->canonicalizer();
        } catch (\Throwable) {
            $view = null;
            $canonicalizer = new SettingsCanonicalizer();
        }
        $variant = ($view !== null && $view->hasVariant($preset->variant)) ? $preset->variant : null;

        return $preset->with(['settings' => $canonicalizer->canonicalize($preset->settings, $view, $variant)]);
    }

    // Pre:  $default is about to be saved as its component's default; writes are allowed
    // Post: every other stored default of $default's component has its Project Config entry rewritten
    //       with isDefault false and its handler run (forced when the entry already said false but the
    //       row did not); returns one 'default_replaced' warning at 'isDefault' per preset cleared
    private function clearOtherDefaults(Preset $default): array
    {
        $warnings = [];
        foreach ($this->repository->findDefaults($default->component) as $other) {
            if ($other->uid === $default->uid) {
                continue;
            }
            $current = $this->config->get($other->path());
            $payload = is_array($current) ? array_replace($current, ['isDefault' => false]) : $other->with(['isDefault' => false])->toConfig();
            $message = "Make “{$default->name}” the default {$default->component} preset instead of “{$other->name}”";
            if (!$this->config->set($other->path(), $payload, $message)) {
                $this->config->set($other->path(), $payload, $message, true);
            }
            $warnings[] = ValidationOutcome::warning('isDefault', self::W_DEFAULT_REPLACED, "Preset {$other->component}/{$other->handle} ({$other->uid}) is no longer the default.");
        }

        return $warnings;
    }

    // Pre:  none
    // Post: returns a fresh UUID from the factory, or StringHelper::UUID()
    private function newUid(): string
    {
        return $this->uidFactory !== null ? (string) ($this->uidFactory)() : StringHelper::UUID();
    }

    // Pre:  none
    // Post: returns the canonicalizer over the catalog's registry, built once
    private function canonicalizer(): SettingsCanonicalizer
    {
        return $this->canonicalizer ??= new SettingsCanonicalizer($this->catalog->registry());
    }

    // Pre:  none
    // Post: returns the failure every write returns while canEdit() is false
    private static function readOnlyResult(): WriteResult
    {
        return WriteResult::failure([ValidationOutcome::error('', self::E_READ_ONLY, self::READ_ONLY_REASON)]);
    }

    // Pre:  none
    // Post: returns the 'not_found' failure at 'uid' for $uid
    private static function notFound(string $uid): WriteResult
    {
        return WriteResult::failure([ValidationOutcome::error('uid', self::E_NOT_FOUND, "No preset with uid {$uid}.")]);
    }
}
