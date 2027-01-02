<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandMotionSystem;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\InvalidSettingsException;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\render\views\BackgroundView;
use celo4ever\fieldslibrary\render\views\ItemView;
use celo4ever\fieldslibrary\render\views\PreviewBlock;
use celo4ever\fieldslibrary\templates\TemplateSlots;
use celo4ever\fieldslibrary\twig\FlHelper;
use Twig\Markup;

// The P3 renderer core (P3-CONTRACTS §2): picks a component's preset and variant, compiles its node
// classes, resolves its props and renders its variant template with the §2.3 context. Pure PHP over four
// collaborators (presets, assets, templates, site reader), so the host tests run it without Craft;
// services\…\Renderer wires the Craft ones.
//
// Preset resolution (§2.1): the given preset (a Preset or a uid), else the component's default preset,
// else the component's initial settings (toggle and option defaults, the manifest's hidden nodes hidden)
// for its first variant. A
// missing preset never hides content and never shows a placeholder to visitors (fix N14); in devMode a
// comment precedes the output.
//
// Everything looked up is memoized for the life of the engine (one request): presets, style refs,
// canonical settings, node classes and asset URLs (fix N21).
//
// The engine also knows where the images it renders sit in the page, so each loads as its place asks
// (imageLoading(), docs/specs/PERFORMANCE.md, Images): the page's first content block, a global and a single
// component load eagerly, and every later content block lazily. Each takes the sizes of its slot (imageSizes()).
/** @internal */
final class RenderEngine
{
    public const MODE_SITE = PropResolver::MODE_SITE;
    public const MODE_PREVIEW = PropResolver::MODE_PREVIEW;

    public const TEMPLATE_ROOT = '_fl';

    // Rendered in preview mode when a variant has no template yet: the bare node tree.
    public const FALLBACK_TEMPLATE = '_fl/_fragments/_tree.twig';

    // The fragment that draws a block's own background media in its background layer (bgLayer()).
    private const BACKGROUND_FRAGMENT = '_fl/_fragments/background-video.twig';

    // Where the images now rendering sit: the page's first content block or a single component, whose first image
    // is the page's LCP candidate; a global; a content block below the first.
    private const IMAGES_FIRST = 'first';
    private const IMAGES_GLOBAL = 'global';
    private const IMAGES_LAZY = 'lazy';

    // The site-wide popups: the Sections «Library · Popups» holds in the page's own Sections field.
    public const SITE_POPUPS = 'fl_popups.fl_sections_engine';

    private readonly PresetSource $presets;

    private readonly Compiler $compiler;

    private readonly StyleRefs $styleRefs;

    private readonly PropResolver $propResolver;

    private ?FlHelper $helper = null;

    private ?SlotWidths $slotWidths = null;

    /** @var array<string, NodeClasses> */
    private array $classes = [];

    /** @var array<string, array> */
    private array $settings = [];

    /** @var array<string, ?string> asset uid => its background URL (null when it does not resolve) */
    private array $bgUrls = [];

    /** @var array<string, ?string>|null entry type handle => component handle */
    private ?array $entryTypes = null;

    private int $previewCounter = 0;

    private string $imagePlace = self::IMAGES_FIRST;

    /** @var bool whether the page's LCP candidate has rendered: one image per request takes the priority */
    private bool $priorityGiven = false;

    /** @var bool whether this request has drawn the scroll indicator, which follows its first header (withIndicator()) */
    private bool $indicatorGiven = false;

    /** @var int the renderBlocks() calls now rendering, nested (a Section block renders its modules) */
    private int $blocksDepth = 0;

    /** @var int the page's content blocks begun: the blocks of the outermost renderBlocks() calls */
    private int $pageBlocks = 0;

    // The live block of a page drawn around the preset editor (useStage(), PAGE-TEMPLATES.md §4.4), or null.
    private ?EditStage $stage = null;

    // A Section's colours handed on from the Section before (HandOff): the band of the page block before the one being
    // drawn (the page's before the first and for a block drawn alone, null when it hands nothing), the band the block
    // being drawn records for the next one (null for one no component draws, such as a partial's), whether the next
    // context() is that block's own, and the band of the block being drawn whose root hands off (null when it is a
    // layer or paints no solid colour).
    private ?array $bandBefore = HandOff::PAGE;

    private ?array $bandDrawn = HandOff::PAGE;

    private bool $recordBand = false;

    private ?array $bandOwn = null;

    // The Brand model a hand-off reads its colours from, asked once.
    private ?array $brandModel = null;

    // Pre:  $listResolvers maps resolver name => ListResolver; $forms is the site's forms plugin, if any; $partials renders
    //       a block no component renders through the site's template for it, if any; $onFailure receives a site
    //       render's exception and its component (renderPreset()); $previewForms says whether a preview shows $forms'
    //       real forms (PropResolver); $overridden(template) says whether the site overrides a component template, whose
    //       markup the manifest's prop nodes no longer describe; $clock() returns the render time a date prop counts from
    //       (the current time when null); $slots resolves a linked page's slot values to their presets (none without it:
    //       such a block draws its component's default); $brand() returns the Brand model the image sizes read (the
    //       site's Brand when null)
    // Post: the engine is ready; nothing is looked up yet
    public function __construct(
        private readonly ComponentLibrary $library,
        PresetSource $presets,
        private readonly AssetSource $assets,
        private readonly TemplateEngine $templates,
        private readonly SiteReader $reader,
        array $listResolvers = [],
        private readonly bool $devMode = false,
        ?FormProvider $forms = null,
        private readonly ?PartialRenderer $partials = null,
        private readonly ?\Closure $onFailure = null,
        bool $previewForms = true,
        private readonly ?\Closure $overridden = null,
        ?\Closure $clock = null,
        private readonly ?TemplateSlots $slots = null,
        private readonly ?\Closure $brand = null,
    ) {
        $this->presets = $presets instanceof CachedPresets ? $presets : new CachedPresets($presets);
        $this->compiler = new Compiler($library->registry());
        $this->styleRefs = new StyleRefs($library, $this->presets);
        $this->propResolver = new PropResolver($reader, $assets, $listResolvers, $forms, $previewForms, $clock);
    }

