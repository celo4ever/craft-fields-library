<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The slice of craft\services\ProjectConfig the preset write path uses. Setting or removing a path
 * triggers the registered handlers synchronously, which is how the DB row gets written.
 *
 * @internal
 */
interface ConfigStore
{
    // Pre:  none
    // Post: returns the value at $path in the working config, or null
    public function get(string $path): mixed;

    // Pre:  $value is a Project Config payload
    // Post: stores $value at $path and runs the change handlers when the value changed or $force;
    //       returns whether the config was modified
    public function set(string $path, array $value, string $message, bool $force = false): bool;

    // Pre:  none
    // Post: removes $path and runs the remove handlers if it existed
    public function remove(string $path, string $message): void;
}
