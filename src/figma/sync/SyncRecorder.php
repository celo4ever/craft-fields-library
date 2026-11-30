<?php

namespace celo4ever\fieldslibrary\figma\sync;

/**
 * Where a sync's reading goes (docs/figma/ASSEMBLY-LINE.md §3, §5): the line's store keeps each set's Figma status
 * and fingerprint at its last sync, from which the effective station is computed, and the resolution of the Figma
 * comments its channel posted. FigmaSync writes nothing; the caller hands every set it read to a recorder, and a
 * file's comments when the recorder awaits some.
 *
 * @internal
 */
interface SyncRecorder
{
    // Pre:  $set is one of FigmaSync::file()'s sets of the file $fileKey: {nodeId, name, figmaStatus (none, ready,
    //       completed or unknown), figmaHash (null when unread), read, page, warnings}
    // Post: the store holds, for the item (fileKey, nodeId), its name, Figma status and fingerprint as synced now
    public function record(string $fileKey, array $set): void;

    // Pre:  none
    // Post: returns the node ids of the sets of file $fileKey the store holds: a sync reads the fingerprints of these,
    //       the imported and the marked sets only (FigmaSync::keeps())
    public function held(string $fileKey): array;

    // Pre:  none
    // Post: returns the ids of the Figma comments of file $fileKey whose resolution the store awaits ([] for none): a
    //       sync reads the file's comments only then, so a site that sends none needs no comment scope
    public function pendingComments(string $fileKey): array;

    // Pre:  $comments are the file's comments, as figma\extract\FigmaComments::comments() lists them
    // Post: the store holds the resolution of every awaited comment that is resolved; returns those it recorded,
    //       each {name, nodeId, commentId, resolvedAt, problems (ids)}
    public function recordComments(string $fileKey, array $comments): array;
}
