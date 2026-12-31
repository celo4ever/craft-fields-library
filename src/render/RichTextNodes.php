<?php

namespace celo4ever\fieldslibrary\render;

use Masterminds\HTML5;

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
        $html5 = new HTML5(['disable_html_ns' => true]);
        $document = $html5->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>');
        $body = $document->getElementsByTagName('body')->item(0);
        if (!$body instanceof \DOMElement) {
            return $html;
        }
        self::walk($body, $attributes);

        $document->encoding = 'UTF-8';
        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= (string) $document->saveHTML($child);
        }

        return $out;
    }

    // Pre:  $parent is an element whose descendants are visited in document order
    // Post: applies $attributes to every descendant element listed in NODES
    private static function walk(\DOMElement $parent, \Closure $attributes): void
    {
        foreach ($parent->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->localName ?? $child->tagName);
            if (isset(self::NODES[$tag])) {
                $parentTag = $child->parentNode instanceof \DOMElement ? strtolower($child->parentNode->localName ?? $child->parentNode->tagName) : '';
                $node = isset(self::NESTED[$tag]) && $parentTag === 'li' ? self::NESTED[$tag] : self::NODES[$tag];
                $set = $attributes($node, $child->getAttribute('class'));
                foreach ($set ?? [] as $name => $value) {
                    // As fl.attrs() renders them: an empty class left out, an empty hook written.
                    if ($value === null || $value === false || ($name === 'class' && $value === '')) {
                        $child->removeAttribute($name);
                    } else {
                        $child->setAttribute($name, $value === true ? '' : (string) $value);
                    }
                }
            }
            self::walk($child, $attributes);
        }
    }
}
