<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\brand\TextTokens;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\Box;
use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Numbers;

/**
 * Translate (docs/figma/CONTRACTS.md §4): a figma-structure@1 → a figma-styles@1 document, the registry
 * style values of every node. Each value records the decision behind it (the breakpoint, the Figma
 * measurement, the value chosen, its measure and the delta, the rule), so `figma/explain` and the fidelity
 * report can say why a class is there. Pure.
 *
 * It reads what the file declares (D11, DESIGN-CONTRACT C4) through the file the Brand was loaded from
 * (Declarations, FoundationsMerge::baseline()): a colour bound to one of its variables is the Brand's colour of that
 * name (<slug>); a text with one of its text styles is the Brand's text style of that name (textStyle), with the
 * overrides the cascade needs where a version's Font Size mode gives another size than the style applies there
 * (TextTokens::convert()); a padding, gap or corner radius
 * bound to one of its number variables is that variable's exact length. A colour, text, padding, gap or radius
 * without its declaration is a contract error (C4), and decides no value. A button or link instance references
 * the style preset map.json maps its component to (ref); one it does not map is the error contract.button (C5).
 *
 * The rest is Figma's own layout and paint, translated one to one, at every breakpoint the node exists in:
 * - auto layout → containerDisplay, flexDirection, gap (gapX/gapY when the layout wraps, or when its
 *   direction or wrapping changes between versions), padding (one shape for every breakpoint: paddingAll,
 *   paddingX/Y or the sides), justifyContent, alignItems; a gap of −1 px, the shared borders of
 *   DESIGN-CONTRACT §3, is the space between the children along the layout's direction, −1 px; a grid is gridCols and its gaps;
 * - sizing in the parent → flexGrow (Fill along the main axis), flexShrink (shrink-0 for a child that hugs or
 *   keeps a Fixed width along a row, or a Fixed height along a column, which Figma never shrinks), imageWidth (a Fixed width along a row as the
 *   fraction of the parent's inner width it is, else its exact width; across a column as its exact width; Fill
 *   across a start-aligned column as full), minHeight (a container's or a text's Fixed height); a locked aspect ratio
 *   is aspectRatio, and the height follows it; declared minimum and maximum sizes are their groups; a row that
 *   scrolls sideways is overflowX auto, its children keeping their widths; a text Figma scales with its parent
 *   is textScale, its size as a share of its parent's width (J4b);
 * - text → textAlign and textColor; textWrap nowrap for an auto-width text, and textAlignY for a box Figma
 *   fixes whose lines sit centred or at the bottom (J8);
 * - paint (Paint) → the fills, the border, the corner radii, the shadow, the blurs and the opacity;
 * - a shape's Fixed height → imageHeight.
 *
 * Every number is exact (Lengths): a group's step when it measures the Figma value exactly, else the group's
 * exact value. Each node's values by breakpoint are merged as the editor stores them (Responsive), and the looks
 * the design declares on it (its component's hover, its card's hover, the active tab) become state values, timed
 * by their prototype (States, StateLook).
 *
 * @internal
 */
final class Translator
{
    public const SCHEMA = 'figma-styles@1';

    private const JUSTIFY = ['center' => 'center', 'end' => 'end', 'between' => 'between'];

    private const ALIGN = ['start' => 'left', 'center' => 'center', 'end' => 'right'];

    // A Figma case the registry's Letter case draws (an unstyled text's own; a styled text's case is its style's).
    private const CASES = ['upper' => 'uppercase'];

    // The places the order group numbers (order-1 … order-12).
    private const ORDER_MAX = 12;

    // Where a grid child sits across its row (Normalize's gridAlign.v) => its alignSelf value: align-self, which a
    // grid applies along the column.
    private const GRID_SELF = ['start' => 'left', 'center' => 'center', 'end' => 'right'];

    // The groups whose values are only the Brand's Figma tokens (its text styles): a Brand without Figma foundations
    // has no such group (RegistryBuilder), so a manifest names them optional, as the library's style manifests do,
    // and an import of another design system still loads while its Brand is not active.
    private const BRAND_TOKEN_GROUPS = ['textStyle'];

    // The profile of a component's root (node()).
    public const ROOT_PROFILE = 'tag:div';

    // A text's size more than this far from its style's size in its version's mode is a size of its own
    // (contract.text_size): Figma shows sizes to one decimal, and a styled text the designer did not resize is within
    // half a pixel of its style's.
    private const OWN_SIZE = 0.5;

    // A video's own control (a loop's pause, an embed's play): dark and round, its icon centred in it.
    private const ROUND_CONTROL = ['containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white'];

    private readonly Mapping $mapping;

    // What the file declares: the Brand's mirror of its foundations, indexed as it binds them.
    private readonly Declarations $declarations;

    private readonly Lengths $lengths;

    private readonly Responsive $responsive;

    // The translation in progress (translate()): its issues, and the parts that record into them.
    private Issues $issues;

    private Paint $paint;

    private States $states;

    // The structure's nodes by id, for the modes a node inherits from its ancestors, and its root's id.
    private array $byId = [];

    private string $rootId = 'section';

    // The animation a tabs component's prototype gives the change of tab (Interpret's tabs.transition, J6 T7).
    private ?array $tabsTransition = null;

    // A menu's prototype animations, to open it and to close it (Interpret's menu.transition and menu.closing, C16).
    private ?array $menu = null;

    // The prototype animation of the component's own hover (Interpret's 'hover.transition', C9), or null.
    private ?array $hoverTransition = null;

    // A header that scrolls (Interpret's 'scroll', C19): {property, options, hide}, or null.
    private ?array $scroll = null;

    // Whether the component is a global laid over the page's first section (Interpret's 'overlay', C21).
    private bool $overlay = false;

    // The scaled texts already reported for their reference (contract.scale), once per node.
    private array $scaleReported = [];

    // Whether the run translates a page's block (a component), whose root clips what Figma draws nothing of below it,
    // or a style set, whose root is a button or a link.
    private bool $block = true;

    // The Brand the file's load gives (TextTokens::sectionModel()): a text's values are written in its tokens.
    private array $textModel;

    // Pre:  $foundations is the Brand's Figma foundations section (FigmaFoundations) of the file being
    //       translated; $mapping is map.json (none by default)
    // Post: the translator reads values through $vocabulary and $foundations' declarations, and a button's
    //       style preset through $mapping
    public function __construct(private readonly Vocabulary $vocabulary, array $foundations, ?Mapping $mapping = null)
    {
        $this->mapping = $mapping ?? new Mapping();
        $this->declarations = new Declarations($foundations);
        $this->textModel = TextTokens::sectionModel($foundations);
        $this->lengths = new Lengths($vocabulary);
        $this->responsive = new Responsive($vocabulary->registry());
    }

    // Pre:  $out is a node's merged translation, its text values in the file's tokens (a size variable's mode per
    //       breakpoint, a style's line height and letter spacing per mode)
    // Post: its text values are the Brand's (TextTokens::convert(): its text style, and the overrides the cascade
    //       needs), and the decisions behind the size, line height and letter spacing name them: a decision whose value
    //       the text style draws is dropped, an override at a breakpoint no decision had is one of its own
    //       (text.cascade); an old token the Brand cannot give is the warning translate.text.token
    private function textTokens(NodeStyle $out, string $id): void
    {
        $text = TextTokens::convert($out->style, $this->textModel);
        if ($text === null) {
            return;
        }
        $out->style = $text['style'];
        $decisions = [];
        foreach ($out->decisions as $decision) {
            if (in_array($decision['group'], ['textSize', 'textScale', 'lineHeight', 'letterSpacing'], true) && $decision['breakpoint'] !== null) {
                $value = $out->style[$decision['group']] ?? null;
                $value = is_array($value) ? ($value[$decision['breakpoint']] ?? null) : ($decision['breakpoint'] === 'base' ? $value : null);
                if ($value === null) {
                    continue;
                }
                $decision['value'] = $value;
            }
            $decisions[] = $decision;
        }
        // An override the cascade needs at a breakpoint no version decided (a component without a Tablet) says so.
        foreach (['textSize', 'textScale', 'lineHeight', 'letterSpacing'] as $group) {
            $value = $out->style[$group] ?? null;
            foreach (is_array($value) ? $value : ($value === null ? [] : ['base' => $value]) as $bp => $one) {
                if (array_filter($decisions, static fn (array $d): bool => $d['group'] === $group && $d['breakpoint'] === $bp) === []) {
                    $decisions[] = ['breakpoint' => $bp, 'group' => $group, 'value' => $one, 'rule' => 'text.cascade', 'figma' => null, 'measure' => null, 'delta' => null];
                }
            }
        }
        $out->decisions = $decisions;
        foreach ($text['unmapped'] as $what) {
            $this->issues->add('translate.text.token', Issues::WARNING, $id, "The Brand has no token for {$what}: its text style's own value applies there.", ['what' => $what]);
        }
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns the figma-styles@1 document of a plan Translate cannot read, its file having no foundations
    //       in the Brand (Pipeline's contract.foundations): no nodes, no issues
    public static function untranslated(array $structure): array
    {
        return ['schema' => self::SCHEMA, 'handle' => $structure['handle'], 'nodes' => [], 'issues' => []];
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns {schema, handle, nodes: {<id>: {profile, style, ref, controls, decisions}}, issues}; ref is
    //       the style preset a button references (null for the default style); controls lists the groups a
    //       node sets that its profile lacks ('+group'), for Build to declare; $block false for a style set
    public function translate(array $structure, bool $block = true): array
    {
        $this->issues = new Issues();
        $this->paint = new Paint($this->vocabulary, $this->lengths, $this->declarations, $this->issues);
        $this->states = new States($this->vocabulary->registry(), $this->lengths, $this->mapping, $this->issues);
        // Artifact writes map keys sorted (base, lg, md), so the order comes from the registry's, not the file.
        $breakpoints = array_values(array_intersect(Versions::BREAKPOINT_ORDER, array_keys($structure['versions'])));
        $byId = array_column($structure['nodes'], null, 'id');
        $this->byId = $byId;
        $this->rootId = $structure['root'] ?? 'section';
        $this->tabsTransition = $structure['tabs']['transition'] ?? null;
        $this->menu = $structure['menu'] ?? null;
        $this->hoverTransition = $structure['hover']['transition'] ?? null;
        $this->scroll = $structure['scroll'] ?? null;
        $this->overlay = ($structure['overlay'] ?? false) === true;
        $this->scaleReported = [];
        $this->block = $block;
        $out = [];
        foreach ($structure['nodes'] as $node) {
            $out[$node['id']] = $this->node($node, $node['parent'] === null ? null : $byId[$node['parent']], $byId, $breakpoints);
            $out += self::lists($node) + self::drawings($node, $breakpoints) + self::video($node) + self::background($node, $byId, $breakpoints);
            if ($node['role'] === 'image') {
                // Its field takes a video too (fl_image_video): the image fragment's video nodes (P15) take a loop's
                // looks, the video at the image's own fit, the box placing its pause control.
                $out[$node['id']]['style']['position'] ??= 'relative';
                $out += self::imageVideo($node['id'], $out[$node['id']]['style']);
            }
            if (($node['menu']['toggle'] ?? false) === true && $node['role'] === 'icon') {
                // The menu toggle is a button the visitor presses.
                $out[$node['id']]['style']['cursor'] = 'pointer';
                $out[$node['id']]['decisions'][] = ['breakpoint' => null, 'group' => 'cursor', 'value' => 'pointer', 'rule' => 'menu.toggle', 'figma' => null, 'measure' => null, 'delta' => null];
            }
            // A text Figma scales with its parent sizes in cqw of that parent (text.scale), so the parent is a size
            // container; the root's is the variant root's system class (system.sizeContainer).
            $scales = array_filter((array) ($node['position'] ?? []), static fn (mixed $p): bool => is_array($p) && ($p['h'] ?? null) === 'scale');
            if ($node['role'] === 'text' && $scales !== [] && $node['parent'] !== null && $node['parent'] !== $this->rootId) {
                $containers[$node['parent']] = true;
            }
        }
        foreach (array_keys($containers ?? []) as $id) {
            $out[$id]['style']['containerType'] = 'width';
            $out[$id]['decisions'][] = ['breakpoint' => null, 'group' => 'containerType', 'value' => 'width', 'rule' => 'text.scale', 'figma' => null, 'measure' => null, 'delta' => null];
        }
        // A design draws no keyboard-focus look: every node takes the library's (DESIGN-CONTRACT), its looks decided.
        $out = Keyboard::apply($this->vocabulary->registry(), $out, $byId);
        Keyboard::grounds($this->vocabulary, $out, $byId, $this->issues);
        // Every node, the parts and the values set after its own translation included, declares what it sets.
        foreach ($out as $id => $translated) {
            $out[$id]['controls'] = $this->controls($translated['profile'], $translated['style']);
        }

        return ['schema' => self::SCHEMA, 'handle' => $structure['handle'], 'nodes' => $out, 'issues' => $this->issues->all()];
    }

    // Pre:  $profile is a registry profile; $style a node's values
    // Post: returns the groups $style sets that $profile lacks, each '+<group>' ('+?<group>' for a group whose values
    //       are the Brand's tokens), in $style's order
    private function controls(string $profile, array $style): array
    {
        $allowed = array_flip($this->vocabulary->allowed($profile));
        $controls = [];
        foreach (array_keys($style) as $group) {
            if (!isset($allowed[$group])) {
                $controls[] = (in_array($group, self::BRAND_TOKEN_GROUPS, true) ? '+?' : '+') . $group;
            }
        }

        return $controls;
    }

    // Pre:  $id is an image node; $style its translated style
    // Post: returns the values of the video nodes the image fragment declares for it (ImageFragment, video): the video
    //       filling the box at its fit and position and clipping at its corners, the loop's pause control dark and round
    //       at the bottom-right corner (the fragment's button, so its profile), and the control's icons, which show by
    //       the mark of a paused control
    private static function imageVideo(string $id, array $style): array
    {
        $node = static fn (array $values, string $profile = 'tag:span'): array => ['profile' => $profile, 'style' => $values, 'ref' => null, 'controls' => [], 'decisions' => [['breakpoint' => null, 'group' => 'video', 'value' => 'slot', 'rule' => 'video.image', 'figma' => null, 'measure' => null, 'delta' => null]]];
        $icon = ['size' => '4', 'svgFill' => 'current'];

        return [
            "{$id}.video" => $node(['containerDisplay' => 'block', 'size' => 'full', 'borderRadius' => 'inherit'] + array_intersect_key($style, array_flip(['objectFit', 'objectPosition']))),
            "{$id}.video.pause" => $node([
                'position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center',
                'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white',
            ], 'button'),
            "{$id}.video.pauseIcon" => $node($icon + ['containerDisplay' => ['inPaused' => 'none']]),
            "{$id}.video.resumeIcon" => $node($icon + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]),
        ];
    }

    // Pre:  $node is a structure node; $byId every node by id
    // Post: returns, for a box with a background image and no video slot (J6), the nodes the video fragment draws it
    //       with (P15), as the library's block background: '<id>.background', the layer, which covers the box behind
    //       its content at the image's fit, inside the box's own stacking context, follows the box's corners (Figma
    //       paints a frame's own fill inside its radius, clip or not), lets clicks through, and takes the image fill's
    //       opacity in its widest version that has one, as Figma paints the image over the box's other fills; and,
    //       since its field takes a video too (fl_image_video), which plays there as a loop, the loop's pause control
    //       and its icons (pauseParts()). The control sits by the content the box shows the loop under: the box's own,
    //       or, for a box that is a layer under its parent's content (Placement::layer()), its later siblings', in the
    //       parent beside them, since they paint over the layer and anything inside it. It takes the bottom-left
    //       corner where that content holds media of its own (Placement::holdsMedia()), whose loop's control has the
    //       bottom-right. Where that content hides the box whole at a breakpoint of $breakpoints (Placement::coveredAt()),
    //       the layer and its control are hidden there (media.covered): nothing of the loop shows, and a loop out of
    //       view neither loads nor plays. [] for any other node
    private static function background(array $node, array $byId, array $breakpoints): array
    {
        if (isset($node['video']) || !Placement::hasMedia($node)) {
            return [];
        }
        [$fit, $opacity, $alpha] = self::imageFill($node);
        $style = ['position' => 'absolute', 'insetAll' => '0', 'zIndex' => '-10', 'imageWidth' => 'full', 'imageHeight' => 'full', 'borderRadius' => 'inherit', 'objectFit' => $fit, 'pointerEvents' => 'none'] + ($opacity === null ? [] : ['opacity' => $opacity]);
        $layer = "{$node['id']}.background";
        $box = $node['id'];
        $content = $node['children'];
        if (Placement::layer($node, $byId)) {
            $box = (string) $node['parent'];
            $siblings = $byId[$box]['children'];
            $content = array_slice($siblings, (int) array_search($node['id'], $siblings, true) + 1);
        }

        $nodes = [$layer => [
            'parent' => $node['id'], 'tag' => 'img', 'label' => 'Background image', 'profile' => 'tag:img', 'style' => $style, 'ref' => null, 'controls' => [],
            'decisions' => [['breakpoint' => null, 'group' => 'objectFit', 'value' => $fit, 'rule' => 'media.background', 'figma' => $alpha, 'measure' => null, 'delta' => null]],
        ]] + self::pauseParts($box, $layer, 'media.background', Placement::holdsMedia($content, $byId) ? 'left' : 'right');
        $covered = Placement::coveredAt($box, $content, $byId);
        if ($covered !== []) {
            $shown = array_values(array_filter($breakpoints, static fn (string $bp): bool => isset($node['size'][$bp]) && !isset($covered[$bp])));
            $visibility = Responsive::visibility($breakpoints, $shown);
            foreach ([$layer, "{$layer}.pause"] as $id) {
                $nodes[$id]['style']['visibility'] = $visibility;
                $nodes[$id]['decisions'][] = ['breakpoint' => null, 'group' => 'visibility', 'value' => $visibility, 'rule' => 'media.covered', 'figma' => $covered, 'measure' => null, 'delta' => null];
            }
        }

        return $nodes;
    }

    // Pre:  $box is the node the loop's control sits in; $layer the video's node; $rule the decision rule they come
    //       from; $corner the side of the box's bottom the control takes: 'right' or 'left'
    // Post: returns the nodes of the loop's pause control the video fragment draws for $layer, in $box (P15):
    //       '<layer>.pause', dark and round at the box's bottom $corner, above the box's content, and its icons
    //       ('.pauseIcon', '.resumeIcon'), which show by the mark of a paused control
    private static function pauseParts(string $box, string $layer, string $rule, string $corner = 'right'): array
    {
        $part = self::part($rule);
        $icon = ['size' => '4', 'svgFill' => 'current'];

        return [
            "{$layer}.pause" => $part($box, 'Pause control', 'button', 'button', ['position' => 'absolute', 'bottom' => '3', $corner => '3', 'zIndex' => '10', 'imageWidth' => '10', 'imageHeight' => '10'] + self::ROUND_CONTROL),
            "{$layer}.pauseIcon" => $part("{$layer}.pause", 'Pause icon', 'svg', 'tag:span', $icon + ['containerDisplay' => ['inPaused' => 'none']]),
            "{$layer}.resumeIcon" => $part("{$layer}.pause", 'Play icon', 'svg', 'tag:span', $icon + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]),
        ];
    }

