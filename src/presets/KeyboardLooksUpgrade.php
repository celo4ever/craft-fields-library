<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\controls\KeyboardLooks;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;

/**
 * The keyboard looks of a stored preset (the motion standard's focus and press, WCAG 2.4.7), by KeyboardLooks told
 * what its component's manifest says each node is. apply() is the rule the shipped presets are written by;
 * presets/keyboard-looks gives the same looks to the presets presets/install leaves (a site's own, and the shipped
 * ones it edited) through run(), only where they set nothing: a value a person stored stays where it is, and a node
 * that draws a focus ring of its own keeps it. It replaces only the rings the library itself wrote, value for value:
 * the box-shadow ring before 1.10.0 (TemplateLooksUpgrade, AnimationSlotsUpgrade, the shipped presets of then), which
 * a system's high-contrast mode drops, and on a control over media the Brand's ring 1.10.0 to 1.11.0 started it with;
 * no single ink of either holds on a photo. A preset of a component imported from Figma before the importer gave its
 * controls over a video the media ring is left for a rebuild (rebuild()), which gives it: until then this rule would
 * take those controls for plain ones and give them the Brand's ring where the package declares none (undeclared()),
 * and presets/install would store again a package's preset that holds none (ringless()).
 *
 * @internal
 */
final class KeyboardLooksUpgrade
{
    // What a preset of the run is: it takes looks it lacked; it lacks none; an unedited shipped preset, which
    // presets/install updates; an import, which figma/keyboard-looks or importing it again updates; a preset of an
    // imported component whose package a rebuild must give the media ring first; a preset of a component or variant the
    // site no longer has; its save failed.
    public const ADDS = 'adds';

    public const COMPLETE = 'complete';

    public const SHIPPED = 'shipped';

    public const IMPORTED = 'imported';

    public const REBUILD = 'rebuild';

    public const UNKNOWN = 'unknown';

    public const ERROR = 'error';

    // The library's own focus ring before 1.10.0, each under Focus with outlineStyle none there: the only values it
    // ever wrote (TemplateLooksUpgrade's CAROUSEL_CONTROL, MARQUEE and controls.dotButton, AnimationSlotsUpgrade's pause).
    public const LEGACY_RINGS = ['0px_0px_0px_2px_#1199ff', '0px_0px_0px_3px_#1199ff', '0px_0px_0px_5px_#1199ff'];

    // The Brand's ring 1.10.0 to 1.11.0 gave a new preset's control over a photo, a video or a scene, and 1.11.0 an
    // import's, outside its box or inside it, as they wrote it: the media ring on the same side replaces it there.
    // Frozen here, since Registry::FOCUS_RING may change.
    public const ACCENT_RINGS = [
        'outside' => ['outlineStyle' => 'solid', 'outlineWidth' => 'medium', 'outlineInset' => 'out-medium', 'outlineColor' => 'ink-accent'],
        'inside' => ['outlineStyle' => 'solid', 'outlineWidth' => 'medium', 'outlineInset' => 'medium', 'outlineColor' => 'ink-accent'],
    ];

    // Pre:  $settings are settings of $definition's $variant
    // Post: returns them with KeyboardLooks::apply() on each node of the variant in its order, told facts() of it: the
    //       shipped presets' rule, which writes its ring and press over a node's own and drops a box shadow ring
    public static function apply(Registry $registry, ComponentDefinition $definition, string $variant, array $settings): array
    {
        $tree = self::tree($definition, $variant, $settings);
        foreach ($definition->nodes($variant) as $node) {
            $id = $node['id'];
            $facts = self::facts($definition, $variant, $settings, $node, $tree);
            $own = $settings['nodes'][$id] ?? [];
            [$style, $refs] = KeyboardLooks::apply($registry, $own['style'] ?? [], $own['stateRefs'] ?? [], $facts);
            if ($style !== []) {
                $settings['nodes'][$id]['style'] = $style;
            }
            if ($refs !== []) {
                $settings['nodes'][$id]['stateRefs'] = $refs;
            }
        }

        return $settings;
    }

