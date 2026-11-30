<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\css\CssVerifier;
use celo4ever\fieldslibrary\css\LayerOrder;
use celo4ever\fieldslibrary\css\SafelistBuilder;
use celo4ever\fieldslibrary\css\SourceList;
use celo4ever\fieldslibrary\render\Renderer;
use celo4ever\fieldslibrary\render\TemplateRoots;
use celo4ever\fieldslibrary\services\Presets;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * The v2 CSS pipeline (docs/specs/P3-CONTRACTS.md §5.2).
 *
 * - `fields-library/css/export [--out=<path>] [--dry-run]` writes the safelist Tailwind reads through
 *   `@source "./_fl-safelist.txt"`: every token of every compiled node of every stored v2 preset; and the layer
 *   order `_fl-layers.css` the site imports before Tailwind (css\LayerOrder), with the forms plugin's layers.
 * - `fields-library/css/verify [--css=<path>]` checks that every exported token, every static token of the
 *   plugin templates and every class the runtime JS toggles has a rule in the built CSS (the web/dist
 *   manifest entry), that every url() of it is a remote URL, an image or a font (CssVerifier::urls()), and that it
 *   declares the forms plugin's layers before Tailwind's components (LayerOrder::check()); exits 1 and lists what
 *   fails.
 *
 * @internal
 */
class CssController extends Controller
{
    use InertOutput;

    /** @var string|null Safelist path to write instead of $safelistPath. */
    public ?string $out = null;

    /** @var bool Report what export would write, writing nothing. */
    public bool $dryRun = false;

    /** @var string|null Built CSS file to verify instead of the manifest entry's. */
    public ?string $css = null;

    /** @var string The site safelist (alias allowed). */
    public string $safelistPath = '@root/src/css/_fl-safelist.txt';

    /** @var string The site's layer order (alias allowed). */
    public string $layersPath = '@root/src/css/_fl-layers.css';

    /** The site's Tailwind sources for the plugin and the component packages, by default. */
    public const SOURCES = '@root/src/css/_fl-sources.css';

    /** The Vite manifest of the site build, by default. */
    public const MANIFEST = '@webroot/dist/manifest.json';

    /** @var string The site's Tailwind sources for the plugin and the component packages (alias allowed). */
    public string $sourcesPath = self::SOURCES;

    /** @var string The Vite manifest of the site build (alias allowed). */
    public string $manifestPath = self::MANIFEST;

    /** @var string The Vite entry whose CSS is verified. */
    public string $entry = 'src/js/app.js';

