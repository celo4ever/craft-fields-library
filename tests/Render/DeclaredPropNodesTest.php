<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\render\views\BackgroundView;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// A prop that names the nodes that draw it (P2-CONTRACTS §1.2, `node`) is not read on the site while none of them
// shows (PropResolver). That is safe only if nothing else draws it: however those nodes are hidden, each itself or by a
// node around it, wherever none of them then shows, the markup that shows is the same with the prop's content as with
// an empty field. Toggles and options change what a template draws, so each is tried too.

// Pre:  $html is a component's markup
// Post: returns its markup without the elements hidden on every breakpoint (the class `hidden!`), which never show,
//       its whitespace collapsed: a loop leaves its line breaks between the hidden items it drew
function fl_dpn_shown(string $html): string
{
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="r">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    foreach (iterator_to_array($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " hidden! ")]')) as $element) {
        $element->parentNode?->removeChild($element);
    }

    $shown = (string) $doc->saveHTML($doc->getElementById('r'));

    return (string) preg_replace(['/>\s+</', '/\s+/'], ['><', ' '], $shown);
}

// Pre:  $props is a resolved props array; $key a dotted prop key
// Post: returns the value at $key (null when absent)
function fl_dpn_get(array $props, string $key): mixed
{
    foreach (explode('.', $key) as $part) {
        if (!is_array($props) || !array_key_exists($part, $props)) {
            return null;
        }
        $props = $props[$part];
    }

    return $props;
}

// Pre:  $props is a resolved props array; $key a dotted prop key
// Post: returns $props with $value at $key
function fl_dpn_set(array $props, string $key, mixed $value): array
{
    $parts = explode('.', $key);
    $last = array_pop($parts);
    $at = &$props;
    foreach ($parts as $part) {
        $at = &$at[$part];
    }
    $at[$last] = $value;

    return $props;
}

// Pre:  $definition is a component; $variant one of its variants; $ids node ids of that variant
// Post: returns every way to hide all of $ids: one node per id, the node itself or one around it in the variant's
//       tree, as distinct sorted lists of node ids
function fl_dpn_hidings(ComponentDefinition $definition, string $variant, array $ids): array
{
    $hidings = [[]];
    foreach ($ids as $id) {
        $choices = [];
        for ($node = $definition->node($variant, $id); $node !== null; $node = is_string($node['parent'] ?? null) ? $definition->node($variant, $node['parent']) : null) {
            $choices[] = $node['id'];
        }
        $hidings = array_merge(...array_map(static fn (array $hiding): array => array_map(static fn (string $choice): array => [...$hiding, $choice], $choices), $hidings));
    }
    $distinct = [];
    foreach ($hidings as $hiding) {
        $hiding = array_values(array_unique($hiding));
        sort($hiding);
        $distinct[implode(',', $hiding)] = $hiding;
    }

    return array_values($distinct);
}

it('draws a prop that names its nodes only inside them, on every shipped preset, every variant\'s new preset, with every toggle on and each value of each option', function () {
    $h = RenderHarness::make();
    // The page's first image takes the request's one fetch priority: spent here, so neither render of a pair takes it.
    $h->engine->imageLoading();
    $checked = 0;
    $failures = [];
    foreach (RenderHarness::library()->all() as $definition) {
        $component = $definition->handle();
        $declared = array_filter($definition->props(), static fn (array $prop): bool => $prop['node'] !== null);
        if ($declared === []) {
            continue;
        }
        $starts = array_map(static fn ($preset): array => [$preset->variant, $preset->settings, $preset->handle], array_filter($h->presets->all(), static fn ($preset): bool => $preset->component === $component));
        foreach ($definition->variantNames() as $variant) {
            $initial = $definition->initialSettings($variant);
            $starts[] = [$variant, $initial, "new {$variant}"];
            $starts[] = [$variant, ['toggles' => array_fill_keys(array_keys($definition->toggles()), true)] + $initial, "new {$variant}, every toggle on"];
            foreach ($definition->options() as $name => $option) {
                foreach (array_column($option['values'], 'value') as $value) {
                    $starts[] = [$variant, ['options' => [$name => $value]] + $initial, "new {$variant}, {$name} {$value}"];
                }
            }
        }
        // Renders the start with $hidden hidden, and compares the markup that shows with the content of every prop of
        // $keys against an empty field for each of those whose nodes then none shows (the props the site skips).
        $check = static function (string $variant, array $settings, array $hidden, array $keys, string $where) use ($h, $component, $declared, &$failures, &$checked): void {
            $hiddenSettings = fl_rd_hidden($settings, ...$hidden);
            $site = $h->engine->context($component, null, ['mode' => 'site', 'variant' => $variant, 'settings' => $hiddenSettings]);
            $preview = $h->engine->context($component, null, ['mode' => 'preview', 'variant' => $variant, 'settings' => $hiddenSettings]);
            $skipped = array_values(array_filter($keys, static fn (string $key): bool => array_filter($declared[$key]['node'], static fn (string $id): bool => $site['vars']['c']->shown($id)) === []));
            if ($skipped === []) {
                return;
            }
            $empty = $preview['vars']['p'];
            foreach ($skipped as $key) {
                $content = fl_dpn_get($preview['vars']['p'], $key);
                if ($content === null || $content === [] || ($content instanceof BackgroundView && !$content->hasImage() && !$content->hasVideo())) {
                    $failures[] = "{$where}: {$key}'s preview content is empty, so this check proves nothing";

                    return;
                }
                $empty = fl_dpn_set($empty, $key, fl_dpn_get($site['vars']['p'], $key));
            }
            $full = fl_dpn_shown($h->templates->render($site['template'], ['p' => $preview['vars']['p']] + $site['vars']));
            $without = fl_dpn_shown($h->templates->render($site['template'], ['p' => $empty] + $site['vars']));
            if ($full !== $without) {
                $at = strspn($full ^ $without, "\0");
                $failures[] = "{$where}: " . implode(', ', $skipped) . ' drawn outside its nodes, at …' . substr($full, max(0, $at - 80), 160) . '…';
            }
            $checked++;
        };
        foreach ($starts as [$variant, $settings, $label]) {
            $present = [];
            foreach ($declared as $key => $prop) {
                $nodes = array_values(array_filter($prop['node'], static fn (string $id): bool => $definition->node($variant, $id) !== null));
                $present = [...$present, ...$nodes];
                // A variant with none of the prop's nodes never draws it, so the site never reads it there.
                foreach ($nodes === [] ? [[]] : fl_dpn_hidings($definition, $variant, $nodes) as $hidden) {
                    $check($variant, $settings, $hidden, [$key], "{$component}/{$label} {$key} with " . ($hidden === [] ? 'none of its nodes in the variant' : implode(', ', $hidden) . ' hidden'));
                }
            }
            // The site skips every unseen prop of a render at once: together they must not change the markup either.
            $check($variant, $settings, array_values(array_unique($present)), array_keys($declared), "{$component}/{$label} every declared prop with its nodes hidden");
        }
    }

    expect($failures)->toBe([])
        ->and($checked)->toBeGreaterThan(0);
});
