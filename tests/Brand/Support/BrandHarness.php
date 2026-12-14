<?php

namespace celo4ever\fieldslibrary\tests\Brand\Support;

use craft\helpers\ProjectConfig as ProjectConfigHelper;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandAssets;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\presets\ConfigStore;

/**
 * A Brand service over in-memory collaborators: a nested Project Config (get() of a parent path returns its
 * children, as Craft does), fake assets, a counter uid factory, a fake preset token index, a fake count of the
 * elements whose content holds each mark's class and a CSS file in the system temp directory.
 */
final class BrandHarness implements ConfigStore, BrandAssets
{
    public const SITE_UID = '92c1fac0-365f-4c91-ac16-7eb25d5f64a6';

    /** @var array nested config */
    public array $config = [];

    /** @var list<array{0: string, 1: string}> [operation, path] per write that changed the config */
    public array $writes = [];

    /** @var array<string, array> uid => asset info */
    public array $assets = [];

    /** @var list<string> the uids of the assets the acting user may not view */
    public array $hidden = [];

    /** @var array<string, list<string>> token => preset labels using it */
    public array $tokenUsers = [];

    /** @var array<string, int> mark class => elements whose content holds it */
    public array $markUsers = [];

    public bool $canEdit = true;

    public bool $admin = true;

    public string $cssPath;

    public string $exportPath;

    public Brand $brand;

    private int $uids = 0;

    // Pre:  none
    // Post: an empty harness whose service has no Brand stored yet
    public function __construct()
    {
        $this->cssPath = sys_get_temp_dir() . '/fl-brand-test-' . bin2hex(random_bytes(6)) . '.css';
        $this->exportPath = sys_get_temp_dir() . '/fl-brand-test-' . bin2hex(random_bytes(6)) . '-foundations.json';
        $this->brand = new Brand();
        $this->brand->useCollaborators(
            $this,
            fn (): bool => $this->canEdit,
            $this,
            fn (): string => sprintf('00000000-0000-4000-8000-%012d', ++$this->uids),
            fn (array $tokens): array => array_values(array_unique(array_merge(...array_map(fn (string $t): array => $this->tokenUsers[$t] ?? [], $tokens)))),
            $this->cssPath,
            fn (string $class): int => $this->markUsers[$class] ?? 0,
            fn (): bool => $this->admin,
            $this->exportPath,
        );
    }

    // Pre:  none
    // Post: returns a harness holding this site's Brand at fieldsLibrary.brand (siteConfig())
    public static function site(): self
    {
        $h = new self();
        $h->config['fieldsLibrary']['brand'] = self::siteConfig();

        return $h;
    }

    // Pre:  none
    // Post: returns this site's stored fieldsLibrary.brand map, schema 2 (tests/Brand/fixtures/site-brand-config.json)
    public static function siteConfig(): array
    {
        return self::fixture('site-brand-config.json');
    }

    // Pre:  $case is a case of tests/Brand/fixtures/schema1-brands.json: default, site (this site's map before
    //       2.15.0), wide or off
    // Post: returns ['config' => its schema-1 fieldsLibrary.brand map, 'vars' => the '--fl-*' => value the schema-1
    //       BrandCss::vars() gave for it (plugin 2.14.0)]
    public static function schema1(string $case): array
    {
        return self::fixture('schema1-brands.json')[$case];
    }

    // Pre:  none
    // Post: returns BrandModel::defaults() with the text styles' line heights and letter spacings of schema 1's defaults
    //       (BrandUpgrade's V1_SLOTS and V1_TRACKING, the library's until 2026-12-14): what a Brand upgraded from schema
    //       1 keeps where its map left them out, as it keeps its square corners
    public static function schema1Defaults(): array
    {
        $model = BrandModel::defaults();
        foreach ($model['textStyles'] as $i => $style) {
            $model['textStyles'][$i]['lineHeights'] = ['base' => in_array($style['slug'], ['display', 'h1', 'h2', 'h3'], true) ? 1.25 : 1.6];
            $model['textStyles'][$i]['letterSpacings'] = ['base' => -0.02];
        }

        return $model;
    }

    // Pre:  none
    // Post: returns this site's Brand model (tests/Brand/fixtures/site-brand-model.json, shared with the TS twin)
    public static function siteModel(): array
    {
        return self::fixture('site-brand-model.json');
    }

    // Pre:  none
    // Post: returns this site's v1 Brand entry, fieldsLibrary.presets.brand.<SITE_UID> before the P6 purge
    //       (tests/Brand/fixtures/site-brand-v1-entry.json)
    public static function siteV1Entry(): array
    {
        return self::fixture('site-brand-v1-entry.json');
    }

    // Pre:  none
    // Post: returns this site's exported _fl-brand.css, BrandCss::build() of siteModel()
    //       (tests/Brand/fixtures/site-brand.css)
    public static function siteCss(): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/fixtures/site-brand.css');
    }

    // Pre:  none
    // Post: returns the value at the dotted $path, or null
    public function get(string $path): mixed
    {
        $node = $this->config;
        foreach (explode('.', $path) as $key) {
            if (!is_array($node) || !array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return $node;
    }

    // Pre:  none
    // Post: stores the cleaned value as ProjectConfig::set() does; returns whether it changed
    public function set(string $path, array $value, string $message, bool $force = false): bool
    {
        $clean = ProjectConfigHelper::cleanupConfig($value);
        if ($this->get($path) === $clean && !$force) {
            return false;
        }
        $node = &$this->config;
        foreach (explode('.', $path) as $key) {
            if (!isset($node[$key]) || !is_array($node[$key])) {
                $node[$key] = [];
            }
            $node = &$node[$key];
        }
        $node = $clean;
        unset($node);
        $this->writes[] = ['set', $path];

        return true;
    }

    // Pre:  none
    // Post: removes $path when it exists
    public function remove(string $path, string $message): void
    {
        $keys = explode('.', $path);
        $last = array_pop($keys);
        $node = &$this->config;
        foreach ($keys as $key) {
            if (!isset($node[$key]) || !is_array($node[$key])) {
                return;
            }
            $node = &$node[$key];
        }
        if (array_key_exists($last, $node)) {
            unset($node[$last]);
            $this->writes[] = ['remove', $path];
        }
    }

    // Pre:  none
    // Post: returns the fake asset's info, or null
    public function info(string $uid): ?array
    {
        return $this->assets[$uid] ?? null;
    }

    // Pre:  none
    // Post: returns whether a fake asset has $uid and is not $hidden
    public function viewable(string $uid): bool
    {
        return isset($this->assets[$uid]) && !in_array($uid, $this->hidden, true);
    }

    // Pre:  none
    // Post: returns the uid of the fake asset with $id (its 'id' key), or null
    public function uidForId(int $id): ?string
    {
        foreach ($this->assets as $uid => $asset) {
            if (($asset['id'] ?? null) === $id) {
                return $uid;
            }
        }

        return null;
    }

    // Pre:  $name is a JSON file under tests/Brand/fixtures
    // Post: returns it decoded (floats kept as floats)
    private static function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/' . $name), true, 512, JSON_THROW_ON_ERROR);
    }

    // Pre:  none
    // Post: the CSS file is deleted
    public function cleanup(): void
    {
        foreach ([$this->cssPath, $this->exportPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}
