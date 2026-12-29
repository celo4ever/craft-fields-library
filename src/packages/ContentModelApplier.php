<?php

namespace celo4ever\fieldslibrary\packages;

use Craft;
use craft\base\FieldInterface;
use craft\elements\Entry;
use craft\elements\GlobalSet;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\Tip;
use craft\fields\Matrix;
use craft\models\EntryType;
use craft\models\FieldLayoutTab;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\services\Usage;

/**
 * Applies a package's content model (PackageModel, its uids complete) through Craft's own services, which write
 * Project Config: the component's PresetField; each list's item entry type (one instance of a kit field per
 * content prop of its template) and its Matrix field; the component's entry type (the PresetField first,
 * then one instance of a kit field per content prop, under the prop's handle and label, and each list's
 * Matrix); and its place in the engine Matrix, in the group of the «New» menu the model declares ('group', «Custom» for a
 * developer's package), else its design system's (groupFor()), or for a global (C11) its global set holding the same
 * layout.
 * Every item keeps the uid the package gives it, so applying the same file again changes nothing and a
 * changed file updates the items in place. The uid is the only ownership key: a package never takes, rewrites or
 * deletes an object of the site that merely shares a handle it declares (conflicts()).
 *
 * @internal
 */
final class ContentModelApplier
{
    public const ENGINE_FIELDS = ['modules' => 'fl_modules_engine', 'sections' => 'fl_sections_engine'];

    /** The «New» menu group of an import whose entry type names no design system. */
    public const IMPORTS_GROUP = 'Imports';

    /** @var \Closure(string): void */
    private readonly \Closure $log;

    private readonly \Closure $holdsEntries;

    private readonly \Closure $contentHolders;

    // Pre:  $log prints one progress line; $holdsEntries(fieldUid, entryTypeUid) says whether live content is held in a
    //       Matrix field or by entries of an entry type, and $contentHolders(layoutUids, listFieldUids) where content is
    //       held under field layout elements or in lists' nested entries (both Usage::contentHolders() by default)
    // Post: the applier reports through $log
    public function __construct(?\Closure $log = null, ?\Closure $holdsEntries = null, ?\Closure $contentHolders = null)
    {
        $this->log = $log ?? static function (string $line): void {
        };
        $this->holdsEntries = $holdsEntries ?? static fn (string $fieldUid, string $entryTypeUid): bool => Usage::contentHolders([], [$fieldUid], [$entryTypeUid], 1) !== [];
        $this->contentHolders = $contentHolders ?? static fn (array $layoutUids, array $listFieldUids = []): array => Usage::contentHolders($layoutUids, $listFieldUids);
    }

    // Pre:  none
    // Post: returns the uid of the Matrix field of $component's list $prop (PackageModel::complete()'s 'list:<prop>')
    public static function listFieldUid(string $component, string $prop): string
    {
        return StableUid::forFigmaImport($component, "list:{$prop}");
    }

    // Pre:  none
    // Post: returns the uid of the item entry type of $component's list $prop
    public static function listTypeUid(string $component, string $prop): string
    {
        return StableUid::forFigmaImport($component, "list:{$prop}:entryType");
    }

    // Pre:  $model is a complete content model
    // Post: returns the places, {elementId, kind, title, cpUrl}, where content is held under the layout elements that
    //       Craft has installed on the package's entry type or global set, or its lists' item types, and that applying
    //       $model would take off or base on another field (ContentGuard::removed()); a list taken off counts by its
    //       nested entries. [] when nothing is installed yet or nothing removed holds content
    public function removedHolders(array $model): array
    {
        $fields = Craft::$app->getFields();
        $kitUid = static fn (array $spec): ?string => ($spec['kit'] ?? null) === 'list'
            ? (self::listSpec($model, (string) $spec['field'])['field']['uid'] ?? null)
            : $fields->getFieldByHandle((string) $spec['field'])?->uid;
        $layoutUids = [];
        $listUids = [];
        $owners = isset($model['globalSet'])
            ? [[self::setByUid((string) $model['globalSet']['uid']), $model['fields'] ?? []]]
            : [[Craft::$app->getEntries()->getEntryTypeByUid((string) ($model['entryType']['uid'] ?? '')), $model['fields'] ?? []]];
        foreach ($model['lists'] ?? [] as $list) {
            $owners[] = [Craft::$app->getEntries()->getEntryTypeByUid((string) $list['entryType']['uid']), $list['fields'] ?? []];
        }
        foreach ($owners as $i => [$owner, $specs]) {
            if ($owner === null) {
                continue;
            }
            $installed = [];
            foreach ($owner->getFieldLayout()->getCustomFieldElements() as $element) {
                $installed[(string) $element->uid] = $element->getFieldUid();
            }
            $kept = $i === 0 ? [StableUid::forFigmaImport((string) $model['component'], 'layout:preset') => $installed[StableUid::forFigmaImport((string) $model['component'], 'layout:preset')] ?? null] : [];
            foreach ($specs as $spec) {
                $kept[(string) $spec['uid']] = $kitUid($spec) ?? ($installed[(string) $spec['uid']] ?? null);
            }
            foreach (ContentGuard::removed($installed, $kept) as $uid) {
                if ($fields->getFieldByUid($installed[$uid]) instanceof Matrix) {
                    $listUids[] = $installed[$uid];
                } else {
                    $layoutUids[] = $uid;
                }
            }
        }

        return $layoutUids === [] && $listUids === [] ? [] : ($this->contentHolders)($layoutUids, $listUids);
    }

