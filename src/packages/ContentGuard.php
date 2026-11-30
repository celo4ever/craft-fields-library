<?php

namespace celo4ever\fieldslibrary\packages;

use Craft;
use craft\db\Query;
use craft\db\Table;
use craft\errors\OperationAbortedException;
use craft\events\EntryTypeEvent;
use craft\events\FieldEvent;
use craft\events\FieldLayoutEvent;
use craft\fields\Matrix;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\services\Usage;

/**
 * The content guard where Craft applies a change (docs/specs/STRUCTURE-MODE.md §4.5). `craft up` applies the YAML before
 * any content migration runs, so a package's migration can't stop what Project Config already took off. These
 * handlers refuse it as Craft applies it, on every environment: a layout of a site package's entry type or global set
 * losing an element that holds content (or keeping its uid on another field), and the deletion of a package's list
 * field or entry type that still holds content.
 *
 * @internal
 */
final class ContentGuard
{
    /** @var array<string, array<array-key, true>>|null */
    private static ?array $owned = null;

    // Pre:  $before and $after map a layout's custom field element uids to their field uids (null: not known)
    // Post: returns the element uids of $before that $after drops, or bases on another field when both are known, in
    //       $before's order
    public static function removed(array $before, array $after): array
    {
        $removed = [];
        foreach ($before as $uid => $fieldUid) {
            if (!array_key_exists($uid, $after) || ($fieldUid !== null && $after[$uid] !== null && $after[$uid] !== $fieldUid)) {
                $removed[] = (string) $uid;
            }
        }

        return $removed;
    }

    // Pre:  $config is a field layout's stored config (JSON text, an array, or null)
    // Post: returns its custom field elements as element uid => field uid
    public static function storedFields(mixed $config): array
    {
        $config = is_string($config) ? json_decode($config, true) : $config;
        $fields = [];
        foreach (is_array($config) && is_array($config['tabs'] ?? null) ? $config['tabs'] : [] as $tab) {
            foreach (is_array($tab['elements'] ?? null) ? $tab['elements'] : [] as $element) {
                if (is_string($element['uid'] ?? null) && is_string($element['fieldUid'] ?? null)) {
                    $fields[$element['uid']] = $element['fieldUid'];
                }
            }
        }

        return $fields;
    }

    // Pre:  $models are complete content models (PackageModel::complete())
    // Post: returns what they own: 'owners', the uids of their entry types and global sets (whose layouts are guarded);
    //       'lists', their list fields' uids; 'types', their entry types' and item types' uids; each retired list's
    //       field and item type count as theirs
    public static function ownership(array $models): array
    {
        $owned = ['owners' => [], 'lists' => [], 'types' => []];
        foreach ($models as $model) {
            foreach (['entryType', 'globalSet'] as $key) {
                if (is_string($model[$key]['uid'] ?? null)) {
                    $owned['owners'][$model[$key]['uid']] = true;
                    if ($key === 'entryType') {
                        $owned['types'][$model[$key]['uid']] = true;
                    }
                }
            }
            foreach ($model['lists'] ?? [] as $list) {
                $owned['owners'][$list['entryType']['uid']] = true;
                $owned['types'][$list['entryType']['uid']] = true;
                $owned['lists'][$list['field']['uid']] = true;
            }
            foreach (is_array($model['retired'] ?? null) ? $model['retired'] : [] as $retired) {
                $prop = (string) ($retired['prop'] ?? '');
                $owned['lists'][ContentModelApplier::listFieldUid((string) $model['component'], $prop)] = true;
                $owned['types'][ContentModelApplier::listTypeUid((string) $model['component'], $prop)] = true;
            }
        }

        return $owned;
    }

    // Pre:  $places are content holders (Usage::contentHolders()); $what names what the change takes off
    // Post: returns the refusal's sentence, naming the places
    public static function message(string $what, array $places): string
    {
        $names = implode(', ', array_map(static fn (array $place): string => (string) ($place['title'] ?? $place['elementId'] ?? ''), $places));

        return "Fields Library: content is stored in {$what} ({$names}). Nothing was changed. Hide those elements in a preset instead, or move the content first, then apply again.";
    }

