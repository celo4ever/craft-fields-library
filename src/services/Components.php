<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\base\Component;
use celo4ever\fieldslibrary\controls\CraftTokenSets;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\RegistryCache;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\events\RegisterComponentsEvent;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\manifest\ValidationResult;

/**
 * v2 component manifests (docs/specs/P2-CONTRACTS.md §1.4). Discovers components in three sources, in
 * precedence order: the plugin's src/components/<handle>/, the site's packages (componentsPath in
 * config/fields-library.php, @root/fields-library/components/<handle>/ by default), then directories added through
 * EVENT_REGISTER_COMPONENTS. Everything is built on first use and
 * cached for the request; manifest logic lives in manifest\ManifestLoader and manifest\ComponentLibrary.
 *
 * @property-read ComponentLibrary $library
 * @property-read Registry $registry
 * @property-read ImportCatalog $imports
 * @property-read array<string, ComponentDefinition> $all
 */
class Components extends Component
{
    /** Plugin component id this service is registered under. */
    public const SERVICE_ID = 'components';

    /**
     * @event RegisterComponentsEvent Lets plugins and modules add component directories and fragments.
     */
    public const EVENT_REGISTER_COMPONENTS = 'registerComponents';

    /** @var string Site directory (alias allowed) whose subdirectories are site-defined components; the plugin sets it
     *  from Settings::$componentsPath (config/fields-library.php). */
    public string $siteComponentsPath = '@root/fields-library/components';

    private ?Registry $registry = null;

    private ?ComponentLibrary $library = null;

    private ?ImportCatalog $imports = null;

    // Pre:  none
    // Post: returns the control registry of this request: the src/controls sources expanded with the
    //       current brand token sets (one read-only query), read once from the data cache, which holds the one of the
    //       same sources and tokens (RegistryCache), else built
    public function getRegistry(): Registry
    {
        return $this->registry ??= RegistryCache::get(
            Craft::$app->getCache(),
            dirname(__DIR__) . '/controls',
            CraftTokenSets::current(),
            CraftTokenSets::labels(),
        );
    }

    // Pre:  $model is a Brand model, such as a Brand file's
    // Post: returns the registry the site would have with $model as its Brand (TokenSets::fromBrand()), built
    //       anew; the site's own registry (getRegistry()) is untouched
    public function registryFor(array $model): Registry
    {
        return RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__) . '/controls'), TokenSets::fromBrand($model), CraftTokenSets::labelsFromModel($model));
    }

    // Pre:  none
    // Post: returns the component library of this request, built once: plugin, site, then event sources
    public function getLibrary(): ComponentLibrary
    {
        if ($this->library !== null) {
            return $this->library;
        }

        $event = new RegisterComponentsEvent([
            'dirs' => [
                ...ComponentLibrary::discover($this->pluginComponentsDir()),
                ...ComponentLibrary::discover(Craft::getAlias($this->siteComponentsPath, false) ?: $this->siteComponentsPath),
            ],
        ]);
        if ($this->hasEventHandlers(self::EVENT_REGISTER_COMPONENTS)) {
            $this->trigger(self::EVENT_REGISTER_COMPONENTS, $event);
        }

        return $this->library = new ComponentLibrary(
            $this->getRegistry(),
            $event->dirs,
            new ManifestLoader($event->fragments),
            self::logFailure(...),
        );
    }

    // Pre:  $model is a Brand model
    // Post: returns a library of getLibrary()'s components, its loader and order, loaded and validated over the
    //       registry the site would have with $model as its Brand (registryFor()), built anew; the site's own is
    //       untouched
    public function libraryFor(array $model): ComponentLibrary
    {
        $library = $this->getLibrary();

        return new ComponentLibrary($this->registryFor($model), $library->sources(), $library->loader(), self::logFailure(...));
    }

    // Pre:  none
    // Post: logs that the manifest of $handle does not load, so the library leaves it out
    private static function logFailure(string $handle, string $message): void
    {
        Craft::error("The manifest of the component '{$handle}' does not load, so it is left out: {$message}", self::class);
    }

    // Pre:  none
    // Post: returns the components imported from Figma of this request, built once (ImportCatalog over the
    //       library's components outside the plugin's own, ImportCatalog::sitePackages()); a component whose
    //       manifest fails to load is left out, and each unreadable lock is logged as a warning
    public function getImports(): ImportCatalog
    {
        if ($this->imports === null) {
            $library = $this->getLibrary();
            $packages = ImportCatalog::sitePackages($library->dirs(), $this->pluginComponentsDir(), static function (string $handle) use ($library): ?string {
                try {
                    return $library->get($handle)?->category();
                } catch (\RuntimeException) {
                    return null;
                }
            });
            $this->imports = ImportCatalog::build($packages);
            foreach ([...$this->imports->warnings(), ...$this->imports->originWarnings()] as $warning) {
                Craft::warning($warning, __METHOD__);
            }
        }

        return $this->imports;
    }

    // Pre:  none
    // Post: the next call rebuilds the registry, the library (and re-triggers the event) and the imports
    public function reset(): void
    {
        $this->registry = null;
        $this->library = null;
        $this->imports = null;
    }

    // Pre:  none
    // Post: returns the plugin's shipped components directory (src/components)
    public function pluginComponentsDir(): string
    {
        return dirname(__DIR__) . '/components';
    }

    // Pre:  none
    // Post: returns handle => ComponentDefinition for every component; throws ManifestException at the
    //       first invalid manifest
    public function getAll(): array
    {
        return $this->getLibrary()->all();
    }

    // Pre:  none
    // Post: returns whether $handle is one of the plugin's own components: its winning directory is in the plugin's
    //       src/components, not a site package or an event-registered directory that replaces it
    public function isPluginComponent(string $handle): bool
    {
        $dir = $this->getLibrary()->dirs()[$handle] ?? null;

        return $dir !== null && dirname($dir) === $this->pluginComponentsDir();
    }

    // Pre:  none
    // Post: returns the definition of $handle, or null if no such component is discovered; throws
    //       ManifestException when its manifest is invalid
    public function get(string $handle): ?ComponentDefinition
    {
        return $this->getLibrary()->get($handle);
    }

    // Pre:  none
    // Post: returns the validation of $settings for $component/$variant (normalized() is canonical); an
    //       unknown component gives one 'unknown_component' error. Not named validate(): this class is a
    //       yii\base\Model, whose validate() validates the service's own attributes.
    public function validateSettings(string $component, string $variant, array $settings): ValidationResult
    {
        return $this->getLibrary()->validate($component, $variant, $settings);
    }

    // Pre:  $component is a discovered handle
    // Post: returns the canonical form of $settings; throws InvalidSettingsException when they do not
    //       validate, \InvalidArgumentException for an unknown component
    public function canonicalizeSettings(string $component, string $variant, array $settings): array
    {
        $definition = $this->get($component) ?? throw new \InvalidArgumentException("No component '{$component}'.");

        return SettingsValidator::canonicalize($definition, $variant, $settings, $this->getRegistry());
    }
}
