<?php

namespace celo4ever\fieldslibrary\templates;

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\resolvers\SectionsResolver;
use celo4ever\fieldslibrary\render\views\PreviewBlock;
use celo4ever\fieldslibrary\services\Usage;

/**
 * A page the preset editor opens in context (docs/specs/PAGE-TEMPLATES.md §4.4, §4.5): a page template ('template:<uid>')
 * or a real page ('entry:<id>'), and the slot edited in it. It resolves the page's blocks as renderBlocks() draws them,
 * the stage (the block in that slot, which must hold the edited preset) and its mirrors (the page's other blocks on that
 * preset), and refuses a context that is not so.
 *
 * @internal
 */
final class PageContext
{
    public const TEMPLATE = 'template';

    public const ENTRY = 'entry';

    // Pre:  $template(uid) returns the stored template holding uid, or null; $entry(id) returns the canonical page entry
    //       holding id that the person may view, or null
    // Post: the contexts resolve over $engine's components and presets
    public function __construct(
        private readonly RenderEngine $engine,
        private readonly \Closure $template,
        private readonly \Closure $entry,
    ) {
    }

    // Pre:  none
    // Post: returns {kind, id} of 'template:<uid>' or 'entry:<digits>'; null for anything else
    public static function parse(?string $context): ?array
    {
        if ($context !== null && preg_match('/^template:([0-9a-f-]{36})$/iD', $context, $m) === 1) {
            return ['kind' => self::TEMPLATE, 'id' => $m[1]];
        }
        if ($context !== null && preg_match('/^entry:(\d+)$/D', $context, $m) === 1) {
            return ['kind' => self::ENTRY, 'id' => $m[1]];
        }

        return null;
    }

    // Pre:  $component and $preset name the preset the editor edits
    // Post: returns {kind, id, label (the template's name or the page's title), blocks (the page's Sections, for
    //       renderBlocks()), stage (the block in $slot), mirrors (a list of {slot, block}: each other block on $component
    //       and $preset, in the page's order)};
    //       null when $context is malformed, names no template or no page the person may view, or $slot is no block of
    //       that page holding $preset
    public function resolve(?string $context, string $slot, string $component, string $preset): ?array
    {
        $parsed = self::parse($context);
        $section = $this->engine->library()->get('section');
        if ($parsed === null || $section === null) {
            return null;
        }
        $modulesField = (string) ($section->props()['modules']['source'] ?? '');
        if ($parsed['kind'] === self::TEMPLATE) {
            $template = ($this->template)($parsed['id']);
            if ($template === null) {
                return null;
            }
            $blocks = TemplatePage::blocks($template, $section);
            $label = $template->name;
        } else {
            $page = ($this->entry)((int) $parsed['id']);
            if ($page === null) {
                return null;
            }
            $blocks = $this->engine->reader()->all($this->engine->reader()->attribute($page, SectionsResolver::SECTIONS_FIELD));
            $label = (string) ($this->engine->reader()->attribute($page, 'title') ?? '');
        }

        $stage = null;
        $mirrors = [];
        foreach ($this->walk($blocks, $modulesField) as $block) {
            $identity = $block instanceof PreviewBlock ? ['component' => $block->component, 'preset' => $block->preset, 'slot' => $block->slot] : $this->engine->blockIdentity($block);
            if ($identity === null || $identity['component'] !== $component || $identity['preset'] !== $preset) {
                continue;
            }
            if ($identity['slot'] === $slot) {
                $stage = $block;
            } else {
                $mirrors[] = ['slot' => $identity['slot'], 'block' => $block];
            }
        }

        return $stage === null ? null : ['kind' => $parsed['kind'], 'id' => $parsed['id'], 'label' => $label, 'blocks' => $blocks, 'stage' => $stage, 'mirrors' => $mirrors];
    }

    // Pre:  $usage is Usage::of($preset); $templates are the stored templates
    // Post: returns the pages $preset can be edited in, as {kind, id, slot, label}: each template that names it, then each
    //       page whose blocks render it (an entry, not a draft, a revision, a global set or a place the person may not
    //       view), each once at its first slot on the preset, since its other blocks on it draw the draft too (mirrors)
    public static function contexts(Preset $preset, array $usage, array $templates): array
    {
        $contexts = [];
        foreach ($templates as $template) {
            foreach ($template->sections as $section) {
                $slots = array_merge(
                    $preset->component === 'section' && $section['preset'] === $preset->uid ? [$section['id']] : [],
                    array_column(array_filter($section['modules'], static fn (array $module): bool => $module['component'] === $preset->component && $module['preset'] === $preset->uid), 'id'),
                );
                if ($slots !== []) {
                    $contexts[] = ['kind' => self::TEMPLATE, 'id' => $template->uid, 'slot' => $slots[0], 'label' => $template->name];
                    continue 2;
                }
            }
        }
        $seen = [];
        foreach ($usage['content'] ?? [] as $item) {
            if (($item['type'] ?? null) !== Usage::TYPE_ENTRY || !isset($item['rootId'], $item['elementId']) || isset($seen[$item['rootId']])) {
                continue;
            }
            $seen[$item['rootId']] = true;
            $contexts[] = ['kind' => self::ENTRY, 'id' => (string) $item['rootId'], 'slot' => (string) $item['elementId'], 'label' => (string) ($item['title'] ?? '')];
        }

        return $contexts;
    }

    // Pre:  $sections are a page's Sections; $modulesField the Section's modules field
    // Post: yields every Section and, after each, its blocks, in the page's order
    private function walk(array $sections, string $modulesField): \Generator
    {
        $reader = $this->engine->reader();
        foreach ($sections as $section) {
            if (!is_object($section)) {
                continue;
            }
            yield $section;
            foreach ($reader->all($reader->attribute($section, $modulesField)) as $block) {
                if (is_object($block)) {
                    yield $block;
                }
            }
        }
    }
}
