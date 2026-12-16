<?php

namespace celo4ever\fieldslibrary\line;

/**
 * A problem of an import (docs/figma/ASSEMBLY-LINE.md §2): what is wrong, where, and where it is fixed. Its
 * vocabulary and its pure rules: the default target of each source, the stable key a check matches a finding
 * by, and the payload the commands and the CP read.
 *
 * @internal
 */
final class Problem
{
    // Where a problem comes from: the plan's issues by module (a design-contract issue is 'contract' whichever
    // module finds it), the verify report's node boxes and looks, its ranges, its keyboard focus rings and their
    // contrast on what they sit on, which only a report that photographs them measures, or a person.
    public const SOURCE_CONTRACT = 'contract';

    public const SOURCE_INTERPRET = 'interpret';

    public const SOURCE_TRANSLATE = 'translate';

    public const SOURCE_MODEL = 'model';

    public const SOURCE_FIDELITY = 'fidelity';

    public const SOURCE_RANGE = 'range';

    public const SOURCE_FOCUS = 'focus';

    public const SOURCE_CONTRAST = 'contrast';

    public const SOURCE_MANUAL = 'manual';

    // Each source with the target a problem of it starts with.
    public const SOURCES = [
        self::SOURCE_CONTRACT => self::TARGET_FIGMA,
        self::SOURCE_INTERPRET => self::TARGET_FIGMA,
        self::SOURCE_TRANSLATE => self::TARGET_IMPORTER,
        self::SOURCE_MODEL => self::TARGET_IMPORTER,
        self::SOURCE_FIDELITY => self::TARGET_IMPORTER,
        self::SOURCE_RANGE => self::TARGET_IMPORTER,
        self::SOURCE_FOCUS => self::TARGET_IMPORTER,
        self::SOURCE_CONTRAST => self::TARGET_PRESET,
        self::SOURCE_MANUAL => null,
    ];

    // What a measured problem (a verify source's) was measured on: the import's package as Build wrote it (figma/check
    // reading the workspace's verify report), or the stored presets the site renders («Check automatically»). Only a
    // check of the same subject resolves it, since the other one does not see what it measured.
    public const SUBJECT_PACKAGE = 'package';

    public const SUBJECT_PRESETS = 'presets';

    public const SUBJECTS = [self::SUBJECT_PACKAGE, self::SUBJECT_PRESETS];

    // Where a problem is fixed, in the report's order, with their labels (translated by the caller).
    public const TARGET_FIGMA = 'figma';

    public const TARGET_PRESET = 'preset';

    public const TARGET_IMPORTER = 'importer';

    public const TARGETS = [
        self::TARGET_FIGMA => 'In Figma',
        self::TARGET_PRESET => 'In the preset editor',
        self::TARGET_IMPORTER => 'In the importer',
    ];

    public const STATUS_OPEN = 'open';

    public const STATUS_SENT = 'sent';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_SENT, self::STATUS_RESOLVED, self::STATUS_DISMISSED];

    // The statuses of a problem still to fix: Ok needs none of them.
    public const UNRESOLVED = [self::STATUS_OPEN, self::STATUS_SENT];

    // The statuses a person sets on a problem.
    public const CLOSING = [self::STATUS_RESOLVED, self::STATUS_DISMISSED];

    // Longest message a person may write, in characters.
    public const MESSAGE_MAX = 5000;

    // Pre:  $importerQa says whether the site offers the importer target (Settings::$importerQa)
    // Post: returns the targets offered, target => label, in TARGETS order: all three with $importerQa, else Figma
    //       and the preset editor, the places a site's own team fixes a problem in
    public static function targets(bool $importerQa): array
    {
        return $importerQa ? self::TARGETS : array_diff_key(self::TARGETS, [self::TARGET_IMPORTER => true]);
    }

    // Pre:  $source is one of SOURCES' keys but manual; $importerQa as targets()'s
    // Post: returns the target a problem of $source starts with (§2); without the importer target, a source that
    //       would start there starts in the preset editor, where the site's team adjusts what the import gave
    public static function defaultTarget(string $source, bool $importerQa = true): string
    {
        $target = self::SOURCES[$source] ?? throw new \InvalidArgumentException("No default target for a {$source} problem.");

        return !$importerQa && $target === self::TARGET_IMPORTER ? self::TARGET_PRESET : $target;
    }

    // Pre:  $node is the importer node the finding names (with '#<n>' for a list's n-th item), else its Figma
    //       layer, else null; $breakpoint is the breakpoint it is at, or null
    // Post: returns the stable key of an automatic problem (§2): a sha1 of its source, code, node and
    //       breakpoint, so the same finding in a later check has the same key
    public static function key(string $source, string $code, ?string $node, ?string $breakpoint): string
    {
        return sha1(implode("\0", [$source, $code, $node ?? '', $breakpoint ?? '']));
    }

    // Pre:  $row is a stored problem row
    // Post: returns the problem as the line reads it: {id, itemId, source, code, severity, message, fix, plain, target,
    //       figmaNodeId, cmsNode, presetUid, breakpoint, key, status, channelRef, createdBy, resolvedBy,
    //       resolvedAt, dateCreated, dateUpdated}, ids as integers, dates as ISO 8601 UTC strings (Dates::iso()),
    //       plain its code's explanation in the guide's words ({what, fix}, ProblemTexts::of(), null without one)
    //       and every other value a string or null
    public static function payload(array $row): array
    {
        $string = static fn (string $key): ?string => isset($row[$key]) && $row[$key] !== '' ? (string) $row[$key] : null;
        $int = static fn (string $key): ?int => isset($row[$key]) && $row[$key] !== '' ? (int) $row[$key] : null;

        return [
            'id' => (int) $row['id'],
            'itemId' => (int) $row['itemId'],
            'source' => (string) $row['source'],
            'code' => $string('code'),
            'severity' => $string('severity'),
            'message' => (string) $row['message'],
            'fix' => $string('fix'),
            'plain' => ProblemTexts::of($string('code'), $string('severity')),
            'target' => (string) $row['target'],
            'figmaNodeId' => $string('figmaNodeId'),
            'cmsNode' => $string('cmsNode'),
            'presetUid' => $string('presetUid'),
            'breakpoint' => $string('breakpoint'),
            'key' => $string('key'),
            'status' => (string) $row['status'],
            'channelRef' => $string('channelRef'),
            'createdBy' => $int('createdBy'),
            'resolvedBy' => $int('resolvedBy'),
            'resolvedAt' => Dates::iso($row['resolvedAt'] ?? null),
            'dateCreated' => Dates::iso($row['dateCreated'] ?? null),
            'dateUpdated' => Dates::iso($row['dateUpdated'] ?? null),
        ];
    }

    // Pre:  $problem is a payload()
    // Post: returns whether it is still to fix: open or sent
    public static function unresolved(array $problem): bool
    {
        return in_array($problem['status'], self::UNRESOLVED, true);
    }
}
