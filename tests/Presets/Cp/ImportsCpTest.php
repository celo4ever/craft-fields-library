<?php

use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\controllers\EditorController;
use celo4ever\fieldslibrary\controllers\PresetsCpController;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\figma\build\Detach;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\ManifestCatalog;
use celo4ever\fieldslibrary\presets\Preset;
use yii\web\NotFoundHttpException;

require_once dirname(__DIR__, 2) . '/Figma/support.php';
require_once dirname(__DIR__, 2) . '/Line/support.php';

// The CP's two sections (P4-CONTRACTS §7.1): the library's presets and the components imported from Figma.
// Over the plugin's components and the installed Home imports (their golden packages, the site's byte for
// byte), as the CP discovers them: the subnav, the boot payload of each listing page, the canonical URLs of
// an imported component's grid, editor and create form, their crumbs, the editor page's section context,
// the picker's edit link and the 404s; and the import line's pages: the review routes, and the boot of the Imports
// section's pages with the line's files and of a review page.

const FL_IP_KEY = '8VW2gunA28l3ZGMtMl1Y9X';

// Pre:  none
// Post: returns [the component views of the plugin's library and the six Home packages, in discovery
//       order; their import catalogue; the library directory; the packages it was built from], built once
function fl_ip_stack(): array
{
    static $stack = null;
    if ($stack === null) {
        $root = dirname(__DIR__, 3);
        $dirs = [...ComponentLibrary::discover("{$root}/src/components"), ...glob(fl_fg_fixture('home-*/expected/package/*'), GLOB_ONLYDIR) ?: []];
        $library = new ComponentLibrary(fl_fg_system('editor-style-guide')['registry'], $dirs);
        $catalog = new ManifestCatalog(static fn () => $library);
        $views = array_map(static fn (string $handle) => $catalog->component($handle), $catalog->handles());
        $packages = ImportCatalog::sitePackages($library->dirs(), "{$root}/src/components", static fn (string $handle): ?string => $catalog->component($handle)?->category);
        $stack = [$views, ImportCatalog::build($packages), "{$root}/src/components", $packages];
    }

    return $stack;
}

// Pre:  $page and $component or $fileKey name a listing page; $reviews are review payloads; $line the import line's
//       stations, handle => {station, openProblems}
// Post: returns that page's boot payload over fl_ip_stack(), with no stored preset
function fl_ip_boot(string $page, ?string $component = null, ?string $fileKey = null, array $reviews = [], array $line = [], array $presets = []): array
{
    [$views, $imports] = fl_ip_stack();
    $urls = ['api' => '/admin/fields-library/api', 'preview' => '/admin/fields-library/preview', 'cp' => '/admin/fields-library', 'presets' => '/admin/fields-library/presets', 'imports' => '/admin/fields-library/imports'];

    return PresetsCpController::boot($page, $component, $views, $presets, $reviews, true, PresetsCpController::CATEGORIES, $urls, [], $imports, $fileKey, $line);
}

describe('the subnav', function () {
    it('has Presets, Templates, Imports and Brand, each on a URL the plugin routes, and Settings, Craft\'s page of the plugin', function () {
        expect(BaseFields::subnav())->toBe([
            'presets' => ['label' => 'Presets', 'url' => 'fields-library/presets'],
            'templates' => ['label' => 'Templates', 'url' => 'fields-library/templates'],
            'imports' => ['label' => 'Imports', 'url' => 'fields-library/imports'],
            'brand' => ['label' => 'Brand', 'url' => 'fields-library/brand'],
            'settings' => ['label' => 'Settings', 'url' => 'settings/plugins/fields-library'],
        ])
            ->and(array_keys(PresetsCpController::cpUrlRules()))->toContain('GET fields-library/presets', 'GET fields-library/imports')
            ->and(array_keys(\celo4ever\fieldslibrary\controllers\BrandController::cpUrlRules(true)))->toContain('GET fields-library/brand')
            ->and(array_keys(\celo4ever\fieldslibrary\controllers\TemplatesController::cpUrlRules()))->toContain('GET fields-library/templates');
    });

    it('is selected by each page, the Brand page included', function () {
        $templates = dirname(__DIR__, 3) . '/src/templates';

        expect(file_get_contents("{$templates}/presets/index.twig"))->toContain('{% set selectedSubnavItem = boot.section %}')
            ->and(file_get_contents("{$templates}/brand/index.twig"))->toContain("{% set selectedSubnavItem = 'brand' %}")
            ->and(file_get_contents("{$templates}/templates/index.twig"))->toContain("{% set selectedSubnavItem = 'templates' %}")
            ->and(file_get_contents("{$templates}/editor/editor.twig"))->toContain("{% set selectedSubnavItem = 'presets' %}")
            ->and(file_get_contents("{$templates}/presets/new.twig"))->toContain("{% set selectedSubnavItem = 'presets' %}");
    });
});

