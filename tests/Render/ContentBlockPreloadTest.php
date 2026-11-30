<?php

use craft\fields\ContentBlock;
use celo4ever\fieldslibrary\render\SiteReader;

// SiteReader loads all of an element's ContentBlocks in one query and hands each to Craft under the key Craft's
// ContentBlock field reads a loaded block under (docs/specs/PERFORMANCE.md). The key is not a public API: if a Craft
// update renamed it, the preload would be ignored and every field would go back to its own query, with the same
// HTML. This pins it, so the update fails here instead of only on the performance budget.

it("matches the key Craft's ContentBlock field reads an already loaded block under", function () {
    $source = (string) file_get_contents((string) (new ReflectionClass(ContentBlock::class))->getFileName());

    expect($source)->toContain("sprintf('" . SiteReader::CONTENT_BLOCK_KEY . "'")
        ->and($source)->toContain('$element->hasEagerLoadedElements($handle)');
});
