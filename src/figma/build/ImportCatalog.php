<?php

namespace celo4ever\fieldslibrary\figma\build;

use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use yii\caching\CacheInterface;

/**
 * The site's Figma imports, read back from the lock Build writes in each package (figma.lock.json,
 * figma-lock@1, docs/figma/CONTRACTS.md §6): the imports keyed by Figma file, each with the file's name, the
 * newest Figma change of its components and the components (handle, Figma node, category). The CP lists the
 * imports apart from the library with it (docs/specs/P4-CONTRACTS.md §7.1).
 *
 * The lock is Build's artifact, so the code that reads it back sits beside the code that writes it. A package
 * without a lock is no import. One that figma/detach made the site's own holds its origin record instead
 * (figma.origin.json, figma-origin@1, Detach::origin()): the Figma file it came from, which originOf() gives, so the
 * CP still lists it as imported; the importer and the import line never read it. A package with neither is a
 * hand-made component. A lock or record that is there but cannot be read makes no import either: the component stays
 * a library one, and the problem is a warning the caller logs (warnings() a lock's, which the import line also heeds;
 * originWarnings() a record's, which it does not), so a broken package never breaks a page. Nothing here needs Craft.
 *
 * @internal
 */
final class ImportCatalog
{
    public const LOCK = 'figma.lock.json';

    // A detached import's record of where it came from (Detach::origin()).
    public const ORIGIN = 'figma.origin.json';

    // A Figma file key is the URL segment after /design/; the CP's import routes take exactly this form.
    public const FILE_KEY_PATTERN = '[A-Za-z0-9]+';

    private const BUILD_CACHE_LIMIT = 256;

    /** @var array<string, array{stamp: string, build: string}> */
    private static array $buildCache = [];

    // Pre:  $imports is fileKey => import, in imports() order; $sources maps each imported component's handle
    //       to its lock's source (source()); $origins maps each detached import's handle to its record's source
    //       (origin()); $warnings lists one message per unreadable lock, $originWarnings one per unreadable record
    // Post: the catalogue holds them as they are
    private function __construct(private readonly array $imports, private readonly array $sources, private readonly array $origins, private readonly array $warnings, private readonly array $originWarnings)
    {
    }

    // Pre:  $dirs maps component handle => package directory, in discovery order; $libraryDir is the plugin's
    //       own components directory; $category returns a component's manifest category, or null when its
    //       manifest does not load
    // Post: returns the packages build() looks at, {handle, category, dir}: every component loaded from a
    //       directory outside $libraryDir, since a library component is never an import; $category is asked
    //       only for those
    public static function sitePackages(array $dirs, string $libraryDir, \Closure $category): array
    {
        $prefix = rtrim($libraryDir, '/') . '/';
        $packages = [];
        foreach ($dirs as $handle => $dir) {
            if (!is_string($dir) || str_starts_with($dir, $prefix)) {
                continue;
            }
            $value = $category((string) $handle);
            if ($value !== null) {
                $packages[] = ['handle' => (string) $handle, 'category' => (string) $value, 'dir' => $dir];
            }
        }

        return $packages;
    }

