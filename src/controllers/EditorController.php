<?php

namespace celo4ever\fieldslibrary\controllers;

use craft\helpers\App;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use Craft;
use celo4ever\fieldslibrary\assetbundles\EditorAsset;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\render\Renderer;
use celo4ever\fieldslibrary\customise\CraftCustomisations;
use celo4ever\fieldslibrary\customise\Customisations;
use celo4ever\fieldslibrary\css\SafelistBuilder;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineApi;
use celo4ever\fieldslibrary\packages\structure\StructureBoot;
use celo4ever\fieldslibrary\render\editor\EditorBootstrap;
use celo4ever\fieldslibrary\services\Components;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * The CP page hosting the v2 preset editor (docs/specs/P4-CONTRACTS.md §7.1):
 * fields-library/presets/<component>/<uid> for a library component, and
 * fields-library/imports/<fileKey>/<component>/<uid> for one imported from Figma, in the Imports section as
 * its grid is (PresetsCpController::componentPath()); presets/<component>/<uid> of an imported component
 * redirects there. It renders src/templates/editor/editor.twig, a CP page whose content is the editor mount
 * point with the editor bootstrap (API1) inlined as data-boot JSON, plus the page's section context
 * (pageBoot()), so the first paint needs no request, and loads the editor build's 'editor' entry. The Vue
 * app (agent K) does the rest. Needs 'accessPlugin-fields-library'; read-only environments still open the
 * page (canEdit).
 *
 * @internal
 */
class EditorController extends Controller
{
    public const ROUTE_PREFIX = 'fields-library/presets';

    public const TEMPLATE = 'fields-library/editor/editor';

    // The editor build entry the page loads (EditorAsset, vite.editor.config.ts).
    public const ENTRY = 'editor';

    // Pre:  none
    // Post: returns the CP URL rules, pattern => route, for UrlManager::EVENT_REGISTER_CP_URL_RULES; the
    //       uid segment only matches a UUID, so <component>/new stays free under both prefixes
    public static function cpUrlRules(): array
    {
        $component = '<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>';
        $fileKey = '<fileKey:' . ImportCatalog::FILE_KEY_PATTERN . '>';

        return [
            'GET ' . self::ROUTE_PREFIX . "/{$component}/<uid:{uid}>" => 'fields-library/editor/edit',
            'GET ' . PresetsCpController::IMPORTS_PREFIX . "/{$fileKey}/{$component}/<uid:{uid}>" => 'fields-library/editor/edit',
        ];
    }

    // Pre:  Craft's checks (login, CP access) ran in parent::beforeAction()
    // Post: returns true only for a CP request by a user with the plugin access permission; throws
    //       otherwise
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        $this->requirePermission('accessPlugin-' . BaseFields::instance()->id);

