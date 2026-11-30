<?php

namespace celo4ever\fieldslibrary\manifest;

use celo4ever\fieldslibrary\controls\Registry;

// The set of components available in one context (docs/specs/P2-CONTRACTS.md §1.4): a list of component
// directories, each loaded on first use and cached for the life of the object. Pure PHP: services\Components
// builds one per request from the Craft-side sources, and the tests build one over src/components.
//
// A component's handle is its directory name. When two directories share a name, the later one wins
// (sources are given plugin, then site, then event-registered, so the site can override a shipped
// component); the handle keeps the position of its first occurrence.
/** @internal */
final class ComponentLibrary
{
    /** @var array<string, string> handle => component directory */
    private array $dirs = [];

    /** @var list<string> every component directory given, in precedence order (replaced ones included) */
    private array $sources = [];

    /** @var array<string, ComponentDefinition> handle => loaded definition */
    private array $loaded = [];

    /** @var array<string, string> handle => why its manifest failed to load, as loadable() found it */
    private array $failures = [];

    private readonly ManifestLoader $loader;

    // Pre:  $dirs lists component directories (each holding component.php), in precedence order; $onFailure, when
    //       given, is told (handle, message) of each manifest loadable() finds invalid, once
    // Post: the library knows every handle of $dirs; nothing is loaded yet
    public function __construct(private readonly Registry $registry, array $dirs, ?ManifestLoader $loader = null, private readonly ?\Closure $onFailure = null)
    {
        foreach ($dirs as $dir) {
            $dir = rtrim((string) $dir, '/');
            $this->dirs[basename($dir)] = $dir;
            $this->sources[] = $dir;
        }
        $this->loader = $loader ?? new ManifestLoader();
    }

    // Pre:  none
    // Post: returns the directories under $root that hold a component.php, sorted by name; [] when $root
    //       does not exist
    public static function discover(string $root): array
    {
        $files = glob(rtrim($root, '/') . '/*/component.php') ?: [];
        sort($files, SORT_STRING);

        return array_map('dirname', $files);
    }

    // Pre:  none
    // Post: returns the registry the components are loaded and validated against
    public function registry(): Registry
    {
        return $this->registry;
    }

    // Pre:  none
    // Post: returns the loader the library uses (its fragments)
    public function loader(): ManifestLoader
    {
        return $this->loader;
    }

    // Pre:  none
    // Post: returns every known handle, in discovery order
    public function handles(): array
    {
        return array_map('strval', array_keys($this->dirs));
    }

    // Pre:  none
    // Post: returns handle => directory for every known component
    public function dirs(): array
    {
        return $this->dirs;
    }

    // Pre:  none
    // Post: returns every component directory the library was given, in precedence order, those another one
    //       replaces included
    public function sources(): array
    {
        return $this->sources;
    }

    // Pre:  none
    // Post: returns true if a component directory named $handle is known
    public function has(string $handle): bool
    {
        return isset($this->dirs[$handle]);
    }

    // Pre:  none
    // Post: returns the definition of $handle (loaded once, then cached), or null for an unknown handle;
    //       throws ManifestException when its manifest is invalid
    public function get(string $handle): ?ComponentDefinition
    {
        if (!isset($this->dirs[$handle])) {
            return null;
        }

        return $this->loaded[$handle] ??= $this->loader->load($this->dirs[$handle], $this->registry);
    }

    // Pre:  none
    // Post: returns handle => definition for every known component, in discovery order; throws
    //       ManifestException at the first invalid manifest
    public function all(): array
    {
        $all = [];
        foreach ($this->handles() as $handle) {
            $all[$handle] = $this->get($handle);
        }

        return $all;
    }

    // Pre:  none
    // Post: returns handle => definition for every component whose manifest loads, in discovery order; each one
    //       that does not is left out, kept in failures() and reported to $onFailure the first time, so a site's
    //       broken component never takes the others down with it
    public function loadable(): array
    {
        $loadable = [];
        foreach ($this->handles() as $handle) {
            try {
                $loadable[$handle] = $this->get($handle);
            } catch (ManifestException $e) {
                if (!isset($this->failures[$handle]) && $this->onFailure !== null) {
                    ($this->onFailure)($handle, $e->getMessage());
                }
                $this->failures[$handle] = $e->getMessage();
            }
        }

        return $loadable;
    }

    // Pre:  none
    // Post: returns handle => message of every manifest loadable() found invalid
    public function failures(): array
    {
        return $this->failures;
    }

    // Pre:  none
    // Post: returns SettingsValidator::validate() of $settings for $handle/$variant; an unknown handle
    //       gives one 'unknown_component' error at path 'component'
    public function validate(string $handle, string $variant, array $settings): ValidationResult
    {
        $component = $this->get($handle);
        if ($component === null) {
            return new ValidationResult([['path' => 'component', 'code' => 'unknown_component', 'message' => "No component '{$handle}'."]], null);
        }

        return SettingsValidator::validate($component, $variant, $settings, $this->registry);
    }
}
