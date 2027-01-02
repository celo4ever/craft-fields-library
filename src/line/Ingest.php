<?php

namespace celo4ever\fieldslibrary\line;

use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Workspace;
use celo4ever\fieldslibrary\figma\translate\Translator;

/**
 * The automatic problems of an import (docs/figma/ASSEMBLY-LINE.md §2): what `figma/check` finds in the
 * workspace, as problem drafts. The warnings and errors of the plan's three documents (info is left out on
 * purpose, CONTRACTS §11), and the verify report's node boxes and looks that are not ok at a breakpoint, its range
 * problems and its keyboard focus rings that are not the Brand's or are cut off. Each draft has its source, default target, place (the Figma layer, the importer node, the preset,
 * the breakpoint, as far as its source knows them) and stable key; findings with the same key are one
 * problem, their messages and fixes joined. Pure over the documents; reading them is fromWorkspace()'s.
 *
 * @internal
 */
final class Ingest
{
    public const FIDELITY_SCHEMA = 'figma-fidelity@1';

    // The verify report, in the workspace (CONTRACTS §8).
    public const FIDELITY = 'verify/' . Workspace::FIDELITY;

    // The plan's documents, in the order a check reads them, with the module whose issues they hold.
    private const DOCUMENTS = ['structure' => Problem::SOURCE_INTERPRET, 'styles' => Problem::SOURCE_TRANSLATE, 'content' => Problem::SOURCE_MODEL];

    // The codes of the verify report's findings: a node box off its Figma box by more than the tolerance, missing
    // where Figma has the layer, or shown where Figma has none; a width between the versions that scrolls
    // sideways, lets a node leave its parent, makes two siblings overlap or moves the sides of a node Figma declares
    // filling its column away from the column's.
    public const FIDELITY_OFF = 'fidelity.box.off';

    public const FIDELITY_MISSING = 'fidelity.box.missing';

    public const FIDELITY_SHOWN = 'fidelity.box.shown';

    // A look check's code (CONTRACTS §8): a node the render hides, its colour (a text's or a background's), its type,
    // its stroke, its corners' radius, its shadows.
    public const LOOK_CODES = [
        'visibility' => 'fidelity.visibility.off',
        'colour' => 'fidelity.color.off', 'background' => 'fidelity.color.off',
        'size' => 'fidelity.type.off', 'weight' => 'fidelity.type.off', 'lineHeight' => 'fidelity.type.off', 'letterSpacing' => 'fidelity.type.off',
        'stroke' => 'fidelity.stroke.off', 'radius' => 'fidelity.radius.off', 'shadow' => 'fidelity.shadow.off',
    ];

    // What a look check's property is called in a problem's message.
    private const LOOK_NAMES = ['visibility' => 'visibility', 'colour' => 'colour', 'background' => 'background', 'size' => 'font size', 'weight' => 'weight', 'lineHeight' => 'line height', 'letterSpacing' => 'letter spacing', 'stroke' => 'stroke', 'radius' => 'corner radius', 'shadow' => 'shadow'];

    public const RANGE_CODES = ['overflow' => 'range.overflow', 'escape' => 'range.escape', 'collision' => 'range.collision', 'detach' => 'range.detach'];

    // A focus ring's codes (CONTRACTS §8): an element's keyboard focus ring that is not the Brand's (its style, width,
    // offset or colour, or corners that do not follow the box it fills), and one a box that clips it or the screen's
    // side cuts off.
    public const FOCUS_OFF = 'focus.ring.off';

    public const FOCUS_CUT = 'focus.cut';

    // A ring that cannot be seen on what it sits on (CONTRACTS §8, fidelity.js RING_CONTRAST): too little of a side
    // reads 3:1, which only a report that photographs the ring measures (Verify's).
    public const FOCUS_CONTRAST = 'focus.contrast';

    // The ratio a ring must read, and the share of each side that must: fidelity.js RING_CONTRAST's ratio and share,
    // which its messages name.
    public const RING_RATIO = 3;

    public const RING_SHARE = 0.9;

    // What a person does about a ring that cannot be seen: on a fill, the node that paints it takes the Background tone
    // of its fill, whose ink-accent the ring is; on an image, a video or a drawing, which no single colour reads on, the
    // ring takes two tones 9:1 apart, or sits on the element's own fill; on the page, the ring takes a colour that reads.
    private const CONTRAST_FIXES = [
        'fill' => 'Give “%s” the Background tone of its fill in the preset editor (Background › Background tone): the ring is that tone\'s ink-accent, which reads on it.',
        'media' => 'It sits on an image, a video or a drawing, where no single colour reads everywhere: give it a ring of two tones at least 9:1 apart, or one drawn on its own fill, in the preset editor under Focus › This element.',
        'page' => 'Give it a ring whose colour reads on the page in the preset editor, under Focus › This element.',
    ];

