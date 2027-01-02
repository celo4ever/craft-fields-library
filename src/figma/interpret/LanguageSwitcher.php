<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;

/**
 * Recognizes a language switcher container (either declared via `CMS: language-switcher` or named like a language
 * switcher holding two or more short language code items such as EN / ES), collapses its items into a single
 * dynamic link template node (`tag: 'a'`), and stores the active pill's visual diff under `current`
 * (`aria-[current=true]:`) so it follows `currentSite` instead of being baked onto the first item. Pure.
 *
 * @internal
 */
final class LanguageSwitcher
{
    private const SWITCHER_NAME = '/^(?:language|lang|locale|idioma)[\s_-]*(?:switcher|selector|toggle|nav|menu|links)?$/i';

    private const LANG_CODE = '/^[A-Za-z]{2}(?:-[A-Za-z]{2})?$/D';

    // Pre:  $nodes is id => structure node in pre-order (after Lists::collapse()); $snapshot is the figma-snapshot@1
    // Post: returns $nodes with any detected language switcher collapsed to a container marked
    //       'languageSwitcher' => ['labels' => [...], 'link' => $linkId] and a single child link node carrying
    //       the active item's visual diff as 'current' when one differs from the inactive items
    public static function collapse(array $nodes, array $snapshot = []): array
    {
        $rootDeclared = CmsDeclaration::declares($snapshot['root']['description'] ?? null, CmsDeclaration::LANGUAGE_SWITCHER);
        $ids = array_keys($nodes);
        foreach ($ids as $id) {
            if (!isset($nodes[$id]) || ($nodes[$id]['role'] ?? null) !== 'container') {
                continue;
            }
            $node = $nodes[$id];
            $children = $node['children'] ?? [];
            if (count($children) < 2) {
                continue;
            }
            $declared = ($node['parent'] === null && $rootDeclared)
                || self::isSwitcherName((string) ($node['label'] ?? ''));
            if (!$declared) {
                continue;
            }
            $items = [];
            foreach ($children as $childId) {
                $child = $nodes[$childId] ?? null;
                if ($child === null) {
                    $items = [];
                    break;
                }
                $label = self::itemLabel($nodes, $childId);
                if ($label === null || preg_match(self::LANG_CODE, $label) !== 1) {
                    $items = [];
                    break;
                }
                $items[] = ['id' => $childId, 'label' => strtoupper($label)];
            }
            if (count($items) < 2) {
                continue;
            }
            $labels = array_column($items, 'label');
            if (count(array_unique($labels)) < 2) {
                continue;
            }

            $activeIndex = self::activeIndex($nodes, $items);
            $inactiveIndex = $activeIndex === 0 ? 1 : 0;
            $baseId = $items[$inactiveIndex]['id'];
            $activeId = $items[$activeIndex]['id'];

            $template = $nodes[$baseId];
            $template['role'] = 'text';
            $template['tag'] = 'a';
            $template['label'] = 'Language link';
            $template['children'] = [];
            $template['languageLink'] = true;

            $diff = self::visualDiff($nodes, $baseId, $activeId);
            if ($diff !== null) {
                $template['current'] = $diff;
            }

            // Drop all original switcher children and their subtrees.
            foreach ($children as $childId) {
                foreach (self::subtree($nodes, $childId) as $removeId) {
                    unset($nodes[$removeId]);
                }
            }
            $nodes[$baseId] = $template;
            $nodes[$id]['children'] = [$baseId];
            $nodes[$id]['languageSwitcher'] = ['labels' => $labels, 'link' => $baseId];
        }

        return $nodes;
    }

    // Pre:  $label is a node label
    // Post: returns whether it names a language switcher container
    private static function isSwitcherName(string $label): bool
    {
        return preg_match(self::SWITCHER_NAME, trim($label)) === 1;
    }

