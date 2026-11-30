<?php

namespace celo4ever\fieldslibrary\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\UrlHelper;
use craft\web\View;
use GraphQL\Type\Definition\Type;
use celo4ever\fieldslibrary\animation\BrandColors;
use celo4ever\fieldslibrary\animation\Snippet;
use celo4ever\fieldslibrary\assetbundles\EditorAsset;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\controllers\AnimationController;
use celo4ever\fieldslibrary\controls\CraftTokenSets;
use yii\db\Schema;

/**
 * A block's animation (fl_animation, docs/specs/ANIMATIONS.md): a scene pasted from a design tool, HTML and its CSS, shown
 * in an image slot instead of the image. Its value is only ever what animation\Snippet writes, read again on every load
 * and save, so no stored value holds what the sanitizer would not write. Each colour of the scene keeps the Brand colour
 * the editor chose for it, or its own.
 *
 * The input is the editor build's 'animation' entry: a paste box, the scene's preview (sanitized by
 * POST api/animation/parse), a Brand colour per scene colour and a description. Without the build it is the paste
 * box and the description.
 */
class AnimationField extends Field
{
    public const INPUT_TEMPLATE = 'fields-library/_components/fieldtypes/AnimationField/input';

    // The editor build entry of the input (EditorAsset, vite.editor.config.ts).
    public const INPUT_ENTRY = 'animation';

    // Pre:  none
    // Post: returns the field type's name in the CP
    public static function displayName(): string
    {
        return Craft::t('fields-library', 'Animation');
    }

    // Pre:  none
    // Post: returns the field type's CP icon
    public static function icon(): string
    {
        return 'wand-magic-sparkles';
    }

    // Pre:  none
    // Post: returns the PHP type of a normalized value
    public static function phpType(): string
    {
        return 'array|null';
    }

    // Pre:  none
    // Post: returns the content type: JSON
    public static function dbType(): string
    {
        return Schema::TYPE_JSON;
    }

