<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

/**
 * A stand-in for a Craft element query: all(), one() and with(). with() records its paths on the query and
 * in $calls, which a clone shares, so a test can tell that a clone was eager-loaded and the original was not.
 */
final class FakeQuery
{
    /** @var list<string> */
    public array $with = [];

    public readonly \ArrayObject $calls;

    // Pre:  $items lists the query's results
    // Post: the query returns $items
    public function __construct(private readonly array $items)
    {
        $this->calls = new \ArrayObject();
    }

    // Pre:  none
    // Post: returns $this with $with recorded here and in $calls
    public function with(array $with): self
    {
        $this->with = $with;
        $this->calls[] = $with;

        return $this;
    }

    // Pre:  none
    // Post: returns every item
    public function all(): array
    {
        return $this->items;
    }

    // Pre:  none
    // Post: returns the first item, or null
    public function one(): mixed
    {
        return $this->items[0] ?? null;
    }
}
