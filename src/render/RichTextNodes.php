<?php

namespace celo4ever\fieldslibrary\render;

/**
 * The elements of a rich text as the nodes of a Rich text style (src/components/rich-text-style, P15): each paragraph,
 * heading h2 to h4, list, item, list inside an item, quote and link of the text is the element of its node, which takes
 * that node's classes as any element of a template does. Pure: it only reads and writes the HTML it is given.
 *
 * @internal
 */
final class RichTextNodes
{
    // The node of each element a rich text holds; a list's node depends on whether an item holds it (NESTED).
    private const NODES = [
        'p' => 'paragraph', 'h2' => 'heading2', 'h3' => 'heading3', 'h4' => 'heading4',
        'ul' => 'list', 'ol' => 'orderedList', 'li' => 'item', 'blockquote' => 'quote', 'a' => 'link',
    ];

    private const NESTED = ['ul' => 'nestedList', 'ol' => 'nestedOrderedList'];

    // The node a list in an item takes where its own is not declared: its kind's at the top of the text.
    public const NESTED_OF = ['nestedList' => 'list', 'nestedOrderedList' => 'orderedList'];

    // Pre:  $html is a rich text's HTML; $attributes maps a node id and the element's own class to the attributes the
    //       element takes (class and the editor's hooks), or null when that node draws nothing
    // Post: returns $html with every element NODES names carrying its node's attributes, its own class kept; an element
    //       of no node, the text and its marks unchanged
    public static function apply(string $html, \Closure $attributes): string
    {
        if (trim($html) === '') {
            return $html;
        }
        $document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>' . $html, LIBXML_NOERROR, 'UTF-8');
        $body = $document->body;
        if ($body === null) {
            return $html;
        }
        foreach ($body->querySelectorAll(implode(',', array_keys(self::NODES))) as $element) {
            $tag = $element->localName;
            $node = isset(self::NESTED[$tag]) && $element->parentElement?->localName === 'li' ? self::NESTED[$tag] : self::NODES[$tag];
            $set = $attributes($node, (string) $element->getAttribute('class'));
            foreach ($set ?? [] as $name => $value) {
                // As fl.attrs() renders them: an empty class left out, an empty hook written.
                if ($value === null || $value === false || ($name === 'class' && $value === '')) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute($name, $value === true ? '' : (string) $value);
                }
            }
        }

        return $body->innerHTML;
    }
}
