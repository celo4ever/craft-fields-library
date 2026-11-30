<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\presets\Preset;

// Read access to stored v2 presets for the renderer. The Craft implementation wraps services\Presets;
// tests use an in-memory one over the shipped preset files.
/** @internal */
interface PresetSource
{
    // Pre:  none
    // Post: returns the stored preset with $uid, or null
    public function byUid(string $uid): ?Preset;

    // Pre:  none
    // Post: returns the default preset of $component (isDefault), or null when it has none
    public function defaultFor(string $component): ?Preset;
}
