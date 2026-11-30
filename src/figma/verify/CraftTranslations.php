<?php

namespace celo4ever\fieldslibrary\figma\verify;

use Craft;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Craft's |t filter for the plain Twig environment Verify renders a package in (PackageTemplates): a component
 * template prints its own words (a menu button's label) through it, as the site renders them.
 *
 * @internal
 */
final class CraftTranslations extends AbstractExtension
{
    // Pre:  none
    // Post: returns the 't' filter
    public function getFilters(): array
    {
        return [new TwigFilter('t', [self::class, 'translate'])];
    }

    // Pre:  $category is a category name, or the params map with the category left out (Craft's 'site'); Craft runs
    // Post: returns Craft::t() of $message, as Craft's own |t filter gives it
    public static function translate(mixed $message, mixed $category = null, mixed $params = null, ?string $language = null): string
    {
        if (is_array($category)) {
            [$params, $category] = [$category, 'site'];
        }

        return Craft::t(is_string($category) ? $category : 'site', (string) $message, is_array($params) ? $params : [], $language);
    }
}
