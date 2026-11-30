<?php

namespace celo4ever\fieldslibrary\figma\verify;

use celo4ever\fieldslibrary\packages\SampleAssets;
use celo4ever\fieldslibrary\render\AssetSource;
use celo4ever\fieldslibrary\render\views\AssetView;

/**
 * Verify's assets (I4h): a package built in the workspace is not installed, so its sample images are no
 * assets yet. This source answers their uids with the images' files, at a URL relative to the verify page,
 * and asks the site's source for every other uid.
 *
 * @internal
 */
final class SampleAssetSource implements AssetSource
{
    /** @var array<string, AssetView> sample uid => its view */
    private array $samples = [];

    // Pre:  $packageDir holds the package of $handle; $baseUrl is the URL of $packageDir from the page
    // Post: the source answers the uid of every samples/<node>.<ext> of the package, and $site the others
    public function __construct(string $handle, string $packageDir, string $baseUrl, private readonly AssetSource $site)
    {
        foreach (glob("{$packageDir}/samples/*") ?: [] as $file) {
            $size = @getimagesize($file) ?: [null, null];
            $this->samples[SampleAssets::uid($handle, pathinfo($file, PATHINFO_FILENAME))] = new AssetView(rtrim($baseUrl, '/') . '/samples/' . basename($file), null, $size[0], $size[1]);
        }
    }

    // Pre:  as AssetSource::find()
    // Post: as AssetSource::find(), a sample's uid answered with its file
    public function find(array $uids): array
    {
        $out = array_intersect_key($this->samples, array_flip($uids));
        $rest = array_values(array_diff($uids, array_keys($out)));

        return $out + ($rest === [] ? [] : $this->site->find($rest));
    }
}
