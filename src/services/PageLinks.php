<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\base\ElementInterface;
use craft\base\NestedElementInterface;
use craft\behaviors\DraftBehavior;
use craft\elements\Entry;
use craft\errors\OperationAbortedException;
use craft\events\AuthorizationCheckEvent;
use craft\events\ConfigEvent;
use craft\events\ModelEvent;
use craft\fields\Matrix;
use craft\helpers\Console;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\models\EntryType;
use craft\models\Section;
use craft\web\Request as WebRequest;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\fields\TemplateField;
use celo4ever\fieldslibrary\install\PageTemplateUpgrade;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\render\Renderer;
use celo4ever\fieldslibrary\render\resolvers\SectionsResolver;
use celo4ever\fieldslibrary\templates\LinkCheck;
use celo4ever\fieldslibrary\templates\LinkLock;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateDiff;
use celo4ever\fieldslibrary\templates\TemplateFromPage;
use celo4ever\fieldslibrary\templates\TemplateSlots;
use yii\base\ActionEvent;
use yii\web\ForbiddenHttpException;

/**
 * Linked pages on Craft (docs/specs/PAGE-TEMPLATES.md §4.6, decision 2): which page an element belongs to and the
 * template it follows, what a page holds as templates\LinkCheck reads it, and the guards that keep a linked page's
 * Sections and blocks as its template has them, whatever a request sends: no block deleted, duplicated, copied, added or
 * moved, and no save of a page that no longer fills its template.
 *
 * @internal
 */
final class PageLinks
{
    // One template's Project Config path. Craft applies a deploy path by path, and gathers the nested changes of an add,
    // update or remove into one event at the handler's path, so the handler sees each changed template whole.
    public const HANDLER_PATH = Template::CONFIG_ROOT . '.{uid}';

    // Pre:  Craft is bootstrapped
    // Post: returns the page $element belongs to: the root of its owner chain, when it is an entry whose layout holds the
    //       Template field; null otherwise
    public static function pageOf(ElementInterface $element): ?Entry
    {
        $root = $element;
        for ($depth = 0; $depth < 8 && $root instanceof NestedElementInterface && ($owner = $root->getOwner()) !== null; $depth++) {
            $root = $owner;
        }

        return $root instanceof Entry && $root->getFieldLayout()?->getFieldByHandle(TemplateField::HANDLE) !== null ? $root : null;
    }

    // Pre:  Craft is bootstrapped
    // Post: returns the uid of the template $element's page follows, or null for a free page or no page
    public static function templateOf(ElementInterface $element): ?string
    {
        $value = self::pageOf($element)?->getFieldValue(TemplateField::HANDLE);

        return is_string($value) && $value !== '' ? $value : null;
    }

    // Pre:  Craft is bootstrapped
    // Post: returns the titles of the canonical pages that follow template $uid, in any status and site, up to 20
    public static function linkedTitles(string $uid): array
    {
        return array_map(static fn (Entry $page): string => (string) ($page->title ?? "#{$page->id}"), self::linkedPages($uid, 20));
    }

    // Pre:  Craft is bootstrapped
    // Post: returns the canonical pages that follow template $uid, in any status and site, each once (up to $limit)
    public static function linkedPages(string $uid, ?int $limit = null): array
    {
        if (Craft::$app->getFields()->getFieldByHandle(TemplateField::HANDLE) === null) {
            return [];
        }
        $query = Entry::find()->status(null)->site('*')->unique()->drafts(false)->revisions(false)->limit($limit);
        Craft::configure($query, [TemplateField::HANDLE => $uid]);

        return array_values($query->all());
    }

    // Pre:  Craft is bootstrapped
    // Post: returns how many canonical pages follow template $uid, as linkedPages() lists them
    public static function linkedCount(string $uid): int
    {
        if (Craft::$app->getFields()->getFieldByHandle(TemplateField::HANDLE) === null) {
            return 0;
        }
        $query = Entry::find()->status(null)->site('*')->unique()->drafts(false)->revisions(false);
        Craft::configure($query, [TemplateField::HANDLE => $uid]);

        return (int) $query->count();
    }

    // Pre:  Craft is bootstrapped; $element is saved
    // Post: returns the value its $handle field holds stored now, read afresh (drafts and disabled elements included)
    public static function storedValue(ElementInterface $element, string $handle): mixed
    {
        $stored = $element->id === null ? null : Craft::$app->getElements()->getElementById((int) $element->id, $element::class, $element->siteId, [
            'status' => null,
            'drafts' => null,
            'provisionalDrafts' => null,
            'revisions' => null,
        ]);

        return $stored?->getFieldValue($handle);
    }

    // Pre:  Craft is bootstrapped; $page is a page entry (the canonical page, or a draft of it)
    // Post: returns its Sections as LinkCheck reads them, disabled ones included, each Section and block saying whether
    //       it shows (enabled, and enabled on the page's site): [{value, enabled, modules: [{component, value, enabled}]}]
    public static function structure(Entry $page): array
    {
        $engine = BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine();
        $section = $engine->library()->get('section');
        if ($section === null || $page->getFieldLayout()?->getFieldByHandle(SectionsResolver::SECTIONS_FIELD) === null) {
            return [];
        }
        $sectionField = (string) $section->craft()['presetField'];
        $modulesField = (string) ($section->props()['modules']['source'] ?? '');
        $sections = [];
        foreach (self::blocks($page, SectionsResolver::SECTIONS_FIELD) as $block) {
            $modules = [];
            foreach (self::blocks($block, $modulesField) as $module) {
                $definition = $engine->componentForEntryType((string) $module->getType()->handle);
                $field = $definition?->craft()['presetField'];
                $modules[] = ['component' => $definition?->handle() ?? '', 'value' => $field === null ? null : $module->getFieldValue($field), 'enabled' => self::shows($module)];
            }
            $sections[] = ['value' => $block->getFieldValue($sectionField), 'enabled' => self::shows($block), 'modules' => $modules];
        }

        return $sections;
    }

