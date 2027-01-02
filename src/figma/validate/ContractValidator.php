<?php

namespace celo4ever\fieldslibrary\figma\validate;

use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\interpret\LayerPaths;
use celo4ever\fieldslibrary\figma\interpret\Looks;
use celo4ever\fieldslibrary\figma\interpret\Layers;
use celo4ever\fieldslibrary\figma\interpret\Normalize;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\Box;
use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\toolkit\Numbers;
use celo4ever\fieldslibrary\figma\toolkit\TagMark;
use celo4ever\fieldslibrary\figma\translate\Mapping;

/**
 * Validate (docs/figma/DESIGN-CONTRACT.md §6, CONTRACTS.md §9): a figma-snapshot@1 → the issues of the design
 * contract the component misses, read from what Figma declares, before any module interprets it. Each is
 * `contract.<rule>`, its message cites the rule and the method step that fixes it ("C3 · S5: …"), and its data
 * holds the rule, the step and the instruction prepare.md gives (`fix`, PrepareReport). Pure.
 *
 * Checked: C1 versions, C2 one tree, C3 fields, C5 buttons (a frame drawn like one is a heuristic, so a warning;
 * a button is an instance map.json declares, Mapping::declaresButton()), C6 lists and C8 layout (a maximum width as
 * a warning: a last resort, but the content width's; a mask, which the CMS cannot draw, as an error; the frame the
 * content width caps, when the foundations declare one, as warnings), and the root's landmark (C11, C7:
 * a global's set name marks it, a module's takes none, a layer marks no landmark; warnings, since the root still
 * renders, as a div).
 * Not here: C4 tokens and text styles, which Translate reports (contract.token, contract.text_style), and C7's
 * headings, whose absence is Interpret's info interpret.heading.none.
 *
 * Scope:
 * - Only the versions are read: one variant per Breakpoint option, the other variant properties at their first
 *   option, as Interpret picks them. The hover and style variants (C9, C10) are not compared.
 * - An instance's own layer belongs to the component; the layers inside it belong to its main component. C2 and
 *   C3 stop at an instance. C5, C6 and C8 also look inside it and name the component to fix, since a section is
 *   imported together with the components it uses (§5.2 F0).
 *
 * @internal
 */
final class ContractValidator
{
    public const CODES = ['contract.versions', 'contract.style_name', 'contract.tree', 'contract.field', 'contract.button', 'contract.list', 'contract.landmark', 'contract.layout', 'contract.box', 'contract.mask', 'contract.icon', 'contract.hover', 'contract.menu', 'contract.content_width', 'contract.text_run'];

    // The rules in their order: issues are reported in it.
    public const RULES = ['C1', 'C2', 'C3', 'C5', 'C6', 'C7', 'C8', 'C9', 'C10', 'C11', 'C15', 'C16', 'C18'];

    // The style option names DESIGN-CONTRACT §7 recommends (C10), each the look its preset gives: over the page, the
    // surface, the emphasis, the density and the alignment. A preset takes its option's name in the CP's list.
    public const STYLE_NAMES = ['Transparent', 'Solid', 'Light', 'Dark', 'Brand', 'Default', 'Featured', 'Compact', 'Spacious', 'Left', 'Centered', 'Right'];

    // A run's change ('other', Normalize::runs()) => how a designer reads it.
    private const RUN_CHANGES = ['size' => 'its size', 'family' => 'its family', 'color' => 'its colour', 'decoration' => 'its decoration', 'letter spacing' => 'its letter spacing', 'line height' => 'its line height', 'case' => 'its case', 'lighter' => 'a lighter weight', 'weight' => 'its weight'];

    // The width each version is drawn at falls in the range it holds (DESIGN-CONTRACT §5.1), by its option's name:
    // [min, max], max null for none. A version outside it is drawn for other screens than it serves.
    public const WIDTHS = ['mobile' => [360, 767], 'tablet' => [768, 1023], 'laptop' => [1024, 1279], 'desktop' => [1024, null]];

    // Figma's names for a property or an option nobody named (a set made from variants as they were drawn).
    private const UNNAMED = '/^(?:Property|Variant)\s*\d+$/i';

    private const AUTO_LAYOUT = ['HORIZONTAL', 'VERTICAL', 'GRID'];

    // Layers that need auto layout when they have children (C8); a group never has it.
    private const FRAMES = ['FRAME', 'COMPONENT', 'INSTANCE'];

    private const CONTAINERS = ['FRAME', 'GROUP', 'COMPONENT', 'COMPONENT_SET', 'SECTION'];

    // Vector graphics: a frame or group of nothing else is a drawn icon, not a layout (C8).
    private const GRAPHICS = ['VECTOR', 'BOOLEAN_OPERATION', 'STAR', 'LINE', 'REGULAR_POLYGON', 'ELLIPSE'];

    // What a button or link instance may override (C5): its content (text, property values), its size and place in
    // its parent, and its prototype, which the CMS reads from no instance (a click's URL is the link field's content,
    // the hover its style preset's; Figma lists the transition fields when a reaction is added). Its look (fills,
    // strokes, padding, alignment, minimum sizes, effects) is its variant's.
    private const OWN_OVERRIDES = ['characters', 'styledTextSegments', 'componentProperties', 'name', 'width', 'height', 'primaryAxisSizingMode', 'counterAxisSizingMode', 'layoutSizingHorizontal', 'layoutSizingVertical', 'layoutGrow', 'layoutAlign', 'layoutPositioning', 'constraints', 'x', 'y', 'reactions', 'transitionNodeID', 'transitionDuration', 'transitionEasing'];

    // The longest text a frame drawn like a button holds (C5): a label, not a sentence.
    private const BUTTON_TEXT = 40;

    // The property types a layer's connections need: what it connects => the definition's type.
    private const REFERENCES = ['characters' => 'TEXT', 'visible' => 'BOOLEAN', 'mainComponent' => 'INSTANCE_SWAP'];

    private const SEP = ' › ';

    private Issues $issues;

    // The version names, as Interpret reads them.
    private readonly Versions $versions;

    // map.json, which declares the instances that are buttons and links (C5), as Interpret reads them.
    private readonly Mapping $mapping;

    private array $snapshot = [];

    // C5, C6 and C8 findings, once per layer: key => {code, rule, step, severity, message, fix, figmaId, versions}.
    private array $findings = [];

    // A frame that holds one text, by layer path: version => whether it is a wrapper there (wrapper()), and its id.
    private array $wrappers = [];

    // C2 over one pair of versions: the labels of the reference and the other version, the other's layers matched
    // so far (id => true), its unmatched layers (id => {node, path, parent}) and the reference's layers left to place
    // ([node, path, covered by a missing ancestor]).
    private array $pair = [];

    private array $matched = [];

    private array $pool = [];

    private array $missing = [];

    // Pre:  $versions maps a design system's version option names to registry breakpoints (map.json's 'versions',
    //       D7), or [] for Versions::VERSION_BREAKPOINTS alone; $mapping is map.json (none by default);
    //       $contentWidth is the id of the foundations' content-width variable, or null when they declare none
    // Post: the validator reads the versions, and the instances that are buttons, as Interpret does
    public function __construct(array $versions = [], ?Mapping $mapping = null, private readonly ?string $contentWidth = null)
    {
        $this->versions = new Versions($versions);
        $this->mapping = $mapping ?? new Mapping();
    }

    // Pre:  $snapshot is a figma-snapshot@1 document
    // Post: returns its contract issues (Issues items, node null), in rule order: each {code contract.<rule>,
    //       severity, message '<rule> · <step>: …', data {rule, step, fix, figmaId, …}}, figmaId the layer it
    //       names in the widest version that has it
    public function validate(array $snapshot): array
    {
        $this->issues = new Issues();
        $this->findings = [];
        $this->wrappers = [];
        $this->snapshot = $snapshot;
        $root = $snapshot['root'];
        if (!in_array($root['type'], ['COMPONENT_SET', 'COMPONENT'], true)) {
            $this->add('versions', 'C1', 'S1', Issues::ERROR, null,
                sprintf('“%s” is %s, not a component set: make it a component set with the variant property “Breakpoint” (Desktop and Mobile).', $root['name'], self::article(strtolower((string) $root['type']))),
                sprintf('Make “%s” a component set with the variant property “Breakpoint” and the variants Breakpoint=Desktop (1440 px) and Breakpoint=Mobile (390 px).', $root['name']));

            return $this->issues->all();
        }

        if ($snapshot['variants'] === []) {
            $this->add('versions', 'C1', 'S1', Issues::ERROR, null, "“{$root['name']}” has no variants: add the variants Breakpoint=Desktop (1440 px) and Breakpoint=Mobile (390 px).", "Add the variants Breakpoint=Desktop (1440 px) and Breakpoint=Mobile (390 px) to “{$root['name']}”.");

            return $this->issues->all();
        }
        $versions = $this->versions($snapshot);
        $labels = array_keys($versions);
        $reference = end($versions);
        foreach (array_slice($versions, 0, -1, true) as $label => $variant) {
            $this->compare($reference, (string) end($labels), $variant, (string) $label);
        }
        // The widest version first, so the findings follow the reference's tree.
        $widest = (string) end($labels);
        $items = [];
        foreach (array_reverse($versions, true) as $label => $variant) {
            $layers = $this->layers($variant['tree']);
            $items[$label] = $this->lists($layers, (string) $label);
            $this->buttons($layers, (string) $label);
            $this->layout($layers, (string) $label);
            $this->boxes($layers, (string) $label);
            $this->icons($layers, (string) $label);
            $this->masks($layers, (string) $label);
            if ((string) $label === $widest) {
                $this->textRuns($layers, (string) $label);
            }
            $this->maxima($layers, (string) $label);
            $this->contentWidth($layers, (string) $label, (string) $label === $widest);
            $this->layerLandmarks($layers, (string) $label);
        }
        $this->fields($snapshot, $versions, $items);
        $this->rootLandmark($snapshot);
        $this->styleNames($snapshot);
        $this->hovers($snapshot);
        $this->menus($snapshot, $versions);
        $this->wrappers();
        $this->flush($labels);

        $all = $this->issues->all();
        usort($all, static fn (array $a, array $b): int => array_search($a['data']['rule'], self::RULES, true) <=> array_search($b['data']['rule'], self::RULES, true));

        return $all;
    }

    // Pre:  $issues are validate()'s; $structure is Interpret's document of the same snapshot
    // Post: returns them with each node set to the structure node of the layer it names, when that layer is one
    public static function attach(array $issues, array $structure): array
    {
        $nodes = [];
        foreach ($structure['nodes'] as $node) {
            foreach ($node['figmaId'] as $figmaId) {
                $nodes[$figmaId] = $node['id'];
            }
        }
        foreach ($issues as $i => $issue) {
            $figmaId = $issue['data']['figmaId'] ?? null;
            if ($issue['node'] === null && is_string($figmaId) && isset($nodes[$figmaId])) {
                $issues[$i]['node'] = $nodes[$figmaId];
            }
        }

        return $issues;
    }

