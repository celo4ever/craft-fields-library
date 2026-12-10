<?php

namespace celo4ever\fieldslibrary\render;

use Craft;
use celo4ever\fieldslibrary\render\views\AssetView;
use craft\events\ImageTransformerOperationEvent;
use craft\helpers\FileHelper;
use craft\image\Raster;
use craft\imagetransforms\ImageTransformer;
use craft\models\ImageTransform;
use Imagine\Imagick\Image as ImagickImage;
use yii\base\Event;

// The image ladder's WebP keeps the colour of text and fine edges with libwebp's sharp RGB to YUV conversion, without
// which no lossy WebP of a screenshot reaches SSIMULACRA2 85 (docs/specs/PERFORMANCE.md §4). Craft cannot ask for it:
// Imagine passes WebP only its quality, and nothing runs between the scale and the save. So once Craft has written a
// ladder transform, its transformed image, still in memory, is encoded again with the option and replaces that file:
// still one lossy encode of the same pixels, at the cost of a second encode (1 s at 3840 px in the corpus). Only
// Imagick has the option; with GD Craft's file stays. A transform of the site's own (a height, a handle, another format
// or quality) is never touched.
/** @internal */
final class SharpYuv
{
    // Pre:  none
    // Post: every ladder transform Craft's transformer generates from now on is encoded with sharp YUV
    public static function register(): void
    {
        Event::on(ImageTransformer::class, ImageTransformer::EVENT_TRANSFORM_IMAGE, [self::class, 'onTransform']);
    }

    // Pre:  $event is Craft's, the transform written to $event->tempPath from $event->image
    // Post: for a ladder transform of an Imagick image, the file at tempPath is the image encoded again with sharp YUV;
    //       when that encode fails Craft's own file stays and a warning is logged
    public static function onTransform(ImageTransformerOperationEvent $event): void
    {
        $image = $event->image;
        $path = $event->tempPath;
        if ($path === null || !$image instanceof Raster || !self::isLadder($event->imageTransformIndex->getTransform())) {
            return;
        }
        $imagine = $image->getImagineImage();
        if (!$imagine instanceof ImagickImage) {
            return;
        }
        $sharp = $path . '.sharp.webp';
        try {
            $imagine->getImagick()->setOption('webp:use-sharp-yuv', 'true');
            $image->saveAs($sharp);
            rename($sharp, $path);
        } catch (\Throwable $e) {
            FileHelper::unlink($sharp);
            Craft::warning("Sharp YUV left Craft's encode of {$event->path}: {$e->getMessage()}", __METHOD__);
        }
    }

    // Pre:  none
    // Post: whether $transform is one CraftCollaborators::imageTransform() asks for as WebP: a width alone, unnamed, at
    //       one of AssetView's qualities
    public static function isLadder(ImageTransform $transform): bool
    {
        return $transform->format === 'webp'
            && $transform->width !== null
            && $transform->height === null
            && $transform->handle === null
            && in_array($transform->quality, [AssetView::QUALITY_PHOTO, AssetView::QUALITY], true);
    }
}