    // What a ring check's property is called in a problem's message, the unit its values are in, and what it is
    // compared with (fidelity.js compareRing()).
    private const RING_NAMES = ['style' => ['style', '', 'the Brand'], 'width' => ['width', ' px', 'the Brand'], 'offset' => ['offset', ' px', 'the Brand'], 'colour' => ['colour', '', 'the Brand'], 'corners' => ['corners', ' px', 'the box it fills']];

    // What a person does about a ring that is not the Brand's: on a button or a link, whose ring is its style preset's,
    // which figma/keyboard-looks gives an imported style that lacks it, and on any other element of the import, which an
    // import made before the ring has none of; and about a control over a video whose ring is off the media ring it
    // draws the band of (fidelity.js compareRing()'s against).
    private const RING_FIXES = [
        'button' => "Its ring is its style preset's: run php craft fields-library/figma/keyboard-looks, which gives the imported button and link styles the keyboard looks they lack and keeps every edit, or give that style the Brand's ring in the preset editor, under Focus › This element.",
        'node' => "Import it again: a new import gives each element the Brand's ring. Or give it the ring in the preset editor, under Focus › This element.",
        'media' => 'Its ring is the media ring of a control over a picture, a black outline with a white band against it: import it again, or give it that ring in the preset editor, under Focus › This element.',
    ];

    // Every property a ring check names: those above, the cut, and the ring a page without the Brand's skips.
    private const RING_PROPS = ['style', 'width', 'offset', 'colour', 'corners', 'cut', 'ring'];

    // Why a report a browser sends is refused when it holds a ring's contrast: only Verify, which photographs the ring
    // on the host, measures it.
    private const NO_CONTRAST = 'A page cannot photograph its frame, so a report a browser sends measures no focus ring\'s contrast.';

    // A node at a breakpoint has its box and its look checks, and a range entry a problem or two: a measurement with
    // many more findings than the plan's nodes is no browser's report.
    private const MAX_FINDINGS_PER_NODE = 8;

    // Pre:  $workspace holds the plan of component $handle (figma/plan); $lockNodes is its package lock's nodes
    //       (importer node => breakpoint => Figma layer) when the lock is of the plan's Figma node, else []
    // Post: returns {drafts, fidelity, sources, stale}: problems() of the plan's three documents and of
    //       verify/fidelity.json when the workspace holds one (fidelity true), the sources a check of them reads
    //       (sources()), stale true when that report is older than the plan's structure.json (verified before the
    //       last plan); throws \InvalidArgumentException naming the document
    //       when a plan document is missing or is not its schema, or the verify report is not figma-fidelity@1, and
    //       \JsonException when one is not JSON
    public static function fromWorkspace(Workspace $workspace, string $handle, array $lockNodes = []): array
    {
        $structure = Artifact::read($workspace->path(Workspace::STRUCTURE), Interpreter::SCHEMA);
        $styles = Artifact::read($workspace->path(Workspace::STYLES), Translator::SCHEMA);
        $content = Artifact::read($workspace->path(Workspace::CONTENT), Modeler::SCHEMA);
        $file = $workspace->path(self::FIDELITY);
        $fidelity = is_file($file) ? Artifact::read($file, self::FIDELITY_SCHEMA) : null;
        $stale = $fidelity !== null && (int) filemtime($file) < (int) filemtime($workspace->path(Workspace::STRUCTURE));

        return [
            'drafts' => self::problems($handle, $structure, $styles, $content, $fidelity, $lockNodes),
            'fidelity' => $fidelity !== null,
            'sources' => self::sources($fidelity),
            'stale' => $stale,
        ];
    }

    // Pre:  $fidelity is the figma-fidelity@1 report a check reads, or null without one
    // Post: returns the sources the check reads, whose problems it no longer finds it resolves (Line::check()): the
    //       plan's always, the report's boxes, looks and range with a report, its focus rings only when the report
    //       walked the focus: a browser that cannot show the keyboard's look walks none (measure.ts), and a report from
    //       before the walk has none, so their focus problems stay as they are; and the rings' contrast only when the
    //       report photographed them: Verify's does, a page cannot photograph its frame, and a report from before the
    //       measure has none
    public static function sources(?array $fidelity): array
    {
        return [
            ...Line::PLAN_SOURCES,
            ...($fidelity === null ? [] : [Problem::SOURCE_FIDELITY, Problem::SOURCE_RANGE]),
            ...(is_array($fidelity['focus'] ?? null) ? [Problem::SOURCE_FOCUS] : []),
            ...(is_array($fidelity['contrast'] ?? null) ? [Problem::SOURCE_CONTRAST] : []),
        ];
    }

