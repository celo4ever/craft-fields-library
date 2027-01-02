<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\brand\TextMarks;
use celo4ever\fieldslibrary\figma\toolkit\Links;

/**
 * Figma REST properties → the importer's normalized vocabulary (docs/figma/CONTRACTS.md §3): lengths in
 * CSS pixels rounded to 0.01, colors as '#rrggbb' with a separate opacity, enums in lower case. Pure; it
 * knows Figma's property names so that no later module has to.
 *
 * @internal
 */
final class Normalize
{
    private const JUSTIFY = ['MIN' => 'start', 'CENTER' => 'center', 'MAX' => 'end', 'SPACE_BETWEEN' => 'between'];

    private const ALIGN = ['MIN' => 'start', 'CENTER' => 'center', 'MAX' => 'end', 'BASELINE' => 'baseline'];

    private const SIZING = ['FILL' => 'fill', 'HUG' => 'hug', 'FIXED' => 'fixed'];

    private const TEXT_ALIGN = ['LEFT' => 'left', 'CENTER' => 'center', 'RIGHT' => 'right', 'JUSTIFIED' => 'justify'];

    private const TEXT_CASE = ['UPPER' => 'upper', 'LOWER' => 'lower', 'TITLE' => 'title', 'SMALL_CAPS' => 'smallCaps', 'SMALL_CAPS_FORCED' => 'smallCaps'];

    private const TEXT_ALIGN_V = ['TOP' => 'top', 'CENTER' => 'center', 'BOTTOM' => 'bottom'];

    private const STROKE_ALIGN = ['INSIDE' => 'inside', 'CENTER' => 'center', 'OUTSIDE' => 'outside'];

    // A grid child's alignment in its cell (J4b); AUTO, Figma's default, is 'auto'.
    private const GRID_ALIGN = ['AUTO' => 'auto', 'MIN' => 'start', 'CENTER' => 'center', 'MAX' => 'end'];

    // The blend modes that draw a layer or a paint over what is under it as it is: a frame's pass-through and
    // everything's normal.
    private const PLAIN_BLENDS = ['PASS_THROUGH', 'NORMAL'];

    // How Figma sizes a text's box (J8): NONE fixes it, HEIGHT grows it with its lines at a fixed width,
    // WIDTH_AND_HEIGHT fits it to one unwrapped line per paragraph, TRUNCATE fixes it and cuts the overflow.
    // The REST API leaves out the default, NONE.
    private const AUTO_RESIZE = ['NONE' => 'none', 'HEIGHT' => 'height', 'WIDTH_AND_HEIGHT' => 'widthAndHeight', 'TRUNCATE' => 'truncate'];

    // The REST names of a corner's bound variable, in the radius order [tl, tr, br, bl]: the corner's own
    // property, and its key in rectangleCornerRadii.
    private const CORNER_VARIABLES = [
        ['topLeftRadius', 'RECTANGLE_TOP_LEFT_CORNER_RADIUS'],
        ['topRightRadius', 'RECTANGLE_TOP_RIGHT_CORNER_RADIUS'],
        ['bottomRightRadius', 'RECTANGLE_BOTTOM_RIGHT_CORNER_RADIUS'],
        ['bottomLeftRadius', 'RECTANGLE_BOTTOM_LEFT_CORNER_RADIUS'],
    ];

    // Pre:  none
    // Post: returns $value rounded to 0.01, or null when it is not a number
    public static function px(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? round((float) $value, 2) : null;
    }

