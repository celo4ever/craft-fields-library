<?php

namespace celo4ever\fieldslibrary\fields\presetfield;

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\templates\TemplateSlots;

/**
 * PresetField's value rules (docs/specs/P3-CONTRACTS.md §6.1), free of Craft so they are unit-tested:
 * normalization to a preset uid, validation against the field's component, and the grouped select
 * options of its input.
 *
 * @internal
 */
final class PresetValue
{
    // RFC 4122 shape without a version check: StableUid preset uids are name-based v5 (P2-CONTRACTS §7.2).
    private const UID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    // Pre:  none
    // Post: returns whether $value has the shape of a preset uid
    public static function isUid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::UID_PATTERN, $value) === 1;
    }

    // Pre:  none
    // Post: returns the trimmed uid for a uid-shaped string; null for every other value, including a row id
    //       (an integer or a string of digits)
    public static function normalize(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return self::isUid($value) || TemplateSlots::parse($value) !== null ? $value : null;
    }

    // Pre:  $uid is a normalized value
    // Post: returns null when $uid is null or a preset of $component, else the reason it is not:
    //       'unknown' (no preset has this uid) or the other component's handle
    public static function invalidReason(?string $uid, ?string $component, PresetLookup $lookup): ?string
    {
        if ($uid === null || TemplateSlots::parse($uid) !== null) {
            return null;
        }

        $preset = $lookup->preset($uid);
        if ($preset === null) {
            return 'unknown';
        }

        return $preset->component === $component ? null : $preset->component;
    }

    // Pre:  $uid is a normalized value
    // Post: returns the other component's handle when $uid is a preset of another component than $component, the one
    //       value an element save refuses; null otherwise. A uid of no preset (one deleted on another environment) is
    //       saved as it is: the block renders its component's default, and the picker names the missing preset
    public static function refusal(?string $uid, ?string $component, PresetLookup $lookup): ?string
    {
        $reason = self::invalidReason($uid, $component, $lookup);

        return $reason === 'unknown' ? null : $reason;
    }

    // Pre:  $value is the normalized value; $noneLabel labels the blank choice; $missingLabel(uid) labels a
    //       value that is no preset of $component
    // Post: returns Craft select options: the blank choice (value ''), then the current value when it is
    //       not among the presets, then the presets of $component; grouped by variant ({optgroup: label}
    //       entries, manifest variant order, then unknown variants by first use) when they span more than one
    //       variant, flat otherwise
    public static function options(?string $component, ?string $value, PresetLookup $lookup, string $noneLabel, \Closure $missingLabel): array
    {
        $presets = $component ? $lookup->presetsOf($component) : [];
        $options = [['label' => $noneLabel, 'value' => '']];

        $known = [];
        foreach ($presets as $preset) {
            $known[$preset->uid] = true;
        }
        if ($value !== null && !isset($known[$value])) {
            $options[] = ['label' => $missingLabel($value), 'value' => $value];
        }

        $groups = [];
        foreach ($presets as $preset) {
            $groups[$preset->variant][] = $preset;
        }
        if (count($groups) <= 1) {
            foreach ($presets as $preset) {
                $options[] = self::option($preset);
            }

            return $options;
        }

        $labels = $lookup->variantLabels($component);
        $order = array_merge(array_keys(array_intersect_key($labels, $groups)), array_keys(array_diff_key($groups, $labels)));
        foreach ($order as $variant) {
            $options[] = ['optgroup' => $labels[$variant] ?? ucfirst((string) $variant)];
            foreach ($groups[$variant] as $preset) {
                $options[] = self::option($preset);
            }
        }

        return $options;
    }

    // Pre:  none
    // Post: returns the select option of $preset: its name as label, its uid as value
    private static function option(Preset $preset): array
    {
        return ['label' => $preset->name, 'value' => $preset->uid];
    }
}
