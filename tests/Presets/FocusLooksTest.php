<?php

use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\helpers\Contrast;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/Manifest/support.php';

// Press and keyboard focus in the shipped presets (the motion standard's press and focus, WCAG 2.4.7): every element a
// visitor can focus whose look is its own draws one focus ring, an outline that follows the ground and stays in forced
// colours, where box shadows are dropped; it takes its hover look on the keyboard focus, an item's hover look takes
// the item's focus, a style's the style's focus, and a box that takes no focus itself but holds an element that does takes
// its hover look while something inside it has the focus; and a button style shrinks to 97 % while pressed. An element inside a
// scroller (overflow auto or scroll at some breakpoint) draws the ring inside its box, as the scroller clips what is
// drawn outside its edges, and so does a popup's dialog, whose edges may be the screen's.

const FL_FL_RING = ['outlineStyle' => 'solid', 'outlineWidth' => 'medium', 'outlineInset' => 'out-medium', 'outlineColor' => 'ink-accent'];
// The shipped rings known to read under 3:1, each where its preset paints a band without the ground whose inks the band
// needs, so the ring keeps the page's accent (roadmap #485, fixed in the presets): an entry goes when its fix lands, and
// a ring missing from here that reads under 3:1 is a new fault.
const FL_FL_LOW_KNOWN = [
    'entries/featured-grid.featuredButton: page\'s ring #5558e6 reads 1.00:1 on #5558e6',
    'nav/links-right-dark.logoLink: page\'s ring #5558e6 reads 1.78:1 on #3c4653',
    'nav/links-right-dark.link: page\'s ring #5558e6 reads 1.78:1 on #3c4653',
    'nav/links-right-dark.dropdownHeaderLink: page\'s ring #5558e6 reads 1.78:1 on #3c4653',
    'nav/links-right-dark.dropdownToggle: page\'s ring #5558e6 reads 1.78:1 on #3c4653',
    'nav/links-right-dark.dropdown: page\'s ring #5558e6 reads 1.78:1 on #3c4653',
    'nav/links-right-dark.cta: page\'s ring #5558e6 reads 1.78:1 on #3c4653',
    'nav/links-right-dark.mobileToggle: page\'s ring #5558e6 reads 1.78:1 on #3c4653',
];

// Pre:  $node is a manifest node
// Post: returns whether a visitor can focus it: by its profile, its element or its manifest's focusable
function fl_fl_focusable(array $node): bool
{
    return Registry::takesControlState('focus', (string) $node['profile'], (string) $node['tag'], (bool) ($node['focusable'] ?? false));
}

// Pre:  $node is a manifest node a visitor can focus; $inside whether its ring is drawn inside its box
// Post: returns the ring it draws under Focus: the media ring where its manifest declares one (a control over a photo, a
//       video or a scene, Registry::MEDIA_RING, whose white band is a box shadow), the Brand's ring otherwise
function fl_fl_ring(array $node, bool $inside): array
{
    if (isset(Registry::MEDIA_RING_NAMES[$node['initial']['focusRing'] ?? ''])) {
        return Registry::MEDIA_RING[$inside ? 'inside' : 'outside'];
    }

    return $inside ? ['outlineInset' => 'medium'] + FL_FL_RING : FL_FL_RING;
}

// Pre:  $node is a manifest node with its children
// Post: returns whether a node below it is one a visitor can focus
function fl_fl_holds_focus(array $node): bool
{
    foreach ($node['children'] ?? [] as $child) {
        if (fl_fl_focusable($child) || fl_fl_holds_focus($child)) {
            return true;
        }
    }

    return false;
}

