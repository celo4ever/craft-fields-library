<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\controls\Registry;

/**
 * What preset storage needs from the manifest engine (docs/specs/P2-CONTRACTS.md §1.4): component discovery,
 * a plain-data view of each component, settings validation and the control registry. ManifestCatalog
 * implements it over services\Components + manifest\SettingsValidator; tests use in-memory fakes.
 *
 * @internal
 */
interface ComponentCatalog
{
    // Pre:  none
    // Post: returns every discovered component handle, in discovery order
    public function handles(): array;

    // Pre:  none
    // Post: returns the view of component $handle, or null if no such component is discovered
    public function component(string $handle): ?ComponentView;

    // Pre:  $component is a discovered handle and $variant one of its variants
    // Post: returns the outcome of SettingsValidator::validate() for $settings: errors as
    //       [{path, code, message}] with paths relative to the settings object, and the settings in their
    //       stored canonical form (docs/specs/P2-CONTRACTS.md §2) when valid
    public function validate(string $component, string $variant, array $settings): ValidationOutcome;

    // Pre:  none
    // Post: returns the control registry the components are validated against
    public function registry(): Registry;
}