    // Pre:  $block is a Section or a block of a page
    // Post: returns whether it shows: enabled, and enabled on its site
    private static function shows(Entry $block): bool
    {
        return $block->enabled && $block->getEnabledForSite() !== false;
    }

    // Pre:  $owner is an entry whose layout may hold the Matrix field $field
    // Post: returns the blocks it holds in $field, in order, disabled ones included, read afresh (a field value may be
    //       eager-loaded without them); none when its layout lacks the field
    private static function blocks(Entry $owner, string $field): array
    {
        $matrix = $owner->getFieldLayout()?->getFieldByHandle($field);

        return $matrix === null ? [] : Entry::find()->owner($owner)->field($matrix)->siteId($owner->siteId)->status(null)->all();
    }

    // Pre:  $template is the template $page follows
    // Post: returns the sentence a refused change shows: the page follows the template, and Detach frees it
    public static function lockedMessage(?Template $template): string
    {
        return Craft::t('fields-library', 'This page follows the template {template}: its Sections and blocks stay as the template has them. Detach the page to change them.', ['template' => $template->name ?? '?']);
    }

    // Pre:  Elements' delete, duplicate or copy authorization
    // Post: refuses it for a block of a linked page (outside a page action), so Craft hides the card's item and refuses
    //       the request
    public static function onAuthorizeChange(AuthorizationCheckEvent $event): void
    {
        $element = $event->element;
        if ($element instanceof Entry && $element->fieldId !== null && !LinkLock::acting() && self::templateOf($element) !== null) {
            $event->authorized = false;
        }
    }

    // Pre:  Elements' save authorization
    // Post: refuses a new block (a new nested entry, or one still an unpublished draft) on a linked page, outside a page
    //       action
    public static function onAuthorizeSave(AuthorizationCheckEvent $event): void
    {
        $element = $event->element;
        if ($element instanceof Entry && $element->fieldId !== null && ($element->id === null || $element->getIsUnpublishedDraft()) && !LinkLock::acting() && self::templateOf($element) !== null) {
            $event->authorized = false;
        }
    }

    // Pre:  a NestedElementsController action is about to run
    // Post: throws ForbiddenHttpException (lockedMessage()) when it reorders the blocks of a linked page
    public static function onNestedAction(ActionEvent $event): void
    {
        if ($event->action->id !== 'reorder') {
            return;
        }
        $request = Craft::$app->getRequest();
        if (!$request instanceof WebRequest) {
            return;
        }
        $type = $request->getBodyParam('ownerElementType');
        $owner = is_string($type) && is_a($type, ElementInterface::class, true)
            ? Craft::$app->getElements()->getElementById((int) $request->getBodyParam('ownerId'), $type, $request->getBodyParam('ownerSiteId'))
            : null;
        $uid = $owner === null ? null : self::templateOf($owner);
        if ($uid !== null) {
            throw new ForbiddenHttpException(self::lockedMessage(BaseFields::templatesService()->getManager()->byUid($uid)));
        }
    }

    // Pre:  an entry is about to be saved (Element::EVENT_BEFORE_SAVE, after its fields' beforeElementSave())
    // Post: refuses the save of a canonical linked page whose Sections and blocks (the draft's, when a draft is applied)
    //       no longer fill its template (LinkCheck), adding the reason to its errors; any other save goes on
    public static function onBeforePageSave(ModelEvent $event): void
    {
        $page = $event->sender;
        if (!$page instanceof Entry || $page->fieldId !== null || $page->getIsDraft() || $page->getIsRevision() || $page->propagating || LinkLock::acting()) {
            return;
        }
        $uid = $page->getFieldLayout()?->getFieldByHandle(TemplateField::HANDLE) === null ? null : $page->getFieldValue(TemplateField::HANDLE);
        $template = is_string($uid) ? BaseFields::templatesService()->getManager()->byUid($uid) : null;
        $source = $page->duplicateOf instanceof Entry ? $page->duplicateOf : $page;
        if ($template === null || $source->id === null) {
            return;
        }
        $problems = LinkCheck::problems($template, self::structure($source));
        if ($problems !== []) {
            // A draft made before the template's slots changed no longer fills them: it is discarded, never applied.
            $message = $source !== $page && $source->getIsDraft()
                ? Craft::t('fields-library', 'This draft was made before the template {template} changed its Sections and blocks: discard it and edit the page again.', ['template' => $template->name])
                : self::lockedMessage($template);
            $page->addError(SectionsResolver::SECTIONS_FIELD, $message . ' (' . implode('; ', $problems) . ')');
            $event->isValid = false;
        }
    }
    // Pre:  Craft is bootstrapped
    // Post: returns the sections a page from a template can go in, as [{id, name}]: those with URLs, no single, whose
    //       entry types include the page entry type
    public static function pageSections(): array
    {
        $pageType = Craft::$app->getEntries()->getEntryTypeByHandle(PageTemplateUpgrade::PAGE_ENTRY_TYPE);
        if ($pageType === null) {
            return [];
        }
        $sections = [];
        foreach (Craft::$app->getEntries()->getAllSections() as $section) {
            $holds = in_array($pageType->id, array_map(static fn ($type): int => (int) $type->id, $section->getEntryTypes()), true);
            $urls = array_filter($section->getSiteSettings(), static fn ($settings): bool => (bool) $settings->hasUrls) !== [];
            if ($section->type !== Section::TYPE_SINGLE && $holds && $urls) {
                $sections[] = ['id' => (int) $section->id, 'name' => (string) $section->name];
            }
        }

        return $sections;
    }