// Pre:  none
// Post: yields [entry, node, own settings, own look, in a scroller, scrolls, ancestors] for every node of every shipped
//       preset's variant, where own look says the node draws its own look rather than a style preset's, in a scroller
//       that an ancestor scrolls (overflow auto or scroll at some breakpoint) in that preset, scrolls that the node
//       does, and ancestors its ancestors' [node, own settings], its parent first
function fl_fl_nodes(): Generator
{
    $library = fl_mf_library();
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        $walk = function (array $nodes, bool $scrolled, array $up) use (&$walk, $entry): Generator {
            foreach ($nodes as $node) {
                $settings = $entry['settings']['nodes'][$node['id']] ?? [];
                $styled = ($node['styleRef'] ?? []) !== [] && (isset($settings['ref']) || ($node['defaultStyle'] ?? false));
                $scrolls = false;
                foreach (['overflow', 'overflowX', 'overflowY'] as $group) {
                    $scrolls = $scrolls || array_intersect((array) ($settings['style'][$group] ?? []), ['auto', 'scroll']) !== [];
                }
                yield [$entry, $node, $settings, !$styled, $scrolled, $scrolls, $up];
                yield from $walk($node['children'] ?? [], $scrolled || $scrolls, [[$node, $settings], ...$up]);
            }
        };
        yield from $walk($library->get($entry['component'])->toArray()['variants'][$entry['variant']]['nodes'], false, []);
    }
}

it('draws the focus ring on every shipped element a visitor can focus, in two tones over media, and no other box-shadow ring', function () {
    $missing = [];
    $shadows = [];
    $inside = [];
    foreach (fl_fl_nodes() as [$entry, $node, $settings, $own, $scrolled, $scrolls]) {
        $where = "{$entry['component']}/{$entry['handle']}.{$node['id']}";
        $style = $settings['style'] ?? [];
        $focusable = $own && Registry::takesControlState('focus', (string) $node['profile'], (string) $node['tag'], (bool) ($node['focusable'] ?? false));
        // A scroller itself and a popup's dialog draw it inside too: a full-screen popup's edges are the screen's.
        $ringInside = $scrolled || $scrolls || $node['tag'] === 'dialog';
        $ring = $focusable ? fl_fl_ring($node, $ringInside) : [];
        foreach ((array) ($style['boxShadow'] ?? []) as $key => $value) {
            if (str_ends_with((string) $key, 'focus') && !($key === 'focus' && $value === ($ring['boxShadow'] ?? null))) {
                $shadows[] = $where;
            }
        }
        if ($focusable) {
            if ($ringInside) {
                $inside[] = $where;
            }
            foreach ($ring as $group => $value) {
                if ((($style[$group] ?? [])['focus'] ?? null) !== $value) {
                    $missing[] = "{$where} {$group}";
                }
            }
        }
    }

    expect($missing)->toBe([])
        ->and($shadows)->toBe([])
        ->and($inside)->toBe([
            'pricing/comparison.scroller', 'section/popup-centered.popup', 'section/popup-centered.close', 'section/popup-centered.bgVideo.pause', 'section/popup-full.popup',
            'section/popup-full.close', 'section/popup-full.bgVideo.pause', 'section/popup-side.popup', 'section/popup-side.close',
            'section/popup-side.bgVideo.pause', 'tabs/accordion.tab', 'tabs/side.tab', 'tabs/underline.tab', 'toc/bar.link',
        ]);
});

// An outline follows its element's border radius, so the outside ring of an element that fills a rounded box (no margin
// on it or on the boxes between, no padding in them or in the rounded box) draws square corners past the box's rounded
// ones unless the element is rounded too: it takes the box's radius, or keeps its own Full as a round control does.
it('rounds the outside focus ring of every shipped element that fills a rounded box', function () {
    $radius = ['borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomLeft', 'borderRadiusBottomRight'];
    $set = fn (array $style, callable $kind): array => array_filter($style, fn (mixed $value, string $group): bool => $kind($group) && array_diff((array) $value, ['none', '0']) !== [], ARRAY_FILTER_USE_BOTH);
    $corners = fn (array $style): array => $set($style, fn (string $group): bool => in_array($group, $radius, true));
    $spacing = fn (array $style, string $kind): array => $set($style, fn (string $group): bool => str_starts_with($group, $kind));
    $filling = [];
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        $walk = function (array $nodes, array $ancestors) use (&$walk, $entry, $corners, $spacing, &$filling): void {
            foreach ($nodes as $node) {
                $style = $entry['settings']['nodes'][$node['id']]['style'] ?? [];
                if ((($style['outlineInset'] ?? [])['focus'] ?? null) === FL_FL_RING['outlineInset'] && $spacing($style, 'margin') === []) {
                    foreach (array_reverse($ancestors) as $ancestor) {
                        $around = $entry['settings']['nodes'][$ancestor]['style'] ?? [];
                        if ($corners($around) !== []) {
                            if ($spacing($around, 'padding') === []) {
                                $filling["{$entry['component']}/{$entry['handle']}.{$node['id']}"] = [$corners($style), $corners($around)];
                            }
                            break;
                        }
                        if ($spacing($around, 'padding') !== [] || $spacing($around, 'margin') !== []) {
                            break;
                        }
                    }
                }
                $walk($node['children'] ?? [], [...$ancestors, $node['id']]);
            }
        };
        $walk(fl_mf_library()->get($entry['component'])->toArray()['variants'][$entry['variant']]['nodes'], []);
    }
    $square = array_keys(array_filter($filling, fn (array $pair): bool => $pair[0] === []));
    $unlike = array_keys(array_filter($filling, fn (array $pair): bool => $pair[0] !== [] && $pair[0] !== $pair[1] && $pair[0] !== ['borderRadius' => 'full']));

    expect($filling)->toHaveKey('faqs/two-columns.question')
        ->and($square)->toBe([])
        ->and($unlike)->toBe([]);
});

