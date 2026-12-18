<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\base\Component;
use craft\events\ConfigEvent;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\SavedBrands;
use celo4ever\fieldslibrary\presets\ApiActions;
use celo4ever\fieldslibrary\presets\BatchReport;
use celo4ever\fieldslibrary\presets\ComponentCatalog;
use celo4ever\fieldslibrary\presets\ConfigStore;
use celo4ever\fieldslibrary\presets\ImportNewParts;
use celo4ever\fieldslibrary\presets\ImportRenames;
use celo4ever\fieldslibrary\presets\CraftConfigStore;
use celo4ever\fieldslibrary\presets\ManifestCatalog;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetRepository;
use celo4ever\fieldslibrary\presets\RecordPresetRepository;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\presets\UsageSource;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\presets\WriteResult;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * v2 component presets (docs/specs/P2-CONTRACTS.md §3). Project Config at
 * fieldsLibrary.componentPresets.<component>.<uid> is the source of truth; fieldslibrary_presets is its
 * cache, written only by handleChanged()/handleDeleted(). Writes refuse while allowAdminChanges is false.
 * The logic lives in presets\PresetManager, guards included; this component wires it to Craft: its usage
 * port is services\Usage, and a removed preset's review (services\Reviews) goes with its row.
 *
 * @property-read PresetManager $manager
 * @property-read ApiActions $api
 * @property-read ComponentCatalog $catalog
 * @internal
 */
class Presets extends Component
{
    /** Plugin component id this service is registered under. */
    public const SERVICE_ID = 'presets';

    public const CONFIG_ROOT = Preset::CONFIG_ROOT;

    public const HANDLER_PATH = Preset::CONFIG_ROOT . '.{uid}.{uid}';

    /** @var string Plugin component id of the manifest engine's services\Components. */
    public string $componentsServiceId = Components::SERVICE_ID;

    private ?PresetManager $manager = null;

    // Pre:  none
    // Post: the manager is rebuilt over the given collaborators instead of the Craft-backed ones; without
    //       $usage it reads usage from the stored presets alone (Usage::withoutContent(): no content
    //       users), $removed(uid) runs after a removed preset's row is deleted (nothing without it), and
    //       $schemaVersion is the plugin schema a newer preset file is refused against (none without it)
    public function useCollaborators(
        ComponentCatalog $catalog,
        PresetRepository $repository,
        ConfigStore $config,
        \Closure $canEdit,
        ?\Closure $uidFactory = null,
        ?UsageSource $usage = null,
        ?\Closure $removed = null,
        ?string $schemaVersion = null,
    ): void {
        $this->manager = new PresetManager($catalog, $repository, $config, $canEdit, $usage ?? Usage::withoutContent($this), $uidFactory, $removed, schemaVersion: $schemaVersion);
    }

    // Pre:  outside tests, the plugin is installed and services\Components is registered under
    //       $componentsServiceId
    // Post: returns the manager, built once over ManifestCatalog (services\Components' library),
    //       RecordPresetRepository, CraftConfigStore, allowAdminChanges, Usage::craft() over this service,
    //       the removal of a removed preset's review and the stored Brand, unless useCollaborators() was called
    public function getManager(): PresetManager
    {
        return $this->manager ??= new PresetManager(
            new ManifestCatalog(fn () => $this->componentsService()->getLibrary()),
            new RecordPresetRepository(),
            new CraftConfigStore(),
            static fn (): bool => DesignAccess::allowed(),
            Usage::craft($this),
            removed: static fn (string $uid) => Reviews::craft()->removeFor($uid),
            brand: static fn (): array => Brand::service()->current(),
            schemaVersion: BaseFields::instance()->schemaVersion,
        );
    }

    // Pre:  outside tests (it drops the collaborators useCollaborators() gave)
    // Post: the components' files are read again (Components::reset()) and the manager is built again on its next use,
    //       so presets validate against component files written in this request (Structure mode's Apply)
    public function reload(): void
    {
        $this->componentsService()->reset();
        $this->manager = null;
    }

    // Pre:  none
    // Post: returns the API endpoint logic over the manager
    public function getApi(): ApiActions
    {
        return new ApiActions($this->getManager());
    }

    // Pre:  none
    // Post: returns the component catalog presets are validated against
    public function getCatalog(): ComponentCatalog
    {
        return $this->getManager()->catalog();
    }

    // Pre:  none
    // Post: returns whether presets can be written here (allowAdminChanges)
    public function canEdit(): bool
    {
        return $this->getManager()->canEdit();
    }