    // Pre:  none
    // Post: returns the component library the engine renders from
    public function library(): ComponentLibrary
    {
        return $this->library;
    }

    // Pre:  none
    // Post: returns the request's memoizing preset source
    public function presets(): PresetSource
    {
        return $this->presets;
    }

    // Pre:  none
    // Post: returns the 'fl' helper templates receive
    public function helper(): FlHelper
    {
        return $this->helper ??= new FlHelper(fn (): self => $this);
    }

    // Pre:  $block is a Matrix entry whose type is some manifest's craft.entryType; $options as
    //       renderPreset(), plus 'preset' (uid|Preset) overriding the block's preset field
    // Post: returns the block rendered in site mode from its content; a block whose entry type no component renders
    //       renders through the site's partial template for it ($partials, a developer's block type), else nothing (a
    //       comment in devMode that names any component whose manifest does not load)
    public function renderBlock(object $block, array $options = []): Markup
    {
        $handle = $this->reader->entryTypeHandle($block);
        $definition = $handle === null ? null : $this->componentForEntryType($handle);
        if ($definition === null) {
            $partial = $this->partials?->render($block);
            if ($partial !== null) {
                return $this->markup($partial);
            }
            $invalid = array_keys($this->library->failures());

            return $this->markup($this->note('no component renders entry type ' . ($handle ?? '(none)') . ' and it has no partial template' . ($invalid === [] ? '' : '; invalid manifests: ' . implode(', ', $invalid))));
        }
        $value = $this->blockPreset($definition, $block, $options);
        unset($options['preset']);
        $mode = ($options['mode'] ?? self::MODE_SITE) === self::MODE_PREVIEW ? self::MODE_PREVIEW : self::MODE_SITE;
        $html = $this->renderPreset($definition->handle(), $value, ['mode' => self::MODE_SITE, 'source' => $block] + $options);
        if ($mode === self::MODE_SITE) {
            $html = $this->markup(self::stampRootAttributes((string) $html, [
                'data-section' => $definition->handle(),
                'data-variant' => $this->variantLabel($definition, $value, $options),
            ]));
        }

        return $html;
    }

    // Pre:  $block is a Matrix entry; $options as renderBlock()
    // Post: returns true when the block renders a variant its manifest declares a layer (a popup, docs/specs/POPUPS.md): the
    //       variant of the preset renderBlock() picks, its preset field or $options['preset'] else its component's
    //       default, or $options['variant']; false for a block no component renders
    public function isLayer(object $block, array $options = []): bool
    {
        $handle = $this->reader->entryTypeHandle($block);
        $definition = $handle === null ? null : $this->componentForEntryType($handle);
        if ($definition === null) {
            return false;
        }
        $preset = $this->resolvePreset($definition->handle(), $this->blockPreset($definition, $block, $options)) ?? $this->presets->defaultFor($definition->handle());

        return $definition->isLayer($this->variantFor($definition, $options['variant'] ?? null, $preset));
    }

    // Pre:  none
    // Post: returns renderLayers() of the Sections the global set SITE_POPUPS names holds (the site-wide popups,
    //       docs/specs/POPUPS.md); nothing without that set
    public function renderSitePopups(): Markup
    {
        [$setHandle, $field] = explode('.', self::SITE_POPUPS, 2);
        $set = $this->reader->globalSet($setHandle);

        return $set === null ? $this->markup('') : $this->renderLayers($this->reader->attribute($set, $field));
    }

    // Pre:  $blocks yields Matrix entries, ItemViews of them, or nulls (an element query or collection is read with all())
    // Post: returns renderBlocks() of the blocks that draw a layer (isLayer()), the site-wide popups; any other block is
    //       left out, a devMode note naming it
    public function renderLayers(mixed $blocks): Markup
    {
        $layers = [];
        $notes = '';
        foreach ($this->reader->all($blocks) as $block) {
            $element = $block instanceof ItemView ? $block->element : $block;
            if (!is_object($element)) {
                continue;
            }
            if ($this->isLayer($element)) {
                $layers[] = $element;
            } else {
                $notes .= $this->note('block ' . $this->reader->text($this->reader->attribute($element, 'id')) . ' is no popup: a site-wide popup is a Section on a Popup preset');
            }
        }

        return $this->markup($notes . (string) $this->renderBlocks($layers));
    }

    // Pre:  $definition renders $block's entry type
    // Post: returns the preset value renderBlock() renders $block with: $options['preset'] when given, else its preset
    //       field's value (null without one); a linked page's slot value resolves to its slot's preset
    //       (PAGE-TEMPLATES.md §4.6; null when the slot is gone or without $slots)
    private function blockPreset(ComponentDefinition $definition, object $block, array $options): mixed
    {
        $field = $definition->craft()['presetField'];
        $value = array_key_exists('preset', $options) ? $options['preset'] : ($field === null ? null : $this->reader->attribute($block, $field));

        return TemplateSlots::parse($value) === null ? $value : $this->slots?->presetOf($value);
    }

