<?php

namespace celo4ever\fieldslibrary\packages;

use Craft;
use craft\elements\Asset;
use craft\fields\Assets as AssetsField;
use craft\helpers\Assets as AssetsHelper;
use craft\models\Volume;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\install\ContentModel;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;

/**
 * The sample images of a site package (samples/<key>.<ext>, I4h): the images the editor previews an image node
 * with (an import's are its Figma images). Each one is an asset in the bundled content model's volume, in the folder
 * fields-library/<handle>/, under the uid the package's presets name (uid()), so a preset finds its sample on every
 * site the package is installed on. A demo page (figma/demo) takes the same files
 * as the assets its image fields hold.
 *
 * @internal
 */
final class SampleAssets
{
    // Pre:  $key is a sample of component $component (an image node's id, in an import)
    // Post: returns the uid of its sample image's asset, the same on every build and site
    public static function uid(string $component, string $key): string
    {
        return StableUid::forFigmaImport($component, "sample:{$key}");
    }

    // Pre:  the package $handle exists; Craft is running
    // Post: every sample image of the package is an asset with its uid, created, or with its file replaced;
    //       returns false (after logging why) when there is no volume or Craft refuses a save
    public static function install(string $handle, \Closure $log): bool
    {
        $files = glob(PackageInstaller::dir($handle) . '/samples/*') ?: [];
        if ($files === []) {
            return true;
        }
        $volume = self::volume();
        if ($volume === null) {
            $log('STOP: no asset volume for the sample images.');

            return false;
        }
        $assets = Craft::$app->getAssets();
        $folder = $assets->ensureFolderByFullPathAndVolume("fields-library/{$handle}", $volume, false);
        foreach ($files as $file) {
            $node = pathinfo($file, PATHINFO_FILENAME);
            $uid = self::uid($handle, $node);
            $filename = "{$handle}-{$node}." . pathinfo($file, PATHINFO_EXTENSION);
            $asset = Asset::find()->uid($uid)->status(null)->one();
            // Craft re-encodes an uploaded image, so its file never equals the package's: an install (a
            // migration, written when the images or the content model change) puts the package's file back.
            if ($asset instanceof Asset) {
                $assets->replaceAssetFile($asset, self::temp($file), $filename);
                $log("updated the sample image {$filename}");
                continue;
            }
            $asset = self::upload($file, $filename, $volume, (int) $folder->id, $uid);
            if ($asset->id === null) {
                $log("ERROR: could not save the sample image {$filename}: " . json_encode($asset->getErrors()));

                return false;
            }
            $log("saved the sample image {$filename}");
        }

        return true;
    }

    // Pre:  as install()
    // Post: the assets of the package's sample images are deleted, each logged; returns false, after logging which
    //       one, when Craft refuses one
    public static function remove(string $handle, \Closure $log): bool
    {
        return self::deleteUids(self::uids($handle, PackageInstaller::dir($handle)), $log);
    }

    // Pre:  $dir is the package directory of $handle
    // Post: returns the uid of each of its sample images (uid()), in file order; [] without samples
    public static function uids(string $handle, string $dir): array
    {
        return array_map(static fn (string $file): string => self::uid($handle, pathinfo($file, PATHINFO_FILENAME)), glob(rtrim($dir, '/') . '/samples/*') ?: []);
    }

    // Pre:  Craft is running; $uids are asset uids
    // Post: every asset of those uids that exists, in any status, is deleted for good, each logged; returns false, after
    //       logging which one, when Craft refuses one. A package's removal migration calls it on every environment
    //       (MigrationWriter::removal())
    public static function deleteUids(array $uids, \Closure $log): bool
    {
        foreach ($uids === [] ? [] : Asset::find()->uid($uids)->status(null)->all() as $asset) {
            if (!Craft::$app->getElements()->deleteElement($asset, true)) {
                $log("ERROR: Craft refused to delete the sample image {$asset->filename}.");

                return false;
            }
            $log("deleted the sample image {$asset->filename}");
        }

        return true;
    }

