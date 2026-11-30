<?php

namespace celo4ever\fieldslibrary\figma\extract;

/**
 * A Figma file's comments (docs/figma/ASSEMBLY-LINE.md §3, §4): the line's Figma channel posts one pinned on a
 * component set, and a sync reads them back to see which were resolved. RestFigmaSource is the REST API's; a test
 * gives it a recorded HandlerStack. Its calls mirror the REST endpoints they stand for. Figma renders no Markdown
 * and documents no mentions, so a message is plain text; no endpoint resolves, edits or deletes a comment for the
 * CMS (only its author deletes one).
 *
 * @internal
 */
interface FigmaComments
{
    // Pre:  $nodeId is a node of the file (a component set's); $message is plain text, its lines separated by "\n"
    // Post: posts it as a root comment pinned on the node at offset (0, 0) (POST /v1/files/<fileKey>/comments,
    //       {message, client_meta {node_id, node_offset {x, y}}}, scope file_comments:write); returns the comment's
    //       id; throws FigmaRefusal when Figma answers an error status (a 403 naming the scope, a 429 with its
    //       Retry-After), \RuntimeException on any other failure
    public function postComment(string $fileKey, string $nodeId, string $message): string;

    // Pre:  none
    // Post: returns the file's comments as GET /v1/files/<fileKey>/comments lists them (scope file_comments:read):
    //       each {id, message, client_meta, resolved_at (null while open), parent_id ('' or absent on a root
    //       comment, a reply's root otherwise), user {handle, …}, created_at, …}; throws as postComment()
    public function comments(string $fileKey): array;
}