    // Pre:  $snapshot is a component set's or component's snapshot
    // Post: returns option => variant of its versions, narrowest first, as Interpret picks them
    //       (Versions::select()), else the default variant alone; reports C1: no Breakpoint property, no Mobile, no
    //       Desktop
    private function versions(array $snapshot): array
    {
        $name = (string) $snapshot['root']['name'];
        $selection = $this->versions->select($snapshot);
        $property = $selection['property'];
        $fallback = $selection['fallback'];
        if ($property === null) {
            $this->add('versions', 'C1', 'S1', Issues::ERROR, null,
                "“{$name}” has no Breakpoint variant property: add “Breakpoint” with the options Desktop and Mobile.",
                "Add the variant property “Breakpoint” to “{$name}”, with the variants Breakpoint=Desktop (1440 px) and Breakpoint=Mobile (390 px). If a variant property already names the versions, rename it “Breakpoint”.");

            return [(string) $fallback['name'] => $fallback];
        }
        $found = $selection['versions'];
        if (!isset($found['base'])) {
            $this->add('versions', 'C1', 'S9', Issues::ERROR, null,
                "“{$name}” has no Mobile version: duplicate Desktop and set {$property}=Mobile, at 390 px.",
                "Duplicate the Desktop variant of “{$name}”, set {$property}=Mobile and make it 390 px wide; then adapt it (direction, gap, padding, text styles, visibility) without renaming, regrouping, adding or deleting layers.");
        }
        if (array_intersect_key($found, ['lg' => true, 'xl' => true]) === []) {
            $this->add('versions', 'C1', 'S1', Issues::ERROR, null,
                "“{$name}” has no Desktop version: add the variant {$property}=Desktop, at 1440 px.",
                "Add the variant {$property}=Desktop to “{$name}”, 1440 px wide.");
        }
        $versions = [];
        foreach ($found as $bp => $variant) {
            $versions[$selection['options'][$bp]] = $variant;
        }
        $this->unnamed($snapshot);
        $this->widths($versions);

        return $versions === [] ? [(string) $fallback['name'] => $fallback] : $versions;
    }

    // Pre:  $snapshot is a component set's snapshot
    // Post: records contract.versions (C1 · S1), a warning, for each variant property or option Figma named itself
    //       (Property 1, Variant2): the versions, the states and the presets are read by name
    private function unnamed(array $snapshot): void
    {
        foreach ($snapshot['root']['properties'] as $property => $options) {
            $unnamed = array_values(array_filter([(string) $property, ...array_map('strval', $options)], static fn (string $name): bool => preg_match(self::UNNAMED, $name) === 1));
            if ($unnamed !== []) {
                $this->add('versions', 'C1', 'S1', Issues::WARNING, null,
                    "“{$snapshot['root']['name']}” has a variant property or option Figma named itself (" . implode(', ', array_map(Naming::quote(...), $unnamed)) . "): the versions, the states and the presets are read by name, so it names nothing.",
                    'Rename the property “' . Naming::quote((string) $property) . "” and its options of “{$snapshot['root']['name']}” after what they choose (Breakpoint, State, Style; Desktop, Hover, Primary).");
            }
        }
    }

    // Pre:  $snapshot is a component set's snapshot
    // Post: records contract.style_name, a note, for each option of a style property (C10, the presets) that is none of
    //       STYLE_NAMES, case aside, on a set that is no button or link (their options are style presets of their own,
    //       mapped by figma/styles); an option Figma named itself is unnamed()'s
    private function styleNames(array $snapshot): void
    {
        $description = $snapshot['root']['description'] ?? null;
        if (CmsDeclaration::buttonRole($description) !== null) {
            return;
        }
        $names = array_map('strtolower', self::STYLE_NAMES);
        foreach (Versions::styleProperties($snapshot['root']['properties']) as $property => $options) {
            foreach (array_map('strval', $options) as $option) {
                if (in_array(strtolower(trim($option)), $names, true) || preg_match(self::UNNAMED, $option) === 1) {
                    continue;
                }
                $this->add('style_name', 'C10', 'S1', Issues::INFO, null,
                    "the option “{$option}” of “{$property}” names its preset in the CP, and none of the usual names says the look it gives: " . implode(', ', self::STYLE_NAMES) . '.',
                    "Rename the option “{$option}” of “{$property}” after the look it gives, with one of the usual names (" . implode(', ', self::STYLE_NAMES) . ") when one fits; renaming it keeps its preset (the import's lock), so a site keeps what uses it.",
                    ['option' => $option, 'property' => (string) $property]);
            }
        }
    }

    // Pre:  $versions are option => variant (versions())
    // Post: records contract.versions, a warning, for a version drawn at a width outside the range it holds (WIDTHS):
    //       Mobile from 360 px and below 768 (S9), a Tablet below 1024 (S10), a Laptop below 1280, a Desktop from 1024
    //       (S1); an option of another name is not read
    private function widths(array $versions): void
    {
        foreach ($versions as $option => $variant) {
            $range = self::WIDTHS[strtolower((string) $option)] ?? null;
            $width = (float) ($variant['tree']['absoluteBoundingBox']['width'] ?? 0);
            if ($range === null || $width <= 0 || $width >= $range[0] && ($range[1] === null || $width <= $range[1])) {
                continue;
            }
            $step = ['mobile' => 'S9', 'tablet' => 'S10'][strtolower((string) $option)] ?? 'S1';
            $span = $range[1] === null ? "from {$range[0]} px" : "{$range[0]} to {$range[1]} px";
            $this->add('versions', 'C1', $step, Issues::WARNING, (string) ($variant['tree']['id'] ?? ''),
                sprintf('The %s version is drawn %s px wide, outside the widths it holds (%s): it shows what other screens get.', $option, Numbers::format($width), $span),
                sprintf('Draw the %s version %s wide (%s).', $option, $span, ['mobile' => '390 px', 'tablet' => '768 px', 'laptop' => '1024 px'][strtolower((string) $option)] ?? '1440 px'));
        }
    }

    // Pre:  $reference is the widest version's variant, labelled $refLabel; $other another version's, $label
    // Post: reports C2 for every layer of $other that is missing, renamed, moved, of another kind or added against
    //       $reference: its children are matched by name (and rank), then by text property, then one to one by
    //       position; what is left is looked for anywhere in the other tree (moved), else is missing; an instance's
    //       layers are not compared
    private function compare(array $reference, string $refLabel, array $other, string $label): void
    {
        $this->pair = [$refLabel, $label, $this->versions->breakpointOf($label) === 'md' ? 'S10' : 'S9'];
        $this->matched = [];
        $this->pool = [];
        $this->missing = [];
        $this->align($reference['tree'], $other['tree'], [], []);
        while ($this->missing !== []) {
            [$node, $path, $covered] = array_shift($this->missing);
            $candidate = $this->candidate($node);
            if ($candidate !== null) {
                $this->matched[(string) $candidate['node']['id']] = true;
                $this->moved($node, $path, $candidate);
                $this->align($node, $candidate['node'], $path, $candidate['path']);
                continue;
            }
            if (!$covered) {
                $this->tree($node, sprintf('“%s” is in %s but not in %s: copy it into %3$s in the same place and hide it there; a layer is never deleted from one version.', self::path($path), $refLabel, $label),
                    sprintf('Copy “%s” from %s into %s, in the same place, and hide it there.', self::path($path), $refLabel, $label));
            }
            if (($node['type'] ?? null) !== 'INSTANCE') {
                foreach (self::keyed($node) as $child) {
                    $this->missing[] = [$child['node'], [...$path, $child['label']], true];
                }
            }
        }
        foreach ($this->pool as $id => $entry) {
            if (!isset($this->matched[$id]) && isset($this->matched[$entry['parent']])) {
                $this->tree($entry['node'], sprintf('“%s” is in %s but not in %s: add it to %3$s in the same place, hidden if it does not show there, or remove it from %2$s.', self::path($entry['path']), $label, $refLabel),
                    sprintf('“%s” is only in %s: add it to %s in the same place, hidden if it does not show there, or remove it from %2$s.', self::path($entry['path']), $label, $refLabel));
            }
        }
    }

    // Pre:  $ref and $other stand for each other in the pair's versions, at $refPath and $otherPath
    // Post: $other is matched; a change of kind is reported; their children are matched as compare() says, the
    //       pairs aligned in turn (a renamed one reported), the reference's others queued as missing and the
    //       other's added to the pool
    private function align(array $ref, array $other, array $refPath, array $otherPath): void
    {
        [$refLabel, $label] = $this->pair;
        $this->matched[(string) $other['id']] = true;
        if ($refPath !== [] && $this->kindOf($ref) !== $this->kindOf($other)) {
            $this->tree($ref, sprintf('“%s” is %s in %s and %s in %s: use the same kind of layer in every version (an instance stays an instance of one component; its variant may change).', self::path($refPath), $this->describe($ref), $refLabel, $this->describe($other), $label),
                sprintf('Make “%s” in %s %s, as in %s.', self::path($otherPath), $label, $this->describe($ref), $refLabel));
        }
        if (($ref['type'] ?? null) === 'INSTANCE' || ($other['type'] ?? null) === 'INSTANCE') {
            return;
        }
        $refKids = self::keyed($ref);
        $otherKids = self::keyed($other);
        $pairs = [];
        foreach (array_keys($refKids) as $key) {
            if (isset($otherKids[$key])) {
                $pairs[] = [$refKids[$key], $otherKids[$key]];
                unset($refKids[$key], $otherKids[$key]);
            }
        }
        foreach ($refKids as $key => $kid) {
            $property = self::textProperty($kid['node']);
            foreach ($otherKids as $otherKey => $otherKid) {
                if ($property !== null && self::textProperty($otherKid['node']) === $property) {
                    $pairs[] = [$kid, $otherKid];
                    unset($refKids[$key], $otherKids[$otherKey]);
                    break;
                }
            }
        }
        // What is left pairs off one to one by position, when it is as many layers of the same kinds, and no text is
        // connected to another property than its counterpart (that counterpart is elsewhere).
        $left = array_map(null, array_values($refKids), array_values($otherKids));
        $fits = fn (array $pair): bool => $this->kindOf($pair[0]['node']) === $this->kindOf($pair[1]['node']) && !self::otherProperty($pair[0]['node'], $pair[1]['node']);
        if ($refKids !== [] && count($refKids) === count($otherKids) && !in_array(false, array_map($fits, $left), true)) {
            array_push($pairs, ...$left);
            $refKids = $otherKids = [];
        }
        foreach ($pairs as [$kid, $otherKid]) {
            $childPath = [...$refPath, $kid['label']];
            $otherChildPath = [...$otherPath, $otherKid['label']];
            if ($kid['label'] !== $otherKid['label']) {
                $this->tree($kid['node'], sprintf('“%s” in %s is “%s” in %s: rename it “%s” in %4$s.', self::path($childPath), $refLabel, self::path($otherChildPath), $label, $kid['node']['name']),
                    sprintf('Rename “%s” in %s to “%s”, its name in %s.', self::path($otherChildPath), $label, $kid['node']['name'], $refLabel));
            }
            $this->align($kid['node'], $otherKid['node'], $childPath, $otherChildPath);
        }
        foreach ($refKids as $kid) {
            $this->missing[] = [$kid['node'], [...$refPath, $kid['label']], false];
        }
        foreach ($otherKids as $otherKid) {
            $this->pool($otherKid['node'], [...$otherPath, $otherKid['label']], (string) $other['id']);
        }
    }

