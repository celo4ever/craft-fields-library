<?php

namespace celo4ever\fieldslibrary\manifest;

use celo4ever\fieldslibrary\controls\DisplayBuilder;

/**
 * The shape of preset settings (docs/specs/P2-CONTRACTS.md §2), each list in canonical order: the sections, the
 * fields of a node and the slots of a node's background. SettingsValidator, which refuses settings that break
 * the shape, and presets\SettingsCanonicalizer, which orders what Project Config hands back and refuses
 * nothing, both read them here; the editor's copies (resources/editor/src/types/settings.ts) are pinned to
 * them by its parity fixture canonical-presets.json.
 *
 * @internal
 */
final class SettingsForm
{
    public const SECTIONS = ['nodes', 'toggles', 'options', 'refs', 'samples'];

    public const NODE_KEYS = ['style', 'extra', 'ref', 'stateRefs', 'bg', 'tag'];

    // The compiler reads the same slots and the registry's display places each one (display.bgSlots), so the
    // list lives in the controls layer, below this one.
    public const BG_SLOTS = DisplayBuilder::BG_SLOTS;
}
