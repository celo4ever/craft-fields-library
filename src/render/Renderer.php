<?php

namespace celo4ever\fieldslibrary\render;

use Craft;
use craft\base\Component;
use craft\base\ElementInterface;
use craft\events\RegisterTemplateRootsEvent;
use craft\helpers\App;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\services\Components;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\twig\FlExtension;
use celo4ever\fieldslibrary\twig\FlHelper;
use Twig\Markup;

/**
 * The P3 renderer service, plugin component 'render' (docs/specs/P3-CONTRACTS.md §2.1). It wires
 * RenderEngine to Craft: stored presets, assets, site-mode templates, global sets and the 'entries'
 * resolver. One engine per request, so every lookup is memoized for the request.
 *
 * @property-read RenderEngine $engine
 * @internal
 */
class Renderer extends Component
{
    /** Plugin component id this service is registered under. */
    public const SERVICE_ID = 'render';

    /** Key of the site template root that serves src/components (P3-CONTRACTS §1). */
    public const TEMPLATE_ROOT = RenderEngine::TEMPLATE_ROOT;

    /** The root a site template extends or includes a component's own template through, past its own override. */
    public const ORIGINAL_ROOT = '_fl-original';

    /** @var string Plugin component id of the manifest engine (services\Components). */
    public string $componentsServiceId = Components::SERVICE_ID;

    /** @var string Plugin component id of preset storage (services\Presets). */
    public string $presetsServiceId = Presets::SERVICE_ID;

    private ?RenderEngine $engine = null;

    // Pre:  the plugin's 'components' and 'presets' services are registered
    // Post: returns the request's engine, built once over the Craft collaborators
    public function getEngine(): RenderEngine
    {
        return $this->engine ??= $this->build($this->components()->getLibrary());
    }

    // Pre:  as getEngine(); $model is a Brand model
    // Post: returns a new engine over the same components and collaborators whose classes compile over the registry
    //       the site would have with $model as its Brand (Components::libraryFor()), so an import's check under its
    //       Figma file's values (FoundationsMerge::figmaValues()) writes the class of a token the stored Brand
    //       dropped; what a class draws is still the page's CSS, and a render a template nests through fl.* goes
    //       through getEngine()
    public function engineFor(array $model): RenderEngine
    {
        return $this->build($this->components()->libraryFor($model));
    }

    // Pre:  the plugin's 'components' service is registered
    // Post: returns it
    private function components(): Components
    {
        return BaseFields::instance()->service($this->componentsServiceId, Components::class);
    }

    // Pre:  the plugin's 'presets' service is registered; $library holds the components to render
    // Post: returns an engine over $library and the Craft collaborators
    private function build(ComponentLibrary $library): RenderEngine
    {
        $presets = BaseFields::instance()->service($this->presetsServiceId, Presets::class);
        // A Table of contents leaves out the Sections this engine draws as a layer (a popup).
        /** @var RenderEngine|null $engine */
        $engine = null;
        $isLayer = static function (object $section) use (&$engine): bool {
            return $engine instanceof RenderEngine && $engine->isLayer($section);
        };

        return $engine = new RenderEngine(
            $library,
            CraftCollaborators::presets($presets),
            CraftCollaborators::assets(),
            CraftCollaborators::templates(),
            CraftCollaborators::reader($library->registry()->system()['bgImage'] ?? ''),
            CraftCollaborators::listResolvers($isLayer),
            App::devMode(),
            BaseFields::formsService()->getProvider(),
            CraftCollaborators::partials(),
            static function (\Throwable $e, string $component): void {
                Craft::error("Fields Library could not render {$component}: {$e->getMessage()}", 'fields-library');
            },
            // A preview shows a real form only to the CP's editors and the console's tools: a site page that renders a
            // preset in preview mode (the guide's previews) shows the neutral form, which sends nothing.
            Craft::$app->getRequest()->getIsConsoleRequest() || Craft::$app->getRequest()->getIsCpRequest(),
            // A site file under templates/_fl/ (a wrap, an eject, a hand override) wins over the component's own.
            static fn (string $template): bool => is_file(Craft::$app->getPath()->getSiteTemplatesPath() . '/' . $template),
            slots: BaseFields::templatesService()->slots(),
        );
    }

    // Pre:  $block is a Matrix entry whose type is some manifest's craft.entryType
    // Post: returns it rendered in site mode; $options['preset'] (uid|Preset) overrides its preset field
    public function renderBlock(ElementInterface $block, array $options = []): Markup
    {
        return $this->getEngine()->renderBlock($block, $options);
    }

    // Pre:  $blocks yields Matrix entries (or is a query/collection of them)
    // Post: returns the concatenation of renderBlock(); unknown entry types are skipped (devMode: a comment)
    public function renderBlocks(?iterable $blocks, array $options = []): Markup
    {
        return $this->getEngine()->renderBlocks($blocks, $options);
    }

    // Pre:  $component is 'nav' or 'footer' (a manifest with craft.global)
    // Post: returns it rendered from its global set, its preset from the global field
    public function renderGlobal(string $component, array $options = []): Markup
    {
        return $this->getEngine()->renderGlobal($component, $options);
    }

    // Pre:  $options as RenderEngine::renderPreset()
    // Post: as RenderEngine::renderPreset()
    public function renderPreset(string $component, Preset|string|null $preset, array $options = []): Markup
    {
        return $this->getEngine()->renderPreset($component, $preset, $options);
    }

    // Pre:  none
    // Post: returns a Twig extension registering the 'fl' global; its helper reaches this service lazily
    public function createTwigExtension(): FlExtension
    {
        return new FlExtension(fn (): FlHelper => new FlHelper(fn (): RenderEngine => $this->getEngine()));
    }

    // Pre:  $event is View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS
    // Post: '_fl' resolves through every directory components are discovered in, the latest source first and the
    //       plugin's src/components last (TemplateRoots), so a site component's templates win over a shipped one of
    //       the same handle, as its manifest does; a site file under templates/_fl/ still wins over all of them,
    //       because Craft checks the site templates folder before registered roots. '_fl-original' resolves through
    //       the same directories, so a site file under templates/_fl/ can extend or include the template it replaces
    //       (P3-CONTRACTS §1)
    public static function registerSiteTemplateRoot(RegisterTemplateRootsEvent $event): void
    {
        $plugin = dirname(__DIR__) . '/components';
        $components = BaseFields::getInstance()?->get(Components::SERVICE_ID);
        $sources = $components instanceof Components ? $components->getLibrary()->sources() : [];
        $roots = TemplateRoots::for($plugin, $sources);
        $event->roots[self::TEMPLATE_ROOT] = $roots;
        $event->roots[self::ORIGINAL_ROOT] = $roots;
    }
}