it('draws every shipped focus ring at once: no shipped transition names the outline\'s width, offset or colour', function () {
    $library = fl_mf_library();
    $source = ShippedPresetSource::shipped();
    $compiler = new Compiler(fl_mf_registry());
    $refs = new StyleRefs($library, $source);
    $fading = [];
    foreach ($source->all() as $preset) {
        $definition = $library->get($preset->component);
        $classes = new NodeClasses($definition, $preset->variant, $preset->settings, $compiler, $refs, [], false);
        foreach ($definition->nodeIds($preset->variant) as $id) {
            foreach (Compiler::splitTokens($classes->get($id)) as $token) {
                if (preg_match('/transition-\[([^\]]*)\]/', $token, $list) === 1 && array_intersect(explode(',', $list[1]), ['outline-width', 'outline-offset', 'outline-color']) !== []) {
                    $fading[] = "{$preset->component}/{$preset->handle}.{$id}";
                }
            }
        }
    }

    expect($fading)->toBe([]);
});

it('rings every shipped form option while its control or a link in its text has the keyboard focus (Option focus)', function () {
    $ringed = [];
    $missing = [];
    foreach (fl_fl_nodes() as [$entry, $node, $settings]) {
        if (!Registry::takesControlState('optionFocus', (string) $node['profile'], (string) $node['tag'])) {
            continue;
        }
        $where = "{$entry['component']}/{$entry['handle']}.{$node['id']}";
        $ringed[] = $where;
        foreach (FL_FL_RING as $group => $value) {
            if (((($settings['style'] ?? [])[$group] ?? [])['optionFocus'] ?? null) !== $value) {
                $missing[] = "{$where} {$group}";
            }
        }
    }

    expect($ringed)->toBe([
        'footer/newsletter-band.form.option', 'footer/newsletter-column.form.option', 'footer/newsletter-top.form.option',
        'form/split.form.option', 'form/stacked.form.option',
    ])
        ->and($missing)->toBe([]);
});

it('gives every shipped hover look its keyboard twin', function () {
    $registry = fl_mf_registry();
    $missing = [];
    foreach (fl_fl_nodes() as [$entry, $node, $settings]) {
        // A hover look's twin on a box a visitor cannot focus is its look while something inside it has the focus.
        $twins = ['hover' => fl_fl_focusable($node) ? 'focus' : (fl_fl_holds_focus($node) ? 'focusInside' : null), 'itemHover' => 'itemFocus', 'styleHover' => 'styleFocus'];
        foreach ($settings['style'] ?? [] as $group => $value) {
            foreach (is_array($value) ? $value : [] as $key => $hover) {
                $bp = str_contains((string) $key, ':') ? strstr((string) $key, ':', true) . ':' : '';
                $twin = $twins[substr((string) $key, strlen($bp))] ?? null;
                // Every group that takes the hover takes Focus inside (RegistryDataTest).
                if ($twin === null || ($twin !== 'focusInside' && !in_array($twin, $registry->group($group)['states'] ?? [], true))) {
                    continue;
                }
                if (!array_key_exists($bp . $twin, $value)) {
                    $missing[] = "{$entry['component']}/{$entry['handle']}.{$node['id']} {$group} {$bp}{$twin}";
                }
            }
        }
    }

    expect($missing)->toBe([]);
});

