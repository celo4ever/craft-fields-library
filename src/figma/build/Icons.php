<?php

namespace celo4ever\fieldslibrary\figma\build;

use celo4ever\fieldslibrary\render\StyleIcons;

/**
 * The icons a package draws (DESIGN-CONTRACT C15, docs/figma/CONTRACTS.md §6): the SVG of each icon node's
 * component, as Extract kept it, made to draw in its element's box and colour. Build's: an icon is part of the
 * design, so the template carries it inline, the same in every entry. Pure.
 *
 * @internal
 */
final class Icons
{

    // Pre:  $structure and $snapshot are one import's; $read returns a workspace file's contents, or null
    // Post: returns icon node id => its inline SVG (normalize()) for every icon node whose component's SVG Extract
    //       kept (snapshot 'icons'); '<id>@open' => the drawing a menu toggle shows while its menu is open (C16: its
    //       Open look's icon); '<id>@hover', '@itemHover', '@active' => the drawing a look swaps it for, on the
    //       component's hover, its item's hover or in the active tab; and '<id>@<bp>' => the drawing a version draws
    //       when the versions draw different ones (Interpret's 'icons')
    public static function of(array $structure, array $snapshot, \Closure $read): array
    {
        $icons = [];
        foreach ($structure['nodes'] as $node) {
            $drawings = ['' => $node['icon'] ?? null, '@open' => $node['menu']['open']['icon'] ?? null, '@hover' => $node['hover']['icon'] ?? null, '@itemHover' => $node['itemHover']['icon'] ?? null, '@active' => $node['active']['icon'] ?? null];
            foreach (is_array($node['icons'] ?? null) ? $node['icons'] : [] as $bp => $component) {
                $drawings["@{$bp}"] = $component;
            }
            foreach ($drawings as $suffix => $component) {
                $path = $node['role'] === 'icon' && is_string($component) ? ($snapshot['icons'][$component] ?? null) : null;
                $svg = is_string($path) ? $read($path) : null;
                $inline = is_string($svg) ? self::normalize($svg) : null;
                if ($inline !== null) {
                    $icons[$node['id'] . $suffix] = $inline;
                }
            }
        }

        return $icons;
    }

    // Pre:  $svg is an SVG document, as Figma exports it
    // Post: returns it as one line of inline markup: no XML declaration, comment or line break; the root with only
    //       its viewBox (made from its width and height when it has none), its fill and stroke and the SVG namespace (its
    //       look is its node's, which Build gives it); every colour of a fill or a stroke currentColor, so the drawing takes its element's colour
    //       (C15: an icon is one colour). Null when it is no SVG, or holds more than a style's icon may
    //       (StyleIcons::custom(): shapes only, no text, link, style or brace), or anything but its <svg> element, a
    //       brace or a markup declaration (<! or <?) anywhere in it, since the template inlines it as is
    public static function normalize(string $svg): ?string
    {
        $svg = ltrim((string) preg_replace('/^\s*<\?xml[^>]*\?>\s*/i', '', $svg));
        if (preg_match('/^<svg\b([^>]*)>/i', $svg, $root, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        preg_match_all('/\s([\w:-]+)="([^"]*)"/', $root[1][0], $pairs, PREG_SET_ORDER);
        $attributes = '';
        $size = [];
        foreach ($pairs as [, $name, $value]) {
            if (in_array($name, ['viewBox', 'fill', 'stroke'], true)) {
                if (preg_match('/[{}]/', $value) === 1) {
                    return null;
                }
                $attributes .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_XML1) . '"';
            } elseif ($name === 'xmlns') {
                $attributes .= ' xmlns="http://www.w3.org/2000/svg"';
            } elseif (in_array($name, ['width', 'height'], true) && preg_match('/^([\d.]+)(?:px)?$/i', $value, $m) === 1) {
                $size[$name] = $m[1];
            }
        }
        if (!str_contains($attributes, ' viewBox="') && isset($size['width'], $size['height'])) {
            $attributes .= " viewBox=\"0 0 {$size['width']} {$size['height']}\"";
        }

        $rest = substr($svg, strlen($root[0][0]));
        if (preg_match('/[{}]/', $rest) === 1) {
            return null;
        }
        // Its look is its node's (Translator::drawings()): Build gives the root that node's attributes.
        $candidate = '<svg' . $attributes . '>' . $rest;

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($candidate, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $rootEl = $loaded ? $document->documentElement : null;
        if (!$rootEl instanceof \DOMElement || $rootEl->localName !== 'svg') {
            return null;
        }
        foreach ($document->childNodes as $top) {
            if ($top !== $rootEl && !($top instanceof \DOMText && trim($top->textContent) === '')) {
                return null;
            }
        }

        $canonical = StyleIcons::custom($candidate);
        if ($canonical === null) {
            return null;
        }
        $close = strpos($canonical, '>');
        if ($close === false) {
            return null;
        }
        $reSerialized = '<svg' . $attributes . '>' . substr($canonical, $close + 1);
        $reSerialized = (string) preg_replace('/\s(fill|stroke)="(?!none"|transparent"|currentColor"|url\()[^"]*"/i', ' $1="currentColor"', $reSerialized);

        return str_starts_with($reSerialized, '<svg') && str_ends_with($reSerialized, '</svg>') && preg_match('/[{}]|<[!?]/', $reSerialized) !== 1
            ? $reSerialized
            : null;
    }
}
