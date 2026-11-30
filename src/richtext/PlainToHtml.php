<?php

namespace celo4ever\fieldslibrary\richtext;

use Craft;
use craft\base\FieldInterface;
use craft\db\Query;
use craft\db\Table;
use craft\events\ApplyFieldSaveEvent;
use craft\events\FieldLayoutEvent;
use craft\fields\MissingField;
use craft\helpers\Db;
use craft\helpers\Json;
use celo4ever\fieldslibrary\services\Usage;

/**
 * A stored value keeps its meaning when its reader becomes HTML (SECURITY-REVIEW-2026-11.md F2, F17). Craft stores a
 * field's value under its layout element's uid and reads it with whatever field that element names: when a kit rich
 * text field (RichTextFields::FALLBACK) that held plain text starts reading HTML, by its type turning CKEditor's or by
 * a layout element moving to it from a plain text field, each string stored there is escaped as toHtml() writes it.
 * Craft announces both changes before it applies them, on every environment and whatever applies them (craft up,
 * project-config/apply, a migration, a CP save), so the old values never print as HTML in between.
 *
 * @internal
 */
final class PlainToHtml
{
    // Craft's base class of the fields that hold HTML (CKEditor's among them); absent without CKEditor.
    private const HTML_FIELD = \craft\htmlfield\HtmlField::class;

    // Pre:  none
    // Post: returns whether a field of $type holds HTML: CKEditor's by name, whether its package loads or not, or any
    //       other HtmlField
    public static function holdsHtml(string $type): bool
    {
        return $type === RichTextFields::CKEDITOR_FIELD || is_a($type, self::HTML_FIELD, true);
    }

    // Pre:  $oldType is the field's type before the change (null for a new field), $newType after
    // Post: returns whether field $handle, a kit rich text field, starts reading HTML: its new type holds HTML and its
    //       old one did not
    public static function becomesHtml(string $handle, ?string $oldType, string $newType): bool
    {
        return isset(RichTextFields::FALLBACK[$handle]) && $oldType !== null && self::holdsHtml($newType) && !self::holdsHtml($oldType);
    }

    // Pre:  $old and $new are a field layout's configs before and after a save; $fieldOf maps a field uid to
    //       [handle, type] or null
    // Post: returns the uids of the layout's elements that kept their uid but moved from a field that holds no HTML to
    //       a kit rich text field that does, in $new's order
    public static function switched(array $old, array $new, \Closure $fieldOf): array
    {
        $before = self::fieldUids($old);
        $moved = [];
        foreach (self::fieldUids($new) as $uid => $fieldUid) {
            $was = $before[$uid] ?? null;
            if ($was === null || $was === $fieldUid) {
                continue;
            }
            $now = $fieldOf($fieldUid);
            $then = $fieldOf($was);
            if ($now !== null && $then !== null && isset(RichTextFields::FALLBACK[$now[0]]) && self::holdsHtml($now[1]) && !self::holdsHtml($then[1])) {
                $moved[] = $uid;
            }
        }

        return $moved;
    }

    // Pre:  $rows are Usage::craftValues() rows
    // Post: returns, for each row whose raw value is a string toHtml() did not write, its elementId, siteId,
    //       layoutElementUid and html (the string's toHtml())
    public static function writes(array $rows): array
    {
        $writes = [];
        foreach ($rows as $row) {
            $raw = $row['raw'] ?? null;
            if (!is_string($raw) || RichTextFields::isTextHtml($raw)) {
                continue;
            }
            $writes[] = ['elementId' => $row['elementId'], 'siteId' => $row['siteId'], 'layoutElementUid' => $row['layoutElementUid'], 'html' => RichTextFields::toHtml($raw)];
        }

        return $writes;
    }