it('starts every element a visitor can focus with the focus ring in a new preset, in two tones over media, and no other box-shadow ring or outline none', function () {
    $missing = [];
    $hidden = [];
    $inside = [];
    foreach (fl_mf_library()->all() as $component) {
        foreach ($component->toArray()['variants'] as $variant => $data) {
            $walk = function (array $nodes, bool $scrolled) use (&$walk, $component, $variant, &$missing, &$hidden, &$inside): void {
                foreach ($nodes as $node) {
                    $style = $node['initial']['style'] ?? [];
                    $scrolls = array_intersect([...(array) ($style['overflow'] ?? []), ...(array) ($style['overflowX'] ?? []), ...(array) ($style['overflowY'] ?? [])], ['auto', 'scroll']) !== [];
                    $styled = ($node['styleRef'] ?? []) !== [] && ($node['defaultStyle'] ?? false);
                    $where = "{$component->handle()}/{$variant}.{$node['id']}";
                    if (!$styled && fl_fl_focusable($node)) {
                        $ringInside = $scrolled || $scrolls || $node['tag'] === 'dialog';
                        $ring = fl_fl_ring($node, $ringInside);
                        foreach ((array) ($style['boxShadow'] ?? []) as $key => $value) {
                            if (str_ends_with((string) $key, 'focus') && !($key === 'focus' && $value === ($ring['boxShadow'] ?? null))) {
                                $hidden[] = "{$where} boxShadow";
                            }
                        }
                        if ((((array) ($style['outlineStyle'] ?? []))['focus'] ?? null) === 'none') {
                            $hidden[] = "{$where} outlineStyle none";
                        }
                        if ($ringInside) {
                            $inside[] = $where;
                        }
                        foreach ($ring as $group => $value) {
                            if ((((array) ($style[$group] ?? []))['focus'] ?? null) !== $value) {
                                $missing[] = "{$where} {$group}";
                            }
                        }
                    }
                    $walk($node['children'] ?? [], $scrolled || $scrolls);
                }
            };
            $walk($data['nodes'], false);
        }
    }

    expect($hidden)->toBe([])
        ->and($missing)->toBe([])
        ->and($inside)->toBe(['pricing/table.scroller', 'section/popup.popup', 'section/popup.close', 'section/popup.bgVideo.pause']);
});

it('shrinks every shipped button style to 97 % while pressed', function () {
    $scales = [];
    foreach (ShippedPresets::load(dirname(__DIR__, 2) . '/src/components') as $entry) {
        if ($entry['component'] === 'button-style') {
            $scales[$entry['handle']] = $entry['settings']['nodes']['button']['style']['scale']['pressed'] ?? null;
        }
    }

    expect($scales)->toHaveCount(7)
        ->and(array_unique(array_values($scales)))->toBe(['97']);
});

// Pre:  $value is a style group's value, a string or a map of breakpoint and state keys; $order the breakpoint keys,
//       'base' first
// Post: returns the value in force at breakpoint $bp, mobile first, or null where none is set
function fl_fl_at(mixed $value, string $bp, array $order): ?string
{
    if (!is_array($value)) {
        return is_string($value) ? $value : null;
    }
    $found = null;
    foreach ($order as $key) {
        $found = is_string($value[$key] ?? null) ? $value[$key] : $found;
        if ($key === $bp) {
            break;
        }
    }

    return $found;
}

// Pre:  $chain is [node, own settings] pairs, the element first, then its ancestors; $order the breakpoint keys
// Post: returns whether the element is drawn at $bp: no box of the chain has Display none or Visible on hidden there,
//       both of which compile to display: none
function fl_fl_shown(array $chain, string $bp, array $order): bool
{
    foreach ($chain as [, $settings]) {
        if (fl_fl_at($settings['style']['containerDisplay'] ?? null, $bp, $order) === 'none' || fl_fl_at($settings['style']['visibility'] ?? null, $bp, $order) === 'hidden') {
            return false;
        }
    }

    return true;
}

