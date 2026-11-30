<?php

use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\ManifestException;
use celo4ever\fieldslibrary\manifest\ManifestLoader;

require_once __DIR__ . '/support.php';

// ComponentLibrary: the pure discovery and per-object cache behind services\Components
// (docs/specs/P2-CONTRACTS.md §1.4).

// Pre:  $root exists
// Post: writes $root/$handle/component.php returning fl_mf_manifest() with that handle and $name;
//       returns the component directory
function fl_clt_write(string $root, string $handle, string $name = 'Demo', array $overrides = []): string
{
    $dir = "{$root}/{$handle}";
    @mkdir($dir, 0777, true);
    file_put_contents("{$dir}/component.php", '<?php return ' . var_export(fl_mf_manifest(['handle' => $handle, 'name' => $name] + $overrides), true) . ';');

    return $dir;
}

describe('discover()', function () {
    it('lists the directories holding a component.php, sorted by name', function () {
        $root = dirname(fl_mf_tmp_dir('no-manifest'));
        fl_clt_write($root, 'zeta');
        fl_clt_write($root, 'alpha');

        expect(ComponentLibrary::discover($root))->toBe(["{$root}/alpha", "{$root}/zeta"])
            ->and(ComponentLibrary::discover("{$root}/"))->toBe(["{$root}/alpha", "{$root}/zeta"]);
    });

    it('returns [] for a missing root', function () {
        expect(ComponentLibrary::discover('/nonexistent/fields-library/components'))->toBe([]);
    });

    it('finds the shipped Hero', function () {
        expect(fl_mf_library()->handles())->toContain('hero')
            ->and(fl_mf_library()->dirs()['hero'])->toBe(fl_mf_root() . '/src/components/hero');
    });
});

describe('library', function () {
    it('loads each component once and caches the definition', function () {
        $root = dirname(fl_mf_tmp_dir('x'));
        $library = new ComponentLibrary(fl_mf_mini_registry(), [fl_clt_write($root, 'demo')]);

        expect($library->has('demo'))->toBeTrue()
            ->and($library->get('demo'))->toBe($library->get('demo'))
            ->and($library->get('missing'))->toBeNull()
            ->and($library->has('missing'))->toBeFalse()
            ->and(array_keys($library->all()))->toBe(['demo'])
            ->and($library->registry())->toBe(fl_mf_mini_registry());
    });

    it('lets a later directory override an earlier one of the same name, keeping its position', function () {
        $plugin = dirname(fl_mf_tmp_dir('p'));
        $site = dirname(fl_mf_tmp_dir('s'));
        $library = new ComponentLibrary(fl_mf_mini_registry(), [
            fl_clt_write($plugin, 'hero', 'Shipped hero'),
            fl_clt_write($plugin, 'cta'),
            fl_clt_write($site, 'hero', 'Site hero'),
        ]);

        expect($library->handles())->toBe(['hero', 'cta'])
            ->and($library->get('hero')->name())->toBe('Site hero')
            ->and($library->dirs()['hero'])->toBe("{$site}/hero");
    });

    it('throws the ManifestException of an invalid manifest on access', function () {
        $root = dirname(fl_mf_tmp_dir('x'));
        $library = new ComponentLibrary(fl_mf_mini_registry(), [fl_clt_write($root, 'broken', 'Broken', ['category' => 'pages'])]);

        expect($library->handles())->toBe(['broken'])
            ->and(fn () => $library->get('broken'))->toThrow(ManifestException::class)
            ->and(fn () => $library->all())->toThrow(ManifestException::class);
    });

    it('leaves an invalid manifest out of loadable() and names it in failures(), loading the others', function () {
        $root = dirname(fl_mf_tmp_dir('x'));
        $library = new ComponentLibrary(fl_mf_mini_registry(), [
            fl_clt_write($root, 'demo'),
            fl_clt_write($root, 'broken', 'Broken', ['category' => 'pages']),
            fl_clt_write($root, 'other'),
        ]);

        expect(array_keys($library->loadable()))->toBe(['demo', 'other'])
            ->and(array_keys($library->failures()))->toBe(['broken'])
            ->and($library->failures()['broken'])->toBeString()->not->toBe('')
            ->and(fn () => $library->all())->toThrow(ManifestException::class);
    });

    it('tells its failure callback of each invalid manifest once', function () {
        $root = dirname(fl_mf_tmp_dir('x'));
        $told = [];
        $library = new ComponentLibrary(fl_mf_mini_registry(), [fl_clt_write($root, 'broken', 'Broken', ['category' => 'pages'])], null, static function (string $handle) use (&$told): void {
            $told[] = $handle;
        });
        $library->loadable();
        $library->loadable();

        expect($told)->toBe(['broken']);
    });

    it('keeps every directory it is given as its sources, those another replaces included', function () {
        $plugin = dirname(fl_mf_tmp_dir('p'));
        $site = dirname(fl_mf_tmp_dir('s'));
        $dirs = [fl_clt_write($plugin, 'hero'), fl_clt_write($plugin, 'cta'), fl_clt_write($site, 'hero')];

        expect((new ComponentLibrary(fl_mf_mini_registry(), $dirs))->sources())->toBe($dirs);
    });

    it('validates settings by handle and reports an unknown component', function () {
        $root = dirname(fl_mf_tmp_dir('x'));
        $library = new ComponentLibrary(fl_mf_mini_registry(), [fl_clt_write($root, 'demo')]);

        expect($library->validate('demo', 'default', ['nodes' => ['text' => ['style' => ['textSize' => 'lg']]]])->normalized()['nodes'])
            ->toBe(['text' => ['style' => ['textSize' => 'lg']]])
            ->and($library->validate('ghost', 'default', [])->errors())
            ->toBe([['path' => 'component', 'code' => 'unknown_component', 'message' => "No component 'ghost'."]]);
    });

    it('uses the loader it is given', function () {
        $loader = new ManifestLoader();

        expect((new ComponentLibrary(fl_mf_mini_registry(), [], $loader))->loader())->toBe($loader);
    });
});
