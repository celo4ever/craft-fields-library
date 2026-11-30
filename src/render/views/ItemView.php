<?php

namespace celo4ever\fieldslibrary\render\views;

// One item of a 'blocks' or 'entries' prop (docs/specs/P3-CONTRACTS.md §3.2). It exposes every sub-prop the
// manifest declares for the list by its local name (item.title), plus 'id' and 'element' (the Craft
// element, null in preview). Twig reads sub-props through __isset/__get, so with strict_variables an
// undeclared name fails loudly instead of rendering empty. 'id' and 'element' are reserved names.
/**
 * @implements \ArrayAccess<string, mixed>
 *
 * @internal
 */
final class ItemView implements \ArrayAccess
{
    // Pre:  $props maps local sub-prop name => resolved view (nested arrays for dotted local names);
    //       $placeholder is the preview item object it was built from (null on the site)
    // Post: the view holds the values unchanged
    public function __construct(
        public readonly int|string|null $id,
        public readonly ?object $element,
        private readonly array $props,
        private readonly mixed $placeholder = null,
    ) {
    }

    // Pre:  none
    // Post: returns local name => resolved value for every declared sub-prop
    public function props(): array
    {
        return $this->props;
    }

    // Pre:  none
    // Post: returns the preview item object this view was built from, or null on the site; another
    //       component's renderer re-resolves its own sub-props from it (testimonials → testimonials-card)
    public function placeholder(): mixed
    {
        return $this->placeholder;
    }

    // Pre:  none
    // Post: returns true if $name is a declared sub-prop
    public function __isset(string $name): bool
    {
        return array_key_exists($name, $this->props);
    }

    // Pre:  none
    // Post: returns the value of sub-prop $name; throws \OutOfBoundsException for an undeclared name
    public function __get(string $name): mixed
    {
        if (!array_key_exists($name, $this->props)) {
            throw new \OutOfBoundsException("The item has no declared sub-prop '{$name}'.");
        }

        return $this->props[$name];
    }

    // Pre:  none
    // Post: returns true for 'id', 'element' and every declared sub-prop
    public function offsetExists(mixed $offset): bool
    {
        return $offset === 'id' || $offset === 'element' || array_key_exists((string) $offset, $this->props);
    }

    // Pre:  offsetExists($offset)
    // Post: returns the value under $offset; throws \OutOfBoundsException for an undeclared name
    public function offsetGet(mixed $offset): mixed
    {
        return match ($offset) {
            'id' => $this->id,
            'element' => $this->element,
            default => $this->__get((string) $offset),
        };
    }

    // Pre:  none
    // Post: always throws: item views are immutable
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('Item views are immutable.');
    }

    // Pre:  none
    // Post: always throws: item views are immutable
    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('Item views are immutable.');
    }
}