    // Pre:  $settings are settings of $definition's $variant
    // Post: returns [$settings with the looks apply() gives that they lack, looks]: a value they hold is kept wherever
    //       it is and none is removed, but for a node's LEGACY_RINGS ring, or on a node over media its ACCENT_RINGS ring,
    //       which apply()'s ring replaces; a node whose
    //       own values draw a focus ring (any outline or box shadow value under the state its ring answers) keeps it and
    //       takes none; a style's root that keeps a ring of its own, or draws one under Focus over an image, takes none
    //       there either; a group the node does not allow is left out. looks lists, node by node in the variant's order,
    //       ['~', node, the old ring's values] for a replaced ring, ['+', node, group (or 'stateRefs'), state key,
    //       value] for each look added, ['=', node] for a node that keeps a ring of its own (one that is not the ring
    //       apply() writes there)
    public static function lacking(Registry $registry, ComponentDefinition $definition, string $variant, array $settings): array
    {
        $looks = [];
        $tree = self::tree($definition, $variant, $settings);
        foreach ($definition->nodes($variant) as $node) {
            $id = $node['id'];
            $facts = self::facts($definition, $variant, $settings, $node, $tree);
            $own = $settings['nodes'][$id] ?? [];
            $style = $own['style'] ?? [];
            $refs = $own['stateRefs'] ?? [];
            $state = ($facts['focusable'] && !$facts['styled']) ? 'focus' : ((!$facts['focusable'] && $facts['option']) ? 'optionFocus' : null);
            $accent = $state === 'focus' && $facts['media'] ? self::heldRing($registry, $style, self::ACCENT_RINGS) : null;
            $old = $state === 'focus' ? (self::legacyRing($registry, $style) ?? ($accent === null ? null : implode(' ', self::ACCENT_RINGS[$accent]))) : null;
            if ($old !== null) {
                $looks[] = ['~', $id, $old];
                foreach ([...Registry::FOCUS_RING_GROUPS, 'boxShadow'] as $group) {
                    $style = self::without($style, $group, 'focus');
                }
            }
            $ringed = $state !== null && self::ringed($registry, $style, $state);
            $kept = $ringed && self::ringOf($registry, $style, $state) !== self::ringOf($registry, KeyboardLooks::apply($registry, [], [], $facts)[0], $state);
            // A ring of its own is a design, which the ring over an image would contradict.
            $mediaRinged = $kept || self::ringed($registry, $style, Registry::MEDIA_FOCUS);
            [$looked, $lookedRefs] = KeyboardLooks::apply($registry, $style, $refs, $facts);
            $allowed = $definition->allowedGroups($variant, $id) ?? [];
            foreach ($looked as $group => $value) {
                if (!in_array($group, $allowed, true)) {
                    continue;
                }
                foreach (is_array($value) ? $value : ['base' => $value] as $key => $at) {
                    $map = self::map($style[$group] ?? null);
                    $ringGroup = $group === 'boxShadow' || in_array($group, Registry::FOCUS_RING_GROUPS, true);
                    $keyState = $registry->stateOf((string) $key);
                    if (isset($map[$key]) || ($ringGroup && (($ringed && $keyState === $state) || ($mediaRinged && $keyState === Registry::MEDIA_FOCUS)))) {
                        continue;
                    }
                    $map[$key] = $at;
                    $style[$group] = array_keys($map) === ['base'] ? $map['base'] : $map;
                    $looks[] = ['+', $id, (string) $group, (string) $key, (string) $at];
                }
            }
            foreach ($lookedRefs as $key => $uid) {
                if (!isset($refs[$key])) {
                    $refs[$key] = $uid;
                    $looks[] = ['+', $id, 'stateRefs', (string) $key, (string) $uid];
                }
            }
            if ($kept) {
                $looks[] = ['=', $id];
            }
            if ($style !== ($own['style'] ?? [])) {
                $own['style'] = $style;
                if ($style === []) {
                    unset($own['style']);
                }
            }
            if ($refs !== ($own['stateRefs'] ?? [])) {
                $own['stateRefs'] = $refs;
            }
            if ($own !== ($settings['nodes'][$id] ?? [])) {
                $settings['nodes'][$id] = $own;
            }
        }

        return [$settings, $looks];
    }

