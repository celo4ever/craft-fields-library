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
 * purpose, CONTRACTS §11), and the verify report's node boxes that are not ok at a breakpoint and its range
 * problems. Each draft has its source, default target, place (the Figma layer, the importer node, the preset,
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

    // A node at a breakpoint has its box and its look checks, and a range entry a problem or two: a measurement with
    // many more findings than the plan's nodes is no browser's report.
    private const MAX_FINDINGS_PER_NODE = 8;

    // Pre:  $workspace holds the plan of component $handle (figma/plan); $lockNodes is its package lock's nodes
    //       (importer node => breakpoint => Figma layer) when the lock is of the plan's Figma node, else []
    // Post: returns {drafts, fidelity, stale}: problems() of the plan's three documents and of verify/fidelity.json
    //       when the workspace holds one (fidelity true), stale true when that report is older than the plan's
    //       structure.json (verified before the last plan); throws \InvalidArgumentException naming the document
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
            'stale' => $stale,
        ];
    }

    // Pre:  $fidelity is a report a browser sent (LineApi::check()) for component $handle's plan structure $structure
    //       and lock nodes $lockNodes
    // Post: returns why the report is not one the plan's measurement can give, or null: every breakpoint a registry
    //       breakpoint, every node, parent and with key a node of the plan or the lock, every width a number, every
    //       look a known property (one check each at most), every range problem's kind a text, and at most MAX_FINDINGS_PER_NODE findings per node and
    //       breakpoint. The report's
    //       keys become a problem's place and its values its message, which reports and the console print as the line's
    //       own: a browser is the client, so the shape is checked here
    public static function refusal(string $handle, array $structure, array $fidelity, array $lockNodes = []): ?string
    {
        $places = new Places($handle, $structure, $lockNodes);
        $breakpoints = array_flip(Versions::BREAKPOINT_ORDER);
        $findings = 0;
        foreach ($fidelity['breakpoints'] as $bp => $at) {
            if (!isset($breakpoints[$bp]) || !is_array($at) || (isset($at['width']) && !is_int($at['width']) && !is_float($at['width']))) {
                return "The breakpoint “{$bp}” is not one the plan measures.";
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

    // Pre:  $structure, $styles and $content are the plan's figma-structure@1, figma-styles@1 and figma-content@1
    //       documents of component $handle; $fidelity is its figma-fidelity@1 verify report, or null; $lockNodes
    //       as fromWorkspace()
    // Post: returns the drafts, in finding order (the plan's issues by document, then the node boxes by breakpoint,
    //       then the node looks by breakpoint, then the range): {key, source, code, severity, message, fix, target, figmaNodeId, cmsNode, presetUid,
    //       breakpoint}. Findings with the same key are one draft: the first one's place, the most severe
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
            array_push($found, ...self::fromBoxes($fidelity, $places), ...self::fromLooks($fidelity, $places), ...self::fromRange($fidelity, $places));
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
            foreach ($at['nodes'] ?? [] as $key => $box) {
                if (($box['ok'] ?? true) !== false) {
                    continue;
                }
                $key = (string) $key;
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
                    $drafts[] = self::draft(Problem::SOURCE_FIDELITY, $code, Issues::WARNING, "“{$places->label($id)}” at {$bp}{$width} draws its {$what}.", null, $key, $places->figmaId($key, (string) $bp), $id, $places->presetUid($id, null), (string) $bp);
                }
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
