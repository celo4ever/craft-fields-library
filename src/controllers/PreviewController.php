<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\elements\Asset;
use craft\web\Controller;
use craft\web\View;
use celo4ever\fieldslibrary\assetbundles\EditorAsset;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandFonts;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\css\LayerOrder;
use celo4ever\fieldslibrary\figma\verify\PreviewRenderer;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\render\EditStage;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\Renderer;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplatePage;
use Twig\Markup;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The v2 CP preview (docs/specs/P3-CONTRACTS.md §5.1): a full HTML document showing one component rendered
 * by the P3 renderer in preview mode, inside the frame shell src/templates/preview/frame.twig.
 * - POST fields-library/preview: {component, variant, settings, repeat?, states?, presetUid?}, for
 *   unsaved editor settings (JSON or form body);
 * - GET fields-library/preview/<uid>: a stored preset; ?repeat=<n>&states=<a,b> are optional.
 * Both are CP-only and need 'accessPlugin-fields-library'.
 *
 * P4 (docs/specs/P4-CONTRACTS.md §2, §4.1):
 * - ?format=json answers {ok, data: {html, notes[]}} with the component markup only (API7), and every
 *   error, access errors included, as an ApiEnvelope instead of an HTML page;
 * - editor=1 (query or body) adds the editor's in-frame bridge, the 'frame' entry of the editor build,
 *   when that build exists.
 * - ?brand=figma renders under the Brand at its Figma file's values (FoundationsMerge::figmaValues()): what the
 *   import line's «Check automatically» measures an import under (docs/specs/BRAND-TOKENS.md §6). The frame inlines
 *   that Brand's CSS as a plain style sheet, so its variables apply; a text style's utility comes from the site's
 *   build, so a style the stored Brand dropped draws without one (figma-verify compiles it).
 *
 * The preset editor in context (docs/specs/PAGE-TEMPLATES.md §4.4): GET preview/<uid>?context=…&slot=… draws the page the
 * context names around the preset's block in that slot, and a POST render with context and slot answers that block's
 * draft render and its mirrors' (contextResult()).
 *
 * A page template as a page draws it (docs/specs/PAGE-TEMPLATES.md §4.2), in the same frame: the site's header, the
 * template's Sections (templates\TemplatePage) and the site's footer.
 * - GET fields-library/templates/<uid>/preview: a stored template;
 * - POST fields-library/templates/preview: a JSON draft, validated first (400 with its errors as an envelope).
 *
 * @internal
 */
class PreviewController extends Controller
{
    use EnvelopeResponses;

    public const ROUTE_PREFIX = 'fields-library/preview';

    public const FRAME_TEMPLATE = 'fields-library/preview/frame';

    // The editor build entry the frame loads with editor=1 (EditorAsset, vite.editor.config.ts).
    public const FRAME_ENTRY = 'frame';

    // Tailwind's browser build, in the editor bundle (vite.editor.config.ts copies @tailwindcss/browser, which
    // package.json pins at tailwindcss's version); it only compiles the classes of unsaved editor settings, the site
    // CSS covers everything else.
    public const TAILWIND_BROWSER = 'assets/tailwindcss-browser.js';

    // The ?brand= value that renders under the Brand at its Figma file's values.
    public const BRAND_FIGMA = 'figma';

    // Envelope codes of the HTTP errors a JSON preview can meet before or during the action.
    public const HTTP_CODES = [400 => 'bad_request', 401 => 'login_required', 403 => 'forbidden', 404 => 'not_found', 405 => 'method_not_allowed'];

    /** @var string Plugin component id of the renderer. */
    public string $renderServiceId = Renderer::SERVICE_ID;

    // Pre:  none
    // Post: returns the CP URL rules, pattern => route, for UrlManager::EVENT_REGISTER_CP_URL_RULES
    public static function cpUrlRules(): array
    {
        $p = self::ROUTE_PREFIX;

        return [
            "POST {$p}" => "{$p}/render",
            "GET {$p}/<uid:{uid}>" => "{$p}/show",
            'POST fields-library/templates/preview' => "{$p}/template-draft",
            'GET fields-library/templates/<uid:{uid}>/preview' => "{$p}/template",
        ];
    }

