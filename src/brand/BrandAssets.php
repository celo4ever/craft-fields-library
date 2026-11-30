<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * The asset lookups Brand needs for uploaded font files: the stored value is an asset uid, Craft's element
 * selector returns an id, and the CSS needs the file URL.
 *
 * @internal
 */
interface BrandAssets
{
    // Pre:  none
    // Post: returns ['uid', 'title', 'filename', 'url'] of the asset with $uid, or null when there is none
    public function info(string $uid): ?array;

    // Pre:  none
    // Post: returns the uid of the asset with $id, or null when there is none
    public function uidForId(int $id): ?string;

    // Pre:  none
    // Post: returns whether whoever acts may see the asset with $uid (Craft's view rule for a CP user, true for a
    //       console command, the operator's); false when there is no such asset
    public function viewable(string $uid): bool;
}
