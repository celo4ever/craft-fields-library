<?php

namespace celo4ever\fieldslibrary\packages\structure;

/**
 * How Structure mode writes a package file (docs/specs/STRUCTURE-MODE.md §4.5): whole, beside its target, then renamed over
 * it, so a full disk or a failed write never leaves the target truncated. A PHP file is dropped from OPcache, since the
 * same request loads the manifest it rewrote.
 *
 * @internal
 */
final class AtomicFile
{
    // Pre:  $invalidate(path) drops a PHP file from OPcache (opcache_invalidate() by default)
    // Post: returns true once $path holds $bytes; false when it could not be written (its folder missing, $path a folder,
    //       a failed write or rename), $path then as it was and the temporary file this call made removed (the only
    //       file it ever removes)
    public static function write(string $path, string $bytes, ?\Closure $invalidate = null): bool
    {
        if (!is_dir(dirname($path)) || is_dir($path)) {
            return false;
        }
        $temporary = $path . '.fl-tmp-' . bin2hex(random_bytes(6));
        // Silenced: devMode turns a failed write's warning into an exception, and the caller decides what a failure does.
        $written = @file_put_contents($temporary, $bytes) === strlen($bytes) && @rename($temporary, $path);
        if (!$written) {
            if (is_file($temporary)) {
                @unlink($temporary);
            }

            return false;
        }
        if (str_ends_with($path, '.php')) {
            ($invalidate ?? static function (string $file): void {
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($file, true);
                }
            })($path);
        }

        return true;
    }
}