    // Pre:  $model is a complete content model
    // Post: returns the list of $model whose Matrix field has handle $handle, or null
    private static function listSpec(array $model, string $handle): ?array
    {
        foreach ($model['lists'] ?? [] as $list) {
            if (($list['field']['handle'] ?? null) === $handle) {
                return $list;
            }
        }

        return null;
    }

    // Pre:  as removedHolders()
    // Post: returns true when applying $model takes off no layout element that holds content on this site; else logs
    //       STOP with the places and returns false, so a migration fails before it changes anything (Structure mode's
    //       content guard on every environment, docs/specs/STRUCTURE-MODE.md §4.5)
    public function guard(array $model): bool
    {
        $places = $this->removedHolders($model);
        if ($places === []) {
            return true;
        }
        $names = implode(', ', array_map(static fn (array $place): string => (string) ($place['title'] ?? $place['elementId'] ?? ''), $places));
        ($this->log)("STOP: content is stored in what this migration takes off a layout ({$names}): hide those elements in a preset instead, or move the content first.");

        return false;
    }

    // Pre:  $model is a complete content model (PackageModel::complete())
    // Post: returns a message per object $model creates whose handle an object of another uid holds on the site: the
    //       PresetField, the entry type or the global set, and each list's Matrix field and item entry type; [] when
    //       every one is the package's own (its uid) or new
    public function conflicts(array $model): array
    {
        $fields = Craft::$app->getFields();
        $entries = Craft::$app->getEntries();
        $globals = Craft::$app->getGlobals();
        $held = [
            ['the field', $model['presetField'], $fields->getFieldByUid($model['presetField']['uid']), $fields->getFieldByHandle($model['presetField']['handle'])],
            ...(isset($model['globalSet'])
                ? [['the global set', $model['globalSet'], self::setByUid($model['globalSet']['uid']), $globals->getSetByHandle($model['globalSet']['handle'])]]
                : [['the entry type', $model['entryType'], $entries->getEntryTypeByUid($model['entryType']['uid']), $entries->getEntryTypeByHandle($model['entryType']['handle'])]]),
        ];
        foreach ($model['lists'] ?? [] as $list) {
            $held[] = ['the field', $list['field'], $fields->getFieldByUid($list['field']['uid']), $fields->getFieldByHandle($list['field']['handle'])];
            $held[] = ['the entry type', $list['entryType'], $entries->getEntryTypeByUid($list['entryType']['uid']), $entries->getEntryTypeByHandle($list['entryType']['handle'])];
        }
        $conflicts = [];
        foreach ($held as [$what, $spec, $own, $other]) {
            if ($own === null && $other !== null) {
                $conflicts[] = "{$what} {$spec['handle']} exists and is not this package's (uid {$other->uid}).";
            }
        }

        return $conflicts;
    }

