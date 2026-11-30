<?php

namespace celo4ever\fieldslibrary\figma\sync;

use celo4ever\fieldslibrary\figma\extract\FigmaComments;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;

/**
 * The reading back of the comments the import line posted in a Figma file (docs/figma/ASSEMBLY-LINE.md §10.6, §10.11):
 * after a sync recorded a file's sets, the file's comments are read once, and only when the recorder awaits some, so
 * a site that never sends needs no comment scope. The console's figma/sync and the CP's «Check Figma» both read them
 * here; each words the outcome its own way.
 *
 * @internal
 */
final class CommentReadback
{
    // Pre:  $recorder has recorded the file's sets of this sync
    // Post: returns {read, resolved, gone, error}: when the recorder awaits comments of file $fileKey, the file's
    //       comments read through $comments and handed to the recorder: read true, resolved the resolutions it recorded
    //       (SyncRecorder::recordComments()), gone the awaited comment ids the file no longer has (their author
    //       deleted them); when it awaits none, read false and nothing else. A refusal or a failed request records
    //       nothing and is the error {forbidden (a 403: the token lacks file_comments:read), message}
    public static function file(string $fileKey, SyncRecorder $recorder, FigmaComments $comments): array
    {
        $result = ['read' => false, 'resolved' => [], 'gone' => [], 'error' => null];
        $pending = $recorder->pendingComments($fileKey);
        if ($pending === []) {
            return $result;
        }
        try {
            $list = $comments->comments($fileKey);
        } catch (FigmaRefusal $e) {
            return array_replace($result, ['error' => ['forbidden' => $e->forbidden(), 'message' => $e->getMessage()]]);
        } catch (\RuntimeException $e) {
            return array_replace($result, ['error' => ['forbidden' => false, 'message' => $e->getMessage()]]);
        }
        $present = array_map(static fn (array $comment): string => (string) ($comment['id'] ?? ''), $list);

        return [
            'read' => true,
            'resolved' => $recorder->recordComments($fileKey, $list),
            'gone' => array_values(array_diff($pending, $present)),
            'error' => null,
        ];
    }
}