    // Pre:  $blocks yields Matrix entries, ItemViews of them, views\PreviewBlock values, or nulls (an element query or
    //       collection is read with all())
    // Post: returns the concatenation of renderBlock() of every block, a PreviewBlock rendered from its preset's
    //       placeholders in preview mode (a page template, docs/specs/PAGE-TEMPLATES.md §4.2); items without an element
    //       are skipped. The
    //       blocks of the outermost calls are the page's content blocks: the page's first keeps the place around
    //       the call (eager, its first image the LCP candidate), every later one renders its images lazily; a
    //       layer (isLayer(), a popup) is out of the page's flow, so it takes no place and renders its images lazily;
    //       a nested call's blocks (a Section's modules) keep their block's place (imageLoading())
    public function renderBlocks(mixed $blocks, array $options = []): Markup
    {
        $outermost = $this->blocksDepth++ === 0;
        $place = $this->imagePlace;
        $band = HandOff::PAGE;
        $html = '';
        try {
            foreach ($this->reader->all($blocks) as $block) {
                $element = $block instanceof ItemView ? $block->element : $block;
                if ($element instanceof PreviewBlock) {
                    $html .= $this->staged($element, $options, true);
                } elseif (is_object($element)) {
                    $layer = $outermost && $this->isLayer($element, $options);
                    if ($outermost) {
                        $this->imagePlace = $layer ? self::IMAGES_LAZY : ($this->pageBlocks++ === 0 ? $place : self::IMAGES_LAZY);
                    }
                    if ($outermost && !$layer) {
                        [$this->bandBefore, $this->bandDrawn, $this->recordBand] = [$band, null, true];
                    }
                    $html .= $this->staged($element, $options, true);
                    if ($outermost && !$layer) {
                        [$band, $this->recordBand] = [$this->bandDrawn, false];
                    }
                }
            }
        } finally {
            $this->blocksDepth--;
            $this->imagePlace = $place;
            if ($outermost) {
                [$this->bandBefore, $this->recordBand] = [HandOff::PAGE, false];
            }
        }

        return $this->markup($html);
    }

    // Pre:  none
    // Post: every later renderBlocks() of this engine, nested ones included, draws a page around $stage (its rules in
    //       staged()); null draws pages as the site does
    public function useStage(?EditStage $stage): void
    {
        $this->stage = $stage;
    }

    // Pre:  $block is a block of the page useStage() holds: a Matrix entry, an in-memory block or a PreviewBlock; $page
    //       that page's Sections (PageContext's blocks)
    // Post: returns it drawn as renderBlocks() draws it in that page, without the stage's wrapper: the HTML a draft
    //       render sends into the stage or a mirror (PreviewController), a Section's colours handed on from the block
    //       before it in $page (HandOff)
    public function renderStageBlock(object $block, iterable $page = []): string
    {
        $this->bandBefore = $this->bandAbove($block, $page);
        try {
            return $this->staged($block, [], false);
        } finally {
            $this->bandBefore = HandOff::PAGE;
        }
    }

    // Pre:  $element is a PreviewBlock or a block renderBlock() takes; $options are renderBlocks()'s
    // Post: returns its render. Without a stage, as before. With one (useStage()): the block in the stage's slot carries the
    //       editor's hooks and the draft settings, wrapped in <div data-fl-stage data-fl-slot>; another block on the
    //       stage's component and preset takes the draft settings without hooks, wrapped in <div data-fl-mirror>; any
    //       other block draws without hooks, wrapped in <div data-fl-block> with its component, preset and their names
    //       ('Features · Path cards'), so a click can name it. Each wrapper takes no box (display: contents); none
    //       without $wrap
    private function staged(object $element, array $options, bool $wrap): string
    {
        [$kind, $slot, $extra, $component, $preset] = $this->stageRole($element);
        $html = $element instanceof PreviewBlock
            ? (string) $this->renderPreset($element->component, $element->preset, ['mode' => self::MODE_PREVIEW] + $extra)
            : (string) $this->renderBlock($element, $extra + $options);
        if (!$wrap || $kind === null) {
            return $html;
        }
        $attributes = match ($kind) {
            'stage' => 'data-fl-stage data-fl-slot="' . htmlspecialchars($slot, ENT_QUOTES) . '"',
            'mirror' => 'data-fl-mirror="' . htmlspecialchars($slot, ENT_QUOTES) . '"',
            default => 'data-fl-block="' . htmlspecialchars($slot, ENT_QUOTES) . '" data-fl-block-component="' . htmlspecialchars($component, ENT_QUOTES) . '" data-fl-block-preset="' . htmlspecialchars($preset, ENT_QUOTES) . '" data-fl-block-label="' . htmlspecialchars($this->blockLabel($component, $preset), ENT_QUOTES) . '"',
        };

        return "<div {$attributes} style=\"display: contents\">{$html}</div>";
    }

    // Pre:  $block is a block renderBlock() takes (a Matrix entry or an in-memory block)
    // Post: returns {component, preset (the uid its preset field names, else its component's default; '' for none), slot
    //       (its element id as a string, '' for none)}; null for a block no component renders
    public function blockIdentity(object $block): ?array
    {
        $handle = $this->reader->entryTypeHandle($block);
        $definition = $handle === null ? null : $this->componentForEntryType($handle);
        if ($definition === null) {
            return null;
        }
        $component = $definition->handle();

        return [
            'component' => $component,
            'preset' => $this->resolvePreset($component, $this->blockPreset($definition, $block, []))->uid ?? $this->presets->defaultFor($component)->uid ?? '',
            'slot' => (string) ($this->reader->elementId($block) ?? ''),
        ];
    }

    // Pre:  none
    // Post: returns the reader this engine reads content with
    public function reader(): SiteReader
    {
        return $this->reader;
    }

    // Pre:  none
    // Post: returns '<component name> · <preset name>', the component's name alone when the uid names no preset of it
    private function blockLabel(string $component, string $preset): string
    {
        $name = $this->library->get($component)?->name() ?? $component;
        $found = $preset === '' ? null : $this->presets->byUid($preset);

        return $found !== null && $found->component === $component ? $name . ' · ' . $found->name : $name;
    }

    // Pre:  $element is a PreviewBlock or a block renderBlock() takes
    // Post: returns [kind ('stage', 'mirror', 'block', or null without a stage or for a block no component renders), its
    //       slot (its element id, or a PreviewBlock's slot), the render options that kind takes (hooks, the draft
    //       settings), its component, its preset's uid (the stored value, else its component's default)]
    private function stageRole(object $element): array
    {
        if ($this->stage === null) {
            return [null, '', [], '', ''];
        }
        if ($element instanceof PreviewBlock) {
            [$slot, $component, $preset] = [$element->slot, $element->component, $element->preset];
        } else {
            $identity = $this->blockIdentity($element);
            if ($identity === null) {
                return [null, '', [], '', ''];
            }
            ['slot' => $slot, 'component' => $component, 'preset' => $preset] = $identity;
        }
        $draft = $this->stage->settings === null ? [] : ['settings' => $this->stage->settings];
        if ($slot !== '' && $slot === $this->stage->slot) {
            return ['stage', $slot, ['hooks' => true] + $draft, $component, $preset];
        }
        if ($component === $this->stage->component && $preset === $this->stage->preset) {
            return ['mirror', $slot, ['hooks' => false] + $draft, $component, $preset];
        }

        return ['block', $slot, ['hooks' => false], $component, $preset];
    }

