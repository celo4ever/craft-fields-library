<?php

namespace celo4ever\fieldslibrary\figma\model;

use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Links;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\packages\PackageModel;

/**
 * Model (docs/figma/CONTRACTS.md §5): a figma-structure@1 → a figma-content@1 document, the component's
 * content contract. Each content node (a text, a button, an image) becomes one prop, filled in the CP
 * through one field-layout instance of a field of the kit, under its own handle and label (docs/figma/
 * PLAN.md D5). The kit is fields every Fields Library site has (the bundled content model), so an import
 * creates no field but its PresetField and one Matrix per list.
 *
 * A list (Interpret's 'list' on its template node, I4a) is one 'blocks' prop: a Matrix field of the
 * import, fl_<component>_<list>, whose one entry type, fl_<component>_<item>_item, holds a kit instance per
 * content node of the template. Its preview items are the Figma items' texts.
 *
 * The file names its fields (D11, J5): a text connected to a component property (C3) is that property's
 * field, labelled and handled after the property, and every layer connected to it shares the one field; a
 * layer whose visibility is connected to a boolean property gets a switch field that shows it. An image, a
 * button and a text connected to nothing take their layer's name (a text connected to nothing is the
 * validator's contract.field, C3, which blocks the build). Pure.
 *
 * @internal
 */
final class Modeler
{
    public const SCHEMA = 'figma-content@1';

    // A short text (KIT text, a 100-character label): a heading up to SHORT_HEADING characters, or one line of
    // up to SHORT_LABEL characters in every version and item (a label, a price). Any other plain text is a long
    // one (KIT longText, no limit), since an editor writes a paragraph or a description longer than its sample.
    private const SHORT_HEADING = 100;

    private const SHORT_LABEL = 40;

    // Craft-reserved handles a layer name often gives, renamed to a readable free handle.
    public const RENAMES = ['title' => 'headline', 'link' => 'linkField', 'url' => 'urlField', 'type' => 'kind', 'status' => 'state', 'slug' => 'slugText'];

