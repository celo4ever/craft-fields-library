<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\base\ElementInterface;
use craft\db\Query;
use craft\db\Table;
use craft\elements\Entry;
use craft\elements\GlobalSet;
use craft\elements\User;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\fields\presetfield\PresetValue;
use celo4ever\fieldslibrary\presets\ComponentView;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\References;
use celo4ever\fieldslibrary\presets\UsageSource;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateSlots;

/**
 * Who uses a preset (docs/specs/P4-CONTRACTS.md §2 API5, §0.1.4), the presets\UsageSource the preset domain
 * guards its writes with:
 * - content: every PresetField value equal to the preset's uid in elements_sites.content, under the layout
 *   element uids of the PresetFields of the preset's component. Each value is reported with the element
 *   that owns it at the top of its owner chain (the page entry or global set the user edits), typed entry,
 *   draft, revision or global. Values in trashed elements, or under a trashed or missing owner, are not
 *   users;
 * - content that relies on the default (via 'default'), when the preset is its component's default
 *   (Presets::defaultFor()): every placement of those PresetFields, in an element whose field layout holds
 *   it, whose value names no preset of the component (no key, null, '', a row id, any other non-uid, or a
 *   uid of no preset of the component), since the renderer then renders the default
 *   (RenderEngine::resolvePreset()). Revisions are left out: one restored later follows whichever preset
 *   is the default then, so nothing it names is lost;
 * - presets: every other preset whose nodes.*.ref or nodes.*.stateRefs.* ('ref') or refs.* ('refs') names
 *   the uid (presets\References), and, when the preset is its component's default, every other preset with a
 *   node that falls back to that default as render\StyleRefs::defaultComponent() rules ('default');
 * - templates: every page template whose Sections or blocks name the uid (templates\Template::presetUids(),
 *   docs/specs/PAGE-TEMPLATES.md §4.1). A template names its presets, never a component's default.
 * PresetManager refuses a delete while blocking() holds (a user other than a revision, owner decision
 * §0.1.4), and a write that leaves the component without its default while ofDefault() blocks.
 *
 * The data access is a set of closures, so the logic runs against fixtures; craft() wires the Craft ones.
 *
 * @internal
 */
final class Usage implements UsageSource
{
    public const E_IN_USE = PresetManager::E_IN_USE;

    public const TYPE_ENTRY = 'entry';

    public const TYPE_DRAFT = 'draft';

    public const TYPE_REVISION = 'revision';

    public const TYPE_GLOBAL = 'global';

    public const VIA_REF = References::VIA_REF;

    public const VIA_REFS = References::VIA_REFS;

    public const VIA_DEFAULT = 'default';

    // Report order of the content types.
    private const TYPE_ORDER = [self::TYPE_ENTRY => 0, self::TYPE_GLOBAL => 1, self::TYPE_DRAFT => 2, self::TYPE_REVISION => 3];

    private ?TemplateSlots $slots = null;

    // Pre:  $presets() returns every stored Preset; $placements(component) returns layout element uid =>
    //       {field (handle), name (its label in that layout), layout (the field layout id)} for the
    //       PresetFields of that component; $values(layoutElementUids) returns the stored values under
    //       those keys as [{elementId, siteId, layoutElementUid, raw}] (raw decoded); $layoutValues(map of
    //       layout element uid => field layout id) returns one {elementId, siteId, layoutElementUid, raw}
    //       per elements_sites row of every element that is no revision, is not trashed and has that field
    //       layout, raw being the decoded value under the key or null when the key is missing;
    //       $elements(ids) returns id => {type (class name), draftId, revisionId, trashed, ownerId (the
    //       primary owner, or null)} for the ids that exist; $describe(elementId, siteId) returns {title,
    //       cpEditUrl} of that element (an untitled entry is named after its section); $view(component)
    //       returns that component's ComponentView, or null when it is unknown; $defaultFor(component)
    //       returns the component's default preset as Presets::defaultFor() does, or null; $templates(), when
    //       given, returns every stored templates\Template (none without it); $describeMany($requests, $elements),
    //       when given, describes a batch of [{rootId, siteId}] returning "rootId:siteId" => {title, cpEditUrl, hidden?}
    // Post: the service is ready; nothing is read until a method is called
    public function __construct(
        private readonly \Closure $presets,
        private readonly \Closure $placements,
        private readonly \Closure $values,
        private readonly \Closure $layoutValues,
        private readonly \Closure $elements,
        private readonly \Closure $describe,
        private readonly \Closure $view,
        private readonly \Closure $defaultFor,
        private readonly ?\Closure $templates = null,
        private readonly ?\Closure $describeMany = null,
    ) {
    }

    // Pre:  Craft is bootstrapped; without $service, the plugin is installed
    // Post: returns the service over $service (default: the plugin's Presets service: its presets, catalog
    //       and defaults), the field layouts, elements_sites.content (MySQL JSON functions, or PostgreSQL
    //       jsonb operators), the elements/entries/contentblocks owner columns, the Elements service and the
    //       plugin's page templates; nothing is read until a method is called
    public static function craft(?Presets $service = null): self
    {
        $service ??= BaseFields::presetsService();

        return new self(
            static fn (): array => $service->getAll(),
            static fn (string $component): array => self::craftPlacements($component),
            static fn (array $uids): array => PresetRefIndex::tableReady() ? PresetRefIndex::valuesForUids($uids) : self::craftValues($uids),
            static fn (array $placements): array => PresetRefIndex::tableReady() ? PresetRefIndex::layoutValuesForPlacements($placements) : self::craftLayoutValues($placements),
            static fn (array $ids): array => self::craftElements($ids),
            static function (int $elementId, int $siteId): array {
                $element = Craft::$app->getElements()->getElementById($elementId, null, $siteId)
                    ?? Craft::$app->getElements()->getElementById($elementId);

                return self::describeElement($element, Craft::$app->getUser()->getIdentity());
            },
            static fn (string $component): ?ComponentView => $service->getCatalog()->component($component),
            static fn (string $component): ?Preset => $service->defaultFor($component),
            static fn (): array => BaseFields::templatesService()->all(),
            static fn (array $requests, array $elements): array => self::craftDescribeMany($requests, $elements),
        );
    }