    // Pre:  $fidelity is a report a browser sent (LineApi::check()) for component $handle's plan structure $structure
    //       and lock nodes $lockNodes
    // Post: returns why the report is not one the plan's measurement can give, or null: every breakpoint a registry
    //       breakpoint, every node, parent and with key a node of the plan or the lock, every width a number, every
    //       look a known property (one check each at most), every range problem's kind a text, the focus walked at
    //       every breakpoint or at none (focusRefusal()), no ring's contrast, which a page cannot photograph, and at
    //       most MAX_FINDINGS_PER_NODE findings per node and
    //       breakpoint. The report's
    //       keys become a problem's place and its values its message, which reports and the console print as the line's
    //       own: a browser is the client, so the shape is checked here
    public static function refusal(string $handle, array $structure, array $fidelity, array $lockNodes = []): ?string
    {
        $places = new Places($handle, $structure, $lockNodes);
        $breakpoints = array_flip(Versions::BREAKPOINT_ORDER);
        $findings = 0;
        $walked = is_array($fidelity['focus'] ?? null);
        if (array_key_exists('contrast', $fidelity)) {
            return self::NO_CONTRAST;
        }
        if (array_key_exists('focus', $fidelity) && !$walked) {
            return 'The focus is not a walk the plan measures.';
        }
        foreach ($fidelity['breakpoints'] as $bp => $at) {
            if (!isset($breakpoints[$bp]) || !is_array($at) || (isset($at['width']) && !is_int($at['width']) && !is_float($at['width']))) {
                return "The breakpoint “{$bp}” is not one the plan measures.";
            }
            if (array_key_exists('focus', $at) !== $walked) {
                return 'The focus is walked at every breakpoint or at none.';
            }
            if ($walked) {
                $refusal = self::focusRefusal($at['focus'], $places);
                if ($refusal !== null) {
                    return $refusal;
                }
                $findings += count($at['focus']['rings']);
            }
            foreach (['nodes' => $at['nodes'] ?? [], 'looks' => $at['looks']['nodes'] ?? []] as $kind => $nodes) {
                if (!is_array($nodes)) {
                    return "The {$kind} at {$bp} are not a map of nodes.";
                }
                foreach ($nodes as $key => $value) {
                    if (!$places->isKey((string) $key) || !is_array($value)) {
                        return 'A node the plan does not have was measured.';
                    }
                    $checks = $kind === 'looks' ? ($value['checks'] ?? []) : [];
                    if (!is_array($checks) || count($checks) > count(self::LOOK_NAMES)) {
                        return 'A node holds more look checks than the plan measures.';
                    }
                    foreach ($checks as $check) {
                        if (!is_array($check) || !is_string($check['prop'] ?? null) || !isset(self::LOOK_NAMES[$check['prop']])) {
                            return 'A look check names no property the plan measures.';
                        }
                    }
                    $findings++;
                }
            }
        }
        foreach ($fidelity['range'] as $at) {
            if (!is_array($at) || !is_string($at['breakpoint'] ?? null) || !isset($breakpoints[$at['breakpoint']]) || (isset($at['width']) && !is_int($at['width']) && !is_float($at['width'])) || !is_array($at['problems'] ?? [])) {
                return 'A range entry is not one the plan measures.';
            }
            foreach ($at['problems'] ?? [] as $problem) {
                if (is_array($problem) && isset($problem['kind']) && !is_string($problem['kind'])) {
                    return 'A range problem names no kind the plan measures.';
                }
                foreach (['node', 'parent', 'with'] as $field) {
                    if (!is_array($problem) || (isset($problem[$field]) && (!is_string($problem[$field]) || !$places->isKey($problem[$field])))) {
                        return 'A range problem names a node the plan does not have.';
                    }
                }
                $findings++;
            }
        }
        $cap = self::MAX_FINDINGS_PER_NODE * max(1, $places->size()) * count($breakpoints);

        return $findings > $cap ? "The measurement holds {$findings} findings, more than the plan's {$cap}." : null;
    }

