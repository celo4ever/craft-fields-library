<?php

namespace celo4ever\fieldslibrary\figma\extract;

use celo4ever\fieldslibrary\figma\toolkit\Artifact;

/**
 * A component set's Figma fingerprint (docs/figma/ASSEMBLY-LINE.md §4): the identity of the set's own subtree as
 * SnapshotBuilder trims it, the snapshot's root and each variant's name, properties and tree. The file's data
 * (its name, version and lastModified), the image paths and the components the set only uses are left out, so an
 * edit elsewhere in the file leaves it alone; and so is where the set lies on its page and each variant in the set
 * (each box is taken from its variant's top-left, the variant's own place dropped), since a designer tidying a
 * page changes no design. A pull and a sync take it through the same trimming
 * (SnapshotBuilder::build()), so they agree on the same Figma state.
 *
 * Its form is '<scheme>:<sha1>'. The scheme names the trimming (VERSION and SnapshotBuilder::KEYS): a fingerprint
 * taken under other keys says nothing about a design change, so differs() does not compare two of different schemes.
 *
 * @internal
 */
final class SetFingerprint
{
    // What the fingerprint covers beyond SnapshotBuilder::KEYS: raised when the subject below changes (2: boxes
    // from their variant's top-left).
    public const VERSION = 2;

    private const PATTERN = '/^([0-9a-f]{8}):([0-9a-f]{40})$/D';

    // Pre:  $snapshot is a figma-snapshot@1 document, or SnapshotBuilder::build()'s result (its root and variants)
    // Post: returns its fingerprint, '<scheme()>:<sha1>': the sha1 of Artifact::encode() of its root and of each
    //       variant's name, properties and tree (placed(): its boxes from its top-left), in order; the same for the
    //       same root and variants however the document was read (from REST, or from a snapshot.json written by
    //       Artifact), wherever the set and its variants lie
    public static function of(array $snapshot): string
    {
        $subject = [
            'root' => $snapshot['root'],
            'variants' => array_map(static function (array $variant): array {
                $box = $variant['tree']['absoluteBoundingBox'] ?? null;
                $tree = $variant['tree'];
                unset($tree['relativeTransform']);

                return [
                    'name' => $variant['name'],
                    'properties' => $variant['properties'],
                    'tree' => is_array($box) ? self::placed($tree, (float) ($box['x'] ?? 0), (float) ($box['y'] ?? 0)) : $tree,
                ];
            }, $snapshot['variants']),
        ];

        return self::scheme() . ':' . Artifact::hash($subject);
    }

    // Pre:  $node is a trimmed REST node; $x, $y the top-left of its variant on the page
    // Post: returns it with its and every descendant's absoluteBoundingBox x and y taken from ($x, $y), to the
    //       hundredth (a page's float positions subtract with float noise)
    private static function placed(array $node, float $x, float $y): array
    {
        if (is_array($node['absoluteBoundingBox'] ?? null) && isset($node['absoluteBoundingBox']['x'], $node['absoluteBoundingBox']['y'])) {
            $node['absoluteBoundingBox']['x'] = round((float) $node['absoluteBoundingBox']['x'] - $x, 2);
            $node['absoluteBoundingBox']['y'] = round((float) $node['absoluteBoundingBox']['y'] - $y, 2);
        }
        foreach ($node['children'] ?? [] as $i => $child) {
            if (is_array($child)) {
                $node['children'][$i] = self::placed($child, $x, $y);
            }
        }

        return $node;
    }

    // Pre:  $payload is a FigmaSource::nodes() payload that holds $nodeId (several nodes' too)
    // Post: returns the fingerprint of $nodeId as a pull of it computes it; throws \InvalidArgumentException when
    //       the payload lacks it
    public static function ofPayload(array $payload, string $nodeId): string
    {
        return SnapshotBuilder::build($payload, '', $nodeId)['source']['fingerprint'];
    }

    // Pre:  none
    // Post: returns the current scheme: 8 hex characters of the sha1 of VERSION and the sorted SnapshotBuilder::KEYS
    public static function scheme(): string
    {
        $keys = SnapshotBuilder::KEYS;
        sort($keys, SORT_STRING);

        return substr(sha1(self::VERSION . "\n" . implode("\n", $keys)), 0, 8);
    }

    // Pre:  none
    // Post: returns whether $import and $figma, two fingerprints of one set, differ: null when either is missing or
    //       malformed, or when their schemes differ (unknown: the trimming changed, not necessarily the design)
    public static function differs(?string $import, ?string $figma): ?bool
    {
        if ($import === null || $figma === null || preg_match(self::PATTERN, $import, $a) !== 1 || preg_match(self::PATTERN, $figma, $b) !== 1 || $a[1] !== $b[1]) {
            return null;
        }

        return $a[2] !== $b[2];
    }

    // Pre:  none
    // Post: returns the first 12 characters of $fingerprint's hash, to print it; $fingerprint itself when it is
    //       malformed
    public static function short(string $fingerprint): string
    {
        return preg_match(self::PATTERN, $fingerprint, $m) === 1 ? substr($m[2], 0, 12) : $fingerprint;
    }
}
