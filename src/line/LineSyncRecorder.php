<?php

namespace celo4ever\fieldslibrary\line;

use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\sync\SyncRecorder;
use celo4ever\fieldslibrary\line\channels\FigmaCommentChannel;

/**
 * A sync's reading recorded on the line (docs/figma/ASSEMBLY-LINE.md §3, §5): each set Figma reported goes to
 * Line::recordSync(), told whether one of the site's imports comes from it, so the line keeps the imported and the
 * marked sets and leaves a file's other sets out; and the comments of a file where problems were sent to Figma go to
 * Line::figmaCommentsResolved().
 *
 * @internal
 */
final class LineSyncRecorder implements SyncRecorder
{
    // Pre:  $catalog is the site's imports; $userId is who runs the sync (a CP user), or null (the console)
    // Post: the recorder is ready
    public function __construct(
        private readonly Line $line,
        private readonly ImportCatalog $catalog,
        private readonly ?int $userId = null,
    ) {
    }

    // Pre:  as SyncRecorder::record()
    // Post: the line holds the set as Line::recordSync() keeps it, its history's event by the recorder's user
    public function record(string $fileKey, array $set): void
    {
        $imported = false;
        foreach ($this->catalog->import($fileKey)['components'] ?? [] as $component) {
            if (($component['nodeId'] ?? null) === ($set['nodeId'] ?? null)) {
                $imported = true;
                break;
            }
        }
        $this->line->recordSync($fileKey, $set, $imported, $this->userId);
    }

    // Pre:  none
    // Post: returns the node ids of the file's items on the line (Line::heldSets())
    public function held(string $fileKey): array
    {
        return $this->line->heldSets($fileKey);
    }

    // Pre:  none
    // Post: returns the comments the file's sent problems were posted in (Line::pendingComments())
    public function pendingComments(string $fileKey): array
    {
        return $this->line->pendingComments($fileKey);
    }

    // Pre:  as SyncRecorder::recordComments()
    // Post: the line resolves the sent problems of each resolved comment (Line::figmaCommentsResolved(), over
    //       FigmaCommentChannel::resolved()); returns those resolutions as SyncRecorder::recordComments() gives them
    public function recordComments(string $fileKey, array $comments): array
    {
        return array_map(static fn (array $resolution): array => [
            'name' => $resolution['item']['name'] ?? $resolution['item']['nodeId'],
            'nodeId' => $resolution['item']['nodeId'],
            'commentId' => $resolution['commentId'],
            'resolvedAt' => $resolution['resolvedAt'],
            'problems' => $resolution['problems'],
        ], $this->line->figmaCommentsResolved($fileKey, FigmaCommentChannel::resolved($comments)));
    }
}
