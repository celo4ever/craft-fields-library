<?php

namespace celo4ever\fieldslibrary\helpers;

/**
 * Deterministic, RFC 4122 v5-style UUIDs for Fields Library's default presets. Unlike
 * craft\helpers\StringHelper::UUID() (random -- a fresh value on every install), the same
 * (moduleHandle, presetName) pair always produces the same uid, on every installation of the
 * plugin. This is what gives a future plugin update a stable, cross-install address to target --
 * e.g. "upgrade Hero's Split preset for every customer who hasn't customized it" -- something a
 * randomly-generated per-install uid can never support.
 *
 * forPreset() gives the Brand its stable default uid (brand\BrandModel). forComponentPreset() gives v2
 * component presets their uids (docs/specs/P2-CONTRACTS.md §3, §9.2).
 *
 * @internal
 */
final class StableUid
{
    // Fixed namespace UUID minted once for this plugin's own default presets (RFC 4122 §4.3
    // pattern: hash namespace + name). Never change this -- doing so would silently change the
    // uid of every default preset on every future fresh install.
    private const NAMESPACE = '47474b1f-7d4a-8328-22b6-3c3a54a1870f';

    // Pre:  $moduleHandle and $presetName together identify "the same default preset" across every
    //       installation of the plugin (e.g. 'brand', 'default')
    // Post: returns a deterministic RFC 4122 v5 UUID string -- identical input always yields the
    //       identical uid, on this or any other install, forever
    public static function forPreset(string $moduleHandle, string $presetName): string
    {
        return self::v5(self::NAMESPACE, $moduleHandle . ':' . $presetName);
    }

    // Pre:  $component is a v2 component handle (e.g. 'hero'); $key identifies the preset within it
    //       (the preset handle for shipped defaults)
    // Post: returns a deterministic UUID with version nibble 4 and variant nibble 8-b, so it matches
    //       craft\helpers\StringHelper::UUID_PATTERN; identical input always yields the identical uid,
    //       and the (component, key) pair is length-prefixed so no two distinct pairs share a hash input
    public static function forComponentPreset(string $component, string $key): string
    {
        return self::uuid4Like('component-preset:' . strlen($component) . ':' . $component . ':' . $key);
    }

    // Pre:  $component is the handle of a component imported from Figma; $key names one Craft item it
    //       creates (e.g. 'entryType', 'presetField', 'layout:headline')
    // Post: returns a deterministic UUID shaped as forComponentPreset()'s, in its own 'figma-import' space,
    //       so re-importing a component addresses the same entry type, field and layout elements
    public static function forFigmaImport(string $component, string $key): string
    {
        return self::uuid4Like('figma-import:' . strlen($component) . ':' . $component . ':' . $key);
    }

    // Pre:  $input is the length-prefixed name of the item
    // Post: returns sha1(namespace bytes . $input) shaped as a UUID with version nibble 4 and variant
    //       nibble 8-b (craft\helpers\StringHelper::UUID_PATTERN)
    private static function uuid4Like(string $input): string
    {
        $namespaceBytes = hex2bin(str_replace('-', '', self::NAMESPACE));
        $hash = sha1($namespaceBytes . $input);

        $timeLow = substr($hash, 0, 8);
        $timeMid = substr($hash, 8, 4);
        $timeHiAndVersion = sprintf('%04x', (hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x4000);
        $clockSeq = sprintf('%04x', (hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000);
        $node = substr($hash, 20, 12);

        return "{$timeLow}-{$timeMid}-{$timeHiAndVersion}-{$clockSeq}-{$node}";
    }

    // Pre:  $namespace is a valid UUID string; $name is any string
    // Post: returns the RFC 4122 v5 UUID for ($namespace, $name)
    private static function v5(string $namespace, string $name): string
    {
        $namespaceBytes = hex2bin(str_replace('-', '', $namespace));
        $hash = sha1($namespaceBytes . $name);

        $timeLow = substr($hash, 0, 8);
        $timeMid = substr($hash, 8, 4);
        $timeHiAndVersion = sprintf('%04x', (hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x5000);
        $clockSeq = sprintf('%04x', (hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000);
        $node = substr($hash, 20, 12);

        return "{$timeLow}-{$timeMid}-{$timeHiAndVersion}-{$clockSeq}-{$node}";
    }
}
