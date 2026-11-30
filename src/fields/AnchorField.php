<?php

namespace celo4ever\fieldslibrary\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\NestedElementInterface;
use craft\elements\db\ElementQueryInterface;
use craft\errors\InvalidFieldException;
use craft\fields\PlainText;

/**
 * A Section's anchor (fl_anchor; docs/internal/roadmap/PRODUCT-REVIEW-2026-11.md §2.4): the word a link jumps to, rendered as
 * the Section's id. Craft's plain text stores and trims it; this field refuses on save an anchor a link could not write
 * as typed (a capital, a space, an accent) and the plugin's own ids (fl-…), so a link to #contact always finds it.
 */
class AnchorField extends PlainText
{
    // Lowercase letters and digits in words joined by single hyphens, starting with a letter.
    public const PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/';

    // The prefix of the ids the plugin's templates write (fl-nav-<block>-menu).
    public const RESERVED = 'fl-';

    // Pre:  none
    // Post: returns the field type's name in the CP
    public static function displayName(): string
    {
        return Craft::t('fields-library', 'Anchor');
    }

    // Pre:  none
    // Post: returns the field type's CP icon
    public static function icon(): string
    {
        return 'hashtag';
    }

    // Pre:  $anchor is a normalized value
    // Post: returns true for no anchor or one that matches PATTERN and does not start with RESERVED
    public static function accepts(?string $anchor): bool
    {
        return $anchor === null || (preg_match(self::PATTERN, $anchor) === 1 && !str_starts_with($anchor, self::RESERVED));
    }

    // Pre:  none
    // Post: returns whether $anchor is one of $otherAnchors, the anchors of the element's other Sections on its page
    public static function taken(string $anchor, array $otherAnchors): bool
    {
        return in_array($anchor, $otherAnchors, true);
    }

    // Pre:  none
    // Post: returns the plain text's rules and one of its own: an anchor accepts() refuses is an error on the field, and
    //       so is one another entry of the same field and owner already holds (a page's other Section, the popups' other
    //       Section), since a link and the table of contents reach only the first
    public function getElementValidationRules(): array
    {
        return [
            ...parent::getElementValidationRules(),
            [
                function (ElementInterface $element): void {
                    $anchor = $element->getFieldValue((string) $this->handle);
                    $anchor = is_string($anchor) ? $anchor : null;
                    if (!self::accepts($anchor)) {
                        $element->addError("field:{$this->handle}", Craft::t('fields-library', '{attribute} takes lowercase letters, numbers and hyphens, starting with a letter, such as contact or our-team, and not fl-, which the plugin uses.', ['attribute' => $this->getUiLabel()]));
                    } elseif ($anchor !== null && self::taken($anchor, $this->otherAnchors($element))) {
                        $element->addError("field:{$this->handle}", Craft::t('fields-library', '{attribute}: another Section on this page already uses #{anchor}.', ['attribute' => $this->getUiLabel(), 'anchor' => $anchor]));
                    }
                },
            ],
        ];
    }

    // Pre:  none
    // Post: returns the anchors of the other entries of $element's field on its owner (the entries being saved with it,
    //       or the saved ones), the same entry's other versions (a draft and its canonical) left out; [] for an element
    //       that is no nested entry or has no owner
    private function otherAnchors(ElementInterface $element): array
    {
        $owner = $element instanceof NestedElementInterface ? $element->getOwner() : null;
        $field = $element instanceof NestedElementInterface ? $element->getField() : null;
        if ($owner === null || $field === null) {
            return [];
        }
        $value = $owner->getFieldValue((string) $field->handle);
        $siblings = $value instanceof ElementQueryInterface ? $value->all() : (is_iterable($value) ? $value : []);
        $anchors = [];
        foreach ($siblings as $sibling) {
            $same = $sibling === $element || ($element->getCanonicalId() !== null && $sibling->getCanonicalId() === $element->getCanonicalId());
            if ($same) {
                continue;
            }
            try {
                $other = $sibling->getFieldValue((string) $this->handle);
            } catch (InvalidFieldException) {
                continue;
            }
            if (is_string($other) && $other !== '') {
                $anchors[] = $other;
            }
        }

        return $anchors;
    }
}
