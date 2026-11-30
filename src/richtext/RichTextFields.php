<?php

namespace celo4ever\fieldslibrary\richtext;

use Craft;
use craft\fields\PlainText;
use celo4ever\fieldslibrary\install\ContentModel;

/**
 * The kit's two rich text fields (packages\PackageModel::KIT richText and inlineText) and CKEditor for Craft, which the
 * plugin integrates with and never requires (docs/internal/records/LICENCES.md): with CKEditor installed they are CKEditor fields, as
 * the bundled content model declares them, with formatting, links and the Brand's text marks; without it each is the
 * plain text FALLBACK declares, its line breaks and paragraphs kept on the site (toHtml()). CkeditorUpgrade turns a
 * site's plain text fields into CKEditor fields once CKEditor is installed, and PlainToHtml converts their stored text
 * as Craft applies that change.
 *
 * @internal
 */
final class RichTextFields
{
    public const PLUGIN = 'ckeditor';

    // ::class names the optional CKEditor field without loading it.
    public const CKEDITOR_FIELD = \craft\ckeditor\Field::class;

    public const PLAIN_TEXT = \craft\fields\PlainText::class;

    // Each kit rich text field's plain text: a multi-line text (the inline text one row high, a title's), and its
    // instructions without the «Styles» menu it lacks.
    public const FALLBACK = [
        'fl_simple_rich_text' => ['initialRows' => 4, 'instructions' => 'A blank line starts a new paragraph.'],
        'fl_inline_text' => ['initialRows' => 1, 'instructions' => 'A short text or a title. A new line breaks it there.'],
    ];

    // Pre:  Craft is bootstrapped
    // Post: returns whether the CKEditor plugin is installed and enabled
    public static function enabled(): bool
    {
        return Craft::$app->getPlugins()->isPluginEnabled(self::PLUGIN);
    }

    // Pre:  Craft is bootstrapped
    // Post: returns whether the kit's rich text fields hold HTML: the site's rich text field exists and is not a plain
    //       text (it is CKEditor's)
    public static function holdsHtml(): bool
    {
        $field = Craft::$app->getFields()->getFieldByHandle(array_key_first(self::FALLBACK));

        return $field !== null && !$field instanceof PlainText;
    }

    // Pre:  $item is the bundled Project Config item of a FALLBACK field
    // Post: returns the item of its plain text: the same handle, name and translation, the FALLBACK settings
    public static function plainConfig(array $item): array
    {
        $fallback = self::FALLBACK[$item['handle']];

        return [
            'columnSuffix' => null,
            'handle' => $item['handle'],
            'instructions' => $fallback['instructions'],
            'name' => $item['name'],
            'searchable' => $item['searchable'] ?? false,
            'settings' => ['byteLimit' => null, 'charLimit' => null, 'code' => false, 'initialRows' => $fallback['initialRows'], 'multiline' => true, 'placeholder' => null, 'uiMode' => 'normal'],
            'tip' => null,
            'translationKeyFormat' => $item['translationKeyFormat'] ?? null,
            'translationMethod' => $item['translationMethod'] ?? 'none',
            'type' => self::PLAIN_TEXT,
            'warning' => null,
        ];
    }

    // Pre:  none
    // Post: returns $model with each FALLBACK field that it declares as a CKEditor field replaced by its plainConfig(),
    //       under the same uid
    public static function plainModel(ContentModel $model): ContentModel
    {
        foreach (array_keys(self::FALLBACK) as $handle) {
            $uid = $model->uidOf(ContentModel::FIELDS, $handle);
            $item = $uid === null ? null : $model->item(ContentModel::FIELDS, $uid);
            if ($item !== null && $item['type'] === self::CKEDITOR_FIELD) {
                $model = $model->withItem(ContentModel::FIELDS, $uid, self::plainConfig($item));
            }
        }

        return $model;
    }

    // Pre:  none
    // Post: returns $type, the type of a site's field $handle, is the plain text of a FALLBACK field
    public static function isPlain(string $handle, ?string $type): bool
    {
        return isset(self::FALLBACK[$handle]) && $type === self::PLAIN_TEXT;
    }

    // Pre:  $plain is a plain text field's value
    // Post: returns its HTML, as a CKEditor field holds it: every text escaped, a <p> per paragraph (a blank line between
    //       two), a <br> at each other line break; '' for blank text
    public static function toHtml(string $plain): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $plain));
        if ($text === '') {
            return '';
        }
        $paragraphs = array_map(
            static fn (string $paragraph): string => '<p>' . implode('<br>', array_map(
                static fn (string $line): string => htmlspecialchars(trim($line), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                explode("\n", trim($paragraph)),
            )) . '</p>',
            preg_split('/\n[ \t]*\n\s*/', $text) ?: [$text],
        );

        return implode('', $paragraphs);
    }

    // Pre:  none
    // Post: returns whether $value is HTML toHtml() could have written: '' or <p> paragraphs of escaped text and <br>,
    //       safe as HTML whatever wrote it. String functions, not one regex over the whole value: PCRE's JIT stack runs
    //       out on a long text, and a failed match would escape it twice
    public static function isTextHtml(string $value): bool
    {
        if ($value === '') {
            return true;
        }
        if (!str_starts_with($value, '<p>') || !str_ends_with($value, '</p>')) {
            return false;
        }
        foreach (explode('</p><p>', substr($value, 3, -4)) as $paragraph) {
            $text = str_replace(['<br>', '&amp;', '&lt;', '&gt;'], '', $paragraph);
            if (strpbrk($text, '<>&') !== false) {
                return false;
            }
        }

        return true;
    }

    // Pre:  $html is a rich text's HTML (RichText::html(), a CKEditor field's value)
    // Post: returns its text for a plain text field: a line break for each <br> and list item, a blank line between
    //       paragraphs and blocks, no tag, entities decoded
    public static function toPlain(string $html): string
    {
        $text = preg_replace(['/<br\s*\/?>/i', '/<\/(?:p|h[1-6]|blockquote|ul|ol)>/i', '/<\/li>/i'], ["\n", "\n\n", "\n"], $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }
}
