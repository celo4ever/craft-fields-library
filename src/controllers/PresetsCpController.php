<?php

namespace celo4ever\fieldslibrary\controllers;

use craft\helpers\App;
use craft\helpers\Cp;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use Craft;
use celo4ever\fieldslibrary\assetbundles\EditorAsset;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\customise\CraftCustomisations;
use celo4ever\fieldslibrary\customise\Customisations;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\Pipeline;
use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineApi;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\presets\ComponentCatalog;
use celo4ever\fieldslibrary\presets\ComponentView;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetHandle;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\services\Components;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\services\Reviews;
use celo4ever\fieldslibrary\services\Usage;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * The v2 presets and imports pages of the CP (docs/specs/P4-CONTRACTS.md §7.1–7.3), two sections of the plugin's
 * subnav (BaseFields::subnav()):
 * - Presets, the library: fields-library/presets, every component that is not a Figma import, grouped by
 *   manifest category, with preset counts and open reviews (E86, E87);
 * - Imports, the components imported from Figma (figma\build\ImportCatalog) and the import assembly line
 *   (docs/figma/ASSEMBLY-LINE.md §7, line\LineApi): fields-library/imports, a table of the Figma files with the
 *   count of each station; fields-library/imports/<fileKey>, one file's items as cards with their station, its
 *   components and the sets the line holds that are not imported yet (a file only the line holds has this page
 *   too); an item's review page, fields-library/imports/<fileKey>/<component>/review for an import and
 *   fields-library/imports/<fileKey>/<node>/review (the node in Figma's URL form, 2087-4348) for a set not imported
 *   yet, which redirects to the first once a package imports it;
 * - a component's grid: fields-library/presets/<component> for a library component, and
 *   fields-library/imports/<fileKey>/<component> for an imported one, so Craft's subnav, which selects an
 *   item only on a URL under the item's own, shows Imports there; presets/<component> of an imported
 *   component redirects to it. The grid is the component's presets as a thumbnail grid, a list for the
 *   'styles' category, grouped by spacing and heading for section (E88–E92), with create, duplicate, delete,
 *   import, default and review (N2–N7);
 * - fields-library/presets/<component>/new?variant=&from=: a create form (name, handle, variant, start
 *   from) whose POST creates the preset and redirects to the editor. Creating needs a POST, so a link can
 *   never create a preset by itself.
 * The listing pages are CP pages whose content is the 'index' entry of the editor build, booted from inlined
 * data-boot JSON; the sidebar lists the section's sources: the library components by category, or the
 * imported Figma files. While allowAdminChanges is false the pages carry Craft's read-only notice, the app
 * hides every write, and creating is refused (403). Needs 'accessPlugin-fields-library'.
 *
 * @internal
 */
class PresetsCpController extends Controller
{
    public const ROUTE_PREFIX = 'fields-library/presets';

    public const IMPORTS_PREFIX = 'fields-library/imports';

    // The subnav sections of the listing pages (BaseFields::subnav() keys).
    public const SECTION_PRESETS = 'presets';

    public const SECTION_IMPORTS = 'imports';

    public const TEMPLATE_INDEX = 'fields-library/presets/index';

    public const TEMPLATE_NEW = 'fields-library/presets/new';

    // The editor build entry the listing pages load (EditorAsset, vite.editor.config.ts).
    public const ENTRY = 'index';

    // Manifest categories in listing order, with their labels (translated by the caller).
    public const CATEGORIES = ['modules' => 'Modules', 'sections' => 'Sections', 'globals' => 'Globals', 'styles' => 'Styles'];

    // The sidebar's own icons: All components and All imports, and a Figma file (Figma's mark, Craft's brand set).
    public const ALL_ICON = 'grid-2';

    public const FIGMA_ICON = '@app/icons/brands/figma.svg';

    // Version of the boot payload's shape.
    public const BOOT_VERSION = 1;

    // The blocks the listing groups components in: the library's categories, the site's own components, and what came
    // from Figma (an import, connected or detached).
    public const GROUP_LIBRARY = 'library';

    public const GROUP_CUSTOM = 'custom';

    public const GROUP_IMPORTED = 'imported';

    // A Figma node id in the review route, in Figma's URL form: '2087:4348' is written 2087-4348.
    public const NODE_PATTERN = '\d+-\d+';

    // Pre:  none
    // Post: returns the CP URL rules, pattern => route, for UrlManager::EVENT_REGISTER_CP_URL_RULES; 'new'
    //       is a literal segment, and EditorController's <uid> rule only matches a UUID, so they never meet;
    //       an imported component's grid and create form are the same routes with the fileKey of its Figma
    //       file
    public static function cpUrlRules(): array
    {
        $p = self::ROUTE_PREFIX;
        $i = self::IMPORTS_PREFIX;
        $component = '<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>';
        $fileKey = '<fileKey:' . ImportCatalog::FILE_KEY_PATTERN . '>';

        return [
            "GET {$p}" => 'fields-library/presets-cp/index',
            "GET {$p}/{$component}/new" => 'fields-library/presets-cp/new',
            "POST {$p}/{$component}/new" => 'fields-library/presets-cp/create',
            "GET {$p}/{$component}" => 'fields-library/presets-cp/component',
            "GET {$i}" => 'fields-library/presets-cp/imports',
            "GET {$i}/{$fileKey}" => 'fields-library/presets-cp/import',
            "GET {$i}/{$fileKey}/{$component}" => 'fields-library/presets-cp/component',
            "GET {$i}/{$fileKey}/{$component}/new" => 'fields-library/presets-cp/new',
            "POST {$i}/{$fileKey}/{$component}/new" => 'fields-library/presets-cp/create',
            "GET {$i}/{$fileKey}/{$component}/review" => 'fields-library/presets-cp/review',
            "GET {$i}/{$fileKey}/<node:" . self::NODE_PATTERN . '>/review' => 'fields-library/presets-cp/review-node',
        ];
    }

    // Pre:  Craft's checks (login, CP access, CSRF on POST) ran in parent::beforeAction()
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

    // Pre:  GET
    // Post: returns the presets index page: every library component by category with counts and open reviews
    public function actionIndex(): Response
    {
        return $this->listingPage('index', null);
    }

    // Pre:  GET
    // Post: returns the imports index page: the imported Figma files as a table
    public function actionImports(): Response
    {
        return $this->listingPage('imports', null);
    }

    // Pre:  GET; $fileKey comes from the route
    // Post: returns the page of the Figma file $fileKey: its items as cards; 404 when no component comes from that
    //       file and the import line holds nothing of it
    public function actionImport(string $fileKey): Response
    {
        $files = LineApi::craft()->files();
        self::requireFile($this->importCatalog(), $files, $fileKey);

        return $this->listingPage('import', null, $fileKey, null, $files);
    }

    // Pre:  GET; $fileKey and $component come from the route
    // Post: returns the review page of imported component $component (reviewPage()); 404 for an unknown component, or
    //       one not imported from $fileKey
    public function actionReview(string $fileKey, string $component): Response
    {
        self::requireView($this->presets()->getCatalog(), $component);
        $imports = $this->importCatalog();
        self::sectionRedirect($component, $imports->importOf($component), $fileKey);

        return $this->reviewPage($fileKey, (string) ($imports->sourceOf($component)['nodeId'] ?? ''), $component);
    }

    // Pre:  GET; $fileKey and $node (Figma's URL form, 2087-4348) come from the route
    // Post: redirects to the review page of the import of that node when a package imports it (the first by handle),
    //       else returns the review page of the set the line holds (reviewPage()); 404 when the line holds nothing of
    //       it
    public function actionReviewNode(string $fileKey, string $node): Response
    {
        $nodeId = self::nodeOfSegment($node);
        foreach ($this->importCatalog()->import($fileKey)['components'] ?? [] as $component) {
            if ($component['nodeId'] === $nodeId) {
                return $this->redirect(UrlHelper::cpUrl(self::reviewPath($fileKey, $component['handle'], $nodeId)));
            }
        }

        return $this->reviewPage($fileKey, $nodeId, null);
    }

    // Pre:  GET; $component and, on an imported component's route, $fileKey come from the route
    // Post: returns the component's preset grid page; presets/<component> of an imported component redirects
    //       to its imports URL, the query kept (sectionRedirect()); 404 for an unknown component, or for a
    //       fileKey the component was not imported from
    public function actionComponent(string $component, ?string $fileKey = null): Response
    {
        self::requireView($this->presets()->getCatalog(), $component);
        $redirect = self::sectionRedirect($component, $this->importCatalog()->importOf($component), $fileKey);
        if ($redirect !== null) {
            return $this->redirect(UrlHelper::cpUrl($redirect, $this->request->getQueryParamsWithoutPath()));
        }

        return $this->listingPage('component', $component);
    }

    // Pre:  GET; $component and, on an imported component's route, $fileKey come from the route; optional
    //       queries 'variant' and 'from' (a preset uid)
    // Post: returns the create form of a $component preset, prefilled from the query (suggest()), in the
    //       component's section; presets/<component>/new of an imported component redirects to its imports
    //       URL, the query kept; 404 for an unknown component, variant or 'from' preset of another component,
    //       or for a fileKey the component was not imported from
    public function actionNew(string $component, ?string $fileKey = null): Response
    {
        $view = self::requireView($this->presets()->getCatalog(), $component);
        $redirect = self::sectionRedirect($component, $this->importCatalog()->importOf($component), $fileKey, '/new');
        if ($redirect !== null) {
            return $this->redirect(UrlHelper::cpUrl($redirect, $this->request->getQueryParamsWithoutPath()));
        }
        $from = $this->fromPreset($component, $this->request->getQueryParam('from'));
        $variant = $from->variant ?? self::resolveVariant($view, $this->request->getQueryParam('variant'));
        $taken = array_map(static fn (Preset $p): string => $p->handle, $this->presets()->getAll($component));

        return $this->newPage($view, self::suggest($from, $taken, (string) ($view->variants[$variant]['label'] ?? $variant)) + ['variant' => $variant, 'from' => $from?->uid], []);
    }

    // Pre:  POST with name, handle, variant and an optional from (a preset uid of $component); $fileKey comes
    //       from an imported component's route
    // Post: creates the preset (the variant's canonical empty settings, or a copy of from's settings, as a
    //       'user' preset) and redirects to its editor in the component's section (componentPath()) with a
    //       notice; invalid input re-renders the form with the field errors; 403 while read-only; 404 for an
    //       unknown component or from preset, or for a fileKey the component was not imported from. A POST is
    //       never redirected, so one to presets/<component>/new of an imported component is still taken
    public function actionCreate(string $component, ?string $fileKey = null): Response
    {
        $this->requirePostRequest();
        $view = self::requireView($this->presets()->getCatalog(), $component);
        $import = $this->importCatalog()->importOf($component);
        if ($fileKey !== null) {
            self::sectionRedirect($component, $import, $fileKey);
        }
        if (!$this->presets()->canEdit()) {
            throw new ForbiddenHttpException(DesignAccess::locked() ? DesignAccess::reason() : PresetManager::READ_ONLY_REASON);
        }

        $input = [
            'name' => (string) $this->request->getBodyParam('name', ''),
            'handle' => (string) $this->request->getBodyParam('handle', ''),
            'variant' => (string) $this->request->getBodyParam('variant', ''),
            'from' => $this->request->getBodyParam('from') ?: null,
        ];
        $result = $this->presets()->save(self::draft($view, $input, $this->fromPreset($component, $input['from'])));
        if ($result->preset !== null) {
            $this->setSuccessFlash(Craft::t('fields-library', 'Preset created.'));

            return $this->redirect(UrlHelper::cpUrl(self::componentPath($component, $import) . '/' . $result->preset->uid));
        }

        $this->response->setStatusCode(400);

        return $this->newPage($view, $input, self::fieldErrors($result->errors));
    }

    // Pre:  $page is 'index', 'component', 'imports' or 'import'; $views are the components in discovery
    //       order; $presets every stored preset; $reviews the review payloads of the stored presets
    //       (Reviews::listing(), any status); $categoryLabels maps category => label; $urls holds api, preview,
    //       cp, presets and imports (the CP URLs of the API, the preview route, the plugin, the presets index
    //       and the imports index); $csrf holds name and token; $imports is the import catalogue of $views
    //       (null: no import); $fileKey is the 'import' page's Figma file; $styleFiles maps a style preset's uid to
    //       {fileKey, fileName} of the Figma file map.json names for it (styleFiles()); $variant is the component page's
    //       ?variant= (the layer variant whose presets it lists, null for the component's own); $usage is
    //       Usage::places() of the component page's component
    // Post: returns the listing page's data-boot payload:
    //       {version, page, component, canEdit, urls, csrfTokenName, csrfToken, categories: [{key, label}]
    //       (the CATEGORIES order, then unknown categories, only those with components), components:
    //       [{handle, name, category, icon, variants: [{name, label, nodes, element, layer}], layers (its layer variants,
    //       listed apart: [{name, label, url (its grid), icon, presetCount, preview}]), presetCount (its presets but its
    //       layers'), openReviews,
    //       import (the fileKey of its Figma file, or null), group (GROUP_IMPORTED for an import or a detached one,
    //       GROUP_CUSTOM for a site package marked own, else GROUP_LIBRARY), origin ({fileKey, fileName, detached} of
    //       the Figma file it came from, the catalogue's current name for an import, or null), preview ({uid, variant} of
    //       the preset its index card previews: its default, else its first by sortOrder; null without presets)}],
    //       manifest (the component page's {handle, name,
    //       category, variants, toggles, options}, else null), variant (the component page's $variant when it is one of
    //       its layer variants, else null), usage (the component page's $usage, else empty), presets (the component page's preset payloads
    //       with version, sortOrder order; the import page's, every component's of its Figma file; else []), reviews (the component page's reviews, else the open
    //       reviews of every component), section ('imports' on the imports pages and an imported component's
    //       page, else 'presets'), import (the fileKey of the import page, or of the component page's
    //       import, else null), imports (the catalogue's imports, by name, each with openReviews, the open
    //       reviews of its components, and each component with its station on the import line and its
    //       openProblems, the open and sent ones, from $line: handle => {station, openProblems}, line\Line::stations();
    //       null and 0 for a component it lacks), line (on the Imports section's pages, {files: $files}, the import
    //       line's board by Figma file, line\LineApi::files(); else null), review (the 'review' page's item view,
    //       line\LineApi::view(), else null), brandFigma ({fileKey, fileName} of the Figma file the Brand was
    //       loaded from, $brandFigma, null when it has none), admin (whether the CP user is an admin, $admin), styleOrigins (on the component page, uid => {fileKey,
    //       fileName} of each of its presets $styleFiles names, else []), styles (on the import page, the preset payloads
    //       of the style presets $styleFiles gives its file, by component, then sortOrder, then name, else [])}; each
    //       component also has customisation, how the site
    //       customises it (Customisations::summary() of $customisations, handle => Customisations::of()'s entry), or
    //       null. The 'import' page is also a file only $files holds; the 'review' page
    //       is $review's item, its component the item's handle (null when it is not imported) and its import the
    //       item's file. An unknown component falls back to the index, an unknown file to the imports index
    public static function boot(string $page, ?string $component, array $views, array $presets, array $reviews, bool $canEdit, array $categoryLabels, array $urls, array $csrf, ?ImportCatalog $imports = null, ?string $fileKey = null, array $line = [], array $files = [], ?array $review = null, ?array $brandFigma = null, array $customisations = [], bool $admin = false, array $styleFiles = [], ?string $variant = null, array $usage = [], bool $structure = false): array
    {
        $fileName = static fn (string $key): string => (string) ($imports?->import($key)['name'] ?? array_column($files, 'name', 'fileKey')[$key] ?? $key);
        $layers = [];
        foreach ($views as $view) {
            foreach ($view->variantNames() as $name) {
                if ($view->definition()->isLayer((string) $name)) {
                    $layers[$view->handle][(string) $name] = true;
                }
            }
        }
        // A layer variant's presets are listed apart from its component's (listingKey()): counted and previewed apart.
        $counts = [];
        $previews = [];
        foreach ($presets as $preset) {
            $key = self::listingKey($preset->component, isset($layers[$preset->component][$preset->variant]) ? $preset->variant : null);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $held = $previews[$key] ?? null;
            if ($held === null || (!$held->isDefault && ($preset->isDefault || ($preset->sortOrder ?? PHP_INT_MAX) < ($held->sortOrder ?? PHP_INT_MAX)))) {
                $previews[$key] = $preset;
            }
        }
        $open = [];
        foreach ($reviews as $presetReview) {
            if (($presetReview['status'] ?? null) === Reviews::STATUS_OPEN && isset($presetReview['component'])) {
                $open[$presetReview['component']] = ($open[$presetReview['component']] ?? 0) + 1;
            }
        }

        $components = [];
        $used = [];
        $manifest = null;
        foreach ($views as $view) {
            $variants = [];
            $listedApart = [];
            foreach ($view->variants as $name => $def) {
                $layer = isset($layers[$view->handle][(string) $name]);
                $variants[] = ['name' => (string) $name, 'label' => (string) ($def['label'] ?? $name), 'nodes' => count($def['nodes'] ?? []), 'element' => ComponentDefinition::rendersElement(is_array($def['nodes'] ?? null) ? $def['nodes'] : []), 'layer' => $layer];
                if ($layer) {
                    $key = self::listingKey($view->handle, (string) $name);
                    $listedApart[] = [
                        'name' => (string) $name,
                        'label' => (string) ($def['label'] ?? $name),
                        'url' => self::withQuery((string) ($urls['presets'] ?? '') . '/' . $view->handle, ['variant' => (string) $name]),
                        'icon' => (string) ($view->definition()->variant((string) $name)['icon'] ?? $view->icon),
                        'presetCount' => $counts[$key] ?? 0,
                        'preview' => isset($previews[$key]) ? ['uid' => $previews[$key]->uid, 'variant' => $previews[$key]->variant] : null,
                    ];
                }
            }
            $customisation = Customisations::summary($customisations[$view->handle] ?? null);
            $origin = $imports?->originOf($view->handle);
            $components[] = [
                'handle' => $view->handle,
                'name' => $view->name,
                'category' => $view->category,
                'icon' => $view->icon,
                'variants' => $variants,
                'layers' => $listedApart,
                'presetCount' => $counts[$view->handle] ?? 0,
                'openReviews' => $open[$view->handle] ?? 0,
                'import' => $imports?->importOf($view->handle),
                'customisation' => $customisation,
                'group' => match (true) {
                    $origin !== null => self::GROUP_IMPORTED,
                    in_array('own', $customisation['marks'] ?? [], true) => self::GROUP_CUSTOM,
                    default => self::GROUP_LIBRARY,
                },
                'origin' => $origin === null ? null : ['fileKey' => $origin['fileKey'], 'fileName' => $origin['detached'] ? $origin['fileName'] : $fileName($origin['fileKey']), 'detached' => $origin['detached']],
                'preview' => isset($previews[$view->handle]) ? ['uid' => $previews[$view->handle]->uid, 'variant' => $previews[$view->handle]->variant] : null,
            ];
            $used[$view->category] = true;
            if ($page === 'component' && $view->handle === $component) {
                $manifest = [
                    'handle' => $view->handle,
                    'name' => $view->name,
                    'category' => $view->category,
                    'variants' => $variants,
                    'toggles' => (object) $view->toggles,
                    'options' => (object) $view->options,
                ];
            }
        }

        $categories = [];
        foreach (array_merge(array_keys(self::CATEGORIES), array_keys($used)) as $key) {
            if (isset($used[$key]) && !isset($categories[$key])) {
                $categories[$key] = ['key' => (string) $key, 'label' => (string) ($categoryLabels[$key] ?? ucfirst((string) $key))];
            }
        }

        $isComponent = $page === 'component' && $manifest !== null;
        $isImport = $page === 'import' && $fileKey !== null && ($imports?->import($fileKey) !== null || in_array($fileKey, array_column($files, 'fileKey'), true));
        $isReview = $page === 'review' && $review !== null;
        $import = match (true) {
            $isComponent => $imports?->importOf((string) $component),
            $isImport => $fileKey,
            $isReview => (string) $review['ref']['fileKey'],
            default => null,
        };
        $resolved = match (true) {
            $isComponent => 'component',
            $isImport => 'import',
            $isReview => 'review',
            $page === 'imports' || $page === 'import' || $page === 'review' => 'imports',
            default => 'index',
        };
        $inImports = $resolved === 'imports' || $resolved === 'import' || $resolved === 'review' || $import !== null;

        $importList = [];
        $fileHandles = [];
        foreach ($imports?->imports() ?? [] as $entry) {
            if ($isImport && $entry['fileKey'] === $fileKey) {
                $fileHandles = array_column($entry['components'], 'handle');
            }
            $entry['components'] = array_map(static fn (array $c): array => $c + [
                'station' => $line[$c['handle']]['station'] ?? null,
                'openProblems' => (int) ($line[$c['handle']]['openProblems'] ?? 0),
            ], $entry['components']);
            $importList[] = $entry + ['openReviews' => array_sum(array_map(static fn (array $c): int => $open[$c['handle']] ?? 0, $entry['components']))];
        }

        return [
            'version' => self::BOOT_VERSION,
            'page' => $resolved,
            'component' => match (true) {
                $isComponent => $component,
                $isReview => $review['ref']['handle'] ?? null,
                default => null,
            },
            'canEdit' => $canEdit,
            'urls' => $urls,
            'csrfTokenName' => (string) ($csrf['name'] ?? ''),
            'csrfToken' => (string) ($csrf['token'] ?? ''),
            'categories' => array_values($categories),
            'components' => $components,
            'manifest' => $manifest,
            'variant' => $isComponent && $variant !== null && isset($layers[(string) $component][$variant]) ? $variant : null,
            // Where each preset of the component page is used, its card's badge: uid => {places, presets}.
            'usage' => (object) ($isComponent ? $usage : []),
            'presets' => array_values(array_map(PresetVersion::payload(...), array_filter($presets, static fn (Preset $p): bool => $isComponent
                ? $p->component === $component
                : in_array($p->component, $fileHandles, true)))),
            'reviews' => array_values(array_filter($reviews, static fn (array $r): bool => $isComponent
                ? ($r['component'] ?? null) === $component
                : ($r['status'] ?? null) === Reviews::STATUS_OPEN)),
            'section' => $inImports ? self::SECTION_IMPORTS : self::SECTION_PRESETS,
            'import' => $import,
            'imports' => $importList,
            'line' => $inImports ? ['files' => array_values($files)] : null,
            'review' => $isReview ? $review : null,
            // The Figma file the Brand was loaded from: an import of another file is «Brand not active» until its file
            // is loaded into the Brand (docs/specs/P4-BRAND.md §9).
            'brandFigma' => $brandFigma === null ? null : ['fileKey' => (string) ($brandFigma['fileKey'] ?? ''), 'fileName' => (string) ($brandFigma['fileName'] ?? '')],
            // Whether the CP user is an admin, for the admin's actions the page offers (removing a file from Imports).
            'admin' => $admin,
            // Whether the index offers New component (Structure mode, docs/specs/STRUCTURE-MODE.md §3): an admin, devMode,
            // admin changes allowed.
            'structure' => $structure && $canEdit && $admin,
            'styleOrigins' => $isComponent ? self::styleOrigins($presets, $styleFiles, (string) $component) : [],
            'styles' => $isImport ? self::stylesOf($presets, (string) $fileKey, $styleFiles) : [],
        ];
    }

    // Pre:  $presets are stored presets; $styleFiles as boot()'s (styleFiles())
    // Post: returns uid => {fileKey, fileName} for each preset, of $component when given, that $styleFiles names and an
    //       import made (source import), in $presets order: map.json may also point a Figma variant at a preset the site
    //       already had, which came from no Figma file; the editor's style picker groups the styles by it too
    public static function styleOrigins(array $presets, array $styleFiles, ?string $component = null): array
    {
        $origins = [];
        foreach ($presets as $preset) {
            $origin = $preset->source === Preset::SOURCE_IMPORT ? ($styleFiles[$preset->uid] ?? null) : null;
            if (($component === null || $preset->component === $component) && $origin !== null) {
                $origins[$preset->uid] = $origin;
            }
        }

        return $origins;
    }

    // Pre:  $presets are stored presets; $styleFiles as boot()'s
    // Post: returns the payloads (PresetVersion::payload()) of the presets $styleFiles gives Figma file $fileKey and an
    //       import made (styleOrigins()), by component, then sortOrder, then name
    private static function stylesOf(array $presets, string $fileKey, array $styleFiles): array
    {
        $styles = array_values(array_filter($presets, static fn (Preset $p): bool => $p->source === Preset::SOURCE_IMPORT && ($styleFiles[$p->uid]['fileKey'] ?? null) === $fileKey));
        usort($styles, static fn (Preset $a, Preset $b): int => strcmp($a->component, $b->component) ?: (($a->sortOrder ?? PHP_INT_MAX) <=> ($b->sortOrder ?? PHP_INT_MAX)) ?: strcasecmp($a->name, $b->name));

        return array_map(PresetVersion::payload(...), $styles);
    }

    // Pre:  $import is the fileKey of the Figma file $component was imported from, or null
    // Post: returns the CP path of $component's grid in its section, below which its other pages live
    //       (<path>/new, <path>/<uid>, <path>/review): IMPORTS_PREFIX/<fileKey>/<component> for an imported
    //       component, so Craft's subnav selects Imports there, else ROUTE_PREFIX/<component>
    public static function componentPath(string $component, ?string $import): string
    {
        return $import === null ? self::ROUTE_PREFIX . "/{$component}" : self::IMPORTS_PREFIX . "/{$import}/{$component}";
    }

    // Pre:  $fileKey is the item's Figma file; $handle the component imported from it, or null when it is not
    //       imported; $nodeId its Figma node ('2087:4348')
    // Post: returns the CP path of the item's review page: <componentPath>/review for an import, else
    //       IMPORTS_PREFIX/<fileKey>/<node>/review with the node in Figma's URL form (nodeSegment())
    public static function reviewPath(string $fileKey, ?string $handle, string $nodeId): string
    {
        return $handle === null ? self::IMPORTS_PREFIX . "/{$fileKey}/" . self::nodeSegment($nodeId) . '/review' : self::componentPath($handle, $fileKey) . '/review';
    }

    // Pre:  $nodeId is a Figma node id
    // Post: returns it in Figma's URL form, every ':' written '-' ('2087:4348' → '2087-4348')
    public static function nodeSegment(string $nodeId): string
    {
        return str_replace(':', '-', $nodeId);
    }

    // Pre:  $segment matches NODE_PATTERN
    // Post: returns the Figma node id it writes ('2087-4348' → '2087:4348')
    public static function nodeOfSegment(string $segment): string
    {
        return str_replace('-', ':', $segment);
    }

    // Pre:  $import is the fileKey of the Figma file $component was imported from, or null; $fileKey is the
    //       route's (an imports URL), or null (a presets URL); $tail is the page's path below the component's
    //       ('' for its grid, '/new', '/<uid>')
    // Post: returns the CP path the request must be redirected to, componentPath() . $tail, or null when it is
    //       at that page's own URL; throws NotFoundHttpException for an imports URL whose file the component
    //       does not come from
    public static function sectionRedirect(string $component, ?string $import, ?string $fileKey, string $tail = ''): ?string
    {
        if ($fileKey !== null) {
            return $import === $fileKey ? null : throw new NotFoundHttpException("Component '{$component}' was not imported from Figma file '{$fileKey}'.");
        }

        return $import === null ? null : self::componentPath($component, $import) . $tail;
    }

    // Pre:  $page is the kind of page: 'imports' (the imports index), 'import' (a file's page), 'component'
    //       (an imported component's grid) or 'preset' (its editor or create form); $labels holds 'plugin' and
    //       'imports', translated; $file is the page's import {fileKey, name} past the imports index;
    //       $component is {handle, name} on a 'preset' page
    // Post: returns the crumbs [{label, path}] of a page in the Imports section, its ancestors (Craft prints
    //       the page's own title): Fields Library, then Imports past the index, the file below its page, and
    //       the component below its grid
    public static function importCrumbs(string $page, array $labels, ?array $file = null, ?array $component = null): array
    {
        $depth = array_search($page, ['imports', 'import', 'component', 'preset'], true);
        $crumbs = [['label' => (string) $labels['plugin'], 'path' => 'fields-library']];
        if ($depth >= 1) {
            $crumbs[] = ['label' => (string) $labels['imports'], 'path' => self::IMPORTS_PREFIX];
        }
        if ($depth >= 2 && $file !== null) {
            $crumbs[] = ['label' => (string) $file['name'], 'path' => self::IMPORTS_PREFIX . '/' . $file['fileKey']];
        }
        if ($depth >= 3 && $file !== null && $component !== null) {
            $crumbs[] = ['label' => (string) $component['name'], 'path' => self::componentPath((string) $component['handle'], (string) $file['fileKey'])];
        }

        return $crumbs;
    }

    // Pre:  as importCrumbs(); $file null outside the Imports section
    // Post: returns importCrumbs() with Craft's translated labels and CP URLs, [{label, url}], as the CP
    //       layout's crumbs take them; null for a page of a library component ($file null on a 'component' or
    //       'preset' page)
    public static function cpImportCrumbs(string $page, ?array $file, ?array $component = null): ?array
    {
        if ($file === null && ($page === 'component' || $page === 'preset')) {
            return null;
        }
        $labels = ['plugin' => Craft::t('fields-library', 'Fields Library'), 'imports' => Craft::t('fields-library', 'Imports')];

        return array_map(static fn (array $crumb): array => ['label' => $crumb['label'], 'url' => UrlHelper::cpUrl($crumb['path'])], self::importCrumbs($page, $labels, $file, $component));
    }

    // Pre:  none
    // Post: returns the import of Figma file $fileKey in $catalog; throws NotFoundHttpException when no
    //       component comes from it
    public static function requireImport(ImportCatalog $catalog, string $fileKey): array
    {
        return $catalog->import($fileKey) ?? throw new NotFoundHttpException("No component was imported from Figma file '{$fileKey}'.");
    }

    // Pre:  $files is LineApi::files()
    // Post: returns {fileKey, name} of Figma file $fileKey: its import's name, or, for a file only the import line
    //       holds, 'Figma file <key>' (translated); throws NotFoundHttpException when neither has it
    public static function requireFile(ImportCatalog $catalog, array $files, string $fileKey): array
    {
        $import = $catalog->import($fileKey);
        if ($import !== null) {
            return ['fileKey' => $fileKey, 'name' => $import['name']];
        }
        foreach ($files as $file) {
            if ($file['fileKey'] === $fileKey) {
                return ['fileKey' => $fileKey, 'name' => Craft::t('fields-library', 'Figma file {fileKey}', ['fileKey' => $fileKey])];
            }
        }

        throw new NotFoundHttpException("No component was imported from Figma file '{$fileKey}', and the import line holds nothing of it.");
    }

    // Pre:  $taken are the handles $component's presets use; $variantLabel names the variant
    // Post: returns ['name', 'handle'] for a new preset: from a preset, '<name> (copy)' and the first free
    //       '<handle>-copy[-n]'; else 'New <variant label> preset' and the first free handle of that name
    //       (PresetHandle::fromName(), PresetHandle::free())
    public static function suggest(?Preset $from, array $taken, string $variantLabel): array
    {
        $used = array_flip($taken);
        $isTaken = static fn (string $candidate): bool => isset($used[$candidate]);
        if ($from !== null) {
            return ['name' => $from->name . ' (copy)', 'handle' => PresetHandle::free($from->handle . '-copy', $isTaken)];
        }
        $name = 'New ' . strtolower($variantLabel) . ' preset';

        return ['name' => $name, 'handle' => PresetHandle::free(PresetHandle::fromName($name), $isTaken)];
    }

    // Pre:  $input holds the form's name, handle and variant; $from is the start-from preset (of $view's
    //       component) or null
    // Post: returns the 'user' preset the form asks to save: the trimmed name and handle, the variant (from's
    //       when given, else the input's) and the settings (from's, else the variant's initial settings,
    //       ComponentView::initialSettings()). Nothing is checked here: the save validates the name, the
    //       handle and the variant (PresetManager::prepare()) and fieldErrors() files its errors by field
    public static function draft(ComponentView $view, array $input, ?Preset $from): Preset
    {
        $variant = $from->variant ?? trim((string) ($input['variant'] ?? ''));

        return new Preset(
            '',
            $view->handle,
            $variant,
            trim((string) ($input['handle'] ?? '')),
            trim((string) ($input['name'] ?? '')),
            $from->settingsVersion ?? $view->settingsVersion,
            $from->settings ?? $view->initialSettings($variant),
            null,
            Preset::SOURCE_USER,
        );
    }

    // Pre:  $errors are ValidationOutcome errors
    // Post: returns form field => list of messages: name, handle and variant by their path; everything else
    //       (settings, the request) under ''
    public static function fieldErrors(array $errors): array
    {
        $fields = [];
        foreach ($errors as $error) {
            $path = (string) ($error['path'] ?? '');
            $field = in_array($path, ['name', 'handle', 'variant'], true) ? $path : '';
            $fields[$field][] = (string) ($error['message'] ?? $error['code'] ?? '');
        }

        return $fields;
    }

    // Pre:  $url is a CP URL, in either of Craft's forms (a path, or index.php?p=<path>)
    // Post: returns $url with $query appended, after '&' when it already has a query, else after '?'
    public static function withQuery(string $url, array $query): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    // Pre:  none
    // Post: returns the key a component's presets are counted and previewed under in the listing: its handle, or
    //       '<handle>/<variant>' for a layer variant's, which the listing shows apart from its component
    public static function listingKey(string $component, ?string $layer): string
    {
        return $layer === null ? $component : "{$component}/{$layer}";
    }

    // Pre:  $page is 'index', 'component' (then $component is a known component), 'imports', 'import' (then
    //       $fileKey is a file of the import catalogue or of $files) or 'review' (then $review is the item's view,
    //       line\LineApi::view(), and $component its handle or null); $files is LineApi::files() when the caller
    //       read it (null: read here for the Imports section's pages)
    // Post: returns the listing page with its boot JSON, its sidebar data and the editor build's 'index'
    //       entry registered (a notice instead when the build is missing)
    private function listingPage(string $page, ?string $component, ?string $fileKey = null, ?array $review = null, ?array $files = null): Response
    {
        $presets = $this->presets();
        $all = $presets->getAll();
        $views = $this->views();
        $imports = $this->importCatalog();
        $labels = array_map(static fn (string $label): string => Craft::t('fields-library', $label), self::CATEGORIES);
        $files ??= $page === 'index' || ($page === 'component' && $imports->importOf((string) $component) === null) ? [] : LineApi::craft()->files();
        $boot = self::boot(
            $page,
            $component,
            $views,
            $all,
            Reviews::craft()->listing($all),
            $presets->canEdit(),
            $labels,
            self::urls(),
            ['name' => $this->request->csrfParam, 'token' => $this->request->getCsrfToken()],
            $imports,
            $fileKey,
            Line::craft()->stations(ItemRef::allOf($imports)),
            $files,
            $review,
            Brand::service()->current()['source'] ?? null,
            CraftCustomisations::current(),
            Craft::$app->getUser()->getIsAdmin(),
            // Only a component's grid and a file's page show where a style preset came from.
            $page === 'component' || $page === 'import' ? self::styleFiles($imports, $files !== [] ? $files : LineApi::craft()->files()) : [],
            $page === 'component' && is_string($this->request->getQueryParam('variant')) ? $this->request->getQueryParam('variant') : null,
            $page === 'component' && $component !== null ? Usage::craft()->places($component) : [],
            App::devMode(),
        );
        $assets = self::hasEntry() ? EditorAsset::registerEntry($this->getView(), self::ENTRY) : null;
        $importFile = $boot['import'] !== null ? self::fileOf($imports, $files, $boot['import']) : null;
        $reviewed = $boot['page'] === 'review' ? self::reviewedName($boot['review'], $boot['component'] === null ? null : $this->view($boot['component'])) : null;
        $title = match ($boot['page']) {
            'component' => $boot['variant'] !== null ? (string) (array_column($boot['manifest']['variants'], 'label', 'name')[$boot['variant']] ?? $boot['manifest']['name']) : $boot['manifest']['name'],
            'import' => $importFile['name'] ?? '',
            'review' => Craft::t('fields-library', 'Import review: {name}', ['name' => $reviewed]),
            'imports' => Craft::t('fields-library', 'Imports'),
            default => Craft::t('fields-library', 'Fields Library'),
        };
        $crumbs = match (true) {
            $boot['section'] !== self::SECTION_IMPORTS => null,
            $boot['page'] === 'review' && $boot['component'] !== null => self::cpImportCrumbs('preset', $importFile, ['handle' => $boot['component'], 'name' => $reviewed]),
            $boot['page'] === 'review' => self::cpImportCrumbs('component', $importFile),
            default => self::cpImportCrumbs($boot['page'], $importFile),
        };

        return $this->renderTemplate(self::TEMPLATE_INDEX, [
            'title' => $title,
            'boot' => $boot,
            'bootJson' => json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            'buildMissing' => $assets === null,
            'contentNotice' => $presets->canEdit() ? null : (DesignAccess::locked() ? DesignAccess::notice() : Cp::readOnlyNoticeHtml()),
            'selected' => $boot['component'],
            'importFile' => $importFile,
            'importCrumbs' => $crumbs,
            'icons' => self::sidebarIcons($views),
        ]);
    }

    // Pre:  Craft runs; $views are the listing's components
    // Post: returns the sidebar's icons as SVG markup (Cp::iconSvg(), each name drawn once): 'all', 'figma' and 'toggle'
    //       (a block heading's, Craft's angle-down), each component's handle => ComponentDefinition::sidebarIcon(), and
    //       '<handle>/<variant>' => the cpIcon of each layer variant that declares one; '' for one Craft cannot draw
    private static function sidebarIcons(array $views): array
    {
        $drawn = [];
        $svg = static function (string $icon) use (&$drawn): string {
            return $drawn[$icon] ??= (string) (Cp::iconSvg($icon) ?? '');
        };
        $icons = ['all' => $svg(self::ALL_ICON), 'figma' => $svg((string) Craft::getAlias(self::FIGMA_ICON)), 'toggle' => $svg('angle-down')];
        foreach ($views as $view) {
            $definition = $view->definition();
            $icons[$view->handle] = $svg($definition->sidebarIcon());
            foreach ($view->variantNames() as $name) {
                $variantIcon = $definition->variant((string) $name)['cpIcon'] ?? null;
                if ($definition->isLayer((string) $name) && is_string($variantIcon)) {
                    $icons[self::listingKey($view->handle, (string) $name)] = $svg($variantIcon);
                }
            }
        }

        return $icons;
    }

    // Pre:  GET; $nodeId is a Figma node of file $fileKey; $handle the component imported from it, or null
    // Post: returns the review page of that item (LineApi::item()); 404 when the line has no such item
    private function reviewPage(string $fileKey, string $nodeId, ?string $handle): Response
    {
        $api = LineApi::craft();
        $item = $api->item($fileKey, $nodeId, $handle);
        if (!$item->ok) {
            throw new NotFoundHttpException((string) ($item->errors[0]['message'] ?? 'Not on the import line.'));
        }

        return $this->listingPage('review', $handle, $fileKey, $item->data, $api->files());
    }

    // Pre:  $review is an item view (LineApi::view()); $view is its imported component's, or null
    // Post: returns the name its review page goes by: the component's name, else the Figma set's, else its node
    public static function reviewedName(array $review, ?ComponentView $view): string
    {
        return $view->name ?? $review['ref']['name'] ?? $review['ref']['nodeId'];
    }

    // Pre:  $files is LineApi::files()
    // Post: returns {fileKey, name} of Figma file $fileKey (requireFile()), or null when neither the catalogue nor
    //       the line has it
    private static function fileOf(ImportCatalog $catalog, array $files, string $fileKey): ?array
    {
        try {
            return self::requireFile($catalog, $files, $fileKey);
        } catch (NotFoundHttpException) {
            return null;
        }
    }

    // Pre:  $files is LineApi::files()
    // Post: returns preset uid => {fileKey, fileName} of the presets the site's map.json names for a variant of a Figma
    //       file the site knows (Mapping::presetFiles()): an import's, one the import line holds, the Brand's; its name
    //       the catalogue's, else the line's, else the Brand's, else its key. [] with no map.json, or one that cannot be
    //       read (logged)
    public static function styleFiles(ImportCatalog $imports, array $files): array
    {
        $brand = Brand::service()->current()['source'] ?? null;
        $names = array_column($imports->imports(), 'name', 'fileKey') + array_fill_keys(array_column($files, 'fileKey'), null);
        if (is_string($brand['fileKey'] ?? null) && $brand['fileKey'] !== '') {
            $names[$brand['fileKey']] ??= is_string($brand['fileName'] ?? null) ? $brand['fileName'] : null;
        }
        try {
            $keys = Pipeline::mapping(Rebuild::mapPath())->presetFiles(array_map('strval', array_keys($names)));
        } catch (\JsonException|\InvalidArgumentException $e) {
            Craft::warning('The Figma map ' . Rebuild::mapPath() . ' cannot be read, so the style presets are listed as the library\'s: ' . $e->getMessage(), __METHOD__);

            return [];
        }

        return array_map(static fn (string $key): array => ['fileKey' => $key, 'fileName' => (string) ($names[$key] ?? $key)], $keys);
    }

    // Pre:  $values holds name, handle, variant and from; $errors maps field => messages
    // Post: returns the create form page
    private function newPage(ComponentView $view, array $values, array $errors): Response
    {
        $canEdit = $this->presets()->canEdit();
        $from = isset($values['from']) && is_string($values['from']) ? $this->presets()->getByUid($values['from']) : null;
        $variants = [];
        foreach ($view->variants as $name => $def) {
            $variants[] = ['label' => $def['label'], 'value' => (string) $name];
        }
        $imports = $this->importCatalog();
        $import = $imports->importOf($view->handle);
        $path = self::componentPath($view->handle, $import);

        return $this->renderTemplate(self::TEMPLATE_NEW, [
            'title' => Craft::t('fields-library', 'New {component} preset', ['component' => $view->name]),
            'component' => ['handle' => $view->handle, 'name' => $view->name, 'url' => UrlHelper::cpUrl($path)],
            'variants' => $variants,
            'values' => $values,
            'from' => $from,
            'errors' => $errors,
            'canEdit' => $canEdit,
            'contentNotice' => $canEdit ? null : (DesignAccess::locked() ? DesignAccess::notice() : Cp::readOnlyNoticeHtml()),
            'action' => $path . '/new',
            'importCrumbs' => self::cpImportCrumbs('preset', $import === null ? null : $imports->import($import), ['handle' => $view->handle, 'name' => $view->name]),
        ]);
    }

    // Pre:  none
    // Post: returns the CP URLs the listing app calls: the API and preview bases, the plugin, the presets
    //       index and the imports index
    private static function urls(): array
    {
        return [
            'api' => UrlHelper::cpUrl(ApiController::ROUTE_PREFIX),
            'preview' => UrlHelper::cpUrl(PreviewController::ROUTE_PREFIX),
            'cp' => UrlHelper::cpUrl('fields-library'),
            'presets' => UrlHelper::cpUrl(self::ROUTE_PREFIX),
            'imports' => UrlHelper::cpUrl(self::IMPORTS_PREFIX),
        ];
    }

    // Pre:  $value is the 'from' query or body value
    // Post: returns null for no value, the stored preset of $component with that uid, or throws 404
    private function fromPreset(string $component, mixed $value): ?Preset
    {
        return self::resolveFrom($value, $component, is_string($value) && $value !== '' ? $this->presets()->getByUid($value) : null);
    }

    // Pre:  $found is the stored preset whose uid is $value, or null
    // Post: returns null when $value is null or ''; $found when it is a preset of $component; throws
    //       NotFoundHttpException otherwise (an unknown uid, a preset of another component, a non-string)
    public static function resolveFrom(mixed $value, string $component, ?Preset $found): ?Preset
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($found === null || !is_string($value) || $found->uid !== $value || $found->component !== $component) {
            throw new NotFoundHttpException("Component '{$component}' has no preset " . (is_string($value) ? $value : '') . '.');
        }

        return $found;
    }

    // Pre:  none
    // Post: returns $value when it names a variant of $view, the first variant when it is empty; throws
    //       BadRequestHttpException for any other value
    public static function resolveVariant(ComponentView $view, mixed $value): string
    {
        if ($value === null || $value === '') {
            return $view->variantNames()[0] ?? '';
        }
        if (!is_string($value) || !$view->hasVariant($value)) {
            throw new BadRequestHttpException("Component '{$view->handle}' has no variant '" . (is_string($value) ? $value : '') . "'.");
        }

        return $value;
    }

    // Pre:  none
    // Post: returns the view of component $handle in $catalog; throws NotFoundHttpException when it is
    //       unknown or its manifest fails to load
    public static function requireView(ComponentCatalog $catalog, string $handle): ComponentView
    {
        try {
            $view = $catalog->component($handle);
        } catch (\RuntimeException) {
            $view = null;
        }

        return $view ?? throw new NotFoundHttpException("Unknown component '{$handle}'.");
    }

    // Pre:  none
    // Post: returns the view of component $handle, or null when it is unknown or its manifest fails
    private function view(string $handle): ?ComponentView
    {
        try {
            return $this->presets()->getCatalog()->component($handle);
        } catch (\RuntimeException) {
            return null;
        }
    }

    // Pre:  none
    // Post: returns the views of every component that loads, in discovery order
    private function views(): array
    {
        $views = [];
        foreach ($this->presets()->getCatalog()->handles() as $handle) {
            $view = $this->view((string) $handle);
            if ($view !== null) {
                $views[] = $view;
            }
        }

        return $views;
    }

    // Pre:  the Components service is registered under Components::SERVICE_ID
    // Post: returns the import catalogue of this request's components (Components::getImports())
    private function importCatalog(): ImportCatalog
    {
        return BaseFields::componentsService()->getImports();
    }

    // Pre:  none
    // Post: returns true when the editor build holds the listing entry (src/assetbundles/editor/index.js)
    public static function hasEntry(): bool
    {
        return is_file(dirname(__DIR__) . '/assetbundles/editor/' . self::ENTRY . '.js');
    }

    // Pre:  the plugin is installed and the Presets service is registered under Presets::SERVICE_ID
    // Post: returns the Presets service
    private function presets(): Presets
    {
        return BaseFields::presetsService();
    }
}