    // Pre:  $model is a complete content model (PackageModel::complete())
    // Post: returns one name per object of $model that Craft lacks under its uid: the PresetField, the entry type or the
    //       global set, and each list's Matrix field and item entry type; [] when all are installed
    public function missing(array $model): array
    {
        $fields = Craft::$app->getFields();
        $entries = Craft::$app->getEntries();
        $wanted = [
            ['the field', $model['presetField'], $fields->getFieldByUid($model['presetField']['uid'])],
            isset($model['globalSet'])
                ? ['the global set', $model['globalSet'], self::setByUid($model['globalSet']['uid'])]
                : ['the entry type', $model['entryType'], $entries->getEntryTypeByUid($model['entryType']['uid'])],
        ];
        foreach ($model['lists'] ?? [] as $list) {
            $wanted[] = ['the field', $list['field'], $fields->getFieldByUid($list['field']['uid'])];
            $wanted[] = ['the entry type', $list['entryType'], $entries->getEntryTypeByUid($list['entryType']['uid'])];
        }
        $missing = [];
        foreach ($wanted as [$what, $spec, $installed]) {
            if ($installed === null) {
                $missing[] = "{$what} {$spec['handle']} (uid {$spec['uid']})";
            }
        }

        return $missing;
    }

    // Pre:  Project Config is writable; $model is a complete content model whose kit fields exist
    // Post: the PresetField, the lists, and the entry type with its engine membership (a global's global set)
    //       match $model; returns false, saving nothing, when a handle it derives is held by an object of the site
    //       (conflicts()); returns false (after logging why) when a kit field or the engine field is missing, a list
    //       field's handle belongs to another field, or Craft refuses a save
    public function apply(array $model): bool
    {
        $conflicts = $this->conflicts($model);
        foreach ($conflicts as $conflict) {
            ($this->log)("STOP: {$conflict}");
        }
        if ($conflicts !== []) {
            return false;
        }
        $fields = Craft::$app->getFields();
        $kit = [];
        foreach ([...$model['fields'], ...array_merge([], ...array_column($model['lists'] ?? [], 'fields'))] as $spec) {
            if ($spec['kit'] === 'list') {
                continue;
            }
            $field = $fields->getFieldByHandle($spec['field']);
            if (!$field instanceof FieldInterface) {
                ($this->log)("STOP: the kit field {$spec['field']} does not exist on this site.");

                return false;
            }
            $kit[$spec['field']] = $field;
        }
        $global = isset($model['globalSet']);
        $engine = $global ? null : $fields->getFieldByHandle(self::ENGINE_FIELDS[$model['engine']] ?? '');
        if (!$global && !$engine instanceof Matrix) {
            ($this->log)("STOP: the engine field for '{$model['engine']}' is not a Matrix on this site.");

            return false;
        }

        $presetField = $this->presetField($model['presetField']);
        if ($presetField === null) {
            return false;
        }
        foreach ($model['lists'] ?? [] as $list) {
            $itemType = $this->entryType($list['entryType'], $this->instances($list['fields'], $kit), StableUid::forFigmaImport($model['component'], "list:{$list['prop']}:tab"));
            $matrix = $itemType === null ? null : $this->listField($list['field'], $itemType);
            if ($matrix === null) {
                return false;
            }
            $kit[$list['field']['handle']] = $matrix;
        }
        $elements = [new CustomField($presetField, ['uid' => StableUid::forFigmaImport($model['component'], 'layout:preset')]), ...$this->instances($model['fields'], $kit)];
        if ($global) {
            $tip = new Tip(['uid' => self::globalTipUid($model['component']), 'tip' => self::globalTip($model['component'])]);

            return $this->globalSet($model['globalSet'], [$tip, ...$elements], StableUid::forFigmaImport($model['component'], 'tab:content'));
        }
        $entryType = $this->entryType($model['entryType'], $elements, StableUid::forFigmaImport($model['component'], 'tab:content'));
        if ($entryType === null) {
            return false;
        }

        $types = $engine->getEntryTypes();
        if (!in_array($entryType->uid, array_map(static fn (EntryType $t): string => (string) $t->uid, $types), true)) {
            $group = $model['group'] ?? self::groupFor((string) $entryType->name);
            $engine->setEntryTypes([...$types, ['uid' => (string) $entryType->uid, 'group' => $group]]);
            if (!$fields->saveField($engine)) {
                ($this->log)("ERROR: could not add {$entryType->handle} to {$engine->handle}: " . json_encode($engine->getErrors()));

                return false;
            }
            ($this->log)("added {$entryType->handle} to {$engine->handle}, in the group «{$group}»");
        }

        return true;
    }

