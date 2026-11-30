<?php

namespace celo4ever\fieldslibrary\fields;

use Craft;
use craft\base\FieldInterface;
use craft\ckeditor\events\ModifyConfigEvent;
use craft\htmlfield\events\ModifyPurifierConfigEvent;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\TextMarks;

/**
 * The «Styles» menu of the kit's CKEditor fields (docs/figma/TEXT-MARKS.md): CKEditor's style dropdown, listing the
 * Brand's text marks, each wrapping the selection in <span class="fl-mark-<slug>">, the marked words drawn in the
 * editor as on the site. The inline text keeps no class but the marks' on save. The marks are the Brand's, its own
 * and its Figma foundations' (TextMarks::all()), read when a field renders, so a new mark needs no field change.
 *
 * @internal
 */
final class TextMarkEditor
{
    // The kit's inline text (PackageModel::KIT['inlineText']): its HTML holds no class but the marks'.
    public const INLINE_FIELD = 'fl_inline_text';

    // Pre:  $event is a CKEditor field's config being built
    // Post: a toolbar with 'style' lists the Brand's marks as style definitions, and the editor's view draws them; a
    //       toolbar of a Brand with no marks loses 'style'
    public static function onConfig(ModifyConfigEvent $event): void
    {
        if (!in_array('style', $event->toolbar, true)) {
            return;
        }
        $model = Brand::service()->current();
        $marks = TextMarks::all($model);
        $event->toolbar = self::toolbar($event->toolbar, $marks !== []);
        if ($marks === []) {
            return;
        }
        $event->baseConfig['style'] = ['definitions' => self::definitions($marks)];
        Craft::$app->getView()->registerCss(TextMarks::editorCss($model));
    }

    // Pre:  $event is a CKEditor field's purifier config being built
    // Post: the inline text's purifier keeps no class but the Brand's marks' (none without marks)
    public static function onPurifierConfig(ModifyPurifierConfigEvent $event): void
    {
        $field = $event->sender;
        if ($event->config === null || !$field instanceof FieldInterface || !self::isInline($field)) {
            return;
        }
        $event->config->set('Attr.AllowedClasses', self::classes(TextMarks::all(Brand::service()->current())));
    }

    // Pre:  $marks are the Brand's text marks, {slug, name} (TextMarks::all())
    // Post: returns CKEditor's style definitions: one per mark, its name, a <span> and its class
    public static function definitions(array $marks): array
    {
        return array_map(static fn (array $mark): array => ['name' => $mark['name'], 'element' => 'span', 'classes' => [TextMarks::className($mark['slug'])]], array_values($marks));
    }

    // Pre:  $marks are the Brand's text marks
    // Post: returns their classes
    public static function classes(array $marks): array
    {
        return array_map(static fn (array $mark): string => TextMarks::className($mark['slug']), array_values($marks));
    }

    // Pre:  $toolbar is a CKEditor toolbar
    // Post: returns it, without 'style' when $marks is false and with no separator left first, last or twice in a row
    public static function toolbar(array $toolbar, bool $marks): array
    {
        if ($marks) {
            return $toolbar;
        }
        $out = [];
        foreach ($toolbar as $item) {
            if ($item === 'style' || ($item === '|' && ($out === [] || end($out) === '|'))) {
                continue;
            }
            $out[] = $item;
        }

        return end($out) === '|' ? array_slice($out, 0, -1) : $out;
    }

    // Pre:  none
    // Post: returns true for the inline text or an instance of it (the same uid under another handle)
    private static function isInline(FieldInterface $field): bool
    {
        $uid = $field->uid ?? null;

        return is_string($uid) && Craft::$app->getFields()->getFieldByUid($uid)?->handle === self::INLINE_FIELD;
    }
}
