<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\render\views\AssetView;

// Batch lookup of assets by uid, for preset samples and node backgrounds (bg.image / bg.hover). One call
// per render keeps those lookups to one query (fix N21).
/** @internal */
interface AssetSource
{
    // Pre:  $uids is a list of asset uids (duplicates allowed)
    // Post: returns uid => AssetView for every uid of $uids, null for a uid that no longer resolves
    public function find(array $uids): array;
}
