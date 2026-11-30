<?php

namespace celo4ever\fieldslibrary\helpers;

/**
 * The one slug rule of the plugin: ASCII lower case, every run of other characters one '-'. Preset handles
 * (presets\PresetHandle), Brand extra colour slugs (brand\BrandModel) and the Figma foundations' CSS names
 * (brand\FigmaFoundations) are all built on it, each adding only what its own namespace needs.
 *
 * @internal
 */
final class Slug
{
    // Pre:  none
    // Post: returns $text lower-cased (ASCII letters only), every run of characters other than a-z and 0-9
    //       replaced by one '-', and trimmed of '-'; '' when nothing is left
    public static function kebab(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
    }
}
