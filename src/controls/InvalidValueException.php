<?php

namespace celo4ever\fieldslibrary\controls;

// A style value, map key, group or node field that the registry does not accept. $path locates it
// inside the node (docs/specs/P1-CONTRACTS.md §3, §8.6): 'style', 'style.<group>', 'style.<group>.<key>',
// 'ref', 'bg', 'bg.image', 'bg.hover' or 'extra'.
/** @internal */
final class InvalidValueException extends \InvalidArgumentException
{
    // Pre:  $path is a dotted location inside a node such as 'style.textSize' or 'style.textSize.md'; $value, when
    //       given, is the value key the registry does not have (an unknown value of a group)
    // Post: the exception exposes $path and $value unchanged as readonly properties and $message as its message
    public function __construct(public readonly string $path, string $message, public readonly ?string $value = null)
    {
        parent::__construct($message);
    }
}