    // Pre:  $structure is a figma-structure@1 document; $overrides is overrides.json's 'model' section
    //       ({props: {<nodeId>: {handle?, label?, kind?}}, form?: {node, place?}}) or []
    // Post: returns {schema, handle, name, props, contentModel, issues} (docs/figma/CONTRACTS.md §5): a
    //       content node outside a list is a prop {kind, label, handle, node, placeholder} under its node id; a
    //       list is a prop {kind: 'list', label, handle, node, placeholder [item objects], items {<nodeId>: prop}}
    //       under its list id, holding the content nodes of its template; a switch is under its handle, or the
    //       first numbered form of it that no node id, list id or other switch takes; contentModel {entryType
    //       (a module) or globalSet (a global, C11), presetField, engine (modules or globals), fields [{handle,
    //       label, kit, field}], lists [{prop, field {handle, name}, entryType {handle, name}, fields}]}; with a
    //       valid model.form, a form prop {kind: 'form', …} under the form node's id, its field, and form {in, place, id}
    public function model(array $structure, array $overrides = []): array
    {
        $issues = new Issues();
        $propOverrides = is_array($overrides['props'] ?? null) ? $overrides['props'] : [];
        $byId = array_column($structure['nodes'], null, 'id');
        $snake = Naming::snake($structure['handle']);
        $draft = new ContentDraft();
        $presetField = "fl_{$snake}_dropdown";
        $owner = ($structure['global'] ?? false) ? "fl_{$snake}" : "fl_{$snake}_module";
        $draft->derived = [$presetField, $owner];
        // Declared properties already modelled, by scope ('' for the component, else the list id): key => prop key.
        $shared = [];
        $properties = is_array($structure['properties'] ?? null) ? $structure['properties'] : [];
        // A prop's key is what the template reads (p.<key>, item.<key>): a content node's is its node id and a
        // list's its list id, so a switch, keyed after its handle, takes a key none of them and no other switch
        // takes (an image «Image» shown by the boolean «Image»), in any scope, since the tabs merge two lists' keys.
        $keys = array_column($structure['nodes'], 'id');
        foreach ($structure['nodes'] as $node) {
            if (is_array($node['list'] ?? null)) {
                $keys[] = $node['list']['id'];
            }
        }
        // A menu panel's mirror shows the content of the node it mirrors (C16), so it and its subtree give no field.
        // A language switcher's link items read Craft sites dynamically (fl.languageLinks()), so they give no field either.
        $mirrored = [];
        foreach ($structure['nodes'] as $node) {
            if (isset($node['mirror']) || ($node['languageLink'] ?? false) === true || isset($mirrored[$node['parent'] ?? ''])) {
                $mirrored[$node['id']] = true;
            }
        }
        foreach ($structure['nodes'] as $node) {
            if (isset($mirrored[$node['id']])) {
                continue;
            }
            self::unmodelled($node, $properties, $issues);
            if (is_array($node['list'] ?? null)) {
                $list = $node['list'];
                $outer = self::listOf($byId, $node['parent']);
                // Two lists may share a label (two frames named “Cards”), and a list may be named as another handle the
                // package derives (a frame «Dropdown», the PresetField's): each Matrix and item type gets its own handle.
                $handle = Naming::unique("fl_{$snake}_" . Naming::snake(Naming::kebab($list['label'], ($byId[$node['parent']] ?? $node)['figmaId'])), $draft->derived);
                $draft->derived[] = $handle;
                $itemType = Naming::unique("fl_{$snake}_" . Naming::snake(Naming::kebab($node['label'], $node['figmaId'])) . '_item', $draft->derived);
                $draft->derived[] = $itemType;
                $field = ['handle' => $handle, 'label' => $list['label'], 'kit' => 'list', 'field' => $handle];
                $draft->listProps[$list['id']] = ['kind' => 'list', 'label' => $list['label'], 'handle' => $handle, 'node' => $node['id'], 'placeholder' => [], 'items' => []];
                $draft->itemKeys[$list['id']] = [];
                $draft->lists[$list['id']] = [
                    'prop' => $list['id'],
                    'field' => ['handle' => $handle, 'name' => "{$structure['name']} · {$list['label']}"],
                    'entryType' => ['handle' => $itemType, 'name' => "{$structure['name']} · {$node['label']}"],
                    'fields' => [],
                ];
                if ($outer === null) {
                    $draft->taken[] = $handle;
                    $draft->props[$list['id']] = null;
                    $draft->fields[] = $field;
                } else {
                    $draft->itemKeys[$outer][] = $list['id'];
                    $draft->lists[$outer]['fields'][] = $field;
                }
            }
            $listId = self::listOf($byId, $node['id']);
            $visible = $node['references']['visible'] ?? null;
            if (is_string($visible)) {
                $label = $properties[$visible]['label'] ?? Naming::propertyLabel($visible);
                $used = $listId === null ? $draft->taken : array_column($draft->lists[$listId]['fields'], 'handle');
                $handle = Naming::unique(self::handleOf($label, $visible), $used, true);
                $key = Naming::unique($handle, $keys);
                $keys[] = $key;
                $switch = ['kind' => 'switch', 'label' => $label, 'handle' => $handle, 'node' => $node['id'], 'placeholder' => ($properties[$visible]['default'] ?? true) !== false, 'property' => $visible];
                $field = ['handle' => $handle, 'label' => $label, 'kit' => 'switch', 'field' => PackageModel::KIT['switch']];
                if ($listId === null) {
                    $draft->taken[] = $handle;
                    $draft->props[$key] = $switch;
                    $draft->fields[] = $field;
                } else {
                    $draft->listProps[$listId]['items'][$key] = $switch;
                    $draft->itemKeys[$listId][] = $key;
                    $draft->lists[$listId]['fields'][] = $field;
                }
            }
            if (is_string($node['href'] ?? null)) {
                // A box whose click opens a link (C20): a link field beside its content, its preview the URL Figma
                // opens.
                $label = "{$node['label']} link";
                $used = $listId === null ? $draft->taken : array_column($draft->lists[$listId]['fields'], 'handle');
                $handle = Naming::unique(self::handleOf($label), $used, true);
                $key = Naming::unique($handle, $keys);
                $keys[] = $key;
                $box = ['kind' => 'link', 'label' => $label, 'handle' => $handle, 'node' => $node['id'], 'box' => true, 'placeholder' => ['label' => (string) $node['label'], 'url' => $node['href']]];
                $field = ['handle' => $handle, 'label' => $label, 'kit' => 'link', 'field' => PackageModel::KIT['link']];
                if ($listId === null) {
                    $draft->taken[] = $handle;
                    $draft->props[$key] = $box;
                    $draft->fields[] = $field;
                } else {
                    $draft->listProps[$listId]['items'][$key] = $box;
                    $draft->itemKeys[$listId][] = $key;
                    $draft->lists[$listId]['fields'][] = $field;
                }
            }
            $kind = match ($node['role']) {
                'text' => 'text',
                'button' => 'link',
                'image' => 'image',
                // A container with an image fill holds its background media, an image or video (J6); a list
                // item's is each item's own (J6 Steps: every panel image has its background art).
                'container' => self::backgroundOf($node) !== null ? 'image' : null,
                default => null,
            };
            if ($kind === null) {
                continue;
            }
            $override = is_array($propOverrides[$node['id']] ?? null) ? $propOverrides[$node['id']] : [];
            // A list's text is rich when its template's or any item's is (an item's marks are its content).
            $items = $listId === null ? [] : $byId[$draft->listProps[$listId]['node']]['list']['items'];
            $rich = ($node['rich'] ?? false) || array_filter($items, static fn (array $item): bool => isset($item['texts'][$node['id']])) !== [];
            // A rich text in a div is block content (Interpreter::tagged()); in a p or a heading it is phrasing content,
            // an inline text, whose editor holds no block (TEXT-MARKS.md).
            $kind = $kind === 'text' && $rich ? ($node['tag'] === 'div' ? 'richText' : 'inlineText') : ($kind === 'text' && isset($node['link']) ? 'link' : $kind);
            if ($kind === 'text' && !self::short($node, $listId === null ? [] : $byId[$draft->listProps[$listId]['node']]['list']['items'])) {
                $kind = 'longText';
            }
            $kind = is_string($override['kind'] ?? null) && isset(PackageModel::KIT[$override['kind']]) ? $override['kind'] : $kind;
            $property = $node['role'] === 'text' ? ($node['references']['characters'] ?? null) : null;
            $scope = $listId ?? '';
            if (is_string($property) && isset($shared[$scope][$property])) {
                // Another layer connected to the same property shows the same field.
                $key = $shared[$scope][$property];
                if ($listId === null) {
                    $draft->props[$key]['nodes'][] = $node['id'];
                } else {
                    $draft->listProps[$listId]['items'][$key]['nodes'][] = $node['id'];
                }
                continue;
            }
            $used = $listId === null ? $draft->taken : array_column($draft->lists[$listId]['fields'], 'handle');
            $named = is_string($property) ? ($properties[$property]['label'] ?? Naming::propertyLabel($property)) : null;
            // A container's image is its background, and its field says so (“Panel background”); a video slot's is
            // its video, named after the layer (C17).
            $background = $node['role'] === 'container' && !isset($node['video']) && preg_match('/\bbackground\b/i', (string) $node['label']) !== 1 ? (string) $node['label'] . ' background' : null;
            $handle = Naming::unique(is_string($override['handle'] ?? null) ? $override['handle'] : ($named !== null ? self::handleOf($named, $property) : ($background !== null ? self::handleOf($background) : (self::RENAMES[$node['id']] ?? $node['id']))), $used, true);
            $label = is_string($override['label'] ?? null) ? $override['label'] : ($named ?? $background ?? $node['label']);
            $prop = ['kind' => $kind, 'label' => $label, 'handle' => $handle, 'node' => $node['id'], 'placeholder' => self::placeholder($kind, $node['content'] ?? null, $label, $node)]
                + (is_string($property) ? ['property' => $property, 'nodes' => [$node['id']]] : [])
                + ($node['role'] === 'container' ? ['background' => self::backgroundOf($node)] : []);
            if (is_string($property)) {
                $shared[$scope][$property] = $node['id'];
            }
            $field = ['handle' => $handle, 'label' => $label, 'kit' => $kind, 'field' => PackageModel::KIT[$kind]];
            if ($listId === null) {
                $draft->taken[] = $handle;
                $draft->props[$node['id']] = $prop;
                $draft->fields[] = $field;
            } else {
                $draft->listProps[$listId]['items'][$node['id']] = $prop;
                $draft->itemKeys[$listId][] = $node['id'];
                $draft->lists[$listId]['fields'][] = $field;
            }
            if ($kind === 'image') {
                $issues->add('model.image.sample', Issues::INFO, $node['id'], "“{$label}” previews with its Figma image, which the package ships as its sample when the snapshot kept its fill.");
            }
        }
        self::videoParts($byId, $draft);
        $merged = self::mergeTabs($structure, $byId, $draft, $snake);
        foreach (array_keys(array_filter($draft->props, static fn (?array $prop): bool => $prop === null)) as $listId) {
            $draft->props[$listId] = self::listProp((string) $listId, $draft->listProps, $draft->itemKeys, $merged[$listId] ?? $byId[$draft->listProps[$listId]['node']]['list']['items'], $byId);
            if (isset($draft->listProps[$listId]['tabs'])) {
                $draft->props[$listId]['tabs'] = $draft->listProps[$listId]['tabs'];
            }
        }
        foreach ($draft->lists as $listId => $list) {
            if ($list['fields'] === []) {
                $issues->add('model.list.empty', Issues::WARNING, $draft->listProps[$listId]['node'], "The items of “{$draft->listProps[$listId]['label']}” have no text, button or image: its entries only set how many items show.");
            }
        }
        if ($draft->props === []) {
            $issues->add('model.props.none', Issues::WARNING, null, 'The component has no text, button or image: its entries will have no content fields.');
        }
        $form = self::formSlot(is_array($overrides['form'] ?? null) ? $overrides['form'] : null, $byId, $keys, $draft, $issues);
        self::longHandles($draft, $presetField, $owner, $issues);

        // A module with a declared heading lets each of its blocks choose that heading's tag (P12): the field
        // comes first, after the PresetField. A global has no block.
        if (!($structure['global'] ?? false) && Interpreter::mainHeading($structure) !== null) {
            $draft->fields = [['handle' => ComponentDefinition::HEADING_FIELD, 'label' => 'Title tag', 'kit' => 'headingTag', 'field' => PackageModel::KIT['headingTag']], ...$draft->fields];
        }

        return [
            'schema' => self::SCHEMA,
            'handle' => $structure['handle'],
            'name' => $structure['name'],
            'props' => $draft->props,
            // A global (the structure's 'global', C11) is a global set holding its PresetField and fields; any other
            // component a block of the modules engine.
            'contentModel' => (($structure['global'] ?? false)
                ? ['globalSet' => ['handle' => $owner, 'name' => $structure['name']], 'engine' => 'globals']
                : ['entryType' => ['handle' => $owner, 'name' => $structure['name']], 'engine' => 'modules']) + [
                'presetField' => ['handle' => $presetField, 'name' => "{$structure['name']} Style"],
                'fields' => $draft->fields,
                // A list inside another one comes first: its Matrix exists before the outer item's layout uses it.
                'lists' => array_values(array_reverse($draft->lists)),
            ],
            'issues' => $issues->all(),
        ] + ($form === null ? [] : ['form' => $form]);
    }