    // Pre:  $nodes maps id => node; $id is a switcher item node
    // Post: returns its trimmed text label if it is a text node or a container holding one text node, else null
    private static function itemLabel(array $nodes, string $id): ?string
    {
        $node = $nodes[$id];
        if (($node['role'] ?? null) === 'text') {
            $text = trim((string) ($node['content'] ?? ''));

            return $text !== '' ? $text : null;
        }
        $kids = $node['children'] ?? [];
        if (count($kids) !== 1 || !isset($nodes[$kids[0]]) || ($nodes[$kids[0]]['role'] ?? null) !== 'text') {
            return null;
        }
        $text = trim((string) ($nodes[$kids[0]]['content'] ?? ''));

        return $text !== '' ? $text : null;
    }

    // Pre:  $items are the candidate switcher items [{id, label}]
    // Post: returns the index of the item carrying the active look (the one whose fills/strokes/color differ from
    //       the others, or the first with a visible fill), defaulting to 0
    private static function activeIndex(array $nodes, array $items): int
    {
        $signatures = array_map(static fn (array $item): string => json_encode(self::paintOf($nodes, $item['id']), JSON_THROW_ON_ERROR), $items);
        $counts = array_count_values($signatures);
        if (count($counts) >= 2) {
            foreach ($signatures as $i => $sig) {
                if ($counts[$sig] === 1) {
                    return $i;
                }
            }
        }
        foreach ($items as $i => $item) {
            $paint = self::paintOf($nodes, $item['id']);
            if (($paint['fills'] ?? []) !== []) {
                return $i;
            }
        }

        return 0;
    }

    // Pre:  $nodes maps id => node; $baseId and $activeId are switcher items
    // Post: returns a StateLook::current() payload {breakpoint, paint?, text?} describing what the active item
    //       changes relative to the inactive item, or null when identical
    private static function visualDiff(array $nodes, string $baseId, string $activeId): ?array
    {
        $baseNode = $nodes[$baseId];
        $activeNode = $nodes[$activeId];
        $bps = array_keys($activeNode['paint'] ?? $activeNode['size'] ?? []);
        $bp = $bps === [] ? 'base' : (string) end($bps);

        $diff = ['breakpoint' => $bp];
        $basePaint = $baseNode['paint'][$bp] ?? null;
        $activePaint = $activeNode['paint'][$bp] ?? null;
        if (is_array($activePaint) && $activePaint !== $basePaint) {
            $diff['paint'] = $activePaint;
        }

        $baseTextNode = ($baseNode['role'] ?? null) === 'text' ? $baseNode : ($nodes[$baseNode['children'][0] ?? ''] ?? null);
        $activeTextNode = ($activeNode['role'] ?? null) === 'text' ? $activeNode : ($nodes[$activeNode['children'][0] ?? ''] ?? null);
        $baseText = is_array($baseTextNode) ? ($baseTextNode['text'][$bp] ?? null) : null;
        $activeText = is_array($activeTextNode) ? ($activeTextNode['text'][$bp] ?? null) : null;
        if (is_array($activeText) && $activeText !== $baseText) {
            $diff['text'] = $activeText;
        }

        return count($diff) > 1 ? $diff : null;
    }

    // Pre:  $nodes maps id => node; $id is a switcher item
    // Post: returns its widest paint array (fills/strokes/opacity)
    private static function paintOf(array $nodes, string $id): array
    {
        $paint = $nodes[$id]['paint'] ?? [];
        if ($paint === []) {
            return [];
        }
        $last = end($paint);

        return is_array($last) ? $last : [];
    }

    // Pre:  $nodes maps id => node; $root is a node id
    // Post: returns $root and all descendant ids
    private static function subtree(array $nodes, string $root): array
    {
        $out = [$root];
        foreach ($nodes[$root]['children'] ?? [] as $childId) {
            if (isset($nodes[$childId])) {
                array_push($out, ...self::subtree($nodes, $childId));
            }
        }

        return $out;
    }
}
