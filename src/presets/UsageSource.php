<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The usage port of the preset domain: who uses a preset, read from wherever the site keeps its content.
 * PresetManager refuses a delete, or a write that takes the default away from its component, on what this
 * answers, so the guards live in the domain write and run against fakes; services\Usage implements it
 * over Craft's elements and the stored presets.
 *
 * A usage is {content: [...], presets: [...]} (services\Usage::of() documents the items). A content item
 * with via 'default' is a PresetField value that names no preset of the field's component, so the block
 * renders the component's default preset.
 *
 * @internal
 */
interface UsageSource
{
    // Pre:  $preset is a stored preset
    // Post: returns its usage: the content values that select it, the presets that reference it and, when
    //       it is its component's default, the content and the presets that rely on that default
    public function of(Preset $preset): array;

    // Pre:  $default is its component's default preset; $presets are the stored presets as a write leaves
    //       them (that write included)
    // Post: returns the usage that relies on $default being the default: the content values of the
    //       component's PresetFields that name none of the component's $presets (via 'default'; no
    //       revisions), and the presets of $presets whose defaultStyle nodes fall back to it (via 'default')
    public function ofDefault(Preset $default, array $presets): array;

    // Pre:  none
    // Post: returns the content items of every value of $component's PresetFields, whatever it holds (a preset of
    //       the component, another uid, or nothing): the content a removal of the component would delete, since its
    //       entry types and global sets go with it; each item typed as of() types its items
    public function ofComponent(string $component): array;
}