    // Pre:  $draft is the model's working state once its lists are merged; $presetField and $owner the PresetField's
    //       and the entry type's or global set's handles
    // Post: records the error model.handle.long, data {handle}, for each Craft handle the package derives (those two,
    //       each list's Matrix field and item entry type, on the list's template node) that is longer than
    //       Naming::HANDLE_MAX: Craft could not store it, so the build stops before its migration would fail
    private static function longHandles(ContentDraft $draft, string $presetField, string $owner, Issues $issues): void
    {
        $handles = [[$presetField, null], [$owner, null]];
        foreach ($draft->lists as $listId => $list) {
            $node = $draft->listProps[$listId]['node'] ?? null;
            $handles[] = [$list['field']['handle'], $node];
            $handles[] = [$list['entryType']['handle'], $node];
        }
        foreach ($handles as [$handle, $node]) {
            if (strlen($handle) > Naming::HANDLE_MAX) {
                $issues->add('model.handle.long', Issues::ERROR, $node, "The Craft handle “{$handle}” is " . strlen($handle) . ' characters, more than the ' . Naming::HANDLE_MAX . ' Craft stores: give the list, its item component or the component a shorter name in Figma, or import it under a shorter --handle.', ['handle' => $handle]);
            }
        }
    }

    // Pre:  $slot is overrides.json's model.form ({node, place?}) or null; $keys are the node ids and prop keys taken
    // Post: a form's place, marked after the import (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2): when $slot
    //       names a container outside every list, returns {in: that container, place: 'start'|'end' (default end),
    //       id: the form node Build adds there} and gives $draft the form prop under that id and its field, among the
    //       fields where the form shows in document order; else null and the issue model.form.node, and the
    //       component gets no form
    private static function formSlot(?array $slot, array $byId, array $keys, ContentDraft $draft, Issues $issues): ?array
    {
        if ($slot === null) {
            return null;
        }
        $in = is_string($slot['node'] ?? null) ? $slot['node'] : '';
        if (!in_array($in, FormSlot::places($byId), true)) {
            $issues->add('model.form.node', Issues::WARNING, isset($byId[$in]) ? $in : null, "The form's place, “{$in}”, is not a container of the component outside its lists, so the component gets no form.");

            return null;
        }
        $place = ($slot['place'] ?? 'end') === 'start' ? 'start' : 'end';
        $id = Naming::unique('form', $keys);
        $handle = Naming::unique('form', $draft->taken, true);
        $draft->taken[] = $handle;
        $draft->props[$id] = ['kind' => 'form', 'label' => 'Form', 'handle' => $handle, 'node' => $id, 'placeholder' => ''];

        // The editor reads the fields in the order the component shows them: the form's field goes before the first
        // field whose node comes after the form, which follows the container itself (start) or its last descendant
        // (end) in document order.
        $order = array_flip(array_keys($byId));
        $after = $order[$in];
        if ($place === 'end') {
            foreach ($byId as $nodeId => $node) {
                for ($up = $node['parent'] ?? null; $up !== null; $up = $byId[$up]['parent'] ?? null) {
                    if ($up === $in) {
                        $after = max($after, $order[$nodeId]);
                        break;
                    }
                }
            }
        }
        $nodeOf = array_column($draft->props, 'node', 'handle');
        $at = count($draft->fields);
        foreach ($draft->fields as $i => $field) {
            if (($order[$nodeOf[$field['handle']] ?? ''] ?? -1) > $after) {
                $at = $i;
                break;
            }
        }
        array_splice($draft->fields, $at, 0, [['handle' => $handle, 'label' => 'Form', 'kit' => 'form', 'field' => PackageModel::KIT['form']]]);

        return ['in' => $in, 'place' => $place, 'id' => $id];
    }