    // Pre:  Craft is running; the event is Fields::EVENT_BEFORE_SAVE_FIELD_LAYOUT
    // Post: throws OperationAbortedException, before Craft saves the layout, when it is the layout of a site package's
    //       entry type or global set and drops (or moves to another field) an element whose content a live element
    //       holds; otherwise does nothing
    public static function onLayoutSave(FieldLayoutEvent $event): void
    {
        $layout = $event->layout;
        if ($event->isNew || $layout->id === null || self::owned()['owners'] === []) {
            return;
        }
        $owner = (new Query())->select(['uid'])->from([Table::ENTRYTYPES])->where(['fieldLayoutId' => $layout->id])->scalar()
            ?: (new Query())->select(['uid'])->from([Table::GLOBALSETS])->where(['fieldLayoutId' => $layout->id])->scalar();
        if (!is_string($owner) || !isset(self::owned()['owners'][$owner])) {
            return;
        }
        $after = [];
        foreach ($layout->getCustomFieldElements() as $element) {
            $after[(string) $element->uid] = $element->getFieldUid();
        }
        $before = self::storedFields((new Query())->select(['config'])->from([Table::FIELDLAYOUTS])->where(['id' => $layout->id])->scalar());
        $layoutUids = [];
        $listUids = [];
        foreach (self::removed($before, $after) as $uid) {
            if (Craft::$app->getFields()->getFieldByUid($before[$uid]) instanceof Matrix) {
                $listUids[] = $before[$uid];
            } else {
                $layoutUids[] = $uid;
            }
        }
        if ($layoutUids === [] && $listUids === []) {
            return;
        }
        $places = Usage::contentHolders($layoutUids, $listUids, [], 5);
        if ($places !== []) {
            throw new OperationAbortedException(self::message('what this change takes off a layout', $places));
        }
    }

    // Pre:  Craft is running; the event is Fields::EVENT_BEFORE_APPLY_FIELD_DELETE
    // Post: throws OperationAbortedException, before Craft deletes it, when the field is a site package's list (or a
    //       list Structure mode retired) that still holds nested entries; otherwise does nothing
    public static function onFieldDelete(FieldEvent $event): void
    {
        $uid = (string) $event->field->uid;
        if (!isset(self::owned()['lists'][$uid])) {
            return;
        }
        $places = Usage::contentHolders([], [$uid], [], 5);
        if ($places !== []) {
            throw new OperationAbortedException(self::message("the list {$event->field->handle} this change deletes", $places));
        }
    }

    // Pre:  Craft is running; the event is Entries::EVENT_BEFORE_APPLY_ENTRY_TYPE_DELETE
    // Post: throws OperationAbortedException, before Craft deletes it (which trashes its entries), when the entry type is
    //       a site package's own or one of its lists' item types and a live entry of it exists; otherwise does nothing
    public static function onEntryTypeDelete(EntryTypeEvent $event): void
    {
        $uid = (string) $event->entryType->uid;
        if (!isset(self::owned()['types'][$uid])) {
            return;
        }
        $places = Usage::contentHolders([], [], [$uid], 5);
        if ($places !== []) {
            throw new OperationAbortedException(self::message("entries of the entry type {$event->entryType->handle} this change deletes", $places));
        }
    }

    // Pre:  Craft is running
    // Post: returns ownership() of every site package whose content model reads, once per request; a package whose
    //       model doesn't read owns nothing here (components/validate reports it)
    private static function owned(): array
    {
        if (self::$owned === null) {
            $root = rtrim((string) Craft::getAlias(BaseFields::componentsService()->siteComponentsPath, false), '/');
            $models = [];
            foreach (glob("{$root}/*/content-model.json") ?: [] as $path) {
                try {
                    $models[] = PackageModel::read(dirname($path));
                } catch (\InvalidArgumentException) {
                    continue;
                }
            }
            self::$owned = self::ownership($models);
        }

        return self::$owned;
    }
}
