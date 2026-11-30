<?php

namespace celo4ever\fieldslibrary\figma\sync;

use celo4ever\fieldslibrary\figma\extract\FigmaSource;
use celo4ever\fieldslibrary\figma\extract\FigmaTooLarge;
use celo4ever\fieldslibrary\figma\extract\SetFingerprint;
use celo4ever\fieldslibrary\figma\toolkit\Naming;

/**
 * The sync of the import assembly line (docs/figma/ASSEMBLY-LINE.md §4, §6): a Figma file's component sets with
 * their Dev Mode status, and the fingerprints of those the line keeps (keeps()), in few calls, since Figma's Tier 1
 * allows 10 a minute: the file at FileSets::DEPTH, and a nodes call per CHUNK of the sets the line keeps, so two
 * calls for most files. The file's imports are always among them, wherever they sit. Pure over its FigmaSource: what
 * it read is recorded by the caller (SyncRecorder).
 *
 * @internal
 */
final class FigmaSync
{
    // The most sets one nodes call asks for: an answer carries their whole geometry, and eight sets the size of the
    // largest measured (Pricing, 0.88 MB) answer within RestFigmaSource::SYNC_NODES_BYTES.
    public const CHUNK = 8;

    // Pre:  none
    // Post: the sync reads Figma through $source
    public function __construct(private readonly FigmaSource $source)
    {
    }

    // Pre:  $figmaStatus is a set's FileSets status
    // Post: returns whether the line keeps a set: one it already holds, one a package imports, or one Figma marks
    //       Ready for dev or Completed; any other is a file's part or draft (Line::recordSync())
    public static function keeps(bool $held, bool $imported, ?string $figmaStatus): bool
    {
        return $held || $imported || in_array($figmaStatus, [FileSets::READY, FileSets::COMPLETED], true);
    }

    // Pre:  $fileKey is a Figma file key; $imported maps the node id of each import of the file (its lock's
    //       source.nodeId) to the set's name at its import (source.rootName); $held are the node ids of the file's
    //       sets the line holds (SyncRecorder::held())
    // Post: returns {fileKey, fileName, version, lastModified, sets, calls}: every set FileSets::read() lists, the imported
    //       nodes among them, then every imported node it does not list, in order, each {nodeId, name, figmaStatus,
    //       figmaHash, read, page, warnings}. read says whether Figma's answer for the set was read: only the sets
    //       keeps() keeps are asked for, CHUNK a call, and none of a call whose answer is larger than the source
    //       reads (each then has the warning sync.set.too_large). figmaHash is a read set's SetFingerprint, the same a
    //       pull of it writes, else null. An imported node the listing lacks has the status unknown and the warning
    //       sync.set.unlisted; a read node the file does not have, the status unknown, no fingerprint and the warning
    //       sync.set.missing alone. calls is how many Figma calls it made (Tier 1). Throws \RuntimeException when
    //       Figma refuses a call
    public function file(string $fileKey, array $imported, array $held): array
    {
        $listing = FileSets::read($this->source->file($fileKey, FileSets::DEPTH), array_map('strval', array_keys($imported)));
        $sets = [];
        foreach ($listing['sets'] as $set) {
            $sets[$set['nodeId']] = ['nodeId' => $set['nodeId'], 'name' => $set['name'], 'figmaStatus' => $set['figmaStatus'], 'figmaHash' => null, 'read' => false, 'page' => $set['page'], 'warnings' => $set['warnings']];
        }
        foreach ($imported as $nodeId => $name) {
            $nodeId = (string) $nodeId;
            $sets[$nodeId] ??= ['nodeId' => $nodeId, 'name' => Naming::line((string) $name), 'figmaStatus' => FileSets::UNKNOWN, 'figmaHash' => null, 'read' => false, 'page' => null, 'warnings' => [[
                'code' => 'sync.set.unlisted',
                'message' => 'It is not on a page or directly in a section, where the sync reads Figma\'s marks: it sits deeper (inside a frame or a nested section), so its status is unknown. Move it onto its page or into a section.',
            ]]];
        }
        $held = array_flip(array_map('strval', $held));
        $kept = [];
        foreach ($sets as $nodeId => $set) {
            if (self::keeps(isset($held[(string) $nodeId]), array_key_exists($nodeId, $imported), $set['figmaStatus'])) {
                $kept[] = (string) $nodeId;
            }
        }
        $chunks = array_chunk($kept, self::CHUNK);
        foreach ($chunks as $chunk) {
            $this->read($fileKey, $chunk, $sets);
        }

        return [
            'fileKey' => $fileKey,
            'fileName' => $listing['fileName'],
            'version' => $listing['version'],
            'lastModified' => $listing['lastModified'],
            'sets' => array_values($sets),
            'calls' => 1 + count($chunks),
        ];
    }

    // Pre:  $nodeIds are at most CHUNK keys of $sets
    // Post: each of them is read from one nodes call, whose answer is decoded alone and dropped once its fingerprints
    //       are taken: its fingerprint, or the status unknown and the warning sync.set.missing when the file has no
    //       such node; when Figma's answer is larger than the source reads, none is read, each keeps its last
    //       fingerprint and has the warning sync.set.too_large, and no call is made again for them. Throws
    //       \RuntimeException when Figma refuses the call
    private function read(string $fileKey, array $nodeIds, array &$sets): void
    {
        try {
            $payload = $this->source->nodes($fileKey, $nodeIds);
        } catch (FigmaTooLarge) {
            foreach ($nodeIds as $nodeId) {
                $sets[$nodeId]['warnings'][] = ['code' => 'sync.set.too_large', 'message' => 'Figma\'s answer for this set and the others asked with it is larger than a sync reads at once, so their fingerprints were not read and each keeps its last one: split the largest of them into smaller sets.'];
            }

            return;
        }
        foreach ($nodeIds as $nodeId) {
            $sets[$nodeId]['read'] = true;
            $document = $payload['nodes'][$nodeId]['document'] ?? null;
            if (!is_array($document)) {
                $sets[$nodeId]['figmaStatus'] = FileSets::UNKNOWN;
                $sets[$nodeId]['warnings'] = [['code' => 'sync.set.missing', 'message' => "The file has no node {$nodeId}: it was deleted, or moved to another file."]];
                continue;
            }
            $sets[$nodeId]['figmaHash'] = SetFingerprint::ofPayload($payload, $nodeId);
            if ($sets[$nodeId]['page'] === null) {
                $sets[$nodeId]['name'] = Naming::line((string) ($document['name'] ?? $sets[$nodeId]['name']));
            }
        }
    }
}