    // Pre:  $name is an icon file name, or an option field value whose value is one (null and '' give '')
    // Post: returns the site icon's inline markup through the site reader, '' when there is none
    public function icon(mixed $name): string
    {
        $value = is_object($name) && property_exists($name, 'value') ? $name->value : $name;

        return is_string($value) && $value !== '' ? $this->reader->icon($value) : '';
    }

    // Pre:  $component has a craft.global '<set>.<field>'
    // Post: returns the component rendered in site mode, its preset from that global field and its
    //       content source the global set, its images eager and never the page's LCP candidate
    //       (imageLoading()), a header followed by the Brand's scroll indicator (withIndicator()); an unknown
    //       component or one without craft.global renders nothing (a comment in devMode)
    public function renderGlobal(string $component, array $options = []): Markup
    {
        $definition = $this->library->get($component);
        $global = $definition?->craft()['global'];
        if ($global === null) {
            return $this->markup($this->note("{$component} is not a global component"));
        }
        [$setHandle, $field] = explode('.', $global, 2);
        $set = $this->reader->globalSet($setHandle);
        $value = array_key_exists('preset', $options) ? $options['preset'] : ($set === null ? null : $this->reader->attribute($set, $field));
        unset($options['preset']);

        $place = $this->imagePlace;
        $this->imagePlace = self::IMAGES_GLOBAL;
        try {
            $html = $this->renderPreset($component, $value, ['mode' => self::MODE_SITE, 'source' => $set] + $options);
            if (($options['mode'] ?? self::MODE_SITE) === self::MODE_SITE) {
                $html = $this->markup(self::stampRootAttributes((string) $html, [
                    'data-global' => $definition->handle(),
                    'data-variant' => $this->variantLabel($definition, $value, $options),
                ]));
            }

            return $this->withIndicator($html);
        } finally {
            $this->imagePlace = $place;
        }
    }

    // Pre:  $definition is a component definition; $presetValue is the preset value passed to renderPreset()
    // Post: returns the preset handle when resolved and non-empty, else the rendered variant handle
    private function variantLabel(ComponentDefinition $definition, mixed $presetValue, array $options): string
    {
        $resolved = $this->resolvePreset($definition->handle(), $presetValue) ?? $this->presets->defaultFor($definition->handle());
        if ($resolved !== null && $resolved->handle !== '') {
            return $resolved->handle;
        }

        return $this->variantFor($definition, $options['variant'] ?? null, $resolved);
    }

    // Pre:  $html is rendered component markup; $attrs maps attribute names to string values
    // Post: adds each missing attribute to the first non-comment HTML opening tag without altering existing ones
    /**
     * @param array<string, string> $attrs
     */
    private static function stampRootAttributes(string $html, array $attrs): string
    {
        $filtered = array_filter($attrs, static fn (string $v): bool => $v !== '');
        if ($filtered === [] || trim($html) === '') {
            return $html;
        }

        return (string) preg_replace_callback(
            '/\A((?:<!--.*?-->|\s)*<([a-zA-Z][a-zA-Z0-9:-]*)\b)([^>]*?)(\s*\/?)>/s',
            static function (array $m) use ($filtered): string {
                $existing = $m[3];
                $add = '';
                foreach ($filtered as $name => $value) {
                    if (preg_match('/\s' . preg_quote($name, '/') . '(?:\s*=|\s|\z)/i', $existing) === 1) {
                        continue;
                    }
                    $add .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
                }

                return $m[1] . $existing . $add . $m[4] . '>';
            },
            $html,
            1,
        );
    }

    // Pre:  $html is a global component's render
    // Post: returns $html, followed, when it is a header (it holds data-fl-nav, the hook the library's nav and an
    //       imported header put on their root, HOOKS.md §1) and the Brand's Scroll indicator draws one, by the
    //       indicator the runtime fills (docs/specs/MOTION-SYSTEM.md §7.1, HOOKS.md §25), hidden from assistive
    //       technology; once per request
    private function withIndicator(Markup $html): Markup
    {
        $kind = $this->motionChoices()['scrollIndicator'];
        if ($this->indicatorGiven || !in_array($kind, ['hairline', 'bar', 'rail', 'percent'], true) || !str_contains((string) $html, 'data-fl-nav')) {
            return $html;
        }
        $this->indicatorGiven = true;
        $inner = $kind === 'percent' ? '<span class="fl-sys-progress-text" data-fl-scroll-percent>00%</span>' : '<span class="fl-sys-progress-fill"></span>';

        return $this->markup($html . '<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true">' . $inner . '</div>');
    }

    // Pre:  called once for each <img> the image fragment renders, in page order; $partlyHidden when its element
    //       is hidden on some breakpoint (NodeClasses::partlyHidden()); $candidate false for an icon, which never
    //       takes the page's first image priority
    // Post: returns how that image loads by where it sits in the page (docs/specs/PERFORMANCE.md, Images):
    //       ['loading' => 'lazy', 'fetchpriority' => null] in a content block below the page's first, and for an
    //       image hidden on some breakpoint, which a browser then loads only where it shows; else
    //       ['loading' => null, 'fetchpriority' => …], 'high' for the first image of the page's first content block
    //       (or of a single component render), once per request, and null for every other, a global's included
    public function imageLoading(bool $partlyHidden = false, bool $candidate = true): array
    {
        if ($this->imagePlace === self::IMAGES_LAZY || $partlyHidden) {
            return ['loading' => 'lazy', 'fetchpriority' => null];
        }
        $priority = $candidate && $this->imagePlace === self::IMAGES_FIRST && !$this->priorityGiven;
        $this->priorityGiven = $this->priorityGiven || $priority;

        return ['loading' => null, 'fetchpriority' => $priority ? 'high' : null];
    }

