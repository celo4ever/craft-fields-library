<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\helpers\StableUid;

/**
 * What an Apply would drop (docs/specs/STRUCTURE-MODE.md §4.5 step 2): each content element of the applied document whose
 * field the new one would remove or change, and each list it would remove. Each comes with the uid PackageModel derives
 * for it (layout:<id>, list:<prop>:layout:<id>, list:<prop>), which the content guard looks up. Pure.
 *
 * @internal
 */
final class StructureDiff
{
    // Pre:  $old is the applied document and $new the draft, both StructureDocument::read()'s, of the same handle
    // Post: returns {fields: [{id, reason: gone|moved|kind, uid}] in $old's order, an image's animation after it;
    //       lists: [{id, uid, entryType}] of $old's lists $new lacks, its Matrix field's and item entry type's uids;
    //       retired: $old's retired lists, then each list gone, without any $new holds live again (what the client sent
    //       as $new's retired lists is ignored)}
    public static function between(array $old, array $new): array
    {
        $handle = $old['handle'];
        $before = self::contents($old);
        $after = self::contents($new);
        $fields = [];
        foreach ($before as $id => $field) {
            $now = $after[$id] ?? null;
            $reason = match (true) {
                $now === null => 'gone',
                $now['list'] !== $field['list'] => 'moved',
                $now['kit'] !== $field['kit'] => 'kind',
                default => null,
            };
            if ($reason === null) {
                continue;
            }
            $fields[] = ['id' => $id, 'reason' => $reason, 'uid' => StableUid::forFigmaImport($handle, self::layoutKey($field['list'], $id))];
            if ($field['kit'] === 'image') {
                $fields[] = ['id' => "{$id}Animation", 'reason' => $reason, 'uid' => StableUid::forFigmaImport($handle, self::layoutKey($field['list'], "{$id}Animation"))];
            }
        }
        $lists = array_keys(self::lists($new));
        $gone = array_values(array_filter(array_keys(self::lists($old)), static fn (string $id): bool => !in_array($id, $lists, true)));
        // The server's own answer, never the client's: the old document's retired lists and those gone now, without any
        // that is live again.
        $live = array_map(static fn (array $entry): string => strtolower($entry['element']['id']), StructureDocument::walk($new));
        $retired = [];
        foreach ([...array_column($old['retired'], 'prop'), ...$gone] as $prop) {
            if (!in_array(strtolower($prop), $live, true) && !in_array($prop, array_column($retired, 'prop'), true)) {
                $retired[] = ['prop' => $prop];
            }
        }

        return [
            'fields' => $fields,
            'lists' => array_map(static fn (string $id): array => ['id' => $id, 'uid' => StableUid::forFigmaImport($handle, "list:{$id}"), 'entryType' => StableUid::forFigmaImport($handle, "list:{$id}:entryType")], $gone),
            'retired' => $retired,
        ];
    }

    // Pre:  $document is read()'s
    // Post: returns id => {kit, list} for each content element: the kit field its content takes, and the list whose
    //       item holds it or null
    private static function contents(array $document): array
    {
        $out = [];
        foreach (StructureDocument::walk($document) as $at) {
            $kit = ContentModelWriter::KITS[$at['element']['kind']] ?? null;
            if ($kit !== null) {
                $out[$at['element']['id']] = ['kit' => $kit, 'list' => $at['list']];
            }
        }

        return $out;
    }

    // Pre:  $document is read()'s
    // Post: returns id => element for each list
    private static function lists(array $document): array
    {
        $out = [];
        foreach (StructureDocument::walk($document) as $at) {
            if ($at['element']['kind'] === 'list') {
                $out[$at['element']['id']] = $at['element'];
            }
        }

        return $out;
    }

    // Pre:  $list is the list holding the field or null; $handle the field's handle
    // Post: returns the PackageModel::complete() key of its layout element's uid
    private static function layoutKey(?string $list, string $handle): string
    {
        return $list === null ? "layout:{$handle}" : "list:{$list}:layout:{$handle}";
    }
}
