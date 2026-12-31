<?php

namespace celo4ever\fieldslibrary\install;

use celo4ever\fieldslibrary\css\SourceList;

/**
 * A site's front end for Fields Library (fields-library/install/frontend): the build and the dev server, the CSS and JS
 * entries and the page templates of resources/starter/, the files a new site copied by hand. A file the site lacks is
 * created; one it has is never changed, only checked for what the plugin needs from it, each missing piece with how to
 * add it. A DDEV file is written only in a DDEV project.
 *
 * @internal
 */
final class FrontendStarter
{
    public const CREATE = SiteInstaller::CREATE;

    public const EXISTS = SiteInstaller::EXISTS;

    public const LACKS = 'lacks';

    /** Where Composer puts the plugin, from the project's root: a path repository's package is linked there too. */
    public const PLUGIN = 'vendor/celo4ever/craft-fields-library';

    /** The mark a starter file and a hint use for the path to the plugin, relative to the file's folder. */
    private const MARK = '__FL_PLUGIN__';

    /** Each starter file, in the order they are reported => what the site's version needs (matched without
     *  whitespace) => how to add it. */
    public const REQUIRED = [
        'package.json' => [
            '"type":"module"' => 'npm pkg set type=module',
            'fields-library/css/export' => 'npm pkg set scripts.build="php craft fields-library/brand/export && php craft fields-library/css/export && vite build"',
            '"build:deploy":' => 'npm pkg set scripts.build:deploy="vite build"',
            '"vite":' => 'npm install -D vite',
            '"tailwindcss":' => 'npm install -D tailwindcss',
            '"@tailwindcss/vite":' => 'npm install -D @tailwindcss/vite',
            '"embla-carousel":' => 'npm install embla-carousel',
            '"embla-carousel-autoplay":' => 'npm install embla-carousel-autoplay',
        ],
        'vite.config.js' => [
            'vite-plugin.js' => "import { fieldsLibrary, fieldsLibraryServer } from '" . self::MARK . "/resources/build/vite-plugin.js';",
            'fieldsLibrary()' => '...fieldsLibrary() among its plugins',
            'fieldsLibraryServer()' => 'server: fieldsLibraryServer(), the port config/vite.php reaches the dev server on',
        ],
        'config/vite.php' => [
            "'useDevServer'" => "'useDevServer' => App::env('CRAFT_ENVIRONMENT') === 'dev' && App::parseBooleanEnv('\$VITE_DEV_SERVER') === true, with its devServerPublic and devServerInternal",
            "'checkDevServer'=>true" => "'checkDevServer' => true, so a page falls back to the build while the dev server is not running",
        ],
        '.ddev/config.vite.yaml' => [
            'container_port:3000' => 'web_extra_exposed_ports: the vite port, container_port 3000 on http_port 3000 and https_port 3001',
            'command:npmrundev' => 'web_extra_daemons: npm run dev in /var/www/html, so the dev server starts with the project',
            'VITE_DEV_SERVER=true' => 'web_environment: VITE_DEV_SERVER=true, which turns the dev server on in config/vite.php',
        ],
        'src/css/app.css' => [
            '_fl-layers.css' => '@import "./_fl-layers.css"; before Tailwind',
            '"tailwindcss"' => '@import "tailwindcss" source(none);',
            '_fl-brand.css' => '@import "./_fl-brand.css";',
            '_fl-sources.css' => '@import "./_fl-sources.css";',
            '_fl-safelist.txt' => '@source "./_fl-safelist.txt";',
        ],
        'src/js/app.js' => [
            'resources/runtime/index.js' => "import { init } from '" . self::MARK . "/resources/runtime/index.js'; then init(document, { EmblaCarousel, Autoplay });",
            "from'embla-carousel'" => "import EmblaCarousel from 'embla-carousel';",
            "from'embla-carousel-autoplay'" => "import Autoplay from 'embla-carousel-autoplay';",
        ],
        'templates/_layout.twig' => [
            'fl.brandFonts()' => '{{ fl.brandFonts() }} in the <head>',
            'fl.favicon()' => '{{ fl.favicon() }} in the <head>, the icons of the Company global\'s Favicon',
            'craft.vite.script(' => "{{ craft.vite.script('src/js/app.js', false) }} in the <head>",
            'fl.siteGlobals(' => "{% set globalComponents = fl.siteGlobals()|merge(globalComponents ?? {}) %}, the header and footer Fields Library's settings choose",
            'fl.renderGlobal(' => '{{ fl.renderGlobal(globalComponents.nav) }} and {{ fl.renderGlobal(globalComponents.footer) }} around the content',
            'fl.sitePopups(' => '{% if sitePopups ?? true %}{{ fl.sitePopups() }}{% endif %} after the footer, the site-wide popups',
        ],
        'templates/_page.twig' => [
            'fl.renderBlocks(' => '{{ fl.renderBlocks(entry.fl_sections_engine ?? []) }}',
        ],
        'templates/_post.twig' => [],
    ];

