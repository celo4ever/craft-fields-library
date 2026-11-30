<?php

namespace celo4ever\fieldslibrary\render\views;

/**
 * A module block of a composition with no content (a page template, docs/specs/PAGE-TEMPLATES.md §4.2): its component on
 * one of its presets, drawn from the preset's placeholders. RenderEngine::renderBlocks() renders it in preview mode
 * wherever a list of blocks holds it, so a Section drawn in site mode shows it among its modules.
 *
 * @internal
 */
final class PreviewBlock
{
    // Pre:  $component is a component's handle; $preset a uid of one of its presets; $slot its slot id in its template
    // Post: the block names them
    public function __construct(
        public readonly string $component,
        public readonly string $preset,
        public readonly string $slot = '',
    ) {
    }
}