describe('the sidebar', function () {
    $template = (string) file_get_contents(dirname(__DIR__, 3) . '/src/templates/presets/index.twig') . (string) file_get_contents(dirname(__DIR__, 3) . '/src/templates/presets/_sidebar.twig');

    it('lists the library by category in Presets, then Custom, then Imported (a detached import noted), and no Brand heading', function () use ($template) {
        expect($template)->toContain('<nav aria-label="{{ \'Presets\'|t(\'fields-library\') }}">')
            ->and($template)->toContain("c.group == 'library' and c.category == category.key")
            ->and($template)->toContain("{key: 'custom', label: 'Custom'|t('fields-library'), members: boot.components|filter(c => c.group == 'custom')")
            ->and($template)->toContain("{key: 'imported', label: 'Imported'|t('fields-library'), members: boot.components|filter(c => c.group == 'imported')")
            ->and($template)->toContain("{%- if component.origin and component.origin.detached %}")
            ->and($template)->toContain("{{ 'Detached'|t('fields-library') }}")
            ->and($template)->toContain("component.import ? boot.urls.imports ~ '/' ~ component.import ~ '/' ~ component.handle : boot.urls.presets ~ '/' ~ component.handle")
            ->and($template)->toContain("sort((a, b) => ((a.origin.fileName ?? '')|lower <=> (b.origin.fileName ?? '')|lower) ?: (a.name|lower <=> b.name|lower))")
            ->and($template)->not->toContain('Brand');
    });

    it('renders the Presets blocks in order, each component linking to its grid with its icon, a detached import noted, each block collapsible with Craft\'s toggle', function () {
        $twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(dirname(__DIR__, 3) . '/src/templates'), ['strict_variables' => true, 'autoescape' => 'html']);
        $twig->addFilter(new \Twig\TwigFilter('t', static fn (string $message): string => $message));
        $component = static fn (string $handle, string $name, string $category, string $group, ?string $import = null, ?array $origin = null): array => ['handle' => $handle, 'name' => $name, 'category' => $category, 'group' => $group, 'import' => $import, 'origin' => $origin, 'openReviews' => 0];
        $guide = ['fileKey' => '8VW2gunA28l3ZGMtMl1Y9X', 'fileName' => 'Editor style guide', 'detached' => false];
        $boot = [
            'urls' => ['presets' => '/admin/fields-library/presets', 'imports' => '/admin/fields-library/imports'],
            'categories' => [['key' => 'modules', 'label' => 'Modules'], ['key' => 'styles', 'label' => 'Styles']],
            'variant' => null,
            'components' => [
                $component('hero', 'Hero', 'modules', 'library'),
                $component('button-style', 'Button style', 'styles', 'library'),
                $component('key-figures', 'Key figures', 'modules', 'custom'),
                $component('home-hero', 'Hero', 'modules', 'imported', FL_IP_KEY, ['fileKey' => FL_IP_KEY, 'fileName' => 'Ilumnia', 'detached' => false]),
                $component('home-teaser', 'Home · Teaser', 'modules', 'imported', '8VW2gunA28l3ZGMtMl1Y9X', $guide),
                $component('home-pricing', 'Home · Pricing', 'modules', 'imported', null, ['detached' => true] + $guide),
            ],
        ];
        $html = $twig->render('presets/_sidebar.twig', ['boot' => $boot, 'selected' => 'home-pricing', 'icons' => ['hero' => '<svg data-icon="image"></svg>', 'toggle' => '<svg data-icon="angle-down"></svg>']]);
        preg_match_all('/<span class="type-heading-small">([^<]+)<\/span>/', $html, $headings);
        preg_match_all('/<craft-disclosure persist storage-key="([^"]+)"/', $html, $toggles);
        preg_match_all('/<a href="([^"]+)"[^>]*data-fl-component="([^"]+)"/', $html, $links, PREG_SET_ORDER);

        expect($headings[1])->toBe(['Modules', 'Styles', 'Custom', 'Imported'])
            ->and(array_column($links, 2))->toBe(['hero', 'button-style', 'key-figures', 'home-pricing', 'home-teaser', 'home-hero'])
            ->and(array_column($links, 1, 2))->toBe([
                'hero' => '/admin/fields-library/presets/hero',
                'button-style' => '/admin/fields-library/presets/button-style',
                'key-figures' => '/admin/fields-library/presets/key-figures',
                'home-pricing' => '/admin/fields-library/presets/home-pricing',
                'home-teaser' => '/admin/fields-library/imports/8VW2gunA28l3ZGMtMl1Y9X/home-teaser',
                'home-hero' => '/admin/fields-library/imports/' . FL_IP_KEY . '/home-hero',
            ])
            ->and(substr_count($html, '<span class="fl-nav-note">Detached</span>'))->toBe(1)
            ->and($html)->toMatch('/class="sel" aria-current="page" data-source-item data-fl-component="home-pricing"/')
            // Craft writes its selected look for a source item («[data-source-item].sel»), so every link carries it.
            ->and(preg_match_all('/<a href="[^"]+"[^>]*>/', $html, $all) === preg_match_all('/<a href="[^"]+"[^>]*data-source-item[^>]*>/', $html))->toBeTrue()
            ->and($toggles[1])->toBe(['fl-presets:modules', 'fl-presets:styles', 'fl-presets:custom', 'fl-presets:imported'])
            ->and($html)->toContain('aria-controls="fl-presets-sources-modules"')
            ->and($html)->toContain('<ul id="fl-presets-sources-modules" class="sources-list">')
            ->and($html)->toMatch('/data-fl-component="hero">\s*<span class="icon icon-mask" aria-hidden="true"><svg data-icon="image"><\/svg><\/span>/')
            ->and($html)->toContain('<span class="visually-hidden">Toggle {heading}</span>');
    });

    it('lists a layer variant after its component, opening its own grid, selected on that grid only (popups)', function () {
        $twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(dirname(__DIR__, 3) . '/src/templates'), ['strict_variables' => true, 'autoescape' => 'html']);
        $twig->addFilter(new \Twig\TwigFilter('t', static fn (string $message): string => $message));
        $section = ['handle' => 'section', 'name' => 'Section', 'category' => 'sections', 'group' => 'library', 'import' => null, 'origin' => null, 'openReviews' => 0,
            'layers' => [['name' => 'popup', 'label' => 'Popup', 'url' => '/admin/fields-library/presets/section?variant=popup']]];
        $boot = static fn (?string $variant): array => ['urls' => ['presets' => '/admin/fields-library/presets', 'imports' => '/admin/fields-library/imports'], 'categories' => [['key' => 'sections', 'label' => 'Sections']], 'variant' => $variant, 'components' => [$section]];
        $render = static fn (?string $variant): string => $twig->render('presets/_sidebar.twig', ['boot' => $boot($variant), 'selected' => 'section', 'icons' => ['section/popup' => '<svg data-icon="window-maximize"></svg>']]);

        expect($render(null))->toMatch('/class="sel" aria-current="page" data-source-item data-fl-component="section">/')
            ->and($render(null))->toMatch('/<a href="\/admin\/fields-library\/presets\/section\?variant=popup" data-source-item data-fl-component="section" data-fl-variant="popup">\s*<span class="icon icon-mask" aria-hidden="true"><svg data-icon="window-maximize"><\/svg><\/span>\s*<span class="label">Popup<\/span>/')
            ->and($render('popup'))->toMatch('/class="sel" aria-current="page" data-source-item data-fl-component="section" data-fl-variant="popup"/')
            ->and($render('popup'))->not->toMatch('/class="sel" aria-current="page" data-source-item data-fl-component="section">/');
    });

    it('lists All imports and the Figma files in Imports, with counts, badges and the current item', function () use ($template) {
        expect($template)->toContain('<nav aria-label="{{ \'Imports\'|t(\'fields-library\') }}">')
            ->and($template)->toContain('{{ \'All imports\'|t(\'fields-library\') }}')
            ->and($template)->toContain('{{ \'Figma files\'|t(\'fields-library\') }}')
            ->and($template)->toContain('{%- for file in boot.imports %}')
            ->and($template)->toContain('<span class="fl-nav-count" aria-hidden="true">{{ count }}</span>')
            ->and($template)->toContain('{num, plural, =1{# component} other{# components}}')
            ->and($template)->toContain('aria-current="{{ boot.page == \'import\' ? \'page\' : \'true\' }}"')
            ->and($template)->toContain('<span class="badge" aria-hidden="true">{{ file.openReviews }}</span>');
    });

    it('takes the Imports section\'s crumbs from the controller, PresetsCpController::importCrumbs()', function () use ($template) {
        expect($template)->toContain("{% if importCrumbs %}\n\t{% set crumbs = importCrumbs %}");
    });
});

