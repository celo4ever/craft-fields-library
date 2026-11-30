<?php

namespace celo4ever\fieldslibrary\render\editor;

use celo4ever\fieldslibrary\brand\Brand;

// The brand part of the editor bootstrap (P4-CONTRACTS §2, API1): 'vars', every --fl-* custom property
// of the brand CSS, and 'fonts', the font stylesheets the brand loads. Both come from the Brand model in
// Project Config (fieldsLibrary.brand, docs/internal/records/P6-PURGE.md §1), the same one _fl-brand.css and
// fl.brandFonts() are built from, so swatches and sizes match the preview.
/** @internal */
final class BrandVars
{
    // Pre:  $css is brand CSS text
    // Post: returns '--fl-*' => value for every custom property declared in a :root rule, in source order
    //       (a later declaration of the same property wins); comments and other rules (@font-face) are
    //       ignored
    public static function parseCss(string $css): array
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        $vars = [];
        if (preg_match_all('/:root\s*\{([^}]*)\}/', $css, $blocks) === 0) {
            return [];
        }
        foreach ($blocks[1] as $block) {
            preg_match_all('/(--fl-[A-Za-z0-9_-]+)\s*:\s*([^;]+);/', $block, $declarations, PREG_SET_ORDER);
            foreach ($declarations as [, $name, $value]) {
                $vars[$name] = trim($value);
            }
        }

        return $vars;
    }

    // Pre:  the Craft application is bootstrapped (or Brand::swap() set a service)
    // Post: returns ['vars' => the :root declarations of the Brand CSS, 'fonts' => its BrandFonts::list()];
    //       reads Project Config only
    public static function current(): array
    {
        $brand = Brand::service();

        return ['vars' => $brand->vars(), 'fonts' => $brand->fonts()];
    }
}
