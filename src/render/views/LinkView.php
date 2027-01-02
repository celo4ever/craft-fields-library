<?php

namespace celo4ever\fieldslibrary\render\views;

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\figma\toolkit\Links;

// A resolved 'link' prop (docs/specs/P3-CONTRACTS.md §3.2). Site mode builds it from Craft's LinkData, so
// that 'url' includes the urlSuffix and 'attributes' carries the editor-set advanced fields (title, class,
// id, rel, aria-label, download; fix N5). Preview mode builds the same shape from a manifest placeholder.
/** @internal */
final class LinkView
{
    // HTML attribute order of attrs(), which link.twig renders.
    private const ORDER = ['href', 'hreflang', 'aria-current', 'target', 'rel', 'title', 'id', 'aria-label', 'download', 'class'];

    // Pre:  $attributes holds HTML attribute names (title, class, id, rel, aria-label, download) with
    //       non-null scalar values; href and target are never in it
    // Post: the view holds the values unchanged
    public function __construct(
        public readonly string $url,
        public readonly ?string $label,
        public readonly ?string $target = null,
        public readonly array $attributes = [],
    ) {
    }

    // Pre:  $link exposes Craft LinkData's API: getUrl(bool $anyStatus), getLabel(), the public 'target' property and
    //       getAttributes()
    // Post: returns the view of $link, or null when its URL is empty, its linked element disabled, pending or expired
    //       included (the link renders nothing until visitors can follow it); the label falls back to the URL when the
    //       link type gives none
    public static function fromLinkData(object $link): ?self
    {
        $url = method_exists($link, 'getUrl') ? (string) $link->getUrl(false) : '';
        if ($url === '') {
            return null;
        }
        $label = method_exists($link, 'getLabel') ? $link->getLabel() : null;
        $label = ($label === null || $label === '') ? $url : (string) $label;
        $target = get_object_vars($link)['target'] ?? null;
        $raw = method_exists($link, 'getAttributes') ? ($link->getAttributes() ?? []) : [];

        return new self($url, $label, self::nullable($target), self::flatten($raw));
    }

    // Pre:  none
    // Post: returns a view for the plain URL $url (site URL fields, hard-coded hrefs) with an optional
    //       label; null for an empty URL, or one whose scheme no link allows (Links::safe(): a javascript: URL)
    public static function fromUrl(?string $url, ?string $label = null): ?self
    {
        if ($url === null || trim($url) === '' || Links::safe($url) === null) {
            return null;
        }

        return new self($url, $label);
    }

    // Pre:  none
    // Post: returns the preview view of a manifest link placeholder: a map ['label', 'url', 'target'?], its url '#'
    //       when it has no safe scheme (Links::safe(): a package's placeholder holds a Figma designer's link), or a
    //       plain string, taken as the label of a '#' link; null for anything else
    public static function fromPlaceholder(mixed $value): ?self
    {
        if (is_string($value) && $value !== '') {
            return new self('#', $value);
        }
        if (!is_array($value) || !is_string($value['label'] ?? null)) {
            return null;
        }
        $url = Links::safe(is_string($value['url'] ?? null) && $value['url'] !== '' ? $value['url'] : null) ?? '#';

        return new self($url, $value['label'], self::nullable($value['target'] ?? null));
    }

    // Pre:  $extra may hold 'class' (static tokens a site template adds) and any other attribute
    // Post: returns the <a> attributes in a fixed order: href (the URL with its suffix), target, rel (the
    //       link's own rel plus 'noopener noreferrer' for _blank), title, id, aria-label,
    //       download, then class ($extra's), then the rest of $extra
    public function attrs(array $extra = []): array
    {
        $attrs = ['href' => $this->url, 'target' => $this->target];
        $rel = Compiler::splitTokens((string) ($this->attributes['rel'] ?? ''));
        if ($this->target === '_blank') {
            array_push($rel, 'noopener', 'noreferrer');
        }
        $attrs['rel'] = $rel === [] ? null : implode(' ', array_values(array_unique($rel)));
        foreach (['hreflang', 'aria-current', 'title', 'id', 'aria-label', 'download'] as $name) {
            $attrs[$name] = $this->attributes[$name] ?? null;
        }
        $attrs['class'] = trim((string) ($extra['class'] ?? ''));
        unset($extra['class']);

        $ordered = [];
        foreach (self::ORDER as $name) {
            if (($name === 'hreflang' || $name === 'aria-current') && $attrs[$name] === null) {
                continue;
            }
            $ordered[$name] = $attrs[$name];
        }

        return $ordered + $extra;
    }

    // Pre:  $raw is LinkData::getAttributes() output (href, target, title, class, id, rel, aria[label],
    //       download)
    // Post: returns the attributes other than href, target and class, flattened to HTML names, without nulls,
    //       empty strings and a false download: an entry chooses presets, never a class (P15), so a class a link
    //       field stored before 2.19.0 draws nothing
    private static function flatten(array $raw): array
    {
        $out = [];
        foreach (['title', 'id', 'rel'] as $name) {
            $value = self::nullable($raw[$name] ?? null);
            if ($value !== null) {
                $out[$name] = $value;
            }
        }
        $aria = self::nullable(is_array($raw['aria'] ?? null) ? ($raw['aria']['label'] ?? null) : null);
        if ($aria !== null) {
            $out['aria-label'] = $aria;
        }
        $download = $raw['download'] ?? false;
        if ($download === true || (is_string($download) && $download !== '')) {
            $out['download'] = $download;
        }

        return $out;
    }

    // Pre:  none
    // Post: returns null for null, '' and non-scalars, else the value as a string
    private static function nullable(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