describe('the boot payload of the two sections', function () {
    it('marks every imported component with its Figma file and lists the imports with their open reviews', function () {
        $boot = fl_ip_boot('index', reviews: [
            ['presetUid' => 'a', 'status' => 'open', 'component' => 'home-hero'],
            ['presetUid' => 'b', 'status' => 'open', 'component' => 'home-nav'],
            ['presetUid' => 'c', 'status' => 'resolved', 'component' => 'home-nav'],
            ['presetUid' => 'd', 'status' => 'open', 'component' => 'hero'],
        ]);
        $imported = array_values(array_filter($boot['components'], static fn (array $c): bool => $c['import'] !== null));
        $library = array_values(array_filter($boot['components'], static fn (array $c): bool => $c['import'] === null));

        expect($boot['page'])->toBe('index')
            ->and($boot['section'])->toBe('presets')
            ->and($boot['import'])->toBeNull()
            ->and($boot['urls']['imports'])->toBe('/admin/fields-library/imports')
            ->and(count($boot['components']))->toBe(32)
            ->and(array_column($imported, 'handle'))->toBe(['home-closing-cta', 'home-code', 'home-entries', 'home-footer', 'home-header', 'home-hero', 'home-nav', 'home-teaser'])
            ->and(array_unique(array_column($imported, 'import')))->toBe([FL_IP_KEY])
            ->and(count($library))->toBe(24)
            ->and(array_filter(array_column($library, 'handle'), static fn (string $h): bool => str_starts_with($h, 'home-')))->toBe([])
            ->and(array_column($boot['categories'], 'key'))->toBe(['modules', 'sections', 'globals', 'styles'])
            ->and($boot['imports'])->toHaveCount(1)
            ->and($boot['imports'][0]['fileKey'])->toBe(FL_IP_KEY)
            ->and($boot['imports'][0]['name'])->toBe('Fields Library — Editor style guide')
            ->and($boot['imports'][0]['lastModified'])->toBe('2026-12-05T13:05:31Z')
            ->and($boot['imports'][0]['openReviews'])->toBe(2)
            ->and(array_count_values(array_column($boot['imports'][0]['components'], 'category')))->toBe(['modules' => 5, 'globals' => 3])
            ->and(array_column($boot['reviews'], 'presetUid'))->toBe(['a', 'b', 'd']);
    });

    it('groups each component: the library by category, the site\'s own as custom, what came from Figma as imported', function () {
        [$views, , , $packages] = fl_ip_stack();
        $root = fl_fg_temp();
        Artifact::write("{$root}/content/" . ImportCatalog::ORIGIN, Detach::origin('content', ['fileKey' => '8VW2gunA28l3ZGMtMl1Y9X', 'fileName' => 'Editor style guide', 'nodeId' => '98:113'], '2026-11-09'));
        $catalog = ImportCatalog::build([...$packages, ['handle' => 'content', 'category' => 'modules', 'dir' => "{$root}/content"]]);
        $own = ['marks' => ['own'], 'variants' => [], 'originalChanged' => false, 'findings' => []];
        $fork = ['marks' => ['fork'], 'variants' => [], 'originalChanged' => false, 'findings' => []];
        $boot = PresetsCpController::boot('index', null, $views, [], [], true, PresetsCpController::CATEGORIES, [], [], $catalog, customisations: ['cta' => $own, 'hero' => $fork]);
        $by = array_column($boot['components'], null, 'handle');

        expect($by['home-hero']['group'])->toBe('imported')
            ->and($by['home-hero']['origin'])->toBe(['fileKey' => FL_IP_KEY, 'fileName' => 'Fields Library — Editor style guide', 'detached' => false])
            ->and($by['content']['group'])->toBe('imported')
            ->and($by['content']['import'])->toBeNull()
            ->and($by['content']['origin'])->toBe(['fileKey' => '8VW2gunA28l3ZGMtMl1Y9X', 'fileName' => 'Editor style guide', 'detached' => true])
            ->and($by['cta']['group'])->toBe('custom')
            ->and($by['cta']['origin'])->toBeNull()
            ->and($by['hero']['group'])->toBe('library')
            ->and($by['nav']['group'])->toBe('library');
    });

    it('names the Figma file of each style preset on a component\'s grid, and lists a file\'s style presets on its page', function () {
        [$views, $imports] = fl_ip_stack();
        $preset = static fn (string $uid, string $component, string $handle, int $order, string $source = Preset::SOURCE_IMPORT): Preset => new Preset($uid, $component, 'default', $handle, $handle, 1, [], $order, $source);
        $presets = [
            $preset('11111111-1111-4111-8111-111111111111', 'button-style', 'primary', 0, Preset::SOURCE_DEFAULT),
            $preset('22222222-2222-4222-8222-222222222222', 'button-style', 'ilumnia-solid', 101),
            $preset('33333333-3333-4333-8333-333333333333', 'link-style', 'ilumnia-arrow', 100),
            $preset('44444444-4444-4444-8444-444444444444', 'button-style', 'other-file', 100),
        ];
        // map.json may also point a Figma variant at a preset the site already had (the library's primary here): that
        // one came from no Figma file, so only the presets an import made count.
        $ilumnia = ['fileKey' => FL_IP_KEY, 'fileName' => 'Fields Library — Editor style guide'];
        $area = ['fileKey' => 'KrkP1G5sLn8BNfmwEgMTyo', 'fileName' => 'KrkP1G5sLn8BNfmwEgMTyo'];
        $files = ['11111111-1111-4111-8111-111111111111' => $ilumnia, '22222222-2222-4222-8222-222222222222' => $ilumnia, '33333333-3333-4333-8333-333333333333' => $ilumnia, '44444444-4444-4444-8444-444444444444' => $area];
        $boot = static fn (string $page, ?string $component, ?string $fileKey): array => PresetsCpController::boot($page, $component, $views, $presets, [], true, PresetsCpController::CATEGORIES, [], [], $imports, $fileKey, styleFiles: $files);
        $grid = $boot('component', 'button-style', null);
        $file = $boot('import', null, FL_IP_KEY);
        $index = $boot('index', null, null);

        expect($grid['styleOrigins'])->toBe([
            '22222222-2222-4222-8222-222222222222' => ['fileKey' => FL_IP_KEY, 'fileName' => 'Fields Library — Editor style guide'],
            '44444444-4444-4444-8444-444444444444' => ['fileKey' => 'KrkP1G5sLn8BNfmwEgMTyo', 'fileName' => 'KrkP1G5sLn8BNfmwEgMTyo'],
        ])
            ->and(array_column($file['styles'], 'handle'))->toBe(['ilumnia-solid', 'ilumnia-arrow'])
            ->and($file['styles'][0]['version'])->toBeString()
            ->and($grid['styles'])->toBe([])
            ->and($index['styleOrigins'])->toBe([])
            ->and($index['styles'])->toBe([])
            // The editor's style picker reads every style component's (2026-11-28).
            ->and(array_keys(PresetsCpController::styleOrigins($presets, $files)))->toBe(['22222222-2222-4222-8222-222222222222', '33333333-3333-4333-8333-333333333333', '44444444-4444-4444-8444-444444444444']);
    });

    it('boots the imports index, a file\'s page and, for an unknown file, the imports index', function () {
        $imports = fl_ip_boot('imports');
        $file = fl_ip_boot('import', fileKey: FL_IP_KEY);
        $unknown = fl_ip_boot('import', fileKey: 'nope');

        expect([$imports['page'], $imports['section'], $imports['import'], $imports['component']])->toBe(['imports', 'imports', null, null])
            ->and([$file['page'], $file['section'], $file['import'], $file['manifest']])->toBe(['import', 'imports', FL_IP_KEY, null])
            ->and($file['presets'])->toBe([])
            ->and($file['admin'])->toBeFalse()
            ->and([$unknown['page'], $unknown['section'], $unknown['import']])->toBe(['imports', 'imports', null]);
    });

    it('gives a file\'s page the presets of the components imported from it, and only those', function () {
        $presets = [
            new \celo4ever\fieldslibrary\presets\Preset('11111111-1111-4111-8111-111111111111', 'home-hero', 'default', 'default', 'Default', 1, []),
            new \celo4ever\fieldslibrary\presets\Preset('22222222-2222-4222-8222-222222222222', 'hero', 'default', 'split', 'Split', 1, []),
            new \celo4ever\fieldslibrary\presets\Preset('33333333-3333-4333-8333-333333333333', 'home-nav', 'default', 'default', 'Default', 1, []),
        ];
        $file = fl_ip_boot('import', fileKey: FL_IP_KEY, presets: $presets);
        $index = fl_ip_boot('imports', presets: $presets);

        expect(array_column($file['presets'], 'component'))->toBe(['home-hero', 'home-nav'])
            ->and($file['presets'][0])->toHaveKeys(['uid', 'handle', 'name', 'variant', 'isDefault', 'version'])
            ->and($index['presets'])->toBe([]);
    });

    it('keeps an imported component\'s grid in the Imports section, and a library component\'s in Presets', function () {
        $imported = fl_ip_boot('component', 'home-hero');
        $library = fl_ip_boot('component', 'hero');

        expect([$imported['page'], $imported['component'], $imported['section'], $imported['import']])->toBe(['component', 'home-hero', 'imports', FL_IP_KEY])
            ->and($imported['manifest']['category'])->toBe('modules')
            ->and([$library['page'], $library['section'], $library['import']])->toBe(['component', 'presets', null]);
    });

    it('gives each imported component its station on the import line and its open problems, as new fields only', function () {
        [, $imports] = fl_ip_stack();
        $tables = new \celo4ever\fieldslibrary\tests\Line\Support\MemoryTables();
        $line = new \celo4ever\fieldslibrary\line\Line($tables->store());
        $refs = \celo4ever\fieldslibrary\line\ItemRef::allOf($imports);
        $hero = array_values(array_filter($refs, static fn ($r): bool => $r->handle === 'home-hero'))[0];
        $nav = array_values(array_filter($refs, static fn ($r): bool => $r->handle === 'home-nav'))[0];
        $line->verdict($hero, 'ok', null, null);
        $line->addProblem($nav, 'The burger is too small.', 'preset', null, null, null, null, null);
        $line->verdict($nav, 'review', null, null);
        $boot = fl_ip_boot('imports', line: $line->stations($refs));
        $components = array_column($boot['imports'][0]['components'], null, 'handle');
        $bare = fl_ip_boot('imports');

        expect(array_keys($components['home-hero']))->toBe(['handle', 'nodeId', 'category', 'station', 'openProblems'])
            ->and(array_map(static fn (array $c): string => "{$c['station']} {$c['openProblems']}", $components))->toBe([
                'home-closing-cta' => 'check 0', 'home-code' => 'check 0', 'home-entries' => 'check 0', 'home-footer' => 'check 0', 'home-header' => 'check 0', 'home-hero' => 'ok 0',
                'home-nav' => 'review 1', 'home-teaser' => 'check 0',
            ])
            ->and(array_diff_key($components['home-hero'], ['station' => 1, 'openProblems' => 1]))->toBe(['handle' => 'home-hero', 'nodeId' => '92:30', 'category' => 'modules'])
            ->and(array_unique(array_column($bare['imports'][0]['components'], 'station')))->toBe([null])
            ->and(array_unique(array_column($bare['imports'][0]['components'], 'openProblems')))->toBe([0])
            ->and(array_keys($bare['imports'][0]))->toBe(['fileKey', 'name', 'lastModified', 'components', 'openReviews']);
    });

    it('takes the line\'s stations in the listing page from the line over the request\'s import catalogue', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/src/controllers/PresetsCpController.php');

        expect($source)->toContain('Line::craft()->stations(ItemRef::allOf($imports)),');
    });

    it('marks no component without a catalogue, and lists no import', function () {
        [$views] = fl_ip_stack();
        $boot = PresetsCpController::boot('index', null, $views, [], [], true, PresetsCpController::CATEGORIES, [], []);

        expect(array_unique(array_column($boot['components'], 'import')))->toBe([null])
            ->and($boot['imports'])->toBe([])
            ->and($boot['section'])->toBe('presets');
    });
});

