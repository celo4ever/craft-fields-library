<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.4.0 Content subtitle removal (docs/internal/figma/PLAN.md, I0): the subtitle part of the Content heading
 * came with the v1 'services' preset, which forced a Figma design into Content, and left with it. A
 * stored or exported Content preset that still holds settings for 'heading.subtitle' loses them. Every
 * shipped Content preset but 'services' hid the subtitle, so they render the same HTML.
 *
 * @internal
 */
final class ContentSubtitleUpgrade
{
    public const COMPONENT = 'content';

    public const NODE = 'heading.subtitle';

    // Pre:  $settings is a preset settings object of $component
    // Post: returns the settings without the 'heading.subtitle' node (other nodes and keys kept in place)
    //       when $component is Content and its nodes hold it; null otherwise
    public static function upgradeSettings(string $component, array $settings): ?array
    {
        if ($component !== self::COMPONENT || !is_array($settings['nodes'] ?? null) || !array_key_exists(self::NODE, $settings['nodes'])) {
            return null;
        }
        unset($settings['nodes'][self::NODE]);

        return $settings;
    }
}
