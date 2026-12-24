<?php

namespace celo4ever\fieldslibrary\brand;

use Craft;
use craft\base\Element;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\packages\ContentModelApplier;
use celo4ever\fieldslibrary\render\Renderer;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\views\ItemView;
use celo4ever\fieldslibrary\render\views\LinkView;

/**
 * The texts the Brand page's Motion tab draws its mock of the site with (docs/specs/MOTION-SYSTEM.md §8, GET
 * api/brand/motion-sample): the site's name and host, the first four link labels of the header Fields Library's settings
 * choose, and the Home's first headline as plain text, each with a fallback, so the mock always has a menu and a
 * headline. Read through the render engine, as the site's pages read the same content.
 *
 * @internal
 */
final class MotionSample
{
    // The menu's labels where the header gives fewer than four.
    public const LINKS = ['Home', 'Work', 'Approach', 'Contact'];

    // Pre:  Craft is bootstrapped; $requestHost is the request's host name, or null
    // Post: returns sample() for the primary site: its name, its base URL's host (else $requestHost), the header
    //       component the settings choose and its Home entry
    public static function current(?string $requestHost): array
    {
        $site = Craft::$app->getSites()->getPrimarySite();
        $host = parse_url((string) $site->getBaseUrl(), PHP_URL_HOST);
        $home = Craft::$app->getElements()->getElementByUri(Element::HOMEPAGE_URI, $site->id, true);
        $engine = BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine();

        return self::sample($engine, $site->getName(), is_string($host) && $host !== '' ? $host : $requestHost ?? '', BaseFields::siteGlobals()['nav'], $home);
    }

    // Pre:  $header is the header's global component handle, or false for none; $home is the Home entry, or null
    // Post: returns build() over the header's labels (menu()) and the Home's first headline (headline())
    public static function sample(RenderEngine $engine, string $name, string $host, string|false $header, ?object $home): array
    {
        return self::build($name, $host, $header === false ? [] : self::menu($engine, $header), $home === null ? null : self::headline($engine, $home));
    }

    // Pre:  $links are link labels in menu order
    // Post: returns {name, host, links, headline}: the name and host trimmed ('localhost' for no host), the first four
    //       labels that are not blank, LINKS' from the same place on where there are fewer, and the headline, the
    //       name where it is null or blank
    public static function build(string $name, string $host, array $links, ?string $headline): array
    {
        $labels = array_slice(array_values(array_filter(array_map(static fn (mixed $l): string => is_string($l) ? trim($l) : '', $links), static fn (string $l): bool => $l !== '')), 0, 4);
        $name = trim($name);
        $host = trim($host);
        $headline = trim((string) $headline);

        return [
            'name' => $name,
            'host' => $host === '' ? 'localhost' : $host,
            'links' => $labels + self::LINKS,
            'headline' => $headline === '' ? $name : $headline,
        ];
    }

    // Pre:  $component is a component handle
    // Post: returns the labels of the component's menu, read as renderGlobal() reads it (its preset from its global
    //       field, its content from the global set): the items of its first 'blocks' prop, each labelled by its first
    //       link sub-prop that has a label, else its first text sub-prop not read from the item's entry type (a
    //       dropdown's label); [] for a component that is no global, has no such prop or no global set
    public static function menu(RenderEngine $engine, string $component): array
    {
        $definition = $engine->library()->get($component);
        $global = $definition?->craft()['global'] ?? null;
        if ($definition === null || !is_string($global)) {
            return [];
        }
        [$handle, $field] = explode('.', $global, 2);
        $set = $engine->reader()->globalSet($handle);
        $props = $definition->props();
        $list = null;
        foreach ($props as $key => $spec) {
            if (!str_contains((string) $key, '.') && ($spec['type'] ?? null) === 'blocks') {
                $list = (string) $key;
                break;
            }
        }
        if ($set === null || $list === null) {
            return [];
        }
        $items = $engine->context($component, $engine->reader()->attribute($set, $field), ['mode' => RenderEngine::MODE_SITE, 'source' => $set])['vars']['p'][$list] ?? [];
        $subs = array_filter($props, static fn (string $key): bool => preg_match('/^' . preg_quote($list, '/') . '\.[^.]+$/', $key) === 1, ARRAY_FILTER_USE_KEY);
        $labels = [];
        foreach (is_iterable($items) ? $items : [] as $item) {
            if ($item instanceof ItemView) {
                $labels[] = self::itemLabel($engine, $item, $subs, $list) ?? '';
            }
        }

        return $labels;
    }

    // Pre:  $subs are the list's sub-prop specs ('<list>.<name>' => spec), in declared order
    // Post: returns the item's label as menu() describes it, or null
    private static function itemLabel(RenderEngine $engine, ItemView $item, array $subs, string $list): ?string
    {
        $values = $item->props();
        foreach ($subs as $key => $spec) {
            $value = $values[substr($key, strlen($list) + 1)] ?? null;
            if (($spec['type'] ?? null) === 'link' && $value instanceof LinkView && trim((string) $value->label) !== '') {
                return $value->label;
            }
        }
        foreach ($subs as $key => $spec) {
            $text = ($spec['type'] ?? null) === 'text' && !str_starts_with((string) ($spec['source'] ?? ''), 'type.') ? $engine->reader()->text($values[substr($key, strlen($list) + 1)] ?? null) : null;
            if ($text !== null) {
                return $text;
            }
        }

        return null;
    }

    // Pre:  $page is an entry with Sections
    // Post: returns the page's first main heading with text, as plain text, in page order: each Section's own (its
    //       component's heading()), then its modules'; null when none has text
    public static function headline(RenderEngine $engine, object $page): ?string
    {
        $reader = $engine->reader();
        foreach ($reader->all($reader->attribute($page, ContentModelApplier::ENGINE_FIELDS['sections'])) as $section) {
            if (!is_object($section)) {
                continue;
            }
            foreach ([$section, ...$reader->all($reader->attribute($section, ContentModelApplier::ENGINE_FIELDS['modules']))] as $block) {
                $text = is_object($block) ? self::heading($engine, $block) : null;
                if ($text !== null) {
                    return $text;
                }
            }
        }

        return null;
    }

    // Pre:  $block is a block renderBlock() takes
    // Post: returns the text of the block's main heading: the prop at its component's heading() path (a library
    //       heading's 'heading.title', an import's own node), its tags and line breaks spaces, its entities decoded and
    //       its white space collapsed; null for a block no component renders, a component without a heading, or no text
    private static function heading(RenderEngine $engine, object $block): ?string
    {
        $identity = $engine->blockIdentity($block);
        $path = $identity === null ? null : $engine->library()->get($identity['component'])?->heading();
        if ($identity === null || $path === null) {
            return null;
        }
        $value = $engine->context($identity['component'], $identity['preset'], ['mode' => RenderEngine::MODE_SITE, 'source' => $block])['vars']['p'] ?? null;
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) || $value instanceof \ArrayAccess ? ($value[$key] ?? null) : null;
        }
        if (!is_string($value) && !$value instanceof \Stringable) {
            return null;
        }
        $html = preg_replace('/<br\s*\/?>|<\/(?:p|div|h[1-6]|li)>/i', ' ', (string) $value) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        return $text === '' ? null : $text;
    }
}