describe('the imports pages\' URLs', function () {
    it('looks only at the site\'s packages, a library component never being an import', function () {
        $packages = fl_ip_stack()[3];

        expect(array_column($packages, 'handle'))->toBe(['home-closing-cta', 'home-code', 'home-entries', 'home-footer', 'home-header', 'home-hero', 'home-nav', 'home-teaser'])
            ->and($packages[0]['category'])->toBe('modules')
            ->and($packages[0]['dir'])->toEndWith('/expected/package/home-closing-cta');
    });

    it('serves an imported component\'s pages under its file, where Craft selects the Imports subnav item', function () {
        $subnav = BaseFields::subnav();
        $uid = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
        $grid = 'fields-library/imports/' . FL_IP_KEY . '/home-hero';

        expect(PresetsCpController::componentPath('home-hero', FL_IP_KEY))->toBe($grid)
            ->and(PresetsCpController::componentPath('hero', null))->toBe('fields-library/presets/hero')
            ->and(PresetsCpController::sectionRedirect('home-hero', FL_IP_KEY, null))->toBe($grid)
            ->and(PresetsCpController::sectionRedirect('home-hero', FL_IP_KEY, null, '/new'))->toBe("{$grid}/new")
            ->and(PresetsCpController::sectionRedirect('home-hero', FL_IP_KEY, null, "/{$uid}"))->toBe("{$grid}/{$uid}")
            ->and(str_starts_with($grid, $subnav['imports']['url'] . '/'))->toBeTrue()
            ->and(PresetsCpController::sectionRedirect('home-hero', FL_IP_KEY, FL_IP_KEY))->toBeNull()
            ->and(PresetsCpController::sectionRedirect('home-hero', FL_IP_KEY, FL_IP_KEY, "/{$uid}"))->toBeNull()
            ->and(PresetsCpController::sectionRedirect('hero', null, null))->toBeNull()
            ->and(PresetsCpController::sectionRedirect('hero', null, null, '/new'))->toBeNull()
            ->and(PresetsCpController::sectionRedirect('hero', null, null, "/{$uid}"))->toBeNull()
            ->and(fn () => PresetsCpController::sectionRedirect('home-hero', FL_IP_KEY, 'Other', "/{$uid}"))->toThrow(NotFoundHttpException::class, "Component 'home-hero' was not imported from Figma file 'Other'.")
            ->and(fn () => PresetsCpController::sectionRedirect('hero', null, FL_IP_KEY, '/new'))->toThrow(NotFoundHttpException::class);
    });

    it('redirects every page of an imported component asked at its presets URL with the query kept, and takes a POST where it lands', function () {
        $root = dirname(__DIR__, 3) . '/src/controllers';
        $cp = (string) file_get_contents("{$root}/PresetsCpController.php");
        $editor = (string) file_get_contents("{$root}/EditorController.php");
        $kept = 'return $this->redirect(UrlHelper::cpUrl($redirect, $this->request->getQueryParamsWithoutPath()));';

        expect(substr_count($cp, $kept))->toBe(2)
            ->and($cp)->toContain("self::sectionRedirect(\$component, \$this->importCatalog()->importOf(\$component), \$fileKey);")
            ->and($cp)->toContain("self::sectionRedirect(\$component, \$this->importCatalog()->importOf(\$component), \$fileKey, '/new');")
            ->and($cp)->toContain("return \$this->redirect(UrlHelper::cpUrl(self::componentPath(\$component, \$import) . '/' . \$result->preset->uid));")
            ->and(substr_count($editor, $kept))->toBe(1)
            ->and($editor)->toContain("PresetsCpController::sectionRedirect(\$component, \$import, \$fileKey, '/' . \$uid);");
    });

    it('404s a Figma file no component comes from', function () {
        [, $imports] = fl_ip_stack();

        expect(PresetsCpController::requireImport($imports, FL_IP_KEY)['name'])->toBe('Fields Library — Editor style guide')
            ->and(fn () => PresetsCpController::requireImport($imports, 'unknownKey'))->toThrow(NotFoundHttpException::class, "No component was imported from Figma file 'unknownKey'.");
    });
});

