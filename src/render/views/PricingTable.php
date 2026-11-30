<?php

namespace celo4ever\fieldslibrary\render\views;

// The comparison table of a Pricing block (the pricing component's 'table' variant, docs/specs/PRICING.md): the plans'
// features made into rows with a cell per plan, so the same plans an editor writes draw as cards or as a table.
// A row is a feature label, in the group the plans first give it (a plan that gives it another group, or none,
// still fills its cell there), and groups and rows keep the order in which the plans first name them. A plan that
// does not list a row's feature, or lists it as excluded, has it not included.
// Pure: the plans are arrays or ArrayAccess items (ItemView), as a template reads them.
/** @internal */
final class PricingTable
{
    // Pre:  $plans is iterable of plan items, each with 'features': iterable of items with 'label', 'value',
    //       'excluded' and 'group'
    // Post: returns ['plans' => the plans as a list, 'groups' => list of ['label' => ?string, 'rows' => list of
    //       ['label' => string, 'cells' => list of ['value' => ?string, 'included' => bool], one per plan]]]; a
    //       feature with an empty label is left out, an empty value or group is null, a plan that names a label
    //       twice keeps the first, and a label is one row, in the group the plans first give it
    public static function of(iterable $plans): array
    {
        $list = [];
        $features = [];
        $groups = [];
        $seen = [];
        foreach ($plans as $plan) {
            $index = count($list);
            $list[] = $plan;
            foreach (self::iterable(self::get($plan, 'features')) as $feature) {
                $label = self::text(self::get($feature, 'label'));
                if ($label === null || isset($features[$index][$label])) {
                    continue;
                }
                $features[$index][$label] = ['value' => self::text(self::get($feature, 'value')), 'included' => self::get($feature, 'excluded') !== true];
                if (isset($seen[$label])) {
                    continue;
                }
                $seen[$label] = true;
                $group = self::text(self::get($feature, 'group'));
                $groups[$group ?? ''] ??= ['label' => $group, 'rows' => []];
                $groups[$group ?? '']['rows'][] = $label;
            }
        }

        return [
            'plans' => $list,
            'groups' => array_values(array_map(static fn (array $group): array => [
                'label' => $group['label'],
                'rows' => array_map(static fn (string $label): array => [
                    'label' => $label,
                    'cells' => array_map(static fn (int $index): array => $features[$index][$label] ?? ['value' => null, 'included' => false], array_keys($list)),
                ], $group['rows']),
            ], $groups)),
        ];
    }

    // Pre:  none
    // Post: returns $item[$key] for an array or ArrayAccess item, else null
    private static function get(mixed $item, string $key): mixed
    {
        return is_array($item) || $item instanceof \ArrayAccess ? ($item[$key] ?? null) : null;
    }

    // Pre:  none
    // Post: returns $value when it is iterable, else []
    private static function iterable(mixed $value): iterable
    {
        return is_iterable($value) ? $value : [];
    }

    // Pre:  none
    // Post: returns $value as trimmed text, or null when it is no string-like value or is empty
    private static function text(mixed $value): ?string
    {
        $text = is_scalar($value) || $value instanceof \Stringable ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }
}
