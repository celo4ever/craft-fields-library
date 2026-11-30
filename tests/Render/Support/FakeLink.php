<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

/**
 * A stand-in for Craft's LinkData (craft\fields\data\LinkData, Craft 5.10): getUrl() includes the URL
 * suffix, and is empty for an element that isn't live when $anyStatus is false (Craft 5.6), getLabel() falls back to the
 * link type's label, getAttributes() returns the <a> attributes.
 */
final class FakeLink
{
    // Pre:  $attributes holds LinkData's advanced fields (title, class, id, rel, ariaLabel, download); $live is false for
    //       a link to an element that is disabled, pending or expired
    // Post: the link holds the values unchanged
    public function __construct(
        private readonly string $value,
        private readonly ?string $label = null,
        public ?string $target = null,
        public ?string $urlSuffix = null,
        private readonly array $attributes = [],
        private readonly bool $live = true,
    ) {
    }

    // Pre:  none
    // Post: returns the URL with its suffix; '' when $anyStatus is false and the linked element isn't live
    public function getUrl(bool $anyStatus = true): string
    {
        if ($this->value === '' || (!$anyStatus && !$this->live)) {
            return '';
        }

        return $this->value . ($this->urlSuffix ?? '');
    }

    // Pre:  none
    // Post: returns the custom label, else the URL (a URL link type's label)
    public function getLabel(): ?string
    {
        return $this->label ?? $this->value;
    }

    // Pre:  none
    // Post: returns LinkData::getAttributes()'s shape, or null for an empty URL
    public function getAttributes(): ?array
    {
        if ($this->getUrl() === '') {
            return null;
        }

        return [
            'href' => $this->getUrl(),
            'target' => $this->target,
            'title' => $this->attributes['title'] ?? null,
            'class' => $this->attributes['class'] ?? null,
            'id' => $this->attributes['id'] ?? null,
            'rel' => $this->attributes['rel'] ?? null,
            'aria' => ['label' => $this->attributes['ariaLabel'] ?? null],
            'download' => $this->attributes['download'] ?? false,
        ];
    }
}