describe('the Imports section\'s crumbs', function () {
    $labels = ['plugin' => 'Fields Library', 'imports' => 'Imports'];
    $file = ['fileKey' => FL_IP_KEY, 'name' => 'Fields Library — Editor style guide'];
    $hero = ['handle' => 'home-hero', 'name' => 'Home · Hero'];

    it('lists each page\'s ancestors: Fields Library › Imports › <file> › <component>', function () use ($labels, $file, $hero) {
        $paths = static fn (array $crumbs): array => array_map(static fn (array $c): string => "{$c['label']} <{$c['path']}>", $crumbs);

        expect($paths(PresetsCpController::importCrumbs('imports', $labels)))->toBe(['Fields Library <fields-library>'])
            ->and($paths(PresetsCpController::importCrumbs('import', $labels, $file)))->toBe(['Fields Library <fields-library>', 'Imports <fields-library/imports>'])
            ->and($paths(PresetsCpController::importCrumbs('component', $labels, $file)))->toBe([
                'Fields Library <fields-library>',
                'Imports <fields-library/imports>',
                'Fields Library — Editor style guide <fields-library/imports/' . FL_IP_KEY . '>',
            ])
            ->and($paths(PresetsCpController::importCrumbs('preset', $labels, $file, $hero)))->toBe([
                'Fields Library <fields-library>',
                'Imports <fields-library/imports>',
                'Fields Library — Editor style guide <fields-library/imports/' . FL_IP_KEY . '>',
                'Home · Hero <fields-library/imports/' . FL_IP_KEY . '/home-hero>',
            ]);
    });

    it('gives the editor and the create form the Imports crumbs and subnav item, a library component\'s unchanged', function () {
        $templates = dirname(__DIR__, 3) . '/src/templates';
        $branch = "{% if importCrumbs %}\n\t{% set selectedSubnavItem = 'imports' %}\n\t{% set crumbs = importCrumbs %}\n{% else %}";

        expect(file_get_contents("{$templates}/editor/editor.twig"))->toContain($branch)
            ->and(file_get_contents("{$templates}/editor/editor.twig"))->toContain("{label: componentName|t('fields-library'), url: componentUrl},")
            ->and(file_get_contents("{$templates}/presets/new.twig"))->toContain($branch)
            ->and(file_get_contents("{$templates}/presets/new.twig"))->toContain('<a class="btn" href="{{ component.url }}">');
    });
});