    // Pre:  $template's presets are stored; $globals is BaseFields::siteGlobals() (component handles, or empty)
    // Post: returns the template's page body: the site's header (renderGlobal() of $globals['nav']), its Sections as a
    //       page draws them (TemplatePage::blocks(), renderBlocks()), then the site's footer; a global missing from
    //       $globals is left out
    public static function templateBody(RenderEngine $engine, Template $template, array $globals): Markup
    {
        $section = $engine->library()->get('section') ?? throw new \LogicException('The Section component is missing.');

        return self::pageBody($engine, TemplatePage::blocks($template, $section), $globals);
    }

    // Pre:  $blocks are a page's Sections as renderBlocks() takes them; $globals is BaseFields::siteGlobals()
    // Post: returns the page body: the site's header (renderGlobal() of $globals['nav']), the Sections, then the site's
    //       footer; a global missing from $globals is left out
    public static function pageBody(RenderEngine $engine, mixed $blocks, array $globals): Markup
    {
        $nav = is_string($globals['nav'] ?? null) ? (string) $engine->renderGlobal($globals['nav']) : '';
        $footer = is_string($globals['footer'] ?? null) ? (string) $engine->renderGlobal($globals['footer']) : '';

        return new Markup($nav . $engine->renderBlocks($blocks) . $footer, 'UTF-8');
    }

    // Pre:  $html is a stage block's render; $mirrors its mirrors' as a list of {slot, html}
    // Post: returns ['status', 'body']: 200 with {html, notes (none), mirrors} as data, the draft render of a page in
    //       context (PAGE-TEMPLATES.md §4.4); pure, so the shape is testable
    public static function contextResult(string $html, array $mirrors): array
    {
        return ['status' => 200, 'body' => ApiEnvelope::success(['html' => $html, 'notes' => [], 'mirrors' => $mirrors])];
    }

    // Pre:  $uid comes from the route
    // Post: returns the page of stored template $uid in the preview frame; 404 when there is none
    public function actionTemplate(string $uid): Response
    {
        $template = BaseFields::templatesService()->getManager()->byUid($uid) ?? throw new NotFoundHttpException("No template {$uid}.");

        return $this->templatePage($template);
    }

    // Pre:  a POST whose JSON body is a template draft
    // Post: returns the page of the draft in the preview frame, its Sections and blocks validated
    //       (TemplateManager::validateSections()); 400 with their errors as an envelope when they do not validate or the
    //       body is no JSON
    public function actionTemplateDraft(): Response
    {
        try {
            $body = json_decode(trim((string) $this->request->getRawBody()), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $e->getMessage()));
        }
        $outcome = BaseFields::templatesService()->getManager()->validateSections($body);
        if (!$outcome->ok()) {
            return $this->envelope(['status' => 400, 'body' => ApiEnvelope::failure($outcome->errors())]);
        }
        $draft = (array) $outcome->normalized();

