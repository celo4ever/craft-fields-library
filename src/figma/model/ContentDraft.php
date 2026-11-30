<?php

namespace celo4ever\fieldslibrary\figma\model;

/**
 * Model's content contract while it is being built (docs/figma/CONTRACTS.md §5): the props by key, the entry type's
 * field instances, each list's Matrix and item entry type, each list prop with its sub-props and their keys in node
 * order, the handles the component's layout already takes and the Craft handles the package derives. Modeler fills it in one pass over the nodes, then
 * merges a tabs component's lists in it.
 *
 * @internal
 */
final class ContentDraft
{
    // Prop key => prop; a top-level list's key holds null until its items are complete.
    public array $props = [];

    // The entry type's field instances, in order: {handle, label, kit, field}.
    public array $fields = [];

    // List id => {prop, field {handle, name}, entryType {handle, name}, fields}.
    public array $lists = [];

    // List id => its list prop, its 'items' the sub-props by key.
    public array $listProps = [];

    // List id => its sub-props' keys (a node id, or an inner list's id), in node order.
    public array $itemKeys = [];

    // The handles the component's layout takes.
    public array $taken = [];

    // The Craft handles the package derives: its PresetField, its entry type or global set, and each list's Matrix
    // field and item entry type, which Naming::unique() keeps apart from one another.
    public array $derived = [];
}
