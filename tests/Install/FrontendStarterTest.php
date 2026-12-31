<?php

use celo4ever\fieldslibrary\install\FrontendStarter;

// A site's front end from the plugin's resources/starter/ (install\FrontendStarter): what a site lacks is created with
// the plugin's path written for each file's folder, what it has is never changed, only checked for what the plugin needs.

// Pre:  $rows are FrontendStarter::plan()'s rows
// Post: returns each row as "<action> <file>", with its detail after a colon when it has one
function fl_fs_lines(array $rows): array
{
    return array_map(static fn (array $row): string => "{$row['action']} {$row['what']}" . ($row['detail'] !== null ? ": {$row['detail']}" : ''), $rows);
}

// Pre:  none
// Post: returns the starter written for a DDEV project whose plugin is in vendor
function fl_fs_complete(): array
{
    $rows = FrontendStarter::plan(FrontendStarter::starter(), [], FrontendStarter::PLUGIN, true);

    return array_combine(array_column($rows, 'what'), array_column($rows, 'content'));
}

it('creates every file a new site lacks, the plugin\'s path relative to each file\'s folder', function () {
    $rows = FrontendStarter::plan(FrontendStarter::starter(), [], FrontendStarter::PLUGIN, true);
    $files = fl_fs_complete();

    expect(array_unique(array_column($rows, 'action')))->toBe([FrontendStarter::CREATE])
        ->and(array_keys($files))->toBe(array_keys(FrontendStarter::REQUIRED))
        ->and($files['src/js/app.js'])->toContain("from '../../vendor/celo4ever/craft-fields-library/resources/runtime/index.js';")
        ->and($files['vite.config.js'])->toContain("from './vendor/celo4ever/craft-fields-library/resources/build/vite-plugin.js';")
        ->and($files['vite.config.js'])->toContain('...fieldsLibrary()')
        ->and($files['vite.config.js'])->toContain('server: fieldsLibraryServer()')
        ->and(implode('', $files))->not->toContain('__FL_PLUGIN__');
});

it('writes the path to a plugin outside vendor too', function () {
    $rows = FrontendStarter::plan(FrontendStarter::starter(), [], 'plugins/fields-library', true);

    expect($rows[array_search('src/js/app.js', array_column($rows, 'what'), true)]['content'])->toContain("from '../../plugins/fields-library/resources/runtime/index.js';");
});

it('leaves a file the site has as it is and lists, with how to add it, each piece it lacks', function () {
    $project = fl_fs_complete();
    $project['src/css/app.css'] = "@import \"tailwindcss\";\n@import \"./_fl-brand.css\";\n";
    $project['src/js/app.js'] = "import '../css/app.css';\n";
    $project['templates/_layout.twig'] = str_replace(['fl.siteGlobals()', '{{ fl.sitePopups() }}'], ["{nav: 'nav', footer: 'footer'}", ''], $project['templates/_layout.twig']);

    expect(fl_fs_lines(FrontendStarter::plan(FrontendStarter::starter(), $project, FrontendStarter::PLUGIN, true)))->toBe([
        'exists package.json',
        'exists vite.config.js',
        'exists config/vite.php',
        'exists .ddev/config.vite.yaml',
        'lacks src/css/app.css: @import "./_fl-layers.css"; before Tailwind',
        'lacks src/css/app.css: @import "./_fl-sources.css";',
        'lacks src/css/app.css: @source "./_fl-safelist.txt";',
        "lacks src/js/app.js: import { init } from '../../vendor/celo4ever/craft-fields-library/resources/runtime/index.js'; then init(document, { EmblaCarousel, Autoplay });",
        "lacks src/js/app.js: import EmblaCarousel from 'embla-carousel';",
        "lacks src/js/app.js: import Autoplay from 'embla-carousel-autoplay';",
        'lacks templates/_layout.twig: {% set globalComponents = fl.siteGlobals()|merge(globalComponents ?? {}) %}, the header and footer Fields Library\'s settings choose',
        'lacks templates/_layout.twig: {% if sitePopups ?? true %}{{ fl.sitePopups() }}{% endif %} after the footer, the site-wide popups',
        'exists templates/_page.twig',
        'exists templates/_post.twig',
    ]);
});