    // Pre:  none
    // Post: returns the service over $service's presets, catalog and defaults with no content (no
    //       placements, so no content users): the usage of a stack that has no Craft content
    public static function withoutContent(Presets $service): self
    {
        $none = static fn (): array => [];

        return new self(
            static fn (): array => $service->getAll(),
            $none,
            $none,
            $none,
            $none,
            static fn (): array => ['title' => null, 'cpEditUrl' => null],
            static fn (string $component): ?ComponentView => $service->getCatalog()->component($component),
            static fn (string $component): ?Preset => $service->defaultFor($component),
        );
    }

    // Pre:  none
    // Post: returns {content: [...], presets: [...]} for $preset (see the class doc): content items are
    //       {elementId, siteId, title, cpEditUrl, hidden, type, field, fieldName, rootId}, with via 'default' added
    //       to those that rely on the default, and neither elementId nor rootId on a place the current user may not
    //       view (shown()); the values that select it come first, then, when $preset is
    //       its component's default, those that rely on it (defaultContent() over the stored presets), each
    //       run ordered entry, global, draft, revision, then by title and ids; preset items are
    //       presetUsers()', then defaultUsers()'; templates are templateUsers()'
    public function of(Preset $preset): array
    {
        $presets = ($this->presets)();
        $default = ($this->defaultFor)($preset->component);
        $isDefault = $default !== null && $default->uid === $preset->uid;

        return [
            'content' => [
                ...$this->contentUsers($preset),
                ...($isDefault ? $this->defaultContent($preset->component, $presets) : []),
            ],
            'presets' => [
                ...self::presetUsers($preset->uid, $presets),
                ...self::defaultUsers($preset, $presets, $default, $this->view),
            ],
            'templates' => $this->templateUsers($preset->uid),
        ];
    }

    // Pre:  none
    // Post: returns one {uid, handle, name, paths} per stored template that names $uid, its paths the places it does
    //       (templates\Template::presetUids()), in the templates' order
    public function templateUsers(string $uid): array
    {
        $users = [];
        foreach ($this->templates === null ? [] : ($this->templates)() as $template) {
            $paths = [];
            foreach ($template->presetUids() as $reference) {
                if (strcasecmp($reference['uid'], $uid) === 0) {
                    $paths[] = $reference['path'];
                }
            }
            if ($paths !== []) {
                $users[] = ['uid' => $template->uid, 'handle' => $template->handle, 'name' => $template->name, 'paths' => $paths];
            }
        }

        return $users;
    }

    // Pre:  $default is its component's default preset; $presets are the stored presets as a write leaves
    //       them
    // Post: returns {content: defaultContent() of $default's component over $presets, presets:
    //       defaultUsers() of $default over $presets}: who loses the default when the component stops
    //       having $default as its default
    public function ofDefault(Preset $default, array $presets): array
    {
        return [
            'content' => $this->defaultContent($default->component, $presets),
            'presets' => self::defaultUsers($default, $presets, $default, $this->view),
            'templates' => [],
        ];
    }

    // Pre:  none
    // Post: returns the content items of every value under $component's placements, whatever it holds: the rows
    //       defaultContent() reads, unfiltered, so an empty value of a component with no default counts too; a
    //       place the current user may not view without its ids (shown())
    public function ofComponent(string $component): array
    {
        $placements = ($this->placements)($component);
        if ($placements === []) {
            return [];
        }
        $layouts = array_map(static fn (array $placement): int => (int) ($placement['layout'] ?? 0), $placements);

        return self::shown($this->items(($this->layoutValues)($layouts), $placements, null));
    }

    // Pre:  none
    // Post: returns uid => {places, presets} for each preset of $component something uses, the presets grid's badge:
    //       places lists the titles of the entries and global sets whose content renders it (a value naming its uid,
    //       or, for the component's default, a value relying on it: relies()), each once, in items()' order, drafts and
    //       revisions left out, then «Template · <name>» for each page template that names it (templateUsers()), those
    //       the current user may not view counted in one last line instead of named; presets lists the names of the
    //       other presets that reference it or fall back to it as their default style (presetUsers(), defaultUsers()),
    //       each once. Content is read once for the component
    public function places(string $component): array
    {
        $all = ($this->presets)();
        $own = array_values(array_filter($all, static fn (Preset $preset): bool => $preset->component === $component));
        $uids = [];
        foreach ($own as $preset) {
            $uids[strtolower($preset->uid)] = $preset->uid;
        }
        $default = ($this->defaultFor)($component);

        $rows = [];
        $allRows = [];
        $placements = ($this->placements)($component);
        if ($placements !== []) {
            $layouts = array_map(static fn (array $placement): int => (int) ($placement['layout'] ?? 0), $placements);
            foreach ($this->slotted(($this->layoutValues)($layouts)) as $row) {
                $uid = PresetValue::normalize($row['raw'] ?? null);
                $held = $uid === null ? null : ($uids[strtolower($uid)] ?? null);
                $renders = $held ?? (self::relies($row['raw'] ?? null, $uids) ? $default?->uid : null);
                if ($renders !== null) {
                    $rows[$renders][] = $row;
                    $allRows[] = $row;
                }
            }
        }

        // Load owner chains, root element descriptions and templates once for the whole component.
        $sharedElements = $allRows === [] ? [] : $this->ownerChains(array_map(static fn (array $row): int => (int) $row['elementId'], $allRows));
        $sharedDescribed = [];
        if ($this->describeMany !== null && $allRows !== []) {
            $this->populateDescribed($allRows, $sharedElements, $sharedDescribed);
        }
        $templatesByUid = [];
        foreach ($this->templates === null ? [] : ($this->templates)() as $template) {
            foreach ($template->presetUids() as $reference) {
                $key = strtolower($reference['uid']);
                $templatesByUid[$key][$template->uid] = 'Template · ' . $template->name;
            }
        }

        $places = [];
        foreach ($own as $preset) {
            $titles = [];
            $hidden = [];
            foreach ($this->itemsWith($rows[$preset->uid] ?? [], $placements, null, $sharedElements, $sharedDescribed) as $item) {
                if ($item['type'] === self::TYPE_ENTRY || $item['type'] === self::TYPE_GLOBAL) {
                    if ($item['hidden']) {
                        $hidden[$item['type'] . ':' . $item['rootId']] = true;
                    } else {
                        $titles[$item['type'] . ':' . $item['rootId']] = (string) ($item['title'] ?? '');
                    }
                }
            }
            foreach ($templatesByUid[strtolower($preset->uid)] ?? [] as $templateUid => $label) {
                $titles['template:' . $templateUid] = $label;
            }
            if ($hidden !== []) {
                $titles[] = count($hidden) === 1 ? '1 place you can’t view' : count($hidden) . ' places you can’t view';
            }
            $names = [];
            foreach ([...self::presetUsers($preset->uid, $all), ...self::defaultUsers($preset, $all, $default, $this->view)] as $user) {
                $names[$user['uid']] = (string) $user['name'];
            }
            if ($titles !== [] || $names !== []) {
                $places[$preset->uid] = ['places' => array_values($titles), 'presets' => array_values($names)];
            }
        }

        return $places;
    }

