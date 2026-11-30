<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\helpers\Slug;

/**
 * A text mark's name (docs/figma/TEXT-MARKS.md): a Figma style named «Marks/<name>», a paint style for its colour or
 * gradient, a text style for its font, declares one, and a text's range that uses it renders as
 * <span class="fl-mark-<slug>">. The one reader of a mark's name for the Brand, the importer and the editor, and of
 * every mark a Brand has: its own (BrandMarks) and its Figma foundations'. Pure.
 *
 * @internal
 */
final class TextMarks
{
    public const PREFIX = 'Marks';

    public const CLASS_PREFIX = 'fl-mark-';

    // Pre:  none
    // Post: returns the mark a style's name declares, the rest of its path with each segment trimmed
    //       ('Marks / Accent gradient' → 'Accent gradient'), or null for a style no mark's
    public static function name(?string $style): ?string
    {
        $segments = array_map('trim', explode('/', (string) $style));
        $rest = array_values(array_filter(array_slice($segments, 1), static fn (string $segment): bool => $segment !== ''));

        return $segments[0] !== self::PREFIX || $rest === [] ? null : implode('/', $rest);
    }

    // Pre:  $name is a mark's name (name())
    // Post: returns its slug, Slug::kebab() ('Accent gradient' → 'accent-gradient'); '' when nothing of it is a CSS name
    public static function slug(string $name): string
    {
        return Slug::kebab($name);
    }

    // Pre:  $slug is a mark's slug
    // Post: returns the class a marked range takes: 'fl-mark-<slug>'
    public static function className(string $slug): string
    {
        return self::CLASS_PREFIX . $slug;
    }

    // Pre:  $model is a Brand model
    // Post: returns every mark it has, {slug, name}, in its order
    public static function all(array $model): array
    {
        return array_map(static fn (array $mark): array => ['slug' => $mark['slug'], 'name' => $mark['name']], $model['marks'] ?? []);
    }

    // Pre:  $model is a Brand model
    // Post: returns the CSS that draws every mark it has in a CKEditor field of the control panel
    //       (BrandMarks::editorCss()); '' without marks
    public static function editorCss(array $model): string
    {
        return BrandMarks::editorCss($model);
    }
}