    // Pre:  $node is a layer of the pair's other version at $path, under the layer $parent
    // Post: it and its layers (not an instance's) are in the pool, unless they already are
    private function pool(array $node, array $path, string $parent): void
    {
        $this->pool[(string) $node['id']] ??= ['node' => $node, 'path' => $path, 'parent' => $parent];
        if (($node['type'] ?? null) !== 'INSTANCE') {
            foreach (self::keyed($node) as $child) {
                $this->pool($child['node'], [...$path, $child['label']], (string) $node['id']);
            }
        }
    }

    // Pre:  $node is a reference layer with no counterpart under its counterpart parent
    // Post: returns the pool entry that stands for it elsewhere: an unmatched text connected to the same property,
    //       else an unmatched layer of the same name and kind, in pool order; or null
    private function candidate(array $node): ?array
    {
        $property = self::textProperty($node);
        foreach ([true, false] as $byProperty) {
            foreach ($this->pool as $id => $entry) {
                if (isset($this->matched[$id])) {
                    continue;
                }
                $same = $byProperty
                    ? $property !== null && self::textProperty($entry['node']) === $property
                    : (string) $entry['node']['name'] === (string) $node['name'] && $this->kindOf($entry['node']) === $this->kindOf($node);
                if ($same) {
                    return $entry;
                }
            }
        }

        return null;
    }

    // Pre:  $node at $path in the reference stands for $candidate elsewhere in the other version
    // Post: reports the move (C2), and the rename when the names differ
    private function moved(array $node, array $path, array $candidate): void
    {
        [$refLabel, $label] = $this->pair;
        $from = array_slice($path, 0, -1);
        $to = array_slice($candidate['path'], 0, -1);
        $name = (string) $node['name'];
        $renamed = (string) $candidate['node']['name'] !== $name;
        $where = static fn (array $parent): string => $parent === [] ? 'at the top level' : 'in “' . self::path($parent) . '”';
        $into = static fn (array $parent): string => $parent === [] ? 'to the top level' : 'into “' . self::path($parent) . '”';
        if ($from === $to) {
            if ($renamed) {
                $this->tree($node, sprintf('“%s” in %s is “%s” in %s: rename it “%s” in %4$s.', self::path($path), $refLabel, self::path($candidate['path']), $label, $name),
                    sprintf('Rename “%s” in %s to “%s”, its name in %s.', self::path($candidate['path']), $label, $name, $refLabel));
            }

            return;
        }
        $this->tree($node, sprintf('“%s” is %s in %s and %s in %s%s: move it back %s in %5$s%s.', $name, $where($from), $refLabel, $where($to), $label, $renamed ? ", named “{$candidate['node']['name']}”" : '', $into($from), $renamed ? " and rename it “{$name}”" : ''),
            sprintf('Move “%s” in %s %s, where %s has it%s.', self::path($candidate['path']), $label, $into($from), $refLabel, $renamed ? ", and rename it “{$name}”" : ''));
    }

    // Pre:  $node is the layer the C2 issue is about
    // Post: the issue is recorded, on the pair's step
    private function tree(array $node, string $message, string $fix): void
    {
        $this->add('tree', 'C2', $this->pair[2], Issues::ERROR, (string) $node['id'], $message, $fix, ['versions' => [$this->pair[0], $this->pair[1]]]);
    }

    // Pre:  $tree is a version's REST tree
    // Post: returns every layer in pre-order, the root first, as {node, path [labels], component (the name of the
    //       innermost instance's main component holding it, or null for the section's own layers), visible (it and
    //       its ancestors show, or a boolean property shows them), ancestors [ids]}; the paths of a component's layers
    //       start at its instance
    private function layers(array $tree): array
    {
        $out = [];
        $walk = function (array $node, array $path, ?string $component, bool $visible, array $ancestors) use (&$walk, &$out): void {
            $visible = $visible && (($node['visible'] ?? true) !== false || isset($node['componentPropertyReferences']['visible']));
            $out[] = ['node' => $node, 'path' => $path, 'component' => $component, 'visible' => $visible, 'ancestors' => $ancestors];
            $inner = ($node['type'] ?? null) === 'INSTANCE' ? $this->componentName($node) : $component;
            $base = ($node['type'] ?? null) === 'INSTANCE' ? [] : $path;
            foreach (self::keyed($node) as $child) {
                $walk($child['node'], [...$base, $child['label']], $inner, $visible, [...$ancestors, (string) $node['id']]);
            }
        };
        $walk($tree, [], null, true, []);

        return $out;
    }

    // Pre:  $layers are a version's (layers()), labelled $version
    // Post: records C6 for every run of two or more consecutive siblings that are items (isItem()) of the same name
    //       without its trailing number, unless they are instances of one component or one set; returns the ids of
    //       the section's own run layers
    private function lists(array $layers, string $version): array
    {
        $ids = [];
        foreach ($layers as $entry) {
            $node = $entry['node'];
            $instance = ($node['type'] ?? null) === 'INSTANCE';
            $component = $instance ? $this->componentName($node) : $entry['component'];
            $base = $instance ? [] : $entry['path'];
            $kids = array_values(self::keyed($node));
            for ($i = 0, $j = 1; $i < count($kids); $i = $j, $j = $i + 1) {
                $stem = Naming::stem((string) $kids[$i]['node']['name']);
                while ($j < count($kids) && Naming::stem((string) $kids[$j]['node']['name']) === $stem) {
                    $j++;
                }
                $run = array_slice($kids, $i, $j - $i);
                $nodes = array_column($run, 'node');
                if (count($run) < 2 || in_array(false, array_map($this->isItem(...), $nodes), true) || $this->oneComponent($nodes)) {
                    continue;
                }
                if ($component === null) {
                    array_push($ids, ...array_map(static fn (array $n): string => (string) $n['id'], $nodes));
                }
                $names = self::names(array_column($run, 'label'));
                $in = $base === [] ? ($component === null ? '' : " of the component “{$component}”") : ' in “' . self::path($base) . '”' . ($component === null ? '' : " of the component “{$component}”");
                $instances = array_filter($nodes, static fn (array $n): bool => ($n['type'] ?? null) === 'INSTANCE');
                // Loose texts in a row are most often a menu's links, which only the link set makes links (C5): an
                // item component of their own would import them as texts.
                $texts = array_filter($nodes, static fn (array $n): bool => ($n['type'] ?? null) === 'TEXT');
                $kind = count($instances) === count($nodes) ? 'instances' : (count($texts) === count($nodes) ? 'texts' : 'items');
                $message = match ($kind) {
                    'instances' => sprintf('%s%s{in} are instances of different components (%s): make them instances of one component, or of one component set.', $names, $in, self::names(array_values(array_unique(array_map(fn (array $n): string => '“' . $this->componentName($n) . '”', $nodes))), false)),
                    'texts' => sprintf('%s%s{in} look like the items of one list, but are not instances of one component: if they are links or buttons (a menu\'s), make each an instance of the link or button set (CMS: link or CMS: button) on one Style; else make one item component and use an instance of it per item; if each is a fixed element, name it after its function.', $names, $in),
                    'items' => sprintf('%s%s{in} look like the items of one list, but are not instances of one component: make one item component and use an instance of it per item; if each is a fixed element, name it after its function.', $names, $in),
                };
                $fix = match ($kind) {
                    'instances' => sprintf('Make the %d layers %s%s instances of one component, or of one component set.', count($nodes), $names, $in),
                    'texts' => sprintf('If the %d layers %s%s are links or buttons (a menu\'s), make each an instance of the link or button set (`CMS: link` or `CMS: button`, C5), all on one Style; else make them instances of one item component (F3), whose properties are each item\'s fields; or, if each is a fixed element, name it after its function.', count($nodes), $names, $in),
                    'items' => sprintf('Make the %d layers %s%s instances of one item component (F3), whose properties are each item\'s fields; or, if each is a fixed element, name it after its function.', count($nodes), $names, $in),
                };
                $this->find('list:' . $component . ':' . self::path([...$base, ...array_column($run, 'label')]), $version, ['code' => 'list', 'rule' => 'C6', 'step' => 'S6', 'severity' => Issues::ERROR, 'message' => $message, 'fix' => $fix, 'figmaId' => $component === null ? (string) $nodes[0]['id'] : null]);
            }
        }

        return $ids;
    }