    // Pre:  as apply()
    // Post: the global set, or the entry type (gone from the engine Matrix first), is deleted, then each list's
    //       Matrix field and item entry type, then the PresetField, each found by the uid the package gives it (an
    //       object of the site sharing a handle is never touched) and each delete logged; an item already gone is
    //       skipped; returns false, after logging what Craft refused, at the first delete it refuses
    public function remove(array $model): bool
    {
        $fields = Craft::$app->getFields();
        $entries = Craft::$app->getEntries();
        $refused = function (string $what): bool {
            ($this->log)("ERROR: Craft refused to delete {$what}.");

            return false;
        };
        $set = isset($model['globalSet']) ? self::setByUid($model['globalSet']['uid']) : null;
        if ($set !== null) {
            if (!$this->deleteGlobalSet($set)) {
                return $refused("the global set {$set->handle}");
            }
            ($this->log)("deleted the global set {$set->handle}");
        }
        $entryType = isset($model['entryType']) ? $entries->getEntryTypeByUid($model['entryType']['uid']) : null;
        $engine = $fields->getFieldByHandle(self::ENGINE_FIELDS[$model['engine']] ?? '');
        if ($entryType !== null && $engine instanceof Matrix) {
            $engine->setEntryTypes(array_values(array_filter($engine->getEntryTypes(), static fn (EntryType $t): bool => $t->uid !== $entryType->uid)));
            if (!$fields->saveField($engine)) {
                return $refused("{$entryType->handle} from {$engine->handle}");
            }
            ($this->log)("removed {$entryType->handle} from {$engine->handle}");
        }
        if ($entryType !== null) {
            if (!$entries->deleteEntryType($entryType)) {
                return $refused("the entry type {$entryType->handle}");
            }
            ($this->log)("deleted the entry type {$entryType->handle}");
        }
        foreach ($model['lists'] ?? [] as $list) {
            if (!$this->deleteList($list['field']['uid'], $list['entryType']['uid'], $refused)) {
                return false;
            }
        }
        $presetField = $fields->getFieldByUid($model['presetField']['uid']);
        if ($presetField !== null) {
            if (!$fields->deleteField($presetField)) {
                return $refused("the field {$presetField->handle}");
            }
            ($this->log)("deleted the field {$presetField->handle}");
        }

        return true;
    }

    // Pre:  as apply(); $model's 'retired' lists the props of lists Structure mode removed (docs/specs/STRUCTURE-MODE.md
    //       §4.1)
    // Post: each retired list's Matrix field and item entry type, found by the uids its package derives
    //       (list:<prop>, list:<prop>:entryType), are deleted while no live entry holds content in the field or of the
    //       item type anywhere (the content guard's question, Usage::contentHolders(): drafts count, revisions and trash
    //       do not), each delete logged; a list already gone is skipped; returns false, after logging why and deleting
    //       nothing more, at a list that holds content or at a delete Craft refuses
    public function retire(array $model): bool
    {
        $refused = function (string $what): bool {
            ($this->log)("ERROR: Craft refused to delete {$what}.");

            return false;
        };
        foreach (is_array($model['retired'] ?? null) ? $model['retired'] : [] as $retired) {
            $prop = (string) ($retired['prop'] ?? '');
            $fieldUid = self::listFieldUid((string) $model['component'], $prop);
            $entryTypeUid = self::listTypeUid((string) $model['component'], $prop);
            // Deleting the item entry type trashes every entry of it, wherever it is used, so both are asked about.
            if (($this->holdsEntries)($fieldUid, $entryTypeUid)) {
                ($this->log)("STOP: the retired list {$prop} still holds content, in its field or in entries of its item type: it is left as it is.");

                return false;
            }
            if (!$this->deleteList($fieldUid, $entryTypeUid, $refused)) {
                return false;
            }
        }

        return true;
    }

    // Pre:  $fieldUid and $entryTypeUid are a list's Matrix field and item entry type uids; $refused logs a refusal and
    //       returns false
    // Post: the field, then the entry type, are deleted when they exist, each delete logged; returns false at the first
    //       delete Craft refuses
    private function deleteList(string $fieldUid, string $entryTypeUid, \Closure $refused): bool
    {
        $fields = Craft::$app->getFields();
        $entries = Craft::$app->getEntries();
        $matrix = $fields->getFieldByUid($fieldUid);
        if ($matrix !== null) {
            if (!$fields->deleteField($matrix)) {
                return $refused("the list field {$matrix->handle}");
            }
            ($this->log)("deleted the list field {$matrix->handle}");
        }
        $itemType = $entries->getEntryTypeByUid($entryTypeUid);
        if ($itemType !== null) {
            if (!$entries->deleteEntryType($itemType)) {
                return $refused("the entry type {$itemType->handle}");
            }
            ($this->log)("deleted the entry type {$itemType->handle}");
        }

        return true;
    }

