<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\elements\Entry;
use craft\helpers\Cp;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use celo4ever\fieldslibrary\assetbundles\EditorAsset;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\fields\TemplateField;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\services\PageLinks;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateApiActions;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * The page templates' CP pages (docs/specs/PAGE-TEMPLATES.md §4.3): the list at fields-library/templates and a template's
 * page at fields-library/templates/new and fields-library/templates/<uid>, each the 'templates' entry's mount point with
 * its boot data (boot()), the Brand page's pattern. And their API (§4.1), JSON envelopes like the presets':
 * - GET fields-library/api/templates: every template;
 * - GET fields-library/api/templates/<uid>: one template;
 * - POST fields-library/api/templates: create, or update with its uid and expectedVersion;
 * - POST fields-library/api/templates/validate: the template as it would be stored, writing nothing;
 * - POST fields-library/api/templates/<uid>/delete: remove it, with an optional expectedVersion.
 * Writes refuse while admin changes are off (TemplateManager).
 *
 * @internal
 */
class TemplatesController extends Controller
{
    use EnvelopeResponses;

    public const API_ROUTE = ApiController::ROUTE_PREFIX . '/templates';

    public const PAGE_ROUTE = 'fields-library/templates';

    public const TEMPLATE = 'fields-library/templates/index';

    // The editor build entry the pages load (EditorAsset, vite.editor.config.ts).
    public const ENTRY = 'templates';

    // Action ids that only answer POST.
    private const POST_ACTIONS = ['save', 'validate', 'delete'];

    // The CP pages' action ids, behind the plugin permission rather than gate().
    private const PAGE_ACTIONS = ['index', 'edit'];

    // Pre:  none
    // Post: returns the CP URL rules, pattern => route; literal segments come before the '<uid>' patterns
    public static function cpUrlRules(): array
    {
        $api = self::API_ROUTE;

        $page = self::PAGE_ROUTE;

        return [
            "GET {$page}" => 'fields-library/templates/index',
            "GET {$page}/new" => 'fields-library/templates/edit',
            "GET {$page}/<uid:{uid}>" => 'fields-library/templates/edit',
            "GET {$api}" => 'fields-library/templates/list',
            "POST {$api}" => 'fields-library/templates/save',
            "POST {$api}/validate" => 'fields-library/templates/validate',
            "GET {$api}/<uid:{uid}>" => 'fields-library/templates/view',
            "POST {$api}/<uid:{uid}>/delete" => 'fields-library/templates/delete',
        ];
    }

    // Pre:  $actionId is an action id of this controller; $isPost says whether the request is a POST
    // Post: returns null when the request may proceed, else ['status', 'body']: 403 'forbidden' without the plugin
    //       permission, 405 'method_not_allowed' for a POST action reached without POST; pure, so the gate is testable
    public static function gate(string $actionId, bool $isPost, bool $hasPermission): ?array
    {
        if (!$hasPermission) {
            return ApiEnvelope::error(403, PresetManager::E_FORBIDDEN, 'You need the “' . ApiEnvelope::PERMISSION . '” permission.');
        }
        if (in_array($actionId, self::POST_ACTIONS, true) && !$isPost) {
            return ApiEnvelope::error(405, ApiEnvelope::E_METHOD, "The '{$actionId}' endpoint only accepts POST.");
        }

        return null;
    }

    // Pre:  Craft's checks (login, CP access, CSRF on POST) ran in parent::beforeAction()
    // Post: a page needs a CP request and the permission (throwing otherwise); an API action runs only on a CP request
    //       that gate() lets through, else the response holds the envelope and false is returned
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        if (in_array($action->id, self::PAGE_ACTIONS, true)) {
            $this->requirePermission(ApiEnvelope::PERMISSION);

            return true;
        }
        $gate = self::gate($action->id, $this->request->getIsPost(), Craft::$app->getUser()->checkPermission(ApiEnvelope::PERMISSION))
            ?? ApiEnvelope::unlicensed($action->id, $this->request->getIsPost(), DesignAccess::locked() ? DesignAccess::reason() : null, ['validate']);
        if ($gate !== null) {
            $this->envelope($gate);

            return false;
        }