    // Pre:  $rule is the decision rule of the parts it makes
    // Post: returns a maker of a video part: (parent, label, tag, profile, style) => its node, its one decision the
    //       video group's, valued its label
    private static function part(string $rule): \Closure
    {
        return static fn (string $parent, string $label, string $tag, string $profile, array $style): array => [
            'parent' => $parent, 'tag' => $tag, 'label' => $label, 'profile' => $profile, 'style' => $style, 'ref' => null, 'controls' => [],
            'decisions' => [['breakpoint' => null, 'group' => 'video', 'value' => $label, 'rule' => $rule, 'figma' => null, 'measure' => null, 'delta' => null]],
        ];
    }

    // Pre:  $node is a container with an image fill in some version
    // Post: returns [fit, opacity, alpha] of its widest version's image fill: 'contain' for Figma's Fit, else 'cover';
    //       its opacity below full as the registry's opacity value (a step, else an exact '%'), else null, as Figma
    //       paints the image over the box's other fills; and that opacity in % as Figma declares it, else null
    private static function imageFill(array $node): array
    {
        foreach (array_reverse(Versions::BREAKPOINT_ORDER) as $bp) {
            foreach ($node['paint'][$bp]['fills'] ?? [] as $fill) {
                if (($fill['type'] ?? null) === 'image') {
                    $alpha = (float) ($fill['opacity'] ?? 1);
                    $opacity = $alpha >= Numbers::OPAQUE ? null : Numbers::format($alpha * 100, 1);

                    return [
                        strtolower((string) ($fill['scaleMode'] ?? 'fill')) === 'fit' ? 'contain' : 'cover',
                        $opacity === null || in_array($opacity, ['0', '5', '10', '20', '25', '30', '40', '50', '60', '70', '75', '80', '90', '95', '100'], true) ? $opacity : "{$opacity}%",
                        $opacity,
                    ];
                }
            }
        }

        return ['cover', null, null];
    }

    // Pre:  $node is a structure node
    // Post: returns, for a container whose video Figma plays as a layer (a video slot, C17), the nodes of what the video
    //       fragment draws for it (P15): '<id>.video', the layer covering the box at its image's fit, letting clicks
    //       through as a loop; its loop's pause control at the bottom-right corner ('.pause') and the control's icons
    //       ('.pauseIcon', '.resumeIcon'); an embed's poster ('.still'), its play control ('.play', unless the design
    //       draws one) and its icon ('.playIcon'), and the provider's player ('.frame'). [] for any other node
    private static function video(array $node): array
    {
        if (!isset($node['video']) || $node['role'] !== 'container') {
            return [];
        }
        [$fit, $opacity] = self::imageFill($node);
        $id = "{$node['id']}.video";
        $part = self::part('video.slot');

        return [
            $id => $part($node['id'], 'Video', 'video', 'tag:video', ['position' => 'absolute', 'insetAll' => '0', 'imageWidth' => 'full', 'imageHeight' => 'full', 'objectFit' => $fit, 'pointerEvents' => ['loop' => 'none']] + ($opacity === null ? [] : ['opacity' => $opacity])),
        ] + self::pauseParts($node['id'], $id, 'video.slot') + [
            "{$id}.still" => $part($id, 'Poster', 'img', 'tag:img', ['containerDisplay' => 'block', 'size' => 'full', 'objectFit' => 'cover']),
            "{$id}.play" => $part($id, 'Play control', 'button', 'button', ['position' => 'absolute', 'insetAll' => '0', 'zIndex' => '10', 'marginAll' => 'auto', 'imageWidth' => '16', 'imageHeight' => '16'] + self::ROUND_CONTROL),
            "{$id}.playIcon" => $part("{$id}.play", 'Play icon', 'svg', 'tag:span', ['size' => '5', 'svgFill' => 'current']),
            "{$id}.frame" => $part($id, 'Player', 'iframe', 'tag:div', ['position' => 'absolute', 'insetAll' => '0', 'size' => 'full', 'borderWidth' => 'none']),
        ];
    }

    // Pre:  $node is a structure node; $breakpoints are the structure's version breakpoints in order
    // Post: returns, for an icon, the nodes of its drawings (P15), each the <svg> Build draws (C15), filling the icon:
    //       '<id>.drawing' its drawing; drawn per version (Interpret's 'icons'), one more per other drawing
    //       ('<id>.drawing2'…), each visible at the breakpoints that draw it ('shownAt'); with a look's drawing (the
    //       component's hover, its item's or the active tab's, the first that has one), '<id>.lookDrawing', shown in
    //       its place under that look ('look'); a menu toggle's open drawing (C16), '<id>.openDrawing', shown in its
    //       place while the toggle is expanded ('open'). [] for any other node
    private static function drawings(array $node, array $breakpoints): array
    {
        if ($node['role'] !== 'icon') {
            return [];
        }
        $drawing = static fn (string $label, array $style, array $more = []): array => [
            'parent' => $node['id'], 'tag' => 'svg', 'label' => $label, 'profile' => 'tag:span', 'style' => ['size' => 'full'] + $style,
            'ref' => null, 'controls' => [], 'decisions' => array_map(static fn (string $group): array => ['breakpoint' => null, 'group' => $group, 'value' => is_array($style[$group] ?? null) ? json_encode($style[$group]) : (string) ($style[$group] ?? 'full'), 'rule' => 'icon.drawing', 'figma' => null, 'measure' => null, 'delta' => null], ['size', ...array_keys($style)]),
        ] + $more;
        $versions = is_array($node['icons'] ?? null) ? $node['icons'] : [];
        $components = array_values(array_unique(array_values($versions)));
        if (count($components) > 1) {
            $out = [];
            foreach ($components as $i => $component) {
                $shown = array_values(array_filter($breakpoints, static fn (string $bp): bool => ($versions[$bp] ?? null) === $component));
                $out[$node['id'] . '.drawing' . ($i === 0 ? '' : (string) ($i + 1))] = $drawing($i === 0 ? 'Drawing' : 'Drawing ' . ($i + 1), ['containerDisplay' => 'block', 'visibility' => Responsive::visibility($breakpoints, $shown)], ['shownAt' => $shown]);
            }

            return $out;
        }
        $state = match (true) {
            is_string($node['hover']['icon'] ?? null) => ['hover', Registry::COMPONENT_HOVER],
            is_string($node['itemHover']['icon'] ?? null) => ['itemHover', Registry::ITEM_HOVER],
            is_string($node['active']['icon'] ?? null) => ['active', 'activeTab'],
            default => null,
        };
        if (($node['menu']['toggle'] ?? false) === true && is_string($node['menu']['open']['icon'] ?? null)) {
            $state = ['open', 'inExpanded'];
        }
        if ($state === null) {
            return [$node['id'] . '.drawing' => $drawing('Drawing', ['containerDisplay' => 'block'])];
        }
        [$look, $key] = $state;

        return [
            $node['id'] . '.drawing' => $drawing('Drawing', ['containerDisplay' => ['base' => 'block', $key => 'none']]),
            $node['id'] . ($look === 'open' ? '.openDrawing' : '.lookDrawing') => $drawing($look === 'open' ? 'Open drawing' : 'Look drawing', ['containerDisplay' => ['base' => 'none', $key => 'block']], $look === 'open' ? ['open' => true] : ['look' => $look]),
        ];
    }