    // Pre:  $packages lists the components to look at, each {handle, category, dir}: dir is the package
    //       directory, or null for a component with none
    // Post: returns the catalogue of the packages whose directory holds a readable lock of their own handle
    //       (source()); each import is {fileKey, name, lastModified, components: [{handle, nodeId, category}]}:
    //       its name and lastModified are those of its most recently changed component in Figma (a file
    //       renamed between two pulls shows its current name), lastModified null when no lock dates it; its
    //       components are sorted by handle; the imports are sorted by name, case-insensitively, then fileKey.
    //       Every other package is no import; one with no lock and a readable origin record is a detached import
    //       (originOf()). Each lock that is there but unreadable adds a warning, and each such record an origin
    //       warning
    public static function build(array $packages): self
    {
        $files = [];
        $origins = [];
        $warnings = [];
        $originWarnings = [];
        foreach ($packages as $package) {
            $dir = $package['dir'] ?? null;
            if (!is_string($dir) || $dir === '') {
                continue;
            }
            $handle = (string) $package['handle'];
            [$source, $warning] = self::source($handle, $dir);
            if ($warning !== null) {
                $warnings[] = $warning;
            } elseif ($source === null) {
                [$origin, $originWarning] = self::origin($handle, $dir);
                if ($origin !== null) {
                    $origins[$handle] = $origin;
                }
                if ($originWarning !== null) {
                    $originWarnings[] = $originWarning;
                }
            }
            if ($source !== null) {
                $files[$source['fileKey']][] = $source + ['handle' => $handle, 'category' => (string) ($package['category'] ?? '')];
            }
        }

        $imports = [];
        $sources = [];
        foreach ($files as $fileKey => $members) {
            usort($members, static fn (array $a, array $b): int => strcmp($a['handle'], $b['handle']));
            $newest = $members[0];
            $newestTime = self::time($newest['lastModified']);
            foreach ($members as $member) {
                $time = self::time($member['lastModified']);
                if ($time !== null && ($newestTime === null || $time > $newestTime)) {
                    $newest = $member;
                    $newestTime = $time;
                }
                $sources[$member['handle']] = array_intersect_key($member, array_flip(['fileKey', 'fileName', 'nodeId', 'rootName', 'lastModified', 'fingerprint', 'build']));
            }
            $imports[(string) $fileKey] = [
                'fileKey' => (string) $fileKey,
                'name' => $newest['fileName'],
                'lastModified' => $newestTime === null ? null : $newest['lastModified'],
                'components' => array_map(static fn (array $m): array => ['handle' => $m['handle'], 'nodeId' => $m['nodeId'], 'category' => $m['category']], $members),
            ];
        }
        uasort($imports, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']) ?: strcmp($a['fileKey'], $b['fileKey']));

        return new self($imports, $sources, $origins, $warnings, $originWarnings);
    }

    // Pre:  none
    // Post: returns every import, in the catalogue's order (by name, then fileKey)
    public function imports(): array
    {
        return array_values($this->imports);
    }

    // Pre:  none
    // Post: returns the import of Figma file $fileKey, or null when no component comes from it
    public function import(string $fileKey): ?array
    {
        return $this->imports[$fileKey] ?? null;
    }

    // Pre:  none
    // Post: returns the handles of the components imported from Figma (a readable lock of their own), sorted; a
    //       detached import is the site's own
    public function handles(): array
    {
        $handles = array_map('strval', array_keys($this->sources));
        sort($handles);

        return $handles;
    }

    // Pre:  none
    // Post: returns the fileKey of the Figma file component $handle was imported from, or null for a component
    //       that is not an import
    public function importOf(string $handle): ?string
    {
        return $this->sources[$handle]['fileKey'] ?? null;
    }

    // Pre:  none
    // Post: returns where component $handle came from in Figma, {fileKey, fileName, nodeId, detached}: an import's
    //       lock (detached false), or a detached import's origin record (detached true); null for a component that
    //       never came from Figma
    public function originOf(string $handle): ?array
    {
        $source = $this->sources[$handle] ?? null;
        if ($source !== null) {
            return ['fileKey' => $source['fileKey'], 'fileName' => $source['fileName'], 'nodeId' => $source['nodeId'], 'detached' => false];
        }
        $origin = $this->origins[$handle] ?? null;

        return $origin === null ? null : $origin + ['detached' => true];
    }

    // Pre:  $brandFileKey is the Figma file the Brand was loaded from (brand.source.fileKey, Brand::sourceFileKey()), or
    //       null
    //       when the Brand has none
    // Post: returns why component $handle's Brand is not active, a sentence naming both files, when it is imported
    //       from a Figma file other than $brandFileKey: its colours and texts are that file's foundations, which the
    //       Brand does not have, so it renders without them until a Brand of its file is loaded (docs/specs/P4-BRAND.md
    //       §9); null for a library component and an import of the Brand's file
    public function brandInactive(string $handle, ?string $brandFileKey): ?string
    {
        $fileKey = $this->importOf($handle);
        if ($fileKey === null || $fileKey === $brandFileKey) {
            return null;
        }
        $name = $this->import($fileKey)['name'] ?? $fileKey;

        return $brandFileKey === null
            ? "{$handle} is imported from “{$name}” ({$fileKey}), and the Brand was loaded from no Figma file."
            : "{$handle} is imported from “{$name}” ({$fileKey}), not from the file the Brand was loaded from ({$brandFileKey}).";
    }

    // Pre:  none
    // Post: returns handle => fileKey for every imported component, by handle
    public function fileKeys(): array
    {
        $keys = array_map(static fn (array $source): string => $source['fileKey'], $this->sources);
        ksort($keys, SORT_STRING);

        return $keys;
    }

    // Pre:  none
    // Post: returns the lock's source of imported component $handle, {fileKey, fileName, nodeId, rootName,
    //       lastModified, fingerprint} as source() reads them, or null for a component that is not an import
    public function sourceOf(string $handle): ?array
    {
        return $this->sources[$handle] ?? null;
    }

    // Pre:  none
    // Post: returns the other imported components of the Figma set $handle comes from (its file and node), in package
    //       order: they share its item on the import line; [] for one alone or a component that is not an import
    public function sharing(string $handle): array
    {
        $source = $this->sources[$handle] ?? null;

        return $source === null ? [] : array_values(array_diff($this->importsOf($source['fileKey'], $source['nodeId']), [$handle]));
    }

    // Pre:  none
    // Post: returns the imported components of Figma node $nodeId of file $fileKey, by handle; [] when none is
    public function importsOf(string $fileKey, string $nodeId): array
    {
        $handles = array_keys(array_filter($this->sources, static fn (array $source): bool => $source['fileKey'] === $fileKey && $source['nodeId'] === $nodeId));
        sort($handles, SORT_STRING);

        return array_map('strval', $handles);
    }

    // Pre:  $root is a directory of component packages (the site's)
    // Post: returns the catalogue of every package folder under it that holds a lock, its handle the folder's name,
    //       whatever its manifest: what is imported on disk, for a step that must not take what a package still holds
    //       (warnings() names its unreadable locks only: a detached import's record is no import)
    public static function onDisk(string $root): self
    {
        $dirs = glob(rtrim($root, '/') . '/*', GLOB_ONLYDIR) ?: [];
        sort($dirs, SORT_STRING);

        return self::build(array_map(static fn (string $dir): array => ['handle' => basename($dir), 'category' => '', 'dir' => $dir], $dirs));
    }

    // Pre:  none
    // Post: returns one message per lock that is there but could not be read, in package order
    public function warnings(): array
    {
        return $this->warnings;
    }

    // Pre:  none
    // Post: returns one message per origin record (figma.origin.json) that is there but could not be read, in
    //       package order: only the CP's listing reads the records, so the import line never heeds these
    public function originWarnings(): array
    {
        return $this->originWarnings;
    }

    // Pre:  $dir is the package directory of component $handle
    // Post: returns [source, null] for a readable lock: source {fileKey, fileName, nodeId, rootName,
    //       lastModified, fingerprint}, the lock's own values ('' for a missing rootName or lastModified; fingerprint,
    //       the import fingerprint, null for a lock built before the line, ASSEMBLY-LINE §4); [null, null] when
    //       the package has no lock; and [null, warning] when the lock is there but is no figma-lock@1
    //       document, names another component, or lacks its file key (a Figma key: letters and digits), its
    //       file name or its node
    private static function source(string $handle, string $dir): array
    {
        $path = rtrim($dir, '/') . '/' . self::LOCK;
        if (!is_file($path)) {
            return [null, null];
        }
        $problem = static fn (string $why): array => [null, "The Figma lock {$path} cannot be read, so '{$handle}' is not listed as an import: {$why}"];
        try {
            $lock = Artifact::decode((string) @file_get_contents($path), PackageBuilder::LOCK_SCHEMA);
        } catch (\JsonException|\InvalidArgumentException $e) {
            return $problem($e->getMessage());
        }
        if (($lock['handle'] ?? null) !== $handle) {
            return $problem('it is the lock of ' . json_encode($lock['handle'] ?? null) . '.');
        }
        $source = is_array($lock['source'] ?? null) ? $lock['source'] : [];
        [$figma, $warning] = self::figmaSource($source, $problem);
        if ($figma === null) {
            return [null, $warning];
        }

        return [$figma + [
            'rootName' => is_string($source['rootName'] ?? null) ? $source['rootName'] : '',
            'lastModified' => is_string($source['lastModified'] ?? null) ? $source['lastModified'] : '',
            'fingerprint' => is_string($source['fingerprint'] ?? null) && $source['fingerprint'] !== '' ? $source['fingerprint'] : null,
            'build' => self::buildOf($dir),
        ], null];
    }

    // Pre:  none
    // Post: clears the in-process build cache (for tests simulating a fresh request)
    public static function resetBuildCache(): void
    {
        self::$buildCache = [];
    }

    // Pre:  $dir is a package directory; $cache, when given, persists build hashes across requests (defaults to
    //       Craft's cache when Craft is bootstrapped)
    // Post: returns the sha1 of what its build wrote that a reviewer judges: component.php, content-model.json and every
    //       file under templates/, presets/ and samples/, each by its relative path and contents; the lock, overrides.json
    //       and verify/ (a check's measurements) are left out. Caches by each file's size and modification time so
    //       repeated requests avoid re-reading and hashing unchanged files
    public static function buildOf(string $dir, ?CacheInterface $cache = null): string
    {
        $dir = rtrim($dir, '/');
        $stamps = [];
        foreach (['component.php', 'content-model.json'] as $path) {
            $full = "{$dir}/{$path}";
            if (is_file($full)) {
                $stamps[$path] = [(int) filesize($full), (int) filemtime($full)];
            }
        }
        foreach (['templates', 'presets', 'samples'] as $folder) {
            if (!is_dir("{$dir}/{$folder}")) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$dir}/{$folder}", \FilesystemIterator::SKIP_DOTS)) as $item) {
                if ($item instanceof \SplFileInfo && $item->isFile()) {
                    $path = substr($item->getPathname(), strlen($dir) + 1);
                    $stamps[$path] = [(int) $item->getSize(), (int) $item->getMTime()];
                }
            }
        }
        ksort($stamps, SORT_STRING);
        $stamp = sha1(serialize($stamps));
        $cacheKey = 'fields-library:import-build:' . sha1($dir);

