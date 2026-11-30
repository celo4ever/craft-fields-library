<?php

namespace celo4ever\fieldslibrary\helpers;

/**
 * Whether a folder the plugin writes into can be written. The plugin creates a missing folder before writing into it
 * (a package's folder, migrations/), so a missing one counts when its nearest existing parent can be written.
 *
 * @internal
 */
final class Folders
{
    // Pre:  none
    // Post: returns whether $dir is a folder that can be written, or is missing and its nearest existing parent is a
    //       folder that can be written
    public static function writable(string $dir): bool
    {
        while (!file_exists($dir) && dirname($dir) !== $dir) {
            $dir = dirname($dir);
        }

        return is_dir($dir) && is_writable($dir);
    }
}
