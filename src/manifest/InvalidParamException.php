<?php

namespace celo4ever\fieldslibrary\manifest;

// A fragment parameter that Fragment::expand() cannot accept. ManifestLoader reports it at
// '<use path>.<param>'.
/** @internal */
final class InvalidParamException extends \InvalidArgumentException
{
    // Pre:  $param is a key of the fragment's params()
    // Post: the exception exposes $param unchanged as a readonly property and $message as its message
    public function __construct(public readonly string $param, string $message)
    {
        parent::__construct($message);
    }
}
