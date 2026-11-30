<?php

use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\RegistryCache;
use celo4ever\fieldslibrary\controls\TokenSets;
use yii\caching\ArrayCache;

// Pre:  none
// Post: returns a copy of the plugin's src/controls in a new temporary directory
function fl_rc_sources(): string
{
    $dir = sys_get_temp_dir() . '/fl-registry-cache-' . bin2hex(random_bytes(6));
    $source = dirname(__DIR__, 2) . '/src/controls';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $target = $dir . substr($file->getPathname(), strlen($source));
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }
        copy($file->getPathname(), $target);
        touch($target, $file->getMTime());
    }

    return $dir;
}

it('builds the registry once and serves the same one from the cache', function () {
    $dir = fl_rc_sources();
    $cache = new ArrayCache();
    $built = RegistryBuilder::build(RegistryBuilder::loadSources($dir), TokenSets::defaults());

    $first = RegistryCache::get($cache, $dir, TokenSets::defaults(), []);
    $second = RegistryCache::get($cache, $dir, TokenSets::defaults(), []);

    expect($first->hash())->toBe($built->hash())
        ->and($first->toJson())->toBe($built->toJson())
        ->and($second->toJson())->toBe($built->toJson())
        ->and($cache->exists(RegistryCache::key($dir, TokenSets::defaults(), [])))->toBeTrue();
});

it('keys the registry by its sources, its token sets and their labels', function () {
    $dir = fl_rc_sources();
    $key = RegistryCache::key($dir, TokenSets::defaults(), []);

    $tokens = TokenSets::defaults();
    $tokens['spacing'][] = 'gutter';
    expect(RegistryCache::key($dir, $tokens, []))->not->toBe($key)
        ->and(RegistryCache::key($dir, TokenSets::defaults(), ['primary-500' => 'Brand / 500']))->not->toBe($key);

    $file = $dir . '/groups/layout.php';
    file_put_contents($file, file_get_contents($file) . "\n");
    clearstatcache();
    expect(RegistryCache::key($dir, TokenSets::defaults(), []))->not->toBe($key);
});

it('rebuilds after a source changes instead of serving the stale registry', function () {
    $dir = fl_rc_sources();
    $cache = new ArrayCache();
    $before = RegistryCache::get($cache, $dir, TokenSets::defaults(), []);

    $file = $dir . '/display/groups.php';
    file_put_contents($file, str_replace("'Higher values sit on top of lower ones.'", "'Higher values sit on top.'", file_get_contents($file)));
    touch($file, time() + 5);
    clearstatcache();
    $after = RegistryCache::get($cache, $dir, TokenSets::defaults(), []);

    expect($after->toJson())->not->toBe($before->toJson())
        ->and($after->toJson())->toContain('Higher values sit on top.');
});