    // Pre:  $layers are a version's (layers()), labelled $version
    // Post: records C5, a warning, for every shown frame that is not an instance and is drawn like a button: a fill
    //       or a stroke around one short text (and icons), outside an instance that holds a single text; and C5, an
    //       error, for every button or link instance (one map.json declares, isButton()) that changes its
    //       component's look (J8 S8): a button's look is its style preset, so only its content and its size in its
    //       parent are its own; or that is of another set than the one of its name figma/styles imported (F12)
    private function buttons(array $layers, string $version): void
    {
        $byId = [];
        foreach ($layers as $entry) {
            $byId[(string) $entry['node']['id']] = $entry['node'];
        }
        $single = [];
        foreach ($layers as $entry) {
            $node = $entry['node'];
            if ($entry['visible'] && $this->isButton($node)) {
                $this->buttonOverrides($entry, $version);
                $this->buttonSet($entry, $version);
            }
            if (($node['type'] ?? null) === 'INSTANCE' && self::textCount($node) <= 1) {
                $single[(string) $node['id']] = true;
            }
            if ($entry['path'] === [] && $entry['component'] === null || !$entry['visible'] || ($node['type'] ?? null) !== 'FRAME' || array_intersect_key($single, array_flip($entry['ancestors'])) !== []) {
                continue;
            }
            $kids = array_values(array_filter($node['children'] ?? [], static fn (mixed $c): bool => is_array($c) && ($c['visible'] ?? true) !== false));
            $texts = array_values(array_filter($kids, static fn (array $c): bool => ($c['type'] ?? null) === 'TEXT'));
            $others = array_filter($kids, static fn (array $c): bool => ($c['type'] ?? null) !== 'TEXT' && !in_array($c['type'] ?? null, self::GRAPHICS, true));
            $text = trim((string) ($texts[0]['characters'] ?? ''));
            $label = Naming::quote($text);
            $drawn = Normalize::paints($node['fills'] ?? []) !== [] || (Normalize::paints($node['strokes'] ?? []) !== [] && (float) ($node['strokeWeight'] ?? 1) > 0);
            if (!$drawn || count($texts) !== 1 || $others !== [] || $label === '' || mb_strlen($label) > self::BUTTON_TEXT || Naming::oneLine($text) !== $text) {
                continue;
            }
            $nodeName = (string) ($node['name'] ?? '');
            $parentName = count($entry['path']) >= 2 ? (string) $entry['path'][count($entry['path']) - 2] : '';
            $skipNames = '/\b(?:badge|tag|pill|chip|status|eyebrow|kicker|counter|meta|category|lang(?:uage)?s?|locale|idioma)s?\b/i';
            if (preg_match($skipNames, $nodeName) === 1 || preg_match($skipNames, $parentName) === 1) {
                continue;
            }
            $insideLinkCard = false;
            foreach ($entry['ancestors'] as $ancestorId) {
                $ancestor = $byId[(string) $ancestorId] ?? null;
                if ($ancestor !== null && self::hasLinkInteraction($ancestor)) {
                    $insideLinkCard = true;
                    break;
                }
            }
            if ($insideLinkCard) {
                continue;
            }
            $layer = self::path($entry['path']);
            $of = $entry['component'] === null ? '' : " in the component “{$entry['component']}”";
            $this->find("button:{$entry['component']}:{$layer}", $version, [
                'code' => 'button', 'rule' => 'C5', 'step' => 'S6', 'severity' => Issues::WARNING,
                'message' => "“{$layer}”{$of}{in} is drawn like a button (a fill or a stroke around one short text, “{$label}”) but is not an instance: if it is a button or a link, use an instance of the library Button or Text link (F2); if it is a badge or a label, leave it. This check is a heuristic.",
                'fix' => "If “{$layer}”{$of} is a button or a link, replace it with an instance of the library Button or Text link (F2), its label “{$label}” in the instance's Label property; if it is a badge or a label, leave it.",
                'figmaId' => $entry['component'] === null ? (string) $node['id'] : null,
            ]);
        }
    }

    // Pre:  $entry is a layer entry (layers()) of a shown button or link instance, in version $version
    // Post: records contract.button, an error, when its set is not the set of its name figma/styles imported from
    //       this file (map.json's 'node', Mapping::setNodes()): the import would draw it with that other set's style
    //       presets (F12); an entry that records no set compares nothing
    private function buttonSet(array $entry, string $version): void
    {
        $node = $entry['node'];
        $set = $this->snapshot['components'][(string) ($node['componentId'] ?? '')]['set'] ?? null;
        $name = $this->componentName($node);
        $imported = $this->mapping->setNodes($name);
        if (!is_string($set) || $imported === [] || in_array($set, $imported, true)) {
            return;
        }
        $layer = self::path($entry['path']);
        $this->find("button-set:{$set}:{$layer}", $version, [
            'code' => 'button', 'rule' => 'C5', 'step' => 'S6', 'severity' => Issues::ERROR,
            'message' => "“{$layer}”{in} is an instance of a component set named “{$name}” (node {$set}), but the “{$name}” figma/styles imported is another set of this file (node {$imported[0]}): the import would draw it with that set's style presets.",
            'fix' => "Rename one of the two “{$name}” sets in Figma, or use an instance of the one figma/styles imported (node {$imported[0]}).",
            'figmaId' => (string) $node['id'],
        ]);
    }

    // Pre:  $entry is a layer entry (layers()) of a shown button or link instance, in version $version
    // Post: records contract.button, an error, when its overrides of its own layers change more than its content
    //       (text, property values) and its size in its parent (OWN_OVERRIDES), naming the fields and asking for a
    //       variant of its set
    private function buttonOverrides(array $entry, string $version): void
    {
        $node = $entry['node'];
        // Figma keeps overrides of layers a component no longer has; they draw nothing, so they do not count.
        $ids = [];
        $collect = static function (array $n) use (&$collect, &$ids): void {
            $ids[(string) ($n['id'] ?? '')] = true;
            foreach ($n['children'] ?? [] as $child) {
                if (is_array($child)) {
                    $collect($child);
                }
            }
        };
        $collect($node);
        $fields = [];
        foreach (is_array($node['overrides'] ?? null) ? $node['overrides'] : [] as $override) {
            if (!isset($ids[(string) ($override['id'] ?? '')])) {
                continue;
            }
            foreach ((array) ($override['overriddenFields'] ?? []) as $field) {
                if (!in_array($field, self::OWN_OVERRIDES, true)) {
                    $fields[$field] = true;
                }
            }
        }
        if ($fields === []) {
            return;
        }
        $set = $this->componentName($node);
        $layer = self::path($entry['path']) ?: (string) $node['name'];
        $of = $entry['component'] === null ? '' : " in the component “{$entry['component']}”";
        $list = implode(', ', array_keys($fields));
        $this->find("button-override:{$entry['component']}:{$layer}", $version, [
            'code' => 'button', 'rule' => 'C5', 'step' => 'S6', 'severity' => Issues::ERROR,
            'message' => "“{$layer}”{$of}{in} changes the look of its “{$set}” component ({$list}): a button's look is its component's variant, which becomes its style preset, so the import would draw the variant as it is.",
            'fix' => "Make the look of “{$layer}”{$of} a variant of “{$set}” (a Style or Size option), use that variant and reset the instance's overrides; keep only its label and its size in its parent.",
            'figmaId' => $entry['component'] === null ? (string) $node['id'] : null,
        ]);
    }

    // Pre:  $layers are a version's (layers()), labelled $version
    // Post: records C8 for every frame, component or instance with children and no auto layout, and every group,
    //       but those that hold only vector graphics (an icon); and contract.layout (C8 · S2), a warning, for a frame
    //       of the section's own that holds one text, paints nothing and is its text's box (wrapper()): a wrapper the
    //       text can stand without
    private function layout(array $layers, string $version): void
    {
        foreach ($layers as $entry) {
            $node = $entry['node'];
            $type = (string) ($node['type'] ?? '');
            $kids = array_filter($node['children'] ?? [], 'is_array');
            if ($type === 'FRAME' && $entry['component'] === null && $entry['path'] !== [] && count($kids) === 1 && (reset($kids)['type'] ?? null) === 'TEXT') {
                $this->wrappers[self::path($entry['path'])][$version] = ['wrapper' => self::wrapper($node, reset($kids)), 'id' => (string) $node['id'], 'text' => LayerPaths::clean((string) reset($kids)['name'])];
            }
            $icon = $kids !== [] && array_filter($kids, static fn (array $c): bool => !in_array($c['type'] ?? null, self::GRAPHICS, true)) === [];
            $group = $type === 'GROUP';
            if ($kids === [] || $icon || !$group && (!in_array($type, self::FRAMES, true) || in_array($node['layoutMode'] ?? 'NONE', self::AUTO_LAYOUT, true))) {
                continue;
            }
            $root = $entry['path'] === [] && $entry['component'] === null;
            $layer = $root ? (string) $this->snapshot['root']['name'] : self::path($entry['path']);
            $instance = $type === 'INSTANCE' ? $this->componentName($node) : null;
            $of = $entry['component'] === null ? '' : " in the component “{$entry['component']}”";
            [$message, $fix] = match (true) {
                $group => ["“{$layer}”{$of}{in} is a group: turn it into a frame with auto layout; a layer that stays out of the flow is a child set to Absolute position.", "Turn the group “{$layer}”{$of} into a frame with auto layout."],
                $instance !== null => ["“{$layer}”{$of}{in} is an instance of “{$instance}”, which has no auto layout: give the component “{$instance}” auto layout.", "Give the component “{$instance}” auto layout."],
                $root => ["The variant of “{$layer}”{in} has no auto layout: give it vertical auto layout, fill width and padding from Spacing.", "Give the variants of “{$layer}”{in} vertical auto layout."],
                default => ["“{$layer}”{$of}{in} has no auto layout: give it auto layout; a layer that stays out of the flow is a child set to Absolute position.", "Give “{$layer}”{$of} auto layout" . ($entry['component'] === null ? '' : ' in the component') . '.'],
            };
            $this->find("layout:{$entry['component']}:{$layer}", $version, ['code' => 'layout', 'rule' => 'C8', 'step' => 'S2', 'severity' => Issues::ERROR, 'message' => $message, 'fix' => $fix, 'figmaId' => $entry['component'] === null ? (string) $node['id'] : null]);
        }
    }

    // Pre:  $layers are a version's (layers()), labelled $version
    // Post: records contract.box (C8 · S2), a warning, for a shown layer whose box is not square with its parent's
    //       where nothing declares it may not be: a layer in the flow of an auto layout past the parent's content box
    //       (inside its padding) by more than Box::SLACK, when the parent neither clips nor scrolls (a child too big
    //       for it, a size left over); and an item set to Absolute position (a text, an instance or a frame with
    //       children, not stretched or scaled down the row) in a row that centres its items, inside the row's content
    //       band, more than Box::SLACK off the row's centre line (a header's pill left where a padding change moved its
    //       siblings). A decoration (a shape), a crop (the parent clips), a scrolling row's items, an overlay and a break-out
    //       the design shows (a device rising out of its backdrop) are not reported: they take a person's eye, and the
    //       figma-prepare skill's checkBoxes() lists them
    private function boxes(array $layers, string $version): void
    {
        $nodes = [];
        $shown = [];
        foreach ($layers as $entry) {
            $id = (string) $entry['node']['id'];
            $parent = $entry['ancestors'] === [] ? null : (string) end($entry['ancestors']);
            $nodes[$id] = $entry['node'];
            // Figma does not lay hidden layers out, so their boxes are stale.
            $shown[$id] = ($entry['node']['visible'] ?? true) !== false && ($parent === null || ($shown[$parent] ?? false));
        }
        foreach ($layers as $entry) {
            $node = $entry['node'];
            $parent = $entry['ancestors'] === [] ? null : ($nodes[(string) end($entry['ancestors'])] ?? null);
            $box = self::box($node);
            $frame = $parent === null ? null : self::box($parent);
            if (!$shown[(string) $node['id']] || $box === null || $frame === null || !in_array($parent['layoutMode'] ?? 'NONE', self::AUTO_LAYOUT, true)) {
                continue;
            }
            $top = (float) ($parent['paddingTop'] ?? 0);
            $left = (float) ($parent['paddingLeft'] ?? 0);
            $content = ['x' => $frame['x'] + $left, 'y' => $frame['y'] + $top, 'w' => $frame['w'] - $left - (float) ($parent['paddingRight'] ?? 0), 'h' => $frame['h'] - $top - (float) ($parent['paddingBottom'] ?? 0)];
            $absolute = ($node['layoutPositioning'] ?? 'AUTO') === 'ABSOLUTE';
            $layer = self::path($entry['path']) ?: (string) $node['name'];
            $of = $entry['component'] === null ? '' : " in the component “{$entry['component']}”";
            $figmaId = $entry['component'] === null ? (string) $node['id'] : null;
            if (!$absolute && ($parent['clipsContent'] ?? false) !== true && ($parent['overflowDirection'] ?? 'NONE') === 'NONE' && Box::outside($box, $content)) {
                $this->find("box:{$entry['component']}:{$layer}", $version, [
                    'code' => 'box', 'rule' => 'C8', 'step' => 'S2', 'severity' => Issues::WARNING,
                    'message' => "“{$layer}”{$of}{in} sticks out of its parent, past its padding: a layer in the flow lies within its parent's content box. Let it fill or hug, or size the parent to hold it; a layer meant to overhang is set to Absolute position.",
                    'fix' => "Fit “{$layer}”{$of} within its parent's padding: let it fill or hug, or size the parent to hold it.",
                    'figmaId' => $figmaId,
                ]);
            } elseif ($absolute && ($parent['layoutMode'] ?? '') === 'HORIZONTAL' && ($parent['counterAxisAlignItems'] ?? 'MIN') === 'CENTER'
                && !in_array($node['constraints']['vertical'] ?? 'TOP', ['TOP_BOTTOM', 'SCALE'], true)
                && (in_array($node['type'] ?? '', ['TEXT', 'INSTANCE'], true) || array_filter($node['children'] ?? [], 'is_array') !== [])
                && $box['y'] < $content['y'] + $content['h'] && $box['y'] + $box['h'] > $content['y']
                && abs(($off = $box['y'] + $box['h'] / 2 - ($content['y'] + $content['h'] / 2))) > Box::SLACK) {
                $px = Numbers::format(abs($off));
                $where = $off > 0 ? 'below' : 'above';
                $this->find("box:{$entry['component']}:{$layer}", $version, [
                    'code' => 'box', 'rule' => 'C8', 'step' => 'S2', 'severity' => Issues::WARNING,
                    'message' => "“{$layer}”{$of}{in} is set to Absolute position in a row that centres its items, {$px} px {$where} the row's centre line: its siblings sit on that line, so it looks misaligned. Centre it on the row's content (inside its padding).",
                    'fix' => "Move “{$layer}”{$of} {$px} px " . ($off > 0 ? 'up' : 'down') . " so its centre is the row's centre line, inside the row's padding.",
                    'figmaId' => $figmaId,
                ]);
            }
        }
    }

