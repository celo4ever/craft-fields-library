<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\db\Query;
use craft\db\Table;
use craft\helpers\Db;
use craft\helpers\Json;

/**
 * Moves stored content from one preset to another: the writer twin of Usage's read path. Every value of a
 * PresetField of the component, in elements_sites.content under its layout element uid, that names a moved preset
 * names its new one. Every element's rows are moved, drafts and revisions included, so a revision restored later
 * keeps its look. The rows are written directly, as a schema migration does: no element is saved, so no revision is
 * made and no element event fires.
 *
 * @internal
 */
final class ContentMove
{
    // Pre:  $content is one decoded elements_sites.content map; $keys are layout element uids; $map maps a lowercase
    //       preset uid to the uid that replaces it
    // Post: returns $content with each value under $keys that names a key of $map (Usage::matches(): any case,
    //       surrounding spaces ignored) replaced by its new uid, or null when no value changes
    public static function rewrite(array $content, array $keys, array $map): ?array
    {
        $changed = false;
        foreach ($keys as $key) {
            $raw = $content[$key] ?? null;
            $to = is_string($raw) ? ($map[strtolower(trim($raw))] ?? null) : null;
            if ($to !== null && $to !== $raw) {
                $content[$key] = $to;
                $changed = true;
            }
        }

        return $changed ? $content : null;
    }

    // Pre:  Craft is bootstrapped and the plugin is installed; $map maps a lowercase preset uid of $component to the
    //       uid that replaces it
    // Post: every stored value of a PresetField of $component that names a key of $map names its new uid (rewrite()),
    //       written to elements_sites, and the element caches are invalidated; returns the number of values moved
    public static function run(string $component, array $map): int
    {
        $placements = Usage::craftPlacements($component);
        if ($placements === [] || $map === []) {
            return 0;
        }
        $rows = [];
        foreach (Usage::craftValues(array_keys($placements)) as $row) {
            if (is_string($row['raw']) && isset($map[strtolower(trim($row['raw']))])) {
                $rows[$row['elementId'] . ':' . $row['siteId']][] = $row['layoutElementUid'];
            }
        }
        if ($rows === []) {
            return 0;
        }
        $moved = self::moveInTransaction(
            $rows,
            $map,
            static fn (int $elementId, int $siteId): ?array => (new Query())->select(['id', 'content'])->from([Table::ELEMENTS_SITES])->where(['elementId' => $elementId, 'siteId' => $siteId])->one() ?: null,
            static function (int $id, array $next): void {
                // As Craft's own content migrations write it: the array, which the DB layer encodes for the JSON column.
                Db::update(Table::ELEMENTS_SITES, ['content' => $next], ['id' => $id], updateTimestamp: false);
            },
        );
        if ($moved > 0) {
            Craft::$app->getElements()->invalidateAllCaches();
        }

        return $moved;
    }

    // Pre:  $rows maps '<elementId>:<siteId>' => layout element uids; $map maps lowercase preset uid => replacement uid;
    //       $readRow($elementId, $siteId) returns ['id', 'content'] or null; $updateRow($rowId, $nextContent) writes it
    // Post: applies rewrite() across $rows inside one DB transaction (commit on success, rollBack on Throwable) and
    //       returns the number of moved values
    public static function moveInTransaction(array $rows, array $map, \Closure $readRow, \Closure $updateRow): int
    {
        $moved = 0;
        $transaction = Craft::$app->getDb()->beginTransaction();
        try {
            foreach ($rows as $element => $keys) {
                [$elementId, $siteId] = array_map('intval', explode(':', (string) $element));
                $row = $readRow($elementId, $siteId);
                $content = is_string($row['content'] ?? null) ? Json::decode($row['content']) : null;
                $next = is_array($content) ? self::rewrite($content, $keys, $map) : null;
                if ($next === null) {
                    continue;
                }
                $updateRow((int) $row['id'], $next);
                $moved += count(array_filter($keys, static fn (string $key): bool => ($content[$key] ?? null) !== $next[$key]));
            }
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }

        return $moved;
    }
}