    // Pre:  none
    // Post: returns true when $usage holds a content user that is not a revision, any preset user or any template
    public static function blocking(array $usage): bool
    {
        foreach ($usage['content'] ?? [] as $item) {
            if (($item['type'] ?? null) !== self::TYPE_REVISION) {
                return true;
            }
        }

        return ($usage['presets'] ?? []) !== [] || ($usage['templates'] ?? []) !== [];
    }

    // Pre:  $presets are stored presets
    // Post: returns one {uid, component, handle, name, via, paths} per other preset and reference kind, over
    //       its references (presets\References::in()): via 'ref' lists the 'nodes.<id>.ref' and
    //       'nodes.<id>.stateRefs.<key>' paths naming $uid, via 'refs' the 'refs.<name>' paths; in $presets
    //       order
    public static function presetUsers(string $uid, array $presets): array
    {
        $users = [];
        foreach ($presets as $other) {
            if ($other->uid === $uid) {
                continue;
            }
            $byKind = [self::VIA_REF => [], self::VIA_REFS => []];
            foreach (References::in($other->settings) as $reference) {
                if ($reference['uid'] === $uid) {
                    $byKind[$reference['via']][] = $reference['path'];
                }
            }
            foreach ($byKind as $via => $paths) {
                if ($paths !== []) {
                    $users[] = self::presetUser($other, $via, $paths);
                }
            }
        }

        return $users;
    }

    // Pre:  $presets are stored presets; $default is the default preset of $preset's component as
    //       Presets::defaultFor() returns it (null when it has none); $view(component) returns that
    //       component's ComponentView, or null
    // Post: returns [] unless $default is $preset; else one {uid, component, handle, name, via 'default',
    //       paths} per other preset with a node that renders with $preset as the renderer resolves it: a node
    //       of the preset's variant (the first variant when the component has no such variant) whose
    //       render\StyleRefs::defaultComponent() is $preset's component, its stored ref resolving against
    //       $presets. paths lists those nodes as 'nodes.<id>'; in $presets order
    public static function defaultUsers(Preset $preset, array $presets, ?Preset $default, \Closure $view): array
    {
        if ($default === null || $default->uid !== $preset->uid) {
            return [];
        }

        $components = [];
        foreach ($presets as $other) {
            $components[$other->uid] = $other->component;
        }
        $resolves = static fn (string $uid, array $allowed): bool => in_array($components[$uid] ?? null, $allowed, true);
        $views = [];
        $users = [];
        foreach ($presets as $other) {
            if ($other->uid === $preset->uid) {
                continue;
            }
            if (!array_key_exists($other->component, $views)) {
                $views[$other->component] = $view($other->component);
            }
            $component = $views[$other->component];
            if (!$component instanceof ComponentView) {
                continue;
            }
            $variant = $component->hasVariant($other->variant) ? $other->variant : ($component->variantNames()[0] ?? '');
            $paths = [];
            foreach ($component->nodes($variant) as $node) {
                $settings = $other->settings['nodes'][$node['id']] ?? [];
                if (StyleRefs::defaultComponent($node, is_array($settings) ? $settings : [], $resolves) === $preset->component) {
                    $paths[] = "nodes.{$node['id']}";
                }
            }
            if ($paths !== []) {
                $users[] = self::presetUser($other, self::VIA_DEFAULT, $paths);
            }
        }

        return $users;
    }

    // Pre:  $usage is a blocking ofDefault() usage of $preset
    // Post: returns the in_use message of a write refused because it takes the default away from $preset's
    //       component: how many presets use $preset as their default style and how many content values
    //       rely on it as the default, and that another preset of the component must be made the default
    //       first
    public static function defaultInUseMessage(Preset $preset, array $usage): string
    {
        $parts = [];
        $presets = count(array_unique(array_column($usage['presets'] ?? [], 'uid')));
        if ($presets > 0) {
            $parts[] = "the default style of {$presets} preset" . ($presets === 1 ? '' : 's');
        }
        $values = count(array_filter($usage['content'] ?? [], static fn (array $item): bool => ($item['type'] ?? null) !== self::TYPE_REVISION));
        if ($values > 0) {
            $parts[] = "the default of {$values} value" . ($values === 1 ? '' : 's') . ' with no preset of their own';
        }

        return "The {$preset->component} preset “{$preset->name}” is " . implode(' and ', $parts)
            . ". Make another {$preset->component} preset the default first.";
    }

