<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The install decision for one shipped default (docs/specs/P2-CONTRACTS.md §3): missing → add;
 * present and unmodified (current settings hash == stored shippedHash) → update; present and
 * modified → skip. 'unchanged' is an update that would write nothing, and 'conflict' covers a missing
 * preset whose handle (or uid) is already held by another preset.
 *
 * @internal
 */
final class InstallPlanner
{
    public const ADD = 'add';
    public const UPDATE = 'update';
    public const UNCHANGED = 'unchanged';
    public const SKIP = 'skip';
    public const CONFLICT = 'conflict';
    // The reason an UPDATE gives when it only records as shipped a preset whose settings are already what is shipped.
    public const ADOPTED = 'adopted: matches what this version ships';

    // Pre:  $existing is the stored preset with the shipped preset's uid (or null); $handleHolder is the
    //       stored preset of $component with the shipped handle (or null); $shippedHash is the
    //       SettingsHasher hash of the shipped settings in stored form
    // Post: returns ['action' => ADD|UPDATE|UNCHANGED|SKIP|CONFLICT, 'reason' => ?string]: a stored preset edited since
    //       it was installed, or never recorded as shipped, is skipped, unless its settings are already the shipped
    //       ones: then it is adopted, an UPDATE with the reason ADOPTED that writes them unchanged with $shippedHash, so
    //       later versions reach it
    public static function decide(
        string $component,
        ?Preset $existing,
        ?Preset $handleHolder,
        string $shippedHash,
        string $variant,
        int $settingsVersion,
    ): array {
        if ($existing === null) {
            if ($handleHolder !== null) {
                return ['action' => self::CONFLICT, 'reason' => "handle already used by preset {$handleHolder->uid}"];
            }

            return ['action' => self::ADD, 'reason' => null];
        }

        if ($existing->component !== $component) {
            return ['action' => self::CONFLICT, 'reason' => "uid already used by a '{$existing->component}' preset"];
        }
        if ($existing->shippedHash !== $shippedHash && $existing->settingsHash() === $shippedHash) {
            return ['action' => self::UPDATE, 'reason' => self::ADOPTED];
        }
        if ($existing->shippedHash === null) {
            return ['action' => self::SKIP, 'reason' => 'not installed from a shipped default (no shippedHash)'];
        }
        if ($existing->settingsHash() !== $existing->shippedHash) {
            return ['action' => self::SKIP, 'reason' => 'modified since it was installed'];
        }
        if ($existing->shippedHash === $shippedHash && $existing->variant === $variant && $existing->settingsVersion === $settingsVersion) {
            return ['action' => self::UNCHANGED, 'reason' => null];
        }

        return ['action' => self::UPDATE, 'reason' => null];
    }
}