    // Pre:  $settings are settings of $definition's $variant
    // Post: returns [$settings with the media ring on each control over media its manifest declares
    //       (Registry::MEDIA_RING_NAMES) that a style preset does not dress, on the side facts() reads for it (inside
    //       where its manifest declares the ring inside, as an import does where a box would cut it): in place of the
    //       ACCENT_RINGS ring it holds exactly under Focus, or of the media ring it holds exactly on the other side, or
    //       where it holds no ring (ringless()), looks]; nothing else is added or removed. looks lists, node by node in
    //       the variant's order, ['~', node, the old ring's values] for a replaced or moved ring, ['+', node, group,
    //       'focus', value] for each value of a ring given where there was none and ['=', node] for a node whose own
    //       ring is none of them (figma/keyboard-looks on an import, ImportRings)
    public static function mediaRings(Registry $registry, ComponentDefinition $definition, string $variant, array $settings): array
    {
        $looks = [];
        $media = array_map(static fn (array $ring): array => self::ringOf($registry, array_map(static fn (string $value): array => ['focus' => $value], $ring), 'focus'), Registry::MEDIA_RING);
        $tree = self::tree($definition, $variant, $settings);
        foreach ($definition->nodes($variant) as $node) {
            $id = $node['id'];
            $style = $settings['nodes'][$id]['style'] ?? [];
            if (!self::mediaControl($node, $settings)) {
                continue;
            }
            $side = self::facts($definition, $variant, $settings, $node, $tree)['inside'] ? 'inside' : 'outside';
            $accent = self::heldRing($registry, $style, self::ACCENT_RINGS);
            $other = self::heldRing($registry, $style, Registry::MEDIA_RING);
            if ($accent !== null || ($other !== null && $other !== $side)) {
                $looks[] = ['~', $id, implode(' ', $accent !== null ? self::ACCENT_RINGS[$accent] : Registry::MEDIA_RING[$other])];
                foreach ([...Registry::FOCUS_RING_GROUPS, 'boxShadow'] as $group) {
                    $style = self::without($style, $group, 'focus');
                }
                foreach (Registry::MEDIA_RING[$side] as $group => $value) {
                    $style[$group] = ['focus' => $value] + self::map($style[$group] ?? null);
                }
                $settings['nodes'][$id]['style'] = $style;
            } elseif (!self::ringed($registry, $style, 'focus')) {
                foreach (Registry::MEDIA_RING[$side] as $group => $value) {
                    $looks[] = ['+', $id, $group, 'focus', $value];
                    $style[$group] = ['focus' => $value] + self::map($style[$group] ?? null);
                }
                $settings['nodes'][$id]['style'] = $style;
            } elseif (!in_array(self::ringOf($registry, $style, 'focus'), $media, true)) {
                $looks[] = ['=', $id];
            }
        }

        return [$settings, $looks];
    }

