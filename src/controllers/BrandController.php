<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use celo4ever\fieldslibrary\assetbundles\EditorAsset;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\MotionSample;
use celo4ever\fieldslibrary\css\SafelistBuilder;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\render\Renderer;
use celo4ever\fieldslibrary\richtext\RichTextFields;
use yii\web\Response;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * Brand v2 in the CP (docs/specs/P4-BRAND.md §7, P4-CONTRACTS §8): the Vue Brand page and its JSON API.
 * - GET fields-library/brand-v2 (wave 3: fields-library/brand and fields-library/brand/edit): the page, a CP
 *   page whose content is the mount point with the boot data inlined as data-boot JSON, loading the editor
 *   build's 'brand' entry;
 * - GET fields-library/api/brand: {brand, version, canEdit, assets};
 * - POST fields-library/api/brand: {brand, expectedVersion?}, refused with 403 'read_only' while
 *   allowAdminChanges is false;
 * - GET fields-library/api/brand/file: the Brand file of the stored Brand (brand\BrandFile, §9), which the page
 *   downloads;
 * - POST fields-library/api/brand/load: {file, dryRun?, expectedVersion?}, a Brand file loaded (Brand::loadFile()):
 *   with dryRun what it changes, else the Brand it makes; refused as a save is;
 * - GET fields-library/api/brand/motion-sample: {name, host, links, headline}, the texts of the Motion tab's mock of
 *   the site (brand\MotionSample).
 * Every action needs 'accessPlugin-fields-library'; the API answers the P2 envelope, errors included.
 *
 * @internal
 */
class BrandController extends Controller
{
    use EnvelopeResponses;

    public const PAGE_ROUTE = 'fields-library/brand-v2';

    public const API_ROUTE = ApiController::ROUTE_PREFIX . '/brand';

    public const TEMPLATE = 'fields-library/brand/index';

    // The editor build entry the page loads (EditorAsset, vite.editor.config.ts).
    public const ENTRY = 'brand';

    // Pre:  none
    // Post: returns the CP URL rules, pattern => route: the API, plus the page at PAGE_ROUTE, or, with
    //       $switched (wave 3), at fields-library/brand and at fields-library/brand/edit, the page's earlier URL
    public static function cpUrlRules(bool $switched = false): array
    {
        $rules = [
            'GET ' . self::API_ROUTE => 'fields-library/brand/get',
            'POST ' . self::API_ROUTE => 'fields-library/brand/save',
            'GET ' . self::API_ROUTE . '/file' => 'fields-library/brand/file',
            'POST ' . self::API_ROUTE . '/load' => 'fields-library/brand/load',
            'GET ' . self::API_ROUTE . '/figma' => 'fields-library/brand/figma',
            'POST ' . self::API_ROUTE . '/figma' => 'fields-library/brand/apply-figma',
            'GET ' . self::API_ROUTE . '/motion-sample' => 'fields-library/brand/motion-sample',
        ];
        $pages = $switched ? ['fields-library/brand', 'fields-library/brand/edit'] : [self::PAGE_ROUTE];
        foreach ($pages as $page) {
            $rules["GET {$page}"] = 'fields-library/brand/index';
        }

        return $rules;
    }

    // Pre:  $actionId is an API action id (get, save, file, load, figma, apply-figma, motion-sample); $isPost says whether the
    //       request is a POST
    // Post: returns null when an API request may proceed, else ['status', 'body']: 403 'forbidden' without the
    //       permission, 405 'method_not_allowed' for 'save', 'load' or 'apply-figma' without POST; pure, so the gate
    //       is testable
    public static function gate(string $actionId, bool $isPost, bool $hasPermission): ?array
    {
        if (!$hasPermission) {
            return ApiEnvelope::error(403, PresetManager::E_FORBIDDEN, 'You need the “' . ApiEnvelope::PERMISSION . '” permission.');
        }
        if (in_array($actionId, ['save', 'load', 'apply-figma'], true) && !$isPost) {
            return ApiEnvelope::error(405, ApiEnvelope::E_METHOD, "The '{$actionId}' endpoint only accepts POST.");
        }

        return null;
    }

    // Pre:  Craft's checks (login, CP access, CSRF on POST) ran in parent::beforeAction()
    // Post: the page requires a CP request and the permission (throwing otherwise); an API action runs only
    //       when gate() lets it, else the response holds the envelope and false is returned
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        if ($action->id === 'index') {
            $this->requirePermission(ApiEnvelope::PERMISSION);

            return true;
        }
        $gate = self::gate($action->id, $this->request->getIsPost(), Craft::$app->getUser()->checkPermission(ApiEnvelope::PERMISSION))
            ?? ApiEnvelope::unlicensed($action->id, $this->request->getIsPost(), DesignAccess::locked() ? DesignAccess::reason() : null, []);
        if ($gate !== null) {
            $this->envelope($gate);

            return false;
        }

