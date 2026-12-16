<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;

/**
 * ComponentCatalog over the manifest engine (docs/specs/P2-CONTRACTS.md §1.4): discovery, definitions and
 * the registry come from a manifest\ComponentLibrary, validation from its SettingsValidator. The library
 * is obtained lazily through a closure, so services\Presets can be built before services\Components has
 * discovered anything. A component whose manifest is invalid makes component() throw the loader's
 * ManifestException.
 *
 * @internal
 */
final class ManifestCatalog implements ComponentCatalog
{
    private ?ComponentLibrary $resolved = null;

    /** @var array<string, ComponentView|null> handle => view, cached */
    private array $views = [];

    // Pre:  $library returns the ComponentLibrary to read (services\Components::getLibrary() in Craft)
    // Post: the catalog is ready; the closure runs on first use
    public function __construct(private readonly \Closure $library)
    {
    }

    // Pre:  none
    // Post: returns the component library, resolved once
    public function library(): ComponentLibrary
    {
        return $this->resolved ??= ($this->library)();
    }

    // Pre:  none
    // Post: returns every discovered component handle, in discovery order
    public function handles(): array
    {
        return $this->library()->handles();
    }

    // Pre:  none
    // Post: returns the definition of $handle, or null if no such component is discovered; throws the
    //       loader's ManifestException for an invalid manifest
    public function definition(string $handle): ?ComponentDefinition
    {
        return $this->library()->get($handle);
    }

    // Pre:  none
    // Post: returns the view of $handle (built once), or null if no such component is discovered; throws
    //       the loader's ManifestException for an invalid manifest
    public function component(string $handle): ?ComponentView
    {
        if (!array_key_exists($handle, $this->views)) {
            $definition = $this->definition($handle);
            $this->views[$handle] = $definition === null ? null : self::viewOf($definition);
        }

        return $this->views[$handle];
    }

    // Pre:  none
    // Post: returns SettingsValidator's outcome for $settings: its errors (paths relative to the settings
    //       object, 'component'/'variant' for an unknown one) with the values the registry lacks, or its canonical
    //       settings
    public function validate(string $component, string $variant, array $settings): ValidationOutcome
    {
        $result = $this->library()->validate($component, $variant, $settings);

        return $result->ok()
            ? ValidationOutcome::valid($result->normalized())
            : ValidationOutcome::invalid($result->errors(), [], $result->unknownValues());
    }

    // Pre:  none
    // Post: returns the registry the library loads and validates against
    public function registry(): Registry
    {
        return $this->library()->registry();
    }

    // Pre:  $definition is a loaded component
    // Post: returns its ComponentView
    public static function viewOf(ComponentDefinition $definition): ComponentView
    {
        return new ComponentView($definition);
    }
}