describe('an import\'s Brand', function () {
    it('is not active when the Brand was loaded from another Figma file, or from none; a library component is never inactive', function () {
        [, $imports] = fl_ip_stack();

        expect($imports->brandInactive('home-hero', FL_IP_KEY))->toBeNull()
            ->and($imports->brandInactive('home-hero', 'AREA0000'))->toBe('home-hero is imported from “' . $imports->import(FL_IP_KEY)['name'] . '” (' . FL_IP_KEY . '), not from the file the Brand was loaded from (AREA0000).')
            ->and($imports->brandInactive('home-hero', null))->toBe('home-hero is imported from “' . $imports->import(FL_IP_KEY)['name'] . '” (' . FL_IP_KEY . '), and the Brand was loaded from no Figma file.')
            ->and($imports->brandInactive('hero', 'AREA0000'))->toBeNull();
    });
});

describe('the editor page of an imported preset', function () {
    it('carries the imports URL and every imported component\'s file, which the API bootstrap does not', function () {
        [, $imports] = fl_ip_stack();
        $boot = ['manifest' => (object) ['name' => 'Hero'], 'urls' => ['api' => '/a', 'preview' => '/p', 'cp' => '/admin/fields-library', 'assetsModal' => '/m'], 'version' => 1];
        $page = EditorController::pageBoot($boot, '/admin/fields-library/imports', $imports->fileKeys());
        $json = json_decode(json_encode($page), true);

        expect($page['urls'])->toBe(['api' => '/a', 'preview' => '/p', 'cp' => '/admin/fields-library', 'assetsModal' => '/m', 'imports' => '/admin/fields-library/imports'])
            ->and(array_keys($json['importedFrom']))->toBe(['home-closing-cta', 'home-code', 'home-entries', 'home-footer', 'home-header', 'home-hero', 'home-nav', 'home-teaser'])
            ->and(array_unique(array_values($json['importedFrom'])))->toBe([FL_IP_KEY])
            ->and(json_encode(EditorController::pageBoot($boot, '/i', [])['importedFrom']))->toBe('{}')
            ->and(array_diff_key($page, $boot))->toBe(['importedFrom' => $page['importedFrom'], 'line' => null, 'brandNotice' => null, 'formPlacement' => null, 'customNotice' => null, 'structure' => null, 'styleOrigins' => $page['styleOrigins'], 'context' => null, 'contextNotice' => null])
            // The style picker groups the styles an import made by their Figma file (2026-11-28); a map even when empty.
            ->and(json_encode($page['styleOrigins']))->toBe('{}')
            ->and(json_decode(json_encode(EditorController::pageBoot($boot, '/i', [], styleOrigins: ['u1' => ['fileKey' => 'K', 'fileName' => 'Home']])), true)['styleOrigins'])->toBe(['u1' => ['fileKey' => 'K', 'fileName' => 'Home']])
            ->and(EditorController::brandNotice(null))->toBeNull()
            ->and(EditorController::brandNotice('x is imported from “Area” (A), not from the file the Brand was loaded from (I).'))->toBe("This preset's Brand is not active: x is imported from “Area” (A), not from the file the Brand was loaded from (I). It draws with the Brand's tokens of the names it uses, without any the Brand lacks (and a save is refused while it uses one), until its Brand is loaded again (a Brand file of it on the Brand page, or its Figma file through figma/foundations).")
            ->and(EditorController::brandNotice("its values are tokens of the Brand saved in home.json (“Home”, HOME), whose Figma file is not the active Brand's."))->toStartWith("This preset's Brand is not active: its values are tokens of the Brand saved in home.json")
            ->and(EditorController::pageBoot($boot, '/i', [], null, 'n')['brandNotice'])->toBe('n');
    });

    it('carries the edited import\'s item on the line, for the panel\'s Review tab; none for a library component or without the line', function () {
        [, $imports] = fl_ip_stack();
        $cpUrl = static fn (string $path): string => "/admin/{$path}";
        $boot = ['manifest' => (object) ['name' => 'Services'], 'urls' => ['cp' => '/admin/fields-library'], 'version' => 1];
        $line = EditorController::lineOf($imports, 'home-entries', FL_IP_KEY, true, $cpUrl);

        expect($line)->toBe(['fileKey' => FL_IP_KEY, 'nodeId' => '93:38', 'handle' => 'home-entries', 'review' => '/admin/fields-library/imports/' . FL_IP_KEY . '/home-entries/review'])
            ->and(EditorController::pageBoot($boot, '/i', $imports->fileKeys(), $line)['line'])->toBe($line)
            ->and(EditorController::lineOf($imports, 'hero', null, true, $cpUrl))->toBeNull()
            ->and(EditorController::lineOf($imports, 'home-entries', FL_IP_KEY, false, $cpUrl))->toBeNull();
    });

    it('routes the editor under both prefixes, the imported one with its file', function () {
        $rules = array_keys(EditorController::cpUrlRules());

        expect($rules)->toBe([
            'GET fields-library/presets/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>/<uid:{uid}>',
            'GET fields-library/imports/<fileKey:[A-Za-z0-9]+>/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>/<uid:{uid}>',
        ]);
    });
});

