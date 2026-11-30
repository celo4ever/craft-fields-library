<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\figma\build\PhpArray;

/**
 * A structure package's template, templates/default.twig (docs/specs/STRUCTURE-MODE.md §4.3), by the importer's markup
 * rules (PackageBuilder::markup()): the root unguarded, every other element behind c.visible() and a content element
 * also behind its value, texts in c.tag(), images and buttons through their fragments, a list's item inside its loop.
 * It writes only the ids of a validated document and its own fixed Twig, never a label or a placeholder, so no text a
 * person typed reaches it. Pure.
 *
 * @internal
 */
final class TemplateWriter
{
    // Pre:  $document is StructureDocument::read()'s
    // Post: returns the template: a fixed comment naming the handle (PhpArray::inert()), then the root element and its
    //       tree, tab-indented
    public static function template(array $document): string
    {
        $handle = PhpArray::inert($document['handle']);
        $root = $document['root'];
        $head = "{#-\n  {$handle} · default. Generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md): change it in\n"
            . "  the preset editor's Structure mode, never by hand.\n\n"
            . "  Context: c (node classes), p (props), t, o, r, s, fl, meta. Every element renders through fl.attrs(c, '<id>'),\n"
            . "  a text writes its tag with c.tag('<id>'), and each part renders only when it is visible and has content.\n-#}\n";

        return $head . "<{$root['tag']} {{ fl.attrs(c, '{$root['id']}') }}>\n" . self::children($root['children'], 1, 'p') . "</{$root['tag']}>\n";
    }

    // Pre:  $children are read() elements at $depth; $scope where their content is read: 'p', or 'item' in a loop
    // Post: returns their markup, one element per line block
    private static function children(array $children, int $depth, string $scope): string
    {
        return implode('', array_map(static fn (array $child): string => self::element($child, $depth, $scope), $children));
    }

    // Pre:  as children()
    // Post: returns the element's markup, guarded, with a trailing newline
    private static function element(array $element, int $depth, string $scope): string
    {
        $pad = str_repeat("\t", $depth);
        $id = $element['id'];
        $value = "{$scope}.{$id}";
        $attrs = "{{ fl.attrs(c, '{$id}') }}";
        $tag = "{{ c.tag('{$id}') }}";
        $key = $scope === 'item' ? ', key: loop.index' : '';

        return match ($element['kind']) {
            'box' => "{$pad}{% if c.visible('{$id}') %}\n{$pad}\t<{$element['tag']} {$attrs}>\n" . self::children($element['children'], $depth + 2, $scope) . "{$pad}\t</{$element['tag']}>\n{$pad}{% endif %}\n",
            'list' => self::loop($element, $depth),
            'title', 'inlineText' => "{$pad}{% if c.visible('{$id}') and {$value} is not empty %}<{$tag} {$attrs}>{{ fl.inline({$value}) }}</{$tag}>{% endif %}\n",
            'text', 'longText' => "{$pad}{% if c.visible('{$id}') and {$value} is not empty %}<{$tag} {$attrs}>{{ {$value}|nl2br }}</{$tag}>{% endif %}\n",
            'richText' => "{$pad}{% if c.visible('{$id}') and {$value} is not empty %}<div {$attrs}>{{ {$value} }}</div>{% endif %}\n",
            'image' => "{$pad}{% if c.visible('{$id}') %}{% include '_fl/_fragments/image.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: '{$id}'{$key}, asset: {$value}, animation: {$value}Animation} only %}{% endif %}\n",
            'button' => "{$pad}{% if c.visible('{$id}') and {$value} %}{% include '_fl/_fragments/button.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: '{$id}', link: {$value}} only %}{% endif %}\n",
            default => throw new \LogicException("No markup for the kind of {$id}: the document was not read."),
        };
    }

    // Pre:  $list is a read() list at $depth, outside any list
    // Post: returns its container, holding its item once per block of its prop, the item's content read from `item`
    private static function loop(array $list, int $depth): string
    {
        $pad = str_repeat("\t", $depth);
        $id = $list['id'];
        $item = $list['item'];

        return "{$pad}{% if c.visible('{$id}') and p.{$id}|length > 0 %}\n"
            . "{$pad}\t<div {{ fl.attrs(c, '{$id}') }}>\n"
            . "{$pad}\t\t{% for item in p.{$id} %}\n"
            . "{$pad}\t\t\t{% if c.visible('{$item['id']}') %}\n"
            . "{$pad}\t\t\t\t<{$item['tag']} {{ fl.attrs(c, '{$item['id']}') }}>\n"
            . self::children($item['children'], $depth + 5, 'item')
            . "{$pad}\t\t\t\t</{$item['tag']}>\n"
            . "{$pad}\t\t\t{% endif %}\n"
            . "{$pad}\t\t{% endfor %}\n"
            . "{$pad}\t</div>\n"
            . "{$pad}{% endif %}\n";
    }
}