it('reads a site\'s package.json however it is spaced, and names the npm command for what it lacks', function () {
    $project = fl_fs_complete();
    $project['package.json'] = '{"type":"module","scripts":{"build":"vite build"},"devDependencies":{"vite":"^8","tailwindcss":"^4"}}';

    $lines = fl_fs_lines(FrontendStarter::plan(FrontendStarter::starter(), $project, FrontendStarter::PLUGIN, true));

    expect(array_slice($lines, 0, 5))->toBe([
        'lacks package.json: npm pkg set scripts.build="php craft fields-library/brand/export && php craft fields-library/css/export && vite build"',
        'lacks package.json: npm pkg set scripts.build:deploy="vite build"',
        'lacks package.json: npm install -D @tailwindcss/vite',
        'lacks package.json: npm install embla-carousel',
        'lacks package.json: npm install embla-carousel-autoplay',
    ])->and($lines[5])->toBe('exists vite.config.js');
});

it('starts the dev server with a DDEV project, on DDEV\'s ports, and writes nothing of DDEV\'s elsewhere', function () {
    $ddev = FrontendStarter::plan(FrontendStarter::starter(), [], FrontendStarter::PLUGIN, true);
    $other = FrontendStarter::plan(FrontendStarter::starter(), [], FrontendStarter::PLUGIN, false);
    $yaml = (string) $ddev[array_search('.ddev/config.vite.yaml', array_column($ddev, 'what'), true)]['content'];

    expect($yaml)->toContain("container_port: 3000\n    http_port: 3000\n    https_port: 3001")
        ->and($yaml)->toContain('command: npm run dev')
        ->and($yaml)->toContain('- VITE_DEV_SERVER=true')
        ->and(array_column($other, 'what'))->toBe(array_values(array_diff(array_keys(FrontendStarter::REQUIRED), ['.ddev/config.vite.yaml'])));
});

it('tells a site whose front end came before the dev server what to add for it and for a build without a database', function () {
    $project = fl_fs_complete();
    $project['package.json'] = str_replace('"build:deploy"', '"build:prod"', $project['package.json']);
    $project['vite.config.js'] = "import { defineConfig } from 'vite';\nimport { publishedAssets } from './vendor/celo4ever/craft-fields-library/resources/build/published-assets.js';\nexport default defineConfig({ plugins: [publishedAssets()] });\n";
    $project['config/vite.php'] = "<?php\n\nreturn [\n    'manifestPath' => '@webroot/dist/manifest.json',\n    'serverPublic' => '@web/dist',\n];\n";
    $project['.ddev/config.vite.yaml'] = "web_extra_exposed_ports:\n  - name: vite\n    container_port: 3000\n";

    expect(array_values(array_filter(fl_fs_lines(FrontendStarter::plan(FrontendStarter::starter(), $project, FrontendStarter::PLUGIN, true)), static fn (string $line): bool => !str_starts_with($line, 'exists '))))->toBe([
        'lacks package.json: npm pkg set scripts.build:deploy="vite build"',
        "lacks vite.config.js: import { fieldsLibraryDev } from './vendor/celo4ever/craft-fields-library/resources/build/dev-presets.js';",
        'lacks vite.config.js: fieldsLibraryDev() among its plugins',
        'lacks vite.config.js: server: { port: 3000, strictPort: true }, the port config/vite.php reaches the dev server on',
        "lacks config/vite.php: 'useDevServer' => App::env('CRAFT_ENVIRONMENT') === 'dev' && App::parseBooleanEnv('\$VITE_DEV_SERVER') === true, with its devServerPublic and devServerInternal",
        "lacks config/vite.php: 'checkDevServer' => true, so a page falls back to the build while the dev server is not running",
        'lacks .ddev/config.vite.yaml: web_extra_daemons: npm run dev in /var/www/html, so the dev server starts with the project',
        'lacks .ddev/config.vite.yaml: web_environment: VITE_DEV_SERVER=true, which turns the dev server on in config/vite.php',
    ]);
});

