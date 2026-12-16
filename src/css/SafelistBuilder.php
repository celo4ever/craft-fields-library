<?php

namespace celo4ever\fieldslibrary\css;

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\RenderEngine;

// Builds the Tailwind safelist of the v2 presets (P3-CONTRACTS §5.2): every token of every compiled node
// of every preset, compiled exactly as the renderer compiles it (refs and default styles resolved,
// 'extra', bg system classes, every breakpoint and state prefix), plus the registry's system bundles,
// which BackgroundView also emits from PHP where Tailwind cannot see them, and the classes a background layer's <img>
// takes from the node that holds it (NodeClasses::bgLayer()). Fixes RI §0.2 and N1.
/** @internal */
final class SafelistBuilder
{
    // Pre:  $engine renders against the same library and presets as the site
    // Post: the builder is ready
    public function __construct(private readonly RenderEngine $engine)
    {
    }

    // Pre:  $presets lists stored presets; $inactive(component, errors, unknown), when given, returns why a preset's
    //       Brand is not active from its component and its nodes' compile errors and unknown values
    //       (NodeClasses::errors(), unknownValues()), else null
    // Post: returns ['tokens' => sorted unique tokens, 'presets' => presets compiled, 'nodes' => nodes
    //       compiled, 'skipped' => uid => reason for presets of unknown components, 'errors' => 'uid node'
    //       => compile error, 'inactive' => uid => {component, handle, reason, nodes} for the presets of a
    //       component whose Brand is not active that have nodes which do not compile (their tokens are another
    //       Brand's: expected, so not errors), 'byPreset' => uid => sorted unique tokens of that preset]
    /** @param iterable<Preset> $presets */
    public function build(iterable $presets, ?\Closure $inactive = null): array
    {
        $library = $this->engine->library();
        $all = [];
        $byPreset = [];
        $skipped = [];
        $errors = [];
        $inactiveOnes = [];
        $presetCount = 0;
        $nodeCount = 0;
        foreach ($presets as $preset) {
            $classes = $this->compile($preset);
            if ($classes === null) {
                $skipped[$preset->uid] = "unknown component {$preset->component}";
                continue;
            }
            $tokens = [];
            foreach ($classes->ids() as $id) {
                $nodeCount++;
                foreach (Compiler::splitTokens($classes->get($id) . ' ' . ($classes->bgLayer($id)['class'] ?? '')) as $token) {
                    $tokens[$token] = true;
                }
            }
            $reason = $classes->errors() === [] || $inactive === null ? null : $inactive($preset->component, $classes->errors(), $classes->unknownValues());
            if ($reason !== null) {
                $inactiveOnes[$preset->uid] = ['component' => $preset->component, 'handle' => $preset->handle, 'reason' => $reason, 'nodes' => count($classes->errors())];
            } else {
                foreach ($classes->errors() as $id => $message) {
                    $errors["{$preset->uid} {$id}"] = $message;
                }
            }
            $presetCount++;
            $list = array_keys($tokens);
            sort($list, SORT_STRING);
            $byPreset[$preset->uid] = $list;
            $all += $tokens;
        }
        foreach ($library->registry()->system() as $bundle) {
            foreach (Compiler::splitTokens($bundle) as $token) {
                $all[$token] = true;
            }
        }
        $tokens = array_map('strval', array_keys($all));
        sort($tokens, SORT_STRING);

        return ['tokens' => $tokens, 'presets' => $presetCount, 'nodes' => $nodeCount, 'skipped' => $skipped, 'errors' => $errors, 'inactive' => $inactiveOnes, 'byPreset' => $byPreset];
    }

    // Pre:  $waiting is the Brand's rule, as build()'s $inactive
    // Post: returns why stored preset $preset waits for its Brand, the rule asked with its nodes' compile errors and
    //       unknown values (none when every node compiles, so an import of another Figma file still says so), as the
    //       editor opens it; null when it does not wait or its component is unknown
    public function waiting(Preset $preset, \Closure $waiting): ?string
    {
        $classes = $this->compile($preset);

        return $classes === null ? null : $waiting($preset->component, $classes->errors(), $classes->unknownValues());
    }

    // Pre:  none
    // Post: returns $preset's nodes compiled exactly as the renderer compiles them, in its variant or, when its
    //       component no longer has that one, the component's first with no settings; null for an unknown component
    private function compile(Preset $preset): ?NodeClasses
    {
        $definition = $this->engine->library()->get($preset->component);
        if ($definition === null) {
            return null;
        }
        $variant = $definition->hasVariant($preset->variant) ? $preset->variant : $definition->variantNames()[0];
        $settings = $this->engine->canonical($definition, $variant, $preset->variant === $variant ? $preset->settings : [], $preset->uid . ':' . $variant);

        return $this->engine->nodeClasses($definition, $variant, $settings, false, $preset->uid . ':' . $variant);
    }

    // Pre:  $tokens is build()['tokens']
    // Post: returns the safelist file content: one token per line, sorted, ending with a newline
    public static function fileContent(array $tokens): string
    {
        return $tokens === [] ? '' : implode("\n", $tokens) . "\n";
    }
}