    // Pre:  $focus is a breakpoint's focus in a report a browser sent; $places the plan's
    // Post: returns why it is not a walk the plan's measurement can give, or null: a list of rings, each at a node of
    //       the plan or the lock, its checks each a property compareRing() checks (one each at most), its cut a number
    //       of px by a node of the plan, the screen's side ('viewport') or a box's tag, as cutIn() names them, and no
    //       contrast, which a page cannot photograph
    private static function focusRefusal(mixed $focus, Places $places): ?string
    {
        if (!is_array($focus) || !is_array($focus['rings'] ?? null) || !array_is_list($focus['rings'])) {
            return 'A focus walk is not a list of rings.';
        }
        if (array_key_exists('contrast', $focus)) {
            return self::NO_CONTRAST;
        }
        foreach ($focus['rings'] as $ring) {
            if (!is_array($ring) || !is_string($ring['key'] ?? null) || !$places->isKey($ring['key'])) {
                return 'A focus ring of a node the plan does not have was measured.';
            }
            if (array_key_exists('contrast', $ring)) {
                return self::NO_CONTRAST;
            }
            $checks = $ring['checks'] ?? [];
            if (!is_array($checks) || count($checks) > count(self::RING_PROPS)) {
                return 'A focus ring holds more checks than the walk measures.';
            }
            foreach ($checks as $check) {
                if (!is_array($check) || !is_string($check['prop'] ?? null) || !in_array($check['prop'], self::RING_PROPS, true)) {
                    return 'A focus ring check names no property the walk measures.';
                }
            }
            $cut = $ring['cut'] ?? ['px' => 0, 'by' => null];
            $by = is_array($cut) ? ($cut['by'] ?? null) : null;
            if (!is_array($cut) || (isset($cut['px']) && !is_int($cut['px']) && !is_float($cut['px'])) || ($by !== null && (!is_string($by) || ($by !== 'viewport' && !$places->isKey($by) && preg_match('/^[a-z][a-z0-9-]{0,63}$/D', $by) !== 1)))) {
                return 'A focus ring is cut by no node, box or side the walk can name.';
            }
        }

        return null;
    }

    // Pre:  $structure, $styles and $content are the plan's figma-structure@1, figma-styles@1 and figma-content@1
    //       documents of component $handle; $fidelity is its figma-fidelity@1 verify report, or null; $lockNodes
    //       as fromWorkspace()
    // Post: returns the drafts, in finding order (the plan's issues by document, then the node boxes by breakpoint,
    //       then the node looks by breakpoint, then the range, then the focus rings by breakpoint): {key, source, code,
    //       severity, message, fix, target, figmaNodeId, cmsNode, presetUid, breakpoint}. Findings with the same key are one draft: the first one's place, the most severe
    //       severity, the distinct messages and fixes joined by a line break, within Problem::MESSAGE_MAX
    public static function problems(string $handle, array $structure, array $styles, array $content, ?array $fidelity, array $lockNodes = []): array
    {
        $places = new Places($handle, $structure, $lockNodes);
        $found = [];
        $documents = ['structure' => $structure, 'styles' => $styles, 'content' => $content];
        foreach (self::DOCUMENTS as $document => $module) {
            foreach ($documents[$document]['issues'] ?? [] as $issue) {
                if (($issue['severity'] ?? Issues::INFO) !== Issues::INFO) {
                    $found[] = self::fromIssue($issue, $module, $places);
                }
            }
        }
        if ($fidelity !== null) {
            array_push($found, ...self::fromBoxes($fidelity, $places), ...self::fromLooks($fidelity, $places), ...self::fromRange($fidelity, $places), ...self::fromFocus($fidelity, $places));
        }

        return self::merged($found);
    }

    // Pre:  $issue is a plan issue {code, severity, node, message, data} of a document of $module
    // Post: returns its draft: source 'contract' for a contract code, else the module its code names
    //       (interpret, translate, model), else $module; its node, its breakpoint (data.breakpoint), its Figma layer
    //       (data.figmaId at that breakpoint, else the node's), its preset (data.preset, a style variant's, else
    //       the default one when it names a node) and its fix (data.fix)
    private static function fromIssue(array $issue, string $module, Places $places): array
    {
        $code = (string) $issue['code'];
        $prefix = strstr($code, '.', true);
        $source = match (true) {
            $prefix === Problem::SOURCE_CONTRACT => Problem::SOURCE_CONTRACT,
            in_array($prefix, self::DOCUMENTS, true) => $prefix,
            default => $module,
        };
        $data = is_array($issue['data'] ?? null) ? $issue['data'] : [];
        $node = is_string($issue['node'] ?? null) ? $issue['node'] : null;
        $breakpoint = is_string($data['breakpoint'] ?? null) ? $data['breakpoint'] : null;
        $figmaId = Places::pick($data['figmaId'] ?? null, $breakpoint) ?? $places->figmaId($node, $breakpoint);
        $preset = is_string($data['preset'] ?? null) ? $data['preset'] : null;

        return self::draft($source, $code, (string) $issue['severity'], (string) $issue['message'], is_string($data['fix'] ?? null) ? $data['fix'] : null, $node ?? Places::pick($data['figmaId'] ?? null, $breakpoint), $figmaId, $node, $places->presetUid($node, $preset), $breakpoint);
    }