it('finds in each starter file everything it requires of a site\'s version', function () {
    foreach (FrontendStarter::plan(FrontendStarter::starter(), fl_fs_complete(), FrontendStarter::PLUGIN, true) as $row) {
        expect($row['action'])->toBe(FrontendStarter::EXISTS, $row['what']);
    }
});

it('ships every starter file and vite helper in the Composer archive, which a site installed from Packagist reads', function () {
    $root = dirname(__DIR__, 2);
    $files = [
        ...array_map(static fn (string $file): string => "resources/starter/{$file}", array_keys(FrontendStarter::REQUIRED)),
        'resources/build/vite-plugin.js',
    ];
    exec('git -C ' . escapeshellarg($root) . ' check-attr export-ignore -- ' . implode(' ', array_map('escapeshellarg', $files)), $lines, $code);

    expect($code)->toBe(0)
        ->and($lines)->toHaveCount(count($files))
        ->and(array_filter($lines, static fn (string $line): bool => !str_ends_with($line, ': export-ignore: unspecified')))->toBe([]);
});

it('accepts a site using the legacy publishedAssets() + fieldsLibraryDev() pair without warnings', function () {
    $project = fl_fs_complete();
    $project['vite.config.js'] = "import { defineConfig } from 'vite';\nimport { publishedAssets } from './vendor/celo4ever/craft-fields-library/resources/build/published-assets.js';\nimport { fieldsLibraryDev } from './vendor/celo4ever/craft-fields-library/resources/build/dev-presets.js';\nexport default defineConfig({ plugins: [publishedAssets(), fieldsLibraryDev()], server: { port: 3000, strictPort: true } });\n";
    $rows = FrontendStarter::plan(FrontendStarter::starter(), $project, FrontendStarter::PLUGIN, true);
    $vite = array_values(array_filter($rows, static fn (array $r): bool => $r['what'] === 'vite.config.js'));

    expect(array_column($vite, 'action'))->toBe([FrontendStarter::EXISTS]);
});

it('shows a post whole: its category and date, title, excerpt, image and body, the body as the Brand\'s long text', function () {
    $post = fl_fs_complete()['templates/_post.twig'];

    expect($post)->toContain('<time datetime="{{ entry.postDate|date(\'Y-m-d\') }}">')
        ->and($post)->toContain('{{ entry.title }}</h1>')
        ->and($post)->toContain('entry.fl_excerpt')
        ->and($post)->toContain('{% set image = entry.fl_image.one() %}')
        ->and($post)->toContain("{{ fl.renderPreset('rich-text-style', null, {source: entry}) }}")
        ->and($post)->toContain('{% set body = fl.richText(entry.fl_simple_rich_text ?? null) %}');
});

it('shows the header and footer Fields Library\'s settings choose, which a page template may change', function () {
    $layout = fl_fs_complete()['templates/_layout.twig'];

    expect($layout)->toContain('{% set globalComponents = fl.siteGlobals()|merge(globalComponents ?? {}) %}')
        ->and($layout)->toContain('{{ fl.renderGlobal(globalComponents.nav) }}')
        ->and($layout)->toContain('{{ fl.renderGlobal(globalComponents.footer) }}')
        ->and($layout)->toContain('{% if sitePopups ?? true %}{{ fl.sitePopups() }}{% endif %}')
        ->and(strpos($layout, 'fl.sitePopups()'))->toBeGreaterThan(strpos($layout, 'globalComponents.footer'));
});
