<?php

namespace celo4ever\fieldslibrary\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\elements\Entry;
use craft\helpers\Html;
use craft\helpers\Template;
use craft\helpers\UrlHelper;
use craft\web\View;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\controllers\TemplatesController;
use celo4ever\fieldslibrary\render\resolvers\SectionsResolver;
use celo4ever\fieldslibrary\services\PageLinks;
use celo4ever\fieldslibrary\templates\LinkLock;
use GraphQL\Type\Definition\Type;
use yii\db\Schema;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * The page template a page follows (docs/specs/PAGE-TEMPLATES.md §4.6): a template's uid, or nothing for a free page. A
 * linked page's Sections and blocks name the slots they fill in their preset fields (templates\TemplateSlots), so the
 * page draws the template's presets and its editors write its content only. The value changes only through the plugin's
 * page actions, never through the entry form.
 */
class TemplateField extends Field
{
    public const HANDLE = 'fl_page_template';

    public const UID = '74f4ae4f-84de-4b9b-b51d-c406f961649b';

    // The field's place in the page entry type's layout (install\PageTemplateUpgrade).
    public const ELEMENT_UID = 'adc0ce76-e912-4736-a326-dea2048de5af';

    // Who links, detaches and makes a page from a template (decision 5): admins hold every permission.
    public const PERMISSION = 'fields-library-linkPages';

    private const INPUT_TEMPLATE = 'fields-library/_components/fieldtypes/TemplateField/input';

    // A link inside these sentences is underlined, not told by its colour alone (WCAG 1.4.1, axe link-in-text-block).
    public const LINKS_CSS = '.fl-page-template__state a, .fl-preset-linked a { text-decoration: underline; }';

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    // Pre:  none
    // Post: returns the field type's name in the CP
    public static function displayName(): string
    {
        return Craft::t('fields-library', 'Page template');
    }

    // Pre:  none
    // Post: returns the field type's CP icon
    public static function icon(): string
    {
        return 'layer-group';
    }

    // Pre:  none
    // Post: returns the PHP type of a normalized value
    public static function phpType(): string
    {
        return 'string|null';
    }

    // Pre:  none
    // Post: returns the content type: a short string (a template's uid)
    public static function dbType(): string
    {
        return Schema::TYPE_STRING;
    }

    // Pre:  none
    // Post: returns the Project Config item of the kit's field, which install\PageTemplateUpgrade writes and the install
    //       bundle carries: not translatable, so every site of a page follows the same template
    public static function configItem(): array
    {
        return [
            'columnSuffix' => null,
            'handle' => self::HANDLE,
            'instructions' => 'The page template this page follows. A linked page draws the template\'s presets, and its editors write its content.',
            'name' => 'Template',
            'searchable' => false,
            'translationKeyFormat' => null,
            'translationMethod' => 'none',
            'type' => self::class,
        ];
    }

