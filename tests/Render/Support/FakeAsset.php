<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

/**
 * A stand-in for a Craft Asset: getUrl(), alt, title, getWidth()/getHeight(), kind, getMimeType(), uid.
 */
final class FakeAsset
{
    // Pre:  none
    // Post: the asset holds the values unchanged
    public function __construct(
        private readonly string $url,
        public ?string $alt = null,
        public ?string $title = null,
        private readonly ?int $width = null,
        private readonly ?int $height = null,
        public string $kind = 'image',
        private readonly string $mimeType = 'image/jpeg',
        public ?string $uid = null,
    ) {
    }

    // Pre:  none
    // Post: returns the asset URL
    public function getUrl(): string
    {
        return $this->url;
    }

    // Pre:  none
    // Post: returns the width, or null
    public function getWidth(): ?int
    {
        return $this->width;
    }

    // Pre:  none
    // Post: returns the height, or null
    public function getHeight(): ?int
    {
        return $this->height;
    }

    // Pre:  none
    // Post: returns the MIME type
    public function getMimeType(): string
    {
        return $this->mimeType;
    }
}