    // Pre:  $value is what the input posts ({paste, label?, colors?: {var: Brand colour slug or ''}}), a stored value
    //       (Snippet::value()'s, decoded or as JSON) or anything else
    // Post: returns Snippet::value() of it: the scene as the sanitizer writes it, each colour with its Brand choice, a
    //       paste trimmed of the CSS it does not use and a stored value read without trimming it again; null for no
    //       value, a value it cannot read or a paste that keeps no element
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!is_array($value)) {
            return null;
        }
        // A paste is trimmed of the CSS its scene does not use; a stored value was trimmed when it was pasted.
        $pasted = array_key_exists('paste', $value);
        if ($pasted) {
            $colors = [];
            foreach (is_array($value['colors'] ?? null) ? $value['colors'] : [] as $var => $brand) {
                $colors[] = ['var' => (string) $var, 'brand' => is_string($brand) && $brand !== '' ? $brand : null];
            }
            $value = ['html' => is_string($value['paste']) ? $value['paste'] : '', 'css' => '', 'colors' => $colors, 'label' => $value['label'] ?? ''];
        }
        if (!is_string($value['html'] ?? '') || !is_string($value['css'] ?? '')) {
            return null;
        }

        return Snippet::value($value, $pasted);
    }

    // Pre:  $value is a normalized value
    // Post: returns it as stored: the value itself, or null
    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return is_array($value) ? $value : null;
    }

    // Pre:  $value is a normalized value
    // Post: returns the paste the input's box shows for it: its HTML, then its CSS in a <style>; '' for none
    public static function pasteOf(?array $value): string
    {
        if ($value === null) {
            return '';
        }

        return $value['css'] === '' ? $value['html'] : $value['html'] . "\n<style>\n" . $value['css'] . "\n</style>";
    }

    // Pre:  $value is a normalized value; $brandColors is BrandColors::options()'s; $labels the input's UI strings
    // Post: returns the input's data: {value, paste (pasteOf()), brandColors, capsuleCss (Snippet::CAPSULE_CSS, which the
    //       preview writes first), sceneClass (the scene's root, Snippet::SCENE_CLASS), urls: {parse}, csrfToken, labels}
    public static function inputData(?array $value, array $brandColors, string $parseUrl, ?string $csrfToken, array $labels): array
    {
        return [
            'value' => $value,
            'paste' => self::pasteOf($value),
            'brandColors' => $brandColors,
            'capsuleCss' => Snippet::CAPSULE_CSS,
            'sceneClass' => Snippet::SCENE_CLASS,
            'urls' => ['parse' => $parseUrl],
            'csrfToken' => $csrfToken,
            'labels' => $labels,
        ];
    }

    // Pre:  CP request
    // Post: returns the input: the paste box and the description, which the 'animation' entry, when built, enhances
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $value = $this->normalizeValue($value, $element);
        $view = Craft::$app->getView();
        if (is_file(dirname(__DIR__) . '/assetbundles/editor/' . self::INPUT_ENTRY . '.js')) {
            EditorAsset::registerEntry($view, self::INPUT_ENTRY);
        }
        $brand = Brand::service()->current();
        $brandColors = array_map(static fn (array $color): array => [
            'label' => match ($color['slug']) {
                'white' => Craft::t('fields-library', 'White'),
                'black' => Craft::t('fields-library', 'Black'),
                default => $color['label'],
            },
            'group' => $color['group'] === 'Colours' ? Craft::t('fields-library', 'Colours') : $color['group'],
        ] + $color, BrandColors::options($brand, CraftTokenSets::labelsFromModel($brand)));
        $t = static fn (string $message): string => Craft::t('fields-library', $message);
        $request = Craft::$app->getRequest();

        return $view->renderTemplate(self::INPUT_TEMPLATE, [
            'id' => $this->getInputId(),
            'name' => $this->handle,
            'describedBy' => $this->describedBy,
            'value' => $value,
            'data' => self::inputData($value, $brandColors, UrlHelper::cpUrl(AnimationController::PARSE_ROUTE), $request instanceof \craft\web\Request ? $request->getCsrfToken() : null, [
                'paste' => $t('Paste the animation'),
                'pasteHelp' => $t('Its HTML and its <style> in one piece, as Claude Design gives a standalone illustration.'),
                'preview' => $t('Preview'),
                'colors' => $t('Colours'),
                'keep' => $t('Keep its colour'),
                'search' => $t('Search colours'),
                'description' => $t('Description'),
                'descriptionHelp' => $t('What it shows, for screen readers. Left empty, they skip it.'),
                'remove' => $t('Remove'),
                // One sentence per code of the report (Snippet::ISSUES), in its order.
                'issues' => [
                    'script' => $t('Scripts are left out: a scene only draws.'),
                    'event' => $t('Event attributes (onclick…) are left out: a scene only draws.'),
                    'frame' => $t('Frames and embedded objects are left out.'),
                    'media' => $t('Images, video and audio are left out: draw them in the scene with SVG or CSS.'),
                    'form' => $t('Form fields are left out.'),
                    'link' => $t('Links are kept as plain text or drawing.'),
                    'external' => $t('Anything the scene would load from outside (files, fonts, url()) is left out.'),
                    'page' => $t('Page tags (meta, base) are left out.'),
                    'at-rule' => $t('CSS at-rules other than @keyframes, @media, @supports, @container and @layer are left out.'),
                    'host' => $t('Rules on the scene’s box (:host) are left out: its size and place are the preset’s.'),
                    'important' => $t('!important in a style attribute is left out.'),
                    'nesting' => $t('Deeply nested CSS, blocks or selectors, is left out.'),
                    'smil' => $t('SVG animations (animate, set) are left out: animate with CSS, so the pause button can stop them.'),
                    'reuse' => $t('SVG copies (use, marker) are left out: a copy of a copy can freeze a page, so draw each shape.'),
                    'part-motion' => $t('Motion on parts such as ::marker or ::first-letter is left out: the pause button cannot stop it.'),
                    'font' => $t('SVG fonts are left out.'),
                    'unknown' => $t('Elements a scene cannot hold, such as foreignObject, are left out.'),
                    'unused' => $t('CSS the scene does not use is left out.'),
                    'dark-theme' => $t('The dark theme is left out: the site is light.'),
                ],
                'noColors' => $t('The scene sets its colours directly, so the Brand cannot stand in for them: ask Claude Design to put them in CSS variables on :root.'),
                'empty' => $t('Nothing in the paste can be shown: it needs the scene’s HTML.'),
                'tooLongPaste' => $t('The paste is {size} KB; an animation takes a paste of up to {limit} KB.'),
                'tooLongScene' => $t('Once cleaned, the scene is {size} KB; an animation keeps up to {limit} KB.'),
                'failed' => $t('The paste could not be read. Try again.'),
            ]),
        ], View::TEMPLATE_MODE_CP);
    }

    // Pre:  $value is a normalized value
    // Post: returns the search keywords: the description
    protected function searchKeywords(mixed $value, ElementInterface $element): string
    {
        return is_array($value) ? (string) ($value['label'] ?? '') : '';
    }

    // Pre:  none
    // Post: returns the GraphQL definition: a String holding the stored value as JSON, or null
    public function getContentGqlType(): Type|array
    {
        return [
            'name' => $this->handle,
            'type' => Type::string(),
            'resolve' => function (mixed $source): ?string {
                $value = $source instanceof ElementInterface ? $source->getFieldValue((string) $this->handle) : null;

                return is_array($value) ? (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
            },
        ];
    }
}