    // Pre:  $paths is non-empty
    // Post: returns the preset usage item {uid, component, handle, name, via, paths} of $preset
    private static function presetUser(Preset $preset, string $via, array $paths): array
    {
        return ['uid' => $preset->uid, 'component' => $preset->component, 'handle' => $preset->handle, 'name' => $preset->name, 'via' => $via, 'paths' => $paths];
    }

    // Pre:  none
    // Post: returns true when stored value $raw selects the preset with $uid: the uid string (any case,
    //       surrounding spaces ignored)
    public static function matches(mixed $raw, string $uid): bool
    {
        return is_string($raw) && strcasecmp(trim($raw), $uid) === 0;
    }

    // Pre:  $uids maps lowercase uid => true for the presets of the value's component
    // Post: returns true when stored value $raw names none of them, so the renderer falls back to the
    //       component's default: no value (null), a value PresetField reads as empty (PresetValue::normalize()
    //       gives null: '', a row id, any other non-uid), or a uid of no preset of $uids (any case, surrounding
    //       spaces ignored)
    public static function relies(mixed $raw, array $uids): bool
    {
        $uid = PresetValue::normalize($raw);

        return $uid === null || !isset($uids[strtolower($uid)]);
    }

    // Pre:  $rows are value rows ({raw, …})
    // Post: returns them with each linked page's slot value read as the preset it draws: its slot's preset uid, or null
    //       when the slot is gone, so the block counts as relying on the default it renders (PAGE-TEMPLATES.md §4.6)
    private function slotted(array $rows): array
    {
        foreach ($rows as $i => $row) {
            if (TemplateSlots::parse($row['raw'] ?? null) !== null) {
                $this->slots ??= new TemplateSlots(function (string $uid): ?Template {
                    foreach ($this->templates === null ? [] : ($this->templates)() as $template) {
                        if ($template->uid === $uid) {
                            return $template;
                        }
                    }

                    return null;
                });
                $rows[$i]['raw'] = $this->slots->presetOf($row['raw']);
            }
        }

        return $rows;
    }

    // Pre:  $elements maps id => {type, draftId, revisionId, trashed, ownerId} for $id and its owners
    // Post: returns ['type' => entry|draft|revision|global, 'rootId' => int] for the value held by element
    //       $id: revision when an element of its owner chain is a revision, else draft when one is a draft,
    //       else global when the chain's root is a global set, else entry; null when an element of the
    //       chain is trashed or missing, or the chain loops
    public static function classify(int $id, array $elements): ?array
    {
        $revision = false;
        $draft = false;
        $seen = [];
        $current = $id;
        while (true) {
            $element = $elements[$current] ?? null;
            if ($element === null || isset($seen[$current]) || !empty($element['trashed'])) {
                return null;
            }
            $seen[$current] = true;
            $revision = $revision || !empty($element['revisionId']);
            $draft = $draft || !empty($element['draftId']);
            $owner = $element['ownerId'] ?? null;
            if ($owner === null) {
                break;
            }
            $current = (int) $owner;
        }

        $root = $elements[$current];
        $type = match (true) {
            $revision => self::TYPE_REVISION,
            $draft => self::TYPE_DRAFT,
            ($root['type'] ?? null) === GlobalSet::class => self::TYPE_GLOBAL,
            default => self::TYPE_ENTRY,
        };

        return ['type' => $type, 'rootId' => $current];
    }

    // Pre:  $usage is blocking()
    // Post: returns the in_use message: who still uses the preset, counted by kind (content values by
    //       type, the content values that rely on it as the default, presets that use it through a ref or
    //       refs, presets that use it as the default style, each preset counted once per kind, and page
    //       templates, each named), then what to do: change the direct users to another preset ('it' for one), and
    //       make another preset of the component the default for the users that rely on the default
    public static function inUseMessage(Preset $preset, array $usage): string
    {
        $counts = [];
        $relying = 0;
        foreach ($usage['content'] ?? [] as $item) {
            if (($item['type'] ?? null) === self::TYPE_REVISION) {
                continue;
            }
            if (($item['via'] ?? null) === self::VIA_DEFAULT) {
                $relying++;
            } else {
                $counts[$item['type']] = ($counts[$item['type']] ?? 0) + 1;
            }
        }
        $parts = self::valueParts($counts);
        if ($relying > 0) {
            $parts[] = $relying . ' value' . ($relying === 1 ? '' : 's') . ' relying on the default';
        }
        $direct = [];
        $implicit = [];
        foreach ($usage['presets'] ?? [] as $item) {
            if (($item['via'] ?? null) === self::VIA_DEFAULT) {
                $implicit[$item['uid']] = true;
            } else {
                $direct[$item['uid']] = true;
            }
        }
        if ($direct !== []) {
            $parts[] = count($direct) . ' preset' . (count($direct) === 1 ? '' : 's');
        }
        if ($implicit !== []) {
            $parts[] = count($implicit) . ' preset' . (count($implicit) === 1 ? '' : 's') . ' as the default style';
        }
        $templates = array_map(static fn (array $item): string => '“' . $item['name'] . '”', $usage['templates'] ?? []);
        if ($templates !== []) {
            $parts[] = (count($templates) === 1 ? 'the page template ' : 'the page templates ') . implode(', ', $templates);
        }

        $actions = [];
        $users = array_sum($counts) + count($direct) + count($templates);
        if ($users > 0) {
            $actions[] = 'change ' . ($users === 1 ? 'it' : 'them') . ' to another preset';
        }
        if ($implicit !== [] || $relying > 0) {
            $actions[] = "make another {$preset->component} preset the default";
        }

        return "The {$preset->component} preset “{$preset->name}” is still used by " . implode(', ', $parts) . '. ' . ucfirst(implode(' and ', $actions)) . ' first.';
    }