    // Pre:  $classes and $id are an <img>'s node classes and node id; $dims whether it carries its asset's width and height
    // Post: returns ['sizes' => its sizes, 'widest' => the widest slot it is drawn in, in px, or null, 'cover' => the ratio
    //       the runtime raises its sizes by, or null], from its slot's widths (SlotWidths::of()); 100vw, null and null for
    //       a template the site overrides, whose markup the manifest no longer describes
    public function imageSizes(NodeClasses $classes, string $id, AssetView $asset, bool $dims): array
    {
        if ($this->overridden !== null && ($this->overridden)(self::templateName($classes->component(), $classes->variant()))) {
            return ['sizes' => '100vw', 'widest' => null, 'cover' => null];
        }
        $this->slotWidths ??= new SlotWidths($this->library->registry(), $this->brand ?? static fn (): array => Brand::service()->current());

        return $this->slotWidths->of($classes, $id, $asset, $dims);
    }

    // Pre:  $classes are a render's node classes; $holder a node of them
    // Post: as NodeClasses::bgLayer(): the layer that draws $holder's own background image as an <img>; null for a
    //       template the site overrides or a copy of the background fragment of its own, which may no longer draw that
    //       layer, so the image stays $holder's CSS background
    public function bgLayer(NodeClasses $classes, string $holder): ?array
    {
        if ($this->overridden !== null && (($this->overridden)(self::templateName($classes->component(), $classes->variant())) || ($this->overridden)(self::BACKGROUND_FRAGMENT))) {
            return null;
        }

        return $classes->bgLayer($holder);
    }

    // Pre:  $classes are the render's node classes; $template the template it renders (null for none); $options the
    //       context()'s
    // Post: returns what tells the props which nodes show (NodeClasses::shown()): on the site, for the component's own
    //       template; null, which reads every prop, in preview, for a template the site overrides, or where $options
    //       holds 'shown' => null (a caller that reads the content as data)
    private function shown(NodeClasses $classes, string $mode, ?string $template, array $options): ?\Closure
    {
        if ($mode !== self::MODE_SITE || (array_key_exists('shown', $options) && $options['shown'] === null)) {
            return null;
        }
        if ($template !== null && $this->overridden !== null && ($this->overridden)($template)) {
            return null;
        }

        return $classes->shown(...);
    }

    // Pre:  $preset is a Preset, a uid, or null (an int designates no preset); $options may hold 'mode'
    //       ('site'|'preview'), 'source' (content element, site mode), 'variant' and 'settings' (preview
    //       of unsaved settings), 'repeat' (int), 'states' (string[]), 'item' (ItemView), 'blockId', and
    //       'shown' => null to read every prop, hidden or not (shown()), and 'hooks' (bool) to print the editor's hooks
    //       in either mode, or none (NodeClasses::hooks(); by default in preview mode only)
    // Post: returns the rendered component (§2.1); an unknown component renders nothing (a comment in devMode). In
    //       site mode outside devMode, a render that throws goes to $onFailure and renders nothing in its place
    public function renderPreset(string $component, Preset|string|int|null $preset, array $options = []): Markup
    {
        if ($this->devMode || ($options['mode'] ?? self::MODE_SITE) === self::MODE_PREVIEW) {
            return $this->renderContext($component, $preset, $options);
        }
        // One author's value (an SVG Craft cannot sanitize) must not take the whole page down.
        try {
            return $this->renderContext($component, $preset, $options);
        } catch (\Throwable $e) {
            if ($this->onFailure !== null) {
                ($this->onFailure)($e, $component);
            }

            return $this->markup('');
        }
    }

    // Pre:  as renderPreset()
    // Post: returns the rendered component, an exception of its template passed on
    private function renderContext(string $component, Preset|string|int|null $preset, array $options): Markup
    {
        $context = $this->context($component, $preset, $options);
        if ($context === null) {
            return $this->markup($this->note("unknown component {$component}"));
        }
        $notes = implode('', array_map(fn (string $note): string => $this->note($note), $context['notes']));
        if ($context['template'] === null) {
            return $this->markup($notes);
        }

        return $this->markup($notes . $this->templates->render($context['template'], $context['vars']));
    }

    // Pre:  as renderPreset()
    // Post: returns ['html' => the component markup without note comments, 'notes' => list of messages:
    //       the render notes renderPreset() would print as devMode comments, then one per node whose
    //       style does not compile ('<node>: <error>')], or null for an unknown component; used by the
    //       editor's JSON preview (P4-CONTRACTS §2, API7), where notes travel beside the markup
    public function renderWithNotes(string $component, Preset|string|int|null $preset, array $options = []): ?array
    {
        $context = $this->context($component, $preset, $options);
        if ($context === null) {
            return null;
        }
        $html = $context['template'] === null ? '' : $this->templates->render($context['template'], $context['vars']);
        $notes = $context['notes'];
        foreach ($context['vars']['c']->errors() as $node => $error) {
            $notes[] = "{$node}: {$error}";
        }

        return ['html' => $html, 'notes' => array_values($notes)];
    }