    // Pre:  $node is a REST node
    // Post: returns its auto layout {mode: flex, direction, gap, crossGap, wrap, padding [t, r, b, l],
    //       justify, align, clips}, or {mode: none, clips} without auto layout (GRID: mode grid with its
    //       counts, gaps and track sizings, as Figma writes them in CSS); an auto layout that scrolls
    //       (overflowDirection) has 'scroll': x, y or both, as has a frame without auto layout (J4b); one that
    //       wraps and spreads its lines across its height (counterAxisAlignContent SPACE_BETWEEN) has
    //       'alignContent': between; one whose items spread along its axis (primaryAxisAlignItems SPACE_BETWEEN, Figma's
    //       «Auto» spacing) has no gap, since Figma ignores its itemSpacing there, and no gap variable
    public static function layout(array $node): array
    {
        $mode = $node['layoutMode'] ?? 'NONE';
        $clips = ($node['clipsContent'] ?? false) === true;
        $scroll = match ($node['overflowDirection'] ?? null) {
            'HORIZONTAL_SCROLLING' => ['scroll' => 'x'],
            'VERTICAL_SCROLLING' => ['scroll' => 'y'],
            'HORIZONTAL_AND_VERTICAL_SCROLLING' => ['scroll' => 'both'],
            default => [],
        };
        $sticky = ($node['scrollBehavior'] ?? null) === 'STICKY_SCROLLS' ? ['sticky' => true] : [];
        if ($mode === 'GRID') {
            return [
                'mode' => 'grid', 'columns' => (int) ($node['gridColumnCount'] ?? 1), 'rows' => (int) ($node['gridRowCount'] ?? 1),
                'gap' => self::px($node['gridColumnGap'] ?? 0) ?? 0.0, 'crossGap' => self::px($node['gridRowGap'] ?? 0) ?? 0.0,
                'tracks' => ['columns' => is_string($node['gridColumnsSizing'] ?? null) ? $node['gridColumnsSizing'] : null, 'rows' => is_string($node['gridRowsSizing'] ?? null) ? $node['gridRowsSizing'] : null],
                'padding' => self::padding($node), 'clips' => $clips,
            ] + $scroll + $sticky + self::layoutVariables($node, 'gridColumnGap', 'gridRowGap');
        }
        if ($mode !== 'HORIZONTAL' && $mode !== 'VERTICAL') {
            return ['mode' => 'none', 'clips' => $clips] + $scroll + $sticky;
        }
        $wrap = ($node['layoutWrap'] ?? 'NO_WRAP') === 'WRAP';
        $between = ($node['primaryAxisAlignItems'] ?? 'MIN') === 'SPACE_BETWEEN';

        return [
            'mode' => 'flex',
            'direction' => $mode === 'HORIZONTAL' ? 'row' : 'column',
            'gap' => $between ? 0.0 : self::px($node['itemSpacing'] ?? 0) ?? 0.0,
            'crossGap' => $wrap ? (self::px($node['counterAxisSpacing'] ?? 0) ?? 0.0) : null,
            'wrap' => $wrap,
            'padding' => self::padding($node),
            'justify' => self::JUSTIFY[$node['primaryAxisAlignItems'] ?? 'MIN'] ?? 'start',
            'align' => self::ALIGN[$node['counterAxisAlignItems'] ?? 'MIN'] ?? 'start',
            'clips' => $clips,
        ] + ($wrap && ($node['counterAxisAlignContent'] ?? 'AUTO') === 'SPACE_BETWEEN' ? ['alignContent' => 'between'] : [])
            + $scroll + $sticky + self::layoutVariables($node, $between ? null : 'itemSpacing', 'counterAxisSpacing');
    }

    // Pre:  $node is a REST node; $gap and $crossGap name its gap properties, $gap null for a gap Figma ignores
    // Post: returns ['variables' => {padding [t, r, b, l], gap, crossGap}] with the ids of the variables its
    //       paddings and gaps are bound to (null where one is not), or [] when none is bound (D11: a bound value
    //       is the designer's token, J4)
    private static function layoutVariables(array $node, ?string $gap, string $crossGap): array
    {
        $bound = is_array($node['boundVariables'] ?? null) ? $node['boundVariables'] : [];
        $id = static fn (?string $key): ?string => $key !== null && is_string($bound[$key]['id'] ?? null) ? $bound[$key]['id'] : null;
        $variables = [
            'padding' => [$id('paddingTop'), $id('paddingRight'), $id('paddingBottom'), $id('paddingLeft')],
            'gap' => $id($gap),
            'crossGap' => $id($crossGap),
        ];

        return $variables['padding'] === [null, null, null, null] && $variables['gap'] === null && $variables['crossGap'] === null ? [] : ['variables' => $variables];
    }

    // Pre:  $node is a REST TEXT node
    // Post: returns its characters with Figma's line and paragraph separators (U+2028, U+2029: Shift+Enter) as
    //       line breaks, one character each, so the style overrides' indices still hold
    public static function characters(array $node): string
    {
        return str_replace(["\u{2028}", "\u{2029}"], "\n", (string) ($node['characters'] ?? ''));
    }

    // Pre:  $node is a REST node; $origin is the root's absoluteBoundingBox {x, y}; $parentMode its parent's
    //       layoutMode, when it has a parent
    // Post: returns how the node sizes and places itself: {h: {sizing, px}, v: {sizing, px}, grow,
    //       alignSelf (auto|stretch), absolute, min/max widths and heights (null when unset), box {x, y, w,
    //       h} relative to $origin}, 'maxWidthVariable', the id of the variable its maximum width is bound to, when
    //       it is bound (D11: the content width is declared, C8), 'aspect', its locked width-to-height ratio, when
    //       Figma locks one, and
    //       'grid' {row, column, rowSpan, columnSpan}, its cell, when it is a grid's child (J4b), with
    //       'gridAlign' {h, v} (auto|start|center|end), where it sits in that cell, when either is not auto. A
    //       hidden layer that stretches across its parent's flow (layoutAlign STRETCH) fills that axis: Figma
    //       reports a hidden layer's sizing as FIXED, whatever it is (a switched-off layer, C3)
    public static function size(array $node, array $origin, ?string $parentMode = null): array
    {
        $box = is_array($node['absoluteBoundingBox'] ?? null) ? $node['absoluteBoundingBox'] : ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 0];
        $target = is_array($node['targetAspectRatio'] ?? null) ? $node['targetAspectRatio'] : [];
        $aspect = (float) ($target['x'] ?? 0) > 0 && (float) ($target['y'] ?? 0) > 0 ? ['aspect' => round((float) $target['x'] / (float) $target['y'], 4)] : [];
        $grid = is_int($node['gridRowAnchorIndex'] ?? null) && is_int($node['gridColumnAnchorIndex'] ?? null)
            ? ['grid' => ['row' => $node['gridRowAnchorIndex'], 'column' => $node['gridColumnAnchorIndex'], 'rowSpan' => (int) ($node['gridRowSpan'] ?? 1), 'columnSpan' => (int) ($node['gridColumnSpan'] ?? 1)]]
            : [];
        $align = ['h' => self::GRID_ALIGN[$node['gridChildHorizontalAlign'] ?? 'AUTO'] ?? 'auto', 'v' => self::GRID_ALIGN[$node['gridChildVerticalAlign'] ?? 'AUTO'] ?? 'auto'];
        $maxVariable = $node['boundVariables']['maxWidth']['id'] ?? null;
        if ($align !== ['h' => 'auto', 'v' => 'auto']) {
            $grid['gridAlign'] = $align;
        }