    // Pre:  $content holds a content item that is not a revision (ofComponent()'s, as blocking() reads it)
    // Post: returns the message of a removal refused while $component is in the content: its values counted by type,
    //       revisions left out, then what to do: remove that content or move it to another component, and delete a
    //       global set of it in Settings › Globals
    public static function componentInUseMessage(string $component, array $content): string
    {
        $counts = [];
        foreach ($content as $item) {
            if (($item['type'] ?? null) !== self::TYPE_REVISION) {
                $counts[$item['type']] = ($counts[$item['type']] ?? 0) + 1;
            }
        }

        return "The component {$component} is still in the content: " . implode(', ', self::valueParts($counts))
            . '. Remove that content, or move it to another component, first.'
            . (isset($counts[self::TYPE_GLOBAL]) ? ' Delete its global set in Settings › Globals.' : '');
    }

    // Pre:  $counts is content type => how many values
    // Post: returns them as phrases in the order entries, globals, drafts: '1 entry value', '2 global values'
    private static function valueParts(array $counts): array
    {
        $parts = [];
        foreach ([self::TYPE_ENTRY => 'entry value', self::TYPE_GLOBAL => 'global value', self::TYPE_DRAFT => 'draft value'] as $type => $label) {
            if (isset($counts[$type])) {
                $parts[] = $counts[$type] . ' ' . $label . ($counts[$type] === 1 ? '' : 's');
            }
        }

        return $parts;
    }

    // Pre:  none
    // Post: returns the content items of of() that select $preset: the values under its component's
    //       placements that match() its uid, a place the current user may not view without its ids (shown())
    private function contentUsers(Preset $preset): array
    {
        $placements = ($this->placements)($preset->component);
        if ($placements === []) {
            return [];
        }
        $matched = array_values(array_filter(
            $this->slotted(($this->values)(array_keys($placements))),
            static fn (array $row): bool => self::matches($row['raw'] ?? null, $preset->uid),
        ));

        return self::shown($this->items($matched, $placements, null));
    }

    // Pre:  $presets are the stored presets as the caller sees them (after a pending write, for ofDefault())
    // Post: returns the content items (via 'default') of every placement of $component's PresetFields whose
    //       value relies() on the default against the uids of $component's $presets; revisions are left out, and
    //       the ids of a place the current user may not view (shown())
    private function defaultContent(string $component, array $presets): array
    {
        $placements = ($this->placements)($component);
        if ($placements === []) {
            return [];
        }
        $uids = [];
        foreach ($presets as $preset) {
            if ($preset->component === $component) {
                $uids[strtolower($preset->uid)] = true;
            }
        }
        $layouts = array_map(static fn (array $placement): int => (int) ($placement['layout'] ?? 0), $placements);
        $relying = array_values(array_filter(
            $this->slotted(($this->layoutValues)($layouts)),
            static fn (array $row): bool => self::relies($row['raw'] ?? null, $uids),
        ));

        return self::shown(array_values(array_filter(
            $this->items($relying, $placements, self::VIA_DEFAULT),
            static fn (array $item): bool => $item['type'] !== self::TYPE_REVISION,
        )));
    }

    // Pre:  $items are items()' content items
    // Post: returns them in their order, an item the current user may not view (hidden) without elementId and
    //       rootId: a place the person may not view is counted, never named (SECURITY-PATTERNS §12)
    private static function shown(array $items): array
    {
        return array_map(static fn (array $item): array => $item['hidden'] ? array_diff_key($item, ['elementId' => true, 'rootId' => true]) : $item, $items);
    }

    // Pre:  $rows are $values() or $layoutValues() rows; $placements is $placements()' result for their
    //       component
    // Post: returns one content item per row whose owner chain classifies (one per element, site and
    //       placement), {elementId, siteId, title, cpEditUrl, type, field, fieldName, rootId} plus via when
    //       $via is given, ordered entry, global, draft, revision, then by title and ids; each root element
    //       is described once per site
    private function items(array $rows, array $placements, ?string $via): array
    {
        $described = [];

        return $this->itemsWith($rows, $placements, $via, null, $described);
    }

    // Pre:  $rows are $values() or $layoutValues() rows; $placements is $placements()' result for their
    //       component; $preloadedElements, when given, already holds the owner chains for $rows;
    //       $described caches rootId:siteId => describe result across calls
    // Post: as items(), batching unseen root descriptions through $describeMany when provided
    private function itemsWith(array $rows, array $placements, ?string $via, ?array $preloadedElements, array &$described): array
    {
        if ($rows === []) {
            return [];
        }
        $elements = $preloadedElements ?? $this->ownerChains(array_map(static fn (array $row): int => (int) $row['elementId'], $rows));
        if ($this->describeMany !== null) {
            $this->populateDescribed($rows, $elements, $described);
        }
        $items = [];
        foreach ($rows as $row) {
            $class = self::classify((int) $row['elementId'], $elements);
            if ($class === null) {
                continue;
            }
            $key = $row['elementId'] . ':' . $row['siteId'] . ':' . $row['layoutElementUid'];
            if (isset($items[$key])) {
                continue;
            }
            $root = $class['rootId'] . ':' . $row['siteId'];
            $described[$root] ??= ($this->describe)($class['rootId'], (int) $row['siteId']);
            $placement = $placements[$row['layoutElementUid']] ?? [];
            $field = (string) ($placement['field'] ?? '');
            $item = [
                'elementId' => (int) $row['elementId'],
                'siteId' => (int) $row['siteId'],
                'title' => $described[$root]['title'] ?? null,
                'cpEditUrl' => $described[$root]['cpEditUrl'] ?? null,
                'hidden' => (bool) ($described[$root]['hidden'] ?? false),
                'type' => $class['type'],
                'field' => $field,
                'fieldName' => (string) ($placement['name'] ?? '') !== '' ? (string) $placement['name'] : $field,
                'rootId' => $class['rootId'],
            ];
            $items[$key] = $via === null ? $item : $item + ['via' => $via];
        }

        $items = array_values($items);
        usort($items, static fn (array $a, array $b): int => [self::TYPE_ORDER[$a['type']], (string) $a['title'], $a['elementId'], $a['siteId']]
            <=> [self::TYPE_ORDER[$b['type']], (string) $b['title'], $b['elementId'], $b['siteId']]);

        return $items;
    }

