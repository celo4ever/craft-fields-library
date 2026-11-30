<?php

namespace celo4ever\fieldslibrary\figma\model;

use celo4ever\fieldslibrary\figma\Pipeline;

/**
 * A form's place in an imported component, marked after the import (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md
 * §2): the correction model.form of the package's overrides.json, which Model reads (Modeler::formSlot()) and every
 * re-import keeps, since figma/build never removes overrides.json. Pure.
 *
 * @internal
 */
final class FormSlot
{
    public const PLACES = ['start', 'end'];

    // Pre:  $nodes are a figma-structure@1 document's nodes
    // Post: returns the ids of its containers outside every list, in document order: where a form may go, since a
    //       container in a list's items would hold one form per item
    public static function places(array $nodes): array
    {
        $byId = array_column($nodes, null, 'id');
        $inList = static function (?string $id) use ($byId): bool {
            for (; $id !== null; $id = $byId[$id]['parent'] ?? null) {
                if (is_array($byId[$id]['list'] ?? null)) {
                    return true;
                }
            }

            return false;
        };

        return array_column(array_filter($nodes, static fn (array $node): bool => $node['role'] === 'container' && !$inList($node['id'])), 'id');
    }

    // Pre:  $overrides is an overrides.json document, or [] when the package has none; $place is one of PLACES
    // Post: returns it with model.form {node: $node, place: $place}, or without model.form when $node is null (an
    //       emptied model section dropped), every other correction kept and the schema set
    public static function override(array $overrides, ?string $node, string $place = 'end'): array
    {
        $model = is_array($overrides['model'] ?? null) ? $overrides['model'] : [];
        unset($model['form']);
        if ($node !== null) {
            $model['form'] = ['node' => $node, 'place' => $place];
        }
        $out = ['schema' => Pipeline::OVERRIDES_SCHEMA] + $overrides;
        if ($model === []) {
            unset($out['model']);
        } else {
            $out['model'] = $model;
        }

        return $out;
    }
}