    // Pre:  $spec is the model's presetField {handle, name, uid, component}
    // Post: returns the saved PresetField, created or updated to $spec; null after logging a refusal
    private function presetField(array $spec): ?PresetField
    {
        $fields = Craft::$app->getFields();
        $field = $fields->getFieldByUid($spec['uid']);
        if ($field !== null && !$field instanceof PresetField) {
            ($this->log)("STOP: {$spec['handle']} exists and is not a Fields Library preset field.");

            return null;
        }
        $field ??= new PresetField(['uid' => $spec['uid']]);
        $before = [$field->name, $field->handle, $field->component];
        $field->name = $spec['name'];
        $field->handle = $spec['handle'];
        $field->component = $spec['component'];
        $field->translationMethod = 'none';
        if ($field->id !== null && $before === [$field->name, $field->handle, $field->component]) {
            return $field;
        }
        if (!$fields->saveField($field)) {
            ($this->log)("ERROR: could not save the field {$spec['handle']}: " . json_encode($field->getErrors()));

            return null;
        }
        ($this->log)("saved the field {$spec['handle']}");

        return $field;
    }

    // Pre:  $itemTypeName is a list's item entry type name, «<Component> · <item>»
    // Post: returns its «New» button label: «New» and the item, the part after the last « · », its first letter in lower
    //       case unless it starts an acronym («New FAQ»); «New item» when that part is empty
    public static function createButtonLabel(string $itemTypeName): string
    {
        $parts = explode(' · ', $itemTypeName);
        $item = trim((string) end($parts));
        if ($item === '') {
            return 'New item';
        }
        $acronym = mb_strlen($item) > 1 && mb_strtoupper(mb_substr($item, 1, 1)) === mb_substr($item, 1, 1) && mb_strtolower(mb_substr($item, 1, 1)) !== mb_substr($item, 1, 1);

        return 'New ' . ($acronym ? $item : mb_strtolower(mb_substr($item, 0, 1)) . mb_substr($item, 1));
    }

    // Pre:  $spec is a list's field {handle, name, uid}; $itemType its saved item entry type
    // Post: returns the saved Matrix field of the list (inline blocks, the one item entry type, its «New» button
    //       named after the item, createButtonLabel()), created or updated to $spec; null after logging a refusal,
    //       also when another field has its handle
    private function listField(array $spec, EntryType $itemType): ?Matrix
    {
        $fields = Craft::$app->getFields();
        $field = $fields->getFieldByUid($spec['uid']);
        if ($field === null && $fields->getFieldByHandle($spec['handle']) !== null) {
            ($this->log)("STOP: the field {$spec['handle']} exists and is not this package's list.");

            return null;
        }
        if ($field !== null && !$field instanceof Matrix) {
            ($this->log)("STOP: {$spec['handle']} exists and is not a Matrix field.");

            return null;
        }
        $field ??= new Matrix(['uid' => $spec['uid']]);
        $state = static fn (Matrix $m): array => [$m->name, $m->handle, $m->viewMode, $m->createButtonLabel, array_map(static fn (EntryType $t): string => (string) $t->uid, $m->getEntryTypes())];
        $before = $field->id === null ? null : $state($field);
        $field->name = $spec['name'];
        $field->handle = $spec['handle'];
        $field->viewMode = Matrix::VIEW_MODE_BLOCKS;
        $field->createButtonLabel = self::createButtonLabel((string) $itemType->name);
        $field->setEntryTypes([$itemType]);
        if ($before === $state($field)) {
            return $field;
        }
        if (!$fields->saveField($field)) {
            ($this->log)("ERROR: could not save the list field {$spec['handle']}: " . json_encode($field->getErrors()));

            return null;
        }
        ($this->log)("saved the list field {$spec['handle']}");

        return $field;
    }

    // Pre:  $fields maps the field handle of every spec to its field
    // Post: returns one layout element per spec: a kit field's instance under the spec's handle and label; a
    //       list's Matrix (a field Craft allows once per layout) under its own handle, with the spec's label
    private function instances(array $specs, array $fields): array
    {
        return array_map(static fn (array $spec): CustomField => new CustomField($fields[$spec['field']], ['uid' => $spec['uid'], 'label' => $spec['label']] + ($spec['kit'] === 'list' ? [] : ['handle' => $spec['handle']])), $specs);
    }