// Pre:  $chain is [node, own settings] pairs, nearest first; $order the breakpoint keys
// Post: returns the Background tone in force at the first of them, at $bp: the nearest ground set, else the page's
function fl_fl_tone(array $chain, string $bp, array $order): string
{
    foreach ($chain as [, $settings]) {
        $tone = fl_fl_at($settings['style']['ground'] ?? null, $bp, $order);
        if ($tone !== null) {
            return $tone;
        }
    }

    return 'page';
}

// The keyboard ring holds 3:1 (WCAG 2.2 SC 1.4.11, Keyboard::RING_RATIO) on the solid colour its preset paints under
// it, under the default Brand: the ink-accent of the Background tone in force on the element, on the nearest box up
// the tree that paints (the element's own first, for a ring drawn inside); and every box that sets a tone and paints
// holds that tone's ring, so a band holds the rings of what it holds. A picture, a translucent or gradient fill, and
// the Section's band outside the preset are read in the browser (H-focus) or as that band's own preset here; a media
// ring holds on any colour by its two tones (Registry::MEDIA_RING, WCAG technique C40).
it('draws every shipped focus ring 3:1 on the solid colour its preset paints under it, and every band holds its tone\'s ring, under the default Brand', function () {
    $model = BrandModel::defaults();
    $grounds = BrandGrounds::colours($model);
    $hex = array_map('strtolower', BrandModel::activeColors($model)) + ['white' => '#ffffff', 'black' => '#000000'];
    $order = array_column(fl_mf_registry()->breakpoints(), 'key');
    // An opaque '#rrggbb', or null for what no single colour stands for: transparent, an alpha, a gradient.
    $opaque = static function (string $paint, string $tone) use ($grounds, $hex): ?string {
        $colour = $grounds[$tone][$paint] ?? $hex[$paint] ?? null;

        return is_string($colour) && preg_match('/^#[0-9a-f]{6}$/i', $colour) === 1 ? strtolower($colour) : null;
    };
    $low = [];
    $judged = 0;
    $judge = static function (string $where, string $tone, string $under) use ($grounds, &$low, &$judged): void {
        $ink = $grounds[$tone][FL_FL_RING['outlineColor']];
        $judged++;
        $ratio = Contrast::ratio($ink, $under);
        if ($ratio < 3.0) {
            $low[] = sprintf('%s: %s\'s ring %s reads %.2f:1 on %s', $where, $tone, $ink, floor($ratio * 100) / 100, $under);
        }
    };
    foreach (fl_fl_nodes() as [$entry, $node, $settings, , $scrolled, $scrolls, $up]) {
        $where = "{$entry['component']}/{$entry['handle']}.{$node['id']}";
        $ringed = fl_fl_focusable($node) && !isset(Registry::MEDIA_RING_NAMES[$node['initial']['focusRing'] ?? '']);
        $chain = $scrolled || $scrolls || $node['tag'] === 'dialog' ? [[$node, $settings], ...$up] : $up;
        $reads = [];
        foreach ($order as $bp) {
            $tone = fl_fl_at($settings['style']['ground'] ?? null, $bp, $order);
            $paint = fl_fl_at($settings['style']['bgColor'] ?? null, $bp, $order);
            $under = $tone === null || $paint === null ? null : $opaque($paint, $tone);
            if ($under !== null) {
                $reads["{$where} (band)|{$tone}|{$under}"] = true;
            }
            if (!$ringed || !fl_fl_shown([[$node, $settings], ...$up], $bp, $order)) {
                continue;
            }
            foreach ($chain as $i => [, $s]) {
                $paint = fl_fl_at($s['style']['bgColor'] ?? null, $bp, $order);
                if ($paint === null || $paint === 'transparent') {
                    continue;
                }
                $under = $opaque($paint, fl_fl_tone(array_slice($chain, $i), $bp, $order));
                if ($under !== null) {
                    // The ring's ink is the element's own tone's: the outline reads --fl-ink-accent on the element.
                    $reads["{$where}|" . fl_fl_tone([[$node, $settings], ...$up], $bp, $order) . "|{$under}"] = true;
                }
                break;
            }
        }
        foreach (array_keys($reads) as $read) {
            $judge(...explode('|', $read));
        }
    }

    expect($judged)->toBeGreaterThan(0)
        ->and($low)->toEqualCanonicalizing(FL_FL_LOW_KNOWN);
});