        return true;
    }

    // Pre:  none
    // Post: returns the templates list page
    public function actionIndex(): Response
    {
        return $this->page(Craft::t('fields-library', 'Page templates'), null, true);
    }

    // Pre:  $uid comes from the route, null for a new template
    // Post: returns the page of template $uid, or of a new one; 404 when $uid names no template
    public function actionEdit(?string $uid = null): Response
    {
        $template = $uid === null ? null : (BaseFields::templatesService()->getManager()->byUid($uid) ?? throw new NotFoundHttpException("No template {$uid}."));

        return $this->page($template === null ? Craft::t('fields-library', 'New page template') : $template->name, $template, false);
    }

    // Pre:  $components are the component definitions a site has; $defaultFor(handle) returns a component's default
    //       preset, or null
    // Post: returns the components a template composes from, by name: the Section {handle, name, icon} as 'section', and
    //       every component the modules engine renders (craft.engine 'modules') as 'modules', each with its default
    //       preset's uid ('defaultPreset', null when it has none)
    public static function components(array $components, \Closure $defaultFor): array
    {
        $view = static fn (ComponentDefinition $d): array => ['handle' => $d->handle(), 'name' => $d->name(), 'icon' => $d->icon(), 'defaultPreset' => $defaultFor($d->handle())?->uid];
        $modules = array_values(array_filter($components, static fn (ComponentDefinition $d): bool => ($d->craft()['engine'] ?? null) === 'modules'));
        usort($modules, static fn (ComponentDefinition $a, ComponentDefinition $b): int => strcasecmp($a->name(), $b->name()));
        $section = array_values(array_filter($components, static fn (ComponentDefinition $d): bool => $d->handle() === 'section'))[0] ?? null;

        return ['section' => $section === null ? null : $view($section), 'modules' => array_map($view, $modules)];
    }

    // Pre:  GET
    // Post: responds with every template
    public function actionList(): Response
    {
        return $this->respond(static fn (TemplateApiActions $api): array => $api->list());
    }

    // Pre:  GET
    // Post: responds with the template $uid names, or 404
    public function actionView(string $uid): Response
    {
        return $this->respond(static fn (TemplateApiActions $api): array => $api->view($uid));
    }

    // Pre:  POST with a JSON template, its uid and expectedVersion to update one
    // Post: responds with the stored template or the refusal
    public function actionSave(): Response
    {
        return $this->respondWithBody(static fn (TemplateApiActions $api, mixed $body): array => $api->save($body));
    }

    // Pre:  POST with a JSON template
    // Post: responds with the template as it would be stored, or its errors
    public function actionValidate(): Response
    {
        return $this->respondWithBody(static fn (TemplateApiActions $api, mixed $body): array => $api->validate($body));
    }

    // Pre:  POST with an optional JSON {expectedVersion}
    // Post: responds with the removed template or the refusal
    public function actionDelete(string $uid): Response
    {
        return $this->respondWithBody(static fn (TemplateApiActions $api, mixed $body): array => $api->delete($uid, $body));
    }

    // Pre:  $template is the template a template's page edits (null for a new one, or on the list page)
    // Post: returns a page: the CP layout with the mount point and the boot data (boot()), the 'templates' entry
    //       registered when the editor build holds it, Craft's read-only notice while templates are read-only
    private function page(string $title, ?Template $template, bool $list): Response
    {
        $assets = is_file(dirname(__DIR__) . '/assetbundles/editor/' . self::ENTRY . '.js') ? EditorAsset::registerEntry($this->getView(), self::ENTRY) : null;
        $canEdit = DesignAccess::allowed();

        return $this->renderTemplate(self::TEMPLATE, [
            'title' => $title,
            'list' => $list,
            'bootJson' => json_encode($this->boot($template, $list, $canEdit), ApiEnvelope::JSON_FLAGS | JSON_THROW_ON_ERROR),
            'buildMissing' => $assets === null,
            'readOnlyNotice' => $canEdit ? null : (DesignAccess::locked() ? DesignAccess::notice() : Cp::readOnlyNoticeHtml()),
        ]);
    }

    // Pre:  a CP web request
    // Post: returns the boot data: the page ('list' or 'edit'), canEdit, the URLs (api, preview, templates: the pages and
    //       the template previews under them), the CSRF token, the templates (list page) or the template (its page, null
    //       for a new one), and the components it composes from (components())
    private function boot(?Template $template, bool $list, bool $canEdit): array
    {
        $presets = BaseFields::presetsService();

        return [
            'page' => $list ? 'list' : 'edit',
            'canEdit' => $canEdit,
            'urls' => [
                'api' => UrlHelper::cpUrl(ApiController::ROUTE_PREFIX),
                'preview' => UrlHelper::cpUrl(PreviewController::ROUTE_PREFIX),
                'templates' => UrlHelper::cpUrl(self::PAGE_ROUTE),
                'presets' => UrlHelper::cpUrl(EditorController::ROUTE_PREFIX),
            ],
            'csrfTokenName' => $this->request->csrfParam,
            'csrfToken' => $this->request->getCsrfToken(),
            'templates' => $list ? array_map(static fn (Template $t): array => $t->toArray(), BaseFields::templatesService()->all()) : [],
            'template' => $template?->toArray(),
            // New page from template (PAGE-TEMPLATES.md §4.6): offered to the people who link pages, in the sections of pages
            // where they may create entries.
            'pages' => ['canLink' => Craft::$app->getUser()->checkPermission(TemplateField::PERMISSION), 'sections' => $list ? [] : PageLinks::creatablePageSections()],
            // The pages that follow the template, which its slot changes reach (PAGE-TEMPLATES.md §4.6, B2), filtered to
            // those the current user may view (SECURITY-PATTERNS §12).
            'linked' => $template === null ? [] : self::viewableLinked(PageLinks::linkedPages($template->uid, 50)),
            'linkedTotal' => $template === null ? 0 : PageLinks::linkedCount($template->uid),
            'components' => self::components(BaseFields::componentsService()->getLibrary()->all(), static fn (string $handle): ?Preset => $presets->defaultFor($handle)),
        ];
    }

    // Pre:  $pages are Entry objects; $canView(entry) returns whether the current user may view it (defaults to
    //       Elements::canView() for the current user when signed in)
    // Post: returns [{title, cpEditUrl}] for the pages the user may view, omitting any they may not
    public static function viewableLinked(array $pages, ?\Closure $canView = null): array
    {
        if ($canView === null) {
            $user = Craft::$app->getUser()->getIdentity();
            $canView = $user === null
                ? static fn (): bool => false
                : static fn (Entry $page): bool => Craft::$app->getElements()->canView($page, $user);
        }
        $linked = [];
        foreach ($pages as $page) {
            if ($canView($page)) {
                $linked[] = ['title' => (string) $page->title, 'cpEditUrl' => $page->getCpEditUrl()];
            }
        }

        return $linked;
    }

    // Pre:  none
    // Post: responds with $action's result over the service's actions, or 500 when it throws
    private function respond(\Closure $action): Response
    {
        try {
            $result = $action(new TemplateApiActions(BaseFields::templatesService()->getManager()));
        } catch (\Throwable $e) {
            $result = self::serverError($e);
        }

        return $this->envelope($result);
    }

    // Pre:  none
    // Post: as respond(), with the decoded JSON body (null when empty) as $action's second argument; 400 'invalid_json'
    //       when the body does not decode
    private function respondWithBody(\Closure $action): Response
    {
        $raw = trim((string) $this->request->getRawBody());
        try {
            $body = $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $e->getMessage()));
        }

        return $this->respond(static fn (TemplateApiActions $api): array => $action($api, $body));
    }
}