    // Pre:  none
    // Post: returns the options of $actionID
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'export') {
            array_push($options, 'out', 'dryRun');
        }
        if ($actionID === 'verify') {
            $options[] = 'css';
        }

        return $options;
    }

    // Pre:  the presets table is installed
    // Post: writes the safelist (unless --dry-run) and prints the preset, node and token counts and the
    //       change against the current file, and the imports whose Brand is not active (their Figma file is not the
    //       Brand's: their tokens are another Brand's, so they are reported, not failed); exits 1 when a preset's
    //       settings do not compile otherwise
    public function actionExport(): int
    {
        $result = $this->build();
        $path = (string) Craft::getAlias($this->out ?? $this->safelistPath);
        $content = SafelistBuilder::fileContent($result['tokens']);
        $previous = is_file($path) ? (preg_split('/\R/', trim((string) file_get_contents($path)), -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];

        $this->stdout(sprintf("Presets %d, nodes %d, tokens %d\n", $result['presets'], $result['nodes'], count($result['tokens'])));
        $this->stdout(sprintf("Against %s: +%d -%d\n", $path, count(array_diff($result['tokens'], $previous)), count(array_diff($previous, $result['tokens']))));
        foreach ($result['skipped'] as $uid => $reason) {
            $this->stdout("Skipped {$uid}: {$reason}\n", Console::FG_YELLOW);
        }
        foreach ($result['inactive'] as $inactive) {
            $this->stdout("Brand not active: {$inactive['component']}/{$inactive['handle']}, {$inactive['nodes']} node(s) without their styles. {$inactive['reason']}\n", Console::FG_YELLOW);
        }
        foreach ($result['errors'] as $where => $message) {
            $this->stderr("Does not compile: {$where}: {$message}\n", Console::FG_RED);
        }

        $layersPath = (string) Craft::getAlias($this->layersPath);
        $layers = LayerOrder::fileContent(self::providerLayers());
        $this->stdout('Layers: ' . LayerOrder::statement(self::providerLayers()) . (is_file($layersPath) && file_get_contents($layersPath) === $layers ? " (unchanged)\n" : "\n"));

        $sourcesPath = (string) Craft::getAlias($this->sourcesPath);
        $sources = SourceList::fileContent(dirname($sourcesPath), dirname(__DIR__, 3), self::packageRoots());
        $this->stdout('Sources: the plugin and ' . count(self::packageRoots()) . ' package folder(s)' . (is_file($sourcesPath) && file_get_contents($sourcesPath) === $sources ? " (unchanged)\n" : "\n"));

        if ($this->dryRun) {
            $this->stdout("Dry run: nothing written.\n");
        } else {
            file_put_contents($path, $content);
            file_put_contents($layersPath, $layers);
            file_put_contents($sourcesPath, $sources);
            $this->stdout("Wrote {$path}, {$layersPath} and {$sourcesPath}\n", Console::FG_GREEN);
        }

        return $result['errors'] === [] ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }

    // Pre:  the site is built (web/dist) or --css names a CSS file
    // Post: prints how many tokens were checked and every token without a rule, then how many url()s and every one
    //       that names no image or font; exits 1 when there is any
    public function actionVerify(): int
    {
        $css = $this->builtCss();
        if ($css === null) {
            $this->stderr("No built CSS: run the site build first or pass --css.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $sources = [
            'presets' => $this->build()['tokens'],
            'templates' => self::filesTokens(dirname(__DIR__, 2) . '/components', 'twig', [CssVerifier::class, 'templateTokens']),
            'runtime' => self::filesTokens(dirname(__DIR__, 3) . '/resources/runtime', 'js', [CssVerifier::class, 'scriptTokens']),
        ];
        foreach (self::packageRoots() as $root) {
            $tokens = self::filesTokens($root, 'twig', [CssVerifier::class, 'templateTokens']);
            $sources['site templates'] = array_values(array_unique([...($sources['site templates'] ?? []), ...$tokens]));
        }
        $verifier = new CssVerifier($css);
        $failed = false;
        foreach ($sources as $name => $tokens) {
            $report = $verifier->verify($tokens);
            $this->stdout(sprintf("%s: %d checked, %d missing%s\n", $name, $report['checked'], count($report['missing']), $report['markers'] === [] ? '' : ', markers ' . implode(' ', $report['markers'])));
            foreach ($report['missing'] as $token) {
                $this->stdout("  missing {$token}\n", Console::FG_RED);
            }
            $failed = $failed || $report['missing'] !== [];
        }
        $urls = CssVerifier::urls($css);
        $this->stdout(sprintf("urls: %d checked, %d no image or font\n", $urls['checked'], count($urls['foreign'])));
        foreach ($urls['foreign'] as $url) {
            $this->stdout("  {$url}\n", Console::FG_RED);
        }
        $layers = LayerOrder::check($css, self::providerLayers());
        $this->stdout(sprintf("layers: %s\n", $layers === [] ? 'in order' : count($layers) . ' out of order'));
        foreach ($layers as $problem) {
            $this->stdout("  {$problem}\n", Console::FG_RED);
        }

        return $failed || $urls['foreign'] !== [] || $layers !== [] ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }

    // Pre:  none
    // Post: returns the folders of component packages outside the plugin, those whose components win last first: the
    //       '_fl' template root's base paths but the plugin's own (TemplateRoots)
    private static function packageRoots(): array
    {
        $plugin = BaseFields::componentsService()->pluginComponentsDir();
        $roots = TemplateRoots::for($plugin, BaseFields::componentsService()->getLibrary()->sources());

        return array_values(array_filter($roots, static fn (string $root): bool => $root !== $plugin));
    }

    // Pre:  none
    // Post: returns the cascade layers of the site's forms plugin ([] without one)
    private static function providerLayers(): array
    {
        return BaseFields::formsService()->getProvider()?->cssLayers() ?? [];
    }

    // Pre:  the presets table is installed
    // Post: returns SafelistBuilder::build() over every stored preset
    private function build(): array
    {
        $plugin = BaseFields::instance();
        $renderer = $plugin->has(Renderer::SERVICE_ID) ? $plugin->service(Renderer::SERVICE_ID, Renderer::class) : new Renderer();
        $presets = BaseFields::presetsService();

        return (new SafelistBuilder($renderer->getEngine()))->build($presets->getAll(), $presets->brandWaiting());
    }

    // Pre:  none
    // Post: returns the CSS text of --css, else of every CSS file of the manifest entry; null when none
    private function builtCss(): ?string
    {
        if ($this->css !== null) {
            $path = (string) Craft::getAlias($this->css);

            return is_file($path) ? (string) file_get_contents($path) : null;
        }
        $manifestPath = (string) Craft::getAlias($this->manifestPath);
        $manifest = is_file($manifestPath) ? json_decode((string) file_get_contents($manifestPath), true) : null;
        $files = is_array($manifest) ? ($manifest[$this->entry]['css'] ?? []) : [];
        $css = '';
        foreach ($files as $file) {
            $path = dirname($manifestPath) . '/' . $file;
            if (is_file($path)) {
                $css .= file_get_contents($path) . "\n";
            }
        }

        return $css === '' ? null : $css;
    }

    // Pre:  $extract maps a file's source to its tokens
    // Post: returns the sorted unique tokens of every *.$extension file under $dir
    private static function filesTokens(string $dir, string $extension, callable $extract): array
    {
        $tokens = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === $extension) {
                foreach ($extract((string) file_get_contents($file->getPathname())) as $token) {
                    $tokens[$token] = true;
                }
            }
        }
        $list = array_map('strval', array_keys($tokens));
        sort($list, SORT_STRING);

        return $list;
    }
}
