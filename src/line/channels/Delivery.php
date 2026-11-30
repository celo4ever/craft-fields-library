<?php

namespace celo4ever\fieldslibrary\line\channels;

/**
 * What a channel delivered (Channel::deliver()): its output for a person (the report's Markdown), and the
 * problems it posted somewhere with their reference there (a Figma comment id), which become sent.
 *
 * @internal
 */
final class Delivery
{
    // Pre:  $refs maps problem id => the channel's reference of its post
    // Post: the delivery holds the given values
    public function __construct(
        public readonly ?string $output = null,
        public readonly array $refs = [],
    ) {
    }
}