    // Pre:  $manager holds the site's presets; $imports are the handles of the site's components imported from Figma
    //       (ImportCatalog::handles())
    // Post: returns {readOnly, items}. readOnly: a run that is not $dryRun while the manager cannot edit, and then items
    //       is [] and nothing is written. items: one per stored preset, in the manager's order, each {uid, component,
    //       handle, name, status, looks, errors}:
    //       - IMPORTED for an import;
    //       - REBUILD for any other preset of a component of $imports that rebuild() holds, shipped by its package,
    //         edited or made by the site;
    //       - SHIPPED for a shipped preset as it was installed (isModified() false);
    //       each left as it is;
    //       - UNKNOWN for a preset whose component or variant the site no longer has, left as it is;
    //       - ADDS with lacking()'s looks when it adds one, saved through PresetManager::save() unless $dryRun (its
    //         shippedHash kept, so an edited shipped preset stays edited);
    //       - COMPLETE when it adds none (its kept rings listed), and it is not saved;
    //       - ERROR with the messages of a save that failed
    public static function run(PresetManager $manager, bool $dryRun, array $imports): array
    {
        if (!$dryRun && !$manager->canEdit()) {
            return ['readOnly' => true, 'items' => []];
        }
        $catalog = $manager->catalog();
        $items = [];
        foreach ($manager->all() as $preset) {
            $item = ['uid' => $preset->uid, 'component' => $preset->component, 'handle' => $preset->handle, 'name' => $preset->name, 'status' => self::COMPLETE, 'looks' => [], 'errors' => []];
            $view = $catalog->component($preset->component);
            if ($preset->source === Preset::SOURCE_IMPORT) {
                $items[] = ['status' => self::IMPORTED] + $item;
                continue;
            }
            if (in_array($preset->component, $imports, true) && $view !== null && $view->hasVariant($preset->variant) && self::rebuild($catalog->registry(), $view->definition(), $preset)) {
                $items[] = ['status' => self::REBUILD] + $item;
                continue;
            }
            if ($preset->isModified() === false) {
                $items[] = ['status' => self::SHIPPED] + $item;
                continue;
            }
            if ($view === null || !$view->hasVariant($preset->variant)) {
                $items[] = ['status' => self::UNKNOWN] + $item;
                continue;
            }
            [$settings, $looks] = self::lacking($catalog->registry(), $view->definition(), $preset->variant, $preset->settings);
            $item['looks'] = $looks;
            if (!in_array('+', array_column($looks, 0), true)) {
                $items[] = $item;
                continue;
            }
            $item['status'] = self::ADDS;
            $errors = [];
            if (!$dryRun) {
                $result = $manager->save($preset->with(['settings' => $settings]), "Give the “{$preset->name}” {$preset->component} preset the library's keyboard looks");
                $errors = $result->ok ? [] : array_map(static fn (array $error): string => (string) $error['message'], $result->errors);
            }
            $items[] = $errors === [] ? $item : ['status' => self::ERROR, 'errors' => $errors] + $item;
        }

        return ['readOnly' => false, 'items' => $items];
    }

    // Pre:  $items are run()'s, of a run that was not read-only
    // Post: returns the lines presets/keyboard-looks prints for them: each preset with what it is, then under it each
    //       ring it replaces (~), each look it takes (+) and each ring of its own it keeps (=), then the totals; the
    //       same lines for a dry run and the run that writes them
    public static function lines(array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $added = count(array_filter($item['looks'], static fn (array $look): bool => $look[0] === '+'));
            $lines[] = "  {$item['component']}/{$item['handle']}  “{$item['name']}”  {$item['uid']}  " . match ($item['status']) {
                self::ADDS => "takes {$added} keyboard look(s):",
                self::COMPLETE => 'has every keyboard look',
                self::SHIPPED => 'left as it is: presets/install updates it',
                self::IMPORTED => 'left as it is: an import, which figma/keyboard-looks or importing it again updates',
                self::REBUILD => "left as it is: its package was built before the importer gave its controls over a video the media ring. Rebuild it from its workspace with figma/plan {$item['component']} and figma/build {$item['component']}, install what the build lists, then run figma/keyboard-looks and this command again",
                self::UNKNOWN => 'left as it is: the site has no such component or variant',
                default => 'not saved: ' . implode(' ', $item['errors']),
            };
            foreach ($item['looks'] as $look) {
                $lines[] = '    ' . match ($look[0]) {
                    '~' => "~ {$look[1]}  replaces the library's old ring {$look[2]}",
                    '+' => "+ {$look[1]}  {$look[2]}  {$look[3]}  {$look[4]}",
                    default => "= {$look[1]}  keeps its own focus ring",
                };
            }
        }
        $count = static fn (string $status): int => count(array_filter($items, static fn (array $item): bool => $item['status'] === $status));
        $replacing = count(array_filter($items, static fn (array $item): bool => in_array($item['status'], [self::ADDS, self::ERROR], true) && in_array('~', array_column($item['looks'], 0), true)));
        $lines[] = "  {$count(self::ADDS)} take looks ({$replacing} replacing the library's old ring), {$count(self::COMPLETE)} have them, {$count(self::SHIPPED)} left to presets/install, "
            . $count(self::IMPORTED) . ' import' . ($count(self::IMPORTED) === 1 ? ' left as it is' : 's left as they are')
            . ($count(self::REBUILD) > 0 ? ", {$count(self::REBUILD)} to rebuild first" : '')
            . ($count(self::UNKNOWN) > 0 ? ", {$count(self::UNKNOWN)} with no such component" : '')
            . ($count(self::ERROR) > 0 ? ", {$count(self::ERROR)} not saved" : '');