    // Pre:  $byId are the structure's nodes by id; $draft holds the props and fields modelled so far
    // Post: every video slot outside a list (Interpret's 'video', C17) whose media prop $draft holds gains, beside
    //       it, its poster ('poster', an image), its captions ('captions', a WebVTT file), its «Plays as»
    //       ('videoMode') and its YouTube or Vimeo link ('videoLink'), each a prop on the slot's node keyed by its
    //       handle, and their fields right after the media's field; the media prop names them in 'video' {mode,
    //       poster, captions, modeKey, link}
    private static function videoParts(array $byId, ContentDraft $draft): void
    {
        foreach ($byId as $id => $node) {
            if (!isset($node['video']) || !is_array($draft->props[$id] ?? null)) {
                continue;
            }
            $media = $draft->props[$id];
            $video = ['mode' => $node['video']['mode']];
            $fields = [];
            // Each part: its label's suffix, its handle's suffix and its key in the media prop's 'video'.
            foreach ([
                'poster' => ['poster', 'Poster', 'poster'],
                'captions' => ['captions', 'Captions', 'captions'],
                'videoMode' => ['plays as', 'Mode', 'modeKey'],
                'videoLink' => ['link', 'Link', 'link'],
            ] as $kind => [$suffix, $key, $part]) {
                $handle = Naming::unique($media['handle'] . $key, $draft->taken, true);
                $draft->taken[] = $handle;
                $label = "{$media['label']} {$suffix}";
                $draft->props[$handle] = ['kind' => $kind, 'label' => $label, 'handle' => $handle, 'node' => $id, 'placeholder' => null];
                $fields[] = ['handle' => $handle, 'label' => $label, 'kit' => $kind, 'field' => PackageModel::KIT[$kind]];
                $video[$part] = $handle;
            }
            $draft->props[$id]['video'] = $video;
            $at = array_search($media['handle'], array_column($draft->fields, 'handle'), true);
            array_splice($draft->fields, $at === false ? count($draft->fields) : $at + 1, 0, $fields);
        }
    }

