<?php

namespace celo4ever\fieldslibrary\packages\structure;

/**
 * A structure document that does not meet its schema (docs/specs/STRUCTURE-MODE.md §4.7): the code of the rule it breaks
 * and where, a dotted path into the document.
 *
 * @internal
 */
final class StructureException extends \InvalidArgumentException
{
    // Pre:  $issue is one of StructureDocument::CODES; $path a dotted path into the document, '' for the whole of it
    // Post: the exception carries both, its message the code's sentence and the path
    public function __construct(private readonly string $issue, private readonly string $path)
    {
        parent::__construct(StructureDocument::sentence($issue) . ($path === '' ? '' : " ({$path})"));
    }

    // Pre:  none
    // Post: returns the code of the broken rule
    public function code(): string
    {
        return $this->issue;
    }

    // Pre:  none
    // Post: returns where in the document, '' for the whole of it
    public function path(): string
    {
        return $this->path;
    }
}
