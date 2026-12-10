<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\render\AssetSource;
use celo4ever\fieldslibrary\render\PartialRenderer;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\templates\TemplateSlots;
use celo4ever\fieldslibrary\twig\FlExtension;
use celo4ever\fieldslibrary\twig\FlHelper;

/**
 * Builds the P3 renderer over the plugin's real components and registry, the shipped presets, in-memory
 * assets and a plain Twig environment, so render tests run on the host without Craft.
 */
final class RenderHarness
{
    public readonly RenderEngine $engine;

    public readonly TwigEngine $templates;

    // Pre:  $globals maps a global set handle => element; $svg maps an asset => inline SVG markup; $icons
    //       maps a site icon file name => its markup; $library, when given, replaces the plugin's components
    //       (a site package's, with $overrideDir holding its templates under _fl/); $imageTransforms maps an asset
    //       and a width to its transform URL, as CraftCollaborators::imageTransforms() does; $forms is the site's forms
    //       plugin (an ArrayFormProvider by default); $partials renders a block no component renders; $onFailure
    //       receives a site render's exception; $previewForms says whether a preview shows the plugin's real forms;
    //       $overridden(template) says whether the site overrides a component template (RenderEngine); $clock() the render
    //       time (clock() by default); $slots resolves slot values (TemplateSlots); $brand() the Brand model the image
    //       sizes read (BrandModel::defaults() by default)
    // Post: the harness renders with the given collaborators
    public function __construct(
        public readonly ShippedPresetSource $presets,
        public readonly AssetSource $assets,
        array $globals = [],
        ?\Closure $svg = null,
        array $listResolvers = [],
        bool $devMode = false,
        ?string $overrideDir = null,
        array $icons = [],
        ?ComponentLibrary $library = null,
        ?\Closure $imageTransforms = null,
        ?FormProvider $forms = null,
        ?PartialRenderer $partials = null,
        ?\Closure $onFailure = null,
        bool $previewForms = true,
        ?\Closure $addresses = null,
        ?\Closure $overridden = null,
        ?\Closure $clock = null,
        ?TemplateSlots $slots = null,
        ?\Closure $brand = null,
    ) {
        $engine = null;
        $helper = static function () use (&$engine): FlHelper {
            return new FlHelper(static function () use (&$engine): RenderEngine {
                return $engine;
            });
        };
        $this->templates = new TwigEngine([new FlExtension($helper)], $overrideDir);
        $reader = new SiteReader(
            static fn (string $handle): ?object => $globals[$handle] ?? null,
            $svg,
            self::registry()->system()['bgImage'],
            static fn (string $name): string => $icons[$name] ?? '',
            $imageTransforms,
            $addresses,
        );
        $engine = new RenderEngine($library ?? self::library(), $presets, $assets, $this->templates, $reader, $listResolvers, $devMode, $forms ?? new ArrayFormProvider(), $partials, $onFailure, $previewForms, $overridden, $clock ?? self::clock(), $slots, $brand ?? static fn (): array => BrandModel::defaults());
        $this->engine = $engine;
    }

    // Pre:  $options may hold any constructor argument by name
    // Post: returns a harness over the shipped presets and $options' collaborators
    public static function make(array $options = []): self
    {
        return new self(
            $options['presets'] ?? ShippedPresetSource::shipped(),
            $options['assets'] ?? new ArrayAssetSource(),
            $options['globals'] ?? [],
            $options['svg'] ?? null,
            $options['listResolvers'] ?? [],
            $options['devMode'] ?? false,
            $options['overrideDir'] ?? null,
            $options['icons'] ?? [],
            $options['library'] ?? null,
            $options['imageTransforms'] ?? null,
            $options['forms'] ?? null,
            $options['partials'] ?? null,
            $options['onFailure'] ?? null,
            $options['previewForms'] ?? true,
            $options['addresses'] ?? null,
            $options['overridden'] ?? null,
            $options['clock'] ?? null,
            $options['slots'] ?? null,
            $options['brand'] ?? null,
        );
    }

    // Pre:  none
    // Post: returns the fixed render time the tests count a date prop from, so a countdown renders the same every run
    public static function clock(): \Closure
    {
        return static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-11-26T10:00:00Z');
    }

    // Pre:  none
    // Post: returns the real control registry with the default token sets, built once
    public static function registry(): Registry
    {
        static $registry = null;

        return $registry ??= RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 3) . '/src/controls'), TokenSets::defaults());
    }

    // Pre:  none
    // Post: returns a fresh library of the plugin's shipped components over registry()
    public static function library(): ComponentLibrary
    {
        return new ComponentLibrary(self::registry(), ComponentLibrary::discover(dirname(__DIR__, 3) . '/src/components'));
    }
}