        return true;
    }

    // Pre:  none
    // Post: returns the Brand page: the CP layout with the mount point and the boot data (page()), the
    //       'brand' entry registered when the editor build holds it
    public function actionIndex(): Response
    {
        $assets = self::hasEntry() ? EditorAsset::registerEntry($this->getView(), self::ENTRY) : null;

        return $this->renderTemplate(self::TEMPLATE, [
            'title' => Craft::t('fields-library', 'Brand Identity'),
            'bootJson' => json_encode($this->boot(), ApiEnvelope::JSON_FLAGS | JSON_THROW_ON_ERROR),
            'buildMissing' => $assets === null,
            'contentNotice' => DesignAccess::locked() ? DesignAccess::notice() : null,
        ]);
    }

    // Pre:  GET
    // Post: responds with Brand::data()
    public function actionGet(): Response
    {
        return $this->respond(static fn (Brand $brand): array => ApiEnvelope::fromOutcome(Outcome::success($brand->data())));
    }

    // Pre:  POST with a JSON body {brand, expectedVersion?}
    // Post: responds with Brand::save()'s outcome, or 400 'invalid_json' when the body does not decode
    public function actionSave(): Response
    {
        $raw = trim((string) $this->request->getRawBody());
        try {
            $body = $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $e->getMessage()));
        }

        return $this->respond(static fn (Brand $brand): array => ApiEnvelope::fromOutcome($brand->save($body)));
    }

    // Pre:  GET
    // Post: responds with the Brand file of the stored Brand (Brand::file()), named for the site and saved now
    public function actionFile(): Response
    {
        return $this->respond(static fn (Brand $brand): array => ApiEnvelope::fromOutcome(Outcome::success($brand->file(Craft::$app->getSystemName(), gmdate('Y-m-d\\TH:i:s\\Z')))));
    }

    // Pre:  POST with a JSON body {file, dryRun?, expectedVersion?}
    // Post: responds with Brand::loadFile()'s outcome, or 400 'invalid_json' when the body does not decode
    public function actionLoad(): Response
    {
        $raw = trim((string) $this->request->getRawBody());
        try {
            $body = $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $e->getMessage()));
        }

        return $this->respond(static fn (Brand $brand): array => ApiEnvelope::fromOutcome($brand->loadFile($body)));
    }

    // Pre:  GET
    // Post: responds with the «Figma» tab's view (Brand::figmaView())
    public function actionFigma(): Response
    {
        return $this->respond(static fn (Brand $brand): array => ApiEnvelope::fromOutcome(Outcome::success($brand->figmaView())));
    }

    // Pre:  GET
    // Post: responds with the Motion tab's mock texts (MotionSample::current()), the request's host the fallback host
    public function actionMotionSample(): Response
    {
        $host = $this->request->getHostName();

        return $this->respond(static fn (): array => ApiEnvelope::fromOutcome(Outcome::success(MotionSample::current($host))));
    }

    // Pre:  POST with a JSON body {choices, expectedVersion, exportStamp}
    // Post: responds with Brand::applyFigma()'s outcome, or 400 'invalid_json' when the body does not decode
    public function actionApplyFigma(): Response
    {
        $raw = trim((string) $this->request->getRawBody());
        try {
            $body = $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $e->getMessage()));
        }

        return $this->respond(static fn (Brand $brand): array => ApiEnvelope::fromOutcome($brand->applyFigma($body)));
    }

    // Pre:  none
    // Post: returns true when the editor build holds the page entry (src/assetbundles/editor/brand.js)
    public static function hasEntry(): bool
    {
        return is_file(dirname(__DIR__) . '/assetbundles/editor/' . self::ENTRY . '.js');
    }

    // Pre:  a CP web request
    // Post: returns the page boot data: Brand::data(), the URLs (api, preview, cp), the CSRF token, the
    //       Google families offered before "Custom…", every v2 preset {uid, component, handle, name, active} for
    //       the live component preview (PV9) and the contrast check (active is false for a preset that waits for its
    //       Brand, the presets css/export leaves out), and whether CKEditor is installed, whose «Styles» menu applies
    //       the text marks
    private function boot(): array
    {
        $presets = BaseFields::presetsService();
        $all = $presets->getAll();
        $waiting = (new SafelistBuilder(BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine()))->build($all, $presets->brandWaiting())['inactive'];

        return Brand::service()->data() + [
            'urls' => [
                'api' => UrlHelper::cpUrl(ApiController::ROUTE_PREFIX),
                'preview' => UrlHelper::cpUrl(PreviewController::ROUTE_PREFIX),
                'cp' => UrlHelper::cpUrl('fields-library'),
            ],
            'csrfTokenName' => $this->request->csrfParam,
            'csrfToken' => $this->request->getCsrfToken(),
            'googleFamilies' => BrandModel::GOOGLE_FAMILIES,
            'previewPresets' => array_map(static fn ($p): array => ['uid' => $p->uid, 'component' => $p->component, 'handle' => $p->handle, 'name' => $p->name, 'active' => !isset($waiting[$p->uid])], $all),
            'ckeditor' => RichTextFields::enabled(),
        ];
    }

    // Pre:  $action maps the Brand service to ['status', 'body']
    // Post: responds with its result; an uncaught error is logged and answered with a 500 envelope (the
    //       message only in devMode)
    private function respond(\Closure $action): Response
    {
        try {
            $result = $action(Brand::service());
        } catch (\Throwable $e) {
            $result = self::serverError($e);
        }

        return $this->envelope($result);
    }
}
