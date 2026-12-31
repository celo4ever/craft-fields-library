<?php

namespace celo4ever\fieldslibrary;

use Craft;
use craft\base\Model;
use craft\base\Element;
use craft\ckeditor\Field as CkeditorField;
use craft\controllers\NestedElementsController;
use craft\elements\Entry;
use craft\base\Plugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Elements;
use craft\services\Entries;
use craft\services\Fields;
use craft\services\UserPermissions;
use craft\web\Controller;
use craft\web\UrlManager;
use craft\web\View;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\controllers\AnimationController;
use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\controllers\BrandController;
use celo4ever\fieldslibrary\controllers\EditorController;
use celo4ever\fieldslibrary\controllers\PageLinksController;
use celo4ever\fieldslibrary\controllers\PresetsCpController;
use celo4ever\fieldslibrary\controllers\TemplatesController;
use celo4ever\fieldslibrary\controllers\PreviewController;
use celo4ever\fieldslibrary\fields\AnchorField;
use celo4ever\fieldslibrary\fields\AnimationField;
use celo4ever\fieldslibrary\fields\EntriesSourceDropdownField;
use celo4ever\fieldslibrary\fields\FormField;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\fields\TemplateField;
use celo4ever\fieldslibrary\fields\TextMarkEditor;
use celo4ever\fieldslibrary\fields\VideoLinkField;
use celo4ever\fieldslibrary\install\SiteInstaller;
use celo4ever\fieldslibrary\models\Settings;
use celo4ever\fieldslibrary\render\Renderer;
use celo4ever\fieldslibrary\render\SharpYuv;
use celo4ever\fieldslibrary\packages\ContentGuard;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\richtext\PlainToHtml;
use celo4ever\fieldslibrary\richtext\RichTextFields;
use celo4ever\fieldslibrary\services\Components;
use celo4ever\fieldslibrary\services\Forms;
use celo4ever\fieldslibrary\services\PageLinks;
use celo4ever\fieldslibrary\services\PresetRefIndex;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\services\Templates;
use yii\base\Event;

/**
 * Fields Library plugin
 *
 * @method static BaseFields|null getInstance()
 * @author celo4ever <fieldslibraryhelp@gmail.com>
 * @copyright celo4ever
 * @license https://craftcms.github.io/license/ Craft License
 */
class BaseFields extends Plugin
{
    public string $schemaVersion = '2.29.0';
    public bool $hasCpSection = true;
    public bool $hasCpSettings = true;

    // The words Craft's log must also redact (Security::$sensitiveKeywords): a Figma webhook's event carries the
    // site's passcode in its body, which Craft logs as the request context and its defaults (pass, key, …) leave whole.
    public const SENSITIVE_KEYWORDS = ['passcode'];

    // The subnav item of the plugin's settings page (Craft's own, settings/plugins/fields-library).
    public const SUBNAV_SETTINGS = 'settings';

    // Pre:  none
    // Post: returns the settings model, which Project Config (the settings page) and a site's config/fields-library.php
    //       fill (Settings)
    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    // Pre:  the plugin is installed, or not
    // Post: returns the site's Settings::$importerQa; false when no Craft application runs or the plugin is not loaded
    public static function importerQa(): bool
    {
        if (!class_exists(Craft::class, false) || Craft::$app === null) {
            return false;
        }
        $plugin = self::getInstance();
        $settings = $plugin?->getSettings();

        return $settings instanceof Settings && $settings->importerQa;
    }

    // Pre:  the plugin is installed, or not
    // Post: returns the site's Settings::$globals, the header and footer every page shows; the default (the library's
    //       nav and footer) when no Craft application runs or the plugin is not loaded
    public static function siteGlobals(): array
    {
        $settings = class_exists(Craft::class, false) && Craft::$app !== null ? self::getInstance()?->getSettings() : null;

        return ($settings instanceof Settings ? $settings : new Settings())->siteGlobals();
    }

    // Pre:  Craft has loaded the plugin
    // Post: returns the plugin; throws a LogicException when it is not loaded
    public static function instance(): self
    {
        return self::getInstance() ?? throw new \LogicException('Fields Library is not loaded.');
    }

