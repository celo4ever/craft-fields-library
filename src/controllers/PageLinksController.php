<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\elements\Entry;
use craft\web\Controller;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\fields\TemplateField;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\services\PageLinks;
use yii\web\Response;

/**
 * The page actions (docs/specs/PAGE-TEMPLATES.md §4.6, decision 5): a new page from a template, Link, a template from a
 * page, and Detach. Each is a POST of the CP behind the permission «Link pages to templates», on a canonical page, and
 * answers the API envelope; the services\PageLinks action does the work in one transaction.
 *
 * @internal
 */
class PageLinksController extends Controller
{
    // Pre:  none
    // Post: returns the CP URL rules, pattern => route
    public static function cpUrlRules(): array
    {
        $templates = TemplatesController::API_ROUTE;
        $pages = ApiController::ROUTE_PREFIX . '/pages';

        return [
            "POST {$templates}/<uid:{uid}>/page" => 'fields-library/page-links/new-page',
            "POST {$pages}/<id:\d+>/link" => 'fields-library/page-links/link',
            "POST {$pages}/<id:\d+>/template" => 'fields-library/page-links/template',
            "POST {$pages}/<id:\d+>/detach" => 'fields-library/page-links/detach',
        ];
    }

    // Pre:  none
    // Post: returns null when the request may proceed, else ['status', 'body']: 403 'forbidden' without the permission;
    //       pure, so the gate is testable
    public static function gate(bool $hasPermission): ?array
    {
        return $hasPermission ? null : ApiEnvelope::error(403, PresetManager::E_FORBIDDEN, 'You need the “Link pages to templates” permission.');
    }

    // Pre:  none
    // Post: returns null when the user may create entries in the section, else ['status', 'body']: 403 'forbidden';
    //       pure, so the section gate is testable
    public static function sectionGate(bool $canCreateEntries, string $sectionName = ''): ?array
    {
        return $canCreateEntries ? null : self::sectionForbidden($sectionName);
    }

    // Pre:  none
    // Post: returns the 403 'forbidden' envelope for a section the user may not create entries in
    private static function sectionForbidden(string $sectionName = ''): array
    {
        $message = $sectionName !== ''
            ? "You need permission to create entries in “{$sectionName}”."
            : 'You need permission to create entries in that section.';

        return ApiEnvelope::error(403, PresetManager::E_FORBIDDEN, $message);
    }

    // Pre:  Craft's checks (login, CP access, CSRF) ran in parent::beforeAction()
    // Post: an action runs only on a CP POST that gate() lets through; else the response holds the envelope
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        $this->requirePostRequest();
        $gate = self::gate(Craft::$app->getUser()->checkPermission(TemplateField::PERMISSION));
        if ($gate !== null) {
            $this->envelope($gate);

            return false;
        }

        return true;
    }

    // Pre:  $uid comes from the route; the body may hold 'section' (a section id)
    // Post: answers the new page's {id, cpEditUrl} (PageLinks::newPage()), or why not; 404 for an unknown template, 403
    //       when the user lacks createEntries:<sectionUid> for the section
    public function actionNewPage(string $uid): Response
    {
        $template = BaseFields::templatesService()->getManager()->byUid($uid);
        if ($template === null) {
            return $this->envelope(ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "No template {$uid}.", 'uid'));
        }
        $sections = PageLinks::pageSections();
        $requested = $this->request->getBodyParam('section');
        if ($requested !== null && $requested !== '') {
            $sectionId = (int) $requested;
            $sectionModel = Craft::$app->getEntries()->getSectionById($sectionId);
            if ($sectionModel !== null && in_array($sectionId, array_column($sections, 'id'), true)) {
                $gate = self::sectionGate(Craft::$app->getUser()->checkPermission("createEntries:{$sectionModel->uid}"), (string) $sectionModel->name);
                if ($gate !== null) {
                    return $this->envelope($gate);
                }
            }
        } else {
            $creatable = PageLinks::creatablePageSections();
            if ($sections !== [] && $creatable === []) {
                $only = count($sections) === 1 ? Craft::$app->getEntries()->getSectionById($sections[0]['id']) : null;

                return $this->envelope(self::sectionForbidden($only !== null ? (string) $only->name : ''));
            }
            $sectionId = count($creatable) === 1 ? $creatable[0]['id'] : 0;
        }

        return $this->answer(PageLinks::newPage($template, $sectionId));
    }

    // Pre:  $id comes from the route; the body holds 'template' (a template's uid)
    // Post: answers the page linked (PageLinks::link()), or why not
    public function actionLink(int $id): Response
    {
        $template = BaseFields::templatesService()->getManager()->byUid((string) $this->request->getBodyParam('template'));
        if ($template === null) {
            return $this->envelope(ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, 'There is no such template.', 'template'));
        }

        return $this->onPage($id, static fn (Entry $page): Outcome => PageLinks::link($page, $template));
    }

    // Pre:  $id comes from the route; the body may hold 'name'
    // Post: answers the page linked to its new template (PageLinks::templateFromPage()), or why not
    public function actionTemplate(int $id): Response
    {
        $name = (string) $this->request->getBodyParam('name', '');

        return $this->onPage($id, static fn (Entry $page): Outcome => PageLinks::templateFromPage($page, $name));
    }

    // Pre:  $id comes from the route
    // Post: answers the page freed (PageLinks::detach()), or why not
    public function actionDetach(int $id): Response
    {
        return $this->onPage($id, static fn (Entry $page): Outcome => PageLinks::detach($page));
    }

    // Pre:  $action runs a page action on a canonical page
    // Post: runs it on canonical page $id the user may save and answers it; 404 for no such page or one the user may not
    //       save
    private function onPage(int $id, \Closure $action): Response
    {
        $page = Entry::find()->id($id)->status(null)->drafts(false)->revisions(false)->one();
        $user = Craft::$app->getUser()->getIdentity();
        if (!$page instanceof Entry || $user === null || !Craft::$app->getElements()->canSave($page, $user) || PageLinks::pageOf($page) !== $page) {
            return $this->envelope(ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, 'There is no such page you may change.', 'id'));
        }

        return $this->answer($action($page));
    }

    // Pre:  $outcome is a page action's
    // Post: answers it: the page's {id, cpEditUrl} (or the template's {uid, name}) on success, with its warnings, else its
    //       errors
    private function answer(Outcome $outcome): Response
    {
        if (!$outcome->ok) {
            return $this->envelope(ApiEnvelope::fromOutcome($outcome));
        }
        $data = $outcome->data instanceof Entry
            ? ['id' => (int) $outcome->data->id, 'cpEditUrl' => $outcome->data->getCpEditUrl()]
            : ['uid' => $outcome->data->uid ?? null, 'name' => $outcome->data->name ?? null];

        return $this->envelope(['status' => 200, 'body' => ApiEnvelope::success($data, $outcome->warnings)]);
    }

    // Pre:  $result is ['status', 'body']
    // Post: returns the JSON response with that status
    private function envelope(array $result): Response
    {
        $response = $this->asJson($result['body']);
        $response->setStatusCode((int) $result['status']);

        return $response;
    }
}