    // Pre:  Craft is bootstrapped; $canCreate(Section) returns whether the current user may create entries in it
    //       (defaults to Craft's createEntries:<sectionUid> permission)
    // Post: returns the pageSections() the user may create entries in, as [{id, name}]
    public static function creatablePageSections(?\Closure $canCreate = null): array
    {
        $canCreate ??= static fn (Section $section): bool => Craft::$app->getUser()->checkPermission("createEntries:{$section->uid}");
        $entries = Craft::$app->getEntries();

        return array_values(array_filter(self::pageSections(), static function (array $item) use ($entries, $canCreate): bool {
            $section = $entries->getSectionById($item['id']);

            return $section !== null && (bool) $canCreate($section);
        }));
    }

    // Pre:  Craft is bootstrapped; $page is a canonical page
    // Post: returns the stored templates whose slots the page's Sections and blocks fit (LinkCheck::fits()), as
    //       [{uid, name}]: the ones Link offers it
    public static function fitting(Entry $page): array
    {
        $structure = self::structure($page);
        $fitting = [];
        foreach (BaseFields::templatesService()->all() as $template) {
            if (LinkCheck::fits($template, $structure)) {
                $fitting[] = ['uid' => $template->uid, 'name' => $template->name];
            }
        }

        return $fitting;
    }

    // Pre:  Craft is bootstrapped; $sectionId names one of pageSections()
    // Post: creates a disabled page in that section titled after $template, following it: one Section per slot and one
    //       block per block slot, each empty and naming its slot, and returns the page; fails, writing nothing, with
    //       'invalid_value' at 'section' for another section, or at 'template' when a slot's component has no entry type
    //       in the Sections or modules field
    public static function newPage(Template $template, int $sectionId): Outcome
    {
        $entries = Craft::$app->getEntries();
        $section = $entries->getSectionById($sectionId);
        $pageType = $entries->getEntryTypeByHandle(PageTemplateUpgrade::PAGE_ENTRY_TYPE);
        if ($section === null || $pageType === null || !in_array($sectionId, array_column(self::pageSections(), 'id'), true)) {
            return Outcome::failure([ValidationOutcome::error('section', PresetManager::E_INVALID, 'A page from a template goes in a section of pages.')]);
        }
        $plan = self::plan($template, $pageType);
        if (is_string($plan)) {
            return Outcome::failure([ValidationOutcome::error('template', PresetManager::E_INVALID, $plan)]);
        }

        return LinkLock::during(static function () use ($template, $section, $pageType, $plan): Outcome {
            $elements = Craft::$app->getElements();
            $siteSettings = $section->getSiteSettings();
            $primarySiteId = (int) Craft::$app->getSites()->getPrimarySite()->id;
            $siteId = isset($siteSettings[$primarySiteId]) ? $primarySiteId : (int) (array_key_first($siteSettings) ?? $primarySiteId);
            $transaction = Craft::$app->getDb()->beginTransaction();
            try {
                $page = new Entry(['sectionId' => $section->id, 'typeId' => $pageType->id, 'siteId' => $siteId, 'title' => $template->name, 'enabled' => false]);
                $page->setFieldValue(TemplateField::HANDLE, $template->uid);
                self::save($elements, $page);
                foreach ($plan['sections'] as $i => $slot) {
                    $block = self::block($plan['sectionsField'], $page, $plan['sectionType'], $i + 1, $plan['sectionPreset'], TemplateSlots::ref($template->uid, $slot['id']));
                    self::save($elements, $block);
                    foreach ($slot['modules'] as $j => $module) {
                        self::save($elements, self::block($plan['modulesField'], $block, $module['type'], $j + 1, $module['presetField'], TemplateSlots::ref($template->uid, $module['id'])));
                    }
                }
                $transaction->commit();
            } catch (\Throwable $e) {
                $transaction->rollBack();
                throw $e;
            }

            return Outcome::success($page);
        });
    }

    // Pre:  Craft is bootstrapped; $page is a canonical page
    // Post: makes the free page follow $template: each Section and block names its slot, and the page's Template is the
    //       template's; fails, writing nothing: 'has_drafts' while the page has a draft, 'in_use' when it follows a
    //       template already, 'invalid_value' when its Sections and blocks do not fit the template's slots
    public static function link(Entry $page, Template $template): Outcome
    {
        $refusal = self::refusal($page, false) ?? (LinkCheck::fits($template, self::structure($page)) ? null
            : ValidationOutcome::error('template', PresetManager::E_INVALID, "This page's Sections and blocks are not the template's: link it to a template of the same shape, or make one from it."));
        if ($refusal !== null) {
            return Outcome::failure([$refusal]);
        }
        self::rewrite($page, $template->uid, static fn (int $i, ?int $j): string => TemplateSlots::ref($template->uid, $j === null ? $template->sections[$i]['id'] : $template->sections[$i]['modules'][$j]['id']));

        return Outcome::success($page);
    }

    // Pre:  Craft is bootstrapped; $page is a canonical page
    // Post: saves the free page's Sections and blocks that show as a new template named $name (TemplateFromPage) and
    //       returns it; links the page to it when nothing of it is hidden, and otherwise leaves it free, with a warning
    //       that says so, since a linked page holds its template's slots hidden ones included (LinkCheck); fails as link()
    //       and TemplateManager::save() do
    public static function templateFromPage(Entry $page, string $name): Outcome
    {
        $refusal = self::refusal($page, false);
        if ($refusal !== null) {
            return Outcome::failure([$refusal]);
        }
        $templates = BaseFields::templatesService();
        $presets = BaseFields::presetsService();
        $structure = self::structure($page);
        $body = TemplateFromPage::body(trim($name) === '' ? (string) $page->title : trim($name), $structure, static fn (string $component): ?string => $presets->defaultFor($component)?->uid, array_map(static fn (Template $t): string => $t->handle, $templates->all()));
        $saved = $templates->getManager()->save($body);
        if (!$saved->ok || !$saved->data instanceof Template) {
            return $saved;
        }
        $hidden = TemplateFromPage::hidden($structure);
        if ($hidden > 0) {
            return Outcome::success($saved->data, [ValidationOutcome::warning('template', 'not_linked', Craft::t('fields-library', 'The template {template} was made from the enabled Sections and blocks. This page was not linked to it, since it has {count, plural, =1{one disabled Section or block: delete or enable it} other{# disabled Sections or blocks: delete or enable them}}, then link the page with «Link to this template».', ['template' => $saved->data->name, 'count' => $hidden]))]);
        }
        $linked = self::link($page, $saved->data);

        return $linked->ok ? Outcome::success($saved->data) : $linked;
    }