    // Pre:  $fidelity is a figma-fidelity@1 report
    // Post: returns a draft per node box not ok at a breakpoint (breakpoints in order, nodes in the report's
    //       order), its node the report's key (<id>, or <id>#<n> for a list's n-th item); one that moved with what
    //       places it (its `moved`, CONTRACTS §8) says so, and gives its offset without that move
    private static function fromBoxes(array $fidelity, Places $places): array
    {
        $drafts = [];
        foreach (self::ordered($fidelity['breakpoints'] ?? []) as $bp => $at) {
            $missing = [];
            foreach ($at['nodes'] ?? [] as $key => $box) {
                if (($box['ok'] ?? true) === false && ($box['figma'] ?? null) !== null && ($box['render'] ?? null) === null) {
                    $missing[(string) $key] = true;
                }
            }
            foreach ($at['nodes'] ?? [] as $key => $box) {
                if (($box['ok'] ?? true) !== false) {
                    continue;
                }
                $key = (string) $key;
                $isMissing = ($box['figma'] ?? null) !== null && ($box['render'] ?? null) === null;
                if ($isMissing) {
                    $ancestorMissing = false;
                    for ($parent = $places->parentKey($key); $parent !== null; $parent = $places->parentKey($parent)) {
                        if (isset($missing[$parent])) {
                            $ancestorMissing = true;
                            break;
                        }
                    }
                    if ($ancestorMissing) {
                        continue;
                    }
                }
                $id = $places->idOf($key);
                $label = $places->label($id);
                $width = isset($at['width']) ? " ({$at['width']} px)" : '';
                [$code, $message] = match (true) {
                    ($box['figma'] ?? null) === null => [self::FIDELITY_SHOWN, "“{$label}” renders at {$bp}{$width}, where Figma has no layer."],
                    ($box['render'] ?? null) === null => [self::FIDELITY_MISSING, "“{$label}” does not render at {$bp}{$width}, where Figma has it."],
                    default => [self::FIDELITY_OFF, self::offMessage($box, $label, (string) $bp, $width, $fidelity['tolerancePx'] ?? null)],
                };
                $drafts[] = self::draft(Problem::SOURCE_FIDELITY, $code, Issues::WARNING, $message, null, $key, $places->figmaId($key, (string) $bp), $id, $places->presetUid($id, null), (string) $bp);
            }
        }

        return $drafts;
    }

    // Pre:  $fidelity is a figma-fidelity@1 report
    // Post: returns a draft per node, breakpoint and kind of look check that fails there (breakpoints in order, nodes
    //       in the report's order, CONTRACTS §8): fidelity.visibility.off, fidelity.color.off (its text's colour or its
    //       background) and fidelity.type.off (its font size, weight, line height or letter spacing), the message naming
    //       each failing property with the render's value and Figma's; a report from before looks has none
    private static function fromLooks(array $fidelity, Places $places): array
    {
        $drafts = [];
        $grouped = [];
        $index = [];
        foreach (self::ordered($fidelity['breakpoints'] ?? []) as $bp => $at) {
            foreach ($at['looks']['nodes'] ?? [] as $key => $look) {
                if (($look['ok'] ?? true) !== false) {
                    continue;
                }
                $failed = [];
                foreach ($look['checks'] ?? [] as $check) {
                    if (!isset($check['skipped']) && ($check['ok'] ?? true) === false) {
                        $failed[self::LOOK_CODES[$check['prop']] ?? self::LOOK_CODES['size']][] = $check;
                    }
                }
                $key = (string) $key;
                $id = $places->idOf($key);
                $width = isset($at['width']) ? " ({$at['width']} px)" : '';
                foreach ($failed as $code => $checks) {
                    $what = implode('; ', array_map(static fn (array $check): string => sprintf('%s %s where Figma has %s', self::LOOK_NAMES[$check['prop']] ?? $check['prop'], self::shown($check['render'] ?? null), self::shown($check['figma'] ?? null)), $checks));
                    $message = "“{$places->label($id)}” at {$bp}{$width} draws its {$what}.";
                    if ($code === 'fidelity.color.off' || $code === 'fidelity.stroke.off') {
                        $groupKey = "{$id}\0{$bp}\0{$code}\0{$what}";
                        if (isset($index[$groupKey])) {
                            $pos = $index[$groupKey];
                            $grouped[$pos]['count']++;
                            continue;
                        }
                        $index[$groupKey] = count($grouped);
                        $grouped[] = [
                            'pos' => count($drafts),
                            'count' => 1,
                            'message' => $message,
                            'source' => Problem::SOURCE_FIDELITY,
                            'code' => $code,
                            'key' => $key,
                            'figmaId' => $places->figmaId($key, (string) $bp),
                            'id' => $id,
                            'presetUid' => $places->presetUid($id, null),
                            'bp' => (string) $bp,
                        ];
                    }
                    $drafts[] = self::draft(Problem::SOURCE_FIDELITY, $code, Issues::WARNING, $message, null, $key, $places->figmaId($key, (string) $bp), $id, $places->presetUid($id, null), (string) $bp);
                }
            }
        }
        foreach ($grouped as $group) {
            if ($group['count'] > 1) {
                $drafts[$group['pos']] = self::draft(
                    $group['source'],
                    $group['code'],
                    Issues::WARNING,
                    $group['message'] . " ({$group['count']} items)",
                    null,
                    $group['key'],
                    $group['figmaId'],
                    $group['id'],
                    $group['presetUid'],
                    $group['bp'],
                );
            }
        }

        return $drafts;
    }

