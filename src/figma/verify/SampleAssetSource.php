<?php

namespace celo4ever\fieldslibrary\figma\verify;

use celo4ever\fieldslibrary\packages\SampleAssets;
use celo4ever\fieldslibrary\render\AssetSource;
use celo4ever\fieldslibrary\render\views\AssetView;

/**
 * Verify's assets (I4h): a package built in the workspace is not installed, so its sample images are no
 * assets yet. This source answers their uids with the images' files, at a URL relative to the verify page,
 * and asks the site's source for every other uid. For the video page (VerifyMeta::loops()) it answers a sample a site
 * may fill with a looping video as a video of the same file: the page draws its loop and pause control as a site does
 * before its runtime loads the video, which on Verify's page it never does.
 *
 * @internal
 */
final class SampleAssetSource implements AssetSource
{
    /** @var array<string, AssetView> sample uid => its view */
    private array $samples = [];

    // Pre:  $packageDir holds the package of $handle; $baseUrl is the URL of $packageDir from the page; $videos are
    //       sample keys (samples/<key>.<ext>) to answer as videos
    // Post: the source answers the uid of every samples/<key>.<ext> of the package, as a video where $videos holds
    //       its key and else as an image, and $site the others
    public function __construct(string $handle, string $packageDir, string $baseUrl, private readonly AssetSource $site, array $videos = [])
    {
        foreach (glob("{$packageDir}/samples/*") ?: [] as $file) {
            $key = pathinfo($file, PATHINFO_FILENAME);
            $size = @getimagesize($file) ?: [null, null];
            $this->samples[SampleAssets::uid($handle, $key)] = new AssetView(rtrim($baseUrl, '/') . '/samples/' . basename($file), null, $size[0], $size[1], in_array($key, $videos, true) ? 'video' : 'image');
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