    // Pre:  Craft is bootstrapped; $page is a canonical page
    // Post: frees the linked page: each Section and block takes its slot's preset now (its component's default when the
    //       slot is gone), and the page's Template is emptied, so it looks the same; fails, writing nothing:
    //       'has_drafts' while the page has a draft, 'invalid_value' when it follows no template
    public static function detach(Entry $page): Outcome
    {
        $refusal = self::refusal($page, true);
        if ($refusal !== null) {
            return Outcome::failure([$refusal]);
        }
        $slots = BaseFields::templatesService()->slots();
        self::rewrite($page, null, static fn (int $i, ?int $j, mixed $value): mixed => $slots->presetOf($value));

        return Outcome::success($page);
    }

    // Pre:  $page is a canonical page; $linked says whether the action needs a linked page (else a free one)
    // Post: returns why the action cannot run on it, or null: a draft (a page action never leaves a draft behind it),
    //       or a page that is not as the action needs
    private static function refusal(Entry $page, bool $linked): ?array
    {
        $drafts = Entry::find()->draftOf($page)->provisionalDrafts(null)->status(null)->site('*')->exists();
        if ($drafts) {
            return ValidationOutcome::error('page', 'has_drafts', 'This page has a draft: save or discard it first.');
        }
        $template = $page->getFieldValue(TemplateField::HANDLE);
        if ($linked && !is_string($template)) {
            return ValidationOutcome::error('page', PresetManager::E_INVALID, 'This page follows no template.');
        }
        if (!$linked && is_string($template)) {
            return ValidationOutcome::error('page', PresetManager::E_IN_USE, 'This page follows a template already: detach it first.');
        }

        return null;
    }

    // Pre:  $page is a canonical page whose structure the caller checked; $value(i, j|null, its value) returns the value
    //       Section i (j null) or its block j takes
    // Post: in one transaction under LinkLock, each Section and block whose value changes is saved with its new value,
    //       then the page with Template $template
    private static function rewrite(Entry $page, ?string $template, \Closure $value): void
    {
        $engine = BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine();
        $section = $engine->library()->get('section');
        $sectionField = (string) $section?->craft()['presetField'];
        $modulesField = (string) ($section?->props()['modules']['source'] ?? '');
        LinkLock::during(static function () use ($page, $template, $value, $engine, $sectionField, $modulesField): void {
            $elements = Craft::$app->getElements();
            $transaction = Craft::$app->getDb()->beginTransaction();
            try {
                foreach (self::blocks($page, SectionsResolver::SECTIONS_FIELD) as $i => $block) {
                    self::assign($elements, $block, $sectionField, $value($i, null, $block->getFieldValue($sectionField)));
                    foreach (self::blocks($block, $modulesField) as $j => $module) {
                        $field = $engine->componentForEntryType((string) $module->getType()->handle)?->craft()['presetField'];
                        if ($field !== null) {
                            self::assign($elements, $module, $field, $value($i, $j, $module->getFieldValue($field)));
                        }
                    }
                }
                $page->setFieldValue(TemplateField::HANDLE, $template);
                self::save($elements, $page);
                $transaction->commit();
            } catch (\Throwable $e) {
                $transaction->rollBack();
                throw $e;
            }
        });
    }

    // Pre:  $block holds the preset field $field
    // Post: saves $block with $value in $field when it differs
    private static function assign(\craft\services\Elements $elements, Entry $block, string $field, mixed $value): void
    {
        if ($block->getFieldValue($field) !== $value) {
            $block->setFieldValue($field, $value);
            self::save($elements, $block);
        }
    }

    // Pre:  none
    // Post: saves $element without validation (a page action writes the template's structure, never content); throws
    //       when Craft refuses
    private static function save(\craft\services\Elements $elements, Entry $element): void
    {
        if (!$elements->saveElement($element, false)) {
            throw new \RuntimeException('Craft did not save ' . ($element->title ?? 'a block') . ': ' . implode(' ', $element->getFirstErrors()));
        }
    }

    // Pre:  $field is a Matrix field; $owner its owner; $type an entry type of the field
    // Post: returns a new block of $type at $sortOrder in $owner's $field, its $presetField holding $value
    private static function block(Matrix $field, Entry $owner, EntryType $type, int $sortOrder, string $presetField, string $value): Entry
    {
        $block = new Entry(['fieldId' => $field->id, 'ownerId' => $owner->id, 'primaryOwnerId' => $owner->id, 'typeId' => $type->id, 'siteId' => $owner->siteId, 'sortOrder' => $sortOrder]);
        $block->setFieldValue($presetField, $value);

        return $block;
    }

