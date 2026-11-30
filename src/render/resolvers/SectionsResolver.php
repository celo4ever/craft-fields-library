<?php

namespace celo4ever\fieldslibrary\render\resolvers;

use celo4ever\fieldslibrary\render\ListResolver;
use celo4ever\fieldslibrary\render\SiteReader;

// The named resolver 'sections' (docs/specs/TOC.md): the Sections of the page a block sits on that have an Anchor, in
// their order, which a Table of contents lists. A module block's owner is its Section and the Section's owner its page
// (Craft's nested entries, getOwner()); a Section's anchor is its id on the page (fl_anchor, fields\AnchorField). A
// Section drawn as a layer (a popup, docs/specs/POPUPS.md) is out of the page's flow, so no Table of contents lists it.
/** @internal */
final class SectionsResolver implements ListResolver
{
    public const SECTIONS_FIELD = 'fl_sections_engine';

    public const ANCHOR_FIELD = 'fl_anchor';

    // Pre:  $isLayer tells a Section drawn as a layer (RenderEngine::isLayer()), null to list every one
    // Post: a resolver that leaves out the Sections $isLayer names
    public function __construct(private readonly ?\Closure $isLayer = null)
    {
    }

    // Pre:  as ListResolver::resolve(); $source is a module block
    // Post: returns the Sections of the page holding the block's Section whose anchor is not blank and that are no
    //       layer, in their order, an anchor two Sections share listed once, at its first (the one its link reaches);
    //       none for a block on no page
    public function resolve(SiteReader $reader, object $source, array $prop, array $with): array
    {
        $section = $reader->attribute($source, 'owner');
        $page = is_object($section) ? $reader->attribute($section, 'owner') : null;
        if (!is_object($page)) {
            return [];
        }
        $listed = [];
        foreach ($reader->all($reader->attribute($page, self::SECTIONS_FIELD), $with) as $item) {
            $anchor = trim((string) $reader->text($reader->attribute($item, self::ANCHOR_FIELD)));
            if ($anchor !== '' && !isset($listed[$anchor]) && !($this->isLayer !== null && is_object($item) && ($this->isLayer)($item))) {
                $listed[$anchor] = $item;
            }
        }

        return array_values($listed);
    }
}
