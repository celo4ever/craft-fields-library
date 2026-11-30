<?php

namespace celo4ever\fieldslibrary\presets;

use Craft;

/**
 * ConfigStore over Craft's project config service.
 *
 * @internal
 */
final class CraftConfigStore implements ConfigStore
{
    // Pre:  the Craft application is bootstrapped
    // Post: returns the value at $path in the working project config, or null
    public function get(string $path): mixed
    {
        return Craft::$app->getProjectConfig()->get($path);
    }

    // Pre:  the Craft application is bootstrapped; project config is writable
    // Post: delegates to ProjectConfig::set(); returns whether the config was modified
    public function set(string $path, array $value, string $message, bool $force = false): bool
    {
        return Craft::$app->getProjectConfig()->set($path, $value, $message, true, $force);
    }

    // Pre:  the Craft application is bootstrapped; project config is writable
    // Post: delegates to ProjectConfig::remove()
    public function remove(string $path, string $message): void
    {
        Craft::$app->getProjectConfig()->remove($path, $message);
    }
}