    // Pre:  $pageType is the page entry type
    // Post: returns what newPage() creates for $template: the Sections and modules fields, the Section's entry type and
    //       preset field, and per slot its blocks' entry types and preset fields; or why it cannot (a sentence)
    private static function plan(Template $template, EntryType $pageType): array|string
    {
        $engine = BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine();
        $sectionDef = $engine->library()->get('section');
        $sectionsField = $pageType->getFieldLayout()->getFieldByHandle(SectionsResolver::SECTIONS_FIELD);
        if ($sectionDef === null || !$sectionsField instanceof Matrix) {
            return 'The page entry type has no Sections field.';
        }
        $sectionType = self::typeIn($sectionsField, (string) $sectionDef->craft()['entryType']);
        $modulesField = $sectionType?->getFieldLayout()->getFieldByHandle((string) ($sectionDef->props()['modules']['source'] ?? ''));
        if ($sectionType === null || !$modulesField instanceof Matrix) {
            return 'The Sections field holds no Section with modules.';
        }
        $sections = [];
        foreach ($template->sections as $slot) {
            $modules = [];
            foreach ($slot['modules'] as $module) {
                $definition = $engine->library()->get($module['component']);
                $type = $definition === null ? null : self::typeIn($modulesField, (string) $definition->craft()['entryType']);
                if ($type === null || $definition->craft()['presetField'] === null) {
                    return "The modules field has no block for {$module['component']}.";
                }
                $modules[] = ['id' => $module['id'], 'type' => $type, 'presetField' => (string) $definition->craft()['presetField']];
            }
            $sections[] = ['id' => $slot['id'], 'modules' => $modules];
        }

        return ['sectionsField' => $sectionsField, 'modulesField' => $modulesField, 'sectionType' => $sectionType, 'sectionPreset' => (string) $sectionDef->craft()['presetField'], 'sections' => $sections];
    }

    // Pre:  none
    // Post: returns the entry type $handle among $field's, or null
    private static function typeIn(Matrix $field, string $handle): ?EntryType
    {
        foreach ($field->getEntryTypes() as $type) {
            if ($type->handle === $handle) {
                return $type;
            }
        }

        return null;
    }

    // Pre:  Craft is bootstrapped; $block is a Section or a block of a page
    // Post: returns whether it holds content on any site (PAGE-TEMPLATES.md §4.6, B2), since trashing it trashes every
    //       site's copy: a nested entry in one of its Matrix fields (a Section's modules aside, which are checked as their
    //       own slots), or any other value that differs from what a new block of its entry type holds, both read through
    //       meaningful(), so a default is no content while a 0 or a switch turned off is; its preset fields never count
    public static function hasContent(Entry $block): bool
    {
        foreach (Entry::find()->id($block->id)->site('*')->status(null)->all() ?: [$block] as $copy) {
            if (self::holdsContent($copy)) {
                return true;
            }
        }

        return false;
    }