        return $this->templatePage(new Template('draft', $draft['handle'], $draft['name'], 0, $draft['sections']));
    }

    // Pre:  Craft's checks (login, CP access, CSRF on POST) run in parent::beforeAction()
    // Post: returns true only for a CP request by a user with the plugin access permission; otherwise
    //       throws, or, for ?format=json, sends the error as an envelope and returns false
    public function beforeAction($action): bool
    {
        try {
            if (!parent::beforeAction($action)) {
                return false;
            }
            $this->requireCpRequest();
            $this->requirePermission('accessPlugin-' . BaseFields::instance()->id);
        } catch (HttpException $e) {
            if (!$this->wantsJson()) {
                throw $e;
            }
            $this->envelope(self::httpError($e));

            return false;
        }

        return true;
    }

    // Pre:  a POST whose body holds component (a handle), and optionally variant, settings (a map, or its
    //       JSON), repeat, states (a list, or a comma list), presetUid and editor
    // Post: returns the preview document of those settings, or with ?format=json the envelope of
    //       jsonPreview(); 400 for a missing or unknown component or malformed settings (an envelope for
    //       JSON, 404 'unknown_component' for an unknown one); 403 when an asset sample or background the settings
    //       name is an asset the user cannot view (requireViewableAssets())
    public function actionRender(): Response
    {
        return $this->guard(function (): Response {
            $this->requirePostRequest();
            $component = (string) $this->request->getRequiredBodyParam('component');
            $settings = $this->request->getBodyParam('settings');
            if (is_string($settings) && $settings !== '') {
                $decoded = json_decode($settings, true);
                $settings = is_array($decoded) ? $decoded : false;
            } elseif ($settings === '') {
                $settings = null;
            }
            if ($settings !== null && !is_array($settings)) {
                throw new BadRequestHttpException('settings must be an object.');
            }
            $definition = BaseFields::instance()->service($this->renderServiceId, Renderer::class)->getEngine()->library()->get($component);
            self::requireViewableAssets($settings ?? [], $definition?->samples() ?? []);
            $presetUid = $this->request->getBodyParam('presetUid');
            $context = $this->request->getBodyParam('context');
            if (is_string($context) && $context !== '') {
                return $this->contextRender($component, is_string($presetUid) ? $presetUid : '', $settings ?? [], $context, (string) $this->request->getBodyParam('slot', ''));
            }

            return $this->preview($component, is_string($presetUid) && $presetUid !== '' ? $presetUid : null, [
                'variant' => $this->request->getBodyParam('variant'),
                'settings' => $settings ?? [],
                'repeat' => $this->request->getBodyParam('repeat'),
                'states' => self::states($this->request->getBodyParam('states')),
            ]);
        });
    }

    // Pre:  $settings are posted preview settings, not validated; $samples are the component's samples
    // Post: throws ForbiddenHttpException when an asset sample or a background image they name is an asset the current
    //       user cannot view (Craft's own rule, Elements::canView()): a preview prints an SVG asset's markup and an
    //       image's URL, so posted settings read only what their user may see. A form sample names a form, no asset
    private static function requireViewableAssets(array $settings, array $samples): void
    {
        $uids = [];
        foreach (is_array($settings['samples'] ?? null) ? $settings['samples'] : [] as $name => $value) {
            if (is_string($value) && ($samples[$name]['kind'] ?? null) !== ManifestLoader::SAMPLE_FORM) {
                $uids[] = $value;
            }
        }
        foreach (is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [] as $node) {
            foreach (['image', 'hover'] as $slot) {
                $uid = is_array($node) && is_array($node['bg'] ?? null) ? ($node['bg'][$slot] ?? null) : null;
                if (is_string($uid)) {
                    $uids[] = $uid;
                }
            }
        }
        $uids = array_values(array_unique(array_filter($uids, static fn (string $uid): bool => $uid !== '')));
        foreach ($uids === [] ? [] : Asset::find()->uid($uids)->all() as $asset) {
            if (!Craft::$app->getElements()->canView($asset)) {
                throw new ForbiddenHttpException('A sample or background of these settings is an asset you cannot view.');
            }
        }
    }

    // Pre:  $uid comes from the route; optional queries repeat, states, editor, format
    // Post: returns the preview document of stored preset $uid, or with ?format=json the envelope of
    //       jsonPreview(); 404 when there is none
    public function actionShow(string $uid): Response
    {
        return $this->guard(function () use ($uid): Response {
            $presets = BaseFields::presetsService();
            $preset = $presets->getByUid($uid) ?? throw new NotFoundHttpException("No preset {$uid}.");
            $context = $this->request->getQueryParam('context');
            if (is_string($context) && $context !== '') {
                return $this->contextPage($preset->component, $preset->uid, $context, (string) $this->request->getQueryParam('slot', ''));
            }

            return $this->preview($preset->component, $preset->uid, [
                'repeat' => $this->request->getQueryParam('repeat'),
                'states' => self::states($this->request->getQueryParam('states')),
            ]);
        });
    }

    // Pre:  $render is RenderEngine::renderWithNotes()'s result for $component (null: unknown component)
    // Post: returns ['status', 'body']: 200 with {html, notes} as data, or 404 'unknown_component'; pure,
    //       so the response shape is testable without Craft
    public static function jsonResult(?array $render, string $component): array
    {
        if ($render === null) {
            return ApiEnvelope::error(404, PresetManager::E_UNKNOWN_COMPONENT, "Unknown component '{$component}'.", 'component');
        }

        return ['status' => 200, 'body' => ApiEnvelope::success(['html' => $render['html'], 'notes' => array_values($render['notes'])])];
    }

    // Pre:  none
    // Post: returns the envelope result of an HTTP exception: its status, the HTTP_CODES code (else
    //       'server_error') and its message
    public static function httpError(HttpException $e): array
    {
        $status = $e->statusCode;

        return ApiEnvelope::error($status, self::HTTP_CODES[$status] ?? ApiEnvelope::E_SERVER, $e->getMessage() !== '' ? $e->getMessage() : 'Request refused.');
    }

    // Pre:  $action renders the response
    // Post: returns $action's response; with ?format=json an HTTP error becomes its envelope and any other
    //       error a 500 'server_error' envelope (the message only in devMode), never an HTML page
    private function guard(\Closure $action): Response
    {
        if (!$this->wantsJson()) {
            return $action();
        }
        try {
            return $action();
        } catch (HttpException $e) {
            return $this->envelope(self::httpError($e));
        } catch (\Throwable $e) {
            return $this->envelope(self::serverError($e));
        }
    }

    // Pre:  $options holds the preview options of RenderEngine::renderPreset() (mode is set here)
    // Post: returns the JSON preview (?format=json) or the HTML frame of the component, under the stored Brand, or
    //       with ?brand=figma under it at its Figma file's values (its classes, CSS and fonts)
    private function preview(string $component, ?string $presetUid, array $options): Response
    {
        $options = ['mode' => 'preview'] + array_filter($options, static fn (mixed $v): bool => $v !== null);
        $renderer = BaseFields::instance()->service($this->renderServiceId, Renderer::class);
        $brand = $this->request->getQueryParam('brand') === self::BRAND_FIGMA ? FoundationsMerge::figmaValues(Brand::service()->current()) : null;
        $engine = $brand === null ? $renderer->getEngine() : $renderer->engineFor($brand);
        if ($this->wantsJson()) {
            return $this->envelope(self::jsonResult($engine->renderWithNotes($component, $presetUid, $options), $component));
        }

        return $this->frame($engine, $component, $presetUid, $options, $brand);
    }

    // Pre:  $options are complete renderPreset() options; $brand is the Brand model $engine compiles over, or null
    //       for the stored one
    // Post: returns the HTML response: the frame shell around the component rendered in preview mode,
    //       with the editor bridge when editor=1 and its build exists, and a transparent, padded page when
    //       transparent=1 (thumbnails, EI E75); otherwise a style component (category 'styles') gets the
    //       specimen page, its markup centred on a transparent page (P7); its Brand CSS and font tags are $brand's,
    //       else the site's; 400 for an unknown component
    private function frame(RenderEngine $engine, string $component, ?string $presetUid, array $options, ?array $brand): Response
    {
        $definition = $engine->library()->get($component);
        if ($definition === null) {
            throw new BadRequestHttpException("Unknown component '{$component}'.");
        }
        $transparent = ApiEnvelope::flag($this->request->getQueryParam('transparent'));

        return $this->document($engine->renderPreset($component, $presetUid, $options), $component, [
            'editorFrame' => ApiEnvelope::flag($this->request->getQueryParam('editor') ?? $this->request->getBodyParam('editor')) ? $this->editorFrame() : null,
            'transparent' => $transparent,
            'specimen' => !$transparent && self::isSpecimen($definition->category()),
        ], $brand, $engine);
    }

    // Pre:  $uid is a stored preset of $component; $context and $slot come from the request
    // Post: returns the frame document of the page $context names drawn around its block in $slot (PageContext,
    //       EditStage: that block carries the editor's hooks), the site's header and footer around it, with the editor
    //       bridge when editor=1; 404 when the context does not resolve for this preset
    private function contextPage(string $component, string $uid, string $context, string $slot): Response
    {
        $engine = BaseFields::instance()->service($this->renderServiceId, Renderer::class)->getEngine();
        $resolved = BaseFields::templatesService()->pageContext($engine)->resolve($context, $slot, $component, $uid) ?? throw new NotFoundHttpException('This page holds no block on this preset at that place.');
        $engine->useStage(new EditStage($slot, $component, $uid));

        return $this->document(self::pageBody($engine, $resolved['blocks'], BaseFields::siteGlobals()), $resolved['label'], [
            'editorFrame' => ApiEnvelope::flag($this->request->getQueryParam('editor')) ? $this->editorFrame() : null,
            'transparent' => false,
            'specimen' => false,
        ], null, $engine);
    }

    // Pre:  $settings are $presetUid's draft settings; $context and $slot come from the request
    // Post: with ?format=json, returns the envelope of the draft render of a page in context (contextResult()): the stage
    //       block drawn with the draft settings and the editor's hooks, and each mirror with the draft settings; without
    //       it, the whole page drawn with the draft (the editor's «Open in a new window»), without the editor's hooks; 404
    //       when the context does not resolve for this preset
    private function contextRender(string $component, string $presetUid, array $settings, string $context, string $slot): Response
    {
        $engine = BaseFields::instance()->service($this->renderServiceId, Renderer::class)->getEngine();
        $resolved = BaseFields::templatesService()->pageContext($engine)->resolve($context, $slot, $component, $presetUid) ?? throw new NotFoundHttpException('This page holds no block on this preset at that place.');
        $draft = $settings === [] ? null : $settings;
        if (!$this->wantsJson()) {
            $engine->useStage(new EditStage('', $component, $presetUid, $draft));

            return $this->document(self::pageBody($engine, $resolved['blocks'], BaseFields::siteGlobals()), $resolved['label'], [
                'editorFrame' => null,
                'transparent' => false,
                'specimen' => false,
            ], null, $engine);
        }
        $engine->useStage(new EditStage($slot, $component, $presetUid, $draft));

        return $this->envelope(self::contextResult(
            $engine->renderStageBlock($resolved['stage'], $resolved['blocks']),
            array_map(static fn (array $mirror): array => ['slot' => $mirror['slot'], 'html' => $engine->renderStageBlock($mirror['block'], $resolved['blocks'])], $resolved['mirrors']),
        ));
    }

    // Pre:  $template's presets are stored
    // Post: returns the HTML response of the template's page (templateBody(), the site's header and footer) in the frame
    //       shell, under the stored Brand
    private function templatePage(Template $template): Response
    {
        $engine = BaseFields::instance()->service($this->renderServiceId, Renderer::class)->getEngine();

        return $this->document(self::templateBody($engine, $template, BaseFields::siteGlobals()), $template->name, ['editorFrame' => null, 'transparent' => false, 'specimen' => false], null, $engine);
    }

    // Pre:  $body is rendered markup; $title names the page; $flags holds the frame's editorFrame, transparent and
    //       specimen; $brand is the Brand model the body was compiled over, or null for the stored one; $engine the
    //       engine that rendered it
    // Post: returns the HTML response: the frame shell (FRAME_TEMPLATE) around $body, with the site's cascade layer
    //       order, its Brand CSS, font tags and the families they must load ($brand's, else the site's;
    //       BrandFonts::declaration(), which «Check automatically» checks before it measures), the Brand's focus ring
    //       over $engine's registry (PreviewRenderer::focusRings(), which its focus walk reads) and the runtime
    private function document(Markup $body, string $title, array $flags, ?array $brand, RenderEngine $engine): Response
    {
        $model = $brand ?? Brand::service()->current();
        $html = Craft::$app->getView()->renderTemplate(self::FRAME_TEMPLATE, [
            'body' => $body,
            'component' => $title,
            'layerOrder' => LayerOrder::statement(BaseFields::formsService()->getProvider()?->cssLayers() ?? []),
            'brandCss' => self::inlineCss($brand === null ? self::siteBrandCss() : Brand::service()->css($brand)),
            'brandFonts' => new Markup(BrandFonts::tags($model), 'UTF-8'),
            'fontFamilies' => new Markup(BrandFonts::declaration($model), 'UTF-8'),
            'focusRings' => new Markup(PreviewRenderer::focusRings($engine->library()->registry()), 'UTF-8'),
            'runtimeUrl' => self::runtimeUrl(),
            'tailwindBrowser' => self::tailwindBrowserUrl(),
        ] + $flags, View::TEMPLATE_MODE_CP);

        $response = $this->response;
        $response->format = Response::FORMAT_HTML;
        $response->data = $html;

        return $response;
    }

    // Pre:  none
    // Post: returns true for the category whose components preview as a specimen: the style presets
    //       (button, link and card styles), which have no page around them on the site
    public static function isSpecimen(string $category): bool
    {
        return $category === 'styles';
    }

    // Pre:  none
    // Post: returns null when the editor build has no frame entry (src/assetbundles/editor/frame.js);
    //       else ['js' => its URL, 'css' => its stylesheet URL or null], published through
    //       EditorAsset::registerEntry(). The frame document never prints the view's registered files,
    //       so the bundle's CpAsset dependency stays out of the frame; frame.twig writes these tags
    private function editorFrame(): ?array
    {
        $dir = dirname(__DIR__) . '/assetbundles/editor';
        if (!is_file($dir . '/' . self::FRAME_ENTRY . '.js')) {
            return null;
        }
        $base = EditorAsset::registerEntry(Craft::$app->getView(), self::FRAME_ENTRY);

        return [
            'js' => "{$base}/" . self::FRAME_ENTRY . '.js',
            'css' => is_file("{$dir}/assets/" . self::FRAME_ENTRY . '.css') ? "{$base}/assets/" . self::FRAME_ENTRY . '.css' : null,
        ];
    }

    // Pre:  none
    // Post: returns true when the request asks for the JSON preview (?format=json)
    private function wantsJson(): bool
    {
        return $this->request->getQueryParam('format') === 'json';
    }

    // Pre:  none
    // Post: returns the published URL of resources/runtime (the ES modules import each other by relative
    //       path, so the whole directory is published)
    private static function runtimeUrl(): string
    {
        return rtrim((string) Craft::$app->getAssetManager()->getPublishedUrl(dirname(__DIR__, 2) . '/resources/runtime', true), '/');
    }

    // Pre:  none
    // Post: returns the published URL of the editor bundle's Tailwind browser build (TAILWIND_BROWSER), in the directory
    //       EditorAsset publishes and with Craft's cache-busting parameters, so the frame loads it from the control panel
    private static function tailwindBrowserUrl(): string
    {
        return (string) Craft::$app->getAssetManager()->getPublishedUrl(dirname(__DIR__) . '/assetbundles/editor', true, self::TAILWIND_BROWSER);
    }

    // Pre:  none
    // Post: returns the site's brand tokens, the file Brand::CSS_FILE names, or '' when it is missing
    private static function siteBrandCss(): string
    {
        $path = Craft::getAlias(Brand::CSS_FILE);

        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    // Pre:  $css is CSS text
    // Post: returns it with every '</' written '<\/': frame.twig prints it raw inside <style>, so no '</' may end the
    //       element, and '<\/' is the same CSS
    private static function inlineCss(string $css): string
    {
        return str_replace('</', '<\/', $css);
    }

    // Pre:  none
    // Post: returns $value as a list of state names: a list as given, a comma list split, else []
    private static function states(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        return is_array($value) ? array_values(array_filter(array_map(static fn (mixed $s): string => trim((string) $s), $value), static fn (string $s): bool => $s !== '')) : [];
    }
}
