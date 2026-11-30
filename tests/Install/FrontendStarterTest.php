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
// Post: returns the starter written for a project whose plugin is in vendor
function fl_fs_complete(): array
{
    $rows = FrontendStarter::plan(FrontendStarter::starter(), [], FrontendStarter::PLUGIN);

    return array_combine(array_column($rows, 'what'), array_column($rows, 'content'));
}

it('creates every file a new site lacks, the plugin\'s path relative to each file\'s folder', function () {
    $rows = FrontendStarter::plan(FrontendStarter::starter(), [], FrontendStarter::PLUGIN);
    $files = fl_fs_complete();

    expect(array_unique(array_column($rows, 'action')))->toBe([FrontendStarter::CREATE])
        ->and(array_keys($files))->toBe(array_keys(FrontendStarter::REQUIRED))
        ->and($files['src/js/app.js'])->toContain("from '../../vendor/celo4ever/craft-fields-library/resources/runtime/index.js';")
        ->and($files['vite.config.js'])->toContain("from './vendor/celo4ever/craft-fields-library/resources/build/published-assets.js';")
        ->and(implode('', $files))->not->toContain('__FL_PLUGIN__');
});

it('writes the path to a plugin outside vendor too', function () {
    $rows = FrontendStarter::plan(FrontendStarter::starter(), [], 'plugins/fields-library');

    expect($rows[array_search('src/js/app.js', array_column($rows, 'what'), true)]['content'])->toContain("from '../../plugins/fields-library/resources/runtime/index.js';");
});

it('leaves a file the site has as it is and lists, with how to add it, each piece it lacks', function () {
    $project = fl_fs_complete();
    $project['src/css/app.css'] = "@import \"tailwindcss\";\n@import \"./_fl-brand.css\";\n";
    $project['src/js/app.js'] = "import '../css/app.css';\n";
    $project['templates/_layout.twig'] = str_replace(['fl.siteGlobals()', '{{ fl.sitePopups() }}'], ["{nav: 'nav', footer: 'footer'}", ''], $project['templates/_layout.twig']);

    expect(fl_fs_lines(FrontendStarter::plan(FrontendStarter::starter(), $project, FrontendStarter::PLUGIN)))->toBe([
        'exists package.json',
        'exists vite.config.js',
        'exists config/vite.php',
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

    $lines = fl_fs_lines(FrontendStarter::plan(FrontendStarter::starter(), $project, FrontendStarter::PLUGIN));

    expect(array_slice($lines, 0, 4))->toBe([
        'lacks package.json: npm pkg set scripts.build="php craft fields-library/brand/export && php craft fields-library/css/export && vite build"',
        'lacks package.json: npm install -D @tailwindcss/vite',
        'lacks package.json: npm install embla-carousel',
        'lacks package.json: npm install embla-carousel-autoplay',
    ])->and($lines[4])->toBe('exists vite.config.js');
});

it('finds in each starter file everything it requires of a site\'s version', function () {
    foreach (FrontendStarter::plan(FrontendStarter::starter(), fl_fs_complete(), FrontendStarter::PLUGIN) as $row) {
        expect($row['action'])->toBe(FrontendStarter::EXISTS, $row['what']);
    }
});

it('ships every starter file in the Composer archive, which a site installed from Packagist reads', function () {
    $root = dirname(__DIR__, 2);
    $files = array_map(static fn (string $file): string => "resources/starter/{$file}", array_keys(FrontendStarter::REQUIRED));
    exec('git -C ' . escapeshellarg($root) . ' check-attr export-ignore -- ' . implode(' ', array_map('escapeshellarg', $files)), $lines, $code);

    expect($code)->toBe(0)
        ->and($lines)->toHaveCount(count($files))
        ->and(array_filter($lines, static fn (string $line): bool => !str_ends_with($line, ': export-ignore: unspecified')))->toBe([]);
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
