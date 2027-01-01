<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\base\ElementInterface;
use craft\db\Query;
use craft\db\Table;
use craft\events\ElementEvent;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\fields\presetfield\PresetValue;
use celo4ever\fieldslibrary\migrations\Install;
use yii\db\Expression;

/**
 * Indexed lookup table for PresetField references ({{%fieldslibrary_preset_refs}}, schema 2.29.0).
 * Eliminates full-table JSON scans on elements_sites.content inside Usage::of(), Usage::ofDefault(),
 * Usage::ofComponent() and Usage::places(). Kept in sync on element save/delete/restore and rebuilt by
 * m261231_003300_fl_preset_refs or `fields-library/presets/reindex`.
 *
 * @internal
 */
final class PresetRefIndex
{
    public const TABLE = Install::PRESET_REFS;

    private const CHUNK_SIZE = 500;

    private static ?bool $ready = null;

    // Pre:  none
    // Post: clears the per-request tableReady() cache (for tests and migrations)
    public static function resetCache(): void
    {
        self::$ready = null;
    }

    // Pre:  Craft is bootstrapped
    // Post: returns whether {{%fieldslibrary_preset_refs}} exists (cached per request)
    public static function tableReady(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }
        try {
            $ready = Craft::$app->getDb()->tableExists(self::TABLE);
        } catch (\Throwable) {
            return false;
        }
        self::$ready = $ready;