    // Pre:  as renderPreset()
    // Post: returns ['template' => name or null, 'vars' => the §2.3 context, 'notes' => devMode notes,
    //       'preset' => the Preset used or null], or null for an unknown component
    public function context(string $component, Preset|string|int|null $preset, array $options = []): ?array
    {
        $definition = $this->library->get($component);
        if ($definition === null) {
            return null;
        }
        $mode = ($options['mode'] ?? self::MODE_SITE) === self::MODE_PREVIEW ? self::MODE_PREVIEW : self::MODE_SITE;
        $source = isset($options['source']) && is_object($options['source']) ? $options['source'] : null;
        $unsaved = isset($options['settings']) && is_array($options['settings']) ? $options['settings'] : null;
        $notes = [];

        $resolved = $this->resolvePreset($component, $preset);
        if ($resolved === null && $unsaved === null) {
            $notes[] = "{$component} has no preset";
            $resolved = $this->presets->defaultFor($component);
        }

        $variant = $this->variantFor($definition, $options['variant'] ?? null, $resolved);
        $raw = $unsaved ?? ($resolved !== null && $resolved->variant === $variant ? $resolved->settings : $definition->initialSettings($variant));
        $memoKey = $unsaved === null && $resolved !== null ? $resolved->uid . ':' . $variant : null;
        $settings = $this->canonical($definition, $variant, $raw, $memoKey, $notes);
        $classes = $this->nodeClasses($definition, $variant, $settings, $mode === self::MODE_PREVIEW, $memoKey, $resolved?->uid);
        $blockTag = $mode === self::MODE_SITE ? $this->blockTag($definition, $source) : null;
        if ($blockTag !== null) {
            $classes = $classes->withTags([$definition->heading() => $blockTag]);
        }
        if (is_bool($options['hooks'] ?? null) && $options['hooks'] !== $classes->hooks()) {
            $classes = $classes->withHooks($options['hooks']);
        }

        $blockId = $options['blockId'] ?? null;
        if ($blockId === null && $mode === self::MODE_SITE) {
            $item = $options['item'] ?? null;
            $blockId = $this->reader->elementId($source) ?? $this->reader->elementId($item instanceof ItemView ? $item->element : null);
        }
        $blockId ??= 'p' . (++$this->previewCounter);

        $template = self::templateName($component, $variant);
        if (!$this->templates->exists($template)) {
            $notes[] = "no template {$template}";
            $template = $mode === self::MODE_PREVIEW && $this->templates->exists(self::FALLBACK_TEMPLATE) ? self::FALLBACK_TEMPLATE : null;
        }

        $states = is_array($options['states'] ?? null) ? $options['states'] : [];
        $props = $this->propResolver->resolve($definition, $settings, $mode, $source, ['variant' => $variant, 'shown' => $this->shown($classes, $mode, $template, $options)] + $options);
        $record = $this->recordBand;
        $this->recordBand = false;
        $root = $this->rootOf($definition, $variant, $classes);
        $handsOff = $root !== null && $classes->handsOff($root);
        if ($record || $handsOff) {
            $band = $root === null ? null : $this->bandOf($root, $classes, $props);
            if ($record) {
                $this->bandDrawn = $band;
            }
            if ($handsOff) {
                $this->bandOwn = $definition->isLayer($variant) ? null : $band;
            }
        }

        return [
            'template' => $template,
            'preset' => $resolved,
            'notes' => $notes,
            'vars' => [
                'c' => $classes,
                'p' => $props,
                't' => $settings['toggles'],
                'o' => $settings['options'],
                'r' => $this->refs($definition, $settings, $mode, $source),
                's' => $mode === self::MODE_PREVIEW ? array_values(array_intersect($definition->previewStateKeys(), $states)) : [],
                'fl' => $this->helper(),
                'meta' => [
                    'component' => $component,
                    'variant' => $variant,
                    'presetUid' => $resolved?->uid,
                    'presetHandle' => $resolved?->handle,
                    'mode' => $mode,
                    'blockId' => $blockId,
                ],
            ],
        ];
    }

    // Pre:  $source is the block (or global set) a site render reads, or null
    // Post: returns the tag the block chooses for $definition's main heading (P12, its fl_heading_tag), or
    //       null when the component names no heading, the source has no such field, or it keeps the preset's
    private function blockTag(ComponentDefinition $definition, ?object $source): ?string
    {
        if ($definition->heading() === null || $source === null) {
            return null;
        }
        $value = $this->reader->attribute($source, ComponentDefinition::HEADING_FIELD);
        $tag = is_string($value) ? $value : ($value instanceof \Stringable ? (string) $value : '');

        return in_array($tag, ComponentDefinition::TEXT_TAGS, true) ? $tag : null;
    }

    // Pre:  none
    // Post: returns the stored preset of $component that $value (a Preset or a preset uid) designates, or
    //       null when it designates none (empty, a non-string such as a row id, an unknown uid, or
    //       another component's preset)
    public function resolvePreset(string $component, mixed $value): ?Preset
    {
        if ($value instanceof Preset) {
            return $value->component === $component ? $value : null;
        }
        if (!is_string($value) || $value === '') {
            return null;
        }
        $preset = $this->presets->byUid($value);

        return $preset !== null && $preset->component === $component ? $preset : null;
    }

    // Pre:  none
    // Post: returns the component whose manifest renders Matrix entry type $handle, or null; a component whose
    //       manifest does not load renders no entry type, and the others still do
    public function componentForEntryType(string $handle): ?ComponentDefinition
    {
        if ($this->entryTypes === null) {
            $this->entryTypes = [];
            foreach ($this->library->loadable() as $definition) {
                $type = $definition->craft()['entryType'];
                if ($type !== null) {
                    $this->entryTypes[$type] ??= $definition->handle();
                }
            }
        }
        $component = $this->entryTypes[$handle] ?? null;

        return $component === null ? null : $this->library->get($component);
    }

    // Pre:  $settings are canonical settings of $definition/$variant; $memoKey identifies a stored preset's
    //       settings (null for unsaved ones); $presetUid is the stored preset the settings belong to or
    //       replace (null for a new one)
    // Post: returns the NodeClasses of those settings, shared per (memoKey, mode, place) within the request; the
    //       bg asset URLs it needs are fetched in one batch. On the site, the page's first content block (a block of
    //       renderBlocks() in the first place) plays no motion that starts without the pointer (withoutEntrances()),
    //       so its first paint holds its LCP element; a component rendered alone and the safelist keep every motion.
    public function nodeClasses(ComponentDefinition $definition, string $variant, array $settings, bool $preview, ?string $memoKey = null, ?string $presetUid = null): NodeClasses
    {
        $first = !$preview && $this->blocksDepth > 0 && $this->imagePlace === self::IMAGES_FIRST;
        if ($first) {
            $settings = $this->withoutEntrances($settings);
        }
        $key = $memoKey === null ? null : $definition->handle() . ':' . $memoKey . ':' . ($preview ? 'p' : ($first ? 'f' : 's'));
        if ($key !== null && isset($this->classes[$key])) {
            return $this->classes[$key];
        }
        $classes = new NodeClasses($definition, $variant, $settings, $this->compiler, $this->styleRefs, $this->bgUrls(self::bgUids($settings)), $preview, $presetUid);
        if ($key !== null) {
            $this->classes[$key] = $classes;
        }

        return $classes;
    }