    // Pre:  $layers are a version's (layers()), labelled $version
    // Post: records contract.icon (C15 · S6), a warning, for an icon instance (its component declares CMS: icon) whose
    //       drawing paints more than one colour, by value (a variable and its own hex are one): the CMS draws an
    //       icon in its element's one colour (currentColor), so every colour but one would be lost; and contract.icon,
    //       an error, for one that holds an image fill, which its SVG cannot carry (Icons::normalize()), so the build
    //       refuses it (PackageBuilder::build()). A text inside it is Figma's to outline on export, and draws. A team
    //       library's icon is libraryIcon()'s too
    private function icons(array $layers, string $version): void
    {
        foreach ($layers as $entry) {
            $node = $entry['node'];
            if (($node['type'] ?? null) !== 'INSTANCE' || !CmsDeclaration::componentDeclares($this->snapshot, (string) ($node['componentId'] ?? ''), CmsDeclaration::ICON)) {
                continue;
            }
            [$colours, $images] = [[], []];
            $walk = static function (array $n) use (&$walk, &$colours, &$images): void {
                foreach (['fills', 'strokes'] as $key) {
                    foreach (Normalize::paints($n[$key] ?? []) as $paint) {
                        if ($paint['type'] === 'solid' && $paint['opacity'] > 0) {
                            $colours[$paint['hex']] = true;
                        } elseif ($paint['type'] === 'image') {
                            $images[(string) $n['name']] = true;
                        }
                    }
                }
                foreach ($n['children'] ?? [] as $child) {
                    if (is_array($child) && ($child['visible'] ?? true) !== false) {
                        $walk($child);
                    }
                }
            };
            foreach ($node['children'] ?? [] as $child) {
                if (is_array($child) && ($child['visible'] ?? true) !== false) {
                    $walk($child);
                }
            }
            $layer = self::path($entry['path']) ?: (string) $node['name'];
            $icon = $this->componentName($node);
            if (($this->snapshot['components'][(string) $node['componentId']]['remote'] ?? false) === true) {
                $this->libraryIcon($entry, $layer, $icon, $version);
            }
            if ($images !== []) {
                // Its SVG then holds an <image>, which Icons::normalize() refuses, and the build stops on the icon.
                $this->find("icon-image:{$icon}", $version, [
                    'code' => 'icon', 'rule' => 'C15', 'step' => 'S6', 'severity' => Issues::ERROR,
                    'message' => sprintf('“%s”{in}, an icon of “%s”, holds an image (%s): the CMS draws an icon of vectors only, so the build cannot draw it.', $layer, $icon, self::names(array_keys($images))),
                    'fix' => "Flatten the image inside the icon “{$icon}” into vectors, or make the icon an image.",
                    'figmaId' => $entry['component'] === null ? (string) $node['id'] : null,
                ]);
            }
            if (count($colours) < 2) {
                continue;
            }
            $this->find("icon:{$icon}", $version, [
                'code' => 'icon', 'rule' => 'C15', 'step' => 'S6', 'severity' => Issues::WARNING,
                'message' => sprintf('“%s”{in}, an icon of “%s”, paints %d colours: the CMS draws an icon in one colour, its element\'s, so the others would be lost. Draw it in one colour, or make it an image.', $layer, $icon, count($colours)),
                'fix' => "Draw the icon “{$icon}” in one colour (one colour variable for every vector), or make it an image.",
                'figmaId' => $entry['component'] === null ? (string) $node['id'] : null,
            ]);
        }
    }

    // Pre:  $entry is a layer (layers()) of an instance of a team library's icon component, labelled $layer, the icon
    //       named $icon, in version $version
    // Post: records contract.icon (C15 · S6), an error, when Extract found no instance of the icon Figma can draw
    //       (no 'iconInstances' entry, Extractor::drawnFrom(): every instance hidden), so the build has no drawing
    //       for it; and a warning on the instance it drew the icon from, when that instance draws it otherwise than
    //       its component (its changes), since every instance of the icon then draws as that one
    private function libraryIcon(array $entry, string $layer, string $icon, string $version): void
    {
        $node = $entry['node'];
        $component = (string) $node['componentId'];
        $from = $this->snapshot['iconInstances'][$component] ?? null;
        $figmaId = $entry['component'] === null ? (string) $node['id'] : null;
        if ($from === null) {
            $this->find("icon-hidden:{$component}", $version, [
                'code' => 'icon', 'rule' => 'C15', 'step' => 'S6', 'severity' => Issues::ERROR,
                'message' => sprintf('“%s”{in}, an icon of “%s” from a team library, is hidden, and so is every other instance of it here: Figma draws a team library\'s icon from an instance in this file, and only a visible one, so the build has no drawing for it.', $layer, $icon),
                'fix' => "Show one instance of the icon “{$icon}” in a version, for example with its boolean property on, and pull again.",
                'figmaId' => $figmaId,
            ]);
        } elseif ($from['node'] === (string) $node['id'] && $from['changes'] !== []) {
            $this->find("icon-instance:{$component}", $version, [
                'code' => 'icon', 'rule' => 'C15', 'step' => 'S6', 'severity' => Issues::WARNING,
                'message' => sprintf('“%s”{in}, an icon of “%s” from a team library, %s: Figma draws a team library\'s icon from an instance in this file, and no instance here draws it as its component does, so the CMS draws it as “%s” shows it.', $layer, $icon, implode(' and ', $from['changes']), $layer),
                'fix' => "Place one instance of the icon “{$icon}” that draws it as its component does, not turned or flipped and with no override on its layers but their colour, and pull again.",
                'figmaId' => $figmaId,
            ]);
        }
    }

    // Pre:  layout() has read every version
    // Post: records contract.layout (C8 · S2), a warning, for a frame that is a wrapper (wrapper()) in every version
    //       that has it: in one where it lays its text out (a fixed height, a row that spreads it), it is a layout
    private function wrappers(): void
    {
        foreach ($this->wrappers as $layer => $versions) {
            if (array_filter($versions, static fn (array $v): bool => !$v['wrapper']) !== []) {
                continue;
            }
            $first = reset($versions);
            $this->add('layout', 'C8', 'S2', Issues::INFO, $first['id'],
                "“{$layer}” only holds the text “{$first['text']}” and paints nothing: a wrapper the text can stand without, which the import gives a node of its own.",
                "Remove the frame “{$layer}”, its text taking its place (its sizing and alignment the frame's).");
        }
    }

    // Pre:  $node is a frame whose one child is $text, a text
    // Post: returns whether it paints nothing of its own (no visible fill, stroke or effect, no padding, clip, size
    //       limit or property connection) and is its text's box, within Box::SLACK on both axes: a frame larger than
    //       its text lays it out (a fixed height, a row that spreads it), which a text alone cannot
    private static function wrapper(array $node, array $text): bool
    {
        $visible = static fn (array $list): bool => array_filter($list, static fn (mixed $p): bool => is_array($p) && ($p['visible'] ?? true) !== false) !== [];
        [$own, $inner] = [self::box($node), self::box($text)];

        return $own !== null && $inner !== null && abs($own['w'] - $inner['w']) <= Box::SLACK && abs($own['h'] - $inner['h']) <= Box::SLACK
            && !$visible($node['fills'] ?? []) && !$visible($node['strokes'] ?? []) && !$visible($node['effects'] ?? [])
            && array_sum(array_map(static fn (string $k): float => (float) ($node[$k] ?? 0), ['paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft'])) === 0.0
            && ($node['clipsContent'] ?? false) !== true && !isset($node['componentPropertyReferences'])
            // A size limit lays its text out: a column's maximum width is a layout, not a wrapper.
            && array_filter(['minWidth', 'maxWidth', 'minHeight', 'maxHeight'], static fn (string $k): bool => isset($node[$k])) === [];
    }