        return $lines;
    }

    // Pre:  $variant is a variant of $definition
    // Post: returns whether a video of the variant (a node its editor block puts in the loop state, as the importer's
    //       video slot does) has a pause control, '<video>.pause', that declares no media ring: a package the importer
    //       built before its controls over a video declared one. A video the image fragment draws declares it itself.
    public static function undeclared(ComponentDefinition $definition, string $variant): bool
    {
        foreach ($definition->editor()['states']['loop'] ?? [] as $video) {
            $pause = $definition->node($variant, "{$video}.pause");
            if ($pause !== null && !isset(Registry::MEDIA_RING_NAMES[$pause['initial']['focusRing'] ?? ''])) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $settings are settings of $definition's $variant
    // Post: returns the ids of the variant's controls over media its manifest declares (Registry::MEDIA_RING_NAMES)
    //       and no style preset dresses whose $settings hold no focus ring at all (ringed()): the importer before
    //       1.12.0 stored none on the pause of a picture slot's video, which the image fragment itself declares
    public static function ringless(Registry $registry, ComponentDefinition $definition, string $variant, array $settings): array
    {
        $ids = [];
        foreach ($definition->nodes($variant) as $node) {
            if (self::mediaControl($node, $settings) && !self::ringed($registry, $settings['nodes'][$node['id']]['style'] ?? [], 'focus')) {
                $ids[] = $node['id'];
            }
        }

        return $ids;
    }

    // Pre:  $preset is a stored preset of a component imported from Figma whose definition is $definition, and of one
    //       of its variants
    // Post: returns whether only a rebuild of its package gives its controls over a video the media ring: the package
    //       declares none (undeclared()), or the preset is its package's as presets/install stored it and holds none on
    //       one (ringless()), which presets/install would store again as it is
    public static function rebuild(Registry $registry, ComponentDefinition $definition, Preset $preset): bool
    {
        return self::undeclared($definition, $preset->variant)
            || ($preset->source === Preset::SOURCE_DEFAULT && $preset->isModified() === false && self::ringless($registry, $definition, $preset->variant, $preset->settings) !== []);
    }

    // Pre:  $node is a node of a variant whose settings are $settings
    // Post: returns whether it is a control over media its manifest declares (Registry::MEDIA_RING_NAMES) that no
    //       style preset dresses, whose ring is then its own
    private static function mediaControl(array $node, array $settings): bool
    {
        $styled = ($node['styleRef'] ?? []) !== [] && (isset($settings['nodes'][$node['id']]['ref']) || ($node['defaultStyle'] ?? false));

        return isset(Registry::MEDIA_RING_NAMES[$node['initial']['focusRing'] ?? '']) && !$styled;
    }

    // Pre:  $settings are settings of $definition's $variant
    // Post: returns what holds for every node of the variant, by id keys: 'focusable', the nodes a visitor can focus;
    //       'holders', the nodes that hold one; 'scrolled', the nodes within a scroller (overflow auto or scroll at some
    //       breakpoint)
    private static function tree(ComponentDefinition $definition, string $variant, array $settings): array
    {
        $tree = ['focusable' => [], 'holders' => [], 'scrolled' => self::scrolled($definition->toArray()['variants'][$variant]['nodes'] ?? [], $settings, false)];
        foreach ($definition->nodes($variant) as $node) {
            if (Registry::takesControlState('focus', (string) $node['profile'], (string) $node['tag'], (bool) ($node['focusable'] ?? false))) {
                $tree['focusable'][$node['id']] = true;
                for ($parent = $node['parent']; $parent !== null; $parent = $definition->node($variant, $parent)['parent'] ?? null) {
                    $tree['holders'][$parent] = true;
                }
            }
        }

        return $tree;
    }

    // Pre:  $node is a node of $definition's $variant; $tree is tree()'s; $settings the settings as they stand when the
    //       node's turn comes, the nodes before it done
    // Post: returns what KeyboardLooks::apply() is told the node is: focusable, holding a focusable node, inside a
    //       scroller (its own overflow or an ancestor's), a dialog or a box that would cut a ring drawn outside it (its
    //       manifest's ring declared inside, as an import declares it there), dressed by a style preset (picked or by
    //       default), a form option, a button style's button, a button or link style's root, a control over media (its
    //       manifest's ring a Registry::MEDIA_RING_NAMES one); and, where its ring is outside and it fills a rounded box with no margin of
    //       its own, the box's corners
    private static function facts(ComponentDefinition $definition, string $variant, array $settings, array $node, array $tree): array
    {
        $id = $node['id'];
        $own = $settings['nodes'][$id] ?? [];
        $style = $own['style'] ?? [];
        $focusable = isset($tree['focusable'][$id]);
        $ring = (string) ($node['initial']['focusRing'] ?? '');
        $inside = isset($tree['scrolled'][$id]) || self::scrolls($style) || $node['tag'] === 'dialog' || (Registry::MEDIA_RING_NAMES[$ring] ?? $ring) === 'inside';

        return [
            'focusable' => $focusable,
            'holder' => isset($tree['holders'][$id]),
            'inside' => $inside,
            'styled' => ($node['styleRef'] ?? []) !== [] && (isset($own['ref']) || ($node['defaultStyle'] ?? false)),
            'option' => Registry::takesControlState('optionFocus', (string) $node['profile'], (string) $node['tag']),
            'press' => $definition->handle() === 'button-style' && $id === 'button',
            'styleRoot' => (Registry::STYLE_ROOTS[$definition->handle()] ?? null) === $id,
            'media' => isset(Registry::MEDIA_RING_NAMES[$ring]),
            // An element with no margin of its own, outside a scroller, fills the box around it that sets no padding.
            'corners' => $focusable && !$inside && self::sets($style, 'margin') === [] ? self::corners($definition, $variant, $settings, $node['parent']) : [],
        ];
    }

    // Pre:  $style is a node's style map
    // Post: returns its LEGACY_RINGS value when that is its box shadow under Focus, its outline style there is none and
    //       neither group holds another Focus key, nor any other outline group a Focus key; else null
    private static function legacyRing(Registry $registry, array $style): ?string
    {
        $shadow = self::map($style['boxShadow'] ?? null);
        $outline = self::map($style['outlineStyle'] ?? null);
        if (!in_array($shadow['focus'] ?? null, self::LEGACY_RINGS, true) || ($outline['focus'] ?? null) !== 'none') {
            return null;
        }
        $focusKeys = static fn (array $map): array => array_values(array_filter(array_keys($map), static fn (string|int $key): bool => $registry->stateOf((string) $key) === 'focus'));
        foreach (['outlineWidth', 'outlineInset', 'outlineColor'] as $group) {
            if ($focusKeys(self::map($style[$group] ?? null)) !== []) {
                return null;
            }
        }

        return $focusKeys($shadow) === ['focus'] && $focusKeys($outline) === ['focus'] ? $shadow['focus'] : null;
    }

    // Pre:  $style is a node's style map; $rings a ring's values by side, as ACCENT_RINGS and Registry::MEDIA_RING hold
    //       them
    // Post: returns the side of the $rings ring its outline groups and box shadow hold exactly under Focus, each its one
    //       Focus key, and nothing else there; else null
    private static function heldRing(Registry $registry, array $style, array $rings): ?string
    {
        $focus = [];
        foreach ([...Registry::FOCUS_RING_GROUPS, 'boxShadow'] as $group) {
            foreach (self::map($style[$group] ?? null) as $key => $value) {
                if ($registry->stateOf((string) $key) === 'focus') {
                    $focus[$group][$key] = $value;
                }
            }
        }
        foreach ($rings as $side => $ring) {
            if ($focus === array_map(static fn (string $value): array => ['focus' => $value], $ring)) {
                return $side;
            }
        }

        return null;
    }

    // Pre:  $style is a node's style map; $state the state its ring answers
    // Post: returns whether its values draw a ring there: an outline group or a box shadow holding a key of $state
    private static function ringed(Registry $registry, array $style, string $state): bool
    {
        foreach ([...Registry::FOCUS_RING_GROUPS, 'boxShadow'] as $group) {
            foreach (array_keys(self::map($style[$group] ?? null)) as $key) {
                if ($registry->stateOf((string) $key) === $state) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $style is a node's style map; $state the state its ring answers
    // Post: returns its ring's values there: group => [state key => value] for each outline group and box shadow key
    //       of $state, by group name
    private static function ringOf(Registry $registry, array $style, string $state): array
    {
        $ring = [];
        foreach ([...Registry::FOCUS_RING_GROUPS, 'boxShadow'] as $group) {
            foreach (self::map($style[$group] ?? null) as $key => $value) {
                if ($registry->stateOf((string) $key) === $state) {
                    $ring[$group][(string) $key] = $value;
                }
            }
        }
        ksort($ring);

        return $ring;
    }

    // Pre:  $style is a node's style map
    // Post: returns it without $group's value under $key, the group gone when that was its only value and a value
    //       left alone at 'base' as a plain value
    private static function without(array $style, string $group, string $key): array
    {
        $map = self::map($style[$group] ?? null);
        unset($map[$key]);
        if ($map === []) {
            unset($style[$group]);
        } else {
            $style[$group] = array_keys($map) === ['base'] ? $map['base'] : $map;
        }

        return $style;
    }

    // Pre:  $value is a group's stored value (a key, a style map or null)
    // Post: returns it as a style map: a plain value under 'base', none as []
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : ($value === null ? [] : ['base' => $value]);
    }

    // Pre:  $style is a node's style map; $prefix is padding, margin or borderRadius
    // Post: returns its groups of that kind that hold a value other than none or 0 at some breakpoint or state
    private static function sets(array $style, string $prefix): array
    {
        return array_filter($style, static fn (mixed $value, string|int $group): bool => str_starts_with((string) $group, $prefix) && array_diff((array) $value, ['none', '0']) !== [], ARRAY_FILTER_USE_BOTH);
    }

    // Pre:  $parent is the parent of a node of $variant (null at the root); $settings a preset's settings for it
    // Post: returns the radius groups of the nearest box around the node that has one, when that box sets no padding and
    //       no box between sets padding or margin; else []
    private static function corners(ComponentDefinition $definition, string $variant, array $settings, ?string $parent): array
    {
        for (; $parent !== null; $parent = $definition->node($variant, $parent)['parent'] ?? null) {
            $around = $settings['nodes'][$parent]['style'] ?? [];
            if (self::sets($around, 'borderRadius') !== []) {
                return self::sets($around, 'padding') === [] ? self::sets($around, 'borderRadius') : [];
            }
            if (self::sets($around, 'padding') !== [] || self::sets($around, 'margin') !== []) {
                return [];
            }
        }

        return [];
    }

    // Pre:  $nodes is a manifest variant's node tree; $settings a preset's settings for it
    // Post: returns the ids of the nodes an ancestor of which scrolls in $settings (overflow auto or scroll at some
    //       breakpoint), as keys; $inside says whether $nodes are themselves within one
    private static function scrolled(array $nodes, array $settings, bool $inside): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            if ($inside) {
                $ids[$node['id']] = true;
            }
            $ids += self::scrolled($node['children'] ?? [], $settings, $inside || self::scrolls($settings['nodes'][$node['id']]['style'] ?? []));
        }

        return $ids;
    }

    // Pre:  $style is a node's style map
    // Post: returns whether it scrolls (overflow auto or scroll at some breakpoint)
    private static function scrolls(array $style): bool
    {
        foreach (['overflow', 'overflowX', 'overflowY'] as $group) {
            if (array_intersect((array) ($style[$group] ?? []), ['auto', 'scroll']) !== []) {
                return true;
            }
        }

        return false;
    }
}