    // Pre:  $c are the node classes of the block being drawn (the last context()); $id its root, whose Color from the
    //       Section before is on
    // Post: returns HandOff::attributes() of the block: from the band of the page block before it (the page's for the
    //       first and for a block drawn alone) to its own; none when either paints no solid colour or it is a layer
    public function handOff(NodeClasses $c, string $id): array
    {
        $model = $this->brandModel ??= ($this->brand ?? static fn (): array => Brand::service()->current())();

        return HandOff::attributes($this->bandBefore, $this->bandOwn, $model, array_column($this->compiler->registry()->breakpoints(), 'key'));
    }

    // Pre:  none
    // Post: returns the Brand's motion system choices (BrandMotionSystem::readChoices()), which a node with a role
    //       follows (FlHelper::attrs(), inline())
    public function motionChoices(): array
    {
        $model = $this->brandModel ??= ($this->brand ?? static fn (): array => Brand::service()->current())();

        return BrandMotionSystem::readChoices($model['motionSystem'] ?? null);
    }

    // Pre:  none
    // Post: returns whether the block being drawn is the page's first content block, whose first paint holds its LCP
    //       element (nodeClasses()): a headline there enters at once, with no wait for the view
    public function atFirstPaint(): bool
    {
        return $this->blocksDepth > 0 && $this->imagePlace === self::IMAGES_FIRST;
    }

    // Pre:  $classes are a render of $definition's $variant
    // Post: returns the id of its root node, null when it has none
    private function rootOf(ComponentDefinition $definition, string $variant, NodeClasses $classes): ?string
    {
        foreach ($definition->nodeIds($variant) as $id) {
            if ($classes->isRoot($id)) {
                return $id;
            }
        }

        return null;
    }

    // Pre:  $root is the root of a block's render, $classes and $props that render's
    // Post: returns the band of the block (HandOff::band()): none when it paints a picture or a video behind it, its own
    //       background or its root's preset image
    private function bandOf(string $root, NodeClasses $classes, array $props): ?array
    {
        $settings = $classes->settingsOf($root) ?? [];
        $background = $props['background'] ?? null;
        $picture = ($background instanceof BackgroundView && ($background->hasImage() || $background->hasVideo()))
            || (is_string($settings['bg']['image'] ?? null) && $settings['bg']['image'] !== '');

        return HandOff::band(is_array($settings['style'] ?? null) ? $settings['style'] : [], $picture, $this->compiler->registry());
    }

    // Pre:  $block is a block of $page, or of one of its Sections; $page the page's Sections as renderBlocks() takes them
    // Post: returns the band renderBlocks() carries to $block: the band of the last page block before it that is no
    //       layer, drawn as the stage draws it; the page's when none is before it or $block is no Section of $page
    private function bandAbove(object $block, iterable $page): ?array
    {
        $above = null;
        foreach ($this->reader->all($page) as $item) {
            $element = $item instanceof ItemView ? $item->element : $item;
            if ($element === $block) {
                return $above === null ? HandOff::PAGE : $this->bandOfBlock($above);
            }
            if (is_object($element) && !$element instanceof PreviewBlock && !$this->isLayer($element)) {
                $above = $element;
            }
        }

        return HandOff::PAGE;
    }

    // Pre:  $element is a page block renderBlock() takes
    // Post: returns the band it hands on, read from its render's context without drawing it, with the stage's draft
    //       settings where it is on the edited preset; null for a block no component draws
    private function bandOfBlock(object $element): ?array
    {
        $handle = $this->reader->entryTypeHandle($element);
        $definition = $handle === null ? null : $this->componentForEntryType($handle);
        if ($definition === null) {
            return null;
        }
        [, , $extra] = $this->stageRole($element);
        $vars = $this->context($definition->handle(), $this->blockPreset($definition, $element, []), ['mode' => self::MODE_SITE, 'source' => $element] + $extra)['vars'] ?? null;
        $root = $vars === null ? null : $this->rootOf($definition, $vars['meta']['variant'], $vars['c']);

        return $root === null ? null : $this->bandOf($root, $vars['c'], $vars['p']);
    }

    // Pre:  $settings are canonical settings
    // Post: returns them with every node's Motion (docs/specs/MOTION.md) kept only at the states a pointer or the runtime
    //       starts (hover, the item's, the component's, stuck…), its values at the breakpoints dropped, and its Plays
    //       with them: a motion that plays on load or in view would hold the page's first content, where the LCP
    //       element sits, until it ends; with no Color from the Section before, since no Section is before it; and with
    //       no motion system role of a picture or a block, which the reveal would hold (the headline keeps its own: its
    //       entrance plays at first paint, docs/specs/MOTION-SYSTEM.md §4)
    private function withoutEntrances(array $settings): array
    {
        $breakpoints = array_column($this->compiler->registry()->breakpoints(), 'key');
        foreach ($settings['nodes'] ?? [] as $id => $node) {
            unset($settings['nodes'][$id]['style']['handOff']);
            if (in_array($node['style']['entranceRole'] ?? null, ['media', 'block'], true)) {
                unset($settings['nodes'][$id]['style']['entranceRole']);
            }
            $motion = $node['style']['motion'] ?? null;
            if ($motion === null) {
                continue;
            }
            $kept = is_array($motion) ? array_filter($motion, static fn (string $scope): bool => !in_array($scope, $breakpoints, true), ARRAY_FILTER_USE_KEY) : [];
            unset($settings['nodes'][$id]['style']['motion'], $settings['nodes'][$id]['style']['motionTrigger']);
            if ($kept !== []) {
                $settings['nodes'][$id]['style']['motion'] = $kept;
            }
        }

        return $settings;
    }