    // Pre:  as hasContent(), for one site's copy of the block
    // Post: returns whether that copy holds content, as hasContent() describes
    private static function holdsContent(Entry $block): bool
    {
        $fresh = new Entry(['typeId' => $block->typeId, 'fieldId' => $block->fieldId, 'siteId' => $block->siteId]);
        $section = BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine()->library()->get('section');
        $modulesField = (string) ($section?->props()['modules']['source'] ?? '');
        foreach ($block->getFieldLayout()?->getCustomFields() ?? [] as $field) {
            $handle = (string) $field->handle;
            if ($field instanceof PresetField || $handle === $modulesField) {
                continue;
            }
            if ($field instanceof Matrix) {
                if (Entry::find()->owner($block)->field($field)->status(null)->exists()) {
                    return true;
                }
                continue;
            }
            $value = self::meaningful($field->serializeValue($block->getFieldValue($handle), $block));
            if ($value !== self::meaningful($field->serializeValue($fresh->getFieldValue($handle), $fresh))) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $value is a serialized field value
    // Post: returns what it holds: null for null, a blank string or an array of nothing (an empty content block's
    //       fields, at any depth), else the value with those parts left out; false and 0 are kept, being values
    public static function meaningful(mixed $value): mixed
    {
        if (is_array($value)) {
            $kept = [];
            foreach ($value as $key => $item) {
                $item = self::meaningful($item);
                if ($item !== null) {
                    $kept[$key] = $item;
                }
            }

            return $kept === [] ? null : $kept;
        }

        return is_string($value) && trim($value) === '' ? null : $value;
    }

    private static ?string $validatedApplyFingerprint = null;

    // Pre:  none
    // Post: clears the cached external-apply validation fingerprint (tests)
    public static function resetApplyCache(): void
    {
        self::$validatedApplyFingerprint = null;
    }

    // Pre:  $current and $incoming are Project Config maps of template uid => config (or empty)
    // Post: returns the template uids in $current whose config differs from $incoming (changed or removed)
    public static function changedTemplateIds(array $current, array $incoming): array
    {
        $changed = [];
        foreach ($current as $other => $config) {
            if (!is_array($config)) {
                continue;
            }
            $next = is_array($incoming[$other] ?? null) ? $incoming[$other] : null;
            if ($next !== $config) {
                $changed[] = (string) $other;
            }
        }

        return $changed;
    }

    // Pre:  Craft is bootstrapped; $old and $new are two versions of a template whose slots changed
    // Post: returns why the pages that follow it cannot take $new's slots, or null: a draft editing a removed slot
    //       (non-destructive changes emit a stale_drafts warning via changeWarnings() instead), or content in a block
    //       whose slot goes (TemplateDiff), naming the pages and the slots
    public static function changeRefusal(Template $old, Template $new): ?string
    {
        $pages = self::linkedPages($new->uid);
        $classified = self::classifyDraftChanges($old, $new, $pages, self::draftsOf(...), self::draftTouchesRemoved(...));
        if ($classified['refusal'] !== null) {
            return $classified['refusal'];
        }

        return self::contentRefusal($old, $pages, TemplateDiff::of($old, $new)['removed']);
    }

    // Pre:  Craft is bootstrapped; $old and $new are two versions of a template whose slots changed
    // Post: returns non-blocking ValidationOutcome warnings for open drafts on pages following $new when the change
    //       does not refuse on them (classifyDraftChanges())
    public static function changeWarnings(Template $old, Template $new): array
    {
        $pages = self::linkedPages($new->uid);

        return self::classifyDraftChanges($old, $new, $pages, self::draftsOf(...), self::draftTouchesRemoved(...))['warnings'];
    }

    // Pre:  $old and $new are versions of one template; $pages follow it; $draftsOf(Entry $page) returns the drafts
    //       for $page; $draftTouchesRemoved(Entry $draft, array $removed) returns whether $draft modifies or holds
    //       content in any slot in $removed; $canView(Entry) checks visibility
    // Post: returns ['refusal' => ?string, 'warnings' => list<array{path: string, code: string, message: string}>]:
    //       non-destructive changes (no removed slots) never refuse on drafts and instead emit a stale_drafts warning
    //       naming viewable pages; destructive changes refuse only when a draft touches a removed slot, else emit the
    //       same non-blocking warning when other drafts exist
    public static function classifyDraftChanges(
        Template $old,
        Template $new,
        array $pages,
        \Closure $draftsOf,
        \Closure $draftTouchesRemoved,
        ?\Closure $canView = null,
    ): array {
        $removed = TemplateDiff::of($old, $new)['removed'];
        $blockingPages = [];
        $warningPages = [];
        foreach ($pages as $page) {
            $drafts = $draftsOf($page);
            if ($drafts === []) {
                continue;
            }
            $blocks = false;
            if ($removed !== []) {
                foreach ($drafts as $draft) {
                    if ($draftTouchesRemoved($draft, $removed) === true) {
                        $blocks = true;
                        break;
                    }
                }
            }
            if ($blocks) {
                $blockingPages[] = $page;
            } else {
                $warningPages[] = $page;
            }
        }
        if ($blockingPages !== []) {
            return [
                'refusal' => self::message('Pages that follow this template have drafts editing removed Sections or blocks: save or discard the drafts of {pages} first.', ['pages' => self::draftPageNames($blockingPages, $canView)]),
                'warnings' => [],
            ];
        }
        $warnings = [];
        if ($warningPages !== []) {
            $warnings[] = ValidationOutcome::warning('sections', 'stale_drafts', self::message('Pages that follow this template have open drafts ({pages}): review those drafts before applying them.', ['pages' => self::draftPageNames($warningPages, $canView)]));
        }

        return ['refusal' => null, 'warnings' => $warnings];
    }

    // Pre:  $message uses Craft `{key}` placeholders
    // Post: translates via Craft::t() when Craft is loaded, else substitutes `{key}` placeholders directly (unit tests)
    private static function message(string $message, array $params): string
    {
        if (class_exists(Craft::class)) {
            return Craft::t('fields-library', $message, $params);
        }
        $map = [];
        foreach ($params as $key => $value) {
            $map['{' . $key . '}'] = (string) $value;
        }

        return strtr($message, $map);
    }

    // Pre:  Craft is bootstrapped; $draft is a page, Section or block draft; $removed are removed slot ids
    // Post: returns whether $draft touches a slot in $removed (a block/section draft whose own slot is removed, or a
    //       page draft holding content in a removed slot)
    private static function draftTouchesRemoved(Entry $draft, array $removed): bool
    {
        if ($removed === []) {
            return false;
        }
        if ($draft->fieldId !== null) {
            $engine = BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine();
            $component = $engine->componentForEntryType((string) $draft->getType()->handle);
            $field = $component?->craft()['presetField'] ?? null;
            $ref = is_string($field) ? TemplateSlots::parse($draft->getFieldValue($field)) : null;

            return $ref !== null && in_array($ref['slot'], $removed, true);
        }
        foreach (self::slotBlocks($draft) as $slot => $block) {
            if (in_array($slot, $removed, true) && self::hasContent($block)) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $pages are Entry instances with drafts; $canView(Entry) returns whether the current user may view a page
    //       (defaults to Elements::canView() for signed-in users, and true only in console when no user is signed in)
    // Post: returns the comma-separated page names for the refusal message, naming viewable pages and counting any the
    //       user may not view without leaking their titles
    public static function draftPageNames(array $pages, ?\Closure $canView = null): string
    {
        $canView ??= self::pageViewCheck();
        $names = [];
        $hidden = 0;
        foreach ($pages as $page) {
            if ($canView($page)) {
                $names[] = (string) $page->title;
            } else {
                $hidden++;
            }
        }
        if ($hidden > 0) {
            $names[] = $hidden === 1 ? '1 page you can’t view' : "{$hidden} pages you can’t view";
        }

        return implode(', ', $names);
    }

    // Pre:  Craft is bootstrapped; $page follows a template
    // Post: returns the drafts of the page and of its Sections and blocks (a block edited in a slideout has one), its
    //       unsaved changes (provisional drafts) included, in any site, each once
    private static function draftsOf(Entry $page): array
    {
        $ids = [(int) $page->id, ...array_map(static fn (Entry $block): int => (int) $block->id, array_values(self::slotBlocks($page)))];

        return Entry::find()->drafts()->provisionalDrafts(null)->status(null)->site('*')->unique()->andWhere(['elements.canonicalId' => $ids])->all();
    }

    // Pre:  Craft is bootstrapped; $pages changed to follow $template on a deploy
    // Post: each draft of theirs (draftsOf()), made before the change, is named in a warning, so its editor checks it
    //       before applying it (Craft brings the page's new Sections and blocks into it then): in Craft's log, and in a
    //       console request (craft up, project-config/apply) on its output
    private static function reportStaleDrafts(Template $template, array $pages): void
    {
        $console = Craft::$app->getRequest()->getIsConsoleRequest();
        foreach ($pages as $page) {
            foreach (self::draftsOf($page) as $draft) {
                $behavior = $draft->getBehavior('draft');
                $params = [
                    'page' => (string) $page->title,
                    'template' => $template->name,
                    'draft' => $behavior instanceof DraftBehavior ? $behavior->getDraftName() : '',
                    'user' => ($behavior instanceof DraftBehavior ? $behavior->getCreator()?->getName() : null) ?? '?',
                ];
                $line = $draft->isProvisionalDraft
                    ? Craft::t('fields-library', 'Fields Library: «{page}» follows the template «{template}», which changed: its unsaved changes by {user} were made before the change, so check them before saving them.', $params)
                    : Craft::t('fields-library', 'Fields Library: «{page}» follows the template «{template}», which changed: its draft «{draft}» by {user} was made before the change, so check it before applying it.', $params);
                Craft::warning($line, 'fields-library');
                if ($console) {
                    Console::outputWarning($line, false);
                }
            }
        }
    }

    // Pre:  $pages follow $old; $removed are the ids of $old's slots whose blocks go
    // Post: returns why those blocks cannot go (content in them, by page and slot), or null; a page the current user
    //       may not view still refuses without naming its title
    private static function contentRefusal(Template $old, array $pages, array $removed): ?string
    {
        $held = self::contentPlaces($old, $pages, $removed, self::slotBlocks(...), self::hasContent(...));

        return $held === [] ? null : Craft::t('fields-library', 'Pages hold content in the Sections or blocks this change removes: {places}. Remove that content, or detach those pages, first.', ['places' => implode(', ', $held)]);
    }

    // Pre:  $pages follow $old; $removed are removed slot ids; $slotBlocks(Entry) returns slot id => block,
    //       $hasContent(block) whether it holds content, and $canView(Entry) whether the user may view the page
    // Post: returns the list of formatted refusal places, hiding the title of any page the user may not view
    public static function contentPlaces(Template $old, array $pages, array $removed, \Closure $slotBlocks, \Closure $hasContent, ?\Closure $canView = null): array
    {
        $canView ??= self::pageViewCheck();
        $held = [];
        foreach ($pages as $page) {
            $title = $canView($page) ? (string) $page->title : 'A page you can’t view';
            foreach ($slotBlocks($page) as $slot => $block) {
                if (in_array($slot, $removed, true) && $hasContent($block)) {
                    $held[] = sprintf('%s (%s)', $title, self::slotName($old, $slot));
                }
            }
        }

        return $held;
    }

    // Pre:  none
    // Post: returns a closure telling whether the current user may view a page (console deploys see all titles; CP/web
    //       requests check Elements::canView() for the signed-in user)
    private static function pageViewCheck(): \Closure
    {
        $user = Craft::$app->getUser()->getIdentity();
        if ($user === null) {
            $console = Craft::$app->getRequest()->getIsConsoleRequest();

            return static fn (): bool => $console;
        }

        return static fn (Entry $page): bool => Craft::$app->getElements()->canView($page, $user);
    }

    // Pre:  $template holds slot $slot
    // Post: returns where the slot sits, as people count it: 'Section 2' or 'Section 2, block 1'
    private static function slotName(Template $template, string $slot): string
    {
        foreach ($template->sections as $i => $section) {
            if ($section['id'] === $slot) {
                return 'Section ' . ($i + 1);
            }
            foreach ($section['modules'] as $j => $module) {
                if ($module['id'] === $slot) {
                    return 'Section ' . ($i + 1) . ', block ' . ($j + 1);
                }
            }
        }

        return $slot;
    }

    // Pre:  $page is a page entry
    // Post: returns slot id => its Section or block, for each one that names a slot, a Section's before its blocks
    private static function slotBlocks(Entry $page): array
    {
        $engine = BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine();
        $section = $engine->library()->get('section');
        $sectionField = (string) $section?->craft()['presetField'];
        $modulesField = (string) ($section?->props()['modules']['source'] ?? '');
        $blocks = [];
        foreach (self::blocks($page, SectionsResolver::SECTIONS_FIELD) as $block) {
            $ref = TemplateSlots::parse($block->getFieldValue($sectionField));
            if ($ref !== null) {
                $blocks[$ref['slot']] = $block;
            }
            foreach (self::blocks($block, $modulesField) as $module) {
                $field = $engine->componentForEntryType((string) $module->getType()->handle)?->craft()['presetField'];
                $ref = $field === null ? null : TemplateSlots::parse($module->getFieldValue($field));
                if ($ref !== null) {
                    $blocks[$ref['slot']] = $module;
                }
            }
        }

        return $blocks;
    }

    // Pre:  Craft is bootstrapped; $page follows $template, whose $removed slots hold no content on it
    // Post: in one transaction under LinkLock, the page fills $template's slots: the blocks of $removed slots trashed (each
    //       checked empty again; RuntimeException otherwise), each slot it lacks given an empty block, its Sections and each
    //       Section's blocks put in the template's order, and the page saved, so it has a revision and its drafts learn
    //       it changed; a page that fills them already is left as it is. Returns whether the page changed
    public static function follow(Entry $page, Template $template, array $removed): bool
    {
        $pageType = $page->getType();
        $plan = self::plan($template, $pageType);
        if (is_string($plan)) {
            throw new \RuntimeException($plan);
        }
        if (LinkCheck::problems($template, self::structure($page)) === []) {
            return false;
        }
        LinkLock::during(static function () use ($page, $template, $removed, $plan): void {
            $elements = Craft::$app->getElements();
            $transaction = Craft::$app->getDb()->beginTransaction();
            try {
                $bySlot = self::slotBlocks($page);
                foreach ($removed as $slot) {
                    if (isset($bySlot[$slot])) {
                        if (self::hasContent($bySlot[$slot])) {
                            throw new \RuntimeException("The block of slot {$slot} on {$page->title} holds content.");
                        }
                        $elements->deleteElement($bySlot[$slot]);
                        unset($bySlot[$slot]);
                    }
                }
                $sectionIds = [];
                foreach ($plan['sections'] as $i => $slot) {
                    $section = $bySlot[$slot['id']] ?? null;
                    if ($section === null) {
                        $section = self::block($plan['sectionsField'], $page, $plan['sectionType'], $i + 1, $plan['sectionPreset'], TemplateSlots::ref($template->uid, $slot['id']));
                        self::save($elements, $section);
                    }
                    $moduleIds = [];
                    foreach ($slot['modules'] as $j => $module) {
                        $block = $bySlot[$module['id']] ?? null;
                        if ($block === null || (int) $block->ownerId !== (int) $section->id) {
                            $block = self::block($plan['modulesField'], $section, $module['type'], $j + 1, $module['presetField'], TemplateSlots::ref($template->uid, $module['id']));
                            self::save($elements, $block);
                        }
                        $moduleIds[] = (int) $block->id;
                    }
                    if ($moduleIds !== []) {
                        $elements->reorderNestedElements($section, Entry::find()->owner($section)->field($plan['modulesField'])->status(null), $moduleIds, 0);
                    }
                    $sectionIds[] = (int) $section->id;
                }
                if ($sectionIds !== []) {
                    $elements->reorderNestedElements($page, Entry::find()->owner($page)->field($plan['sectionsField'])->status(null), $sectionIds, 0);
                }
                self::save($elements, $page);
                $transaction->commit();
            } catch (\Throwable $e) {
                $transaction->rollBack();
                throw $e;
            }
        });

        return true;
    }

    // Pre:  a Project Config change of one template (HANDLER_PATH): on a CP save or an apply, added, updated or removed
    // Post: its slot changes reach the pages that follow it (follow(), every page in one transaction), the new version
    //       read from the event, since Craft has not stored it yet. Before anything is written, every removed slot on every
    //       page is checked (refusalFor()), and content in one throws OperationAbortedException naming the places; so does
    //       the removal of a template pages follow. In an apply, every template it changes is checked so at its first
    //       template, so a deploy stops before it changes a page; after it, the drafts of the pages that changed are named
    //       (reportStaleDrafts()), since a CP save refuses the change while they exist and a deploy cannot
    public static function onTemplatesChanged(ConfigEvent $event): void
    {
        $uid = (string) ($event->tokenMatches[0] ?? '');
        if ($uid === '' || !is_array($event->oldValue)) {
            return;
        }
        $projectConfig = Craft::$app->getProjectConfig();
        $validatedThisTemplate = false;
        if ($projectConfig->getIsApplyingExternalChanges()) {
            // A deploy may change several templates, each handled in turn: validate only the templates that actually
            // changed, once per apply, before the first page changes.
            $current = $projectConfig->get(Template::CONFIG_ROOT);
            $incoming = $projectConfig->get(Template::CONFIG_ROOT, true);
            $currentMap = is_array($current) ? $current : [];
            $incomingMap = is_array($incoming) ? $incoming : [];
            $changedIds = self::changedTemplateIds($currentMap, $incomingMap);
            $fingerprint = sha1((string) json_encode([$currentMap, $incomingMap]));
            if (self::$validatedApplyFingerprint !== $fingerprint) {
                foreach ($changedIds as $other) {
                    $config = $currentMap[$other] ?? null;
                    $next = is_array($incomingMap[$other] ?? null) ? $incomingMap[$other] : null;
                    $refusal = is_array($config) ? self::refusalFor($other, $config, $next) : null;
                    if ($refusal !== null) {
                        throw new OperationAbortedException($refusal);
                    }
                }
                self::$validatedApplyFingerprint = $fingerprint;
            }
            $validatedThisTemplate = in_array($uid, $changedIds, true);
        }
        if (!$validatedThisTemplate) {
            $refusal = self::refusalFor($uid, $event->oldValue, is_array($event->newValue) ? $event->newValue : null);
            if ($refusal !== null) {
                throw new OperationAbortedException($refusal);
            }
        }
        if (!is_array($event->newValue)) {
            return;
        }
        $before = Template::fromConfig($uid, $event->oldValue);
        $after = Template::fromConfig($uid, $event->newValue);
        $diff = TemplateDiff::of($before, $after);
        $pages = $diff['changes'] ? self::linkedPages($uid) : [];
        if ($pages === []) {
            return;
        }
        // A new block may be of an entry type the same apply brings.
        ProjectConfigHelper::ensureAllFieldsProcessed();
        ProjectConfigHelper::ensureAllEntryTypesProcessed();
        // Every page follows, or none: one transaction around each page's own.
        $changed = Craft::$app->getDb()->transaction(static fn (): array => array_values(array_filter($pages, static fn (Entry $page): bool => self::follow($page, $after, $diff['removed']))));
        if ($changed !== []) {
            self::reportStaleDrafts($after, $changed);
        }
    }

    // Pre:  Craft is bootstrapped; $old is template $uid's stored config, $new the config it takes, or null when it goes
    // Post: returns why the pages that follow it cannot take $new, or null: the template removed while pages follow it,
    //       or content in a slot $new removes (contentRefusal()); a change of presets alone always may
    private static function refusalFor(string $uid, array $old, ?array $new): ?string
    {
        $before = Template::fromConfig($uid, $old);
        if ($new === null) {
            return self::linkedPages($uid, 1) === [] ? null : Craft::t('fields-library', 'Pages follow this template ({template}): detach them before deleting it.', ['template' => $before->name]);
        }
        $diff = TemplateDiff::of($before, Template::fromConfig($uid, $new));
        $pages = $diff['changes'] && $diff['removed'] !== [] ? self::linkedPages($uid) : [];
        if ($pages === []) {
            return null;
        }
        ProjectConfigHelper::ensureAllFieldsProcessed();
        ProjectConfigHelper::ensureAllEntryTypesProcessed();

        return self::contentRefusal($before, $pages, $diff['removed']);
    }
}
