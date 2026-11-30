<?php

namespace celo4ever\fieldslibrary\models;

use Craft;
use craft\base\Model;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;

/**
 * The plugin's settings: the header, the footer and the site-wide popups on its settings page (Fields Library › Settings,
 * stored in Project Config), the others in a site's config/fields-library.php, which also wins over the page for any
 * setting it sets.
 */
final class Settings extends Model
{
    /**
     * @var bool The import line's «In the importer» target (docs/figma/ASSEMBLY-LINE.md §2): the plugin makers' own
     * quality tool while they test designs, so a problem the importer translates wrong is handed to them. Off, as on
     * every site that uses the plugin, a problem is fixed in Figma or in the preset editor only.
     */
    public bool $importerQa = false;

    /**
     * @var string The site's folder of component packages (alias allowed): one sub-folder per component, its
     * component.php, templates and presets, as the Figma importer writes them and a developer makes them.
     */
    public string $componentsPath = '@root/fields-library/components';

    // The header and footer every page shows unless a site names others.
    public const GLOBALS = ['nav' => 'nav', 'footer' => 'footer'];

    /**
     * @var mixed The header and footer every page shows (the layout's `nav` and `footer`), chosen on the settings page:
     * the handle of a global component, the library's or an import's ('home-nav'), or false for none; a slot left out
     * keeps its default. A page template can still show others on its page (`globalComponents`). In Craft's Globals the
     * library's read «Library · Header» and «Library · Footer». Untyped, since Craft assigns a site's config as it is:
     * siteGlobals() reads it.
     */
    public mixed $globals = self::GLOBALS;

    /**
     * @var bool Whether every page holds the site-wide popups (docs/specs/POPUPS.md): the Sections of «Library · Popups» in
     * Craft's Globals on a Popup preset, each opened by a link to its anchor or by its preset's trigger. The layout prints
     * them with fl.sitePopups(); a page template can leave them out on its page (`sitePopups`).
     */
    public bool $sitePopups = true;

    // Pre:  none
    // Post: returns {nav, footer}: each slot's configured global component handle or false, else its default (GLOBALS)
    //       where the config leaves it out or gives anything else (a site's config replaces the whole array, so a config
    //       naming only the nav keeps the footer)
    public function siteGlobals(): array
    {
        $out = [];
        foreach (self::GLOBALS as $slot => $default) {
            $value = is_array($this->globals) && array_key_exists($slot, $this->globals) ? $this->globals[$slot] : $default;
            $out[$slot] = $value === false || (is_string($value) && trim($value) !== '') ? $value : $default;
        }

        return $out;
    }

    // Pre:  none
    // Post: the settings page's form becomes the stored value (fromForm()), and each slot it names a global component
    //       (unknownGlobals())
    protected function defineRules(): array
    {
        return [
            ['globals', 'filter', 'filter' => [self::class, 'fromForm']],
            ['globals', 'validateGlobals', 'skipOnEmpty' => false],
        ];
    }

    // Pre:  none
    // Post: an error on 'globals.<slot>' for each slot that names no global component of this site
    public function validateGlobals(string $attribute): void
    {
        foreach (self::unknownGlobals($this->globals, array_keys(BaseFields::globalChoices())) as $slot => $handle) {
            $this->addError("{$attribute}.{$slot}", Craft::t('fields-library', 'No global component is named “{handle}”.', ['handle' => $handle]));
        }
    }

    // Pre:  $definitions are handle => ComponentDefinition; $setName gives a global set's name by its handle, or null
    // Post: returns handle => label of each global component, the name of its global set in Craft's Globals or else its
    //       own, sorted by label (a design system's prefix groups its own)
    public static function choices(array $definitions, \Closure $setName): array
    {
        $choices = [];
        foreach ($definitions as $handle => $definition) {
            $global = $definition instanceof ComponentDefinition ? $definition->craft()['global'] : null;
            if ($global !== null) {
                $choices[$handle] = $setName(explode('.', $global, 2)[0]) ?? $definition->name();
            }
        }
        uasort($choices, static fn (string $a, string $b): int => strnatcasecmp($a, $b));

        return $choices;
    }

    // Pre:  $globals is what the settings page posted, or anything else
    // Post: returns it with each slot's «None» ('') as false; anything else as it is
    public static function fromForm(mixed $globals): mixed
    {
        return is_array($globals) ? array_map(static fn (mixed $value): mixed => $value === '' ? false : $value, $globals) : $globals;
    }

    // Pre:  $known are the handles of the site's global components
    // Post: returns slot => the value (as a string) of each slot that is neither false nor one of $known, a slot left
    //       out as ''
    public static function unknownGlobals(mixed $globals, array $known): array
    {
        $unknown = [];
        foreach (array_keys(self::GLOBALS) as $slot) {
            $value = is_array($globals) ? ($globals[$slot] ?? '') : '';
            if ($value !== false && !in_array($value, $known, true)) {
                $unknown[$slot] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $unknown;
    }
}