    // Pre:  $value is a look check's value
    // Post: returns it as a message writes it
    private static function shown(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : (string) json_encode($value);
    }

    // Pre:  $fidelity is a figma-fidelity@1 report
    // Post: returns a draft per problem of its range (CONTRACTS §8), at the breakpoint whose range the width is in
    private static function fromRange(array $fidelity, Places $places): array
    {
        $drafts = [];
        foreach ($fidelity['range'] ?? [] as $at) {
            $bp = (string) ($at['breakpoint'] ?? '');
            $width = self::number($at['width'] ?? null);
            foreach ($at['problems'] ?? [] as $problem) {
                $kind = (string) ($problem['kind'] ?? '');
                $code = self::RANGE_CODES[$kind] ?? null;
                if ($code === null) {
                    continue;
                }
                $node = is_string($problem['node'] ?? null) ? $problem['node'] : null;
                $id = $node === null ? null : $places->idOf($node);
                $by = self::number($problem['by'] ?? null);
                $message = match ($kind) {
                    'overflow' => "At {$width} px ({$bp}) the page scrolls sideways by {$by} px.",
                    'escape' => sprintf('At %s px (%s) “%s” leaves “%s” by %s px.', $width, $bp, $places->label($id), $places->label(is_string($problem['parent'] ?? null) ? $places->idOf($problem['parent']) : null), $by),
                    'detach' => sprintf('At %s px (%s) “%s” no longer fills the width of “%s”, as Figma declares: its sides are %s px off.', $width, $bp, $places->label($id), $places->label(is_string($problem['parent'] ?? null) ? $places->idOf($problem['parent']) : null), $by),
                    default => sprintf('At %s px (%s) “%s” runs into “%s” by %s px.', $width, $bp, $places->label($id), $places->label(is_string($problem['with'] ?? null) ? $places->idOf($problem['with']) : null), $by),
                };
                $drafts[] = self::draft(Problem::SOURCE_RANGE, $code, Issues::WARNING, $message, null, $node, $places->figmaId($node, $bp), $id, $places->presetUid($id, null), $bp === '' ? null : $bp);
            }
        }

        return $drafts;
    }