        $local = self::$buildCache[$cacheKey] ?? null;
        if ($local !== null && $local['stamp'] === $stamp) {
            return $local['build'];
        }

        $cache ??= self::craftCache();
        $cached = $cache?->get($cacheKey);
        if (is_array($cached) && ($cached['stamp'] ?? null) === $stamp && is_string($cached['build'] ?? null)) {
            self::rememberBuild($cacheKey, $stamp, $cached['build']);

            return $cached['build'];
        }

        $paths = array_keys($stamps);
        $build = sha1(implode("\n", array_map(static fn (string $path): string => $path . ':' . sha1((string) file_get_contents("{$dir}/{$path}")), $paths)));
        self::rememberBuild($cacheKey, $stamp, $build);
        $cache?->set($cacheKey, ['stamp' => $stamp, 'build' => $build], 0);

        return $build;
    }

    // Pre:  none
    // Post: stores [$stamp, $build] in the bounded in-process cache for $cacheKey
    private static function rememberBuild(string $cacheKey, string $stamp, string $build): void
    {
        if (!isset(self::$buildCache[$cacheKey]) && count(self::$buildCache) >= self::BUILD_CACHE_LIMIT) {
            array_shift(self::$buildCache);
        }
        self::$buildCache[$cacheKey] = ['stamp' => $stamp, 'build' => $build];
    }

    // Pre:  none
    // Post: returns Craft's cache component when Craft is bootstrapped, else null
    private static function craftCache(): ?CacheInterface
    {
        if (!class_exists(\Craft::class, false)) {
            return null;
        }
        /** @var mixed $app */
        $app = \Craft::$app;

        return $app instanceof \yii\base\Application ? $app->getCache() : null;
    }

    // Pre:  $dir is the package directory of component $handle, which holds no lock
    // Post: returns [origin, null] for a readable figma-origin@1 record (Detach::origin()): origin {fileKey, fileName,
    //       nodeId}; [null, null] when the package has none; and [null, warning] when the record is no such document,
    //       names another component, or lacks its file key, its file name or its node
    private static function origin(string $handle, string $dir): array
    {
        $path = rtrim($dir, '/') . '/' . self::ORIGIN;
        if (!is_file($path)) {
            return [null, null];
        }
        $problem = static fn (string $why): array => [null, "The Figma origin record {$path} cannot be read, so '{$handle}' is not listed as imported: {$why}"];
        try {
            $record = Artifact::decode((string) @file_get_contents($path), Detach::ORIGIN_SCHEMA);
        } catch (\JsonException|\InvalidArgumentException $e) {
            return $problem($e->getMessage());
        }
        if (($record['handle'] ?? null) !== $handle) {
            return $problem('it is the record of ' . json_encode($record['handle'] ?? null) . '.');
        }

        return self::figmaSource(is_array($record['source'] ?? null) ? $record['source'] : [], $problem);
    }

    // Pre:  $source is a lock's or an origin record's source; $problem turns a reason into [null, warning]
    // Post: returns [{fileKey, fileName, nodeId}, null] when $source names a Figma file key (letters and digits), a file
    //       name and a node; else $problem's answer for the first it lacks
    private static function figmaSource(array $source, \Closure $problem): array
    {
        $fileKey = $source['fileKey'] ?? null;
        if (!is_string($fileKey) || preg_match('/^' . self::FILE_KEY_PATTERN . '$/D', $fileKey) !== 1) {
            return $problem('its source has no Figma file key.');
        }
        $fileName = is_string($source['fileName'] ?? null) ? trim($source['fileName']) : '';
        if ($fileName === '') {
            return $problem('its source has no file name.');
        }
        $nodeId = $source['nodeId'] ?? null;
        if (!is_string($nodeId) || trim($nodeId) === '') {
            return $problem('its source has no Figma node.');
        }

        return [['fileKey' => $fileKey, 'fileName' => $fileName, 'nodeId' => $nodeId], null];
    }

    // Pre:  none
    // Post: returns the Unix time of a Figma lastModified (ISO 8601), or null when it is empty or no date
    private static function time(string $value): ?int
    {
        if ($value === '') {
            return null;
        }
        $time = strtotime($value);

        return $time === false ? null : $time;
    }
}
