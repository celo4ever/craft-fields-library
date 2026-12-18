<?php

namespace celo4ever\fieldslibrary\figma\verify;

use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandFonts;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\render\CraftCollaborators;
use celo4ever\fieldslibrary\render\OverlayPresetSource;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\twig\FlExtension;
use celo4ever\fieldslibrary\twig\FlHelper;

/**
 * Verify's Craft half (docs/internal/figma/PLAN.md §3, tool 3): renders a package built in the workspace, not
 * installed, in preview mode, as the editor previews it (the placeholders are the Figma texts), into a
 * standalone page as wide as its window, so the browser shows each breakpoint at its version's width. The engine is the plugin's own over the site's library plus
 * the package and PackageTemplates, so nothing is written to Craft; the package's sample images come from its
 * files (SampleAssetSource). The page links the brand fonts; its
 * CSS is compiled separately (resources/figma/compile-css.mjs).
 *
 * @internal
 */
final class PreviewRenderer
{
    public const ROOT_ID = 'fl-verify';

    // Pre:  the plugin is installed; $packageDir holds the package of $handle (PackageBuilder's files), with
    //       presets/<$preset>.json; $brand is a Brand model to render with instead of the site's (a Brand file's,
    //       the bench's), or null; $presets are Preset objects served before the site's stored presets (a design
    //       system's style presets, the bench's, OverlayPresetSource); $videos are sample keys to render as videos
    //       (VerifyMeta::loops(), the video page's)
    // Post: returns the page: the brand font tags, a <style> placeholder '/*FL_CSS*/', and preset $preset (the
    //       default one unless given) rendered in a div#fl-verify as wide as the window, its classes compiled over
    //       the registry of $brand, else of the site's Brand, its style refs resolved through $presets first, the
    //       samples of $videos served as videos (SampleAssetSource); its text drawn antialiased, as the site's layout
    //       and the editor's preview frame draw it
    public static function page(string $handle, string $packageDir, string $preset = PackageBuilder::PRESET, ?array $brand = null, array $presets = [], array $videos = []): string
    {
        $engine = self::engine($handle, $packageDir, $brand, $presets, $videos);
        $file = json_decode((string) file_get_contents("{$packageDir}/presets/{$preset}.json"), true, 512, JSON_THROW_ON_ERROR);
        $html = (string) $engine->renderPreset($handle, null, ['mode' => RenderEngine::MODE_PREVIEW, 'variant' => $file['variant'], 'settings' => $file['settings']]);

        return self::document("<div id=\"" . self::ROOT_ID . "\">\n{$html}\n</div>", $brand, $engine->library()->registry());
    }

    // Pre:  as page(); $styles are a button or link set's presets (StylePresetBuilder::build()'s, an import payload's
    //       entries, each with component, handle, variant and settings), not stored yet
    // Post: returns the page of a style set: each preset rendered in preview mode, as the editor's specimen shows it,
    //       in a div[data-fl-specimen=<handle>] of its own, one under another in div#fl-verify; the library's style
    //       components render it, so no package is needed
    public static function specimens(array $styles, ?array $brand = null, array $presets = []): string
    {
        $engine = self::engine(null, null, $brand, $presets);
        $body = '';
        foreach ($styles as $preset) {
            $html = (string) $engine->renderPreset((string) $preset['component'], null, ['mode' => RenderEngine::MODE_PREVIEW, 'variant' => $preset['variant'], 'settings' => $preset['settings']]);
            $body .= "<div data-fl-specimen=\"" . htmlspecialchars((string) $preset['handle'], ENT_QUOTES) . "\" style=\"display:flex;align-items:flex-start;padding:24px\">\n{$html}\n</div>\n";
        }

        return self::document("<div id=\"" . self::ROOT_ID . "\">\n{$body}</div>", $brand, $engine->library()->registry());
    }

    // Pre:  $packageDir holds the package of $handle, not installed (a structure draft's scratch folder, a plan's build)
    // Post: returns the render engine over the site's components and that package, which wins its handle, compiling
    //       classes over the site's registry; nothing is written to Craft (Structure mode's draft preview)
    public static function engineFor(string $handle, string $packageDir): RenderEngine
    {
        return self::engine($handle, $packageDir, null, []);
    }

