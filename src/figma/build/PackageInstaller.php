<?php

namespace celo4ever\fieldslibrary\figma\build;

use celo4ever\fieldslibrary\packages\PackageInstaller as Installer;

/**
 * The import migrations written before the package installer moved to packages\PackageInstaller name this class;
 * it hands them on, so they keep installing and removing their packages.
 *
 * @deprecated in 2.3.0. Use packages\PackageInstaller.
 * @internal
 */
final class PackageInstaller
{
    // Pre:  as packages\PackageInstaller::install()
    // Post: packages\PackageInstaller::install()'s
    public static function install(string $handle, \Closure $log): bool
    {
        return Installer::install($handle, $log);
    }

    // Pre:  as packages\PackageInstaller::remove()
    // Post: packages\PackageInstaller::remove()'s
    public static function remove(string $handle, \Closure $log): bool
    {
        return Installer::remove($handle, $log);
    }
}
