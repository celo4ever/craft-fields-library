<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * One v2 component preset (docs/specs/P2-CONTRACTS.md §3), immutable. An empty $uid marks a preset that has
 * not been saved yet; a null $sortOrder means "append" and is resolved on save.
 *
 * @internal
 */
final class Preset
{
    public const SOURCE_DEFAULT = 'default';
    public const SOURCE_USER = 'user';
    public const SOURCE_IMPORT = 'import';

    public const SOURCES = [self::SOURCE_DEFAULT, self::SOURCE_USER, self::SOURCE_IMPORT];

    public const CONFIG_ROOT = 'fieldsLibrary.componentPresets';

    // Keys of the Project Config payload, in contract order (§3, plus isDefault from §6.3).
    public const CONFIG_KEYS = ['handle', 'name', 'variant', 'settingsVersion', 'settings', 'sortOrder', 'source', 'shippedHash', 'isDefault'];

    // Pre:  $settings is a settings object (§2); $source is one of SOURCES for a stored preset; $isDefault
    //       marks the component's default preset (§6.3)
    // Post: the preset holds the given values unchanged
    public function __construct(
        public readonly string $uid,
        public readonly string $component,
        public readonly string $variant,
        public readonly string $handle,
        public readonly string $name,
        public readonly int $settingsVersion,
        public readonly array $settings,
        public readonly ?int $sortOrder = null,
        public readonly string $source = self::SOURCE_USER,
        public readonly ?string $shippedHash = null,
        public readonly ?int $id = null,
        public readonly ?string $dateCreated = null,
        public readonly ?string $dateUpdated = null,
        public readonly bool $isDefault = false,
    ) {
    }

    // Pre:  $component and $uid are non-empty
    // Post: returns 'fieldsLibrary.componentPresets.<component>.<uid>'
    public static function configPath(string $component, string $uid): string
    {
        return self::CONFIG_ROOT . '.' . $component . '.' . $uid;
    }

    // Pre:  $this->uid is non-empty
    // Post: returns this preset's Project Config path
    public function path(): string
    {
        return self::configPath($this->component, $this->uid);
    }

    // Pre:  $this->sortOrder is resolved (not null) for a payload that is going to be stored
    // Post: returns the Project Config payload {handle, name, variant, settingsVersion, settings,
    //       sortOrder, source, shippedHash, isDefault} in contract key order; a null sortOrder
    //       becomes 0
    public function toConfig(): array
    {
        return [
            'handle' => $this->handle,
            'name' => $this->name,
            'variant' => $this->variant,
            'settingsVersion' => $this->settingsVersion,
            'settings' => $this->settings,
            'sortOrder' => $this->sortOrder ?? 0,
            'source' => $this->source,
            'shippedHash' => $this->shippedHash,
            'isDefault' => $this->isDefault,
        ];
    }

    // Pre:  $config is a Project Config payload as read back from Craft (keys ksorted, empty arrays
    //       dropped, so any key may be missing)
    // Post: returns the preset with missing keys defaulted (settings [], settingsVersion 1, sortOrder 0,
    //       source 'user', hashes null, isDefault false) and scalars cast to their declared types
    public static function fromConfig(string $component, string $uid, array $config): self
    {
        return new self(
            $uid,
            $component,
            (string) ($config['variant'] ?? ''),
            (string) ($config['handle'] ?? ''),
            (string) ($config['name'] ?? ''),
            (int) ($config['settingsVersion'] ?? 1),
            is_array($config['settings'] ?? null) ? $config['settings'] : [],
            (int) ($config['sortOrder'] ?? 0),
            (string) ($config['source'] ?? self::SOURCE_USER),
            self::nullableString($config['shippedHash'] ?? null),
            isDefault: (bool) ($config['isDefault'] ?? false),
        );
    }

    // Pre:  $changes maps constructor parameter names to new values
    // Post: returns a copy with those values replaced
    public function with(array $changes): self
    {
        return new self(...array_merge($this->properties(), $changes));
    }

    // Pre:  none
    // Post: returns the SettingsHasher hash of this preset's settings
    public function settingsHash(): string
    {
        return SettingsHasher::hash($this->settings);
    }

    // Pre:  none
    // Post: returns null when the preset has no shippedHash, else whether its settings differ from the
    //       shipped settings it was installed with
    public function isModified(): ?bool
    {
        return $this->shippedHash === null ? null : $this->settingsHash() !== $this->shippedHash;
    }

    // Pre:  none
    // Post: returns the API data shape: uid, component, variant, handle, name, isDefault, settingsVersion,
    //       settings, sortOrder, source, shippedHash, modified, id, dateCreated, dateUpdated
    public function toArray(): array
    {
        return [
            'uid' => $this->uid,
            'component' => $this->component,
            'variant' => $this->variant,
            'handle' => $this->handle,
            'name' => $this->name,
            'isDefault' => $this->isDefault,
            'settingsVersion' => $this->settingsVersion,
            'settings' => $this->settings,
            'sortOrder' => $this->sortOrder,
            'source' => $this->source,
            'shippedHash' => $this->shippedHash,
            'modified' => $this->isModified(),
            'id' => $this->id,
            'dateCreated' => $this->dateCreated,
            'dateUpdated' => $this->dateUpdated,
        ];
    }

    // Pre:  none
    // Post: returns every constructor parameter name => current value
    private function properties(): array
    {
        return get_object_vars($this);
    }

    // Pre:  none
    // Post: returns null for null or '', else the value cast to string
    private static function nullableString(mixed $value): ?string
    {
        return ($value === null || $value === '') ? null : (string) $value;
    }
}
