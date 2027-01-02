<?php

namespace celo4ever\fieldslibrary\packages;

use Craft;
use craft\elements\Asset;
use craft\fields\Assets as AssetsField;
use craft\helpers\Assets as AssetsHelper;
use craft\models\Volume;
use celo4ever\fieldslibrary\figma\build\SampleImages;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\install\ContentModel;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;

/**
 * The sample images of a site package (samples/<key>.<ext>, I4h): the images the editor previews an image node
 * with (an import's are its Figma images). Each one is an asset in the bundled content model's volume, in the folder
 * fields-library/<handle>/, under the uid the package's presets name (uid()), so a preset finds its sample on every
 * site the package is installed on. A demo page (figma/demo) holds the same images as content assets of their own, as
 * Figma gave them where the pull the package was built from is at hand, else these files.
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
            $asset = self::upload(self::temp($file), $filename, $volume, (int) $folder->id, $uid);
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
    //       $originals are sample key => {ext, bytes}, the images Figma gave (figma\Pipeline::originals()), or [];
    //       $field is the handle of the assets field whose default upload location takes a demo's images
    //       (figma/demo, docs/figma/CONTRACTS.md §6.1)
    // Post: returns sample key => asset id for every sample $definition declares (an asset prop's, and a list item's
    //       own image, docs/figma/CONTRACTS.md §6) with an original or a sample file, the original first: uploaded to
    //       the root folder of $field's upload location as <handle>-<sample>.<ext>, or put in place of the file of the
    //       asset a demo left there under that name, each logged through $log with where it came from; [] when $field
    //       has no volume upload location, or its volume no root folder; a file Craft refuses is logged
    //       («ERROR: …») and left out
    public static function demo(string $handle, ComponentDefinition $definition, string $samples, array $originals, string $field, \Closure $log): array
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
            $original = $originals[$sample] ?? null;
            if (($file === null && $original === null) || isset($out[$sample])) {
                continue;
            }
            $ext = $original['ext'] ?? pathinfo((string) $file, PATHINFO_EXTENSION);
            $filename = "{$handle}-{$sample}.{$ext}";
            $temp = $original !== null ? self::tempOf($original['bytes'], $ext) : self::temp((string) $file);
            $from = $original !== null ? 'the Figma original' : "the package's " . SampleImages::WIDTH . ' px sample';
            $found = Asset::find()->folderId($folder->id)->filename($filename)->one();
            // A demo's asset takes the image again, so a run after a pull brings an image the design changed.
            if ($found instanceof Asset) {
                Craft::$app->getAssets()->replaceAssetFile($found, $temp, $filename);
                $log("replaced {$filename} with {$from}");
                $out[$sample] = $found->id;
                continue;
            }
            $asset = self::upload($temp, $filename, $volume, (int) $folder->id);
            if ($asset->id === null) {
                $log("ERROR: could not save {$filename}: " . json_encode($asset->getErrors()));
                continue;
            }
            $log("uploaded {$filename}, {$from}");
            $out[$sample] = $asset->id;
        }

        return $out;
    }

    // Pre:  Craft is running; $temp is a temporary image file (temp(), tempOf()); $folderId a folder of $volume
    // Post: returns a new asset of $temp named $filename in that folder (a free name when it is taken), with $uid
    //       when given, saved; one Craft refused has no id and holds its errors
    private static function upload(string $temp, string $filename, Volume $volume, int $folderId, ?string $uid = null): Asset
    {
        $asset = new Asset(($uid === null ? [] : ['uid' => $uid]) + ['tempFilePath' => $temp, 'filename' => $filename, 'newFolderId' => $folderId, 'volumeId' => $volume->id, 'avoidFilenameConflicts' => true]);
        $asset->propagateAll = true;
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

    // Pre:  $bytes are an image file's, of type $ext
    // Post: returns a temporary file holding them, with that extension, which Craft moves into a volume
    private static function tempOf(string $bytes, string $ext): string
    {
        $temp = AssetsHelper::tempFilePath($ext);
        file_put_contents($temp, $bytes);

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
