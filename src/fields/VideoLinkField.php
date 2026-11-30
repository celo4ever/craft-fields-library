<?php

namespace celo4ever\fieldslibrary\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\Cp;
use celo4ever\fieldslibrary\render\views\EmbedView;
use yii\db\Schema;

/**
 * A video slot's YouTube or Vimeo link (fl_video_link; docs/figma/MEDIA-ASSETS.md, phase 3): the URL an editor pastes,
 * stored as written. Craft's Link field cannot limit a URL to a provider, so this field refuses on save any link
 * EmbedView, the one reader of video links, cannot play.
 */
class VideoLinkField extends Field
{
    // Pre:  none
    // Post: returns the field type's name in the CP
    public static function displayName(): string
    {
        return Craft::t('fields-library', 'Video link');
    }

    // Pre:  none
    // Post: returns the field type's CP icon
    public static function icon(): string
    {
        return 'video';
    }

    // Pre:  none
    // Post: returns the PHP type of a normalized value
    public static function phpType(): string
    {
        return 'string|null';
    }

    // Pre:  none
    // Post: returns the content type: text, since a link has no fixed length
    public static function dbType(): string
    {
        return Schema::TYPE_TEXT;
    }

    // Pre:  none
    // Post: returns the link, trimmed, or null for no value or blank
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        $link = is_string($value) ? trim($value) : '';

        return $link === '' ? null : $link;
    }

    // Pre:  $link is a normalized value
    // Post: returns true for no link or a link EmbedView can play
    public static function accepts(?string $link): bool
    {
        return $link === null || EmbedView::fromUrl($link) !== null;
    }

    // Pre:  none
    // Post: returns one rule: a link accepts() refuses is an error on the field
    public function getElementValidationRules(): array
    {
        return [
            [
                function (ElementInterface $element): void {
                    $link = $element->getFieldValue((string) $this->handle);
                    if (!self::accepts(is_string($link) ? $link : null)) {
                        $element->addError("field:{$this->handle}", Craft::t('fields-library', '{attribute} takes the link of a YouTube or Vimeo video.', ['attribute' => $this->getUiLabel()]));
                    }
                },
            ],
        ];
    }

    // Pre:  CP request
    // Post: returns a URL input holding the link
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        return Cp::textHtml([
            'type' => 'url',
            'id' => $this->getInputId(),
            'describedBy' => $this->describedBy,
            'name' => $this->handle,
            'value' => $this->normalizeValue($value, $element) ?? '',
            'placeholder' => 'https://www.youtube.com/watch?v=…',
            'class' => 'fullwidth',
            'labelledBy' => $this->getLabelId(),
        ]);
    }
}