    // Pre:  $variant is a variant of $definition
    // Post: returns $raw in canonical form (memoized under $memoKey); settings that no longer validate are
    //       kept leniently (known nodes as given, toggle and option defaults filled) and noted
    public function canonical(ComponentDefinition $definition, string $variant, array $raw, ?string $memoKey = null, array &$notes = []): array
    {
        $key = $memoKey === null ? null : $definition->handle() . ':' . $memoKey;
        if ($key !== null && isset($this->settings[$key])) {
            return $this->settings[$key];
        }
        try {
            $settings = SettingsValidator::canonicalize($definition, $variant, $raw, $this->library->registry());
        } catch (InvalidSettingsException $e) {
            $first = $e->errors()[0] ?? ['path' => '', 'message' => ''];
            $notes[] = "{$definition->handle()} settings do not validate ({$first['path']}: {$first['message']})";
            $settings = self::lenient($definition, $variant, $raw);
        }
        if ($key !== null) {
            $this->settings[$key] = $settings;
        }

        return $settings;
    }

    // Pre:  none
    // Post: returns the plugin template of $component/$variant, '_fl/<component>/templates/<variant>.twig'
    public static function templateName(string $component, string $variant): string
    {
        return self::TEMPLATE_ROOT . "/{$component}/templates/{$variant}.twig";
    }

    // Pre:  $requested is the 'variant' option; $preset the resolved preset
    // Post: returns $requested when it is a variant, else the preset's variant when it is one, else the
    //       first variant
    private function variantFor(ComponentDefinition $definition, mixed $requested, ?Preset $preset): string
    {
        if (is_string($requested) && $definition->hasVariant($requested)) {
            return $requested;
        }
        if ($preset !== null && $definition->hasVariant($preset->variant)) {
            return $preset->variant;
        }

        return $definition->variantNames()[0];
    }

    // Pre:  $settings are canonical
    // Post: returns ref name => Preset|null: the overriding prop's value on the site when it designates a
    //       preset of the ref's component, else the preset the settings reference. A linked page's block takes its
    //       preset's refs, never its own fields' (PAGE-TEMPLATES.md decision 2: its editors pick no preset)
    private function refs(ComponentDefinition $definition, array $settings, string $mode, ?object $source): array
    {
        $props = $definition->props();
        $presetField = $definition->craft()['presetField'];
        $linked = $source !== null && $presetField !== null && TemplateSlots::parse($this->reader->attribute($source, $presetField)) !== null;
        $refs = [];
        foreach ($definition->refs() as $name => $ref) {
            $override = null;
            $by = $ref['overridableBy'];
            if ($by !== null && $mode === self::MODE_SITE && !$linked && ($props[$by]['source'] ?? null) !== null) {
                $override = $this->resolvePreset($ref['component'], $this->reader->read($source, $props[$by]['source']));
            }
            $refs[(string) $name] = $override ?? $this->resolvePreset($ref['component'], $settings['refs'][$name] ?? null);
        }

        return $refs;
    }

    // Pre:  $uids lists asset uids
    // Post: returns uid => URL (its backgroundUrl(); null when it does not resolve) for every uid, fetching the
    //       unseen ones in one AssetSource call
    private function bgUrls(array $uids): array
    {
        $missing = array_values(array_diff(array_unique($uids), array_keys($this->bgUrls)));
        if ($missing !== []) {
            $found = $this->assets->find($missing);
            foreach ($missing as $uid) {
                $view = $found[$uid] ?? null;
                $this->bgUrls[$uid] = $view === null || $view->url === '' ? null : $view->backgroundUrl();
            }
        }

        return array_intersect_key($this->bgUrls, array_flip($uids));
    }

    // Pre:  $settings are canonical settings
    // Post: returns every bg.image / bg.hover uid they set
    private static function bgUids(array $settings): array
    {
        $uids = [];
        foreach ($settings['nodes'] ?? [] as $node) {
            foreach (['image', 'hover'] as $slot) {
                $uid = is_array($node) ? ($node['bg'][$slot] ?? null) : null;
                if (is_string($uid) && $uid !== '') {
                    $uids[] = $uid;
                }
            }
        }

        return $uids;
    }

    // Pre:  $raw failed validation for $definition/$variant
    // Post: returns settings with the five sections: nodes of the variant whose value is a map, every
    //       toggle and option (a valid given value, else the default), and the string-valued refs and samples
    private static function lenient(ComponentDefinition $definition, string $variant, array $raw): array
    {
        $nodes = [];
        foreach ($definition->nodeIds($variant) as $id) {
            if (is_array($raw['nodes'][$id] ?? null)) {
                $nodes[$id] = $raw['nodes'][$id];
            }
        }
        $toggles = [];
        foreach ($definition->toggleDefaults() as $name => $default) {
            $given = $raw['toggles'][$name] ?? null;
            $toggles[$name] = is_bool($given) ? $given : $default;
        }
        $options = [];
        foreach ($definition->options() as $name => $option) {
            $given = $raw['options'][$name] ?? null;
            $options[$name] = in_array($given, array_column($option['values'], 'value'), true) ? $given : $option['default'];
        }
        $strings = static fn (mixed $map): array => is_array($map) ? array_filter($map, static fn (mixed $v): bool => is_string($v) && $v !== '') : [];

        return ['nodes' => $nodes, 'toggles' => $toggles, 'options' => $options, 'refs' => $strings($raw['refs'] ?? null), 'samples' => $strings($raw['samples'] ?? null)];
    }

    // Pre:  none
    // Post: returns '<!-- fl: $message -->' in devMode, else ''
    private function note(string $message): string
    {
        return $this->devMode ? '<!-- fl: ' . str_replace('--', '- -', $message) . ' -->' : '';
    }

    // Pre:  none
    // Post: returns $html as Twig Markup
    private function markup(string $html): Markup
    {
        return new Markup($html, 'UTF-8');
    }
}