    // Pre:  none
    // Post: returns the stored presets of $component (all when null), ordered by component, sortOrder, name
    public function getAll(?string $component = null): array
    {
        return $this->getManager()->all($component);
    }

    // Pre:  none
    // Post: returns the preset with $uid, or null
    public function getByUid(string $uid): ?Preset
    {
        return $this->getManager()->byUid($uid);
    }

    // Pre:  none
    // Post: returns the preset of $component with $handle, or null
    public function getByHandle(string $component, string $handle): ?Preset
    {
        return $this->getManager()->byHandle($component, $handle);
    }

    // Pre:  none
    // Post: returns the default preset of $component (§6.3), or null when it has none; the P3 renderer
    //       resolves nodes with defaultStyle: true and no ref through it
    public function defaultFor(string $component): ?Preset
    {
        return $this->getManager()->defaultFor($component);
    }

    // Pre:  none
    // Post: returns the validation outcome of $settings for $component/$variant (normalized() is canonical)
    public function validateSettings(string $component, string $variant, array $settings): ValidationOutcome
    {
        return $this->getManager()->validateSettings($component, $variant, $settings);
    }

    // Pre:  none
    // Post: validates, canonicalizes and writes $preset to Project Config (an empty uid creates one); the
    //       handler writes the DB row; saving it as the default first clears the flag on the component's
    //       previous default (its Project Config entry is rewritten in the same request); returns the
    //       stored preset or the errors: 'in_use' with the usage when it takes the default away from its
    //       component while content or presets rely on it
    public function save(Preset $preset): WriteResult
    {
        return $this->getManager()->save($preset);
    }

    // Pre:  none
    // Post: removes preset $uid from Project Config (the handler deletes the row and its review); returns
    //       the removed preset, or the errors: 'in_use' with the usage while it is in use
    //       (PresetManager::deleteRefusal())
    public function delete(string $uid): WriteResult
    {
        return $this->getManager()->delete($uid);
    }

    // Pre:  none
    // Post: saves a 'user' copy of preset $uid; returns the copy or the errors
    public function duplicate(string $uid, ?string $handle = null, ?string $name = null): WriteResult
    {
        return $this->getManager()->duplicate($uid, $handle, $name);
    }

    // Pre:  $payload is a decoded import payload
    // Post: returns the import report; writes only when every entry is valid, not $dryRun and not read-only
    public function import(mixed $payload, bool $dryRun = false, bool $overwrite = false): BatchReport
    {
        return $this->getManager()->import($payload, $dryRun, $overwrite);
    }

    // Pre:  Craft is booted
    // Post: returns the preset file of the preset $uid names, $component's presets or every preset, named after the
    //       site and stamped now (UTC), with its warnings (PresetManager::export()); null when $uid names no preset
    public function export(?string $component = null, ?string $uid = null): ?array
    {
        return $this->getManager()->export($component, $uid, Craft::$app->getSystemName(), gmdate('Y-m-d\\TH:i:s\\Z'));
    }

    // Pre:  $payload is a decoded import payload
    // Post: returns the validation report of the payload; never writes
    public function validatePayload(mixed $payload): BatchReport
    {
        return $this->getManager()->validatePayload($payload);
    }

    // Pre:  none
    // Post: installs the shipped defaults of every component, each from the directory that defines it (the plugin's,
    //       a site package, e.g. one imported from Figma, or an event-registered one; shipped()): add missing, update
    //       unmodified, skip modified; returns the report; writes nothing when $dryRun or read-only
    public function install(bool $dryRun = false): BatchReport
    {
        return $this->followRenames($this->getManager()->install($this->shipped(), $dryRun, $this->running() ? $this->brandWaiting() : null));
    }

    // Pre:  none
    // Post: install() limited to the presets of $component; returns the report
    public function installComponent(string $component, bool $dryRun = false): BatchReport
    {
        return $this->followRenames($this->getManager()->install(array_values(array_filter($this->shipped(), static fn (array $entry): bool => $entry['component'] === $component)), $dryRun, $this->running() ? $this->brandWaiting() : null), $component);
    }

    // Pre:  $report is an install's report, of $component's presets or (null) of every component's
    // Post: $report, when the install went through, with each import's edited preset given the parts its rebuilds added
    //       since it was saved and each one renamed where its Figma style option was (followImport()); outside a running
    //       plugin as it is
    private function followRenames(BatchReport $report, ?string $component = null): BatchReport
    {
        if (!$report->ok() || !$this->running()) {
            return $report;
        }
        foreach ($this->componentsService()->getLibrary()->dirs() as $handle => $dir) {
            if (is_string($dir) && ($component === null || $handle === $component)) {
                self::followImport($this->getManager(), $dir, (string) $handle, $report);
            }
        }

        return $report;
    }

