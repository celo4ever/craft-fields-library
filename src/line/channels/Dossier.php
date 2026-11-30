<?php

namespace celo4ever\fieldslibrary\line\channels;

use celo4ever\fieldslibrary\line\ItemRef;

/**
 * What a channel delivers (Channel::deliver()): an item of the line, its station, the problems the channel
 * takes, the count of every problem of the item by status, and the links to its Figma file and its editor.
 *
 * @internal
 */
final class Dossier
{
    // Pre:  $item is the item payload (null when the line has no row of it); $station its effective station;
    //       $problems the problem payloads the channel takes, by id; $counts status => count of every problem of
    //       the item; $links address its Figma file and its package's editor
    // Post: the dossier holds the given values
    public function __construct(
        public readonly ItemRef $ref,
        public readonly ?array $item,
        public readonly string $station,
        public readonly array $problems,
        public readonly array $counts,
        public readonly Links $links,
    ) {
    }
}