        $sizing = ['h' => self::SIZING[$node['layoutSizingHorizontal'] ?? 'FIXED'] ?? 'fixed', 'v' => self::SIZING[$node['layoutSizingVertical'] ?? 'FIXED'] ?? 'fixed'];
        $cross = ['VERTICAL' => 'h', 'HORIZONTAL' => 'v'][$parentMode ?? ''] ?? null;
        $main = ['HORIZONTAL' => 'h', 'VERTICAL' => 'v'][$parentMode ?? ''] ?? null;
        if (($node['visible'] ?? true) === false) {
            if (($node['layoutAlign'] ?? null) === 'STRETCH' && $cross !== null) {
                $sizing[$cross] = 'fill';
            }
            if ((float) ($node['layoutGrow'] ?? 0) > 0 && $main !== null) {
                $sizing[$main] = 'fill';
            }
            if (($node['type'] ?? null) === 'TEXT') {
                $autoResize = $node['style']['textAutoResize'] ?? null;
                if ($autoResize === 'HEIGHT') {
                    $sizing['v'] = 'hug';
                    if ($parentMode === 'VERTICAL' && ($node['layoutAlign'] ?? null) !== 'MIN') {
                        $sizing['h'] = 'fill';
                    }
                } elseif ($autoResize === 'WIDTH_AND_HEIGHT') {
                    $sizing['h'] = 'hug';
                    $sizing['v'] = 'hug';
                }
            } elseif (in_array($node['layoutMode'] ?? 'NONE', ['HORIZONTAL', 'VERTICAL'], true)) {
                $isRow = $node['layoutMode'] === 'HORIZONTAL';
                if (($node['primaryAxisSizingMode'] ?? null) === 'AUTO') {
                    $sizing[$isRow ? 'h' : 'v'] = 'hug';
                }
                if (($node['counterAxisSizingMode'] ?? null) === 'AUTO') {
                    $sizing[$isRow ? 'v' : 'h'] = 'hug';
                }
            }
        }