    // Pre:  Craft is running; $definition is the component $handle; $samples its package's sample directory;
    //       $field is the handle of the assets field whose default upload location takes a demo's images
    //       (figma/demo, docs/figma/CONTRACTS.md §6.1)
    // Post: returns sample key => asset id for every sample $definition declares whose file exists (an asset prop's,
    //       and a list item's own image, docs/figma/CONTRACTS.md §6): the file uploaded once to the root folder of
    //       $field's upload location as <handle>-<sample>.<ext>, or the asset already there under that name; [] when
    //       $field has no volume upload location, or its volume no root folder; a file Craft refuses is logged through $log and left out
    public static function demo(string $handle, ComponentDefinition $definition, string $samples, string $field, \Closure $log): array
    {
        $assetsField = Craft::$app->getFields()->getFieldByHandle($field);
        $source = $assetsField instanceof AssetsField ? (string) $assetsField->defaultUploadLocationSource : '';
        $volume = str_starts_with($source, 'volume:') ? Craft::$app->getVolumes()->getVolumeByUid(substr($source, 7)) : null;
        if ($volume === null || $volume->id === null) {
            return [];
        }
        $folder = Craft::$app->getAssets()->getRootFolderByVolumeId($volume->id);
        if ($folder === null) {
            return [];
        }
        $out = [];
        $names = array_map('strval', array_keys($definition->samples()));
        foreach ($definition->props() as $key => $prop) {
            if (($prop['type'] ?? null) === 'asset') {
                $names[] = (string) ($prop['sample'] ?? $key);
            }
        }
        foreach (array_values(array_unique($names)) as $sample) {
            $file = glob("{$samples}/{$sample}.*")[0] ?? null;
            if ($file === null || isset($out[$sample])) {
                continue;
            }
            $filename = "{$handle}-{$sample}." . pathinfo($file, PATHINFO_EXTENSION);
            $found = Asset::find()->folderId($folder->id)->filename($filename)->one();
            $asset = $found instanceof Asset ? $found : self::upload($file, $filename, $volume, (int) $folder->id);
            if ($asset->id === null) {
                $log("{$filename}: " . json_encode($asset->getErrors()));
                continue;
            }
            $out[$sample] = $asset->id;
        }

        return $out;
    }

    // Pre:  Craft is running; $file is an image file; $folderId a folder of $volume
    // Post: returns a new asset of a copy of $file named $filename in that folder (a free name when it is taken),
    //       with $uid when given, saved; one Craft refused has no id and holds its errors
    private static function upload(string $file, string $filename, Volume $volume, int $folderId, ?string $uid = null): Asset
    {
        $asset = new Asset(($uid === null ? [] : ['uid' => $uid]) + ['tempFilePath' => self::temp($file), 'filename' => $filename, 'newFolderId' => $folderId, 'volumeId' => $volume->id, 'avoidFilenameConflicts' => true]);
        $asset->setScenario(Asset::SCENARIO_CREATE);
        Craft::$app->getElements()->saveElement($asset);

        return $asset;
    }

    // Pre:  $file is a file
    // Post: returns a temporary copy of it, with its extension, which Craft moves into a volume
    private static function temp(string $file): string
    {
        $temp = AssetsHelper::tempFilePath(pathinfo($file, PATHINFO_EXTENSION));
        copy($file, $temp);

        return $temp;
    }

    // Pre:  Craft is running
    // Post: returns the bundled content model's volume ('global'), else the site's first volume, or null
    private static function volume(): ?Volume
    {
        $volumes = Craft::$app->getVolumes();
        $bundled = ContentModel::load()->volume['uid'] ?? null;

        return (is_string($bundled) ? $volumes->getVolumeByUid($bundled) : null) ?? ($volumes->getAllVolumes()[0] ?? null);
    }
}