    // Pre:  $snapshot is a component set's snapshot
    // Post: records contract.hover (C9 · S8), a warning, for a hover variant whose Default has no prototype into it
    //       (While hovering or Mouse enter → Change to it, Looks::prototype()): the section's State=Hover, and a card's
    //       (snapshot itemHovers). C9 times a hover by that prototype; without it, the import gives the hover role's
    //       Brand timing (fast, ease out)
    private function hovers(array $snapshot): void
    {
        $name = (string) $snapshot['root']['name'];
        ['versions' => $versions, 'hovers' => $hovers] = $this->versions->select($snapshot);
        foreach ($hovers as $bp => $hover) {
            $version = $versions[$bp] ?? null;
            if ($version !== null && Looks::prototype($version['tree']['interactions'] ?? [], (string) $hover['nodeId']) === null) {
                $this->add('hover', 'C9', 'S8', Issues::INFO, (string) $hover['nodeId'],
                    "The hover of “{$name}” has no prototype from its Default (While hovering → Change to the hover variant): it takes the Brand's fast duration and its ease out, not Figma's timing.",
                    "Give the Default variant of “{$name}” the prototype interaction While hovering → Change to its State=Hover variant, with the animation the hover should have.");
            }
        }
        foreach ($snapshot['itemHovers'] ?? [] as $component => $hover) {
            // An icon's or a button's hover is its button's prototype's (C15, C5), not its own.
            $declared = CmsDeclaration::componentDeclares($snapshot, (string) $component, CmsDeclaration::ICON) || $this->isButton(['type' => 'INSTANCE', 'componentId' => (string) $component]);
            if (!$declared && Looks::prototype($hover['interactions'] ?? [], (string) $hover['nodeId']) === null) {
                $set = $snapshot['components'][$component]['set'] ?? null;
                $card = (string) (is_string($set) ? ($snapshot['componentSets'][$set]['name'] ?? $set) : ($snapshot['components'][$component]['name'] ?? $component));
                $this->add('hover', 'C9', 'S8', Issues::INFO, (string) $hover['nodeId'],
                    "The card “{$card}” has a hover variant and no prototype into it (While hovering → Change to it): it takes the Brand's fast duration and its ease out, not Figma's timing.",
                    "Give the card's variant “{$card}” the prototype interaction While hovering → Change to its State=Hover variant, with the animation the hover should have.");
            }
        }
    }

    // Pre:  $snapshot is a component set's snapshot; $versions its versions (versions()), narrowest first
    // Post: records contract.menu (C16 · S11), a warning, for a global with no Menu property whose narrowest version
    //       hides a text or an instance its widest shows and shows a layer its widest hides: a phone menu drawn
    //       without C16, which the import leaves out
    private function menus(array $snapshot, array $versions): void
    {
        if (!Interpreter::isGlobal($snapshot) || Versions::roles($snapshot['root']['properties'])['menu'] !== null || count($versions) < 2) {
            return;
        }
        $shown = function (array $variant): array {
            $out = [];
            foreach ($this->layers($variant['tree']) as $entry) {
                if ($entry['component'] === null && $entry['path'] !== []) {
                    $out[self::path($entry['path'])] = ['visible' => $entry['visible'], 'type' => (string) ($entry['node']['type'] ?? '')];
                }
            }

            return $out;
        };
        [$narrow, $wide] = [$shown(reset($versions)), $shown(end($versions))];
        $hidden = array_keys(array_filter($wide, static fn (array $l, string $path): bool => $l['visible'] && in_array($l['type'], ['TEXT', 'INSTANCE'], true) && ($narrow[$path]['visible'] ?? true) === false, ARRAY_FILTER_USE_BOTH));
        $revealed = array_keys(array_filter($narrow, static fn (array $l, string $path): bool => $l['visible'] && ($wide[$path]['visible'] ?? true) === false, ARRAY_FILTER_USE_BOTH));
        if ($hidden !== [] && $revealed !== []) {
            $name = (string) $snapshot['root']['name'];
            $this->add('menu', 'C16', 'S11', Issues::WARNING, null,
                sprintf('“%s” hides %s on phones and shows %s instead, with no Menu property: a phone menu drawn without C16, which the import leaves out.', $name, self::names($hidden), self::names($revealed)),
                "Declare the menu of “{$name}” as C16 says: the Menu property (Closed, Open), the toggle an icon instance whose prototype opens it, and the panel the Open variant shows.");
        }
    }

    // Pre:  $node is a REST layer
    // Post: returns its absoluteBoundingBox as {x, y, w, h}, or null when it has none
    private static function box(array $node): ?array
    {
        $b = $node['absoluteBoundingBox'] ?? null;

        return is_array($b) && isset($b['x'], $b['y'], $b['width'], $b['height']) ? ['x' => (float) $b['x'], 'y' => (float) $b['y'], 'w' => (float) $b['width'], 'h' => (float) $b['height']] : null;
    }

    // Pre:  $snapshot is a component set's or component's snapshot
    // Post: records contract.landmark, a warning, when the root's mark (TagMark, on the set's name) is not what it
    //       may declare (Interpreter::rootTag()): a global (CMS: global) without one of TagMark::LANDMARKS, or with
    //       another mark (C11 · S1); a module with any (C7 · S1). The root renders as a div then
    private function rootLandmark(array $snapshot): void
    {
        $name = (string) $snapshot['root']['name'];
        $mark = TagMark::of($name);
        $landmarks = '#' . implode(', #', TagMark::LANDMARKS);
        if (Interpreter::isGlobal($snapshot) && !in_array($mark, TagMark::LANDMARKS, true)) {
            $this->add('landmark', 'C11', 'S1', Issues::WARNING, null,
                ($mark === null ? "“{$name}” is a global (CMS: global) whose set's name declares no landmark" : "“{$name}” is a global whose set's name marks #{$mark}, which is no landmark")
                    . ": its root renders as a <div>, so the page takes no navigation or footer landmark from it. Mark the set's name with its landmark ({$landmarks}).",
                "Mark the name of the set “{$name}” with its landmark" . ($mark === null ? '' : " instead of #{$mark}") . ': #nav for a navigation (the site layout wraps it in the page\'s header), #footer for a footer, #header for a whole header the layout does not wrap.');
        } elseif (!Interpreter::isGlobal($snapshot) && $mark !== null) {
            $this->add('landmark', 'C7', 'S1', Issues::WARNING, null,
                "“{$name}” is a module, whose root is the block's box inside the Section block's <section>: its set's name takes no mark (#{$mark}), and its root renders as a <div>. Remove the mark, or declare the section a global (CMS: global) when every page shows it.",
                "Remove the mark #{$mark} from the name of the set “{$name}”" . (in_array($mark, TagMark::LANDMARKS, true) ? ', or declare the set a global (a line CMS: global in its description) when every page shows it.' : '.'));
        }
    }

    // Pre:  $layers are a version's (layers()), labelled $version
    // Post: records contract.landmark (C7 · S4), a warning, for every layer whose name marks a landmark (#nav,
    //       #header, #footer): a landmark is a global's root, which its set's name marks, so the layer renders as its
    //       role's tag and the mark is left out of its name
    private function layerLandmarks(array $layers, string $version): void
    {
        foreach ($layers as $entry) {
            $mark = TagMark::of((string) $entry['node']['name']);
            if ($entry['path'] === [] && $entry['component'] === null || !in_array($mark, TagMark::LANDMARKS, true)) {
                continue;
            }
            $layer = self::path($entry['path']) ?: (string) $entry['node']['name'];
            $of = $entry['component'] === null ? '' : " in the component “{$entry['component']}”";
            $this->find("landmark:{$entry['component']}:{$layer}", $version, [
                'code' => 'landmark', 'rule' => 'C7', 'step' => 'S4', 'severity' => Issues::WARNING,
                'message' => "“{$layer}”{$of}{in} marks #{$mark}, a landmark, which only a global's set name declares: it renders as its own tag, and the mark is left out of its name.",
                'fix' => "Remove the mark #{$mark} from “{$layer}”{$of}; to make the section a {$mark} landmark, mark its set's name instead (a global).",
                'figmaId' => $entry['component'] === null ? (string) $entry['node']['id'] : null,
            ]);
        }
    }

    // Pre:  $layers are a version's (layers()), labelled $version
    // Post: records contract.mask (C8 · S2), an error, for every shown mask layer (isMask): the CMS draws no mask,
    //       so the layer would show as a shape over the layers it masks; a frame's clip, with its corner radius,
    //       or an image fill that holds the masked result draws the same crop
    private function masks(array $layers, string $version): void
    {
        foreach ($layers as $entry) {
            $node = $entry['node'];
            if (!$entry['visible'] || ($node['isMask'] ?? false) !== true) {
                continue;
            }
            $layer = self::path($entry['path']) ?: (string) $node['name'];
            $of = $entry['component'] === null ? '' : " in the component “{$entry['component']}”";
            $this->find("mask:{$entry['component']}:{$layer}", $version, [
                'code' => 'mask', 'rule' => 'C8', 'step' => 'S2', 'severity' => Issues::ERROR,
                'message' => "“{$layer}”{$of}{in} is a mask, which the CMS cannot draw: it would show as a shape over the layers it masks. Crop with a frame instead (Clip content, with the corner radius of the crop), or bake the masked result into an image fill.",
                'fix' => "Replace the mask “{$layer}”{$of} with a frame that clips its content (Clip content, with the corner radius of the crop), or bake the masked result into an image fill.",
                'figmaId' => $entry['component'] === null ? (string) $node['id'] : null,
            ]);
        }
    }

    // Pre:  $layers are the widest version's (layers()), labelled $version: its runs are a text's content
    //       (RichText), another version's being interpret.versions.text's
    // Post: records C18, an error, for every shown text with a range styled apart that no text mark declares
    //       (docs/figma/TEXT-MARKS.md): a change of colour, gradient or font that is neither bold, italic nor a link and
    //       uses no Marks/<name> style (Normalize::runs()'s 'other'), or a range whose paint style and text style name
    //       two marks; rich text keeps only bold, italic and links, so such a range would lose its look. A link's
    //       underline is one: a link in a text takes the text's look, so its message names the Marks/Link recipe (F14)
    private function textRuns(array $layers, string $version): void
    {
        foreach ($layers as $entry) {
            $node = $entry['node'];
            if (!$entry['visible'] || ($node['type'] ?? null) !== 'TEXT') {
                continue;
            }
            $runs = Normalize::runs($node, $this->snapshot['styles'] ?? []);
            $changes = array_values(array_unique(array_merge([], ...array_column($runs, 'other'))));
            if ($changes === []) {
                continue;
            }
            $underlined = array_filter($runs, static fn (array $run): bool => $run['link'] !== null && in_array('decoration', $run['other'], true)) !== [];
            $layer = self::path($entry['path']) ?: (string) $node['name'];
            $of = $entry['component'] === null ? '' : " in the component “{$entry['component']}”";
            $two = in_array('marks', $changes, true);
            $what = implode(', ', array_map(static fn (string $change): string => self::RUN_CHANGES[$change] ?? $change, array_diff($changes, ['marks'])));
            $this->find("text_run:{$entry['component']}:{$layer}", $version, [
                'code' => 'text_run', 'rule' => 'C18', 'step' => 'S4', 'severity' => Issues::ERROR,
                'message' => $two
                    ? "“{$layer}”{$of}{in} has a range whose paint style and text style name two text marks: a range takes one mark, so name its two styles Marks/<the same name>."
                    : "Part of “{$layer}”{$of}{in} changes {$what} with no text mark: rich text keeps only bold, italic and links, so that part would take the text's own style. Give it a text mark: a paint style Marks/<name> for its colour or gradient, a text style Marks/<name> for its font, of the Brand's Figma foundations; or give it the text's own style."
                        . ($underlined ? " A link's underline is such a change: a link in a text takes the text's look, with no line, so a text mark draws it, a text style Marks/Link with Underline in the text's font, its size bound to no variable." : ''),
                'fix' => $two
                    ? "Name the paint style and the text style of that range of “{$layer}”{$of} Marks/<one name>, or keep one of them."
                    : "Apply a Marks/<name> paint style (its colour or gradient) or text style (its font) to the part of “{$layer}”{$of} that changes {$what}, then export the foundations again; or give that part the text's own style."
                        . ($underlined ? ' For the underlined link, apply a text style Marks/Link with Underline, in the text\'s font and its size bound to no variable.' : ''),
                'figmaId' => $entry['component'] === null ? (string) $node['id'] : null,
            ]);
        }
    }