        return $aspect + $grid + [
            'h' => ['sizing' => $sizing['h'], 'px' => self::px($box['width'] ?? 0) ?? 0.0],
            'v' => ['sizing' => $sizing['v'], 'px' => self::px($box['height'] ?? 0) ?? 0.0],
            'grow' => (float) ($node['layoutGrow'] ?? 0) > 0,
            'alignSelf' => ($node['layoutAlign'] ?? null) === 'STRETCH' ? 'stretch' : 'auto',
            'absolute' => ($node['layoutPositioning'] ?? null) === 'ABSOLUTE',
            'minWidth' => self::px($node['minWidth'] ?? null),
            'maxWidth' => self::px($node['maxWidth'] ?? null),
            'minHeight' => self::px($node['minHeight'] ?? null),
            'maxHeight' => self::px($node['maxHeight'] ?? null),
            'box' => [
                'x' => self::px(($box['x'] ?? 0) - ($origin['x'] ?? 0)) ?? 0.0,
                'y' => self::px(($box['y'] ?? 0) - ($origin['y'] ?? 0)) ?? 0.0,
                'w' => self::px($box['width'] ?? 0) ?? 0.0,
                'h' => self::px($box['height'] ?? 0) ?? 0.0,
            ],
        ] + (is_string($maxVariable) ? ['maxWidthVariable' => $maxVariable] : []);
    }

    // Pre:  $node is a REST TEXT node; $styles is the snapshot's styles map
    // Post: returns {family, weight, sizePx, lineHeight {unit: px|percent|auto, value}, letterSpacingPx,
    //       align, alignV (top|center|bottom), autoResize (none|height|widthAndHeight|truncate), case,
    //       decoration, color (its top visible fill, a paint, or null), style (the text style name, or null),
    //       mixed}, with the visible fills under the top one, bottom first, as 'fillsUnder' when there are any,
    //       runs() as 'runs' when the text mixes styles or links, and its list kind per line as 'lines' when a
    //       line is a list item
    public static function text(array $node, array $styles): array
    {
        $text = self::textStyle($node, $styles);
        $runs = self::runs($node, $styles);
        $lines = array_map(static fn (mixed $type): string => match ($type) { 'ORDERED' => 'ordered', 'UNORDERED' => 'unordered', default => 'none' }, is_array($node['lineTypes'] ?? null) ? $node['lineTypes'] : []);
        $listed = array_diff($lines, ['none']) !== [];
        // A list's soft line breaks are its runs' own, which a paragraph's line holds as a <br>.
        if ($text['mixed'] || count($runs) > 1 || ($runs[0]['link'] ?? null) !== null || $listed && str_contains((string) ($node['characters'] ?? ''), "\u{2028}")) {
            $text['runs'] = $runs;
        }
        if ($listed) {
            $text['lines'] = $lines;
        }

        return $text;
    }

    // Pre:  $node is a REST TEXT node
    // Post: returns, in this order, what its style sets that no group draws: 'paragraph spacing' (between two
    //       paragraphs or more), 'paragraph indent', 'list spacing' (between two list lines or more), 'truncation'
    //       (an ending, a line limit, Figma's Truncate resizing), 'leading trim', 'hanging punctuation', 'OpenType
    //       features' and 'decoration style' (an underline's or strikethrough's own style, offset, thickness, colour
    //       or ink skipping); [] for none
    public static function unsupported(array $node): array
    {
        $style = is_array($node['style'] ?? null) ? $node['style'] : [];
        $set = static fn (string $key): bool => (float) ($style[$key] ?? 0) > 0;
        $paragraphs = count(preg_split('/\n|\x{2029}/u', (string) ($node['characters'] ?? '')) ?: []);
        $listed = count(array_filter(is_array($node['lineTypes'] ?? null) ? $node['lineTypes'] : [], static fn (mixed $type): bool => in_array($type, ['ORDERED', 'UNORDERED'], true)));
        $decorated = in_array($style['textDecoration'] ?? 'NONE', ['UNDERLINE', 'STRIKETHROUGH'], true);
        $found = [
            'paragraph spacing' => $paragraphs > 1 && $set('paragraphSpacing'),
            'paragraph indent' => $set('paragraphIndent'),
            'list spacing' => $listed > 1 && $set('listSpacing'),
            'truncation' => ($style['textTruncation'] ?? 'DISABLED') === 'ENDING' || $set('maxLines') || ($style['textAutoResize'] ?? null) === 'TRUNCATE',
            'leading trim' => ($style['leadingTrim'] ?? 'NONE') !== 'NONE',
            'hanging punctuation' => ($style['hangingPunctuation'] ?? false) === true || ($style['hangingList'] ?? false) === true,
            'OpenType features' => is_array($style['opentypeFlags'] ?? null) && array_filter($style['opentypeFlags']) !== [],
            'decoration style' => $decorated && (!in_array($style['textDecorationStyle'] ?? 'SOLID', ['SOLID'], true) || isset($style['textDecorationOffset']) || isset($style['textDecorationThickness']) || isset($style['textDecorationColor']) || ($style['textDecorationSkipInk'] ?? true) === false),
        ];

        return array_keys(array_filter($found));
    }

    // Pre:  $node is a REST TEXT node
    // Post: returns whether Figma draws it with an old version of its style: a text that hugs its height (Auto width,
    //       or Auto height) and whose box is more than 1 px off its lines: one per paragraph at Auto width, else as
    //       many as its height holds. Figma lays each line of a percent line height at a whole pixel, and a block of
    //       pixel lines rounded up, so the box is n × round(line) or ceil(n × line). Figma lays a text out again only
    //       when it is edited, so a box sized by an earlier size or line height keeps it after the style changes. A
    //       leading trim, a run of its own size or line height, and paragraph or list spacing are aside: the box is
    //       then not its lines
    public static function stale(array $node): bool
    {
        $style = is_array($node['style'] ?? null) ? $node['style'] : [];
        $line = (float) ($style['lineHeightPx'] ?? 0);
        $height = (float) ($node['absoluteBoundingBox']['height'] ?? 0);
        $resize = $style['textAutoResize'] ?? null;
        if ($line <= 0 || $height <= 0 || !in_array($resize, ['WIDTH_AND_HEIGHT', 'HEIGHT'], true) || ($style['leadingTrim'] ?? 'NONE') !== 'NONE') {
            return false;
        }
        $runs = array_filter(is_array($node['styleOverrideTable'] ?? null) ? $node['styleOverrideTable'] : [], static fn (mixed $run): bool => is_array($run) && array_intersect_key($run, ['fontSize' => true, 'lineHeightPx' => true, 'lineHeightPercent' => true, 'lineHeightPercentFontSize' => true, 'lineHeightUnit' => true]) !== []);
        $paragraphs = count(preg_split('/\n|\x{2028}|\x{2029}/u', (string) ($node['characters'] ?? '')) ?: []);
        if ($runs !== [] || ($paragraphs > 1 && ((float) ($style['paragraphSpacing'] ?? 0) > 0 || (float) ($style['listSpacing'] ?? 0) > 0))) {
            return false;
        }
        $lines = $resize === 'WIDTH_AND_HEIGHT' ? $paragraphs : max(1, (int) round($height / $line));
        $fits = array_filter([$lines * round($line), ceil($lines * $line - 0.01)], static fn (float $box): bool => abs($height - $box) <= 1);

        return $fits === [];
    }

    // Pre:  $node is a REST TEXT node
    // Post: returns its characters as runs [{text, bold, italic, link, mark, other}] of equal marks, in order: bold
    //       and italic as they differ from the node's own style (a run heavier than 600 on a lighter text is
    //       bold), its hyperlink URL, its text mark (TextMarks: the name of the Marks/<name> paint or text style the
    //       range uses, through $styles, the snapshot's id => {name, type}; null for none), and 'other', what else the
    //       run changes (size, family, color, decoration, letter spacing, line height, case, lighter: a weight the
    //       base's bold cannot drop to, weight: one on the same side of 600) that no rich text mark and no text mark
    //       holds: a mark's paint style holds its colour, its text style its font (bold and italic too, and its line
    //       height, which a mark within a line keeps), and a paint and a text style naming two marks are 'marks'. A
    //       paragraph break is a line break (\n), and a soft one (U+2028, Shift+Enter) stays itself, a break inside the
    //       paragraph. Figma indexes the overrides by UTF-16 unit, so a character beyond the BMP takes two
    public static function runs(array $node, array $styles = []): array
    {
        $markOf = static fn (mixed $id): ?string => is_string($id) ? TextMarks::name($styles[$id]['name'] ?? null) : null;
        $base = is_array($node['style'] ?? null) ? $node['style'] : [];
        $overrides = is_array($node['characterStyleOverrides'] ?? null) ? $node['characterStyleOverrides'] : [];
        $table = is_array($node['styleOverrideTable'] ?? null) ? $node['styleOverrideTable'] : [];
        $baseWeight = (int) ($base['fontWeight'] ?? 400);
        $italic = static fn (array $style): bool => ($style['italic'] ?? false) === true || stripos((string) ($style['fontStyle'] ?? ''), 'italic') !== false;
        $baseFills = self::paints($node['fills'] ?? []);
        $runs = [];
        $unit = 0;
        foreach (preg_split('//u', str_replace("\u{2029}", "\n", (string) ($node['characters'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character) {
            $override = $overrides[$unit] ?? 0;
            $unit += mb_ord($character) > 0xFFFF ? 2 : 1;
            $style = $override === 0 ? [] : (is_array($table[(string) $override] ?? null) ? $table[(string) $override] : []);
            $weight = (int) ($style['fontWeight'] ?? $baseWeight);
            $other = [];
            foreach (['fontSize' => 'size', 'fontFamily' => 'family', 'textDecoration' => 'decoration', 'letterSpacing' => 'letter spacing', 'lineHeightPx' => 'line height', 'textCase' => 'case'] as $key => $name) {
                // Loosely: Figma writes the same number as an int in one style and a float in another.
                if (isset($style[$key]) && $style[$key] != ($base[$key] ?? ($key === 'textCase' ? 'ORIGINAL' : null))) {
                    $other[] = $name;
                }
            }
            if (isset($style['fills']) && self::paints($style['fills']) !== $baseFills) {
                $other[] = 'color';
            }
            if ($weight < 600 && $baseWeight >= 600) {
                $other[] = 'lighter';
            } elseif ($weight !== $baseWeight && ($weight >= 600) === ($baseWeight >= 600)) {
                $other[] = 'weight';
            }
            $link = $style['hyperlink'] ?? $base['hyperlink'] ?? null;
            $fillMark = $markOf($style['inheritFillStyleId'] ?? null);
            $textMark = $markOf($style['inheritTextStyleId'] ?? null);
            if ($fillMark !== null) {
                $other = array_values(array_diff($other, ['color']));
            }
            if ($textMark !== null) {
                $other = array_values(array_diff($other, ['size', 'family', 'decoration', 'letter spacing', 'line height', 'case', 'lighter', 'weight']));
            }
            if ($fillMark !== null && $textMark !== null && $fillMark !== $textMark) {
                $other[] = 'marks';
            }
            $marks = [
                'bold' => $textMark === null && $weight >= 600 && $baseWeight < 600,
                'italic' => $textMark === null && $italic($style + $base) && !$italic($base),
                'link' => is_array($link) && ($link['type'] ?? null) === 'URL' && is_string($link['url'] ?? null) ? Links::safe($link['url']) : null,
                'mark' => $fillMark ?? $textMark,
                'other' => $other,
            ];
            $last = array_key_last($runs);
            if ($last !== null && array_diff_key($runs[$last], ['text' => true]) === $marks) {
                $runs[$last]['text'] .= $character;
            } else {
                $runs[] = ['text' => $character] + $marks;
            }
        }

        return $runs === [] ? [['text' => '', 'bold' => false, 'italic' => false, 'link' => null, 'mark' => null, 'other' => []]] : $runs;
    }

    // Pre:  as text()
    // Post: returns text()'s keys but runs and lines
    private static function textStyle(array $node, array $styles): array
    {
        $type = is_array($node['style'] ?? null) ? $node['style'] : [];
        $unit = $type['lineHeightUnit'] ?? 'INTRINSIC_%';
        $lineHeight = match ($unit) {
            'PIXELS' => ['unit' => 'px', 'value' => self::px($type['lineHeightPx'] ?? null)],
            'FONT_SIZE_%' => ['unit' => 'percent', 'value' => self::px($type['lineHeightPercentFontSize'] ?? null)],
            default => ['unit' => 'auto', 'value' => null],
        };
        $styleId = is_array($node['styles'] ?? null) ? ($node['styles']['text'] ?? null) : null;
        $fills = self::paints($node['fills'] ?? []);
        $overrides = $node['characterStyleOverrides'] ?? [];

        return [
            'family' => (string) ($type['fontFamily'] ?? ''),
            'weight' => (int) ($type['fontWeight'] ?? 400),
            'sizePx' => self::px($type['fontSize'] ?? null) ?? 16.0,
            'lineHeight' => $lineHeight,
            'letterSpacingPx' => self::px($type['letterSpacing'] ?? 0) ?? 0.0,
            'align' => self::TEXT_ALIGN[$type['textAlignHorizontal'] ?? 'LEFT'] ?? 'left',
            'alignV' => self::TEXT_ALIGN_V[$type['textAlignVertical'] ?? 'TOP'] ?? 'top',
            'autoResize' => self::AUTO_RESIZE[$type['textAutoResize'] ?? 'NONE'] ?? 'none',
            'case' => self::TEXT_CASE[$type['textCase'] ?? ''] ?? 'none',
            'decoration' => match ($type['textDecoration'] ?? 'NONE') { 'UNDERLINE' => 'underline', 'STRIKETHROUGH' => 'strike', default => 'none' },
            // REST lists a layer's fills bottom first, and Figma paints the last one on top.
            'color' => $fills === [] ? null : $fills[array_key_last($fills)],
            'style' => is_string($styleId) && isset($styles[$styleId]) ? $styles[$styleId]['name'] : null,
            'mixed' => is_array($overrides) && array_filter($overrides, static fn (mixed $o): bool => $o !== 0) !== [],
        ] + (count($fills) > 1 ? ['fillsUnder' => array_slice($fills, 0, -1)] : []);
    }

    // Pre:  $node is a REST node
    // Post: returns {fills, strokes, strokeWidths [t, r, b, l], strokeAlign (inside|center|outside),
    //       strokesInLayout, radius [tl, tr, br, bl], effects, opacity}: strokesInLayout when an auto layout
    //       frame lays its children out inside its strokes (Figma's «Strokes» layout option), off by default, so a
    //       stroke then overlaps the padding; with 'variables' {radius [tl, tr, br, bl]}, the ids of the variables
    //       its corners are bound to (null where one is not), when one is (radiusVariables()); 'dashes', the px
    //       of its strokes' dash pattern (dash, gap, …), when they are dashed; 'blend', the layer's blend mode
    //       (blend()), when it is not pass-through or normal
    public static function paint(array $node): array
    {
        $weight = self::px($node['strokeWeight'] ?? 0) ?? 0.0;
        $sides = is_array($node['individualStrokeWeights'] ?? null) ? $node['individualStrokeWeights'] : null;
        $radii = is_array($node['rectangleCornerRadii'] ?? null) && count($node['rectangleCornerRadii']) === 4
            ? array_map(static fn (mixed $r): float => self::px($r) ?? 0.0, $node['rectangleCornerRadii'])
            : array_fill(0, 4, self::px($node['cornerRadius'] ?? 0) ?? 0.0);
        $opacity = $node['opacity'] ?? 1;

        return [
            'fills' => self::paints($node['fills'] ?? []),
            'strokes' => self::paints($node['strokes'] ?? []),
            'strokeWidths' => $sides === null ? array_fill(0, 4, $weight) : array_map(static fn (string $k): float => self::px($sides[$k] ?? 0) ?? 0.0, ['top', 'right', 'bottom', 'left']),
            'strokeAlign' => self::STROKE_ALIGN[$node['strokeAlign'] ?? 'INSIDE'] ?? 'inside',
            'strokesInLayout' => ($node['strokesIncludedInLayout'] ?? false) === true,
            'radius' => $radii,
            'effects' => self::effects($node['effects'] ?? []),
            // An opacity keeps its third decimal (12.5 %), as a paint's alpha does.
            'opacity' => is_int($opacity) || is_float($opacity) ? round((float) $opacity, 3) : 1.0,
        ] + self::radiusVariables($node) + self::dashes($node) + (self::blend($node['blendMode'] ?? null) === null ? [] : ['blend' => self::blend($node['blendMode'])]);
    }

    // Pre:  $node is a REST node
    // Post: returns ['dashes' => [px, …]], its strokes' dash pattern as Figma writes it (dash, gap, …), when it
    //       has one; [] for solid strokes
    private static function dashes(array $node): array
    {
        $dashes = array_values(array_filter(array_map(static fn (mixed $px): ?float => self::px($px), is_array($node['strokeDashes'] ?? null) ? $node['strokeDashes'] : []), 'is_float'));

        return $dashes === [] ? [] : ['dashes' => $dashes];
    }

    // Pre:  $paint is a REST image paint
    // Post: returns ['adjusted' => […]] naming what it sets that no group draws, in order: 'crop' (its crop
    //       transform), 'tile scale', 'rotation' and 'filters' (exposure, contrast…), and with a crop 'crop', its
    //       transform to 3 decimals, which tells two crops apart; [] when it sets none
    private static function adjusted(array $paint): array
    {
        $identity = [[1, 0, 0], [0, 1, 0]];
        $transform = $paint['imageTransform'] ?? null;
        $found = [
            'crop' => is_array($transform) && $transform != $identity,
            'tile scale' => isset($paint['scalingFactor']) && (float) $paint['scalingFactor'] !== 1.0,
            'rotation' => (float) ($paint['rotation'] ?? 0) !== 0.0,
            'filters' => is_array($paint['filters'] ?? null) && array_filter($paint['filters'], static fn (mixed $v): bool => (float) $v !== 0.0) !== [],
        ];
        $adjusted = array_keys(array_filter($found));
        $crop = $found['crop'] ? ['crop' => array_map(static fn (array $row): array => array_map(static fn (mixed $v): float => round((float) $v, 3), $row), $transform)] : [];

        return $adjusted === [] ? [] : ['adjusted' => $adjusted] + $crop;
    }

    // Pre:  $mode is a REST blendMode, or null
    // Post: returns it in CSS's spelling ('MULTIPLY' → 'multiply', 'COLOR_DODGE' → 'color-dodge'), or null for
    //       none, pass-through and normal, which draw a layer or a paint as it is
    public static function blend(mixed $mode): ?string
    {
        return !is_string($mode) || $mode === '' || in_array($mode, self::PLAIN_BLENDS, true) ? null : str_replace('_', '-', strtolower($mode));
    }

    // Pre:  $node is a REST node
    // Post: returns ['variables' => {radius [tl, tr, br, bl]}] with the ids of the variables its corners are bound
    //       to (null where one is not), or [] when none is (D11: a bound radius is the designer's token, C4)
    private static function radiusVariables(array $node): array
    {
        $bound = is_array($node['boundVariables'] ?? null) ? $node['boundVariables'] : [];
        $corners = is_array($bound['rectangleCornerRadii'] ?? null) ? $bound['rectangleCornerRadii'] : [];
        $radius = array_map(static function (array $names) use ($bound, $corners): ?string {
            $id = $bound[$names[0]]['id'] ?? $corners[$names[1]]['id'] ?? null;

            return is_string($id) ? $id : null;
        }, self::CORNER_VARIABLES);

        return $radius === [null, null, null, null] ? [] : ['variables' => ['radius' => $radius]];
    }

    // Pre:  $node is a REST node, pulled with geometry=paths (its relativeTransform)
    // Post: returns {x, y, rotation, skew?}: whether Figma mirrors the layer across its width (x) or its height (y),
    //       and the degrees it turns it by, from its transform [[a, b, tx], [c, d, ty]]: a mirror is a negative
    //       scale with no turn (a or d below 0, b and c 0), a turn any other b or c, and skew when its axes are not
    //       at right angles; null for a layer drawn as it is (no transform, or the identity's scale signs)
    public static function transform(array $node): ?array
    {
        $m = $node['relativeTransform'] ?? null;
        if (!is_array($m) || !is_array($m[0] ?? null) || !is_array($m[1] ?? null)) {
            return null;
        }
        [$a, $b] = [(float) ($m[0][0] ?? 1), (float) ($m[0][1] ?? 0)];
        [$c, $d] = [(float) ($m[1][0] ?? 0), (float) ($m[1][1] ?? 1)];
        if (abs($b) < 1e-6 && abs($c) < 1e-6) {
            return $a < 0 || $d < 0 ? ['x' => $a < 0, 'y' => $d < 0, 'rotation' => 0.0] : null;
        }

        // A skew leans its axes: they are no longer at right angles.
        $skew = abs($a * $b + $c * $d) > 1e-3;

        return ['x' => false, 'y' => $a * $d - $b * $c < 0, 'rotation' => round(rad2deg(atan2($c, $a)), 2)] + ($skew ? ['skew' => true] : []);
    }

    // Pre:  $paints is a REST fills or strokes list
    // Post: returns the visible paints in order: {type: solid, hex, opacity, variable} | {type: image,
    //       imageRef, scaleMode, opacity} (an IMAGE or VIDEO paint) | {type: gradient, kind, stops [{hex, opacity,
    //       position, variable}], handles [[x, y] × 3] | null}: a gradient's stops with each one's bound colour
    //       variable, its opacity the stop colour's alpha times the paint's, and its geometry, Figma's three handle
    //       positions in the node's normalized box (null when the paint has none); a paint that blends with what is
    //       under it has 'blend' (blend())
    public static function paints(mixed $paints): array
    {
        $out = [];
        foreach (is_array($paints) ? $paints : [] as $paint) {
            if (!is_array($paint) || ($paint['visible'] ?? true) === false) {
                continue;
            }
            $opacity = (float) ($paint['opacity'] ?? 1);
            $type = (string) ($paint['type'] ?? '');
            $at = count($out);
            if ($type === 'SOLID' && is_array($paint['color'] ?? null)) {
                $variable = $paint['boundVariables']['color']['id'] ?? null;
                $out[] = ['type' => 'solid', 'hex' => self::hex($paint['color']), 'opacity' => round($opacity * (float) ($paint['color']['a'] ?? 1), 3), 'variable' => is_string($variable) ? $variable : null];
            } elseif ($type === 'IMAGE' || $type === 'VIDEO') {
                // The REST API reports a video fill as an IMAGE (its poster frame); a VIDEO paint is read the same
                // way: its field takes a video, and the image is its sample.
                $out[] = ['type' => 'image', 'imageRef' => (string) ($paint['imageRef'] ?? ''), 'scaleMode' => strtolower((string) ($paint['scaleMode'] ?? 'FILL')), 'opacity' => round($opacity, 3)] + self::adjusted($paint);
            } elseif (str_starts_with($type, 'GRADIENT_')) {
                $out[] = ['type' => 'gradient', 'kind' => strtolower(substr($type, 9)), 'stops' => array_map(static function (array $stop) use ($opacity): array {
                    $variable = $stop['boundVariables']['color']['id'] ?? null;

                    return [
                        'hex' => self::hex($stop['color'] ?? []), 'opacity' => round($opacity * (float) ($stop['color']['a'] ?? 1), 3),
                        'position' => round((float) ($stop['position'] ?? 0), 3), 'variable' => is_string($variable) ? $variable : null,
                    ];
                }, array_values(array_filter($paint['gradientStops'] ?? [], 'is_array'))), 'handles' => self::handles($paint['gradientHandlePositions'] ?? null)];
            } elseif ($type !== '' && $type !== 'SOLID') {
                // A paint the CMS has no kind of (a pattern, an emoji) stays, so Translate reports it.
                $out[] = ['type' => strtolower($type), 'opacity' => round($opacity, 3)];
            }
            if (isset($out[$at]) && ($blend = self::blend($paint['blendMode'] ?? null)) !== null) {
                $out[$at]['blend'] = $blend;
            }
        }

        return $out;
    }

    // Pre:  $positions is a REST paint's gradientHandlePositions, or anything else
    // Post: returns its three handles as [[x, y], [x, y], [x, y]] in the node's normalized box (0..1 from its top
    //       left, beyond it outside), rounded to 6 decimals: the start (stop position 0), the end (position 1) and
    //       the width handle; null when there are not three
    private static function handles(mixed $positions): ?array
    {
        $out = [];
        foreach (is_array($positions) ? array_values($positions) : [] as $position) {
            if (!is_array($position) || !is_numeric($position['x'] ?? null) || !is_numeric($position['y'] ?? null)) {
                return null;
            }
            $out[] = [round((float) $position['x'], 6) + 0.0, round((float) $position['y'], 6) + 0.0];
        }

        return count($out) === 3 ? $out : null;
    }

    // Pre:  $color is a REST color {r, g, b, a} in 0..1
    // Post: returns '#rrggbb'
    public static function hex(array $color): string
    {
        return sprintf('#%02x%02x%02x', ...array_map(static fn (string $c): int => (int) round(max(0, min(1, (float) ($color[$c] ?? 0))) * 255), ['r', 'g', 'b']));
    }

    // Pre:  $effects is a REST effects list
    // Post: returns the visible effects in order: {type: shadow|innerShadow, x, y, blur, spread, hex,
    //       opacity, variable} (variable: the colour variable its colour is bound to, or null) | {type:
    //       blur|backgroundBlur, radius} | {type: glass} (Figma's REST API gives none of a Glass's settings) |
    //       {type: other, kind}
    private static function effects(mixed $effects): array
    {
        $out = [];
        foreach (is_array($effects) ? $effects : [] as $effect) {
            if (!is_array($effect) || ($effect['visible'] ?? true) === false) {
                continue;
            }
            $type = (string) ($effect['type'] ?? '');
            if ($type === 'DROP_SHADOW' || $type === 'INNER_SHADOW') {
                $out[] = [
                    'type' => $type === 'DROP_SHADOW' ? 'shadow' : 'innerShadow',
                    'x' => self::px($effect['offset']['x'] ?? 0) ?? 0.0, 'y' => self::px($effect['offset']['y'] ?? 0) ?? 0.0,
                    'blur' => self::px($effect['radius'] ?? 0) ?? 0.0, 'spread' => self::px($effect['spread'] ?? 0) ?? 0.0,
                    'hex' => self::hex($effect['color'] ?? []), 'opacity' => round((float) ($effect['color']['a'] ?? 1), 3),
                    'variable' => is_string($variable = $effect['boundVariables']['color']['id'] ?? null) ? $variable : null,
                ] + (self::blend($effect['blendMode'] ?? null) === null ? [] : ['blend' => self::blend($effect['blendMode'])]);
            } elseif ($type === 'LAYER_BLUR' || $type === 'BACKGROUND_BLUR') {
                $out[] = ['type' => $type === 'LAYER_BLUR' ? 'blur' : 'backgroundBlur', 'radius' => self::px($effect['radius'] ?? 0) ?? 0.0] + (($effect['blurType'] ?? 'NORMAL') === 'PROGRESSIVE' ? ['progressive' => true] : []);
            } elseif ($type === 'GLASS') {
                $out[] = ['type' => 'glass'];
            } elseif ($type !== '') {
                // An effect the CMS has no kind of (noise, texture) stays, so Translate reports it.
                $out[] = ['type' => 'other', 'kind' => strtolower($type)];
            }
        }

        return $out;
    }

    // Pre:  $node is a REST node
    // Post: returns its padding [top, right, bottom, left]
    private static function padding(array $node): array
    {
        return array_map(static fn (string $k): float => self::px($node[$k] ?? 0) ?? 0.0, ['paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft']);
    }
}
