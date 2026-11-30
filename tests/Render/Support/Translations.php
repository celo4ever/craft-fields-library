<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Craft's |t filter for the plain Twig environment of the render tests, on a site in the plugin's source
 * language: a message of the plugin's category comes from its catalogue (src/translations/en/fields-library.php)
 * with its {name} placeholders filled, as Craft::t() gives it. A message the catalogue lacks fails the render, so
 * every message a component template prints is catalogued; a message of another category is printed as written.
 */
final class Translations extends AbstractExtension
{
    public const CATEGORY = 'fields-library';

    /** @var array<string, string>|null message => translation, loaded once */
    private static ?array $catalogue = null;

    // Pre:  none
    // Post: returns the 't' filter
    public function getFilters(): array
    {
        return [new TwigFilter('t', [self::class, 'translate'])];
    }

    // Pre:  $category is a category name, or the params map with the category left out (Craft's 'site')
    // Post: returns the translation of $message with its {name} placeholders replaced by $params; throws
    //       \RuntimeException for a message of the plugin's category its catalogue lacks
    public static function translate(mixed $message, mixed $category = null, mixed $params = null, ?string $language = null): string
    {
        if (is_array($category)) {
            [$params, $category] = [$category, 'site'];
        }
        $message = (string) $message;
        if ($category === self::CATEGORY) {
            $catalogue = self::catalogue();
            if (!array_key_exists($message, $catalogue)) {
                throw new \RuntimeException("The message '{$message}' is not in src/translations/en/fields-library.php.");
            }
            $message = $catalogue[$message];
        }
        $pairs = [];
        foreach (is_array($params) ? $params : [] as $name => $value) {
            $pairs['{' . $name . '}'] = (string) $value;
        }

        return strtr($message, $pairs);
    }

    // Pre:  none
    // Post: returns the plugin's source-language catalogue
    public static function catalogue(): array
    {
        return self::$catalogue ??= require dirname(__DIR__, 3) . '/src/translations/en/fields-library.php';
    }
}