    // Pre:  $layers are a version's (layers()), labelled $version
    // Post: records C8, a warning, for every shown frame or text with a maximum width, but an image's and a button
    //       or link's (its style): a maximum keeps a layout only at some widths and leaves the rest of a wider
    //       screen empty (Ilumnia's 547 px service column), so columns share their row as Fill and a column that
    //       keeps its share has a fixed width (the CMS keeps it as a fraction of the row); a maximum is a last
    //       resort, for an image or a line length that must not grow. The content width's maximum is no such
    //       maximum (contentWidth())
    private function maxima(array $layers, string $version): void
    {
        foreach ($layers as $entry) {
            $node = $entry['node'];
            $type = (string) ($node['type'] ?? '');
            $image = in_array('image', array_column(Normalize::paints($node['fills'] ?? []), 'type'), true);
            $max = $node['maxWidth'] ?? null;
            if (!$entry['visible'] || !is_numeric($max) || (float) $max >= 960.0 || $type === 'TEXT' || $image || $this->isButton($node) || $this->capped($node) || !in_array($type, self::FRAMES, true)) {
                continue;
            }
            $kids = array_values(array_filter($node['children'] ?? [], static fn (mixed $c): bool => is_array($c) && ($c['visible'] ?? true) !== false));
            if ($kids !== [] && array_filter($kids, static fn (array $c): bool => ($c['type'] ?? null) !== 'TEXT') === []) {
                continue;
            }
            $layer = self::path($entry['path']) ?: (string) $node['name'];
            $of = $entry['component'] === null ? '' : " in the component “{$entry['component']}”";
            $px = Numbers::format((float) $max);
            $this->find("max:{$entry['component']}:{$layer}", $version, [
                'code' => 'layout', 'rule' => 'C8', 'step' => 'S3', 'severity' => Issues::WARNING,
                'message' => "“{$layer}”{$of}{in} has a maximum width ({$px} px): a maximum keeps a layout only at some widths and leaves the rest of a wider screen empty. Let columns share their row as Fill, or give a column that keeps its share a fixed width (the CMS keeps it as a fraction of the row); keep a maximum only for an image or a line length that must not grow.",
                'fix' => "Remove the maximum width of “{$layer}”{$of} and let it fill, or give it a fixed width; keep a maximum only for an image or a line length.",
                'figmaId' => $entry['component'] === null ? (string) $node['id'] : null,
            ]);
        }
    }

    // Pre:  $layers are a version's (layers()), labelled $version; $widest is whether it is the widest version
    // Post: when the foundations declare a content width, records C8 · S2 warnings on the section's own layers, the
    //       frame that holds its content being one the content width caps (capped()), which fills the section,
    //       centred, and carries the page margin, as a library block's one element does (docs/specs/LAYOUT.md): no
    //       such frame in the widest version (the content grows with the screen); a root it caps that draws a
    //       background (the background stops at the content width too); a frame around one it caps that pads its
    //       sides (the margin is then outside the content width); one it caps that its parent does not centre (it
    //       sits at a side on a wider screen)
    private function contentWidth(array $layers, string $version, bool $widest): void
    {
        if ($this->contentWidth === null) {
            return;
        }
        $name = (string) $this->snapshot['root']['name'];
        $byId = [];
        foreach ($layers as $entry) {
            $byId[(string) $entry['node']['id']] = $entry;
        }
        $label = static fn (array $entry): string => self::path($entry['path']) ?: $name;
        $capped = array_values(array_filter($layers, fn (array $entry): bool => $entry['component'] === null && $entry['visible'] && $this->capped($entry['node'])));
        $finding = static fn (string $message, string $fix, ?string $figmaId): array => ['code' => 'content_width', 'rule' => 'C8', 'step' => 'S2', 'severity' => Issues::WARNING, 'message' => $message, 'fix' => $fix, 'figmaId' => $figmaId];
        if ($capped === [] && $widest) {
            $this->find('content-width', $version, $finding(
                "the content of “{$name}” grows with the screen: no frame of it has its maximum width bound to the foundations' “content-width”, so on a screen wider than the content width it keeps growing where the CMS's blocks stop.",
                "Put the content of “{$name}” in a frame (Container) that fills the section, centred, with its maximum width bound to the variable “content-width” and the page margin as its side padding; the root keeps its background and its top and bottom padding.",
                null,
            ));
        }
        foreach ($capped as $entry) {
            $node = $entry['node'];
            $layer = $label($entry);
            $parent = $entry['ancestors'] === [] ? null : $byId[(string) end($entry['ancestors'])]['node'];
            if ($parent === null && Normalize::paints($node['fills'] ?? []) !== []) {
                $this->find('content-width:background', $version, $finding(
                    "“{$name}”{in} draws its background on the frame the content width caps, so on a wider screen the background stops at the content width too.",
                    "Keep the background, and the top and bottom padding, on the root of “{$name}”, and put its content in a Container that fills it, centred, with its maximum width bound to “content-width” and the page margin as its side padding.",
                    null,
                ));
            }
            foreach ($entry['ancestors'] as $id) {
                $around = $byId[$id];
                if ((float) ($around['node']['paddingLeft'] ?? 0) > 0 || (float) ($around['node']['paddingRight'] ?? 0) > 0) {
                    $this->find("content-width:margin:{$label($around)}", $version, $finding(
                        "“{$label($around)}”{in} pads its sides around “{$layer}”, the frame the content width caps: the page margin then lies outside the content width, as no CMS block draws it.",
                        "Move the side padding of “{$label($around)}” to “{$layer}”, the frame whose maximum width is “content-width”.",
                        $around['component'] === null ? (string) $around['node']['id'] : null,
                    ));
                }
            }
            if ($parent !== null && !self::centres($parent)) {
                $this->find("content-width:centre:{$layer}", $version, $finding(
                    "“{$layer}”{in} is capped at the content width, but its parent does not centre it: on a screen wider than the content width it sits at one side.",
                    "Centre “{$layer}” in its parent (the parent's alignment Center).",
                    (string) $node['id'],
                ));
            }
        }
    }

    // Pre:  $node is a layer
    // Post: returns whether its maximum width is bound to the foundations' content width
    private function capped(array $node): bool
    {
        return $this->contentWidth !== null && ($node['boundVariables']['maxWidth']['id'] ?? null) === $this->contentWidth;
    }

    // Pre:  $parent is a layer
    // Post: returns whether its auto layout centres a child across a column, or along a row
    private static function centres(array $parent): bool
    {
        return match ($parent['layoutMode'] ?? 'NONE') {
            'VERTICAL' => ($parent['counterAxisAlignItems'] ?? 'MIN') === 'CENTER',
            'HORIZONTAL' => ($parent['primaryAxisAlignItems'] ?? 'MIN') === 'CENTER',
            default => false,
        };
    }

    // Pre:  $versions are versions()'; $items are version => the ids of the section's own C6 run layers
    // Post: reports C3: every shown text of the section (not inside an instance, nor a C6 run) is connected to a
    //       TEXT property of the set in every version, to the same one; every connection names a definition of
    //       its type; a definition no layer of any variant connects to is a warning
    private function fields(array $snapshot, array $versions, array $items): void
    {
        $definitions = $snapshot['root']['definitions'] ?? null;
        $name = (string) $snapshot['root']['name'];
        if (!is_array($definitions)) {
            $this->add('field', 'C3', 'S5', Issues::ERROR, null, "the snapshot of “{$name}” holds no component property definitions (it was pulled before the importer kept them): pull it again.", "Pull “{$name}” again (php craft fields-library/figma/pull), so the plan reads its properties.");

            return;
        }
        $texts = [];
        $many = count($versions) > 1;
        foreach ($versions as $label => $variant) {
            $skip = array_flip($items[$label] ?? []);
            foreach ($this->layers($variant['tree']) as $entry) {
                $node = $entry['node'];
                if ($entry['path'] === [] || $entry['component'] !== null || isset($skip[(string) $node['id']]) || array_intersect_key($skip, array_flip($entry['ancestors'])) !== []) {
                    continue;
                }
                $layer = self::path($entry['path']);
                foreach (self::REFERENCES as $what => $type) {
                    $key = $node['componentPropertyReferences'][$what] ?? null;
                    if (!is_string($key)) {
                        continue;
                    }
                    $definition = $definitions[$key] ?? null;
                    $on = ['characters' => 'text', 'visible' => 'visibility', 'mainComponent' => 'instance'][$what];
                    $kind = self::typeName($type);
                    $property = self::label($key);
                    if (!is_array($definition)) {
                        $this->add('field', 'C3', 'S5', Issues::ERROR, (string) $node['id'], "the {$on} of “{$layer}” is connected to a property the set does not define (“{$property}”): connect it to one of its {$kind} properties.", "Reconnect the {$on} of “{$layer}” to a {$kind} property of the set.");
                    } elseif ($definition['type'] !== $type) {
                        $this->add('field', 'C3', 'S5', Issues::ERROR, (string) $node['id'], "the {$on} of “{$layer}” is connected to “{$property}”, a " . self::typeName((string) $definition['type']) . " property: connect it to a {$kind} property.", "Connect the {$on} of “{$layer}” to a {$kind} property instead of “{$property}”.");
                    }
                }
                if (($node['type'] ?? null) === 'TEXT' && $entry['visible']) {
                    $texts[$layer] ??= ['id' => (string) $node['id'], 'name' => (string) $node['name'], 'versions' => []];
                    $texts[$layer]['versions'][$label] = self::textProperty($node);
                }
            }
        }

        $free = [];
        foreach ($definitions as $key => $definition) {
            if (($definition['type'] ?? null) === 'TEXT') {
                $free[self::label((string) $key)] = true;
            }
        }
        foreach ($texts as $layer => $text) {
            $connected = array_filter($text['versions'], static fn (?string $key): bool => $key !== null && ($definitions[$key]['type'] ?? null) === 'TEXT');
            $unconnected = array_keys(array_filter($text['versions'], static fn (?string $key): bool => $key === null));
            $properties = array_values(array_unique($connected));
            if (count($properties) > 1) {
                $each = implode(', ', array_map(static fn (string $version, string $key): string => '“' . self::label($key) . "” in {$version}", array_keys($connected), $connected));
                $this->add('field', 'C3', 'S9', Issues::ERROR, $text['id'], "“{$layer}” is connected to {$each}: connect it to one text property in every version.", "Connect “{$layer}” to one text property in every version (now {$each}).");
            } elseif ($properties === [] && array_filter($text['versions'], static fn (?string $key): bool => $key !== null) === []) {
                $exists = isset($free[$text['name']]);
                $this->add('field', 'C3', 'S5', Issues::ERROR, $text['id'],
                    $exists ? "“{$layer}” is not connected to a text property: connect it to “{$text['name']}”." : "“{$layer}” has no text property: create one (e.g. “{$text['name']}”) and connect it.",
                    ($exists ? "Connect the text “{$layer}” to the text property “{$text['name']}”" : "Create the text property “{$text['name']}” and connect it to the text “{$layer}”") . ($many ? ' in every version.' : '.'));
            } elseif ($properties !== [] && $unconnected !== []) {
                $property = self::label($properties[0]);
                $this->add('field', 'C3', 'S9', Issues::ERROR, $text['id'], "“{$layer}” is not connected to a text property in " . self::names($unconnected, false) . ": connect it there to “{$property}”, as in " . self::names(array_keys($connected), false) . ' (a duplicate loses its connections).',
                    "Connect “{$layer}” to the text property “{$property}” in " . self::names($unconnected, false) . ', as in ' . self::names(array_keys($connected), false) . '.');
            }
        }

        // A definition is used by a connection of any variant's own layers (an instance's layers connect to its own
        // component's properties).
        $used = [];
        foreach ($snapshot['variants'] as $variant) {
            foreach ($this->layers($variant['tree']) as $entry) {
                if ($entry['component'] === null) {
                    foreach ((array) ($entry['node']['componentPropertyReferences'] ?? []) as $key) {
                        $used[(string) $key] = true;
                    }
                }
            }
        }
        foreach ($definitions as $key => $definition) {
            $type = (string) ($definition['type'] ?? '');
            if (isset(array_flip(self::REFERENCES)[$type]) && !isset($used[(string) $key])) {
                $kind = self::typeName($type);
                $this->add('field', 'C3', 'S5', Issues::WARNING, null, 'the ' . $kind . ' property “' . self::label((string) $key) . "” of “{$name}” is connected to no layer: connect it, or delete it.", 'Connect the ' . $kind . ' property “' . self::label((string) $key) . '” to its layer, or delete it.');
            }
        }
    }