    // Pre:  $node is a structure node
    // Post: returns the scale mode (lower case) of the first image fill of a container's widest version that
    //       has one, the background media's fit, or null when it has none
    public static function backgroundOf(array $node): ?string
    {
        if ($node['role'] !== 'container') {
            return null;
        }
        foreach (array_reverse(Versions::BREAKPOINT_ORDER) as $bp) {
            foreach ($node['paint'][$bp]['fills'] ?? [] as $fill) {
                if ($fill['type'] === 'image') {
                    return strtolower((string) ($fill['scaleMode'] ?? 'fill'));
                }
            }
        }

        return null;
    }

    // Pre:  $draft is the model's working state after its node loop (top-level lists are props set to null);
    //       $structure may have 'tabs' (J6)
    // Post: when the triggers and the panels of a tabs component are both top-level lists with one item per
    //       tab (J6-TABS T5), the panel list is merged into the trigger list, which becomes the list «Tabs»
    //       (fl_<snake>_tabs, item entry type fl_<snake>_tab_item, each unique among the handles the package
    //       derives): an entry is a tab, holding the trigger's fields and the panel's (a panel field whose label
    //       a trigger field has is named after the panel, «Phase panel title»), and the list prop has 'tabs'
    //       {trigger, panel, list} (the two template nodes and the panel's list id, which names the same prop);
    //       returns the merged list's Figma items (each tab's trigger and panel content together) by list id,
    //       [] when nothing merges; $draft holds the merge
    private static function mergeTabs(array $structure, array $byId, ContentDraft $draft, string $snake): array
    {
        $tabs = count($structure['tabs']['options'] ?? []);
        $find = static function (string $role) use ($byId, $draft, $tabs): ?string {
            foreach ($draft->listProps as $listId => $listProp) {
                $node = $byId[$listProp['node']];
                if (isset($node['tab'][$role]) && array_key_exists($listId, $draft->props) && count($node['list']['items']) === $tabs) {
                    return (string) $listId;
                }
            }

            return null;
        };
        $trigger = $tabs >= 2 ? $find('trigger') : null;
        $panel = $tabs >= 2 ? $find('panel') : null;
        if ($trigger === null || $panel === null) {
            return [];
        }
        $panelLabel = (string) $byId[$draft->listProps[$panel]['node']]['label'];
        $handles = array_column($draft->lists[$trigger]['fields'], 'handle');
        $labels = array_map('strtolower', array_column($draft->lists[$trigger]['fields'], 'label'));
        foreach ($draft->lists[$panel]['fields'] as $i => $field) {
            $key = $draft->itemKeys[$panel][$i] ?? null;
            if ($field['kit'] === 'list' || $key === null || !isset($draft->listProps[$panel]['items'][$key])) {
                continue;
            }
            $label = in_array(strtolower($field['label']), $labels, true) ? $panelLabel . ' ' . lcfirst($field['label']) : $field['label'];
            $handle = Naming::unique($label === $field['label'] ? $field['handle'] : self::handleOf($label), $handles, true);
            $handles[] = $handle;
            $draft->lists[$panel]['fields'][$i] = ['handle' => $handle, 'label' => $label] + $field;
            $draft->listProps[$panel]['items'][$key] = ['handle' => $handle, 'label' => $label] + $draft->listProps[$panel]['items'][$key];
        }
        $draft->listProps[$trigger]['items'] += $draft->listProps[$panel]['items'];
        $draft->itemKeys[$trigger] = [...$draft->itemKeys[$trigger], ...$draft->itemKeys[$panel]];
        $draft->lists[$trigger]['fields'] = [...$draft->lists[$trigger]['fields'], ...$draft->lists[$panel]['fields']];
        $old = $draft->listProps[$trigger]['handle'];
        // The two lists' Matrix fields and item types become one of each, apart from every other handle derived.
        $others = array_values(array_diff($draft->derived, [$old, $draft->listProps[$panel]['handle'], $draft->lists[$trigger]['entryType']['handle'], $draft->lists[$panel]['entryType']['handle']]));
        $handle = Naming::unique("fl_{$snake}_tabs", [...array_values(array_diff($draft->taken, [$old, $draft->listProps[$panel]['handle']])), ...$others]);
        $itemType = Naming::unique("fl_{$snake}_tab_item", [...$others, $handle]);
        $draft->derived = [...$others, $handle, $itemType];
        $draft->listProps[$trigger] = ['label' => 'Tabs', 'handle' => $handle, 'tabs' => ['trigger' => $draft->listProps[$trigger]['node'], 'panel' => $draft->listProps[$panel]['node'], 'list' => $panel]] + $draft->listProps[$trigger];
        $draft->lists[$trigger]['field'] = ['handle' => $handle, 'name' => "{$structure['name']} · Tabs"];
        $draft->lists[$trigger]['entryType'] = ['handle' => $itemType, 'name' => "{$structure['name']} · Tab"];
        $draft->fields = array_values(array_filter(array_map(static fn (array $f): array => $f['handle'] === $old ? ['handle' => $handle, 'label' => 'Tabs', 'field' => $handle] + $f : $f, $draft->fields), static fn (array $f): bool => $f['handle'] !== $draft->listProps[$panel]['handle']));
        $draft->taken = array_values(array_diff($draft->taken, [$old, $draft->listProps[$panel]['handle']]));
        $draft->taken[] = $handle;
        $items = [];
        foreach ($byId[$draft->listProps[$trigger]['node']]['list']['items'] as $i => $item) {
            $other = $byId[$draft->listProps[$panel]['node']]['list']['items'][$i] ?? [];
            $merged = [];
            foreach (['content', 'texts', 'lists', 'shown', 'images', 'links'] as $part) {
                $merged[$part] = ($item[$part] ?? []) + ($other[$part] ?? []);
            }
            $items[] = $merged + $item;
        }
        unset($draft->props[$panel], $draft->lists[$panel], $draft->listProps[$panel], $draft->itemKeys[$panel]);

        return [$trigger => $items];
    }