    // Pre:  a $class component is registered under $id (config(), or a site's own)
    // Post: returns that component; throws a LogicException when it is missing or of another class
    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function service(string $id, string $class): object
    {
        $service = $this->get($id);
        if (!$service instanceof $class) {
            throw new \LogicException("Fields Library's component '{$id}' is not a {$class}.");
        }

        return $service;
    }

    // Pre:  Craft has loaded the plugin
    // Post: returns the preset storage service (Presets::SERVICE_ID)
    public static function presetsService(): Presets
    {
        return self::instance()->service(Presets::SERVICE_ID, Presets::class);
    }

    // Pre:  Craft has loaded the plugin
    // Post: returns the page templates service (Templates::SERVICE_ID)
    public static function templatesService(): Templates
    {
        return self::instance()->service(Templates::SERVICE_ID, Templates::class);
    }

    // Pre:  Craft has loaded the plugin
    // Post: returns the manifest engine service (Components::SERVICE_ID)
    public static function componentsService(): Components
    {
        return self::instance()->service(Components::SERVICE_ID, Components::class);
    }

    // Pre:  Craft has loaded the plugin
    // Post: returns the forms plugin service (Forms::SERVICE_ID)
    public static function formsService(): Forms
    {
        return self::instance()->service(Forms::SERVICE_ID, Forms::class);
    }

    // Pre:  Plugin::install() ran the Install migration (the v2 tables exist)
    // Post: the presets cache holds the presets Project Config already has (installed again, the plugin's table is new
    //       while Project Config kept them), then the site is set up for v2 (SiteInstaller::afterPluginInstall()): the
    //       prerequisites, the content model, the home page, pages and posts sections and the shipped presets, so a
    //       preset a person edited is no shipped preset to add again; skipped when the install comes from existing
    //       project config, and never throws
    protected function afterInstall(): void
    {
        try {
            $presets = Craft::$app->getProjectConfig()->get(Preset::CONFIG_ROOT);
            self::presetsService()->getManager()->rebuildCache(is_array($presets) ? $presets : []);
        } catch (\Throwable $e) {
            Craft::error('Fields Library install: the presets cache was not rebuilt from the project config: ' . $e->getMessage(), __METHOD__);
        }
        SiteInstaller::afterPluginInstall();
    }

    // Pre:  none
    // Post: returns the CP subnav, id => {label (untranslated), url}: the library's presets, the page templates, the
    //       components imported from Figma, and the Brand. A page selects its item with Craft's selectedSubnavItem, which
    //       Craft honours only on a URL under the item's own
    public static function subnav(): array
    {
        return [
            PresetsCpController::SECTION_PRESETS => ['label' => 'Presets', 'url' => PresetsCpController::ROUTE_PREFIX],
            'templates' => ['label' => 'Templates', 'url' => TemplatesController::PAGE_ROUTE],
            PresetsCpController::SECTION_IMPORTS => ['label' => 'Imports', 'url' => PresetsCpController::IMPORTS_PREFIX],
            'brand' => ['label' => 'Brand', 'url' => 'fields-library/brand'],
            self::SUBNAV_SETTINGS => ['label' => 'Settings', 'url' => 'settings/plugins/fields-library'],
        ];
    }

    // Pre:  none
    // Post: returns Craft's nav item of the plugin with subnav() as its subnav, the labels translated; Settings only for
    //       an admin, since Craft opens a plugin's settings page to admins alone
    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        if ($item !== null) {
            $subnav = self::subnav();
            if (!Craft::$app->getUser()->getIsAdmin()) {
                unset($subnav[self::SUBNAV_SETTINGS]);
            }
            $item['subnav'] = array_map(static fn (array $sub): array => ['label' => Craft::t('fields-library', $sub['label'])] + $sub, $subnav);
        }