    /** Legacy vite.config.js needles accepted alongside the combined vite-plugin.js helper for backwards compatibility. */
    private const LEGACY_VITE_CHECKS = [
        'published-assets.js' => "import { publishedAssets } from '" . self::MARK . "/resources/build/published-assets.js';",
        'publishedAssets()' => 'publishedAssets() among its plugins',
        'dev-presets.js' => "import { fieldsLibraryDev } from '" . self::MARK . "/resources/build/dev-presets.js';",
        'fieldsLibraryDev()' => 'fieldsLibraryDev() among its plugins',
        'port:3000' => 'server: { port: 3000, strictPort: true }, the port config/vite.php reaches the dev server on',
    ];

    // Pre:  none
    // Post: returns each starter file of REQUIRED => its text, from the plugin's resources/starter/
    public static function starter(): array
    {
        $files = [];
        foreach (array_keys(self::REQUIRED) as $file) {
            $files[$file] = (string) file_get_contents(dirname(__DIR__, 2) . "/resources/starter/{$file}");
        }

        return $files;
    }

    // Pre:  $starter maps each file of REQUIRED to its starter text; $project maps it to the site's text, or null where
    //       the site lacks it; $plugin is the plugin's folder relative to the project's root; $ddev whether the project
    //       runs in DDEV (it has .ddev/config.yaml)
    // Post: returns in REQUIRED's order a {action, what, detail, content} row: create for a file the site lacks (content:
    //       the starter text, the plugin's path written relative to the file's folder), exists for one with all it
    //       needs, and for one that lacks some piece one lacks row per piece (detail: how to add it); content is null
    //       but on create; a file under .ddev/ only when $ddev
    public static function plan(array $starter, array $project, string $plugin, bool $ddev): array
    {
        $rows = [];
        foreach (self::REQUIRED as $file => $required) {
            if (!$ddev && str_starts_with($file, '.ddev/')) {
                continue;
            }
            $text = $project[$file] ?? null;
            if ($text === null) {
                $rows[] = ['action' => self::CREATE, 'what' => $file, 'detail' => null, 'content' => self::resolve($starter[$file], $file, $plugin)];
                continue;
            }
            $compact = (string) preg_replace('/\s+/', '', $text);
            if ($file === 'vite.config.js' && !str_contains($compact, 'vite-plugin.js') && str_contains($compact, 'published-assets.js')) {
                $missing = array_filter(self::LEGACY_VITE_CHECKS, static fn (string $needle): bool => !str_contains($compact, $needle), ARRAY_FILTER_USE_KEY);
            } else {
                $missing = array_filter($required, static fn (string $needle): bool => !str_contains($compact, $needle), ARRAY_FILTER_USE_KEY);
            }
            foreach ($missing as $hint) {
                $rows[] = ['action' => self::LACKS, 'what' => $file, 'detail' => self::resolve($hint, $file, $plugin), 'content' => null];
            }
            if ($missing === []) {
                $rows[] = ['action' => self::EXISTS, 'what' => $file, 'detail' => null, 'content' => null];
            }
        }

        return $rows;
    }

    // Pre:  $file is a path relative to the project's root; $plugin the plugin's folder relative to it
    // Post: returns $text with MARK as the plugin's path relative to $file's folder, starting with a dot as an ES import
    //       of a file needs
    private static function resolve(string $text, string $file, string $plugin): string
    {
        $path = SourceList::relative('/project/' . dirname($file), '/project/' . $plugin);

        return str_replace(self::MARK, str_starts_with($path, '.') ? $path : "./{$path}", $text);
    }
}
