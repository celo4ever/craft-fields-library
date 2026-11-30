<?php

namespace celo4ever\fieldslibrary\render;

/**
 * The live block of a page drawn around the preset editor (docs/specs/PAGE-TEMPLATES.md §4.4): the slot the editor edits (a
 * block's element id on a page, its slot id in a template), its component and preset, and the draft settings it shows,
 * null for the stored ones. RenderEngine::useStage() holds it for the request; renderBlocks() draws that slot with the
 * editor's hooks, the other blocks on its preset (its mirrors) with the draft settings and no hooks, and every other block
 * with no hooks.
 *
 * @internal
 */
final class EditStage
{
    // Pre:  $slot is a slot id of the page; $preset a uid of a preset of $component; $settings, when given, its draft
    //       settings
    // Post: the stage holds them
    public function __construct(
        public readonly string $slot,
        public readonly string $component,
        public readonly string $preset,
        public readonly ?array $settings = null,
    ) {
    }
}