describe('the preset picker\'s edit link', function () {
    it('opens a preset in its component\'s section', function () {
        expect(PresetField::editorBase(null))->toBe('fields-library/presets')
            ->and(PresetField::editorBase(FL_IP_KEY))->toBe('fields-library/imports/' . FL_IP_KEY);
    });
});

describe('the import line\'s pages (ASSEMBLY-LINE §7)', function () {
    it('routes an import\'s review under its grid and a set not imported yet under its file and node, beside the grid\'s other pages', function () {
        $rules = PresetsCpController::cpUrlRules();

        expect($rules)->toMatchArray([
            'GET fields-library/imports/<fileKey:[A-Za-z0-9]+>/<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>/review' => 'fields-library/presets-cp/review',
            'GET fields-library/imports/<fileKey:[A-Za-z0-9]+>/<node:\d+-\d+>/review' => 'fields-library/presets-cp/review-node',
        ])
            ->and(fl_rt_match_cp($rules, 'fields-library/imports/' . FL_IP_KEY . '/home-entries/review'))->toBe(['fields-library/presets-cp/review', ['fileKey' => FL_IP_KEY, 'component' => 'home-entries']])
            ->and(fl_rt_match_cp($rules, 'fields-library/imports/' . FL_IP_KEY . '/3000-1/review'))->toBe(['fields-library/presets-cp/review-node', ['fileKey' => FL_IP_KEY, 'node' => '3000-1']])
            ->and(fl_rt_match_cp($rules, 'fields-library/imports/' . FL_IP_KEY . '/3000:1/review'))->toBeNull()
            ->and(fl_rt_match_cp($rules, 'fields-library/imports/' . FL_IP_KEY . '/home-entries/new'))->toBe(['fields-library/presets-cp/new', ['fileKey' => FL_IP_KEY, 'component' => 'home-entries']]);
    });

    it('writes a review page\'s path and a node in Figma\'s URL form, and read it back', function () {
        expect(PresetsCpController::reviewPath(FL_IP_KEY, 'home-entries', '93:38'))->toBe('fields-library/imports/' . FL_IP_KEY . '/home-entries/review')
            ->and(PresetsCpController::reviewPath(FL_IP_KEY, null, '3000:1'))->toBe('fields-library/imports/' . FL_IP_KEY . '/3000-1/review')
            ->and(PresetsCpController::nodeSegment('93:38'))->toBe('93-38')
            ->and(PresetsCpController::nodeOfSegment('93-38'))->toBe('93:38')
            ->and(preg_match('/^' . PresetsCpController::NODE_PATTERN . '$/', PresetsCpController::nodeSegment('93:38')))->toBe(1);
    });

    it('boots the Imports section\'s pages with the line\'s files, and the presets pages without', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        $files = $api->files();
        $boot = static fn (string $page, ?string $component = null, ?string $fileKey = null): array => PresetsCpController::boot($page, $component, fl_ip_stack()[0], [], [], true, PresetsCpController::CATEGORIES, [], [], fl_ip_stack()[1], $fileKey, [], $files);

        expect($boot('imports')['line'])->toBe(['files' => $files])
            ->and($boot('import', null, FL_IP_KEY)['line']['files'][0]['counts']['check'])->toBe(8)
            ->and($boot('component', 'home-entries')['line'])->toBe(['files' => $files])
            ->and($boot('component', 'hero')['line'])->toBeNull()
            ->and($boot('index')['line'])->toBeNull()
            ->and($boot('imports')['review'])->toBeNull();
    });

    it('boots a file only the line holds as its page, and an unknown one as the imports index', function () {
        [$api, $line] = fl_ln_api();
        $line->recordSync('OtherFile9', ['nodeId' => '5:1', 'name' => 'Kit / Feature split', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        $files = $api->files();
        $boot = static fn (string $fileKey): array => PresetsCpController::boot('import', null, fl_ip_stack()[0], [], [], true, PresetsCpController::CATEGORIES, [], [], fl_ip_stack()[1], $fileKey, [], $files);

        expect([$boot('OtherFile9')['page'], $boot('OtherFile9')['import'], $boot('OtherFile9')['section']])->toBe(['import', 'OtherFile9', 'imports'])
            ->and([$boot('NoSuchFile0')['page'], $boot('NoSuchFile0')['import']])->toBe(['imports', null])
            ->and(PresetsCpController::requireFile(fl_ip_stack()[1], $files, FL_IP_KEY))->toBe(['fileKey' => FL_IP_KEY, 'name' => 'Fields Library — Editor style guide'])
            ->and(fn () => PresetsCpController::requireFile(fl_ip_stack()[1], $files, 'NoSuchFile0'))->toThrow(NotFoundHttpException::class);
    });

    it('boots the review page of an import and of a set not imported, in the Imports section of their file', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        $line->recordSync(FL_IP_KEY, ['nodeId' => '3000:1', 'name' => 'Testimonials', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        $files = $api->files();
        $boot = static fn (array $review): array => PresetsCpController::boot('review', $review['ref']['handle'], fl_ip_stack()[0], [], [], true, PresetsCpController::CATEGORIES, [], [], fl_ip_stack()[1], $review['ref']['fileKey'], [], $files, $review);
        $services = $api->item(FL_IP_KEY, '93:38')->data;
        $set = $api->item(FL_IP_KEY, '3000:1')->data;
        $views = array_column(array_map(static fn ($v): array => ['handle' => $v->handle, 'view' => $v], fl_ip_stack()[0]), 'view', 'handle');

        expect(array_intersect_key($boot($services), array_flip(['page', 'component', 'section', 'import', 'manifest'])))->toBe(['page' => 'review', 'component' => 'home-entries', 'manifest' => null, 'section' => 'imports', 'import' => FL_IP_KEY])
            ->and($boot($services)['review'])->toBe($services)
            ->and($boot($services)['line']['files'])->toBe($files)
            ->and(array_intersect_key($boot($set), array_flip(['page', 'component', 'import'])))->toBe(['page' => 'review', 'component' => null, 'import' => FL_IP_KEY])
            ->and(PresetsCpController::boot('review', null, fl_ip_stack()[0], [], [], true, PresetsCpController::CATEGORIES, [], [], fl_ip_stack()[1], FL_IP_KEY)['page'])->toBe('imports')
            ->and(PresetsCpController::reviewedName($services, $views['home-entries']))->toBe($views['home-entries']->name)
            ->and(PresetsCpController::reviewedName($set, null))->toBe('Testimonials');
    });

    it('keeps the reviewed item\'s view on a site whose presets have reviews', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        $services = $api->item(FL_IP_KEY, '93:38')->data;
        $reviews = [['presetUid' => 'a', 'component' => 'home-entries', 'status' => 'open'], ['presetUid' => 'b', 'component' => 'hero', 'status' => 'resolved']];
        $boot = PresetsCpController::boot('review', 'home-entries', fl_ip_stack()[0], [], $reviews, true, PresetsCpController::CATEGORIES, [], [], fl_ip_stack()[1], FL_IP_KEY, [], $api->files(), $services);

        expect($boot['page'])->toBe('review')
            ->and($boot['review'])->toBe($services)
            ->and(array_column($boot['reviews'], 'presetUid'))->toBe(['a']);
    });

    it('lists the files only the line holds in the Imports sidebar, by key, and the review page\'s problems without JavaScript', function () {
        $template = (string) file_get_contents(dirname(__DIR__, 3) . '/src/templates/presets/index.twig');

        expect($template)->toContain("{%- set lineOnly = (boot.line ? boot.line.files : [])|filter(f => not f.imported) %}")
            ->and($template)->toContain("{{ 'Figma file {fileKey}'|t('fields-library', {fileKey: file.fileKey}) }}")
            ->and($template)->toContain("{%- for problem in boot.review.problems|filter(p => p.status == 'open' or p.status == 'sent') %}");
    });
});

// Pre:  $rules are cpUrlRules(); $path a GET request's path
// Post: returns [route, params] of the first GET rule matching it, as Craft's UrlRule matches, or null
function fl_rt_match_cp(array $rules, string $path): ?array
{
    foreach ($rules as $pattern => $route) {
        [$verb, $rulePath] = explode(' ', $pattern, 2);
        $regex = '#^' . preg_replace_callback('/<(\w+):([^>]+)>/', static fn (array $m): string => '(?P<' . $m[1] . '>' . $m[2] . ')', $rulePath) . '$#';
        if ($verb === 'GET' && preg_match($regex, $path, $m) === 1) {
            return [$route, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY)];
        }
    }

    return null;
}
