<?php

namespace celo4ever\fieldslibrary\line;

/**
 * Which item of the line a component handle's command is about, and where its nodes are (docs/figma/ASSEMBLY-LINE.md
 * §2, §6): a check is about the Figma node its workspace's plan was pulled from, a review about the package's when
 * there is one. The item is imported when the package's lock names that same node, and only then does the lock's
 * import fingerprint and node map count for it. Pure over what the caller read.
 *
 * @internal
 */
final class Subject
{
    // Pre:  $structure is the workspace's figma-structure@1 plan of component $handle; $source is the package's
    //       ImportCatalog source, or null when no package is built; $lockNodes the package lock's nodes
    // Post: returns [ItemRef, Places] of the plan's Figma node: imported, with the lock's import fingerprint and
    //       nodes, when the lock names that node
    public static function forCheck(string $handle, array $structure, ?array $source, array $lockNodes): array
    {
        $plan = $structure['source'] ?? [];
        $ref = $source !== null && self::matches($source, $plan)
            ? ItemRef::ofImport($handle, $source)
            : new ItemRef((string) ($plan['fileKey'] ?? ''), (string) ($plan['nodeId'] ?? ''), self::name($plan), $handle);

        return [$ref, new Places($handle, $structure, $ref->imported ? $lockNodes : [])];
    }

    // Pre:  as forCheck(), $structure null when the workspace holds no plan
    // Post: returns [ItemRef, Places] of the package's Figma node when one is built, its plan's nodes counted only when
    //       the plan is of that node; else of the plan's node, not imported; null when there is neither
    public static function forReview(string $handle, ?array $source, ?array $structure, array $lockNodes): ?array
    {
        if ($source !== null) {
            $samePlan = $structure !== null && self::matches($source, $structure['source'] ?? []);

            return [ItemRef::ofImport($handle, $source), new Places($handle, $samePlan ? $structure : [], $lockNodes)];
        }
        if ($structure === null || !is_string($structure['source']['fileKey'] ?? null) || !is_string($structure['source']['nodeId'] ?? null)) {
            return null;
        }

        return self::forCheck($handle, $structure, null, []);
    }

    // Pre:  none
    // Post: returns whether the catalogue source $source names the Figma node of the plan source $plan
    private static function matches(array $source, array $plan): bool
    {
        return ($source['fileKey'] ?? null) === ($plan['fileKey'] ?? false) && ($source['nodeId'] ?? null) === ($plan['nodeId'] ?? false);
    }

    // Pre:  none
    // Post: returns the Figma set's name a plan source holds (rootName), or null
    private static function name(array $plan): ?string
    {
        return is_string($plan['rootName'] ?? null) && $plan['rootName'] !== '' ? $plan['rootName'] : null;
    }
}
