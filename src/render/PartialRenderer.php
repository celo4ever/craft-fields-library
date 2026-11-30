<?php

namespace celo4ever\fieldslibrary\render;

// Renders a block no component renders through the site's own template for it, Craft's element partial
// (<partialTemplatesPath>/entry/<handle>.twig, entry.render()): a developer's block type next to the library's.
/** @internal */
interface PartialRenderer
{
    // Pre:  none
    // Post: returns $element rendered through its partial template; null when the site has none for it
    public function render(object $element): ?string;
}
