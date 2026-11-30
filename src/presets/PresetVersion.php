<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\controls\Registry;

// Optimistic concurrency for preset writes (P4-CONTRACTS §2, API6). A preset's version is an opaque hash of
// what is stored for it: its Project Config payload (Preset::CONFIG_KEYS), scalars typed as they read back
// and settings pruned as SettingsHasher prunes them, so the version survives a Project Config round trip,
// does not depend on dateUpdated (whole seconds in the DB), and changes with every write that changes the
// stored preset. Every preset payload the editor API sends carries it as 'version'; update and delete
// accept it back as 'expectedVersion', and refusal() refuses with 'version_conflict', the current preset as
// data, when the stored preset has moved on (ApiEnvelope maps it to 409).
/** @internal */
final class PresetVersion
{
    public const E_CONFLICT = 'version_conflict';

    public const FIELD = 'expectedVersion';

    // Pre:  $data holds a preset's stored fields in the Preset::toArray() shape (settings an array or a
    //       \stdClass, as ApiEnvelope::presetData() gives it); missing keys take Preset::fromConfig()'s defaults
    // Post: returns the 40-char lowercase hex sha1 of the canonical JSON of Preset::CONFIG_KEYS: handle,
    //       name, variant and source as strings, settingsVersion and sortOrder as ints, shippedHash as a
    //       string or null, isDefault as a bool, and settings after SettingsHasher::prune()
    public static function fromData(array $data): string
    {
        $settings = $data['settings'] ?? [];
        if ($settings instanceof \stdClass) {
            $settings = json_decode(json_encode($settings, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        }

        return sha1(Registry::canonicalJson([
            'handle' => (string) ($data['handle'] ?? ''),
            'name' => (string) ($data['name'] ?? ''),
            'variant' => (string) ($data['variant'] ?? ''),
            'settingsVersion' => (int) ($data['settingsVersion'] ?? 1),
            'settings' => SettingsHasher::prune(is_array($settings) ? $settings : []),
            'sortOrder' => (int) ($data['sortOrder'] ?? 0),
            'source' => (string) ($data['source'] ?? Preset::SOURCE_USER),
            'shippedHash' => self::nullableString($data['shippedHash'] ?? null),
            'isDefault' => (bool) ($data['isDefault'] ?? false),
        ]));
    }

    // Pre:  none
    // Post: returns the version of $preset: fromData() of its toArray()
    public static function of(Preset $preset): string
    {
        return self::fromData($preset->toArray());
    }

    // Pre:  none
    // Post: returns ApiEnvelope::presetData($preset) plus 'version'
    public static function payload(Preset $preset): array
    {
        return ApiEnvelope::presetData($preset) + ['version' => self::of($preset)];
    }

    // Pre:  $data is one preset payload (ApiEnvelope::presetData() shape)
    // Post: returns it with 'version' set to fromData($data)
    public static function withVersion(array $data): array
    {
        $data['version'] = self::fromData($data);

        return $data;
    }

    // Pre:  $body is a decoded request body (any type)
    // Post: returns [whether the body carries expectedVersion (non-null), its value]
    public static function expected(mixed $body): array
    {
        $value = is_array($body) ? ($body[self::FIELD] ?? null) : null;

        return [$value !== null, $value];
    }

    // Pre:  $current is the stored preset the write targets (null when it does not exist); $body is the
    //       decoded request body
    // Post: returns null when the write may proceed: no expectedVersion, no stored preset (the endpoint
    //       answers its own not found), or an expectedVersion equal to $current's version; else the refusal:
    //       'invalid_type' when expectedVersion is not a non-empty string, 'version_conflict' with the
    //       current preset payload (with its version) as data when it names another version
    public static function refusal(?Preset $current, mixed $body): ?Outcome
    {
        [$given, $expected] = self::expected($body);
        if (!$given || $current === null) {
            return null;
        }
        if (!is_string($expected) || $expected === '') {
            return Outcome::failure([ValidationOutcome::error(self::FIELD, PresetManager::E_INVALID_TYPE, "'" . self::FIELD . "' must be the preset's version string.")]);
        }
        $version = self::of($current);
        if ($expected === $version) {
            return null;
        }
        $message = "Preset {$current->uid} changed since version {$expected}; its current version is {$version}.";

        return Outcome::failure([ValidationOutcome::error(self::FIELD, self::E_CONFLICT, $message)], [], self::payload($current));
    }

    // Pre:  $body is a decoded request body
    // Post: returns $body without expectedVersion (unchanged when it is not an array)
    public static function strip(mixed $body): mixed
    {
        if (is_array($body)) {
            unset($body[self::FIELD]);
        }

        return $body;
    }

    // Pre:  none
    // Post: returns null for null or '', else the value cast to string
    private static function nullableString(mixed $value): ?string
    {
        return ($value === null || $value === '') ? null : (string) $value;
    }
}
