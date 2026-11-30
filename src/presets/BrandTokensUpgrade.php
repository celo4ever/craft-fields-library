<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\brand\TextTokens;

/**
 * The 2.16.0 Brand tokens (docs/specs/BRAND-TOKENS.md §7): a Figma file's foundations are the Brand's own tokens, so a
 * preset names them as the Brand does. A Figma colour token c-<slug> is the Brand's <slug> (c-white and c-black the
 * registry's white and black), var(--fl-c-<slug>) in a custom value or an extra token var(--fl-<slug>) for a group's
 * stop or a keyword (a named colour keeps --fl-c-<slug>, its variable: BrandModel::colorVar()), and a text's
 * style values the Brand's text style with the overrides it needs (TextTokens::convert(); a library style in textSize
 * moves to textStyle). Every old value is recognised by its shape, so the upgrade runs any number of times. Pure.
 *
 * @internal
 */
final class BrandTokensUpgrade
{
    // The Figma colours that are the registry's keywords (FoundationsMerge).
    private const KEYWORDS = ['white', 'black'];

    // The groups whose value is a colour token (controls/groups/*.php): only there is c-<slug> a Figma colour.
    private const COLOR_GROUPS = ['textColor', 'placeholderColor', 'caretColor', 'textDecorationColor', 'bgColor', 'borderColor', 'outlineColor', 'underlineColor'];

    // Pre:  $settings is a preset settings object; $model the Brand model it is read under
    // Post: returns ['settings' => the settings with every old token renamed, or null when none changes, 'unmapped' =>
    //       a message per old value the Brand cannot give (node id: what)]; with an unmapped value the settings are
    //       null, so the preset stays as it was
    public static function upgradeSettings(array $settings, array $model): array
    {
        if (!is_array($settings['nodes'] ?? null)) {
            return ['settings' => null, 'unmapped' => []];
        }
        $colors = array_column($model['colors'], 'group', 'slug');
        $unmapped = [];
        $changed = false;
        foreach ($settings['nodes'] as $id => $node) {
            if (!is_array($node)) {
                continue;
            }
            $next = $node;
            $missing = [];
            if (is_array($node['style'] ?? null)) {
                $next['style'] = self::colors($node['style'], $colors, $missing);
                $text = TextTokens::convert($next['style'], $model);
                if ($text !== null) {
                    $next['style'] = $text['style'];
                    foreach ($text['unmapped'] as $message) {
                        $unmapped[] = "{$id}: {$message}";
                    }
                }
            }
            if (is_array($node['extra'] ?? null) || is_string($node['extra'] ?? null)) {
                $next['extra'] = self::colors(['extra' => $node['extra']], $colors, $missing)['extra'];
            }
            foreach (array_unique($missing) as $slug) {
                $unmapped[] = "{$id}: the Brand has no colour {$slug}";
            }
            if ($next !== $node) {
                $settings['nodes'][$id] = $next;
                $changed = true;
            }
        }
        if ($unmapped !== []) {
            return ['settings' => null, 'unmapped' => $unmapped];
        }

        return ['settings' => $changed ? $settings : null, 'unmapped' => []];
    }

    // Pre:  $values is a style map (or {extra}); $colors maps the Brand's colour slugs to their group (null for a named
    //       colour); $missing collects the slug of each c-<slug> value the Brand has no colour for
    // Post: returns it with every value c-<slug> of a colour group naming a Brand colour (or a keyword) as <slug>, and
    //       every var(--fl-c-<slug>) inside a value of a group's stop or a keyword as var(--fl-<slug>) (a named colour's
    //       variable is --fl-c-<slug>, BrandModel::colorVar()), at every breakpoint and state
    private static function colors(array $values, array $colors, array &$missing): array
    {
        $known = static fn (string $slug): bool => array_key_exists($slug, $colors) || in_array($slug, self::KEYWORDS, true);
        $rename = static function (mixed $value, bool $token) use (&$rename, &$missing, $known, $colors): mixed {
            if (is_array($value)) {
                return array_map(static fn (mixed $v): mixed => $rename($v, $token), $value);
            }
            if (!is_string($value)) {
                return $value;
            }
            if ($token && preg_match('/^c-([a-z0-9]+(?:-[a-z0-9]+)*)$/D', $value, $m) === 1 && !array_key_exists($value, $colors)) {
                if ($known($m[1])) {
                    return $m[1];
                }
                $missing[] = $m[1];
            }

            return (string) preg_replace_callback('/var\(--fl-c-([a-z0-9]+(?:-[a-z0-9]+)*)\)/', static fn (array $m): string => ($known($m[1]) && ($colors[$m[1]] ?? null) !== null) || in_array($m[1], self::KEYWORDS, true) ? "var(--fl-{$m[1]})" : $m[0], $value);
        };

        $out = [];
        foreach ($values as $group => $value) {
            $out[$group] = $rename($value, in_array($group, self::COLOR_GROUPS, true));
        }

        return $out;
    }
}