    // Pre:  $component is an imported global component's handle
    // Post: returns the note above its global set's fields: it was imported from Figma, and the site shows it where
    //       Fields Library's settings page chooses it or a page template names it, since Craft's Globals lists it beside
    //       the library's header and footer
    public static function globalTip(string $component): string
    {
        return "Imported from Figma. The site shows it on every page once Fields Library › Settings chooses it as the header or footer, and on the pages whose template names `{$component}`.";
    }

    // Pre:  as globalTip()
    // Post: returns the note's stable layout element uid, so applying the package again changes nothing
    public static function globalTipUid(string $component): string
    {
        return StableUid::forFigmaImport($component, 'layout:tip');
    }

    // Pre:  $spec is a global's global set {handle, name, uid}; $elements are its layout elements; $tabUid the uid
    //       of its tab
    // Post: the global set is saved, created or updated, its layout one tab 'Content' holding $elements; returns
    //       false after logging a refusal
    private function globalSet(array $spec, array $elements, string $tabUid): bool
    {
        $globals = Craft::$app->getGlobals();
        $set = self::setByUid($spec['uid']) ?? new GlobalSet(['uid' => $spec['uid']]);
        $set->name = $spec['name'];
        $set->handle = $spec['handle'];
        $layout = $set->getFieldLayout();
        $layout->type = GlobalSet::class;
        $tab = new FieldLayoutTab(['layout' => $layout, 'name' => 'Content', 'uid' => $tabUid]);
        $tab->setElements($elements);
        $layout->setTabs([$tab]);
        $set->setFieldLayout($layout);
        if (!$globals->saveSet($set)) {
            ($this->log)("ERROR: could not save the global set {$spec['handle']}: " . json_encode($set->getErrors()));

            return false;
        }
        ($this->log)("saved the global set {$spec['handle']}");

        return true;
    }

    // Pre:  $name is an import's entry type name, as the importer names it ('<design system> · <component>')
    // Post: returns the group the import takes in its engine Matrix's «New» menu: its design system, the part of $name
    //       before ' · ' ('Area · Hero' → 'Area'), else IMPORTS_GROUP
    public static function groupFor(string $name): string
    {
        $system = trim(explode(' · ', $name, 2)[0]);

        return str_contains($name, ' · ') && $system !== '' ? $system : self::IMPORTS_GROUP;
    }

    // Pre:  $spec is {handle, name, uid}; $elements are its layout elements; $tabUid the uid of its tab
    // Post: returns the saved entry type, its layout one tab 'Content' holding $elements; null after logging
    //       a refusal
    private function entryType(array $spec, array $elements, string $tabUid): ?EntryType
    {
        $entries = Craft::$app->getEntries();
        $entryType = $entries->getEntryTypeByUid($spec['uid']) ?? new EntryType(['uid' => $spec['uid']]);
        $entryType->name = $spec['name'];
        $entryType->handle = $spec['handle'];
        $entryType->hasTitleField = false;
        $entryType->showSlugField = false;

        $layout = $entryType->getFieldLayout();
        $layout->type = Entry::class;
        $tab = new FieldLayoutTab(['layout' => $layout, 'name' => 'Content', 'uid' => $tabUid]);
        $tab->setElements($elements);
        $layout->setTabs([$tab]);
        $entryType->setFieldLayout($layout);

        if (!$entries->saveEntryType($entryType)) {
            ($this->log)("ERROR: could not save the entry type {$spec['handle']}: " . json_encode($entryType->getErrors()));

            return null;
        }
        ($this->log)("saved the entry type {$spec['handle']}");

        return $entryType;
    }

    // Pre:  $set is an installed GlobalSet
    // Post: deletes $set via Craft's Globals service; returns false when a double returns false or Craft throws (Craft 5
    //       declares deleteSet(): void and throws on Project Config refusal)
    private function deleteGlobalSet(GlobalSet $set): bool
    {
        try {
            /** @var callable $delete */
            $delete = [Craft::$app->getGlobals(), 'deleteSet'];

            return $delete($set) !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    // Pre:  none
    // Post: returns the global set whose uid is $uid, or null (Craft looks a global set up by handle or id only)
    private static function setByUid(string $uid): ?GlobalSet
    {
        foreach (Craft::$app->getGlobals()->getAllSets() as $set) {
            if ($set->uid === $uid) {
                return $set;
            }
        }

        return null;
    }
}