        return true;
    }

    // Pre:  $component, $uid and, on an imported component's route, $fileKey come from the route
    // Post: returns the editor page of preset $uid in the component's section; presets/<component>/<uid> of
    //       an imported component redirects to its imports URL, the query kept
    //       (PresetsCpController::sectionRedirect()); 404 when the component is unknown, the uid names no
    //       preset of it, or the fileKey is not the one the component was imported from
    public function actionEdit(string $component, string $uid, ?string $fileKey = null): Response
    {
        $imports = $this->imports();
        $import = $imports->importOf($component);
        $redirect = PresetsCpController::sectionRedirect($component, $import, $fileKey, '/' . $uid);
        if ($redirect !== null) {
            return $this->redirect(UrlHelper::cpUrl($redirect, $this->request->getQueryParamsWithoutPath()));
        }
        $boot = EditorBootstrap::craft()->data($component, $uid) ?? throw new NotFoundHttpException("No {$component} preset {$uid}.");
        $assets = self::hasEntry() ? EditorAsset::registerEntry($this->getView(), self::ENTRY) : null;
        // The manifest is ComponentDefinition::toJsonValue(), an object, as the editor's JSON takes it. A layer variant's
        // preset (a popup) is listed apart: its crumb names the variant and opens its grid.
        $variant = (string) $boot['preset']['variant'];
        $variantDef = $boot['manifest']->variants->{$variant} ?? null;
        $layer = ($variantDef->layer ?? false) === true;
        $name = $layer ? (string) $variantDef->label : $boot['manifest']->name;
        $grid = PresetsCpController::componentPath($component, $import);
        $contextValue = $this->request->getQueryParam('context');
        $contextValue = is_string($contextValue) ? $contextValue : null;
        $slot = (string) $this->request->getQueryParam('slot', '');
        [$context, $contextNotice] = self::context($contextValue, $slot, $contextValue === null ? null : BaseFields::templatesService()->pageContext(
            BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine(),
        )->resolve($contextValue, $slot, $component, $uid));

        return $this->renderTemplate(self::TEMPLATE, [
            'title' => $boot['preset']['name'],
            'componentName' => $name,
            'componentUrl' => $layer ? UrlHelper::cpUrl($grid, ['variant' => $variant]) : UrlHelper::cpUrl($grid),
            'bootJson' => EditorBootstrap::encode(self::pageBoot(
                $boot,
                UrlHelper::cpUrl(PresetsCpController::IMPORTS_PREFIX),
                $imports->fileKeys(),
                self::lineOf($imports, $component, $import, Line::available()),
                self::brandNotice(self::brandWaiting($uid)),
                $import !== null && $boot['canEdit'] && Craft::$app->getUser()->getIsAdmin() ? self::formPlacement(Rebuild::craft(), $component, UrlHelper::cpUrl('utilities/migrations')) : null,
                Customisations::notice(CraftCustomisations::current()[$component] ?? null, (string) $boot['preset']['variant']),
                StructureBoot::of(
                    (string) (BaseFields::componentsService()->getLibrary()->dirs()[$component] ?? ''),
                    $boot['canEdit'] && Craft::$app->getUser()->getIsAdmin() && App::devMode(),
                    UrlHelper::cpUrl('utilities/migrations'),
                ),
                PresetsCpController::styleOrigins(BaseFields::presetsService()->getAll(), PresetsCpController::styleFiles($imports, LineApi::craft()->files())),
                $context,
                $contextNotice,
            )),
            'buildMissing' => $assets === null,
            'contentNotice' => DesignAccess::locked() ? DesignAccess::notice() : null,
            'importCrumbs' => PresetsCpController::cpImportCrumbs('preset', $import === null ? null : $imports->import($import), ['handle' => $component, 'name' => $name]),
        ]);
    }

    // Pre:  $boot is EditorBootstrap::data(); $importsUrl is the imports index's CP URL; $fileKeys maps every
    //       imported component's handle to its Figma file's key (ImportCatalog::fileKeys()); $line is lineOf()'s;
    //       $brandNotice is brandNotice()'s; $formPlacement is formPlacement()'s, or null where it is not offered;
    //       $customNotice is Customisations::notice()'s
    // Post: returns the editor page's data-boot payload: $boot with urls.imports and importedFrom
    //       ($fileKeys, a map), so the editor links every preset into its component's section, and line, the
    //       edited import's item on the import line (null for a library component or without the line), so its
    //       panel's Review tab reads and writes it, brandNotice, the notice of a preset that waits for its Brand
    //       (null when it does not), formPlacement, which the panel's «Form» section reads, and customNotice, what
    //       renders the preset in the site's code instead of or around its component's own template (null when nothing
    //       does),
    //       structure, what Structure mode starts from (StructureBoot::of(), null where it is not offered), and
    //       styleOrigins, the Figma file of each style preset an import made (PresetsCpController::styleOrigins(), a map),
    //       which the style picker groups by, and context, the page the preview draws around the preset (context(), null
    //       for none) with contextNotice, why a context the address names was not opened (null when none was or it
    //       opened); the API bootstrap (GET api/editor/bootstrap) has none of them, and the editor reads a missing one
    //       as no import
    public static function pageBoot(array $boot, string $importsUrl, array $fileKeys, ?array $line = null, ?string $brandNotice = null, ?array $formPlacement = null, ?string $customNotice = null, ?array $structure = null, array $styleOrigins = [], ?array $context = null, ?string $contextNotice = null): array
    {
        $boot['urls']['imports'] = $importsUrl;
        $boot['importedFrom'] = (object) $fileKeys;
        $boot['line'] = $line;
        $boot['brandNotice'] = $brandNotice;
        $boot['formPlacement'] = $formPlacement;
        $boot['customNotice'] = $customNotice;
        $boot['structure'] = $structure;
        $boot['styleOrigins'] = (object) $styleOrigins;
        $boot['context'] = $context;
        $boot['contextNotice'] = $contextNotice;

        return $boot;
    }

    // Pre:  $resolved is PageContext::resolve()'s for the address's context $value and $slot, or null
    // Post: returns [context, contextNotice] for pageBoot(): {value, kind, id, slot, label} of a context that resolved;
    //       none and no notice without a context; none and a notice for one that did not resolve
    public static function context(?string $value, string $slot, ?array $resolved): array
    {
        if ($value === null || $value === '') {
            return [null, null];
        }
        if ($resolved === null) {
            return [null, 'The page or template in the address doesn\'t show this preset at that place, so the preview shows the preset alone.'];
        }

        return [['value' => $value, 'kind' => $resolved['kind'], 'id' => (string) $resolved['id'], 'slot' => $slot, 'label' => $resolved['label']], null];
    }

    // Pre:  $component is an imported component; the user may change it (an admin, admin changes allowed)
    // Post: returns what the panel's «Form» section needs (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2): the
    //       form's place, {node, place} or null, the containers that may hold it, and the Migrations utility's URL,
    //       where the person applies the migration a change writes; null when the import has no plan to read them from
    public static function formPlacement(Rebuild $rebuild, string $component, string $migrationsUrl): ?array
    {
        $places = $rebuild->formPlaces($component);

        return $places === [] ? null : ['form' => $rebuild->formOf($component), 'places' => $places, 'migrationsUrl' => $migrationsUrl];
    }

    // Pre:  a running plugin
    // Post: returns why stored preset $uid waits for its Brand, the rule css/export and presets/install follow
    //       (Presets::brandWaiting()) asked with its nodes' compile errors; null when it does not wait or is gone
    private static function brandWaiting(string $uid): ?string
    {
        $presets = BaseFields::presetsService();
        $preset = $presets->getManager()->byUid($uid);

        return $preset === null ? null : (new SafelistBuilder(BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine()))->waiting($preset, $presets->brandWaiting());
    }

    // Pre:  $reason is why the edited preset waits for its Brand (brandWaiting()), or null
    // Post: returns the notice the editor opens with: what it means for the preset and how to bring its Brand back
    //       (docs/specs/P4-BRAND.md §9); null when it does not wait
    public static function brandNotice(?string $reason): ?string
    {
        return $reason === null ? null : "This preset's Brand is not active: {$reason} It draws with the Brand's tokens of the names it uses, without any the Brand lacks (and a save is refused while it uses one), until its Brand is loaded again (a Brand file of it on the Brand page, or its Figma file through figma/foundations).";
    }

    // Pre:  $import is the Figma file component $component was imported from (ImportCatalog::importOf()), or null;
    //       $available says whether the line's tables exist; $cpUrl(path), when given, returns a CP path's URL
    //       (UrlHelper::cpUrl() by default)
    // Post: returns the import's item on the line, {fileKey, nodeId (its Figma set), handle, review (its review
    //       page's CP URL)}, for the editor's Review tab (docs/figma/ASSEMBLY-LINE.md §7, §9.27); null for a
    //       library component, a lock that names no node, or without the line's tables
    public static function lineOf(ImportCatalog $imports, string $component, ?string $import, bool $available, ?\Closure $cpUrl = null): ?array
    {
        $cpUrl ??= static fn (string $path): string => UrlHelper::cpUrl($path);
        $nodeId = $import === null ? null : ($imports->sourceOf($component)['nodeId'] ?? null);
        if (!$available || !is_string($nodeId) || $nodeId === '') {
            return null;
        }

        return [
            'fileKey' => $import,
            'nodeId' => $nodeId,
            'handle' => $component,
            'review' => $cpUrl(PresetsCpController::reviewPath($import, $component, $nodeId)),
        ];
    }

    // Pre:  the Components service is registered under Components::SERVICE_ID
    // Post: returns the import catalogue of this request's components (Components::getImports())
    private function imports(): ImportCatalog
    {
        return BaseFields::componentsService()->getImports();
    }

    // Pre:  none
    // Post: returns true when the editor build holds the page entry (src/assetbundles/editor/editor.js);
    //       without it the page renders the mount point and a notice instead of failing to publish
    public static function hasEntry(): bool
    {
        return is_file(dirname(__DIR__) . '/assetbundles/editor/' . self::ENTRY . '.js');
    }
}