    // Pre:  the finding is one version's ($version) of a layer keyed $key
    // Post: it is recorded once per key, with every version it is found in
    private function find(string $key, string $version, array $finding): void
    {
        $this->findings[$key] ??= $finding + ['versions' => []];
        if (!in_array($version, $this->findings[$key]['versions'], true)) {
            $this->findings[$key]['versions'][] = $version;
        }
    }

    // Pre:  $labels are the version labels
    // Post: every finding is reported, its '{in}' naming its versions when it is not in all of them
    private function flush(array $labels): void
    {
        foreach ($this->findings as $finding) {
            $finding['versions'] = array_values(array_intersect($labels, $finding['versions']));
            $in = count($labels) > 1 && count($finding['versions']) < count($labels) ? ' in ' . self::names($finding['versions'], false) : '';
            $this->add($finding['code'], $finding['rule'], $finding['step'], $finding['severity'], $finding['figmaId'], str_replace('{in}', $in, $finding['message']), str_replace('{in}', $in, $finding['fix']), ['versions' => $finding['versions']]);
        }
        $this->findings = [];
    }

    // Pre:  $code is a rule's code ('tree'); $rule and $step cite the contract (C2, S9); $message and $fix are written
    //       for the designer
    // Post: the issue contract.<code> is recorded, its message '<rule> · <step>: <message>' (the first letter up)
    private function add(string $code, string $rule, string $step, string $severity, ?string $figmaId, string $message, string $fix, array $data = []): void
    {
        $this->issues->add("contract.{$code}", $severity, null, "{$rule} · {$step}: " . self::upperFirst($message), ['rule' => $rule, 'step' => $step, 'fix' => $fix, 'figmaId' => $figmaId] + $data);
    }

    // Pre:  $node is a layer
    // Post: returns whether it can be a list's item (C6): an instance, a text no property declares, a layer with an
    //       image fill, or a container holding such a text or image of its own (not inside an instance). A text
    //       connected to a text property is a field the design declares (Address line 1, Address line 2), and a
    //       container that only arranges instances or draws shapes is a layout
    private function isItem(array $node): bool
    {
        $type = (string) ($node['type'] ?? '');
        if ($type === 'TEXT') {
            return self::textProperty($node) === null;
        }
        if ($type === 'INSTANCE' || in_array('image', array_column(Normalize::paints($node['fills'] ?? []), 'type'), true)) {
            return true;
        }

        return in_array($type, self::CONTAINERS, true) && array_filter($node['children'] ?? [], fn (mixed $child): bool => is_array($child) && ($child['type'] ?? null) !== 'INSTANCE' && $this->isItem($child)) !== [];
    }

    // Pre:  $nodes are sibling layers
    // Post: returns whether they are all instances of one component, or of components of one set
    private function oneComponent(array $nodes): bool
    {
        $keys = array_map(fn (array $node): ?string => ($node['type'] ?? null) === 'INSTANCE' ? $this->componentKey($node) : null, $nodes);

        return !in_array(null, $keys, true) && count(array_unique($keys)) === 1;
    }

    // Pre:  $node is a layer
    // Post: returns what two versions' layers must share (C2): 'text', 'container', 'instance:<set or component
    //       id>', or the lower-case type of a shape
    private function kindOf(array $node): string
    {
        $type = (string) ($node['type'] ?? '');

        return match (true) {
            $type === 'TEXT' => 'text',
            $type === 'INSTANCE' => 'instance:' . $this->componentKey($node),
            in_array($type, self::CONTAINERS, true) => 'container',
            default => strtolower($type),
        };
    }

    // Pre:  $node is a layer
    // Post: returns what it is in a message: 'a text', 'an instance of “Button”', 'a frame', 'a rectangle'
    private function describe(array $node): string
    {
        return ($node['type'] ?? null) === 'INSTANCE'
            ? 'an instance of “' . $this->componentName($node) . '”'
            : self::article(self::typeName((string) ($node['type'] ?? 'layer')));
    }

    // Pre:  $node is a layer
    // Post: returns whether it is a button or link instance: an instance map.json declares (C5), as Interpret
    //       classifies it
    private function isButton(array $node): bool
    {
        return ($node['type'] ?? null) === 'INSTANCE' && $this->mapping->declaresButton(Layers::instance($node, $this->snapshot));
    }

    // Pre:  $node is an INSTANCE layer
    // Post: returns its main component's set id, else its component id
    private function componentKey(array $node): string
    {
        $id = (string) ($node['componentId'] ?? '');

        return (string) ($this->snapshot['components'][$id]['set'] ?? $id);
    }

    // Pre:  $node is an INSTANCE layer
    // Post: returns the name of its main component's set, else of its component, else the layer's name
    private function componentName(array $node): string
    {
        $component = $this->snapshot['components'][(string) ($node['componentId'] ?? '')] ?? null;
        $set = is_array($component) && $component['set'] !== null ? ($this->snapshot['componentSets'][$component['set']]['name'] ?? null) : null;

        return (string) ($set ?? (is_array($component) ? $component['name'] : $node['name']));
    }

    // Pre:  $node is a layer
    // Post: returns the key of the text property its characters are connected to, or null
    private static function textProperty(array $node): ?string
    {
        $key = $node['componentPropertyReferences']['characters'] ?? null;

        return is_string($key) ? $key : null;
    }

    // Pre:  $a and $b are layers
    // Post: returns whether both are connected to a text property, and to different ones
    private static function otherProperty(array $a, array $b): bool
    {
        return self::textProperty($a) !== null && self::textProperty($b) !== null && self::textProperty($a) !== self::textProperty($b);
    }

    // Pre:  $node is a layer
    // Post: returns how many TEXT layers it and its descendants hold
    private static function textCount(array $node): int
    {
        $count = ($node['type'] ?? null) === 'TEXT' ? 1 : 0;
        foreach ($node['children'] ?? [] as $child) {
            $count += is_array($child) ? self::textCount($child) : 0;
        }

        return $count;
    }

    // Pre:  $node is a layer
    // Post: returns its children keyed by name, a repeated name by its rank ('Card#1'), as {node, label}: the
    //       label shows the rank from the second on ('Card (2)')
    private static function keyed(array $node): array
    {
        $out = [];
        $seen = [];
        foreach ($node['children'] ?? [] as $child) {
            if (!is_array($child)) {
                continue;
            }
            $name = (string) $child['name'];
            $rank = $seen[$name] = ($seen[$name] ?? -1) + 1;
            $out[$rank > 0 ? "{$name}#{$rank}" : $name] = ['node' => $child, 'label' => $rank > 0 ? sprintf('%s (%d)', $name, $rank + 1) : $name];
        }

        return $out;
    }

    // Pre:  $type is a component property type ('INSTANCE_SWAP')
    // Post: returns it as a message names it ('instance swap')
    private static function typeName(string $type): string
    {
        return strtolower(str_replace('_', ' ', $type));
    }

    // Pre:  $path lists layer labels
    // Post: returns them joined with ' › '
    private static function path(array $path): string
    {
        return implode(self::SEP, $path);
    }

    // Pre:  $names is a non-empty list; $quote quotes each one
    // Post: returns them as English prose: 'A', 'A and B', 'A, B and C'
    private static function names(array $names, bool $quote = true): string
    {
        $names = array_map(static fn (string $name): string => $quote ? "“{$name}”" : $name, array_values($names));
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names) . " and {$last}";
    }

    // Pre:  $noun is a lower-case noun
    // Post: returns it with its indefinite article
    private static function article(string $noun): string
    {
        return (preg_match('/^[aeiou]/', $noun) === 1 ? 'an ' : 'a ') . $noun;
    }

    // Pre:  none
    // Post: returns $text with its first letter in upper case
    private static function upperFirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    // Pre:  $node is a REST layer
    // Post: returns whether it carries a prototype URL/hyperlink action (e.g. a clickable card)
    private static function hasLinkInteraction(array $node): bool
    {
        if (isset($node['hyperlink']) && is_array($node['hyperlink'])) {
            return true;
        }
        foreach ($node['interactions'] ?? [] as $interaction) {
            foreach ($interaction['actions'] ?? [] as $action) {
                if (is_array($action) && (($action['type'] ?? null) === 'URL' || isset($action['url']))) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $key is a component property's key as Figma gives it ('Label#12:3')
    // Post: returns its label as a message quotes it (Naming::quote()): property keys stay raw in the snapshot, which
    //       layers reference them by, so the fold is here
    private static function label(string $key): string
    {
        return Naming::quote(Naming::propertyLabel($key));
    }
}
