<?php

namespace celo4ever\fieldslibrary\figma\sync;

/**
 * A recorder that keeps nothing: a sync that only reports what Figma has.
 *
 * @internal
 */
final class NullSyncRecorder implements SyncRecorder
{
    // Pre:  as SyncRecorder::record()
    // Post: nothing is recorded
    public function record(string $fileKey, array $set): void
    {
    }

    // Pre:  none
    // Post: returns []: it holds no set
    public function held(string $fileKey): array
    {
        return [];
    }

    // Pre:  none
    // Post: returns []: it awaits no comment, so a sync reads none
    public function pendingComments(string $fileKey): array
    {
        return [];
    }

    // Pre:  as SyncRecorder::recordComments()
    // Post: nothing is recorded; returns []
    public function recordComments(string $fileKey, array $comments): array
    {
        return [];
    }
}