    // Pre:  $fidelity is a figma-fidelity@1 report
    // Post: returns, per ring of its focus walk that fails (breakpoints in order, rings in the walk's, CONTRACTS §8), a
    //       focus.ring.off draft naming each property off with the render's value and what it should be, the Brand's or,
    //       for a ring checked against the media ring, that ring's, its fix what a person does about it (RING_FIXES, by
    //       whether it is the media ring or the element a button of a style preset), a focus.cut draft
    //       saying by how much and by what the ring is cut off, and a focus.contrast draft (source contrast) naming each
    //       side's share that changes by 3:1 and what the ring sits on, its fix by what that paints (CONTRAST_FIXES), at
    //       the ring's node; a report without the walk has none, and one without the contrast none of the last
    private static function fromFocus(array $fidelity, Places $places): array
    {
        $drafts = [];
        foreach (self::ordered($fidelity['breakpoints'] ?? []) as $bp => $at) {
            $width = isset($at['width']) ? " ({$at['width']} px)" : '';
            foreach ($at['focus']['rings'] ?? [] as $ring) {
                $key = (string) $ring['key'];
                $id = $places->idOf($key);
                $label = $places->label($id);
                $place = [$key, $places->figmaId($key, (string) $bp), $id, $places->presetUid($id, null), (string) $bp];
                if (($ring['contrast']['ok'] ?? null) === false) {
                    $drafts[] = self::contrastDraft($ring['contrast'], $label, "{$bp}{$width}", $places, $place);
                }
                if (($ring['ok'] ?? true) !== false) {
                    continue;
                }
                $off = [];
                $cut = false;
                $media = ($ring['against'] ?? null) === 'media';
                foreach ($ring['checks'] ?? [] as $check) {
                    if (isset($check['skipped']) || ($check['ok'] ?? true) !== false) {
                        continue;
                    }
                    if (!isset(self::RING_NAMES[$check['prop']])) {
                        $cut = $cut || $check['prop'] === 'cut';
                        continue;
                    }
                    [$name, $unit, $against] = self::RING_NAMES[$check['prop']];
                    $against = $media && $against === 'the Brand' ? 'the media ring' : $against;
                    $off[] = sprintf('%s %s%s where %s has %s%s', $name, self::shown($check['render'] ?? null), $unit, $against, self::shown($check['brand'] ?? null), $unit);
                }
                if ($off !== []) {
                    $drafts[] = self::draft(Problem::SOURCE_FOCUS, self::FOCUS_OFF, Issues::WARNING, "“{$label}” at {$bp}{$width} draws its keyboard focus ring with " . implode('; ', $off) . '.', self::RING_FIXES[$media ? 'media' : ($places->isButton($id) ? 'button' : 'node')], ...$place);
                }
                if ($cut) {
                    $drafts[] = self::draft(Problem::SOURCE_FOCUS, self::FOCUS_CUT, Issues::WARNING, "“{$label}” at {$bp}{$width} has its keyboard focus ring cut off by " . self::number($ring['cut']['px'] ?? null) . ' px by ' . self::cutter($ring['cut']['by'] ?? null, $places) . '.', null, ...$place);
                }
            }
        }

        return $drafts;
    }

    // Pre:  $contrast is a ring's contrast that does not hold (shoot.mjs contrastOf(): {sides, ok, over}); $label its
    //       element's name, $at its breakpoint and width as a message writes them, $place its draft's place
    // Post: returns its focus.contrast draft: each side in the shots with the share of it where the ring reads 3:1, what
    //       it sits on (a node of the plan, else the page), and the fix for what that paints
    private static function contrastDraft(array $contrast, string $label, string $at, Places $places, array $place): array
    {
        $sides = array_filter(is_array($contrast['sides'] ?? null) ? $contrast['sides'] : [], static fn (mixed $share): bool => is_int($share) || is_float($share));
        $shares = implode(', ', array_map(static fn (string $side, int|float $share): string => (int) round($share * 100) . " % of its {$side}", array_keys($sides), $sides));
        $over = is_array($contrast['over'] ?? null) ? $contrast['over'] : null;
        $node = is_string($over['node'] ?? null) && $places->isKey($over['node']) ? $places->idOf($over['node']) : null;
        $on = $node === null ? 'the page' : '“' . $places->label($node) . '”';
        $fix = ($over['media'] ?? false) === true ? self::CONTRAST_FIXES['media'] : ($node === null ? self::CONTRAST_FIXES['page'] : sprintf(self::CONTRAST_FIXES['fill'], $places->label($node)));

        return self::draft(Problem::SOURCE_CONTRAST, self::FOCUS_CONTRAST, Issues::WARNING, "“{$label}” at {$at} draws a keyboard focus ring that cannot be seen on {$on}: it reads " . self::RING_RATIO . ":1 along {$shares}, where each side needs " . (int) round(self::RING_SHARE * 100) . ' %.', $fix, ...$place);
    }

    // Pre:  $by is what cuts a ring off, as cutIn() names it: a node's id, 'viewport' for the screen's side, else a
    //       box's tag
    // Post: returns it as a message writes it: the node's name, the screen's side, or the box by its tag
    private static function cutter(mixed $by, Places $places): string
    {
        return match (true) {
            $by === 'viewport' => "the screen's side",
            is_string($by) && $places->isKey($by) => '“' . $places->label($places->idOf($by)) . '”',
            default => 'a <' . self::shown($by) . '> box',
        };
    }

