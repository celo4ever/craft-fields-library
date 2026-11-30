<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\InvalidParamException;
use celo4ever\fieldslibrary\manifest\ManifestLoader;

// Parameter checks shared by the built-in fragments.
/** @internal */
final class FragmentParams
{
    // Pre:  $param names the parameter holding $value, which refers to a component-level name (toggle,
    //       sample, option or ref)
    // Post: returns $value when it is null or matches ManifestLoader::NAME; throws InvalidParamException otherwise
    public static function name(mixed $value, string $param): ?string
    {
        if ($value !== null && (!is_string($value) || preg_match(ManifestLoader::NAME, $value) !== 1)) {
            throw new InvalidParamException($param, 'Expected null or a name matching ' . ManifestLoader::NAME . '.');
        }

        return $value;
    }

    // Pre:  $param names the parameter holding $value
    // Post: returns $value when it is null or a list of strings (a node 'controls' spec, checked by the
    //       loader); throws InvalidParamException otherwise
    public static function controls(mixed $value, string $param = 'controls'): ?array
    {
        if ($value !== null && (!is_array($value) || !array_is_list($value) || array_filter($value, 'is_string') !== $value)) {
            throw new InvalidParamException($param, 'Expected null or a list of control group names.');
        }

        return $value;
    }

    // Pre:  $param names the parameter holding $value
    // Post: returns $value when it is null, 'mobile' or 'desktop'; throws InvalidParamException otherwise
    public static function viewport(mixed $value, string $param = 'viewport'): ?string
    {
        if ($value !== null && !in_array($value, ManifestLoader::VIEWPORTS, true)) {
            throw new InvalidParamException($param, "Expected null, 'mobile' or 'desktop'.");
        }

        return $value;
    }

    // Pre:  $param names the parameter holding $value
    // Post: returns $value when it is a ['label' => non-empty string, 'url' => string] link placeholder;
    //       throws InvalidParamException otherwise
    public static function link(mixed $value, string $param = 'placeholder'): array
    {
        if (!is_array($value) || !is_string($value['label'] ?? null) || $value['label'] === '' || !is_string($value['url'] ?? null)) {
            throw new InvalidParamException($param, "Expected a link placeholder ['label' => '...', 'url' => '...'].");
        }

        return $value;
    }
}