        return $ready;
    }

    // Pre:  $placements maps layoutElementUid => component handle; $values maps layoutElementUid => decoded stored value
    // Post: returns one index row per placement with normalized presetUid (UUID only) and rawValue (string|null, preserving
    //       template slot tokens and non-UUID values so Usage::slotted() and Usage::relies() stay identical)
    /**
     * @param array<string, string> $placements
     * @param array<string, mixed> $values
     * @return list<array{elementId: int, siteId: int, layoutElementUid: string, component: string, presetUid: ?string, rawValue: ?string}>
     */
    public static function rowsForElement(int $elementId, int $siteId, array $placements, array $values): array
    {
        $rows = [];
        foreach ($placements as $layoutUid => $component) {
            if (preg_match('/^[0-9a-f-]{36}$/i', $layoutUid) !== 1 || $component === '') {
                continue;
            }
            $raw = $values[$layoutUid] ?? null;
            $rawValue = self::encodeRaw($raw);
            $normalized = PresetValue::normalize($raw);
            $presetUid = ($normalized !== null && PresetValue::isUid($normalized))
                ? strtolower($normalized)
                : null;
            $rows[] = [
                'elementId' => $elementId,
                'siteId' => $siteId,
                'layoutElementUid' => $layoutUid,
                'component' => substr($component, 0, 64),
                'presetUid' => $presetUid,
                'rawValue' => $rawValue,
            ];
        }

        return $rows;
    }

    // Pre:  none
    // Post: returns the scalar representation stored in rawValue (null when missing/empty), capped to 255 chars
    public static function encodeRaw(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        if (is_string($raw)) {
            return mb_substr($raw, 0, 255, 'UTF-8');
        }
        $encoded = json_encode($raw);

        return $encoded === false ? null : mb_substr($encoded, 0, 255, 'UTF-8');
    }

    // Pre:  Elements::EVENT_AFTER_SAVE_ELEMENT fired
    // Post: updates the element's rows in {{%fieldslibrary_preset_refs}} when the table exists
    public static function onAfterSave(ElementEvent $event): void
    {
        if (!self::tableReady()) {
            return;
        }
        try {
            self::syncElement($event->element);
        } catch (\Throwable $e) {
            Craft::warning('PresetRefIndex sync skipped: ' . $e->getMessage(), __METHOD__);
        }
    }

    // Pre:  Elements::EVENT_AFTER_DELETE_ELEMENT fired
    // Post: removes the deleted element's rows from {{%fieldslibrary_preset_refs}} when the table exists
    public static function onAfterDelete(ElementEvent $event): void
    {
        if (!self::tableReady() || $event->element->id === null) {
            return;
        }
        try {
            self::deleteElement((int) $event->element->id);
        } catch (\Throwable $e) {
            Craft::warning('PresetRefIndex delete skipped: ' . $e->getMessage(), __METHOD__);
        }
    }

    // Pre:  Elements::EVENT_AFTER_RESTORE_ELEMENT fired
    // Post: re-indexes the restored element's rows when the table exists
    public static function onAfterRestore(ElementEvent $event): void
    {
        if (!self::tableReady()) {
            return;
        }
        try {
            self::syncElement($event->element);
        } catch (\Throwable $e) {
            Craft::warning('PresetRefIndex restore sync skipped: ' . $e->getMessage(), __METHOD__);
        }
    }

    // Pre:  Craft is bootstrapped; {{%fieldslibrary_preset_refs}} exists
    // Post: replaces the stored rows for ($element->id, $element->siteId) with the element's current PresetField values
    //       (revisions included so Usage::of() matches craftValues())
    public static function syncElement(ElementInterface $element): void
    {
        if (!self::tableReady() || $element->id === null) {
            return;
        }
        $elementId = (int) $element->id;
        $siteId = (int) $element->siteId;
        $db = Craft::$app->getDb();

        $placements = [];
        $values = [];
        $layout = $element->getFieldLayout();
        if ($layout !== null) {
            foreach ($layout->getCustomFieldElements() as $layoutElement) {
                try {
                    $field = $layoutElement->getField();
                } catch (\Throwable) {
                    continue;
                }
                if (!$field instanceof PresetField || !is_string($layoutElement->uid) || $layoutElement->uid === '' || !is_string($field->component) || $field->component === '') {
                    continue;
                }
                $placements[$layoutElement->uid] = $field->component;
                $handle = (string) $field->handle;
                try {
                    $values[$layoutElement->uid] = $handle !== '' ? $element->getFieldValue($handle) : null;
                } catch (\Throwable) {
                    $values[$layoutElement->uid] = null;
                }
            }
        }

        $db->createCommand()->delete(self::TABLE, ['elementId' => $elementId, 'siteId' => $siteId])->execute();
        if ($placements === []) {
            return;
        }
        $rows = self::rowsForElement($elementId, $siteId, $placements, $values);
        self::insertRows($rows);
    }

    // Pre:  Craft is bootstrapped; {{%fieldslibrary_preset_refs}} exists
    // Post: deletes every index row owned by $elementId
    public static function deleteElement(int $elementId): void
    {
        if (!self::tableReady()) {
            return;
        }
        Craft::$app->getDb()->createCommand()->delete(self::TABLE, ['elementId' => $elementId])->execute();
    }

    // Pre:  Craft is bootstrapped; {{%fieldslibrary_preset_refs}} exists
    // Post: clears and rebuilds every row from elements_sites across all PresetField placements (MySQL & PostgreSQL);
    //       returns the number of rows inserted
    public static function rebuildAll(): int
    {
        if (!self::tableReady()) {
            return 0;
        }
        $db = Craft::$app->getDb();
        $db->createCommand()->delete(self::TABLE)->execute();

        $byLayout = [];
        foreach (Craft::$app->getFields()->getAllLayouts() as $layout) {
            if ($layout->id === null) {
                continue;
            }
            $layoutId = (int) $layout->id;
            foreach ($layout->getCustomFieldElements() as $layoutElement) {
                try {
                    $field = $layoutElement->getField();
                } catch (\Throwable) {
                    continue;
                }
                if (!$field instanceof PresetField || !is_string($layoutElement->uid) || preg_match('/^[0-9a-f-]{36}$/i', $layoutElement->uid) !== 1 || !is_string($field->component) || $field->component === '') {
                    continue;
                }
                $byLayout[$layoutId][$layoutElement->uid] = $field->component;
            }
        }

        $total = 0;
        $batch = [];
        foreach ($byLayout as $layoutId => $placements) {
            $uids = array_keys($placements);
            $select = ['es.elementId', 'es.siteId'];
            $aliases = [];
            foreach ($uids as $i => $uid) {
                $alias = "v{$i}";
                $aliases[$alias] = $uid;
                if ($db->getIsPgsql()) {
                    $select[$alias] = new Expression('([[es.content]] -> :key' . $i . ')::text', [":key{$i}" => $uid]);
                } else {
                    $select[$alias] = new Expression('JSON_EXTRACT([[es.content]], :path' . $i . ')', [":path{$i}" => '$."' . $uid . '"']);
                }
            }
            $query = (new Query())
                ->select($select)
                ->from(['es' => Table::ELEMENTS_SITES])
                ->innerJoin(['e' => Table::ELEMENTS], '[[e.id]] = [[es.elementId]]')
                ->where(['e.fieldLayoutId' => $layoutId]);

            foreach ($query->each(self::CHUNK_SIZE) as $row) {
                $values = [];
                foreach ($aliases as $alias => $uid) {
                    $values[$uid] = $row[$alias] === null ? null : json_decode((string) $row[$alias], true);
                }
                foreach (self::rowsForElement((int) $row['elementId'], (int) $row['siteId'], $placements, $values) as $item) {
                    $batch[] = $item;
                    if (count($batch) >= self::CHUNK_SIZE) {
                        self::insertRows($batch);
                        $total += count($batch);
                        $batch = [];
                    }
                }
            }
        }

        if ($batch !== []) {
            self::insertRows($batch);
            $total += count($batch);
        }

        return $total;
    }

    // Pre:  Craft is bootstrapped; {{%fieldslibrary_preset_refs}} exists; $uids are layout element uids
    // Post: returns [{elementId, siteId, layoutElementUid, raw}] for every non-null indexed value under $uids,
    //       matching Usage::craftValues()
    public static function valuesForUids(array $uids): array
    {
        $clean = array_values(array_filter($uids, static fn (mixed $uid): bool => is_string($uid) && preg_match('/^[0-9a-f-]{36}$/i', $uid) === 1));
        if ($clean === []) {
            return [];
        }
        $rows = (new Query())
            ->select(['elementId', 'siteId', 'layoutElementUid', 'rawValue'])
            ->from([self::TABLE])
            ->where(['layoutElementUid' => $clean])
            ->andWhere(['not', ['rawValue' => null]])
            ->all();

        return array_map(static fn (array $row): array => [
            'elementId' => (int) $row['elementId'],
            'siteId' => (int) $row['siteId'],
            'layoutElementUid' => (string) $row['layoutElementUid'],
            'raw' => (string) $row['rawValue'],
        ], $rows);
    }

    // Pre:  Craft is bootstrapped; {{%fieldslibrary_preset_refs}} exists; $placements maps layoutElementUid => layoutId
    // Post: returns [{elementId, siteId, layoutElementUid, raw}] for every non-trashed, non-revision element row
    //       matching Usage::craftLayoutValues()
    public static function layoutValuesForPlacements(array $placements): array
    {
        $clean = array_values(array_filter(array_keys($placements), static fn (mixed $uid): bool => is_string($uid) && preg_match('/^[0-9a-f-]{36}$/i', $uid) === 1));
        if ($clean === []) {
            return [];
        }
        $rows = (new Query())
            ->select(['r.elementId', 'r.siteId', 'r.layoutElementUid', 'r.rawValue'])
            ->from(['r' => self::TABLE])
            ->innerJoin(['e' => Table::ELEMENTS], '[[e.id]] = [[r.elementId]]')
            ->where(['r.layoutElementUid' => $clean, 'e.dateDeleted' => null, 'e.revisionId' => null])
            ->all();

        return array_map(static fn (array $row): array => [
            'elementId' => (int) $row['elementId'],
            'siteId' => (int) $row['siteId'],
            'layoutElementUid' => (string) $row['layoutElementUid'],
            'raw' => $row['rawValue'] === null ? null : (string) $row['rawValue'],
        ], $rows);
    }

    // Pre:  $rows are rowsForElement() items
    // Post: batch-inserts $rows into {{%fieldslibrary_preset_refs}}
    /**
     * @param list<array{elementId: int, siteId: int, layoutElementUid: string, component: string, presetUid: ?string, rawValue: ?string}> $rows
     */
    private static function insertRows(array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $values = array_map(static fn (array $r): array => [
            $r['elementId'],
            $r['siteId'],
            $r['layoutElementUid'],
            $r['component'],
            $r['presetUid'],
            $r['rawValue'],
        ], $rows);
        Craft::$app->getDb()->createCommand()->batchInsert(
            self::TABLE,
            ['elementId', 'siteId', 'layoutElementUid', 'component', 'presetUid', 'rawValue'],
            $values,
        )->execute();
    }
}
