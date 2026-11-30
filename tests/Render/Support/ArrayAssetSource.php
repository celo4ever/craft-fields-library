<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

use celo4ever\fieldslibrary\render\AssetSource;
use celo4ever\fieldslibrary\render\views\AssetView;

/**
 * AssetSource over a uid => AssetView map; records every batch it is asked for.
 */
final class ArrayAssetSource implements AssetSource
{
    /** @var list<list<string>> */
    public array $calls = [];

    // Pre:  $assets maps uid => AssetView
    // Post: the source serves $assets
    public function __construct(private readonly array $assets = [])
    {
    }

    // Pre:  none
    // Post: as AssetSource::find(); the batch is recorded in $calls
    public function find(array $uids): array
    {
        $this->calls[] = array_values($uids);
        $found = [];
        foreach ($uids as $uid) {
            $found[$uid] = $this->assets[$uid] ?? null;
        }

        return $found;
    }
}
