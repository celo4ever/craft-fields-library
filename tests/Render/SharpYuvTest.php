<?php

use celo4ever\fieldslibrary\render\SharpYuv;
use craft\models\ImageTransform;

// Sharp YUV (docs/specs/PERFORMANCE.md §4): only the WebP transforms of the image ladder are encoded again with libwebp's
// sharp RGB to YUV conversion; a transform of the site's own keeps Craft's encode. The encode itself needs Imagick,
// which neither the host nor CI has: the fixture site's transforms are its check (the measurement in §4).

// Pre:  $properties are ImageTransform properties
// Post: returns a transform with them, built without Craft's application (ImageTransform::init() reads its config)
function fl_sy_transform(array $properties): ImageTransform
{
    $transform = new class () extends ImageTransform {
        public function __construct()
        {
        }
    };
    foreach ($properties as $name => $value) {
        $transform->$name = $value;
    }

    return $transform;
}

it('takes the ladder\'s transforms: a width alone, as WebP, at the quality of a photo or of any other image', function (array $properties) {
    expect(SharpYuv::isLadder(fl_sy_transform($properties)))->toBeTrue();
})->with([
    'a photo' => [['width' => 1440, 'format' => 'webp', 'quality' => 95]],
    'any other image' => [['width' => 2604, 'format' => 'webp', 'quality' => 98]],
]);

it('leaves every other transform as Craft encodes it', function (array $properties) {
    expect(SharpYuv::isLadder(fl_sy_transform($properties)))->toBeFalse();
})->with([
    'not WebP' => [['width' => 1440, 'format' => 'jpg', 'quality' => 95]],
    'the image\'s own format' => [['width' => 1440, 'quality' => 98]],
    'another quality' => [['width' => 1440, 'format' => 'webp', 'quality' => 82]],
    'Craft\'s default quality' => [['width' => 1440, 'format' => 'webp']],
    'a height' => [['width' => 1440, 'height' => 900, 'format' => 'webp', 'quality' => 95]],
    'no width' => [['height' => 900, 'format' => 'webp', 'quality' => 95]],
    'a named transform' => [['handle' => 'hero', 'width' => 1440, 'format' => 'webp', 'quality' => 95]],
]);
