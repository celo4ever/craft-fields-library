<?php

namespace celo4ever\fieldslibrary\render\editor;

use Craft;
use craft\helpers\UrlHelper;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\controllers\PreviewController;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\ComponentCatalog;
use celo4ever\fieldslibrary\presets\ComponentView;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\services\Reviews;

// The editor bootstrap (P4-CONTRACTS §2, API1): everything the v2 editor needs for its first paint, built
// once for GET api/editor/bootstrap and for the data-boot JSON the CP editor page inlines.
// - registry: the data of GET api/controls (with its 'display'); display: the same display again, at the
//   top level, as API1 lists it;
// - manifest: the data of GET api/components/<c>;
// - presets: the component's presets as GET api/presets?component=<c> returns them, each with 'version'
//   (API6); preset: the one asked for;
// - refPresets: component => presets, for every component a node styleRef or a manifest ref points at
//   (style pickers, the default style of defaultStyle nodes, the card picker); refRoots: the same components =>
//   variant => the id of its root node, the style node the instant preview reads as StyleRefs::load() does;
// - brand: {vars, fonts} (BrandVars); canEdit (allowAdminChanges); urls; the CSRF token; version;
// - forms: for a component with a form sample, the forms its preview may show, [{handle, name}] in the forms plugin's
//   order (none without a forms plugin), so Preview content offers them.
// Pure over its collaborators; craft() wires the Craft ones.
/** @internal */
final class EditorBootstrap
{
    // Version of this payload's shape.
    public const VERSION = 1;

    // Pre:  $brand returns ['vars' => '--fl-*' => value, 'fonts' => list]; $urls holds api, preview, cp
    //       and assetsModal; $csrf holds 'name' and 'token'; $review maps a preset to its review payload
    //       (Reviews::payload) or null; $forms returns the forms plugin's forms, handle => name (FormProvider::forms())
    // Post: the builder is ready; nothing is read until build()
    public function __construct(
        private readonly PresetManager $manager,
        private readonly \Closure $brand,
        private readonly array $urls,
        private readonly array $csrf,
        private readonly ?\Closure $review = null,
        private readonly ?\Closure $forms = null,
    ) {
    }

    // Pre:  the Craft application is bootstrapped with the plugin installed, in a web request
    // Post: returns a builder over the Presets service, the brand (BrandVars::current()), the CP URLs
    //       of the API, the preview and the plugin, the element-selector modal action, the request's
    //       CSRF token, the preset's review (Reviews) and the site's forms plugin (services\Forms)
    public static function craft(): self
    {
        $presets = BaseFields::presetsService();
        $request = Craft::$app->getRequest();
        if (!$request instanceof \craft\web\Request) {
            throw new \LogicException('The editor bootstrap needs a web request.');
        }

        return new self(
            $presets->getManager(),
            static fn (): array => BrandVars::current(),
            [
                'api' => UrlHelper::cpUrl(ApiController::ROUTE_PREFIX),
                'preview' => UrlHelper::cpUrl(PreviewController::ROUTE_PREFIX),
                'cp' => UrlHelper::cpUrl('fields-library'),
                'assetsModal' => UrlHelper::actionUrl('element-selector-modals/body'),
            ],
            ['name' => $request->csrfParam, 'token' => $request->getCsrfToken()],
            static fn (Preset $preset): ?array => ($row = Reviews::craft()->rowFor($preset->uid)) === null ? null : Reviews::payload($row, $preset),
            static fn (): array => BaseFields::formsService()->getProvider()?->forms() ?? [],
        );
    }