    // Pre:  $node is a structure node
    // Post: returns, for a text that prints blocks (no heading) with a list line in some version, the nodes of its
    //       lists (P15): '<id>.list' and '<id>.orderedList', their markers and the indent that leaves room for them,
    //       1.5 em (a rich text's lists, which fl.richText() gives these nodes' classes, as the reset draws none); []
    //       otherwise
    private static function lists(array $node): array
    {
        $lists = array_filter(array_map(static fn (array $text): array => array_diff($text['lines'] ?? [], ['none']), $node['text'] ?? []));
        if ($lists === [] || in_array($node['tag'], ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            return [];
        }
        $list = static fn (string $marker): array => [
            'parent' => $node['id'],
            'tag' => $marker === 'disc' ? 'ul' : 'ol',
            'label' => $marker === 'disc' ? 'List' : 'Numbered list',
            'profile' => 'tag:div',
            'style' => ['listStyleType' => $marker, 'indent' => '1.5em'],
            'ref' => null,
            'controls' => [],
            'decisions' => [
                ['breakpoint' => null, 'group' => 'listStyleType', 'value' => $marker, 'rule' => 'text.list', 'figma' => array_values(array_unique(array_merge(...array_values($lists)))), 'measure' => null, 'delta' => null],
                ['breakpoint' => null, 'group' => 'indent', 'value' => '1.5em', 'rule' => 'text.list', 'figma' => null, 'measure' => null, 'delta' => null],
            ],
        ];

        return ["{$node['id']}.list" => $list('disc'), "{$node['id']}.orderedList" => $list('decimal')];
    }

    // Pre:  $node is a structure node, $parent its parent node (null for the root); $breakpoints are the
    //       structure's version breakpoints in order
    // Post: returns the node's {profile, style, ref, controls, decisions, stateRefs?}: its values at every
    //       breakpoint it exists in, merged (Responsive), then the looks the design declares on it (States)
    private function node(array $node, ?array $parent, array $byId, array $breakpoints): array
    {
        // A component's root takes a div's controls whatever it renders as (a module's div, a global's landmark):
        // the landmarks' own profiles lack the layout and type groups a root sets.
        $profile = match (true) {
            $node['role'] === 'button' => 'button',
            $node['parent'] === null => self::ROOT_PROFILE,
            default => 'tag:' . $node['tag'],
        };
        $decisions = [];
        $values = [];
        $present = array_values(array_filter($breakpoints, static fn (string $bp): bool => isset($node['figmaId'][$bp])));
        foreach ($present as $bp) {
            $set = function (string $group, string $value, string $rule, mixed $figma = null, mixed $measure = null, ?float $delta = null) use ($bp, &$decisions, &$values): void {
                $decisions[] = ['breakpoint' => $bp, 'group' => $group, 'value' => $value, 'rule' => $rule, 'figma' => $figma, 'measure' => $measure, 'delta' => $delta];
                $values[$bp][$group] = $value;
            };
            if (isset($node['layout'][$bp])) {
                $this->layout($node, $bp, $present, $byId, $set);
            }
            if ($parent !== null && ($node['layout'][$bp]['sticky'] ?? false) === true) {
                $set('position', 'sticky', 'layout.sticky', 'STICKY_SCROLLS');
                $set('top', 'header', 'layout.sticky', 'STICKY_SCROLLS');
                $parentMode = $parent['layout'][$bp]['mode'] ?? 'none';
                $parentDir = $parent['layout'][$bp]['direction'] ?? null;
                if (($parentMode === 'grid' || ($parentMode === 'flex' && $parentDir === 'row')) && !isset($values[$bp]['alignSelf'])) {
                    $set('alignSelf', 'left', 'layout.sticky', 'STICKY_SCROLLS');
                }
            }
            if ($parent !== null) {
                $this->sizing($node, $parent, $bp, $byId, $set);
            } elseif ($node['size'][$bp]['v']['sizing'] === 'fixed' && !isset($node['size'][$bp]['aspect'])) {
                $this->minHeight($node, $node['size'][$bp]['v']['px'], $set);
            }
            $this->bounds($node, $bp, $set);
            $this->place($node, $bp, $set);
            if (isset($node['text'][$bp])) {
                $this->text($node, $bp, $set);
                $this->textBox($node, $bp, $set);
            }
            if (isset($node['paint'][$bp]) && $node['role'] === 'icon') {
                $this->paint->iconColor($node, $bp, $set);
            } elseif (isset($node['paint'][$bp]) && $node['role'] !== 'button') {
                $this->paint->decide($node, $bp, $set);
            }
            $values[$bp] ??= [];
        }
        if (isset($node['layout'][$present[0]])) {
            $this->padding($node, $present, function (string $bp, string $group, string $value, string $rule, float $figma, float $measure, float $delta) use (&$decisions, &$values): void {
                $decisions[] = ['breakpoint' => $bp, 'group' => $group, 'value' => $value, 'rule' => $rule, 'figma' => $figma, 'measure' => $measure, 'delta' => $delta];
                $values[$bp][$group] = $value;
            });
        }

        // Where it sits and whether it is mirrored (P15): the registry's values, which Build wrote into the template.
        [$placed, $placing] = Placement::of($node, $byId, $this->issues);
        foreach ([$placed, Placement::flips($node)] as $byBreakpoint) {
            foreach (array_intersect_key($byBreakpoint, array_flip($present)) as $bp => $groups) {
                $values[$bp] = $groups + ($values[$bp] ?? []);
            }
        }
        array_push($decisions, ...array_values(array_filter($placing, static fn (array $d): bool => in_array($d['breakpoint'], $present, true))));

        $this->paint->blends($node, $present);
        $out = new NodeStyle($this->responsive->merge($values, $breakpoints, $node['id'], $this->issues), $decisions);
        $this->ground($node, $present, $out);
        if ($this->block && Placement::clips($node, $byId)) {
            $out->style['overflowY'] = 'clip';
            $out->decide(null, 'overflowY', 'clip', 'layout.root_clip', 'nothing drawn below it');
        }
        $this->textTokens($out, $node['id']);
        $clipped = array_values(array_filter($present, static fn (string $bp): bool => !in_array($node['layout'][$bp]['scroll'] ?? null, ['x', 'both'], true) && self::clips($node, $bp, $byId)));
        if ($clipped !== []) {
            // overflow: clip preserves descendant position: sticky while clipping identically.
            // Next to overflow clip, map visible to clip so a clipping row that stops scrolling never creates a scroll container.
            if (is_array($out->style['overflowX'] ?? null)) {
                $out->style['overflowX'] = array_map(static fn (string $value): string => $value === 'visible' ? 'clip' : $value, $out->style['overflowX']);
            }
            $out->style['overflow'] = 'clip';
            $out->decide(null, 'overflow', 'clip', 'layout.clips', $clipped);
            $this->warnClippedRow($node, $clipped, $byId);
        }
        if (count($present) < count($breakpoints)) {
            $out->style['visibility'] = Responsive::visibility($breakpoints, $present);
            $out->decisions[] = ['breakpoint' => null, 'group' => 'visibility', 'value' => $out->style['visibility'], 'rule' => 'versions.missing', 'figma' => $present, 'measure' => null, 'delta' => null];
        }
        // Apply wrapped C6 odd-last full-span state after responsive merge so it sits under oddLast / <bp>:oddLast.
        $oddLastBps = array_values(array_filter($present, static fn (string $bp): bool => $parent !== null && is_array($node['list'] ?? null) && self::wrappedOddFullCols($parent, $bp, $byId) === 2));
        foreach ($oddLastBps as $bp) {
            $stateKey = StateLook::at($bp, 'oddLast');
            $current = $out->style['colSpan'] ?? null;
            $map = is_array($current) ? $current : ($current === null ? [] : ['base' => $current]);
            $map[$stateKey] = 'full';
            $out->style['colSpan'] = $map;
            $out->decide($stateKey, 'colSpan', 'full', 'layout.wrap_odd_full', 'odd trailing full-width item');
        }
        if ($node['parent'] === null && $this->scroll !== null) {
            $this->states->scrolling($out, (bool) ($this->scroll['hide'] ?? false));
        }
        if ($node['parent'] === null && $this->overlay) {
            // A global laid over the first section (C21) leaves the flow at the top of the page, across its width and
            // above it; fixed where it scrolls (C19), so it stays at the top as a sticky header does.
            foreach (['position' => $this->scroll === null ? 'absolute' : 'fixed', 'top' => '0', 'insetX' => '0', 'zIndex' => '50'] as $group => $value) {
                $out->style[$group] = $value;
                $out->decide(null, $group, $value, 'overlay.position');
            }
        }
        // Each version's Scrolled look at its own breakpoint, so it holds there over the values at rest.
        foreach (Versions::BREAKPOINT_ORDER as $bp) {
            if (is_array($node['scrolled'][$bp] ?? null)) {
                $this->look(['scrolledAt' => $node['scrolled'][$bp]] + $node, $values, $out, StateLook::scrolled($bp));
                if (isset($node['scrolled'][$bp]['padding'])) {
                    $this->states->shed($node['id'], $out, $bp, $node['scrolled'][$bp]['padding']);
                }
            }
        }
        if (is_array($node['hover'] ?? null)) {
            $this->look($node, $values, $out, StateLook::componentHover($node, $this->hoverTransition));
        }
        if (is_array($node['active'] ?? null)) {
            $this->look($node, $values, $out, StateLook::activeTab($node, $this->tabsTransition));
        }
        if (is_array($node['current'] ?? null)) {
            $this->look($node, $values, $out, StateLook::current((string) $node['current']['breakpoint']));
        }
        if ($node['hoverOnly'] ?? false) {
            $this->states->hoverOnly($node, $out, $this->hoverTransition);
        }
        $item = $this->itemOf($node);
        if (is_array($node['itemHover'] ?? null) && $item !== null) {
            $this->look($node, $values, $out, StateLook::itemHover($node, $item));
        }
        if (is_array($node['itemHoverOnly'] ?? null) && $item !== null) {
            $this->states->itemHoverOnly($node, $out, StateLook::at($node['itemHoverOnly']['breakpoint'], Registry::ITEM_HOVER), $item['item']['transition'] ?? null);
        }
        $fade = $this->fadeOf($node);
        if ($fade !== null) {
            // The prototype dissolves into what the panel shows, so the panel fades by its opacity: a tab's starts
            // transparent as it appears, a menu's by its own Appearing and Closed looks (menuPanel()); it opens and
            // closes as a state change does (Closed's role).
            $this->states->transition($out, $fade, 'closed');
            if (isset($node['tab']['panel'])) {
                $opacity = $out->style['opacity'] ?? null;
                $out->style['opacity'] = [...(is_array($opacity) ? $opacity : ($opacity === null ? [] : ['base' => $opacity])), 'starting' => '0'];
                $out->decide(null, 'opacity', '0', 'tabs.fade', 'dissolve in');
            }
        }
        if (($node['menu']['panel'] ?? false) === true) {
            $this->menuPanel($out);
        }

        $ref = null;
        if ($node['role'] === 'button' && is_array($node['instance'] ?? null)) {
            $entry = $this->mapping->component($node['instance']);
            $ref = $entry['preset'] ?? null;
            if ($ref !== null) {
                $out->decide(null, 'ref', $ref, 'map.component', Mapping::componentKey($node['instance']), $entry['name'] ?? null);
            } else {
                // A file declares its buttons' looks as style presets (J8 S8): one left unmapped would render as
                // the library's default button, whatever Figma draws.
                $key = Mapping::componentKey($node['instance']);
                $set = $node['instance']['set'] ?? null;
                // A set its description declares but map.json maps nothing of is a set not imported yet.
                $fix = match (true) {
                    !is_string($set) || $set === '' => "Import “{$key}” as a style preset (php craft fields-library/figma/styles), or map it to one in map.json.",
                    !$this->mapping->mapsSet($node['instance']) => "Import the set “{$set}” as style presets (php craft fields-library/figma/styles): map.json maps none of its variants yet.",
                    default => "Import the set “{$set}” as style presets (php craft fields-library/figma/styles), so map.json maps its variant “{$node['instance']['component']}”, or map that variant to a style preset.",
                };
                $this->issues->add('contract.button', Issues::ERROR, $node['id'], '“' . $key . '” is a button or link component map.json does not map (C5 · F2): import its set as style presets (php craft fields-library/figma/styles), or map it to one.', ['component' => $key] + Declarations::cite('C5', 'F2', $fix));
            }
        }

        return ['profile' => $profile, 'style' => $out->style, 'ref' => $ref, 'controls' => $this->controls($profile, $out->style), 'decisions' => $out->decisions] + ($out->stateRefs === [] ? [] : ['stateRefs' => $out->stateRefs]);
    }

    // Pre:  $node is a structure node shown at $present, narrowest first; $out its translation
    // Post: when a version of it sets the Ground collection's mode itself (C22, Declarations::ground()), $out takes
    //       ground = that tone (ground.mode), which holds at every width: where the versions differ, or one sets none,
    //       the widest that sets one stands, with the warning translate.ground.versions
    private function ground(array $node, array $present, NodeStyle $out): void
    {
        $tones = [];
        foreach ($present as $bp) {
            $tones[$bp] = $this->declarations->ground($node['modes'][$bp] ?? null);
        }
        $set = array_filter($tones);
        if ($set === []) {
            return;
        }
        [$tone, $mode] = end($set);
        $out->style['ground'] = $tone;
        $out->decide(null, 'ground', $tone, 'ground.mode', $mode);
        if (count(array_unique(array_map(static fn (?array $t): string => $t[0] ?? '', $tones))) > 1) {
            $at = implode(', ', array_map(static fn (string $bp, ?array $t): string => "{$bp} " . ($t[0] ?? 'none'), array_keys($tones), $tones));
            $this->issues->add('translate.ground.versions', Issues::WARNING, $node['id'], "“{$node['label']}” sets its Ground mode otherwise per version ({$at}): a tone holds at every width, so it takes {$tone}, its widest version's.", ['tones' => array_map(static fn (?array $t): ?string => $t[0] ?? null, $tones), 'ground' => $tone]);
        }
    }

    // Pre:  $node has the look $look (Interpret's 'hover', 'active' or 'itemHover'); $values are its values by
    //       breakpoint, merged into $out
    // Post: the look is decided into $out (States): the values its variant's text and paint change at the look's
    //       breakpoint, decided by Translate's own rules on a probe that stands for the node there, its opacity 0
    //       when the variant lacks the node (hover.gone), and the style preset of a button it swaps
    private function look(array $node, array $values, NodeStyle $out, StateLook $look): void
    {
        $hover = $node[$look->key];
        $bp = $hover['breakpoint'];
        $changed = [];
        $set = function (string $group, string $value, string $rule, mixed $figma = null, mixed $measure = null, ?float $delta = null) use (&$changed): void {
            $changed[$group] = ['value' => $value, 'rule' => $rule, 'figma' => $figma, 'measure' => $measure, 'delta' => $delta];
        };
        if ($hover['gone'] ?? false) {
            $set('opacity', '0', 'hover.gone');
        }
        // The probe stands for the node at $bp under the pointer: modes, position and the root's width are $bp's.
        $probe = ['size' => ['hover' => $node['size'][$bp]], 'hoverOf' => $bp] + (isset($node['position'][$bp]) ? ['position' => ['hover' => $node['position'][$bp]]] : []) + $node;
        if (isset($hover['instance'])) {
            $this->states->button($node['id'], $hover['instance'], $look, $out);
        }
        if (isset($hover['text'])) {
            $probe['text'] = ['hover' => $hover['text']];
            $this->text($probe, 'hover', $set);
        }
        // A text's opacity holds its fill's alpha (Paint::decide()), so a text whose colour alone changes is decided too.
        if (isset($hover['paint']) || ($node['role'] === 'text' && isset($hover['text']))) {
            $probe['paint'] = ['hover' => $hover['paint'] ?? $node['paint'][$bp]];
            if ($node['role'] === 'text') {
                $probe['text'] = ['hover' => $hover['text'] ?? $node['text'][$bp]];
            }
            $probe['strokeMode'] = Paint::strokeMode($node);
            // An icon's paint is its drawing's, its colour as at rest; any other node's is its box's.
            if ($node['role'] === 'icon') {
                $this->paint->iconColor($probe, 'hover', $set);
            } else {
                $this->paint->decide($probe, 'hover', $set);
            }
        }
        $this->states->apply($node['id'], $look, $changed, $values[$bp] ?? [], $hover['gone'] ?? false, $out);
    }

    // Pre:  $node exists at $bp
    // Post: its place among its siblings where its parent orders them otherwise at $bp (Interpret's order) is
    //       decided as order (version.order), a place past ORDER_MAX the warning translate.order.many; its turn
    //       (Interpret's rotation, clockwise) as rotate (transform.rotation) when the registry has the angle and the
    //       turn keeps its box, a quarter turn of a square: CSS turns about the centre inside the box Figma lays out
    //       (a half turn is a mirror on both axes, Normalize::transform()). Any other turn is the warning
    //       translate.rotate.unsupported
    private function place(array $node, string $bp, \Closure $set): void
    {
        $place = $node['order'][$bp] ?? null;
        if (is_int($place) && $place <= self::ORDER_MAX) {
            $set('order', (string) $place, 'version.order', $place);
        } elseif (is_int($place)) {
            $this->issues->add('translate.order.many', Issues::WARNING, $node['id'], sprintf('“%s” is the %dth of its siblings in this version, which orders them otherwise than the widest one: the registry orders up to %d, so it keeps its place.', $node['label'], $place, self::ORDER_MAX), ['place' => $place, 'breakpoint' => $bp]);
        }
        $deg = $node['rotation'][$bp] ?? null;
        if (!is_float($deg) && !is_int($deg)) {
            return;
        }
        $box = $node['size'][$bp]['box'];
        $square = abs(abs(fmod((float) $deg, 180.0)) - 90.0) < 0.01 && abs($box['w'] - $box['h']) <= Box::SLACK;
        $value = $square ? $this->lengths->stepOrExact('rotate', Numbers::format((float) $deg), (float) $deg) : null;
        if ($value !== null) {
            $set('rotate', $value, 'transform.rotation', (float) $deg);

            return;
        }
        $this->issues->add('translate.rotate.unsupported', Issues::WARNING, $node['id'], sprintf('“%s” is turned %s° in Figma, which is not imported: %s, so it renders upright in its box.', $node['label'], Numbers::format((float) $deg), $square ? "the registry has no {$deg}° turn" : 'CSS lays a turned element out unturned, and only a quarter turn of a square keeps its box'), ['rotation' => (float) $deg, 'breakpoint' => $bp]);
    }

    // Pre:  $out is a menu panel's style (C16)
    // Post: $out holds what the panel's opening and closing look like (resources/runtime/HOOKS.md §1.3, the runtime marks
    //       it data-fl-open while open): closed, it takes no room; it drops over the page, above the sections that
    //       follow (stack order 50, as the library nav's menu); a prototype that dissolves it in starts it transparent
    //       as it appears, and one that dissolves it out fades it to transparent while closed, kept on screen until that
    //       fade has run
    private function menuPanel(NodeStyle $out): void
    {
        $display = $out->style['containerDisplay'] ?? 'block';
        $out->style['containerDisplay'] = [...(is_array($display) ? $display : ['base' => $display]), 'closed' => 'none'];
        $out->decide(null, 'containerDisplay', 'none', 'menu.closed', 'closed');
        $out->style['zIndex'] = '50';
        $out->decide(null, 'zIndex', '50', 'menu.layer', 'over the page');
        $opacity = $out->style['opacity'] ?? null;
        $opacity = is_array($opacity) ? $opacity : ($opacity === null ? [] : ['base' => $opacity]);
        if (($this->menu['transition']['fade'] ?? false) === true) {
            $opacity['starting'] = '0';
            $out->decide(null, 'opacity', '0', 'menu.fade', 'dissolve in');
        }
        if (($this->menu['closing']['fade'] ?? false) === true) {
            $opacity['closed'] = '0';
            $out->style['transitionBehavior'] = 'discrete';
            $out->decide(null, 'opacity', '0', 'menu.fade', 'dissolve out');
        }
        if ($opacity !== []) {
            $out->style['opacity'] = array_keys($opacity) === ['base'] ? $opacity['base'] : $opacity;
        }
    }

    // Pre:  $node is a structure node
    // Post: returns the prototype animation its panel fades by: a tab's panel the change of tab (J6 T7), a menu's
    //       panel its opening, or its closing when only that fades (C16); null for another node or no fade
    private function fadeOf(array $node): ?array
    {
        $fading = array_filter(match (true) {
            isset($node['tab']['panel']) => [$this->tabsTransition],
            ($node['menu']['panel'] ?? false) === true => [$this->menu['transition'] ?? null, $this->menu['closing'] ?? null],
            default => [],
        }, static fn (?array $animation): bool => $animation['fade'] ?? false);

        return $fading === [] ? null : reset($fading);
    }

    // Pre:  $node is a structure node
    // Post: returns the item it is in (P10): the closest of it and its ancestors with 'item', or null
    private function itemOf(array $node): ?array
    {
        for ($at = $node; $at !== null; $at = $at['parent'] === null ? null : ($this->byId[$at['parent']] ?? null)) {
            if (isset($at['item'])) {
                return $at;
            }
        }

        return null;
    }

    // Pre:  $node has a layout at $bp; $present are the breakpoints it exists in
    // Post: the auto layout groups at $bp, but padding, are decided through $set
    private function layout(array $node, string $bp, array $present, array $byId, \Closure $set): void
    {
        $layout = $node['layout'][$bp];
        if ($layout['mode'] === 'grid') {
            $this->grid($node, $layout, $set);

            return;
        }
        if ($layout['mode'] === 'flex' && self::wrappedOddFullCols($node, $bp, $byId) === 2) {
            $set('containerDisplay', 'grid', 'layout.wrap_grid', 'wrap+odd-full');
            $set('gridCols', '2', 'layout.wrap_grid', 2);
            $variables = $layout['variables'] ?? [];
            $this->spacing('gapX', $layout['gap'], [$variables['gap'] ?? null], $node['id'], 'layout.gap', $set);
            $this->spacing('gapY', (float) $layout['crossGap'], [$variables['crossGap'] ?? null], $node['id'], 'layout.cross_gap', $set);
            $this->scroll($node, $layout, $set);

            return;
        }
        if ($layout['mode'] !== 'flex') {
            $this->scroll($node, $layout, $set);

            return;
        }
        $set('containerDisplay', 'flex', 'layout.flex', 'auto layout');
        $set('flexDirection', $layout['direction'], 'layout.direction', $layout['direction']);
        $this->scroll($node, $layout, $set);
        $layouts = array_filter(array_map(static fn (string $p): ?array => $node['layout'][$p] ?? null, $present), static fn (?array $l): bool => ($l['mode'] ?? null) === 'flex');
        // A grid in another version gaps by axis, so the gaps of every version are the same groups.
        $grids = array_filter($present, static fn (string $p): bool => ($node['layout'][$p]['mode'] ?? null) === 'grid') !== [];
        $axes = $layout['wrap'] || $grids || count(array_unique(array_map(static fn (array $l): string => $l['direction'] . ($l['wrap'] ? '+wrap' : ''), $layouts))) > 1;
        if ($layout['wrap']) {
            $set('flexWrap', 'wrap', 'layout.wrap', 'wrap');
        }
        $variables = $layout['variables'] ?? [];
        if ($layout['gap'] < 0) {
            $this->negativeGap($node, $layout, $set);
        } elseif ($axes) {
            $this->spacing($layout['direction'] === 'row' ? 'gapX' : 'gapY', $layout['gap'], [$variables['gap'] ?? null], $node['id'], 'layout.gap', $set);
        } else {
            $this->spacing('gap', $layout['gap'], [$variables['gap'] ?? null], $node['id'], 'layout.gap', $set);
        }
        if ($axes && $layout['wrap'] && (float) $layout['crossGap'] < 0) {
            $this->issues->add('translate.gap.negative', Issues::WARNING, $node['id'], sprintf('A gap of %s px between the wrapped lines overlaps them: the registry draws only the −1 px of shared borders along a line, so it is left out.', Numbers::format((float) $layout['crossGap'])), ['figma' => $layout['crossGap']]);
        } elseif ($axes && $layout['wrap']) {
            $this->spacing($layout['direction'] === 'row' ? 'gapY' : 'gapX', (float) $layout['crossGap'], [$variables['crossGap'] ?? null], $node['id'], 'layout.cross_gap', $set);
        }
        if (isset(self::JUSTIFY[$layout['justify']])) {
            $set('justifyContent', self::JUSTIFY[$layout['justify']], 'layout.justify', $layout['justify']);
        }
        if (($layout['alignContent'] ?? null) === 'between') {
            // Figma's wrapped lines spread across the frame's height (align-content: space-between).
            $this->issues->add('translate.layout.align_content', Issues::WARNING, $node['id'], "“{$node['label']}” spreads its wrapped lines across its height in Figma (counterAxisAlignContent SPACE_BETWEEN): the registry has no align-content, so the lines stack at the start, the cross gap apart.", ['property' => 'counterAxisAlignContent', 'value' => 'SPACE_BETWEEN']);
        }
        if ($layout['align'] === 'baseline') {
            $this->issues->add('translate.layout.baseline', Issues::WARNING, $node['id'], 'Baseline alignment has no registry value: the children are aligned at the start.');
            $set('alignItems', 'left', 'layout.align', 'baseline');
        } elseif (!self::stretches($node, $bp, $byId) && isset(self::ALIGN[$layout['align']])) {
            $set('alignItems', self::ALIGN[$layout['align']], 'layout.align', $layout['align']);
        }
    }

    // Pre:  $node has a layout at $present[0]; $set takes (bp, group, value, rule, figma, measure, delta)
    // Post: the padding of every breakpoint is decided in one shape for all of them: paddingAll when every
    //       breakpoint's sides are equal, paddingY/paddingX when every one's top equals its bottom and its
    //       left its right, else the four sides, a side being its length and the variable it is bound to (so a
    //       group covers sides of one variable, whose Brand token it can be); each by the spacing variables of the
    //       sides it covers (spacing()). A side's padding is less the border CSS draws inside the box there (strokeInset()),
    //       so the content sits where Figma puts it and the box keeps Figma's size
    private function padding(array $node, array $present, \Closure $set): void
    {
        $sides = [];
        $insets = [];
        foreach ($present as $bp) {
            if (in_array($node['layout'][$bp]['mode'] ?? 'none', ['flex', 'grid'], true)) {
                $insets[$bp] = self::strokeInset($node, $bp);
                $sides[$bp] = array_map(static fn (float $p, float $inset): float => max(0.0, $p - $inset), $node['layout'][$bp]['padding'], $insets[$bp]);
                foreach ($node['layout'][$bp]['padding'] as $i => $p) {
                    if ($insets[$bp][$i] > $p) {
                        $this->issues->add('translate.stroke.overlap', Issues::INFO, $node['id'], sprintf('Its %s px stroke overlaps the content in Figma, which CSS puts inside the border: the content sits %s px further in.', Numbers::format($insets[$bp][$i]), Numbers::format($insets[$bp][$i] - $p)), ['breakpoint' => $bp]);
                        break;
                    }
                }
            }
        }
        if ($sides === [] || array_filter($sides, static fn (array $p): bool => max(0.0, ...$p) > 0) === []) {
            return;
        }
        // A side at 0 needs no variable, so only its length counts.
        $keys = [];
        foreach ($sides as $bp => $p) {
            $variables = $node['layout'][$bp]['variables']['padding'] ?? [null, null, null, null];
            $keys[$bp] = array_map(static fn (float $px, ?string $variable): string => $px === 0.0 ? '0' : Numbers::format($px) . '|' . ($variable ?? ''), $p, $variables);
        }
        $all = array_filter($keys, static fn (array $k): bool => !($k[0] === $k[1] && $k[1] === $k[2] && $k[2] === $k[3])) === [];
        $pairs = array_filter($keys, static fn (array $k): bool => !($k[0] === $k[2] && $k[1] === $k[3])) === [];
        foreach ($sides as $bp => [$t, $r, $b, $l]) {
            [$vt, $vr, $vb, $vl] = $node['layout'][$bp]['variables']['padding'] ?? [null, null, null, null];
            [$ft, $fr, $fb, $fl] = $node['layout'][$bp]['padding'];
            [$it, $ir, $ib, $il] = $insets[$bp];
            $groups = $all
                ? ['paddingAll' => [$t, [$vt, $vr, $vb, $vl], [$ft, $fr, $fb, $fl], $it]]
                : ($pairs ? ['paddingY' => [$t, [$vt, $vb], [$ft, $fb], $it], 'paddingX' => [$l, [$vl, $vr], [$fl, $fr], $il]] : ['paddingTop' => [$t, [$vt], [$ft], $it], 'paddingRight' => [$r, [$vr], [$fr], $ir], 'paddingBottom' => [$b, [$vb], [$fb], $ib], 'paddingLeft' => [$l, [$vl], [$fl], $il]]);
            foreach ($groups as $group => [$px, $variables, $raw, $inset]) {
                $this->spacing($group, $px, $variables, $node['id'], 'layout.padding', static function (string $group, string $value, string $rule, mixed $figma, mixed $measure, ?float $delta) use ($set, $bp): void {
                    $set($bp, $group, $value, $rule, (float) $figma, (float) $measure, (float) $delta);
                }, $inset, $raw);
            }
        }
    }

    // Pre:  $px ≥ 0 is what the spacing $group measures on node $id, Figma's value less $inset (the border CSS
    //       draws inside the box there); $variables are the ids of the variables the sides it covers are bound to
    //       (null where one is not), and $figma those sides' values in Figma (a gap's is $px)
    // Post: nothing where Figma's values are 0, which need no variable. A 1 px gap, a hairline, is the registry's
    //       1 px under $rule (the only value decided under it): it needs no variable. Otherwise, when every side Figma does not leave at 0 is bound
    //       to one of the foundations' spacing variables: one variable with no $inset is its Brand token, so the
    //       import follows the Brand (figma.spacing_token, BRAND-TOKENS.md phase 6), or the error contract.token
    //       (C4 · F1) when the registry has no such token; else the variable's length less $inset is decided
    //       (figma.spacing): the Tailwind step that measures it exactly, else the exact length, a length less a
    //       border the info translate.spacing.inset. When a side is not bound, the error contract.token (C4), and no
    //       value
    private function spacing(string $group, float $px, array $variables, string $id, string $rule, \Closure $set, float $inset = 0.0, ?array $figma = null): void
    {
        $figma ??= [$px];
        $bound = array_values(array_filter(array_map(static fn (?string $variable, float $at): ?string => $at === 0.0 ? null : ($variable ?? ''), $variables, $figma), 'is_string'));
        if ($bound === []) {
            return;
        }
        // A 1 px gap is a hairline, the shared borders of a grid over its border colour (DESIGN-CONTRACT §3),
        // not spacing: it needs no variable.
        if ($figma === [1.0] && in_array($group, ['gap', 'gapX', 'gapY'], true)) {
            $this->length($group, $px, $id, $rule, $set);

            return;
        }
        $declared = array_map(fn (string $variable): ?array => $this->declarations->spacing($variable), $bound);
        if (!in_array(null, $declared, true)) {
            $length = max(0.0, (float) $declared[0]['px'] - $inset);
            if ($length === 0.0) {
                return;
            }
            if ($inset === 0.0 && count(array_unique($bound)) === 1) {
                $slug = (string) $declared[0]['slug'];
                if ($this->vocabulary->lengthToken($group, $slug, 'spacing')) {
                    $set($group, $slug, 'figma.spacing_token', $px, $length, round(abs($length - $px), 2));

                    return;
                }
                $this->issues->add('contract.token', Issues::ERROR, $id, sprintf('C4 · F1: the %s is bound to the spacing variable «%s», which the Brand has no token of.', $group, $declared[0]['name']), ['group' => $group, 'figma' => $px, 'variables' => $variables] + Declarations::cite('C4', 'F1', sprintf('Take the spacing «%s» into the Brand (the Brand page\'s Figma tab, or figma/foundations), then build the site\'s CSS.', $declared[0]['name'])));

                return;
            }
            if ($inset > 0.0) {
                $this->issues->add('translate.spacing.inset', Issues::INFO, $id, sprintf('Its %s is the spacing variable «%s» less the %s px border CSS draws inside the box: a length, which follows no Brand token.', $group, $declared[0]['name'], Numbers::format($inset)), ['group' => $group, 'variable' => $declared[0]['name'], 'inset' => $inset]);
            }
            $value = $this->lengths->spacingValue($group, $length);
            if ($value !== null) {
                $set($group, $value, 'figma.spacing', $px, $length, round(abs($length - $px), 2));

                return;
            }
        }
        $at = (float) current(array_filter($figma, static fn (float $f): bool => $f !== 0.0));
        $this->issues->add('contract.token', Issues::ERROR, $id, in_array('', $bound, true)
            ? sprintf('C4 · S2: the %s of %s px is bound to no spacing variable of the Brand\'s Figma foundations: bind one in Figma (0 needs none).', $group, Numbers::format($at))
            : sprintf('C4 · S2: the %s of %s px is bound to a variable that is not one of the foundations\' spacing variables.', $group, Numbers::format($at)), ['group' => $group, 'figma' => $at, 'variables' => $variables] + Declarations::cite('C4', 'S2', in_array('', $bound, true)
                ? sprintf('Bind its %s (%s px) to a spacing variable of the Brand\'s Figma foundations (0 needs none).', $group, Numbers::format($at))
                : sprintf('Bind its %s (%s px) to one of the foundations\' spacing variables.', $group, Numbers::format($at))));
    }

    // Pre:  $node exists at $bp
    // Post: returns, per side [t, r, b, l], the px of the border CSS draws inside the node's box where Figma
    //       lays nothing out: the widths of a stroke Translate draws as a border (the first solid one, not a text's
    //       or a button's, whose style preset draws it, nor an outline or inset shadows, which take no room, Paint::
    //       strokeMode()) when Figma keeps
    //       strokes out of the layout, its default; zeros otherwise. Figma's inside stroke overlaps the padding, a CSS border comes before it
    //       (box-sizing border-box), so the padding gives the border's width back
    private static function strokeInset(array $node, string $bp): array
    {
        $paint = $node['paint'][$bp] ?? null;
        if ($paint === null || in_array($node['role'], ['text', 'button'], true) || ($paint['strokesInLayout'] ?? false) || Paint::strokeMode($node) !== 'border') {
            return [0.0, 0.0, 0.0, 0.0];
        }
        foreach ($paint['strokes'] as $stroke) {
            if ($stroke['type'] === 'solid') {
                return array_map('floatval', $paint['strokeWidths']);
            }
        }

        return [0.0, 0.0, 0.0, 0.0];
    }

    // Pre:  $layout is $node's grid layout at a breakpoint
    // Post: the grid groups are decided through $set: containerDisplay grid, gridCols (the column count, or a
    //       warning for a count the registry lacks), the column and row gaps as gapX and gapY (spacing(), by
    //       variable), and the scroll. Figma's tracks
    //       must be equal columns (repeat(n, minmax(0, 1fr)), which grid-cols-n is) and rows that hug (CSS's
    //       auto rows); other tracks are reported
    private function grid(array $node, array $layout, \Closure $set): void
    {
        $set('containerDisplay', 'grid', 'layout.grid');
        $count = (string) $layout['columns'];
        if (in_array($count, array_column($this->vocabulary->registry()->group('gridCols')['values'] ?? [], 'value'), true)) {
            $set('gridCols', $count, 'layout.grid_cols', $layout['columns']);
        } else {
            $this->issues->add('translate.grid.columns', Issues::WARNING, $node['id'], "The grid has {$count} columns: the registry has no such count, so the grid keeps one column.", ['figma' => $layout['columns']]);
        }
        $variables = $layout['variables'] ?? [];
        $this->spacing('gapX', $layout['gap'], [$variables['gap'] ?? null], $node['id'], 'layout.gap', $set);
        $this->spacing('gapY', $layout['crossGap'], [$variables['crossGap'] ?? null], $node['id'], 'layout.cross_gap', $set);
        $this->scroll($node, $layout, $set);
        $flat = static fn (?string $tracks): string => (string) preg_replace('/\s+/', '', (string) $tracks);
        $columns = $layout['tracks']['columns'] ?? null;
        if ($columns !== null && $flat($columns) !== "repeat({$layout['columns']},minmax(0,1fr))") {
            $this->issues->add('translate.grid.tracks', Issues::WARNING, $node['id'], "The grid's columns are “{$columns}”: the registry draws equal columns only, so they are equal here.", ['figma' => $columns]);
        }
        $rows = $layout['tracks']['rows'] ?? null;
        if ($rows !== null && preg_match('/^repeat\(\d+,fit-content\(100%\)\)$/D', $flat($rows)) !== 1) {
            $this->issues->add('translate.grid.tracks', Issues::WARNING, $node['id'], "The grid's rows are “{$rows}”: the rows hug their content here.", ['figma' => $rows]);
        }
    }

    // Pre:  $node is a child of $parent's grid at $bp
    // Post: a child that sits outside the auto placement (a span, or a cell other than the next one in order) is
    //       reported, since the registry places grid children in order only (a list fills one cell per item); a
    //       fixed width is the exact width (a grid stretches its children across their cells), an image that
    //       fills its cell's width full (its width attribute is a definite width) and a hugging one fit, a hugging height aligns to the start, and a fixed height is the container's or the text's
    //       minimum height or the shape's height, unless an aspect ratio gives it. Where a child that does not
    //       fill its cell sits in it (Normalize's gridAlign): across the row, its alignSelf (start, center, end;
    //       auto is a hugging height's start); along it, the centre as centerX (auto side margins share a cell's
    //       free space evenly) and the end, which no group draws, as the warning translate.grid.align
    private function gridSizing(array $node, array $parent, string $bp, \Closure $set): void
    {
        $size = $node['size'][$bp];
        $cell = $size['grid'] ?? null;
        if ($cell !== null) {
            $flow = array_values(array_filter($parent['children'], fn (string $id): bool => isset($this->byId[$id]['size'][$bp]) && !isset($this->byId[$id]['position'][$bp])));
            // A list fills one cell per item.
            $index = 0;
            foreach ($flow as $id) {
                if ($id === $node['id']) {
                    break;
                }
                $index += max(1, count($this->byId[$id]['list']['items'] ?? []));
            }
            $columns = max(1, (int) $parent['layout'][$bp]['columns']);
            if ($cell['rowSpan'] !== 1 || $cell['columnSpan'] !== 1 || $cell['row'] !== intdiv($index, $columns) || $cell['column'] !== $index % $columns) {
                $this->issues->add('translate.grid.placement', Issues::WARNING, $node['id'], sprintf('The grid places “%s” at row %d, column %d (spans %d × %d): the registry places grid children in order, one cell each.', $node['label'], $cell['row'] + 1, $cell['column'] + 1, $cell['rowSpan'], $cell['columnSpan']), ['figma' => $cell, 'breakpoint' => $bp]);
            }
        }
        if ($size['h']['sizing'] === 'fixed' && ($value = $this->lengths->exactValue('imageWidth', $size['h']['px'])) !== null) {
            $set('imageWidth', $value, 'sizing.grid_fixed', $size['h']['px'], $size['h']['px'], 0.0);
        }
        // A grid stretches its children across their cells, but an image, whose width attribute is a definite
        // width; a child that hugs keeps its content's size.
        if ($size['h']['sizing'] === 'fill' && $node['role'] === 'image') {
            $set('imageWidth', 'full', 'sizing.fill_image', 'fill', 1.0, 0.0);
        }
        $align = $size['gridAlign'] ?? ['h' => 'auto', 'v' => 'auto'];
        if ($size['h']['sizing'] === 'hug') {
            $set('imageWidth', 'fit', 'sizing.grid_hug', 'hug');
        }
        if ($size['h']['sizing'] !== 'fill' && $align['h'] === 'center') {
            $set('centerX', 'auto', 'sizing.grid_align', 'center');
        } elseif ($size['h']['sizing'] !== 'fill' && $align['h'] === 'end') {
            $this->issues->add('translate.grid.align', Issues::WARNING, $node['id'], "“{$node['label']}” sits at the end of its grid cell in Figma (gridChildHorizontalAlign MAX): the registry has no horizontal alignment of a grid child, so it sits at the start.", ['property' => 'gridChildHorizontalAlign', 'value' => 'MAX', 'breakpoint' => $bp]);
        }
        $across = $size['v']['sizing'] === 'fill' ? 'auto' : $align['v'];
        if (isset(self::GRID_SELF[$across])) {
            $set('alignSelf', self::GRID_SELF[$across], 'sizing.grid_align', $across);
        } elseif ($size['v']['sizing'] === 'hug') {
            $set('alignSelf', 'left', 'sizing.grid_hug', 'hug');
        }
        if ($size['v']['sizing'] === 'fixed' && !isset($size['aspect'])) {
            if (in_array($node['role'], ['container', 'text'], true)) {
                $this->minHeight($node, $size['v']['px'], $set);
            } elseif (in_array($node['role'], ['shape', 'image', 'icon'], true)) {
                $this->length('imageHeight', $size['v']['px'], $node['id'], 'sizing.fixed_height', $set);
            }
        }
    }

    // Pre:  $layout is $node's layout at a breakpoint
    // Post: a layout that scrolls sideways (Figma's horizontal scrolling) is overflowX auto (layout.scroll);
    //       vertical scrolling is reported and left out, since the registry has no vertical overflow per
    //       breakpoint
    private function scroll(array $node, array $layout, \Closure $set): void
    {
        $scroll = $layout['scroll'] ?? null;
        if ($scroll === 'x' || $scroll === 'both') {
            $set('overflowX', 'auto', 'layout.scroll', $scroll);
        }
        if ($scroll === 'y' || $scroll === 'both') {
            $this->issues->add('translate.overflow.vertical', Issues::WARNING, $node['id'], 'The frame scrolls vertically: the registry has no vertical overflow per breakpoint, so it is left out.', ['figma' => $scroll]);
        }
    }

    // Pre:  $layout is $node's flex layout at a breakpoint, its gap below 0
    // Post: a gap of −1 px (DESIGN-CONTRACT §3, shared borders: full borders and a −1 gap) is a space of −1 px
    //       between the children along the layout's direction (spaceX in a row, spaceY in a column); any other
    //       negative gap is reported and left out, since CSS has no negative gap and the registry draws only that
    //       overlap
    private function negativeGap(array $node, array $layout, \Closure $set): void
    {
        if (abs($layout['gap'] + 1.0) <= Lengths::EXACT_PX) {
            $set($layout['direction'] === 'row' ? 'spaceX' : 'spaceY', '-px', 'layout.shared_borders', $layout['gap']);

            return;
        }
        $this->issues->add('translate.gap.negative', Issues::WARNING, $node['id'], sprintf('A gap of %s px overlaps the children: the registry draws only the −1 px of shared borders, so the gap is left out.', Numbers::format($layout['gap'])), ['figma' => $layout['gap']]);
    }

    // Pre:  $node is clipped at $clipped breakpoints (self::clips()); $byId holds all structure nodes
    // Post: emits translate.overflow.clipped_row when a non-scrolling, non-wrapping flex row overflows its
    //       inner width by more than Box::SLACK
    private function warnClippedRow(array $node, array $clipped, array $byId): void
    {
        foreach ($clipped as $bp) {
            $layout = $node['layout'][$bp] ?? null;
            if ($layout === null || ($layout['mode'] ?? null) !== 'flex' || ($layout['direction'] ?? null) !== 'row' || ($layout['wrap'] ?? false) === true || in_array($layout['scroll'] ?? null, ['x', 'both'], true)) {
                continue;
            }
            $padding = $layout['padding'] ?? [0, 0, 0, 0];
            $inner = (float) ($node['size'][$bp]['h']['px'] ?? 0) - (float) ($padding[1] ?? 0) - (float) ($padding[3] ?? 0);
            $gap = (float) ($layout['gap'] ?? 0);
            $widths = [];
            foreach ($node['children'] as $childId) {
                $child = $byId[$childId] ?? null;
                if ($child === null || !isset($child['size'][$bp]) || isset($child['position'][$bp]) || ($child['shown'] ?? true) === false) {
                    continue;
                }
                if (is_array($child['list'] ?? null)) {
                    foreach ($child['list']['items'] ?? [] as $item) {
                        $box = $item['boxes'][$childId][$bp] ?? null;
                        if (is_array($box) && isset($box['w'])) {
                            $widths[] = (float) $box['w'];
                        }
                    }
                } else {
                    $widths[] = (float) ($child['size'][$bp]['box']['w'] ?? $child['size'][$bp]['h']['px'] ?? 0);
                }
            }
            if ($widths === []) {
                continue;
            }
            $total = array_sum($widths) + max(0, count($widths) - 1) * $gap;
            if ($total > $inner + Box::SLACK) {
                $this->issues->add(
                    'translate.overflow.clipped_row',
                    Issues::WARNING,
                    $node['id'],
                    sprintf('“%s” is a flex row that does not wrap or scroll at %s, yet its children (%s px) exceed its inner width (%s px) and are clipped: enable horizontal scrolling, wrap the row, or let its children fill.', $node['label'], $bp, Numbers::format($total), Numbers::format($inner)),
                    ['breakpoint' => $bp, 'childrenPx' => round($total, 2), 'innerPx' => round($inner, 2)],
                );
                return;
            }
        }
    }

    // Pre:  $node exists at $bp
    // Post: returns whether its clipping shows at $bp: it clips its content (Figma's Clip content) and the box of
    //       a descendant (every item's, in a list) goes past its own by more than 1 px. Figma's clip cuts every
    //       descendant, not only the children, so a layer that keeps its fixed width or never shrinks (J8) is cut
    //       where Figma cuts it, instead of widening the page; a descendant that clips or scrolls sideways itself
    //       holds what is inside it. A rounded frame also cuts a descendant that paints (a fill or a stroke) into one
    //       of its corners, as a flush image under a card's radius (Box::pastCorner()). Figma clips most frames, so
    //       only a clip that cuts something becomes overflow hidden (overflow is not responsive: one cut is enough)
    private static function clips(array $node, string $bp, array $byId): bool
    {
        if (($node['layout'][$bp]['clips'] ?? false) !== true) {
            return false;
        }
        $box = $node['size'][$bp]['box'];
        $radius = $node['paint'][$bp]['radius'] ?? [];
        $past = static fn (?array $at, array $child): bool => $at !== null && (Box::outside($at, $box) || Box::pastCorner($at, $box, $radius, $child['paint'][$bp]['radius'] ?? [], self::paintedCorners($child, $bp)));
        // Each entry is a node to check and the list items it repeats in: an item's boxes, and its inner lists.
        $stack = array_map(static fn (string $id): array => [$id, []], array_reverse($node['children']));
        while ($stack !== []) {
            [$id, $items] = array_pop($stack);
            $child = $byId[$id];
            if (is_array($child['list'] ?? null)) {
                $items = $items === [] ? $child['list']['items'] : array_merge(...array_map(static fn (array $item): array => $item['lists'][$id] ?? [$item], $items));
            }
            // A layer its switch hides in the design draws nothing: its box is wherever Figma last laid it out.
            foreach ([($child['shown'] ?? true) === false ? null : ($child['size'][$bp]['box'] ?? null), ...array_map(static fn (array $item): ?array => $item['boxes'][$id][$bp] ?? null, $items)] as $at) {
                if ($past($at, $child)) {
                    return true;
                }
            }
            $holds = ($child['layout'][$bp]['clips'] ?? false) === true || in_array($child['layout'][$bp]['scroll'] ?? null, ['x', 'both'], true);
            if (isset($child['size'][$bp]) && !$holds) {
                foreach (array_reverse($child['children']) as $grandchild) {
                    $stack[] = [$grandchild, $items];
                }
            }
        }

        return false;
    }

    // Pre:  $node exists at $bp
    // Post: returns the indices [tl, tr, br, bl] of the corners its paint reaches: every corner with a fill, else
    //       each corner beside a stroked side (a bottom border paints neither top corner); none without paint
    private static function paintedCorners(array $node, string $bp): array
    {
        $paint = $node['paint'][$bp] ?? [];
        if (($paint['fills'] ?? []) !== []) {
            return [0, 1, 2, 3];
        }
        if (($paint['strokes'] ?? []) === []) {
            return [];
        }
        $sides = $paint['strokeWidths'] ?? [1, 1, 1, 1];

        // Corner i lies between side i (top, right, bottom, left) and the side before it.
        return array_values(array_filter([0, 1, 2, 3], static fn (int $i): bool => ($sides[$i] ?? 0) > 0 || ($sides[($i + 3) % 4] ?? 0) > 0));
    }

    // Pre:  $node is a structure node at $bp; $byId maps all structure nodes by id
    // Post: returns 2 when $node is a wrapping flex row at $bp whose sole flow child is a C6 list with an odd
    //       number of items (>= 3) where the first n - 1 items are half-width and the last item spans the full
    //       inner width; null otherwise
    private static function wrappedOddFullCols(array $node, string $bp, array $byId): ?int
    {
        $layout = $node['layout'][$bp] ?? null;
        if ($layout === null || ($layout['mode'] ?? null) !== 'flex' || ($layout['direction'] ?? null) !== 'row' || ($layout['wrap'] ?? false) !== true) {
            return null;
        }
        $flow = array_values(array_filter(
            $node['children'] ?? [],
            static fn (string $id): bool => isset($byId[$id]['size'][$bp]) && !isset($byId[$id]['position'][$bp]) && ($byId[$id]['shown'] ?? true) !== false,
        ));
        if (count($flow) !== 1) {
            return null;
        }
        $childId = $flow[0];
        $child = $byId[$childId];
        $items = $child['list']['items'] ?? null;
        if (!is_array($items) || count($items) < 3 || count($items) % 2 !== 1) {
            return null;
        }
        $padding = $layout['padding'] ?? [0, 0, 0, 0];
        $inner = (float) ($node['size'][$bp]['h']['px'] ?? 0) - (float) ($padding[1] ?? 0) - (float) ($padding[3] ?? 0);
        if ($inner <= 0) {
            return null;
        }
        $gap = (float) ($layout['gap'] ?? 0);
        $half = ($inner - $gap) / 2.0;
        $widths = [];
        foreach ($items as $item) {
            $box = $item['boxes'][$childId][$bp] ?? null;
            if (!is_array($box) || !isset($box['w'])) {
                return null;
            }
            $widths[] = (float) $box['w'];
        }
        $last = array_pop($widths);
        if ($last < $inner - 8.0) {
            return null;
        }
        foreach ($widths as $w) {
            if (abs($w - $half) > 8.0) {
                return null;
            }
        }

        return 2;
    }

    // Pre:  $node is a flex container at $bp
    // Post: returns whether it keeps CSS's default stretch instead of an alignItems value there: it is
    //       start-aligned and every child in its flow at $bp fills its cross axis, which stretch draws the same
    //       way (a positioned child is out of the flow)
    private static function stretches(array $node, string $bp, array $byId): bool
    {
        $layout = $node['layout'][$bp];
        $crossAxis = $layout['direction'] === 'row' ? 'v' : 'h';
        $children = array_values(array_filter(array_map(static fn (string $id): array => $byId[$id], $node['children']), static fn (array $c): bool => isset($c['size'][$bp]) && !isset($c['position'][$bp])));

        return $layout['align'] === 'start' && $children !== [] && array_filter($children, static fn (array $c): bool => $c['size'][$bp][$crossAxis]['sizing'] !== 'fill') === [];
    }

    // Pre:  $node is a child of $parent, both at $bp
    // Post: how the node sizes in its parent at $bp is decided through $set; an absolutely positioned node
    //       (Interpret's 'position') takes its exact width unless it stretches across, scales with or covers
    //       its parent (its insets then size it) or hugs its content along it (its content then sizes it, an open
    //       menu's panel), and so its height, but a text's, which its lines give unless
    //       Figma fixes its box: then it is its minimum height (J8). In a flex layout, a child that fills the
    //       main axis grows; one that hugs or keeps a fixed width along a row, or keeps a fixed height along a
    //       column, never shrinks, as in Figma (J8, #311),
    //       a fixed one taking its fraction of the row, or its exact width; a fixed width across a column is
    //       exact (J8), and an image that fills across one is full, which the column's stretch never makes it
    //       (its width attribute is a definite width), and one that fills the main axis grows from 0 along it, its
    //       file's size counting for nothing; a child that fills a row's height where the row does not stretch every child stretches itself; a container's or a text's fixed height is its minimum height (I5a, J8)
    private function sizing(array $node, array $parent, string $bp, array $byId, \Closure $set): void
    {
        $position = $node['position'][$bp] ?? null;
        $aspect = $node['size'][$bp]['aspect'] ?? null;
        if ($position !== null) {
            $box = $node['size'][$bp]['box'];
            foreach (['imageWidth' => ['h', $box['w']], 'imageHeight' => ['v', $box['h']]] as $group => [$axis, $px]) {
                if ($position['fill'] || in_array($position[$axis], ['stretch', 'scale'], true) || ($node['size'][$bp][$axis]['sizing'] ?? null) === 'hug' || ($group === 'imageHeight' && ($node['role'] === 'text' || $aspect !== null))) {
                    continue;
                }
                $value = $this->lengths->exactValue($group, $px);
                if ($value !== null) {
                    $set($group, $value, 'position.size', $px, $px, 0.0);
                }
            }
            // A fixed text box keeps its height where its insets do not pin both edges: as its minimum, so more
            // lines still grow it.
            if ($node['role'] === 'text' && self::fixedBox($node, $bp) && !$position['fill'] && !in_array($position['v'], ['stretch', 'scale'], true) && ($value = $this->lengths->exactValue('minHeight', $box['h'])) !== null) {
                $set('minHeight', $value, 'position.text_height', $box['h'], $box['h'], 0.0);
            }

            return;
        }
        $layout = $parent['layout'][$bp] ?? ['mode' => 'none'];
        if (($layout['mode'] ?? 'none') === 'flex' && is_array($node['list'] ?? null) && self::wrappedOddFullCols($parent, $bp, $byId) === 2) {
            $size = $node['size'][$bp];
            $aspect = $size['aspect'] ?? null;
            if (in_array($node['role'], ['shape', 'image', 'icon'], true) && $size['v']['sizing'] === 'fixed' && $aspect === null) {
                $this->length('imageHeight', $size['v']['px'], $node['id'], 'sizing.fixed_height', $set);
            }
            if (in_array($node['role'], ['container', 'text'], true) && $size['v']['sizing'] === 'fixed' && $aspect === null) {
                $this->minHeight($node, $size['v']['px'], $set);
            }

            return;
        }
        if (($layout['mode'] ?? 'none') === 'grid') {
            $this->gridSizing($node, $parent, $bp, $set);

            return;
        }
        if (($layout['mode'] ?? 'none') !== 'flex') {
            return;
        }
        $size = $node['size'][$bp];
        $mainAxis = $layout['direction'] === 'row' ? 'h' : 'v';
        $crossAxis = $mainAxis === 'h' ? 'v' : 'h';
        $scrolls = $mainAxis === 'h' && in_array($layout['scroll'] ?? null, ['x', 'both'], true);
        if (($size[$mainAxis]['sizing'] === 'fill' || $size['grow']) && $node['role'] === 'image' && ($zero = $this->lengths->exactValue($mainAxis === 'v' ? 'imageHeight' : 'imageWidth', 0.0)) !== null) {
            // Figma sizes a filling image from its parent alone. CSS would start it from its file's size (its basis,
            // which a column's indefinite height turns flex-1's 0 % into, and its minimum) and grow a parent of
            // fixed size past it (a logo contained in its 82 px tile): it grows from 0 along the axis instead.
            $set('flexGrow', 'grow', 'sizing.fill_image_main', 'fill');
            $set($mainAxis === 'v' ? 'imageHeight' : 'imageWidth', $zero, 'sizing.fill_image_main', 'fill', 0.0, 0.0);
        } elseif ($size[$mainAxis]['sizing'] === 'fill' || $size['grow']) {
            $set('flexGrow', 'fill', 'sizing.fill_main', 'fill');
        } elseif ($scrolls) {
            // A row that scrolls is wider than its box, so its children keep their own widths, as Figma draws them.
            $set('flexShrink', 'shrink-0', 'sizing.scroll', 'scroll');
            $value = $size['h']['sizing'] === 'fixed' ? $this->lengths->exactValue('imageWidth', $size['h']['px']) : null;
            if ($value !== null) {
                $set('imageWidth', $value, 'sizing.scroll', $size['h']['px'], $size['h']['px'], 0.0);
            }
        } elseif ($mainAxis === 'v' && $size['v']['sizing'] === 'fixed') {
            // Nor a fixed height along a column: CSS shrinks it where the column's height is set (an image
            // squeezed to its frame's inner height, Area's iPad screen); one that hugs has its content for minimum.
            $set('flexShrink', 'shrink-0', 'sizing.no_shrink', 'fixed');
        } elseif ($mainAxis === 'h') {
            // Figma never shrinks a child that hugs or keeps a fixed width; CSS shrinks it, wrapping its text,
            // as soon as the row runs out of space.
            $set('flexShrink', 'shrink-0', 'sizing.no_shrink', $size['h']['sizing']);
            $inner = $parent['size'][$bp]['h']['px'] - $layout['padding'][1] - $layout['padding'][3];
            if ($size['h']['sizing'] === 'fixed' && $inner > 0) {
                // A fraction of the row only when it is that width (a third of the row, to Figma's precision).
                $fraction = $this->lengths->fraction('imageWidth', $size['h']['px'], $inner);
                if ($fraction !== null && $fraction['exact']) {
                    $set('imageWidth', $fraction['value'], 'sizing.fixed.exact', $size['h']['px'], $size['h']['px'], 0.0);
                    $this->exactInfo('imageWidth', $fraction['value'], $fraction['nearest']['value'], $fraction['delta'], $node['id']);
                } elseif ($fraction !== null) {
                    $set('imageWidth', $fraction['value'], 'sizing.fixed_fraction', $size['h']['px'], round($fraction['measure'], 2), $fraction['delta']);
                    $this->tolerance('imageWidth', $node['id'], $size['h']['px'], $fraction['measure']);
                } else {
                    $this->length('imageWidth', $size['h']['px'], $node['id'], 'sizing.fixed', $set);
                }
            } elseif ($size['h']['sizing'] === 'fixed') {
                // A row with no inner width (its padding fills it) measures no fraction: the width is its own.
                $this->length('imageWidth', $size['h']['px'], $node['id'], 'sizing.fixed', $set);
            }
        }
        if ($crossAxis === 'h' && $size['h']['sizing'] === 'fill' && $node['role'] === 'image') {
            // An image's width attribute (the asset's own, which reserves its box) is a definite width, which a
            // column's stretch never widens.
            $set('imageWidth', 'full', 'sizing.fill_image', 'fill', 1.0, 0.0);
        } elseif ($crossAxis === 'h' && $size['h']['sizing'] === 'fill' && !self::stretches($parent, $bp, $byId)) {
            $set('imageWidth', 'full', 'sizing.fill_cross', 'fill', 1.0, 0.0);
        } elseif ($crossAxis === 'v' && $size['v']['sizing'] === 'fill' && !self::stretches($parent, $bp, $byId)) {
            // A row aligned otherwise for its other children: this one still fills its height (a media column
            // beside a text column that hugs).
            $set('alignSelf', 'stretch', 'sizing.fill_cross', 'fill');
        }
        // A fixed width across a column is the layer's own: CSS would stretch it, or fit it to its content.
        if ($crossAxis === 'h' && $size['h']['sizing'] === 'fixed' && ($value = $this->lengths->exactValue('imageWidth', $size['h']['px'])) !== null) {
            $set('imageWidth', $value, 'sizing.fixed_cross', $size['h']['px'], $size['h']['px'], 0.0);
        }
        if (in_array($node['role'], ['shape', 'image', 'icon'], true) && $size['v']['sizing'] === 'fixed' && $aspect === null) {
            $this->length('imageHeight', $size['v']['px'], $node['id'], 'sizing.fixed_height', $set);
        }
        if (in_array($node['role'], ['container', 'text'], true) && $size['v']['sizing'] === 'fixed' && !($mainAxis === 'v' && $size['grow']) && $aspect === null) {
            $this->minHeight($node, $size['v']['px'], $set);
        }
    }

    // Pre:  $node is a text at $bp
    // Post: returns whether Figma fixes its box at $bp (auto resize None or Truncate): its height is set, by
    //       the layer, its parent or its insets, not by its lines
    private static function fixedBox(array $node, string $bp): bool
    {
        return in_array($node['text'][$bp]['autoResize'], ['none', 'truncate'], true);
    }

    // Pre:  $node has a text at $bp
    // Post: how the text sits in its box at $bp is decided through $set (J8): an auto-width text (Figma's
    //       Width and height) never wraps, textWrap nowrap; a text whose box Figma fixes (fixedBox()) keeps a
    //       centre or bottom alignment, textAlignY, since CSS puts the lines at the top of a box taller than
    //       them
    private function textBox(array $node, string $bp, \Closure $set): void
    {
        $text = $node['text'][$bp];
        if ($text['autoResize'] === 'widthAndHeight') {
            $set('textWrap', 'nowrap', 'text.auto_width', 'widthAndHeight');
        }
        $alignV = $text['alignV'];
        if ($alignV !== 'top' && self::fixedBox($node, $bp)) {
            $set('textAlignY', $alignV, 'text.align_vertical', $alignV);
        }
    }

    // Pre:  $node exists at $bp
    // Post: its declared bounds at $bp are decided through $set (J4b): a locked aspect ratio as aspectRatio,
    //       the registry value that is that ratio, else the exact ratio (the height then follows the width, so
    //       sizing() sets no fixed height); Figma's minimum and maximum width and maximum height as their groups
    //       (length()), but a maximum width bound to the foundations' content width, which is the Brand's
    //       (maxWidth section, figma.content_width: a root it caps is centred too, as the page centres it, while a
    //       child is centred by its parent's alignment, as in Figma); its minimum height when the height is not
    //       fixed (a fixed one is already the minimum). A button's bounds are its style preset's, but a link's Fixed
    //       height, which is its minHeight (sizing.row)
    private function bounds(array $node, string $bp, \Closure $set): void
    {
        $size = $node['size'][$bp];
        $ratio = isset($size['aspect']) ? $this->lengths->ratio('aspectRatio', $size['aspect']) : null;
        if ($ratio !== null) {
            $set('aspectRatio', $ratio['value'], $ratio['exact'] ? 'sizing.aspect.exact' : 'sizing.aspect', $size['aspect'], $ratio['measure'], 0.0);
        }
        if ($node['role'] === 'button') {
            // A link's Fixed height, wherever it sits, is its minimum, so a label that wraps grows it; a phone menu's
            // row (C16) is the case it is for. Its style, an inline flex row on the set's cross alignment, keeps the
            // label placed.
            if (($node['instance']['cms'] ?? null) === CmsDeclaration::LINK && $size['v']['sizing'] === 'fixed' && $size['v']['px'] > 0) {
                $this->length('minHeight', $size['v']['px'], $node['id'], 'sizing.row', $set);
            }

            return;
        }
        foreach (['minWidth', 'maxWidth', 'maxHeight'] as $group) {
            if (($size[$group] ?? null) === null || $size[$group] <= 0) {
                continue;
            }
            $contentWidth = $this->declarations->contentWidth();
            if ($group === 'maxWidth' && $contentWidth !== null && ($size['maxWidthVariable'] ?? null) === $contentWidth['id']) {
                $set('maxWidth', 'section', 'figma.content_width', $size['maxWidth'], $contentWidth['px'], 0.0);
                if ($node['parent'] === null) {
                    $set('centerX', 'auto', 'figma.content_width', 'root');
                }
                continue;
            }
            $this->length($group, $size[$group], $node['id'], 'sizing.bound', $set);
        }
        if (($size['minHeight'] ?? null) !== null && $size['minHeight'] > 0 && $size['v']['sizing'] !== 'fixed') {
            $this->length('minHeight', $size['minHeight'], $node['id'], 'sizing.bound', $set);
        }
    }

    // Pre:  $node is a container whose height Figma fixes at $px
    // Post: its minHeight is that height, exactly when no registry value is close (sizing.fixed_height): a
    //       fixed height is the least the box takes, which content an editor adds can still grow
    private function minHeight(array $node, float $px, \Closure $set): void
    {
        $this->length('minHeight', $px, $node['id'], 'sizing.fixed_height', $set);
    }

    // Pre:  $node has a text at $bp
    // Post: the text groups at $bp are decided through $set: one of the foundations' text styles as textStyle and
    //       its size (styleSize()), or a size Figma scales with the parent (fluid()), and the line height and letter
    //       spacing the style varies per mode (styleRhythm()); a text without a known style
    //       is the error contract.text_style (C4), and keeps only its own case, since Figma detaches the style of
    //       a text whose case is set on it (a styled text's case is its style's utility); then its alignment, its
    //       underline (textDecoration always; a strikethrough the warning translate.text.decoration) and its
    //       colour, its top fill's, with the warning translate.text.fills when other fills lie under it. A run's text
    //       mark the foundations lack is the error contract.text_mark (C18), once per mark
    private function text(array $node, string $bp, \Closure $set): void
    {
        $text = $node['text'][$bp];
        $reported = array_column(array_filter($this->issues->all(), static fn (array $issue): bool => $issue['code'] === 'contract.text_mark' && $issue['node'] === $node['id']), 'data');
        foreach (array_unique(array_filter(array_column($text['runs'] ?? [], 'mark'))) as $mark) {
            if ($this->declarations->mark($mark) === null && !in_array($mark, array_column($reported, 'mark'), true)) {
                $this->issues->add('contract.text_mark', Issues::ERROR, $node['id'], sprintf('C18 · F1: part of “%s” uses the text mark “%s”, which the Brand\'s Figma foundations do not have: export the foundations again.', $node['label'], $mark), ['mark' => $mark] + Declarations::cite('C18', 'F1', "Export the foundations again (exportFoundations) and run php craft fields-library/figma/foundations, so the Brand has the text mark “{$mark}”."));
            }
        }
        $style = $this->declarations->textStyle($text['style'] ?? null);
        if ($style !== null) {
            $set('textStyle', $style['slug'], 'figma.text_style', $text['style']);
        } else {
            $this->issues->add('contract.text_style', Issues::ERROR, $node['id'], sprintf('C4 · S2: “%s” uses no text style of the Brand\'s Figma foundations%s: give it one in Figma.', $node['label'], $text['style'] === null ? '' : " (its style “{$text['style']}” is not in them)"), ['style' => $text['style'], 'breakpoint' => $bp] + Declarations::cite('C4', 'S2', 'Give it one of the text styles of the Brand\'s Figma foundations' . ($text['style'] === null ? '.' : " (its style “{$text['style']}” is not one of them: export the foundations again if it is new).")));
        }
        // A text Figma scales with its parent sizes by its parent's width instead (J4b).
        if (!$this->fluid($node, $bp, $text['sizePx'], $set) && $style !== null) {
            $this->styleSize($node, $bp, $text, $style, $set);
        }
        if ($style !== null) {
            $this->styleRhythm($node, $bp, $text, $style, $set);
        }
        if (in_array($text['align'], ['center', 'right', 'justify'], true)) {
            $set('textAlign', $text['align'], 'text.align', $text['align']);
        }
        // Underline is the one decoration the registry draws (textDecoration has no strikethrough).
        if (($text['decoration'] ?? 'none') === 'underline') {
            $set('textDecoration', 'always', 'text.decoration', 'underline');
        } elseif (($text['decoration'] ?? 'none') === 'strike') {
            $this->issues->add('translate.text.decoration', Issues::WARNING, $node['id'], sprintf('“%s” is struck through in Figma, which the registry\'s Underline does not draw: it is left out.', $node['label']), ['decoration' => 'strike', 'breakpoint' => $bp]);
        }
        if ($style === null && isset(self::CASES[$text['case']])) {
            $set('textTransform', self::CASES[$text['case']], 'text.case', $text['case']);
        } elseif ($style === null && $text['case'] !== 'none') {
            $this->issues->add('translate.text.case', Issues::WARNING, $node['id'], sprintf('“%s” is set in %s in Figma, which the registry\'s Letter case does not draw: give it a text style with that case.', $node['label'], $text['case']), ['case' => $text['case'], 'breakpoint' => $bp]);
        }
        $color = $text['color'];
        if (is_array($color) && $color['type'] === 'solid') {
            $this->paint->color('textColor', $color, $node['id'], $set);
        } elseif (is_array($color)) {
            $this->issues->add('translate.text.fill', Issues::WARNING, $node['id'], sprintf('“%s” is painted with a %s fill, which a text\'s colour cannot draw: it is left out. Give it a colour variable.', $node['label'], $color['type']), ['fill' => $color['type'], 'breakpoint' => $bp]);
        }
        // A text's colour is one paint, so what Figma composites under the top fill is lost.
        $under = count($text['fillsUnder'] ?? []);
        if ($under > 0) {
            $this->issues->add('translate.text.fills', Issues::WARNING, $node['id'], sprintf('“%s” has %d visible fills, and a text has one colour: it takes the top one, and the %s under it %s left out. Keep one fill in Figma.', $node['label'], $under + 1, $under === 1 ? 'fill' : "{$under} fills", $under === 1 ? 'is' : 'are'), ['fills' => $under + 1, 'breakpoint' => $bp]);
        }
    }

    // Pre:  $text is $node's text at $bp; $style the foundations' text style it uses
    // Post: what the style varies per mode (FigmaFoundations' lineHeights and letterSpacings) is decided at $bp
    //       through $set as its value in the Font Size mode the version declares, as the size is: lineHeight
    //       (figma.text_leading, a ratio) and letterSpacing (figma.text_tracking, em) '<style>-<mode breakpoint>',
    //       over its utility's single value; a style that varies neither sets none. A ratio and an em keep a text
    //       Figma scales with its parent (fluid()) in proportion
    private function styleRhythm(array $node, string $bp, array $text, array $style, \Closure $set): void
    {
        $modeBp = $this->declarations->modeBreakpoint($this->modesOf($node, $bp));
        $ratio = $style['lineHeights'][$modeBp] ?? null;
        if ($ratio !== null) {
            $own = match ($text['lineHeight']['unit']) {
                'px' => $text['lineHeight']['value'] / $text['sizePx'],
                'percent' => $text['lineHeight']['value'] / 100,
                default => null,
            };
            $set('lineHeight', "{$style['slug']}-{$modeBp}", 'figma.text_leading', $own === null ? null : round($own, 4), (float) $ratio, $own === null ? null : round(abs($own - $ratio), 4));
        }
        $em = $style['letterSpacings'][$modeBp] ?? null;
        if ($em !== null) {
            $own = $text['letterSpacingPx'] / $text['sizePx'];
            $set('letterSpacing', "{$style['slug']}-{$modeBp}", 'figma.text_tracking', round($own, 4), (float) $em, round(abs($own - $em), 4));
        }
    }

    // Pre:  $text is $node's text at $bp; $style the foundations' text style it uses
    // Post: the style's size at $bp is decided through $set: the size variable's value in the Font Size mode the
    //       version declares (figma.text_size), so a component without a Tablet keeps its Mobile size up to 1023;
    //       a size that differs from its style's is the warning contract.text_size. A style without a size
    //       variable, or a mode without its value, takes the text's own size exactly
    private function styleSize(array $node, string $bp, array $text, array $style, \Closure $set): void
    {
        $size = $this->declarations->size($style['size']);
        $modeBp = $this->declarations->modeBreakpoint($this->modesOf($node, $bp));
        $px = $size['values'][$modeBp] ?? null;
        if ($size === null || $px === null) {
            if ($size !== null) {
                $this->issues->add('contract.text_size', Issues::WARNING, $node['id'], sprintf('The size “%s” of “%s” has no value in the %s mode: the text takes its own size.', $size['name'], $node['label'], $modeBp), ['breakpoint' => $bp] + Declarations::cite('C4', 'F1', sprintf('Give the size variable “%s” a value in its %s mode, then export the foundations again.', $size['name'], $modeBp)));
            }
            $value = $this->lengths->exactValue('textSize', $text['sizePx']);
            if ($value !== null) {
                $set('textSize', $value, 'text.size.exact', $text['sizePx'], $text['sizePx'], 0.0);
            }

            return;
        }
        $set('textSize', "{$size['slug']}-{$modeBp}", 'figma.text_size', $text['sizePx'], (float) $px, round(abs((float) $px - $text['sizePx']), 2));
        if (abs((float) $px - $text['sizePx']) > self::OWN_SIZE) {
            $this->issues->add('contract.text_size', Issues::WARNING, $node['id'], sprintf('“%s” is %.1f px, but its style’s size “%s” is %s px in its version’s mode: the text has a size of its own.', $node['label'], $text['sizePx'], $size['name'], $px), ['breakpoint' => $bp] + Declarations::cite('C4', 'S9', sprintf('Give it its style\'s size, “%s” (%s px in its version\'s mode): set the version\'s Font Size mode on its variant, and give no styled run a size of its own.', $size['name'], $px)));
        }
    }

    // Pre:  $node is a text at $bp of $px
    // Post: when Figma scales it with its parent (an absolute layer whose horizontal constraint is Scale), its
    //       size as a share of its parent's content width at $bp is decided through $set as textScale
    //       (text.scale): the value of that share, else the exact cqw, which the parent's size container
    //       measures (Build makes the parent one; the root's is the variant root's system class); true then,
    //       else false
    private function fluid(array $node, string $bp, float $px, \Closure $set): bool
    {
        // The parent is what Scale scales the text with, so its size and its box follow the same width:
        // cqw measures the parent's content box, its width less its side padding.
        $at = $node['hoverOf'] ?? $bp;
        $parent = $this->byId[$node['parent'] ?? $this->rootId] ?? $this->byId[$this->rootId];
        $padding = $parent['layout'][$at]['padding'] ?? [0.0, 0.0, 0.0, 0.0];
        $width = ($parent['size'][$at]['box']['w'] ?? 0.0) - $padding[1] - $padding[3];
        if (($node['position'][$bp]['h'] ?? null) !== 'scale' || $width <= 0) {
            return false;
        }
        if (($padding[1] > 0 || $padding[3] > 0 || !isset($parent['size'][$at]['aspect'])) && !isset($this->scaleReported[$node['id']])) {
            // Its size follows the parent's width, but a fixed padding does not, and nor does a height whose
            // ratio is not locked: between the versions the text drifts off the content, or out of its place.
            $this->scaleReported[$node['id']] = true;
            $this->issues->add('contract.scale', Issues::WARNING, $node['id'], '“' . $node['label'] . '” scales with a parent that ' . ($padding[1] > 0 || $padding[3] > 0 ? 'has side padding' : 'has no locked ratio') . ': between the versions it drifts off the content or out of its place (C13 · S7). Put it alone in a frame that fills the content, without padding and with its ratio locked, and scale it in that frame.', ['parent' => $parent['id'], 'padding' => [$padding[1], $padding[3]], 'ratio' => isset($parent['size'][$at]['aspect'])]
                + Declarations::cite('C13', 'S7', 'Put it alone in a frame that fills the content, without padding and with its ratio locked, and scale it in that frame.'));
        }
        $share = round($px / $width * 100, 2);
        $value = $this->lengths->stepOrExact('textScale', Numbers::format($share) . 'cqw', $share);
        if ($value === null) {
            return false;
        }
        $set('textScale', $value, 'text.scale', $px, $share, 0.0);

        return true;
    }

    // Pre:  $node is a structure node
    // Post: returns the explicit variable modes in force for it at $bp ({collection id: mode id}), each
    //       collection's from the nearest of it and its ancestors that sets one (so a layer's mode of another
    //       collection keeps the version root's Font Size mode), else null
    private function modesOf(array $node, string $bp): ?array
    {
        $bp = $node['hoverOf'] ?? $bp;
        $modes = [];
        for ($n = $node; $n !== null; $n = $n['parent'] === null ? null : ($this->byId[$n['parent']] ?? null)) {
            $modes += $n['modes'][$bp] ?? [];
        }

        return $modes === [] ? null : $modes;
    }

    // Pre:  $group measures lengths
    // Post: the value of $group Lengths::length() decides for $px is decided through $set: the step that measures it
    //       exactly under $rule, else its exact length under '<rule>.exact' with the info translate.value.exact
    //       naming the nearest step, else (a group without exact values) the nearest step, with the warning
    //       translate.length.far when it is out of tolerance; nothing for 0 px
    private function length(string $group, float $px, string $id, string $rule, \Closure $set): void
    {
        if ($px === 0.0) {
            return;
        }
        $decision = $this->lengths->length($group, $px);
        if ($decision === null) {
            $this->issues->add('translate.vocabulary.missing', Issues::ERROR, $id, "The registry group {$group} measures no length.", ['group' => $group]);

            return;
        }
        if ($decision['exact']) {
            $set($group, $decision['value'], "{$rule}.exact", $px, $px, 0.0);
            $this->exactInfo($group, $decision['value'], $decision['nearest']['value'], $decision['nearest']['delta'], $id);

            return;
        }
        $set($group, $decision['value'], $rule, $px, $decision['measure'], $decision['delta']);
        $this->tolerance($group, $id, $px, $decision['measure']);
    }

    // Pre:  $value is the exact value $group takes on node $id; $nearest its nearest step, $delta px off
    // Post: the info translate.value.exact names them
    private function exactInfo(string $group, string $value, string $nearest, float $delta, string $id): void
    {
        $this->issues->add('translate.value.exact', Issues::INFO, $id, sprintf('%s: no registry value is close to %s (nearest %s, %.2f px off), so it takes the exact %s.', $group, $value, $nearest, abs($delta), $value), ['group' => $group, 'value' => $value, 'nearest' => $nearest]);
    }

    // Pre:  none
    // Post: the warning translate.length.far is recorded when $measure is further from $px than the tolerance
    private function tolerance(string $group, string $id, float $px, float $measure): void
    {
        $delta = abs($measure - $px);
        if (Lengths::far($px, $measure)) {
            $this->issues->add('translate.length.far', Issues::WARNING, $id, sprintf('%s: %.2f px has no close registry value (nearest %.2f px, %.2f px off).', $group, $px, $measure, $delta), ['group' => $group, 'figma' => $px, 'measure' => $measure]);
        }
    }
}