    // Pre:  Craft is applying a field's Project Config (Fields::EVENT_BEFORE_APPLY_FIELD_SAVE)
    // Post: when the field is a kit rich text field whose type starts holding HTML, every string stored under its
    //       layout elements is its toHtml(), before Craft saves the field
    public static function onFieldApply(ApplyFieldSaveEvent $event): void
    {
        $field = $event->field;
        $newType = $event->config['type'] ?? null;
        if ($field === null || !is_string($newType) || !self::becomesHtml((string) $field->handle, self::typeOf($field), $newType)) {
            return;
        }
        $elements = [];
        foreach (Craft::$app->getFields()->getAllLayouts() as $layout) {
            foreach ($layout->getCustomFieldElements() as $element) {
                if ($element->getFieldUid() === $field->uid) {
                    $elements[] = (string) $element->uid;
                }
            }
        }
        self::convert($elements);
    }

    // Pre:  Craft is saving a field layout (Fields::EVENT_BEFORE_SAVE_FIELD_LAYOUT); its fields are applied already
    // Post: every string stored under an element that moves to a kit rich text field holding HTML from one that holds
    //       none (a field this apply deleted included) is its toHtml()
    public static function onLayoutSave(FieldLayoutEvent $event): void
    {
        $layout = $event->layout;
        if ($event->isNew || !$layout->id) {
            return;
        }
        $stored = (new Query())->select(['config'])->from([Table::FIELDLAYOUTS])->where(['id' => $layout->id])->scalar();
        $old = is_string($stored) ? Json::decode($stored) : [];
        $fields = Craft::$app->getFields();
        $fieldOf = static function (string $uid) use ($fields): ?array {
            $field = $fields->getFieldByUid($uid);
            if ($field !== null) {
                return [(string) $field->handle, self::typeOf($field)];
            }
            // A field the same apply deleted first (Project Config applies removals before changes) is trashed by now.
            $row = (new Query())->select(['handle', 'type'])->from([Table::FIELDS])->where(['uid' => $uid])->one();

            return is_array($row) ? [(string) $row['handle'], (string) $row['type']] : null;
        };
        self::convert(self::switched(is_array($old) ? $old : [], $layout->getConfig() ?? [], $fieldOf));
    }

    // Pre:  $config is a field layout config
    // Post: returns its custom field elements as layout element uid => field uid
    private static function fieldUids(array $config): array
    {
        $uids = [];
        foreach ($config['tabs'] ?? [] as $tab) {
            foreach ($tab['elements'] ?? [] as $element) {
                if (isset($element['uid'], $element['fieldUid']) && is_string($element['uid']) && is_string($element['fieldUid'])) {
                    $uids[$element['uid']] = $element['fieldUid'];
                }
            }
        }

        return $uids;
    }

    // Pre:  none
    // Post: returns the field's type: a missing field's the one it stands for, so a temporarily missing CKEditor field
    //       is not taken for plain text
    private static function typeOf(FieldInterface $field): string
    {
        return $field instanceof MissingField ? $field->expectedType : $field::class;
    }

    // Pre:  Craft is bootstrapped; $elements are layout element uids
    // Post: every string stored under them (elements, nested elements, drafts and revisions) that toHtml() did not
    //       write is its toHtml(), all or none (a savepoint inside a caller's transaction); element caches are
    //       invalidated when anything changed
    private static function convert(array $elements): void
    {
        $writes = $elements === [] ? [] : self::writes(Usage::craftValues($elements));
        if ($writes === []) {
            return;
        }
        $write = static function () use ($writes): void {
            foreach ($writes as $write) {
                $row = (new Query())->select(['id', 'content'])->from([Table::ELEMENTS_SITES])
                    ->where(['elementId' => $write['elementId'], 'siteId' => $write['siteId']])->one();
                $content = Json::decode((string) ($row['content'] ?? '{}'));
                $content[$write['layoutElementUid']] = $write['html'];
                // As Craft's own content migrations write it: the array, which the DB layer encodes for the JSON column.
                Db::update(Table::ELEMENTS_SITES, ['content' => $content], ['id' => (int) $row['id']], updateTimestamp: false);
            }
        };
        Craft::$app->getDb()->transaction($write);
        Craft::$app->getElements()->invalidateAllCaches();
    }
}