        return $item;
    }

    // Pre:  the plugin is installed, or not
    // Post: returns the site's Settings::$sitePopups, whether every page holds the site-wide popups; true (the default)
    //       when no Craft application runs or the plugin is not loaded
    public static function sitePopups(): bool
    {
        $settings = class_exists(Craft::class, false) && Craft::$app !== null ? self::getInstance()?->getSettings() : null;

        return ($settings instanceof Settings ? $settings : new Settings())->sitePopups;
    }

    // Pre:  Craft runs
    // Post: returns handle => label of the site's global components, the header and footer the settings page offers
    //       (Settings::choices()); a component whose manifest does not load is left out
    public static function globalChoices(): array
    {
        $components = self::getInstance()?->get(Components::SERVICE_ID);

        return $components instanceof Components
            ? Settings::choices($components->getLibrary()->loadable(), static fn (string $set): ?string => Craft::$app->getGlobals()->getSetByHandle($set)?->name)
            : [];
    }

    // Pre:  Craft renders the plugin's settings page (read-only too, its inputs disabled)
    // Post: returns the page: the header and footer every page shows and its site-wide popups, each locked while
    //       config/fields-library.php sets it
    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('fields-library/_settings', [
            'settings' => $this->getSettings(),
            'choices' => self::globalChoices(),
            'locked' => self::lockedSettings(),
        ]);
    }

    // Pre:  the settings page was posted
    // Post: false while config/fields-library.php sets every setting the page shows: its locked inputs post nothing,
    //       and Craft stores every setting when none is posted (the config file's own included) in Project Config; with
    //       one posted, Craft replaces the stored settings with the posted ones, so the locked settings' stored values
    //       are kept here for afterSaveSettings() to put back
    public function beforeSaveSettings(): bool
    {
        $locked = self::lockedSettings();
        if (array_diff(self::PAGE_SETTINGS, $locked) === []) {
            return false;
        }
        $stored = Craft::$app->getProjectConfig()->get("plugins.{$this->handle}.settings");
        $this->lockedStored = array_intersect_key(is_array($stored) ? $stored : [], array_flip($locked));

        return parent::beforeSaveSettings();
    }

    // Pre:  beforeSaveSettings() ran for this save
    // Post: the stored values of the settings the page showed locked are back in Project Config beside the saved ones,
    //       so saving one setting never erases another that config/fields-library.php sets in this environment only
    public function afterSaveSettings(): void
    {
        parent::afterSaveSettings();
        if ($this->lockedStored !== []) {
            $projectConfig = Craft::$app->getProjectConfig();
            $path = "plugins.{$this->handle}.settings";
            $saved = $projectConfig->get($path);
            $projectConfig->set($path, self::keepLocked(is_array($saved) ? $saved : [], $this->lockedStored));
        }
        $this->lockedStored = [];
    }

    // Pre:  $saved are the settings Craft stored for a save; $locked the stored values of the settings locked meanwhile
    // Post: returns $saved with each locked setting's stored value, which the save left out
    public static function keepLocked(array $saved, array $locked): array
    {
        return $locked + $saved;
    }

    /** @var array<string, mixed> the stored values of the settings locked while the settings page is saved */
    private array $lockedStored = [];

    // The settings the settings page shows, each of which config/fields-library.php may set instead.
    private const PAGE_SETTINGS = ['globals', 'sitePopups'];

    // Pre:  Craft runs
    // Post: returns the settings of PAGE_SETTINGS the site's config/fields-library.php sets (for this environment), which
    //       win over the settings page, so it shows them locked
    private static function lockedSettings(): array
    {
        $config = Craft::$app->getConfig()->getConfigFromFile('fields-library');

        return is_array($config) ? array_values(array_filter(self::PAGE_SETTINGS, static fn (string $key): bool => array_key_exists($key, $config))) : [];
    }

    // Pre:  none
    // Post: returns the plugin's component config: the v2 manifest engine as Components::SERVICE_ID, preset storage
    //       as Presets::SERVICE_ID, the page templates as Templates::SERVICE_ID, Brand v2 as Brand::SERVICE_ID, the v2
    //       renderer as Renderer::SERVICE_ID and the site's forms plugin as Forms::SERVICE_ID
    public static function config(): array
    {
        return [
            'components' => [
                Components::SERVICE_ID => Components::class,
                Presets::SERVICE_ID => Presets::class,
                Templates::SERVICE_ID => Templates::class,
                Brand::SERVICE_ID => Brand::class,
                Renderer::SERVICE_ID => Renderer::class,
                Forms::SERVICE_ID => Forms::class,
            ],
        ];
    }

    // Pre:  called once by Craft while loading the plugin
    // Post: Craft's log redacts SENSITIVE_KEYWORDS too; the site's component packages are read from the configured
    //       Settings::$componentsPath; event handlers are attached, the '_fl' site template root and the fl Twig helper
    //       are registered, console requests use the console controller namespace, and the Project Config listeners
    //       (Brand, v2 component presets) are registered once Craft has initialized
    public function init(): void
    {
        parent::init();

        $security = Craft::$app->getSecurity();
        $security->sensitiveKeywords = array_values(array_unique([...$security->sensitiveKeywords, ...self::SENSITIVE_KEYWORDS]));
        $settings = $this->getSettings();
        if ($settings instanceof Settings) {
            $this->service(Components::SERVICE_ID, Components::class)->siteComponentsPath = $settings->componentsPath;
        }
        $this->attachEventHandlers();
        Event::on(View::class, View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS, [Renderer::class, 'registerSiteTemplateRoot']);
        SharpYuv::register();
        Craft::$app->getView()->registerTwigExtension($this->service(Renderer::SERVICE_ID, Renderer::class)->createTwigExtension());

        // Any code that creates an element query or loads Twig should be deferred until
        // after Craft is fully initialized, to avoid conflicts with other plugins/modules
        Craft::$app->onInit(function() {
            $this->service(Brand::SERVICE_ID, Brand::class)->registerConfigHandlers(Craft::$app->getProjectConfig());
            $this->registerComponentPresetListeners();
            // A template's slot changes reach the pages that follow it, on a CP save and on project-config/apply
            // (docs/specs/PAGE-TEMPLATES.md §4.6, B2).
            Craft::$app->getProjectConfig()
                ->onAdd(PageLinks::HANDLER_PATH, [PageLinks::class, 'onTemplatesChanged'])
                ->onUpdate(PageLinks::HANDLER_PATH, [PageLinks::class, 'onTemplatesChanged'])
                ->onRemove(PageLinks::HANDLER_PATH, [PageLinks::class, 'onTemplatesChanged']);
        });
    }

    // Pre:  the 'presets' component is registered in config()
    // Post: v2 component presets under 'fieldsLibrary.componentPresets.<component>.<uid>' sync to
    //       fieldslibrary_presets on add/update/remove, from a CP save or from project-config/apply
    private function registerComponentPresetListeners(): void
    {
        $presets = $this->service(Presets::SERVICE_ID, Presets::class);

        Craft::$app->getProjectConfig()
            ->onAdd(Presets::HANDLER_PATH, [$presets, 'handleChanged'])
            ->onUpdate(Presets::HANDLER_PATH, [$presets, 'handleChanged'])
            ->onRemove(Presets::HANDLER_PATH, [$presets, 'handleDeleted']);
    }

    // Pre:  none
    // Post: registers the AnchorField, AnimationField, EntriesSourceDropdownField, FormField, PresetField and
    //       VideoLinkField field types, and the v2 CP URL rules: the presets index at fields-library, the API (the
    //       animation parse included), preview, editor, Brand (on fields-library/brand), presets and imports pages
    private function attachEventHandlers(): void
    {
        Event::on(
            Fields::class,
            Fields::EVENT_REGISTER_FIELD_TYPES,
            function(RegisterComponentTypesEvent $event) {
                $event->types[] = AnchorField::class;
                $event->types[] = AnimationField::class;
                $event->types[] = EntriesSourceDropdownField::class;
                $event->types[] = FormField::class;
                $event->types[] = PresetField::class;
                $event->types[] = TemplateField::class;
                $event->types[] = VideoLinkField::class;
            },
        );

        // A linked page keeps its template's Sections and blocks (docs/specs/PAGE-TEMPLATES.md §4.6): no block deleted,
        // duplicated, copied, added or moved, and no save of a page that no longer fills its template.
        foreach ([Elements::EVENT_AUTHORIZE_DELETE, Elements::EVENT_AUTHORIZE_DELETE_FOR_SITE, Elements::EVENT_AUTHORIZE_DUPLICATE, Elements::EVENT_AUTHORIZE_DUPLICATE_AS_DRAFT, Elements::EVENT_AUTHORIZE_COPY] as $authorization) {
            Event::on(Elements::class, $authorization, [PageLinks::class, 'onAuthorizeChange']);
        }
        Event::on(Elements::class, Elements::EVENT_AUTHORIZE_SAVE, [PageLinks::class, 'onAuthorizeSave']);
        Event::on(Elements::class, Elements::EVENT_AFTER_SAVE_ELEMENT, [PresetRefIndex::class, 'onAfterSave']);
        Event::on(Elements::class, Elements::EVENT_AFTER_DELETE_ELEMENT, [PresetRefIndex::class, 'onAfterDelete']);
        Event::on(Elements::class, Elements::EVENT_AFTER_RESTORE_ELEMENT, [PresetRefIndex::class, 'onAfterRestore']);
        Event::on(NestedElementsController::class, Controller::EVENT_BEFORE_ACTION, [PageLinks::class, 'onNestedAction']);
        Event::on(Entry::class, Element::EVENT_BEFORE_SAVE, [PageLinks::class, 'onBeforePageSave']);

        // The plugin's one permission (docs/specs/PAGE-TEMPLATES.md decision 5): linking, detaching and making pages from
        // templates. Admins hold every permission.
        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            static function (RegisterUserPermissionsEvent $event): void {
                $event->permissions[] = [
                    'heading' => Craft::t('fields-library', 'Fields Library'),
                    'permissions' => [TemplateField::PERMISSION => ['label' => Craft::t('fields-library', 'Link pages to templates')]],
                ];
            },
        );

        // Stored plain text becomes HTML as the change that makes a kit rich text field read HTML is applied, CKEditor
        // installed or not: another environment's apply can install it in the same run.
        Event::on(Fields::class, Fields::EVENT_BEFORE_APPLY_FIELD_SAVE, [PlainToHtml::class, 'onFieldApply']);
        Event::on(Fields::class, Fields::EVENT_BEFORE_SAVE_FIELD_LAYOUT, [PlainToHtml::class, 'onLayoutSave']);

        // A site package's content is guarded where Craft applies a change, since `craft up` applies the YAML before
        // the package's migration runs.
        Event::on(Fields::class, Fields::EVENT_BEFORE_SAVE_FIELD_LAYOUT, [ContentGuard::class, 'onLayoutSave']);
        Event::on(Fields::class, Fields::EVENT_BEFORE_APPLY_FIELD_DELETE, [ContentGuard::class, 'onFieldDelete']);
        Event::on(Entries::class, Entries::EVENT_BEFORE_APPLY_ENTRY_TYPE_DELETE, [ContentGuard::class, 'onEntryTypeDelete']);

        // The «Styles» menu of the kit's CKEditor fields: the Brand's text marks (docs/figma/TEXT-MARKS.md). CKEditor is
        // the site's choice (docs/internal/records/LICENCES.md): without it the class is not there to listen to.
        if (RichTextFields::enabled()) {
            Event::on(CkeditorField::class, CkeditorField::EVENT_MODIFY_CONFIG, [TextMarkEditor::class, 'onConfig']);
            Event::on(CkeditorField::class, CkeditorField::EVENT_MODIFY_PURIFIER_CONFIG, [TextMarkEditor::class, 'onPurifierConfig']);
        }

        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function(RegisterUrlRulesEvent $event) {
                $event->rules['fields-library'] = 'fields-library/presets-cp/index';
                $event->rules = array_merge($event->rules, ApiController::cpUrlRules(), TemplatesController::cpUrlRules(), PageLinksController::cpUrlRules(), AnimationController::cpUrlRules(), PreviewController::cpUrlRules(), EditorController::cpUrlRules(), BrandController::cpUrlRules(true), PresetsCpController::cpUrlRules());
            },
        );

    }
}