    // Pre:  $node is a plain text node; $items are the Figma items of the list it is inside ([] outside one)
    // Post: returns whether it is a short text (SHORT_HEADING, SHORT_LABEL): its content and every item's
    //       content for it a heading's length, or one line of a label's
    private static function short(array $node, array $items): bool
    {
        $contents = [(string) ($node['content'] ?? '')];
        foreach ($items as $item) {
            if (is_string($item['content'][$node['id']] ?? null)) {
                $contents[] = $item['content'][$node['id']];
            }
        }
        $heading = in_array($node['tag'] ?? null, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true);
        foreach ($contents as $content) {
            $length = mb_strlen($content);
            if ($heading ? $length > self::SHORT_HEADING : ($length > self::SHORT_LABEL || str_contains($content, "\n"))) {
                return false;
            }
        }

        return true;
    }

    // Pre:  $label is a field label; $property the component property it is named after ('Title#12:3'), or null
    // Post: returns the handle it gives: its camelCase, renamed when Craft reserves it; a label with nothing ASCII
    //       left is named after its property's Figma id (Naming::camel())
    private static function handleOf(string $label, ?string $property = null): string
    {
        $handle = Naming::camel($label, $property === null ? null : (string) strrchr($property, '#'));

        return self::RENAMES[$handle] ?? $handle;
    }