    // Pre:  $this->describeMany is not null; $elements holds owner chains for $rows
    // Post: fills $described with any unseen rootId:siteId pairs from $rows in a single $describeMany call
    private function populateDescribed(array $rows, array $elements, array &$described): void
    {
        $missing = [];
        foreach ($rows as $row) {
            $class = self::classify((int) $row['elementId'], $elements);
            if ($class === null) {
                continue;
            }
            $key = $class['rootId'] . ':' . (int) $row['siteId'];
            if (!array_key_exists($key, $described) && !isset($missing[$key])) {
                $missing[$key] = ['rootId' => $class['rootId'], 'siteId' => (int) $row['siteId']];
            }
        }
        if ($missing === [] || $this->describeMany === null) {
            return;
        }
        $batch = ($this->describeMany)(array_values($missing), $elements);
        foreach ($missing as $key => $_) {
            $described[$key] = $batch[$key] ?? ['title' => null, 'cpEditUrl' => null];
        }
    }

    // Pre:  Craft is bootstrapped
    // Post: returns {title, cpEditUrl, hidden?} for $element with the same view rule as describe()
    private static function describeElement(?ElementInterface $element, ?User $user): array
    {
        if ($element === null) {
            return ['title' => null, 'cpEditUrl' => null];
        }
        // A place the person may not view is counted, never named (SECURITY-PATTERNS §12: the rule in the lookup).
        if ($user !== null && !Craft::$app->getElements()->canView($element, $user)) {
            return ['title' => null, 'cpEditUrl' => null, 'hidden' => true];
        }
        $title = $element instanceof GlobalSet ? $element->name : $element->title;
        if (($title === null || $title === '') && $element instanceof Entry) {
            $title = $element->getSection()?->name;
        }

        return ['title' => $title !== null && $title !== '' ? (string) $title : (string) $element, 'cpEditUrl' => $element->getCpEditUrl()];
    }

    // Pre:  Craft is bootstrapped; $requests holds [{rootId, siteId}]; $elements maps id => {type, ...}
    // Post: returns "rootId:siteId" => describeElement() result using one query per (element class, siteId)
    //       plus one fallback site('*') query per class for any missing ids
    private static function craftDescribeMany(array $requests, array $elements): array
    {
        $byGroup = [];
        foreach ($requests as $request) {
            $rootId = (int) $request['rootId'];
            $siteId = (int) $request['siteId'];
            $type = (string) ($elements[$rootId]['type'] ?? '');
            if ($type === '' || !class_exists($type)) {
                continue;
            }
            $byGroup[$type][$siteId][$rootId] = true;
        }
        $user = Craft::$app->getUser()->getIdentity();
        $result = [];
        $missingByType = [];
        foreach ($byGroup as $type => $sites) {
            foreach ($sites as $siteId => $idMap) {
                $ids = array_keys($idMap);
                $found = [];
                /** @var class-string<ElementInterface> $elementClass */
                $elementClass = $type;
                foreach ($elementClass::find()->id($ids)->siteId($siteId)->drafts(null)->provisionalDrafts(null)->status(null)->all() as $element) {
                    if ($element instanceof ElementInterface && $element->id !== null) {
                        $found[(int) $element->id] = $element;
                    }
                }
                foreach ($ids as $id) {
                    $key = $id . ':' . $siteId;
                    if (isset($found[$id])) {
                        $result[$key] = self::describeElement($found[$id], $user);
                    } else {
                        $missingByType[$type][$id][] = $siteId;
                    }
                }
            }
        }
        foreach ($missingByType as $type => $idSites) {
            $found = [];
            /** @var class-string<ElementInterface> $elementClass */
            $elementClass = $type;
            foreach ($elementClass::find()->id(array_keys($idSites))->drafts(null)->provisionalDrafts(null)->status(null)->site('*')->all() as $element) {
                if ($element instanceof ElementInterface && $element->id !== null && !isset($found[(int) $element->id])) {
                    $found[(int) $element->id] = $element;
                }
            }
            foreach ($idSites as $id => $siteIds) {
                $described = self::describeElement($found[$id] ?? null, $user);
                foreach ($siteIds as $siteId) {
                    $result[$id . ':' . $siteId] = $described;
                }
            }
        }
        foreach ($requests as $request) {
            $key = (int) $request['rootId'] . ':' . (int) $request['siteId'];
            $result[$key] ??= ['title' => null, 'cpEditUrl' => null];
        }

        return $result;
    }

    // Pre:  none
    // Post: returns the $elements() data of $ids and of every owner up their chains (each id read once)
    private function ownerChains(array $ids): array
    {
        $known = [];
        $pending = array_values(array_unique($ids));
        while ($pending !== []) {
            $found = ($this->elements)($pending);
            $next = [];
            foreach ($pending as $id) {
                $known[$id] = $found[$id] ?? null;
                $owner = $found[$id]['ownerId'] ?? null;
                if ($owner !== null && !array_key_exists((int) $owner, $known)) {
                    $next[(int) $owner] = true;
                }
            }
            $pending = array_keys($next);
        }

        return array_filter($known, static fn (?array $element): bool => $element !== null);
    }

