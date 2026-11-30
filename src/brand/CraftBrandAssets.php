<?php

namespace celo4ever\fieldslibrary\brand;

use Craft;
use craft\elements\Asset;

/**
 * BrandAssets over Craft's asset elements.
 *
 * @internal
 */
final class CraftBrandAssets implements BrandAssets
{
    // Pre:  the Craft application is bootstrapped
    // Post: returns the asset's uid, title, filename and URL (null URL when its volume has none), or null
    public function info(string $uid): ?array
    {
        $asset = Asset::find()->uid($uid)->status(null)->one();

        return $asset instanceof Asset ? self::describe($asset) : null;
    }

    // Pre:  the Craft application is bootstrapped
    // Post: returns the uid of asset $id, or null
    public function uidForId(int $id): ?string
    {
        $asset = Asset::find()->id($id)->status(null)->one();

        return $asset instanceof Asset ? $asset->uid : null;
    }

    // Pre:  the Craft application is bootstrapped
    // Post: as BrandAssets::viewable(): Elements::canView() for a web request, as PreviewController::requireViewableAssets()
    //       holds posted assets to, since the Brand's data and CSS print the asset's file
    public function viewable(string $uid): bool
    {
        $asset = Asset::find()->uid($uid)->status(null)->one();
        if (!$asset instanceof Asset) {
            return false;
        }

        return Craft::$app->getRequest()->getIsConsoleRequest() || Craft::$app->getElements()->canView($asset);
    }

    // Pre:  none
    // Post: returns ['uid', 'title', 'filename', 'url'] of $asset
    private static function describe(Asset $asset): array
    {
        return ['uid' => $asset->uid, 'title' => (string) $asset->title, 'filename' => $asset->getFilename(), 'url' => $asset->getUrl()];
    }
}