    // Pre:  $kind is a KIT kind; $content the node's text or button label (or null); $node its structure node
    // Post: returns the preview value of a prop of $kind: the link {label, url: its own, else '#'}, null for an image
    //       (it previews with its sample), the {html} of a rich text (RichText, inline in a heading; a plain one's
    //       paragraphs), else the text
    private static function placeholder(string $kind, ?string $content, string $label, array $node): array|string|null
    {
        if ($kind === 'richText' || $kind === 'inlineText') {
            $text = [];
            foreach (Versions::BREAKPOINT_ORDER as $bp) {
                $text = $node['text'][$bp] ?? $text;
            }

            return ['html' => RichText::html($text, (string) ($content ?? ''), $kind === 'inlineText' || in_array($node['tag'], ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true))];
        }

        return match ($kind) {
            'link' => ['label' => (string) ($content ?? $label), 'url' => Links::safe(is_string($node['link'] ?? null) ? $node['link'] : null) ?? '#'],
            'image' => null,
            default => (string) ($content ?? ''),
        };
    }

    // Pre:  $node is a structure node; $properties the component's content properties
    // Post: what the node declares that no field holds is reported: its connection to an instance swap property
    //       (model.field.swap: every entry draws the design's instance), and an image fill that is another image in
    //       another version (model.image.versions: a field holds one image, the widest version's)
    private static function unmodelled(array $node, array $properties, Issues $issues): void
    {
        $swap = $node['references']['mainComponent'] ?? null;
        if (is_string($swap)) {
            $name = $properties[$swap]['label'] ?? Naming::propertyLabel($swap);
            $issues->add('model.field.swap', Issues::WARNING, $node['id'], "“{$node['label']}” is connected to the instance swap property «{$name}», which no field holds: every entry draws the design's.", ['property' => $swap]);
        }
        $images = [];
        foreach ($node['paint'] ?? [] as $bp => $paint) {
            foreach ($paint['fills'] ?? [] as $fill) {
                if (($fill['type'] ?? null) === 'image') {
                    $images[(string) $bp] = (string) $fill['imageRef'];
                    break;
                }
            }
        }
        if (count(array_unique($images)) > 1) {
            $issues->add('model.image.versions', Issues::WARNING, $node['id'], "“{$node['label']}” shows another image in another version: its field holds one image, the widest version's, at every breakpoint.", ['images' => $images]);
        }
    }