    // Pre:  Craft is bootstrapped and the plugin is installed
    // Post: returns layout element uid => {field, name, layout} for $component: every field layout element
    //       whose field is a PresetField of the component, with the field's handle, its label in that layout
    //       (the field's name unless the layout overrides it) and the layout's id
    public static function craftPlacements(string $component): array
    {
        $placements = [];
        foreach (Craft::$app->getFields()->getAllLayouts() as $layout) {
            foreach ($layout->getCustomFieldElements() as $element) {
                try {
                    $field = $element->getField();
                } catch (\Throwable) {
                    continue;
                }
                if ($field instanceof PresetField && $field->component === $component && is_string($element->uid) && $element->uid !== '' && $layout->id !== null) {
                    try {
                        $name = (string) ($element->label() ?? $field->name);
                    } catch (\Throwable) {
                        $name = (string) $field->name;
                    }
                    $placements[$element->uid] = ['field' => (string) $field->handle, 'name' => $name, 'layout' => (int) $layout->id];
                }
            }
        }

        return $placements;
    }

    // Pre:  Craft is bootstrapped; $layoutUids are field layout element uids, $listFieldUids Matrix field uids,
    //       $entryTypeUids entry type uids
    // Post: returns where content would be lost (Structure mode's content guard, docs/specs/STRUCTURE-MODE.md §4.5): one
    //       {elementId, kind: entry|draft|global, title, cpUrl} per root element (a page, a draft, a global set) holding a
    //       non-empty value under one of the layout uids, a nested entry of one of the Matrix fields, or an entry of one
    //       of the entry types wherever it is used (deleting an entry type trashes them all), revisions and trashed
    //       elements left out; at most $limit, in the order found
    public static function contentHolders(array $layoutUids, array $listFieldUids, array $entryTypeUids = [], int $limit = 20): array
    {
        $ids = [];
        foreach (self::craftValues($layoutUids) as $row) {
            if ($row['raw'] !== null && $row['raw'] !== '' && $row['raw'] !== []) {
                $ids[] = $row['elementId'];
            }
        }
        $fieldIds = [];
        foreach ($listFieldUids as $uid) {
            $field = is_string($uid) ? Craft::$app->getFields()->getFieldByUid($uid) : null;
            if ($field !== null) {
                $fieldIds[] = (int) $field->id;
            }
        }
        if ($fieldIds !== []) {
            foreach ((new Query())->select(['id'])->from([Table::ENTRIES])->where(['fieldId' => $fieldIds])->column() as $id) {
                $ids[] = (int) $id;
            }
        }
        $typeIds = [];
        foreach ($entryTypeUids as $uid) {
            $type = is_string($uid) ? Craft::$app->getEntries()->getEntryTypeByUid($uid) : null;
            if ($type !== null) {
                $typeIds[] = (int) $type->id;
            }
        }
        if ($typeIds !== []) {
            foreach ((new Query())->select(['id'])->from([Table::ENTRIES])->where(['typeId' => $typeIds])->column() as $id) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_values(array_unique($ids));
        $elements = [];
        for ($pending = $ids; $pending !== [];) {
            $loaded = self::craftElements($pending);
            $elements += $loaded;
            $pending = array_values(array_diff(array_filter(array_column($loaded, 'ownerId')), array_keys($elements)));
        }
        $user = Craft::$app->getUser()->getIdentity();
        $canView = $user === null
            ? (Craft::$app->getRequest()->getIsConsoleRequest() ? static fn (): bool => true : static fn (): bool => false)
            : static fn (object $element): bool => $element instanceof ElementInterface && Craft::$app->getElements()->canView($element, $user);
        $ordered = [];
        $byType = [];
        foreach ($ids as $id) {
            $class = self::classify($id, $elements);
            if ($class === null || $class['type'] === self::TYPE_REVISION || isset($ordered[$class['rootId']])) {
                continue;
            }
            $type = (string) $elements[$class['rootId']]['type'];
            $ordered[$class['rootId']] = ['rootId' => $class['rootId'], 'kind' => $class['type'], 'type' => $type];
            if (class_exists($type)) {
                $byType[$type][] = $class['rootId'];
            }
            if (count($ordered) >= $limit) {
                break;
            }
        }
        $loadedById = [];
        foreach ($byType as $type => $batchIds) {
            /** @var class-string<ElementInterface> $elementClass */
            $elementClass = $type;
            foreach ($elementClass::find()->id($batchIds)->drafts(null)->provisionalDrafts(null)->status(null)->site('*')->all() as $element) {
                if ($element instanceof ElementInterface && $element->id !== null && !isset($loadedById[(int) $element->id])) {
                    $loadedById[(int) $element->id] = $element;
                }
            }
        }
        $places = [];
        foreach ($ordered as $entry) {
            $places[] = self::holderPlace($loadedById[$entry['rootId']] ?? null, $entry['rootId'], $entry['kind'], $canView);
        }

        return $places;
    }

    // Pre:  $element is the loaded root element (or null); $rootId is its element id; $kind is entry|draft|global;
    //       $canView(element) returns whether the current user may view it
    // Post: returns {elementId, kind, title, cpUrl} for contentHolders(): when the user may not view $element (or it
    //       did not load), returns null elementId/cpUrl and a generic title so the guard still blocks without leaking
    //       the hidden element's id, title or CP URL (SECURITY-PATTERNS §12)
    public static function holderPlace(?object $element, int $rootId, string $kind, ?\Closure $canView = null): array
    {
        if ($canView === null) {
            $user = Craft::$app->getUser()->getIdentity();
            $canView = $user === null
                ? (Craft::$app->getRequest()->getIsConsoleRequest() ? static fn (): bool => true : static fn (): bool => false)
                : static fn (object $el): bool => $el instanceof \craft\base\ElementInterface && Craft::$app->getElements()->canView($el, $user);
        }
        if ($element === null || !$canView($element)) {
            return [
                'elementId' => null,
                'kind' => $kind,
                'title' => 'A place you can’t view',
                'cpUrl' => null,
            ];
        }
        $title = (string) ($element->title ?? '');
        $cpUrl = method_exists($element, 'getCpEditUrl') ? $element->getCpEditUrl() : null;

        return [
            'elementId' => $rootId,
            'kind' => $kind,
            'title' => $title !== '' ? $title : "#{$rootId}",
            'cpUrl' => $cpUrl,
        ];
    }

    // Pre:  Craft is bootstrapped; $uids are layout element uids (UUIDs)
    // Post: returns the stored values under those keys, as [{elementId, siteId, layoutElementUid, raw}]
    public static function craftValues(array $uids): array
    {
        $db = Craft::$app->getDb();
        $rows = [];
        foreach ($uids as $uid) {
            if (!is_string($uid) || preg_match('/^[0-9a-f-]{36}$/i', $uid) !== 1) {
                continue;
            }
            $query = (new Query())->select(['es.elementId', 'es.siteId'])->from(['es' => Table::ELEMENTS_SITES]);
            if ($db->getIsPgsql()) {
                $query->addSelect(['raw' => new \yii\db\Expression('([[es.content]] -> :key)::text', [':key' => $uid])])
                    ->where(new \yii\db\Expression('jsonb_exists([[es.content]]::jsonb, :haskey)', [':haskey' => $uid]));
            } else {
                $path = '$."' . $uid . '"';
                $query->addSelect(['raw' => new \yii\db\Expression('JSON_EXTRACT([[es.content]], :extractPath)', [':extractPath' => $path])])
                    ->where(new \yii\db\Expression("JSON_CONTAINS_PATH([[es.content]], 'one', :containsPath)", [':containsPath' => $path]));
            }
            foreach ($query->all() as $row) {
                $rows[] = [
                    'elementId' => (int) $row['elementId'],
                    'siteId' => (int) $row['siteId'],
                    'layoutElementUid' => $uid,
                    'raw' => $row['raw'] === null ? null : json_decode((string) $row['raw'], true),
                ];
            }
        }

        return $rows;
    }

    // Pre:  Craft is bootstrapped; $placements maps layout element uids (UUIDs) => field layout ids
    // Post: returns one {elementId, siteId, layoutElementUid, raw} per elements_sites row of every element
    //       with that field layout (elements.fieldLayoutId, which Craft writes on every save) that is not
    //       trashed and is no revision: raw is the decoded value under the key, null when the key is missing
    //       (Craft stores an empty PresetField as no key) or the row has no content
    private static function craftLayoutValues(array $placements): array
    {
        $db = Craft::$app->getDb();
        $rows = [];
        foreach ($placements as $uid => $layoutId) {
            if (!is_string($uid) || preg_match('/^[0-9a-f-]{36}$/i', $uid) !== 1 || (int) $layoutId <= 0) {
                continue;
            }
            $query = (new Query())
                ->select(['es.elementId', 'es.siteId'])
                ->from(['es' => Table::ELEMENTS_SITES])
                ->innerJoin(['e' => Table::ELEMENTS], '[[e.id]] = [[es.elementId]]')
                ->where(['e.fieldLayoutId' => (int) $layoutId, 'e.dateDeleted' => null, 'e.revisionId' => null]);
            if ($db->getIsPgsql()) {
                $query->addSelect(['raw' => new \yii\db\Expression('([[es.content]] -> :key)::text', [':key' => $uid])]);
            } else {
                $query->addSelect(['raw' => new \yii\db\Expression('JSON_EXTRACT([[es.content]], :extractPath)', [':extractPath' => '$."' . $uid . '"'])]);
            }
            foreach ($query->all() as $row) {
                $rows[] = [
                    'elementId' => (int) $row['elementId'],
                    'siteId' => (int) $row['siteId'],
                    'layoutElementUid' => $uid,
                    'raw' => $row['raw'] === null ? null : json_decode((string) $row['raw'], true),
                ];
            }
        }

        return $rows;
    }

    // Pre:  Craft is bootstrapped
    // Post: returns id => {type, draftId, revisionId, trashed, ownerId} for the ids that have an elements
    //       row; ownerId is the entries or contentblocks primaryOwnerId, or null
    private static function craftElements(array $ids): array
    {
        $elements = [];
        $rows = (new Query())
            ->select(['id', 'type', 'draftId', 'revisionId', 'dateDeleted'])
            ->from([Table::ELEMENTS])
            ->where(['id' => $ids])
            ->all();
        foreach ($rows as $row) {
            $elements[(int) $row['id']] = [
                'type' => (string) $row['type'],
                'draftId' => $row['draftId'] !== null ? (int) $row['draftId'] : null,
                'revisionId' => $row['revisionId'] !== null ? (int) $row['revisionId'] : null,
                'trashed' => $row['dateDeleted'] !== null,
                'ownerId' => null,
            ];
        }
        foreach ([Table::ENTRIES, Table::CONTENTBLOCKS] as $table) {
            if (!Craft::$app->getDb()->tableExists($table)) {
                continue;
            }
            $owners = (new Query())
                ->select(['id', 'primaryOwnerId'])
                ->from([$table])
                ->where(['id' => array_keys($elements)])
                ->andWhere(['not', ['primaryOwnerId' => null]])
                ->all();
            foreach ($owners as $row) {
                $elements[(int) $row['id']]['ownerId'] = (int) $row['primaryOwnerId'];
            }
        }

        return $elements;
    }
}