    // Pre:  $dir is the directory of the component $component; $report is its presets' install report
    // Post: each edited preset of an import has taken the parts its rebuilds added since it was saved
    //       (ImportNewParts::follow()), then each stored preset whose Figma style option was renamed its file's name
    //       (ImportRenames::follow()), unless $report is a dry run; $report has their items. The parts come first: a
    //       rename saves, which stamps the preset with the current settings version, after which those parts read as seen
    public static function followImport(PresetManager $manager, string $dir, string $component, BatchReport $report): void
    {
        ImportNewParts::follow($manager, $dir, $component, $report);
        ImportRenames::follow($manager, $dir, $component, $report);
    }

    // Pre:  none
    // Post: returns whether a Craft application runs Fields Library; without one the service reads only the plugin's
    //       own presets, and no Brand, import or site package
    private function running(): bool
    {
        return class_exists(\Yii::class, false) && \Yii::$app !== null && BaseFields::getInstance() !== null;
    }

    // Pre:  a running plugin
    // Post: returns why a preset waits for its Brand, (component, errors, unknown values) => reason or null
    //       (SavedBrands::waiting(), the one rule of css/export, the Brand page, presets/install, components/validate
    //       and the editor): an import of another Figma file than the Brand's foundations', or a preset whose failing
    //       values are the tokens of a Brand saved in fields-library/brands/ that is not active
    public function brandWaiting(): \Closure
    {
        $imports = $this->componentsService()->getImports();
        $brandFile = Brand::service()->sourceFileKey();

        return SavedBrands::waiting(
            static fn (string $component): ?string => $imports->brandInactive($component, $brandFile),
            SavedBrands::inactiveTokens(SavedBrands::read((string) Craft::getAlias(SavedBrands::DIR)), $brandFile),
        );
    }

    // Pre:  none
    // Post: returns the site directory whose <component>/presets/*.json ship with the site's own component
    //       packages (Components::$siteComponentsPath), or null outside a running plugin
    public function siteComponentsDir(): ?string
    {
        if (!class_exists(\Yii::class, false) || \Yii::$app === null) {
            return null;
        }
        $components = BaseFields::getInstance()?->get($this->componentsServiceId);
        if (!$components instanceof Components) {
            return null;
        }
        $dir = Craft::getAlias($components->siteComponentsPath, false);

        return is_string($dir) && is_dir($dir) ? $dir : null;
    }

    // Pre:  none
    // Post: returns the ShippedPresets entries of every component from the directory that defines it, the one that
    //       wins its handle (ComponentLibrary::dirs()), so a site package that replaces a shipped component ships
    //       its own presets only and an event-registered component ships its own; outside a running plugin, the
    //       plugin's shippedPresetsDir()
    private function shipped(): array
    {
        if (!$this->running()) {
            return ShippedPresets::load($this->shippedPresetsDir());
        }

        return ShippedPresets::loadDirs(array_values($this->componentsService()->getLibrary()->dirs()));
    }

    // Pre:  none
    // Post: returns the plugin's src/components directory, whose <component>/presets/*.json are shipped
    public function shippedPresetsDir(): string
    {
        return dirname(__DIR__) . '/components';
    }

    // Pre:  $event comes from the 'fieldsLibrary.componentPresets.{uid}.{uid}' add/update handler, so
    //       tokenMatches is [component, uid]
    // Post: the DB row for the uid holds the event's new value (canonical settings order); an event without
    //       the two matches changes nothing
    public function handleChanged(ConfigEvent $event): void
    {
        if (!isset($event->tokenMatches[0], $event->tokenMatches[1])) {
            return;
        }
        [$component, $uid] = $event->tokenMatches;
        $this->getManager()->applyConfig((string) $component, (string) $uid, $event->newValue);
    }

    // Pre:  $event comes from the 'fieldsLibrary.componentPresets.{uid}.{uid}' remove handler
    // Post: no DB row with the event's uid exists and its review is removed (PresetManager::removeConfig()
    //       runs the manager's removed hook), whichever environment the removal came from; an event without
    //       the uid match changes nothing
    public function handleDeleted(ConfigEvent $event): void
    {
        if (!isset($event->tokenMatches[1])) {
            return;
        }
        $this->getManager()->removeConfig((string) $event->tokenMatches[1]);
    }

    // Pre:  services\Components is registered on the plugin under $componentsServiceId
    // Post: returns it
    private function componentsService(): Components
    {
        return BaseFields::instance()->service($this->componentsServiceId, Components::class);
    }
}