    // Pre:  none
    // Post: returns the template's uid as a string, or null for anything else
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return is_string($value) && preg_match(self::UUID, trim($value)) === 1 ? trim($value) : null;
    }

    // Pre:  CP request
    // Post: returns what the page follows, posting nothing: «Free», or «Linked to <name>» with a link to the template's
    //       page (its uid when the template is gone); with the permission, on a saved page, the page actions: Detach a
    //       linked page; Link a free one to a template its Sections and blocks fit, or make a template from it where admin
    //       changes are allowed
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $uid = $this->normalizeValue($value, $element);
        $page = $element instanceof Entry ? ($element->getIsDraft() || $element->getIsRevision() ? $element->getCanonical() : $element) : null;
        $actions = $page?->id !== null && Craft::$app->getUser()->checkPermission(self::PERMISSION);
        if ($actions) {
            Craft::$app->getView()->registerJs((string) file_get_contents(dirname(__DIR__) . '/templates/_components/fieldtypes/TemplateField/actions.js'), View::POS_END, 'fl-page-template-actions');
        }
        Craft::$app->getView()->registerCss(self::LINKS_CSS, [], 'fl-page-template-links');
        if ($uid !== null) {
            $modules = (string) (BaseFields::componentsService()->getLibrary()->get('section')?->props()['modules']['source'] ?? '');
            Craft::$app->getView()->registerCss(self::lockedCss([SectionsResolver::SECTIONS_FIELD, $modules]), [], 'fl-page-template-locked');
        }
        $id = (int) ($page->id ?? 0);

        return Craft::$app->getView()->renderTemplate(self::INPUT_TEMPLATE, [
            'state' => $uid === null ? 'free' : 'linked',
            'message' => Template::raw($this->message($uid)),
            'page' => $actions ? $id : null,
            'actions' => $actions,
            'fitting' => $actions && $uid === null && $page instanceof Entry ? PageLinks::fitting($page) : [],
            'canMakeTemplate' => DesignAccess::allowed(),
            'title' => (string) ($page->title ?? ''),
            'urls' => [
                'link' => UrlHelper::cpUrl(ApiController::ROUTE_PREFIX . "/pages/{$id}/link"),
                'template' => UrlHelper::cpUrl(ApiController::ROUTE_PREFIX . "/pages/{$id}/template"),
                'detach' => UrlHelper::cpUrl(ApiController::ROUTE_PREFIX . "/pages/{$id}/detach"),
            ],
        ], View::TEMPLATE_MODE_CP);
    }

    // Pre:  $fields are the handles of the Sections and modules Matrix fields
    // Post: returns the style a linked page's editor takes (decision 2): in each of those fields, whichever view mode it
    //       uses, its own New buttons, drag handles and, in blocks view, each block's action menu are hidden, since the
    //       server refuses what they do (services\PageLinks); Craft cannot hide them per page. Every selector is anchored
    //       at the field with child combinators, so the lists a block holds (a Features block's items) stay editable
    public static function lockedCss(array $fields): string
    {
        $selectors = [];
        foreach (array_filter($fields) as $field) {
            $at = "[data-attribute=\"{$field}\"] > .input";
            $selectors[] = "{$at} > * > .nested-element-cards > .flex-inline";
            $selectors[] = "{$at} > * > .nested-element-cards > .elements > li > .card .move-btn";
            $selectors[] = "{$at} > .matrix-field > .buttons";
            $selectors[] = "{$at} > .matrix-field > .blocks > .matrixblock > .actions > .move-btn";
            $selectors[] = "{$at} > .matrix-field > .blocks > .matrixblock > .actions > .action-btn";
        }

        return implode(",\n", $selectors) . " {\n  display: none !important;\n}";
    }

    // Pre:  $uid is a normalized value
    // Post: returns the sentence the input opens with (HTML): Free, or Linked to the template's page
    private function message(?string $uid): string
    {
        if ($uid === null) {
            return Html::encode(Craft::t('fields-library', 'Free: this page\'s Sections and presets are its own.'));
        }
        $template = BaseFields::templatesService()->getManager()->byUid($uid);
        $name = $template === null
            ? Html::encode(Craft::t('fields-library', 'Missing template ({uid})', ['uid' => $uid]))
            : Html::a(Html::encode($template->name), UrlHelper::cpUrl(TemplatesController::PAGE_ROUTE . '/' . $uid));

        return Craft::t('fields-library', 'Linked to {template}: its Sections and presets follow the template, and you write the content.', ['template' => $name]);
    }

    // Pre:  $element is about to be saved
    // Post: keeps the stored value whatever the request sent: it changes only through the page actions or Craft's copies
    //       (LinkLock::templateValue()); the stored value is read only when the request changed the field
    public function beforeElementSave(ElementInterface $element, bool $isNew): bool
    {
        $handle = (string) $this->handle;
        if (!LinkLock::acting() && $element->duplicateOf === null && $element->isFieldDirty($handle)) {
            $new = $element->getFieldValue($handle);
            $kept = LinkLock::templateValue($new, $isNew ? null : PageLinks::storedValue($element, $handle), false);
            if ($kept !== $new) {
                $element->setFieldValue($handle, $kept);
            }
        }

        return parent::beforeElementSave($element, $isNew);
    }

    // Pre:  none
    // Post: returns the read-only view: what the page follows, with no action
    public function getStaticHtml(mixed $value, ElementInterface $element): string
    {
        $uid = $this->normalizeValue($value, $element);

        return Html::tag('p', $this->message($uid), ['data-fl-page-template' => $uid ?? 'free']);
    }

    // Pre:  none
    // Post: returns the GraphQL definition: a String holding the template's uid, or null for a free page
    public function getContentGqlType(): Type|array
    {
        return Type::string();
    }
}
