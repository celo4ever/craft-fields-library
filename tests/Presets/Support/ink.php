<?php

// The ink tokens in the shipped presets (resources/css/grounds.css, Section backgrounds): a colour a node draws on the
// page's background became the ink token of the same stop, and a container painting its own light background took
// the Background tone page; a global's form parts map as the Form presets' do. The tests that replay how a stored preset
// reaches the current shipped one apply it as presets/install updates an unmodified preset.

const FL_INK_TOKENS = ['neutral-900' => 'ink-strong', 'neutral-800' => 'ink', 'neutral-700' => 'ink-body', 'neutral-600' => 'ink-soft', 'neutral-500' => 'ink-muted', 'primary-500' => 'ink-accent', 'primary-600' => 'ink-accent-strong'];
const FL_INK_SURFACES = ['neutral-50' => 'ink-surface', 'primary-50' => 'ink-surface-accent'];
const FL_INK_GROUPS = ['textColor', 'textDecorationColor', 'underlineColor', 'borderColor'];
// A mark painted straight on the background, its background the colour: a Carousel's dots, which sit below the slides.
const FL_INK_MARKS = ['carousel' => ['controls.dot']];
const FL_INK_LIGHT = ['white', 'neutral-50', 'neutral-100', 'neutral-200', 'neutral-300', 'primary-50', 'primary-100', 'secondary-50', 'secondary-100'];

// Pre:  $component and $variant name a shipped component's variant; $settings are a preset's settings of it
// Post: returns them with the ink tokens and the page tone as the shipped presets took them
function fl_ink_apply(string $component, string $variant, array $settings): array
{
    static $manifests = null, $profiles = null;
    $manifests ??= json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/schemas/manifests.json'), true)['components'];
    $profiles ??= json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/schemas/controls.json'), true)['profiles'];
    $global = $manifests[$component]['category'] === 'globals';
    $base = static fn (mixed $value): mixed => is_array($value) ? ($value['base'] ?? null) : $value;
    $remap = static fn (mixed $value, array $table): mixed => is_array($value) ? array_map(static fn (mixed $v): mixed => $table[$v] ?? $v, $value) : ($table[$value] ?? $value);
    $walk = static function (array $tree, bool $painted) use (&$walk, &$settings, $component, $global, $base, $remap, $profiles): void {
        foreach ($tree as $node) {
            $style = $settings['nodes'][$node['id']]['style'] ?? null;
            $own = !in_array($base($style['bgColor'] ?? null), [null, 'transparent'], true);
            if ($style !== null && !$painted && in_array($node['id'], FL_INK_MARKS[$component] ?? [], true)) {
                $style['bgColor'] = $remap($style['bgColor'], FL_INK_TOKENS);
                $own = false;
            }
            if ($style !== null && ($global ? str_starts_with($node['id'], 'form.') : !$painted)) {
                foreach (FL_INK_GROUPS as $group) {
                    if (isset($style[$group]) && !$own) {
                        $style[$group] = $remap($style[$group], FL_INK_TOKENS);
                    }
                }
                if (!$own && is_array($style['bgColor'] ?? null)) {
                    $style['bgColor'] = $remap($style['bgColor'], FL_INK_SURFACES);
                }
            }
            $profile = $node['profile'] ?? 'tag:' . ($node['tag'] ?? '');
            if ($style !== null && in_array($base($style['bgColor'] ?? null), FL_INK_LIGHT, true) && ($node['children'] ?? []) !== [] && in_array('ground', $profiles[$profile] ?? [], true)) {
                $style['ground'] = 'page';
            }
            if ($style !== null) {
                $settings['nodes'][$node['id']]['style'] = $style;
            }
            $walk($node['children'] ?? [], $painted || $own);
        }
    };
    $walk($manifests[$component]['variants'][$variant]['nodes'], false);

    return $settings;
}
