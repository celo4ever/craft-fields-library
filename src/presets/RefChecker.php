<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The reference warnings of docs/specs/P2-CONTRACTS.md §7.2. The manifest engine only checks that a ref is
 * uid-shaped; which preset the uid names, and whether its component may be referenced there, needs the
 * stored presets, so it is checked here, on settings that already validated. Warnings never block a write.
 *   - nodes.<id>.ref, and each nodes.<id>.stateRefs.<key> (P10), must name a preset of a component in that
 *     node's styleRef list;
 *   - refs.<name> must name a preset of the manifest ref's component;
 *   - either one naming no preset at all is dangling.
 *
 * @internal
 */
final class RefChecker
{
    // Pre:  $settings are canonical settings that validated for $view/$variant; $resolve maps a uid to
    //       ['component' => string, 'handle' => string] of the preset holding it, or null when none does;
    //       $prefix is the path the settings sit at ('' or 'settings')
    // Post: returns one warning per reference of References::in() whose holder may take one, in its order:
    //       'dangling_ref' when $resolve finds no preset, 'ref_wrong_component' when the preset's component is
    //       not allowed there (a node's styleRef list, a manifest ref's component); paths are
    //       '<prefix>.<reference path>'. A node with no styleRef, or a ref the manifest does not declare (a
    //       validation error, not a warning), is skipped
    public static function warnings(array $settings, ComponentView $view, string $variant, \Closure $resolve, string $prefix = ''): array
    {
        $warnings = [];
        foreach (References::in($settings) as $reference) {
            $uid = $reference['uid'];
            $path = ValidationOutcome::joinPath($prefix, $reference['path']);
            if ($reference['via'] === References::VIA_REF) {
                $id = $reference['node'];
                $allowed = $view->node($variant, $id)['styleRef'] ?? null;
                if (!is_array($allowed) || $allowed === []) {
                    continue;
                }
                $target = $resolve($uid);
                if ($target === null) {
                    $warnings[] = self::dangling($path, $uid);
                } elseif (!in_array($target['component'], $allowed, true)) {
                    $warnings[] = ValidationOutcome::warning(
                        $path,
                        PresetManager::W_REF_WRONG_COMPONENT,
                        self::describe($target, $uid) . "; node '{$id}' only accepts presets of " . implode(', ', $allowed) . '.',
                    );
                }
                continue;
            }

            $name = $reference['ref'];
            $expected = $view->refs[$name]['component'] ?? null;
            if (!is_string($expected)) {
                continue;
            }
            $target = $resolve($uid);
            if ($target === null) {
                $warnings[] = self::dangling($path, $uid);
            } elseif ($target['component'] !== $expected) {
                $warnings[] = ValidationOutcome::warning(
                    $path,
                    PresetManager::W_REF_WRONG_COMPONENT,
                    self::describe($target, $uid) . "; ref '{$name}' expects a {$expected} preset.",
                );
            }
        }

        return $warnings;
    }

    // Pre:  none
    // Post: returns the 'dangling_ref' warning for $uid at $path
    private static function dangling(string $path, string $uid): array
    {
        return ValidationOutcome::warning($path, PresetManager::W_DANGLING_REF, "References preset {$uid}, which does not exist.");
    }

    // Pre:  $target is ['component', 'handle']
    // Post: returns "References the <component> preset '<handle>' (<uid>)"
    private static function describe(array $target, string $uid): string
    {
        return "References the {$target['component']} preset '{$target['handle']}' ({$uid})";
    }
}
