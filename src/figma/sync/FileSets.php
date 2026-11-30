<?php

namespace celo4ever\fieldslibrary\figma\sync;

use celo4ever\fieldslibrary\figma\toolkit\Naming;

/**
 * A Figma file's component sets and their Dev Mode status (docs/figma/ASSEMBLY-LINE.md §4), read from its
 * GET /v1/files payload at DEPTH. Figma marks Ready for dev only on a top-level node of a page or a direct child of
 * a section, so a set is read there: on a page, or in a section. A set inside any other top-level node (a frame) is
 * listed with a warning while it has no mark, since Figma cannot give it one there. Every name is one line
 * (Naming::line()). Pure.
 *
 * @internal
 */
final class FileSets
{
    // The document (0), its pages (1), their top-level nodes (2) and those nodes' children (3): a set on a page is at
    // 2, a set in a section at 3, and so is a set in a top-level frame, which is warned. Nothing deeper comes back
    // (REST's componentSets map then lists only the returned nodes' sets), so an imported set deeper than that is
    // found through its lock instead (FigmaSync).
    public const DEPTH = 3;

    public const NONE = 'none';

    public const READY = 'ready';

    public const COMPLETED = 'completed';

    public const UNKNOWN = 'unknown';

    // REST devStatus.type => the line's Figma status.
    private const STATUSES = ['NONE' => self::NONE, 'READY_FOR_DEV' => self::READY, 'COMPLETED' => self::COMPLETED];

    // Pre:  $file is a FigmaSource::file() payload at DEPTH or deeper; $also lists node ids to read whatever their type
    //       (an import of a single component)
    // Post: returns {fileName, version, lastModified, sets}: sets lists, in document order, every COMPONENT_SET, and
    //       every node $also names, that is a top-level node of a page or a child of one, as {nodeId, name, figmaStatus,
    //       page, parent, warnings}: figmaStatus is status() of its own devStatus; page the page's name; parent
    //       {id, name, type} of the top-level node it is in, or null on the page; warnings [{code, message}]:
    //       sync.set.nested for a set without a mark in a top-level node other than a section,
    //       sync.set.section_marked for one without a mark whose section has one, sync.status.unknown for a devStatus
    //       the line does not know
    public static function read(array $file, array $also = []): array
    {
        $wanted = static fn (array $node): bool => ($node['type'] ?? null) === 'COMPONENT_SET' || in_array((string) ($node['id'] ?? ''), $also, true);
        $sets = [];
        foreach (self::children($file['document'] ?? null) as $page) {
            $pageName = Naming::line((string) ($page['name'] ?? ''));
            foreach (self::children($page) as $top) {
                if ($wanted($top)) {
                    $sets[] = self::set($top, $pageName, null);
                }
                if (($top['type'] ?? null) === 'COMPONENT_SET') {
                    continue;
                }
                foreach (self::children($top) as $child) {
                    if ($wanted($child)) {
                        $sets[] = self::set($child, $pageName, $top);
                    }
                }
            }
        }

        return [
            'fileName' => Naming::line((string) ($file['name'] ?? '')),
            'version' => (string) ($file['version'] ?? ''),
            'lastModified' => (string) ($file['lastModified'] ?? ''),
            'sets' => $sets,
        ];
    }

    // Pre:  $devStatus is a REST node's devStatus value (absent: null)
    // Post: returns the line's Figma status: none for no status (absent, null, or type NONE), ready for
    //       READY_FOR_DEV, completed for COMPLETED, and unknown for any other value
    public static function status(mixed $devStatus): string
    {
        if ($devStatus === null) {
            return self::NONE;
        }
        $type = is_array($devStatus) ? ($devStatus['type'] ?? null) : null;

        return $type === null ? self::NONE : (self::STATUSES[$type] ?? self::UNKNOWN);
    }

    // Pre:  $node is a COMPONENT_SET (or a node read() was asked for) of page $page, in the top-level node $parent
    //       (null: on the page)
    // Post: returns its read() entry
    private static function set(array $node, string $page, ?array $parent): array
    {
        $status = self::status($node['devStatus'] ?? null);
        $parentName = Naming::line((string) ($parent['name'] ?? ''));
        $warnings = [];
        if ($status === self::UNKNOWN) {
            $warnings[] = ['code' => 'sync.status.unknown', 'message' => sprintf('Figma gives it the status %s, which the line does not know: it reads Ready for dev and Completed.', json_encode($node['devStatus']['type'] ?? null))];
        }
        if ($status === self::NONE && $parent !== null) {
            $isSection = ($parent['type'] ?? null) === 'SECTION';
            if (!$isSection) {
                $warnings[] = ['code' => 'sync.set.nested', 'message' => sprintf('It is inside «%s» (%s), where Figma cannot mark it Ready for dev: move it onto its page or into a section.', $parentName, strtolower((string) ($parent['type'] ?? 'node')))];
            } elseif (self::status($parent['devStatus'] ?? null) !== self::NONE) {
                $warnings[] = ['code' => 'sync.set.section_marked', 'message' => sprintf('Its section «%s» is marked, the set is not: the line reads the set\'s own mark, so mark the set.', $parentName)];
            }
        }

        return [
            'nodeId' => (string) ($node['id'] ?? ''),
            'name' => Naming::line((string) ($node['name'] ?? '')),
            'figmaStatus' => $status,
            'page' => $page,
            'parent' => $parent === null ? null : ['id' => (string) ($parent['id'] ?? ''), 'name' => $parentName, 'type' => (string) ($parent['type'] ?? '')],
            'warnings' => $warnings,
        ];
    }

    // Pre:  none
    // Post: returns $node's children that are nodes, in order ([] for none or no node)
    private static function children(mixed $node): array
    {
        $children = is_array($node) ? ($node['children'] ?? null) : null;

        return is_array($children) ? array_values(array_filter($children, 'is_array')) : [];
    }
}
