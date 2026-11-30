<?php

namespace celo4ever\fieldslibrary\controls;

use yii\caching\CacheInterface;

// The registry kept across requests: building it expands every group's token sets, which costs a request more than
// reading it back, and it changes only with its sources or the Brand's tokens, both part of its key.
/** @internal */
final class RegistryCache
{
    private const PREFIX = 'fields-library.registry.';

    // Pre:  $dir is a control sources directory (RegistryBuilder::loadSources()); $tokens and $labels are the token
    //       sets and labels the registry is built with
    // Post: returns the key of that registry: it changes with any source file's path, size or modification time, and
    //       with the token sets and labels
    public static function key(string $dir, array $tokens, array $labels): string
    {
        $dir = rtrim($dir, '/');
        $stamps = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $stamps[substr($file->getPathname(), strlen($dir))] = [$file->getSize(), $file->getMTime()];
            }
        }
        ksort($stamps);

        return self::PREFIX . sha1(serialize([$stamps, $tokens, $labels]));
    }

    // Pre:  as key()
    // Post: returns the registry of $dir's sources expanded with $tokens and $labels: $cache's under key() when it
    //       holds one, else built and stored there; built each time without a cache
    public static function get(?CacheInterface $cache, string $dir, array $tokens, array $labels): Registry
    {
        if ($cache === null) {
            return RegistryBuilder::build(RegistryBuilder::loadSources($dir), $tokens, $labels);
        }
        $key = self::key($dir, $tokens, $labels);
        $cached = $cache->get($key);
        if ($cached instanceof Registry) {
            return $cached;
        }
        $registry = RegistryBuilder::build(RegistryBuilder::loadSources($dir), $tokens, $labels);
        $cache->set($key, $registry);

        return $registry;
    }
}
