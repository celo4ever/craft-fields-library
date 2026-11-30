<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

/**
 * A stand-in for a Craft element (entry, Matrix block, ContentBlock, global set): an id, an entry type
 * handle and custom fields read through magic properties, as Craft elements expose them.
 */
final class FakeElement
{
    public readonly object $type;

    // Pre:  $fields maps field handle => value
    // Post: the element exposes $fields as properties
    public function __construct(public readonly ?int $id = null, ?string $typeHandle = null, private readonly array $fields = [])
    {
        $this->type = (object) ['handle' => $typeHandle];
    }

    // Pre:  none
    // Post: returns true if $name is a field of the element
    public function __isset(string $name): bool
    {
        return array_key_exists($name, $this->fields);
    }

    // Pre:  none
    // Post: returns the value of field $name, null for an unknown field
    public function __get(string $name): mixed
    {
        return $this->fields[$name] ?? null;
    }

    // Pre:  none
    // Post: as Craft's ElementInterface::getFieldValue()
    public function getFieldValue(string $handle): mixed
    {
        return $this->fields[$handle] ?? null;
    }
}