    // Pre:  $keyNode is the node the key names (the importer node, else the Figma layer)
    // Post: returns the draft, its target the source's default and its key Problem::key(), its message and fix within
    //       Problem::MESSAGE_MAX
    private static function draft(string $source, string $code, string $severity, string $message, ?string $fix, ?string $keyNode, ?string $figmaId, ?string $cmsNode, ?string $presetUid, ?string $breakpoint): array
    {
        return [
            'key' => Problem::key($source, $code, $keyNode, $breakpoint),
            'source' => $source,
            'code' => $code,
            'severity' => $severity,
            'message' => mb_substr($message, 0, Problem::MESSAGE_MAX),
            'fix' => $fix === null ? null : mb_substr($fix, 0, Problem::MESSAGE_MAX),
            'target' => Problem::defaultTarget($source),
            'figmaNodeId' => $figmaId,
            'cmsNode' => $cmsNode,
            'presetUid' => $presetUid,
            'breakpoint' => $breakpoint,
        ];
    }

    // Pre:  $drafts are draft()s
    // Post: returns one draft per key, in the order of each key's first finding, as problems() describes
    private static function merged(array $drafts): array
    {
        $rank = [Issues::INFO => 0, Issues::WARNING => 1, Issues::ERROR => 2];
        $byKey = [];
        $seen = [];
        foreach ($drafts as $draft) {
            $key = $draft['key'];
            if (!isset($byKey[$key])) {
                $byKey[$key] = $draft;
                continue;
            }
            $kept = &$byKey[$key];
            if (($rank[$draft['severity']] ?? 0) > ($rank[$kept['severity']] ?? 0)) {
                $kept['severity'] = $draft['severity'];
            }
            foreach (['message', 'fix'] as $field) {
                // A set of the lines joined so far keeps a key's merge linear, and the stored text within its column.
                $seen[$key][$field] ??= $kept[$field] === null ? [] : array_fill_keys(explode("\n", $kept[$field]), true);
                $line = $draft[$field];
                if ($line === null || isset($seen[$key][$field][$line])) {
                    continue;
                }
                $joined = $kept[$field] === null ? $line : "{$kept[$field]}\n{$line}";
                if (mb_strlen($joined) <= Problem::MESSAGE_MAX) {
                    $kept[$field] = $joined;
                    $seen[$key][$field][$line] = true;
                }
            }
            unset($kept);
        }

        return array_values($byKey);
    }

    // Pre:  $map is keyed by breakpoint
    // Post: returns it in breakpoint order (Versions::BREAKPOINT_ORDER), any other key after them
    private static function ordered(array $map): array
    {
        uksort($map, static function (int|string $a, int|string $b): int {
            $order = array_flip(Versions::BREAKPOINT_ORDER);

            return [$order[$a] ?? 99, (string) $a] <=> [$order[$b] ?? 99, (string) $b];
        });

        return $map;
    }

    // Pre:  none
    // Post: returns $value as the report writes a length (rounded to 0.01, no trailing zeros), '?' for none
    private static function number(mixed $value): string
    {
        if (!is_int($value) && !is_float($value)) {
            return '?';
        }
        $text = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    // Pre:  $box is a fidelity node that renders off its Figma box; $width is ' (<n> px)' or ''
    // Post: returns its problem's message: by how much and where, and, when it moved with its container or the
    //       element before it, that move and its offset without it
    private static function offMessage(array $box, string $label, string $bp, string $width, mixed $tolerance): string
    {
        $delta = is_array($box['delta'] ?? null) ? $box['delta'] : [];
        $moved = is_array($box['moved'] ?? null) ? $box['moved'] : [];
        $at = sprintf('“%s” is %s px off its Figma box at %s%s (tolerance %s px)', $label, self::number($box['off'] ?? null), $bp, $width, self::number($tolerance));
        if (array_filter($moved) === []) {
            return "{$at}: " . self::delta($delta) . '.';
        }
        $own = $delta;
        foreach ($moved as $axis => $value) {
            if (is_numeric($own[$axis] ?? null) && is_numeric($value)) {
                $own[$axis] = round($own[$axis] - $value, 2);
            }
        }

        return "{$at}, not counting the " . self::delta($moved, ['x', 'y']) . ' it moves with its container or the element before it: ' . self::delta($own) . '.';
    }

    // Pre:  $delta is a box delta {x, y, w, h}; $axes the ones to write
    // Post: returns it as 'x +3, y -12, w 0, h 0'
    private static function delta(array $delta, array $axes = ['x', 'y', 'w', 'h']): string
    {
        $parts = [];
        foreach ($axes as $axis) {
            $value = $delta[$axis] ?? null;
            $parts[] = $axis . ' ' . ((is_int($value) || is_float($value)) && $value > 0 ? '+' : '') . self::number($value);
        }

        return implode(', ', $parts);
    }
}