    // Pre:  none
    // Post: returns the bootstrap of $component (and of preset $presetUid when given) as a JSON value whose
    //       maps are \stdClass; refuses with 'unknown_component' at 'component' for an unknown component and
    //       'not_found' at 'preset' for a uid that names no preset of the component
    public function build(string $component, ?string $presetUid = null): Outcome
    {
        $catalog = $this->manager->catalog();
        $view = $catalog->component($component);
        if ($view === null) {
            return Outcome::failure([ValidationOutcome::error('component', PresetManager::E_UNKNOWN_COMPONENT, "Unknown component '{$component}'.")]);
        }
        $preset = null;
        if ($presetUid !== null) {
            $preset = $this->manager->byUid($presetUid);
            if ($preset === null || $preset->component !== $component) {
                return Outcome::failure([ValidationOutcome::error('preset', PresetManager::E_NOT_FOUND, "Component '{$component}' has no preset {$presetUid}.")]);
            }
        }

        $registry = $catalog->registry()->toJsonValue();
        $referenced = self::referenced($view);
        $brand = ($this->brand)();
        $data = [
            'registry' => $registry,
            'display' => $registry->display ?? null,
            'manifest' => $view->manifestJson(),
            'presets' => $this->presetList($component),
            'refPresets' => $this->refPresets($referenced),
            'refRoots' => self::refRoots($catalog, $referenced),
            'brand' => [
                'vars' => (object) ($brand['vars'] ?? []),
                'fonts' => array_values($brand['fonts'] ?? []),
            ],
            'canEdit' => $this->manager->canEdit(),
            'urls' => $this->urls,
            'csrfTokenName' => (string) ($this->csrf['name'] ?? ''),
            'csrfToken' => (string) ($this->csrf['token'] ?? ''),
            'version' => self::VERSION,
        ];
        if (in_array(ManifestLoader::SAMPLE_FORM, array_column($view->samples, 'kind'), true)) {
            $data['forms'] = $this->formList();
        }
        if ($preset !== null) {
            $data['preset'] = PresetVersion::payload($preset);
            $data['review'] = $this->review !== null ? ($this->review)($preset) : null;
        }

        return Outcome::success($data);
    }

    // Pre:  none
    // Post: returns the data of a successful build(), or null when build() refuses
    public function data(string $component, ?string $presetUid = null): ?array
    {
        $outcome = $this->build($component, $presetUid);

        return $outcome->ok ? $outcome->data : null;
    }

    // Pre:  $data is build()'s data
    // Post: returns it as JSON text (ApiEnvelope::JSON_FLAGS), for the editor page's data-boot attribute
    public static function encode(array $data): string
    {
        return json_encode($data, ApiEnvelope::JSON_FLAGS | JSON_THROW_ON_ERROR);
    }

    // Pre:  none
    // Post: returns the forms plugin's forms as [{handle, name}], in its order; [] without one
    private function formList(): array
    {
        $forms = $this->forms !== null ? ($this->forms)() : [];

        return array_map(static fn (int|string $handle, string $name): array => ['handle' => (string) $handle, 'name' => $name], array_keys($forms), $forms);
    }

    // Pre:  none
    // Post: returns the payloads (with version) of $component's presets, in API order
    private function presetList(string $component): array
    {
        return array_map(PresetVersion::payload(...), $this->manager->all($component));
    }

    // Pre:  $view is a loaded component
    // Post: returns the handles of every component its nodes' styleRef (any variant) or its refs name, in
    //       first-seen order
    private static function referenced(ComponentView $view): array
    {
        $components = [];
        foreach ($view->variantNames() as $variant) {
            foreach ($view->nodes($variant) as $node) {
                foreach (is_array($node['styleRef'] ?? null) ? $node['styleRef'] : [] as $handle) {
                    $components[(string) $handle] = true;
                }
            }
        }
        foreach ($view->refs as $ref) {
            if (is_string($ref['component'] ?? null)) {
                $components[$ref['component']] = true;
            }
        }

        return array_map('strval', array_keys($components));
    }

    // Pre:  $components are component handles (referenced())
    // Post: returns component => preset payloads for each of $components, in their order, as a \stdClass
    private function refPresets(array $components): \stdClass
    {
        $refPresets = new \stdClass();
        foreach ($components as $handle) {
            $refPresets->{$handle} = array_map(PresetVersion::payload(...), array_values(array_filter(
                $this->manager->all($handle),
                static fn (Preset $preset): bool => $preset->component === $handle,
            )));
        }

        return $refPresets;
    }

    // Pre:  $components are component handles (referenced())
    // Post: returns component => variant => the id of the variant's root node (its first in pre-order), for each
    //       of $components the catalog knows, its variants in manifest order and those without nodes left out, as a
    //       \stdClass of \stdClass
    private static function refRoots(ComponentCatalog $catalog, array $components): \stdClass
    {
        $roots = new \stdClass();
        foreach ($components as $handle) {
            $view = $catalog->component($handle);
            if ($view === null) {
                continue;
            }
            $variants = new \stdClass();
            foreach ($view->variantNames() as $variant) {
                $root = $view->nodeIds($variant)[0] ?? null;
                if ($root !== null) {
                    $variants->{$variant} = $root;
                }
            }
            $roots->{$handle} = $variants;
        }

        return $roots;
    }
}