    // Pre:  $listId is a list of $listProps (its prop with its own sub-props) whose item keys, in node order,
    //       are $itemKeys[$listId] (a sub-prop's node id, or an inner list's id); $items are Figma items
    //       (Interpret's list items)
    // Post: returns the list prop: its items, an inner list nested as a list prop of its own, and as
    //       placeholder one object per item, an inner list's objects under its key from that item's own inner
    //       items (empty for an inner list, whose objects its outer items carry)
    private static function listProp(string $listId, array $listProps, array $itemKeys, array $items, array $byId): array
    {
        $prop = $listProps[$listId];
        $prop['items'] = [];
        foreach ($itemKeys[$listId] as $key) {
            $prop['items'][$key] = isset($listProps[$key]) ? ['placeholder' => []] + self::listProp($key, $listProps, $itemKeys, [], $byId) : $listProps[$listId]['items'][$key];
        }
        $prop['placeholder'] = [];
        foreach ($items as $item) {
            $object = [];
            foreach ($itemKeys[$listId] as $key) {
                if (isset($listProps[$key])) {
                    $object[$key] = self::listProp($key, $listProps, $itemKeys, $item['lists'][$listProps[$key]['node']] ?? [], $byId)['placeholder'];
                    continue;
                }
                $sub = $listProps[$listId]['items'][$key];
                if ($sub['kind'] === 'switch') {
                    // Each item's own switch: whether its layer shows in that item (a row's check or cross).
                    $object[$key] = $item['shown'][$sub['node']] ?? $sub['placeholder'];
                    continue;
                }
                if ($sub['box'] ?? false) {
                    // Each item's box opens its own link (C20).
                    $object[$key] = ['url' => $item['links'][$sub['node']] ?? $sub['placeholder']['url']] + $sub['placeholder'];
                    continue;
                }
                $placeholder = self::placeholder($sub['kind'], $item['content'][$key] ?? null, $sub['label'], ['text' => $item['texts'][$key] ?? [], 'link' => $item['links'][$key] ?? null] + $byId[$key]);
                if ($placeholder !== null) {
                    $object[$key] = $placeholder;
                }
            }
            $prop['placeholder'][] = $object;
        }

        return $prop;
    }

    // Pre:  $byId is id => structure node; $id one of them
    // Post: returns the list id of the list template $id is or is inside, or null
    private static function listOf(array $byId, ?string $id): ?string
    {
        for (; $id !== null; $id = $byId[$id]['parent']) {
            if (is_array($byId[$id]['list'] ?? null)) {
                return $byId[$id]['list']['id'];
            }
        }

        return null;
    }
}