    // Pre:  $packageDir is the built package of $handle, or both are null for the site's components alone; $brand,
    //       $presets and $videos as page()
    // Post: returns the render engine over the site's components (and the package, which wins its handle), compiling
    //       classes over the registry of $brand, else of the site's Brand, resolving style refs through $presets first
    //       and serving the package's samples, those of $videos as videos; nothing is written to Craft
    private static function engine(?string $handle, ?string $packageDir, ?array $brand, array $presets, array $videos = []): RenderEngine
    {
        $components = BaseFields::componentsService();
        $stored = CraftCollaborators::presets(BaseFields::presetsService());
        $site = $components->getLibrary();
        $dirs = array_values(array_filter($site->dirs(), static fn (string $dir): bool => $handle === null || basename($dir) !== $handle));
        $library = new ComponentLibrary($brand === null ? $components->getRegistry() : $components->registryFor($brand), $packageDir === null ? $dirs : [...$dirs, $packageDir], $site->loader());
        $roots = [];
        foreach ($dirs as $dir) {
            if (!in_array(dirname($dir), $roots, true)) {
                $roots[] = dirname($dir);
            }
        }

        $engine = null;
        $helper = static fn (): FlHelper => new FlHelper(static function () use (&$engine): RenderEngine {
            return $engine; // @phpstan-ignore return.type (the helper runs only once $engine is made below)
        });
        $engine = new RenderEngine(
            $library,
            $presets === [] ? $stored : new OverlayPresetSource($presets, $stored),
            $packageDir === null ? CraftCollaborators::assets() : new SampleAssetSource((string) $handle, $packageDir, 'package/' . basename($packageDir), CraftCollaborators::assets(), $videos),
            new PackageTemplates((string) $handle, (string) $packageDir, $roots, new FlExtension($helper), new CraftTranslations()),
            CraftCollaborators::reader($library->registry()->system()['bgImage'] ?? ''),
            CraftCollaborators::listResolvers(),
        );

        return $engine;
    }

    // Pre:  $body is the page's HTML; $brand as page(); $registry the one its classes compile over
    // Post: returns the whole page: the brand font tags and the families they must load (BrandFonts::declaration(),
    //       which Verify checks before it measures), a <style> placeholder '/*FL_CSS*/' for the compiled CSS, $body,
    //       its text drawn antialiased, as the site's layout and the editor's preview frame draw it, and focusRings()
    private static function document(string $body, ?array $brand, Registry $registry): string
    {
        $model = $brand ?? Brand::service()->current();

        // A browser's default smoothing draws light text on a dark ground heavier on macOS than the site does.
        return "<!doctype html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n" . BrandFonts::tags($model) . "\n" . BrandFonts::declaration($model)
            . "\n<style>/*FL_CSS*/</style>\n</head>\n<body class=\"antialiased\" style=\"margin:0;background:#ffffff\">\n{$body}\n" . self::focusRings($registry) . "</body>\n</html>\n";
    }

    // Pre:  $registry is the one the page's classes compile over
    // Post: returns a template per side of the Brand's focus ring (Registry::FOCUS_RING), data-fl-focus-ring="<side>",
    //       then per side of the media ring of a control over a picture (Registry::MEDIA_RING), data-fl-focus-ring=
    //       "<its name>" (MEDIA_RING_NAMES), its class each group's class for the ring's value, under no state: the
    //       page's CSS compiles the rings with the page, and Verify's focus walk reads them from it as the page
    //       computes them (fidelity.js ringIn()). A template renders nothing and takes no focus
    public static function focusRings(Registry $registry): string
    {
        $rings = Registry::FOCUS_RING;
        foreach (Registry::MEDIA_RING_NAMES as $name => $side) {
            $rings[$name] = Registry::MEDIA_RING[$side];
        }
        $out = '';
        foreach ($rings as $name => $ring) {
            $classes = array_map(static fn (string $group, string $value): string => (string) $registry->classFor($group, $value), array_keys($ring), $ring);
            $out .= "<template data-fl-focus-ring=\"{$name}\" class=\"" . htmlspecialchars(implode(' ', $classes), ENT_QUOTES) . "\"></template>\n";
        }

        return $out;
    }
}
